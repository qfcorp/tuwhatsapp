<?php
declare(strict_types=1);

/**
 * (23 dic 2026) Pone el bot de los negocios nuevos (agencias BTL, bodas, inflables, lotizaciones...) en el numero de Tukan,
 * con sus enlaces cortos y lo que debe saber la IA. Ver src/ChatbotsExperiencias.php. No toca los chatbots de los programas.
 *
 *   En el numero de Tukan (+593 98 366 2181):  sudo php /var/www/tuwhatsapp/deploy/chatbots_experiencias.php
 *   En otro numero (el N. 3):                  sudo php /var/www/tuwhatsapp/deploy/chatbots_experiencias.php 3
 * Si ya existe, le vuelve a poner los textos de fabrica. Los mensajes van sin tildes a proposito.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('TUWA_SIN_SESION', true);
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\ChatbotsExperiencias;

try {
    $db = db();
    $lineas = $db->query('SELECT id, nombre, telefono FROM lineas ORDER BY id')->fetchAll();
    $id = (int) ($argv[1] ?? 0);
    if ($id === 0) {   // sin numero: el de Tukan (+593 98 366 2181), o el unico que haya
        $tukan = array_values(array_filter($lineas, fn ($l) => str_ends_with(preg_replace('/\D/', '', (string) $l['telefono']), '983662181')));
        $id = count($tukan) === 1 ? (int) $tukan[0]['id'] : (count($lineas) === 1 ? (int) $lineas[0]['id'] : 0);
    }
    if ($id === 0) {
        echo "\nNumeros de WhatsApp en el programa:\n";
        foreach ($lineas as $l) {
            echo "  N. {$l['id']}  {$l['nombre']}  {$l['telefono']}\n";
        }
        echo "\nEscribe el mismo comando con el numero (N.) del de Tukan al final. Ejemplo:\n";
        echo "  sudo php /var/www/tuwhatsapp/deploy/chatbots_experiencias.php " . ($lineas[0]['id'] ?? 1) . "\n\n";
        exit(1);
    }
    $r = ChatbotsExperiencias::instalar($db, $id);
    echo "\nListo: el bot de experiencias y 3D quedo en el numero N. $id (encendido, en espanol e ingles).\n";
    echo $r['creados'] ? "  Nuevo\n" : "  Ya existia: textos de fabrica otra vez\n";
    echo "  Enlaces: " . implode(', ', $r['enlaces']) . "\n\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "\nNo se pudo: " . $e->getMessage() . "\n");
    exit(1);
}
