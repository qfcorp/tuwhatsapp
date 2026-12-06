<?php
declare(strict_types=1);

// Envía el siguiente grupo de las campañas activas, los seguimientos que ya tocan, los recordatorios de carritos abandonados de la tienda, el resumen de cada mañana y los avisos por correo de chats sin contestar. Lo corre el cron cada minuto (lo pone deploy/instalar.sh):
//   * * * * * php /var/www/tuwhatsapp/bin/campanias.php
require dirname(__DIR__) . '/app/bootstrap.php';

$r = \TuWhatsApp\Campanias::procesar(db());
if ($r['enviados'] + $r['fallidos'] + $r['pausadas'] > 0) {
    echo date('Y-m-d H:i') . " enviados {$r['enviados']}, fallidos {$r['fallidos']}, pausadas {$r['pausadas']}\n";
}

$s = \TuWhatsApp\Seguimientos::procesar(db());
if (array_sum($s) > 0) {
    echo date('Y-m-d H:i') . " seguimientos: enviados {$s['enviado']}, a pendientes {$s['pendiente']}, omitidos {$s['omitido']}, fallidos {$s['fallido']}\n";
}

$t = \TuWhatsApp\Tiendas::procesarCarritos(db());
if (array_sum($t) > 0) {
    echo date('Y-m-d H:i') . " carritos de la tienda: avisados {$t['avisado']}, omitidos {$t['omitido']}, fallidos {$t['fallido']}\n";
}

$n = \TuWhatsApp\Copiloto::procesarResumenes(db());
if ($n > 0) {
    echo date('Y-m-d H:i') . " resúmenes de la mañana: $n\n";
}

// Respaldo por correo de los avisos: chats de clientes que nadie leyó en N minutos (src/AvisoCorreo.php)
$c = \TuWhatsApp\AvisoCorreo::procesar(db());
if ($c['correos'] + $c['fallidos'] > 0) {
    echo date('Y-m-d H:i') . " avisos por correo: enviados {$c['correos']}, fallidos {$c['fallidos']}\n";
}

// (14 nov 2026) Avisos por Telegram de quien eligió "solo si nadie contesta en N minutos" (src/Telegram.php)
$tg = \TuWhatsApp\Telegram::procesarPendientes(db());
if ($tg['mensajes'] + $tg['fallidos'] > 0) {
    echo date('Y-m-d H:i') . " avisos por Telegram: enviados {$tg['mensajes']}, fallidos {$tg['fallidos']}\n";
}

// (14 nov 2026) Una vez al día: borrar los «Recordar este celular» vencidos (src/Sesiones.php)
\TuWhatsApp\Sesiones::limpiarAlDia(db());

// (14 nov 2026) Avisos nativos de la app, una vez al día: registros por IP viejos y celulares nunca vinculados de más de 7 días
\TuWhatsApp\Fcm::limpiar(db());

// (29 nov 2026) Chatbots que esperaban un formulario de WhatsApp y no lo contestaron a tiempo: siguen con el paso que viene (src/FormulariosWa.php)
try {
    $fw = \TuWhatsApp\FormulariosWa::procesarVencidos(db());
    if ($fw > 0) {
        echo date('Y-m-d H:i') . " chatbots que siguieron sin formulario: $fw\n";
    }
} catch (\Throwable $e) {
    error_log('tuwhatsapp formularios cron: ' . $e->getMessage());
}

// (29 nov 2026) Avisos a otros sistemas (webhooks salientes, src/Eventos.php): entrega y reintentos. Nunca frena lo anterior.
try {
    $ev = \TuWhatsApp\Eventos::procesar(db());
    if (array_sum($ev) > 0) {
        echo date('Y-m-d H:i') . " avisos a otros sistemas: entregados {$ev['ok']}, a reintentar {$ev['reintentos']}, fallidos {$ev['fallidos']}\n";
    }
    if (date('i') === '07') {
        \TuWhatsApp\Eventos::limpiar(db());
    }
} catch (\Throwable $e) {
    error_log('tuwhatsapp eventos cron: ' . $e->getMessage());
}

// (6 dic 2026, resenas) Pedidos de reseña de Google que ya cumplieron la espera (src/Resenas.php). Nunca frena lo anterior.
try {
    $rs = \TuWhatsApp\Resenas::procesar(db());
    if (array_sum($rs) > 0) {
        echo date('Y-m-d H:i') . " reseñas de Google: enviadas {$rs['enviado']}, a pendientes {$rs['pendiente']}, omitidas {$rs['omitido']}, fallidas {$rs['fallido']}\n";
    }
} catch (\Throwable $e) {
    error_log('tuwhatsapp reseñas cron: ' . $e->getMessage());
}

// (6 dic 2026, redes) Contenido para redes: publica en Facebook e Instagram lo que quedó programado y ya llegó a su hora (src/Redes.php). Nunca frena lo anterior.
try {
    $rd = \TuWhatsApp\Redes::procesar(db());
    if ($rd['publicadas'] + $rd['fallidas'] > 0) {
        echo date('Y-m-d H:i') . " publicaciones en redes: publicadas {$rd['publicadas']}, fallidas {$rd['fallidas']}\n";
    }
} catch (\Throwable $e) {
    error_log('tuwhatsapp redes cron: ' . $e->getMessage());
}
// (6 dic 2026) Equipo de marketing: el sábado desde las 9:00 arma sola la semana siguiente de cada página y avisa por Telegram (src/RedesEquipo.php)
try {
    $eq = \TuWhatsApp\RedesEquipo::procesar(db());
    if ($eq > 0) {
        echo date('Y-m-d H:i') . " equipo de marketing: semana armada en $eq página(s)\n";
    }
} catch (\Throwable $e) {
    error_log('tuwhatsapp equipo de marketing cron: ' . $e->getMessage());
}
