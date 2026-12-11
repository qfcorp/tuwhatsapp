<?php
declare(strict_types=1);

/**
 * (6 dic 2026) «Equipo de marketing» (src/RedesEquipo.php): páginas Tukán Software y TuVocalía con los temas de deploy/equipo_marketing/temas.json,
 * calendario, reparto de temas, reglas de ventas (sin precios ni gratis), armar la semana con y sin IA SIMULADA, aprobar la semana, «se publica sola»
 * solo después de la primera semana, publicar cada página con SU token en Meta SIMULADO, el cron del sábado y las órdenes cortas por «Dímelo por voz».
 * Nunca se llama a Meta ni a la IA de verdad. Uso: bash tests/correr.sh
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba', 'TUKAN_IA_ENV' => '/no/existe',
          'TUKAN_IA_CLAVE' => 'sk-ant-prueba-buena-0123456789', 'TUKAN_IA_URL' => $sim, 'TUKAN_IA_ESPERA_MS' => '0', 'TUKAN_IA_REINTENTOS' => '0',
          'TUWA_FUENTE_PRUEBA' => '1', 'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Archivos, Empresas, Lineas, Modulos, Redes, RedesEquipo, Voz};

$bien = 0; $mal = 0;
function igual(mixed $a, mixed $b, string $que): void
{
    global $bien, $mal;
    if ($a === $b) { $bien++; echo "  OK    $que\n"; } else { $mal++; echo "  FALLA $que (esperaba " . var_export($b, true) . ', salió ' . var_export($a, true) . ")\n"; }
}
function ok(bool $c, string $que): void { igual($c, true, $que); }
function falla(callable $f, string $trozo, string $que): void
{
    try { $f(); igual('no falló', 'falló', $que); } catch (RuntimeException $e) { ok(str_contains(mb_strtolower($e->getMessage()), mb_strtolower($trozo)), $que . ' → «' . $e->getMessage() . '»'); }
}
if (!str_contains((string) getenv('TUWA_DB_NAME'), 'prueba')) exit("Por seguridad, solo en una base de prueba.\n");
$db = db();
function lineasLog(): array { $r = []; foreach (file((string) getenv('SIM_LOG')) ?: [] as $l) { $x = json_decode($l, true); if ($x) { $r[] = $x; } } return $r; }
function llamadasIa(): int { return count(array_filter(lineasLog(), fn ($x) => ($x['ruta'] ?? '') === '/v1/messages' && str_contains((string) ($x['cuerpo']['system'] ?? ''), 'MARKETING_TUKAN'))); }
file_put_contents((string) getenv('SIM_LOG'), '');

$tag = bin2hex(random_bytes(3));
$e = Empresas::crear($db, ['nombre' => 'Tukan ' . $tag, 'estado' => 'activa', 'admin_correo' => "tk$tag@tukan.ec", 'admin_nombre' => 'Dimi'])['empresa_id'];
$lid = Lineas::guardarConexion($db, null, ['nombre' => 'Tukán Software', 'telefono' => '0983662181', 'phone_number_id' => '8' . random_int(10000, 99999), 'waba_id' => '301', 'token' => 'EAAGtokenTukan1234567890'], $e);
$e2 = Empresas::crear($db, ['nombre' => 'Otra ' . $tag, 'estado' => 'activa', 'admin_correo' => "ot$tag@tukan.ec", 'admin_nombre' => 'Otro'])['empresa_id'];
$lid2 = Lineas::guardarConexion($db, null, ['nombre' => 'Otra', 'telefono' => '0983660000', 'phone_number_id' => '8' . random_int(10000, 99999), 'waba_id' => '302', 'token' => 'EAAGtokenOtra1234567890'], $e2);
Modulos::guardar($db, $e, ['redes', 'marketing']);   // primero sin IA: todo sale de las plantillas
$linea = fn () => Lineas::buscar($db, $lid);
$sabado = new DateTimeImmutable('2026-12-12 10:00');   // sábado: la semana que viene es del 14 al 20 de diciembre (2026-W51)

echo "== Reglas de ventas\n";
foreach (['Desde $20 al mes', 'Pruébalo gratis', 'Prueba gratuita', 'precio especial', '30% menos', 'gran descuento', 'oferta de diciembre', 'promoción', 'un mes de regalo', 'sin costo', '20 dólares', '15 USD'] as $malo) {
    ok(RedesEquipo::revisarReglas($malo) !== null, "No pasa: «{$malo}»");
}
foreach (['Vende tarjetas de regalo a tus clientes', 'Sabes cuánto cuesta cada kilómetro', 'Agenda tus citas desde el celular', 'Pide tu demo'] as $bueno) {
    igual(RedesEquipo::revisarReglas($bueno), null, "Sí pasa: «{$bueno}»");
}
ok(RedesEquipo::revisarCuerpo(str_repeat('Texto bueno para el negocio. ', 4) . 'Llama al 099 123 4567') !== null, 'La IA no puede poner teléfonos');
ok(RedesEquipo::revisarCuerpo(str_repeat('Texto bueno para el negocio. ', 4) . 'Entra a www.algo.com') !== null, 'Ni enlaces');
ok(RedesEquipo::revisarCuerpo('Muy corto') !== null, 'Ni textos muy cortos');

echo "== Calendario\n";
igual(RedesEquipo::leerCalendario("lunes 10:00\nmiércoles 18:30\nsáb 11:00 Tienda Tukán\nmie 18:30"),
      [['dia' => 1, 'hora' => '10:00'], ['dia' => 3, 'hora' => '18:30'], ['dia' => 6, 'hora' => '11:00', 'tema' => 'Tienda Tukán']], 'Lee días con y sin tilde, abreviados, tema fijo y quita repetidos');
falla(fn () => RedesEquipo::leerCalendario('lunes a las diez'), 'no entiendo', 'Formato malo: explica cómo escribirlo');
falla(fn () => RedesEquipo::leerCalendario('feriado 10:00'), 'no es un día', 'Día que no existe');
igual(RedesEquipo::calendarioTexto([['dia' => 6, 'hora' => '11:00', 'tema' => 'Tienda Tukán']]), 'sábado 11:00 Tienda Tukán', 'Y lo vuelve a escribir igual');
igual(RedesEquipo::etiquetaSemana(RedesEquipo::lunesSiguiente($sabado)), '2026-W51', 'El sábado 12 la semana que viene es la 51');
igual(RedesEquipo::semanaBonita('2026-W51'), 'del lunes 14 al domingo 20 de diciembre', 'La semana se dice en palabras');

echo "== Cargar Tukán y TuVocalía desde deploy/equipo_marketing/temas.json\n";
$json = json_decode((string) file_get_contents(dirname(__DIR__) . '/deploy/equipo_marketing/temas.json'), true);
igual(count(RedesEquipo::importar($db, $lid, $json)), 2, 'Se crean las dos páginas');
$pags = RedesEquipo::paginas($db, $lid);
$tk = array_values(array_filter($pags, fn ($p) => $p['clave'] === 'tukan'))[0];
$tv = array_values(array_filter($pags, fn ($p) => $p['clave'] === 'tuvocalia'))[0];
igual([$tk['redes'], $tv['redes']], ['ambas', 'facebook'], 'Tukán en Facebook e Instagram; TuVocalía solo Facebook');
igual(count(RedesEquipo::temas($db, (int) $tk['id'])), 19, 'Tukán: 19 temas activos (18 programas y la Tienda; ERP para productoras apagado)');
igual(count(RedesEquipo::temas($db, (int) $tk['id'], false)), 20, 'Tukán: 20 temas en total (el apagado se guarda)');
igual(count(RedesEquipo::temas($db, (int) $tv['id'])), 12, 'TuVocalía: 12 temas');
ok(str_contains($tk['cierre'], '098 366 2181') && str_contains($tk['cierre'], 'tukansoftware.com') && str_contains(mb_strtolower($tk['cierre']), 'demo'), 'Cierre de Tukán: WhatsApp, web y Pide tu demo');
ok(str_contains($tv['cierre'], 'tuvocalia.com'), 'Cierre de TuVocalía con su web');
RedesEquipo::importar($db, $lid, $json);
igual(count(RedesEquipo::temas($db, (int) $tk['id'])), 19, 'Cargar otra vez no repite nada ni prende el apagado');
$malo = $json;
$malo['paginas'][0]['clave'] = 'nueva' . $tag;
$malo['paginas'][0]['temas'][3]['ficha'] = 'Un programa buenísimo y además te lo damos gratis para siempre.';
falla(fn () => RedesEquipo::importar($db, $lid, $malo), 'gratis', 'Una ficha con «gratis» no se carga');
igual(count(RedesEquipo::paginas($db, $lid)), 2, 'Y no queda una página a medias (todo o nada)');
falla(fn () => RedesEquipo::guardarTema($db, $lid2, (int) $tk['id'], ['nombre' => 'X', 'ficha' => str_repeat('Algo bueno. ', 5)]), 'no existe', 'Otra cuenta no puede tocar los temas de Tukán');
falla(fn () => RedesEquipo::guardarPagina($db, $lid, ['nombre' => 'Mala', 'cierre' => 'Escríbenos, 50% menos']), 'no se puede decir', 'El cierre también cumple las reglas');

echo "== Reparto de temas\n";
$temasTk = RedesEquipo::temas($db, (int) $tk['id']);
$vistos = [];
$p = $tk;
for ($s = 0; $s < 4; $s++) {
    $rep = RedesEquipo::repartir($p, $temasTk, (new DateTimeImmutable('2026-12-14'))->modify("+$s week"));
    igual(count($rep['espacios']), 6, "Semana $s: 6 publicaciones");
    igual($rep['espacios'][5]['tema']['nombre'], 'Tienda Tukán', "Semana $s: el sábado siempre es la Tienda");
    igual($rep['espacios'][5]['cuando']->format('N H:i'), '6 11:00', "Semana $s: sábado a las 11:00");
    foreach ($rep['espacios'] as $x) { $vistos[$x['tema']['nombre']] = true; }
    $p['siguiente_tema'] = $rep['siguiente'];
}
igual(count($vistos), 19, 'En 4 semanas pasan los 18 programas activos y la Tienda (19 temas)');
igual(isset($vistos['ERP para productoras']), false, 'ERP para productoras está apagado: no se publica (todavía no se vende)');

echo "== Armar la semana sin IA (plantillas)\n";
$n0 = llamadasIa();
$res = RedesEquipo::armarTodas($db, $linea(), $sabado);
igual(array_map(fn ($r) => count($r['ids'] ?? []), $res), [6, 3], 'Tukán 6 y TuVocalía 3 borradores');
igual(array_map(fn ($r) => $r['plantilla'], $res), [6, 3], 'Sin el extra de IA todo sale de la plantilla');
igual(llamadasIa(), $n0, 'Y no se llamó a la IA');
$semana = $res[0]['semana'];
igual($semana, '2026-W51', 'Es la semana 51');
$pubs = RedesEquipo::deLaSemana($db, $lid, $semana);
igual(count($pubs), 9, '9 publicaciones en la semana');
$bien1 = true;
foreach ($pubs as $x) {
    $bien1 = $bien1 && $x['estado'] === 'borrador' && RedesEquipo::revisarReglas($x['texto']) === null && str_contains($x['texto'], '098 366 2181')
        && $x['imagen_ruta'] && Archivos::ruta((string) $x['imagen_ruta']) !== null && $x['origen'] === 'equipo';
}
ok($bien1, 'Todas: en borrador, con imagen, con el WhatsApp y sin palabras prohibidas');
$wa = array_values(array_filter($pubs, fn ($x) => $x['tema_nombre'] === 'WhatsApp Tukán'));
foreach ($wa as $x) { ok(!str_contains(mb_strtolower($x['texto']), 'pide tu demo'), 'WhatsApp Tukán no ofrece demo'); }
$tienda = array_values(array_filter($pubs, fn ($x) => $x['tema_nombre'] === 'Tienda Tukán'))[0];
ok(str_contains($tienda['texto'], 'tienda.tukansoftware.com'), 'La Tienda lleva su dirección');
igual((new DateTimeImmutable($tienda['programada']))->format('Y-m-d H:i'), '2026-12-19 11:00', 'La Tienda sale el sábado 19 a las 11:00');
$tvPubs = array_values(array_filter($pubs, fn ($x) => (int) $x['pagina_id'] === (int) $tv['id']));
igual(array_unique(array_column($tvPubs, 'red')), ['facebook'], 'TuVocalía publica solo en Facebook');
igual(array_map(fn ($x) => (new DateTimeImmutable($x['programada']))->format('D H:i'), $tvPubs), ['Mon 19:00', 'Wed 19:00', 'Fri 19:00'], 'TuVocalía: lunes, miércoles y viernes a las 19:00');
$again = RedesEquipo::armarTodas($db, $linea(), $sabado);
igual(array_map(fn ($r) => $r['ya'], $again), [true, true], 'Armar otra vez sin pedirlo: ya estaba armada, no repite');
igual(count(RedesEquipo::deLaSemana($db, $lid, $semana)), 9, 'Siguen siendo 9');

echo "== Con IA (simulada)\n";
Modulos::aplicarPlan($db, $e, 'todo_ia');
$db->prepare("UPDATE redes_temas SET ficha = ficha || ' PONER_PRECIO' WHERE pagina_id = ? AND nombre = 'Ligas'")->execute([(int) $tv['id']]);
$db->prepare("UPDATE redes_temas SET ficha = ficha || ' PONER_TELEFONO' WHERE pagina_id = ? AND nombre = 'Escuelas y academias'")->execute([(int) $tv['id']]);
$db->prepare('UPDATE redes_paginas SET siguiente_tema = 0 WHERE id = ?')->execute([(int) $tv['id']]);
$n0 = llamadasIa();
$rv = RedesEquipo::armarTodas($db, $linea(), $sabado, (int) $tv['id'], true);
igual(llamadasIa() - $n0, 1, 'Una sola llamada a la IA para toda la semana de la página');
igual([$rv[0]['con_ia'], $rv[0]['plantilla']], [1, 2], 'La que puso un precio y la que puso un teléfono salen de la plantilla');
$tvPubs = RedesEquipo::deLaSemana($db, $lid, $semana, (int) $tv['id']);
igual(count($tvPubs), 3, '«Armar otra vez» reemplaza los borradores (siguen 3)');
$todoBien = true;
foreach ($tvPubs as $x) { $todoBien = $todoBien && RedesEquipo::revisarReglas($x['texto'] . ' ' . $x['hashtags']) === null && !str_contains($x['texto'], '099 123'); }
ok($todoBien, 'Ninguna publicación quedó con precio, teléfono ajeno ni #Oferta');
$conIa = array_values(array_filter($tvPubs, fn ($x) => str_contains($x['texto'], 'cuadernos')))[0] ?? null;
ok($conIa !== null && str_ends_with($conIa['texto'], $tv['cierre']), 'La de la IA termina con el cierre fijo de TuVocalía');
ok($conIa !== null && str_contains($conIa['hashtags'], '#TuVocalía'), 'Y lleva los hashtags del tema');
$sis = '';
foreach (lineasLog() as $x) { if (str_contains((string) ($x['cuerpo']['system'] ?? ''), 'MARKETING_TUKAN')) { $sis = (string) $x['cuerpo']['system']; } }
ok(str_contains($sis, 'NUNCA precios') && str_contains($sis, 'gratis'), 'A la IA se le dicen las reglas');
$db->prepare("UPDATE redes_temas SET ficha = replace(replace(ficha, ' PONER_PRECIO', ''), ' PONER_TELEFONO', '') WHERE pagina_id = ?")->execute([(int) $tv['id']]);

echo "== Aprobar la semana\n";
igual(RedesEquipo::semanaPendiente($db, $lid, $sabado), '2026-W51', 'La semana pendiente es la 51');
$r = RedesEquipo::aprobarSemana($db, $linea(), $semana, null, $sabado);
igual([$r['aprobadas'], $r['programadas']], [9, 0], 'Sin conexión: 9 aprobadas, ninguna programada (se descargan y se publican a mano)');
igual((int) RedesEquipo::pagina($db, $lid, (int) $tk['id'])['semanas_aprobadas'], 1, 'Cuenta una semana aprobada a mano');
igual(RedesEquipo::aprobarSemana($db, Lineas::buscar($db, $lid2), $semana, null, $sabado)['aprobadas'], 0, 'Otra cuenta no aprueba nada de Tukán');

echo "== Cada página publica con SU conexión\n";
Redes::guardarConfig($db, $lid, ['fb_pagina_id' => '111222333', 'ig_id' => '444555666', 'token' => 'EAAtokenPrincipalTukan123456']);
RedesEquipo::guardarPagina($db, $lid, ['fb_pagina_id' => '777888999', 'token' => 'EAAtokenTuVocalia987654321'], (int) $tv['id']);
RedesEquipo::guardarPagina($db, $lid, ['fb_pagina_id' => '111222333', 'ig_id' => '444555666'], (int) $tk['id']);
$tvPub = RedesEquipo::deLaSemana($db, $lid, $semana, (int) $tv['id'])[0];
$cfgTv = Redes::configPub($db, $tvPub);
igual([$cfgTv['fb_pagina_id'], \TuWhatsApp\Cifrado::descifrar($cfgTv['token'])], ['777888999', 'EAAtokenTuVocalia987654321'], 'TuVocalía usa su página y su token');
$tkPub = RedesEquipo::deLaSemana($db, $lid, $semana, (int) $tk['id'])[0];
igual(\TuWhatsApp\Cifrado::descifrar(Redes::configPub($db, $tkPub)['token']), 'EAAtokenPrincipalTukan123456', 'Tukán sin token propio usa el de la conexión principal');
igual(Redes::aprobar($db, $linea(), (int) $tvPub['id'], null, $sabado), 'programada', 'Con conexión, aprobar la deja programada');
$marca = count(lineasLog());
$pr = Redes::procesar($db, new DateTimeImmutable((string) $tvPub['programada']));
ok($pr['publicadas'] >= 1, 'El cron la publica a su hora');
$fotos = array_values(array_filter(array_slice(lineasLog(), $marca), fn ($x) => str_ends_with((string) ($x['ruta'] ?? ''), '/photos')));
ok($fotos && str_contains($fotos[0]['ruta'], '/777888999/photos') && str_contains($fotos[0]['auth'], 'EAAtokenTuVocalia987654321'), 'Se publicó en la página de TuVocalía con el token de TuVocalía');
igual(Redes::buscar($db, $lid, (int) $tvPub['id'])['estado'], 'publicada', 'Queda publicada');

echo "== «Se publica sola» solo después de la primera semana\n";
$e3 = Empresas::crear($db, ['nombre' => 'Sola ' . $tag, 'estado' => 'activa', 'admin_correo' => "so$tag@tukan.ec", 'admin_nombre' => 'Sola'])['empresa_id'];
$lid3 = Lineas::guardarConexion($db, null, ['nombre' => 'Sola', 'telefono' => '0983661111', 'phone_number_id' => '8' . random_int(10000, 99999), 'waba_id' => '303', 'token' => 'EAAGtokenSola1234567890'], $e3);
Modulos::guardar($db, $e3, ['redes', 'marketing']);
$ps = RedesEquipo::guardarPagina($db, $lid3, ['nombre' => 'Mi Tienda', 'redes' => 'facebook', 'fb_pagina_id' => '123123123', 'token' => 'EAAtokenMiTienda123456789',
    'cierre' => '📲 WhatsApp: 099 000 0000', 'calendario' => "martes 10:00\njueves 10:00", 'aprobacion' => 'sola']);
RedesEquipo::guardarTema($db, $lid3, $ps, ['nombre' => 'Zapatos', 'ficha' => 'Zapatos de cuero hechos en Cuenca, tallas 35 a 44, envíos a todo el país.', 'frases' => "Hechos en Cuenca\nCuero de verdad"]);
$l3 = Lineas::buscar($db, $lid3);
$s1 = RedesEquipo::armarSemana($db, $l3, $ps, $sabado);
igual($s1['sola'], false, 'Primera semana: NO se aprueba sola');
ok(str_contains($s1['aviso'], 'primera semana'), 'Y se avisa que la primera la aprueba una persona');
igual(array_unique(array_column(RedesEquipo::deLaSemana($db, $lid3, $s1['semana']), 'estado')), ['borrador'], 'Quedan en borrador');
RedesEquipo::aprobarSemana($db, $l3, $s1['semana'], null, $sabado);
$s2 = RedesEquipo::armarSemana($db, $l3, $ps, $sabado->modify('+1 week'));
igual($s2['sola'], true, 'Después de aprobar una semana a mano, la siguiente se aprueba sola');
igual(array_unique(array_column(RedesEquipo::deLaSemana($db, $lid3, $s2['semana']), 'estado')), ['programada'], 'Y queda programada para publicarse a su hora');

echo "== El cron del sábado\n";
$db->prepare("UPDATE redes_paginas SET ultima_semana = '' WHERE linea_id = ?")->execute([$lid3]);
igual(RedesEquipo::procesar($db, new DateTimeImmutable('2026-12-18 20:00')), 0, 'Viernes: todavía no arma nada');
igual(RedesEquipo::procesar($db, new DateTimeImmutable('2026-12-19 08:59')), 0, 'Sábado antes de las 9: tampoco');
$arm = RedesEquipo::procesar($db, new DateTimeImmutable('2026-12-19 09:05'));
ok($arm >= 3, "Sábado 9:05: arma la semana siguiente de las páginas automáticas ($arm)");
igual(RedesEquipo::procesar($db, new DateTimeImmutable('2026-12-19 09:06')), 0, 'Un minuto después no repite');
igual(count(RedesEquipo::deLaSemana($db, $lid, '2026-W52')), 9, 'Tukán y TuVocalía tienen su semana 52');
Modulos::guardar($db, $e3, []);
$db->prepare("UPDATE redes_paginas SET ultima_semana = '' WHERE linea_id = ?")->execute([$lid3]);
igual(RedesEquipo::procesar($db, new DateTimeImmutable('2026-12-26 10:00')) >= 2, true, 'Semana siguiente: arma las de Tukán');
igual(count(RedesEquipo::deLaSemana($db, $lid3, '2027-W01')), 0, 'Pero no la de una cuenta con el módulo apagado');

echo "== Órdenes cortas («Dímelo por voz» o WhatsApp del dueño)\n";
$casos = ['arma la semana' => 'armar', 'Arma la semana de TuVocalía' => 'armar', 'aprueba la semana' => 'aprobar', 'apruébalas, las publicaciones de la semana' => 'aprobar',
          '¿Cómo va la semana de redes?' => 'estado', 'arma la semana otra vez' => 'otra_vez', 'prepara las publicaciones de facebook' => 'armar'];
foreach ($casos as $t => $que) { igual(RedesEquipo::ordenCorta($t)['que'] ?? null, $que, "«{$t}» → $que"); }
igual(RedesEquipo::ordenCorta('Arma la semana de TuVocalía')['pagina'], 'tuvocalia', 'Entiende de qué página');
igual(RedesEquipo::ordenCorta('arma las publicaciones de la semana')['pagina'], '', '«de la semana» no es una página');
foreach (['Mándale a Ana que su pedido llega la semana que viene', 'Hazle seguimiento a María en 3 días', 'Cotízale a Carlos 2 cortes', '¿Cuánto vendimos esta semana a los clientes?'] as $t) {
    igual(RedesEquipo::ordenCorta($t), null, "«{$t}» no es de redes (sigue a la IA de siempre)");
}
$db->prepare("UPDATE redes_publicaciones SET estado = 'borrador' WHERE linea_id = ? AND semana = '2026-W52'")->execute([$lid]);
$hoy = new DateTimeImmutable('2026-12-19 12:00');
$nIa = llamadasIa();
$o = Voz::ordenar($db, $linea(), 'cómo va la semana', null, 'panel', null, null, $hoy);
igual([$o['estado'], $o['accion']], ['respondida', 'redes_semana'], '«cómo va la semana»: responde al momento');
ok(str_contains((string) $o['resumen'], 'del lunes 21 al domingo 27 de diciembre') && str_contains((string) $o['resumen'], 'Faltan aprobar 9'), 'Con la semana y lo que falta aprobar');
$o = Voz::ordenar($db, $linea(), 'aprueba la semana de TuVocalía', null, 'panel', null, null, $hoy);
igual([$o['estado'], $o['accion']], ['borrador', 'redes_semana'], '«aprueba la semana de TuVocalía»: borrador para confirmar con Aprobar');
igual((int) $o['datos']['pagina_id'], (int) $tv['id'], 'Solo la de TuVocalía');
$ap = Voz::aprobar($db, $linea(), (int) $o['id'], null, $hoy);
ok($ap['ok'] && str_contains($ap['texto'], 'Aprobadas 3'), 'Al tocar Aprobar: 3 aprobadas → «' . $ap['texto'] . '»');
igual(count(array_filter(RedesEquipo::deLaSemana($db, $lid, '2026-W52', (int) $tk['id']), fn ($x) => $x['estado'] === 'borrador')), 6, 'Las de Tukán siguen esperando');
$o = Voz::ordenar($db, $linea(), 'arma la semana de la página de pepito', null, 'panel', null, null, $hoy);
igual($o['estado'], 'fallida', 'Una página que no existe: dice cuáles hay');
ok(str_contains((string) $o['resultado'], 'Tukán Software'), 'Y nombra las páginas');
igual(llamadasIa(), $nIa, 'Las órdenes cortas no gastan IA');
$o = Voz::ordenar($db, $linea(), 'arma la semana', null, 'panel', null, null, new DateTimeImmutable('2026-12-27 10:00'));
igual($o['estado'], 'respondida', '«arma la semana» un domingo: la arma al momento (o dice que ya estaba)');
ok(str_contains((string) $o['resumen'], 'Semana armada'), 'Y cuenta qué armó');

echo "== Revisión: reglas de ventas sin falsos positivos ni negativos\n";
foreach (['Ud. puede agendar desde el celular', 'Vende una tarjeta de regalo a tus clientes', 'Controla tus camionetas 4x4 y su mantenimiento'] as $bueno) {
    igual(RedesEquipo::revisarReglas($bueno), null, "Sí pasa: «{$bueno}»");
}
foreach (['2x1 en cortes', 'Grandes rebajas', 'Te damos un obsequio', 'Free trial'] as $malo) {
    ok(RedesEquipo::revisarReglas($malo) !== null, "No pasa: «{$malo}»");
}
falla(fn () => RedesEquipo::guardarTema($db, $lid, (int) $tk['id'], ['nombre' => 'Promoción navideña', 'ficha' => str_repeat('Un programa para tu negocio. ', 3)]), 'no se puede decir', 'El nombre del tema también cumple las reglas');
falla(fn () => RedesEquipo::guardarTema($db, $lid, (int) $tk['id'], ['nombre' => 'Nuevo', 'ficha' => str_repeat('Un programa para tu negocio. ', 3), 'hashtags' => '#Tukan #Oferta']), 'no se puede decir', 'Y los hashtags del tema (nada de #Oferta)');

echo "== Revisión: volver a cargar el JSON no cambia la conexión ni prende temas apagados\n";
$db->prepare("UPDATE redes_temas SET activo = false WHERE pagina_id = ? AND nombre = 'TuGym'")->execute([(int) $tk['id']]);
$j2 = $json;
$j2['paginas'][1]['fb_pagina_id'] = '999999999';
RedesEquipo::importar($db, $lid, $j2);
igual(RedesEquipo::pagina($db, $lid, (int) $tv['id'])['fb_pagina_id'], '777888999', 'TuVocalía conserva su ID de Facebook');
$st = $db->prepare("SELECT activo FROM redes_temas WHERE pagina_id = ? AND nombre = 'TuGym'");
$st->execute([(int) $tk['id']]);
igual((bool) $st->fetchColumn(), false, 'TuGym sigue apagado');

echo "== Revisión: sin «demo» donde el cierre no la ofrece (WhatsApp Tukán, la Tienda)\n";
$temaWa = array_values(array_filter(RedesEquipo::temas($db, (int) $tk['id']), fn ($x) => $x['nombre'] === 'WhatsApp Tukán'))[0];
$temaTi = array_values(array_filter(RedesEquipo::temas($db, (int) $tk['id']), fn ($x) => $x['nombre'] === 'Tienda Tukán'))[0];
$temaSalon = array_values(array_filter(RedesEquipo::temas($db, (int) $tk['id']), fn ($x) => $x['nombre'] === 'TuSalón'))[0];
igual([RedesEquipo::conDemo($temaWa, $tk), RedesEquipo::conDemo($temaTi, $tk), RedesEquipo::conDemo($temaSalon, $tk)], [false, false, true], 'WhatsApp Tukán y la Tienda sin demo; TuSalón con demo');
$sinDemo = true;
for ($v = 0; $v < 4; $v++) { $sinDemo = $sinDemo && !preg_match('/demo/i', RedesEquipo::plantilla($temaWa, $v, false)['cuerpo']); }
ok($sinDemo, 'La plantilla sin demo nunca dice «demo»');
$pd = RedesEquipo::guardarPagina($db, $lid, ['nombre' => 'Prueba Demo', 'redes' => 'facebook', 'cierre' => "📲 WhatsApp: 098 366 2181\n👉 Pide tu demo",
    'calendario' => "lunes 10:00\nmartes 10:00", 'automatico' => '0']);
RedesEquipo::guardarTema($db, $lid, $pd, ['nombre' => 'Con Demo', 'ficha' => 'Programa para ordenar tu negocio desde el celular, con reportes claros.']);
RedesEquipo::guardarTema($db, $lid, $pd, ['nombre' => 'Mensajería', 'ficha' => 'Mensajes de WhatsApp para tu negocio con varios asesores a la vez.', 'cierre' => '📲 WhatsApp: 098 366 2181']);
$nIa0 = count(lineasLog());
$rd = RedesEquipo::armarSemana($db, $linea(), $pd, $sabado);
igual([$rd['con_ia'], $rd['plantilla']], [1, 1], 'La IA ofreció demo en las dos: la del tema sin demo sale de la plantilla');
$sisD = '';
foreach (array_slice(lineasLog(), $nIa0) as $x) { if (str_contains((string) ($x['cuerpo']['system'] ?? ''), 'MARKETING_TUKAN')) { $sisD = json_encode($x['cuerpo'], JSON_UNESCAPED_UNICODE); } }
ok(str_contains($sisD, 'demo: no') && str_contains($sisD, 'demo: sí'), 'A la IA se le dice qué tema tiene demo');
$pubD = array_values(array_filter(RedesEquipo::deLaSemana($db, $lid, $rd['semana'], $pd), fn ($x) => $x['tema_nombre'] === 'Mensajería'))[0];
ok(!preg_match('/demo/i', $pubD['texto']), 'La publicación del tema sin demo no dice «demo»');

echo "== Revisión: «armar otra vez» que falla a la mitad no deja borradores sin imagen\n";
function contarArchivos(): int { $n = 0; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) getenv('TUWA_ARCHIVOS'), FilesystemIterator::SKIP_DOTS)) as $f) { $f->isFile() && $n++; } return $n; }
$antes = RedesEquipo::deLaSemana($db, $lid, $rd['semana'], $pd);
$archivos0 = contarArchivos();
$temaSin = (int) $pubD['tema_id'];
$db->exec("CREATE OR REPLACE FUNCTION prueba_falla_equipo() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.tema_id = $temaSin THEN RAISE EXCEPTION 'falla de prueba'; END IF; RETURN NEW; END \$\$");
$db->exec('CREATE TRIGGER prueba_falla_equipo BEFORE INSERT ON redes_publicaciones FOR EACH ROW EXECUTE FUNCTION prueba_falla_equipo()');
$fallo = false;
try { RedesEquipo::armarSemana($db, $linea(), $pd, $sabado, true); } catch (Throwable $x) { $fallo = true; }
$db->exec('DROP TRIGGER prueba_falla_equipo ON redes_publicaciones');
ok($fallo, 'La segunda publicación no se pudo guardar');
$despues = RedesEquipo::deLaSemana($db, $lid, $rd['semana'], $pd);
igual(array_column($despues, 'id'), array_column($antes, 'id'), 'Se deshace todo: siguen los borradores de antes');
ok(array_reduce($despues, fn ($c, $x) => $c && Archivos::ruta((string) $x['imagen_ruta']) !== null, true), 'Y con su imagen (no se borró el archivo)');
igual(contarArchivos(), $archivos0, 'Y la imagen nueva que no se guardó se borró');
$ro = RedesEquipo::armarSemana($db, $linea(), $pd, $sabado, true);
igual(count($ro['ids']), 2, '«Armar otra vez» sin falla: 2 nuevas');
igual(contarArchivos(), $archivos0, 'Las imágenes de los borradores reemplazados se borran (no quedan huérfanas)');

echo "== Revisión: si el cron marcó la semana porque falló, a mano sí se puede armar\n";
$db->prepare('DELETE FROM redes_publicaciones WHERE pagina_id = ?')->execute([$pd]);
$rs = RedesEquipo::armarSemana($db, $linea(), $pd, $sabado);
igual([$rs['ya'], count($rs['ids'])], [false, 2], 'Marcada pero sin publicaciones: la arma');
igual(RedesEquipo::armarSemana($db, $linea(), $pd, $sabado)['ya'], true, 'Ya con publicaciones: no repite');

echo "== Revisión: resumen con una publicación sin hora\n";
$db->prepare('UPDATE redes_publicaciones SET programada = NULL WHERE id = ?')->execute([$rs['ids'][0]]);
ok(str_contains(RedesEquipo::resumen($db, $lid, $rs['semana'], $pd), 'Sin hora'), 'Dice «Sin hora» (no la hora de ahora)');

echo "== Revisión: borrar una página borra las imágenes de sus publicaciones\n";
$rutasPd = array_column(RedesEquipo::deLaSemana($db, $lid, $rs['semana'], $pd), 'imagen_ruta');
RedesEquipo::borrarPagina($db, $lid, $pd);
ok($rutasPd && array_reduce($rutasPd, fn ($c, $r) => $c && Archivos::ruta((string) $r) === null, true), 'No quedan archivos huérfanos');

echo "== Revisión: el cron no se tapa con páginas de cuentas apagadas\n";
for ($k = 0; $k < 5; $k++) {
    $db->prepare("INSERT INTO redes_paginas (linea_id, clave, nombre, calendario) VALUES (?, ?, ?, '[{\"dia\":1,\"hora\":\"10:00\"}]')")->execute([$lid3, "apagada$k", "Apagada $k"]);
}
$e4 = Empresas::crear($db, ['nombre' => 'Cuarta ' . $tag, 'estado' => 'activa', 'admin_correo' => "cu$tag@tukan.ec", 'admin_nombre' => 'Cuarta'])['empresa_id'];
$lid4 = Lineas::guardarConexion($db, null, ['nombre' => 'Cuarta', 'telefono' => '0983662222', 'phone_number_id' => '8' . random_int(10000, 99999), 'waba_id' => '304', 'token' => 'EAAGtokenCuarta1234567890'], $e4);
Modulos::guardar($db, $e4, ['redes', 'marketing']);
$p4 = RedesEquipo::guardarPagina($db, $lid4, ['nombre' => 'Cuarta Página', 'redes' => 'facebook', 'calendario' => 'lunes 10:00']);
RedesEquipo::guardarTema($db, $lid4, $p4, ['nombre' => 'Algo', 'ficha' => 'Un producto muy bueno para tu negocio, hecho en Ecuador.']);
RedesEquipo::procesar($db, new DateTimeImmutable('2027-01-09 10:00'));
igual(count(RedesEquipo::deLaSemana($db, $lid4, '2027-W02')), 1, 'La página de la cuarta cuenta también se arma');

echo "== Revisión: órdenes cortas que NO son de redes\n";
foreach (['haz un resumen de la semana', 'genera el reporte de la semana', '¿Cuántas citas hay esta semana?', 'crea una publicación de facebook sobre el nuevo corte',
          'que hay pendiente esta semana', 'prepara la factura de la semana'] as $t) {
    igual(RedesEquipo::ordenCorta($t), null, "«{$t}» no es una orden corta de redes");
}
igual(RedesEquipo::ordenCorta('arma la semana de nuevo'), ['que' => 'otra_vez', 'pagina' => '', 'explicita' => false], '«de nuevo» no es una página');
igual(RedesEquipo::ordenCorta('aprueba las publicaciones de esta semana')['pagina'] ?? null, '', '«de esta semana» no es una página');
igual(RedesEquipo::ordenCorta('arma las publicaciones para la próxima semana')['pagina'] ?? null, '', '«para la próxima semana» tampoco');
$o = Voz::ordenar($db, $linea(), 'aprueba la semana de vacaciones', null, 'panel', null, null, $hoy);
ok(($o['accion'] ?? '') !== 'redes_semana', '«aprueba la semana de vacaciones» (sin esa página) sigue a la IA de siempre');

echo "== Es un módulo propio, incluido en el plan con IA\n";
igual(isset(Modulos::LISTA['marketing']), true, 'El módulo «marketing» existe');
igual(in_array('marketing', Modulos::PLANES['todo_ia'][4], true), true, 'Viene en Todo incluido + IA');
igual(in_array('marketing', Modulos::PLANES['todo'][4], true), false, 'No viene en el plan sin IA');
igual((float) Modulos::PRECIOS['marketing'], 0.0, 'No se cobra aparte');
$e5 = Empresas::crear($db, ['nombre' => 'SinEquipo ' . $tag, 'estado' => 'activa', 'admin_correo' => "se$tag@tukan.ec", 'admin_nombre' => 'Sin'])['empresa_id'];
$lid5 = Lineas::guardarConexion($db, null, ['nombre' => 'Sin equipo', 'telefono' => '0983665555', 'phone_number_id' => '8' . random_int(10000, 99999), 'waba_id' => '305', 'token' => 'EAAGtokenSinEq1234567890'], $e5);
Modulos::guardar($db, $e5, ['redes']);
igual(RedesEquipo::activo(Empresas::buscar($db, $e5)), false, 'Solo «redes»: el equipo no está activo');
$p5 = RedesEquipo::guardarPagina($db, $lid5, ['nombre' => 'Pag5', 'redes' => 'facebook', 'calendario' => 'lunes 10:00']);
RedesEquipo::guardarTema($db, $lid5, $p5, ['nombre' => 'Algo', 'ficha' => 'Una ficha de prueba suficientemente larga para pasar.']);
igual(RedesEquipo::hacerOrden($db, Lineas::buscar($db, $lid5), ['que' => 'armar', 'pagina' => ''])['tipo'], 'fallida', 'Sin el módulo, «arma la semana» dice que no está en el plan');
$db->prepare("UPDATE redes_paginas SET ultima_semana = '' WHERE linea_id = ?")->execute([$lid5]);
RedesEquipo::procesar($db, new DateTimeImmutable('2027-01-02 10:00'));
igual(count(RedesEquipo::deLaSemana($db, $lid5, '2027-W01')), 0, 'Y el cron no le arma nada');
Modulos::aplicarPlan($db, $e5, 'todo_ia');
igual(RedesEquipo::activo(Empresas::buscar($db, $e5)), true, 'Con el plan con IA, sí');

echo "== Programas nuevos que se suman solos\n";
$fuente = rtrim($sim, '/') . '/programas.json';
RedesEquipo::guardarPagina($db, $lid, ['fuente' => $fuente], (int) $tk['id']);
falla(fn () => RedesEquipo::guardarPagina($db, $lid, ['fuente' => 'http://otro.sitio/lista.json'], (int) $tk['id']), 'https://', 'La lista tiene que ser https');
falla(fn () => RedesEquipo::leerFuente('https://127.0.0.1/lista.json'), 'no se pudo llegar', 'Nunca a la red interna del servidor');
$antesSalon = array_values(array_filter(RedesEquipo::temas($db, (int) $tk['id'], false), fn ($t) => $t['nombre'] === 'TuSalón'))[0];
$nTemas = count(RedesEquipo::temas($db, (int) $tk['id'], false));
$rs = RedesEquipo::sincronizar($db, $linea(), (int) $tk['id']);
igual($rs['nuevos'], ['TuVeterinaria', 'TuGuardería Infantil', 'Mensajes Sin Demo'], 'Se suman TuVeterinaria, TuGuardería Infantil y el nuevo sin demo');
igual(count($rs['saltados']), 1, 'El que dice «gratis» se salta');
igual(count(RedesEquipo::temas($db, (int) $tk['id'], false)), $nTemas + 3, '3 temas más');
$despuesSalon = array_values(array_filter(RedesEquipo::temas($db, (int) $tk['id'], false), fn ($t) => $t['nombre'] === 'TuSalón'))[0];
igual($despuesSalon['ficha'], $antesSalon['ficha'], 'TuSalón (ya estaba) no se cambia');
$porNombre = [];
foreach (RedesEquipo::temas($db, (int) $tk['id'], false) as $t) { $porNombre[$t['nombre']] = $t; }
igual($porNombre['TuVeterinaria']['cierre'], '', 'Con demo usa el cierre de la página');
igual($porNombre['Mensajes Sin Demo']['cierre'], '📲 WhatsApp: 098 366 2181', 'Sin demo trae su propio cierre');
ok((int) $porNombre['TuVeterinaria']['orden'] > (int) $antesSalon['orden'], 'Los nuevos entran al final del turno');
igual(RedesEquipo::sincronizar($db, $linea(), (int) $tk['id'])['nuevos'], [], 'Otra vez: no repite');
$db->prepare("UPDATE redes_temas SET activo = false WHERE pagina_id = ? AND nombre = 'TuVeterinaria'")->execute([(int) $tk['id']]);
RedesEquipo::sincronizar($db, $linea(), (int) $tk['id']);
igual((bool) array_values(array_filter(RedesEquipo::temas($db, (int) $tk['id'], false), fn ($t) => $t['nombre'] === 'TuVeterinaria'))[0]['activo'], false, 'Si el dueño apaga uno, no se vuelve a prender solo');
$db->prepare("UPDATE redes_temas SET activo = true WHERE pagina_id = ? AND nombre = 'TuVeterinaria'")->execute([(int) $tk['id']]);
$db->prepare("DELETE FROM redes_temas WHERE pagina_id = ? AND nombre IN ('TuVeterinaria', 'TuGuardería Infantil', 'Mensajes Sin Demo')")->execute([(int) $tk['id']]);
$db->prepare("UPDATE redes_paginas SET ultima_semana = '' WHERE id = ?")->execute([(int) $tk['id']]);
RedesEquipo::procesar($db, new DateTimeImmutable('2027-01-09 09:30'));
igual(count(array_filter(RedesEquipo::temas($db, (int) $tk['id'], false), fn ($t) => $t['nombre'] === 'TuVeterinaria')), 1, 'El cron del sábado los suma solo antes de armar');
RedesEquipo::guardarPagina($db, $lid, ['fuente' => rtrim($sim, '/') . '/programas_malo.json'], (int) $tk['id']);
falla(fn () => RedesEquipo::sincronizar($db, $linea(), (int) $tk['id']), 'no se pudo leer', 'Una lista mala da un error claro');
$db->prepare("UPDATE redes_paginas SET ultima_semana = '' WHERE id = ?")->execute([(int) $tk['id']]);
ok(RedesEquipo::procesar($db, new DateTimeImmutable('2027-01-16 09:30')) >= 1, 'Y con la lista mala la semana se arma igual');
$pl = RedesEquipo::plantilla(['nombre' => 'TuGym', 'frases' => 'Socios al día', 'ficha' => 'Ficha del gimnasio.'], 0);
ok(!str_contains($pl['cuerpo'], '*'), 'La plantilla no lleva *asteriscos* (en Facebook se verían tal cual)');

echo "\nEquipo de marketing: $bien bien, $mal mal\n";
echo $mal === 0 ? "EQUIPO DE MARKETING: TODO BIEN\n" : "EQUIPO DE MARKETING: HAY FALLAS\n";
exit($mal === 0 ? 0 : 1);
