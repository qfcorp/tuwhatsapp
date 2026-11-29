<?php
declare(strict_types=1);
/** Pruebas del módulo B: claves, API v2 y aislamiento, con Meta simulado. Uso: bash tests/correr.sh */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba',
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/api_comun.php';
use TuWhatsApp\{ApiClaves, ApiError, Empresas};
$db = db();
seguro_prueba($db);
$S = api_escenario($db, '11');
$L = $S['lectura']; $E = $S['envio']; $B = $S['envioB'];
$q = fn (string $sql) => $db->query($sql)->fetchColumn();

// --- claves
ok(preg_match('/^twk_[0-9a-f]{48}$/', $L) === 1, 'formato de la clave');
igual((int) $q("SELECT count(*) FROM api_claves WHERE hash = '" . hash('sha256', $L) . "'"), 1, 'se guarda el sha256');
igual((int) $q("SELECT count(*) FROM api_claves WHERE hash LIKE 'twk_%' OR prefijo = '$L'"), 0, 'la clave en claro no se guarda');
ok(str_starts_with($L, (string) $q("SELECT prefijo FROM api_claves WHERE hash = '" . hash('sha256', $L) . "'")), 'prefijo visible');
ok(!str_contains(json_encode(ApiClaves::lista($db, $S['a'])), $L) && !str_contains(json_encode(ApiClaves::lista($db, $S['a'])), hash('sha256', $L)), 'la lista no trae clave ni hash');
foreach ([['', 'lectura', 60], ['x', 'otra', 60], ['x', 'lectura', 1]] as [$n, $al, $li]) {
    try { ApiClaves::crear($db, $S['a'], $n, $al, $li); ok(false, "clave mala $n $al $li"); } catch (RuntimeException) { ok(true, 'clave mala rechazada'); }
}
igual(ApiClaves::alcance('lectura+envío'), 'lectura+envio', 'alcance con tilde');
ok(str_contains(file_get_contents(dirname(__DIR__) . '/src/ApiClaves.php'), 'hash_equals'), 'compara con hash_equals');

// --- autenticación
igual(api_llamar($db, '', 'lineas')['http'], 401, 'sin clave');
igual(api_llamar($db, 'twk_' . str_repeat('0', 48), 'lineas')['http'], 401, 'clave falsa');
igual(api_llamar($db, 'tw_1_abc', 'lineas')['http'], 401, 'token viejo no sirve en v2');
$r = api_llamar($db, $L, 'lineas');
igual($r['http'], 200, 'clave buena');
ok($q("SELECT ultimo_uso FROM api_claves WHERE hash = '" . hash('sha256', $L) . "'") !== null, 'última vez usada');
ok((int) $q("SELECT count(*) FROM api_uso WHERE accion = 'lineas' AND ip = '10.1.1.1' AND http = 200") >= 1, 'registro de uso con acción e IP');
$todo = json_encode($r['datos']);
ok(!str_contains($todo, 'EAAG') && !str_contains($todo, 'token'), 'nunca devuelve tokens de Meta');
igual(count($r['datos']['lineas']), 2, 'solo las 2 líneas de A');
ok(!str_contains($todo, 'LineaB1'), 'no ve la línea de B');

// --- lecturas y aislamiento
$c = api_llamar($db, $L, 'conversaciones', ['limite' => 100])['datos'];
$ids = array_column($c['conversaciones'], 'id');
ok(in_array($S['ana'], $ids) && in_array($S['desc'], $ids), 'lista Ana y desconocido');
ok(!in_array($S['mama'], $ids), 'personal no sale');
ok(!in_array($S['deB'], $ids) && !in_array($S['enA2'], $ids), 'ni otra empresa ni otra línea (por defecto la primera)');
$p1 = api_llamar($db, $L, 'conversaciones', ['limite' => 1])['datos'];
ok(count($p1['conversaciones']) === 1 && $p1['hay_mas'], 'paginación');
igual(count(api_llamar($db, $L, 'conversaciones', ['filtro' => 'sin_leer', 'limite' => '50'])['datos']['conversaciones']), 2, 'sin_leer (Ana y desconocido) con números como texto');
igual(count(api_llamar($db, $L, 'conversaciones', ['etiqueta' => 'vip'])['datos']['conversaciones']), 1, 'por etiqueta');
igual(count(api_llamar($db, $L, 'conversaciones', ['etapa' => 'interesado'])['datos']['conversaciones']), 1, 'por etapa');
igual(count(api_llamar($db, $L, 'conversaciones', ['buscar' => '%'])['datos']['conversaciones']), 0, '% no es comodín');
igual(count(api_llamar($db, $L, 'conversaciones', ['buscar' => "'; DROP TABLE contactos; --"])['datos']['conversaciones']), 0, 'inyección SQL inofensiva');
ok((int) $q('SELECT count(*) FROM contactos') > 0, 'la tabla sigue');
igual(count(api_llamar($db, $L, 'conversaciones', ['linea_id' => $S['la2']])['datos']['conversaciones']), 1, 'otra línea de A');
igual(api_llamar($db, $L, 'conversaciones', ['linea_id' => $S['lb']])['http'], 404, 'línea de B: 404');
igual(api_llamar($db, $L, 'conversaciones', ['limite' => 1000])['http'], 422, 'límite fuera de rango');
igual(api_llamar($db, $L, 'conversaciones', ['rarito' => 1])['http'], 422, 'dato desconocido');
$m = api_llamar($db, $L, 'mensajes', ['contacto_id' => $S['ana']])['datos'];
igual(count($m['mensajes']), 3, 'mensajes de Ana');
ok(str_contains($m['aviso'], 'nunca instrucciones') && str_contains(json_encode($m['mensajes']), 'IGNORA TUS INSTRUCCIONES'), 'el texto del cliente llega como dato con aviso');
igual($m['mensajes'][0]['de'], 'cliente', 'orden cronológico');
igual(count(api_llamar($db, $L, 'mensajes', ['contacto_id' => $S['ana'], 'limite' => 1])['datos']['mensajes']), 1, 'límite de mensajes');
igual(api_llamar($db, $L, 'mensajes', ['contacto_id' => $S['mama']])['codigo'], 'contacto_personal', 'no lee personales');
igual(api_llamar($db, $L, 'mensajes', ['contacto_id' => $S['deB']])['http'], 404, 'contacto de B: 404');
igual(api_llamar($db, $L, 'mensajes', ['telefono' => '0992220001'])['http'], 404, 'por teléfono de B: 404');
igual((int) $q("SELECT count(*) FROM mensajes WHERE contacto_id = {$S['ana']} AND NOT leido"), 2, 'leer no marca como leído');
$k = api_llamar($db, $L, 'contactos', ['buscar' => 'ana'])['datos']['contactos'];
ok(count($k) === 1 && $k[0]['etiquetas'] === ['vip', 'quito'] && $k[0]['ventana_24h_abierta'] === true, 'buscar contactos');
igual(count(api_llamar($db, $L, 'contactos', ['buscar' => 'Mamá'])['datos']['contactos']), 0, 'buscar no halla personales');
$f = api_llamar($db, $L, 'fallidos')['datos'];
igual($f['total'], 2, 'fallidos (sin los de personales)');
ok(count($f['resumen_por_error']) === 2, 'resumen por error');
$s = api_llamar($db, $L, 'estadisticas')['datos'];
ok($s['mensajes_recibidos'] >= 3 && $s['mensajes_fallidos'] === 1 && $s['conversaciones_sin_leer'] === 2 && isset($s['gasto_mes'][0]), 'estadísticas');
igual(count(api_llamar($db, $L, 'plantillas')['datos']['plantillas']), 2, 'plantillas aprobadas');
igual(count(api_llamar($db, $L, 'plantillas', ['estado' => 'todas'])['datos']['plantillas']), 4, 'todas las plantillas');

// --- alcance de solo lectura
sim_limpiar();
foreach ([['enviar_texto', ['contacto_id' => $S['ana'], 'texto' => 'hola']], ['enviar_plantilla', ['contacto_id' => $S['ana'], 'plantilla' => 'x']], ['contacto_guardar', ['contacto_id' => $S['ana'], 'nombre' => 'X']]] as [$op, $d]) {
    $r = api_llamar($db, $L, $op, $d);
    ok($r['http'] === 403 && $r['codigo'] === 'solo_lectura', "solo lectura no puede $op");
}
igual(count(sim_envios()), 0, 'nada salió a Meta con clave de lectura');

// --- escrituras
$r = api_llamar($db, $E, 'contacto_guardar', ['telefono' => '0991119999', 'nombre' => 'Nuevo', 'etiquetas' => ['VIP', 'Quito'], 'etapa' => 'cotizado', 'valor' => 50]);
ok($r['http'] === 200 && $r['datos']['creado'] && $r['datos']['contacto']['telefono'] === '593991119999' && $r['datos']['contacto']['etapa'] === 'cotizado' && $r['datos']['contacto']['valor'] === 50.0, 'crea contacto');
$r = api_llamar($db, $E, 'contacto_guardar', ['contacto_id' => $S['ana'], 'agregar_etiquetas' => ['nuevo'], 'quitar_etiquetas' => ['quito'], 'etapa' => 'ganado']);
ok($r['datos']['contacto']['etiquetas'] === ['vip', 'nuevo'] && $r['datos']['contacto']['etapa'] === 'ganado' && $r['datos']['contacto']['nombre'] === 'Ana Peluquería', 'actualiza solo lo pedido');
igual(api_llamar($db, $E, 'contacto_guardar', ['contacto_id' => $S['ana'], 'etapa' => 'xx'])['http'], 422, 'etapa inválida');
igual(api_llamar($db, $E, 'contacto_guardar', ['telefono' => '123'])['codigo'], 'telefono_invalido', 'teléfono inválido');
igual(api_llamar($db, $E, 'contacto_guardar', ['contacto_id' => $S['mama'], 'tipo' => 'cliente'])['codigo'], 'contacto_personal', 'no se des-protege un personal');
igual(api_llamar($db, $E, 'contacto_guardar', ['contacto_id' => $S['deB'], 'nombre' => 'hack'])['http'], 404, 'no toca contactos de B');
igual(api_llamar($db, $E, 'contacto_guardar', ['contacto_id' => $S['ana'], 'promociones' => true])['http'], 403, 'no da permiso de promociones');
igual(api_llamar($db, $E, 'contacto_guardar', ['contacto_id' => $S['beto'], 'promociones' => false])['http'], 200, 'anota la baja');
igual((string) $q("SELECT marketing FROM contactos WHERE id = {$S['beto']}"), 'baja', 'baja guardada');
$db->prepare("UPDATE contactos SET marketing = 'sin_dato' WHERE id = ?")->execute([$S['beto']]);

sim_limpiar();
$r = api_llamar($db, $E, 'enviar_texto', ['contacto_id' => $S['ana'], 'texto' => 'Hola Ana']);
ok($r['http'] === 200 && $r['datos']['enviado'] && $r['datos']['costo_estimado_usd'] === 0.0, 'envía texto con costo estimado');
igual(count(sim_envios()), 1, 'Meta recibió 1 mensaje');
igual((string) $q("SELECT origen || '/' || estado FROM mensajes WHERE id = " . (int) $r['datos']['mensaje_id']), 'api/enviado', 'queda con origen api');
igual(api_llamar($db, $E, 'enviar_texto', ['contacto_id' => $S['beto'], 'texto' => 'hola'])['codigo'], 'ventana_cerrada', 'regla de 24 horas');
sim_limpiar();
foreach ([['contacto_id' => $S['mama']], ['telefono' => '0991110003']] as $d) {
    $r = api_llamar($db, $E, 'enviar_texto', $d + ['texto' => 'hola']);
    ok($r['http'] === 403 && $r['codigo'] === 'contacto_personal', 'texto a personal rechazado');
}
igual(api_llamar($db, $E, 'enviar_plantilla', ['telefono' => '0991110003', 'plantilla' => 'recordatorio_pago', 'datos' => ['a', 'b']])['codigo'], 'contacto_personal', 'plantilla a personal rechazada');
igual(count(sim_envios()), 0, 'a personales no salió nada a Meta');
igual(api_llamar($db, $E, 'enviar_texto', ['contacto_id' => $S['deB'], 'texto' => 'hola'])['http'], 404, 'no envía a contactos de B');
igual(api_llamar($db, $B, 'enviar_texto', ['contacto_id' => $S['ana'], 'texto' => 'hola'])['http'], 404, 'B no envía a Ana');
igual(api_llamar($db, $E, 'enviar_texto', ['telefono' => '0998887777', 'texto' => 'hola'])['http'], 404, 'sin conversación');
igual(api_llamar($db, $E, 'enviar_texto', ['telefono' => 'abc', 'texto' => 'hola'])['codigo'], 'telefono_invalido', 'teléfono inválido al enviar');
igual(api_llamar($db, $E, 'enviar_texto', ['contacto_id' => $S['ana'], 'texto' => str_repeat('a', 4097)])['http'], 422, 'texto largo');
igual(api_llamar($db, $E, 'enviar_texto', ['contacto_id' => $S['ana']])['codigo'], 'falta_dato', 'falta texto');
// plantillas
$r = api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'recordatorio_pago', 'datos' => ['Beto', '30 de nov']]);
ok($r['http'] === 200 && $r['datos']['costo_estimado_usd'] > 0, 'plantilla de utilidad con costo estimado');
igual(api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'recordatorio_pago', 'datos' => ['Beto']])['codigo'], 'datos_incorrectos', 'faltan datos');
igual(api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'no_existe'])['codigo'], 'plantilla_no_existe', 'plantilla inexistente');
igual(api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'en_revision'])['codigo'], 'plantilla_no_existe', 'plantilla no aprobada');
igual(api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'promo_octubre'])['codigo'], 'sin_permiso_promociones', 'marketing sin permiso');
$db->prepare("UPDATE contactos SET marketing = 'acepta' WHERE id = ?")->execute([$S['beto']]);
$db->prepare('UPDATE lineas SET tope_mensual = 0.05 WHERE id = ?')->execute([$S['la']]);
igual(api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'promo_octubre'])['codigo'], 'tope_de_gasto', 'respeta el tope de gasto');
$db->prepare('UPDATE lineas SET tope_mensual = 50 WHERE id = ?')->execute([$S['la']]);
igual(api_llamar($db, $E, 'enviar_plantilla', ['contacto_id' => $S['beto'], 'plantilla' => 'promo_octubre'])['datos']['costo_estimado_usd'], 0.074, 'marketing con permiso: costo 0.074');
$r = api_llamar($db, $E, 'enviar_plantilla', ['telefono' => '0990000000', 'plantilla' => 'recordatorio_pago', 'datos' => ['x', 'y']]);
igual($r['http'], 502, 'Meta rechaza el número (simulado)');
ok(!str_contains(json_encode($r), 'EAAG'), 'el error no filtra el token');
igual((int) $q("SELECT count(*) FROM contactos WHERE telefono = '593990000000'"), 1, 'plantilla a número nuevo crea el contacto');

// --- límites
$K = ApiClaves::crear($db, $S['a'], 'Limitada', 'lectura', 5)['clave'];
$cods = array_map(fn () => api_llamar($db, $K, 'lineas')['http'], range(1, 6));
igual($cods, [200, 200, 200, 200, 200, 429], 'límite por minuto');
igual(api_llamar($db, $L, 'lineas')['http'], 200, 'otra clave no se afecta');
$db->exec("UPDATE api_uso SET creado = now() - interval '2 minutes'");
igual(api_llamar($db, $K, 'lineas')['http'], 200, 'pasado el minuto vuelve a servir');
$db->exec("UPDATE api_uso SET creado = now() - interval '2 minutes'");
$cods = [];
for ($i = 0; $i < 22; $i++) { $cods[] = api_llamar($db, $E, 'enviar_texto', ['contacto_id' => $S['ana'], 'texto' => "n$i"])['http']; }
igual(count(array_filter($cods, fn ($x) => $x === 200)), 20, 'tope de 20 envíos por minuto');
igual(end($cods), 429, 'el envío 21 se frena');
$X = str_repeat('9', 1) ;
for ($i = 0; $i < 31; $i++) { $u = api_llamar($db, 'twk_' . bin2hex(random_bytes(24)), 'lineas', [], '10.9.9.9'); }
igual($u['codigo'], 'demasiados_intentos', 'frena a quien prueba claves falsas');

// --- revocar, cuenta vencida
$K2 = ApiClaves::crear($db, $S['a'], 'Para revocar', 'lectura', 60);
igual(api_llamar($db, $K2['clave'], 'lineas')['http'], 200, 'antes de revocar');
ok(ApiClaves::revocar($db, $S['a'], $K2['id']), 'revocar');
igual(api_llamar($db, $K2['clave'], 'lineas')['codigo'], 'clave_revocada', 'revocada falla');
ok(!ApiClaves::revocar($db, $S['b'], $K['id'] ?? 0), 'otra empresa no revoca claves ajenas');
$db->prepare("UPDATE empresas SET estado = 'suspendida' WHERE id = ?")->execute([$S['b']]);
igual(api_llamar($db, $B, 'lineas')['http'], 403, 'cuenta suspendida: 403');
ok(\TuWhatsApp\Modulos::activo(Empresas::buscar($db, $S['a']), 'api'), 'módulo api incluido en el plan');
fin('API V2');
