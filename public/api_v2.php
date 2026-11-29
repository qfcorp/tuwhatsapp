<?php
declare(strict_types=1);

/**
 * API REST v2 de WhatsApp Tukán (módulo B «API v2 + MCP»). JSON. Una clave POR EMPRESA (Más → Claves de API).
 * Cabecera: Authorization: Bearer twk_...   (la clave se ve una sola vez al crearla)
 *
 *   GET  /api_v2.php/lineas                              números de la cuenta
 *   GET  /api_v2.php/conversaciones?filtro=sin_leer&buscar=ana&etapa=nuevo&etiqueta=vip&desde=2026-11-01&limite=25&pagina=1
 *   GET  /api_v2.php/mensajes?contacto_id=12&limite=30&antes_id=500        (también /conversaciones/12/mensajes)
 *   GET  /api_v2.php/contactos?buscar=ana&tipo=cliente&etapa=nuevo&etiqueta=vip
 *   POST /api_v2.php/contactos   {"telefono":"0991234567","nombre":"Ana","etiquetas":["vip"],"etapa":"interesado","valor":300}   (alcance de envío)
 *   PATCH /api_v2.php/contactos/12   {...}                                                                                         (alcance de envío)
 *   POST /api_v2.php/mensajes/texto      {"contacto_id":12,"texto":"Hola"}                                                        (alcance de envío)
 *   POST /api_v2.php/mensajes/plantilla  {"telefono":"0991234567","plantilla":"recordatorio_pago","datos":["Ana","30 de noviembre"]}   (alcance de envío)
 *   GET  /api_v2.php/plantillas?estado=aprobadas|todas
 *   GET  /api_v2.php/mensajes/fallidos?dias=7
 *   GET  /api_v2.php/estadisticas?fecha=2026-11-29
 * Si el servidor no pasa la parte /lineas de la ruta, también sirve ?ruta=lineas. «linea_id» (opcional) elige el número.
 * Respuesta: {"ok":true,...} o {"ok":false,"error":"explicación","codigo":"..."} con el código HTTP que corresponde.
 * Todo lo mismo está en el servidor MCP (public/mcp.php) para Claude y otros agentes. Ver src/ApiV2.php.
 */
define('TUWA_SIN_SESION', true);
define('TUWA_SIN_IDIOMA', true);
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{ApiClaves, ApiError, ApiV2};

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const MAX_CUERPO = 65536;

function salir_api(int $codigo, array $datos, array $cabeceras = []): never
{
    http_response_code($codigo);
    foreach ($cabeceras as $c) {
        header($c);
    }
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function error_api(ApiError $e, ?int $uso = null, string $accion = ''): never
{
    if ($uso !== null) {
        try {
            ApiClaves::terminar(db(), $uso, $accion, $e->http);
        } catch (\Throwable) {
        }
    }
    $cab = $e->http === 401 ? ['WWW-Authenticate: Bearer realm="tuwhatsapp"'] : [];
    if ($e->http === 429) {
        $cab[] = 'Retry-After: ' . (int) ($e->extra['reintentar_en_segundos'] ?? 30);
    }
    salir_api($e->http, ['ok' => false, 'error' => $e->getMessage(), 'codigo' => $e->codigo] + $e->extra, $cab);
}

$cabecera = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($cabecera === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) {
        if (strtolower((string) $k) === 'authorization') {
            $cabecera = (string) $v;
        }
    }
}
$metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uso = null;
$accion = 'ruta_no_existe';
try {
    $db = db();
    $ctx = ApiClaves::autenticar($db, $cabecera, mb_substr(ip_cliente(), 0, 64), 'rest');
    $uso = $ctx['uso'];
    $ruta = (string) ($_SERVER['PATH_INFO'] ?? '');
    if ($ruta === '' && isset($_GET['ruta']) && is_string($_GET['ruta'])) {
        $ruta = $_GET['ruta'];
    }
    $r = ApiV2::ruta($metodo, $ruta);
    if ($r === null) {
        throw new ApiError('No existe esa ruta o ese método. Rutas: lineas, conversaciones, mensajes, mensajes/fallidos, mensajes/texto, mensajes/plantilla, contactos, plantillas, estadisticas.', 404, 'ruta_no_existe');
    }
    [$operacion, $deRuta] = $r;
    $accion = $operacion;
    $datos = $_GET;
    unset($datos['ruta']);
    if (in_array($metodo, ['POST', 'PUT', 'PATCH'], true)) {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_CUERPO) {
            throw new ApiError('El cuerpo es muy grande (máximo ' . MAX_CUERPO . ' bytes).', 413, 'cuerpo_muy_grande');
        }
        $crudo = (string) file_get_contents('php://input', false, null, 0, MAX_CUERPO + 1);
        if (strlen($crudo) > MAX_CUERPO) {
            throw new ApiError('El cuerpo es muy grande (máximo ' . MAX_CUERPO . ' bytes).', 413, 'cuerpo_muy_grande');
        }
        $cuerpo = trim($crudo) === '' ? [] : json_decode($crudo, true);
        if (!is_array($cuerpo) || ($cuerpo !== [] && array_is_list($cuerpo))) {
            throw new ApiError('El cuerpo debe ser un objeto JSON.', 400, 'json_invalido');
        }
        $datos = $cuerpo + $datos;
    }
    $datos = $deRuta + $datos;
    $res = ApiV2::ejecutar($db, $ctx, $operacion, $datos);
    ApiClaves::terminar($db, $uso, $operacion, 200);
    salir_api(200, ['ok' => true] + $res);
} catch (ApiError $e) {
    error_api($e, $uso, $accion);
} catch (\Throwable $e) {
    error_log('tuwhatsapp api_v2: ' . $e);
    error_api(new ApiError('Error del servidor.', 500, 'error_servidor'), $uso, $accion);
}
