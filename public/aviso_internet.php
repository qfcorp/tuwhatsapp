<?php
declare(strict_types=1);

// Aviso firmado del portal de internet de los conciertos (repo wifi-conciertos): se llenaron los cupos. Ver src/ChatbotInternet.php.
define('TUWA_SIN_SESION', true);
define('TUWA_SIN_IDIOMA', true);
require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$cuerpo = (string) file_get_contents('php://input', false, null, 0, 4097);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strlen($cuerpo) > 4096) {
    http_response_code(400);
    exit('{"ok":false}');
}
[$codigo, $r] = \TuWhatsApp\ChatbotInternet::aviso(db(), $cuerpo, (string) ($_SERVER['HTTP_X_TUWHATSAPP_TIMESTAMP'] ?? ''), (string) ($_SERVER['HTTP_X_TUWHATSAPP_SIGNATURE'] ?? ''));
http_response_code($codigo);
echo json_encode($r);
