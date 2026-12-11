<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;

/**
 * (11 dic 2026) «Achicar enlaces» con el acortador propio de Tukán / QF (YOURLS en ec.qfproducciones.com).
 * Direcciones: ec.qfproducciones.com, ir.tukansoftware.com e ir.qfcorp.pro (el mismo enlace funciona con las tres).
 *
 *  - Extra `acortador` (src/Modulos.php): viene APAGADO; la cuenta de Tukán (empresa 1) lo tiene siempre.
 *  - Configuración en config/.env (deploy/conectar_acortador.sh): TUWA_ACORTADOR_URL y TUWA_ACORTADOR_TOKEN (token de firma de YOURLS).
 *  - Pantalla Más → Achicar enlaces (r=acortador): achicar un enlace, historial y ajustes de la cuenta (dirección y automático).
 *  - Botón «🔗 Achicar enlaces» debajo de las cajas de mensajes (public/assets/acortador.js → r=acortador_texto).
 *  - Automático: los textos que el programa envía por WhatsApp (Mensajeria: texto, pie de foto y botones) salen con los enlaces
 *    largos achicados si la cuenta lo tiene prendido. Palabra al azar de 7 letras. Si el acortador falla, el mensaje sale igual.
 */
final class Acortador
{
    public const DOMINIOS = [
        'ec.qfproducciones.com' => 'QF Producciones (ec.qfproducciones.com)',
        'ir.tukansoftware.com'  => 'Tukán (ir.tukansoftware.com)',
        'ir.qfcorp.pro'         => 'QF Corp (ir.qfcorp.pro)',
    ];
    public const LARGO_MINIMO = 30;   // enlaces más cortos que esto no se achican
    private const LETRAS = 'abcdefghijkmnpqrstuvwxyz23456789';

    public static function configurado(): bool
    {
        $u = (string) getenv('TUWA_ACORTADOR_URL');
        return (bool) preg_match('~^(https://[A-Za-z0-9.-]+|http://(127\.0\.0\.1|localhost))(:\d{1,5})?/?$~', $u)
            && preg_match('/^[A-Za-z0-9]{8,64}$/', (string) getenv('TUWA_ACORTADOR_TOKEN')) === 1;
    }

    /** ¿Esta cuenta puede usarlo? (configurado en el servidor y con el extra encendido) */
    public static function activo(?array $empresa): bool
    {
        return self::configurado() && Modulos::activo($empresa, 'acortador');
    }

    /** @return array{dominio:string, auto:bool} */
    public static function ajustes(PDO $db, int $empresaId): array
    {
        $st = $db->prepare('SELECT dominio, auto FROM acortador_ajustes WHERE empresa_id = ?');
        $st->execute([$empresaId]);
        $f = $st->fetch();
        $d = $f ? (string) $f['dominio'] : '';
        return ['dominio' => isset(self::DOMINIOS[$d]) ? $d : ($empresaId === Empresas::TUKAN ? 'ir.tukansoftware.com' : 'ec.qfproducciones.com'),
                'auto' => $f ? (bool) $f['auto'] : false];
    }

    public static function guardarAjustes(PDO $db, int $empresaId, string $dominio, bool $auto): void
    {
        if (!isset(self::DOMINIOS[$dominio])) {
            throw new \RuntimeException('Elige una de las direcciones de la lista.');
        }
        $db->prepare('INSERT INTO acortador_ajustes (empresa_id, dominio, auto) VALUES (?, ?, ?)
                      ON CONFLICT (empresa_id) DO UPDATE SET dominio = EXCLUDED.dominio, auto = EXCLUDED.auto, cambiado = now()')
           ->execute([$empresaId, $dominio, $auto ? 't' : 'f']);
    }

    public static function dominioValido(PDO $db, int $empresaId, ?string $d): string
    {
        $d = strtolower(trim((string) $d));
        return isset(self::DOMINIOS[$d]) ? $d : self::ajustes($db, $empresaId)['dominio'];
    }

    public static function esCorto(string $url): bool
    {
        $h = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $h !== '' && isset(self::DOMINIOS[$h]);
    }

    /** @return array{0:int, 1:?array} código HTTP y respuesta de la API de YOURLS */
    private static function llamar(array $datos): array
    {
        $datos += ['signature' => (string) getenv('TUWA_ACORTADOR_TOKEN'), 'format' => 'json'];
        $ch = curl_init(rtrim((string) getenv('TUWA_ACORTADOR_URL'), '/') . '/yourls-api.php');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($datos), CURLOPT_RETURNTRANSFER => true,
                                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6, CURLOPT_USERAGENT => 'WhatsApp Tukan acortador']);
        $r = curl_exec($ch);
        $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = is_string($r) ? json_decode($r, true) : null;
        return [$c, is_array($j) ? $j : null];
    }

    /** @return array{0:bool, 1:string} */
    public static function probar(): array
    {
        if (!self::configurado()) {
            return [false, 'Falta configurar el acortador en el servidor (deploy/conectar_acortador.sh).'];
        }
        [$c, $j] = self::llamar(['action' => 'db-stats']);
        if ($c === 200 && isset($j['db-stats'])) {
            return [true, 'Conectado. El acortador tiene ' . (int) ($j['db-stats']['total_links'] ?? 0) . ' enlaces.'];
        }
        return [false, $c === 403 ? 'El acortador no acepta el token.' : 'El acortador no contesta (código ' . $c . ').'];
    }

    /**
     * Achica un enlace. $palabra vacía = 7 letras al azar.
     * @return array{ok:bool, corto:string, palabra:string, error:string}
     */
    public static function achicar(PDO $db, int $empresaId, string $url, ?string $dominio = null, string $palabra = '', string $origen = 'manual'): array
    {
        $url = trim($url);
        $dominio = self::dominioValido($db, $empresaId, $dominio);
        $mal = fn (string $e) => ['ok' => false, 'corto' => $url, 'palabra' => '', 'error' => $e];
        if (!preg_match('~^https?://\S+$~i', $url) || strlen($url) > 4000) {
            return $mal('El enlace debe empezar con http:// o https:// y no tener espacios.');
        }
        if (self::esCorto($url)) {
            $p = trim((string) parse_url($url, PHP_URL_PATH), '/');
            return ['ok' => true, 'corto' => 'https://' . $dominio . '/' . $p, 'palabra' => $p, 'error' => ''];
        }
        $palabra = strtolower(trim($palabra));
        if ($palabra !== '' && !preg_match('/^[a-z0-9]{1,100}$/', $palabra)) {
            return $mal('La palabra solo puede tener letras sin tildes y números, sin espacios.');
        }
        if (!self::configurado()) {
            return $mal('El acortador no está configurado.');
        }
        if ($palabra === '') {   // el mismo enlace largo ya achicado por esta cuenta: se usa la misma palabra
            $st = $db->prepare('SELECT palabra FROM acortador_enlaces WHERE empresa_id = ? AND md5(url_larga) = md5(?) AND url_larga = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$empresaId, $url, $url]);
            if (($p = $st->fetchColumn()) !== false) {
                return ['ok' => true, 'corto' => 'https://' . $dominio . '/' . $p, 'palabra' => (string) $p, 'error' => ''];
            }
        }
        $p = '';
        for ($i = 0; $i < ($palabra === '' ? 3 : 1); $i++) {
            $prueba = $palabra;
            if ($prueba === '') {
                for ($j = 0; $j < 7; $j++) {
                    $prueba .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
                }
            }
            [$c, $r] = self::llamar(['action' => 'shorturl', 'url' => $url, 'keyword' => $prueba]);
            if ($r === null || $c === 0 || $c === 403 || $c >= 500) {   // YOURLS contesta 409/400 si el enlace o la palabra ya existen
                return $mal($c === 403 ? 'El acortador no acepta el token.' : 'El acortador no contesta (código ' . $c . ').');
            }
            $code = (string) ($r['code'] ?? '');
            if ((($r['status'] ?? '') === 'success' || $code === 'error:url') && !empty($r['url']['keyword'])) {
                $p = (string) $r['url']['keyword'];
                break;
            }
            if ($code === 'error:keyword') {
                if ($palabra !== '') {
                    return $mal('La palabra «' . $palabra . '» ya está usada. Elige otra.');
                }
                continue;
            }
            return $mal('El acortador dijo: ' . strip_tags((string) ($r['message'] ?? 'error')));
        }
        if ($p === '') {
            return $mal('No se pudo achicar. Intenta de nuevo.');
        }
        $db->prepare('INSERT INTO acortador_enlaces (empresa_id, url_larga, palabra, dominio, origen) VALUES (?, ?, ?, ?, ?)')
           ->execute([$empresaId, $url, $p, $dominio, mb_substr($origen, 0, 20)]);
        return ['ok' => true, 'corto' => 'https://' . $dominio . '/' . $p, 'palabra' => $p, 'error' => ''];
    }

    /** Achica los enlaces largos de un texto (los cortos y la puntuación final se dejan). @return array{0:string, 1:int} */
    public static function texto(PDO $db, int $empresaId, string $texto, ?string $dominio = null, string $origen = 'boton'): array
    {
        $n = 0;
        $hechos = [];
        $nuevo = preg_replace_callback('~https?://[^\s<>"\']+~i', function (array $m) use ($db, $empresaId, $dominio, $origen, &$n, &$hechos): string {
            $u = $m[0];
            $resto = '';
            while ($u !== '' && str_contains('.,;:!?)]}>\'"»*_~', substr($u, -1))) {
                if (substr($u, -1) === ')' && substr_count($u, '(') >= substr_count($u, ')')) {
                    break;
                }
                $resto = substr($u, -1) . $resto;
                $u = substr($u, 0, -1);
            }
            if (strlen($u) < self::LARGO_MINIMO || self::esCorto($u)) {
                return $m[0];
            }
            if (!isset($hechos[$u])) {
                $r = self::achicar($db, $empresaId, $u, $dominio, '', $origen);
                $hechos[$u] = $r['ok'] ? $r['corto'] : $u;
                $n += $r['ok'] ? 1 : 0;
            }
            return $hechos[$u] . $resto;
        }, $texto);
        return [$nuevo ?? $texto, $n];
    }

    /** Lo usa Mensajeria antes de enviar: si la cuenta lo tiene prendido, achica; si algo falla, devuelve el texto tal cual. */
    public static function auto(PDO $db, array $linea, string $texto): string
    {
        try {
            if ($texto === '' || stripos($texto, 'http') === false || !self::configurado()) {
                return $texto;
            }
            $empresaId = (int) ($linea['empresa_id'] ?? 0);
            if ($empresaId <= 0 || !self::activo(Empresas::buscar($db, $empresaId)) || !self::ajustes($db, $empresaId)['auto']) {
                return $texto;
            }
            return self::texto($db, $empresaId, $texto, null, 'auto')[0];
        } catch (\Throwable $e) {
            error_log('tuwhatsapp acortador auto: ' . $e->getMessage());
            return $texto;
        }
    }

    /** @return list<array> últimos enlaces de la cuenta */
    public static function lista(PDO $db, int $empresaId, int $cuantos = 30): array
    {
        $st = $db->prepare('SELECT url_larga, palabra, dominio, origen, creado FROM acortador_enlaces WHERE empresa_id = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $cuantos)));
        $st->execute([$empresaId]);
        return $st->fetchAll();
    }
}
