<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;

/**
 * (29 nov 2026, módulo D) Llamadas a una dirección web del CLIENTE desde el paso «web» de un chatbot (src/PasosAvanzados.php).
 * Es el único lugar del programa que hace una petición a una dirección que escribió un cliente, así que es el único que se
 * protege contra SSRF (que alguien haga que NUESTRO servidor llame a algo interno: la red privada, el propio servidor o los datos
 * de la nube). Reglas, todas obligatorias:
 *  - Solo https, puerto 443, sin usuario ni clave dentro de la dirección.
 *  - El nombre se resuelve ANTES y TODAS las direcciones IP que salgan deben ser públicas (nada de 127.x, 10.x, 172.16-31.x,
 *    192.168.x, 169.254.x —incluida la de metadatos de la nube—, 100.64.x, ::1, fc00::/7, fe80::/10, IPv4 dentro de IPv6…).
 *    La conexión se hace A ESA IP (CURLOPT_RESOLVE), así que el nombre no puede cambiar de dueño entre la revisión y la conexión.
 *  - No se siguen redirecciones (una redirección podría apuntar a algo interno): se toma como error.
 *  - Máximo 8 segundos en total, respuesta de hasta 64 KB (si pasa, se corta y es error).
 *  - La petición NO lleva credenciales del programa: ni cookies, ni la clave de Meta, ni el token de la API, ni proxy. Solo los datos
 *    del contacto, la firma y el tipo de contenido.
 *  - La firma: cabecera X-TuWhatsApp-Signature: sha256=HMAC-SHA256(secreto del chatbot, "<X-TuWhatsApp-Timestamp>.<cuerpo>").
 *
 * Solo para las pruebas: TUWA_WEB_PRUEBA_PERMITIR="127.0.0.1:9410" deja pasar esa pareja exacta (por http) hacia el servidor falso de
 * tests/. Cualquier otra dirección sigue bloqueada. En el servidor de verdad esa variable no existe.
 */
final class LlamadaWeb
{
    public const ESPERA = 8;
    public const MAX_RESPUESTA = 65536;
    public const MAX_REGISTROS = 50;
    public const MAX_VALORES = 5;

    /** Para pruebas del bloqueo de nombres que apuntan a una IP interna: fn(string $host): list<string> de IP. */
    public static ?\Closure $resolver = null;

    /** Segundos máximos de espera: 8 (TUWA_WEB_ESPERA solo puede bajarlo, para las pruebas). */
    public static function espera(): int
    {
        $v = getenv('TUWA_WEB_ESPERA');
        return $v !== false && ctype_digit($v) ? max(1, min(self::ESPERA, (int) $v)) : self::ESPERA;
    }

    // ------------------------------------------------------------------ revisar la dirección

    /**
     * Revisa la dirección y la resuelve. Lanza un error claro (en español sencillo) si no se puede usar.
     * @return array{host:string, puerto:int, ip:string, esquema:string, url:string}
     */
    public static function revisar(string $url): array
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 500 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new \RuntimeException('La dirección web no es válida.');
        }
        $p = parse_url($url);
        if (!is_array($p) || empty($p['host'])) {
            throw new \RuntimeException('La dirección web no es válida.');
        }
        $esquema = strtolower((string) ($p['scheme'] ?? ''));
        $host = strtolower(trim((string) $p['host'], '[]'));
        $puerto = (int) ($p['port'] ?? ($esquema === 'https' ? 443 : 80));
        $permitido = self::permitidoEnPruebas($host, $puerto);
        if (!$permitido) {
            if ($esquema !== 'https') {
                throw new \RuntimeException('La dirección debe empezar con https:// (por seguridad no se aceptan direcciones http).');
            }
            if ($puerto !== 443) {
                throw new \RuntimeException('Por seguridad solo se aceptan direcciones https normales (sin puerto distinto de 443).');
            }
        }
        if (isset($p['user']) || isset($p['pass'])) {
            throw new \RuntimeException('La dirección no puede llevar usuario ni clave. Usa el secreto del chatbot para firmar.');
        }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            // solo nombres normales (con punto y terminación de letras): así no pasan formas raras como 2130706433 o 0x7f.1
            if (!preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) && !$permitido && $host !== 'localhost') {
                throw new \RuntimeException('El nombre de la dirección web no es válido.');
            }
            $ips = self::resolver($host);
        }
        if (!$ips) {
            throw new \RuntimeException('No se encontró esa dirección web (el nombre no existe).');
        }
        if (!$permitido) {
            foreach ($ips as $ip) {
                if (!self::esPublica($ip)) {
                    throw new \RuntimeException('Esa dirección web apunta a una red interna y no se puede usar.');
                }
            }
        }
        return ['host' => $host, 'puerto' => $puerto, 'ip' => $ips[0], 'esquema' => $esquema, 'url' => $url];
    }

    private static function permitidoEnPruebas(string $host, int $puerto): bool
    {
        $v = trim((string) getenv('TUWA_WEB_PRUEBA_PERMITIR'));
        return $v !== '' && $v === $host . ':' . $puerto;
    }

    /** @return list<string> */
    private static function resolver(string $host): array
    {
        if (self::$resolver !== null) {
            return array_values((self::$resolver)($host));
        }
        $ips = [];
        foreach ((array) @gethostbynamel($host) as $ip) {
            $ips[] = (string) $ip;
        }
        foreach ((array) @dns_get_record($host, DNS_AAAA) as $r) {
            if (!empty($r['ipv6'])) {
                $ips[] = (string) $r['ipv6'];
            }
        }
        return array_values(array_unique($ips));
    }

    /** ¿Es una IP pública de internet (ni privada, ni de la propia máquina, ni de la nube interna)? */
    public static function esPublica(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (str_contains($ip, ':')) {   // IPv6
            $bin = @inet_pton($ip);
            if ($bin === false || strlen($bin) !== 16) {
                return false;
            }
            $v4 = null;
            if (str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {   // ::ffff:a.b.c.d
                $v4 = inet_ntop(substr($bin, 12));
            } elseif (str_starts_with($bin, "\0\x64\xff\x9b" . str_repeat("\0", 8))) {   // 64:ff9b::/96 (NAT64)
                $v4 = inet_ntop(substr($bin, 12));
            } elseif (str_starts_with($bin, str_repeat("\0", 12)) && $bin !== str_repeat("\0", 16) && $bin !== str_repeat("\0", 15) . "\1") {   // ::a.b.c.d
                $v4 = inet_ntop(substr($bin, 12));
            } elseif (str_starts_with($bin, "\x20\x02")) {   // 6to4: lleva una IPv4 adentro
                $v4 = inet_ntop(substr($bin, 2, 4));
            }
            if ($v4 !== null) {
                return self::esPublica((string) $v4);
            }
            $b0 = ord($bin[0]);
            $b1 = ord($bin[1]);
            if ($bin === str_repeat("\0", 16) || $bin === str_repeat("\0", 15) . "\1") {
                return false;   // :: y ::1
            }
            if (($b0 & 0xfe) === 0xfc || ($b0 === 0xfe && ($b1 & 0xc0) === 0x80) || ($b0 === 0xfe && ($b1 & 0xc0) === 0xc0) || $b0 === 0xff) {
                return false;   // fc00::/7 (privadas y la de metadatos fd00:ec2::254), fe80::/10, fec0::/10, multicast
            }
            if ($b0 === 0x20 && $b1 === 0x01 && ord($bin[2]) === 0x0d && ord($bin[3]) === 0xb8) {
                return false;   // 2001:db8::/32 (documentación)
            }
            return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;   // 10/8, 172.16/12, 192.168/16, 127/8, 0/8, 169.254/16, 240/4
        }
        $n = ip2long($ip);
        if ($n === false) {
            return false;
        }
        foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['192.0.2.0', 24], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['255.255.255.255', 32]] as [$red, $bits]) {
            $mascara = $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
            if (($n & $mascara) === (ip2long($red) & $mascara)) {
                return false;
            }
        }
        return true;
    }

    // ------------------------------------------------------------------ hacer la llamada

    /** Firma de la petición: HMAC-SHA256 de "<timestamp>.<cuerpo>" con el secreto del chatbot. */
    public static function firmar(string $secreto, string $timestamp, string $cuerpo): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $cuerpo, $secreto);
    }

    /**
     * POST JSON firmado a la dirección del cliente.
     * @return array{ok:bool, http:int, json:?array, error:string, ms:int}
     */
    public static function enviar(string $url, string $secreto, array $datos, ?int $espera = null): array
    {
        $espera = max(1, min(self::ESPERA, $espera ?? self::espera()));
        $t0 = microtime(true);
        $fin = fn (bool $ok, int $http, ?array $json, string $error) => ['ok' => $ok, 'http' => $http, 'json' => $json, 'error' => $error, 'ms' => (int) round((microtime(true) - $t0) * 1000)];
        try {
            $d = self::revisar($url);
        } catch (\RuntimeException $e) {
            return $fin(false, 0, null, $e->getMessage());
        }
        $cuerpo = (string) json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $ts = (string) time();
        $recibido = '';
        $pasoDeTamano = false;
        $ch = curl_init($d['url']);
        $opciones = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $cuerpo,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'Accept: application/json', 'User-Agent: TukanWhatsApp-Web/1.0',
                                   'X-TuWhatsApp-Timestamp: ' . $ts, 'X-TuWhatsApp-Signature: ' . self::firmar($secreto, $ts, $cuerpo)],
            CURLOPT_CONNECTTIMEOUT => min(4, $espera),
            CURLOPT_TIMEOUT => $espera,
            CURLOPT_FOLLOWLOCATION => false,      // una redirección podría llevar a algo interno: se toma como error
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROXY => '',                  // nunca por un proxy del servidor
            CURLOPT_COOKIEFILE => '',             // sin cookies guardadas
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_RESOLVE => [$d['host'] . ':' . $d['puerto'] . ':' . $d['ip']],   // se conecta a la IP que ya se revisó
            CURLOPT_WRITEFUNCTION => function ($ch, string $trozo) use (&$recibido, &$pasoDeTamano): int {
                $recibido .= $trozo;
                if (strlen($recibido) > self::MAX_RESPUESTA) {
                    $pasoDeTamano = true;
                    return 0;   // corta la descarga
                }
                return strlen($trozo);
            },
        ];
        if ($d['esquema'] === 'https') {
            $opciones[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            $opciones[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
            $opciones[CURLOPT_SSL_VERIFYPEER] = true;
            $opciones[CURLOPT_SSL_VERIFYHOST] = 2;
        } else {   // solo se llega aquí en las pruebas (TUWA_WEB_PRUEBA_PERMITIR)
            $opciones[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP;
            $opciones[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP;
        }
        curl_setopt_array($ch, $opciones);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($pasoDeTamano) {
            return $fin(false, $http, null, 'La respuesta es muy grande (máximo ' . (self::MAX_RESPUESTA / 1024) . ' KB).');
        }
        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            return $fin(false, 0, null, 'Tu servidor tardó más de ' . $espera . ' segundos en contestar.');
        }
        if ($errno !== 0) {
            return $fin(false, $http, null, 'No se pudo conectar con tu servidor.');
        }
        if ($http >= 300 && $http < 400) {
            return $fin(false, $http, null, 'Tu servidor contestó con una redirección (HTTP ' . $http . '): por seguridad no se siguen. Usa la dirección final.');
        }
        if ($http < 200 || $http >= 300) {
            return $fin(false, $http, null, 'Tu servidor contestó con error (HTTP ' . $http . ').');
        }
        $json = json_decode($recibido, true);
        if (!is_array($json)) {
            return $fin(false, $http, null, 'Tu servidor no contestó con JSON.');
        }
        return $fin(true, $http, $json, '');
    }

    // ------------------------------------------------------------------ leer la respuesta

    /**
     * Valor de una ruta como "datos.nombre" o "items.0.precio" dentro del JSON. Solo valores sencillos (texto, número, sí/no).
     * Lo que viene del servidor del cliente es DATO: se limpia (sin saltos ni caracteres raros) y se corta a 300 letras.
     */
    public static function extraer(array $json, string $ruta): ?string
    {
        $v = $json;
        foreach (explode('.', trim($ruta)) as $k) {
            if ($k === '' || !is_array($v) || !array_key_exists($k, $v)) {
                return null;
            }
            $v = $v[$k];
        }
        if (is_bool($v)) {
            return $v ? 'sí' : 'no';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        if (!is_string($v)) {
            return null;
        }
        $v = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $v) ?? '');
        return mb_substr($v, 0, 300);
    }

    // ------------------------------------------------------------------ registro de llamadas (para depurar)

    public static function anotar(PDO $db, int $flujoId, string $paso, string $url, bool $ok, int $http, int $ms, string $detalle): void
    {
        $limpia = (string) preg_replace('/[?#].*$/', '', $url);   // lo de después del ? puede traer claves
        $db->prepare('INSERT INTO flujo_web_log (flujo_id, paso, url, ok, http, ms, detalle) VALUES (?, ?, ?, ?, ?, ?, ?)')
           ->execute([$flujoId, mb_substr($paso, 0, 10), mb_substr($limpia, 0, 300), $ok ? 't' : 'f', $http, $ms, mb_substr($detalle, 0, 300)]);
        $db->prepare('DELETE FROM flujo_web_log WHERE flujo_id = ? AND id NOT IN (SELECT id FROM flujo_web_log WHERE flujo_id = ? ORDER BY id DESC LIMIT ' . self::MAX_REGISTROS . ')')
           ->execute([$flujoId, $flujoId]);
    }

    /** @return list<array> las últimas llamadas, la más nueva primero */
    public static function registro(PDO $db, int $flujoId, int $cuantas = self::MAX_REGISTROS): array
    {
        $st = $db->prepare('SELECT * FROM flujo_web_log WHERE flujo_id = ? ORDER BY id DESC LIMIT ' . max(1, min(self::MAX_REGISTROS, $cuantas)));
        $st->execute([$flujoId]);
        return $st->fetchAll();
    }
}
