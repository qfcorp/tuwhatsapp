<?php
// Servidor web de MENTIRA para probar el paso «Llamar a una dirección web» (nunca se llama a un servidor de verdad).
// Uso: WEBF_LOG=archivo PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8091 tests/web_falso.php
// Cada petición se anota en WEBF_LOG (una línea JSON) con las cabeceras de firma y el cuerpo, para que la prueba revise la firma.
declare(strict_types=1);

$log = getenv('WEBF_LOG') ?: sys_get_temp_dir() . '/tuwa_webf.log';
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$cuerpo = (string) file_get_contents('php://input');
file_put_contents($log, json_encode([
    'metodo' => $_SERVER['REQUEST_METHOD'], 'ruta' => $ruta, 'cuerpo' => $cuerpo, 'tipo' => $_SERVER['CONTENT_TYPE'] ?? '',
    'ts' => $_SERVER['HTTP_X_TUWHATSAPP_TIMESTAMP'] ?? '', 'firma' => $_SERVER['HTTP_X_TUWHATSAPP_SIGNATURE'] ?? '',
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'cookie' => $_SERVER['HTTP_COOKIE'] ?? '', 'cabeceras' => array_keys(array_filter($_SERVER, fn ($k) => str_starts_with($k, 'HTTP_'), ARRAY_FILTER_USE_KEY)),
    't' => microtime(true),
], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

header('Content-Type: application/json');
switch ($ruta) {
    case '/ok':
        echo json_encode(['datos' => ['nombre' => 'Ana María', 'estado' => 'En camino', 'total' => 12.5, 'activo' => true, 'anidado' => ['x' => 1], 'lista' => [['id' => 'A1'], ['id' => 'B2']],
                                     'raro' => "linea1\nlinea2 {negocio}"], 'ok' => true], JSON_UNESCAPED_UNICODE);
        break;
    // El portal de internet de los conciertos (repo wifi-conciertos), para tests/prueba_chatbot_internet.php
    case '/bot/info':
        echo json_encode(['detalle' => 'Precio por celular, IVA incluido.', 'n1' => '*Concierto de prueba*: 05/03/2027, de 18:00 a 23:00. Preventa a USD 5,00.', 'n2' => '*Segunda noche*: 06/03/2027.', 'n3' => '']);
        break;
    case '/bot/codigo':
    case '/bot/devolucion':
        if (!str_contains(strtoupper((string) (json_decode($cuerpo, true)['ultima_respuesta'] ?? '')), 'ABC234')) {
            http_response_code(404);
            echo '{}';
            break;
        }
        echo json_encode($ruta === '/bot/codigo' ? ['estado' => 'Tu código está pagado.'] : ['resumen' => 'Código ABC234, de USD 5,00.']);
        break;
    case '/bot/motivo':
        echo json_encode(['caso' => '12']);
        break;
    case '/lento':
        sleep(6);
        echo json_encode(['datos' => ['estado' => 'tarde']]);
        break;
    case '/redirige':
        header('Location: /espiar', true, 302);
        break;
    case '/espiar':
        echo json_encode(['datos' => ['estado' => 'LLEGÓ por redirección']]);
        break;
    case '/grande':
        echo json_encode(['datos' => ['estado' => 'grande', 'relleno' => str_repeat('x', 200000)]]);
        break;
    case '/error':
        http_response_code(500);
        echo json_encode(['error' => 'boom']);
        break;
    case '/nojson':
        header('Content-Type: text/html');
        echo '<html>no soy json</html>';
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'no existe']);
}
