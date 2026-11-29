<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;
use RuntimeException;

/**
 * Módulo E (29 nov 2026) «Avisos a otros sistemas» (webhooks salientes), clave de módulo webhooks_salientes (incluido en todo plan).
 *
 * Los puntos del programa llaman UNA vez a Eventos::emitir(): eso solo guarda el aviso en la cola (nunca habla con internet),
 * así el webhook de Meta no se frena. Quien entrega es bin/entregar_eventos.php (cron cada minuto): POST JSON con
 * X-Tukan-Event, X-Tukan-Delivery y X-Tukan-Signature (t=marca,v1=HMAC-SHA256 de "marca.cuerpo"), 8 segundos máximo, reintentos
 * a 1, 5, 30 y 120 minutos (5 intentos en total) y pausa del destino tras 20 fallos seguidos.
 *
 * Seguridad (SSRF): solo https, se resuelve el DNS y se bloquea toda IP privada, de loopback, link-local, metadata o reservada,
 * en CADA intento; se conecta a la IP revisada (CURLOPT_RESOLVE), sin seguir redirecciones. El secreto va cifrado (Cifrado).
 * Cada destino solo recibe eventos de SU empresa. El cuerpo nunca lleva secretos ni tokens de Meta.
 * Solo para pruebas: TUWA_EVENTOS_PERMITIR_LOCAL=1 deja usar http://127.0.0.1 (NUNCA se pone en producción).
 */
final class Eventos
{
    public const EVENTOS = [
        'mensaje_recibido'     => 'Llega un mensaje de un cliente',
        'mensaje_enviado'      => 'Se envía un mensaje',
        'estado_mensaje'       => 'Un mensaje se entrega, se lee o falla',
        'contacto_nuevo'       => 'Escribe un contacto nuevo',
        'llamada'              => 'Llega una llamada',
        'pedido_pagado'        => 'Un pedido se paga',
        'formulario_respondido' => 'Un cliente responde un formulario',
    ];
    public const ESPERAS_MIN = [1, 5, 30, 120];   // después del intento 1, 2, 3 y 4
    public const MAX_INTENTOS = 5;
    public const FALLOS_PARA_PAUSAR = 20;
    public const MAX_DESTINOS = 10;
    public const MAX_CUERPO = 65536;
    public const MAX_PENDIENTES_POR_DESTINO = 5000;

    private static function local(): bool
    {
        return getenv('TUWA_EVENTOS_PERMITIR_LOCAL') === '1';
    }

    // ---------------------------------------------------------------- destinos

    /** @return list<array> destinos de la empresa (sin el secreto) */
    public static function destinos(PDO $db, int $empresaId): array
    {
        $st = $db->prepare('SELECT id, nombre, url, eventos, activo, fallos_seguidos, pausado_motivo, creado FROM eventos_destinos WHERE empresa_id = ? ORDER BY id');
        $st->execute([$empresaId]);
        return $st->fetchAll();
    }

    public static function destino(PDO $db, int $empresaId, int $id): ?array
    {
        $st = $db->prepare('SELECT * FROM eventos_destinos WHERE id = ? AND empresa_id = ?');
        $st->execute([$id, $empresaId]);
        return $st->fetch() ?: null;
    }

    /** @param list<string> $eventos @return array{id:int, secreto:string} el secreto se muestra una sola vez */
    public static function crear(PDO $db, int $empresaId, string $nombre, string $url, array $eventos): array
    {
        $nombre = trim(mb_substr($nombre, 0, 80));
        if ($nombre === '') {
            throw new RuntimeException('Ponle un nombre al destino.');
        }
        $url = trim($url);
        self::revisarUrl($url);
        $eventos = self::limpiarEventos($eventos);
        if (!$eventos) {
            throw new RuntimeException('Elige al menos un aviso.');
        }
        $st = $db->prepare('SELECT count(*) FROM eventos_destinos WHERE empresa_id = ?');
        $st->execute([$empresaId]);
        if ((int) $st->fetchColumn() >= self::MAX_DESTINOS) {
            throw new RuntimeException('Ya tienes ' . self::MAX_DESTINOS . ' destinos. Borra alguno para crear otro.');
        }
        $secreto = 'whsec_' . bin2hex(random_bytes(24));
        $st = $db->prepare('INSERT INTO eventos_destinos (empresa_id, nombre, url, secreto_cifrado, eventos) VALUES (?, ?, ?, ?, ?) RETURNING id');
        $st->execute([$empresaId, $nombre, $url, Cifrado::cifrar($secreto), implode(',', $eventos)]);
        return ['id' => (int) $st->fetchColumn(), 'secreto' => $secreto];
    }

    /** @param list<string> $eventos */
    public static function editar(PDO $db, int $empresaId, int $id, string $nombre, string $url, array $eventos): void
    {
        self::revisarUrl(trim($url));
        $eventos = self::limpiarEventos($eventos);
        if (!$eventos || trim($nombre) === '') {
            throw new RuntimeException('Pon un nombre y elige al menos un aviso.');
        }
        $db->prepare('UPDATE eventos_destinos SET nombre = ?, url = ?, eventos = ? WHERE id = ? AND empresa_id = ?')
           ->execute([mb_substr(trim($nombre), 0, 80), trim($url), implode(',', $eventos), $id, $empresaId]);
    }

    public static function activar(PDO $db, int $empresaId, int $id, bool $activo): void
    {
        $db->prepare("UPDATE eventos_destinos SET activo = ?, fallos_seguidos = CASE WHEN ? THEN 0 ELSE fallos_seguidos END,
                          pausado_motivo = CASE WHEN ? THEN '' ELSE pausado_motivo END WHERE id = ? AND empresa_id = ?")
           ->execute([$activo ? 't' : 'f', $activo ? 't' : 'f', $activo ? 't' : 'f', $id, $empresaId]);
        if (!$activo) {
            $db->prepare("UPDATE eventos_entregas SET estado = 'cancelado', actualizado = now() WHERE destino_id = ? AND empresa_id = ? AND estado = 'pendiente'")->execute([$id, $empresaId]);
        }
    }

    public static function borrar(PDO $db, int $empresaId, int $id): void
    {
        $db->prepare('DELETE FROM eventos_destinos WHERE id = ? AND empresa_id = ?')->execute([$id, $empresaId]);
    }

    /** Secreto nuevo: se muestra una sola vez. */
    public static function secretoNuevo(PDO $db, int $empresaId, int $id): string
    {
        if (!self::destino($db, $empresaId, $id)) {
            throw new RuntimeException('Ese destino no existe.');
        }
        $secreto = 'whsec_' . bin2hex(random_bytes(24));
        $db->prepare('UPDATE eventos_destinos SET secreto_cifrado = ? WHERE id = ? AND empresa_id = ?')->execute([Cifrado::cifrar($secreto), $id, $empresaId]);
        return $secreto;
    }

    /** @return list<string> */
    public static function limpiarEventos(array $e): array
    {
        return array_values(array_intersect(array_keys(self::EVENTOS), array_map('strval', $e)));
    }

    // ---------------------------------------------------------------- emitir (lo llaman los enganches)

    /**
     * Guarda el aviso en la cola para cada destino activo de la empresa que lo pidió. NUNCA lanza error ni habla con internet.
     * @param array $linea el número de WhatsApp (de ahí sale la empresa)
     * @param array $datos solo datos del negocio (contacto, mensaje, pedido...): sin tokens ni secretos
     */
    public static function emitir(PDO $db, array $linea, string $evento, array $datos): void
    {
        try {
            if (!isset(self::EVENTOS[$evento]) || empty($linea['empresa_id'])) {
                return;
            }
            $empresaId = (int) $linea['empresa_id'];
            $st = $db->prepare("SELECT id FROM eventos_destinos WHERE empresa_id = ? AND activo AND (',' || eventos || ',') LIKE ?");
            $st->execute([$empresaId, '%,' . $evento . ',%']);
            $ids = $st->fetchAll(PDO::FETCH_COLUMN);
            if (!$ids) {
                return;
            }
            if (!Modulos::activo(Empresas::buscar($db, $empresaId), 'webhooks_salientes')) {
                return;
            }
            $cuerpo = self::cuerpo($linea, $evento, self::enriquecer($db, $linea, $datos));
            foreach ($ids as $destinoId) {
                self::encolar($db, (int) $destinoId, $empresaId, $evento, $cuerpo);
            }
        } catch (\Throwable $e) {
            error_log('tuwhatsapp eventos: ' . $e->getMessage());
        }
    }

    /**
     * Los enganches solo pasan ids (mensaje_id, pedido_id, llamada_id, contacto_id, estado, error); aquí se arman los datos,
     * y siempre dentro del número (linea_id) del enganche: nunca se mezcla información de otra empresa.
     */
    private static function enriquecer(PDO $db, array $linea, array $datos): array
    {
        $lid = (int) $linea['id'];
        $r = [];
        if (isset($datos['mensaje_id'])) {
            $st = $db->prepare('SELECT id, contacto_id, wamid, direccion, origen, tipo, texto, estado, creado FROM mensajes WHERE id = ? AND linea_id = ?');
            $st->execute([(int) $datos['mensaje_id'], $lid]);
            if ($m = $st->fetch()) {
                $datos['contacto_id'] = $datos['contacto_id'] ?? $m['contacto_id'];
                $r['mensaje'] = ['id' => (int) $m['id'], 'wamid' => $m['wamid'], 'direccion' => $m['direccion'], 'origen' => $m['origen'], 'tipo' => $m['tipo'],
                                 'texto' => mb_substr((string) $m['texto'], 0, 4096), 'estado' => $m['estado'], 'creado' => $m['creado']];
                if (isset($datos['estado'])) {
                    $r['mensaje']['estado'] = (string) $datos['estado'];
                    if (!empty($datos['error'])) {
                        $r['mensaje']['error'] = mb_substr((string) $datos['error'], 0, 300);
                    }
                }
            }
        }
        if (isset($datos['pedido_id'])) {
            $st = $db->prepare('SELECT id, numero, estado, subtotal, iva, total, metodo, origen, cliente_nombre, creado, pagado_en, contacto_id FROM pedidos WHERE id = ? AND linea_id = ?');
            $st->execute([(int) $datos['pedido_id'], $lid]);
            if ($p = $st->fetch()) {
                $datos['contacto_id'] = $datos['contacto_id'] ?? $p['contacto_id'];
                unset($p['contacto_id']);
                $r['pedido'] = $p;
                $it = $db->prepare('SELECT nombre, cantidad, precio FROM pedido_items WHERE pedido_id = ? ORDER BY id LIMIT 100');
                try {
                    $it->execute([(int) $datos['pedido_id']]);
                    $r['pedido']['items'] = $it->fetchAll();
                } catch (\Throwable $e) {
                    $r['pedido']['items'] = [];
                }
            }
        }
        if (isset($datos['llamada_id'])) {
            $st = $db->prepare('SELECT id, call_id, direccion, estado, creado, contacto_id FROM llamadas WHERE id = ? AND linea_id = ?');
            $st->execute([(int) $datos['llamada_id'], $lid]);
            if ($l = $st->fetch()) {
                $datos['contacto_id'] = $datos['contacto_id'] ?? $l['contacto_id'];
                unset($l['contacto_id']);
                $r['llamada'] = $l;
            }
        }
        if (!empty($datos['contacto_id'])) {
            $st = $db->prepare('SELECT * FROM contactos WHERE id = ? AND linea_id = ?');
            $st->execute([(int) $datos['contacto_id'], $lid]);
            if ($c = $st->fetch()) {
                $r['contacto'] = ['id' => (int) $c['id'], 'telefono' => $c['telefono'], 'nombre' => Contactos::nombre($c), 'tipo' => $c['tipo'],
                                  'etiquetas' => (string) ($c['etiquetas'] ?? ''), 'etapa' => $c['etapa'] ?? null, 'idioma' => IdiomaCliente::de($c)];
            }
        }
        foreach ($datos as $k => $v) {   // lo demás que pase el enganche (formulario, campos...) también se limpia
            if (!in_array($k, ['mensaje_id', 'pedido_id', 'llamada_id', 'contacto_id', 'estado', 'error'], true)) {
                $r[$k] = $v;
            }
        }
        return $r;
    }

    private static function cuerpo(array $linea, string $evento, array $datos): array
    {
        return [
            'evento' => $evento,
            'creado' => date('c'),
            'numero' => ['id' => (int) ($linea['id'] ?? 0), 'telefono' => (string) ($linea['telefono'] ?? ''), 'nombre' => (string) ($linea['nombre'] ?? '')],
            'datos'  => self::limpiarDatos($datos),
        ];
    }

    /** Quita cualquier campo que parezca secreto y recorta textos largos. */
    public static function limpiarDatos(mixed $d, int $nivel = 0): mixed
    {
        if (is_array($d)) {
            if ($nivel > 5) {
                return null;
            }
            $r = [];
            foreach ($d as $k => $v) {
                if (is_string($k) && preg_match('/token|secret|clave|password|pass|cifrad|authorization/i', $k)) {
                    continue;
                }
                $r[$k] = self::limpiarDatos($v, $nivel + 1);
            }
            return $r;
        }
        return is_string($d) ? mb_substr($d, 0, 4096) : $d;
    }

    private static function encolar(PDO $db, int $destinoId, int $empresaId, string $evento, array $cuerpo): int
    {
        $st = $db->prepare("SELECT count(*) FROM eventos_entregas WHERE destino_id = ? AND estado = 'pendiente'");
        $st->execute([$destinoId]);
        if ((int) $st->fetchColumn() >= self::MAX_PENDIENTES_POR_DESTINO) {
            return 0;   // destino caído con la cola llena: no se llena la base
        }
        $uuid = self::uuid();
        $cuerpo['id'] = $uuid;
        $json = (string) json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($json) > self::MAX_CUERPO) {
            $cuerpo['datos'] = ['recortado' => true];
            $json = (string) json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $st = $db->prepare('INSERT INTO eventos_entregas (destino_id, empresa_id, evento, uuid, cuerpo) VALUES (?, ?, ?, ?, ?) RETURNING id');
        $st->execute([$destinoId, $empresaId, $evento, $uuid, $json]);
        return (int) $st->fetchColumn();
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    // ---------------------------------------------------------------- prueba y reenvío (desde el panel)

    /** Encola un evento de prueba y lo entrega ya. @return array{ok:bool, http:?int, error:string} */
    public static function prueba(PDO $db, int $empresaId, int $destinoId): array
    {
        $d = self::destino($db, $empresaId, $destinoId);
        if (!$d) {
            throw new RuntimeException('Ese destino no existe.');
        }
        $id = self::encolar($db, $destinoId, $empresaId, 'prueba', [
            'evento' => 'prueba', 'creado' => date('c'), 'numero' => null,
            'datos' => ['mensaje' => 'Aviso de prueba de WhatsApp Tukán. Si lo ves, tu conexión funciona.'],
        ]);
        if ($id === 0) {
            return ['ok' => false, 'http' => null, 'error' => 'Hay demasiados avisos pendientes.'];
        }
        self::entregar($db, $id, true);
        $st = $db->prepare('SELECT estado, http, error FROM eventos_entregas WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch();
        return ['ok' => $r['estado'] === 'ok', 'http' => $r['http'] === null ? null : (int) $r['http'], 'error' => (string) $r['error']];
    }

    /** Vuelve a mandar una entrega (nueva vuelta de 5 intentos). */
    public static function reenviar(PDO $db, int $empresaId, int $entregaId): bool
    {
        $st = $db->prepare("UPDATE eventos_entregas SET estado = 'pendiente', intentos = 0, proximo = now(), error = '', actualizado = now()
                            WHERE id = ? AND empresa_id = ? AND destino_id IN (SELECT id FROM eventos_destinos WHERE empresa_id = ?)");
        $st->execute([$entregaId, $empresaId, $empresaId]);
        return $st->rowCount() > 0;
    }

    /** Últimas entregas del destino. */
    public static function entregas(PDO $db, int $empresaId, int $destinoId, int $limite = 15): array
    {
        $st = $db->prepare('SELECT id, evento, uuid, estado, intentos, http, ms, error, creado, actualizado FROM eventos_entregas
                            WHERE destino_id = ? AND empresa_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limite)));
        $st->execute([$destinoId, $empresaId]);
        return $st->fetchAll();
    }

    // ---------------------------------------------------------------- SSRF

    /**
     * Revisa la dirección: solo https, sin usuario, y TODAS las IP a las que apunta deben ser públicas.
     * @return array{host:string, ip:string, puerto:int, https:bool}
     * @throws RuntimeException
     */
    public static function revisarUrl(string $url): array
    {
        $p = parse_url($url);
        $esquema = strtolower((string) ($p['scheme'] ?? ''));
        $local = self::local();
        if (!$p || strlen($url) > 500 || empty($p['host']) || isset($p['user']) || isset($p['pass'])
            || !($esquema === 'https' || ($local && $esquema === 'http'))) {
            throw new RuntimeException('La dirección debe empezar con https:// (por ejemplo https://hook.make.com/abc123).');
        }
        $host = trim((string) $p['host'], '[]');
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $host)) {
                throw new RuntimeException('La dirección no es válida.');
            }
            foreach ((array) @dns_get_record($host, DNS_A) as $r) {
                $ips[] = (string) ($r['ip'] ?? '');
            }
            foreach ((array) @dns_get_record($host, DNS_AAAA) as $r) {
                $ips[] = (string) ($r['ipv6'] ?? '');
            }
            if (!$ips) {   // respaldo (por ejemplo /etc/hosts)
                $ips = array_filter((array) gethostbynamel($host));
            }
            $ips = array_values(array_filter($ips));
            if (!$ips) {
                throw new RuntimeException('No se encontró el servidor "' . $host . '". Revisa la dirección.');
            }
        }
        foreach ($ips as $ip) {
            if (!self::ipPublica($ip) && !(self::local() && ($ip === '127.0.0.1' || $ip === '::1'))) {
                throw new RuntimeException('Esa dirección es de una red interna: no se permite.');
            }
        }
        // se prefiere IPv4
        usort($ips, fn ($a, $b) => (int) str_contains($a, ':') <=> (int) str_contains($b, ':'));
        return ['host' => $host, 'ip' => $ips[0], 'puerto' => (int) ($p['port'] ?? ($esquema === 'http' ? 80 : 443)), 'https' => $esquema === 'https'];
    }

    /** ¿Es una IP de internet (ni privada, ni loopback, ni link-local, ni metadata, ni reservada)? */
    public static function ipPublica(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if (stripos($ip, '::ffff:') === 0 || preg_match('/^(0:){5}ffff:/i', $ip)) {   // IPv4 escondida dentro de IPv6
            $v4 = substr($ip, (int) strrpos($ip, ':') + 1);
            return filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? self::ipPublica($v4) : false;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;   // 10/8, 172.16/12, 192.168/16, 127/8, 169.254/16, 0/8, 240/4, ::1, fc00::/7, fe80::/10...
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $n = ip2long($ip);
            foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '192.0.2.0/24', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '169.254.0.0/16'] as $red) {
                [$base, $bits] = explode('/', $red);
                $mask = -1 << (32 - (int) $bits);
                if (($n & $mask) === (ip2long($base) & $mask)) {
                    return false;
                }
            }
        } else {
            $b = inet_pton($ip);
            if ($b === false || ord($b[0]) === 0xff || (ord($b[0]) === 0x20 && ord($b[1]) === 0x01 && ord($b[2]) === 0x0d && ord($b[3]) === 0xb8)
                || substr($b, 0, 12) === str_repeat("\0", 12) || (ord($b[0]) === 0xfe && (ord($b[1]) & 0xc0) === 0x80)
                || (ord($b[0]) === 0x20 && ord($b[1]) === 0x02) || (ord($b[0]) === 0x00 && ord($b[1]) === 0x64)) {   // multicast, doc, ::x.x.x.x, link-local, 6to4, 64:ff9b
                return false;
            }
        }
        return true;
    }

    // ---------------------------------------------------------------- firma

    public static function firmar(string $cuerpo, string $secreto, ?int $t = null): string
    {
        $t ??= time();
        return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $cuerpo, $secreto);
    }

    // ---------------------------------------------------------------- trabajador

    /**
     * Entrega las que ya tocan. Lo corre bin/entregar_eventos.php (cron cada minuto). Un candado evita dos trabajadores a la vez.
     * @return array{ok:int, fallidos:int, reintentos:int}
     */
    public static function procesar(PDO $db, int $limite = 100): array
    {
        $r = ['ok' => 0, 'fallidos' => 0, 'reintentos' => 0];
        $st = $db->query('SELECT pg_try_advisory_lock(780412)');
        if (!$st->fetchColumn()) {
            return $r;
        }
        try {
            $st = $db->prepare("SELECT id FROM eventos_entregas WHERE estado = 'pendiente' AND proximo <= now() ORDER BY proximo, id LIMIT " . max(1, $limite));
            $st->execute();
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $est = self::entregar($db, (int) $id);
                $r[$est === 'ok' ? 'ok' : ($est === 'pendiente' ? 'reintentos' : 'fallidos')]++;
            }
        } finally {
            $db->query('SELECT pg_advisory_unlock(780412)');
        }
        return $r;
    }

    /** Un intento de entrega. Devuelve el estado en que quedó. */
    public static function entregar(PDO $db, int $entregaId, bool $soloUno = false): string
    {
        $st = $db->prepare("SELECT e.*, d.url, d.secreto_cifrado, d.activo, d.empresa_id AS d_empresa FROM eventos_entregas e JOIN eventos_destinos d ON d.id = e.destino_id WHERE e.id = ?");
        $st->execute([$entregaId]);
        $e = $st->fetch();
        if (!$e || $e['estado'] !== 'pendiente') {
            return (string) ($e['estado'] ?? 'cancelado');
        }
        if ((int) $e['d_empresa'] !== (int) $e['empresa_id'] || (!$e['activo'] && !$soloUno)) {   // aislamiento y destino pausado
            $db->prepare("UPDATE eventos_entregas SET estado = 'cancelado', actualizado = now() WHERE id = ?")->execute([$entregaId]);
            return 'cancelado';
        }
        $inicio = microtime(true);
        $http = null;
        $error = '';
        try {
            $d = self::revisarUrl((string) $e['url']);   // otra vez en cada intento (el DNS pudo cambiar)
            $secreto = Cifrado::descifrar((string) $e['secreto_cifrado']);
            if ($secreto === '') {
                throw new RuntimeException('No se pudo leer la clave secreta del destino.');
            }
            $cuerpo = (string) $e['cuerpo'];
            $ch = curl_init((string) $e['url']);
            $recibido = 0;
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => false,
                CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0, CURLOPT_PROXY => '', CURLOPT_NETRC => CURL_NETRC_IGNORED,
                CURLOPT_PROTOCOLS => self::local() ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS,
                CURLOPT_RESOLVE => [$d['host'] . ':' . $d['puerto'] . ':' . $d['ip']],
                CURLOPT_WRITEFUNCTION => function ($c, $datos) use (&$recibido) {   // la respuesta no importa: se corta a los 4 KB
                    $recibido += strlen($datos);
                    return $recibido > 4096 ? 0 : strlen($datos);
                },
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: WhatsAppTukan-Webhooks/1',
                    'X-Tukan-Event: ' . $e['evento'], 'X-Tukan-Delivery: ' . $e['uuid'], 'X-Tukan-Signature: ' . self::firmar($cuerpo, $secreto)],
            ]);
            curl_exec($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $falla = curl_error($ch);
            curl_close($ch);
            if ($http === 0) {
                $http = null;
                $error = 'No respondió' . ($falla !== '' ? ': ' . mb_substr($falla, 0, 150) : '');
            } elseif ($http < 200 || $http >= 300) {
                $error = $http >= 300 && $http < 400 ? 'Respondió con una redirección (' . $http . '): no se siguen' : 'Respondió con error ' . $http;
            }
        } catch (\Throwable $ex) {
            $error = mb_substr($ex->getMessage(), 0, 200);
        }
        $ms = (int) round((microtime(true) - $inicio) * 1000);
        $intentos = (int) $e['intentos'] + 1;
        if ($error === '') {
            $db->prepare("UPDATE eventos_entregas SET estado = 'ok', intentos = ?, http = ?, ms = ?, error = '', actualizado = now() WHERE id = ?")->execute([$intentos, $http, $ms, $entregaId]);
            $db->prepare('UPDATE eventos_destinos SET fallos_seguidos = 0 WHERE id = ?')->execute([$e['destino_id']]);
            return 'ok';
        }
        $agotado = $intentos >= self::MAX_INTENTOS;
        $espera = self::ESPERAS_MIN[min($intentos, count(self::ESPERAS_MIN)) - 1];
        $db->prepare("UPDATE eventos_entregas SET estado = ?, intentos = ?, http = ?, ms = ?, error = ?, proximo = now() + (? || ' minutes')::interval, actualizado = now() WHERE id = ?")
           ->execute([$agotado || $soloUno ? 'fallido' : 'pendiente', $intentos, $http, $ms, $error, (string) $espera, $entregaId]);
        self::contarFallo($db, (int) $e['destino_id'], (int) $e['empresa_id'], $error);
        return $agotado || $soloUno ? 'fallido' : 'pendiente';
    }

    /** Suma un fallo; a los 20 seguidos pausa el destino y avisa a los administradores por Telegram y por la app. */
    private static function contarFallo(PDO $db, int $destinoId, int $empresaId, string $error): void
    {
        $st = $db->prepare('UPDATE eventos_destinos SET fallos_seguidos = fallos_seguidos + 1 WHERE id = ? RETURNING fallos_seguidos, nombre, activo');
        $st->execute([$destinoId]);
        $d = $st->fetch();
        if (!$d || !$d['activo'] || (int) $d['fallos_seguidos'] < self::FALLOS_PARA_PAUSAR) {
            return;
        }
        $motivo = 'Pausado solo tras ' . self::FALLOS_PARA_PAUSAR . ' fallos seguidos. Último: ' . $error;
        $db->prepare("UPDATE eventos_destinos SET activo = false, pausado_motivo = ? WHERE id = ? AND activo")->execute([mb_substr($motivo, 0, 300), $destinoId]);
        $db->prepare("UPDATE eventos_entregas SET estado = 'cancelado', actualizado = now() WHERE destino_id = ? AND estado = 'pendiente'")->execute([$destinoId]);
        try {
            $texto = '⚠️ Tu conexión saliente "' . $d['nombre'] . '" falló ' . self::FALLOS_PARA_PAUSAR . ' veces seguidas y la pausamos. Arréglala y vuelve a activarla en Más → Conexiones salientes.';
            $st = $db->prepare("SELECT id FROM usuarios WHERE empresa_id = ? AND rol = 'admin'");
            $st->execute([$empresaId]);
            $admins = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            foreach ($admins as $uid) {
                try {
                    Telegram::avisoTexto($db, $uid, $texto);
                } catch (\Throwable $e) {
                    error_log('tuwhatsapp eventos telegram: ' . $e->getMessage());
                }
            }
            Push::enviar($db, $admins, ['titulo' => 'Conexión saliente pausada', 'texto' => 'La conexión "' . $d['nombre'] . '" falló 20 veces seguidas.', 'url' => '/?r=conexiones', 'tag' => 'tuwa-evento-' . $destinoId]);
        } catch (\Throwable $e) {
            error_log('tuwhatsapp eventos aviso: ' . $e->getMessage());
        }
    }

    /** Borra entregas de más de 30 días. */
    public static function limpiar(PDO $db): int
    {
        return $db->exec("DELETE FROM eventos_entregas WHERE creado < now() - interval '30 days' AND estado <> 'pendiente'");
    }
}
