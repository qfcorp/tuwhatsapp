<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;

/**
 * Módulo Diagnóstico de entregas (29 nov 2026, clave de módulo `diagnostico`, incluido en el plan todo incluido).
 * Lo que Kapso llama "Observability", en palabras simples:
 *  - fallidos(): mensajes que no llegaron, agrupados por el error de Meta, con qué pasó y qué hacer.
 *  - buscarRegistro(): buscador del registro del webhook (lo que Meta nos avisó) por teléfono, estado, error y fechas.
 *  - ruta(): línea de tiempo de un mensaje (enviado → entregado → leído o fallido).
 *  - reintentar(): vuelve a mandar un fallido por Mensajeria (respeta la ventana de 24 h, el tope de gasto y nunca lo duplica).
 *  - salud(): chequeo de un número (token, webhook, campos messages y calls, estado y calidad) con semáforo.
 *  - revisarPico(): si hay 5 fallidos en 15 minutos avisa a los administradores (Telegram y Push), máximo 1 aviso por hora por número.
 * Todo está limitado a la empresa que mira: ninguna función devuelve datos de otra empresa.
 */
final class Diagnostico
{
    public const DIAS = [7, 30];
    public const POR_PAGINA = 25;
    public const PICO_FALLOS = 5;
    public const PICO_MINUTOS = 15;
    public const HORAS_ENTRE_AVISOS = 1;
    public const ESTADOS_LOG = ['sent' => 'Enviado', 'delivered' => 'Entregado', 'read' => 'Leído', 'failed' => 'Fallido', 'recibido' => 'Mensaje que llegó', 'eco' => 'Hecho desde el celular'];
    public const SEMAFORO = ['verde' => 0, 'amarillo' => 1, 'rojo' => 2];

    // ------------------------------------------------------------------ Errores explicados

    /** Qué pasó, en palabras simples. $textoGuardado es lo que se guardó cuando falló (sirve si el código no es de los conocidos). */
    public static function explicacion(int $codigo, string $textoGuardado = ''): string
    {
        if (isset(Meta::ERRORES[$codigo])) {
            return Meta::ERRORES[$codigo];
        }
        return $textoGuardado !== '' ? $textoGuardado : 'Meta no dijo el motivo.';
    }

    public static function queHacer(int $codigo): string
    {
        return Meta::QUE_HACER[$codigo] ?? Meta::QUE_HACER_OTROS;
    }

    /** El número de error de un mensaje fallido; los de antes del módulo no lo guardaron, se adivina por el texto explicado. */
    public static function codigoDe(array $fila): int
    {
        if (!empty($fila['error_codigo'])) {
            return (int) $fila['error_codigo'];
        }
        $t = (string) ($fila['error'] ?? '');
        if ($t !== '' && ($c = array_search($t, Meta::ERRORES, true)) !== false) {
            return (int) $c;
        }
        if (preg_match('/^Meta respondió con un error (\d+)/', $t, $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    // ------------------------------------------------------------------ Mensajes fallidos

    /**
     * Fallidos de los últimos $dias días de TODOS los números de la empresa, agrupados por error de Meta.
     * @return array{dias:int, total:int, bloqueados:int, reintentables:int, grupos:list<array>}
     */
    public static function fallidos(PDO $db, int $empresaId, int $dias, ?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new DateTimeImmutable();
        $dias = in_array($dias, self::DIAS, true) ? $dias : self::DIAS[0];
        $desde = $ahora->modify("-$dias days")->format('c');
        $st = $db->prepare("SELECT m.id, m.linea_id, m.tipo, m.texto, m.error, m.error_codigo, m.plantilla, m.reintento_en, m.reintentado_por, m.creado,
                                   COALESCE(m.fallido_en, m.creado) AS cuando, l.nombre AS linea,
                                   c.id AS contacto_id, c.telefono, c.nombre, c.nombre_whatsapp, c.ultimo_entrante
                            FROM mensajes m JOIN lineas l ON l.id = m.linea_id JOIN contactos c ON c.id = m.contacto_id
                            WHERE l.empresa_id = ? AND m.direccion = 'sale' AND m.estado = 'fallido' AND COALESCE(m.fallido_en, m.creado) >= ?
                            ORDER BY COALESCE(m.fallido_en, m.creado) DESC LIMIT 2000");
        $st->execute([$empresaId, $desde]);
        $grupos = [];
        $reintentables = 0;
        foreach ($st->fetchAll() as $f) {
            $codigo = self::codigoDe($f);
            $clave = $codigo !== 0 ? (string) $codigo : 'otros:' . mb_substr((string) $f['error'], 0, 80);
            $g = &$grupos[$clave];
            $g ??= ['codigo' => $codigo, 'explicacion' => self::explicacion($codigo, (string) $f['error']), 'que_hacer' => self::queHacer($codigo),
                    'cuantos' => 0, 'ultimo' => $f['cuando'], 'mensajes' => []];
            $g['cuantos']++;
            [$puede, $motivo] = self::reintentable($f, $f, $ahora);
            $reintentables += $puede ? 1 : 0;
            $g['mensajes'][] = ['id' => (int) $f['id'], 'cuando' => $f['cuando'], 'linea' => $f['linea'], 'contacto' => Contactos::nombre($f), 'telefono' => $f['telefono'],
                                'texto' => (string) $f['texto'], 'tipo' => $f['tipo'], 'plantilla' => $f['plantilla'], 'puede_reintentar' => $puede, 'motivo' => $motivo,
                                'reintentado' => !empty($f['reintento_en']), 'reintentado_por' => $f['reintentado_por'] !== null ? (int) $f['reintentado_por'] : null];
            unset($g);
        }
        usort($grupos, fn ($a, $b) => $b['cuantos'] <=> $a['cuantos']);
        $st = $db->prepare("SELECT count(*) FROM mensajes m JOIN lineas l ON l.id = m.linea_id
                            WHERE l.empresa_id = ? AND m.direccion = 'sale' AND m.estado = 'bloqueado' AND m.creado >= ?");
        $st->execute([$empresaId, $desde]);
        return ['dias' => $dias, 'total' => array_sum(array_column($grupos, 'cuantos')), 'bloqueados' => (int) $st->fetchColumn(),
                'reintentables' => $reintentables, 'grupos' => $grupos];
    }

    /**
     * ¿Se puede reintentar? Plantilla: siempre (Meta la deja pasadas las 24 h). Texto y archivos: solo con la ventana de 24 horas abierta.
     * @return array{0:bool, 1:string} [sí o no, el motivo si es que no]
     */
    public static function reintentable(array $m, array $contacto, ?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new DateTimeImmutable();
        if (!empty($m['reintento_en'])) {
            return [false, 'Ya se reintentó este mensaje.'];
        }
        $tipo = (string) $m['tipo'];
        if ($tipo === 'plantilla') {
            return [true, ''];
        }
        if (in_array($tipo, ['texto', 'imagen', 'audio', 'video', 'documento'], true)) {
            return Gasto::ventanaAbierta($contacto, $ahora)
                ? [true, '']
                : [false, 'Pasaron más de 24 horas desde el último mensaje de esta persona: solo se puede mandar una plantilla aprobada.'];
        }
        return [false, 'Este tipo de mensaje no se puede reintentar: mándalo de nuevo desde el chat.'];
    }

    /**
     * Vuelve a mandar un mensaje fallido de esta empresa. Pasa por Mensajeria (tope de gasto y ventana de 24 h) y deja el mensaje
     * original marcado como reintentado: aunque se toque dos veces el botón, solo sale uno.
     * @return array{ok:bool, error?:string, id?:int, bloqueado?:bool}
     */
    public static function reintentar(PDO $db, int $empresaId, int $mensajeId, ?int $usuarioId = null, ?DateTimeImmutable $ahora = null): array
    {
        $st = $db->prepare("SELECT m.* FROM mensajes m JOIN lineas l ON l.id = m.linea_id WHERE m.id = ? AND l.empresa_id = ? AND m.direccion = 'sale'");
        $st->execute([$mensajeId, $empresaId]);
        $m = $st->fetch();
        if (!$m) {
            return ['ok' => false, 'error' => 'Ese mensaje no existe en tu cuenta.'];
        }
        if ($m['estado'] !== 'fallido') {
            return ['ok' => false, 'error' => 'Ese mensaje no está fallido.'];
        }
        $linea = Lineas::buscar($db, (int) $m['linea_id'], $empresaId);
        $c = $db->prepare('SELECT * FROM contactos WHERE id = ? AND linea_id = ?');
        $c->execute([$m['contacto_id'], $m['linea_id']]);
        $contacto = $c->fetch();
        if (!$linea || !$contacto) {
            return ['ok' => false, 'error' => 'Ese mensaje no existe en tu cuenta.'];
        }
        $ahora ??= new DateTimeImmutable();
        [$puede, $motivo] = self::reintentable($m, $contacto, $ahora);
        if (!$puede) {
            return ['ok' => false, 'error' => $motivo];
        }
        // Candado: solo una persona (o un toque) puede reintentar este mensaje
        $claim = $db->prepare("UPDATE mensajes SET reintento_en = ? WHERE id = ? AND reintento_en IS NULL AND estado = 'fallido'");
        $claim->execute([$ahora->format('c'), $mensajeId]);
        if ($claim->rowCount() === 0) {
            return ['ok' => false, 'error' => 'Ya se reintentó este mensaje.'];
        }
        $liberar = fn () => $db->prepare('UPDATE mensajes SET reintento_en = NULL WHERE id = ?')->execute([$mensajeId]);
        try {
            $env = new Mensajeria($db, $ahora);
            $r = match ((string) $m['tipo']) {
                'plantilla' => self::reintentarPlantilla($env, $linea, $contacto, $m, $usuarioId),
                'texto' => $env->texto($linea, $contacto, (string) $m['texto'], 'panel', $usuarioId),
                default => self::reintentarArchivo($env, $linea, $contacto, $m, $usuarioId),
            };
        } catch (\Throwable $e) {
            $liberar();
            throw $e;
        }
        if (empty($r['id']) || !empty($r['bloqueado'])) {
            $liberar();   // no salió nada (o quedó frenado por el tope): se puede volver a intentar
            return $r;
        }
        $db->prepare('UPDATE mensajes SET reintento_de = ? WHERE id = ?')->execute([$mensajeId, $r['id']]);
        $db->prepare('UPDATE mensajes SET reintentado_por = ? WHERE id = ?')->execute([$r['id'], $mensajeId]);
        return $r;
    }

    private static function reintentarPlantilla(Mensajeria $env, array $linea, array $contacto, array $m, ?int $usuarioId): array
    {
        if (!preg_match('/^(.+) \(([^()]+)\)$/', (string) $m['plantilla'], $x)) {
            return ['ok' => false, 'error' => 'No se sabe qué plantilla era: mándala de nuevo desde el chat.'];
        }
        $datos = json_decode((string) $m['plantilla_datos'], true);
        return $env->plantilla($linea, $contacto, ['nombre' => $x[1], 'idioma' => $x[2], 'categoria' => (string) $m['categoria'], 'cuerpo' => (string) $m['texto']],
                               is_array($datos) ? $datos : [], 'panel', $usuarioId);
    }

    private static function reintentarArchivo(Mensajeria $env, array $linea, array $contacto, array $m, ?int $usuarioId): array
    {
        if (empty($m['media_ruta']) || Archivos::ruta((string) $m['media_ruta']) === null) {
            return ['ok' => false, 'error' => 'El archivo ya no está guardado: mándalo de nuevo desde el chat.'];
        }
        $pie = preg_match('/^\[(Foto|Audio|Video|Documento)\]/u', (string) $m['texto']) ? '' : (string) $m['texto'];
        return $env->medio($linea, $contacto, ['tipo' => (string) $m['tipo'], 'mime' => (string) $m['media_mime'], 'nombre' => (string) $m['media_nombre'],
                                              'bytes' => (int) $m['media_bytes'], 'ruta' => (string) $m['media_ruta']], $pie, 'panel', $usuarioId);
    }

    // ------------------------------------------------------------------ Registro del webhook

    /** Un texto para LIKE sin que % o _ cuenten como comodines. */
    private static function like(string $t): string
    {
        return '%' . addcslashes($t, '\\%_') . '%';
    }

    /**
     * Busca en lo que Meta avisó (webhook_log) SOLO de los números de esta empresa.
     * Filtros ($f): telefono, estado (clave de ESTADOS_LOG), error (texto), solo_error (1), desde y hasta (aaaa-mm-dd).
     * @return array{filas:list<array>, total:int, pagina:int, paginas:int}
     */
    public static function buscarRegistro(PDO $db, int $empresaId, array $f, int $pagina = 1): array
    {
        $donde = ['w.linea_id IN (SELECT id FROM lineas WHERE empresa_id = ?)'];
        $par = [$empresaId];
        $tel = preg_replace('/\D+/', '', (string) ($f['telefono'] ?? ''));
        if ($tel !== '') {
            if (str_starts_with($tel, '0')) {
                $tel = '593' . substr($tel, 1);   // 099... como lo escribe la gente en Ecuador
            }
            $donde[] = 'w.telefono LIKE ?';
            $par[] = self::like($tel);
        }
        $estado = (string) ($f['estado'] ?? '');
        if ($estado !== '' && isset(self::ESTADOS_LOG[$estado])) {
            $donde[] = 'w.estado = ?';
            $par[] = $estado;
        }
        $err = trim((string) ($f['error'] ?? ''));
        if ($err !== '') {
            $err = mb_substr($err, 0, 100);
            $donde[] = "(w.error ILIKE ? OR (w.estado = 'failed' AND w.cuerpo ILIKE ?))";
            array_push($par, self::like($err), self::like($err));
        }
        if (!empty($f['solo_error'])) {
            $donde[] = "(w.error IS NOT NULL OR w.estado = 'failed')";
        }
        foreach (['desde' => ['>=', '+0 day'], 'hasta' => ['<', '+1 day']] as $k => [$op, $suma]) {
            $v = (string) ($f[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && ($d = DateTimeImmutable::createFromFormat('!Y-m-d', $v))) {
                $donde[] = "w.recibido $op ?";
                $par[] = $d->modify($suma)->format('c');
            }
        }
        $sql = ' FROM webhook_log w WHERE ' . implode(' AND ', $donde);
        $st = $db->prepare('SELECT count(*)' . $sql);
        $st->execute($par);
        $total = (int) $st->fetchColumn();
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = max(1, min($pagina, $paginas));
        $st = $db->prepare('SELECT w.id, w.recibido, w.telefono, w.tipo, w.estado, w.error, w.cuerpo, l.nombre AS linea' . str_replace('FROM webhook_log w', 'FROM webhook_log w JOIN lineas l ON l.id = w.linea_id', $sql)
                           . ' ORDER BY w.recibido DESC, w.id DESC LIMIT ' . self::POR_PAGINA . ' OFFSET ' . (($pagina - 1) * self::POR_PAGINA));
        $st->execute($par);
        $filas = [];
        foreach ($st->fetchAll() as $r) {
            $j = json_decode((string) $r['cuerpo'], true);
            $r['cuerpo'] = is_array($j) ? (string) json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $r['cuerpo'];
            $filas[] = $r;
        }
        return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    // ------------------------------------------------------------------ Ruta de un mensaje

    /**
     * La historia de un mensaje: cada paso con su hora (null = todavía no pasó o no se anotó la hora).
     * @return ?array{mensaje:array, pasos:list<array>, avisos:list<array>, error?:array}
     */
    public static function ruta(PDO $db, int $empresaId, int $mensajeId): ?array
    {
        $st = $db->prepare('SELECT m.*, l.nombre AS linea, c.telefono, c.nombre, c.nombre_whatsapp
                            FROM mensajes m JOIN lineas l ON l.id = m.linea_id JOIN contactos c ON c.id = m.contacto_id
                            WHERE m.id = ? AND l.empresa_id = ?');
        $st->execute([$mensajeId, $empresaId]);
        $m = $st->fetch();
        if (!$m) {
            return null;
        }
        $pasos = [];
        if ($m['direccion'] === 'entra') {
            $pasos[] = ['clave' => 'llego', 'titulo' => 'Llegó el mensaje del cliente', 'hora' => $m['creado'], 'estado' => 'hecho'];
        } else {
            $estado = (string) $m['estado'];
            $nivel = ['enviando' => 0, 'enviado' => 1, 'entregado' => 2, 'leido' => 3][$estado] ?? -1;
            $pasos[] = ['clave' => 'creado', 'titulo' => 'Se mandó desde el programa', 'hora' => $m['creado'], 'estado' => 'hecho'];
            if ($estado === 'bloqueado') {
                $pasos[] = ['clave' => 'bloqueado', 'titulo' => 'No se envió: se llegó al tope de gasto del mes', 'hora' => $m['creado'], 'estado' => 'mal'];
            } else {
                foreach ([['enviado', 'Meta lo recibió', 'enviado_en', 1], ['entregado', 'Llegó al teléfono', 'entregado_en', 2], ['leido', 'La persona lo leyó', 'leido_en', 3]] as [$k, $t, $col, $n]) {
                    $hecho = $nivel >= $n || !empty($m[$col]);
                    $pasos[] = ['clave' => $k, 'titulo' => $t, 'hora' => $m[$col], 'estado' => $hecho ? 'hecho' : ($estado === 'fallido' ? 'omitido' : 'pendiente')];
                }
                if ($estado === 'fallido') {
                    $pasos[] = ['clave' => 'fallido', 'titulo' => 'Falló', 'hora' => $m['fallido_en'] ?? $m['creado'], 'estado' => 'mal'];
                }
            }
        }
        $r = ['mensaje' => ['id' => (int) $m['id'], 'direccion' => $m['direccion'], 'estado' => $m['estado'], 'texto' => (string) $m['texto'], 'tipo' => $m['tipo'],
                            'plantilla' => $m['plantilla'], 'linea' => $m['linea'], 'contacto' => Contactos::nombre($m), 'telefono' => $m['telefono'], 'creado' => $m['creado'],
                            'reintento_de' => $m['reintento_de'] !== null ? (int) $m['reintento_de'] : null,
                            'reintentado_por' => $m['reintentado_por'] !== null ? (int) $m['reintentado_por'] : null],
              'pasos' => $pasos, 'avisos' => []];
        if (in_array($m['estado'], ['fallido', 'bloqueado'], true) && $m['direccion'] === 'sale') {
            $codigo = $m['estado'] === 'fallido' ? self::codigoDe($m) : 0;
            $r['error'] = $m['estado'] === 'fallido'
                ? ['codigo' => $codigo, 'explicacion' => self::explicacion($codigo, (string) $m['error']), 'que_hacer' => self::queHacer($codigo)]
                : ['codigo' => 0, 'explicacion' => (string) $m['error'], 'que_hacer' => 'Sube el tope en Más → Gasto en Meta o mándalo gratis desde el celular.'];
        }
        if (!empty($m['wamid'])) {   // los avisos de Meta sobre este mensaje (de este mismo número)
            $a = $db->prepare('SELECT id, recibido, tipo, estado, error FROM webhook_log WHERE linea_id = ? AND cuerpo LIKE ? ORDER BY recibido, id LIMIT 30');
            $a->execute([$m['linea_id'], self::like((string) $m['wamid'])]);
            $r['avisos'] = $a->fetchAll();
        }
        return $r;
    }

    // ------------------------------------------------------------------ Salud del número

    /**
     * Chequeo de un número con Meta (es en vivo: tarda unos segundos). Cada revisión trae color (verde, amarillo, rojo), qué pasó y qué hacer.
     * @return array{color:string, revisiones:list<array{clave:string, titulo:string, color:string, detalle:string, que_hacer:string}>, numero?:array}
     */
    public static function salud(PDO $db, array $linea): array
    {
        $rev = [];
        $add = function (string $clave, string $titulo, string $color, string $detalle, string $que = '') use (&$rev) {
            $rev[] = ['clave' => $clave, 'titulo' => $titulo, 'color' => $color, 'detalle' => $detalle, 'que_hacer' => $que];
        };
        if (str_starts_with((string) $linea['phone_number_id'], Meta::PREFIJO_MUESTRA)) {
            $add('muestra', 'Cuenta de demostración', 'amarillo', Meta::AVISO_MUESTRA, '');
            return ['color' => 'amarillo', 'revisiones' => $rev];
        }
        $meta = Meta::deLinea($linea);
        // 1. Token y número
        $n = $meta->estadoNumero();
        $numero = null;
        if ($n['ok']) {
            $numero = $n;
            $add('token', 'Token de Meta', 'verde', 'El token funciona: Meta contesta y reconoce el número.');
            $est = (string) $n['estado'];
            if ($est !== '') {
                $bien = in_array($est, ['CONNECTED', 'AVAILABLE'], true);
                $mal = in_array($est, ['BANNED', 'RESTRICTED', 'DELETED', 'FLAGGED', 'UNPAIRED', 'UNPAIRED_UNVERIFIED'], true);
                $add('estado', 'Estado del número', $bien ? 'verde' : ($mal ? 'rojo' : 'amarillo'),
                     $bien ? 'El número está conectado.' : 'Meta dice que el número está: ' . $est . '.',
                     $bien ? '' : 'Entra al Administrador de WhatsApp en business.facebook.com y revisa el número. Si no se arregla, escríbele a Tukán al 098 366 2181.');
            }
            $cal = (string) $n['calidad'];
            if (in_array($cal, ['GREEN', 'YELLOW', 'RED'], true)) {
                $add('calidad', 'Calidad del número', ['GREEN' => 'verde', 'YELLOW' => 'amarillo', 'RED' => 'rojo'][$cal],
                     ['GREEN' => 'Calidad alta: tus clientes no te están reportando.', 'YELLOW' => 'Calidad media: algunos clientes bloquean o reportan tus mensajes.',
                      'RED' => 'Calidad baja: Meta puede limitar tus envíos.'][$cal],
                     $cal === 'GREEN' ? '' : Meta::A_CALIDAD);
            }
        } else {
            $caducado = ($n['clave'] ?? 0) === 190 || str_contains((string) ($n['error'] ?? ''), 'token');
            $add('token', 'Token de Meta', $caducado ? 'rojo' : 'amarillo', (string) $n['error'],
                 $caducado ? Meta::A_TOKEN : 'Revisa el internet del servidor y vuelve a revisar en unos minutos. Si sigue igual, pega un token nuevo en Más → Números conectados.');
        }
        // 2. ¿Meta nos avisa lo que llega a esta cuenta? (la app suscrita a la cuenta de WhatsApp)
        $s = $meta->appsSuscritas();
        if ($s['ok']) {
            $add('suscrita', 'Meta avisa los mensajes que llegan', $s['apps'] ? 'verde' : 'rojo',
                 $s['apps'] ? 'La app de Tukán está suscrita a tu cuenta de WhatsApp.' : 'La app de Tukán NO está suscrita a tu cuenta: los mensajes que te escriben no llegan al programa.',
                 $s['apps'] ? '' : 'Toca el botón "Suscribir ahora" de esta pantalla.');
        } else {
            $add('suscrita', 'Meta avisa los mensajes que llegan', empty($s['sin_waba']) ? 'amarillo' : 'rojo', (string) $s['error'],
                 !empty($s['sin_waba']) ? 'Entra a Más → Números conectados y escribe el identificador de la cuenta (WABA ID).' : 'Vuelve a revisar en unos minutos.');
        }
        // 3. Campos del webhook (messages y calls)
        $w = Meta::camposDelWebhook();
        if ($w['ok']) {
            $campos = $w['campos'];
            $llamadas = !empty($linea['llamadas_activo']);
            $faltan = array_values(array_diff($llamadas ? ['messages', 'calls'] : ['messages'], $campos));
            $sinCalls = !$llamadas && !in_array('calls', $campos, true);
            if (!$w['activo'] || in_array('messages', $faltan, true)) {
                $add('campos', 'Webhook: mensajes y llamadas', 'rojo', 'En la app de Meta no está encendido el aviso de "messages": no se enteran los mensajes que llegan.',
                     'Escríbele a Tukán al 098 366 2181: es un ajuste que se hace una sola vez en la app de Meta.');
            } elseif ($faltan) {
                $add('campos', 'Webhook: mensajes y llamadas', 'rojo', 'Falta encender el aviso "calls" en la app de Meta: las llamadas no se enteran.', Meta::A_SUSCRIBIR);
            } elseif ($sinCalls) {
                $add('campos', 'Webhook: mensajes y llamadas', 'amarillo', 'Están encendidos los avisos de "messages". Falta "calls" (solo lo necesitas si vas a usar llamadas).', Meta::A_SUSCRIBIR);
            } else {
                $add('campos', 'Webhook: mensajes y llamadas', 'verde', 'Están encendidos los avisos de "messages" y "calls".');
            }
        } else {
            $add('campos', 'Webhook: mensajes y llamadas', 'amarillo', !empty($w['sin_config']) ? 'Este servidor no tiene las claves de la app de Meta para revisar esto.' : (string) $w['error'],
                 !empty($w['sin_config']) ? 'Avísale a Tukán al 098 366 2181.' : 'Vuelve a revisar en unos minutos.');
        }
        // 4. Fallos de las últimas 24 horas (sin llamar a Meta)
        $st = $db->prepare("SELECT count(*) FROM mensajes WHERE linea_id = ? AND direccion = 'sale' AND estado = 'fallido' AND COALESCE(fallido_en, creado) > now() - interval '24 hours'");
        $st->execute([$linea['id']]);
        $f = (int) $st->fetchColumn();
        $add('fallos', 'Mensajes fallidos de las últimas 24 horas', $f >= self::PICO_FALLOS ? 'rojo' : ($f > 0 ? 'amarillo' : 'verde'),
             $f === 0 ? 'No falló ningún mensaje.' : ($f === 1 ? 'Falló 1 mensaje.' : "Fallaron $f mensajes."),
             $f === 0 ? '' : 'Mira abajo cuáles fueron y por qué fallaron.');
        $peor = 'verde';
        foreach ($rev as $x) {
            if (self::SEMAFORO[$x['color']] > self::SEMAFORO[$peor]) {
                $peor = $x['color'];
            }
        }
        return ['color' => $peor, 'revisiones' => $rev, 'numero' => $numero];
    }

    // ------------------------------------------------------------------ Aviso de pico de fallos

    /** Fallidos de un número en los últimos PICO_MINUTOS minutos. */
    public static function fallosRecientes(PDO $db, int $lineaId, ?DateTimeImmutable $ahora = null): int
    {
        $ahora ??= new DateTimeImmutable();
        $st = $db->prepare("SELECT count(*) FROM mensajes WHERE linea_id = ? AND direccion = 'sale' AND estado = 'fallido' AND COALESCE(fallido_en, creado) > ?");
        $st->execute([$lineaId, $ahora->modify('-' . self::PICO_MINUTOS . ' minutes')->format('c')]);
        return (int) $st->fetchColumn();
    }

    /**
     * Se llama cada vez que un mensaje falla. Si ya van PICO_FALLOS en PICO_MINUTOS minutos, avisa a los administradores de la cuenta
     * (Telegram y Push) y no vuelve a avisar de ese número hasta dentro de una hora. Nunca lanza errores. Devuelve true si avisó.
     */
    public static function revisarPico(PDO $db, int $lineaId, ?DateTimeImmutable $ahora = null): bool
    {
        try {
            $ahora ??= new DateTimeImmutable();
            $n = self::fallosRecientes($db, $lineaId, $ahora);
            if ($n < self::PICO_FALLOS) {
                return false;
            }
            $linea = Lineas::buscar($db, $lineaId);
            if (!$linea) {
                return false;
            }
            // Reserva el turno con un solo UPDATE/INSERT: dos fallos a la vez no mandan dos avisos
            $st = $db->prepare('INSERT INTO diagnostico_avisos (linea_id, ultimo) VALUES (?, ?)
                                ON CONFLICT (linea_id) DO UPDATE SET ultimo = EXCLUDED.ultimo WHERE diagnostico_avisos.ultimo <= ? RETURNING linea_id');
            $st->execute([$lineaId, $ahora->format('c'), $ahora->modify('-' . self::HORAS_ENTRE_AVISOS . ' hours')->format('c')]);
            if ($st->fetchColumn() === false) {
                return false;
            }
            self::avisar($db, $linea, $n, $ahora);
            return true;
        } catch (\Throwable $e) {
            error_log('tuwhatsapp diagnostico pico: ' . $e->getMessage());
            return false;
        }
    }

    private static function avisar(PDO $db, array $linea, int $n, DateTimeImmutable $ahora): void
    {
        // La causa que más se repite
        $st = $db->prepare("SELECT error_codigo, error FROM mensajes WHERE linea_id = ? AND direccion = 'sale' AND estado = 'fallido' AND COALESCE(fallido_en, creado) > ?");
        $st->execute([$linea['id'], $ahora->modify('-' . self::PICO_MINUTOS . ' minutes')->format('c')]);
        $cuenta = [];
        foreach ($st->fetchAll() as $f) {
            $c = self::codigoDe($f);
            $cuenta[$c] ??= ['n' => 0, 'texto' => (string) $f['error']];
            $cuenta[$c]['n']++;
        }
        uasort($cuenta, fn ($a, $b) => $b['n'] <=> $a['n']);
        $causa = self::explicacion((int) array_key_first($cuenta), (string) (reset($cuenta)['texto'] ?? ''));
        $armar = function (string $idioma) use ($linea, $n, $causa): string {
            return '⚠️ ' . $linea['nombre'] . ': ' . tukan_tr("Fallaron $n mensajes en los últimos " . self::PICO_MINUTOS . ' minutos.', $idioma) . "\n"
                . tukan_tr('Lo que más se repite:', $idioma) . ' ' . tukan_tr($causa, $idioma);
        };
        $empresa = (int) $linea['empresa_id'];
        try {
            Telegram::avisarAdmins($db, $empresa, $armar, '/?r=diagnostico', 'Abrir Diagnóstico');
        } catch (\Throwable $e) {
            error_log('tuwhatsapp diagnostico telegram: ' . $e->getMessage());
        }
        try {
            $st = $db->prepare("SELECT id FROM usuarios WHERE empresa_id = ? AND activo AND rol = 'admin'");
            $st->execute([$empresa]);
            Push::enviar($db, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)),
                         ['titulo' => 'WhatsApp: están fallando los envíos', 'texto' => $armar('es'), 'url' => '/?r=diagnostico', 'tag' => 'tuwa-diag-' . (int) $linea['id']]);
        } catch (\Throwable $e) {
            error_log('tuwhatsapp diagnostico push: ' . $e->getMessage());
        }
    }
}
