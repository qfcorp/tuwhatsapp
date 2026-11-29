<?php
declare(strict_types=1);

/**
 * Pruebas del módulo Diagnóstico de entregas (src/Diagnostico.php) con Meta, Telegram y Push SIMULADOS.
 * Uso: lo corre tests/correr.sh (base nueva, simulador de Meta y de Telegram andando).
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach ([
    'TUWA_LLAVE' => str_repeat('ab', 32),
    'META_GRAPH_URL' => $sim,
    'META_APP_ID' => '2592670637899782',
    'META_APP_SECRET' => 'secreto_de_prueba',
    'META_VERIFY_TOKEN' => 'verifica123',
    'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba',
    'TUWA_PUSH_PRUEBA' => $sim . '/push/',
    'TUWA_TELEGRAM_TOKEN' => '123456:tokenDePruebaDelBotTukanMensajes0123456789',
    'TUWA_TELEGRAM_SECRETO' => 'secreto_telegram_de_prueba_0123456789',
    'TUWA_TELEGRAM_BOT' => 'TukanMensajesBot',
    'TUWA_TELEGRAM_API_URL' => getenv('TG_URL') ?: 'http://127.0.0.1:8094',
] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Contactos, Diagnostico, Empresas, Lineas, Mensajeria, Meta, Push, Webhook, Cifrado};

$bien = 0;
$mal = 0;
function ok(bool $c, string $que): void
{
    global $bien, $mal;
    if ($c) {
        $bien++;
    } else {
        $mal++;
        echo "  FALLA: $que\n";
    }
}
function igual(mixed $a, mixed $b, string $que): void
{
    ok($a === $b, $que . ' (esperaba ' . var_export($b, true) . ', salió ' . var_export($a, true) . ')');
}
$logSim = (string) getenv('SIM_LOG');
function sim(): array
{
    global $logSim;
    return array_map(fn ($l) => json_decode($l, true), file($logSim) ?: []);
}
function limpiarSim(): void
{
    global $logSim;
    file_put_contents($logSim, '');
}
function enviosMeta(?string $para = null): array
{
    return array_values(array_filter(sim(), fn ($r) => ($r['metodo'] ?? '') === 'POST' && preg_match('#/messages$#', (string) $r['ruta'])
        && ($para === null || ($r['cuerpo']['to'] ?? '') === $para)));
}
$tgLog = (string) getenv('TG_LOG');
function tgEnvios(): array
{
    global $tgLog;
    return array_values(array_filter(array_map(fn ($l) => json_decode($l, true), file($tgLog) ?: []), fn ($c) => ($c['metodo'] ?? '') === 'sendMessage'));
}
function tgChat(int $chat): array
{
    return array_values(array_filter(tgEnvios(), fn ($c) => (int) ($c['datos']['chat_id'] ?? 0) === $chat));
}
function pushes(): array
{
    return array_values(array_filter(sim(), fn ($r) => ($r['metodo'] ?? '') === 'PUSH'));
}

$db = db();
$ahora = new DateTimeImmutable();

function webhook(PDO $db, string $pnid, array $value, string $campo = 'messages'): void
{
    (new Webhook($db))->procesar(json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => $campo,
        'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '593900000000', 'phone_number_id' => $pnid]] + $value]]]]]));
}
function estadoWebhook(PDO $db, string $pnid, string $wamid, string $estado, string $para, ?int $ts = null, array $errores = []): void
{
    webhook($db, $pnid, ['statuses' => [['id' => $wamid, 'status' => $estado, 'timestamp' => (string) ($ts ?? time()), 'recipient_id' => $para] + ($errores ? ['errors' => $errores] : [])]]);
}

echo "== Preparación: tres empresas con su número, cada una con su administrador\n";
$crear = function (string $nombre, string $correo) use ($db): int {
    $e = Empresas::crear($db, ['nombre' => $nombre, 'estado' => 'activa', 'admin_correo' => $correo, 'admin_nombre' => 'Admin ' . $nombre, 'max_numeros' => '3', 'max_usuarios' => 5]);
    return (int) $e['empresa_id'];
};
$eA = $crear('Empresa A', 'admin@a.ec');
$eB = $crear('Empresa B', 'admin@b.ec');
$eC = $crear('Empresa C', 'admin@c.ec');
$lA = Lineas::guardarConexion($db, null, ['nombre' => 'Ventas A', 'telefono' => '0990003001', 'phone_number_id' => '3001', 'waba_id' => '3002', 'token' => 'EAAGtokenEmpresaA1234567890'], $eA);
$lB = Lineas::guardarConexion($db, null, ['nombre' => 'Ventas B', 'telefono' => '0990003101', 'phone_number_id' => '3101', 'waba_id' => '3102', 'token' => 'EAAGtokenEmpresaB1234567890'], $eB);
$lC = Lineas::guardarConexion($db, null, ['nombre' => 'Ventas C', 'telefono' => '0990003201', 'phone_number_id' => '3201', 'waba_id' => '3202', 'token' => 'EAAGtokenEmpresaC1234567890'], $eC);
$linea = fn (int $id) => Lineas::buscar($db, $id);
$contacto = function (int $lineaId, string $tel, bool $ventana = true) use ($db): array {
    $c = Contactos::guardar($db, $lineaId, $tel, 'Cliente ' . substr($tel, -4), 'cliente');
    $db->prepare('UPDATE contactos SET ultimo_entrante = ? WHERE id = ?')->execute([$ventana ? date('c') : date('c', time() - 3 * 86400), $c['id']]);
    return Contactos::buscar($db, $lineaId, (int) $c['id']);
};
$uid = fn (string $correo) => (int) $db->query("SELECT id FROM usuarios WHERE correo = " . $db->quote($correo))->fetchColumn();
$msg = fn (int $id) => $db->query('SELECT * FROM mensajes WHERE id = ' . $id)->fetch();
$admA = $uid('admin@a.ec');
$admB = $uid('admin@b.ec');
$admC = $uid('admin@c.ec');

echo "== Mensaje fallido al enviar: el error de Meta sale explicado\n";
limpiarSim();
$cA1 = $contacto($lA, '0981234747');   // el simulador responde 131047 a los números que terminan en 4747
$r = (new Mensajeria($db))->texto($linea($lA), $cA1, 'Hola, ¿sigues interesado?', 'panel', $admA);
ok(!$r['ok'] && !empty($r['id']), 'el envío falla y queda guardado');
$m1 = $msg((int) $r['id']);
igual([$m1['estado'], (int) $m1['error_codigo']], ['fallido', 131047], 'se guarda el número de error de Meta');
ok($m1['fallido_en'] !== null, 'se guarda la hora en que falló');
$f = Diagnostico::fallidos($db, $eA, 7);
igual($f['total'], 1, 'un fallido en los últimos 7 días');
$g = $f['grupos'][0];
igual($g['codigo'], 131047, 'agrupado por el error 131047');
ok(str_contains($g['explicacion'], 'Pasaron más de 24 horas'), 'explicación en palabras simples');
ok(str_contains($g['que_hacer'], 'plantilla'), 'dice qué hacer: usar una plantilla');
ok($g['mensajes'][0]['puede_reintentar'], 'con la ventana abierta se puede reintentar');
// error que no conocemos: se agrupa por su número y se muestra lo que dijo Meta
$cA2 = $contacto($lA, '0981235151');
$r2 = (new Mensajeria($db))->texto($linea($lA), $cA2, 'Otro mensaje', 'panel', $admA);
$f = Diagnostico::fallidos($db, $eA, 7);
igual($f['total'], 2, 'dos fallidos');
$raro = array_values(array_filter($f['grupos'], fn ($x) => $x['codigo'] === 999777))[0] ?? null;
ok($raro && str_contains($raro['explicacion'], 'Detalle raro de Meta') && $raro['que_hacer'] === Meta::QUE_HACER_OTROS, 'error desconocido: muestra lo que dijo Meta y a quién avisar');
// Todos los códigos conocidos tienen explicación y qué hacer
$sinQue = array_filter(array_keys(Meta::ERRORES), fn ($c) => !isset(Meta::QUE_HACER[$c]));
ok(!$sinQue, 'cada error explicado tiene su "qué hacer"' . ($sinQue ? ' (faltan: ' . implode(', ', $sinQue) . ')' : ''));
ok(count(Meta::ERRORES) >= 40 && isset(Meta::ERRORES[131016], Meta::ERRORES[132015], Meta::ERRORES[131042]), 'se agregaron los errores que faltaban');
igual(Meta::claveError(['error' => ['code' => 100, 'error_subcode' => 2388024]]), 2388024, 'si el subcódigo es conocido, ese es el error');
igual(Meta::claveError(['error' => ['code' => 100, 'error_subcode' => 1]]), 100, 'si el subcódigo no es conocido, vale el código');

echo "== Fallo que avisa Meta después (webhook): ruta del mensaje\n";
limpiarSim();
$cA3 = $contacto($lA, '0981230001');
$r3 = (new Mensajeria($db))->texto($linea($lA), $cA3, 'Tu pedido va en camino', 'panel', $admA);
ok($r3['ok'], 'el mensaje sale bien');
$wamid = (string) $msg((int) $r3['id'])['wamid'];
$t0 = time() - 120;
estadoWebhook($db, '3001', $wamid, 'sent', '593981230001', $t0);
estadoWebhook($db, '3001', $wamid, 'delivered', '593981230001', $t0 + 20);
estadoWebhook($db, '3001', $wamid, 'read', '593981230001', $t0 + 50);
$ruta = Diagnostico::ruta($db, $eA, (int) $r3['id']);
$claves = array_column($ruta['pasos'], 'estado', 'clave');
igual($claves, ['creado' => 'hecho', 'enviado' => 'hecho', 'entregado' => 'hecho', 'leido' => 'hecho'], 'ruta: enviado → entregado → leído');
$horas = array_column($ruta['pasos'], 'hora', 'clave');
ok(strtotime((string) $horas['entregado']) === $t0 + 20 && strtotime((string) $horas['leido']) === $t0 + 50, 'cada paso con la hora que dijo Meta');
ok(count($ruta['avisos']) === 3, 'se ven los 3 avisos de Meta de ese mensaje');
// Otro que falla en el camino
$cA4 = $contacto($lA, '0981230002');
$r4 = (new Mensajeria($db))->texto($linea($lA), $cA4, 'Gracias por tu compra', 'panel', $admA);
$wamid4 = (string) $msg((int) $r4['id'])['wamid'];
estadoWebhook($db, '3001', $wamid4, 'sent', '593981230002');
estadoWebhook($db, '3001', $wamid4, 'failed', '593981230002', null, [['code' => 131047, 'title' => 'Re-engagement message', 'message' => 'Re-engagement message']]);
$m4 = $msg((int) $r4['id']);
igual([$m4['estado'], (int) $m4['error_codigo']], ['fallido', 131047], 'el estado "failed" de Meta guarda el número de error');
$ruta = Diagnostico::ruta($db, $eA, (int) $r4['id']);
igual(array_column($ruta['pasos'], 'estado', 'clave'), ['creado' => 'hecho', 'enviado' => 'hecho', 'entregado' => 'omitido', 'leido' => 'omitido', 'fallido' => 'mal'], 'ruta de un fallido: enviado y luego falló');
ok(str_contains($ruta['error']['explicacion'], '24 horas') && $ruta['error']['codigo'] === 131047, 'la ruta explica el error');
igual(Diagnostico::fallidos($db, $eA, 7)['total'], 3, 'ahora son 3 los fallidos');
igual(Diagnostico::fallidos($db, $eA, 30)['grupos'][0]['cuantos'], 2, 'el grupo 131047 junta los dos');
$db->prepare("UPDATE mensajes SET fallido_en = now() - interval '10 days' WHERE id = ?")->execute([$r4['id']]);
igual(Diagnostico::fallidos($db, $eA, 7)['total'], 2, 'los de hace 10 días no salen en 7 días');
igual(Diagnostico::fallidos($db, $eA, 30)['total'], 3, '…pero sí en 30 días');

echo "== Reintentar: sin duplicar, con la ventana y con el tope de gasto\n";
limpiarSim();
$cR = $contacto($lA, '0981237878');   // el simulador falla la primera vez y la segunda sale bien
$rr = (new Mensajeria($db))->texto($linea($lA), $cR, 'Recordatorio de tu cita', 'panel', $admA);
ok(!$rr['ok'], 'primer intento: falla (Meta saturado)');
igual((int) $msg((int) $rr['id'])['error_codigo'], 131016, 'error 131016 guardado');
igual(count(enviosMeta('593981237878')), 1, 'Meta recibió un intento');
$x = Diagnostico::reintentar($db, $eA, (int) $rr['id'], $admA);
ok($x['ok'] && !empty($x['id']), 'el reintento sale bien');
igual(count(enviosMeta('593981237878')), 2, 'Meta recibió el segundo intento');
$orig = $msg((int) $rr['id']);
igual([(int) $orig['reintentado_por'], $orig['estado']], [(int) $x['id'], 'fallido'], 'el original queda ligado a su reintento');
$nuevo = $msg((int) $x['id']);
igual([$nuevo['estado'], (int) $nuevo['reintento_de'], $nuevo['texto'], $nuevo['origen']], ['enviado', (int) $rr['id'], 'Recordatorio de tu cita', 'panel'], 'el reintento es un mensaje nuevo con el mismo texto');
$y = Diagnostico::reintentar($db, $eA, (int) $rr['id'], $admA);
ok(!$y['ok'] && str_contains($y['error'], 'Ya se reintentó'), 'no se puede reintentar dos veces');
igual(count(enviosMeta('593981237878')), 2, 'y no sale un tercer mensaje');
igual((int) $db->query("SELECT count(*) FROM mensajes WHERE reintento_de = {$rr['id']}")->fetchColumn(), 1, 'un solo reintento guardado');
$z = Diagnostico::reintentar($db, $eA, (int) $x['id'], $admA);
ok(!$z['ok'] && str_contains($z['error'], 'no está fallido'), 'un mensaje que salió bien no se reintenta');
// Dos toques seguidos al botón: solo sale uno
$cD = $contacto($lA, '0981230099');
$db->prepare("INSERT INTO mensajes (linea_id, contacto_id, direccion, origen, tipo, texto, estado, error, error_codigo, fallido_en) VALUES (?, ?, 'sale', 'panel', 'texto', 'Doble toque', 'fallido', 'x', 131016, now()) RETURNING id")->execute([$lA, $cD['id']]);
$idD = (int) $db->lastInsertId('mensajes_id_seq');
limpiarSim();
$a1 = Diagnostico::reintentar($db, $eA, $idD, $admA);
$a2 = Diagnostico::reintentar($db, $eA, $idD, $admA);
ok($a1['ok'] && !$a2['ok'] && count(enviosMeta('593981230099')) === 1, 'doble toque: solo sale un mensaje');
// Fuera de las 24 horas: el texto no se puede; la plantilla sí
$cV = $contacto($lA, '0981230055', false);
$ins = $db->prepare("INSERT INTO mensajes (linea_id, contacto_id, direccion, origen, tipo, texto, plantilla, plantilla_datos, categoria, estado, error, error_codigo, fallido_en)
                     VALUES (?, ?, 'sale', 'panel', ?, ?, ?, ?, ?, 'fallido', 'x', 131047, now()) RETURNING id");
$ins->execute([$lA, $cV['id'], 'texto', 'Hola fuera de ventana', null, '[]', 'servicio']);
$idV = (int) $ins->fetchColumn();
$ins->execute([$lA, $cV['id'], 'plantilla', 'Hola Ana, tu plan vence el 5/12.', 'recordatorio_pago (es)', '["Ana","5/12"]', 'utilidad']);
$idP = (int) $ins->fetchColumn();
$v = Diagnostico::reintentar($db, $eA, $idV, $admA);
ok(!$v['ok'] && str_contains($v['error'], '24 horas'), 'texto fuera de las 24 horas: no se reintenta');
igual($msg($idV)['reintento_en'], null, '…y no queda marcado como reintentado');
$fv = Diagnostico::fallidos($db, $eA, 7);
$lista = array_merge(...array_map(fn ($g) => $g['mensajes'], $fv['grupos']));
$pv = array_column($lista, 'puede_reintentar', 'id');
ok($pv[$idV] === false && $pv[$idP] === true, 'la pantalla marca cuáles se pueden reintentar (la plantilla sí)');
limpiarSim();
$p = Diagnostico::reintentar($db, $eA, $idP, $admA);
ok($p['ok'], 'la plantilla se reintenta aunque pasaron más de 24 horas');
$env = enviosMeta('593981230055');
$cuerpoMeta = $env[0]['cuerpo'] ?? [];
igual([$cuerpoMeta['type'] ?? null, $cuerpoMeta['template']['name'] ?? null, $cuerpoMeta['template']['language']['code'] ?? null,
       array_column($cuerpoMeta['template']['components'][0]['parameters'] ?? [], 'text')], ['template', 'recordatorio_pago', 'es', ['Ana', '5/12']], 'sale la misma plantilla con sus mismos datos');
// Tope de gasto: no se salta
$cT = $contacto($lA, '0981230066', false);
$ins->execute([$lA, $cT['id'], 'plantilla', 'Promo', 'promo_octubre (es)', '[]', 'marketing']);
$idT = (int) $ins->fetchColumn();
$db->prepare('UPDATE lineas SET tope_mensual = 0.001 WHERE id = ?')->execute([$lA]);
limpiarSim();
$t = Diagnostico::reintentar($db, $eA, $idT, $admA);
ok(!$t['ok'] && !empty($t['bloqueado']) && str_contains($t['error'], 'tope'), 'con el tope del mes alcanzado, el reintento se frena');
igual(count(enviosMeta('593981230066')), 0, 'no se llama a Meta');
igual($msg($idT)['reintento_en'], null, 'el fallido queda libre para reintentar cuando suban el tope');
$db->prepare('UPDATE lineas SET tope_mensual = 50 WHERE id = ?')->execute([$lA]);
$t = Diagnostico::reintentar($db, $eA, $idT, $admA);
ok($t['ok'], 'al subir el tope, el reintento sale');

echo "== Cada empresa ve solo lo suyo\n";
$cB1 = $contacto($lB, '0981234747');
$rb = (new Mensajeria($db))->texto($linea($lB), $cB1, 'Mensaje de la empresa B', 'panel', $admB);
$cB2 = $contacto($lB, '0981230501');
$rb2 = (new Mensajeria($db))->texto($linea($lB), $cB2, 'Mensaje bueno de B', 'panel', $admB);
$wb = (string) $msg((int) $rb2['id'])['wamid'];
estadoWebhook($db, '3101', $wb, 'sent', '593981230501');
igual(Diagnostico::fallidos($db, $eB, 7)['total'], 1, 'B ve solo su fallido');
ok(Diagnostico::fallidos($db, $eA, 30)['total'] >= 4 && !in_array('Mensaje de la empresa B', array_column(array_merge(...array_map(fn ($g) => $g['mensajes'], Diagnostico::fallidos($db, $eA, 30)['grupos'])), 'texto'), true), 'A no ve el fallido de B');
igual(Diagnostico::ruta($db, $eA, (int) $rb['id']), null, 'A no puede ver la ruta de un mensaje de B');
$ata = Diagnostico::reintentar($db, $eA, (int) $rb['id'], $admA);
ok(!$ata['ok'] && str_contains($ata['error'], 'no existe') && $msg((int) $rb['id'])['reintento_en'] === null, 'A no puede reintentar un mensaje de B');
igual(Diagnostico::reintentar($db, $eB, 999999, $admB)['ok'], false, 'un mensaje que no existe');

echo "== Buscador del registro del webhook\n";
$db->exec('DELETE FROM webhook_log');
foreach (range(1, 30) as $i) {   // 30 mensajes que llegan a la empresa A: 2 páginas
    webhook($db, '3001', ['contacts' => [['profile' => ['name' => 'Cliente'], 'wa_id' => '59398100' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]],
                         'messages' => [['from' => '59398100' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'id' => "wamid.LOG$i", 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => "hola $i"]]]]);
}
estadoWebhook($db, '3001', 'wamid.FALLA1', 'failed', '593987654321', null, [['code' => 131026, 'title' => 'Message undeliverable', 'message' => 'Message undeliverable']]);
estadoWebhook($db, '3001', 'wamid.OK1', 'delivered', '593987654321');
estadoWebhook($db, '3101', 'wamid.DE_B', 'failed', '593987654321', null, [['code' => 131026, 'title' => 'Message undeliverable']]);   // otro cliente de B con el MISMO teléfono
webhook($db, '9999', ['statuses' => [['id' => 'wamid.X', 'status' => 'sent', 'recipient_id' => '593987654321']]]);   // un número que no es de nadie
$b = Diagnostico::buscarRegistro($db, $eA, [], 1);
igual([$b['total'], count($b['filas']), $b['paginas']], [32, Diagnostico::POR_PAGINA, 2], 'sin filtros: 32 avisos de A, paginados');
igual(count(Diagnostico::buscarRegistro($db, $eA, [], 2)['filas']), 7, 'la segunda página trae el resto');
igual(Diagnostico::buscarRegistro($db, $eA, [], 99)['pagina'], 2, 'una página que no existe lleva a la última');
$b = Diagnostico::buscarRegistro($db, $eA, ['telefono' => '0987654321']);
igual($b['total'], 2, 'por teléfono (escrito como 09…): solo los de A, no los de B');
$b = Diagnostico::buscarRegistro($db, $eB, ['telefono' => '593987654321']);
igual([$b['total'], $b['filas'][0]['linea'] ?? ''], [1, 'Ventas B'], 'B encuentra solo el suyo');
$b = Diagnostico::buscarRegistro($db, $eA, ['estado' => 'failed']);
igual([$b['total'], $b['filas'][0]['estado']], [1, 'failed'], 'por estado');
$b = Diagnostico::buscarRegistro($db, $eA, ['error' => 'undeliverable']);
igual($b['total'], 1, 'por texto del error (está dentro del aviso de Meta)');
igual(Diagnostico::buscarRegistro($db, $eA, ['error' => '%'])['total'], 0, 'el % no vale como comodín');
igual(Diagnostico::buscarRegistro($db, $eA, ['error' => "'; DROP TABLE webhook_log; --"])['total'], 0, 'texto raro no rompe nada');
ok((int) $db->query('SELECT count(*) FROM webhook_log')->fetchColumn() > 30, 'la tabla sigue ahí');
$db->exec("UPDATE webhook_log SET recibido = now() - interval '5 days' WHERE cuerpo LIKE '%wamid.LOG1\"%'");
$hoy = date('Y-m-d');
igual(Diagnostico::buscarRegistro($db, $eA, ['desde' => $hoy])['total'], 31, 'desde hoy: sin el de hace 5 días');
igual(Diagnostico::buscarRegistro($db, $eA, ['hasta' => date('Y-m-d', time() - 86400 * 2)])['total'], 1, 'hasta hace 2 días: solo el viejo');
igual(Diagnostico::buscarRegistro($db, $eA, ['desde' => 'no-es-fecha', 'hasta' => '99'])['total'], 32, 'una fecha mal escrita se ignora');
igual(Diagnostico::buscarRegistro($db, $eA, ['solo_error' => '1'])['total'], 1, 'solo los que tuvieron error');
igual(Diagnostico::buscarRegistro($db, $eC, [])['total'], 0, 'C no tiene nada');
$fila = Diagnostico::buscarRegistro($db, $eA, ['estado' => 'failed'])['filas'][0];
ok(str_contains($fila['cuerpo'], "\n") && str_contains($fila['cuerpo'], '131026'), 'el aviso completo sale ordenado');
igual((int) $db->query("SELECT linea_id FROM webhook_log WHERE telefono = '593987654321' AND estado = 'delivered'")->fetchColumn(), $lA, 'cada aviso queda con el número de la empresa');

echo "== Salud del número (con semáforo)\n";
$cosecha = [];
$saludar = function (array $l) use ($db, &$cosecha): array {
    $r = Diagnostico::salud($db, $l);
    $cosecha = array_merge($cosecha, $r['revisiones']);
    return $r;
};
$campos = $logSim . '.campos';
@unlink($campos);
$s = $saludar($linea($lA));
$por = array_column($s['revisiones'], null, 'clave');
igual([$por['token']['color'], $por['suscrita']['color'], $por['campos']['color'], $por['estado']['color'], $por['calidad']['color']], ['verde', 'verde', 'verde', 'verde', 'verde'], 'número sano: todo en verde');
ok($por['fallos']['color'] !== 'verde' && $s['color'] !== 'verde', 'los fallidos de las últimas 24 horas lo ponen en amarillo o rojo');
// token malo
$db->prepare('UPDATE lineas SET token_cifrado = ? WHERE id = ?')->execute([Cifrado::cifrar('token_malo_0000000000000000000'), $lA]);
$s = $saludar($linea($lA));
$por = array_column($s['revisiones'], null, 'clave');
ok($por['token']['color'] === 'rojo' && str_contains($por['token']['que_hacer'], 'token nuevo') && $s['color'] === 'rojo', 'token vencido: rojo y dice cómo arreglarlo');
$db->prepare('UPDATE lineas SET token_cifrado = ? WHERE id = ?')->execute([Cifrado::cifrar('EAAGtokenEmpresaA1234567890'), $lA]);
// webhook no suscrito
$db->prepare("UPDATE lineas SET waba_id = '999' WHERE id = ?")->execute([$lA]);
$s = $saludar($linea($lA));
$por = array_column($s['revisiones'], null, 'clave');
ok($por['suscrita']['color'] === 'rojo' && str_contains($por['suscrita']['detalle'], 'NO está suscrita'), 'webhook sin suscribir: rojo');
$sus = Meta::deLinea($linea($lA))->suscribirApp();
ok($sus['ok'], 'se puede suscribir desde Diagnóstico');
$db->prepare("UPDATE lineas SET waba_id = '' WHERE id = ?")->execute([$lA]);
$por = array_column($saludar($linea($lA))['revisiones'], null, 'clave');
ok($por['suscrita']['color'] === 'rojo' && str_contains($por['suscrita']['que_hacer'], 'WABA'), 'sin WABA ID: rojo y dice dónde ponerlo');
$db->prepare("UPDATE lineas SET waba_id = '3002' WHERE id = ?")->execute([$lA]);
// campos del webhook
file_put_contents($campos, json_encode(['messages']));
$por = array_column($saludar($linea($lA))['revisiones'], null, 'clave');
igual($por['campos']['color'], 'amarillo', 'falta "calls" y no usa llamadas: amarillo');
$db->exec("UPDATE lineas SET llamadas_activo = true WHERE id = $lA");
$por = array_column($saludar($linea($lA))['revisiones'], null, 'clave');
igual($por['campos']['color'], 'rojo', 'falta "calls" y usa llamadas: rojo');
file_put_contents($campos, json_encode(['calls']));
$por = array_column($saludar($linea($lA))['revisiones'], null, 'clave');
igual($por['campos']['color'], 'rojo', 'falta "messages": rojo');
@unlink($campos);
$db->exec("UPDATE lineas SET llamadas_activo = false WHERE id = $lA");
// calidad baja
$lQ = Lineas::guardarConexion($db, null, ['nombre' => 'Calidad baja', 'telefono' => '0990004001', 'phone_number_id' => '4001', 'waba_id' => '4002', 'token' => 'EAAGtokenEmpresaA1234567890'], $eA);
$por = array_column($saludar($linea($lQ))['revisiones'], null, 'clave');
ok($por['calidad']['color'] === 'rojo' && $por['estado']['color'] === 'rojo', 'calidad baja y número marcado: rojo');
$lM = (int) $db->query("INSERT INTO lineas (empresa_id, nombre, phone_number_id) VALUES ($eA, 'Muestra', 'muestra-1') RETURNING id")->fetchColumn();
igual($saludar($linea($lM))['revisiones'][0]['clave'], 'muestra', 'la cuenta de demostración no llama a Meta');
$db->exec("DELETE FROM lineas WHERE id IN ($lQ, $lM)");

echo "== Pico de fallos: un solo aviso por hora (Telegram y Push)\n";
$tgAdminC = 880123;
$db->prepare("UPDATE usuarios SET tg_chat_id = ?, tg_modo = -1, idioma = 'en' WHERE id = ?")->execute([$tgAdminC, $admC]);
$db->prepare('UPDATE usuarios SET tg_chat_id = 880100, tg_modo = -1 WHERE id = ?')->execute([$admA]);   // administrador de OTRA empresa: no debe enterarse
$navegador = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
Push::suscribir($db, $admC, ['endpoint' => $sim . '/push/ok/adminc', 'keys' => ['p256dh' => Push::b64u(Push::publicaCruda($navegador)), 'auth' => Push::b64u(random_bytes(16))]]);
file_put_contents($tgLog, '');
limpiarSim();
$fallaC = function (int $n, DateTimeImmutable $cuando) use ($db, $lC, $linea, $contacto, $admC): void {   // un envío que Meta rechaza (131047)
    static $k = 0;
    for ($i = 0; $i < $n; $i++) {
        $tel = '0981' . str_pad((string) (++$k), 2, '0', STR_PAD_LEFT) . '4747';
        (new Mensajeria($db, $cuando))->texto($linea($lC), $contacto($lC, $tel), 'Hola', 'panel', $admC);
    }
};
$t0 = new DateTimeImmutable();
$fallaC(4, $t0);
igual([count(tgChat($tgAdminC)), count(pushes())], [0, 0], '4 fallidos en 15 minutos: todavía no hay aviso');
igual(Diagnostico::fallosRecientes($db, $lC, $t0), 4, 'se cuentan 4 en los últimos 15 minutos');
$fallaC(1, $t0->modify('+5 seconds'));
igual([count(tgChat($tgAdminC)), count(pushes())], [1, 1], 'al quinto: un aviso por Telegram y uno por Push al administrador');
$tg = tgChat($tgAdminC)[0]['datos'] ?? [];
ok(str_contains((string) ($tg['text'] ?? ''), 'Ventas C') && str_contains((string) ($tg['text'] ?? ''), '5 messages failed in the last 15 minutes')
   && str_contains((string) ($tg['text'] ?? ''), 'More than 24 hours'), 'el aviso va en el idioma del administrador, con el número y la causa que más se repite');
ok(str_contains((string) ($tg['reply_markup']['inline_keyboard'][0][0]['url'] ?? ''), 'r=diagnostico'), 'el aviso trae el botón para abrir Diagnóstico');
igual(count(tgChat(880100)), 0, 'el administrador de otra empresa no recibe nada');
$fallaC(2, $t0->modify('+10 seconds'));
igual([count(tgChat($tgAdminC)), count(pushes())], [1, 1], 'más fallos seguidos: no se repite el aviso');
$fallaC(5, $t0->modify('+30 minutes'));
igual([count(tgChat($tgAdminC)), count(pushes())], [1, 1], 'media hora después: sigue sin repetirse (máximo 1 por hora)');
$fallaC(5, $t0->modify('+2 hours'));
igual([count(tgChat($tgAdminC)), count(pushes())], [2, 2], 'pasada la hora y con otro pico: llega un aviso más');
$fallaC(4, $t0->modify('+6 hours'));
$fallaC(1, $t0->modify('+6 hours 20 minutes'));
igual(count(tgChat($tgAdminC)), 2, 'fallos repartidos en más de 15 minutos no son un pico');
igual(Diagnostico::revisarPico($db, $lC, $t0->modify('+6 hours 20 minutes')), false, 'revisar otra vez no avisa');
igual(count(tgChat(880100)), 0, 'al final, el otro administrador sigue sin recibir nada');

echo "== Las pantallas: se arman y todo está traducido en los 5 idiomas\n";
$faltantes = sys_get_temp_dir() . '/diag_faltantes_' . getmypid() . '.txt';
$render = function (string $pestana, array $vars): string {
    $GLOBALS['__tukan_idioma'] = 'es';
    extract(['pestana' => $pestana, 'dias' => 30, 'picos' => [['linea' => 'Ventas A', 'n' => 6]], 'lineas' => Lineas::todas($GLOBALS['db'], $GLOBALS['eA'])] + $vars);
    ob_start();
    require dirname(__DIR__) . '/app/vistas/diagnostico.php';
    return (string) ob_get_clean();
};
$ruta4 = Diagnostico::ruta($db, $eA, (int) $r4['id']);
$salud = [(int) $lA => ['color' => 'rojo', 'revisiones' => $cosecha, 'numero' => ['limite' => 'TIER_1K']]];
$paginas = [
    'fallidos' => $render('fallidos', ['fallidos' => Diagnostico::fallidos($db, $eA, 30)]),
    'registro' => $render('registro', ['filtros' => ['estado' => 'failed'], 'registro' => Diagnostico::buscarRegistro($db, $eA, [])]),
    'registro vacío' => $render('registro', ['filtros' => [], 'registro' => Diagnostico::buscarRegistro($db, $eC, [])]),
    'mensaje' => $render('mensaje', ['ruta' => $ruta4, 'reintento' => [true, '']]),
    'mensaje reintentado' => $render('mensaje', ['ruta' => Diagnostico::ruta($db, $eA, (int) $rr['id']), 'reintento' => [false, '']]),
    'salud' => $render('salud', ['salud' => $salud]),
    'salud sin revisar' => $render('salud', ['salud' => []]),
    'fallidos vacío' => $render('fallidos', ['fallidos' => Diagnostico::fallidos($db, $eC, 7), 'dias' => 7]),
];
ok(str_contains($paginas['fallidos'], 'Error 131047') && str_contains($paginas['fallidos'], 'Pasaron más de 24 horas') && str_contains($paginas['fallidos'], 'name="accion" value="reintentar"'), 'pantalla de fallidos: error explicado y botón Reintentar');
ok(str_contains($paginas['fallidos'], 'Ya se reintentó') && str_contains($paginas['fallidos'], 'No se puede reintentar'), 'pantalla de fallidos: marca los ya reintentados y los que no se pueden');
ok(!str_contains($paginas['fallidos'], 'Mensaje de la empresa B'), 'la pantalla de A no muestra nada de B');
ok(str_contains($paginas['registro'], 'name="telefono"') && str_contains($paginas['registro'], 'Siguiente') && str_contains($paginas['registro'], 'Ver el aviso completo'), 'buscador con filtros y paginación');
ok(str_contains($paginas['mensaje'], 'Ruta del mensaje') && str_contains($paginas['mensaje'], 'La persona lo leyó'), 'ruta del mensaje');
ok(str_contains($paginas['salud'], 'Suscribir ahora') && str_contains($paginas['salud'], 'Hay un problema'), 'salud: semáforo y botón para suscribir');
foreach (['en', 'fr', 'pt', 'it'] as $idioma) {
    @unlink($faltantes);
    tukan_idioma_config(['faltantes' => $faltantes]);
    $texto = '';
    foreach ($paginas as $nombre => $html) {
        $texto .= tukan_traducir_html($html, $idioma);
    }
    $faltan = array_values(array_filter(array_unique(array_map('trim', is_file($faltantes) ? (file($faltantes) ?: []) : [])),
        fn ($t) => $t !== '' && !str_starts_with($t, 'Meta respondió con un error')));   // lo que dice Meta con un error raro no se traduce
    ok(!$faltan, "idioma $idioma: sin textos sin traducir" . ($faltan ? ' → ' . implode(' | ', array_slice($faltan, 0, getenv('DIAG_TODO') ? 999 : 8)) . (count($faltan) > 8 && !getenv('DIAG_TODO') ? ' … (' . count($faltan) . ')' : '') : ''));
    ok(str_contains($texto, '<html') || strlen($texto) > 1000, "idioma $idioma: la pantalla se traduce");
}
@unlink($faltantes);
tukan_idioma_config(['faltantes' => null]);

echo "\nDiagnóstico: $bien bien, $mal mal\n";
echo $mal === 0 ? "DIAGNOSTICO: TODO BIEN\n" : "DIAGNOSTICO: HAY FALLAS\n";
exit($mal === 0 ? 0 : 1);
