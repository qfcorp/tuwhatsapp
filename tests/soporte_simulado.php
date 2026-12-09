<?php
// Panel Tukán Central de mentira SOLO para soporte_api.php (bot de soporte). Uso: SOP_LOG=archivo SOP_SECRETO=... php -S 127.0.0.1:8092 tests/soporte_simulado.php
// Revisa el token v2 igual que el Panel de verdad (tipo, firma, vida, huella del cuerpo) y contesta según el texto, para probar todos los caminos.
declare(strict_types=1);

$log = getenv('SOP_LOG') ?: sys_get_temp_dir() . '/tuwa_soporte.log';
$secreto = (string) getenv('SOP_SECRETO');
$cuerpo = (string) file_get_contents('php://input');
header('Content-Type: application/json');
function sale(int $c, array $d): never { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
$unb = fn (string $s) => base64_decode(strtr($s, '-_', '+/'), true);
$b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/soporte_api.php' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    sale(404, ['ok' => false, 'codigo' => 'no_encontrado']);
}
$token = (string) ($_SERVER['HTTP_X_TUKAN_TOKEN'] ?? '');
[$a, $f] = array_pad(explode('.', $token, 2), 2, '');
$p = json_decode((string) $unb($a), true);
$bien = is_array($p) && hash_equals($b64(hash_hmac('sha256', $a, $secreto, true)), $f)
    && ($p['v'] ?? null) === 2 && ($p['tipo'] ?? null) === 'soporte' && ($p['exp'] ?? 0) >= time() && ($p['exp'] ?? 0) - ($p['iat'] ?? 0) <= 60
    && hash_equals($b64(hash('sha256', $cuerpo, true)), (string) ($p['bh'] ?? '')) && preg_match('/^[0-9a-f]{32}$/', (string) ($p['nonce'] ?? ''));
if (!$bien) {
    file_put_contents($log, json_encode(['accion' => 'TOKEN_MALO']) . "\n", FILE_APPEND | LOCK_EX);
    sale(401, ['ok' => false, 'codigo' => 'token']);
}
$d = json_decode($cuerpo, true) ?: [];
$accion = (string) ($d['accion'] ?? '');
file_put_contents($log, json_encode(['op' => $d['op'] ?? null, 'filtros' => $d['filtros'] ?? null, 'accion' => $accion, 'numero_id' => $d['numero_id'] ?? null, 'telefono' => $d['telefono'] ?? null, 'texto' => $d['texto'] ?? null,
    'archivo_bytes' => isset($d['archivo_base64']) ? strlen((string) base64_decode((string) $d['archivo_base64'])) : 0, 'archivo_nombre' => $d['archivo_nombre'] ?? null, 'imagen_bytes' => isset($d['imagen_base64']) ? strlen((string) base64_decode((string) $d['imagen_base64'])) : 0, 'ref' => $d['ref_externa'] ?? null], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

if ($accion === 'identificar') {
    $tel = (string) ($d['telefono'] ?? '');
    $lista = match ($tel) {
        '593986833077' => [['numero_id' => 7, 'programa' => 'tuvocalia', 'cliente_nombre' => 'Torneo SDQ', 'nombre' => 'Danny']],
        '593995550001' => [['numero_id' => 21, 'programa' => 'tuvocalia', 'programa_nombre' => 'TuVocalía', 'cliente_nombre' => 'Liga Alfa', 'nombre' => 'Soporte QF', 'staff' => true],
                           ['numero_id' => 22, 'programa' => 'tuvocalia', 'programa_nombre' => 'TuVocalía', 'cliente_nombre' => 'Torneo SDQ', 'nombre' => 'Soporte QF', 'staff' => true]],
        '593992222222' => [['numero_id' => 9, 'programa' => 'tuvocalia', 'cliente_nombre' => 'Liga X', 'nombre' => 'Rosa']],
        default => [],
    };
    sale(200, ['ok' => true, 'coincidencias' => $lista]);
}
if ($accion === 'consultar') {
    if ((int) ($d['numero_id'] ?? 0) === 9) sale(200, ['ok' => false, 'codigo' => 'no_autorizado', 'error' => 'Este número no está autorizado.']);
    if (($d['filtros']['torneo'] ?? '') === 'caido') sale(200, ['ok' => false, 'codigo' => 'consulta', 'error' => 'No pude consultar el programa ahora. Intenta en unos minutos.']);
    sale(200, ['ok' => true, 'mensajes' => ['*TORNEO SDQ — PARTIDOS Y VOCALÍAS* https://tuvocalia.com/vocal.php?k=abc', 'segundo mensaje']]);
}
if ($accion === 'crear') {
    $texto = (string) ($d['texto'] ?? '');
    if ((int) ($d['numero_id'] ?? 0) === 9) sale(200, ['ok' => false, 'codigo' => 'no_autorizado']);
    if (str_contains($texto, 'LIMITE')) sale(200, ['ok' => false, 'codigo' => 'limite']);
    if (str_contains($texto, 'ADJUNTO')) sale(200, ['ok' => false, 'codigo' => 'adjunto']);
    if (str_contains($texto, 'CAIDO')) { http_response_code(500); echo '<html>error</html>'; exit; }
    // (9 dic 2026) modo automático del Panel
    if (str_contains($texto, 'AUTO_OK')) sale(200, ['ok' => true, 'solicitud' => 50, 'duplicada' => false, 'estado' => 'aplicada', 'tipo' => 'vocalia', 'resumen' => 'Acta', 'avisados' => 1, 'auto' => 'aplicada', 'mensaje_cliente' => '¡Listo! ✅ Acta cargada: A 2 - 1 B.']);
    if (str_contains($texto, 'AUTO_PREG')) sale(200, ['ok' => true, 'solicitud' => 51, 'duplicada' => false, 'estado' => 'preguntando', 'tipo' => 'vocalia', 'resumen' => 'Acta', 'avisados' => 1, 'auto' => 'preguntando', 'mensaje_cliente' => '🤖 Antes de cargarlo necesito que me aclares: ¿quién hizo el gol 7?']);
    if (str_contains($texto, 'AUTO_NO')) sale(200, ['ok' => true, 'solicitud' => 52, 'duplicada' => false, 'estado' => 'pendiente', 'tipo' => 'otro', 'resumen' => '?', 'avisados' => 1, 'auto' => 'a_persona', 'mensaje_cliente' => 'No pude hacerlo solo: no entendí qué hay que hacer. Ya se lo pasé a una persona del equipo.']);
    $vistos = $log . '.vistos';
    $ya = is_file($vistos) ? (array) json_decode((string) file_get_contents($vistos), true) : [];
    $ref = (string) ($d['ref_externa'] ?? '');
    $dup = $ref !== '' && isset($ya[$ref]);
    $n = $dup ? $ya[$ref] : count($ya) + 1;
    if ($ref !== '') { $ya[$ref] = $n; file_put_contents($vistos, json_encode($ya)); }
    sale(200, ['ok' => true, 'solicitud' => $n, 'duplicada' => $dup, 'estado' => 'pendiente', 'tipo' => 'vocalia', 'resumen' => 'Acta recibida: ' . mb_substr($texto, 0, 40), 'avisados' => 1]);
}
if ($accion === 'aclarar') {
    file_put_contents($log . '.aclarar', json_encode(['solicitud' => $d['solicitud'] ?? null, 'texto' => $d['texto'] ?? null]) . "\n", FILE_APPEND | LOCK_EX);
    if (str_contains((string) ($d['texto'] ?? ''), 'Juan')) sale(200, ['ok' => true, 'solicitud' => (int) $d['solicitud'], 'auto' => 'aplicada', 'mensaje_cliente' => '¡Listo! ✅ Acta cargada con el gol de Juan.']);
    sale(200, ['ok' => true, 'solicitud' => (int) $d['solicitud'], 'auto' => 'preguntando', 'mensaje_cliente' => '🤖 Todavía no entiendo: ¿quién hizo el gol 7?']);
}
sale(422, ['ok' => false, 'codigo' => 'datos']);
