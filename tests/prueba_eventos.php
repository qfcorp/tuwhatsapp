<?php
declare(strict_types=1);

/**
 * Módulo E «Avisos a otros sistemas» (webhooks salientes, src/Eventos.php) contra un receptor FALSO local
 * (tests/eventos_receptor_falso.php). Para probar se permite 127.0.0.1 con TUWA_EVENTOS_PERMITIR_LOCAL=1 (en producción NO existe).
 * Prueba: firma verificable, cabeceras, enganches reales, reintentos, pausa tras 20 fallos, bloqueo SSRF (también al reintentar y
 * sin seguir redirecciones), aislamiento entre empresas, secreto cifrado y evento de prueba.
 * Uso: bash tests/correr.sh
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba',
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba'] as $k => $v) {
    putenv("$k=$v");
}
putenv('TUWA_EVENTOS_PERMITIR_LOCAL');   // sin la variable: se bloquea todo lo local
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Catalogo, Cifrado, Contactos, Empresas, Eventos, Lineas, Mensajeria, Pedidos, Webhook};

$bien = 0; $mal = 0;
function igual(mixed $a, mixed $b, string $que): void
{
    global $bien, $mal;
    if ($a === $b) { $bien++; echo "  OK    $que\n"; } else { $mal++; echo "  FALLA $que (esperaba " . var_export($b, true) . ', salió ' . var_export($a, true) . ")\n"; }
}
if (!str_contains((string) getenv('TUWA_DB_NAME'), 'prueba') && !str_contains((string) getenv('TUWA_DB_NAME'), 'tuwa_')) exit("Por seguridad, solo en una base de prueba.\n");
$db = db();

// ---- receptor falso
$libre = stream_socket_server('tcp://127.0.0.1:0');
$puerto = (int) (getenv('EV_PUERTO') ?: substr(strrchr(stream_socket_get_name($libre, false), ':'), 1));
fclose($libre);
$dir = sys_get_temp_dir() . '/ev_rx_' . getmypid();
@mkdir($dir);
$log = "$dir/log"; $est = "$dir/estado";
file_put_contents($log, '');
$proc = proc_open(['php', '-S', "127.0.0.1:$puerto", __DIR__ . '/eventos_receptor_falso.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, ['EV_LOG' => $log, 'EV_ESTADO' => $est] + getenv());
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $puerto); $i++) usleep(100000);
$rx = "http://127.0.0.1:$puerto";
$recibidos = function () use ($log): array { return array_map(fn ($l) => json_decode($l, true), array_values(array_filter(explode("\n", (string) file_get_contents($log))))); };
$limpiar = function () use ($log, $est): void { file_put_contents($log, ''); @unlink($est); };
$verifica = function (array $r, string $secreto): bool {   // lo que haría el sistema que recibe
    if (!preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', (string) ($r['cab']['x-tukan-signature'] ?? ''), $m)) return false;
    return hash_equals(hash_hmac('sha256', $m[1] . '.' . $r['cuerpo'], $secreto), $m[2]) && abs(time() - (int) $m[1]) < 60;
};
$cuerpoMeta = fn (array $value, string $campo = 'messages') => json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '200', 'changes' => [['field' => $campo, 'value' => $value]]]]]);

echo "== SSRF: sin la variable de pruebas se bloquea todo lo interno\n";
foreach (['http://127.0.0.1/x' => 'http', 'https://127.0.0.1/x' => 'loopback', 'https://localhost/x' => 'localhost', 'https://10.0.0.5/x' => '10/8', 'https://192.168.1.10/x' => '192.168',
          'https://172.16.0.1/x' => '172.16', 'https://169.254.169.254/latest/meta-data' => 'metadata', 'https://[::1]/x' => '::1', 'https://[::ffff:127.0.0.1]/x' => 'v4 en v6',
          'https://[fe80::1]/x' => 'link-local v6', 'https://[fd00:ec2::254]/x' => 'metadata v6', 'https://100.64.0.1/x' => 'CGNAT', 'https://0.0.0.0/x' => '0.0.0.0',
          'https://usuario:clave@8.8.8.8/x' => 'con usuario', 'ftp://8.8.8.8/x' => 'ftp', 'file:///etc/passwd' => 'file', 'https://8.8.8.8.nip.invalid/x' => 'no existe'] as $u => $que) {
    try { Eventos::revisarUrl($u); $r = 'permitida'; } catch (RuntimeException $e) { $r = 'bloqueada'; }
    igual($r, 'bloqueada', "se bloquea: $que");
}
igual(Eventos::ipPublica('8.8.8.8'), true, 'una IP pública pasa');
igual(Eventos::ipPublica('2606:4700:4700::1111'), true, 'una IPv6 pública pasa');
igual(Eventos::revisarUrl('https://8.8.8.8/hook')['ip'], '8.8.8.8', 'https a IP pública: se revisa bien');

echo "== Destinos: crear, secreto cifrado, límites\n";
$tag = bin2hex(random_bytes(3));
$mkEmpresa = function (string $n, string $pnid) use ($db, $tag): array {
    $e = Empresas::crear($db, ['nombre' => "$n $tag", 'estado' => 'activa', 'admin_correo' => strtolower($n) . "$tag@ev.ec", 'admin_nombre' => 'Dueño'])['empresa_id'];
    $lid = Lineas::guardarConexion($db, null, ['nombre' => $n, 'telefono' => '099' . random_int(1000000, 9999999), 'phone_number_id' => $pnid, 'waba_id' => '200', 'token' => 'EAAGtokenEventos1234567890'], $e);
    return [$e, $lid, Lineas::buscar($db, $lid)];
};
[$eA, $lidA, $lineaA] = $mkEmpresa('Alfa', '7' . random_int(10000, 99999));
[$eB, $lidB, $lineaB] = $mkEmpresa('Beta', '8' . random_int(10000, 99999));
try { Eventos::crear($db, $eA, 'Local', "$rx/hook", ['mensaje_recibido']); $r = 'creado'; } catch (RuntimeException $e) { $r = 'bloqueado'; }
igual($r, 'bloqueado', 'sin la variable de pruebas no se puede crear un destino local');
putenv('TUWA_EVENTOS_PERMITIR_LOCAL=1');
try { Eventos::crear($db, $eA, '', "$rx/hook", ['mensaje_recibido']); $r = 'creado'; } catch (RuntimeException $e) { $r = 'error'; }
igual($r, 'error', 'sin nombre no se crea');
try { Eventos::crear($db, $eA, 'X', "$rx/hook", []); $r = 'creado'; } catch (RuntimeException $e) { $r = 'error'; }
igual($r, 'error', 'sin ningún aviso elegido no se crea');
$todos = array_keys(Eventos::EVENTOS);
$dA = Eventos::crear($db, $eA, 'Make alfa', "$rx/hook", $todos);
$dB = Eventos::crear($db, $eB, 'Zapier beta', "$rx/hook", ['mensaje_recibido', 'pedido_pagado']);
igual(str_starts_with($dA['secreto'], 'whsec_') && strlen($dA['secreto']) >= 40, true, 'secreto generado largo');
$fila = $db->query('SELECT secreto_cifrado, eventos FROM eventos_destinos WHERE id = ' . $dA['id'])->fetch();
igual(str_contains($fila['secreto_cifrado'], $dA['secreto']) || $fila['secreto_cifrado'] === $dA['secreto'], false, 'el secreto NO queda en claro en la base');
igual(Cifrado::descifrar($fila['secreto_cifrado']), $dA['secreto'], 'el secreto se guarda cifrado y se puede leer');
igual(isset(Eventos::destinos($db, $eA)[0]['secreto_cifrado']), false, 'la lista de destinos no trae el secreto');
igual(count(Eventos::destinos($db, $eB)), 1, 'cada empresa ve solo sus destinos');
igual(Eventos::destino($db, $eB, $dA['id']), null, 'una empresa no puede abrir el destino de otra');
igual(Eventos::limpiarEventos(['mensaje_recibido', 'hackeo', 'llamada']), ['mensaje_recibido', 'llamada'], 'solo avisos conocidos');

echo "== Evento de prueba y firma\n";
$limpiar();
$r = Eventos::prueba($db, $eA, $dA['id']);
igual($r['ok'], true, 'la prueba sale bien');
$rec = $recibidos();
igual(count($rec), 1, 'el receptor recibió 1 aviso');
igual($rec[0]['cab']['x-tukan-event'] ?? '', 'prueba', 'cabecera X-Tukan-Event');
igual(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) ($rec[0]['cab']['x-tukan-delivery'] ?? '')), 1, 'cabecera X-Tukan-Delivery (id único)');
igual($verifica($rec[0], $dA['secreto']), true, 'la firma t=...,v1=... se verifica con el secreto');
igual($verifica($rec[0], 'otro_secreto'), false, 'con otro secreto no verifica');
$cuerpo = json_decode($rec[0]['cuerpo'], true);
igual($cuerpo['evento'] === 'prueba' && $cuerpo['id'] === $rec[0]['cab']['x-tukan-delivery'], true, 'el cuerpo trae evento e id');
igual(str_contains($rec[0]['cuerpo'], 'EAAG') || str_contains($rec[0]['cuerpo'], 'token'), false, 'el cuerpo no lleva tokens de Meta');
igual(str_contains($rec[0]['cuerpo'], $dA['secreto']), false, 'el cuerpo no lleva el secreto');
igual(Eventos::entregas($db, $eA, $dA['id'])[0]['http'], 200, 'queda registrado el estado HTTP');
$ent = Eventos::entregas($db, $eA, $dA['id'])[0];
igual($ent['estado'] === 'ok' && $ent['intentos'] === 1 && $ent['ms'] !== null, true, 'registro: estado, intento y tiempo');

echo "== Enganches reales (mensajes, estados, contacto nuevo, pedido pagado, llamada)\n";
$db->exec('DELETE FROM eventos_entregas');
$limpiar();
$wh = new Webhook($db);
$pnidA = $lineaA['phone_number_id'];
$tel = '5939' . random_int(10000000, 99999999);
$wh->procesar($cuerpoMeta(['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $pnidA], 'contacts' => [['profile' => ['name' => 'Ana'], 'wa_id' => $tel]],
    'messages' => [['from' => $tel, 'id' => 'wamid.EV' . $tag, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hola, quiero precio']]]]));
$out = Eventos::procesar($db);
igual($out['ok'] >= 2, true, 'el trabajador entrega los avisos (recibido + contacto nuevo)');
$tipos = array_map(fn ($x) => $x['cab']['x-tukan-event'], $recibidos());
igual(in_array('mensaje_recibido', $tipos, true) && in_array('contacto_nuevo', $tipos, true), true, 'llegaron mensaje_recibido y contacto_nuevo');
igual(count(array_filter($tipos, fn ($t) => $t === 'mensaje_recibido')), 1, 'solo A recibió su mensaje: el destino de la empresa B no recibe nada de A (1 sola entrega de mensaje_recibido)');
$m = array_values(array_filter($recibidos(), fn ($x) => $x['cab']['x-tukan-event'] === 'mensaje_recibido'))[0];
igual($verifica($m, $dA['secreto']), true, 'firma válida en el mensaje recibido');
$c = json_decode($m['cuerpo'], true);
igual(($c['datos']['mensaje']['texto'] ?? '') === 'Hola, quiero precio' && ($c['datos']['contacto']['telefono'] ?? '') === $tel, true, 'el cuerpo trae el mensaje y el contacto');
igual(array_sum(array_map(fn ($d) => 1, Eventos::entregas($db, $eB, $dB['id']))), 0, 'la empresa B no tiene ninguna entrega de A');
// mensaje enviado + estado entregado
$limpiar();
$contacto = Contactos::porTelefono($db, $lidA, $tel);
$r = (new Mensajeria($db))->texto($lineaA, $contacto, 'Hola Ana', 'panel', null);
igual($r['ok'], true, 'se envía un mensaje');
$wamidSal = (string) $db->query('SELECT wamid FROM mensajes WHERE id = ' . (int) $r['id'])->fetchColumn();
$wh->procesar($cuerpoMeta(['metadata' => ['phone_number_id' => $pnidA], 'statuses' => [['id' => $wamidSal, 'status' => 'delivered', 'timestamp' => (string) time(), 'recipient_id' => $tel]]]));
$wh->procesar($cuerpoMeta(['metadata' => ['phone_number_id' => $pnidA], 'statuses' => [['id' => $wamidSal, 'status' => 'read', 'timestamp' => (string) time(), 'recipient_id' => $tel]]]));
Eventos::procesar($db);
$ev = array_map(fn ($x) => [$x['cab']['x-tukan-event'], json_decode($x['cuerpo'], true)['datos']['mensaje']['estado'] ?? ''], $recibidos());
igual(in_array(['mensaje_enviado', 'enviando'], $ev, true) || in_array(['mensaje_enviado', 'enviado'], $ev, true), true, 'llegó mensaje_enviado');
igual(in_array(['estado_mensaje', 'entregado'], $ev, true) && in_array(['estado_mensaje', 'leido'], $ev, true), true, 'llegaron estado_mensaje entregado y leído');
$wh->procesar($cuerpoMeta(['metadata' => ['phone_number_id' => $pnidA], 'statuses' => [['id' => $wamidSal, 'status' => 'failed', 'timestamp' => (string) time(), 'recipient_id' => $tel, 'errors' => [['code' => 131026, 'title' => 'No entregado']]]]]));
$limpiar();
Eventos::procesar($db);
igual(in_array('fallido', array_map(fn ($x) => json_decode($x['cuerpo'], true)['datos']['mensaje']['estado'] ?? '', $recibidos()), true), true, 'estado_mensaje fallido');
// pedido pagado
$limpiar();
$prod = Catalogo::guardar($db, $lidA, ['nombre' => 'Camisa', 'precio' => '20', 'stock' => '', 'activo' => '1']);
$car = Pedidos::agregar($db, $lineaA, (int) $contacto['id'], $prod, 2);
Pedidos::cambiarEstado($db, $lineaA, (int) $car['id'], 'pagado');
Eventos::procesar($db);
$pp = array_values(array_filter($recibidos(), fn ($x) => $x['cab']['x-tukan-event'] === 'pedido_pagado'));
igual(count($pp), 1, 'pedido_pagado llegó una vez');
$pc = json_decode($pp[0]['cuerpo'] ?? '{}', true);
igual(($pc['datos']['pedido']['estado'] ?? '') === 'pagado' && ($pc['datos']['pedido']['items'][0]['nombre'] ?? '') === 'Camisa', true, 'trae el pedido con sus productos');
Pedidos::cambiarEstado($db, $lineaA, (int) $car['id'], 'enviado');
igual((int) $db->query("SELECT count(*) FROM eventos_entregas WHERE evento = 'pedido_pagado'")->fetchColumn(), 1, 'pasar a enviado no vuelve a avisar pagado');
// llamada
$db->prepare("INSERT INTO llamadas (linea_id, contacto_id, call_id, direccion, estado) VALUES (?, ?, 'wacid.EV1', 'entra', 'sonando')")->execute([$lidA, $contacto['id']]);
$llId = (int) $db->query("SELECT id FROM llamadas WHERE call_id = 'wacid.EV1'")->fetchColumn();
$limpiar();
Eventos::emitir($db, $lineaA, 'llamada', ['llamada_id' => $llId]);
Eventos::procesar($db);
igual(array_map(fn ($x) => $x['cab']['x-tukan-event'], $recibidos()), ['llamada'], 'llamada llegó');
// un destino que no pidió el aviso no lo recibe: B solo pidió mensaje_recibido y pedido_pagado
igual((int) $db->query("SELECT count(*) FROM eventos_entregas WHERE destino_id = {$dB['id']}")->fetchColumn(), 0, 'B no recibió nada de A');
// formulario_respondido (lo llamará el módulo C) también funciona y no deja pasar secretos
$limpiar();
Eventos::emitir($db, $lineaA, 'formulario_respondido', ['respuestas' => ['nombre' => 'Ana', 'token' => 'NO', 'clave_x' => 'NO']]);
Eventos::procesar($db);
$fr = $recibidos();
igual(count($fr) === 1 && !str_contains($fr[0]['cuerpo'], '"NO"') && str_contains($fr[0]['cuerpo'], 'Ana'), true, 'formulario_respondido sale sin campos que parezcan secretos');
// emitir nunca rompe: línea rara, evento raro
Eventos::emitir($db, [], 'mensaje_recibido', []);
Eventos::emitir($db, $lineaA, 'inventado', []);
igual(true, true, 'emitir con datos raros no lanza error');

echo "== Aislamiento entre empresas (B recibe lo suyo)\n";
$limpiar();
$telB = '5939' . random_int(10000000, 99999999);
$wh->procesar($cuerpoMeta(['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $lineaB['phone_number_id']], 'contacts' => [['profile' => ['name' => 'Beto'], 'wa_id' => $telB]],
    'messages' => [['from' => $telB, 'id' => 'wamid.EB' . $tag, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hola desde B']]]]));
Eventos::procesar($db);
$rb = array_values(array_filter($recibidos(), fn ($x) => $x['cab']['x-tukan-event'] === 'mensaje_recibido'));
igual(count($rb), 1, 'B recibe 1 mensaje_recibido');
igual($verifica($rb[0], $dB['secreto']) && !$verifica($rb[0], $dA['secreto']), true, 'firmado con el secreto de B, no con el de A');
igual(Eventos::reenviar($db, $eA, (int) $db->query("SELECT id FROM eventos_entregas WHERE destino_id = {$dB['id']} LIMIT 1")->fetchColumn()), false, 'A no puede reenviar una entrega de B');
igual(count(Eventos::entregas($db, $eA, $dB['id'])), 0, 'A no ve las entregas de B');
Eventos::activar($db, $eA, $dB['id'], false);
igual((bool) $db->query("SELECT activo FROM eventos_destinos WHERE id = {$dB['id']}")->fetchColumn(), true, 'A no puede pausar el destino de B');

echo "== Reintentos con espera creciente\n";
$db->exec('DELETE FROM eventos_entregas');
$limpiar();
file_put_contents($est, '500');
Eventos::emitir($db, $lineaA, 'llamada', ['llamada_id' => $llId]);
$eid = (int) $db->query('SELECT id FROM eventos_entregas ORDER BY id DESC LIMIT 1')->fetchColumn();
$esperas = [];
for ($i = 1; $i <= 5; $i++) {
    $db->prepare('UPDATE eventos_entregas SET proximo = now() - interval \'1 second\' WHERE id = ? AND estado = \'pendiente\'')->execute([$eid]);
    Eventos::procesar($db);
    $f = $db->query("SELECT estado, intentos, http, error, round(extract(epoch FROM (proximo - now())) / 60) AS min FROM eventos_entregas WHERE id = $eid")->fetch();
    $esperas[] = [$f['estado'], (int) $f['intentos'], (int) $f['min']];
}
igual($esperas[0], ['pendiente', 1, 1], 'tras el intento 1: espera 1 minuto');
igual($esperas[1], ['pendiente', 2, 5], 'tras el intento 2: espera 5 minutos');
igual($esperas[2], ['pendiente', 3, 30], 'tras el intento 3: espera 30 minutos');
igual($esperas[3][0] === 'pendiente' && $esperas[3][1] === 4 && $esperas[3][2] >= 100, true, 'tras el intento 4: espera larga');
igual([$esperas[4][0], $esperas[4][1]], ['fallido', 5], 'al 5.º intento queda fallido (máximo 5)');
igual(count($recibidos()), 5, 'el receptor vio exactamente 5 intentos');
$u = $recibidos();
igual(count(array_unique(array_map(fn ($x) => $x['cab']['x-tukan-delivery'], $u))), 1, 'todos los intentos llevan el mismo X-Tukan-Delivery');
igual(Eventos::entregas($db, $eA, $dA['id'])[0]['http'], 500, 'se ve el estado HTTP del error');
// "Reenviar" y que esta vez salga bien
unlink($est);
$limpiar();
igual(Eventos::reenviar($db, $eA, $eid), true, 'Reenviar vuelve a poner en cola');
Eventos::procesar($db);
igual((string) $db->query("SELECT estado FROM eventos_entregas WHERE id = $eid")->fetchColumn(), 'ok', 'tras reenviar, con el receptor sano, se entrega');
// un aviso que llega a tiempo reinicia los fallos seguidos
igual((int) $db->query("SELECT fallos_seguidos FROM eventos_destinos WHERE id = {$dA['id']}")->fetchColumn(), 0, 'un éxito reinicia los fallos seguidos');

echo "== Pausa automática tras 20 fallos seguidos (y aviso)\n";
$db->exec('DELETE FROM eventos_entregas');
$limpiar();
file_put_contents($est, '503');
$admins = $db->query("SELECT count(*) FROM usuarios WHERE empresa_id = $eA AND rol = 'admin'")->fetchColumn();
for ($i = 0; $i < 25; $i++) { Eventos::emitir($db, $lineaA, 'llamada', ['llamada_id' => $llId]); }
Eventos::procesar($db, 200);
$d = $db->query("SELECT activo, fallos_seguidos, pausado_motivo FROM eventos_destinos WHERE id = {$dA['id']}")->fetch();
igual((bool) $d['activo'], false, 'el destino queda en pausa');
igual((int) $d['fallos_seguidos'], 20, 'a los 20 fallos seguidos');
igual(str_contains($d['pausado_motivo'], '20 fallos'), true, 'dice por qué se pausó');
igual(count($recibidos()), 20, 'no se siguió intentando después de pausar');
igual((int) $db->query("SELECT count(*) FROM eventos_entregas WHERE estado = 'pendiente'")->fetchColumn(), 0, 'los avisos pendientes de un destino pausado se cancelan');
$limpiar();
Eventos::emitir($db, $lineaA, 'llamada', ['llamada_id' => $llId]);
igual((int) $db->query("SELECT count(*) FROM eventos_entregas WHERE estado = 'pendiente'")->fetchColumn(), 0, 'un destino en pausa no recibe avisos nuevos');
unlink($est);
Eventos::activar($db, $eA, $dA['id'], true);
igual((int) $db->query("SELECT fallos_seguidos FROM eventos_destinos WHERE id = {$dA['id']}")->fetchColumn(), 0, 'al activar se reinician los fallos');

echo "== SSRF al entregar: DNS cambiado, redirecciones, destino interno\n";
$db->exec('DELETE FROM eventos_entregas');
$limpiar();
// redirección: no se sigue
$d3 = Eventos::crear($db, $eA, 'Redirige', "$rx/redir", ['llamada']);
$db->prepare("UPDATE eventos_destinos SET eventos = 'llamada' WHERE id = ?")->execute([$d3['id']]);
Eventos::activar($db, $eA, $dA['id'], false);   // solo queda el de redirección
Eventos::emitir($db, $lineaA, 'llamada', ['llamada_id' => $llId]);
Eventos::procesar($db);
$rr = $recibidos();
igual(count($rr), 1, 'la redirección 302 NO se sigue (1 sola petición)');
igual(str_contains((string) $db->query("SELECT error FROM eventos_entregas ORDER BY id DESC LIMIT 1")->fetchColumn(), 'redirección'), true, 'se anota que respondió con redirección');
// al reintentar se vuelve a revisar: si la variable de pruebas desaparece (= producción), el destino local se bloquea
$limpiar();
$db->prepare("UPDATE eventos_entregas SET estado = 'pendiente', proximo = now() - interval '1 second', intentos = 1 WHERE destino_id = ?")->execute([$d3['id']]);
putenv('TUWA_EVENTOS_PERMITIR_LOCAL');
Eventos::procesar($db);
igual(count($recibidos()), 0, 'al reintentar se revisa otra vez y la IP interna se bloquea: no sale ninguna petición');
igual((string) $db->query("SELECT error FROM eventos_entregas WHERE destino_id = {$d3['id']} ORDER BY id DESC LIMIT 1")->fetchColumn() !== '', true, 'queda anotado el motivo del bloqueo');
try { Eventos::prueba($db, $eA, $d3['id']); $r = 'ok'; } catch (\Throwable $e) { $r = 'error'; }
igual(count($recibidos()), 0, 'el botón de prueba tampoco llega a una red interna');
putenv('TUWA_EVENTOS_PERMITIR_LOCAL=1');

echo "== Módulo y límites\n";
for ($i = 0; $i < 12; $i++) { try { Eventos::crear($db, $eB, "D$i", "$rx/x$i", ['llamada']); } catch (RuntimeException $e) { break; } }
igual(count(Eventos::destinos($db, $eB)), Eventos::MAX_DESTINOS, 'máximo de destinos por empresa');
Eventos::borrar($db, $eA, $dB['id']);
igual(Eventos::destino($db, $eB, $dB['id']) !== null, true, 'A no puede borrar el destino de B');
Eventos::borrar($db, $eB, $dB['id']);
igual(Eventos::destino($db, $eB, $dB['id']), null, 'B borra su destino');
$sec2 = Eventos::secretoNuevo($db, $eA, $dA['id']);
igual($sec2 !== $dA['secreto'] && Cifrado::descifrar((string) $db->query("SELECT secreto_cifrado FROM eventos_destinos WHERE id = {$dA['id']}")->fetchColumn()) === $sec2, true, 'clave secreta nueva');

proc_terminate($proc);
array_map('unlink', glob("$dir/*") ?: []); @rmdir($dir);
echo "\nEVENTOS: " . ($mal === 0 ? "TODO BIEN ($bien pruebas)" : "FALLA ($mal de " . ($bien + $mal) . ')') . "\n";
exit($mal === 0 ? 0 : 1);
