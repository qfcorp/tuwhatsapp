<?php
declare(strict_types=1);

/**
 * (11 dic 2026) «Achicar enlaces» (src/Acortador.php) con el acortador YOURLS FALSO (tests/yourls_falso.php) y Meta SIMULADO.
 * Cubre: el extra (apagado por defecto, la cuenta de Tukán lo tiene), configuración, achicar con las 3 direcciones, palabra propia y
 * repetida, memoria del mismo enlace, texto con varios enlaces y puntuación, automático en Mensajeria (texto, pie, botones),
 * apagado, otra cuenta sin el extra, acortador caído (sale igual) y el schema dos veces.
 * Uso: lo corre tests/correr.sh (YF_URL, YF_TOKEN, YF_DATOS, YF_CAIDO).
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'TUKAN_IA_ENV' => '/no/existe', 'TUWA_URL' => 'https://whatsapp.ejemplo.com'] as $k => $v) {
    putenv("$k=$v");
}
putenv('TUWA_ACORTADOR_URL=');
putenv('TUWA_ACORTADOR_TOKEN=');
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Acortador, Contactos, Empresas, Lineas, Mensajeria, Modulos};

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
if (!str_contains((string) getenv('TUWA_DB_NAME'), 'prueba') && !str_contains((string) getenv('TUWA_DB_NAME'), 'tuwa_')) {
    exit("Por seguridad, solo en una base de prueba.\n");
}
$db = db();
$logSim = (string) getenv('SIM_LOG');
function enviosA(string $tel): array
{
    global $logSim;
    $todo = array_map(fn ($l) => json_decode($l, true), file($logSim) ?: []);
    return array_values(array_filter($todo, fn ($r) => ($r['metodo'] ?? '') === 'POST' && preg_match('#/messages$#', (string) $r['ruta']) && ($r['cuerpo']['to'] ?? '') === $tel));
}
$RX = '[a-km-np-z2-9]{7}';
$yfCaido = (string) getenv('YF_CAIDO');
@unlink($yfCaido);

echo "== Extra «acortador»\n";
ok(isset(Modulos::LISTA['acortador']), 'El extra existe');
igual((float) Modulos::PRECIOS['acortador'], 0.0, 'Sin costo aparte');
ok(!in_array('acortador', Modulos::todos(), true), 'La demo con todo NO lo trae (solo a pedido)');
ok(!in_array('acortador', Modulos::PLANES['todo'][4], true) && !in_array('acortador', Modulos::PLANES['todo_ia'][4], true), 'Ningún plan lo trae');
ok(in_array('acortador', Modulos::OCULTOS_AL_CLIENTE, true), 'No se le muestra al cliente');
ok(Modulos::activo(['id' => Empresas::TUKAN, 'modulos' => ''], 'acortador'), 'La cuenta de Tukán lo tiene siempre');
ok(!Modulos::activo(['id' => 5, 'modulos' => 'ia,resenas'], 'acortador'), 'Otra cuenta no lo tiene');
igual(Modulos::rutaBloqueada(['id' => 5, 'modulos' => ''], 'acortador'), 'Achicar enlaces', 'La pantalla pide el extra');
igual(Modulos::rutaBloqueada(['id' => 5, 'modulos' => ''], 'acortador_texto'), 'Achicar enlaces', 'El botón también');
igual(Modulos::rutaBloqueada(['id' => 5, 'modulos' => 'acortador'], 'acortador'), null, 'Con el extra se abre');

echo "== Sin configurar en el servidor no hace nada\n";
ok(!Acortador::configurado(), 'Sin .env: no configurado');
ok(!Acortador::activo(['id' => Empresas::TUKAN, 'modulos' => '']), 'Ni la cuenta de Tukán lo usa sin configurar');
$r = Acortador::achicar($db, Empresas::TUKAN, 'https://www.ejemplo.com/una/pagina/bastante/larga/1');
ok(!$r['ok'] && str_contains($r['error'], 'no está configurado'), 'Achicar sin configurar avisa');
putenv('TUWA_ACORTADOR_URL=' . getenv('YF_URL'));
putenv('TUWA_ACORTADOR_TOKEN=tokenmalo123');
ok(Acortador::configurado(), 'Con dirección y token: configurado');
[$okP, $txtP] = Acortador::probar();
ok(!$okP && str_contains($txtP, 'no acepta el token'), 'Token malo: ' . $txtP);
putenv('TUWA_ACORTADOR_TOKEN=' . getenv('YF_TOKEN'));
[$okP, $txtP] = Acortador::probar();
ok($okP && str_contains($txtP, 'Conectado'), 'Token bueno: ' . $txtP);
putenv('TUWA_ACORTADOR_TOKEN=con espacios!');
ok(!Acortador::configurado(), 'Token con símbolos: no configurado');
putenv('TUWA_ACORTADOR_TOKEN=' . getenv('YF_TOKEN'));

echo "== Cuentas\n";
$tag = bin2hex(random_bytes(3));
$mk = function (string $nombre, string $modulos) use ($db, $tag): array {
    $e = Empresas::crear($db, ['nombre' => "$nombre $tag", 'estado' => 'activa', 'admin_correo' => strtolower($nombre) . "$tag@tienda.ec", 'admin_nombre' => 'Dueña'])['empresa_id'];
    $lid = Lineas::guardarConexion($db, null, ['nombre' => "Tienda $nombre", 'telefono' => '0996407' . random_int(100, 999), 'phone_number_id' => '9' . random_int(100000, 999999),
                                               'waba_id' => '202', 'token' => 'EAAGtokenAcortador1234567890'], $e);
    Modulos::guardar($db, $e, $modulos === '' ? [] : explode(',', $modulos));
    return [$e, Lineas::buscar($db, $lid)];
};
[$eS, $lS] = $mk('Conacortador', 'acortador');
[$eN, $lN] = $mk('Sinacortador', 'ia');
$empS = Empresas::buscar($db, $eS);
ok(Acortador::activo($empS), 'Cuenta con el extra: activo');
ok(!Acortador::activo(Empresas::buscar($db, $eN)), 'Cuenta sin el extra: no activo');
igual(Acortador::ajustes($db, $eS), ['dominio' => 'ec.qfproducciones.com', 'auto' => false], 'Ajustes por defecto: qfproducciones y automático APAGADO');
igual(Acortador::ajustes($db, Empresas::TUKAN)['dominio'], 'ir.tukansoftware.com', 'La cuenta de Tukán usa ir.tukansoftware.com por defecto');

echo "== Achicar\n";
$largo = 'https://www.ejemplo.com/una/pagina/muy/larga/de/prueba?id=123&x=' . $tag;
$r = Acortador::achicar($db, $eS, $largo, 'ir.qfcorp.pro');
ok($r['ok'] && preg_match("#^https://ir\\.qfcorp\\.pro/{$RX}$#", $r['corto']) === 1, 'Con ir.qfcorp.pro y palabra al azar: ' . $r['corto']);
$p = $r['palabra'];
$r2 = Acortador::achicar($db, $eS, $largo, 'ir.tukansoftware.com');
igual($r2['corto'], "https://ir.tukansoftware.com/$p", 'El mismo enlace otra vez: misma palabra con otra dirección');
$r3 = Acortador::achicar($db, $eS, $largo, 'no.existe.com');
igual($r3['corto'], "https://ec.qfproducciones.com/$p", 'Dirección que no está en la lista: usa la de la cuenta');
$r = Acortador::achicar($db, $eS, 'https://www.ejemplo.com/otra/pagina/' . $tag, 'ec.qfproducciones.com', 'Promo' . $tag);
igual($r['corto'], 'https://ec.qfproducciones.com/promo' . $tag, 'Palabra propia (en minúsculas)');
$r = Acortador::achicar($db, $eS, 'https://www.ejemplo.com/tercera/pagina/' . $tag, null, 'promo' . $tag);
ok(!$r['ok'] && str_contains($r['error'], 'ya está usada'), 'Palabra repetida: ' . $r['error']);
$r = Acortador::achicar($db, $eS, 'https://www.ejemplo.com/cuarta/' . $tag, null, 'con espacio');
ok(!$r['ok'] && str_contains($r['error'], 'solo puede tener letras'), 'Palabra con espacio');
$r = Acortador::achicar($db, $eS, 'javascript:alert(1)');
ok(!$r['ok'] && str_contains($r['error'], 'http'), 'No es un enlace');
$r = Acortador::achicar($db, $eS, "https://ec.qfproducciones.com/$p", 'ir.qfcorp.pro');
igual($r['corto'], "https://ir.qfcorp.pro/$p", 'Un enlace ya corto solo cambia de dirección (no se vuelve a achicar)');
igual(count(Acortador::lista($db, $eS)), 2, 'El historial tiene los 2 enlaces achicados de verdad');
igual(count(Acortador::lista($db, $eN)), 0, 'Otra cuenta no ve ese historial');

echo "== Texto con varios enlaces\n";
$t = "Hola, vea $largo. Y este (https://www.ejemplo.com/mas/de/treinta/letras/$tag) y uno corto https://x.co/a fin";
[$n, $c] = Acortador::texto($db, $eS, $t, 'ir.qfcorp.pro');
ok(preg_match("#^Hola, vea https://ir\\.qfcorp\\.pro/$p\\. Y este \\(https://ir\\.qfcorp\\.pro/{$RX}\\) y uno corto https://x\\.co/a fin$#", $n) === 1, 'Achica los largos, deja el corto y la puntuación: ' . $n);
igual($c, 2, 'Cuenta 2 enlaces');
[$n, $c] = Acortador::texto($db, $eS, 'Sin enlaces aquí', null);
igual([$n, $c], ['Sin enlaces aquí', 0], 'Sin enlaces no cambia');
[$n] = Acortador::texto($db, $eS, "Wiki https://es.wikipedia.org/wiki/Quito_(ciudad)_historia_larga", null);
ok(preg_match("#^Wiki https://ec\\.qfproducciones\\.com/{$RX}$#", $n) === 1, 'Paréntesis del propio enlace no se cortan: ' . $n);

echo "== Automático al enviar (Meta simulado)\n";
$cS = Contactos::obtener($db, (int) $lS['id'], '593991230001', 'Ana');
$db->prepare('UPDATE contactos SET ultimo_entrante = now() WHERE id = ?')->execute([$cS['id']]);
$cS = Contactos::buscar($db, (int) $lS['id'], (int) $cS['id']);
$msj = new Mensajeria($db);
$r = $msj->texto($lS, $cS, "Su cotización: https://www.ejemplo.com/cotizacion/ver/abc/$tag/larga", 'panel');
ok($r['ok'] ?? false, 'Envía con el automático apagado');
$env = enviosA('593991230001');
igual($env ? ($env[count($env) - 1]['cuerpo']['text']['body'] ?? '') : '', "Su cotización: https://www.ejemplo.com/cotizacion/ver/abc/$tag/larga", 'Automático APAGADO: sale el enlace largo');
Acortador::guardarAjustes($db, $eS, 'ir.tukansoftware.com', true);
igual(Acortador::ajustes($db, $eS), ['dominio' => 'ir.tukansoftware.com', 'auto' => true], 'Ajustes guardados');
$r = $msj->texto($lS, $cS, "Su cotización: https://www.ejemplo.com/cotizacion/ver/def/$tag/larga", 'panel');
$env = enviosA('593991230001');
$body = $env ? ($env[count($env) - 1]['cuerpo']['text']['body'] ?? '') : '';
ok(($r['ok'] ?? false) && preg_match("#^Su cotización: https://ir\\.tukansoftware\\.com/{$RX}$#", $body) === 1, 'Automático PRENDIDO: sale achicado con la dirección de la cuenta: ' . $body);
$st = $db->prepare("SELECT texto FROM mensajes WHERE contacto_id = ? ORDER BY id DESC LIMIT 1");
$st->execute([$cS['id']]);
igual((string) $st->fetchColumn(), $body, 'El chat guarda lo que de verdad se envió');
$r = $msj->botones($lS, $cS, "Elija o vea https://www.ejemplo.com/catalogo/completo/$tag/largo", [['id' => 'a', 'titulo' => 'Sí'], ['id' => 'b', 'titulo' => 'No']], 'auto');
$env = enviosA('593991230001');
$bodyB = $env ? ($env[count($env) - 1]['cuerpo']['interactive']['body']['text'] ?? '') : '';
ok(($r['ok'] ?? false) && preg_match("#^Elija o vea https://ir\\.tukansoftware\\.com/{$RX}$#", $bodyB) === 1, 'Botones: texto achicado: ' . $bodyB);
try {
    $ex = Acortador::guardarAjustes($db, $eS, 'malo.com', true);
    ok(false, 'Dirección mala en ajustes: no falló');
} catch (\RuntimeException $e) {
    ok(true, 'Dirección mala en ajustes: no se guarda');
}

echo "== Otra cuenta sin el extra: nunca achica\n";
Acortador::guardarAjustes($db, $eN, 'ec.qfproducciones.com', true);
$cN = Contactos::obtener($db, (int) $lN['id'], '593991230002', 'Beto');
$db->prepare('UPDATE contactos SET ultimo_entrante = now() WHERE id = ?')->execute([$cN['id']]);
$cN = Contactos::buscar($db, (int) $lN['id'], (int) $cN['id']);
$msj->texto($lN, $cN, "Vea https://www.ejemplo.com/sin/extra/no/achica/$tag", 'panel');
$env = enviosA('593991230002');
igual($env ? ($env[count($env) - 1]['cuerpo']['text']['body'] ?? '') : '', "Vea https://www.ejemplo.com/sin/extra/no/achica/$tag", 'Sin el extra sale el enlace largo aunque tenga el automático guardado');

echo "== Acortador caído: el mensaje sale igual\n";
file_put_contents($yfCaido, '1');
$r = $msj->texto($lS, $cS, "Caído https://www.ejemplo.com/acortador/caido/$tag/largo", 'panel');
$env = enviosA('593991230001');
igual(($r['ok'] ?? false) ? ($env[count($env) - 1]['cuerpo']['text']['body'] ?? '') : 'no envió', "Caído https://www.ejemplo.com/acortador/caido/$tag/largo", 'Con el acortador caído sale el enlace largo');
$r = Acortador::achicar($db, $eS, "https://www.ejemplo.com/pantalla/caido/$tag/largo");
ok(!$r['ok'] && str_contains($r['error'], 'no contesta'), 'La pantalla avisa que no contesta');
@unlink($yfCaido);
putenv('TUWA_ACORTADOR_URL=');
igual(Acortador::auto($db, $lS, "Sin config https://www.ejemplo.com/sin/config/$tag/largo"), "Sin config https://www.ejemplo.com/sin/config/$tag/largo", 'Sin configurar: el automático no toca nada');

echo "\nAcortador: $bien bien, $mal mal\n";
exit($mal > 0 ? 1 : 0);
