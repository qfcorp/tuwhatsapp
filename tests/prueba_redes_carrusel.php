<?php
declare(strict_types=1);

/**
 * (19 dic 2026) CARRUSEL en «Contenido para redes»: imágenes extra (columna imagenes_extra), enlace público por número de imagen
 * (el token de la imagen 1 es el mismo de siempre), Facebook (fotos sin publicar + /feed con attached_media), Instagram (hijos
 * is_carousel_item + contenedor CAROUSEL con children), el cron, errores, borrar sin dejar archivos y el script bin/redes_carrusel.php.
 * Sin imágenes extra todo tiene que salir EXACTAMENTE igual que antes. Meta SIMULADO (tests/meta_simulado.php); nunca se llama a Meta de verdad.
 * Uso: bash tests/correr.sh (en una base de prueba limpia).
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
$socket = stream_socket_server('tcp://127.0.0.1:0');
$puertoWeb = (int) parse_url('http://' . stream_socket_get_name($socket, false), PHP_URL_PORT);
fclose($socket);
$urlWeb = 'http://127.0.0.1:' . $puertoWeb;
foreach (['TUWA_LLAVE' => str_repeat('cd', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba', 'TUKAN_IA_ENV' => '/no/existe',
          'TUKAN_IA_CLAVE' => 'sk-ant-prueba-buena-0123456789', 'TUKAN_IA_URL' => $sim, 'TUKAN_IA_ESPERA_MS' => '0', 'TUKAN_IA_REINTENTOS' => '0',
          'TUWA_URL' => $urlWeb, 'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Archivos, Empresas, Lineas, Modulos, Redes, RedesEquipo};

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
if (!str_contains((string) getenv('TUWA_DB_NAME'), 'prueba') && !str_contains((string) getenv('TUWA_DB_NAME'), 'tuwa_')) exit("Por seguridad, solo en una base de prueba.\n");
$db = db();
$logSim = (string) getenv('SIM_LOG');
function lineasLog(string $f): array { $r = []; foreach (file($f) ?: [] as $l) { $x = json_decode($l, true); if ($x) { $r[] = $x; } } return $r; }
/** POST a Facebook/Instagram desde la marca $desde (número de líneas del registro). */
function pedidosMeta(int $desde = 0): array
{
    $r = [];
    foreach (array_slice(lineasLog((string) getenv('SIM_LOG')), $desde) as $x) {
        if (preg_match('#/(photos|media|media_publish|feed)$#', (string) ($x['ruta'] ?? '')) && ($x['metodo'] ?? '') === 'POST') { $r[] = $x; }
    }
    return $r;
}
/** Lo que anotó el simulador aparte (FB_FOTO, FB_FEED) desde la marca. */
function anotados(string $metodo, int $desde): array
{
    return array_values(array_filter(array_slice(lineasLog((string) getenv('SIM_LOG')), $desde), fn ($x) => ($x['metodo'] ?? '') === $metodo));
}
$fin = fn (array $ped) => array_map(fn ($x) => preg_replace('#^.*/(\d+)/#', '', $x['ruta']), $ped);
$campos = function (array $x): array { parse_str(is_string($x['cuerpo']) ? $x['cuerpo'] : '', $c); return $c; };
$marca = fn () => count(lineasLog((string) getenv('SIM_LOG')));
file_put_contents($logSim, '');
$jpeg = function (int $w, int $h, array $rgb): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
    ob_start(); imagejpeg($im, null, 90); $b = (string) ob_get_clean(); imagedestroy($im); return $b;
};
$png = function (int $w, int $h, array $rgb): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
    ob_start(); imagepng($im); $b = (string) ob_get_clean(); imagedestroy($im); return $b;
};
$color = function (string $bytes): array {
    $im = imagecreatefromstring($bytes);
    $c = imagecolorat($im, 540, 540);
    return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
};
$cerca = fn (array $a, array $b) => abs($a[0] - $b[0]) < 12 && abs($a[1] - $b[1]) < 12 && abs($a[2] - $b[2]) < 12;
$ROJO = [200, 20, 20]; $VERDE = [20, 180, 40]; $AZUL = [20, 40, 200]; $AMARILLO = [230, 210, 20];

// ---------------------------------------------------------------- cuenta
$tag = bin2hex(random_bytes(3));
$e = Empresas::crear($db, ['nombre' => 'Carrusel ' . $tag, 'estado' => 'activa', 'admin_correo' => "cr$tag@tienda.ec", 'admin_nombre' => 'Dueña'])['empresa_id'];
$lid = Lineas::guardarConexion($db, null, ['nombre' => 'Tienda Carrusel', 'telefono' => '0996407777', 'phone_number_id' => '7' . random_int(10000, 99999), 'waba_id' => '206', 'token' => 'EAAGtokenCarrusel1234567890'], $e);
Modulos::aplicarPlan($db, $e, 'todo_ia');
$linea = fn () => Lineas::buscar($db, $lid);
$tokenPag = 'EAAPaginaTokenCarrusel0123456789abc';
Redes::guardarConfig($db, $lid, ['fb_pagina_id' => '1000333444', 'ig_id' => '1784140000333', 'token' => $tokenPag]);

echo "== Base: columna imagenes_extra\n";
$col = $db->query("SELECT data_type, column_default, is_nullable FROM information_schema.columns WHERE table_name = 'redes_publicaciones' AND column_name = 'imagenes_extra'")->fetch();
ok($col && $col['data_type'] === 'jsonb' && str_contains((string) $col['column_default'], "'[]'") && $col['is_nullable'] === 'NO', 'Columna imagenes_extra jsonb, no nula, con «[]» por defecto');
$id0 = Redes::crear($db, $linea(), ['texto' => 'Publicación normal de una imagen.', 'hashtags' => '#uno', 'red' => 'ambas']);
$p0 = Redes::buscar($db, $lid, $id0);
igual([Redes::imagenesExtra($p0), Redes::cuantasImagenes($p0)], [[], 1], 'Una publicación nueva no tiene imágenes extra (1 imagen)');
igual([Redes::imagenesExtra(['imagenes_extra' => 'basura']), Redes::imagenesExtra(['imagenes_extra' => null]), Redes::imagenesExtra('["a/b.jpg",""]')], [[], [], ['a/b.jpg']], 'imagenesExtra() aguanta JSON malo, nulo y rutas vacías');

echo "== Tokens y enlaces por número de imagen\n";
$v = time() + 3600;
$llave = hash('sha256', 'redes-imagen|' . str_repeat('cd', 32), true);
igual(Redes::tokenImagen($id0, $v), $v . '.' . substr(hash_hmac('sha256', "redes|$id0|$v", $llave), 0, 40), 'El token de la imagen 1 (n=0) es EXACTAMENTE el de antes');
igual(Redes::tokenImagen($id0, $v, 0), Redes::tokenImagen($id0, $v), 'n=0 explícito = sin n');
ok(Redes::tokenImagen($id0, $v, 1) !== Redes::tokenImagen($id0, $v) && Redes::tokenImagen($id0, $v, 1) !== Redes::tokenImagen($id0, $v, 2), 'Cada imagen del carrusel tiene su propio token');
igual([Redes::tokenValido($id0, Redes::tokenImagen($id0, $v, 2), null, 2), Redes::tokenValido($id0, Redes::tokenImagen($id0, $v, 2)), Redes::tokenValido($id0, Redes::tokenImagen($id0, $v), null, 2),
       Redes::tokenValido($id0, Redes::tokenImagen($id0, $v, 2), null, 3), Redes::tokenValido($id0, Redes::tokenImagen($id0, $v)), Redes::tokenValido($id0, Redes::tokenImagen($id0, $v, 1), null, -1)],
      [true, false, false, false, true, false], 'tokenValido() con número: solo vale para su imagen (y el de la 1 sigue valiendo)');
ok(Redes::tokenValido($id0, Redes::tokenImagen($id0, time() - 5, 1), null, 1) === false, 'Token de una imagen del carrusel vencido: no vale');
$u0 = Redes::urlImagen($id0);
ok(str_starts_with($u0, $urlWeb . '/redes_imagen.php?i=' . $id0 . '&t=') && !str_contains($u0, 'n='), 'urlImagen($id) igual que antes (sin «n»)');
parse_str((string) parse_url(Redes::urlImagen($id0, 2), PHP_URL_QUERY), $q2);
ok(($q2['n'] ?? '') === '2' && Redes::tokenValido($id0, $q2['t'], null, 2), 'urlImagen($id, 2) lleva n=2 y su token');

echo "== Armado para Meta\n";
igual(Redes::camposFeedCarrusel("Hola\n\n#a", ['111', '222', '333']), ['message' => "Hola\n\n#a", 'attached_media[0]' => '{"media_fbid":"111"}', 'attached_media[1]' => '{"media_fbid":"222"}', 'attached_media[2]' => '{"media_fbid":"333"}'],
      'Facebook: message y attached_media[i] = {"media_fbid":"ID"} (JSON)');
igual(Redes::camposCarruselInstagram(['17901', '17902', '17903', '17904'], 'Pie'), ['media_type' => 'CAROUSEL', 'children' => '17901,17902,17903,17904', 'caption' => 'Pie'],
      'Instagram: media_type=CAROUSEL, children separados por coma y caption');

echo "== Poner imágenes extra\n";
$idC = Redes::crear($db, $linea(), ['texto' => 'Mira estas 4 capturas reales del programa.', 'hashtags' => '#tukan #carrusel', 'red' => 'ambas']);
Redes::cambiarImagenBytes($db, $linea(), $idC, $jpeg(1080, 1080, $ROJO));
Redes::aprobar($db, $linea(), $idC);
Redes::ponerImagenesExtra($db, $linea(), $idC, [$jpeg(800, 800, $VERDE), $png(1200, 900, $AZUL), $jpeg(1080, 1350, $AMARILLO)]);
$pc = Redes::buscar($db, $lid, $idC);
$extras = Redes::imagenesExtra($pc);
igual([count($extras), Redes::cuantasImagenes($pc)], [3, 4], 'Quedan 3 extra (4 imágenes en total)');
$tams = array_map(fn ($r) => getimagesize((string) Archivos::ruta($r)), $extras);
ok(count(array_filter($tams, fn ($t) => $t && $t[0] === 1080 && $t[1] === 1080 && $t[2] === IMAGETYPE_JPEG)) === 3, 'Cada extra se guarda como JPG 1080x1080 (también la PNG y la no cuadrada)');
ok($cerca($color((string) file_get_contents((string) Archivos::ruta($extras[0]))), $VERDE) && $cerca($color((string) file_get_contents((string) Archivos::ruta($extras[1]))), $AZUL), 'En el orden en que se pasaron');
igual($pc['estado'], 'borrador', 'Cambiar las imágenes de una aprobada la vuelve a borrador (como la imagen principal)');
$viejas = array_map(fn ($r) => (string) Archivos::ruta($r), $extras);
Redes::ponerImagenesExtra($db, $linea(), $idC, [$jpeg(1080, 1080, $VERDE), $jpeg(1080, 1080, $AZUL), $jpeg(1080, 1080, $AMARILLO)]);
ok(!array_filter($viejas, 'is_file'), 'Reemplazarlas borra los archivos de las anteriores');
$antes = Redes::buscar($db, $lid, $idC)['imagenes_extra'];
falla(fn () => Redes::ponerImagenesExtra($db, $linea(), $idC, array_fill(0, 10, $jpeg(10, 10, $ROJO))), 'hasta 10', 'Más de 9 extra (más de 10 en total): no');
falla(fn () => Redes::ponerImagenesExtra($db, $linea(), $idC, [$jpeg(1080, 1080, $ROJO), 'esto no es una imagen']), 'no se puede leer', 'Una imagen mala: no');
falla(fn () => Redes::ponerImagenesExtra($db, $linea(), $idC, ['']), 'vacía', 'Una imagen vacía: no');
igual(Redes::buscar($db, $lid, $idC)['imagenes_extra'], $antes, 'Si una falla, no se cambia nada');
falla(fn () => Redes::ponerImagenesExtra($db, $linea(), 999999, [$jpeg(10, 10, $ROJO)]), 'no existe', 'Publicación que no existe (o de otro número): no');
$idQ = Redes::crear($db, $linea(), ['texto' => 'Para quitarle las extra.', 'red' => 'facebook']);
Redes::ponerImagenesExtra($db, $linea(), $idQ, [$jpeg(100, 100, $ROJO)]);
$rq = (string) Archivos::ruta(Redes::imagenesExtra(Redes::buscar($db, $lid, $idQ))[0]);
Redes::ponerImagenesExtra($db, $linea(), $idQ, []);
igual([Redes::imagenesExtra(Redes::buscar($db, $lid, $idQ)), is_file($rq)], [[], false], 'Con una lista vacía vuelve a ser de una imagen (y se borra el archivo)');

echo "== Dirección pública de cada imagen (servidor web de verdad)\n";
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$puertoWeb", '-t', dirname(__DIR__) . '/public'], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $tubos);
register_shutdown_function(function () use ($proc) { @proc_terminate($proc); });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $puertoWeb)) { break; } usleep(100000); }
$http = function (string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $c = (string) curl_exec($ch);
    $r = [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE), $c];
    curl_close($ch);
    return $r;
};
$colores = [];
for ($n = 0; $n < 4; $n++) {
    [$cod, $tipo, $cuerpo] = $http(Redes::urlImagen($idC, $n));
    $colores[] = $cod === 200 && $tipo === 'image/jpeg' ? $color($cuerpo) : null;
}
ok($colores[0] && $cerca($colores[0], $ROJO) && $cerca($colores[1], $VERDE) && $cerca($colores[2], $AZUL) && $cerca($colores[3], $AMARILLO), 'n=0..3 entregan la principal y cada extra, en orden');
$t1 = Redes::tokenImagen($idC, null, 1);
igual([$http("$urlWeb/redes_imagen.php?i=$idC&n=2&t=$t1")[0], $http("$urlWeb/redes_imagen.php?i=$idC&t=$t1")[0], $http("$urlWeb/redes_imagen.php?i=$idC&n=1&t=" . Redes::tokenImagen($idC))[0]], [404, 404, 404],
      'El token de una imagen no sirve para otra (ni para la principal, ni al revés)');
igual([$http(Redes::urlImagen($idC, 4))[0], $http("$urlWeb/redes_imagen.php?i=$idC&n=abc&t=$t1")[0], $http("$urlWeb/redes_imagen.php?i=$idC&n=99&t=" . Redes::tokenImagen($idC, null, 99))[0]], [404, 404, 404],
      'Número que no existe, que no es número o fuera de rango: 404');
igual($http(Redes::urlImagen($id0))[0], 200, 'Publicación sin extra: la imagen 1 se sigue entregando igual');
igual($http(Redes::urlImagen($id0, 1))[0], 404, 'Publicación sin extra: n=1 no existe');

echo "== Sin imágenes extra: Facebook e Instagram EXACTAMENTE como antes\n";
Redes::aprobar($db, $linea(), $id0);
$m = $marca();
igual(Redes::publicarAhora($db, $linea(), $id0)['ok'], true, 'Publicada en las dos redes');
$ped = pedidosMeta($m);
igual($fin($ped), ['photos', 'media', 'media_publish'], 'Los mismos 3 pedidos de siempre: /photos, /media, /media_publish (sin /feed ni carrusel)');
$foto = anotados('FB_FOTO', $m);
igual([$foto[0]['post']['published'] ?? null, $foto[0]['post']['caption'] ?? null, $foto[0]['archivo'] ?? null], ['true', "Publicación normal de una imagen.\n\n#uno", 'publicacion.jpg'], 'Facebook: una foto publicada con el texto, como siempre');
$c1 = $campos($ped[1]);
igual(array_keys($c1), ['image_url', 'caption'], 'Instagram: el contenedor solo lleva image_url y caption, como siempre');
ok(!str_contains($c1['image_url'], 'n=') && str_starts_with($c1['image_url'], $urlWeb . '/redes_imagen.php?i=' . $id0 . '&t='), 'Instagram: la image_url de siempre (sin «n»)');
$px = Redes::buscar($db, $lid, $id0);
ok($px['estado'] === 'publicada' && str_starts_with($px['fb_post_id'], '1000333444_') && str_starts_with($px['ig_post_id'], 'igpost_'), 'Guarda los IDs como siempre');

echo "== Carrusel en Facebook\n";
$idF = Redes::crear($db, $linea(), ['texto' => 'Carrusel solo en Facebook.', 'hashtags' => '#fb', 'red' => 'facebook']);
Redes::cambiarImagenBytes($db, $linea(), $idF, $jpeg(1080, 1080, $ROJO));
Redes::ponerImagenesExtra($db, $linea(), $idF, [$jpeg(1080, 1080, $VERDE), $jpeg(1080, 1080, $AZUL), $jpeg(1080, 1080, $AMARILLO)]);
Redes::aprobar($db, $linea(), $idF);
$m = $marca();
$r = Redes::publicarAhora($db, $linea(), $idF);
igual($r, ['ok' => true, 'error' => ''], 'Facebook: carrusel publicado');
$ped = pedidosMeta($m);
igual($fin($ped), ['photos', 'photos', 'photos', 'photos', 'feed'], 'Facebook: 4 fotos y luego /feed');
ok(str_ends_with($ped[4]['ruta'], '/1000333444/feed') && str_contains($ped[4]['auth'], $tokenPag), 'POST /{pagina}/feed con el token de la página');
$fotos = anotados('FB_FOTO', $m);
igual(array_map(fn ($f) => [$f['post']['published'] ?? null, isset($f['post']['caption']), $f['archivo']], $fotos), array_fill(0, 4, ['false', false, 'publicacion.jpg']),
      'Cada foto va como archivo, sin publicar (published=false) y sin texto');
$feed = anotados('FB_FEED', $m)[0] ?? [];
igual($feed['post']['message'] ?? null, "Carrusel solo en Facebook.\n\n#fb", 'El texto (con hashtags) va en message del /feed');
$adj = array_map(fn ($a) => json_decode($a, true), (array) ($feed['post']['attached_media'] ?? []));
ok(count($adj) === 4 && count(array_filter($adj, fn ($a) => is_array($a) && array_keys($a) === ['media_fbid'] && preg_match('/^91\d{8}$/', (string) $a['media_fbid']))) === 4
   && count(array_unique(array_column($adj, 'media_fbid'))) === 4, 'attached_media[0..3] = {"media_fbid": id de cada foto subida}');
$px = Redes::buscar($db, $lid, $idF);
ok($px['estado'] === 'publicada' && preg_match('/^1000333444_\d{5}$/', $px['fb_post_id']) === 1 && $px['ig_post_id'] === '', 'Guarda el ID del post del /feed');

echo "== Carrusel en Instagram\n";
$idI = Redes::crear($db, $linea(), ['texto' => 'Carrusel solo en Instagram.', 'hashtags' => '#ig', 'red' => 'instagram']);
Redes::cambiarImagenBytes($db, $linea(), $idI, $jpeg(1080, 1080, $ROJO));
Redes::ponerImagenesExtra($db, $linea(), $idI, [$jpeg(1080, 1080, $VERDE), $jpeg(1080, 1080, $AZUL), $jpeg(1080, 1080, $AMARILLO)]);
Redes::aprobar($db, $linea(), $idI);
$m = $marca();
igual(Redes::publicarAhora($db, $linea(), $idI)['ok'], true, 'Instagram: carrusel publicado (el simulador bajó cada imagen de su dirección pública)');
$ped = pedidosMeta($m);
igual($fin($ped), ['media', 'media', 'media', 'media', 'media', 'media_publish'], 'Instagram: 4 hijos, el contenedor CAROUSEL y publicar');
$hijos = array_map($campos, array_slice($ped, 0, 4));
$okHijos = true;
foreach ($hijos as $n => $h) {
    parse_str((string) parse_url((string) ($h['image_url'] ?? ''), PHP_URL_QUERY), $qh);
    $okHijos = $okHijos && ($h['is_carousel_item'] ?? '') === 'true' && !isset($h['caption']) && (int) ($qh['i'] ?? 0) === $idI
        && ($n === 0 ? !isset($qh['n']) : ($qh['n'] ?? '') === (string) $n) && Redes::tokenValido($idI, (string) ($qh['t'] ?? ''), null, $n);
}
ok($okHijos, 'Cada hijo: is_carousel_item=true, sin caption y la image_url de SU imagen (n=0..3) con su token');
$car = $campos($ped[4]);
$gets = array_values(array_filter(array_slice(lineasLog($logSim), $m), fn ($x) => ($x['metodo'] ?? '') === 'GET' && preg_match('#/179\d{7}$#', (string) $x['ruta'])));
igual(count($gets), 5, 'Revisa que estén listos (status_code) los 4 hijos y el carrusel');
ok(($car['media_type'] ?? '') === 'CAROUSEL' && count(explode(',', (string) ($car['children'] ?? ''))) === 4 && ($car['caption'] ?? '') === "Carrusel solo en Instagram.\n\n#ig" && !isset($car['image_url']),
   'Contenedor: media_type=CAROUSEL, children con los 4 y el texto con hashtags');
$idsGets = array_map(fn ($g) => preg_replace('#^.*/#', '', $g['ruta']), $gets);
igual(array_slice($idsGets, 0, 4), explode(',', (string) $car['children']), 'children = los ids de los 4 hijos, en orden');
$pubC = $campos($ped[5]);
igual($pubC['creation_id'] ?? '', $idsGets[4], 'media_publish publica el contenedor del carrusel');
$px = Redes::buscar($db, $lid, $idI);
ok($px['estado'] === 'publicada' && str_starts_with($px['ig_post_id'], 'igpost_') && $px['fb_post_id'] === '', 'Guarda el ID de Instagram');

echo "== Carrusel en las dos redes, programado: lo publica el cron\n";
$idA = Redes::crear($db, $linea(), ['texto' => 'Carrusel en las dos redes, a las 8.', 'hashtags' => '#ambas', 'red' => 'ambas']);
Redes::cambiarImagenBytes($db, $linea(), $idA, $jpeg(1080, 1080, $ROJO));
Redes::ponerImagenesExtra($db, $linea(), $idA, [$jpeg(1080, 1080, $VERDE), $jpeg(1080, 1080, $AZUL), $jpeg(1080, 1080, $AMARILLO)]);
igual(Redes::aprobar($db, $linea(), $idA, (new DateTimeImmutable('+1 hour'))->format('Y-m-d\TH:i')), 'programada', 'Aprobar con hora: «programada»');
$m = $marca();
igual(Redes::procesar($db, new DateTimeImmutable('+30 minutes')), ['publicadas' => 0, 'fallidas' => 0], 'Antes de la hora no sale');
igual(Redes::procesar($db, new DateTimeImmutable('+2 hours')), ['publicadas' => 1, 'fallidas' => 0], 'A la hora el cron la publica');
igual($fin(pedidosMeta($m)), ['photos', 'photos', 'photos', 'photos', 'feed', 'media', 'media', 'media', 'media', 'media', 'media_publish'], 'Carrusel en Facebook y en Instagram');
$px = Redes::buscar($db, $lid, $idA);
ok($px['estado'] === 'publicada' && $px['fb_post_id'] !== '' && $px['ig_post_id'] !== '', 'Publicada con los dos IDs');
falla(fn () => Redes::ponerImagenesExtra($db, $linea(), $idA, [$jpeg(10, 10, $ROJO)]), 'ya está publicada', 'Una ya publicada no cambia sus imágenes');

echo "== Errores\n";
$idE = Redes::crear($db, $linea(), ['texto' => 'Esto va a FALLAR_FB en el carrusel.', 'red' => 'ambas']);
Redes::ponerImagenesExtra($db, $linea(), $idE, [$jpeg(1080, 1080, $VERDE)]);
Redes::aprobar($db, $linea(), $idE);
$r = Redes::publicarAhora($db, $linea(), $idE);
$px = Redes::buscar($db, $lid, $idE);
ok(!$r['ok'] && $px['estado'] === 'fallo' && $px['fb_post_id'] === '' && $px['ig_post_id'] !== '' && str_contains($px['error'], 'Facebook:') && str_contains($px['error'], 'permiso'),
   'Facebook rechaza el /feed: «fallo», en palabras simples, e Instagram sí salió: «' . $px['error'] . '»');
Redes::editar($db, $linea(), $idE, ['texto' => 'Ya arreglado.']);
Redes::aprobar($db, $linea(), $idE);
$m = $marca();
igual(Redes::publicarAhora($db, $linea(), $idE)['ok'], true, 'Reintento: sale en Facebook');
igual($fin(pedidosMeta($m)), ['photos', 'photos', 'feed'], 'Solo se repite Facebook (carrusel de 2)');
// Instagram rechaza el carrusel
$idE2 = Redes::crear($db, $linea(), ['texto' => 'Esto va a FALLAR_IG.', 'red' => 'instagram']);
Redes::ponerImagenesExtra($db, $linea(), $idE2, [$jpeg(1080, 1080, $VERDE)]);
Redes::aprobar($db, $linea(), $idE2);
Redes::publicarAhora($db, $linea(), $idE2);
$px = Redes::buscar($db, $lid, $idE2);
ok($px['estado'] === 'fallo' && str_contains($px['error'], 'Instagram:') && str_contains($px['error'], 'imagen'), 'Instagram rechaza el carrusel: «' . $px['error'] . '»');
// Falta el archivo de una extra
$idE3 = Redes::crear($db, $linea(), ['texto' => 'Le falta una imagen.', 'red' => 'facebook']);
Redes::ponerImagenesExtra($db, $linea(), $idE3, [$jpeg(1080, 1080, $VERDE), $jpeg(1080, 1080, $AZUL)]);
Redes::aprobar($db, $linea(), $idE3);
@unlink((string) Archivos::ruta(Redes::imagenesExtra(Redes::buscar($db, $lid, $idE3))[1]));
$m = $marca();
$r = Redes::publicarAhora($db, $linea(), $idE3);
ok(!$r['ok'] && str_contains($r['error'], 'carrusel'), 'Si falta el archivo de una extra no se publica a medias: «' . $r['error'] . '»');
igual(count(pedidosMeta($m)), 0, 'Y no se llama a Meta');
falla(fn () => Redes::aprobar($db, $linea(), $idE3), 'imagen 3 del carrusel', 'Y aprobarla dice cuál falta');

echo "== Borrar sin dejar archivos\n";
$idB = Redes::crear($db, $linea(), ['texto' => 'Para borrar.', 'red' => 'facebook']);
Redes::ponerImagenesExtra($db, $linea(), $idB, [$jpeg(100, 100, $VERDE), $jpeg(100, 100, $AZUL)]);
$pb = Redes::buscar($db, $lid, $idB);
$archivos = array_map(fn ($r) => (string) Archivos::ruta($r), array_merge([(string) $pb['imagen_ruta']], Redes::imagenesExtra($pb)));
igual(count(array_filter($archivos, 'is_file')), 3, 'Antes: la principal y 2 extra en el disco');
Redes::borrar($db, $linea(), $idB);
igual(count(array_filter($archivos, 'is_file')), 0, 'Al borrar la publicación se borran las 3');
$pagB = RedesEquipo::guardarPagina($db, $lid, ['nombre' => 'Página para borrar ' . $tag]);
$idB2 = Redes::crear($db, $linea(), ['texto' => 'De una página que se borra.', 'red' => 'facebook', 'pagina_id' => $pagB]);
Redes::ponerImagenesExtra($db, $linea(), $idB2, [$jpeg(100, 100, $VERDE)]);
$pb = Redes::buscar($db, $lid, $idB2);
$archivos = array_map(fn ($r) => (string) Archivos::ruta($r), array_merge([(string) $pb['imagen_ruta']], Redes::imagenesExtra($pb)));
RedesEquipo::borrarPagina($db, $lid, $pagB);
igual([Redes::buscar($db, $lid, $idB2), count(array_filter($archivos, 'is_file'))], [null, 0], 'Al borrar una página (equipo de marketing) también se borran las imágenes extra');

echo "== bin/redes_carrusel.php\n";
$dir = sys_get_temp_dir() . '/carrusel_' . $tag;
@mkdir($dir);
$imgs = [];
foreach ([$ROJO, $VERDE, $AZUL, $AMARILLO] as $i => $c) {
    $imgs[$i] = "$dir/captura" . ($i + 1) . ($i === 1 ? '.png' : '.jpg');
    file_put_contents($imgs[$i], $i === 1 ? $png(1080, 1080, $c) : $jpeg(1080, 1080, $c));
}
file_put_contents("$dir/texto.txt", "🚀 ¿Sigues anotando pedidos en papel?\n\nMira cómo se ve por dentro. 👉 Visítanos.\n");
file_put_contents("$dir/malo.txt", '');
$correr = function (array $args): array {
    $p = proc_open(array_merge([PHP_BINARY, dirname(__DIR__) . '/bin/redes_carrusel.php'], $args), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $t);
    fclose($t[0]);
    $sal = stream_get_contents($t[1]); $err = stream_get_contents($t[2]);
    fclose($t[1]); fclose($t[2]);
    return [proc_close($p), (string) $sal, (string) $err];
};
$manana = (new DateTimeImmutable('tomorrow 08:00'))->format('Y-m-d H:i');
$base = ['--linea=' . $lid, '--red=ambas', '--cuando=' . $manana, '--texto=' . "$dir/texto.txt", '--hashtags=#Tukan #NoPagada', '--imagenes=' . implode(',', $imgs)];
[$cod, $sal, $err] = $correr([]);
ok($cod === 1 && str_contains($err, 'Uso:'), 'Sin argumentos: muestra el uso');
$cuantas = (int) $db->query('SELECT count(*) FROM redes_publicaciones')->fetchColumn();
[$cod, , $err] = $correr(array_merge(array_slice($base, 0, 5), ['--imagenes=' . $imgs[0]]));
ok($cod === 1 && str_contains($err, 'de 2 a 10'), 'Una sola imagen: no es carrusel → «' . trim($err) . '»');
[$cod, , $err] = $correr(array_merge(array_slice($base, 0, 5), ['--imagenes=' . $imgs[0] . ",$dir/texto.txt"]));
ok($cod === 1 && str_contains($err, 'no es JPG'), 'Un archivo que no es imagen: no');
[$cod, , $err] = $correr(array_merge(['--linea=' . $lid, '--cuando=' . $manana, "--texto=$dir/malo.txt"], [$base[5]]));
ok($cod === 1 && str_contains($err, 'texto'), 'Texto vacío: lo dice revisarLimites → «' . trim($err) . '»');
[$cod, , $err] = $correr(array_merge(['--linea=' . $lid, '--cuando=' . $manana, '--texto=' . "$dir/texto.txt", '--hashtags=' . implode(' ', array_map(fn ($i) => "#h$i", range(1, 31)))], [$base[5]]));
ok($cod === 1 && str_contains($err, '30 hashtags'), 'Más de 30 hashtags para Instagram: no');
[$cod, , $err] = $correr(array_merge(['--linea=' . $lid, '--cuando=2020-01-01 08:00', '--texto=' . "$dir/texto.txt"], [$base[5]]));
ok($cod === 1 && str_contains($err, 'ya pasó'), 'Hora pasada: no');
[$cod, , $err] = $correr(array_merge(['--linea=' . $lid, '--cuando=mañana', '--texto=' . "$dir/texto.txt"], [$base[5]]));
ok($cod === 1 && str_contains($err, '--cuando'), 'Hora mal escrita: no');
[$cod, , $err] = $correr(array_merge($base, ['--pagina=999999']));
ok($cod === 1 && str_contains($err, 'no es de la línea'), 'Página que no es de la línea: no');
igual((int) $db->query('SELECT count(*) FROM redes_publicaciones')->fetchColumn(), $cuantas, 'Nada de lo anterior dejó publicaciones a medias');
[$cod, $sal, $err] = $correr($base);
igual($cod, 0, 'Bien: crea el carrusel (' . trim($sal . $err) . ')');
preg_match('/Publicación (\d+) creada/', $sal, $mm);
$idS = (int) ($mm[1] ?? 0);
$ps = Redes::buscar($db, $lid, $idS);
ok($ps && $ps['estado'] === 'programada' && Redes::cuantasImagenes($ps) === 4 && $ps['red'] === 'ambas' && $ps['origen'] === 'mano', 'Queda «programada», de 4 imágenes, en las dos redes');
igual((new DateTimeImmutable((string) $ps['programada']))->setTimezone(new DateTimeZone('America/Guayaquil'))->format('Y-m-d H:i'), $manana, 'A la hora pedida, en hora de Ecuador');
igual([$ps['texto'], $ps['hashtags'], Redes::pie($ps)], ["🚀 ¿Sigues anotando pedidos en papel?\n\nMira cómo se ve por dentro. 👉 Visítanos.", '#Tukan #NoPagada',
      "🚀 ¿Sigues anotando pedidos en papel?\n\nMira cómo se ve por dentro. 👉 Visítanos.\n\n#Tukan #NoPagada"], 'Texto del archivo y hashtags debajo (Redes::pie)');
$colS = array_map(fn ($r) => $color((string) file_get_contents((string) Archivos::ruta($r))), array_merge([(string) $ps['imagen_ruta']], Redes::imagenesExtra($ps)));
ok($cerca($colS[0], $ROJO) && $cerca($colS[1], $VERDE) && $cerca($colS[2], $AZUL) && $cerca($colS[3], $AMARILLO), 'La imagen 1 es la principal y las demás van en orden (la PNG también)');
[$cod, $sal] = $correr(['--ver=' . $idS]);
ok($cod === 0 && str_contains($sal, 'Programada') && str_contains($sal, '4 (carrusel)') && str_contains($sal, $manana), '--ver muestra estado, imágenes y hora');
$m = $marca();
igual(Redes::procesar($db, (new DateTimeImmutable($manana))->modify('+1 minute')), ['publicadas' => 1, 'fallidas' => 0], 'El cron de siempre la publica a la hora');
igual($fin(pedidosMeta($m)), ['photos', 'photos', 'photos', 'photos', 'feed', 'media', 'media', 'media', 'media', 'media', 'media_publish'], 'Como carrusel en Facebook e Instagram');
[$cod, $sal] = $correr(['--ver=' . $idS]);
ok($cod === 0 && str_contains($sal, 'Publicada') && preg_match('/Facebook:\s+1000333444_\d+/', $sal) && preg_match('/Instagram:\s+igpost_/', $sal), '--ver después: publicada con los IDs');
igual($correr(['--ver=999999'])[0], 1, '--ver de una que no existe: error');
// Página sin conexión de Instagram: queda aprobada, no programada (salida 2)
$pagSolo = RedesEquipo::guardarPagina($db, $lid, ['nombre' => 'Solo Facebook ' . $tag, 'redes' => 'facebook', 'fb_pagina_id' => '1000555666']);
$sinRed = array_values(array_filter($base, fn ($a) => !str_starts_with($a, '--red=')));
[$cod, , $err] = $correr(array_merge($base, ['--red=facebook']));
ok($cod === 1 && str_contains($err, 'una sola vez'), 'Una opción repetida: no');
[$cod, $sal, $err] = $correr(array_merge($sinRed, ['--pagina=' . $pagSolo, '--red=facebook']));
preg_match('/Publicación (\d+) creada/', $sal, $mm);
$pp = Redes::buscar($db, $lid, (int) ($mm[1] ?? 0));
ok($cod === 0 && $pp && (int) $pp['pagina_id'] === $pagSolo && $pp['estado'] === 'programada' && $pp['red'] === 'facebook', 'Con --pagina y --red=facebook: programada en esa página (usa el token principal)');
[$cod, $sal, $err] = $correr(array_merge($sinRed, ['--pagina=' . $pagSolo, '--red=instagram']));
preg_match('/Publicación (\d+) creada/', $sal, $mm);
$pp = Redes::buscar($db, $lid, (int) ($mm[1] ?? 0));
ok($cod === 2 && $pp && $pp['estado'] === 'aprobada' && str_contains($err, 'NO programada'), 'Página sin Instagram y --red=instagram: queda «aprobada» y avisa (salida 2)');
array_map('unlink', glob("$dir/*") ?: []);
@rmdir($dir);

echo "\nCarrusel: $bien bien, $mal mal\n";
echo $mal === 0 ? "CARRUSEL: TODO BIEN\n" : "CARRUSEL: HAY FALLAS\n";
exit($mal === 0 ? 0 : 1);
