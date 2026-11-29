<?php
declare(strict_types=1);

// Entrega los avisos a otros sistemas (webhooks salientes, módulo E) con reintentos. Lo corre el cron cada minuto
// (campanias.php también lo llama, así que con ese cron ya basta; este archivo sirve si quieres un cron aparte):
//   * * * * * php /var/www/tuwhatsapp/bin/entregar_eventos.php
require dirname(__DIR__) . '/app/bootstrap.php';

$r = \TuWhatsApp\Eventos::procesar(db());
if (array_sum($r) > 0) {
    echo date('Y-m-d H:i') . " avisos a otros sistemas: entregados {$r['ok']}, a reintentar {$r['reintentos']}, fallidos {$r['fallidos']}\n";
}
if (date('i') === '07') {
    \TuWhatsApp\Eventos::limpiar(db());
}
