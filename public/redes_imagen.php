<?php
declare(strict_types=1);

// (6 dic 2026, redes) Dirección pública de la imagen de una publicación de «Contenido para redes»: Instagram la baja desde aquí.
// Solo entrega el archivo con un token firmado que vence (src/Redes.php). No usa sesión.
//   https://whatsapp.tukanec.com/redes_imagen.php?i=12&t=1765000000.abcdef...
// (19 dic 2026, carrusel) «n» = qué imagen del carrusel (sin «n» o n=0 = la principal, como siempre; el token va firmado con ese número).
define('TUWA_SIN_SESION', true);
define('TUWA_SIN_IDIOMA', true);
require dirname(__DIR__) . '/app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$ruta = null;
try {
    $n = (string) ($_GET['n'] ?? '0');
    if (preg_match('/^\d{1,2}$/', $n) && (int) $n < \TuWhatsApp\Redes::MAX_CARRUSEL) {
        $ruta = \TuWhatsApp\Redes::imagenPublica(db(), (int) ($_GET['i'] ?? 0), (string) ($_GET['t'] ?? ''), (int) $n);
    }
} catch (\Throwable $e) {
    error_log('tuwhatsapp redes_imagen: ' . $e->getMessage());
}
if ($ruta === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Esta imagen ya no está disponible.');
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: private, max-age=3600');
readfile($ruta);
