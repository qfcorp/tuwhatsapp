<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Formularios de WhatsApp (los "Flows" de Meta): el cliente abre un formulario DENTRO del chat, lo llena y toca Enviar.
 * (NO son los chatbots por pasos: esos están en src/Flujos.php.)
 *
 * Qué hace este módulo (clave de módulo "formularios", viene en el plan todo incluido):
 *  - Crear formularios en Meta desde 3 plantillas en español (contacto, reserva de cita y encuesta CSAT) con un editor simple de
 *    preguntas: el programa arma el Flow JSON válido, la persona nunca escribe JSON. También hay un modo avanzado (pegar el JSON).
 *  - Publicar, dejar obsoleto, borrar borradores, copiar uno publicado para cambiarlo y ver la vista previa (todo con la Graph API).
 *  - Enviarlos desde el chat (respeta la ventana de 24 horas y el tope de gasto) o desde un paso "formulario" de un chatbot.
 *  - Recibir lo que contestan (webhook: interactive/nfm_reply), guardarlo en flow_respuestas, mostrarlo en el chat como tarjeta,
 *    exportarlo a Excel (CSV) y MAPEARLO al contacto: campos personalizados, nombre, notas, etiqueta y etapa del embudo.
 *
 * Solo formularios SIN servidor de datos (sin data endpoint ni cifrado): las pantallas y las preguntas viven en el Flow JSON.
 *
 * Seguridad: el flow_token lo inventamos nosotros al enviar (aleatorio, guardado en formulario_envios). Una respuesta solo cuenta
 * (mapeo, chatbot) si su token existe, es de ESTE número y de ESTE contacto. Lo que llega se limita en tamaño y se limpia; todo se
 * escapa al mostrarlo. Cada consulta va filtrada por número (linea_id), así que una empresa nunca ve lo de otra.
 */
final class FormulariosWa
{
    /** Versión del Flow JSON que se arma (la vigente de Meta). */
    public const VERSION_JSON = '7.2';
    public const MAX_JSON = 200000;        // bytes del Flow JSON que se acepta pegado
    public const MAX_RESPUESTA = 20000;    // bytes del response_json que se acepta de Meta
    public const MAX_PREGUNTAS = 20;
    public const MAX_RESPUESTAS_POR_ENVIO = 5;

    public const CATEGORIAS = [
        'LEAD_GENERATION' => 'Captar clientes interesados', 'CONTACT_US' => 'Contacto', 'APPOINTMENT_BOOKING' => 'Reservas y citas',
        'SURVEY' => 'Encuesta', 'CUSTOMER_SUPPORT' => 'Soporte al cliente', 'SIGN_UP' => 'Registro', 'SIGN_IN' => 'Ingreso', 'OTHER' => 'Otro',
    ];
    public const ESTADOS = ['borrador' => 'Borrador', 'publicado' => 'Publicado', 'obsoleto' => 'Obsoleto', 'bloqueado' => 'Bloqueado', 'limitado' => 'Limitado'];
    private const ESTADOS_META = ['DRAFT' => 'borrador', 'PUBLISHED' => 'publicado', 'DEPRECATED' => 'obsoleto', 'BLOCKED' => 'bloqueado', 'THROTTLED' => 'limitado'];

    /** tipo de pregunta => [nombre, letras que caben en la etiqueta (límite de Meta)] */
    public const TIPOS_PREGUNTA = [
        'texto' => ['Texto corto', 20], 'email' => ['Correo', 20], 'telefono' => ['Teléfono', 20], 'numero' => ['Número', 20],
        'parrafo' => ['Texto largo', 20], 'lista' => ['Lista desplegable', 20], 'opciones' => ['Una opción (botones)', 30],
        'multiple' => ['Varias opciones', 30], 'si_no' => ['Sí o No', 30], 'calificacion' => ['Calificación de 1 a 5', 30], 'fecha' => ['Fecha', 40],
    ];
    private const CON_OPCIONES = ['lista', 'opciones', 'multiple'];
    private const CALIFICACION = ['1' => '1 - Muy mala', '2' => '2 - Mala', '3' => '3 - Regular', '4' => '4 - Buena', '5' => '5 - Excelente'];
    /** Dónde guardar una respuesta en el contacto (además de "campo:<clave>"). */
    public const DESTINOS = ['' => 'No guardar', 'nombre' => 'Nombre del contacto', 'notas' => 'Notas del contacto'];

    // ------------------------------------------------------------------ plantillas y editor simple

    /** Las 3 plantillas listas. */
    public static function plantillas(): array
    {
        return [
            'contacto' => [
                'titulo_plantilla' => 'Formulario de contacto o solicitud', 'nombre' => 'Formulario de contacto', 'categoria' => 'CONTACT_US',
                'descripcion' => 'Pide nombre, correo y lo que necesita. Sirve para solicitudes, cotizaciones y reclamos.',
                'def' => ['plantilla' => 'contacto', 'titulo' => 'Contáctanos', 'intro' => 'Déjanos tus datos y te escribimos pronto.', 'boton' => 'Enviar',
                          'texto_envio' => 'Para atenderte mejor, completa este formulario 👇', 'boton_envio' => 'Abrir formulario',
                          'preguntas' => [
                              ['id' => 'nombre', 'tipo' => 'texto', 'etiqueta' => 'Tu nombre', 'requerida' => true, 'ayuda' => '', 'opciones' => []],
                              ['id' => 'correo', 'tipo' => 'email', 'etiqueta' => 'Tu correo', 'requerida' => false, 'ayuda' => '', 'opciones' => []],
                              ['id' => 'necesitas', 'tipo' => 'parrafo', 'etiqueta' => '¿Qué necesitas?', 'requerida' => true, 'ayuda' => 'Cuéntanos con detalle', 'opciones' => []],
                          ]],
                'mapeo' => ['campos' => ['nombre' => 'nombre', 'necesitas' => 'notas'], 'etiqueta' => 'formulario', 'etapa' => 'interesado'],
            ],
            'cita' => [
                'titulo_plantilla' => 'Reserva de cita con fecha y hora', 'nombre' => 'Reserva de cita', 'categoria' => 'APPOINTMENT_BOOKING',
                'descripcion' => 'El cliente elige el servicio, el día y la hora que le conviene.',
                'def' => ['plantilla' => 'cita', 'titulo' => 'Reserva tu cita', 'intro' => 'Elige el día y la hora y te confirmamos.', 'boton' => 'Reservar',
                          'texto_envio' => 'Reserva tu cita aquí 👇', 'boton_envio' => 'Reservar cita',
                          'preguntas' => [
                              ['id' => 'nombre', 'tipo' => 'texto', 'etiqueta' => 'Tu nombre', 'requerida' => true, 'ayuda' => '', 'opciones' => []],
                              ['id' => 'servicio', 'tipo' => 'lista', 'etiqueta' => 'Servicio', 'requerida' => true, 'ayuda' => '', 'opciones' => ['Consulta', 'Revisión', 'Otro']],
                              ['id' => 'fecha', 'tipo' => 'fecha', 'etiqueta' => 'Día de la cita', 'requerida' => true, 'ayuda' => '', 'opciones' => []],
                              ['id' => 'hora', 'tipo' => 'lista', 'etiqueta' => 'Hora', 'requerida' => true, 'ayuda' => '',
                               'opciones' => ['08:00', '09:00', '10:00', '11:00', '12:00', '14:00', '15:00', '16:00', '17:00']],
                              ['id' => 'comentarios', 'tipo' => 'parrafo', 'etiqueta' => 'Comentarios', 'requerida' => false, 'ayuda' => 'Opcional', 'opciones' => []],
                          ]],
                'mapeo' => ['campos' => ['nombre' => 'nombre'], 'etiqueta' => 'cita', 'etapa' => 'interesado'],
            ],
            'csat' => [
                'titulo_plantilla' => 'Encuesta de satisfacción (CSAT, de 1 a 5)', 'nombre' => 'Encuesta de satisfacción', 'categoria' => 'SURVEY',
                'descripcion' => 'Pide una calificación de 1 a 5 y un comentario. El promedio sale en Reportes.',
                'def' => ['plantilla' => 'csat', 'titulo' => 'Tu opinión', 'intro' => '¿Qué tan satisfecho quedaste con nuestra atención? Tu respuesta nos ayuda a mejorar.', 'boton' => 'Enviar opinión',
                          'texto_envio' => 'Gracias por escribirnos. ¿Nos regalas 1 minuto para calificar la atención? 🙏', 'boton_envio' => 'Calificar',
                          'preguntas' => [
                              ['id' => 'calificacion', 'tipo' => 'calificacion', 'etiqueta' => 'Califica nuestra atención', 'requerida' => true, 'ayuda' => '', 'opciones' => []],
                              ['id' => 'comentario', 'tipo' => 'parrafo', 'etiqueta' => 'Comentario', 'requerida' => false, 'ayuda' => 'Opcional', 'opciones' => []],
                          ]],
                'mapeo' => ['campos' => ['comentario' => 'notas'], 'etiqueta' => '', 'etapa' => ''],
            ],
        ];
    }

    /** "Tu nombre completo" -> "tu_nombre_completo" (llave de la pregunta; sin repetir). */
    private static function llave(string $etiqueta, array $usadas): string
    {
        $c = str_replace(' ', '_', Reglas::simple($etiqueta));
        $c = (string) preg_replace('/[^a-z0-9_]/', '', $c);
        if ($c === '' || !ctype_alpha($c[0])) {
            $c = 'p_' . $c;
        }
        $c = rtrim(mb_substr($c, 0, 26), '_');
        if ($c === '' || in_array($c, ['flow_token', 'form'], true)) {
            $c = 'pregunta';
        }
        $base = $c;
        for ($n = 2; in_array($c, $usadas, true); $n++) {
            $c = $base . '_' . $n;
        }
        return $c;
    }

    /**
     * Limpia el editor simple (viene del formulario del panel o de una plantilla) y lanza errores en palabras simples.
     * @return array{plantilla:string,titulo:string,intro:string,boton:string,texto_envio:string,boton_envio:string,preguntas:list<array>}
     */
    public static function definicionLimpia(array $d): array
    {
        $titulo = trim((string) ($d['titulo'] ?? ''));
        if ($titulo === '' || mb_strlen($titulo) > 30) {
            throw new RuntimeException('El título del formulario es obligatorio y puede tener hasta 30 letras.');
        }
        $boton = trim((string) ($d['boton'] ?? '')) ?: 'Enviar';
        if (mb_strlen($boton) > 35) {
            throw new RuntimeException('El botón de enviar puede tener hasta 35 letras.');
        }
        $intro = trim((string) ($d['intro'] ?? ''));
        if (mb_strlen($intro) > 600) {
            throw new RuntimeException('El texto de arriba es muy largo (máximo 600 letras).');
        }
        $textoEnvio = trim((string) ($d['texto_envio'] ?? '')) ?: 'Completa este formulario 👇';
        $botonEnvio = trim((string) ($d['boton_envio'] ?? '')) ?: 'Abrir formulario';
        if (mb_strlen($textoEnvio) > 1000 || mb_strlen($botonEnvio) > 30) {
            throw new RuntimeException('El mensaje para mandar el formulario (hasta 1000 letras) o su botón (hasta 30) es muy largo.');
        }
        $preguntas = [];
        $usadas = [];
        foreach (array_values((array) ($d['preguntas'] ?? [])) as $q) {
            if (!is_array($q) || !empty($q['borrar'])) {
                continue;
            }
            $etiqueta = trim((string) ($q['etiqueta'] ?? ''));
            if ($etiqueta === '') {
                continue;   // fila vacía del editor
            }
            $tipo = (string) ($q['tipo'] ?? 'texto');
            if (!isset(self::TIPOS_PREGUNTA[$tipo])) {
                throw new RuntimeException('La pregunta «' . mb_substr($etiqueta, 0, 30) . '» tiene un tipo que no existe.');
            }
            $max = self::TIPOS_PREGUNTA[$tipo][1];
            if (mb_strlen($etiqueta) > $max) {
                throw new RuntimeException('La pregunta «' . mb_substr($etiqueta, 0, 30) . '…» es muy larga: en "' . self::TIPOS_PREGUNTA[$tipo][0] . '" caben ' . $max
                    . ' letras. Acórtala y, si necesitas explicar más, usa el espacio de ayuda.');
            }
            $ayuda = trim((string) ($q['ayuda'] ?? ''));
            if (mb_strlen($ayuda) > 80) {
                throw new RuntimeException('La ayuda de «' . $etiqueta . '» puede tener hasta 80 letras.');
            }
            $opciones = [];
            if (in_array($tipo, self::CON_OPCIONES, true)) {
                $crudas = is_array($q['opciones'] ?? null) ? $q['opciones'] : (preg_split('/\R/', (string) ($q['opciones'] ?? '')) ?: []);
                foreach ($crudas as $o) {
                    $o = trim((string) $o);
                    if ($o === '') {
                        continue;
                    }
                    if (mb_strlen($o) > 30) {
                        throw new RuntimeException('Una opción de «' . $etiqueta . '» es muy larga (máximo 30 letras): ' . mb_substr($o, 0, 30) . '…');
                    }
                    if (!in_array($o, $opciones, true)) {
                        $opciones[] = $o;
                    }
                }
                $tope = $tipo === 'lista' ? 40 : 20;
                if (count($opciones) < ($tipo === 'multiple' ? 1 : 2) || count($opciones) > $tope) {
                    throw new RuntimeException('«' . $etiqueta . '»: escribe entre ' . ($tipo === 'multiple' ? 1 : 2) . ' y ' . $tope . ' opciones, una por línea.');
                }
            }
            $id = (string) ($q['id'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9_]{0,29}$/', $id) || in_array($id, $usadas, true) || in_array($id, ['flow_token', 'form'], true)) {
                $id = self::llave($etiqueta, $usadas);
            }
            $usadas[] = $id;
            $preguntas[] = ['id' => $id, 'tipo' => $tipo, 'etiqueta' => $etiqueta, 'requerida' => !empty($q['requerida']),
                            'ayuda' => in_array($tipo, ['texto', 'email', 'telefono', 'numero', 'parrafo'], true) ? $ayuda : '', 'opciones' => $opciones];
        }
        if (!$preguntas) {
            throw new RuntimeException('Agrega al menos una pregunta.');
        }
        if (count($preguntas) > self::MAX_PREGUNTAS) {
            throw new RuntimeException('Máximo ' . self::MAX_PREGUNTAS . ' preguntas por formulario.');
        }
        $plantilla = (string) ($d['plantilla'] ?? '');
        return ['plantilla' => isset(self::plantillas()[$plantilla]) ? $plantilla : 'propio', 'titulo' => $titulo, 'intro' => $intro, 'boton' => $boton,
                'texto_envio' => $textoEnvio, 'boton_envio' => $botonEnvio, 'preguntas' => $preguntas];
    }

    /** Lo que llega del formulario del editor (p[i][...]) a la forma que entiende definicionLimpia(). */
    public static function definicionDePost(array $post, array $anterior = []): array
    {
        $ps = [];
        foreach ((array) ($post['p'] ?? []) as $q) {
            if (is_array($q)) {
                $ps[] = $q;
            }
        }
        return self::definicionLimpia(['plantilla' => $anterior['plantilla'] ?? 'propio', 'titulo' => $post['titulo'] ?? '', 'intro' => $post['intro'] ?? '',
            'boton' => $post['boton'] ?? '', 'texto_envio' => $post['texto_envio'] ?? '', 'boton_envio' => $post['boton_envio'] ?? '', 'preguntas' => $ps]);
    }

    /** Arma el Flow JSON (una pantalla con todas las preguntas y el botón de enviar). */
    public static function construirJson(array $def): array
    {
        $def = self::definicionLimpia($def);
        $hijos = [];
        $payload = [];
        foreach ($def['preguntas'] as $q) {
            $hijos[] = self::componente($q);
            $payload[$q['id']] = '${form.' . $q['id'] . '}';
        }
        $hijos[] = ['type' => 'Footer', 'label' => $def['boton'], 'on-click-action' => ['name' => 'complete', 'payload' => $payload]];
        $contenido = [['type' => 'TextHeading', 'text' => $def['titulo']]];
        if ($def['intro'] !== '') {
            $contenido[] = ['type' => 'TextBody', 'text' => $def['intro']];
        }
        $contenido[] = ['type' => 'Form', 'name' => 'form', 'children' => $hijos];
        return ['version' => self::VERSION_JSON, 'screens' => [[
            'id' => 'FORMULARIO', 'title' => $def['titulo'], 'terminal' => true, 'success' => true,
            'layout' => ['type' => 'SingleColumnLayout', 'children' => $contenido],
        ]]];
    }

    private static function componente(array $q): array
    {
        $base = ['name' => $q['id'], 'label' => $q['etiqueta'], 'required' => (bool) $q['requerida']];
        $ayuda = $q['ayuda'] !== '' ? ['helper-text' => $q['ayuda']] : [];
        $fuente = fn (array $titulos) => array_map(fn ($t) => ['id' => $t, 'title' => $t], $titulos);
        return match ($q['tipo']) {
            'texto' => ['type' => 'TextInput', 'input-type' => 'text'] + $base + $ayuda,
            'email' => ['type' => 'TextInput', 'input-type' => 'email'] + $base + $ayuda,
            'telefono' => ['type' => 'TextInput', 'input-type' => 'phone'] + $base + $ayuda,
            'numero' => ['type' => 'TextInput', 'input-type' => 'number'] + $base + $ayuda,
            'parrafo' => ['type' => 'TextArea'] + $base + $ayuda,
            'lista' => ['type' => 'Dropdown'] + $base + ['data-source' => $fuente($q['opciones'])],
            'opciones' => ['type' => 'RadioButtonsGroup'] + $base + ['data-source' => $fuente($q['opciones'])],
            'multiple' => ['type' => 'CheckboxGroup'] + $base + ['data-source' => $fuente($q['opciones'])],
            'si_no' => ['type' => 'RadioButtonsGroup'] + $base + ['data-source' => [['id' => 'Sí', 'title' => 'Sí'], ['id' => 'No', 'title' => 'No']]],
            'calificacion' => ['type' => 'RadioButtonsGroup'] + $base + ['data-source' => array_map(fn ($id, $t) => ['id' => (string) $id, 'title' => $t], array_keys(self::CALIFICACION), self::CALIFICACION)],
            default => ['type' => 'DatePicker'] + $base,
        };
    }

    // ------------------------------------------------------------------ Flow JSON pegado (modo avanzado): revisar antes de mandarlo a Meta

    /**
     * Revisa lo básico de un Flow JSON antes de mandarlo (tamaño, que sea JSON, versión, pantallas y que no pida servidor de datos).
     * Meta hace la revisión completa y sus errores se muestran aparte. Devuelve el JSON ya leído o lanza un error claro.
     */
    public static function validarJson(string $json): array
    {
        $json = trim($json);
        if ($json === '') {
            throw new RuntimeException('Pega el contenido del formulario (el Flow JSON).');
        }
        if (strlen($json) > self::MAX_JSON) {
            throw new RuntimeException('El contenido es demasiado grande (máximo ' . intdiv(self::MAX_JSON, 1000) . ' mil caracteres).');
        }
        $d = json_decode($json, true, 40);
        if (!is_array($d) || array_is_list($d)) {
            throw new RuntimeException('Eso no es un JSON válido. Revisa que empiece con { y que no falten comas, comillas o llaves.');
        }
        if (!preg_match('/^\d{1,2}\.\d{1,2}$/', (string) ($d['version'] ?? ''))) {
            throw new RuntimeException('Falta la versión: arriba debe decir "version": "' . self::VERSION_JSON . '".');
        }
        if (!empty($d['data_api_version']) || !empty($d['routing_model']) && str_contains($json, 'data_exchange')) {
            throw new RuntimeException('Por ahora no se pueden usar formularios con servidor de datos (data_exchange). Usa solo pantallas y botones.');
        }
        if (str_contains($json, '"data_exchange"') || str_contains($json, '"endpoint_uri"') || str_contains($json, '"data_channel_uri"')) {
            throw new RuntimeException('Por ahora no se pueden usar formularios con servidor de datos (data_exchange). Usa solo pantallas y botones.');
        }
        $pantallas = $d['screens'] ?? null;
        if (!is_array($pantallas) || !array_is_list($pantallas) || !$pantallas || count($pantallas) > 30) {
            throw new RuntimeException('El formulario necesita entre 1 y 30 pantallas ("screens").');
        }
        $ids = [];
        $terminal = false;
        foreach ($pantallas as $p) {
            $id = is_array($p) ? (string) ($p['id'] ?? '') : '';
            if (!preg_match('/^[A-Za-z_]{1,60}$/', $id)) {
                throw new RuntimeException('Cada pantalla necesita un "id" con solo letras y guion bajo (sin números ni espacios), por ejemplo FORMULARIO.');
            }
            if (isset($ids[$id])) {
                throw new RuntimeException('Hay dos pantallas con el mismo id: ' . $id . '.');
            }
            $ids[$id] = true;
            if (!is_array($p['layout']['children'] ?? null)) {
                throw new RuntimeException('La pantalla ' . $id . ' no tiene contenido ("layout" con "children").');
            }
            $terminal = $terminal || !empty($p['terminal']);
        }
        if (!$terminal) {
            throw new RuntimeException('Alguna pantalla debe ser la última: agrega "terminal": true (y un botón que complete el formulario).');
        }
        return $d;
    }

    /** Id de la primera pantalla (con ella se abre el formulario). */
    private static function primeraPantalla(array $flow): string
    {
        return (string) ($flow['screens'][0]['id'] ?? '');
    }

    /** Errores de Meta en palabras simples, una línea cada uno. @return list<string> */
    public static function explicarErrores(array $errores): array
    {
        $tipos = [
            'JSON_PARSING_ERROR' => 'No se puede leer el JSON (revisa comas, llaves y comillas)',
            'INVALID_PROPERTY_VALUE' => 'Un valor no es válido',
            'INVALID_PROPERTY' => 'Hay una propiedad que no corresponde',
            'INVALID_PROPERTY_KEY' => 'Hay un nombre de propiedad que no existe',
            'MISSING_PROPERTY' => 'Falta un dato obligatorio',
            'INVALID_SCREEN_TRANSITION' => 'Una pantalla no puede ir a la otra',
            'INVALID_VERSION' => 'La versión del formulario no es válida',
            'DUPLICATE_ID' => 'Hay un nombre repetido',
            'INVALID_ROUTING_MODEL' => 'El orden de las pantallas no es válido',
        ];
        $r = [];
        foreach ($errores as $e) {
            $t = $tipos[(string) ($e['error'] ?? '')] ?? 'Meta encontró un problema';
            $r[] = $t . (!empty($e['linea']) ? ' (línea ' . (int) $e['linea'] . ')' : '') . (($e['mensaje'] ?? '') !== '' ? ': ' . $e['mensaje'] : '.');
        }
        return $r;
    }

    // ------------------------------------------------------------------ guardar y leer (siempre por número)

    /** @return list<array> */
    public static function lista(PDO $db, int $lineaId): array
    {
        $st = $db->prepare("SELECT f.*, (SELECT count(*) FROM flow_respuestas r WHERE r.formulario_id = f.id AND r.verificado) AS n_respuestas
                            FROM formularios f WHERE f.linea_id = ? ORDER BY (f.estado = 'publicado') DESC, f.id DESC");
        $st->execute([$lineaId]);
        return $st->fetchAll();
    }

    public static function buscar(PDO $db, int $lineaId, int $id): ?array
    {
        $st = $db->prepare('SELECT * FROM formularios WHERE id = ? AND linea_id = ?');
        $st->execute([$id, $lineaId]);
        return $st->fetch() ?: null;
    }

    /** Los que se pueden mandar a un cliente (publicados). */
    public static function publicados(PDO $db, int $lineaId): array
    {
        $st = $db->prepare("SELECT * FROM formularios WHERE linea_id = ? AND estado = 'publicado' AND flow_id <> '' ORDER BY nombre");
        $st->execute([$lineaId]);
        return $st->fetchAll();
    }

    public static function definicion(array $f): ?array
    {
        $d = json_decode((string) ($f['definicion'] ?? ''), true);
        return is_array($d) && isset($d['preguntas']) ? $d : null;
    }

    public static function erroresDe(array $f): array
    {
        $e = json_decode((string) ($f['errores'] ?? '[]'), true);
        return is_array($e) ? $e : [];
    }

    public static function mapeo(array $f): array
    {
        $m = json_decode((string) ($f['mapeo'] ?? '{}'), true);
        $m = is_array($m) ? $m : [];
        return ['campos' => is_array($m['campos'] ?? null) ? $m['campos'] : [], 'etiqueta' => (string) ($m['etiqueta'] ?? ''), 'etapa' => (string) ($m['etapa'] ?? '')];
    }

    /** Crea el formulario en Meta (como borrador) a partir de una plantilla y lo guarda aquí. */
    public static function crearDesdePlantilla(PDO $db, array $linea, string $clave, string $nombre): int
    {
        $p = self::plantillas()[$clave] ?? null;
        if ($p === null) {
            throw new RuntimeException('Elige una de las plantillas.');
        }
        $nombre = mb_substr(trim($nombre) ?: $p['nombre'], 0, 80);
        $def = self::definicionLimpia($p['def']);
        $json = self::construirJson($def);
        $texto = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $r = Meta::deLinea($linea)->crearFormulario($nombre, [$p['categoria']], (string) $texto);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no creó el formulario: ' . $r['error']);
        }
        return self::insertar($db, (int) $linea['id'], $r['id'], $nombre, $p['categoria'], 'borrador', $clave, $def, (string) $texto, $r['errores'], $p['mapeo']);
    }

    private static function insertar(PDO $db, int $lineaId, string $flowId, string $nombre, string $categoria, string $estado, string $plantilla, ?array $def, string $json, array $errores, array $mapeo): int
    {
        $st = $db->prepare('INSERT INTO formularios (linea_id, flow_id, nombre, categoria, estado, plantilla, definicion, flow_json, pantalla, errores, mapeo)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id');
        $flow = $json !== '' ? json_decode($json, true) : null;
        $st->execute([$lineaId, $flowId, $nombre, $categoria, $estado, $plantilla, $def ? json_encode($def, JSON_UNESCAPED_UNICODE) : '', $json,
                      is_array($flow) ? self::primeraPantalla($flow) : '', json_encode($errores, JSON_UNESCAPED_UNICODE), json_encode($mapeo, JSON_UNESCAPED_UNICODE)]);
        return (int) $st->fetchColumn();
    }

    /** Guarda las preguntas del editor simple: arma el Flow JSON nuevo y lo manda a Meta (solo borradores). @return array{errores:list<array>} */
    public static function guardarEditor(PDO $db, array $linea, int $id, array $post): array
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f) {
            throw new RuntimeException('Ese formulario no existe.');
        }
        self::soloBorrador($f);
        $def = self::definicion($f);
        if ($def === null) {
            throw new RuntimeException('Este formulario se armó en modo avanzado: cámbialo en la pestaña "Avanzado".');
        }
        $def = self::definicionDePost($post, $def);
        $texto = (string) json_encode(self::construirJson($def), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $r = Meta::deLinea($linea)->actualizarFormulario((string) $f['flow_id'], $texto);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no guardó los cambios: ' . $r['error']);
        }
        $db->prepare("UPDATE formularios SET definicion = ?, flow_json = ?, pantalla = 'FORMULARIO', errores = ?, actualizado = now() WHERE id = ? AND linea_id = ?")
           ->execute([json_encode($def, JSON_UNESCAPED_UNICODE), $texto, json_encode($r['errores'], JSON_UNESCAPED_UNICODE), $id, $linea['id']]);
        return ['errores' => $r['errores']];
    }

    /** Modo avanzado: pega el Flow JSON, se revisa y se manda a Meta. @return array{errores:list<array>} */
    public static function guardarAvanzado(PDO $db, array $linea, int $id, string $json): array
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f) {
            throw new RuntimeException('Ese formulario no existe.');
        }
        self::soloBorrador($f);
        $flow = self::validarJson($json);
        $texto = (string) json_encode($flow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $r = Meta::deLinea($linea)->actualizarFormulario((string) $f['flow_id'], $texto);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no guardó los cambios: ' . $r['error']);
        }
        // Pegar JSON a mano deja de usar el editor simple (el JSON ya no tiene por qué parecerse a una plantilla)
        $db->prepare("UPDATE formularios SET definicion = '', plantilla = 'avanzado', flow_json = ?, pantalla = ?, errores = ?, actualizado = now() WHERE id = ? AND linea_id = ?")
           ->execute([$texto, self::primeraPantalla($flow), json_encode($r['errores'], JSON_UNESCAPED_UNICODE), $id, $linea['id']]);
        return ['errores' => $r['errores']];
    }

    private static function soloBorrador(array $f): void
    {
        if ($f['estado'] !== 'borrador') {
            throw new RuntimeException('Un formulario publicado ya no se puede cambiar (así lo pide Meta). Toca "Hacer una copia para editar".');
        }
    }

    /** Trae de Meta el contenido de un formulario hecho fuera de este programa. */
    public static function traerContenido(PDO $db, array $linea, int $id): void
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f || $f['flow_id'] === '') {
            throw new RuntimeException('Ese formulario no existe.');
        }
        $r = Meta::deLinea($linea)->contenidoFormulario((string) $f['flow_id']);
        if (!$r['ok']) {
            throw new RuntimeException($r['error']);
        }
        $flow = self::validarJson($r['json']);
        $db->prepare('UPDATE formularios SET flow_json = ?, pantalla = ?, actualizado = now() WHERE id = ? AND linea_id = ?')
           ->execute([(string) json_encode($flow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), self::primeraPantalla($flow), $id, $linea['id']]);
    }

    public static function publicar(PDO $db, array $linea, int $id): void
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f) {
            throw new RuntimeException('Ese formulario no existe.');
        }
        self::soloBorrador($f);
        if (self::erroresDe($f)) {
            throw new RuntimeException('Antes de publicar corrige los problemas que encontró Meta (están en rojo).');
        }
        $r = Meta::deLinea($linea)->publicarFormulario((string) $f['flow_id']);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no publicó el formulario: ' . $r['error']);
        }
        $db->prepare("UPDATE formularios SET estado = 'publicado', actualizado = now() WHERE id = ? AND linea_id = ?")->execute([$id, $linea['id']]);
    }

    public static function deprecar(PDO $db, array $linea, int $id): void
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f || $f['estado'] !== 'publicado') {
            throw new RuntimeException('Solo se puede dejar obsoleto un formulario publicado.');
        }
        $r = Meta::deLinea($linea)->deprecarFormulario((string) $f['flow_id']);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no pudo dejarlo obsoleto: ' . $r['error']);
        }
        $db->prepare("UPDATE formularios SET estado = 'obsoleto', actualizado = now() WHERE id = ? AND linea_id = ?")->execute([$id, $linea['id']]);
    }

    public static function borrar(PDO $db, array $linea, int $id): void
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f) {
            throw new RuntimeException('Ese formulario no existe.');
        }
        if ($f['estado'] !== 'borrador') {
            throw new RuntimeException('Solo se pueden borrar los borradores. Un formulario publicado se deja "obsoleto".');
        }
        $r = Meta::deLinea($linea)->borrarFormulario((string) $f['flow_id']);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no pudo borrarlo: ' . $r['error']);
        }
        $db->prepare('DELETE FROM formularios WHERE id = ? AND linea_id = ?')->execute([$id, $linea['id']]);
    }

    /** Un publicado no se puede editar: se crea un borrador igual para cambiarlo. */
    public static function copiar(PDO $db, array $linea, int $id): int
    {
        $f = self::buscar($db, (int) $linea['id'], $id);
        if (!$f) {
            throw new RuntimeException('Ese formulario no existe.');
        }
        $json = (string) $f['flow_json'];
        if ($json === '') {
            self::traerContenido($db, $linea, $id);
            $json = (string) self::buscar($db, (int) $linea['id'], $id)['flow_json'];
        }
        $nombre = mb_substr(preg_replace('/ \(copia( \d+)?\)$/u', '', (string) $f['nombre']) . ' (copia)', 0, 80);
        $r = Meta::deLinea($linea)->crearFormulario($nombre, [(string) $f['categoria']], $json);
        if (!$r['ok']) {
            throw new RuntimeException('Meta no creó la copia: ' . $r['error']);
        }
        return self::insertar($db, (int) $linea['id'], $r['id'], $nombre, (string) $f['categoria'], 'borrador', (string) $f['plantilla'], self::definicion($f), $json, $r['errores'], self::mapeo($f));
    }

    /** Link para ver el formulario en un celular de mentira (de Meta). */
    public static function vistaPrevia(array $linea, array $f): array
    {
        return Meta::deLinea($linea)->vistaPreviaFormulario((string) $f['flow_id']);
    }

    /**
     * Pone al día la lista con lo que dice Meta (estado, errores) y trae los que se hicieron fuera de este programa.
     * @return array{ok:bool, error?:string}
     */
    public static function sincronizar(PDO $db, array $linea): array
    {
        $r = Meta::deLinea($linea)->formularios();
        if (!$r['ok']) {
            return $r;
        }
        $lid = (int) $linea['id'];
        $vistos = [];
        foreach ($r['formularios'] as $m) {
            $vistos[] = $m['id'];
            $estado = self::ESTADOS_META[$m['estado']] ?? 'borrador';
            $cat = in_array($m['categorias'][0] ?? '', array_keys(self::CATEGORIAS), true) ? $m['categorias'][0] : 'OTHER';
            $st = $db->prepare('UPDATE formularios SET estado = ?, errores = ?, nombre = ? WHERE linea_id = ? AND flow_id = ?');
            $st->execute([$estado, json_encode($m['errores'], JSON_UNESCAPED_UNICODE), mb_substr($m['nombre'], 0, 80) ?: 'Formulario', $lid, $m['id']]);
            if ($st->rowCount() === 0) {   // hecho fuera de este programa
                self::insertar($db, $lid, $m['id'], mb_substr($m['nombre'], 0, 80) ?: 'Formulario ' . $m['id'], $cat, $estado, 'importado', null, '', $m['errores'], ['campos' => [], 'etiqueta' => '', 'etapa' => '']);
            }
        }
        // Los que ya no existen en Meta: se quitan si no tienen respuestas; si tienen, quedan como obsoletos para no perderlas
        $st = $db->prepare("SELECT id, flow_id FROM formularios WHERE linea_id = ? AND flow_id <> ''");
        $st->execute([$lid]);
        foreach ($st->fetchAll() as $f) {
            if (in_array($f['flow_id'], $vistos, true)) {
                continue;
            }
            $tiene = $db->prepare('SELECT 1 FROM flow_respuestas WHERE formulario_id = ? LIMIT 1');
            $tiene->execute([$f['id']]);
            if ($tiene->fetchColumn()) {
                $db->prepare("UPDATE formularios SET estado = 'obsoleto' WHERE id = ?")->execute([$f['id']]);
            } else {
                $db->prepare('DELETE FROM formularios WHERE id = ?')->execute([$f['id']]);
            }
        }
        return ['ok' => true];
    }

    // ------------------------------------------------------------------ qué se hace con lo que contestan (mapeo)

    /** Guarda el mapeo: respuesta => dónde se guarda en el contacto, etiqueta y etapa. $claves = llaves de respuesta conocidas. */
    public static function guardarMapeo(PDO $db, int $lineaId, int $id, array $post, array $camposValidos, array $claves): void
    {
        $f = self::buscar($db, $lineaId, $id);
        if (!$f) {
            throw new RuntimeException('Ese formulario no existe.');
        }
        $campos = [];
        foreach ((array) ($post['destino'] ?? []) as $k => $d) {
            $k = (string) $k;
            $d = (string) $d;
            if (!in_array($k, $claves, true) || $d === '') {
                continue;
            }
            if (isset(self::DESTINOS[$d]) || (str_starts_with($d, 'campo:') && in_array(substr($d, 6), $camposValidos, true))) {
                $campos[$k] = $d;
            }
        }
        $etapa = (string) ($post['etapa'] ?? '');
        if ($etapa !== '' && !isset(Embudo::ETAPAS[$etapa])) {
            throw new RuntimeException('Esa etapa del embudo no existe.');
        }
        $etiqueta = Contactos::limpiarEtiquetas((string) ($post['etiqueta'] ?? ''));
        $db->prepare('UPDATE formularios SET mapeo = ? WHERE id = ? AND linea_id = ?')
           ->execute([json_encode(['campos' => $campos, 'etiqueta' => $etiqueta, 'etapa' => $etapa], JSON_UNESCAPED_UNICODE), $id, $lineaId]);
    }

    /** Llaves de respuesta que se conocen: las preguntas del editor y las que ya llegaron. @return list<string> */
    public static function clavesConocidas(PDO $db, int $lineaId, array $f): array
    {
        $r = [];
        foreach ((self::definicion($f)['preguntas'] ?? []) as $q) {
            $r[] = (string) $q['id'];
        }
        $st = $db->prepare('SELECT respuestas FROM flow_respuestas WHERE linea_id = ? AND formulario_id = ? ORDER BY id DESC LIMIT 200');
        $st->execute([$lineaId, $f['id']]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $j) {
            foreach (array_keys((array) json_decode((string) $j, true)) as $k) {
                if (!in_array((string) $k, $r, true)) {
                    $r[] = (string) $k;
                }
            }
        }
        return $r;
    }

    private static function aplicarMapeo(PDO $db, array $linea, array $contacto, array $f, array $resp): void
    {
        $m = self::mapeo($f);
        $lid = (int) $linea['id'];
        $cid = (int) $contacto['id'];
        $campos = [];
        foreach (Campos::lista($db, $lid) as $c) {
            $campos[$c['clave']] = $c;
        }
        foreach ($m['campos'] as $k => $d) {
            if (!isset($resp[$k])) {
                continue;
            }
            $v = trim(is_array($resp[$k]) ? implode(', ', $resp[$k]) : (string) $resp[$k]);
            if ($v === '') {
                continue;
            }
            if ($d === 'nombre') {
                $db->prepare('UPDATE contactos SET nombre = ? WHERE id = ? AND linea_id = ?')->execute([mb_substr($v, 0, 100), $cid, $lid]);
            } elseif ($d === 'notas') {
                $etq = self::etiquetaDe($f, (string) $k);
                $db->prepare("UPDATE contactos SET notas = left(trim(notas || CASE WHEN notas = '' THEN '' ELSE E'\\n' END || ?), 2000) WHERE id = ? AND linea_id = ?")
                   ->execute([$etq . ': ' . $v, $cid, $lid]);
            } elseif (str_starts_with((string) $d, 'campo:') && isset($campos[substr((string) $d, 6)])) {
                try {
                    Campos::guardarUno($db, $lid, $cid, substr((string) $d, 6), $v);
                } catch (RuntimeException) {
                    // la respuesta no tiene la forma del campo (ejemplo: texto en un campo de número): no se guarda ahí, queda en la tarjeta
                }
            }
        }
        if ($m['etiqueta'] !== '') {
            $c = Contactos::buscar($db, $lid, $cid);
            Contactos::guardarEtiquetas($db, $lid, $cid, trim((string) ($c['etiquetas'] ?? '') . ', ' . $m['etiqueta'], ', '));
        }
        if ($m['etapa'] !== '' && isset(Embudo::ETAPAS[$m['etapa']]) && ($contacto['tipo'] ?? '') !== 'personal') {
            Embudo::mover($db, $lid, $cid, $m['etapa']);
        }
    }

    // ------------------------------------------------------------------ enviar

    /**
     * Manda el botón que abre el formulario. Con $flujo (paso de chatbot) se anota para seguir el chatbot cuando conteste o pase el tiempo.
     * @param array{id:int,paso:string,espera:int}|null $flujo
     * @return array{ok:bool, error?:string, bloqueado?:bool, ventana?:bool, costo?:float, id?:int}
     */
    public static function enviar(PDO $db, array $linea, array $contacto, array $f, string $texto, string $boton, string $origen,
                                  ?int $usuarioId = null, ?array $flujo = null, ?DateTimeImmutable $ahora = null): array
    {
        if ((int) $f['linea_id'] !== (int) $linea['id'] || (int) $contacto['linea_id'] !== (int) $linea['id']) {
            return ['ok' => false, 'error' => 'Ese formulario no es de este número.'];
        }
        if (!in_array($f['estado'], ['publicado', 'borrador'], true) || $f['flow_id'] === '') {
            return ['ok' => false, 'error' => 'Ese formulario no se puede mandar (estado: ' . (self::ESTADOS[$f['estado']] ?? $f['estado']) . '). Publícalo primero.'];
        }
        $texto = trim($texto) ?: 'Completa este formulario 👇';
        $boton = trim($boton) ?: 'Abrir formulario';
        if (mb_strlen($texto) > 1024 || mb_strlen($boton) > 30) {
            return ['ok' => false, 'error' => 'El mensaje (hasta 1024 letras) o el botón (hasta 30) es muy largo.'];
        }
        $pantalla = (string) $f['pantalla'];
        if ($pantalla === '') {
            try {
                self::traerContenido($db, $linea, (int) $f['id']);
                $pantalla = (string) self::buscar($db, (int) $linea['id'], (int) $f['id'])['pantalla'];
            } catch (RuntimeException $e) {
                return ['ok' => false, 'error' => 'No se pudo abrir el formulario: ' . $e->getMessage()];
            }
        }
        $ahora ??= new DateTimeImmutable();
        $token = 'tuwf_' . bin2hex(random_bytes(16));
        $espera = $flujo ? max(5, min(720, (int) ($flujo['espera'] ?? 60))) : 0;
        $st = $db->prepare('INSERT INTO formulario_envios (linea_id, contacto_id, formulario_id, token, flujo_id, flujo_paso, continuar_en, expira)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id');
        $st->execute([$linea['id'], $contacto['id'], $f['id'], $token, $flujo['id'] ?? null, $flujo['paso'] ?? null,
                      $flujo ? $ahora->modify("+$espera minutes")->format('c') : null, $ahora->modify('+30 days')->format('c')]);
        $envioId = (int) $st->fetchColumn();
        $r = (new Mensajeria($db, $ahora))->formulario($linea, $contacto, ['flow_id' => (string) $f['flow_id'], 'token' => $token, 'texto' => $texto, 'boton' => $boton,
            'pantalla' => $pantalla, 'borrador' => $f['estado'] === 'borrador'], $origen, $usuarioId);
        if (!$r['ok']) {
            $db->prepare('DELETE FROM formulario_envios WHERE id = ?')->execute([$envioId]);
            return $r;
        }
        $db->prepare('UPDATE formulario_envios SET mensaje_id = ? WHERE id = ?')->execute([$r['id'], $envioId]);
        return $r;
    }

    /** Desde un paso "formulario" de un chatbot. $paso = el paso ya limpio (formulario_id, boton, espera, texto). */
    public static function enviarDeChatbot(PDO $db, array $linea, array $contacto, array $paso, array $flujo, DateTimeImmutable $ahora): array
    {
        $f = self::buscar($db, (int) $linea['id'], (int) ($paso['formulario_id'] ?? 0));
        if (!$f) {
            return ['ok' => false, 'error' => 'el formulario del paso ya no existe'];
        }
        return self::enviar($db, $linea, $contacto, $f, (string) ($paso['texto'] ?? ''), (string) ($paso['boton'] ?? ''), 'flujo', null,
            ['id' => (int) $flujo['id'], 'paso' => (string) $paso['id'], 'espera' => (int) ($paso['espera'] ?? 60)], $ahora);
    }

    /** Datos propios del paso "formulario" de un chatbot (para Flujos::limpiarPasos). */
    public static function datosPaso(array $p): array
    {
        return ['formulario_id' => max(0, (int) ($p['formulario_id'] ?? 0)), 'boton' => mb_substr(trim((string) ($p['boton'] ?? '')) ?: 'Abrir formulario', 0, 30),
                'espera' => max(5, min(720, (int) ($p['espera'] ?? 60)))];
    }

    // ------------------------------------------------------------------ recibir

    /** Lo que llega de Meta: llaves y valores simples, con límites. @return array<string, string|list<string>> */
    public static function limpiarRespuestas(array $d): array
    {
        $r = [];
        foreach ($d as $k => $v) {
            $k = (string) $k;
            if (!preg_match('/^[A-Za-z0-9_\-.]{1,60}$/', $k)) {
                continue;
            }
            if (is_array($v)) {
                $items = [];
                foreach (array_slice($v, 0, 50) as $x) {
                    $items[] = mb_substr(is_scalar($x) ? (string) $x : (string) json_encode($x, JSON_UNESCAPED_UNICODE), 0, 300);
                }
                $r[$k] = array_is_list($v) ? $items : [mb_substr((string) json_encode($v, JSON_UNESCAPED_UNICODE), 0, 500)];
            } elseif (is_bool($v)) {
                $r[$k] = $v ? 'Sí' : 'No';
            } elseif (is_scalar($v)) {
                $r[$k] = mb_substr(trim((string) $v), 0, 2000);
            }
            if (count($r) >= 60) {
                break;
            }
        }
        return $r;
    }

    /**
     * El cliente terminó el formulario (mensaje interactive/nfm_reply). Guarda la respuesta; si el token es nuestro, además
     * la aplica al contacto y sigue el chatbot. Devuelve el motivo para anotar en el mensaje.
     */
    public static function alResponder(PDO $db, array $linea, array $contacto, array $m, int $mensajeId, DateTimeImmutable $ahora): string
    {
        $lid = (int) $linea['id'];
        $cid = (int) $contacto['id'];
        $texto = fn (string $t) => $db->prepare('UPDATE mensajes SET texto = ? WHERE id = ?')->execute([mb_substr($t, 0, 4096), $mensajeId]);
        $crudo = $m['interactive']['nfm_reply']['response_json'] ?? '';
        if (!is_string($crudo) || strlen($crudo) > self::MAX_RESPUESTA) {
            $texto('📋 Respondió un formulario (la respuesta es demasiado grande y no se guardó)');
            return 'Respuesta de formulario demasiado grande: no se guardó';
        }
        $datos = json_decode($crudo, true, 8);
        if (!is_array($datos)) {
            $texto('📋 Respondió un formulario (no se pudo leer la respuesta)');
            return 'Respuesta de formulario ilegible: no se guardó';
        }
        $token = is_string($datos['flow_token'] ?? null) ? $datos['flow_token'] : '';
        unset($datos['flow_token']);
        $resp = self::limpiarRespuestas($datos);

        // ¿Este token lo inventamos nosotros, para ESTE número y ESTE contacto, y todavía vale?
        $envio = null;
        if (preg_match('/^tuwf_[a-f0-9]{32}$/', $token)) {
            $st = $db->prepare('SELECT * FROM formulario_envios WHERE token = ? AND linea_id = ? AND contacto_id = ? AND expira > ? AND respuestas < ?');
            $st->execute([$token, $lid, $cid, $ahora->format('c'), self::MAX_RESPUESTAS_POR_ENVIO]);
            $envio = $st->fetch() ?: null;
        }
        $f = $envio ? self::buscar($db, $lid, (int) $envio['formulario_id']) : null;
        $db->prepare('INSERT INTO flow_respuestas (empresa_id, linea_id, contacto_id, formulario_id, flow_id, token, respuestas, mensaje_id, verificado, creado)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
           ->execute([$linea['empresa_id'], $lid, $cid, $f ? $f['id'] : null, $f ? $f['flow_id'] : '', $envio ? $token : '',
                      json_encode($resp ?: new \stdClass(), JSON_UNESCAPED_UNICODE), $mensajeId, $envio ? 't' : 'f', $ahora->format('c')]);
        if (!$envio || !$f) {
            $texto('📋 Respondió un formulario (no es de los que mandaste desde aquí)');
            return 'Respondió un formulario que no se mandó desde este programa: se guardó, sin cambios en el contacto';
        }
        $db->prepare('UPDATE formulario_envios SET respondido_en = ?, respuestas = respuestas + 1 WHERE id = ?')->execute([$ahora->format('c'), $envio['id']]);
        $texto('📋 Respondió el formulario «' . $f['nombre'] . '»');
        $motivo = 'Respondió el formulario «' . $f['nombre'] . '»';
        if (($contacto['tipo'] ?? '') === 'personal') {
            return $motivo . ' (contacto personal: sin cambios)';
        }
        // Aviso a otros sistemas (módulo de conexiones salientes): nunca debe romper la respuesta del formulario
        try {
            Eventos::emitir($db, $linea, 'formulario_respondido', ['formulario' => (string) $f['nombre'], 'contacto_id' => $cid,
                                                                   'telefono' => (string) ($contacto['telefono'] ?? ''), 'respuestas' => $resp]);
        } catch (\Throwable $e) {
            error_log('tuwhatsapp evento formulario: ' . $e->getMessage());
        }
        self::aplicarMapeo($db, $linea, $contacto, $f, $resp);
        // Si venía de un paso de chatbot y sigue en ese paso, el chatbot continúa
        if ($envio['flujo_id'] && Empresas::alDiaPorLinea($db, $linea)) {
            $c = Contactos::buscar($db, $lid, $cid);
            if ($c && (int) ($c['flujo_id'] ?? 0) === (int) $envio['flujo_id'] && (string) $c['flujo_paso'] === (string) $envio['flujo_paso']
                && !empty($c['flujo_hasta']) && new DateTimeImmutable((string) $c['flujo_hasta']) > $ahora
                && !(!empty($c['silencio_hasta']) && new DateTimeImmutable((string) $c['silencio_hasta']) > $ahora)) {
                $db->prepare('UPDATE formulario_envios SET continuado = true WHERE id = ?')->execute([$envio['id']]);
                $x = Flujos::responder($db, $linea, $c, '', 'form:' . $envio['id'], $ahora, false);
                if ($x !== null) {
                    $motivo .= ' · ' . $x['motivo'];
                }
            }
        }
        return $motivo;
    }

    /**
     * Cron (cada minuto): los pasos de chatbot que esperaban un formulario y no lo contestaron a tiempo siguen con el paso que viene.
     * @return int cuántos chatbots siguieron
     */
    public static function procesarVencidos(PDO $db, ?DateTimeImmutable $ahora = null): int
    {
        $ahora ??= new DateTimeImmutable();
        $st = $db->prepare('SELECT * FROM formulario_envios WHERE NOT continuado AND respondido_en IS NULL AND flujo_id IS NOT NULL AND continuar_en <= ? ORDER BY continuar_en LIMIT 50');
        $st->execute([$ahora->format('c')]);
        $n = 0;
        foreach ($st->fetchAll() as $e) {
            $db->prepare('UPDATE formulario_envios SET continuado = true WHERE id = ?')->execute([$e['id']]);   // primero se marca: nunca dos veces
            try {
                $linea = Lineas::buscar($db, (int) $e['linea_id']);
                $c = Contactos::buscar($db, (int) $e['linea_id'], (int) $e['contacto_id']);
                if (!$linea || !$c || (int) ($c['flujo_id'] ?? 0) !== (int) $e['flujo_id'] || (string) $c['flujo_paso'] !== (string) $e['flujo_paso']
                    || empty($c['flujo_hasta']) || new DateTimeImmutable((string) $c['flujo_hasta']) <= $ahora || ($c['tipo'] ?? '') === 'personal'
                    || !Empresas::alDiaPorLinea($db, $linea)) {
                    continue;
                }
                if (Flujos::responder($db, $linea, $c, '', 'form:tiempo', $ahora, false) !== null) {
                    $n++;
                }
            } catch (\Throwable $ex) {
                error_log('tuwhatsapp formularios (tiempo): ' . $ex->getMessage());
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ mostrar y exportar

    /** Pregunta (del editor) por su llave. */
    private static function preguntaDe(array $f, string $k): ?array
    {
        foreach ((self::definicion($f)['preguntas'] ?? []) as $q) {
            if ($q['id'] === $k) {
                return $q;
            }
        }
        return null;
    }

    private static function etiquetaDe(array $f, string $k): string
    {
        return ($p = self::preguntaDe($f, $k)) ? (string) $p['etiqueta'] : ucfirst(str_replace('_', ' ', $k));
    }

    /** Valor legible de una respuesta (calificación con estrellas, fechas en día/mes/año, listas con comas). */
    public static function valorLegible(?array $q, string|array $v): string
    {
        $t = is_array($v) ? implode(', ', $v) : $v;
        if ($q && $q['tipo'] === 'calificacion' && preg_match('/^[1-5]$/', $t)) {
            return $t . ' de 5 ' . str_repeat('⭐', (int) $t);
        }
        if (preg_match('/^\d{13}$/', $t)) {   // fecha como milisegundos
            return gmdate('d/m/Y', intdiv((int) $t, 1000));
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $x)) {
            return $x[3] . '/' . $x[2] . '/' . $x[1];
        }
        return $t;
    }

    /**
     * Filas legibles de una respuesta: [pregunta, valor].
     * @return list<array{0:string,1:string}>
     */
    public static function filas(?array $f, array $resp): array
    {
        $filas = [];
        $orden = [];
        foreach ((($f ? self::definicion($f) : null)['preguntas'] ?? []) as $q) {
            $orden[] = (string) $q['id'];
        }
        foreach (array_unique(array_merge($orden, array_map('strval', array_keys($resp)))) as $k) {
            if (!array_key_exists($k, $resp)) {
                continue;
            }
            $q = $f ? self::preguntaDe($f, $k) : null;
            $filas[] = [$f ? self::etiquetaDe($f, $k) : ucfirst(str_replace('_', ' ', $k)), self::valorLegible($q, $resp[$k])];
        }
        return $filas;
    }

    /**
     * Tarjetas de lo que contestó una persona, por mensaje (para mostrarlas en el chat).
     * @return array<int, array{formulario:string, verificado:bool, filas:list<array>}>
     */
    public static function tarjetasDeContacto(PDO $db, int $lineaId, int $contactoId): array
    {
        $st = $db->prepare('SELECT r.*, f.nombre AS f_nombre, f.definicion AS f_definicion FROM flow_respuestas r LEFT JOIN formularios f ON f.id = r.formulario_id AND f.linea_id = r.linea_id
                            WHERE r.linea_id = ? AND r.contacto_id = ? AND r.mensaje_id IS NOT NULL ORDER BY r.id DESC LIMIT 100');
        $st->execute([$lineaId, $contactoId]);
        $r = [];
        foreach ($st->fetchAll() as $x) {
            $f = $x['f_nombre'] !== null ? ['id' => $x['formulario_id'], 'definicion' => $x['f_definicion'], 'nombre' => $x['f_nombre']] : null;
            $r[(int) $x['mensaje_id']] = ['formulario' => (string) ($x['f_nombre'] ?? ''), 'verificado' => (bool) $x['verificado'],
                                          'filas' => self::filas($f, (array) json_decode((string) $x['respuestas'], true))];
        }
        return $r;
    }

    /** Respuestas de un formulario (las verificadas), las más nuevas primero. */
    public static function respuestas(PDO $db, int $lineaId, int $formularioId, int $limite = 200): array
    {
        $st = $db->prepare('SELECT r.*, c.nombre AS c_nombre, c.nombre_whatsapp, c.telefono FROM flow_respuestas r JOIN contactos c ON c.id = r.contacto_id
                            WHERE r.linea_id = ? AND r.formulario_id = ? AND r.verificado ORDER BY r.id DESC LIMIT ' . max(1, min(5000, $limite)));
        $st->execute([$lineaId, $formularioId]);
        return $st->fetchAll();
    }

    /** Excel (CSV con ; y UTF-8): una fila por respuesta, una columna por pregunta. */
    public static function exportarCsv(PDO $db, int $lineaId, array $f): string
    {
        $filas = self::respuestas($db, $lineaId, (int) $f['id'], 5000);
        $claves = self::clavesConocidas($db, $lineaId, $f);
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        $limpio = fn (string $v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;   // una celda nunca arranca con = + - @ (fórmulas de Excel)
        fputcsv($out, array_merge(['Fecha', 'Contacto', 'Teléfono'], array_map(fn ($k) => self::etiquetaDe($f, $k), $claves)), ';', '"', '');
        foreach (array_reverse($filas) as $x) {
            $resp = (array) json_decode((string) $x['respuestas'], true);
            $fila = [(new DateTimeImmutable((string) $x['creado']))->format('d/m/Y H:i'), $x['c_nombre'] !== '' ? $x['c_nombre'] : $x['nombre_whatsapp'], $x['telefono']];
            foreach ($claves as $k) {
                $fila[] = array_key_exists($k, $resp) ? self::valorLegible(self::preguntaDe($f, $k), $resp[$k]) : '';
            }
            fputcsv($out, array_map(fn ($v) => $limpio((string) $v), $fila), ';', '"', '');
        }
        rewind($out);
        return (string) stream_get_contents($out);
    }

    /**
     * Promedio de satisfacción (CSAT) de las encuestas con calificación del período, para Reportes.
     * @return array{n:int, promedio:?float, estrellas:array<int,int>}
     */
    public static function csat(PDO $db, int $lineaId, DateTimeImmutable $desde, DateTimeImmutable $hasta): array
    {
        $st = $db->prepare("SELECT r.respuestas, f.definicion FROM flow_respuestas r JOIN formularios f ON f.id = r.formulario_id AND f.linea_id = r.linea_id
                            WHERE r.linea_id = ? AND r.verificado AND f.plantilla = 'csat' AND r.creado >= ? AND r.creado <= ? LIMIT 20000");
        $st->execute([$lineaId, $desde->format('c'), $hasta->format('c')]);
        $est = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $n = 0;
        $suma = 0;
        foreach ($st->fetchAll() as $x) {
            $clave = null;
            foreach ((json_decode((string) $x['definicion'], true)['preguntas'] ?? []) as $q) {
                if (($q['tipo'] ?? '') === 'calificacion') {
                    $clave = (string) $q['id'];
                    break;
                }
            }
            $v = $clave !== null ? ((array) json_decode((string) $x['respuestas'], true))[$clave] ?? null : null;
            if (is_string($v) && preg_match('/^[1-5]$/', $v)) {
                $est[(int) $v]++;
                $n++;
                $suma += (int) $v;
            }
        }
        return ['n' => $n, 'promedio' => $n > 0 ? round($suma / $n, 2) : null, 'estrellas' => $est];
    }
}
