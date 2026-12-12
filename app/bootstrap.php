<?php
declare(strict_types=1);

/**
 * Arranque de WhatsApp Tukán: configuración, sesión, conexión y funciones de ayuda.
 * La configuración vive en config/.env (fuera de la carpeta pública y fuera de GitHub).
 */

define('RAIZ', dirname(__DIR__));
date_default_timezone_set('America/Guayaquil');

$envFile = getenv('TUWA_ENV') ?: RAIZ . '/config/.env';
if (is_file($envFile)) {
    foreach (parse_ini_file($envFile, false, INI_SCANNER_RAW) ?: [] as $k => $v) {
        if (getenv($k) === false) {
            putenv("$k=$v");
        }
    }
}

spl_autoload_register(function (string $clase): void {
    if (str_starts_with($clase, 'TuWhatsApp\\')) {
        $archivo = RAIZ . '/src/' . substr($clase, 11) . '.php';
        if (is_file($archivo)) {
            require $archivo;
        }
    }
});

if (!defined('TUWA_SIN_SESION') && PHP_SAPI !== 'cli') {
    session_name('tuwhatsapp');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path'     => '/',
        'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
    // (14 nov 2026) Las sesiones van en carpeta propia: en Ubuntu el cron «sessionclean» borra las de /var/lib/php/sessions a los
    // 24 minutos (usa el php.ini, no este ini_set) y por eso la app pedía entrar a cada rato. Aquí PHP las limpia solo a los 30 días.
    $dirSesiones = (string) (getenv('TUWA_SESIONES') ?: '/var/lib/tuwhatsapp/sesiones');
    if (is_dir($dirSesiones) && is_writable($dirSesiones)) {
        session_save_path($dirSesiones);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '1000');
    }
    session_start();
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // App de Android (Google Play): abre /?r=bandeja&app=play. Se recuerda con una cookie para saber que estamos dentro de la app.
    if (($_GET['app'] ?? '') === 'play') {
        setcookie('tuwa_app', 'play', ['expires' => time() + 60 * 60 * 24 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
        $_COOKIE['tuwa_app'] = 'play';
    }
    // (14 nov 2026) Avisos nativos (protocolo v2, ver src/Fcm.php): la app abre la página con &disp=&ts=&prueba= (prueba HMAC con su
    // secreto). Si es válida, cookie firmada tuwa_disp y 302 a la misma página sin esos datos; si no, se ignoran.
    if (is_string($_GET['disp'] ?? null)) {
        try {
            if (\TuWhatsApp\Fcm::vincularDeUrl(db(), (string) $_GET['disp'], (string) ($_GET['ts'] ?? ''), (string) ($_GET['prueba'] ?? ''))) {
                header('Location: ' . \TuWhatsApp\Fcm::urlLimpia((string) ($_SERVER['REQUEST_URI'] ?? '/')), true, 302);
                exit;
            }
        } catch (\Throwable $e) {
            error_log('tuwhatsapp fcm url: ' . $e->getMessage());
        }
    }
    // App de iPhone (App Store, 13 nov 2026): abre con ?app=ios (u ?origen=ios) y manda «TukanIOS» en el navegador.
    // Se recuerda con la cookie canal=ios (1 año), sin depender de que el modo Google Play esté prendido.
    if ((string) ($_GET['app'] ?? $_GET['origen'] ?? '') === 'ios') {
        setcookie('canal', 'ios', ['expires' => time() + 60 * 60 * 24 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
            'secure' => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
        $_COOKIE['canal'] = 'ios';
    }
}

// ---------------------------------------------------------------------
// Funciones de ayuda
// ---------------------------------------------------------------------

/**
 * ¿Se está usando dentro de la app de Android (Google Play)? Ahí no se muestran precios del programa ni botones o enlaces para
 * pagarlo o pedirlo afuera (WhatsApp de ventas, transferencia, Payphone…), y el programa se llama «Tukán Mensajes» (Google no deja usar
 * la marca WhatsApp como nombre propio). Lo que el negocio cobra a SUS clientes (catálogo, pedidos, Plux) sí se ve. Ver docs/GOOGLE_PLAY.md.
 */
function en_app_android(): bool
{
    return ($_COOKIE['tuwa_app'] ?? '') === 'play';
}

/**
 * ¿Se está usando dentro de la app de iPhone (App Store)? Regla 3.1.1 de Apple (regla SIEMPRE de Dimitry, 12 nov 2026): ahí no se ve
 * ningún precio del plan, del agente con IA ni de nada que venda Tukán, ni botones, enlaces o formularios para pagar, contratar,
 * pedir, mejorar o cancelar el plan, ni textos que digan dónde pagar o a quién pedirlo («escribe a Tukán», WhatsApp de ventas).
 * Se reconoce por «TukanIOS» en el navegador (User-Agent) o por la cookie canal=ios (la deja ?app=ios u ?origen=ios).
 * Lo que el negocio cobra a SUS clientes (catálogo, pedidos, cotizaciones, Plux) y lo que cobra Meta por mensaje sí se ve.
 */
function en_app_ios(): bool
{
    return str_contains((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'TukanIOS') || ($_COOKIE['canal'] ?? '') === 'ios';
}

/** ¿Dentro de una app de tienda (Google Play o iPhone)? Ahí se esconde todo lo que vende Tukán. Lo propio de Google Play usa en_app_android(). */
function en_app_tienda(): bool
{
    return en_app_android() || en_app_ios();
}

/** Mensaje neutro cuando desde la app de iPhone llega una acción de pago, cancelación o cambio de plan. */
const NO_EN_APP_IOS = 'Esta acción no está disponible en la app.';

/** Nombre del programa en pantalla: «Tukán Mensajes» dentro de las apps (Google Play y iPhone: las tiendas no dejan usar la marca WhatsApp), «WhatsApp Tukán» en la web. */
function nombre_programa(): string
{
    return en_app_tienda() ? 'Tukán Mensajes' : 'WhatsApp Tukán';
}

/**
 * Cobro del plan con Google Play dentro de la app: APAGADO (la app 1.0.0 es solo para entrar con la cuenta que da Tukán).
 * Se prendería con TUWA_GOOGLE_PLAY_COBRO=1 en config/.env y "cobroGooglePlay": true en qfcorp/tukan-apps (apps/tuwhatsapp/app.json),
 * después de programar la pantalla de planes y la verificación de compras (docs/GOOGLE_PLAY.md).
 */
function cobro_google_play(): bool
{
    return getenv('TUWA_GOOGLE_PLAY_COBRO') === '1';
}

/** ¿Es la cuenta de muestra del revisor de Google (deploy/demo_google.php)? Nunca envía nada a Meta ni conecta números. */
function cuenta_muestra(?array $empresa = null): bool
{
    $empresa ??= empresa_actual();
    return !empty($empresa['muestra']);
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= \TuWhatsApp\Db::conectar();
}

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Texto escrito por clientes o usuarios (mensajes, nombres, notas): se escapa y NUNCA se traduce con el botón 🌐. */
function u(mixed $v): string
{
    return '<!--notr-->' . e($v) . '<!--/notr-->';
}

function url(string $ruta, array $params = []): string
{
    return '/?' . http_build_query(array_merge(['r' => $ruta], $params));
}

function redirigir(string $ruta, array $params = []): never
{
    header('Location: ' . url($ruta, $params));
    exit;
}

/** Dinero con 2 decimales; con 4 si es menos de un dólar y no es redondo (precios por mensaje). */
function dinero(float|string|null $v, bool $fino = false): string
{
    $v = (float) $v;
    $dec = $fino ? 4 : 2;
    return '$' . number_format($v, $dec, ',', '.');
}

function aviso(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['avisos'][] = [$tipo, $texto];
}

function tomar_avisos(): array
{
    $a = $_SESSION['avisos'] ?? [];
    unset($_SESSION['avisos']);
    return $a;
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">';
}

function csrf_ok(): bool
{
    return is_string($_POST['csrf'] ?? null) && hash_equals(csrf(), $_POST['csrf']);
}

function usuario(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    $id = (int) ($_SESSION['usuario_id'] ?? 0);
    if ($id > 0) {
        $f = usuario_de_sesion($id);
        if ($f) {
            return $u = $f;
        }
        // (14 nov 2026) La sesión ya no vale (contraseña cambiada, «cerrar en todos», celular cerrado desde Mi cuenta, usuario
        // desactivado): se corta aquí mismo, aunque la sesión de PHP siga viva en este aparato.
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        $id = 0;
    }
    if (PHP_SAPI !== 'cli' && is_string($_COOKIE[\TuWhatsApp\Sesiones::COOKIE] ?? null)) {
        $id = entrar_por_cookie();   // (14 nov 2026) «Recordar este celular»: la sesión se abre sola, como WhatsApp
    }
    if ($id <= 0) {
        return $u = null;
    }
    return $u = usuario_de_sesion($id);
}

/**
 * El usuario de la sesión, solo si la sesión sigue valiendo: usuario activo, misma generación de sesión ($_SESSION['gen'], sube al
 * cambiar la contraseña o «cerrar en todos») y, si entró con «Recordar este celular», que ese recuerdo siga existiendo.
 */
function usuario_de_sesion(int $id): ?array
{
    $recuerdo = (int) ($_SESSION['recuerdo'] ?? 0);
    $st = db()->prepare('SELECT id, nombre, correo, empresa_id, rol, super, idioma, sesion_gen,
                                EXISTS (SELECT 1 FROM sesiones_recordadas r WHERE r.id = ? AND r.usuario_id = usuarios.id AND r.expira > now()) AS recuerdo_ok
                         FROM usuarios WHERE id = ? AND activo');
    $st->execute([$recuerdo, $id]);
    $f = $st->fetch();
    if (!$f) {
        return null;
    }
    if (!array_key_exists('gen', $_SESSION)) {
        $_SESSION['gen'] = (int) $f['sesion_gen'];   // sesión de antes de esta versión (o sin sellar): se sella ahora
    } elseif ((int) $_SESSION['gen'] !== (int) $f['sesion_gen']) {
        return null;
    }
    if ($recuerdo > 0 && !$f['recuerdo_ok']) {
        return null;
    }
    unset($f['sesion_gen'], $f['recuerdo_ok']);
    return $f;
}

/**
 * Abre (o vuelve a sellar) la sesión de este aparato: usuario, generación de sesión actual y el recuerdo de este celular (si tiene).
 * $conClave: entró escribiendo la contraseña (sirve 5 minutos para activar la huella sin volver a pedirla).
 */
function sellar_sesion(int $id, ?int $recuerdo = null, bool $conClave = false): void
{
    $_SESSION['usuario_id'] = $id;
    $_SESSION['gen'] = \TuWhatsApp\Sesiones::generacion(db(), $id);
    if ($recuerdo) {
        $_SESSION['recuerdo'] = $recuerdo;
    } else {
        unset($_SESSION['recuerdo']);
    }
    if ($conClave) {
        $_SESSION['clave_ok'] = time();
    }
}

/**
 * (14 nov 2026, revisión) Correo de aviso cuando se activa una huella nueva en la cuenta: si no fue la persona, se entera y la quita.
 * Si el correo no está configurado en el servidor, no hace nada (nunca rompe la activación).
 */
function avisar_huella_nueva(array $u, string $aparato): void
{
    try {
        if (!\TuWhatsApp\Correo::configurado() || !\TuWhatsApp\Correo::valido((string) $u['correo'])) {
            return;
        }
        $texto = tukan_tr('Hola') . ' ' . $u['nombre'] . ":\n\n"
            . tukan_tr('Se activó una huella nueva para entrar a tu cuenta de WhatsApp Tukán') . ' (' . $aparato . ', ' . date('d/m/Y H:i') . ").\n\n"
            . tukan_tr('Si fuiste tú, no tienes que hacer nada. Si no fuiste tú, entra a Mi cuenta, quita esa huella y cambia tu contraseña.');
        \TuWhatsApp\Correo::enviar((string) $u['correo'], tukan_tr('Huella nueva en tu cuenta de WhatsApp Tukán'), $texto);
    } catch (\Throwable $e) {
        error_log('tuwhatsapp aviso de huella: ' . $e->getMessage());
    }
}

/** ¿Escribió su contraseña hace menos de 5 minutos? (para activar la huella) */
function clave_reciente(): bool
{
    return time() - (int) ($_SESSION['clave_ok'] ?? 0) < 300;
}

// ---------------------------------------------------------------------
// (14 nov 2026) La app se queda abierta como WhatsApp: «Recordar este celular» y entrar con huella.
// ---------------------------------------------------------------------

function es_https(): bool
{
    return (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Abre la sesión con la cookie tuwa_recordar. Devuelve el id del usuario o 0 (y borra la cookie si ya no sirve). */
function entrar_por_cookie(): int
{
    $cookie = (string) $_COOKIE[\TuWhatsApp\Sesiones::COOKIE];
    try {
        $id = \TuWhatsApp\Sesiones::usuarioDeCookie(db(), $cookie) ?? 0;
        if ($id > 0) {
            // El personal de Tukán entra solo desde el Panel Tukán Central (igual que en la pantalla de entrar)
            $st = db()->prepare('SELECT super FROM usuarios WHERE id = ?');
            $st->execute([$id]);
            if ($st->fetchColumn() && \TuWhatsApp\TukanCentral::soloCentral()) {
                \TuWhatsApp\Sesiones::olvidar(db(), $cookie);
                $id = 0;
            }
        }
    } catch (\Throwable $e) {
        error_log('tuwhatsapp recordar: ' . $e->getMessage());
        return 0;
    }
    if ($id <= 0) {
        borrar_cookie_recordar();
        return 0;
    }
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
    sellar_sesion($id, \TuWhatsApp\Sesiones::idDeCookie(db(), $cookie));
    return $id;
}

/** Guarda la cookie para que este celular no vuelva a pedir la contraseña. */
function recordar_este_celular(int $usuarioId): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $valor = \TuWhatsApp\Sesiones::recordar(db(), $usuarioId, $ua, en_app_android() ? 'App Tukán Mensajes · Android' : null,
                                              \TuWhatsApp\Fcm::dispositivoCookie());   // el celular de la app (cerrar esta sesión lo desvincula)
    setcookie(\TuWhatsApp\Sesiones::COOKIE, $valor, ['expires' => time() + 60 * 60 * 24 * \TuWhatsApp\Sesiones::DIAS, 'path' => '/',
        'secure' => es_https(), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[\TuWhatsApp\Sesiones::COOKIE] = $valor;
}

function borrar_cookie_recordar(): void
{
    if (!headers_sent()) {
        setcookie(\TuWhatsApp\Sesiones::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => es_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
    unset($_COOKIE[\TuWhatsApp\Sesiones::COOKIE]);
}

/** Id del recuerdo de este celular (o null). */
function este_celular(): ?int
{
    $c = $_COOKIE[\TuWhatsApp\Sesiones::COOKIE] ?? null;
    return is_string($c) ? \TuWhatsApp\Sesiones::idDeCookie(db(), $c) : null;
}

/** Dominio para la huella (rpId) y origen exacto de la página (lo que firma el celular). */
function huella_rp_id(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return (string) preg_replace('/:\d+$/', '', $host);
}

function huella_origen(): string
{
    return (es_https() ? 'https' : 'http') . '://' . strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
}

/** Personal de Tukán: ve el panel de Clientes y puede entrar a cualquier cuenta para dar soporte. */
/** ¿La cuenta que se está mirando tiene encendido este módulo? (ver src/Modulos.php) */
function modulo(string $clave): bool
{
    return \TuWhatsApp\Modulos::activo(empresa_actual(), $clave);
}

function es_super(): bool
{
    return (bool) (usuario()['super'] ?? false);
}

/** Administrador de su cuenta (o personal de Tukán): cambia reglas, gasto, números y equipo. Los agentes solo atienden. */
function es_admin(): bool
{
    return es_super() || (usuario()['rol'] ?? '') === 'admin';
}

/** La empresa que se está mirando: la del usuario o, si es de Tukán y entró a dar soporte, la del cliente. */
function empresa_actual(): ?array
{
    static $cache = [];
    $u = usuario();
    if (!$u) {
        return null;
    }
    $id = (int) $u['empresa_id'];
    if (es_super() && !empty($_SESSION['empresa_vista'])) {
        $id = (int) $_SESSION['empresa_vista'];
    }
    return $cache[$id] ??= \TuWhatsApp\Empresas::buscar(db(), $id);
}

function viendo_otra_empresa(): bool
{
    $e = empresa_actual();
    return $e !== null && (int) $e['id'] !== (int) (usuario()['empresa_id'] ?? 0);
}

/** La línea (número de WhatsApp) que se está mirando en el panel. */
function linea_actual(): ?array
{
    $e = empresa_actual();
    if (!$e) {
        return null;
    }
    $lineas = \TuWhatsApp\Lineas::todas(db(), (int) $e['id']);
    if (!$lineas) {
        return null;
    }
    $id = (int) ($_SESSION['linea_id'] ?? 0);
    foreach ($lineas as $l) {
        if ((int) $l['id'] === $id) {
            return $l;
        }
    }
    $_SESSION['linea_id'] = (int) $lineas[0]['id'];
    return $lineas[0];
}

/** Botón "?" con una explicación corta que se abre al tocarlo (en vez de párrafos fijos arriba de cada pantalla). $html ya viene escapado. */
function ayuda(string $html): string
{
    return '<details class="ayuda"><summary title="Ayuda" aria-label="Ayuda">?</summary><div class="ayuda-texto">' . $html . '</div></details>';
}

/** "sábado 7 de noviembre" */
function fecha_larga(DateTimeImmutable $d): string
{
    $idioma = function_exists('tukan_idioma_actual') ? tukan_idioma_actual() : 'es';
    $n = (int) $d->format('N');
    $m = (int) $d->format('n');
    $j = (int) $d->format('j');
    $l = [
        'en' => [['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']],
        'fr' => [['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'], ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']],
        'pt' => [['segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'], ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro']],
        'it' => [['lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato', 'domenica'], ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre']],
        'es' => [['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'], ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']],
    ];
    [$dias, $meses] = $l[$idioma] ?? $l['es'];
    return match ($idioma) {
        'en' => $dias[$n - 1] . ', ' . $meses[$m - 1] . ' ' . $j,
        'fr', 'it' => $dias[$n - 1] . ' ' . $j . ' ' . $meses[$m - 1],
        default => $dias[$n - 1] . ' ' . $j . ' de ' . $meses[$m - 1],
    };
}

/** Color fijo por contacto (0 a 7) para el círculo con su inicial. */
function color_contacto(int|string $id): int
{
    return abs(crc32((string) $id)) % 8;
}

function hora_corta(?string $ts): string
{
    if (!$ts) {
        return '';
    }
    $d = new DateTimeImmutable($ts);
    $hoy = new DateTimeImmutable('today');
    if ($d >= $hoy) {
        return $d->format('H:i');
    }
    if ($d >= $hoy->modify('-1 day')) {
        return 'ayer ' . $d->format('H:i');
    }
    return $d->format('j/n H:i');
}

function tipo_contacto(string $tipo): string
{
    return ['personal' => 'Personal', 'cliente' => 'Cliente', 'desconocido' => 'Desconocido'][$tipo] ?? $tipo;
}

function ip_cliente(): string
{
    return (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
}

// ---------------------------------------------------------------------
// Avisos de Tukán (4 dic 2026): copia sin cambios de tukan-central/compartido/tukan_avisos.php (guía: compartido/LEEME_AVISOS.md).
// Los ADMINISTRADORES de cada cuenta ven los mensajes que Tukán Software escribe en el Panel Tukán Central: una ventana al entrar (máximo una por
// día) y la campanita 🔔. No los ven: los agentes, el personal de Tukán (super), las cuentas demo ni la de muestra de Google, ni la app de iPhone
// (regla 3.1.1 de Apple). Solo la parte WEB del administrador: la API, el MCP y los webhooks definen TUWA_SIN_SESION y no pasan por aquí.
// Va ANTES del idioma (el JSON de la consulta no se traduce) y antes de la revisión CSRF de index.php. Si el Panel no contesta, todo sigue igual.
// ---------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && !defined('TUWA_SIN_SESION')) {
    require_once RAIZ . '/src/tukan_avisos.php';
    tukan_avisos_config([
        'dir'     => rtrim((string) (getenv('TUWA_DATOS') ?: RAIZ . '/datos'), '/') . '/avisos',   // fuera de public/, con permiso de escribir (deploy/instalar.sh la crea)
        'env'     => $envFile,
        'admin'   => function (): ?array {
            if (empty($_SESSION['usuario_id']) && !is_string($_COOKIE[\TuWhatsApp\Sesiones::COOKIE] ?? null)) {
                return null;   // visita sin sesión: ni siquiera se toca la base
            }
            $u = usuario();
            if (!$u || ($u['rol'] ?? '') !== 'admin' || !empty($u['super']) || en_app_ios()) {
                return null;
            }
            $e = empresa_actual();
            if (!$e || ($e['estado'] ?? '') === 'demo' || cuenta_muestra($e)) {
                return null;
            }
            return ['id' => (string) $u['id'], 'nombre' => (string) $u['nombre']];
        },
        'cliente' => function (): ?array {
            $e = empresa_actual();
            return $e ? ['ref' => (string) $e['id'], 'plan' => \TuWhatsApp\Modulos::planDe($e)] : null;
        },
        'activo'  => fn () => modulo('avisos_tukan'),   // módulo por cliente (Tukán lo apaga desde el Panel o «Clientes»)
    ]);
    tukan_avisos_iniciar();   // atiende ?tukan_avisos=lista|evento (JSON) y termina esa petición
}

// ---------------------------------------------------------------------
// Bienvenida de Tukán (11 dic 2026): copia sin cambios de tukan-central/compartido/tukan_bienvenida.php (guía: compartido/LEEME_BIENVENIDA.md).
// Cuando alguien crea una cuenta nueva (demo o prueba), su ADMINISTRADOR ve una ventana «Estamos para ayudarte en tus primeros pasos» con un botón al
// WhatsApp de soporte de Tukán, y un botoncito «💬 ¿Ayuda?» mientras la cuenta tenga 30 días o menos (empresas.creado). A diferencia de los avisos, SÍ sale en
// las cuentas en estado «demo» (son justo las nuevas) y en la app de iPhone (es un contacto de soporte, no una compra). No sale a los agentes, al personal de
// Tukán (super) ni a la cuenta de muestra de Google. Solo la parte web (la dibuja app/vistas/_diseno.php). El idioma es tukan_idioma_actual().
// ---------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && !defined('TUWA_SIN_SESION')) {
    require_once RAIZ . '/src/tukan_bienvenida.php';
    tukan_bienvenida_config([
        'programa' => nombre_programa(),   // «WhatsApp Tukán» en la web, «Tukán Mensajes» dentro de las apps
        'usuario'  => function (): ?array {
            if (empty($_SESSION['usuario_id']) && !is_string($_COOKIE[\TuWhatsApp\Sesiones::COOKIE] ?? null)) {
                return null;   // visita sin sesión: ni siquiera se toca la base
            }
            $u = usuario();
            if (!$u || ($u['rol'] ?? '') !== 'admin' || !empty($u['super'])) {
                return null;
            }
            $e = empresa_actual();
            if (!$e || cuenta_muestra($e)) {
                return null;
            }
            return ['id' => (string) $u['id'], 'nombre' => (string) $u['nombre']];
        },
        'cliente'  => function (): ?array {
            $e = empresa_actual();
            return $e ? ['ref' => (string) $e['id'], 'nombre' => (string) $e['nombre'], 'creado' => (string) ($e['creado'] ?? '')] : null;
        },
        'activo'   => fn () => modulo('bienvenida_tukan'),   // módulo por cliente (Tukán lo apaga desde el Panel o «Clientes»)
    ]);
}

// ---------------------------------------------------------------------
// Idiomas (pieza compartida Tukán Idiomas): español, inglés, francés, portugués e italiano.
// Botón 🌐 arriba; la página se arma en español y se traduce al final con idiomas/xx.php.
// ---------------------------------------------------------------------
require_once RAIZ . '/src/tukan_idiomas.php';
tukan_idioma_config([
    'dir'       => RAIZ . '/idiomas',
    'usuario'   => fn () => usuario()['idioma'] ?? null,
    'guardar'   => function (string $l): void {
        if (($u = usuario()) && ($u['idioma'] ?? '') !== $l) {
            db()->prepare('UPDATE usuarios SET idioma = ? WHERE id = ?')->execute([$l, $u['id']]);
        }
    },
    'defecto'   => fn () => getenv('TUWA_IDIOMA_PRUEBA') ?: null,      // solo en pruebas (forzar un idioma)
    'faltantes' => getenv('TUWA_IDIOMA_FALTANTES') ?: null,   // solo en pruebas (anota lo que falta traducir)
]);
if (PHP_SAPI !== 'cli' && !defined('TUWA_SIN_IDIOMA')) {
    tukan_idioma_iniciar();
}

/**
 * Idioma de las respuestas de la API y del MCP (errores en JSON): sale de la cabecera Accept-Language
 * (es, en, fr, pt, it; la primera que se reconozca). Sin cabecera, español.
 */
function idioma_api(): string
{
    foreach (explode(',', strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))) as $parte) {
        $c = substr(trim($parte), 0, 2);
        if (in_array($c, ['es', 'en', 'fr', 'pt', 'it'], true)) {
            return $c;
        }
    }
    return 'es';
}

/** Igual que ayuda(), pero en dos partes para textos que llevan PHP adentro. */
function ayuda_inicio(): string
{
    return '<details class="ayuda"><summary title="Ayuda" aria-label="Ayuda">?</summary><div class="ayuda-texto">';
}

function ayuda_fin(): string
{
    return '</div></details>';
}


// ---------------------------------------------------------------------
// Identidad gráfica común de Tukán (10 nov 2026): kit public/assets/tukan-ui.css + tukan-ui.js (idénticos en todos los programas)
// ---------------------------------------------------------------------

/** Color de WhatsApp Tukán para el kit común (la única línea que cambia por programa): su naranja tucán, con texto oscuro (contraste AA). */
const TK_COLOR_LINEA = '<style>:root{ --tk-color:#F28C28; --tk-color-claro:#F7A95B; --tk-color-texto:#14213D; }</style>';

/**
 * Todo lo que no está en «Principal», por grupos: [ruta, nombre, para qué sirve, solo administrador]. Lo usan la pantalla «Más» y
 * el menú de la izquierda. Todo el programa viene incluido; solo la IA se cobra aparte.
 */
function menu_mas_grupos(): array
{
    return [
        'Vender' => [
            ['pedidos', 'Pedidos', 'Carritos y pedidos de tus clientes: pendientes de pago, pagados, enviados.', false],
            ['catalogo', 'Catálogo', 'Tus productos o servicios con precio y stock, para mandarlos por el chat.', true],
            ['cobros', 'Cobros y cotizaciones', 'Tarjeta con Plux o Payphone, transferencia, IVA y cotización en PDF.', true],
            ['tufactura', '🧾 Factura electrónica', 'Factura del SRI de cada pedido pagado, con TuFactura.', false],
            ['campanias', 'Campañas', 'Mandar una plantilla a muchos clientes a la vez.', true],
            ['seguimientos', 'Seguimientos', 'Mensajes programados: escribir solo a quien no respondió.', false],
            ['enlaces', 'Enlaces y QR', 'Enlace corto, código QR y botón de WhatsApp para tu página web.', true],
            ['acortador', 'Achicar enlaces', 'Convierte enlaces largos en cortos con ec.qfproducciones.com, ir.tukansoftware.com o ir.qfcorp.pro.', false],   // (11 dic 2026) solo si el extra está encendido
            ['tienda', 'Tienda en línea', 'Shopify o WooCommerce: avisos de pedido y carritos abandonados.', true],
            ['redes', 'Redes', 'La IA arma tus publicaciones de la semana para Facebook e Instagram, con imagen. Apruébalas y se publican solas, o descárgalas.', true],   // (6 dic 2026, redes)
        ],
        'Automático' => [
            ['reglas', 'Respuestas automáticas', 'Menú con botones, horario y palabras clave.', true],
            ['formularios', 'Formularios', 'Formularios dentro del chat de WhatsApp: contacto, citas y encuestas. Guarda las respuestas en el contacto.', true],
            ['flujos', 'Chatbots', 'Conversaciones por pasos con botones y preguntas, sin programar.', true],
            ['ia', 'Agente con IA', 'Contesta solo las 24 horas con lo que sabe tu negocio y tu catálogo.', true],
            ['transcripcion', 'Transcripción de audios', 'Pasa a texto las notas de voz de tus clientes y muéstralas bajo el audio. Con tope de minutos al mes.', true],
            ['asistente', 'Pregúntale a la IA', 'Pide en palabras: quién está listo para comprar, arma una campaña, cómo te fue. Resumen cada mañana.', false],
            ['voz', 'Dímelo por voz', 'Da órdenes por nota de voz o texto (desde tu celular o aquí) y aprueba el borrador: cotizaciones, mensajes, cobros y seguimientos.', true],   // (6 dic 2026, voz)
            ['resenas', 'Reseñas de Google', 'Pide la reseña de Google por WhatsApp (sola o con un botón en el chat), cuenta quién tocó el enlace y sugiere cómo contestar cada reseña.', true],   // (6 dic 2026, resenas)
        ],
        'Equipo' => [
            ['equipo', 'Equipo y reparto', 'Quién atiende qué, reparto automático y vista del supervisor.', true],
            ['reportes', 'Reportes', 'Mensajes, tiempos de respuesta, ventas y de qué anuncio llegó cada cliente.', true],
            ['llamadas', 'Llamadas', 'Contesta y haz llamadas de WhatsApp desde el panel.', false],
            ['app', 'App en el celular', 'Instálalo como app y recibe avisos aunque el navegador esté cerrado.', false],
        ],
        'Ajustes' => [
            ['campos', 'Campos personalizados', 'Datos propios de cada cliente: ciudad, cédula, cumpleaños, talla…', true],
            ['plantillas', 'Plantillas', 'Mensajes aprobados por Meta para escribir pasadas 24 horas.', false],
            ['respuestas', 'Respuestas rápidas', 'Textos guardados para pegar en el chat con un toque.', true],
            ['integraciones', 'Integraciones', 'Excel y avisos a otros programas (Make, Zapier, n8n).', true],
            ['diagnostico', 'Diagnóstico', 'Mensajes que no llegaron, por qué, y si tu número está sano. Reintenta con un toque.', true],
            ['claves_api', 'Claves de API', 'Para que Claude u otros programas lean y escriban tu WhatsApp (API y MCP).', true],
            ['conexiones', 'Conexiones salientes', 'Avisa a Make, Zapier, n8n o a tu sistema cuando pasa algo (mensajes, pedidos, llamadas).', true],
            ['gasto', 'Gasto en Meta', 'Cuánto llevas gastado este mes y el tope.', false],
            ['lineas', 'Números conectados', 'Tus números de WhatsApp y cómo conectarlos.', true],
            ['cuenta', 'Mi cuenta', 'Contraseña, equipo y token de la API.', false],
        ],
    ];
}

/** Emoji de cada opción del menú (el menú de todos los programas Tukán lleva un emoji por opción). */
function icono_menu(string $ruta): string
{
    return [
        'inicio' => '📊', 'bandeja' => '💬', 'pendientes' => '📲', 'pedidos' => '🛒', 'contactos' => '👥', 'embudo' => '🎯', 'mas' => '☰',
        'catalogo' => '📦', 'cobros' => '💳', 'tufactura' => '🧾', 'campanias' => '📣', 'seguimientos' => '⏰', 'enlaces' => '🔗', 'tienda' => '🛍️',
        'reglas' => '🤖', 'transcripcion' => '🎙️', 'flujos' => '🧩', 'formularios' => '📋', 'ia' => '✨', 'asistente' => '💡', 'equipo' => '🧑‍🤝‍🧑', 'reportes' => '📈', 'llamadas' => '📞', 'app' => '📱',
        'campos' => '🗂️', 'plantillas' => '📄', 'respuestas' => '⚡', 'integraciones' => '🔌', 'diagnostico' => '🩺', 'claves_api' => '🔑', 'conexiones' => '📡', 'gasto' => '💲', 'lineas' => '☎️', 'cuenta' => '⭐',
        'clientes' => '🏢',
        'voz' => '🎤', 'resenas' => '⭐', 'redes' => '📣',   // (6 dic 2026) voz, resenas, redes
    ][$ruta] ?? '•';
}

/** Saludo según la hora de Ecuador: [emoji, texto]. */
function saludo_hora(?DateTimeImmutable $ahora = null): array
{
    $h = (int) ($ahora ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('America/Guayaquil'))->format('G');
    return $h < 12 ? ['☀️', 'Buenos días'] : ($h < 19 ? ['🌤️', 'Buenas tardes'] : ['🌙', 'Buenas noches']);
}
