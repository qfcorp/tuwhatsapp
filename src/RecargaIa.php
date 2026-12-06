<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;
use RuntimeException;

/**
 * (6 dic 2026, pedido de Dimitry) RECARGA DE IA: si al cliente se le acaba la IA del mes (el tope de empresas.ia_tope que cuida
 * TukanIaGuardianPdo), el administrador compra una recarga y la IA sigue funcionando ese mismo mes. Copia de la «IA recargable»
 * de TuConsultorio y TuVeterinaria (src/Ia.php de esos programas), adaptada a WhatsApp Tukán:
 *   - Pagas $5 + IVA, recibes $5 de IA (precio y saldo editables en la tabla ajustes: ia_recarga_precio, ia_paquete_usd).
 *   - Se paga AL INSTANTE con tarjeta: WhatsApp Tukán le pide un cobro de pago único al Panel Tukán Central (src/PagosCentral.php,
 *     Tukán Pagos + Plux, plan «ia_recarga», referencia «recarga_ia:<id>»). Solo suma cuando el pago se confirma: al volver de la
 *     página de pago, al abrir Mi cuenta o el Agente con IA (confirmarPagos), o cuando el Panel avisa con la operación
 *     «confirmar_pago_ia». Tukán también puede anotar una recarga a mano (transferencia, cortesía) con la operación «recarga_ia».
 *   - Módulo «recarga_ia» (src/Modulos.php): viene en el plan con IA y se apaga por cliente. Necesita el extra «ia».
 *   - Máximo 10 recargas al mes (ajuste ia_recargas_max_mes) con candado, para que un error o dos clics no disparen el gasto.
 *   - Al cliente se le muestra cuánto lleva usado en % (nunca el tope en dólares, como siempre en WhatsApp Tukán).
 *   - Apps de Android y de iPhone (reglas de Google y Apple): ni precio ni botón de recargar; solo el % usado.
 */
final class RecargaIa
{
    public const PRECIO = 5.00;     // lo que cuesta una recarga (más IVA)
    public const PAQUETE = 5.00;    // cuánto suma al tope del mes: pagas $5, recibes $5
    public const MAX_MES = 10;
    public const MOTIVO_REEMPLAZADA = 'Reemplazada por un intento nuevo';
    /** Estados del cobro en el Panel que cierran la recarga sin pagar. */
    public const COBRO_FALLIDO = ['rechazado', 'cancelado', 'cancelada', 'anulado', 'anulada', 'vencido', 'vencida', 'expirado'];

    private static function db(?PDO $db): PDO
    {
        return $db ?? db();
    }

    private static function ajuste(PDO $db, string $clave, float $defecto): float
    {
        $st = $db->prepare('SELECT valor FROM ajustes WHERE clave = ?');
        $st->execute([$clave]);
        $v = $st->fetchColumn();
        return is_string($v) && is_numeric(str_replace(',', '.', $v)) ? (float) str_replace(',', '.', $v) : $defecto;
    }

    public static function precio(?PDO $db = null): float { return round(self::ajuste(self::db($db), 'ia_recarga_precio', self::PRECIO), 2); }
    public static function paquete(?PDO $db = null): float { return round(self::ajuste(self::db($db), 'ia_paquete_usd', self::PAQUETE), 4); }
    public static function maxMes(?PDO $db = null): int { return max(0, (int) self::ajuste(self::db($db), 'ia_recargas_max_mes', self::MAX_MES)); }

    /** Lo que sumaron las recargas pagadas del mes (USD de tope). */
    public static function recargadoMes(int $empresaId, ?string $mes = null, ?PDO $db = null): float
    {
        $st = self::db($db)->prepare("SELECT COALESCE(SUM(paquete_usd), 0) FROM ia_recargas WHERE empresa_id = ? AND mes = ? AND estado = 'pagada'");
        $st->execute([$empresaId, $mes ?? date('Y-m')]);
        return round((float) $st->fetchColumn(), 4);
    }

    /**
     * EL TOPE DE IA DEL MES que usan todos los guardianes (TukanIaGuardianPdo): el de la cuenta (empresas.ia_tope, por defecto $3)
     * más las recargas pagadas de este mes. Todo el programa debe pedir el tope aquí.
     */
    public static function tope(?array $empresa, ?PDO $db = null): float
    {
        if (!$empresa) {
            return 3.0;
        }
        $base = (float) ($empresa['ia_tope'] ?? 3);
        try {
            return round($base + self::recargadoMes((int) $empresa['id'], null, $db), 4);
        } catch (\Throwable $e) {   // sin la tabla todavía (schema viejo): el tope de siempre
            error_log('tuwhatsapp recarga_ia tope: ' . $e->getMessage());
            return $base;
        }
    }

    public static function gastadoMes(int $empresaId, ?PDO $db = null): float
    {
        return Asistente::gastadoMes(self::db($db), $empresaId);
    }

    /** Uso del mes: gastado, tope (con recargas), % usado (0-100) y si se acabó. */
    public static function uso(array $empresa, ?PDO $db = null): array
    {
        $g = self::gastadoMes((int) $empresa['id'], $db);
        $t = self::tope($empresa, $db);
        $pct = $t > 0 ? (int) min(100, round($g / $t * 100)) : ($g > 0 ? 100 : 0);
        return ['gastado' => round($g, 4), 'tope' => $t, 'recargado' => self::recargadoMes((int) $empresa['id'], null, $db),
                'porcentaje' => $pct, 'agotado' => $t <= 0 || $g >= $t - 0.0001];
    }

    /** ¿Tiene el módulo? (necesita también el extra de IA) */
    public static function disponible(?array $empresa): bool
    {
        return $empresa !== null && Modulos::activo($empresa, 'ia') && Modulos::activo($empresa, 'recarga_ia');
    }

    public static function recargasDelMes(int $empresaId, ?PDO $db = null): int
    {
        $st = self::db($db)->prepare("SELECT count(*) FROM ia_recargas WHERE empresa_id = ? AND mes = ? AND estado <> 'rechazada'");
        $st->execute([$empresaId, date('Y-m')]);
        return (int) $st->fetchColumn();
    }

    /** [true, ''] o [false, motivo en palabras simples]. */
    public static function puedeRecargar(array $empresa, ?PDO $db = null): array
    {
        $db = self::db($db);
        if (!self::disponible($empresa)) {
            return [false, 'La recarga de IA no está encendida en tu cuenta.'];
        }
        if ((int) $empresa['id'] === Empresas::TUKAN) {
            return [false, 'La cuenta de Tukán no se recarga.'];
        }
        if (!empty($empresa['muestra']) || ($empresa['estado'] ?? '') === 'demo') {
            return [false, 'En la demo no se puede recargar: se recarga cuando el plan esté activo.'];
        }
        if (($empresa['estado'] ?? '') === 'suspendida') {
            return [false, 'La cuenta está suspendida.'];
        }
        if (self::recargasDelMes((int) $empresa['id'], $db) >= self::maxMes($db)) {
            return [false, 'Ya hiciste las recargas máximas de este mes (' . self::maxMes($db) . ').'];
        }
        return [true, ''];
    }

    /** Candado por cuenta mientras dura la transacción (dos clics a la vez no pasan del máximo del mes). */
    private static function bloquear(PDO $db, int $empresaId): void
    {
        $db->prepare("SELECT pg_advisory_xact_lock(hashtext('tuwhatsapp_ia_recargas'), ?)")->execute([$empresaId]);
    }

    public static function referenciaCobro(int $id): string
    {
        return 'recarga_ia:' . $id;
    }

    /** Aparta la recarga pendiente revisando el máximo del mes con el candado puesto. */
    private static function reservar(PDO $db, array $empresa, ?array $usuario, string $metodo, string $quien = ''): int
    {
        $id = (int) $empresa['id'];
        $propia = !$db->inTransaction();   // dentro de una operación del Panel (TukanCentralV2) va en la transacción de esa operación
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            self::bloquear($db, $id);
            if (self::recargasDelMes($id, $db) >= self::maxMes($db)) {
                throw new RuntimeException('Ya hiciste las recargas máximas de este mes (' . self::maxMes($db) . ').');
            }
            $st = $db->prepare("INSERT INTO ia_recargas (empresa_id, mes, paquete_usd, precio_usd, usuario_id, usuario_nombre, estado, metodo, aprobada_por)
                                VALUES (?, ?, ?, ?, ?, ?, 'pendiente', ?, ?) RETURNING id");
            $st->execute([$id, date('Y-m'), self::paquete($db), self::precio($db), $usuario['id'] ?? null, mb_substr((string) ($usuario['nombre'] ?? ''), 0, 160), $metodo, $quien !== '' ? mb_substr($quien, 0, 160) : null]);
            $rid = (int) $st->fetchColumn();
            if ($propia) {
                $db->commit();
            }
            return $rid;
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pagar con tarjeta: pide al Panel un cobro de pago único y devuelve ['id' => recarga, 'url' => página de pago].
     * NO suma nada hasta que el pago se confirme.
     */
    public static function recargarConTarjeta(array $empresa, array $usuario, string $volver, ?PDO $db = null): array
    {
        $db = self::db($db);
        [$puede, $motivo] = self::puedeRecargar($empresa, $db);
        if (!$puede) {
            throw new RuntimeException($motivo);
        }
        $precio = self::precio($db);
        if (self::paquete($db) <= 0 || $precio < 0.5) {
            throw new RuntimeException('La recarga no está disponible por ahora.');
        }
        $id = self::reservar($db, $empresa, $usuario, 'plux');
        $quitar = fn () => $db->prepare("DELETE FROM ia_recargas WHERE id = ? AND estado = 'pendiente' AND plux_cobro_id IS NULL")->execute([$id]);
        try {
            [$http, $j] = PagosCentral::llamar('crear', [
                'tipo' => 'cobro', 'cliente_id' => (string) $empresa['id'], 'nombre' => (string) $empresa['nombre'],
                'plan' => 'ia_recarga', 'plan_nombre' => 'Recarga de IA', 'concepto' => 'ia_recarga', 'referencia' => self::referenciaCobro($id),
                'periodo' => 'mensual', 'meses' => 1, 'subtotal' => $precio,
                'descripcion' => mb_substr('Recarga de IA · WhatsApp Tukán · ' . $empresa['nombre'], 0, 90),
                'comprador' => ['nombre' => (string) ($usuario['nombre'] ?? ''), 'correo' => (string) ($usuario['correo'] ?? ''), 'telefono' => (string) ($empresa['telefono'] ?? '')],
                'fiscal' => [],
                'volver' => $volver,
            ], $usuario, 30);
            PagosCentral::olvidar();
            if ($http === 0 || $j === null) {
                throw new RuntimeException('No se pudo conectar con el sistema de pagos. Intenta en unos minutos.');
            }
            if (empty($j['ok'])) {
                throw new RuntimeException((string) ($j['error'] ?? 'No se pudo crear el pago.'));
            }
            $c = is_array($j['cobro'] ?? null) ? $j['cobro'] : [];
            if (!is_string($c['url_pago'] ?? null) || !preg_match('#^https?://#i', $c['url_pago']) || (int) ($c['id'] ?? 0) < 1) {
                throw new RuntimeException('El sistema de pagos no devolvió el enlace. Intenta otra vez.');
            }
        } catch (\Throwable $e) {
            $quitar();
            throw $e;
        }
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE ia_recargas SET plux_cobro_id = ?, referencia = ? WHERE id = ?')->execute([(int) $c['id'], self::referenciaCobro($id), $id]);
            // El intento nuevo reemplaza al anterior que quedó sin pagar (si igual llega el pago del viejo, confirmarPagos lo activa)
            $db->prepare("UPDATE ia_recargas SET estado = 'rechazada', motivo_rechazo = ? WHERE empresa_id = ? AND metodo = 'plux' AND estado = 'pendiente' AND id <> ?")
               ->execute([self::MOTIVO_REEMPLAZADA, (int) $empresa['id'], $id]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return ['id' => $id, 'url' => (string) $c['url_pago']];
    }

    /**
     * Revisa con el Panel los pagos con tarjeta que faltan: pagado → se activa; rechazado, cancelado o vencido → se cierra.
     * También activa un intento reemplazado de los últimos 15 días si igual se pagó. Devuelve ['activadas', 'fallidas', 'esperando'].
     */
    public static function confirmarPagos(array $empresa, ?PDO $db = null): array
    {
        $db = self::db($db);
        $r = ['activadas' => 0, 'fallidas' => 0, 'esperando' => 0];
        $st = $db->prepare("SELECT id, plux_cobro_id, estado FROM ia_recargas
                             WHERE empresa_id = ? AND metodo = 'plux' AND plux_cobro_id IS NOT NULL
                               AND (estado = 'pendiente' OR (estado = 'rechazada' AND motivo_rechazo = ? AND creada_en > now() - interval '15 days')) ORDER BY id");
        $st->execute([(int) $empresa['id'], self::MOTIVO_REEMPLAZADA]);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$filas) {
            return $r;
        }
        PagosCentral::olvidar();
        $estado = PagosCentral::estado($empresa);
        $pend = count(array_filter($filas, fn ($f) => $f['estado'] === 'pendiente'));
        if ($estado === null) {
            $r['esperando'] = $pend;
            return $r;
        }
        $cobros = [];
        foreach (is_array($estado['cobros'] ?? null) ? $estado['cobros'] : [] as $c) {
            if (is_array($c)) {
                $cobros[(int) ($c['id'] ?? 0)] = (string) ($c['estado'] ?? '');
            }
        }
        foreach ($filas as $f) {
            $e = $cobros[(int) $f['plux_cobro_id']] ?? '';
            if ($e === 'pagado') {
                if (self::activar((int) $f['id'], 'Pago con tarjeta (Plux)', (int) $empresa['id'], true, $db)) {
                    $r['activadas']++;
                }
            } elseif ($f['estado'] !== 'pendiente') {
                continue;
            } elseif (in_array($e, self::COBRO_FALLIDO, true)) {
                $motivo = $e === 'rechazado' ? 'La tarjeta no fue aprobada' : (in_array($e, ['vencido', 'vencida', 'expirado'], true) ? 'El enlace de pago venció' : 'El pago se canceló');
                if (self::rechazar((int) $f['id'], 'Pago con tarjeta', $motivo, (int) $empresa['id'], $db)) {
                    $r['fallidas']++;
                }
            } else {
                $r['esperando']++;
            }
        }
        return $r;
    }

    /**
     * Activa una recarga pendiente: suma al MES EN QUE SE ACTIVA. Un solo UPDATE condicionado (confirmar dos veces no suma dos veces).
     * $revivir: también activa un intento reemplazado que igual se pagó, si el mes no llegó al máximo de recargas pagadas.
     */
    public static function activar(int $id, string $quien, ?int $empresaId = null, bool $revivir = false, ?PDO $db = null): ?array
    {
        $db = self::db($db);
        $propia = !$db->inTransaction();   // dentro de una operación del Panel (TukanCentralV2) va en la transacción de esa operación
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $st = $db->prepare('SELECT empresa_id FROM ia_recargas WHERE id = ?' . ($empresaId !== null ? ' AND empresa_id = ?' : ''));
            $st->execute($empresaId !== null ? [$id, $empresaId] : [$id]);
            $eid = $st->fetchColumn();
            if ($eid === false) {
                if ($propia) {
                    $db->rollBack();
                }
                return null;
            }
            self::bloquear($db, (int) $eid);
            $cond = "estado = 'pendiente'";
            $param = [mb_substr($quien, 0, 160), $id];
            if ($revivir) {
                $cond = "(estado = 'pendiente' OR (estado = 'rechazada' AND motivo_rechazo = ?
                          AND (SELECT count(*) FROM ia_recargas p WHERE p.empresa_id = ia_recargas.empresa_id AND p.mes = to_char(now(), 'YYYY-MM') AND p.estado = 'pagada') < ?))";
                $param[] = self::MOTIVO_REEMPLAZADA;
                $param[] = self::maxMes($db);
            }
            $up = $db->prepare("UPDATE ia_recargas SET estado = 'pagada', aprobada_por = ?, aprobada_en = now(), mes = to_char(now(), 'YYYY-MM'), motivo_rechazo = NULL
                                WHERE id = ? AND $cond RETURNING *");
            $up->execute($param);
            $f = $up->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($propia) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        if ($f) {
            self::avisar($db, (int) $f['empresa_id'], 'Recarga de IA activada: la IA sigue funcionando este mes.');
        }
        return $f;
    }

    /** Cierra una recarga pendiente sin sumar. Null si ya no estaba pendiente. */
    public static function rechazar(int $id, string $quien, string $motivo = '', ?int $empresaId = null, ?PDO $db = null): ?array
    {
        $db = self::db($db);
        $st = $db->prepare("UPDATE ia_recargas SET estado = 'rechazada', aprobada_por = ?, aprobada_en = now(), motivo_rechazo = ?
                            WHERE id = ? AND estado = 'pendiente'" . ($empresaId !== null ? ' AND empresa_id = ?' : '') . ' RETURNING *');
        $p = [mb_substr($quien, 0, 160), mb_substr($motivo !== '' ? $motivo : 'No se activó', 0, 200), $id];
        if ($empresaId !== null) {
            $p[] = $empresaId;
        }
        $st->execute($p);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Tukán anota una recarga YA PAGADA (transferencia, cortesía) desde el Panel: se activa al instante. Devuelve la fila. */
    public static function agregarManual(array $empresa, string $metodo, string $quien, string $nota = '', ?PDO $db = null): array
    {
        $db = self::db($db);
        if (!Modulos::activo($empresa, 'ia')) {
            throw new RuntimeException('Esta cuenta no tiene el extra de IA: enciéndelo primero.');
        }
        $id = self::reservar($db, $empresa, null, in_array($metodo, ['transferencia', 'cortesia'], true) ? $metodo : 'manual', $quien);
        if ($nota !== '') {
            $db->prepare('UPDATE ia_recargas SET referencia = ? WHERE id = ?')->execute([mb_substr($nota, 0, 80), $id]);
        }
        return self::activar($id, $quien, (int) $empresa['id'], false, $db) ?? throw new RuntimeException('No se pudo activar la recarga.');
    }

    /** Busca la recarga de un cobro del Panel (por id de cobro o por la referencia «recarga_ia:<id>»). */
    public static function deCobro(int $empresaId, ?int $cobroId, ?int $recargaId, ?PDO $db = null): ?array
    {
        $db = self::db($db);
        if ($recargaId) {
            $st = $db->prepare('SELECT * FROM ia_recargas WHERE id = ? AND empresa_id = ?');
            $st->execute([$recargaId, $empresaId]);
        } elseif ($cobroId) {
            $st = $db->prepare('SELECT * FROM ia_recargas WHERE plux_cobro_id = ? AND empresa_id = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$cobroId, $empresaId]);
        } else {
            return null;
        }
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Las últimas recargas (para Mi cuenta y el Panel). */
    public static function historial(int $empresaId, int $cuantas = 12, ?PDO $db = null): array
    {
        $st = self::db($db)->prepare('SELECT id, mes, paquete_usd, precio_usd, estado, metodo, usuario_nombre, aprobada_por, motivo_rechazo, creada_en, aprobada_en
                                      FROM ia_recargas WHERE empresa_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $cuantas)));
        $st->execute([$empresaId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Aviso a los administradores por Telegram (si lo tienen); nunca rompe la recarga. */
    private static function avisar(PDO $db, int $empresaId, string $texto): void
    {
        try {
            Telegram::avisarAdmins($db, $empresaId, $texto, '/?r=cuenta', 'Abrir Mi cuenta');
        } catch (\Throwable $e) {
            error_log('tuwhatsapp recarga_ia aviso: ' . $e->getMessage());
        }
    }

    /** Texto del estado para mostrar. */
    public static function estadoTexto(array $r): string
    {
        return match ($r['estado']) {
            'pagada' => 'Activada',
            'pendiente' => 'Esperando el pago',
            default => 'No activada' . (!empty($r['motivo_rechazo']) ? ' (' . $r['motivo_rechazo'] . ')' : ''),
        };
    }
}
