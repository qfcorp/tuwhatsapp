<?php
declare(strict_types=1);

/**
 * (6 dic 2026, recarga_ia) RECARGA DE IA (src/RecargaIa.php): si se acaba la IA del mes, el administrador paga una recarga con tarjeta
 * (Panel Tukán Central SIMULADO con PagosCentral::$transporte: nunca se llama al Panel ni a Plux de verdad) y la IA sigue ese mes.
 * Revisa: módulo en el plan, tope con recargas, pago con tarjeta (pendiente → pagada una sola vez, rechazada, intento reemplazado
 * que igual se paga), máximo del mes, demo / muestra / sin módulo / cuenta Tukán, el guardián de gasto (bloquea al tope y deja
 * seguir tras recargar), las operaciones v2 «recarga_ia» y «confirmar_pago_ia» (firmadas como el Panel, idempotentes), ia_uso,
 * los datos del cliente y la migración del schema (pone recarga_ia una sola vez a las cuentas con IA).
 * Uso: bash tests/correr.sh (en una base de prueba limpia).
 */
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'TUWA_URL' => 'https://whatsapp.ejemplo.com', 'TUKAN_IA_ENV' => '/no/existe',
          'TUKAN_IA_CLAVE' => 'sk-ant-prueba-buena-0123456789', 'TUKAN_CENTRAL_ID' => 'tuwhatsapp', 'TUKAN_CENTRAL_SECRET' => str_repeat('c3', 32),
          'TUKAN_CENTRAL_URL' => 'https://panel.ejemplo.com'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/src/tukan_ia.php';

use TuWhatsApp\{Asistente, Empresas, Modulos, PagosCentral, RecargaIa, TukanCentralV2};

$bien = 0; $mal = 0;
function igual(mixed $a, mixed $b, string $que): void
{
    global $bien, $mal;
    if ($a === $b) { $bien++; echo "  OK    $que\n"; } else { $mal++; echo "  FALLA $que (esperaba " . var_export($b, true) . ', salió ' . var_export($a, true) . ")\n"; }
}
function ok(bool $c, string $que): void { igual($c, true, $que); }
function falla(callable $f, string $contiene, string $que): void
{
    try {
        $f();
        ok(false, "$que (no dio error)");
    } catch (\Throwable $e) {
        ok(str_contains($e->getMessage(), $contiene), "$que (" . $e->getMessage() . ')');
    }
}
$db = db();
$base = (string) $db->query('SELECT current_database()')->fetchColumn();
if (!str_contains($base, 'prueba') && $base !== (string) getenv('TUWA_DB_PRUEBA')) {   // correr.sh exporta TUWA_DB_PRUEBA (la base que acaba de crear)
    exit("Por seguridad, estas pruebas solo corren en una base de prueba.\n");
}
$mes = date('Y-m');
$tag = bin2hex(random_bytes(3));

// ---- Panel Tukán Central SIMULADO (plux_api.php): crear cobro y estado de los cobros de cada cuenta
$cobros = [];      // id => ['cliente' => id, 'estado' => ..., 'referencia' => ...]
$pedidos = [];
$panelCae = false;
PagosCentral::$transporte = function (string $url, array $cab, string $cuerpo, int $tiempo) use (&$cobros, &$pedidos, &$panelCae): array {
    $j = json_decode($cuerpo, true);
    $pedidos[] = $j;
    if ($panelCae) {
        return [0, ''];
    }
    if (($j['accion'] ?? '') === 'crear') {
        $id = 7000 + count($cobros) + 1;
        $cobros[$id] = ['cliente' => (string) $j['cliente_id'], 'estado' => 'pendiente', 'referencia' => (string) $j['referencia']];
        return [200, json_encode(['ok' => true, 'cobro' => ['id' => $id, 'estado' => 'pendiente', 'url_pago' => "https://pagos.ejemplo.com/p/$id"]])];
    }
    if (($j['accion'] ?? '') === 'estado') {
        $lista = [];
        foreach ($cobros as $id => $c) {
            if ($c['cliente'] === (string) $j['cliente_id']) {
                $lista[] = ['id' => $id, 'tipo' => 'cobro', 'estado' => $c['estado'], 'referencia' => $c['referencia']];
            }
        }
        return [200, json_encode(['ok' => true, 'activo' => true, 'cobros' => $lista])];
    }
    return [400, json_encode(['ok' => false, 'error' => 'acción desconocida'])];
};

$crear = function (string $nombre, string $estado = 'activa', string $plan = 'todo_ia') use ($db, $tag): int {
    $id = Empresas::crear($db, ['nombre' => "$nombre $tag", 'estado' => $estado, 'vence' => date('Y-m-d', strtotime('+30 days')),
                                'admin_correo' => strtolower(str_replace(' ', '', $nombre)) . "$tag@cliente.ec", 'admin_nombre' => 'Dueña ' . $nombre])['empresa_id'];
    Modulos::aplicarPlan($db, $id, $plan);
    return $id;
};
$emp = fn (int $id) => Empresas::buscar($db, $id);
$usuario = fn (int $id) => $db->query("SELECT * FROM usuarios WHERE empresa_id = $id ORDER BY id LIMIT 1")->fetch();
$recarga = function (int $id) use ($db): array {
    $st = $db->prepare('SELECT * FROM ia_recargas WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: [];
};

echo "== Módulo «recarga_ia»\n";
ok(isset(Modulos::LISTA['recarga_ia']), 'el módulo existe');
ok(in_array('recarga_ia', Modulos::PLANES['todo_ia'][4], true), 'viene en el plan Todo incluido + IA');
ok(!in_array('recarga_ia', Modulos::PLANES['todo'][4], true), 'no viene en el plan Todo incluido (sin IA)');
$e = $crear('Recarga Uno');
$eTodo = $crear('Sin IA', 'activa', 'todo');
ok(RecargaIa::disponible($emp($e)), 'cuenta con todo_ia: disponible');
ok(!RecargaIa::disponible($emp($eTodo)), 'cuenta con todo: no disponible');

echo "== Tope del mes\n";
igual(RecargaIa::tope($emp($e), $db), 3.0, 'sin recargas, tope = ia_tope (3)');
$db->prepare('UPDATE empresas SET ia_tope = 4.5 WHERE id = ?')->execute([$e]);
igual(RecargaIa::tope($emp($e), $db), 4.5, 'tope = ia_tope que puso Tukán');
$db->prepare('UPDATE empresas SET ia_tope = 3 WHERE id = ?')->execute([$e]);
igual(RecargaIa::tope(null, $db), 3.0, 'sin empresa: 3');
igual(RecargaIa::precio($db), 5.0, 'precio $5');
igual(RecargaIa::paquete($db), 5.0, 'paquete $5');
igual(RecargaIa::maxMes($db), 10, 'máximo 10 al mes');

echo "== Pagar con tarjeta: pendiente, no suma\n";
$r1 = RecargaIa::recargarConTarjeta($emp($e), $usuario($e), 'https://whatsapp.ejemplo.com/?r=cuenta', $db);
ok($r1['id'] > 0 && str_starts_with($r1['url'], 'https://pagos.ejemplo.com/p/'), 'devuelve la página de pago');
$f1 = $recarga($r1['id']);
igual($f1['estado'], 'pendiente', 'queda pendiente');
igual($f1['metodo'], 'plux', 'método plux');
igual($f1['referencia'], 'recarga_ia:' . $r1['id'], 'referencia recarga_ia:<id>');
$cobro1 = (int) $f1['plux_cobro_id'];
ok($cobro1 > 0, 'guarda el cobro del Panel');
$crea = end($pedidos);
ok($crea['accion'] === 'crear' && $crea['plan'] === 'ia_recarga' && (float) $crea['subtotal'] === 5.0 && $crea['cliente_id'] === (string) $e, 'pide al Panel un cobro de $5 (plan ia_recarga)');
igual(RecargaIa::tope($emp($e), $db), 3.0, 'pendiente no suma al tope');

echo "== confirmarPagos\n";
igual(RecargaIa::confirmarPagos($emp($e), $db), ['activadas' => 0, 'fallidas' => 0, 'esperando' => 1], 'sin pagar todavía: esperando');
$cobros[$cobro1]['estado'] = 'pagado';
igual(RecargaIa::confirmarPagos($emp($e), $db), ['activadas' => 1, 'fallidas' => 0, 'esperando' => 0], 'cobro pagado: se activa');
igual($recarga($r1['id'])['estado'], 'pagada', 'queda pagada');
igual(RecargaIa::tope($emp($e), $db), 8.0, 'tope = 3 + 5');
igual(RecargaIa::confirmarPagos($emp($e), $db), ['activadas' => 0, 'fallidas' => 0, 'esperando' => 0], 'confirmar otra vez no hace nada');
igual(RecargaIa::activar($r1['id'], 'otra vez', $e, true, $db), null, 'activar otra vez no suma');
igual(RecargaIa::tope($emp($e), $db), 8.0, 'sigue 8 (no suma doble)');
igual(RecargaIa::recargadoMes($e, null, $db), 5.0, 'recargado del mes: 5');

echo "== Cobro rechazado\n";
$r2 = RecargaIa::recargarConTarjeta($emp($e), $usuario($e), 'https://whatsapp.ejemplo.com/?r=cuenta', $db);
$cobros[(int) $recarga($r2['id'])['plux_cobro_id']]['estado'] = 'rechazado';
igual(RecargaIa::confirmarPagos($emp($e), $db), ['activadas' => 0, 'fallidas' => 1, 'esperando' => 0], 'rechazado: se cierra');
$f2 = $recarga($r2['id']);
ok($f2['estado'] === 'rechazada' && $f2['motivo_rechazo'] === 'La tarjeta no fue aprobada', 'rechazada con motivo');
igual(RecargaIa::tope($emp($e), $db), 8.0, 'rechazada no suma');

echo "== Intento nuevo reemplaza al viejo\n";
$r3 = RecargaIa::recargarConTarjeta($emp($e), $usuario($e), 'https://whatsapp.ejemplo.com/?r=cuenta', $db);
$r4 = RecargaIa::recargarConTarjeta($emp($e), $usuario($e), 'https://whatsapp.ejemplo.com/?r=cuenta', $db);
$f3 = $recarga($r3['id']);
ok($f3['estado'] === 'rechazada' && $f3['motivo_rechazo'] === RecargaIa::MOTIVO_REEMPLAZADA, 'el intento viejo queda reemplazado');
igual($recarga($r4['id'])['estado'], 'pendiente', 'el nuevo queda pendiente');
$cobros[(int) $f3['plux_cobro_id']]['estado'] = 'pagado';   // pagó el enlace viejo igual
$x = RecargaIa::confirmarPagos($emp($e), $db);
igual($x['activadas'], 1, 'el viejo pagado igual se activa');
igual($recarga($r3['id'])['estado'], 'pagada', 'viejo: pagada');
igual(RecargaIa::tope($emp($e), $db), 13.0, 'tope = 3 + 5 + 5');
$cobros[(int) $recarga($r4['id'])['plux_cobro_id']]['estado'] = 'vencido';
RecargaIa::confirmarPagos($emp($e), $db);
igual($recarga($r4['id'])['motivo_rechazo'], 'El enlace de pago venció', 'el nuevo vencido se cierra');

echo "== El Panel no contesta\n";
$r5 = RecargaIa::recargarConTarjeta($emp($e), $usuario($e), 'https://whatsapp.ejemplo.com/?r=cuenta', $db);
$panelCae = true;
igual(RecargaIa::confirmarPagos($emp($e), $db), ['activadas' => 0, 'fallidas' => 0, 'esperando' => 1], 'sin Panel: esperando');
$antes = (int) $db->query("SELECT count(*) FROM ia_recargas WHERE empresa_id = $e")->fetchColumn();
falla(fn () => RecargaIa::recargarConTarjeta($emp($e), $usuario($e), 'https://whatsapp.ejemplo.com/?r=cuenta', $db), 'No se pudo conectar', 'sin Panel no se crea el pago');
igual((int) $db->query("SELECT count(*) FROM ia_recargas WHERE empresa_id = $e")->fetchColumn(), $antes, 'y no queda la recarga apartada');
$panelCae = false;
$cobros[(int) $recarga($r5['id'])['plux_cobro_id']]['estado'] = 'cancelado';
RecargaIa::confirmarPagos($emp($e), $db);
igual($recarga($r5['id'])['estado'], 'rechazada', 'cancelado: se cierra');

echo "== Máximo del mes\n";
$eMax = $crear('Maxima');
$db->exec("UPDATE ajustes SET valor = '2' WHERE clave = 'ia_recargas_max_mes'");
RecargaIa::agregarManual($emp($eMax), 'cortesia', 'Prueba', '', $db);
RecargaIa::agregarManual($emp($eMax), 'transferencia', 'Prueba', 'N° 123', $db);
igual(RecargaIa::tope($emp($eMax), $db), 13.0, 'dos recargas manuales: 3 + 10');
[$puede, $motivo] = RecargaIa::puedeRecargar($emp($eMax), $db);
ok(!$puede && str_contains($motivo, 'máximas'), 'llegó al máximo: no puede');
falla(fn () => RecargaIa::recargarConTarjeta($emp($eMax), $usuario($eMax), 'https://x.ec', $db), 'máximas', 'con tarjeta tampoco');
falla(fn () => RecargaIa::agregarManual($emp($eMax), 'cortesia', 'Prueba', '', $db), 'máximas', 'a mano tampoco');
$db->exec("UPDATE ajustes SET valor = '10' WHERE clave = 'ia_recargas_max_mes'");

echo "== Quién no puede recargar\n";
$eDemo = $crear('Demo', 'demo');
[$puede, $motivo] = RecargaIa::puedeRecargar($emp($eDemo), $db);
ok(!$puede && str_contains($motivo, 'demo'), 'la demo no puede');
$eMuestra = $crear('Muestra');
$db->prepare('UPDATE empresas SET muestra = true WHERE id = ?')->execute([$eMuestra]);
ok(!RecargaIa::puedeRecargar($emp($eMuestra), $db)[0], 'la cuenta de muestra no puede');
[$puede, $motivo] = RecargaIa::puedeRecargar($emp($eTodo), $db);
ok(!$puede && str_contains($motivo, 'no está encendida'), 'sin el módulo no puede');
$eApagado = $crear('Apagado');
$db->prepare("UPDATE empresas SET modulos = replace(modulos, 'recarga_ia', '') WHERE id = ?")->execute([$eApagado]);
ok(Modulos::activo($emp($eApagado), 'ia') && !RecargaIa::puedeRecargar($emp($eApagado), $db)[0], 'con IA pero el módulo apagado: no puede');
falla(fn () => RecargaIa::recargarConTarjeta($emp($eApagado), $usuario($eApagado), 'https://x.ec', $db), 'no está encendida', 'y no crea el pago');
[$puede, $motivo] = RecargaIa::puedeRecargar($emp(Empresas::TUKAN), $db);
ok(!$puede && str_contains($motivo, 'Tukán'), 'la cuenta Tukán no se recarga');
$eSusp = $crear('Suspendida');
$db->prepare("UPDATE empresas SET estado = 'suspendida' WHERE id = ?")->execute([$eSusp]);
ok(!RecargaIa::puedeRecargar($emp($eSusp), $db)[0], 'suspendida no puede');
falla(fn () => RecargaIa::agregarManual($emp($eTodo), 'cortesia', 'Prueba', '', $db), 'extra de IA', 'a mano sin el extra de IA: no');

echo "== El guardián deja gastar después de recargar\n";
$eG = $crear('Guardian');
$guardian = fn () => new \TukanIaGuardianPdo($db, (string) $eG, RecargaIa::tope($emp($eG), $db));
igual(tukan_ia_bloqueo($guardian(), Asistente::PROGRAMA), null, 'al empezar el mes: puede gastar');
$guardian()->anotar(['funcion' => 'prueba', 'modelo' => 'rapido', 'costo' => 3.0, 'ok' => true]);
igual(Asistente::gastadoMes($db, $eG), 3.0, 'gastó $3');
igual(tukan_ia_bloqueo($guardian(), Asistente::PROGRAMA), 'tope', 'llegó al tope: se bloquea');
$u = RecargaIa::uso($emp($eG), $db);
ok($u['agotado'] && $u['porcentaje'] === 100, 'uso: agotado al 100 %');
$rg = RecargaIa::recargarConTarjeta($emp($eG), $usuario($eG), 'https://x.ec', $db);
igual(tukan_ia_bloqueo($guardian(), Asistente::PROGRAMA), 'tope', 'con la recarga sin pagar sigue bloqueado');
$cobros[(int) $recarga($rg['id'])['plux_cobro_id']]['estado'] = 'pagado';
RecargaIa::confirmarPagos($emp($eG), $db);
igual(tukan_ia_bloqueo($guardian(), Asistente::PROGRAMA), null, 'tras la recarga pagada: puede gastar');
$u = RecargaIa::uso($emp($eG), $db);
ok(!$u['agotado'] && $u['porcentaje'] === 38 && $u['tope'] === 8.0 && $u['recargado'] === 5.0, 'uso: 38 % de 8');
$guardian()->anotar(['funcion' => 'prueba', 'modelo' => 'rapido', 'costo' => 5.0, 'ok' => true]);
igual(tukan_ia_bloqueo($guardian(), Asistente::PROGRAMA), 'tope', 'gastó la recarga: otra vez bloqueado');
// Una recarga del mes pasado no cuenta este mes
$db->prepare("INSERT INTO ia_recargas (empresa_id, mes, paquete_usd, precio_usd, estado, metodo) VALUES (?, '2000-01', 5, 5, 'pagada', 'cortesia')")->execute([$eG]);
igual(RecargaIa::tope($emp($eG), $db), 8.0, 'la recarga de otro mes no suma');

echo "== Operaciones v2 del Panel (recarga_ia, confirmar_pago_ia)\n";
$SEC = str_repeat('c3', 32);
$b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
$ipN = 0;
$pedir = function (string $accion, array $cuerpo) use ($db, $SEC, $b64, &$ipN): array {
    $c = json_encode($cuerpo === [] ? new stdClass() : $cuerpo, FLAGS);
    $t = time();
    $p = ['v' => 2, 'tipo' => $accion, 'inst' => 'tuwhatsapp', 'email' => 'dimitryfierro@gmail.com', 'nombre' => 'Dimitry', 'rol' => 'dueno',
          'iat' => $t, 'exp' => $t + ($accion === 'ejecutar' ? 30 : 60), 'nonce' => bin2hex(random_bytes(16)), 'bh' => $b64(hash('sha256', $c, true))];
    $a = $b64(json_encode($p, FLAGS));
    $tk = $a . '.' . $b64(hash_hmac('sha256', $a, $SEC, true));
    $ipN++;
    return (new TukanCentralV2($db))->procesar($accion, 'POST', 'application/json', $c, $tk, '10.9.' . intdiv($ipN, 200) . '.' . ($ipN % 200));
};
$ejecutar = fn (string $accion, array $datos, string $cliente, ?string $opId = null) =>
    $pedir('ejecutar', ['operacion_id' => $opId ?? bin2hex(random_bytes(16)), 'accion' => $accion, 'cliente_id' => $cliente, 'datos' => $datos === [] ? new stdClass() : $datos]);

$cap = $pedir('capacidades', [])[1];
ok(in_array('recarga_ia', $cap['ejecutar'], true) && in_array('confirmar_pago_ia', $cap['ejecutar'], true), 'capacidades declara recarga_ia y confirmar_pago_ia');
ok(isset($cap['formularios']['recarga_ia']) && $cap['formularios']['recarga_ia'][0]['campo'] === 'metodo', 'capacidades: formulario de recarga_ia');

$eV = $crear('Panel V2');
$op = bin2hex(random_bytes(16));
$r = $ejecutar('recarga_ia', ['metodo' => 'transferencia', 'nota' => 'Transf. 998877'], (string) $eV, $op);
igual($r[0], 200, 'recarga_ia: 200');
ok(($r[1]['resultado']['recarga_id'] ?? 0) > 0 && ($r[1]['resultado']['tope_usd'] ?? null) === 8.0, 'recarga_ia: recarga_id y tope_usd 8');
ok(str_contains((string) ($r[1]['mensaje'] ?? ''), 'Recarga de IA sumada'), 'recarga_ia: mensaje');
$rv = $recarga((int) $r[1]['resultado']['recarga_id']);
ok($rv['estado'] === 'pagada' && $rv['metodo'] === 'transferencia' && $rv['referencia'] === 'Transf. 998877' && str_contains((string) $rv['aprobada_por'], 'Dimitry'), 'queda pagada, con la nota y quién');
$r2 = $ejecutar('recarga_ia', ['metodo' => 'transferencia', 'nota' => 'Transf. 998877'], (string) $eV, $op);
ok($r2[0] === 200 && $r2[1]['repetida'] === true, 'repetir la misma operación: repetida');
igual(RecargaIa::tope($emp($eV), $db), 8.0, 'y no suma dos veces');
$reg = (string) $db->query("SELECT texto FROM tukan_central_registro WHERE empresa_id = $eV ORDER BY id DESC LIMIT 1")->fetchColumn();
ok(str_contains($reg, 'Recarga de IA N.º'), 'queda en el registro del cliente');
$r = $ejecutar('recarga_ia', ['metodo' => 'tarjeta'], (string) $eV);
ok($r[0] === 422 && ($r[1]['campo'] ?? '') === 'datos.metodo', 'recarga_ia: método no válido → 422 datos.metodo');
$r = $ejecutar('recarga_ia', ['metodo' => 'cortesia', 'otro' => 1], (string) $eV);
ok($r[0] === 422 && ($r[1]['campo'] ?? '') === 'datos.otro', 'recarga_ia: campo desconocido → 422');
$r = $ejecutar('recarga_ia', ['metodo' => 'cortesia'], (string) $eTodo);
ok($r[0] === 422 && str_contains((string) $r[1]['error'], 'extra de IA'), 'recarga_ia sin el extra de IA → 422');
$r = $ejecutar('recarga_ia', ['metodo' => 'cortesia'], (string) Empresas::TUKAN);
igual($r[0], 404, 'recarga_ia a la cuenta Tukán → 404');

// Datos del cliente y ia_uso
$ficha = $pedir('cliente', ['id' => (string) $eV])[1]['cliente'];
ok($ficha['modulos']['ia_recargas_mes'] === 1 && $ficha['modulos']['ia_recargado_usd'] === 5.0, 'cliente.modulos: ia_recargas_mes 1 e ia_recargado_usd 5');
ok(in_array('recarga_ia', array_column($ficha['acciones_posibles'], 'accion'), true), 'la ficha ofrece el botón Recarga de IA');
$fichaTodo = $pedir('cliente', ['id' => (string) $eTodo])[1]['cliente'];
ok(!in_array('recarga_ia', array_column($fichaTodo['acciones_posibles'], 'accion'), true), 'sin IA no ofrece el botón');
(new \TukanIaGuardianPdo($db, (string) $eV, 8.0))->anotar(['funcion' => 'prueba', 'costo' => 1.0, 'ok' => true]);
$uso = $pedir('ia_uso', [])[1];
$fila = array_values(array_filter($uso['negocios'] ?? [], fn ($n) => $n['cliente_id'] === (string) $eV))[0] ?? null;
igual($fila['tope'] ?? null, 8.0, 'ia_uso: el tope incluye las recargas');

// confirmar_pago_ia
$rt = RecargaIa::recargarConTarjeta($emp($eV), $usuario($eV), 'https://x.ec', $db);
$cobroV = (int) $recarga($rt['id'])['plux_cobro_id'];
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => $cobroV, 'estado' => 'pagado'], (string) $eV);
ok($r[0] === 200 && $r[1]['sin_cambios'] === false && $r[1]['resultado']['cambio'] === true && $r[1]['resultado']['estado'] === 'pagada', 'confirmar_pago_ia pagado: activa');
igual($r[1]['resultado']['tope_usd'] ?? null, 13.0, 'tope 3 + 5 + 5');
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => $cobroV, 'estado' => 'pagado'], (string) $eV);
ok($r[0] === 200 && $r[1]['sin_cambios'] === true && str_contains($r[1]['mensaje'], 'ya estaba pagada'), 'repetir (otra operación): sin_cambios');
igual(RecargaIa::tope($emp($eV), $db), 13.0, 'no suma dos veces');
$cobros[$cobroV]['estado'] = 'pagado';
igual(RecargaIa::confirmarPagos($emp($eV), $db)['activadas'], 0, 'y confirmarPagos tampoco la suma otra vez');
$r = $ejecutar('confirmar_pago_ia', ['recarga_id' => (string) $rt['id'], 'estado' => 'rechazado'], (string) $eV);
ok($r[0] === 200 && $r[1]['sin_cambios'] === true && $recarga($rt['id'])['estado'] === 'pagada', 'rechazo después de pagada: no cambia nada');
$rt2 = RecargaIa::recargarConTarjeta($emp($eV), $usuario($eV), 'https://x.ec', $db);
$r = $ejecutar('confirmar_pago_ia', ['recarga_id' => $rt2['id'], 'estado' => 'rechazado'], (string) $eV);
ok($r[0] === 200 && $r[1]['resultado']['cambio'] === true && $r[1]['resultado']['estado'] === 'rechazada', 'confirmar_pago_ia rechazado: cierra');
igual(RecargaIa::tope($emp($eV), $db), 13.0, 'rechazada no suma');
$r = $ejecutar('confirmar_pago_ia', ['recarga_id' => $rt2['id'], 'estado' => 'pagado'], (string) $eV);
ok($r[0] === 200 && $r[1]['sin_cambios'] === true && $recarga($rt2['id'])['estado'] === 'rechazada', 'pago de una rechazada (no reemplazada): no la revive');
// intento reemplazado que el Panel avisa pagado
$rt3 = RecargaIa::recargarConTarjeta($emp($eV), $usuario($eV), 'https://x.ec', $db);
$rt4 = RecargaIa::recargarConTarjeta($emp($eV), $usuario($eV), 'https://x.ec', $db);
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => (int) $recarga($rt3['id'])['plux_cobro_id'], 'estado' => 'pagado'], (string) $eV);
ok($r[0] === 200 && $r[1]['resultado']['cambio'] === true, 'intento reemplazado que se pagó: se activa');
igual(RecargaIa::tope($emp($eV), $db), 18.0, 'tope 3 + 15');
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => (int) $recarga($rt4['id'])['plux_cobro_id'], 'estado' => 'vencido'], (string) $eV);
ok($r[0] === 200 && $recarga($rt4['id'])['motivo_rechazo'] === 'El enlace de pago venció', 'vencido: cierra el otro');
// errores
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => $cobroV, 'estado' => 'raro'], (string) $eV);
ok($r[0] === 422 && $r[1]['campo'] === 'datos.estado', 'estado no válido → 422');
$r = $ejecutar('confirmar_pago_ia', ['estado' => 'pagado'], (string) $eV);
ok($r[0] === 422 && $r[1]['campo'] === 'datos.cobro_id', 'sin cobro ni recarga → 422');
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => 999999, 'estado' => 'pagado'], (string) $eV);
igual($r[0], 404, 'cobro que no existe → 404');
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => $cobroV, 'estado' => 'pagado'], (string) $eG);
igual($r[0], 404, 'cobro de otra cuenta → 404');
$manual = (int) $db->query("SELECT id FROM ia_recargas WHERE empresa_id = $eV AND metodo = 'transferencia' LIMIT 1")->fetchColumn();
$r = $ejecutar('confirmar_pago_ia', ['recarga_id' => $manual, 'estado' => 'pagado'], (string) $eV);
ok($r[0] === 422 && $r[1]['campo'] === 'datos.recarga_id', 'una recarga manual no se confirma con el aviso de pago');
$r = $ejecutar('confirmar_pago_ia', ['cobro_id' => 'abc', 'estado' => 'pagado'], (string) $eV);
ok($r[0] === 422 && $r[1]['campo'] === 'datos.cobro_id', 'cobro_id no numérico → 422');

echo "== Migración del schema (recarga_ia a las cuentas con IA, una sola vez)\n";
$eViejaIa = Empresas::crear($db, ['nombre' => "Vieja IA $tag", 'estado' => 'activa', 'admin_correo' => "viejaia$tag@cliente.ec", 'admin_nombre' => 'Vieja'])['empresa_id'];
$eViejaSin = Empresas::crear($db, ['nombre' => "Vieja Sin $tag", 'estado' => 'activa', 'admin_correo' => "viejasin$tag@cliente.ec", 'admin_nombre' => 'Vieja'])['empresa_id'];
$db->prepare("UPDATE empresas SET modulos = 'ia,voz' WHERE id = ?")->execute([$eViejaIa]);
$db->prepare("UPDATE empresas SET modulos = 'pasos_avanzados' WHERE id = ?")->execute([$eViejaSin]);
$db->exec("DELETE FROM ajustes WHERE clave = 'migr_modulos_recarga_ia'");
$schema = function (): bool {
    exec('psql -q -v ON_ERROR_STOP=1 -d ' . escapeshellarg((string) getenv('TUWA_DB_NAME')) . ' -f ' . escapeshellarg(dirname(__DIR__) . '/db/schema.sql') . ' > /dev/null 2>&1', $o, $c);
    return $c === 0;
};
ok($schema(), 'schema.sql corre');
ok(Modulos::activo($emp($eViejaIa), 'recarga_ia'), 'cuenta con IA: recibe recarga_ia');
ok(!Modulos::activo($emp($eViejaSin), 'recarga_ia'), 'cuenta sin IA: no');
igual(substr_count((string) $emp($eViejaIa)['modulos'], 'recarga_ia'), 1, 'una sola vez en la lista');
$db->prepare("UPDATE empresas SET modulos = 'ia,voz' WHERE id = ?")->execute([$eViejaIa]);   // Tukán se lo apaga
ok($schema(), 'schema.sql corre otra vez');
ok(!Modulos::activo($emp($eViejaIa), 'recarga_ia'), 'si Tukán lo apagó, la migración no lo vuelve a encender');
ok((bool) $db->query("SELECT 1 FROM ajustes WHERE clave = 'migr_modulos_recarga_ia'")->fetchColumn(), 'queda la marca de la migración');

PagosCentral::$transporte = null;
echo "\nRecarga de IA: $bien bien, $mal mal\n";
exit($mal > 0 ? 1 : 0);
