<?php
declare(strict_types=1);

// Transcribe los audios que quedaron en la cola (módulo «transcripcion», src/Transcripcion.php). Se corre cada minuto con cron:
//   * * * * * php /var/www/tuwhatsapp/bin/transcribir.php >> /var/log/tuwhatsapp-transcribir.log 2>&1
// Casi todos se transcriben solos justo después de llegar (public/webhook.php); esto atrapa los que fallaron por algo pasajero.
require dirname(__DIR__) . '/app/bootstrap.php';

if (!\TuWhatsApp\Transcripcion::configurado()) {
    exit(0);   // sin TUWA_STT_CLAVE no hay nada que hacer
}
$n = \TuWhatsApp\Transcripcion::procesarPendientes(db(), 10);
if ($n > 0) {
    echo date('c') . " audios revisados: $n\n";
}
