<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;

/**
 * Todo lo que sale por la API (pagado) pasa por aquí, para respetar el tope del mes:
 *  1. Se calcula cuánto costará (Gasto::estimar).
 *  2. Con el número bloqueado para que dos envíos a la vez no se pasen del tope, se suma lo gastado en el mes.
 *     Si se pasa del tope, no se envía (queda "bloqueado") y se ofrece mandarlo gratis desde el celular.
 *  3. Se envía a Meta. Si falla, no cuenta como gasto.
 */
final class Mensajeria
{
    public function __construct(private PDO $db, private ?DateTimeImmutable $ahora = null) {}

    private function ahora(): DateTimeImmutable
    {
        return $this->ahora ?? new DateTimeImmutable();
    }

    /** @return array{ok:bool, error?:string, bloqueado?:bool, ventana?:bool, costo?:float, id?:int} */
    public function texto(array $linea, array $contacto, string $texto, string $origen, ?int $usuarioId = null): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return ['ok' => false, 'error' => 'Escribe el mensaje.'];
        }
        $texto = Acortador::auto($this->db, $linea, $texto);   // (11 dic 2026) enlaces achicados si la cuenta lo tiene prendido
        if (mb_strlen($texto) > 4096) {
            return ['ok' => false, 'error' => 'El mensaje es muy largo (máximo 4096 letras).'];
        }
        if (!Gasto::ventanaAbierta($contacto, $this->ahora())) {
            return ['ok' => false, 'ventana' => true,
                    'error' => 'Pasaron más de 24 horas desde el último mensaje de esta persona: Meta solo deja enviar una plantilla aprobada. Usa "Enviar plantilla" o mándalo gratis desde el celular.'];
        }
        return $this->enviar($linea, $contacto, 'servicio', ['tipo' => 'texto', 'texto' => $texto, 'plantilla' => null], $origen, $usuarioId,
            fn (Meta $m) => $m->enviarTexto((string) $contacto['telefono'], $texto));
    }

    /**
     * Foto, audio, video o documento (ya guardado con Archivos::deSubida). El pie de foto es opcional.
     * @param array{tipo:string, mime:string, nombre:string, bytes:int, ruta:string} $archivo
     */
    public function medio(array $linea, array $contacto, array $archivo, string $pie, string $origen, ?int $usuarioId = null): array
    {
        if (!Gasto::ventanaAbierta($contacto, $this->ahora())) {
            return ['ok' => false, 'ventana' => true,
                    'error' => 'Pasaron más de 24 horas desde el último mensaje de esta persona: por el sistema solo se puede mandar una plantilla. Mándalo gratis desde el celular.'];
        }
        $pie = Acortador::auto($this->db, $linea, trim($pie));   // (11 dic 2026) acortador
        $etiqueta = ['imagen' => '[Foto]', 'audio' => '[Audio]', 'video' => '[Video]', 'documento' => '[Documento] ' . $archivo['nombre']][$archivo['tipo']] ?? '[Archivo]';
        $texto = $pie !== '' && $archivo['tipo'] !== 'audio' ? $pie : $etiqueta;
        $media = ['media_mime' => $archivo['mime'], 'media_nombre' => $archivo['nombre'], 'media_ruta' => $archivo['ruta'], 'media_bytes' => $archivo['bytes']];
        return $this->enviar($linea, $contacto, 'servicio', ['tipo' => $archivo['tipo'], 'texto' => $texto, 'plantilla' => null] + $media, $origen, $usuarioId,
            function (Meta $m) use ($contacto, $archivo, $pie) {
                $completa = Archivos::ruta($archivo['ruta']);
                if ($completa === null) {
                    return ['ok' => false, 'error' => 'No se encontró el archivo en el servidor.'];
                }
                $sub = $m->subirMedio($completa, $archivo['mime'], $archivo['nombre']);
                if (!$sub['ok']) {
                    return $sub;
                }
                return $m->enviarMedio((string) $contacto['telefono'], $archivo['tipo'], $sub['id'], $archivo['tipo'] === 'audio' ? '' : $pie, $archivo['nombre']);
            });
    }

    /**
     * Mensaje con botones (hasta 3) o lista (hasta 10). Lo usan las respuestas automáticas.
     * @param list<array{id:string,titulo:string}> $opciones
     */
    public function botones(array $linea, array $contacto, string $texto, array $opciones, string $origen, ?int $usuarioId = null, string $textoBoton = 'Ver opciones', bool $forzarLista = false): array
    {
        if (!$opciones) {
            return $this->texto($linea, $contacto, $texto, $origen, $usuarioId);
        }
        if (!Gasto::ventanaAbierta($contacto, $this->ahora())) {
            return ['ok' => false, 'ventana' => true, 'error' => 'La ventana de 24 horas está cerrada.'];
        }
        $texto = Acortador::auto($this->db, $linea, $texto);   // (11 dic 2026) acortador
        $resumen = $texto . "\n" . implode("\n", array_map(fn ($o) => '▸ ' . $o['titulo'], $opciones));
        return $this->enviar($linea, $contacto, 'servicio', ['tipo' => 'botones', 'texto' => mb_substr($resumen, 0, 4096), 'plantilla' => null], $origen, $usuarioId,
            fn (Meta $m) => $m->enviarBotones((string) $contacto['telefono'], $texto, $opciones, $textoBoton, $forzarLista));
    }

    /**
     * Botón que abre un formulario de WhatsApp (Flow). Solo con la ventana de 24 horas abierta y respetando el tope del mes.
     * @param array{flow_id:string,token:string,texto:string,boton:string,pantalla:string,borrador?:bool} $p
     */
    public function formulario(array $linea, array $contacto, array $p, string $origen, ?int $usuarioId = null): array
    {
        if (!Gasto::ventanaAbierta($contacto, $this->ahora())) {
            return ['ok' => false, 'ventana' => true,
                    'error' => 'Pasaron más de 24 horas desde el último mensaje de esta persona: un formulario solo se puede mandar si te escribió hace menos de 24 horas.'];
        }
        $resumen = '📋 ' . $p['texto'] . "\n▸ " . $p['boton'];
        return $this->enviar($linea, $contacto, 'servicio', ['tipo' => 'botones', 'texto' => mb_substr($resumen, 0, 4096), 'plantilla' => null], $origen, $usuarioId,
            fn (Meta $m) => $m->enviarFormulario((string) $contacto['telefono'], $p));
    }

    /** @var array<string,string> archivos ya subidos a Meta en esta ejecución: número|ruta => media id */
    private static array $mediaSubidos = [];

    /** @param array{nombre:string,idioma:string,categoria:string,cuerpo:string} $p */
    public function plantilla(array $linea, array $contacto, array $p, array $datos, string $origen, ?int $usuarioId = null, ?array $archivo = null): array
    {
        $adjunto = (string) ($p['adjunto'] ?? '');
        if ($adjunto !== '') {   // la plantilla lleva PDF/video/imagen arriba: el que se subió ahora o, si no, el guardado al crearla
            $archivo = $archivo ?? PlantillaAdjuntos::buscar($this->db, (int) $linea['id'], (string) $p['nombre'], (string) $p['idioma']);
            $simple = Plantillas::ADJUNTOS[$adjunto][0] ?? 'archivo';
            if ($archivo === null || Archivos::ruta((string) $archivo['ruta']) === null) {
                return ['ok' => false, 'error' => 'Esta plantilla lleva un ' . $simple . ' arriba: elige el archivo para enviarla.'];
            }
            try {
                PlantillaAdjuntos::revisar($adjunto, $archivo);
            } catch (\RuntimeException $e) {
                return ['ok' => false, 'error' => $e->getMessage()];
            }
        }
        $cuerpo = (string) $p['cuerpo'];
        foreach (array_values($datos) as $i => $v) {
            if (trim((string) $v) === '') {
                return ['ok' => false, 'error' => 'Completa el dato {{' . ($i + 1) . '}} de la plantilla.'];
            }
            $cuerpo = str_replace('{{' . ($i + 1) . '}}', (string) $v, $cuerpo);
        }
        $categoria = isset(Gasto::CATEGORIAS[$p['categoria']]) ? $p['categoria'] : 'marketing';
        return $this->enviar($linea, $contacto, $categoria, ['tipo' => 'plantilla', 'texto' => $cuerpo, 'plantilla' => $p['nombre'] . ' (' . $p['idioma'] . ')', 'datos' => array_values(array_map('strval', $datos))],
            $origen, $usuarioId, function (Meta $m) use ($contacto, $p, $datos, $adjunto, $archivo, $linea) {
                $ad = null;
                if ($adjunto !== '') {
                    $clave = $linea['phone_number_id'] . '|' . $archivo['ruta'];
                    if (!isset(self::$mediaSubidos[$clave])) {   // se sube una vez y se reutiliza (campañas)
                        $s = $m->subirMedio((string) Archivos::ruta((string) $archivo['ruta']), (string) $archivo['mime'], (string) $archivo['nombre']);
                        if (!$s['ok']) {
                            return $s;
                        }
                        self::$mediaSubidos[$clave] = $s['id'];
                    }
                    $ad = ['formato' => $adjunto, 'id' => self::$mediaSubidos[$clave], 'nombre' => (string) $archivo['nombre']];
                }
                return $m->enviarPlantilla((string) $contacto['telefono'], (string) $p['nombre'], (string) $p['idioma'], $datos, $ad);
            });
    }

    /**
     * Texto automático justo después de que el cliente llamó (por ejemplo el horario si llamó fuera de horario).
     * No se revisa la ventana de 24 horas aquí: si Meta no lo deja, queda en el chat como "falló" con el motivo.
     */
    public function textoTrasLlamada(array $linea, array $contacto, string $texto): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return ['ok' => false, 'error' => 'Sin texto.'];
        }
        return $this->enviar($linea, $contacto, 'servicio', ['tipo' => 'texto', 'texto' => mb_substr($texto, 0, 4096), 'plantilla' => null], 'auto', null,
            fn (Meta $m) => $m->enviarTexto((string) $contacto['telefono'], mb_substr($texto, 0, 4096)));
    }

    /** Botón de Meta para que el cliente dé permiso de llamarlo (solo con la ventana de 24 horas abierta). */
    public function permisoLlamada(array $linea, array $contacto, string $texto, string $origen, ?int $usuarioId = null): array
    {
        if (!Gasto::ventanaAbierta($contacto, $this->ahora())) {
            return ['ok' => false, 'ventana' => true,
                    'error' => 'El pedido de permiso para llamar solo se puede mandar si el cliente te escribió en las últimas 24 horas.'];
        }
        return $this->enviar($linea, $contacto, 'servicio', ['tipo' => 'texto', 'texto' => '📞 ' . $texto . ' [botón: permiso para llamar]', 'plantilla' => null], $origen, $usuarioId,
            fn (Meta $m) => $m->pedirPermisoLlamada((string) $contacto['telefono'], $texto));
    }

    private function enviar(array $linea, array $contacto, string $categoria, array $msg, string $origen, ?int $usuarioId, callable $llamar): array
    {
        if (!Empresas::alDiaPorLinea($this->db, $linea)) {
            return ['ok' => false, 'error' => 'La cuenta no está al día: no se puede enviar por el sistema.' . (function_exists('en_app_ios') && en_app_ios() ? '' : ' Escribe a Tukán para renovarla.')];
        }
        $ahora = $this->ahora();
        $costo = Lineas::esPrueba($linea) ? 0.0 : Gasto::estimar($this->db, $categoria, $contacto, $ahora);   // números de prueba de Meta: gratis
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT pg_advisory_xact_lock(?)')->execute([(int) $linea['id']]);
            $gastado = Gasto::delMes($this->db, (int) $linea['id'], $ahora);
            $tope = (float) $linea['tope_mensual'];
            $bloqueado = $costo > 0 && ($gastado + $costo) > $tope + 1e-9;
            $st = $this->db->prepare("INSERT INTO mensajes (linea_id, contacto_id, direccion, origen, tipo, texto, plantilla, estado, error, categoria, costo, usuario_id, creado,
                                          media_mime, media_nombre, media_ruta, media_bytes, plantilla_datos)
                                      VALUES (?, ?, 'sale', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
            $st->execute([
                $linea['id'], $contacto['id'], $origen, $msg['tipo'], $msg['texto'], $msg['plantilla'],
                $bloqueado ? 'bloqueado' : 'enviando',
                $bloqueado ? 'Tope del mes alcanzado (' . self::d($gastado) . ' de ' . self::d($tope) . ')' : null,
                $categoria, $bloqueado ? 0 : $costo, $usuarioId, $ahora->format('c'),
                $msg['media_mime'] ?? null, $msg['media_nombre'] ?? null, $msg['media_ruta'] ?? null, $msg['media_bytes'] ?? null,
                json_encode($msg['datos'] ?? [], JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int) $st->fetchColumn();
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        if ($bloqueado) {
            return ['ok' => false, 'bloqueado' => true, 'id' => $id,
                    'error' => 'No se envió: llegaste al tope del mes (' . self::d($gastado) . ' de ' . self::d($tope) . '). Mándalo gratis desde el celular o sube el tope en Gasto.'];
        }
        $r = $llamar(Meta::deLinea($linea));
        if (!$r['ok']) {
            $this->db->prepare("UPDATE mensajes SET estado = 'fallido', error = ?, costo = 0, error_codigo = NULLIF(?, 0), fallido_en = ? WHERE id = ?")
               ->execute([$r['error'], (int) ($r['clave'] ?? 0), $ahora->format('c'), $id]);
            Diagnostico::revisarPico($this->db, (int) $linea['id'], $ahora);
            return ['ok' => false, 'error' => $r['error'], 'id' => $id, 'ventana' => ($r['codigo'] ?? 0) === 131047];
        }
        $this->db->prepare("UPDATE mensajes SET estado = 'enviado', wamid = NULLIF(?, ''), enviado_en = COALESCE(enviado_en, ?) WHERE id = ? AND estado = 'enviando'")
           ->execute([$r['wamid'], $ahora->format('c'), $id]);
        if ($costo > 0) {
            Avisos::revisar($this->db, $linea, $ahora);
        }
        Eventos::emitir($this->db, $linea, 'mensaje_enviado', ['mensaje_id' => $id]);   // avisos a otros sistemas (módulo E)
        return ['ok' => true, 'costo' => $costo, 'id' => $id];
    }

    private static function d(float $v): string
    {
        return '$' . number_format($v, 2, ',', '.');
    }
}
