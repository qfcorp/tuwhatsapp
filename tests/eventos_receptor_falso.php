<?php
// Receptor FALSO de avisos (webhooks salientes) para tests/prueba_eventos.php. Guarda cada llamada en EV_LOG (una línea JSON) y
// contesta con el código que diga el archivo EV_ESTADO (200 si no existe). /redir contesta 302 hacia otra ruta de este mismo servidor.
$ruta = parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$cab = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_X_TUKAN_')) {
        $cab[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
file_put_contents((string) getenv('EV_LOG'), json_encode(['ruta' => $ruta, 'cab' => $cab, 'cuerpo' => file_get_contents('php://input')]) . "\n", FILE_APPEND | LOCK_EX);
if ($ruta === '/redir') {
    header('Location: http://127.0.0.1:' . $_SERVER['SERVER_PORT'] . '/destino-interno', true, 302);
    exit;
}
$f = (string) getenv('EV_ESTADO');
http_response_code($f !== '' && is_file($f) ? (int) trim((string) file_get_contents($f)) : 200);
echo 'ok';
