<?php
declare(strict_types=1);

/**
 * (26 dic 2026) Bot de ayuda del internet de los conciertos. Ver src/ChatbotInternet.php. No toca los demás chatbots.
 *
 *   1. Instalar APAGADO y conectar con el portal:  sudo php deploy/chatbot_internet.php instalar 6 /var/www/wifi-conciertos/config/.env
 *   2. Encender:                                   sudo php deploy/chatbot_internet.php encender 6
 *   3. Apagar:                                     sudo php deploy/chatbot_internet.php apagar 6
 * El 6 es el N. del número en el programa. «instalar» se puede repetir: vuelve a poner los textos y no lo enciende ni lo apaga.
 * El secreto que comparten los dos programas pasa directo al .env del portal y nunca se muestra.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('TUWA_SIN_SESION', true);
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\ChatbotInternet;
use TuWhatsApp\PasosAvanzados;

[$que, $linea, $env] = [(string) ($argv[1] ?? ''), (int) ($argv[2] ?? 0), (string) ($argv[3] ?? '')];
try {
    $db = db();
    if (!in_array($que, ['instalar', 'encender', 'apagar'], true) || $linea < 1) {
        echo "Uso: php deploy/chatbot_internet.php instalar|encender|apagar NUMERO [config/.env del portal]\n";
        foreach ($db->query('SELECT id, nombre, telefono FROM lineas ORDER BY id') as $l) {
            echo "  N. {$l['id']}  {$l['nombre']}  {$l['telefono']}\n";
        }
        exit(1);
    }
    if ($que === 'instalar') {
        $id = ChatbotInternet::instalar($db, $linea);
        $secreto = PasosAvanzados::secreto($db, $id);
        if ($env !== '') {
            $t = is_file($env) ? file_get_contents($env) : false;
            if ($t === false) {
                throw new RuntimeException("No se puede leer $env");
            }
            $t = rtrim((string) preg_replace('/^WHATSAPP_SECRETO=.*\R?/m', '', $t)) . "\nWHATSAPP_SECRETO=$secreto\n";
            if (file_put_contents($env, $t, LOCK_EX) === false) {   // se escribe encima: conserva dueño y permisos
                throw new RuntimeException("No se puede escribir $env");
            }
            echo "Portal conectado.\n";
        }
    } else {
        ChatbotInternet::encender($db, $linea, $que === 'encender');
    }
    $f = ChatbotInternet::buscar($db, $linea);
    echo "Bot «{$f['nombre']}» en el número N. $linea: " . ($f['activo'] ? 'ENCENDIDO' : 'apagado') . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'No se pudo: ' . $e->getMessage() . "\n");
    exit(1);
}
