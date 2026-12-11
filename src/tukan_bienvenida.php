<?php
declare(strict_types=1);

/**
 * Bienvenida de Tukán: librería de UN SOLO ARCHIVO (sin composer, sin tablas, sin consultas a nadie) que saluda a quien acaba de crear
 * su cuenta (demo o prueba) en un programa Tukán: una ventana «¡Bienvenido! Estamos para ayudarte en tus primeros pasos» con un botón
 * que abre el WhatsApp de soporte de Tukán, y luego un botoncito «💬 ¿Ayuda?» abajo mientras la cuenta es nueva.
 * Pasos para conectarla: compartido/LEEME_BIENVENIDA.md (4 pasos). Cada programa guarda una copia SIN CAMBIOS.
 *
 *   require_once __DIR__ . '/tukan_bienvenida.php';
 *   tukan_bienvenida_config(['programa' => 'TuSalón', 'usuario' => fn () => ..., 'cliente' => fn () => ..., 'activo' => fn () => ...]);
 *   <?= tukan_bienvenida_html() ?>      // una sola vez, antes de </body> en el diseño de las páginas internas
 *
 * Reglas de oro:
 * - Nunca rompe el programa: cualquier error = no se muestra nada.
 * - Solo sale a dueños/administradores de una cuenta CREADA hace pocos días (30 por defecto) y con el módulo encendido.
 * - La ventana sale sola UNA vez por persona y navegador (se recuerda en el navegador); el botoncito «¿Ayuda?» se puede cerrar.
 * - Los textos ya vienen traducidos (es, en, fr, pt, it) según el idioma de la página (tukan_idioma_actual() si el programa lo tiene).
 * - Probar desde la consola:  php tukan_bienvenida.php probar [idioma]
 *
 * Versión 1 (2026-12-11).
 */

if (!function_exists('tukan_bienvenida_config')) {

    define('TUKAN_BIENVENIDA_VERSION', '1');
    define('TUKAN_BIENVENIDA_WHATSAPP', '593983662181');   // WhatsApp de soporte y ventas de Tukán Software (098 366 2181)

    /**
     * Configura (o lee) la librería. Opciones:
     *   programa  nombre del programa como lo ve el cliente ('TuSalón'). Obligatoria.
     *   usuario   fn(): ?array → ['id' => '7', 'nombre' => 'Ana'] si quien mira es DUEÑO o ADMINISTRADOR de la cuenta; null = no mostrar.
     *   cliente   fn(): ?array → ['ref' => '12', 'nombre' => 'Salón Ana', 'creado' => '2026-12-11 10:00:00' | timestamp] la cuenta (negocio);
     *             'creado' es cuándo se creó la cuenta. Sin 'creado' válido no se muestra nada.
     *   activo    fn(): bool  → ¿el cliente tiene encendido el módulo «Bienvenida de Tukán»? (por defecto sí)
     *   dias      días que la cuenta cuenta como «nueva» (30).
     *   whatsapp  número en formato internacional sin + (por defecto el de Tukán; o la variable TUKAN_BIENVENIDA_WHATSAPP).
     *   flotante  bool: mostrar el botoncito «💬 ¿Ayuda?» después de cerrar la ventana (true).
     *   idioma    fn(): string  el idioma de la página; por defecto tukan_idioma_actual() si existe, si no 'es'.
     *   nonce     fn(): string  el nonce de la política de seguridad (CSP) del programa, si usa uno.
     *   ahora     fn(): int  SOLO pruebas: la hora con la que se cuentan los días.
     */
    function tukan_bienvenida_config(?array $nuevo = null): array
    {
        static $cfg = ['programa' => '', 'usuario' => null, 'cliente' => null, 'activo' => null, 'dias' => 30, 'whatsapp' => null,
                       'flotante' => true, 'idioma' => null, 'nonce' => null, 'ahora' => null];
        if ($nuevo !== null) {
            $cfg = array_replace($cfg, array_intersect_key($nuevo, $cfg));
        }
        return $cfg;
    }

    /** Textos de la pantalla en los 5 idiomas de Tukán. {p} = programa, {n} = nombre de la persona, {b} = negocio. */
    function tukan_bienvenida_textos(string $idioma): array
    {
        $t = [
            'es' => [
                'titulo'   => '¡Bienvenido a {p}!',
                'titulo_n' => '¡Bienvenido a {p}, {n}!',
                'texto'    => 'Gracias por crear tu cuenta. Estamos para ayudarte en tus primeros pasos.',
                'texto2'   => 'Si necesitas cualquier información o tienes una duda, escríbenos por WhatsApp: te respondemos con gusto.',
                'whatsapp' => 'Escribir por WhatsApp',
                'cerrar'   => 'Empezar a usar {p}',
                'ayuda'    => '¿Ayuda?',
                'ocultar'  => 'Ocultar',
                'cerrar_x' => 'Cerrar',
                'mensaje'  => 'Hola Tukán, acabo de crear mi cuenta de {p}{b} y quiero ayuda con los primeros pasos.',
            ],
            'en' => [
                'titulo'   => 'Welcome to {p}!',
                'titulo_n' => 'Welcome to {p}, {n}!',
                'texto'    => 'Thank you for creating your account. We are here to help you with your first steps.',
                'texto2'   => 'If you need any information or have a question, message us on WhatsApp: we will be happy to help.',
                'whatsapp' => 'Message us on WhatsApp',
                'cerrar'   => 'Start using {p}',
                'ayuda'    => 'Need help?',
                'ocultar'  => 'Hide',
                'cerrar_x' => 'Close',
                'mensaje'  => 'Hello Tukán, I just created my {p} account{b} and I would like help with the first steps.',
            ],
            'fr' => [
                'titulo'   => 'Bienvenue sur {p} !',
                'titulo_n' => 'Bienvenue sur {p}, {n} !',
                'texto'    => 'Merci d’avoir créé votre compte. Nous sommes là pour vous aider dans vos premiers pas.',
                'texto2'   => 'Si vous avez besoin d’informations ou d’une question, écrivez-nous sur WhatsApp : nous vous répondrons avec plaisir.',
                'whatsapp' => 'Écrire sur WhatsApp',
                'cerrar'   => 'Commencer à utiliser {p}',
                'ayuda'    => 'Besoin d’aide ?',
                'ocultar'  => 'Masquer',
                'cerrar_x' => 'Fermer',
                'mensaje'  => 'Bonjour Tukán, je viens de créer mon compte {p}{b} et j’aimerais de l’aide pour les premiers pas.',
            ],
            'pt' => [
                'titulo'   => 'Bem-vindo ao {p}!',
                'titulo_n' => 'Bem-vindo ao {p}, {n}!',
                'texto'    => 'Obrigado por criar sua conta. Estamos aqui para ajudar você nos primeiros passos.',
                'texto2'   => 'Se precisar de qualquer informação ou tiver uma dúvida, escreva para nós no WhatsApp: respondemos com prazer.',
                'whatsapp' => 'Escrever no WhatsApp',
                'cerrar'   => 'Começar a usar o {p}',
                'ayuda'    => 'Ajuda?',
                'ocultar'  => 'Ocultar',
                'cerrar_x' => 'Fechar',
                'mensaje'  => 'Olá Tukán, acabei de criar minha conta do {p}{b} e quero ajuda com os primeiros passos.',
            ],
            'it' => [
                'titulo'   => 'Benvenuto in {p}!',
                'titulo_n' => 'Benvenuto in {p}, {n}!',
                'texto'    => 'Grazie per aver creato il tuo account. Siamo qui per aiutarti nei primi passi.',
                'texto2'   => 'Se ti serve qualsiasi informazione o hai un dubbio, scrivici su WhatsApp: ti rispondiamo volentieri.',
                'whatsapp' => 'Scrivici su WhatsApp',
                'cerrar'   => 'Inizia a usare {p}',
                'ayuda'    => 'Aiuto?',
                'ocultar'  => 'Nascondi',
                'cerrar_x' => 'Chiudi',
                'mensaje'  => 'Ciao Tukán, ho appena creato il mio account di {p}{b} e vorrei aiuto con i primi passi.',
            ],
        ];
        return $t[$idioma] ?? $t['es'];
    }

    function tukan_bienvenida_idioma(): string
    {
        try {
            $f = tukan_bienvenida_config()['idioma'];
            $l = is_callable($f) ? (string) $f() : (function_exists('tukan_idioma_actual') ? (string) tukan_idioma_actual() : 'es');
        } catch (Throwable $e) {
            $l = 'es';
        }
        $l = strtolower(substr($l, 0, 2));
        return in_array($l, ['es', 'en', 'fr', 'pt', 'it'], true) ? $l : 'es';
    }

    /** Fecha de creación (texto o número) → timestamp, o null si no sirve. */
    function tukan_bienvenida_fecha(mixed $v): ?int
    {
        if ($v instanceof DateTimeInterface) {
            return $v->getTimestamp();
        }
        if (is_int($v) || (is_string($v) && ctype_digit($v) && strlen($v) >= 9)) {
            return (int) $v > 0 ? (int) $v : null;
        }
        if (is_string($v) && trim($v) !== '') {
            $t = strtotime(trim($v));
            return $t === false ? null : $t;
        }
        return null;
    }

    /**
     * La regla (se prueba sola): ¿se muestra la bienvenida? Devuelve null (no) o los datos para dibujarla.
     * $ctx = ['activo' => bool, 'usuario' => ?array, 'cliente' => ?array, 'dias' => int, 'ahora' => int]
     */
    function tukan_bienvenida_decidir(array $ctx): ?array
    {
        if (empty($ctx['activo']) || !is_array($ctx['usuario'] ?? null) || !is_array($ctx['cliente'] ?? null)) {
            return null;
        }
        $u = $ctx['usuario'];
        $c = $ctx['cliente'];
        $creado = tukan_bienvenida_fecha($c['creado'] ?? null);
        $ahora = (int) ($ctx['ahora'] ?? time());
        $dias = max(1, (int) ($ctx['dias'] ?? 30));
        if ($creado === null || $creado > $ahora + 86400 || $ahora - $creado > $dias * 86400) {
            return null;
        }
        $id = trim((string) ($u['id'] ?? ''));
        $ref = trim((string) ($c['ref'] ?? ''));
        if ($id === '') {
            return null;
        }
        return [
            'clave'   => 'tkb:' . substr(hash('sha256', $ref . '|' . $id . '|' . $creado), 0, 16),
            'nombre'  => trim((string) ($u['nombre'] ?? '')),
            'negocio' => trim((string) ($c['nombre'] ?? '')),
            'quedan'  => (int) ceil(($creado + $dias * 86400 - $ahora) / 86400),
        ];
    }

    function tukan_bienvenida_e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Solo el primer nombre, corto (para el saludo). */
    function tukan_bienvenida_primer_nombre(string $n): string
    {
        $n = trim(preg_replace('/\s+/u', ' ', $n) ?? '');
        if ($n === '' || str_contains($n, '@')) {
            return '';
        }
        $p = explode(' ', $n)[0];
        return mb_substr($p, 0, 30);
    }

    function tukan_bienvenida_numero(): string
    {
        $n = tukan_bienvenida_config()['whatsapp'];
        if (!is_string($n) || $n === '') {
            $n = (string) (getenv('TUKAN_BIENVENIDA_WHATSAPP') ?: '');
        }
        $n = preg_replace('/\D/', '', $n) ?? '';
        return strlen($n) >= 8 && strlen($n) <= 15 ? $n : TUKAN_BIENVENIDA_WHATSAPP;
    }

    /** El enlace de WhatsApp con el mensaje ya escrito (en el idioma de la página). */
    function tukan_bienvenida_enlace(string $programa, string $negocio, string $idioma): string
    {
        $t = tukan_bienvenida_textos($idioma);
        $b = $negocio !== '' ? ' (' . mb_substr($negocio, 0, 60) . ')' : '';
        $msg = strtr($t['mensaje'], ['{p}' => $programa, '{b}' => $b]);
        return 'https://wa.me/' . tukan_bienvenida_numero() . '?text=' . rawurlencode($msg);
    }

    /** La ventana + el botoncito, o '' si no toca. Nunca lanza errores. */
    function tukan_bienvenida_html(): string
    {
        try {
            $c = tukan_bienvenida_config();
            $programa = trim((string) $c['programa']);
            if ($programa === '') {
                return '';
            }
            $activo = is_callable($c['activo']) ? (bool) ($c['activo'])() : true;
            if (!$activo) {
                return '';
            }
            $usuario = is_callable($c['usuario']) ? ($c['usuario'])() : null;
            $cliente = $usuario ? (is_callable($c['cliente']) ? ($c['cliente'])() : null) : null;
            $ahora = is_callable($c['ahora']) ? (int) ($c['ahora'])() : time();
            $d = tukan_bienvenida_decidir(['activo' => true, 'usuario' => $usuario, 'cliente' => $cliente, 'dias' => (int) $c['dias'], 'ahora' => $ahora]);
            if ($d === null) {
                return '';
            }
            $nonce = is_callable($c['nonce']) ? (string) ($c['nonce'])() : '';
            return tukan_bienvenida_dibujar($programa, $d, tukan_bienvenida_idioma(), $nonce, (bool) $c['flotante']);
        } catch (Throwable $e) {
            return '';
        }
    }

    function tukan_bienvenida_dibujar(string $programa, array $d, string $idioma, string $nonce = '', bool $flotante = true): string
    {
        $t = tukan_bienvenida_textos($idioma);
        $e = 'tukan_bienvenida_e';
        $nombre = tukan_bienvenida_primer_nombre($d['nombre']);
        $titulo = strtr($nombre !== '' ? $t['titulo_n'] : $t['titulo'], ['{p}' => $programa, '{n}' => $nombre]);
        $wa = tukan_bienvenida_enlace($programa, $d['negocio'], $idioma);
        $n = $nonce !== '' ? ' nonce="' . $e($nonce) . '"' : '';
        $clave = $e($d['clave']);
        $tel = tukan_bienvenida_numero();
        $telVer = $tel === TUKAN_BIENVENIDA_WHATSAPP ? '098 366 2181' : '+' . $tel;
        $icono = '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 32 32"><path fill="currentColor" d="M16 3C8.8 3 3 8.7 3 15.8c0 2.5.7 4.9 2 7L3 29l6.4-2c2 1.1 4.3 1.7 6.6 1.7 7.2 0 13-5.7 13-12.8S23.2 3 16 3zm0 23.4c-2.1 0-4.1-.6-5.9-1.7l-.4-.3-3.8 1.2 1.2-3.7-.3-.4a10.4 10.4 0 0 1-1.7-5.7C5.1 10 10 5.3 16 5.3S26.9 10 26.9 15.8 22 26.4 16 26.4zm6-7.8c-.3-.2-1.9-.9-2.2-1-.3-.1-.5-.2-.7.2l-1 1.2c-.2.2-.4.2-.7.1a8.6 8.6 0 0 1-4.3-3.7c-.3-.6.3-.5.9-1.7.1-.2 0-.4 0-.6l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.2 1.1-1.2 2.8s1.2 3.2 1.4 3.4c.2.2 2.4 3.6 5.8 5.1 2.2.9 3 1 4.1.8.7-.1 1.9-.8 2.2-1.5.3-.7.3-1.4.2-1.5-.1-.2-.3-.3-.6-.4z"/></svg>';

        $h = '<!--notr--><div id="tkb" data-clave="' . $clave . '" hidden>';
        $h .= '<style' . $n . '>'
            . '#tkb-fondo{position:fixed;inset:0;background:rgba(10,20,30,.55);z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px}'
            . '#tkb-caja{background:#fff;color:#1d2733;max-width:420px;width:100%;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.3);padding:26px 22px 20px;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;position:relative;text-align:center}'
            . '#tkb-caja h2{margin:6px 0 10px;font-size:21px;line-height:1.3;color:#0b3d2e}'
            . '#tkb-caja p{margin:0 0 10px}'
            . '#tkb-caja .tkb-hola{font-size:40px;line-height:1}'
            . '#tkb-x{position:absolute;top:8px;right:10px;border:0;background:none;font-size:22px;cursor:pointer;color:#667;padding:4px 8px}'
            . '.tkb-wa{display:inline-flex;align-items:center;gap:8px;background:#25D366;color:#fff!important;text-decoration:none!important;font-weight:700;border-radius:999px;padding:12px 20px;margin:8px 0 4px;font-size:16px}'
            . '.tkb-wa:hover{background:#1ebe5a}'
            . '.tkb-tel{display:block;font-size:13px;color:#667;margin-bottom:12px}'
            . '#tkb-ok{border:1px solid #cfd6dd;background:#f5f7f9;color:#1d2733;border-radius:999px;padding:9px 18px;cursor:pointer;font:inherit}'
            . '#tkb-flota{position:fixed;left:14px;bottom:14px;z-index:2147482999;display:flex;align-items:center;gap:2px;font:14px/1 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
            . '#tkb-flota a{display:inline-flex;align-items:center;gap:6px;background:#25D366;color:#fff!important;text-decoration:none!important;font-weight:700;border-radius:999px;padding:9px 14px;box-shadow:0 4px 14px rgba(0,0,0,.25)}'
            . '#tkb-flota button{border:0;background:#fff;color:#556;border-radius:50%;width:22px;height:22px;cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,.2);font-size:13px;line-height:22px;padding:0;margin-left:-6px;align-self:flex-start}'
            . '#tkb[hidden],#tkb-fondo[hidden],#tkb-flota[hidden]{display:none!important}'
            . '@media print{#tkb{display:none!important}}'
            . '</style>';
        $h .= '<div id="tkb-fondo" role="dialog" aria-modal="true" aria-labelledby="tkb-titulo" hidden><div id="tkb-caja">'
            . '<button type="button" id="tkb-x" aria-label="' . $e($t['cerrar_x']) . '">✕</button>'
            . '<div class="tkb-hola">👋</div>'
            . '<h2 id="tkb-titulo">' . $e($titulo) . '</h2>'
            . '<p>' . $e($t['texto']) . '</p>'
            . '<p>' . $e($t['texto2']) . '</p>'
            . '<a class="tkb-wa" id="tkb-wa" href="' . $e($wa) . '" target="_blank" rel="noopener">' . $icono . $e($t['whatsapp']) . '</a>'
            . '<span class="tkb-tel">WhatsApp ' . $e($telVer) . '</span>'
            . '<button type="button" id="tkb-ok">' . $e(strtr($t['cerrar'], ['{p}' => $programa])) . '</button>'
            . '</div></div>';
        if ($flotante) {
            $h .= '<div id="tkb-flota" hidden><a href="' . $e($wa) . '" target="_blank" rel="noopener" title="WhatsApp ' . $e($telVer) . '">'
                . $icono . $e($t['ayuda']) . '</a><button type="button" id="tkb-ocultar" aria-label="' . $e($t['ocultar']) . '" title="' . $e($t['ocultar']) . '">✕</button></div>';
        }
        $h .= '</div>';
        // Guarda en el navegador: 'v' = ya vio la ventana, 'o' = ocultó el botoncito. Si el navegador no deja guardar, se muestra una sola vez por página.
        $h .= '<script' . $n . '>(function(){try{var r=document.getElementById("tkb");if(!r)return;var k=r.getAttribute("data-clave"),s={};'
            . 'try{s=JSON.parse(localStorage.getItem(k)||"{}")||{}}catch(e){}'
            . 'function g(){try{localStorage.setItem(k,JSON.stringify(s))}catch(e){}}'
            . 'var f=document.getElementById("tkb-fondo"),fl=document.getElementById("tkb-flota");r.hidden=false;'
            . 'function flota(){if(fl&&!s.o)fl.hidden=false}'
            . 'function cerrar(){f.hidden=true;s.v=1;g();flota();document.removeEventListener("keydown",esc)}'
            . 'function esc(ev){if(ev.key==="Escape")cerrar()}'
            . 'if(!s.v){f.hidden=false;document.addEventListener("keydown",esc);var b=document.getElementById("tkb-ok");if(b)b.focus()}else{flota()}'
            . 'document.getElementById("tkb-x").addEventListener("click",cerrar);document.getElementById("tkb-ok").addEventListener("click",cerrar);'
            . 'document.getElementById("tkb-wa").addEventListener("click",function(){s.v=1;g();setTimeout(cerrar,50)});'
            . 'f.addEventListener("click",function(ev){if(ev.target===f)cerrar()});'
            . 'var o=document.getElementById("tkb-ocultar");if(o)o.addEventListener("click",function(){s.o=1;g();fl.hidden=true});'
            . '}catch(e){}})();</script><!--/notr-->';
        return $h;
    }
}

// ---------------------------------------------------------------------------------------------- consola: php tukan_bienvenida.php probar [idioma]
if (PHP_SAPI === 'cli' && isset($argv) && realpath((string) ($argv[0] ?? '')) === __FILE__) {
    if (($argv[1] ?? '') !== 'probar') {
        fwrite(STDERR, "Uso: php tukan_bienvenida.php probar [es|en|fr|pt|it]\n");
        exit(1);
    }
    $l = $argv[2] ?? 'es';
    tukan_bienvenida_config(['programa' => 'TuPrograma', 'idioma' => fn () => $l,
        'usuario' => fn () => ['id' => '1', 'nombre' => 'Ana Pérez'], 'cliente' => fn () => ['ref' => '1', 'nombre' => 'Negocio de prueba', 'creado' => time()]]);
    $h = tukan_bienvenida_html();
    echo $h !== '' && str_contains($h, 'https://wa.me/') ? "BIENVENIDA: FUNCIONA (versión " . TUKAN_BIENVENIDA_VERSION . ", idioma $l, WhatsApp " . tukan_bienvenida_numero() . ")\n" : "BIENVENIDA: NO SALE\n";
    exit($h !== '' ? 0 : 1);
}
