<?php
// Servicio de transcripción de MENTIRA (API compatible con OpenAI «POST /audio/transcriptions»). Nunca se llama a uno de verdad.
// Uso: STT_LOG=archivo STT_CLAVE=clave php -S 127.0.0.1:8090 tests/stt_simulado.php
// Si el archivo de audio trae la marca «TRANSCRIBE:texto» (en sus etiquetas), contesta ese texto; si trae «ROMPER» da error 500;
// si trae «LIMITE» da 429; si no, contesta un texto fijo.
declare(strict_types=1);

$log = getenv('STT_LOG') ?: sys_get_temp_dir() . '/tuwa_stt.log';
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
function sale(int $c, array $d): never { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if ($ruta !== '/v1/audio/transcriptions' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    sale(404, ['error' => ['message' => 'no existe']]);
}
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$f = $_FILES['file'] ?? null;
$bytes = $f && is_file($f['tmp_name']) ? (string) file_get_contents($f['tmp_name']) : '';
file_put_contents($log, json_encode(['ruta' => $ruta, 'auth' => $auth, 'modelo' => $_POST['model'] ?? '', 'formato' => $_POST['response_format'] ?? '',
    'archivo' => $f['name'] ?? null, 'tipo' => $f['type'] ?? null, 'bytes' => strlen($bytes), 't' => microtime(true)]) . "\n", FILE_APPEND | LOCK_EX);
if ($auth !== 'Bearer ' . (getenv('STT_CLAVE') ?: 'clave_stt_prueba')) {
    sale(401, ['error' => ['message' => 'Incorrect API key provided', 'type' => 'invalid_request_error']]);
}
if (!$f || ($_POST['model'] ?? '') === '') {
    sale(400, ['error' => ['message' => 'file and model are required']]);
}
if (str_contains($bytes, 'ROMPER')) {
    sale(500, ['error' => ['message' => 'server exploded']]);
}
if (str_contains($bytes, 'LIMITE')) {
    sale(429, ['error' => ['message' => 'Rate limit reached']]);
}
if (preg_match('/TRANSCRIBE:([^\x00\n]*)/u', $bytes, $m)) {
    sale(200, ['text' => trim($m[1])]);
}
sale(200, ['text' => 'Hola, quiero información de los planes.']);
