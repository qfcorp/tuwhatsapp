<?php
declare(strict_types=1);

/**
 * Servidor MCP de WhatsApp Tukán (módulo B «API v2 + MCP»): para que Claude u otro agente lea y escriba WhatsApp.
 * Transporte HTTP «streamable» (un POST con JSON-RPC 2.0 y una respuesta JSON; no usa sesiones ni canal de eventos).
 *
 *   URL:   https://TU-DOMINIO/mcp.php
 *   Clave: cabecera «Authorization: Bearer twk_...» (Claude Code, Cursor, clientes que dejan poner cabeceras)
 *          o, para conectores que solo piden una dirección (Claude.ai «conector personalizado»): https://TU-DOMINIO/mcp.php?clave=twk_...
 *          (esa dirección es secreta, como una contraseña: si se filtra, revoca la clave en Más → Claves de API).
 * Herramientas: whatsapp_lines_list, whatsapp_conversations_list, whatsapp_messages_list, whatsapp_contact_search, whatsapp_contact_update,
 * whatsapp_message_send_text, whatsapp_template_send, whatsapp_templates_list, whatsapp_failed_messages, whatsapp_stats.
 * Las de envío y de cambiar contactos solo salen con una clave de alcance «Leer y enviar». Ver src/Mcp.php y src/ApiV2.php.
 */
define('TUWA_SIN_SESION', true);
define('TUWA_SIN_IDIOMA', true);
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{ApiClaves, ApiError, Mcp};

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const MAX_CUERPO_MCP = 65536;

function salir_mcp(int $codigo, mixed $cuerpo, array $cabeceras = []): never
{
    http_response_code($codigo);
    foreach ($cabeceras as $c) {
        header($c);
    }
    if ($cuerpo !== null) {
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {   // no ofrecemos canal de eventos (GET) ni sesiones (DELETE)
    salir_mcp(405, Mcp::error(null, -32000, 'Usa POST con un mensaje JSON-RPC.'), ['Allow: POST']);
}
// Protección contra páginas web de otros sitios (DNS rebinding): si el pedido trae Origin, tiene que ser este mismo sitio o uno permitido
$origen = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origen !== '') {
    $propio = strtolower((string) parse_url($origen, PHP_URL_HOST) . ((($p = parse_url($origen, PHP_URL_PORT)) !== null) ? ':' . $p : ''));
    $permitidos = array_filter(array_map('trim', explode(',', (string) (getenv('TUWA_MCP_ORIGENES') ?: 'https://claude.ai,https://claude.com'))));
    if ($propio !== strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) && !in_array(rtrim($origen, '/'), $permitidos, true)) {
        salir_mcp(403, Mcp::error(null, -32000, 'Origen no permitido.'));
    }
}
$cabecera = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($cabecera === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
        if (strtolower((string) $k) === 'authorization') {
            $cabecera = (string) $v;
        }
    }
}
if ($cabecera === '' && isset($_GET['clave']) && is_string($_GET['clave'])) {
    $cabecera = 'Bearer ' . $_GET['clave'];
}
$uso = null;
try {
    $db = db();
    $ctx = ApiClaves::autenticar($db, $cabecera, mb_substr(ip_cliente(), 0, 64), 'mcp');
    $uso = $ctx['uso'];
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_CUERPO_MCP) {
        throw new ApiError('El pedido es muy grande.', 413, 'cuerpo_muy_grande');
    }
    $crudo = (string) file_get_contents('php://input', false, null, 0, MAX_CUERPO_MCP + 1);
    if (strlen($crudo) > MAX_CUERPO_MCP) {
        throw new ApiError('El pedido es muy grande.', 413, 'cuerpo_muy_grande');
    }
    $cuerpo = json_decode($crudo, true);
    if ($cuerpo === null) {
        ApiClaves::terminar($db, $uso, 'json_invalido', 400);
        salir_mcp(400, Mcp::error(null, -32700, 'El cuerpo no es JSON válido.'));
    }
    $primero = is_array($cuerpo) && array_is_list($cuerpo) ? ($cuerpo[0] ?? []) : $cuerpo;
    $accion = 'mcp';
    if (is_array($primero) && is_string($primero['method'] ?? null)) {
        $accion = mb_substr($primero['method'], 0, 40);
        if ($primero['method'] === 'tools/call' && is_array($primero['params'] ?? null) && is_string($primero['params']['name'] ?? null)) {
            foreach (\TuWhatsApp\ApiV2::operaciones() as $clave => $op) {   // se anota con el mismo nombre que en la API REST
                if ($op['mcp'] === $primero['params']['name']) {
                    $accion = $clave;
                }
            }
        }
    }
    $r = Mcp::atender($db, $ctx, $cuerpo);
    ApiClaves::terminar($db, $uso, $accion, $r['status']);
    salir_mcp($r['status'], $r['body']);
} catch (ApiError $e) {
    if ($uso !== null) {
        try {
            ApiClaves::terminar(db(), $uso, 'mcp', $e->http);
        } catch (\Throwable) {
        }
    }
    $cab = $e->http === 401 ? ['WWW-Authenticate: Bearer realm="tuwhatsapp"'] : [];
    if ($e->http === 429) {
        $cab[] = 'Retry-After: ' . (int) ($e->extra['reintentar_en_segundos'] ?? 30);
    }
    salir_mcp($e->http, Mcp::error(null, -32001, $e->getMessage()), $cab);
} catch (\Throwable $e) {
    error_log('tuwhatsapp mcp: ' . $e);
    salir_mcp(500, Mcp::error(null, -32603, 'Error interno del servidor.'));
}
