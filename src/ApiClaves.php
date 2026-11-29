<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Módulo B «API v2 + MCP»: claves de API POR EMPRESA.
 *  - La clave se ve UNA sola vez al crearla (twk_ + 48 letras/números). En la base solo queda su sha256 y un prefijo para reconocerla.
 *  - Alcance: «lectura» (solo leer) o «lectura+envio» (leer, escribir contactos y mandar mensajes).
 *  - Límite de pedidos por minuto por clave (y un tope de envíos por minuto), y un registro de cada pedido (auditoría).
 *  - Una clave de otra empresa, revocada, falsa o con la cuenta vencida nunca llega a las operaciones.
 * El token viejo de Mi cuenta (public/api.php: pendientes y contactos) sigue funcionando aparte.
 */
final class ApiClaves
{
    public const ALCANCES = ['lectura' => 'Solo leer', 'lectura+envio' => 'Leer y enviar'];
    public const MAX_CLAVES = 20;            // claves activas por empresa
    public const MAX_ENVIOS_MINUTO = 20;     // mensajes que una clave puede mandar por minuto (aunque su límite general sea mayor)
    public const MAX_FALLAS_IP = 30;         // claves falsas desde una misma IP en 10 minutos
    public const DIAS_REGISTRO = 90;         // cuánto se guarda el registro de uso

    /** "lectura+envío", "lectura_envio", "envio"… -> «lectura» | «lectura+envio» (null si no se entiende). */
    public static function alcance(string $a): ?string
    {
        $a = mb_strtolower(trim($a));
        $a = str_replace(['í', 'é', 'ó', ' ', '_', '-'], ['i', 'e', 'o', '', '+', '+'], $a);
        return match ($a) {
            'lectura', 'leer', 'read' => 'lectura',
            'lectura+envio', 'envio', 'lectura+enviar', 'enviar', 'write', 'read+send' => 'lectura+envio',
            default => null,
        };
    }

    /** @return array{id:int, clave:string, prefijo:string} la clave en claro SOLO viene aquí */
    public static function crear(PDO $db, int $empresaId, string $nombre, string $alcance, int $limiteMinuto = 60, ?int $usuarioId = null): array
    {
        $nombre = trim($nombre);
        if ($nombre === '' || mb_strlen($nombre) > 60) {
            throw new RuntimeException('Ponle un nombre a la clave (por ejemplo «Claude» o «Mi sistema de citas»), de hasta 60 letras.');
        }
        $al = self::alcance($alcance);
        if ($al === null) {
            throw new RuntimeException('El alcance debe ser «Solo leer» o «Leer y enviar».');
        }
        if ($limiteMinuto < 5 || $limiteMinuto > 600) {
            throw new RuntimeException('El límite por minuto debe estar entre 5 y 600.');
        }
        $n = $db->prepare('SELECT count(*) FROM api_claves WHERE empresa_id = ? AND revocada_en IS NULL');
        $n->execute([$empresaId]);
        if ((int) $n->fetchColumn() >= self::MAX_CLAVES) {
            throw new RuntimeException('Ya tienes ' . self::MAX_CLAVES . ' claves activas: revoca alguna que no uses.');
        }
        $clave = 'twk_' . bin2hex(random_bytes(24));
        $prefijo = substr($clave, 0, 12);
        $st = $db->prepare('INSERT INTO api_claves (empresa_id, nombre, alcance, prefijo, hash, limite_minuto, creada_por) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id');
        $st->execute([$empresaId, $nombre, $al, $prefijo, hash('sha256', $clave), $limiteMinuto, $usuarioId]);
        return ['id' => (int) $st->fetchColumn(), 'clave' => $clave, 'prefijo' => $prefijo];
    }

    /** Claves de la empresa para la pantalla (nunca el hash completo), con cuántos pedidos tuvo en las últimas 24 horas. */
    public static function lista(PDO $db, int $empresaId): array
    {
        $st = $db->prepare("SELECT k.id, k.nombre, k.alcance, k.prefijo, k.limite_minuto, k.creada, k.ultimo_uso, k.revocada_en,
                                   (SELECT count(*) FROM api_uso u WHERE u.clave_id = k.id AND u.creado > now() - interval '24 hours') AS pedidos_24h
                            FROM api_claves k WHERE k.empresa_id = ? ORDER BY (k.revocada_en IS NOT NULL), k.id DESC");
        $st->execute([$empresaId]);
        return $st->fetchAll();
    }

    public static function revocar(PDO $db, int $empresaId, int $id): bool
    {
        $st = $db->prepare('UPDATE api_claves SET revocada_en = now() WHERE id = ? AND empresa_id = ? AND revocada_en IS NULL');
        $st->execute([$id, $empresaId]);
        return $st->rowCount() > 0;
    }

    public static function cambiarLimite(PDO $db, int $empresaId, int $id, int $limite): void
    {
        if ($limite < 5 || $limite > 600) {
            throw new RuntimeException('El límite por minuto debe estar entre 5 y 600.');
        }
        $db->prepare('UPDATE api_claves SET limite_minuto = ? WHERE id = ? AND empresa_id = ?')->execute([$limite, $id, $empresaId]);
    }

    /** Últimos pedidos de la empresa (auditoría): qué clave, qué acción, cuándo, desde qué IP. */
    public static function registro(PDO $db, int $empresaId, int $limite = 50): array
    {
        $st = $db->prepare("SELECT u.id, u.accion, u.via, u.ip, u.http, u.creado, k.nombre AS clave_nombre, k.prefijo
                            FROM api_uso u LEFT JOIN api_claves k ON k.id = u.clave_id
                            WHERE u.empresa_id = ? ORDER BY u.id DESC LIMIT " . max(1, min(200, $limite)));
        $st->execute([$empresaId]);
        return $st->fetchAll();
    }

    /**
     * Revisa la cabecera Authorization y devuelve la clave y su empresa, ya contado el pedido en el límite.
     * @return array{clave: array, empresa: array, uso: int}
     * @throws ApiError 401 sin clave o falsa o revocada · 403 cuenta no al día · 429 demasiados pedidos
     */
    public static function autenticar(PDO $db, string $cabecera, string $ip, string $via = 'rest', ?DateTimeImmutable $ahora = null): array
    {
        $ip = mb_substr($ip, 0, 64);
        $enviada = preg_match('/^Bearer\s+(\S+)$/i', trim($cabecera), $m) ? $m[1] : '';
        $valida = (bool) preg_match('/^twk_[0-9a-f]{48}$/', $enviada);
        if (!$valida) {
            self::falla($db, $ip, $via);
            throw new ApiError($enviada === '' ? 'Falta la clave: manda la cabecera «Authorization: Bearer TU_CLAVE».' : 'La clave no es válida.', 401, 'clave_invalida');
        }
        // Se busca por prefijo y se compara el hash en tiempo constante
        $st = $db->prepare('SELECT * FROM api_claves WHERE prefijo = ?');
        $st->execute([substr($enviada, 0, 12)]);
        $hash = hash('sha256', $enviada);
        $clave = null;
        foreach ($st->fetchAll() as $k) {
            if (hash_equals((string) $k['hash'], $hash)) {
                $clave = $k;
            }
        }
        if ($clave === null) {
            self::falla($db, $ip, $via);
            throw new ApiError('La clave no es válida.', 401, 'clave_invalida');
        }
        $empresaId = (int) $clave['empresa_id'];
        if ($clave['revocada_en'] !== null) {
            self::registrar($db, (int) $clave['id'], $empresaId, $via, 'clave_revocada', $ip, 401);
            throw new ApiError('Esta clave fue revocada. Crea una nueva en Más → Claves de API.', 401, 'clave_revocada');
        }
        $empresa = Empresas::buscar($db, $empresaId);
        if (!$empresa || !Empresas::alDia($empresa)) {
            self::registrar($db, (int) $clave['id'], $empresaId, $via, 'cuenta_no_al_dia', $ip, 403);
            throw new ApiError('La cuenta no está al día.', 403, 'cuenta_no_al_dia');
        }
        if (!Modulos::activo($empresa, 'api')) {
            self::registrar($db, (int) $clave['id'], $empresaId, $via, 'modulo_apagado', $ip, 403);
            throw new ApiError('La API no está incluida en el plan de esta cuenta.', 403, 'modulo_apagado');
        }
        // Límite por minuto: se cuenta y se anota el pedido en la misma transacción (con candado) para que dos pedidos a la vez no se lo salten
        $db->beginTransaction();
        try {
            $db->prepare('SELECT pg_advisory_xact_lock(?, ?)')->execute([7301, (int) $clave['id']]);
            $c = $db->prepare("SELECT count(*) FROM api_uso WHERE clave_id = ? AND creado > now() - interval '60 seconds' AND http IS DISTINCT FROM 429");
            $c->execute([$clave['id']]);
            $usados = (int) $c->fetchColumn();
            $limite = (int) $clave['limite_minuto'];
            $uso = (int) self::registrar($db, (int) $clave['id'], $empresaId, $via, '', $ip, $usados >= $limite ? 429 : null);
            $db->prepare("UPDATE api_claves SET ultimo_uso = now() WHERE id = ? AND (ultimo_uso IS NULL OR ultimo_uso < now() - interval '20 seconds')")->execute([$clave['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        if ($usados >= $limite) {
            throw new ApiError("Demasiados pedidos: esta clave puede hacer $limite por minuto. Espera un momento y vuelve a intentar.", 429, 'limite_excedido', ['reintentar_en_segundos' => 30]);
        }
        if (random_int(1, 200) === 1) {   // limpieza del registro viejo, de vez en cuando
            $db->exec("DELETE FROM api_uso WHERE creado < now() - interval '" . self::DIAS_REGISTRO . " days'");
        }
        return ['clave' => $clave, 'empresa' => $empresa, 'uso' => $uso];
    }

    /** Completa el registro del pedido cuando ya se sabe qué acción fue y cómo terminó. */
    public static function terminar(PDO $db, int $usoId, string $accion, int $http): void
    {
        $db->prepare('UPDATE api_uso SET accion = ?, http = ? WHERE id = ? AND http IS DISTINCT FROM 429')->execute([mb_substr($accion, 0, 80), $http, $usoId]);
    }

    /** Cuántos mensajes mandó esta clave en el último minuto (sin contar el pedido que se está atendiendo ni los que Meta rechazó). */
    public static function enviosEnElMinuto(PDO $db, int $claveId, int $usoActual = 0): int
    {
        $st = $db->prepare("SELECT count(*) FROM api_uso WHERE clave_id = ? AND id <> ? AND creado > now() - interval '60 seconds'
                            AND accion IN ('enviar_texto', 'enviar_plantilla') AND (http IS NULL OR http < 400)");
        $st->execute([$claveId, $usoActual]);
        return (int) $st->fetchColumn();
    }

    private static function registrar(PDO $db, ?int $claveId, ?int $empresaId, string $via, string $accion, string $ip, ?int $http): int
    {
        $st = $db->prepare('INSERT INTO api_uso (clave_id, empresa_id, via, accion, ip, http) VALUES (?, ?, ?, ?, ?, ?) RETURNING id');
        $st->execute([$claveId, $empresaId, $via, $accion, $ip, $http]);
        return (int) $st->fetchColumn();
    }

    /** Clave falsa: se anota por IP y, si una IP prueba muchas, se le frena (así nadie puede adivinar claves a golpes). */
    private static function falla(PDO $db, string $ip, string $via): void
    {
        $c = $db->prepare("SELECT count(*) FROM api_uso WHERE clave_id IS NULL AND ip = ? AND creado > now() - interval '10 minutes'");
        $c->execute([$ip]);
        $n = (int) $c->fetchColumn();
        if ($n >= self::MAX_FALLAS_IP) {
            throw new ApiError('Demasiados intentos con una clave que no es válida. Espera unos minutos.', 429, 'demasiados_intentos', ['reintentar_en_segundos' => 600]);
        }
        self::registrar($db, null, null, $via, 'clave_invalida', $ip, 401);
    }
}
