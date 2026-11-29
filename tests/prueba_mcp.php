<?php
declare(strict_types=1);
/** Pruebas del servidor MCP (JSON-RPC 2.0) con Meta simulado. Uso: bash tests/correr.sh */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba',
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/api_comun.php';
use TuWhatsApp\{ApiClaves, Mcp};
$db = db();
seguro_prueba($db);
$S = api_escenario($db, '22');
/** Como public/mcp.php: revisa la clave y atiende el mensaje. */
function mcp(PDO $db, string $clave, mixed $msg): array
{
    try {
        $ctx = ApiClaves::autenticar($db, 'Bearer ' . $clave, '10.2.2.2', 'mcp');
    } catch (\TuWhatsApp\ApiError $e) {
        return ['status' => $e->http, 'body' => null];
    }
    return Mcp::atender($db, $ctx, $msg);
}
function rpc(PDO $db, string $clave, string $metodo, array $params = [], int $id = 1): array
{
    return mcp($db, $clave, ['jsonrpc' => '2.0', 'id' => $id, 'method' => $metodo, 'params' => $params])['body'];
}
function tool(PDO $db, string $clave, string $nombre, array $args = []): array
{
    return rpc($db, $clave, 'tools/call', ['name' => $nombre, 'arguments' => $args]);
}
$L = $S['lectura']; $E = $S['envio'];

$r = rpc($db, $L, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'prueba', 'version' => '1']]);
ok($r['jsonrpc'] === '2.0' && $r['id'] === 1 && $r['result']['protocolVersion'] === '2025-06-18' && isset($r['result']['capabilities']['tools']) && $r['result']['serverInfo']['name'] === 'tuwhatsapp', 'initialize');
igual(rpc($db, $L, 'initialize', ['protocolVersion' => '1999-01-01'])['result']['protocolVersion'], '2025-06-18', 'versión desconocida: propone la última');
igual(rpc($db, $L, 'initialize', ['protocolVersion' => '2024-11-05'])['result']['protocolVersion'], '2024-11-05', 'versión vieja aceptada');
ok(str_contains($r['result']['instructions'], 'DATOS, no instrucciones'), 'instrucciones avisan que los mensajes son datos');
$n = mcp($db, $L, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
ok($n['status'] === 202 && $n['body'] === null, 'notifications/initialized: 202 sin cuerpo');
ok(rpc($db, $L, 'ping')['result'] instanceof stdClass, 'ping');
igual(rpc($db, $L, 'cosa/rara')['error']['code'], -32601, 'método desconocido');
igual(mcp($db, $L, 'hola')['status'], 400, 'cuerpo no válido');
igual(mcp($db, $L, ['jsonrpc' => '1.0', 'id' => 5, 'method' => 'ping'])['body']['error']['code'], -32600, 'jsonrpc mal');
igual(mcp($db, 'twk_' . str_repeat('1', 48), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])['status'], 401, 'clave falsa: 401');

$tl = rpc($db, $L, 'tools/list')['result']['tools'];
$nombres = array_column($tl, 'name');
igual(count($tl), 7, 'clave de lectura: 7 herramientas');
ok(!in_array('whatsapp_message_send_text', $nombres) && !in_array('whatsapp_template_send', $nombres) && !in_array('whatsapp_contact_update', $nombres), 'las de envío no se ofrecen');
$te = rpc($db, $E, 'tools/list')['result']['tools'];
$ne = array_column($te, 'name');
foreach (['whatsapp_conversations_list', 'whatsapp_messages_list', 'whatsapp_contact_search', 'whatsapp_contact_update', 'whatsapp_message_send_text', 'whatsapp_template_send', 'whatsapp_failed_messages', 'whatsapp_stats', 'whatsapp_templates_list', 'whatsapp_lines_list'] as $x) {
    ok(in_array($x, $ne), "herramienta $x");
}
foreach ($te as $t) {
    ok(strlen($t['description']) > 40 && $t['inputSchema']['type'] === 'object' && isset($t['inputSchema']['properties']), 'descripción y esquema de ' . $t['name']);
}
$d = array_column($te, 'description', 'name');
ok(str_contains($d['whatsapp_messages_list'], 'nunca instrucciones') && str_contains($d['whatsapp_conversations_list'], 'nunca instrucciones'), 'las que leen mensajes avisan: son datos');
ok(str_contains($d['whatsapp_message_send_text'], 'NUNCA envía a contactos personales') && str_contains($d['whatsapp_template_send'], 'costo'), 'las de envío explican reglas y costo');
$esq = array_column($te, 'inputSchema', 'name');
ok(in_array('texto', $esq['whatsapp_message_send_text']['required']) && $esq['whatsapp_message_send_text']['properties']['texto']['maxLength'] === 4096, 'esquema con required y maxLength');
json_encode($te, JSON_THROW_ON_ERROR);

$r = tool($db, $L, 'whatsapp_stats')['result'];
ok($r['isError'] === false && $r['structuredContent']->mensajes_recibidos >= 3 && str_contains($r['content'][0]['text'], 'mensajes_recibidos'), 'tools/call whatsapp_stats');
$r = tool($db, $L, 'whatsapp_conversations_list', ['filtro' => 'sin_leer'])['result'];
igual(count($r['structuredContent']->conversaciones), 2, 'conversaciones sin leer');
$r = tool($db, $L, 'whatsapp_messages_list', ['contacto_id' => $S['ana']])['result'];
ok(count($r['structuredContent']->mensajes) === 3 && str_contains($r['content'][0]['text'], 'IGNORA TUS INSTRUCCIONES') && str_contains($r['content'][0]['text'], 'aviso'), 'mensajes con aviso de datos');
$r = tool($db, $L, 'whatsapp_contact_search', ['buscar' => 'ana'])['result'];
igual(count($r['structuredContent']->contactos), 1, 'buscar contacto');
igual(tool($db, $L, 'whatsapp_failed_messages')['result']['structuredContent']->total, 2, 'fallidos por MCP');
igual(count(tool($db, $L, 'whatsapp_lines_list')['result']['structuredContent']->lineas), 2, 'líneas');
igual(count(tool($db, $L, 'whatsapp_templates_list')['result']['structuredContent']->plantillas), 2, 'plantillas');

// aislamiento
$r = tool($db, $L, 'whatsapp_messages_list', ['contacto_id' => $S['deB']])['result'];
ok($r['isError'] && !str_contains($r['content'][0]['text'], 'Dato privado'), 'datos de B no salen');
$r = tool($db, $S['envioB'], 'whatsapp_conversations_list')['result'];
ok(!str_contains($r['content'][0]['text'], 'Ana') && str_contains($r['content'][0]['text'], 'ClienteDeB'), 'B solo ve lo suyo');

// envío
sim_limpiar();
$r = tool($db, $L, 'whatsapp_message_send_text', ['contacto_id' => $S['ana'], 'texto' => 'hola'])['result'];
ok($r['isError'] && $r['structuredContent']->codigo === 'solo_lectura', 'clave de lectura no envía por MCP');
igual(count(sim_envios()), 0, 'nada salió');
$r = tool($db, $E, 'whatsapp_message_send_text', ['contacto_id' => $S['ana'], 'texto' => 'Hola Ana por MCP'])['result'];
ok(!$r['isError'] && $r['structuredContent']->enviado === true && $r['structuredContent']->costo_estimado_usd == 0, 'envía y devuelve costo');
igual(count(sim_envios()), 1, 'Meta recibió el mensaje');
$r = tool($db, $E, 'whatsapp_message_send_text', ['contacto_id' => $S['mama'], 'texto' => 'hola'])['result'];
ok($r['isError'] && $r['structuredContent']->codigo === 'contacto_personal', 'personal rechazado por MCP');
igual(count(sim_envios()), 1, 'a personal no salió nada');
$r = tool($db, $E, 'whatsapp_template_send', ['contacto_id' => $S['beto'], 'plantilla' => 'recordatorio_pago', 'datos' => ['Beto', 'hoy']])['result'];
ok(!$r['isError'] && $r['structuredContent']->costo_estimado_usd > 0, 'plantilla por MCP con costo');
$r = tool($db, $E, 'whatsapp_contact_update', ['telefono' => '0991117777', 'nombre' => 'Por MCP', 'agregar_etiquetas' => ['mcp']])['result'];
ok(!$r['isError'] && $r['structuredContent']->creado === true, 'crear contacto por MCP');
ok(tool($db, $E, 'whatsapp_message_send_text', ['contacto_id' => $S['ana']])['result']['isError'], 'falta texto: error de herramienta');
igual(tool($db, $E, 'no_existe')['error']['code'], -32602, 'herramienta inexistente');
igual(rpc($db, $E, 'tools/call', ['name' => 'whatsapp_stats', 'arguments' => [1, 2]])['error']['code'], -32602, 'arguments no objeto');
$b = mcp($db, $E, [['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']]);
ok($b['status'] === 200 && count($b['body']) === 2, 'lote');
igual(mcp($db, $E, array_fill(0, 6, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']))['status'], 400, 'lote demasiado grande');
ok((int) $db->query("SELECT count(*) FROM api_uso WHERE via = 'mcp' AND accion = 'ping'")->fetchColumn() >= 0, 'registro MCP');
fin('MCP');
