<?php
declare(strict_types=1);

/**
 * (6 dic 2026) Equipo de marketing de Tukan: crea (o actualiza) las paginas «Tukan Software» (Facebook e Instagram, con la Tienda Tukan
 * los sabados) y «TuVocalia» (solo Facebook) con sus temas, calendario y cierre, desde deploy/equipo_marketing/temas.json. Ver src/RedesEquipo.php.
 *
 *   En el numero de Tukan (+593 98 366 2181):   sudo -u www-data php /var/www/tuwhatsapp/deploy/equipo_marketing.php
 *   En otro numero (el N. 3):                    sudo -u www-data php /var/www/tuwhatsapp/deploy/equipo_marketing.php 3
 *   Y ademas armar ya la semana que viene:       sudo -u www-data php /var/www/tuwhatsapp/deploy/equipo_marketing.php armar
 * Nunca publica nada: la semana queda en BORRADOR hasta que alguien la aprueba. No toca los IDs ni el token de las paginas que ya existian.
 * La pagina «tukan» toma la conexion principal de Redes (si ya estaba conectada); TuVocalia necesita su ID y su token (Redes -> Equipo de marketing).
 * Los mensajes van sin tildes a proposito (se leen bien por SSH desde el celular).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('TUWA_SIN_SESION', true);
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Empresas, Lineas, Modulos, Redes, RedesEquipo};

try {
    $db = db();
    $args = array_slice($argv, 1);
    $armar = in_array('armar', $args, true);
    $num = (int) (array_values(array_filter($args, 'ctype_digit'))[0] ?? 0);
    $lineas = $db->query('SELECT id, nombre, telefono FROM lineas ORDER BY id')->fetchAll();
    if ($num === 0) {   // sin numero: el de Tukan, o el unico que haya
        $tukan = array_values(array_filter($lineas, fn ($l) => str_ends_with((string) preg_replace('/\D/', '', (string) $l['telefono']), '983662181')));
        $num = count($tukan) === 1 ? (int) $tukan[0]['id'] : (count($lineas) === 1 ? (int) $lineas[0]['id'] : 0);
    }
    if ($num === 0) {
        echo "\nNumeros de WhatsApp en el programa:\n";
        foreach ($lineas as $l) {
            echo "  N. {$l['id']}  {$l['nombre']}  {$l['telefono']}\n";
        }
        echo "\nEscribe el mismo comando con el numero (N.) del de Tukan al final.\n\n";
        exit(1);
    }
    $linea = Lineas::buscar($db, $num) ?? throw new RuntimeException("No existe el numero N. $num.");
    $empresa = Empresas::buscar($db, (int) $linea['empresa_id']);
    if (!Modulos::activo($empresa, 'redes')) {
        echo "AVISO: la cuenta no tiene encendido el modulo «Contenido para redes» (redes). Enciendelo en el Panel o en Mas -> Super.\n";
    }
    $json = json_decode((string) file_get_contents(__DIR__ . '/equipo_marketing/temas.json'), true);
    if (!is_array($json)) {
        throw new RuntimeException('deploy/equipo_marketing/temas.json no es un JSON valido.');
    }
    foreach (RedesEquipo::importar($db, $num, $json) as $h) {
        echo "OK  $h\n";
    }
    // la pagina de Tukan usa la conexion principal de Redes si ya estaba guardada
    $cfg = Redes::config($db, $num);
    foreach (RedesEquipo::paginas($db, $num) as $p) {
        if ($p['clave'] === 'tukan' && $p['fb_pagina_id'] === '' && $p['ig_id'] === '' && ($cfg['fb_pagina_id'] !== '' || $cfg['ig_id'] !== '')) {
            RedesEquipo::guardarPagina($db, $num, ['fb_pagina_id' => $cfg['fb_pagina_id'], 'ig_id' => $cfg['ig_id']], (int) $p['id']);
            echo "OK  Tukan Software usa la conexion principal (Facebook {$cfg['fb_pagina_id']}, Instagram {$cfg['ig_id']}).\n";
        }
    }
    foreach (RedesEquipo::paginas($db, $num) as $p) {
        $con = Redes::conectada(['token' => $p['token'] !== '' ? $p['token'] : $cfg['token'], 'fb_pagina_id' => $p['fb_pagina_id'], 'ig_id' => $p['ig_id']], (string) $p['redes']);
        echo '    ' . $p['nombre'] . ': ' . count(RedesEquipo::temas($db, (int) $p['id'])) . ' temas, ' . count($p['calendario']) . ' publicaciones por semana, '
           . ($con ? 'conectada (publica sola lo aprobado)' : 'SIN conectar (falta el ID y/o el token: Redes -> Equipo de marketing)') . "\n";
    }
    if ($armar) {
        foreach (RedesEquipo::armarTodas($db, $linea) as $r) {
            echo isset($r['error']) ? "ERROR {$r['pagina']}: {$r['error']}\n"
                : "OK  {$r['pagina']}: " . ($r['ya'] ? 'la semana ya estaba armada' : count($r['ids']) . ' publicaciones en BORRADOR (con IA ' . $r['con_ia'] . ', de plantilla ' . $r['plantilla'] . ')') . "\n";
        }
        echo "\nNada se publico. Revisa y aprueba en https://whatsapp.tukanec.com/?r=redes o escribe «aprueba la semana» desde tu celular.\n";
    }
    echo "\nListo.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
