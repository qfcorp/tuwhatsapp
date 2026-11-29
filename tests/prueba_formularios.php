<?php
declare(strict_types=1);

/**
 * Pruebas de Formularios de WhatsApp (Flows) con Meta SIMULADO (tests/meta_simulado.php): crear desde plantilla, publicar,
 * enviar, recibir la respuesta, mapear al contacto, paso de chatbot, aislamiento entre empresas y JSON inválido.
 * Uso: lo corre tests/correr.sh (termina en "FORMULARIOS: TODO BIEN").
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba', 'META_VERIFY_TOKEN' => 'verifica123',
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Campos, Contactos, Empresas, Flujos, FormulariosWa, Lineas, Webhook};

$bien = 0;
$mal = 0;
function ok(bool $c, string $que): void
{
    global $bien, $mal;
    if ($c) { $bien++; } else { $mal++; echo "  FALLA: $que\n"; }
}
function igual(mixed $a, mixed $b, string $que): void
{
    ok($a === $b, $que . ' (esperaba ' . var_export($b, true) . ', salió ' . var_export($a, true) . ')');
}
function lanza(callable $f, string $que, string $contiene = ''): void
{
    try { $f(); ok(false, $que . ' (no falló)'); } catch (RuntimeException $e) { ok($contiene === '' || str_contains($e->getMessage(), $contiene), $que . ' (' . $e->getMessage() . ')'); }
}
$logSim = getenv('SIM_LOG');
function sim(): array { global $logSim; return array_map(fn ($l) => json_decode($l, true), file($logSim) ?: []); }
function limpiarSim(): void { global $logSim; file_put_contents($logSim, ''); }
/** El "cliente" llena el formulario: el simulador devuelve el aviso que mandaría Meta. */
function nfm(string $de, array $datos): string
{
    global $sim;
    $r = file_get_contents($sim . '/simular/nfm_reply', false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode($datos + ['de' => $de])]]));
    return (string) $r;
}
function entra(string $pnid, string $de, string $texto, string $wamid): string
{
    return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '200', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $pnid], 'contacts' => [['profile' => ['name' => 'Cliente'], 'wa_id' => $de]],
        'messages' => [['from' => $de, 'id' => $wamid, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $texto]]]]]]]]]);
}

$db = db();
$wh = new Webhook($db);
echo "== Preparación\n";
$eA = Empresas::crear($db, ['nombre' => 'Clínica A', 'estado' => 'activa', 'admin_correo' => 'a@clinica.ec', 'admin_nombre' => 'A', 'max_usuarios' => 5])['empresa_id'];
$eB = Empresas::crear($db, ['nombre' => 'Tienda B', 'estado' => 'activa', 'admin_correo' => 'b@tienda.ec', 'admin_nombre' => 'B', 'max_usuarios' => 5])['empresa_id'];
$lA = Lineas::guardarConexion($db, null, ['nombre' => 'Clínica A', 'telefono' => '0996400001', 'phone_number_id' => '400', 'waba_id' => '200', 'token' => 'EAAGtokenFormA1234567890'], $eA);
$lB = Lineas::guardarConexion($db, null, ['nombre' => 'Tienda B', 'telefono' => '0996400002', 'phone_number_id' => '410', 'waba_id' => '210', 'token' => 'EAAGtokenFormB1234567890'], $eB);
$db->exec("UPDATE lineas SET auto_activo = false WHERE id IN ($lA, $lB)");
$lineaA = Lineas::buscar($db, $lA);
$lineaB = Lineas::buscar($db, $lB);
$wh->procesar(entra('400', '593981100001', 'hola', 'wamid.F1'));
$wh->procesar(entra('410', '593981100001', 'hola', 'wamid.F2'));   // la misma persona escribe a las dos empresas
$cA = Contactos::porTelefono($db, $lA, '593981100001');
$cB = Contactos::porTelefono($db, $lB, '593981100001');
ok($cA !== null && $cB !== null && $cA['id'] !== $cB['id'], 'contactos separados por número');
Campos::guardar($db, $lA, 'Ciudad', 'texto');
Campos::guardar($db, $lA, 'Edad', 'numero');

echo "== Flow JSON: revisión local\n";
lanza(fn () => FormulariosWa::validarJson(''), 'vacío', 'Pega');
lanza(fn () => FormulariosWa::validarJson('{no es json'), 'JSON roto', 'JSON válido');
lanza(fn () => FormulariosWa::validarJson('[1,2]'), 'una lista no es un formulario', 'JSON válido');
lanza(fn () => FormulariosWa::validarJson('{"screens":[]}'), 'sin versión', 'versión');
lanza(fn () => FormulariosWa::validarJson('{"version":"7.2","screens":[]}'), 'sin pantallas', 'pantallas');
lanza(fn () => FormulariosWa::validarJson('{"version":"7.2","screens":[{"id":"PANTALLA1","layout":{"children":[]},"terminal":true}]}'), 'id con número', 'id');
lanza(fn () => FormulariosWa::validarJson('{"version":"7.2","screens":[{"id":"A","layout":{"children":[]}}]}'), 'sin pantalla final', 'terminal');
lanza(fn () => FormulariosWa::validarJson('{"version":"7.2","screens":[{"id":"A","terminal":true,"layout":{"children":[{"type":"Footer","on-click-action":{"name":"data_exchange"}}]}}]}'), 'con servidor de datos', 'servidor de datos');
lanza(fn () => FormulariosWa::validarJson('{"version":"7.2","x":"' . str_repeat('a', FormulariosWa::MAX_JSON) . '"}'), 'demasiado grande', 'grande');
igual(count(FormulariosWa::validarJson('{"version":"7.2","screens":[{"id":"A_B","terminal":true,"layout":{"children":[]}}]}')['screens']), 1, 'uno válido pasa');
foreach (FormulariosWa::plantillas() as $k => $p) {
    $j = FormulariosWa::construirJson($p['def']);
    igual(FormulariosWa::validarJson((string) json_encode($j))['version'], FormulariosWa::VERSION_JSON, "la plantilla $k genera un Flow JSON válido");
    igual($j['screens'][0]['terminal'], true, "plantilla $k: pantalla final");
}
lanza(fn () => FormulariosWa::definicionLimpia(['titulo' => 'X', 'preguntas' => [['etiqueta' => 'Esta etiqueta es demasiado larga para Meta', 'tipo' => 'texto']]]), 'etiqueta larga', 'caben 20');
lanza(fn () => FormulariosWa::definicionLimpia(['titulo' => 'X', 'preguntas' => [['etiqueta' => 'Color', 'tipo' => 'lista', 'opciones' => 'Rojo']]]), 'lista con una sola opción', 'opciones');
lanza(fn () => FormulariosWa::definicionLimpia(['titulo' => 'X', 'preguntas' => []]), 'sin preguntas', 'al menos una');

echo "== Crear desde plantilla, editar y publicar (Meta simulado)\n";
limpiarSim();
$idContacto = FormulariosWa::crearDesdePlantilla($db, $lineaA, 'contacto', 'Contacto web');
$fC = FormulariosWa::buscar($db, $lA, $idContacto);
ok(str_starts_with($fC['flow_id'], '888') && $fC['estado'] === 'borrador', 'creado como borrador en Meta');
$crear = array_values(array_filter(sim(), fn ($r) => $r['metodo'] === 'POST' && $r['ruta'] === '/v24.0/200/flows'));
igual([count($crear), $crear[0]['cuerpo']['name'] ?? null, $crear[0]['cuerpo']['categories'] ?? null], [1, 'Contacto web', ['CONTACT_US']], 'POST /flows con nombre y categoría');
$jsonEnviado = json_decode((string) $crear[0]['cuerpo']['flow_json'], true);
igual([$jsonEnviado['version'], $jsonEnviado['screens'][0]['id']], [FormulariosWa::VERSION_JSON, 'FORMULARIO'], 'Flow JSON con la versión vigente');
igual(FormulariosWa::erroresDe($fC), [], 'sin errores de validación');
$idCita = FormulariosWa::crearDesdePlantilla($db, $lineaA, 'cita', 'Citas');
$idCsat = FormulariosWa::crearDesdePlantilla($db, $lineaA, 'csat', 'Satisfacción');
igual(FormulariosWa::buscar($db, $lA, $idCita)['categoria'], 'APPOINTMENT_BOOKING', 'plantilla de cita');
igual(FormulariosWa::buscar($db, $lA, $idCsat)['categoria'], 'SURVEY', 'plantilla CSAT');
lanza(fn () => FormulariosWa::crearDesdePlantilla($db, $lineaA, 'noexiste', 'x'), 'plantilla inexistente');

// editor: agregar una pregunta
$def = FormulariosWa::definicion($fC);
$post = ['titulo' => 'Contáctanos', 'intro' => 'Hola', 'boton' => 'Enviar', 'texto_envio' => 'Llena esto 👇', 'boton_envio' => 'Abrir', 'p' => []];
foreach ($def['preguntas'] as $q) {
    $post['p'][] = ['id' => $q['id'], 'tipo' => $q['tipo'], 'etiqueta' => $q['etiqueta'], 'requerida' => $q['requerida'] ? '1' : '', 'ayuda' => $q['ayuda'], 'opciones' => ''];
}
$post['p'][] = ['id' => '', 'tipo' => 'texto', 'etiqueta' => 'Ciudad', 'requerida' => '1', 'ayuda' => '', 'opciones' => ''];
$post['p'][] = ['id' => '', 'tipo' => 'texto', 'etiqueta' => '', 'requerida' => '', 'ayuda' => '', 'opciones' => ''];   // fila vacía: se ignora
$x = FormulariosWa::guardarEditor($db, $lineaA, $idContacto, $post);
igual($x['errores'], [], 'editor guarda en Meta sin errores');
$fC = FormulariosWa::buscar($db, $lA, $idContacto);
igual(array_column(FormulariosWa::definicion($fC)['preguntas'], 'id'), ['nombre', 'correo', 'necesitas', 'ciudad'], 'se agregó la pregunta nueva y la fila vacía no cuenta');
ok(str_contains($fC['flow_json'], '"ciudad"'), 'el Flow JSON guardado tiene la pregunta');
lanza(fn () => FormulariosWa::guardarEditor($db, $lineaA, $idContacto, ['titulo' => 'X', 'p' => [['etiqueta' => 'Una pregunta larguísima que Meta no acepta', 'tipo' => 'texto']]]), 'editor rechaza etiqueta larga', 'caben');

// avanzado: JSON con un error que Meta detecta (id con número)
$malo = '{"version":"7.2","screens":[{"id":"A","title":"x","terminal":true,"success":true,"layout":{"type":"SingleColumnLayout","children":[]}},{"id":"B","terminal":false,"layout":{"children":[]}}]}';
$idAv = FormulariosWa::crearDesdePlantilla($db, $lineaA, 'contacto', 'Para avanzado');
$x = FormulariosWa::guardarAvanzado($db, $lineaA, $idAv, $malo);
igual($x['errores'], [], 'avanzado válido para Meta');
$fAv = FormulariosWa::buscar($db, $lA, $idAv);
igual([$fAv['plantilla'], $fAv['definicion']], ['avanzado', ''], 'modo avanzado deja el editor simple');
lanza(fn () => FormulariosWa::guardarAvanzado($db, $lineaA, $idAv, '{"version":"7.2","screens":[{"id":"A1","terminal":true,"layout":{"children":[]}}]}'), 'avanzado: id con número se rechaza antes de Meta', 'id');
// errores que devuelve Meta (la pantalla "B_" no tiene nada, pero forzamos un id raro directo contra el simulador)
$r = \TuWhatsApp\Meta::deLinea($lineaA)->actualizarFormulario($fAv['flow_id'], '{"version":"7.2","screens":[{"id":"A1","terminal":true,"layout":{"children":[]}}]}');
ok($r['ok'] && count($r['errores']) === 1 && $r['errores'][0]['error'] === 'INVALID_PROPERTY_VALUE', 'Meta devuelve los errores de validación');
ok(str_contains(FormulariosWa::explicarErrores($r['errores'])[0], 'no es válido'), 'errores explicados en español');
$db->prepare('UPDATE formularios SET errores = ? WHERE id = ?')->execute([json_encode($r['errores']), $idAv]);
lanza(fn () => FormulariosWa::publicar($db, $lineaA, $idAv), 'no publica con errores', 'corrige');
FormulariosWa::guardarAvanzado($db, $lineaA, $idAv, $malo);
$vp = FormulariosWa::vistaPrevia($lineaA, FormulariosWa::buscar($db, $lA, $idAv));
ok($vp['ok'] && str_starts_with($vp['url'], 'https://business.facebook.com/'), 'vista previa');
FormulariosWa::borrar($db, $lineaA, $idAv);
igual(FormulariosWa::buscar($db, $lA, $idAv), null, 'borrador borrado');

echo "== Enviar\n";
$cA = Contactos::porTelefono($db, $lA, '593981100001');
limpiarSim();
$r = FormulariosWa::enviar($db, $lineaA, $cA, $fC, 'Llena esto', 'Abrir', 'panel', null);   // borrador: va en modo de prueba
ok($r['ok'], 'un borrador se manda en modo de prueba');
$flowMsg = array_values(array_filter(sim(), fn ($x) => ($x['cuerpo']['interactive']['type'] ?? '') === 'flow'))[0]['cuerpo'] ?? [];
igual($flowMsg['interactive']['action']['parameters']['mode'] ?? null, 'draft', 'borrador: mode=draft');
FormulariosWa::publicar($db, $lineaA, $idContacto);
igual(FormulariosWa::buscar($db, $lA, $idContacto)['estado'], 'publicado', 'publicado');
lanza(fn () => FormulariosWa::guardarEditor($db, $lineaA, $idContacto, $post), 'publicado no se edita', 'copia');
limpiarSim();
$fC = FormulariosWa::buscar($db, $lA, $idContacto);
$r = FormulariosWa::enviar($db, $lineaA, $cA, $fC, 'Llena esto', 'Abrir formulario', 'panel', null);
ok($r['ok'], 'enviado');
$msg = array_values(array_filter(sim(), fn ($x) => ($x['cuerpo']['interactive']['type'] ?? '') === 'flow'))[0]['cuerpo'];
$par = $msg['interactive']['action']['parameters'];
igual([$msg['to'], $par['flow_id'], $par['flow_cta'], $par['flow_action'], $par['flow_action_payload']['screen'], isset($par['mode'])], ['593981100001', $fC['flow_id'], 'Abrir formulario', 'navigate', 'FORMULARIO', false], 'mensaje flow bien armado');
ok(preg_match('/^tuwf_[a-f0-9]{32}$/', $par['flow_token']) === 1, 'flow_token aleatorio nuestro');
igual($db->query("SELECT count(*) FROM formulario_envios WHERE token = '{$par['flow_token']}' AND contacto_id = {$cA['id']}")->fetchColumn(), 1, 'el envío queda registrado');
ok(str_contains((string) $db->query("SELECT texto FROM mensajes WHERE id = {$r['id']}")->fetchColumn(), '📋 Llena esto'), 'queda en el chat');
// ventana de 24 horas
$db->exec("UPDATE contactos SET ultimo_entrante = now() - interval '30 hours' WHERE id = {$cA['id']}");
$r = FormulariosWa::enviar($db, $lineaA, Contactos::buscar($db, $lA, (int) $cA['id']), $fC, 'x', 'y', 'panel');
ok(!$r['ok'] && !empty($r['ventana']), 'ventana cerrada: no se manda');
$db->exec("UPDATE contactos SET ultimo_entrante = now() WHERE id = {$cA['id']}");
// tope de gasto
$db->exec("UPDATE lineas SET tope_mensual = 0 WHERE id = $lA");
$r = FormulariosWa::enviar($db, $lineaA, Contactos::buscar($db, $lA, (int) $cA['id']), $fC, 'x', 'y', 'panel');
ok($r['ok'], 'mensaje de servicio dentro de la ventana es gratis: pasa aunque el tope sea 0');
$db->exec("UPDATE lineas SET tope_mensual = 20 WHERE id = $lA");
// aislamiento al enviar
$cBc = Contactos::buscar($db, $lB, (int) $cB['id']);
$r = FormulariosWa::enviar($db, $lineaB, $cBc, $fC, 'x', 'y', 'panel');
ok(!$r['ok'] && str_contains($r['error'], 'no es de este número'), 'otra empresa no puede mandar mi formulario');
igual(FormulariosWa::buscar($db, $lB, $idContacto), null, 'otra empresa no ve mi formulario');
igual(count(FormulariosWa::lista($db, $lB)), 0, 'su lista está vacía');

echo "== Recibir la respuesta y mapear\n";
FormulariosWa::guardarMapeo($db, $lA, $idContacto, ['destino' => ['nombre' => 'nombre', 'ciudad' => 'campo:ciudad', 'necesitas' => 'notas', 'correo' => 'campo:noexiste'], 'etiqueta' => 'Lead Web', 'etapa' => 'interesado'],
    ['ciudad', 'edad'], ['nombre', 'correo', 'necesitas', 'ciudad']);
igual(FormulariosWa::mapeo(FormulariosWa::buscar($db, $lA, $idContacto))['campos'], ['nombre' => 'nombre', 'ciudad' => 'campo:ciudad', 'necesitas' => 'notas'], 'mapeo guardado (destino inexistente se ignora)');
$wh->procesar(nfm('593981100001', ['respuestas' => ['nombre' => 'María Pérez', 'correo' => 'maria@x.com', 'necesitas' => 'Una cotización', 'ciudad' => 'Quito']]));
$c = Contactos::buscar($db, $lA, (int) $cA['id']);
igual($c['nombre'], 'María Pérez', 'mapeo: nombre del contacto');
igual(Campos::de($c)['ciudad'] ?? null, 'Quito', 'mapeo: campo personalizado');
ok(str_contains($c['notas'], 'necesitas') || str_contains($c['notas'], '¿Qué necesitas?'), 'mapeo: notas') ;
ok(str_contains($c['notas'], 'Una cotización'), 'notas con la respuesta');
ok(str_contains($c['etiquetas'], 'lead web'), 'mapeo: etiqueta');
igual($c['etapa'], 'interesado', 'mapeo: etapa del embudo');
$resp = FormulariosWa::respuestas($db, $lA, $idContacto);
igual(count($resp), 1, 'respuesta guardada');
igual(((array) json_decode($resp[0]['respuestas'], true))['ciudad'], 'Quito', 'respuestas en JSON');
ok(!array_key_exists('flow_token', (array) json_decode($resp[0]['respuestas'], true)), 'el token no se guarda dentro de las respuestas');
igual((int) $db->query("SELECT empresa_id FROM flow_respuestas ORDER BY id DESC LIMIT 1")->fetchColumn(), $eA, 'guarda la empresa');
$tarj = FormulariosWa::tarjetasDeContacto($db, $lA, (int) $cA['id']);
$t = array_values($tarj)[0] ?? null;
ok($t && $t['verificado'] && $t['formulario'] === 'Contacto web' && $t['filas'][0][0] === 'Tu nombre' && $t['filas'][0][1] === 'María Pérez', 'tarjeta legible en el chat');
ok(str_contains((string) $db->query("SELECT texto FROM mensajes WHERE tipo = 'otro' AND contacto_id = {$cA['id']} ORDER BY id DESC LIMIT 1")->fetchColumn(), 'Respondió el formulario «Contacto web»'), 'el mensaje del chat dice qué formulario');
// CSV
$csv = FormulariosWa::exportarCsv($db, $lA, FormulariosWa::buscar($db, $lA, $idContacto));
ok(str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, 'Fecha;Contacto;Teléfono;"Tu nombre"') && str_contains($csv, 'María Pérez') && str_contains($csv, 'Quito'), 'exporta a Excel (CSV)');
// inyección en CSV
$wh->procesar(nfm('593981100001', ['respuestas' => ['nombre' => '=HYPERLINK("http://x")', 'ciudad' => '<b>x</b>']]));
ok(str_contains(FormulariosWa::exportarCsv($db, $lA, FormulariosWa::buscar($db, $lA, $idContacto)), "'=HYPERLINK"), 'CSV: no deja fórmulas');

echo "== Seguridad del token y del tamaño\n";
$antes = $db->query('SELECT count(*) FROM flow_respuestas WHERE verificado')->fetchColumn();
$etq = $db->query("SELECT etiquetas FROM contactos WHERE id = {$cB['id']}")->fetchColumn();
$wh->procesar(nfm('593981100001', ['phone_number_id' => '410', 'token' => 'tuwf_' . str_repeat('0', 32), 'respuestas' => ['nombre' => 'Falso']]));
$wh->procesar(nfm('593981100001', ['phone_number_id' => '410', 'token' => $par['flow_token'], 'respuestas' => ['nombre' => 'Robado']]));   // token de la empresa A usado en la B
$wh->procesar(nfm('593981100001', ['phone_number_id' => '410', 'token' => '', 'respuestas' => ['nombre' => 'Sin token']]));
igual($db->query('SELECT count(*) FROM flow_respuestas WHERE verificado')->fetchColumn(), $antes, 'tokens inventados o de otra empresa no cuentan');
igual($db->query("SELECT count(*) FROM flow_respuestas WHERE linea_id = $lB AND NOT verificado")->fetchColumn(), 3, 'se guardan sin verificar, solo en su número');
$cB2 = Contactos::buscar($db, $lB, (int) $cB['id']);
ok($cB2['nombre'] !== 'Robado' && $cB2['nombre'] !== 'Falso' && $cB2['etapa'] !== 'interesado' && $cB2['etiquetas'] === $etq, 'sin token válido no se cambia el contacto');
igual(count(FormulariosWa::respuestas($db, $lB, $idContacto)), 0, 'la otra empresa no ve respuestas de mi formulario');
// token de otro contacto del mismo número
$wh->procesar(entra('400', '593981100002', 'hola', 'wamid.F9'));
$wh->procesar(nfm('593981100002', ['token' => $par['flow_token'], 'respuestas' => ['nombre' => 'Intruso']]));
ok(Contactos::porTelefono($db, $lA, '593981100002')['nombre'] !== 'Intruso', 'el token de otra persona no sirve');
$wh->procesar(nfm('593981100001', ['crudo' => str_repeat('x', FormulariosWa::MAX_RESPUESTA + 10)]));
ok(str_contains((string) $db->query("SELECT texto FROM mensajes WHERE contacto_id = {$cA['id']} AND direccion = 'entra' ORDER BY id DESC LIMIT 1")->fetchColumn(), 'demasiado grande'), 'respuesta enorme: no se guarda');
$wh->procesar(nfm('593981100001', ['crudo' => 'esto no es json']));
ok(str_contains((string) $db->query("SELECT texto FROM mensajes WHERE contacto_id = {$cA['id']} AND direccion = 'entra' ORDER BY id DESC LIMIT 1")->fetchColumn(), 'no se pudo leer'), 'respuesta ilegible: no revienta');
$limpia = FormulariosWa::limpiarRespuestas(['ok' => 'v', 'malo clave!' => 'x', 'lista' => ['a', 'b'], 'largo' => str_repeat('z', 5000), 'anidado' => ['k' => ['x']]]);
ok(!isset($limpia['malo clave!']) && $limpia['lista'] === ['a', 'b'] && mb_strlen($limpia['largo']) === 2000 && is_array($limpia['anidado']), 'las respuestas se limpian y se limitan');

echo "== CSAT y reportes\n";
FormulariosWa::publicar($db, $lineaA, $idCsat);
$fS = FormulariosWa::buscar($db, $lA, $idCsat);
foreach (['5', '4', '3'] as $n) {
    limpiarSim();
    FormulariosWa::enviar($db, $lineaA, Contactos::buscar($db, $lA, (int) $cA['id']), $fS, '¿Cómo te fue?', 'Calificar', 'panel');
    $wh->procesar(nfm('593981100001', ['respuestas' => ['calificacion' => $n, 'comentario' => 'bien']]));
}
$cs = FormulariosWa::csat($db, $lA, new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 day'));
igual([$cs['n'], $cs['promedio'], $cs['estrellas'][5]], [3, 4.0, 1], 'promedio CSAT');
igual(FormulariosWa::csat($db, $lB, new DateTimeImmutable('-1 day'), new DateTimeImmutable('+1 day'))['n'], 0, 'CSAT aislado por empresa');
ok(str_contains(FormulariosWa::valorLegible(['tipo' => 'calificacion'], '5'), '⭐⭐⭐⭐⭐'), 'estrellas legibles');
igual(FormulariosWa::valorLegible(null, '2026-12-05'), '05/12/2026', 'fecha legible');

echo "== Paso de chatbot\n";
$fid = Flujos::crear($db, $lA, 'Con formulario', 'palabras', 'agendar');
Flujos::guardar($db, $lA, $fid, ['nombre' => 'Con formulario', 'disparador' => 'palabras', 'palabras' => 'agendar', 'activo' => '1', 'paso' => [
    ['id' => 'p1', 'tipo' => 'formulario', 'texto' => 'Te mando el formulario 👇', 'formulario_id' => (string) $idContacto, 'boton' => 'Abrir', 'espera' => '10', 'siguiente' => 'p2'],
    ['id' => 'p2', 'tipo' => 'fin', 'texto' => '¡Gracias por llenar el formulario!'],
]], ['ciudad', 'edad']);
$pasos = Flujos::pasos(Flujos::buscar($db, $lA, $fid));
igual([$pasos[0]['tipo'], $pasos[0]['formulario_id'], $pasos[0]['espera']], ['formulario', $idContacto, 10], 'el paso se guarda');
lanza(fn () => Flujos::limpiarPasos([['id' => 'p1', 'tipo' => 'formulario', 'texto' => 'x']]), 'paso sin formulario (encendido)', 'elige el formulario');
$db->exec("UPDATE flujos SET activo = false WHERE linea_id = $lA AND id <> $fid");
limpiarSim();
$wh->procesar(entra('400', '593981100003', 'quiero agendar', 'wamid.F20'));
$envs = array_values(array_filter(sim(), fn ($x) => ($x['cuerpo']['interactive']['type'] ?? '') === 'flow'));
igual(count($envs), 1, 'el chatbot manda el formulario');
$tok = $envs[0]['cuerpo']['interactive']['action']['parameters']['flow_token'];
$c3 = Contactos::porTelefono($db, $lA, '593981100003');
igual([$c3['flujo_id'], $c3['flujo_paso']], [$fid, 'p1'], 'queda esperando en el paso del formulario');
limpiarSim();
$wh->procesar(entra('400', '593981100003', 'hola?', 'wamid.F21'));
igual(count(array_filter(sim(), fn ($x) => ($x['cuerpo']['interactive']['type'] ?? '') === 'flow')), 1, 'si escribe otra cosa se le vuelve a mandar');
limpiarSim();
$wh->procesar(nfm('593981100003', ['token' => $tok, 'respuestas' => ['nombre' => 'Luis', 'necesitas' => 'Cita', 'ciudad' => 'Loja']]));
$textos = array_map(fn ($x) => $x['cuerpo']['text']['body'] ?? '', array_filter(sim(), fn ($x) => ($x['metodo'] ?? '') === 'POST' && str_ends_with($x['ruta'] ?? '', '/messages')));
ok(in_array('¡Gracias por llenar el formulario!', $textos, true), 'al contestar, el chatbot sigue con el paso siguiente');
igual(Contactos::porTelefono($db, $lA, '593981100003')['flujo_id'], null, 'el chatbot terminó');
// por tiempo
$wh->procesar(entra('400', '593981100004', 'agendar', 'wamid.F22'));
igual(FormulariosWa::procesarVencidos($db), 0, 'todavía no pasó el tiempo');
limpiarSim();
igual(FormulariosWa::procesarVencidos($db, new DateTimeImmutable('+11 minutes')), 1, 'pasó el tiempo: el chatbot sigue');
ok(in_array('¡Gracias por llenar el formulario!', array_map(fn ($x) => $x['cuerpo']['text']['body'] ?? '', sim()), true), 'manda el paso siguiente por tiempo');
igual(FormulariosWa::procesarVencidos($db, new DateTimeImmutable('+12 minutes')), 0, 'no sigue dos veces');

echo "== Deprecar, copiar y sincronizar\n";
$copia = FormulariosWa::copiar($db, $lineaA, $idContacto);
$fCop = FormulariosWa::buscar($db, $lA, $copia);
ok($fCop['estado'] === 'borrador' && $fCop['nombre'] === 'Contacto web (copia)' && $fCop['flow_id'] !== $fC['flow_id'], 'copia del publicado como borrador');
FormulariosWa::deprecar($db, $lineaA, $idContacto);
igual(FormulariosWa::buscar($db, $lA, $idContacto)['estado'], 'obsoleto', 'obsoleto');
$r = FormulariosWa::enviar($db, $lineaA, Contactos::buscar($db, $lA, (int) $cA['id']), FormulariosWa::buscar($db, $lA, $idContacto), 'x', 'y', 'panel');
ok(!$r['ok'] && str_contains($r['error'], 'no se puede mandar'), 'un obsoleto no se manda');
lanza(fn () => FormulariosWa::borrar($db, $lineaA, $idContacto), 'solo se borran borradores', 'borradores');
$db->exec("DELETE FROM formularios WHERE id = $copia");   // quedó en Meta pero no aquí: la sincronización lo trae de vuelta
ok(FormulariosWa::sincronizar($db, $lineaA)['ok'], 'sincroniza');
$imp = $db->query("SELECT * FROM formularios WHERE linea_id = $lA AND flow_id = '{$fCop['flow_id']}'")->fetch();
ok($imp && $imp['plantilla'] === 'importado' && $imp['estado'] === 'borrador', 'trae los que se hicieron fuera');
FormulariosWa::traerContenido($db, $lineaA, (int) $imp['id']);
ok(FormulariosWa::buscar($db, $lA, (int) $imp['id'])['pantalla'] === 'FORMULARIO', 'trae el contenido desde Meta');
igual(count(FormulariosWa::lista($db, $lB)), 0, 'la otra empresa sigue sin ver nada');

echo "\nFormularios: $bien bien, $mal mal\n";
echo $mal === 0 ? "FORMULARIOS: TODO BIEN\n" : "FORMULARIOS: HAY FALLAS\n";
exit($mal === 0 ? 0 : 1);
