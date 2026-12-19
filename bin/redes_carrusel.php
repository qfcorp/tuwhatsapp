<?php
declare(strict_types=1);

// (19 dic 2026) Crea una publicación de «Contenido para redes» tipo CARRUSEL (2 a 10 imágenes) y la deja PROGRAMADA: el cron de siempre
// (bin/campanias.php → Redes::procesar) la publica a la hora en Facebook y/o Instagram. Para el administrador, en el servidor:
//
//   sudo -u www-data php /var/www/tuwhatsapp/bin/redes_carrusel.php --linea=3 [--pagina=2] --red=ambas \
//        --cuando="2026-12-19 08:00" --texto=/ruta/texto.txt --hashtags="#uno #dos" --imagenes=/ruta/a.jpg,/ruta/b.jpg,/ruta/c.jpg,/ruta/d.jpg
//   sudo -u www-data php /var/www/tuwhatsapp/bin/redes_carrusel.php --ver=45
//
// --cuando es hora de Ecuador (America/Guayaquil). La imagen 1 es la principal (portada) y las demás van en orden.
// Las imágenes se guardan cuadradas de 1080x1080 (si no son cuadradas, se recorta el centro), igual que al subir una a mano.
// Si la página o el número no tiene conexión con Meta, queda «aprobada» (no programada) y el programa lo avisa (salida 2).
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Lineas, Redes, RedesEquipo};

function sal(string $msj, int $codigo = 1): never
{
    fwrite(STDERR, $msj . "\n");
    exit($codigo);
}

$o = getopt('', ['linea:', 'pagina:', 'red:', 'cuando:', 'texto:', 'hashtags:', 'imagenes:', 'ver:', 'ayuda']);
if ($o === false || isset($o['ayuda']) || (!isset($o['ver']) && !isset($o['linea']))) {
    sal("Uso:\n  php bin/redes_carrusel.php --linea=ID [--pagina=ID] [--red=ambas|facebook|instagram] --cuando=\"AAAA-MM-DD HH:MM\" "
        . "--texto=archivo.txt [--hashtags=\"#a #b\"] --imagenes=a.jpg,b.jpg[,...]\n  php bin/redes_carrusel.php --ver=ID", isset($o['ayuda']) ? 0 : 1);
}
foreach ($o as $k => $v) {
    if (is_array($v)) {
        sal("--$k va una sola vez.");
    }
}
$db = db();

// ---------------------------------------------------------------- ver una publicación
if (isset($o['ver'])) {
    $id = (int) $o['ver'];
    $st = $db->prepare('SELECT r.*, pg.nombre AS pagina_nombre FROM redes_publicaciones r LEFT JOIN redes_paginas pg ON pg.id = r.pagina_id WHERE r.id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) {
        sal("No existe la publicación $id.");
    }
    $hora = $p['programada'] ? (new DateTimeImmutable((string) $p['programada']))->setTimezone(new DateTimeZone('America/Guayaquil'))->format('Y-m-d H:i') : '-';
    $publicada = $p['publicado_en'] ? (new DateTimeImmutable((string) $p['publicado_en']))->setTimezone(new DateTimeZone('America/Guayaquil'))->format('Y-m-d H:i') : '-';
    echo "Publicación {$p['id']} (línea {$p['linea_id']}" . ($p['pagina_id'] ? ", página {$p['pagina_id']} «{$p['pagina_nombre']}»" : '') . ")\n"
        . 'Estado:      ' . (Redes::ESTADOS[$p['estado']] ?? $p['estado']) . " ({$p['estado']})\n"
        . 'Red:         ' . (Redes::REDES[$p['red']] ?? $p['red']) . "\n"
        . "Programada:  $hora (hora de Ecuador)\n"
        . 'Imágenes:    ' . Redes::cuantasImagenes($p) . (Redes::cuantasImagenes($p) > 1 ? ' (carrusel)' : '') . "\n"
        . "Publicada:   $publicada\n"
        . 'Facebook:    ' . ($p['fb_post_id'] !== '' ? $p['fb_post_id'] : '-') . "\n"
        . 'Instagram:   ' . ($p['ig_post_id'] !== '' ? $p['ig_post_id'] : '-') . "\n"
        . "Intentos:    {$p['intentos']}\n"
        . 'Error:       ' . ($p['error'] !== '' ? $p['error'] : '-') . "\n"
        . "Texto:\n" . Redes::pie($p) . "\n";
    exit(0);
}

// ---------------------------------------------------------------- crear el carrusel
$linea = Lineas::buscar($db, (int) $o['linea']);
if (!$linea) {
    sal('No existe la línea ' . $o['linea'] . '.');
}
$paginaId = null;
if (!empty($o['pagina'])) {
    $pag = RedesEquipo::pagina($db, (int) $linea['id'], (int) $o['pagina']);
    if (!$pag) {
        sal('La página ' . $o['pagina'] . ' no es de la línea ' . $linea['id'] . '.');
    }
    $paginaId = (int) $pag['id'];
}
$red = (string) ($o['red'] ?? 'ambas');
if (!isset(Redes::REDES[$red])) {
    sal('--red tiene que ser ambas, facebook o instagram.');
}
$archivoTexto = (string) ($o['texto'] ?? '');
if ($archivoTexto === '' || !is_file($archivoTexto) || !is_readable($archivoTexto)) {
    sal('No se puede leer el archivo del texto (--texto=archivo.txt).');
}
$texto = trim((string) file_get_contents($archivoTexto));
if (!mb_check_encoding($texto, 'UTF-8')) {
    sal('El archivo del texto tiene que estar en UTF-8.');
}
$hashtags = (string) ($o['hashtags'] ?? '');
if ($err = Redes::revisarLimites($red, $texto, implode(' ', Redes::listaHashtags($hashtags)))) {
    sal($err);
}
$imagenes = array_values(array_filter(array_map('trim', explode(',', (string) ($o['imagenes'] ?? '')))));
if (count($imagenes) < 2 || count($imagenes) > Redes::MAX_CARRUSEL) {
    sal('Un carrusel lleva de 2 a ' . Redes::MAX_CARRUSEL . ' imágenes (--imagenes=a.jpg,b.jpg,...).');
}
$bytes = [];
foreach ($imagenes as $i => $f) {
    $b = is_file($f) && is_readable($f) ? (string) file_get_contents($f) : '';
    $info = $b !== '' ? @getimagesizefromstring($b) : false;
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        sal('La imagen ' . ($i + 1) . " ($f) no se puede leer o no es JPG ni PNG.");
    }
    $bytes[] = $b;
}
$cuando = trim((string) ($o['cuando'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/', $cuando)) {
    sal('--cuando va así: "2026-12-19 08:00" (hora de Ecuador).');
}
$cuandoT = str_replace(' ', 'T', $cuando);
$hora = Redes::fecha($cuandoT);
if ($hora <= new DateTimeImmutable()) {
    sal('Esa hora ya pasó: elige una más adelante.');
}

$id = Redes::crear($db, $linea, ['texto' => $texto, 'hashtags' => $hashtags, 'red' => $red, 'pagina_id' => $paginaId, 'frase' => ''], 'mano');
try {
    Redes::cambiarImagenBytes($db, $linea, $id, $bytes[0]);          // la 1: la principal (portada del carrusel)
    Redes::ponerImagenesExtra($db, $linea, $id, array_slice($bytes, 1));   // la 2, 3, ...
    $estado = Redes::aprobar($db, $linea, $id, $cuandoT);
} catch (Throwable $e) {
    Redes::borrar($db, $linea, $id);   // nada a medias
    sal('No se pudo crear el carrusel: ' . $e->getMessage());
}
$pub = Redes::buscar($db, (int) $linea['id'], $id);
echo "Publicación $id creada: carrusel de " . Redes::cuantasImagenes($pub) . ' imágenes, ' . (Redes::REDES[$red]) . ', ' . $hora->format('Y-m-d H:i') . " (hora de Ecuador).\n";
if ($estado !== 'programada') {
    sal("Quedó «$estado» y NO programada: esa página o número no tiene conexión con Meta para «$red». Conéctala en Redes → Conexión y vuelve a aprobarla.", 2);
}
echo "Estado: programada. El cron (bin/campanias.php) la publica a la hora. Para ver cómo va: php bin/redes_carrusel.php --ver=$id\n";
