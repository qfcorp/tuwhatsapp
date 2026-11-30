<?php
declare(strict_types=1);

namespace TuWhatsApp;

/**
 * Conversa con la API oficial de WhatsApp (Cloud API de Meta).
 * META_GRAPH_URL (por defecto https://graph.facebook.com) y META_GRAPH_VERSION (por defecto v24.0) en config/.env.
 * Todas las funciones devuelven ['ok' => bool, ...]; nunca lanzan errores por fallas de red.
 */
final class Meta
{
    /** Errores de Meta explicados en palabras simples. */
    public const ERRORES = [
        131047 => 'Pasaron más de 24 horas desde el último mensaje del cliente: Meta solo deja enviar una plantilla aprobada. Usa "Enviar plantilla" o mándalo gratis desde el celular.',
        131026 => 'Ese número no tiene WhatsApp o no puede recibir el mensaje.',
        131030 => 'Número de prueba: en modo de prueba de Meta solo puedes enviar a los números que agregaste como destinatarios.',
        131056 => 'Demasiados mensajes seguidos a la misma persona. Espera un momento.',
        131048 => 'Meta frenó los envíos de este número por muchos reportes o bloqueos. Baja la cantidad de mensajes.',
        131049 => 'Meta no entregó el mensaje de marketing para no saturar al cliente. Intenta otro día.',
        132000 => 'La cantidad de datos no coincide con los espacios {{1}}, {{2}}... de la plantilla.',
        132001 => 'Esa plantilla no existe en ese idioma o todavía no está aprobada.',
        190    => 'El token de Meta venció o está mal. Ve a Números y pega un token nuevo.',
        100    => 'Meta rechazó los datos (revisa el Phone number ID y el token).',
        2388023 => 'Meta todavía está borrando una plantilla con ese nombre: usa otro nombre o espera unas semanas.',
        2388024 => 'Ya existe una plantilla con ese nombre e idioma.',
        2388299 => 'Una variable {{1}} no puede ir al principio ni al final del texto: agrega palabras antes o después.',
        368    => 'Meta bloqueó temporalmente esta cuenta por incumplir sus reglas.',
        131031 => 'La cuenta de WhatsApp Business está bloqueada o falta verificar el negocio.',
        133010 => 'El número todavía no está registrado en la API de WhatsApp.',
        138006 => 'Este cliente no te ha dado permiso para llamarlo. Pídele permiso primero (botón "Pedir permiso para llamar").',
        131000 => 'Meta tuvo un problema al procesar el mensaje (error general de Meta).',
        131005 => 'Meta no dejó enviar el mensaje: el token no tiene permiso para este número o esta cuenta.',
        131008 => 'Al mensaje le falta un dato obligatorio, por eso Meta lo rechazó.',
        131009 => 'Meta rechazó un dato del mensaje porque no tiene el formato correcto.',
        131016 => 'El servicio de Meta está saturado o en mantenimiento en este momento.',
        131021 => 'El número de destino es el mismo número desde el que envías: Meta no deja mandarte mensajes a ti mismo.',
        131037 => 'Falta que Meta apruebe el nombre del negocio que se ve en WhatsApp para este número.',
        131042 => 'Meta no pudo cobrar: hay un problema con la forma de pago de tu cuenta de WhatsApp Business.',
        131045 => 'El número todavía no está registrado ni certificado en la API de WhatsApp.',
        131051 => 'Ese tipo de mensaje o de archivo no lo acepta WhatsApp.',
        131052 => 'Meta no pudo descargar el archivo que mandó el cliente.',
        131053 => 'Meta no pudo subir el archivo: pesa demasiado o su formato no es válido.',
        131057 => 'La cuenta de WhatsApp Business está en mantenimiento; Meta no deja enviar por un momento.',
        130429 => 'Estás enviando más mensajes por segundo de lo que Meta permite. Espera un momento.',
        130472 => 'Meta no entregó el mensaje a esta persona porque está en una prueba de Meta (experimento).',
        132005 => 'El texto de la plantilla quedó demasiado largo al llenar los datos.',
        132007 => 'Meta bloqueó la plantilla porque rompe sus reglas de contenido.',
        132012 => 'Los datos que llevas en la plantilla no tienen el formato que Meta espera.',
        132015 => 'La plantilla está pausada por Meta (muchos reportes de los clientes).',
        132016 => 'La plantilla fue desactivada por Meta y ya no se puede enviar.',
        133004 => 'El servidor de Meta no respondió. Suele ser pasajero.',
        4      => 'Tu aplicación hizo demasiadas llamadas a Meta en poco tiempo.',
        10     => 'Meta dice que falta un permiso para hacer esto con tu cuenta.',
        17     => 'Se llegó al límite de pedidos a Meta por ahora. Espera unos minutos.',
        80007  => 'Tu cuenta de WhatsApp llegó al límite de pedidos a Meta. Espera unos minutos.',
        138018 => 'Falta suscribir el campo "calls" en el webhook de la app de Meta (se hace una sola vez para todos los números). Escríbele a Tukán al 098 366 2181.',
    ];

    public const A_PLANTILLA = 'Escríbele con una plantilla aprobada (Más → Plantillas) o espera a que te escriba otra vez.';
    public const A_NUMERO = 'Revisa que el número esté bien escrito y que la persona tenga WhatsApp. En el programa no hay nada más que arreglar.';
    public const A_ESPERAR = 'Espera unos minutos y usa el botón Reintentar. Si se repite, manda menos mensajes seguidos.';
    public const A_TOKEN = 'Entra a Más → Números conectados y pega un token nuevo de Meta.';
    public const A_PLANTILLAS = 'Revisa la plantilla en Más → Plantillas: que esté aprobada y que lleve todos sus datos.';
    public const A_CALIDAD = 'Manda menos mensajes y solo a quienes te lo pidieron. Revisa la calidad del número en Meta (Administrador de WhatsApp).';
    public const A_META = 'Revisa tu cuenta en business.facebook.com (Administrador de WhatsApp). Si no se arregla, escríbele a Tukán al 098 366 2181.';
    public const A_PAGO = 'Revisa en Meta (Facturación y pagos) que tu tarjeta esté vigente y que no haya deuda.';
    public const A_PASAJERO = 'Suele ser un problema pasajero de Meta: usa el botón Reintentar en unos minutos.';
    public const A_REGISTRAR = 'Entra a Más → Números conectados y registra el número en la API.';
    public const A_ARCHIVO = 'Revisa que la foto, el audio o el documento no pese demasiado y que sea de un tipo que WhatsApp acepta; súbelo otra vez.';
    public const A_PERMISO = 'Revisa que el token tenga el permiso de WhatsApp Business: entra a Más → Números conectados y pega un token nuevo.';
    public const A_TUKAN = 'Anota el número del error y escríbele a Tukán al 098 366 2181 para revisarlo.';
    public const A_PRUEBA = 'Agrega ese número como destinatario en el panel de Meta, o conecta tu número real.';
    public const A_LLAMADA = 'Pídele permiso para llamarlo con el botón "Pedir permiso para llamar" en el chat.';
    public const A_SUSCRIBIR = 'Escríbele a Tukán al 098 366 2181: es un ajuste que se hace una sola vez en la app de Meta.';
    public const A_NOMBRE = 'Termina la verificación del negocio y del nombre en Meta (Administrador de WhatsApp).';
    public const A_VARIABLES = 'Cambia el texto de la plantilla: una variable {{1}} no puede ir al inicio ni al final.';
    public const A_NOMBRE_PLANTILLA = 'Usa otro nombre para la plantilla.';

    /** Qué hacer ante cada error de Meta (en palabras simples). */
    public const QUE_HACER = [
        131047 => self::A_PLANTILLA, 131026 => self::A_NUMERO, 131030 => self::A_PRUEBA, 131056 => self::A_ESPERAR, 131048 => self::A_CALIDAD,
        131049 => self::A_PLANTILLA, 132000 => self::A_PLANTILLAS, 132001 => self::A_PLANTILLAS, 190 => self::A_TOKEN, 100 => self::A_TOKEN,
        2388023 => self::A_NOMBRE_PLANTILLA, 2388024 => self::A_NOMBRE_PLANTILLA, 2388299 => self::A_VARIABLES, 368 => self::A_META, 131031 => self::A_META,
        133010 => self::A_REGISTRAR, 138006 => self::A_LLAMADA, 138018 => self::A_SUSCRIBIR, 131000 => self::A_PASAJERO, 131005 => self::A_PERMISO,
        131008 => self::A_TUKAN, 131009 => self::A_TUKAN, 131016 => self::A_PASAJERO, 131021 => self::A_NUMERO, 131037 => self::A_NOMBRE,
        131042 => self::A_PAGO, 131045 => self::A_REGISTRAR, 131051 => self::A_ARCHIVO, 131052 => self::A_ARCHIVO, 131053 => self::A_ARCHIVO,
        131057 => self::A_PASAJERO, 130429 => self::A_ESPERAR, 130472 => self::A_PASAJERO, 132005 => self::A_PLANTILLAS, 132007 => self::A_PLANTILLAS,
        132012 => self::A_PLANTILLAS, 132015 => self::A_PLANTILLAS, 132016 => self::A_PLANTILLAS, 133004 => self::A_PASAJERO,
        4 => self::A_ESPERAR, 10 => self::A_PERMISO, 17 => self::A_ESPERAR, 80007 => self::A_ESPERAR,
    ];
    public const QUE_HACER_OTROS = 'Anota el número del error y escríbele a Tukán al 098 366 2181 para revisarlo.';

    /** Números de la cuenta de muestra del revisor de Google (deploy/demo_google.php): no son de verdad y nunca llaman a Meta. */
    public const PREFIJO_MUESTRA = 'muestra-';
    public const AVISO_MUESTRA = 'Cuenta de demostración: no se envía nada a WhatsApp (Meta).';

    public function __construct(private string $phoneNumberId, private string $token, private string $wabaId = '') {}

    private function esMuestra(): bool
    {
        return str_starts_with($this->phoneNumberId, self::PREFIJO_MUESTRA);
    }

    public static function deLinea(array $linea): self
    {
        return new self((string) $linea['phone_number_id'], Lineas::token($linea), (string) $linea['waba_id']);
    }

    private static function base(): string
    {
        $url = rtrim((string) (getenv('META_GRAPH_URL') ?: 'https://graph.facebook.com'), '/');
        $ver = (string) (getenv('META_GRAPH_VERSION') ?: 'v24.0');
        return $url . '/' . $ver;
    }

    public function enviarTexto(string $para, string $texto): array
    {
        return $this->enviar([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $para,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $texto],
        ]);
    }

    /** @param list<string> $datos lo que va en {{1}}, {{2}}... del cuerpo de la plantilla */
    public function enviarPlantilla(string $para, string $nombre, string $idioma, array $datos, ?array $adjunto = null): array
    {
        $plantilla = ['name' => $nombre, 'language' => ['code' => $idioma]];
        $comp = [];
        if ($adjunto !== null) {   // ['formato' => DOCUMENT|VIDEO|IMAGE, 'id' => media id, 'nombre' => nombre del archivo]
            $t = strtolower((string) $adjunto['formato']);
            $obj = ['id' => (string) $adjunto['id']];
            if ($t === 'document' && ($adjunto['nombre'] ?? '') !== '') {
                $obj['filename'] = (string) $adjunto['nombre'];
            }
            $comp[] = ['type' => 'header', 'parameters' => [['type' => $t, $t => $obj]]];
        }
        if ($datos) {
            $comp[] = [
                'type' => 'body',
                'parameters' => array_map(fn ($t) => ['type' => 'text', 'text' => (string) $t], array_values($datos)),
            ];
        }
        if ($comp) {
            $plantilla['components'] = $comp;
        }
        return $this->enviar(['messaging_product' => 'whatsapp', 'to' => $para, 'type' => 'template', 'template' => $plantilla]);
    }

    /**
     * Foto, audio, video o documento ya subido a Meta (media id).
     * @param string $tipo imagen | audio | video | documento
     */
    public function enviarMedio(string $para, string $tipo, string $mediaId, string $pie = '', string $nombreArchivo = ''): array
    {
        $t = Archivos::A_META[$tipo] ?? 'document';
        $obj = ['id' => $mediaId];
        if ($pie !== '' && in_array($t, ['image', 'video', 'document'], true)) {
            $obj['caption'] = mb_substr($pie, 0, 1024);
        }
        if ($t === 'document' && $nombreArchivo !== '') {
            $obj['filename'] = $nombreArchivo;
        }
        return $this->enviar(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $para, 'type' => $t, $t => $obj]);
    }

    /**
     * Mensaje con botones (hasta 3) o con lista (hasta 10 opciones). El cliente toca y llega como "interactive".
     * Con $forzarLista siempre va como lista (el catálogo: muestra el precio debajo de cada producto).
     * @param list<array{id:string,titulo:string,descripcion?:string}> $opciones
     */
    public function enviarBotones(string $para, string $texto, array $opciones, string $textoBotonLista = 'Ver opciones', bool $forzarLista = false): array
    {
        $opciones = array_slice(array_values($opciones), 0, 10);
        if (count($opciones) <= 3 && !$forzarLista) {
            $interactivo = ['type' => 'button', 'body' => ['text' => mb_substr($texto, 0, 1024)], 'action' => ['buttons' => array_map(
                fn ($o) => ['type' => 'reply', 'reply' => ['id' => mb_substr($o['id'], 0, 256), 'title' => mb_substr($o['titulo'], 0, 20)]], $opciones)]];
        } else {
            $interactivo = ['type' => 'list', 'body' => ['text' => mb_substr($texto, 0, 1024)], 'action' => [
                'button' => mb_substr($textoBotonLista, 0, 20),
                'sections' => [['title' => 'Opciones', 'rows' => array_map(
                    fn ($o) => ['id' => mb_substr($o['id'], 0, 200), 'title' => mb_substr($o['titulo'], 0, 24)]
                               + (isset($o['descripcion']) && $o['descripcion'] !== '' ? ['description' => mb_substr((string) $o['descripcion'], 0, 72)] : []), $opciones)]],
            ]];
        }
        return $this->enviar(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $para, 'type' => 'interactive', 'interactive' => $interactivo]);
    }

    /** Sube un archivo a Meta y devuelve su id (sirve 30 días para enviarlo). */
    public function subirMedio(string $rutaCompleta, string $mime, string $nombre): array
    {
        if ($this->esMuestra()) {
            return ['ok' => false, 'error' => self::AVISO_MUESTRA];
        }
        if ($this->token === '' || $this->phoneNumberId === '') {
            return ['ok' => false, 'error' => 'Este número no tiene token o Phone number ID. Complétalo en Números.'];
        }
        $ch = curl_init(self::base() . '/' . $this->phoneNumberId . '/media');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 90, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token, 'Accept: application/json'],
            CURLOPT_POSTFIELDS => ['messaging_product' => 'whatsapp', 'type' => $mime, 'file' => new \CURLFile($rutaCompleta, $mime, $nombre)],
        ]);
        $resp = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $falla = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'No se pudo subir el archivo a Meta (' . $falla . ').'];
        }
        $d = json_decode((string) $resp, true);
        if ($codigo >= 200 && $codigo < 300 && !empty($d['id'])) {
            return ['ok' => true, 'id' => (string) $d['id']];
        }
        return ['ok' => false, 'error' => self::explicar(is_array($d) ? $d : [], $codigo)];
    }

    /** Baja un archivo que llegó: primero se pide su dirección (dura 5 minutos) y luego los bytes, siempre con el token. */
    public function bajarMedio(string $mediaId): array
    {
        $r = $this->pedir('GET', '/' . rawurlencode($mediaId));
        if (!$r['ok']) {
            return $r;
        }
        $url = (string) ($r['datos']['url'] ?? '');
        if (!preg_match('#^https://#', $url) && !str_starts_with($url, rtrim((string) getenv('META_GRAPH_URL'), '/'))) {
            return ['ok' => false, 'error' => 'Meta no devolvió la dirección del archivo.'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 90, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token, 'User-Agent: TukanWhatsApp/1.0'],
        ]);
        $bytes = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($bytes) || $codigo < 200 || $codigo >= 300 || $bytes === '') {
            return ['ok' => false, 'error' => 'Meta no entregó el archivo (HTTP ' . $codigo . ').'];
        }
        if (strlen($bytes) > 100 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'El archivo es demasiado grande.'];
        }
        return ['ok' => true, 'bytes' => $bytes, 'mime' => (string) ($r['datos']['mime_type'] ?? 'application/octet-stream')];
    }

    /** Marca como leído (las dos palomitas azules) el mensaje que llegó. */
    public function marcarLeido(string $wamid): array
    {
        return $this->enviar(['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $wamid]);
    }

    public const ESTADOS_PLANTILLA = ['APPROVED' => 'Aprobada', 'PENDING' => 'En revisión', 'REJECTED' => 'Rechazada', 'PAUSED' => 'Pausada',
                                      'DISABLED' => 'Desactivada', 'IN_APPEAL' => 'En apelación', 'PENDING_DELETION' => 'Borrándose'];

    /** Plantillas aprobadas (las que se pueden enviar). */
    public function plantillas(): array
    {
        $r = $this->todasLasPlantillas();
        if (!$r['ok']) {
            return $r;
        }
        return ['ok' => true, 'plantillas' => array_values(array_filter($r['plantillas'], fn ($p) => $p['estado'] === 'APPROVED'))];
    }

    /** Todas las plantillas de la cuenta, con su estado y el motivo si Meta la rechazó. */
    public function todasLasPlantillas(): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el "Identificador de la cuenta de WhatsApp Business" (WABA ID) en Números.'];
        }
        $r = $this->pedir('GET', '/' . $this->wabaId . '/message_templates?fields=id,name,language,status,category,components,rejected_reason&limit=200');
        if (!$r['ok']) {
            return $r;
        }
        $lista = [];
        foreach ((array) ($r['datos']['data'] ?? []) as $p) {
            $cuerpo = $encabezado = $pie = $adjunto = '';
            $botones = [];
            foreach ((array) ($p['components'] ?? []) as $c) {
                $tipo = strtoupper((string) ($c['type'] ?? ''));
                if ($tipo === 'BODY') {
                    $cuerpo = (string) ($c['text'] ?? '');
                } elseif ($tipo === 'HEADER' && strtoupper((string) ($c['format'] ?? 'TEXT')) === 'TEXT') {
                    $encabezado = (string) ($c['text'] ?? '');
                } elseif ($tipo === 'HEADER' && in_array(strtoupper((string) ($c['format'] ?? '')), ['DOCUMENT', 'VIDEO', 'IMAGE'], true)) {
                    $adjunto = strtoupper((string) $c['format']);
                } elseif ($tipo === 'FOOTER') {
                    $pie = (string) ($c['text'] ?? '');
                } elseif ($tipo === 'BUTTONS') {
                    foreach ((array) ($c['buttons'] ?? []) as $b) {
                        $botones[] = ['tipo' => strtoupper((string) ($b['type'] ?? '')), 'texto' => (string) ($b['text'] ?? ''),
                                      'destino' => (string) ($b['url'] ?? $b['phone_number'] ?? '')];
                    }
                }
            }
            preg_match_all('/\{\{(\d+)\}\}/', $cuerpo, $m);
            $motivo = (string) ($p['rejected_reason'] ?? '');
            $lista[] = [
                'id' => (string) ($p['id'] ?? ''),
                'nombre' => (string) $p['name'],
                'idioma' => (string) $p['language'],
                'categoria' => Gasto::DE_META[strtolower((string) ($p['category'] ?? ''))] ?? 'marketing',
                'estado' => strtoupper((string) ($p['status'] ?? '')),
                'motivo' => in_array($motivo, ['', 'NONE'], true) ? '' : $motivo,
                'encabezado' => $encabezado,
                'adjunto' => $adjunto,
                'cuerpo' => $cuerpo,
                'pie' => $pie,
                'botones' => $botones,
                'espacios' => $m[1] ? max(array_map('intval', $m[1])) : 0,
            ];
        }
        return ['ok' => true, 'plantillas' => $lista];
    }

    /**
     * Sube el archivo de EJEMPLO de una plantilla (PDF, video o imagen de arriba) con la subida por partes de Meta
     * y devuelve el "handle" que pide al crear la plantilla. Necesita META_APP_ID en config/.env.
     */
    public function subirEjemplo(string $rutaCompleta, string $mime, string $nombre): array
    {
        if ($this->esMuestra()) {
            return ['ok' => false, 'error' => self::AVISO_MUESTRA];
        }
        $app = trim((string) getenv('META_APP_ID'));
        if ($app === '') {
            return ['ok' => false, 'error' => 'Falta el App ID de Meta en el servidor (META_APP_ID). Se pone con: sudo bash /var/www/tuwhatsapp/deploy/clave_meta.sh'];
        }
        if ($this->token === '') {
            return ['ok' => false, 'error' => 'Este número no tiene token. Complétalo en Números.'];
        }
        $bytes = (string) file_get_contents($rutaCompleta);
        $paso = function (string $url, ?string $cuerpo, array $cab) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 120, CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => array_merge(['Authorization: OAuth ' . $this->token, 'Accept: application/json'], $cab)]);
            if ($cuerpo !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
            }
            $resp = curl_exec($ch);
            $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $falla = curl_error($ch);
            curl_close($ch);
            return [$resp, $codigo, $falla];
        };
        $q = http_build_query(['file_length' => strlen($bytes), 'file_type' => $mime, 'file_name' => $nombre]);
        [$resp, $codigo, $falla] = $paso(self::base() . '/' . rawurlencode($app) . '/uploads?' . $q, null, []);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'No se pudo conectar con Meta (' . $falla . ').'];
        }
        $d = json_decode((string) $resp, true);
        if ($codigo < 200 || $codigo >= 300 || empty($d['id'])) {
            return ['ok' => false, 'error' => self::explicar(is_array($d) ? $d : [], $codigo)];
        }
        [$resp, $codigo, $falla] = $paso(self::base() . '/' . $d['id'], $bytes, ['file_offset: 0', 'Content-Type: application/octet-stream']);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'No se pudo subir el archivo de ejemplo a Meta (' . $falla . ').'];
        }
        $d = json_decode((string) $resp, true);
        if ($codigo >= 200 && $codigo < 300 && !empty($d['h'])) {
            return ['ok' => true, 'handle' => (string) $d['h']];
        }
        return ['ok' => false, 'error' => self::explicar(is_array($d) ? $d : [], $codigo)];
    }

    /** Manda una plantilla nueva a Meta para que la revise. $datos viene de Plantillas::armar(). */
    public function crearPlantilla(array $datos): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el "Identificador de la cuenta de WhatsApp Business" (WABA ID) en Números.'];
        }
        $r = $this->pedir('POST', '/' . $this->wabaId . '/message_templates', $datos);
        if (!$r['ok']) {
            return $r;
        }
        return ['ok' => true, 'id' => (string) ($r['datos']['id'] ?? ''), 'estado' => strtoupper((string) ($r['datos']['status'] ?? 'PENDING'))];
    }

    /** Borra una plantilla (todas sus versiones de idioma con ese nombre). */
    public function borrarPlantilla(string $nombre): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el WABA ID en Números.'];
        }
        return $this->pedir('DELETE', '/' . $this->wabaId . '/message_templates?name=' . rawurlencode($nombre));
    }

    /** Prueba que el Phone number ID y el token funcionan. */
    public function probar(): array
    {
        $r = $this->pedir('GET', '/' . $this->phoneNumberId . '?fields=display_phone_number,verified_name,quality_rating');
        if (!$r['ok']) {
            return $r;
        }
        return ['ok' => true, 'numero' => (string) ($r['datos']['display_phone_number'] ?? ''),
                'nombre' => (string) ($r['datos']['verified_name'] ?? ''), 'calidad' => (string) ($r['datos']['quality_rating'] ?? '')];
    }

    /** Suscribe esta app a la cuenta de WhatsApp (WABA): sin esto Meta NO manda los mensajes que llegan. */
    public function suscribirApp(): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el identificador de la cuenta (WABA ID): sin él Meta no avisa los mensajes que llegan.'];
        }
        return $this->pedir('POST', '/' . $this->wabaId . '/subscribed_apps', []);
    }

    // ---------------------------------------------------------------- Llamadas (Calling API)

    /** Contestar, rechazar o colgar una llamada: pre_accept y accept llevan el SDP de respuesta del navegador. */
    public function llamadaAccion(string $callId, string $accion, string $sdp = ''): array
    {
        $c = ['messaging_product' => 'whatsapp', 'call_id' => $callId, 'action' => $accion];
        if ($sdp !== '') {
            $c['session'] = ['sdp_type' => 'answer', 'sdp' => $sdp];
        }
        return $this->pedir('POST', '/' . $this->phoneNumberId . '/calls', $c);
    }

    /** Llamar al cliente (necesita su permiso). Devuelve call_id. */
    public function llamar(string $para, string $sdpOferta, string $referencia): array
    {
        $r = $this->pedir('POST', '/' . $this->phoneNumberId . '/calls', ['messaging_product' => 'whatsapp', 'to' => $para, 'action' => 'connect',
            'session' => ['sdp_type' => 'offer', 'sdp' => $sdpOferta], 'biz_opaque_callback_data' => mb_substr($referencia, 0, 512)]);
        if (!$r['ok']) {
            return $r;
        }
        return ['ok' => true, 'call_id' => (string) ($r['datos']['calls'][0]['id'] ?? '')];
    }

    /** Mensaje con el botón de Meta para que el cliente dé permiso de llamarlo. */
    public function pedirPermisoLlamada(string $para, string $texto): array
    {
        return $this->enviar(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $para, 'type' => 'interactive',
            'interactive' => ['type' => 'call_permission_request', 'action' => ['name' => 'call_permission_request'], 'body' => ['text' => mb_substr($texto, 0, 1024)]]]);
    }

    /** Encender o apagar las llamadas del número (y el horario de atención de llamadas). */
    public function ajustesLlamadas(array $calling): array
    {
        return $this->pedir('POST', '/' . $this->phoneNumberId . '/settings', ['calling' => $calling]);
    }

    // ---------------------------------------------------------------- Diagnóstico (src/Diagnostico.php)

    /** Estado del número según Meta: nombre, calidad, estado de conexión y límite de mensajes (solo lo que Meta dé). */
    public function estadoNumero(): array
    {
        $r = $this->pedir('GET', '/' . $this->phoneNumberId . '?fields=display_phone_number,verified_name,quality_rating,status,name_status,messaging_limit_tier,platform_type');
        if (!$r['ok']) {
            return $r;
        }
        $d = $r['datos'];
        return ['ok' => true, 'numero' => (string) ($d['display_phone_number'] ?? ''), 'nombre' => (string) ($d['verified_name'] ?? ''),
                'calidad' => strtoupper((string) ($d['quality_rating'] ?? '')), 'estado' => strtoupper((string) ($d['status'] ?? '')),
                'estado_nombre' => strtoupper((string) ($d['name_status'] ?? '')), 'limite' => (string) ($d['messaging_limit_tier'] ?? ''),
                'plataforma' => strtoupper((string) ($d['platform_type'] ?? ''))];
    }

    /** ¿La app de Tukán está suscrita a esta cuenta de WhatsApp (WABA)? Sin eso Meta no avisa lo que llega. */
    public function appsSuscritas(): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el "Identificador de la cuenta de WhatsApp Business" (WABA ID) en Números.', 'sin_waba' => true];
        }
        $r = $this->pedir('GET', '/' . $this->wabaId . '/subscribed_apps');
        if (!$r['ok']) {
            return $r;
        }
        $apps = [];
        foreach ((array) ($r['datos']['data'] ?? []) as $a) {
            $x = (array) ($a['whatsapp_business_api_data'] ?? $a);
            $apps[] = ['id' => (string) ($x['id'] ?? ''), 'nombre' => (string) ($x['name'] ?? '')];
        }
        return ['ok' => true, 'apps' => $apps];
    }

    /**
     * Campos del webhook que la app de Meta tiene encendidos para WhatsApp (messages, calls...). Se pide con el token de la APP
     * (META_APP_ID|META_APP_SECRET), no con el del cliente. Devuelve ['ok'=>false,'sin_config'=>true] si el servidor no tiene esas claves.
     */
    public static function camposDelWebhook(): array
    {
        $app = preg_replace('/\D+/', '', (string) getenv('META_APP_ID'));
        $sec = (string) getenv('META_APP_SECRET');
        if ($app === '' || $sec === '') {
            return ['ok' => false, 'sin_config' => true, 'error' => 'El servidor no tiene las claves de la app de Meta para revisar el webhook.'];
        }
        $ch = curl_init(self::base() . '/' . $app . '/subscriptions');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
                                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $app . '|' . $sec, 'Accept: application/json']]);
        $resp = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $falla = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'No se pudo conectar con Meta (' . $falla . ').'];
        }
        $d = json_decode((string) $resp, true);
        if ($codigo < 200 || $codigo >= 300 || !is_array($d)) {
            return ['ok' => false, 'error' => self::explicar(is_array($d) ? $d : [], $codigo)];
        }
        foreach ((array) ($d['data'] ?? []) as $s) {
            if (($s['object'] ?? '') === 'whatsapp_business_account') {
                $campos = array_map(fn ($f) => (string) (is_array($f) ? ($f['name'] ?? '') : $f), (array) ($s['fields'] ?? []));
                return ['ok' => true, 'activo' => ($s['active'] ?? true) !== false, 'url' => (string) ($s['callback_url'] ?? ''), 'campos' => array_values(array_filter($campos))];
            }
        }
        return ['ok' => true, 'activo' => false, 'url' => '', 'campos' => []];
    }

    private function enviar(array $cuerpo): array
    {
        $r = $this->pedir('POST', '/' . $this->phoneNumberId . '/messages', $cuerpo);
        if (!$r['ok']) {
            return $r;
        }
        return ['ok' => true, 'wamid' => (string) ($r['datos']['messages'][0]['id'] ?? '')];
    }

    private function pedir(string $metodo, string $ruta, ?array $cuerpo = null): array
    {
        if ($this->esMuestra()) {
            return ['ok' => false, 'error' => self::AVISO_MUESTRA];
        }
        if ($this->token === '' || $this->phoneNumberId === '') {
            return ['ok' => false, 'error' => 'Este número no tiene token o Phone number ID. Complétalo en Números.'];
        }
        $ch = curl_init(self::base() . $ruta);
        $cab = ['Authorization: Bearer ' . $this->token, 'Accept: application/json'];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CUSTOMREQUEST => $metodo,
        ];
        if ($cuerpo !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($cuerpo, JSON_UNESCAPED_UNICODE);
            $cab[] = 'Content-Type: application/json';
        }
        $opts[CURLOPT_HTTPHEADER] = $cab;
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $falla = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'No se pudo conectar con Meta (' . $falla . '). Revisa el internet del servidor.'];
        }
        $datos = json_decode((string) $resp, true);
        if ($codigo >= 200 && $codigo < 300 && is_array($datos)) {
            return ['ok' => true, 'datos' => $datos];
        }
        return ['ok' => false, 'error' => self::explicar(is_array($datos) ? $datos : [], $codigo), 'codigo' => (int) ($datos['error']['code'] ?? 0),
                'clave' => self::claveError(is_array($datos) ? $datos : [])];
    }

    /** El número de error de Meta que se guarda y se agrupa en Diagnóstico: el subcódigo si lo conocemos; si no, el código. */
    public static function claveError(array $datos): int
    {
        $err = $datos['error'] ?? $datos;
        $sub = (int) ($err['error_subcode'] ?? 0);
        return $sub && isset(self::ERRORES[$sub]) ? $sub : (int) ($err['code'] ?? 0);
    }

    public static function explicar(array $datos, int $http = 0): string
    {
        $err = $datos['error'] ?? $datos;
        $codigo = (int) ($err['code'] ?? 0);
        $sub = (int) ($err['error_subcode'] ?? 0);
        if ($sub && isset(self::ERRORES[$sub])) {
            return self::ERRORES[$sub];
        }
        if (isset(self::ERRORES[$codigo]) && !($codigo === 100 && !empty($err['error_user_msg']))) {
            return self::ERRORES[$codigo];
        }
        $msg = (string) ($err['error_user_msg'] ?? $err['error_data']['details'] ?? $err['message'] ?? $err['title'] ?? '');
        return 'Meta respondió con un error' . ($codigo ? " $codigo" : ($http ? " (HTTP $http)" : '')) . ($msg !== '' ? ": $msg" : '.');
    }
    // ---------------------------------------------------------------- Formularios de WhatsApp (Flows), sin servidor de datos

    /** Todos los formularios (Flows) de la cuenta, con su estado y los errores de validación que Meta encontró. */
    public function formularios(): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el "Identificador de la cuenta de WhatsApp Business" (WABA ID) en Números.'];
        }
        $r = $this->pedir('GET', '/' . rawurlencode($this->wabaId) . '/flows?fields=id,name,status,categories,validation_errors&limit=100');
        if (!$r['ok']) {
            return $r;
        }
        $lista = [];
        foreach ((array) ($r['datos']['data'] ?? []) as $f) {
            if (!is_array($f) || empty($f['id'])) {
                continue;
            }
            $lista[] = ['id' => (string) $f['id'], 'nombre' => (string) ($f['name'] ?? ''), 'estado' => strtoupper((string) ($f['status'] ?? 'DRAFT')),
                        'categorias' => array_values(array_map('strval', (array) ($f['categories'] ?? []))), 'errores' => self::erroresFlow($f['validation_errors'] ?? [])];
        }
        return ['ok' => true, 'formularios' => $lista];
    }

    /**
     * Crea un formulario nuevo (queda como BORRADOR). $flowJson ya viene como texto JSON. Si trae errores, Meta igual lo crea y los devuelve en 'errores'.
     * @param list<string> $categorias
     */
    public function crearFormulario(string $nombre, array $categorias, string $flowJson = ''): array
    {
        if ($this->wabaId === '') {
            return ['ok' => false, 'error' => 'Falta el "Identificador de la cuenta de WhatsApp Business" (WABA ID) en Números.'];
        }
        $cuerpo = ['name' => $nombre, 'categories' => array_values($categorias)];
        if ($flowJson !== '') {
            $cuerpo['flow_json'] = $flowJson;
        }
        $r = $this->pedir('POST', '/' . rawurlencode($this->wabaId) . '/flows', $cuerpo);
        if (!$r['ok']) {
            return $r;
        }
        if (empty($r['datos']['id'])) {
            return ['ok' => false, 'error' => 'Meta no devolvió el identificador del formulario.'];
        }
        return ['ok' => true, 'id' => (string) $r['datos']['id'], 'errores' => self::erroresFlow($r['datos']['validation_errors'] ?? [])];
    }

    /** Cambia el contenido (Flow JSON) de un BORRADOR. Un formulario ya publicado no se puede cambiar: hay que hacer una copia. */
    public function actualizarFormulario(string $flowId, string $flowJson): array
    {
        if ($this->esMuestra()) {
            return ['ok' => false, 'error' => self::AVISO_MUESTRA];
        }
        if ($this->token === '' || $this->phoneNumberId === '') {
            return ['ok' => false, 'error' => 'Este número no tiene token o Phone number ID. Complétalo en Números.'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'flow');
        if ($tmp === false || file_put_contents($tmp, $flowJson) === false) {
            return ['ok' => false, 'error' => 'No se pudo preparar el archivo del formulario.'];
        }
        $ch = curl_init(self::base() . '/' . rawurlencode($flowId) . '/assets');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token, 'Accept: application/json'],
            CURLOPT_POSTFIELDS => ['file' => new \CURLFile($tmp, 'application/json', 'flow.json'), 'name' => 'flow.json', 'asset_type' => 'FLOW_JSON'],
        ]);
        $resp = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $falla = curl_error($ch);
        curl_close($ch);
        @unlink($tmp);
        if ($resp === false) {
            return ['ok' => false, 'error' => 'No se pudo conectar con Meta (' . $falla . '). Revisa el internet del servidor.'];
        }
        $d = json_decode((string) $resp, true);
        if ($codigo >= 200 && $codigo < 300 && is_array($d)) {
            return ['ok' => true, 'errores' => self::erroresFlow($d['validation_errors'] ?? [])];
        }
        return ['ok' => false, 'error' => self::explicar(is_array($d) ? $d : [], $codigo), 'errores' => self::erroresFlow(is_array($d) ? ($d['error']['error_data']['validation_errors'] ?? $d['validation_errors'] ?? []) : [])];
    }

    /** Publica el borrador (después ya no se puede editar). Si tiene errores, Meta no lo deja. */
    public function publicarFormulario(string $flowId): array
    {
        return $this->accionFormulario('POST', $flowId, '/publish');
    }

    /** Deja de ofrecer un formulario publicado (queda "obsoleto"). Los que ya se mandaron siguen funcionando un tiempo. */
    public function deprecarFormulario(string $flowId): array
    {
        return $this->accionFormulario('POST', $flowId, '/deprecate');
    }

    /** Borra un formulario que todavía es borrador. */
    public function borrarFormulario(string $flowId): array
    {
        return $this->accionFormulario('DELETE', $flowId, '');
    }

    private function accionFormulario(string $metodo, string $flowId, string $final): array
    {
        if (!preg_match('/^\d{1,30}$/', $flowId)) {
            return ['ok' => false, 'error' => 'El identificador del formulario no es válido.'];
        }
        $r = $this->pedir($metodo, '/' . $flowId . $final, $metodo === 'POST' ? [] : null);
        if (!$r['ok']) {
            return $r;
        }
        return ['ok' => true];
    }

    /** Dirección para ver cómo se ve el formulario en un celular (dura unas horas). */
    public function vistaPreviaFormulario(string $flowId): array
    {
        if (!preg_match('/^\d{1,30}$/', $flowId)) {
            return ['ok' => false, 'error' => 'El identificador del formulario no es válido.'];
        }
        $r = $this->pedir('GET', '/' . $flowId . '?fields=preview.invalidate(false)');
        if (!$r['ok']) {
            return $r;
        }
        $url = (string) ($r['datos']['preview']['preview_url'] ?? '');
        if (!preg_match('#^https://#', $url) && !($url !== '' && str_starts_with($url, rtrim((string) getenv('META_GRAPH_URL'), '/') . '/'))) {
            return ['ok' => false, 'error' => 'Meta no devolvió la vista previa.'];
        }
        return ['ok' => true, 'url' => $url, 'vence' => (string) ($r['datos']['preview']['expires_at'] ?? '')];
    }

    /** El contenido (Flow JSON) de un formulario que se hizo fuera de este programa, para poder verlo y cambiarlo aquí. */
    public function contenidoFormulario(string $flowId): array
    {
        if (!preg_match('/^\d{1,30}$/', $flowId)) {
            return ['ok' => false, 'error' => 'El identificador del formulario no es válido.'];
        }
        $r = $this->pedir('GET', '/' . $flowId . '/assets');
        if (!$r['ok']) {
            return $r;
        }
        $url = '';
        foreach ((array) ($r['datos']['data'] ?? []) as $a) {
            if (is_array($a) && ($a['asset_type'] ?? '') === 'FLOW_JSON') {
                $url = (string) ($a['download_url'] ?? '');
            }
        }
        $base = rtrim((string) getenv('META_GRAPH_URL'), '/');
        if (!preg_match('#^https://#', $url) && !($base !== '' && str_starts_with($url, $base . '/'))) {
            return ['ok' => false, 'error' => 'Meta no devolvió el contenido del formulario.'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['User-Agent: TukanWhatsApp/1.0']]);
        $json = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($json) || $codigo < 200 || $codigo >= 300 || strlen($json) > 500000) {
            return ['ok' => false, 'error' => 'Meta no entregó el contenido del formulario.'];
        }
        return ['ok' => true, 'json' => $json];
    }

    /**
     * Manda el botón que abre el formulario (mensaje interactivo tipo "flow"). Solo dentro de las 24 horas.
     * @param array{flow_id:string,token:string,texto:string,boton:string,pantalla:string,borrador?:bool,encabezado?:string,pie?:string} $p
     */
    public function enviarFormulario(string $para, array $p): array
    {
        $parametros = ['flow_message_version' => '3', 'flow_token' => $p['token'], 'flow_id' => $p['flow_id'], 'flow_cta' => mb_substr($p['boton'], 0, 30),
                       'flow_action' => 'navigate', 'flow_action_payload' => ['screen' => $p['pantalla']]];
        if (!empty($p['borrador'])) {
            $parametros['mode'] = 'draft';
        }
        $i = ['type' => 'flow', 'body' => ['text' => mb_substr($p['texto'], 0, 1024)], 'action' => ['name' => 'flow', 'parameters' => $parametros]];
        if (!empty($p['encabezado'])) {
            $i['header'] = ['type' => 'text', 'text' => mb_substr($p['encabezado'], 0, 60)];
        }
        if (!empty($p['pie'])) {
            $i['footer'] = ['text' => mb_substr($p['pie'], 0, 60)];
        }
        return $this->enviar(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $para, 'type' => 'interactive', 'interactive' => $i]);
    }

    /**
     * Errores de validación de Meta (validation_errors) en una lista simple: [mensaje, tipo, línea].
     * @return list<array{error:string, mensaje:string, linea:int}>
     */
    public static function erroresFlow(mixed $errs): array
    {
        $r = [];
        foreach (is_array($errs) ? $errs : [] as $e) {
            if (!is_array($e)) {
                continue;
            }
            $r[] = ['error' => mb_substr((string) ($e['error'] ?? $e['error_type'] ?? ''), 0, 80), 'mensaje' => mb_substr((string) ($e['message'] ?? ''), 0, 400),
                    'linea' => (int) ($e['line_start'] ?? 0)];
            if (count($r) >= 30) {
                break;
            }
        }
        return $r;
    }
}
