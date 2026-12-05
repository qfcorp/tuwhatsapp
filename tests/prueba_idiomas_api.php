<?php
declare(strict_types=1);

/**
 * Pruebas de los errores de la API v2 y del MCP en otros idiomas (cabecera Accept-Language).
 * Uso: php tests/prueba_idiomas_api.php   → termina en "IDIOMAS API: TODO BIEN"
 */
$bien = 0;
$mal = 0;
function ok(bool $c, string $que): void
{
    global $bien, $mal;
    if ($c) {
        $bien++;
    } else {
        $mal++;
        echo "  FALLA: $que\n";
    }
}
$dir = dirname(__DIR__) . '/idiomas';
// --- Errores de la API (JSON): salen en el idioma de la cabecera Accept-Language ---------------------
putenv('TUWA_LLAVE=' . str_repeat('ab', 32));
define('TUWA_SIN_SESION', true);
define('TUWA_SIN_IDIOMA', true);
require dirname(__DIR__) . '/app/bootstrap.php';
tukan_idioma_config(['dir' => $dir]);
$msg = fn (string $m, string $al) => (function () use ($m, $al) {
    $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $al;
    return (new \TuWhatsApp\ApiError($m))->getMessage();
})();
ok($msg('La clave no es válida.', '') === 'La clave no es válida.', 'API sin Accept-Language: español');
ok($msg('La clave no es válida.', 'en-US,en;q=0.9') === 'The key is not valid.', 'API en inglés');
ok($msg('La clave no es válida.', 'fr') === 'La clé n\'est pas valide.', 'API en francés');
ok($msg('La clave no es válida.', 'pt-BR') === 'A chave não é válida.', 'API en portugués');
ok($msg('La clave no es válida.', 'it') === 'La chiave non è valida.', 'API en italiano');
ok($msg('La clave no es válida.', 'de') === 'La clave no es válida.', 'idioma sin soporte: español');
ok($msg('contacto_id debe ser un número entero.', 'en') === 'contacto_id must be an integer.', 'API: error con nombre de dato ({s})');
ok($msg('Demasiados pedidos: esta clave puede hacer 60 por minuto. Espera un momento y vuelve a intentar.', 'en') === 'Too many requests: this key can make 60 per minute. Wait a moment and try again.', 'API: error con número ({n})');
ok($msg('Es un contacto personal (familia, amigos): por seguridad la API no envía mensajes de contactos personales.', 'it') !== 'Es un contacto personal (familia, amigos): por seguridad la API no envía mensajes de contactos personales.', 'API: contacto personal traducido');
ok($msg('Un texto que no está en el diccionario.', 'en') === 'Un texto que no está en el diccionario.', 'API: sin traducción queda en español');
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en';
$er = \TuWhatsApp\Mcp::error(1, -32600, 'Pedido no válido: manda un objeto JSON-RPC.');
ok($er['error']['message'] === 'Invalid request: send a JSON-RPC object.', 'MCP: error del protocolo en inglés');
$re = \TuWhatsApp\Mcp::resultadoError('x', 'Esa operación no existe.');
ok(str_contains(json_encode($re), 'That operation does not exist.'), 'MCP: error de herramienta en inglés');
unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);


echo "\nIdiomas API: $bien bien, $mal mal\n";
echo $mal === 0 ? "IDIOMAS API: TODO BIEN\n" : "IDIOMAS API: HAY FALLAS\n";
exit($mal === 0 ? 0 : 1);
