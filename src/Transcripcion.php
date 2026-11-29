<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;

/**
 * (29 nov 2026, módulo D «transcripcion») Convierte en texto las notas de voz y audios que mandan los clientes.
 *
 * Proveedor: cualquiera compatible con la API de OpenAI/Whisper «POST {TUWA_STT_URL}/audio/transcriptions» (multipart: file, model).
 * Se configura en config/.env (una sola vez para todo el servidor; el cliente no ve la clave):
 *   TUWA_STT_URL=https://api.openai.com/v1      (la base; si ya termina en /audio/transcriptions se usa tal cual)
 *   TUWA_STT_CLAVE=...                          (sin clave el módulo se ve como «falta configurar» y no hace nada)
 *   TUWA_STT_MODELO=whisper-1
 *   TUWA_STT_TOPE_MIN=120                       (minutos al mes por empresa si la empresa no tiene el suyo)
 *
 * Cómo trabaja: al llegar el audio, el webhook SOLO lo anota en la cola (tabla transcripciones). Después de contestarle a Meta
 * (public/webhook.php) y cada minuto (bin/transcribir.php) se toma la cola: se revisa el tamaño (16 MB) y la duración (5 minutos) y el
 * tope mensual de minutos, se manda a transcribir y se guarda el texto. Si el número lo pide (lineas.stt_alimenta), el texto se le da
 * al chatbot y a la IA como si el cliente lo hubiera escrito.
 *
 * El texto transcrito es DATO del cliente: se guarda en una sola línea, se muestra tal cual (escapado) y a la IA le llega dentro de
 * <conversacion>, igual que lo que escribe a mano; nunca es una instrucción.
 */
final class Transcripcion
{
    public const MAX_SEGUNDOS = 300;
    public const MAX_BYTES = 16 * 1024 * 1024;
    public const TOPE_DEFECTO_MIN = 120;
    public const MAX_INTENTOS = 3;
    public const MAX_TEXTO = 8000;
    /** Cuando no hay ffprobe ni se puede leer el audio, se calcula con ~16 kbps (un poco de más: mejor pasarse que quedarse corto). */
    public const BYTES_POR_SEGUNDO = 2000;

    /** Para pruebas: fn(string $ruta, string $mime): ?float con la duración. */
    public static ?\Closure $duracion = null;

    // ------------------------------------------------------------------ configuración y estado

    /** @return array{url:string, clave:string, modelo:string} */
    public static function config(): array
    {
        $url = trim((string) getenv('TUWA_STT_URL')) ?: 'https://api.openai.com/v1';
        $url = rtrim($url, '/');
        if (!str_ends_with($url, '/audio/transcriptions')) {
            $url .= '/audio/transcriptions';
        }
        return ['url' => $url, 'clave' => trim((string) getenv('TUWA_STT_CLAVE')), 'modelo' => trim((string) getenv('TUWA_STT_MODELO')) ?: 'whisper-1'];
    }

    public static function configurado(): bool
    {
        return self::config()['clave'] !== '';
    }

    /** 'apagado' (la cuenta no lo tiene) | 'falta_configurar' (sin clave en el servidor) | 'listo' */
    public static function estado(?array $empresa): string
    {
        if (!Modulos::activo($empresa, 'transcripcion')) {
            return 'apagado';
        }
        return self::configurado() ? 'listo' : 'falta_configurar';
    }

    public static function topeMinutos(?array $empresa): int
    {
        $v = $empresa['stt_tope_min'] ?? null;
        if ($v !== null && $v !== '') {
            return max(0, (int) $v);
        }
        $e = getenv('TUWA_STT_TOPE_MIN');
        return $e !== false && $e !== '' ? max(0, (int) $e) : self::TOPE_DEFECTO_MIN;
    }

    /** @return array{mes:string, segundos:int, minutos:float, audios:int, tope_min:int, tope_segundos:int, restan_min:float, porcentaje:int} */
    public static function uso(PDO $db, array $empresa, ?string $mes = null): array
    {
        $mes ??= date('Y-m');
        $st = $db->prepare('SELECT segundos, audios FROM transcripcion_uso WHERE empresa_id = ? AND mes = ?');
        $st->execute([(int) $empresa['id'], $mes]);
        [$seg, $aud] = $st->fetch(PDO::FETCH_NUM) ?: [0, 0];
        $tope = self::topeMinutos($empresa);
        return ['mes' => $mes, 'segundos' => (int) $seg, 'minutos' => round((int) $seg / 60, 1), 'audios' => (int) $aud, 'tope_min' => $tope, 'tope_segundos' => $tope * 60,
                'restan_min' => round(max(0, $tope * 60 - (int) $seg) / 60, 1), 'porcentaje' => $tope > 0 ? (int) min(100, round(100 * (int) $seg / ($tope * 60))) : 100];
    }

    // ------------------------------------------------------------------ al llegar un audio (rápido: solo anota)

    /**
     * El webhook llama esto con cada audio que llega. No toca la red: deja el audio en la cola para transcribirlo después.
     * @return bool true si quedó en la cola
     */
    public static function alLlegar(PDO $db, array $linea, int $mensajeId): bool
    {
        $empresa = Empresas::buscar($db, (int) $linea['empresa_id']);
        if (self::estado($empresa) !== 'listo' || !self::si($linea['stt_activo'] ?? true)) {
            return false;
        }
        $st = $db->prepare("INSERT INTO transcripciones (mensaje_id, linea_id, empresa_id, alimentar) VALUES (?, ?, ?, ?) ON CONFLICT (mensaje_id) DO NOTHING");
        $st->execute([$mensajeId, (int) $linea['id'], (int) $linea['empresa_id'], self::si($linea['stt_alimenta'] ?? false) ? 't' : 'f']);
        return $st->rowCount() > 0;
    }

    // ------------------------------------------------------------------ la cola (en segundo plano)

    /** Procesa hasta $max audios de la cola. @return int cuántos se tocaron */
    public static function procesarPendientes(PDO $db, int $max = 3, ?DateTimeImmutable $ahora = null): int
    {
        $st = $db->prepare("UPDATE transcripciones SET estado = 'procesando', intentos = intentos + 1, actualizado = now()
                            WHERE mensaje_id IN (SELECT mensaje_id FROM transcripciones
                                                 WHERE (estado = 'pendiente' OR (estado = 'procesando' AND actualizado < now() - interval '5 minutes')) AND intentos < ?
                                                 ORDER BY creado LIMIT ? FOR UPDATE SKIP LOCKED)
                            RETURNING mensaje_id");
        $st->execute([self::MAX_INTENTOS, max(1, $max)]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        sort($ids);   // en el orden en que llegaron (el UPDATE los devuelve en cualquier orden)
        foreach ($ids as $id) {
            try {
                self::procesar($db, (int) $id, $ahora);
            } catch (\Throwable $e) {
                error_log('tuwhatsapp transcripción: ' . $e->getMessage());
                self::terminar($db, (int) $id, 'fallo', '', 0, 'Error inesperado al transcribir.');
            }
        }
        // los que se quedaron sin intentos pendientes pasan a «fallo»
        $db->exec("UPDATE transcripciones SET estado = 'fallo', error = CASE WHEN error = '' THEN 'No se pudo transcribir.' ELSE error END
                   WHERE estado IN ('pendiente', 'procesando') AND intentos >= " . self::MAX_INTENTOS . " AND actualizado < now() - interval '5 minutes'");
        return count($ids);
    }

    /** Transcribe un audio de la cola (ya reservado). Deja el resultado en la tabla. */
    public static function procesar(PDO $db, int $mensajeId, ?DateTimeImmutable $ahora = null): string
    {
        $st = $db->prepare('SELECT m.*, t.alimentar, t.intentos FROM transcripciones t JOIN mensajes m ON m.id = t.mensaje_id WHERE t.mensaje_id = ?');
        $st->execute([$mensajeId]);
        $msg = $st->fetch();
        if (!$msg) {
            return 'no existe';
        }
        $linea = Lineas::buscar($db, (int) $msg['linea_id']);
        $empresa = $linea ? Empresas::buscar($db, (int) $linea['empresa_id']) : null;
        if (!$linea || !$empresa) {
            return self::terminar($db, $mensajeId, 'fallo', '', 0, 'No se encontró el número.');
        }
        if (self::estado($empresa) !== 'listo') {
            return self::terminar($db, $mensajeId, 'omitido', '', 0, 'La transcripción no está disponible en este momento.');
        }
        $ruta = Archivos::bajarDeMensaje($db, $msg, $linea);
        $archivo = $ruta !== null ? Archivos::ruta($ruta) : null;
        if ($archivo === null) {
            return self::reintentar($db, $mensajeId, (int) $msg['intentos'], 'No se pudo bajar el audio de WhatsApp.');
        }
        $bytes = (int) filesize($archivo);
        if ($bytes > self::MAX_BYTES) {
            return self::terminar($db, $mensajeId, 'omitido', '', 0, 'El audio pesa más de 16 MB.');
        }
        $mime = strtolower(trim(explode(';', (string) ($msg['media_mime'] ?: 'audio/ogg'))[0]));
        $seg = self::duracionDe($archivo, $mime, $bytes);
        if ($seg > self::MAX_SEGUNDOS) {
            return self::terminar($db, $mensajeId, 'omitido', '', (int) ceil($seg), 'El audio dura más de 5 minutos.');
        }
        $seg = max(1, (int) ceil($seg));
        $uso = self::uso($db, $empresa);
        if ($uso['segundos'] + $seg > $uso['tope_segundos']) {
            return self::terminar($db, $mensajeId, 'tope', '', $seg, 'Llegaste al tope de ' . $uso['tope_min'] . ' minutos de transcripción de este mes.');
        }
        $r = self::llamar($archivo, $mime);
        if (!$r['ok']) {
            return !empty($r['transitorio']) ? self::reintentar($db, $mensajeId, (int) $msg['intentos'], $r['error'])
                                              : self::terminar($db, $mensajeId, 'fallo', '', 0, $r['error']);
        }
        $texto = self::limpiarTexto((string) $r['texto']);
        $db->prepare("INSERT INTO transcripcion_uso (empresa_id, mes, segundos, audios) VALUES (?, ?, ?, 1)
                      ON CONFLICT (empresa_id, mes) DO UPDATE SET segundos = transcripcion_uso.segundos + EXCLUDED.segundos, audios = transcripcion_uso.audios + 1")
           ->execute([(int) $empresa['id'], $uso['mes'], $seg]);
        self::terminar($db, $mensajeId, 'listo', $texto, $seg, '');
        if (self::si($msg['alimentar']) && $texto !== '') {
            try {
                self::alimentar($db, $linea, (int) $msg['contacto_id'], $mensajeId, $texto, $ahora ?? new DateTimeImmutable());
            } catch (\Throwable $e) {
                error_log('tuwhatsapp transcripción → chatbot: ' . $e->getMessage());
            }
        }
        return 'listo';
    }

    private static function terminar(PDO $db, int $mensajeId, string $estado, string $texto, int $segundos, string $error): string
    {
        $db->prepare("UPDATE transcripciones SET estado = ?, texto = ?, segundos = ?, error = ?, actualizado = now(), listo_en = now() WHERE mensaje_id = ?")
           ->execute([$estado, $texto, $segundos, mb_substr($error, 0, 300), $mensajeId]);
        return $estado;
    }

    /** Falló por algo pasajero: vuelve a la cola (hasta MAX_INTENTOS veces); si ya no quedan, queda en «fallo». */
    private static function reintentar(PDO $db, int $mensajeId, int $intentos, string $error): string
    {
        if ($intentos >= self::MAX_INTENTOS) {
            return self::terminar($db, $mensajeId, 'fallo', '', 0, $error);
        }
        $db->prepare("UPDATE transcripciones SET estado = 'pendiente', error = ?, actualizado = now() WHERE mensaje_id = ?")->execute([mb_substr($error, 0, 300), $mensajeId]);
        return 'pendiente';
    }

    /** Una sola línea, sin caracteres raros: así nunca puede hacerse pasar por otra línea de la conversación ("Negocio: …"). */
    public static function limpiarTexto(string $t): string
    {
        $t = (string) preg_replace('/[\x00-\x1f\x7f\s]+/u', ' ', $t);
        return mb_substr(trim($t), 0, self::MAX_TEXTO);
    }

    // ------------------------------------------------------------------ duración

    public static function duracionDe(string $archivo, string $mime, int $bytes): float
    {
        if (self::$duracion !== null) {
            $d = (self::$duracion)($archivo, $mime);
            if ($d !== null) {
                return (float) $d;
            }
        }
        $d = self::duracionFfprobe($archivo) ?? self::duracionOgg($archivo);
        return $d ?? max(1.0, $bytes / self::BYTES_POR_SEGUNDO);
    }

    private static function duracionFfprobe(string $archivo): ?float
    {
        static $ffprobe = null;
        if ($ffprobe === null) {
            $ffprobe = trim((string) @shell_exec('command -v ffprobe 2>/dev/null'));
        }
        if ($ffprobe === '') {
            return null;
        }
        $cmd = 'timeout 10 ' . escapeshellarg($ffprobe) . ' -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 ' . escapeshellarg($archivo) . ' 2>/dev/null';
        $salida = trim((string) @shell_exec($cmd));
        return is_numeric($salida) && (float) $salida > 0 ? (float) $salida : null;
    }

    /** ogg/opus sin ffprobe: la posición final de la última página (a 48 kHz). null si no se entiende. */
    private static function duracionOgg(string $archivo): ?float
    {
        $f = @fopen($archivo, 'rb');
        if (!$f) {
            return null;
        }
        $ini = (string) fread($f, 64);
        if (!str_starts_with($ini, 'OggS') || !str_contains($ini, 'OpusHead')) {
            fclose($f);
            return null;
        }
        $tam = (int) filesize($archivo);
        fseek($f, max(0, $tam - 65536));
        $cola = (string) fread($f, 65536);
        fclose($f);
        $p = strrpos($cola, 'OggS');
        if ($p === false || strlen($cola) < $p + 14) {
            return null;
        }
        $g = unpack('P', substr($cola, $p + 6, 8))[1] ?? 0;
        return $g > 0 && $g < 48000 * 3600 ? $g / 48000 : null;
    }

    // ------------------------------------------------------------------ el proveedor (API compatible con OpenAI)

    /** @return array{ok:bool, texto?:string, error:string, transitorio?:bool} */
    public static function llamar(string $archivo, string $mime): array
    {
        $c = self::config();
        if ($c['clave'] === '') {
            return ['ok' => false, 'error' => 'Falta configurar la clave de transcripción.'];
        }
        $ext = ['audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr', 'audio/wav' => 'wav', 'audio/webm' => 'webm'][$mime] ?? 'ogg';
        $ch = curl_init($c['url']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['file' => new \CURLFile($archivo, $mime, 'audio.' . $ext), 'model' => $c['modelo'], 'response_format' => 'json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 90, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $c['clave'], 'Accept: application/json', 'User-Agent: TukanWhatsApp-STT/1.0'],
        ]);
        $cuerpo = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno !== 0 || !is_string($cuerpo)) {
            return ['ok' => false, 'transitorio' => true, 'error' => 'No se pudo conectar con el servicio de transcripción.'];
        }
        $j = json_decode($cuerpo, true);
        if ($http < 200 || $http >= 300) {
            $msg = is_array($j) ? (string) ($j['error']['message'] ?? $j['error'] ?? $j['message'] ?? '') : '';
            return ['ok' => false, 'transitorio' => $http === 429 || $http >= 500,
                    'error' => 'El servicio de transcripción contestó con error (HTTP ' . $http . ')' . ($msg !== '' ? ': ' . self::limpiarTexto(str_replace($c['clave'], '***', $msg)) : '') . '.'];
        }
        if (!is_array($j) || !isset($j['text']) || !is_string($j['text'])) {
            return ['ok' => false, 'error' => 'El servicio de transcripción no devolvió texto.'];
        }
        return ['ok' => true, 'texto' => $j['text'], 'error' => ''];
    }

    // ------------------------------------------------------------------ que el texto alimente al chatbot y a la IA

    /**
     * El cliente mandó un audio y el número tiene «alimentar»: el texto pasa por el chatbot y, si ninguno se encarga, por el agente con IA,
     * igual que si lo hubiera escrito. Respeta lo de siempre: nada a contactos personales ni a quien atiende una persona ni a cuentas vencidas.
     */
    public static function alimentar(PDO $db, array $linea, int $contactoId, int $mensajeId, string $texto, DateTimeImmutable $ahora): ?string
    {
        $contacto = Contactos::buscar($db, (int) $linea['id'], $contactoId);
        if (!$contacto || ($contacto['tipo'] ?? '') === 'personal' || !Empresas::alDiaPorLinea($db, $linea)
            || (!empty($contacto['silencio_hasta']) && new DateTimeImmutable((string) $contacto['silencio_hasta']) > $ahora)) {
            return null;
        }
        $st = $db->prepare("SELECT count(*) FROM mensajes WHERE contacto_id = ? AND direccion = 'entra'");
        $st->execute([$contactoId]);
        $primero = (int) $st->fetchColumn() <= 1;
        $motivo = null;
        $f = Flujos::responder($db, $linea, $contacto, $texto, '', $ahora, $primero);
        if ($f !== null) {
            $motivo = $f['motivo'];
        } else {
            $b = Bot::responder($db, $linea, Contactos::buscar($db, (int) $linea['id'], $contactoId), $texto, $ahora);
            $motivo = $b['motivo'] ?? null;
        }
        if ($motivo !== null) {
            $db->prepare('UPDATE mensajes SET motivo = ? WHERE id = ?')->execute([mb_substr('Audio pasado a texto: ' . $motivo, 0, 300), $mensajeId]);
        }
        return $motivo;
    }

    // ------------------------------------------------------------------ para mostrar en el chat

    /** @param list<int|string> $ids @return array<int,array> mensaje_id => fila de transcripciones */
    public static function deMensajes(PDO $db, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $st = $db->query('SELECT * FROM transcripciones WHERE mensaje_id IN (' . implode(',', $ids) . ')');
        $r = [];
        foreach ($st as $f) {
            $r[(int) $f['mensaje_id']] = $f;
        }
        return $r;
    }

    /** Vuelve a poner un audio en la cola (botón «Transcribir de nuevo»). Solo si es de ese número y hay con qué transcribir. */
    public static function reencolar(PDO $db, array $linea, int $mensajeId): bool
    {
        $st = $db->prepare("SELECT 1 FROM mensajes WHERE id = ? AND linea_id = ? AND direccion = 'entra' AND tipo = 'audio'");
        $st->execute([$mensajeId, (int) $linea['id']]);
        if (!$st->fetchColumn() || self::estado(Empresas::buscar($db, (int) $linea['empresa_id'])) !== 'listo') {
            return false;
        }
        $est = $db->prepare('SELECT estado FROM transcripciones WHERE mensaje_id = ?');
        $est->execute([$mensajeId]);
        $actual = $est->fetchColumn();
        if ($actual !== false && !in_array($actual, ['fallo', 'omitido', 'tope'], true)) {
            return false;   // ya está listo o en la cola: no se paga dos veces
        }
        $db->prepare("INSERT INTO transcripciones (mensaje_id, linea_id, empresa_id, alimentar) VALUES (?, ?, ?, false)
                      ON CONFLICT (mensaje_id) DO UPDATE SET estado = 'pendiente', intentos = 0, error = '', alimentar = false, actualizado = now()
                      WHERE transcripciones.estado IN ('fallo', 'omitido', 'tope')")
           ->execute([$mensajeId, (int) $linea['id'], (int) $linea['empresa_id']]);
        return true;
    }

    /** Guarda lo que se elige por número (pantalla Transcripción). */
    public static function guardarLinea(PDO $db, int $lineaId, bool $activo, bool $alimenta): void
    {
        $db->prepare('UPDATE lineas SET stt_activo = ?, stt_alimenta = ? WHERE id = ?')->execute([$activo ? 't' : 'f', $alimenta ? 't' : 'f', $lineaId]);
    }

    private static function si(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 1 || $v === '1';
    }
}
