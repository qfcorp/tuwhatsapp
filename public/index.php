<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\Contactos;
use TuWhatsApp\Empresas;
use TuWhatsApp\Gasto;
use TuWhatsApp\Lineas;
use TuWhatsApp\Mensajeria;
use TuWhatsApp\Meta;
use TuWhatsApp\Pendientes;
use TuWhatsApp\Registro;

$rutas = ['login', 'salir', 'inicio', 'bandeja', 'chat', 'nuevo_chat', 'pendientes', 'contactos', 'reglas', 'gasto', 'lineas', 'linea', 'plantilla', 'cambiar_linea', 'nuevos', 'conectar_qr', 'plantillas',
          'cuenta', 'bloqueada', 'clientes', 'cliente', 'ver_cuenta', 'volver_tukan', 'campanias', 'respuestas', 'aceptar', 'mas', 'archivo',
          'embudo', 'seguimientos', 'reportes', 'ia', 'enlaces', 'integraciones', 'claves_api', 'conexiones',
          'catalogo', 'foto_producto', 'cobros', 'pedidos', 'pedido', 'cotizacion', 'flujos', 'flujo', 'equipo', 'campos', 'tienda', 'app', 'push',
          'llamada', 'llamar', 'llamadas', 'asistente', 'tufactura', 'huella', 'firebase', 'diagnostico', 'transcripcion'];
array_push($rutas, 'formularios', 'formulario');   // Formularios de WhatsApp (src/FormulariosWa.php)
$rutas[] = 'voz';   // (6 dic 2026, voz) «Dímelo por voz» (src/Voz.php)
array_push($rutas, 'resenas');   // (6 dic 2026, resenas) Reseñas de Google (src/Resenas.php)
array_push($rutas, 'redes');   // (6 dic 2026, redes) Contenido para redes (src/Redes.php)
array_push($rutas, 'acortador', 'acortador_texto');   // (11 dic 2026) Achicar enlaces (src/Acortador.php)
$ruta = (string) ($_GET['r'] ?? 'inicio');
if (!in_array($ruta, $rutas, true)) {
    http_response_code(404);
    $ruta = 'bandeja';
}
if ($ruta === 'huella') {   // (14 nov 2026) Entrar con huella y activarla (responde JSON). Ver src/Huella.php
    huella_json();
}
if ($ruta !== 'login' && !usuario()) {
    redirigir('login');
}
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

// Permisos: lo de Tukán solo para su personal; la configuración solo para administradores de la cuenta
$soloSuper = ['clientes', 'cliente', 'ver_cuenta', 'firebase'];
$soloAdmin = ['reglas', 'lineas', 'linea', 'conectar_qr', 'campanias', 'respuestas', 'reportes', 'ia', 'enlaces', 'integraciones',
              'catalogo', 'cobros', 'flujos', 'flujo', 'equipo', 'campos', 'tienda', 'diagnostico', 'claves_api', 'conexiones', 'transcripcion'];
array_push($soloAdmin, 'formularios', 'formulario');
$soloAdmin[] = 'voz';   // (6 dic 2026, voz)
array_push($soloAdmin, 'resenas');   // (6 dic 2026, resenas)
array_push($soloAdmin, 'redes');   // (6 dic 2026, redes)
if (usuario()) {
    if (in_array($ruta, $soloSuper, true) && !es_super()) {
        http_response_code(403);
        $ruta = 'bandeja';
    }
    if ((in_array($ruta, $soloAdmin, true) || ($post && in_array($ruta, ['gasto', 'plantillas'], true))) && !es_admin()) {
        aviso('Solo el administrador de la cuenta puede cambiar eso.', 'error');
        redirigir('bandeja');
    }
    // Cuenta suspendida o vencida: no entra (el personal de Tukán sí, para dar soporte)
    $empresaHoy = empresa_actual();
    if (!es_super() && !Empresas::alDia($empresaHoy) && !in_array($ruta, ['salir', 'bloqueada'], true)) {
        // Si vuelve de pagar con tarjeta (?plux=...), el aviso se muestra en la pantalla de cuenta vencida
        redirigir('bloqueada', $ruta === 'cuenta' && is_string($_GET['plux'] ?? null) ? ['plux' => substr($_GET['plux'], 0, 20)] : []);
    }
    // Módulo apagado para esta cuenta: se ofrece pedirlo a Tukán
    if ($nombreMod = \TuWhatsApp\Modulos::rutaBloqueada($empresaHoy, $ruta)) {
        aviso('"' . $nombreMod . '" ' . (en_app_tienda() ? 'no está activo en tu cuenta.' : 'no está incluido en tu plan. Escribe a Tukán para activarlo.'), 'info');
        redirigir('mas');
    }
    // (14 nov 2026) Avisos nativos: si este navegador es la app de Android con su celular registrado, se vincula a quien entró
    try {
        $GLOBALS['estado_fcm'] = \TuWhatsApp\Fcm::alEntrar(db(), (int) usuario()['id']);
    } catch (\Throwable $ex) {
        error_log('tuwhatsapp fcm vincular: ' . $ex->getMessage());
        $GLOBALS['estado_fcm'] = 'sin_cookie';
    }
    // El administrador del cliente acepta los términos una vez por versión (la cuenta de Tukán no)
    if (!es_super() && !\TuWhatsApp\Terminos::aceptados($empresaHoy) && !in_array($ruta, ['salir', 'bloqueada', 'aceptar'], true)) {
        redirigir('aceptar');
    }
    // Cuenta de muestra del revisor de Google (deploy/demo_google.php): se puede mirar todo, pero no conectar números, cambiar la
    // contraseña o el equipo, ni poner claves de cobro o avisos a otros sistemas. Los envíos a Meta los frena src/Meta.php.
    if ($post && !es_super() && cuenta_muestra($empresaHoy)
        && in_array($ruta, ['conectar_qr', 'linea', 'lineas', 'cuenta', 'integraciones', 'claves_api', 'conexiones', 'tienda', 'cobros', 'tufactura'], true)) {
        if ($ruta === 'conectar_qr') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Cuenta de demostración: aquí no se conectan números.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        aviso('Cuenta de demostración: esto se puede ver, pero no se cambia.', 'info');
        redirigir($ruta);
    }
}
if ($ruta === 'conectar_qr') {   // lo llama el botón "Conectar con WhatsApp Business" (responde JSON)
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!$post || !csrf_ok()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => tukan_tr('La página estaba abierta hace mucho. Recárgala e intenta de nuevo.')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $r = Registro::completar(db(), $_POST, null, (int) empresa_actual()['id']);
    } catch (\Throwable $e) {
        error_log('tuwhatsapp conectar_qr: ' . $e);
        $r = ['ok' => false, 'error' => 'Error del servidor al guardar el número. Intenta de nuevo.'];
    }
    if ($r['ok']) {
        $_SESSION['linea_id'] = $r['linea_id'];
        aviso('Número conectado con código QR: ' . $r['numero'] . ($r['coexistencia'] ? ' (sigue funcionando en la app del celular).' : '.'));
        if ($r['pin'] !== '') {
            aviso('PIN de verificación en dos pasos de este número: ' . $r['pin'] . '. Guárdalo; Meta lo pide si cambias de servidor.', 'info');
        }
        foreach ($r['avisos'] as $a) {
            aviso($a, 'error');
        }
        $r['ir'] = url('linea', ['id' => $r['linea_id']]);
    }
    unset($r['pin']);
    if (isset($r['error'])) {
        $r['error'] = tukan_tr((string) $r['error']);   // en el idioma del botón 🌐
    }
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($ruta === 'acortador_texto') {   // (11 dic 2026) botón «🔗 Achicar enlaces» de las cajas de mensajes (public/assets/acortador.js): responde JSON
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $empAc = empresa_actual();
    if (!$post || !csrf_ok()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => tukan_tr('La página estaba abierta hace mucho. Recárgala e intenta de nuevo.')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!$empAc || !\TuWhatsApp\Acortador::activo($empAc)) {
        echo json_encode(['ok' => false, 'error' => tukan_tr('Achicar enlaces no está activo en esta cuenta.')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $txtAc = (string) ($_POST['texto'] ?? '');
    if (strlen($txtAc) > 20000) {
        echo json_encode(['ok' => false, 'error' => tukan_tr('El texto es muy largo.')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    session_write_close();
    @set_time_limit(60);
    try {
        [$nuevoAc, $nAc] = \TuWhatsApp\Acortador::texto(db(), (int) $empAc['id'], $txtAc, (string) ($_POST['dominio'] ?? ''), 'boton');
        echo json_encode(['ok' => true, 'texto' => $nuevoAc, 'cuantos' => $nAc], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        error_log('tuwhatsapp acortador_texto: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => tukan_tr('No se pudo achicar. Intenta de nuevo.')], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if ($post && !csrf_ok()) {
    aviso('La página estaba abierta hace mucho. Intenta de nuevo.', 'error');
    header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/'));
    exit;
}

/**
 * (14 nov 2026) Entrar con huella (WebAuthn). POST con csrf y accion:
 *  - opciones_entrar / entrar: en la pantalla de entrar (sin sesión).
 *  - opciones_registro / registrar: con la sesión abierta (activar la huella en este celular).
 * «datos» trae la respuesta del celular (JSON con los campos en base64url).
 */
function huella_json(): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $responder = function (int $codigo, array $r): never {
        http_response_code($codigo);
        if (isset($r['error'])) {
            $r['error'] = tukan_tr((string) $r['error']);
        }
        echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) {
        $responder(400, ['ok' => false, 'error' => 'La página estaba abierta hace mucho. Recárgala e intenta de nuevo.']);
    }
    $accion = (string) ($_POST['accion'] ?? '');
    $datos = json_decode((string) ($_POST['datos'] ?? ''), true);
    $datos = is_array($datos) ? $datos : [];
    try {
        switch ($accion) {
            case 'opciones_entrar':
                $responder(200, ['ok' => true, 'opciones' => \TuWhatsApp\Huella::opcionesEntrar(huella_rp_id(), \TuWhatsApp\Huella::nuevoDesafio('entrar'))]);
            case 'entrar':
                $ip = ip_cliente();
                $st = db()->prepare("SELECT count(*) FROM intentos_login WHERE ip = ? AND creado > now() - interval '15 minutes'");
                $st->execute([$ip]);
                if ((int) $st->fetchColumn() >= 10) {
                    $responder(429, ['ok' => false, 'error' => 'Demasiados intentos. Espera 15 minutos.']);
                }
                try {
                    $id = \TuWhatsApp\Huella::entrar(db(), $datos, \TuWhatsApp\Huella::tomarDesafio('entrar'), huella_rp_id(), huella_origen());
                } catch (RuntimeException $e) {
                    db()->prepare('INSERT INTO intentos_login (ip) VALUES (?)')->execute([$ip]);
                    throw $e;
                }
                $st = db()->prepare('SELECT super FROM usuarios WHERE id = ?');
                $st->execute([$id]);
                if ($st->fetchColumn() && \TuWhatsApp\TukanCentral::soloCentral()) {
                    $responder(403, ['ok' => false, 'error' => 'El personal de Tukán entra solo desde el Panel Tukán Central.']);
                }
                session_regenerate_id(true);
                if (($_POST['recordar'] ?? '1') !== '0') {
                    recordar_este_celular($id);
                }
                sellar_sesion($id, este_celular());
                $responder(200, ['ok' => true, 'ir' => url('inicio')]);
            case 'opciones_registro':
            case 'registrar':
                $u = usuario();
                if (!$u) {
                    $responder(401, ['ok' => false, 'error' => 'Entra primero con tu contraseña.']);
                }
                if (!es_super() && cuenta_muestra(empresa_actual())) {
                    $responder(403, ['ok' => false, 'error' => 'Cuenta de demostración: esto se puede ver, pero no se cambia.']);
                }
                // (14 nov 2026, revisión) Activar una huella pide la contraseña: escrita aquí o al entrar hace menos de 5 minutos.
                // Así quien tenga el celular desbloqueado un momento (o la cookie) no puede dejar su propia huella guardada.
                if (!clave_reciente()) {
                    $claveEscrita = (string) ($_POST['clave'] ?? '');
                    if ($accion !== 'opciones_registro' || $claveEscrita === '') {
                        $responder(403, ['ok' => false, 'pedir_clave' => true, 'error' => tukan_tr('Escribe tu contraseña para activar la huella.')]);
                    }
                    $ip = ip_cliente();
                    $st = db()->prepare("SELECT count(*) FROM intentos_login WHERE ip = ? AND creado > now() - interval '15 minutes'");
                    $st->execute([$ip]);
                    if ((int) $st->fetchColumn() >= 10) {
                        $responder(429, ['ok' => false, 'error' => 'Demasiados intentos. Espera 15 minutos.']);
                    }
                    $st = db()->prepare('SELECT clave FROM usuarios WHERE id = ?');
                    $st->execute([(int) $u['id']]);
                    if (!password_verify($claveEscrita, (string) $st->fetchColumn())) {
                        db()->prepare('INSERT INTO intentos_login (ip) VALUES (?)')->execute([$ip]);
                        $responder(403, ['ok' => false, 'pedir_clave' => true, 'error' => tukan_tr('La contraseña no es correcta.')]);
                    }
                    $_SESSION['clave_ok'] = time();
                }
                if ($accion === 'opciones_registro') {
                    $responder(200, ['ok' => true, 'opciones' => \TuWhatsApp\Huella::opcionesRegistro(db(), $u, huella_rp_id(), \TuWhatsApp\Huella::nuevoDesafio('registro:' . $u['id']))]);
                }
                $nombre = \TuWhatsApp\Sesiones::dispositivo((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
                \TuWhatsApp\Huella::registrar(db(), (int) $u['id'], $datos, \TuWhatsApp\Huella::tomarDesafio('registro:' . $u['id']), huella_rp_id(), huella_origen(),
                    en_app_android() ? 'App Tukán Mensajes · Android' : $nombre);
                unset($_SESSION['ofrecer_huella']);
                avisar_huella_nueva($u, en_app_android() ? 'App Tukán Mensajes · Android' : $nombre);
                $responder(200, ['ok' => true, 'mensaje' => tukan_tr('Listo: la próxima vez entras con tu huella.')]);
        }
        $responder(400, ['ok' => false, 'error' => 'Acción no válida.']);
    } catch (RuntimeException $e) {
        $responder(400, ['ok' => false, 'error' => $e->getMessage()]);
    } catch (\Throwable $e) {
        error_log('tuwhatsapp huella: ' . $e);
        $responder(500, ['ok' => false, 'error' => 'Error del servidor. Intenta de nuevo.']);
    }
}

/**
 * (10 nov 2026) Lo que se muestra para pagar el plan con tarjeta (src/PagosCentral.php): solo al administrador del cliente,
 * fuera de la app de Android (regla de Google) y si el Panel Tukán Central lo tiene activo. null = la pantalla queda como antes.
 */
function pago_tarjeta(?array $e): ?array
{
    if (!$e || es_super() || !es_admin() || en_app_tienda()) {   // ni en Google Play ni en iPhone
        return null;
    }
    $p = \TuWhatsApp\PagosCentral::pantalla($e);
    if ($p !== null && ($v = \TuWhatsApp\PagosCentral::avisoVuelta(is_string($_GET['plux'] ?? null) ? $_GET['plux'] : ''))) {
        aviso($v[1], $v[0]);
    }
    return $p;
}

/** Atiende «Pagar con tarjeta» y «Quitar este cobro». Devuelve false si la acción no es de pagos. */
function accion_pago_tarjeta(array $e, string $accion, string $ruta): bool
{
    if (!in_array($accion, ['pagar_tarjeta', 'cancelar_tarjeta'], true)) {
        return false;
    }
    if (!es_admin() || es_super()) {
        throw new RuntimeException('Solo el administrador de la cuenta puede pagar el plan.');
    }
    if (en_app_ios()) {   // app de iPhone (regla de Apple): sin cobro ni decir dónde se paga
        throw new RuntimeException(NO_EN_APP_IOS);
    }
    if (en_app_android()) {   // app de Google Play: sin cobro dentro de la app
        throw new RuntimeException('Esto no está disponible dentro de la app.');
    }
    if (\TuWhatsApp\PagosCentral::pantalla($e) === null) {
        throw new RuntimeException('El pago con tarjeta no está disponible por ahora. Escribe a Tukán para renovar.');
    }
    if ($accion === 'pagar_tarjeta') {
        $c = \TuWhatsApp\PagosCentral::crear($e, usuario(), (string) ($_POST['plan'] ?? ''));
        header('Location: ' . $c['url_pago']);   // la página segura donde se pone la tarjeta
        exit;
    }
    $x = \TuWhatsApp\PagosCentral::cancelar($e, (int) ($_POST['id'] ?? 0), usuario());
    aviso(!empty($x['programada']) ? 'Cancelación pendiente: se cancela sola en unos minutos.' : 'Listo: ese cobro con tarjeta quedó cancelado.');
    redirigir($ruta);
}

/** (6 dic 2026) «Recargar IA» (src/RecargaIa.php): manda a la página de pago con tarjeta. Solo administradores y fuera de las apps de tienda. */
function accion_recargar_ia(array $e, string $volver): never
{
    if (!es_admin() || es_super()) {
        throw new RuntimeException('Solo el administrador de la cuenta puede recargar la IA.');
    }
    if (en_app_tienda()) {   // apps de Android y de iPhone (reglas de Google y Apple): sin cobro dentro de la app
        throw new RuntimeException(NO_EN_APP_IOS);
    }
    $r = \TuWhatsApp\RecargaIa::recargarConTarjeta($e, usuario(), \TuWhatsApp\TukanCentralV2::urlBase() . $volver);
    header('Location: ' . $r['url']);   // la página segura donde se pone la tarjeta
    exit;
}

/** (6 dic 2026) Al abrir Mi cuenta o el Agente con IA: revisa los pagos de recarga de IA que faltan y avisa. Nunca rompe la página. */
function revisar_recargas_ia(array $e): void
{
    if (!\TuWhatsApp\RecargaIa::disponible($e)) {
        return;
    }
    try {
        $r = \TuWhatsApp\RecargaIa::confirmarPagos($e);
        if ($r['activadas'] > 0) {
            aviso('¡Recarga activada! La IA sigue funcionando este mes.');
        } elseif (!empty($_GET['ia_recarga']) && $r['esperando'] > 0) {
            aviso('Estamos confirmando tu pago…', 'info');
        } elseif (!empty($_GET['ia_recarga']) && $r['fallidas'] > 0) {
            aviso('El pago de la recarga no se completó. Puedes intentar otra vez.', 'error');
        }
    } catch (\Throwable $ex) {
        error_log('tuwhatsapp recarga_ia confirmar: ' . $ex->getMessage());
    }
}

/** Muestra una vista dentro del diseño. */
function vista(string $nombre, string $titulo, array $datos = []): never
{
    extract($datos);
    $u = usuario();
    $linea = $datos['linea'] ?? (usuario() ? linea_actual() : null);
    ob_start();
    require RAIZ . '/app/vistas/' . $nombre . '.php';
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_diseno.php';
    exit;
}

// Páginas que necesitan un número conectado
$linea = usuario() ? linea_actual() : null;
if ($linea === null && in_array($ruta, ['inicio', 'bandeja', 'chat', 'nuevo_chat', 'pendientes', 'contactos', 'reglas', 'gasto', 'plantilla', 'nuevos', 'plantillas', 'campanias', 'respuestas',
                                    'embudo', 'seguimientos', 'reportes', 'ia', 'enlaces', 'integraciones',
                                    'catalogo', 'foto_producto', 'cobros', 'pedidos', 'pedido', 'cotizacion', 'flujos', 'flujo', 'equipo', 'campos', 'tienda',
                                    'llamada', 'llamar', 'llamadas', 'asistente', 'tufactura', 'diagnostico', 'transcripcion'], true)) {
    if (!es_admin()) {
        aviso('El administrador de tu cuenta todavía no conecta el número de WhatsApp.', 'info');
        redirigir('cuenta');
    }
    aviso('Primero conecta tu número de WhatsApp de Meta.', 'info');
    redirigir('linea');
}
if ($linea === null && in_array($ruta, ['formularios', 'formulario', 'resenas', 'redes'], true)) {   // (6 dic 2026) + resenas, redes
    aviso(es_admin() ? 'Primero conecta tu número de WhatsApp de Meta.' : 'El administrador de tu cuenta todavía no conecta el número de WhatsApp.', 'info');
    redirigir(es_admin() ? 'linea' : 'cuenta');
}
if ($linea === null && $ruta === 'voz') {   // (6 dic 2026, voz)
    aviso('Primero conecta tu número de WhatsApp de Meta.', 'info');
    redirigir('linea');
}
$lid = $linea ? (int) $linea['id'] : 0;

/** Manda por WhatsApp el resumen del pedido con cómo pagar (crea el enlace de pago si hace falta). */
function enviar_resumen(array $linea, array $contacto, array $pedido): array
{
    $enlace = '';
    try {
        $enlace = \TuWhatsApp\Pedidos::enlacePago(db(), $linea, $pedido);
    } catch (\RuntimeException $ex) {
        aviso('No se pudo crear el enlace de pago: ' . $ex->getMessage(), 'error');
    }
    $pedido = \TuWhatsApp\Pedidos::buscar(db(), (int) $linea['id'], (int) $pedido['id']);
    $texto = \TuWhatsApp\Pedidos::resumen($linea, $pedido, \TuWhatsApp\Pedidos::items(db(), (int) $pedido['id']), $enlace,
                                         \TuWhatsApp\Traducir::idiomaPara($linea, $contacto));   // en el idioma del cliente
    $r = (new Mensajeria(db()))->texto($linea, $contacto, $texto, 'panel', (int) usuario()['id']);
    if ($r['ok']) {
        Contactos::callar(db(), $linea, (int) $contacto['id']);
    }
    return $r;
}

/** Arma la cotización en PDF y la manda por WhatsApp como documento; el embudo pasa a "Cotizado". */
function enviar_cotizacion(array $linea, array $contacto, array $pedido): array
{
    $idioma = \TuWhatsApp\Traducir::idiomaPara($linea, $contacto);   // (23 nov 2026) el PDF en el idioma del cliente
    $tx = \TuWhatsApp\Cotizacion::textos($idioma);
    $archivo = \TuWhatsApp\Cotizacion::archivo(db(), $linea, $pedido, $idioma);
    $r = (new Mensajeria(db()))->medio($linea, $contacto, $archivo, $tx['nombre'] . ' ' . $tx['numero'] . ' ' . $pedido['numero'] . ' · ' . $linea['nombre'], 'panel', (int) usuario()['id']);
    if ($r['ok']) {
        Contactos::callar(db(), $linea, (int) $contacto['id']);
        if (in_array($contacto['etapa'] ?? null, [null, 'nuevo', 'interesado'], true) && $contacto['tipo'] !== 'personal') {
            \TuWhatsApp\Embudo::mover(db(), (int) $linea['id'], (int) $contacto['id'], 'cotizado', number_format((float) $pedido['total'], 2, '.', ''));
        }
    }
    return $r;
}

/** Aviso del resultado de un envío por el sistema. */
function aviso_envio(array $r, string $que = 'Enviado'): void
{
    if ($r['ok']) {
        aviso($que . ($r['costo'] > 0 ? ' (' . dinero($r['costo'], true) . ')' : ' (gratis)') . '.');
    } else {
        aviso($r['error'], 'error');
    }
}

try {
    switch ($ruta) {

    case 'login':
        if (usuario()) {
            redirigir('inicio');
        }
        $error = null;
        $pedirCodigo = false;
        $hayUsuarios = (int) db()->query('SELECT count(*) FROM usuarios')->fetchColumn() > 0;
        if ($post) {
            $ip = ip_cliente();
            db()->prepare("DELETE FROM intentos_login WHERE creado < now() - interval '1 day'")->execute();
            $st = db()->prepare("SELECT count(*) FROM intentos_login WHERE ip = ? AND creado > now() - interval '15 minutes'");
            $st->execute([$ip]);
            if ((int) $st->fetchColumn() >= 10) {
                $error = 'Demasiados intentos. Espera 15 minutos.';
            } else {
                $correoEscrito = trim((string) ($_POST['correo'] ?? ''));
                $claveEscrita = (string) ($_POST['clave'] ?? '');
                $st = db()->prepare('SELECT id, clave, super FROM usuarios WHERE lower(correo) = lower(?) AND activo');
                $st->execute([$correoEscrito]);
                $f = $st->fetch();
                // El personal de Tukán (con TUKAN_SOLO_CENTRAL=1) no entra con la clave guardada aquí: entra con la del Panel Tukán (más abajo)
                $personalTukan = $f && $f['super'] && \TuWhatsApp\TukanCentral::soloCentral();
                if ($f && !$personalTukan && password_verify($claveEscrita, $f['clave'])) {
                    session_regenerate_id(true);
                    // (14 nov 2026) «Recordar este celular» (marcado por defecto): no vuelve a pedir la contraseña, como WhatsApp
                    if (!empty($_POST['recordar'])) {
                        recordar_este_celular((int) $f['id']);
                    }
                    sellar_sesion((int) $f['id'], !empty($_POST['recordar']) ? este_celular() : null, true);
                    $_SESSION['ofrecer_huella'] = true;   // en el Inicio: «¿Entrar con tu huella la próxima vez?» (si el celular puede)
                    redirigir('inicio');
                }
                $error = $personalTukan ? 'El personal de Tukán entra con la clave y el código de 2 pasos del Panel Tukán Central.' : 'Correo o contraseña incorrectos.';
                $cuentaFallo = true;
                // Súper usuario: mismo correo, clave y código de 2 pasos del Panel Tukán (lo revisa el panel; también sirve en la app de iPhone).
                // Solo se llama al panel cuando el ingreso normal falló.
                if (\TuWhatsApp\TukanCentral::config() !== null && filter_var($correoEscrito, FILTER_VALIDATE_EMAIL) && $claveEscrita !== '') {
                    $r = \TuWhatsApp\TukanCentral::verificarSuper(strtolower($correoEscrito), $claveEscrita, trim((string) ($_POST['codigo'] ?? '')), $ip);
                    if ($r['ok']) {
                        try {
                            $idSuper = (new \TuWhatsApp\TukanCentral(db()))->superUsuario(['email' => $r['email'], 'nombre' => $r['nombre']]);
                            session_regenerate_id(true);
                            $_SESSION = ['desde_central' => true];
                            sellar_sesion($idSuper, null, true);
                            aviso('Entraste con tu clave y código de 2 pasos del Panel Tukán.', 'info');
                            redirigir('clientes');
                        } catch (\TuWhatsApp\TukanCentralError $e) {
                            $error = $e->getMessage();
                        }
                    } elseif ($r['codigo'] === 'codigo') {
                        $pedirCodigo = true;
                        $cuentaFallo = false;   // clave bien, solo falta el código: no cuenta como intento fallido
                        $error = $r['error'];
                    } elseif (in_array($r['codigo'], ['bloqueado', 'sin_2fa'], true)) {
                        $error = $r['error'];
                    }
                }
                if ($cuentaFallo) {
                    db()->prepare('INSERT INTO intentos_login (ip) VALUES (?)')->execute([$ip]);
                }
            }
        }
        vista('login', 'Entrar', ['error' => $error, 'hayUsuarios' => $hayUsuarios, 'pedirCodigo' => $pedirCodigo]);

    case 'salir':
        \TuWhatsApp\Fcm::alSalir(db(), (int) usuario()['id']);   // (14 nov 2026) este celular deja de recibir sus avisos nativos
        if (is_string($_COOKIE[\TuWhatsApp\Sesiones::COOKIE] ?? null)) {   // este celular ya no se recuerda
            \TuWhatsApp\Sesiones::olvidar(db(), (string) $_COOKIE[\TuWhatsApp\Sesiones::COOKIE]);
        }
        borrar_cookie_recordar();
        $_SESSION = [];
        session_destroy();
        redirigir('login');

    case 'cambiar_linea':
        if ($post && Lineas::buscar(db(), (int) ($_POST['linea_id'] ?? 0), (int) empresa_actual()['id'])) {
            $_SESSION['linea_id'] = (int) $_POST['linea_id'];
        }
        redirigir('bandeja');

    case 'nuevos':   // para que la bandeja se actualice sola
        header('Content-Type: application/json');
        $st = db()->prepare('SELECT count(*), COALESCE(max(id), 0) FROM mensajes WHERE linea_id = ? AND NOT leido');
        $st->execute([$lid]);
        [$n, $ultimo] = $st->fetch(PDO::FETCH_NUM);
        $st = db()->prepare('SELECT COALESCE(max(id), 0) FROM mensajes WHERE linea_id = ?' . (isset($_GET['c']) ? ' AND contacto_id = ' . (int) $_GET['c'] : ''));
        $st->execute([$lid]);
        $ultimoChat = (int) $st->fetchColumn();
        // El último mensaje sin leer que llegó (para el aviso del navegador)
        $st = db()->prepare("SELECT m.id, m.contacto_id, m.texto, c.nombre, c.nombre_whatsapp, c.telefono FROM mensajes m JOIN contactos c ON c.id = m.contacto_id
                             WHERE m.linea_id = ? AND m.direccion = 'entra' AND NOT m.leido ORDER BY m.id DESC LIMIT 1");
        $st->execute([$lid]);
        $ult = $st->fetch();
        echo json_encode(['sin_leer' => (int) $n, 'ultimo' => $ultimoChat, 'aviso' => $ult ? [
            'id' => (int) $ult['id'], 'nombre' => Contactos::nombre($ult), 'texto' => mb_strimwidth((string) $ult['texto'], 0, 90, '…'),
            'url' => url('chat', ['c' => $ult['contacto_id']]),
        ] : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;

    case 'inicio':
        // (10 nov 2026) «Ocultar» los primeros pasos: se guarda por cuenta (empresas.pasos_ocultos)
        if ($post && ($_POST['accion'] ?? '') === 'ocultar_pasos') {
            if (es_admin()) {
                db()->prepare('UPDATE empresas SET pasos_ocultos = true WHERE id = ?')->execute([(int) empresa_actual()['id']]);
            }
            redirigir('inicio');
        }
        vista('inicio', 'Inicio', [
            'linea' => $linea, 'usuarioNombre' => (string) usuario()['nombre'],
            'cifras' => \TuWhatsApp\Inicio::cifras(db(), $linea),
            'pasos' => \TuWhatsApp\Inicio::pasos(db(), $linea, empresa_actual(), 'modulo'),
            'resumen' => modulo('ia') ? \TuWhatsApp\Copiloto::resumenDeHoy(db(), $lid) : null,
            'recientes' => Contactos::bandeja(db(), $lid, 'todos', '', 5, (int) usuario()['id']),
            'iaAgotada' => (function (): bool {   // (6 dic 2026) Recarga de IA: aviso arriba si se acabó la IA del mes (nunca rompe el inicio)
                try {
                    $em = empresa_actual();
                    return es_admin() && \TuWhatsApp\RecargaIa::disponible($em) && \TuWhatsApp\RecargaIa::uso($em)['agotado'];
                } catch (\Throwable $ex) {
                    error_log('tuwhatsapp recarga_ia inicio: ' . $ex->getMessage());
                    return false;
                }
            })(),
        ]);

    case 'bandeja':
        $filtro = (string) ($_GET['f'] ?? 'todos');
        $buscar = trim((string) ($_GET['b'] ?? ''));
        $idiomaF = (string) ($_GET['i'] ?? '');
        vista('bandeja', 'Bandeja', [
            'linea' => $linea,
            'filtro' => $filtro,
            'buscar' => $buscar,
            'idiomaF' => isset(\TuWhatsApp\IdiomaCliente::IDIOMAS[$idiomaF]) ? $idiomaF : '',
            'porIdioma' => Contactos::porIdioma(db(), $lid),
            'conversaciones' => Contactos::bandeja(db(), $lid, $filtro, $buscar, 100, (int) usuario()['id'], $idiomaF),
        ]);

    case 'nuevo_chat':
        if ($post) {
            $c = Contactos::guardar(db(), $lid, (string) ($_POST['telefono'] ?? ''), (string) ($_POST['nombre'] ?? ''), (string) ($_POST['tipo'] ?? 'cliente'));
            redirigir('chat', ['c' => $c['id']]);
        }
        redirigir('contactos');

    case 'chat':
        $c = Contactos::buscar(db(), $lid, (int) ($_GET['c'] ?? 0));
        if (!$c && !$post) {
            // Viene de un aviso o de un correo y el chat es de OTRO número de la misma cuenta: se cambia a ese número
            $st = db()->prepare('SELECT linea_id FROM contactos WHERE id = ?');
            $st->execute([(int) ($_GET['c'] ?? 0)]);
            $otraLinea = (int) $st->fetchColumn();
            if ($otraLinea > 0 && $otraLinea !== $lid && Lineas::buscar(db(), $otraLinea, (int) empresa_actual()['id'])) {
                $_SESSION['linea_id'] = $otraLinea;
                redirigir('chat', ['c' => (int) $_GET['c']]);
            }
        }
        if (!$c) {
            aviso('Esa conversación no existe.', 'error');
            redirigir('bandeja');
        }
        $cid = (int) $c['id'];
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'pedir_llamada') {
                aviso_envio(\TuWhatsApp\Llamadas::pedirPermiso(db(), $linea, $c, (int) usuario()['id']), 'Pedido de permiso para llamar enviado');
            } elseif ($accion === 'tipo') {
                Contactos::cambiarTipo(db(), $lid, $cid, (string) ($_POST['tipo'] ?? ''));
                aviso('Ahora es: ' . tipo_contacto((string) $_POST['tipo']) . '.');
            } elseif ($accion === 'asignar' && modulo('agentes')) {
                $quien = (string) ($_POST['usuario_id'] ?? '');
                $uid = $quien === 'yo' ? (int) usuario()['id'] : ($quien === '' ? null : (int) $quien);
                Contactos::asignar(db(), $lid, $cid, $uid, (int) empresa_actual()['id']);
                aviso($uid === null ? 'La conversación quedó sin asignar.' : ($uid === (int) usuario()['id'] ? 'Ahora atiendes tú esta conversación.' : 'Conversación asignada.'));
            } elseif ($accion === 'marketing') {
                \TuWhatsApp\Campanias::marcarMarketing(db(), $lid, $cid, (string) ($_POST['marketing'] ?? ''));
                aviso('Guardado.');
            } elseif ($accion === 'datos') {
                Contactos::guardar(db(), $lid, (string) $c['telefono'], (string) ($_POST['nombre'] ?? ''), (string) $c['tipo'], (string) ($_POST['notas'] ?? ''));
                Contactos::guardarEtiquetas(db(), $lid, $cid, (string) ($_POST['etiquetas'] ?? ''));
                if (isset($_POST['campo']) && is_array($_POST['campo'])) {
                    \TuWhatsApp\Campos::guardarValores(db(), $lid, $cid, $_POST['campo']);
                }
                aviso('Datos guardados.');
            } elseif ($accion === 'silencio') {
                $horas = (int) ($_POST['horas'] ?? 0);
                db()->prepare('UPDATE contactos SET silencio_hasta = ? WHERE id = ?')
                    ->execute([$horas > 0 ? (new DateTimeImmutable("+$horas hours"))->format('c') : null, $cid]);
                aviso($horas > 0 ? "No se le contestará solo durante $horas horas." : 'Se volvió a activar la respuesta automática para esta persona.');
            } elseif ($accion === 'idioma') {
                $idi = (string) ($_POST['idioma'] ?? '');
                \TuWhatsApp\IdiomaCliente::fijar(db(), $lid, $cid, $idi);
                aviso($idi === '' || !isset(\TuWhatsApp\IdiomaCliente::IDIOMAS[$idi]) ? 'El idioma se detectará solo con sus mensajes.'
                    : 'Idioma guardado: ' . \TuWhatsApp\IdiomaCliente::IDIOMAS[$idi] . '. Ya no se cambia solo.');
            } elseif ($accion === 'traducir_mensaje') {
                if (!modulo('ia')) {
                    throw new RuntimeException('Con el extra de IA traduces los mensajes con un toque');
                }
                $r = \TuWhatsApp\Traductor::traducirMensaje(db(), $linea, $cid, (int) ($_POST['mensaje_id'] ?? 0), \TuWhatsApp\Asistente::codigoPanel());
                if (!$r['ok']) {
                    aviso($r['error'], 'error');
                }
            } elseif ($accion === 'enviar_traducido') {
                $tr = $_SESSION['traduccion'][$cid] ?? null;
                unset($_SESSION['traduccion'][$cid]);
                if (!is_array($tr)) {
                    throw new RuntimeException('La traducción ya no está: escribe el mensaje otra vez.');
                }
                $como = (string) ($_POST['como'] ?? 'traduccion');
                if ($como === 'editar') {
                    $_SESSION['borrador'][$cid] = $tr['original'];
                    aviso('Cambia tu mensaje y vuelve a enviarlo.', 'info');
                } else {
                    $enviarTxt = $como === 'original' ? (string) $tr['original'] : trim((string) ($_POST['traducido'] ?? ''));
                    if ($enviarTxt === '') {
                        $enviarTxt = (string) $tr['traducido'];
                    }
                    $r = (new Mensajeria(db()))->texto($linea, $c, $enviarTxt, 'panel', (int) usuario()['id']);
                    if ($r['ok']) {
                        if ($como !== 'original' && !empty($r['id'])) {
                            \TuWhatsApp\Traductor::guardarOriginal(db(), $lid, (int) $r['id'], (string) $tr['original'], (string) $tr['mio']);
                        }
                        Contactos::tomarSiLibre(db(), $cid, (int) usuario()['id']);
                        Contactos::callar(db(), $linea, $cid);
                        aviso('Enviado' . ($r['costo'] > 0 ? ' (' . dinero($r['costo'], true) . ')' : ' (gratis)') . '.');
                    } else {
                        $_SESSION['traduccion'][$cid] = $tr;
                        aviso($r['error'], 'error');
                    }
                }
            } elseif ($accion === 'enviar') {
                $adjunto = $_FILES['archivo'] ?? null;
                if (is_array($adjunto) && ($adjunto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    try {
                        $archivo = \TuWhatsApp\Archivos::deSubida($adjunto, (int) $linea['empresa_id']);
                        $r = (new Mensajeria(db()))->medio($linea, $c, $archivo, (string) ($_POST['texto'] ?? ''), 'panel', (int) usuario()['id']);
                    } catch (\RuntimeException $ex) {
                        $r = ['ok' => false, 'error' => $ex->getMessage()];
                    }
                } else {
                    // Traductor (extra de IA): "Escribo en mi idioma, se envía en el del cliente" -> primero se muestra la traducción
                    $txt = (string) ($_POST['texto'] ?? '');
                    if (isset($_POST['traducir_hay'])) {
                        $_SESSION['traducir_chat'][$cid] = isset($_POST['traducir']);   // se recuerda para este chat
                    }
                    $idiCli = \TuWhatsApp\IdiomaCliente::de($c);
                    $idiYo = \TuWhatsApp\Asistente::codigoPanel();
                    // (21 dic 2026) Idioma elegido al enviar (kreyòl, francés…): se usa y queda guardado en el contacto.
                    $idiEnv = (string) ($_POST['idioma_envio'] ?? '');
                    if (isset($_POST['traducir']) && isset(\TuWhatsApp\IdiomaCliente::IDIOMAS[$idiEnv]) && $idiEnv !== $idiCli) {
                        \TuWhatsApp\IdiomaCliente::fijar(db(), $lid, $cid, $idiEnv);
                        $idiCli = $idiEnv;
                        $c['idioma'] = $idiEnv;
                    }
                    // Solo se salta la traducción si el texto está CLARAMENTE en el idioma del cliente (3+ palabras y mucha ventaja,
                    // p. ej. la sugerencia de la IA); si hay duda, se traduce y se muestra para confirmar.
                    if (isset($_POST['traducir']) && modulo('ia') && $idiCli !== $idiYo && trim($txt) !== ''
                        && \TuWhatsApp\IdiomaCliente::seguro($txt) !== $idiCli) {
                        $t = \TuWhatsApp\Traductor::traducir(db(), $linea, $txt, $idiCli, 'traducir_envio');
                        if (!$t['ok']) {
                            $_SESSION['borrador'][$cid] = $txt;
                            aviso($t['error'], 'error');
                        } else {
                            $_SESSION['traduccion'][$cid] = ['original' => $txt, 'traducido' => $t['texto'], 'idioma' => $idiCli, 'mio' => $idiYo];
                            aviso('Revisa la traducción antes de enviarla.', 'info');
                        }
                        redirigir('chat', ['c' => $cid]);
                    }
                    $r = (new Mensajeria(db()))->texto($linea, $c, $txt, 'panel', (int) usuario()['id']);
                }
                if ($r['ok']) {
                    Contactos::tomarSiLibre(db(), $cid, (int) usuario()['id']);
                    Contactos::callar(db(), $linea, $cid);
                    aviso('Enviado' . ($r['costo'] > 0 ? ' (' . dinero($r['costo'], true) . ')' : ' (gratis)') . '.');
                } else {
                    $_SESSION['borrador'][$cid] = (string) ($_POST['texto'] ?? '');
                    aviso($r['error'], 'error');
                }
            } elseif ($accion === 'enviar_formulario') {
                $ff = \TuWhatsApp\FormulariosWa::buscar(db(), $lid, (int) ($_POST['formulario_id'] ?? 0));
                if (!$ff) {
                    throw new RuntimeException('Elige un formulario.');
                }
                $r = \TuWhatsApp\FormulariosWa::enviar(db(), $linea, $c, $ff, (string) ($_POST['texto_formulario'] ?? ''), (string) ($_POST['boton_formulario'] ?? ''), 'panel', (int) usuario()['id']);
                if ($r['ok']) {
                    Contactos::tomarSiLibre(db(), $cid, (int) usuario()['id']);
                    Contactos::callar(db(), $linea, $cid);
                }
                aviso_envio($r, 'Formulario enviado');
            } elseif ($accion === 'pendiente') {
                Pendientes::agregar(db(), $lid, (string) $c['telefono'], Contactos::nombre($c), (string) ($_POST['texto'] ?? ''), 'chat');
                aviso('Agregado a Pendientes.');
            } elseif ($accion === 'etapa' && modulo('embudo')) {
                \TuWhatsApp\Embudo::mover(db(), $lid, $cid, (string) ($_POST['etapa'] ?? ''), (string) ($_POST['valor'] ?? '0'));
                aviso('Embudo actualizado.');
            } elseif ($accion === 'seguimiento' && modulo('seguimientos')) {
                $cuando = \TuWhatsApp\Seguimientos::cuando((string) ($_POST['cuando'] ?? '') === 'fecha' ? (string) ($_POST['fecha'] ?? '') : (string) ($_POST['cuando'] ?? ''), new DateTimeImmutable());
                \TuWhatsApp\Seguimientos::programar(db(), $lid, $cid, (int) usuario()['id'], (string) ($_POST['texto_seguimiento'] ?? ''), $cuando, isset($_POST['solo_sin_respuesta']));
                aviso('Seguimiento programado para el ' . $cuando->format('d/m/Y \a \l\a\s H:i') . '.');
            } elseif ($accion === 'cancelar_seguimiento' && modulo('seguimientos')) {
                aviso(\TuWhatsApp\Seguimientos::cancelar(db(), $lid, (int) ($_POST['id'] ?? 0)) ? 'Seguimiento cancelado.' : 'Ese seguimiento ya no se puede cancelar.', 'info');
            } elseif ($accion === 'pedir_resena' && modulo('resenas')) {   // (6 dic 2026, resenas) botón «⭐ Pedir reseña»
                $r = \TuWhatsApp\Resenas::pedirAhora(db(), $linea, $c, (int) usuario()['id']);
                if ($r['ok']) {
                    aviso($r['estado'] === 'pendiente' ? 'Reseña pedida: quedó en Pendientes para mandarla gratis desde el celular.' : 'Pedido de reseña enviado.');
                } else {
                    aviso($r['error'], 'error');
                }
            } elseif ($accion === 'carrito_agregar') {
                $car = \TuWhatsApp\Pedidos::agregar(db(), $linea, $cid, (int) ($_POST['producto_id'] ?? 0), (int) ($_POST['cantidad'] ?? 1), 'chat', (int) usuario()['id']);
                aviso('Agregado al carrito. Total ' . dinero($car['total']) . '.');
            } elseif (in_array($accion, ['carrito_resumen', 'carrito_cotizacion'], true)) {
                $car = \TuWhatsApp\Pedidos::carrito(db(), $linea, $cid, false);
                if (!$car || !\TuWhatsApp\Pedidos::items(db(), (int) $car['id'])) {
                    throw new RuntimeException('El carrito está vacío.');
                }
                aviso_envio($accion === 'carrito_resumen' ? enviar_resumen($linea, $c, $car) : enviar_cotizacion($linea, $c, $car),
                            $accion === 'carrito_resumen' ? 'Resumen enviado' : 'Cotización enviada');
            } elseif ($accion === 'enviar_producto') {
                $p = \TuWhatsApp\Catalogo::buscar(db(), $lid, (int) ($_POST['producto_id'] ?? 0));
                if (!$p) {
                    throw new RuntimeException('Ese producto no existe.');
                }
                $ficha = \TuWhatsApp\Catalogo::ficha($p, $linea);
                $foto = $p['foto_ruta'] ? \TuWhatsApp\Archivos::ruta((string) $p['foto_ruta']) : null;
                $r = $foto
                    ? (new Mensajeria(db()))->medio($linea, $c, ['tipo' => 'imagen', 'mime' => str_ends_with($foto, '.png') ? 'image/png' : 'image/jpeg',
                        'nombre' => basename($foto), 'bytes' => (int) filesize($foto), 'ruta' => (string) $p['foto_ruta']], $ficha, 'panel', (int) usuario()['id'])
                    : (new Mensajeria(db()))->texto($linea, $c, $ficha, 'panel', (int) usuario()['id']);
                if ($r['ok']) {
                    Contactos::callar(db(), $linea, $cid);
                }
                aviso_envio($r, 'Producto enviado');
            } elseif ($accion === 'enviar_catalogo') {
                $prods = \TuWhatsApp\Catalogo::lista(db(), $lid, true, '', 10);
                if (!$prods) {
                    throw new RuntimeException('No hay productos disponibles en el catálogo.');
                }
                $idiomaC = \TuWhatsApp\Traducir::idiomaPara($linea, $c);   // (23 nov 2026) en el idioma del cliente
                $r = (new Mensajeria(db()))->botones($linea, $c, \TuWhatsApp\FrasesCliente::t('catalogo_lista', $idiomaC),
                                                    \TuWhatsApp\Catalogo::filasLista($prods, $linea, $idiomaC), 'panel', (int) usuario()['id'],
                                                    \TuWhatsApp\FrasesCliente::t('boton_ver', $idiomaC), true);
                aviso_envio($r, 'Catálogo enviado');
            } elseif (in_array($accion, ['ia_sugerir', 'ia_resumir'], true) && modulo('ia')) {
                $r = $accion === 'ia_sugerir'
                    ? \TuWhatsApp\Asistente::sugerir(db(), $linea, $c, (int) usuario()['id'])
                    : \TuWhatsApp\Asistente::resumir(db(), $linea, $c, (int) usuario()['id']);
                if (!$r['ok']) {
                    aviso($r['error'], 'error');
                } elseif ($accion === 'ia_sugerir') {
                    $_SESSION['borrador'][$cid] = $r['texto'];
                    aviso('La IA dejó un borrador en la caja de texto: revísalo y cámbialo antes de enviar.', 'info');
                } else {
                    $_SESSION['ia_resumen'][$cid] = $r['texto'];
                }
            }
            redirigir('chat', ['c' => $cid]);
        }
        db()->prepare('UPDATE mensajes SET leido = true WHERE contacto_id = ? AND NOT leido')->execute([$cid]);
        $st = db()->prepare('SELECT * FROM (SELECT * FROM mensajes WHERE contacto_id = ? ORDER BY creado DESC, id DESC LIMIT 200) x ORDER BY creado, id');
        $st->execute([$cid]);
        $borrador = $_SESSION['borrador'][$cid] ?? '';
        unset($_SESSION['borrador'][$cid]);
        $resumenIa = $_SESSION['ia_resumen'][$cid] ?? '';
        unset($_SESSION['ia_resumen'][$cid]);
        $idiomaCliente = \TuWhatsApp\IdiomaCliente::de($c);
        $idiomaPanel = \TuWhatsApp\Asistente::codigoPanel();
        $mensajesChat = $st->fetchAll();
        if (modulo('ia')) {   // (22 dic 2026) lo que escribe el cliente en otro idioma se ve ya traducido
            $mensajesChat = \TuWhatsApp\Traductor::traducirSolos(db(), $linea, $cid, $mensajesChat, $idiomaCliente, $idiomaPanel);
        }
        vista('chat', Contactos::nombre($c), [
            'idiomaCliente' => $idiomaCliente, 'idiomaPanel' => $idiomaPanel,
            'traducirOn' => (bool) ($_SESSION['traducir_chat'][$cid] ?? ($idiomaCliente !== $idiomaPanel)),
            'traduccion' => $_SESSION['traduccion'][$cid] ?? null,
            'linea' => $linea, 'c' => $c, 'mensajes' => $mensajesChat, 'borrador' => $borrador,
            'transcripciones' => modulo('transcripcion') ? \TuWhatsApp\Transcripcion::deMensajes(db(), array_column($mensajesChat, 'id')) : [],
            'equipo' => array_values(array_filter(\TuWhatsApp\Empresas::usuarios(db(), (int) empresa_actual()['id']), fn ($x) => $x['activo'])),
            'respuestas' => \TuWhatsApp\Respuestas::lista(db(), $lid),
            'ventana' => Gasto::ventanaAbierta($c, new DateTimeImmutable()),
            'precio' => Lineas::esPrueba($linea) ? 0.0 : Gasto::estimar(db(), 'servicio', $c, new DateTimeImmutable()),
            'seguimientos' => modulo('seguimientos') ? \TuWhatsApp\Seguimientos::deContacto(db(), $cid) : [],
            'llamadas' => \TuWhatsApp\Llamadas::lista(db(), $lid, $cid, 3),
            'resumenIa' => $resumenIa,
            'productos' => \TuWhatsApp\Catalogo::lista(db(), $lid, true, '', 300),
            'carrito' => $car = \TuWhatsApp\Pedidos::carrito(db(), $linea, $cid, false),
            'itemsCarrito' => $car ? \TuWhatsApp\Pedidos::items(db(), (int) $car['id']) : [],
            'pedidosCliente' => \TuWhatsApp\Pedidos::deContacto(db(), $cid),
            'campos' => \TuWhatsApp\Campos::lista(db(), $lid),
            'lado' => Contactos::bandeja(db(), $lid, 'todos', '', 60, (int) usuario()['id']),   // la lista de chats a la izquierda (computadora)
        ]);

    case 'plantilla':
        $c = Contactos::buscar(db(), $lid, (int) ($_GET['c'] ?? 0));
        if (!$c) {
            redirigir('bandeja');
        }
        $r = Meta::deLinea($linea)->plantillas();
        $lista = $r['ok'] ? $r['plantillas'] : [];
        if ($post) {
            $elegida = null;
            foreach ($lista as $p) {
                if ($p['nombre'] . '|' . $p['idioma'] === (string) ($_POST['plantilla'] ?? '')) {
                    $elegida = $p;
                }
            }
            if (!$elegida) {
                aviso('Elige una plantilla.', 'error');
            } else {
                $datos = array_slice(array_map('strval', (array) ($_POST['dato'] ?? [])), 0, $elegida['espacios']);
                while (count($datos) < $elegida['espacios']) {
                    $datos[] = '';
                }
                $subido = null;
                $envio = $_FILES['archivo'] ?? null;
                try {
                    if (is_array($envio) && ($envio['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $subido = \TuWhatsApp\Archivos::deSubida($envio, (int) $linea['empresa_id']);
                    }
                    $res = (new Mensajeria(db()))->plantilla($linea, $c, $elegida, $datos, 'panel', (int) usuario()['id'], $subido);
                } catch (\RuntimeException $ex) {
                    $res = ['ok' => false, 'error' => $ex->getMessage()];
                }
                if ($res['ok']) {
                    Contactos::callar(db(), $linea, (int) $c['id']);
                    aviso('Plantilla enviada' . ($res['costo'] > 0 ? ' (' . dinero($res['costo'], true) . ')' : ' (gratis)') . '.');
                    redirigir('chat', ['c' => $c['id']]);
                }
                aviso($res['error'], 'error');
            }
            redirigir('plantilla', ['c' => $c['id']]);
        }
        vista('plantilla', 'Enviar plantilla', [
            'linea' => $linea, 'c' => $c, 'plantillas' => $lista, 'errorMeta' => $r['ok'] ? null : $r['error'],
            'precios' => Gasto::precios(db()),
        ]);

    case 'plantillas':
        $meta = Meta::deLinea($linea);
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'crear') {
                $_SESSION['form_plantilla'] = $_POST;
                $formatoAdj = strtoupper((string) ($_POST['adjunto_formato'] ?? ''));
                $archivoAdj = null;
                $f = $_POST;
                if (isset(\TuWhatsApp\Plantillas::ADJUNTOS[$formatoAdj])) {
                    $subida = $_FILES['adjunto_archivo'] ?? [];
                    $archivoAdj = \TuWhatsApp\Archivos::deSubida(is_array($subida) ? $subida : [], (int) $linea['empresa_id']);
                    \TuWhatsApp\PlantillaAdjuntos::revisar($formatoAdj, $archivoAdj);
                    $up = $meta->subirEjemplo((string) \TuWhatsApp\Archivos::ruta($archivoAdj['ruta']), $archivoAdj['mime'], $archivoAdj['nombre']);
                    if (!$up['ok']) {
                        aviso('No se pudo subir el archivo a Meta: ' . $up['error'], 'error');
                        redirigir('plantillas', array_filter(['c' => $_GET['c'] ?? null]));
                    }
                    $f['adjunto_handle'] = $up['handle'];
                }
                $datos = \TuWhatsApp\Plantillas::armar($f);
                $r = $meta->crearPlantilla($datos);
                if ($r['ok']) {
                    if ($archivoAdj !== null) {
                        \TuWhatsApp\PlantillaAdjuntos::guardar(db(), (int) $linea['id'], $datos['name'], $datos['language'], $formatoAdj, $archivoAdj);
                    }
                    unset($_SESSION['form_plantilla']);
                    aviso('Plantilla "' . $datos['name'] . '" enviada a Meta. ' . ($r['estado'] === 'APPROVED'
                        ? 'Ya está aprobada y lista para usar.'
                        : 'Meta la revisa: normalmente tarda de unos minutos a 24 horas. Aquí verás si la aprueban.'));
                } else {
                    aviso('Meta no aceptó la plantilla: ' . $r['error'], 'error');
                }
            } elseif ($accion === 'borrar') {
                $nombre = (string) ($_POST['nombre'] ?? '');
                $r = $meta->borrarPlantilla($nombre);
                aviso($r['ok'] ? 'Plantilla "' . $nombre . '" borrada.' : 'No se pudo borrar: ' . $r['error'], $r['ok'] ? 'ok' : 'error');
            }
            redirigir('plantillas', array_filter(['c' => $_GET['c'] ?? null]));
        }
        $r = $meta->todasLasPlantillas();
        $form = $_SESSION['form_plantilla'] ?? [];
        unset($_SESSION['form_plantilla']);
        vista('plantillas', 'Plantillas', [
            'linea' => $linea, 'plantillas' => $r['ok'] ? $r['plantillas'] : [], 'errorMeta' => $r['ok'] ? null : $r['error'],
            'precios' => Gasto::precios(db()), 'form' => $form,
            'volverChat' => isset($_GET['c']) ? Contactos::buscar(db(), $lid, (int) $_GET['c']) : null,
        ]);

    case 'bloqueada':
        $e = empresa_actual();
        if (es_super() || Empresas::alDia($e)) {
            // Acaba de pagar con tarjeta y la cuenta ya se activó: a «Mi cuenta» con el aviso
            is_string($_GET['plux'] ?? null) ? redirigir('cuenta', ['plux' => substr($_GET['plux'], 0, 20)]) : redirigir('bandeja');
        }
        if ($post && $e) {
            accion_pago_tarjeta($e, (string) ($_POST['accion'] ?? ''), 'bloqueada');
            redirigir('bloqueada');
        }
        vista('bloqueada', 'Cuenta no disponible', ['linea' => null, 'empresa' => $e, 'pago' => pago_tarjeta($e)]);

    case 'aceptar':
        $e = empresa_actual();
        if (es_super() || \TuWhatsApp\Terminos::aceptados($e)) {
            redirigir('bandeja');
        }
        if ($post) {
            if (!es_admin()) {
                throw new RuntimeException('Solo el administrador de la cuenta puede aceptar.');
            }
            if (empty($_POST['acepto'])) {
                throw new RuntimeException('Marca la casilla para aceptar los términos.');
            }
            \TuWhatsApp\Terminos::aceptar(db(), (int) $e['id'], (int) usuario()['id'], ip_cliente());
            aviso('¡Listo! Bienvenido a WhatsApp Tukán.');
            redirigir('bandeja');
        }
        vista('aceptar', 'Términos y condiciones', ['linea' => null, 'empresa' => $e]);

    case 'cuenta':
        $e = empresa_actual();
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'mi_clave') {
                $esteId = este_celular();
                $teniaTg = Empresas::cambiarMiClave(db(), (int) usuario()['id'], (string) ($_POST['actual'] ?? ''), (string) ($_POST['nueva'] ?? ''), (string) ($_POST['repetir'] ?? ''), $esteId);
                sellar_sesion((int) usuario()['id'], $esteId, true);   // este aparato sigue dentro; los demás se salen en su próximo clic
                aviso($teniaTg ? 'Tu contraseña se cambió. Se cerró la sesión en tus otros celulares, se quitaron tus huellas y se desconectó tu Telegram (conéctalo de nuevo en App en el celular).'
                               : 'Tu contraseña se cambió. Se cerró la sesión en tus otros celulares y se quitaron tus huellas (actívala de nuevo si quieres).');
            } elseif ($accion === 'cerrar_celular') {   // (14 nov 2026) Dispositivos con sesión abierta
                $id = (int) ($_POST['id'] ?? 0);
                $esEste = $id === este_celular();
                if (\TuWhatsApp\Sesiones::cerrar(db(), (int) usuario()['id'], $id)) {
                    if ($esEste) {
                        borrar_cookie_recordar();
                        $_SESSION = [];
                        session_destroy();
                        redirigir('login');
                    }
                    aviso('Listo: ese celular tendrá que entrar de nuevo.');
                }
            } elseif ($accion === 'cerrar_otros') {
                $esteId = este_celular();
                $n = \TuWhatsApp\Sesiones::olvidarUsuario(db(), (int) usuario()['id'], $esteId);
                sellar_sesion((int) usuario()['id'], $esteId);   // este aparato sigue dentro; los demás se salen en su próximo clic
                aviso($n > 0 ? 'Listo: se cerró la sesión en tus otros celulares y computadoras.' : 'No tenías la sesión abierta en otros celulares.');
            } elseif ($accion === 'quitar_huella') {
                if (\TuWhatsApp\Huella::quitar(db(), (int) usuario()['id'], (int) ($_POST['id'] ?? 0))) {
                    aviso('Huella quitada. Ese celular ya no entra con huella.');
                }
            } elseif (!es_admin()) {
                throw new RuntimeException('Solo el administrador de la cuenta puede cambiar eso.');
            } elseif (accion_pago_tarjeta($e, $accion, 'cuenta')) {
                // (no llega aquí: manda a la página de pago o vuelve a Mi cuenta)
            } elseif ($accion === 'recargar_ia') {   // (6 dic 2026) Recarga de IA con tarjeta
                accion_recargar_ia($e, '/?r=cuenta&ia_recarga=1');
            } elseif ($accion === 'agregar_usuario') {
                $clave = Empresas::agregarUsuario(db(), (int) $e['id'], (string) ($_POST['correo'] ?? ''), (string) ($_POST['nombre'] ?? ''), (string) ($_POST['rol'] ?? 'agente'));
                $_SESSION['clave_mostrar'] = ['correo' => mb_strtolower(trim((string) $_POST['correo'])), 'clave' => $clave];
                aviso('Usuario creado. Pásale su correo y su contraseña (se muestra una sola vez).');
            } elseif ($accion === 'usuario') {
                $clave = Empresas::cambiarUsuario(db(), (int) $e['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['que'] ?? ''), (int) usuario()['id']);
                if ($clave !== null) {
                    $st = db()->prepare('SELECT correo FROM usuarios WHERE id = ?');
                    $st->execute([(int) $_POST['id']]);
                    $_SESSION['clave_mostrar'] = ['correo' => (string) $st->fetchColumn(), 'clave' => $clave];
                    aviso('Contraseña nueva creada (se muestra una sola vez). Se cerró su sesión en sus celulares y, si tenía Telegram conectado, se desconectó.');
                } else {
                    aviso('Cambiado.');
                }
            } elseif ($accion === 'token_api') {
                $_SESSION['token_mostrar'] = Empresas::nuevoTokenApi(db(), (int) $e['id']);
                aviso('Token de API nuevo creado. El anterior ya no sirve.');
            } elseif (in_array($accion, ['cancelar_plan', 'seguir_plan'], true) && en_app_ios()) {
                throw new RuntimeException(NO_EN_APP_IOS);   // app de iPhone (regla de Apple): el plan no se cancela ni se cambia desde la app
            } elseif ($accion === 'cancelar_plan') {
                if (empty($_POST['confirmo'])) {
                    throw new RuntimeException('Marca la casilla para confirmar que quieres cancelar.');
                }
                // (10 nov 2026) Si paga con tarjeta, primero se cancela la suscripción en el Panel (para que no se cobre el mes siguiente)
                if (!en_app_android() && \TuWhatsApp\PagosCentral::suscripcion($e)) {
                    \TuWhatsApp\PagosCentral::cancelarPlan($e, $e['vence'] ?: null, (string) ($_POST['motivo'] ?? ''), usuario());
                }
                $hasta = Empresas::pedirCancelacion(db(), (int) $e['id'], (string) ($_POST['motivo'] ?? ''), usuario());
                aviso('Listo: tu plan no se renovará. Sigues usando todo hasta el ' . (new DateTimeImmutable($hasta))->format('d/m/Y') . '. Si cambias de idea, toca "Seguir con mi plan".');
            } elseif ($accion === 'seguir_plan') {
                Empresas::seguirConPlan(db(), (int) $e['id']);
                if (!en_app_android() && \TuWhatsApp\PagosCentral::activo($e)) {   // el Panel también borra el pedido de cancelación
                    \TuWhatsApp\PagosCentral::llamar('cancelar_plan', ['cliente_id' => (string) $e['id'], 'nombre' => (string) $e['nombre'], 'deshacer' => true], usuario(), 10);
                }
                aviso('¡Qué bueno! Tu plan sigue como siempre.');
            }
            redirigir('cuenta');
        }
        revisar_recargas_ia($e);   // (6 dic 2026) Recarga de IA: activa la que ya se pagó
        $clave = $_SESSION['clave_mostrar'] ?? null;
        $token = $_SESSION['token_mostrar'] ?? null;
        unset($_SESSION['clave_mostrar'], $_SESSION['token_mostrar']);
        vista('cuenta', 'Mi cuenta', ['celulares' => \TuWhatsApp\Sesiones::lista(db(), (int) usuario()['id']), 'esteCelular' => este_celular(),
            'huellas' => \TuWhatsApp\Huella::lista(db(), (int) usuario()['id']), 'claveReciente' => clave_reciente(), 'empresa' => $e, 'usuarios' => Empresas::usuarios(db(), (int) $e['id']), 'plan' => \TuWhatsApp\Modulos::detalle($e), 'pago' => pago_tarjeta($e),
            'claveNueva' => $clave, 'tokenNuevo' => $token, 'numeros' => count(Lineas::todas(db(), (int) $e['id']))]);

    case 'firebase':   // (14 nov 2026) solo el personal de Tukán: clave de Firebase para los avisos nativos de la app (src/Fcm.php)
        if ($post) {
            try {
                $accionF = (string) ($_POST['accion'] ?? '');
                if ($accionF === 'subir') {
                    $arch = $_FILES['clave'] ?? null;
                    if (!is_array($arch) || ($arch['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $arch['tmp_name'])) {
                        throw new RuntimeException('Elige el archivo .json de la clave de Firebase.');
                    }
                    if ((int) $arch['size'] > 20000) {
                        throw new RuntimeException('Ese archivo es demasiado grande para ser una clave de Firebase.');
                    }
                    $g = \TuWhatsApp\Fcm::guardarClave(db(), (string) file_get_contents((string) $arch['tmp_name']));
                    aviso('Clave de Firebase guardada (proyecto ' . $g['project_id'] . ').');
                } elseif ($accionF === 'prueba') {
                    $nF = \TuWhatsApp\Fcm::prueba(db(), (int) usuario()['id']);
                    aviso($nF > 0 ? 'Aviso de prueba enviado a ' . $nF . ($nF === 1 ? ' celular.' : ' celulares.')
                        : 'No se mandó ningún aviso: abre la app Tukán Mensajes en tu celular con tu usuario y vuelve a probar.', $nF > 0 ? 'ok' : 'error');
                } elseif ($accionF === 'quitar') {
                    \TuWhatsApp\Fcm::quitarClave(db());
                    aviso('Clave de Firebase quitada: la app ya no recibe avisos nativos.');
                }
            } catch (\RuntimeException $ex) {
                aviso($ex->getMessage(), 'error');
            }
            redirigir('firebase');
        }
        vista('firebase', 'Avisos de la app (Firebase)', ['estado' => \TuWhatsApp\Fcm::estadoClave(db()),
                                                          'misCelulares' => \TuWhatsApp\Fcm::dispositivos(db(), (int) usuario()['id'])]);

    case 'clientes':
        if ($post) {
            $r = Empresas::crear(db(), $_POST);
            $_SESSION['clave_mostrar'] = ['correo' => mb_strtolower(trim((string) $_POST['admin_correo'])), 'clave' => $r['clave'], 'empresa' => (string) $_POST['nombre']];
            aviso('Cliente creado.');
            redirigir('cliente', ['id' => $r['empresa_id']]);
        }
        vista('clientes', 'Clientes de Tukán', ['empresas' => Empresas::lista(db())]);

    case 'cliente':
        $e = Empresas::buscar(db(), (int) ($_GET['id'] ?? 0));
        if (!$e) {
            aviso('Ese cliente no existe.', 'error');
            redirigir('clientes');
        }
        if ($post) {
            if (($_POST['accion'] ?? '') === 'agregar_usuario') {
                $clave = Empresas::agregarUsuario(db(), (int) $e['id'], (string) ($_POST['correo'] ?? ''), (string) ($_POST['nombre'] ?? ''), (string) ($_POST['rol'] ?? 'admin'));
                $_SESSION['clave_mostrar'] = ['correo' => mb_strtolower(trim((string) $_POST['correo'])), 'clave' => $clave];
                aviso('Usuario creado.');
            } elseif (($_POST['accion'] ?? '') === 'usuario') {
                $clave = Empresas::cambiarUsuario(db(), (int) $e['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['que'] ?? ''), (int) usuario()['id']);
                if ($clave !== null) {
                    $st = db()->prepare('SELECT correo FROM usuarios WHERE id = ?');
                    $st->execute([(int) $_POST['id']]);
                    $_SESSION['clave_mostrar'] = ['correo' => (string) $st->fetchColumn(), 'clave' => $clave];
                }
                aviso('Cambiado.');
            } elseif (str_starts_with((string) ($_POST['accion'] ?? ''), 'plan:')) {
                // (10 nov 2026) Con suscripción con tarjeta: no se baja durante el período pagado; si sube, el Panel ajusta y prorratea
                $nuevoPlan = substr((string) $_POST['accion'], 5);
                $rev = isset(\TuWhatsApp\Modulos::PLANES[$nuevoPlan])
                    ? \TuWhatsApp\PagosCentral::revisarCambio($e, ['plan' => $nuevoPlan, 'modulos' => implode(',', \TuWhatsApp\Modulos::PLANES[$nuevoPlan][4])] + $e) : null;
                $plan = \TuWhatsApp\Modulos::aplicarPlan(db(), (int) $e['id'], $nuevoPlan);
                aviso('Plan ' . $plan[0] . ' aplicado: módulos, ' . $plan[2] . ' número(s) y ' . $plan[3] . ' usuarios como mínimo.');
                if ($rev && ($av = \TuWhatsApp\PagosCentral::ajustarSuscripcion($e, $rev, usuario()))) {
                    aviso($av[1], $av[0]);
                }
            } elseif (($_POST['accion'] ?? '') === 'modulos') {
                $rev = \TuWhatsApp\PagosCentral::revisarCambio($e, ['modulos' => implode(',', \TuWhatsApp\Modulos::limpiar((array) ($_POST['modulos'] ?? [])))] + $e);
                \TuWhatsApp\Modulos::guardar(db(), (int) $e['id'], (array) ($_POST['modulos'] ?? []));
                aviso('Módulos guardados.');
                if ($av = \TuWhatsApp\PagosCentral::ajustarSuscripcion($e, $rev, usuario())) {
                    aviso($av[1], $av[0]);
                }
            } else {
                Empresas::guardar(db(), (int) $e['id'], $_POST);
                aviso('Datos del cliente guardados.');
            }
            redirigir('cliente', ['id' => $e['id']]);
        }
        $clave = $_SESSION['clave_mostrar'] ?? null;
        unset($_SESSION['clave_mostrar']);
        $reg = db()->prepare('SELECT momento, quien, texto FROM tukan_central_registro WHERE empresa_id = ? ORDER BY momento DESC, id DESC LIMIT 10');
        $reg->execute([(int) $e['id']]);
        vista('cliente', $e['nombre'], ['empresa' => $e, 'usuarios' => Empresas::usuarios(db(), (int) $e['id']),
            'numeros' => Lineas::todas(db(), (int) $e['id']), 'claveNueva' => $clave, 'registroCentral' => $reg->fetchAll()]);

    case 'archivo':   // foto, audio, video o documento de un chat (solo de la cuenta que se está mirando)
        $st = db()->prepare('SELECT m.*, l.empresa_id FROM mensajes m JOIN lineas l ON l.id = m.linea_id WHERE m.id = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        $msg = $st->fetch();
        if (!$msg || (int) $msg['empresa_id'] !== (int) empresa_actual()['id'] || (!$msg['media_ruta'] && !$msg['media_id'])) {
            http_response_code(404);
            exit('No existe');
        }
        $ruta = $msg['media_ruta'] ? \TuWhatsApp\Archivos::ruta((string) $msg['media_ruta']) : null;
        if ($ruta === null) {
            $rel = \TuWhatsApp\Archivos::bajarDeMensaje(db(), $msg, Lineas::buscar(db(), (int) $msg['linea_id']));
            $ruta = $rel ? \TuWhatsApp\Archivos::ruta($rel) : null;
        }
        if ($ruta === null) {
            http_response_code(404);
            exit('El archivo ya no está disponible en Meta (pasaron más de 30 días o falló la descarga).');
        }
        $mime = (string) ($msg['media_mime'] ?: 'application/octet-stream');
        $enLinea = (bool) preg_match('#^(image/(jpeg|png|webp)|audio/|video/(mp4|3gpp)|application/pdf)#', $mime);
        $nombre = (string) ($msg['media_nombre'] ?: 'archivo-' . (int) $msg['id'] . '.' . pathinfo($ruta, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($enLinea ? $mime : 'application/octet-stream'));
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: ' . ($enLinea && empty($_GET['bajar']) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($nombre));
        header('Cache-Control: private, max-age=86400');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'");
        readfile($ruta);
        exit;

    case 'diagnostico':   // (29 nov 2026) Módulo Diagnóstico de entregas: ver src/Diagnostico.php
        $empId = (int) empresa_actual()['id'];
        $pestana = in_array($_GET['t'] ?? '', ['fallidos', 'registro', 'salud', 'mensaje'], true) ? (string) $_GET['t'] : 'fallidos';
        $dias = in_array((int) ($_GET['d'] ?? 7), \TuWhatsApp\Diagnostico::DIAS, true) ? (int) ($_GET['d'] ?? 7) : 7;
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'reintentar') {
                $r = \TuWhatsApp\Diagnostico::reintentar(db(), $empId, (int) ($_POST['id'] ?? 0), (int) usuario()['id']);
                if ($r['ok']) {
                    aviso('Listo: el mensaje se mandó otra vez' . ($r['costo'] > 0 ? ' (' . dinero($r['costo'], true) . ')' : ' (gratis)') . '.');
                } else {
                    aviso(!empty($r['id']) ? 'Se volvió a intentar, pero Meta lo rechazó otra vez: ' . $r['error'] : ($r['error'] ?? 'No se pudo reintentar.'), 'error');
                }
                redirigir('diagnostico', array_filter(['t' => (string) ($_POST['t'] ?? ''), 'd' => (string) ($_POST['d'] ?? ''), 'm' => (string) ($_POST['m'] ?? '')]));
            }
            if ($accion === 'suscribir') {
                $l = Lineas::buscar(db(), (int) ($_POST['linea'] ?? 0), $empId);
                if (!$l) {
                    throw new RuntimeException('Ese número no es de tu cuenta.');
                }
                $sus = Meta::deLinea($l)->suscribirApp();
                $sus['ok'] ? aviso('Listo: Meta ya le avisa a Tukán los mensajes que llegan a este número.') : aviso('Meta no dejó suscribirlo: ' . $sus['error'], 'error');
                redirigir('diagnostico', ['t' => 'salud', 'revisar' => (int) $l['id']]);
            }
            redirigir('diagnostico');
        }
        $lineasDiag = Lineas::todas(db(), $empId);
        $datos = ['pestana' => $pestana, 'dias' => $dias, 'lineas' => $lineasDiag, 'linea' => $linea];
        $datos['picos'] = [];
        foreach ($lineasDiag as $l) {
            $n = \TuWhatsApp\Diagnostico::fallosRecientes(db(), (int) $l['id']);
            if ($n >= \TuWhatsApp\Diagnostico::PICO_FALLOS) {
                $datos['picos'][] = ['linea' => $l['nombre'], 'n' => $n];
            }
        }
        if ($pestana === 'fallidos') {
            $datos['fallidos'] = \TuWhatsApp\Diagnostico::fallidos(db(), $empId, $dias);
        } elseif ($pestana === 'registro') {
            $filtros = array_intersect_key($_GET, array_flip(['telefono', 'estado', 'error', 'solo_error', 'desde', 'hasta']));
            $filtros = array_map(fn ($v) => is_string($v) ? $v : '', $filtros);
            $datos['filtros'] = $filtros;
            $datos['registro'] = \TuWhatsApp\Diagnostico::buscarRegistro(db(), $empId, $filtros, (int) ($_GET['p'] ?? 1));
        } elseif ($pestana === 'mensaje') {
            $ruta1 = \TuWhatsApp\Diagnostico::ruta(db(), $empId, (int) ($_GET['m'] ?? 0));
            if ($ruta1 === null) {
                aviso('Ese mensaje no existe en tu cuenta.', 'error');
                redirigir('diagnostico');
            }
            $datos['ruta'] = $ruta1;
            $c1 = db()->prepare('SELECT m.*, c.ultimo_entrante FROM mensajes m JOIN contactos c ON c.id = m.contacto_id WHERE m.id = ?');
            $c1->execute([(int) $_GET['m']]);
            $fila = $c1->fetch();
            $datos['reintento'] = $fila && $fila['direccion'] === 'sale' && $fila['estado'] === 'fallido' ? \TuWhatsApp\Diagnostico::reintentable($fila, $fila) : [false, ''];
        } else {
            $datos['salud'] = [];
            $revisar = (int) ($_GET['revisar'] ?? 0);
            foreach ($lineasDiag as $l) {
                if ($revisar === (int) $l['id'] || ($revisar === -1 && count($lineasDiag) > 0)) {
                    $datos['salud'][(int) $l['id']] = \TuWhatsApp\Diagnostico::salud(db(), $l);
                }
            }
        }
        vista('diagnostico', 'Diagnóstico', $datos);

    case 'mas':
        vista('mas', 'Más');

    case 'ver_cuenta':   // personal de Tukán entra a la cuenta de un cliente para dar soporte
        if ($post && ($e = Empresas::buscar(db(), (int) ($_POST['empresa_id'] ?? 0)))) {
            $_SESSION['empresa_vista'] = (int) $e['id'] === (int) usuario()['empresa_id'] ? null : (int) $e['id'];
            unset($_SESSION['linea_id']);
            aviso('Estás viendo la cuenta de ' . $e['nombre'] . '. Todo lo que hagas queda en su cuenta.', 'info');
        }
        redirigir('bandeja');

    case 'volver_tukan':
        unset($_SESSION['empresa_vista'], $_SESSION['linea_id']);
        redirigir(es_super() ? 'clientes' : 'bandeja');

    case 'campanias':
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if (in_array($accion, ['pausar', 'reanudar', 'cancelar'], true)) {
                \TuWhatsApp\Campanias::cambiar(db(), $lid, (int) ($_POST['id'] ?? 0), $accion);
                aviso(['pausar' => 'Campaña pausada.', 'reanudar' => 'Campaña reanudada: sigue enviando en el próximo minuto.', 'cancelar' => 'Campaña cancelada. Lo que faltaba ya no se envía.'][$accion]);
                redirigir('campanias');
            }
            $aprobadas = Meta::deLinea($linea)->plantillas();
            if (!$aprobadas['ok']) {
                throw new RuntimeException($aprobadas['error']);
            }
            $form = $accion === 'lanzar' ? ($_SESSION['campania_form'] ?? []) : $_POST;
            $_SESSION['campania_form'] = $form;
            if ($accion !== 'lanzar') {   // lista de Excel/CSV y archivo (PDF/video/imagen) de esta campaña
                $sube = $_FILES['lista_excel'] ?? null;
                if (($form['origen'] ?? '') === 'excel') {
                    if (is_array($sube) && ($sube['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $sube['tmp_name'])) {
                        if ($sube['size'] > 10 * 1024 * 1024) {
                            throw new RuntimeException('El archivo es muy grande (máximo 10 MB).');
                        }
                        $_SESSION['campania_lista'] = \TuWhatsApp\ListaCampania::leer((string) file_get_contents($sube['tmp_name']), (string) $sube['name']);
                    }
                    if (empty($_SESSION['campania_lista']['filas'])) {
                        unset($_SESSION['campania_lista']);
                        throw new RuntimeException('Sube el archivo Excel o CSV con las personas (o elige "Mis contactos").');
                    }
                    if (empty($form['confirma_permiso'])) {
                        throw new RuntimeException('Marca la casilla que confirma que estas personas pueden recibir tu mensaje.');
                    }
                } else {
                    unset($_SESSION['campania_lista']);
                }
                $ar = $_FILES['campania_archivo'] ?? null;
                if (is_array($ar) && ($ar['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $_SESSION['campania_archivo'] = \TuWhatsApp\Archivos::deSubida($ar, (int) $linea['empresa_id']);
                }
            }
            $listaC = ($form['origen'] ?? '') === 'excel' ? ($_SESSION['campania_lista'] ?? null) : null;
            $prep = \TuWhatsApp\Campanias::preparar(db(), $linea, $form, $aprobadas['plantillas'], $listaC, $_SESSION['campania_archivo'] ?? null);
            if ($accion === 'lanzar') {
                if ((int) ($_POST['total'] ?? -1) !== $prep['total']) {
                    aviso('La lista de contactos cambió mientras revisabas: revisa otra vez antes de enviar.', 'info');
                } else {
                    $id = \TuWhatsApp\Campanias::crear(db(), $linea, $prep, (int) usuario()['id']);
                    unset($_SESSION['campania_form'], $_SESSION['campania_lista'], $_SESSION['campania_archivo']);
                    aviso('Campaña creada para ' . $prep['total'] . ' contactos. Empieza a enviarse en el próximo minuto (' . $prep['por_minuto'] . ' por minuto).');
                    redirigir('campanias');
                }
            }
            vista('campania_revisar', 'Revisar campaña', ['linea' => $linea, 'prep' => $prep]);
        }
        $aprobadas = Meta::deLinea($linea)->plantillas();
        vista('campanias', 'Campañas', [
            'linea' => $linea, 'campanias' => \TuWhatsApp\Campanias::lista(db(), $lid),
            'plantillas' => $aprobadas['ok'] ? $aprobadas['plantillas'] : [], 'errorMeta' => $aprobadas['ok'] ? null : $aprobadas['error'],
            'etiquetas' => Contactos::etiquetasUsadas(db(), $lid), 'form' => $_SESSION['campania_form'] ?? [], 'listaCargada' => $_SESSION['campania_lista'] ?? null,
            'cuentas' => [
                'acepta' => \TuWhatsApp\Campanias::contar(db(), $lid, 'cliente_desconocido', '', true),
                'clientes' => \TuWhatsApp\Campanias::contar(db(), $lid, 'cliente', '', false),
            ],
        ]);

    case 'respuestas':
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'borrar') {
                \TuWhatsApp\Respuestas::borrar(db(), $lid, (int) ($_POST['id'] ?? 0));
                aviso('Respuesta borrada.');
            } else {
                \TuWhatsApp\Respuestas::guardar(db(), $lid, (string) ($_POST['atajo'] ?? ''), (string) ($_POST['texto'] ?? ''), isset($_POST['id']) ? (int) $_POST['id'] : null);
                aviso('Respuesta guardada.');
            }
            redirigir('respuestas');
        }
        vista('respuestas', 'Respuestas rápidas', ['linea' => $linea, 'respuestas' => \TuWhatsApp\Respuestas::lista(db(), $lid)]);

    case 'embudo':
        if ($post) {
            \TuWhatsApp\Embudo::mover(db(), $lid, (int) ($_POST['c'] ?? 0), (string) ($_POST['etapa'] ?? ''), isset($_POST['valor']) ? (string) $_POST['valor'] : null);
            aviso('Movido a ' . (\TuWhatsApp\Embudo::ETAPAS[$_POST['etapa'] ?? ''] ?? 'fuera del embudo') . '.');
            redirigir('embudo', array_filter(['b' => (string) ($_GET['b'] ?? '')]));
        }
        $buscar = trim((string) ($_GET['b'] ?? ''));
        vista('embudo', 'Embudo', [
            'linea' => $linea, 'buscar' => $buscar,
            'tablero' => \TuWhatsApp\Embudo::tablero(db(), $lid, $buscar), 'totales' => \TuWhatsApp\Embudo::totales(db(), $lid),
        ]);

    case 'resenas':   // (6 dic 2026, resenas) Reseñas de Google
        require RAIZ . '/app/resenas_ruta.php';
        resenas_pantalla($lid, $post);

    case 'seguimientos':
        if ($post) {
            aviso(\TuWhatsApp\Seguimientos::cancelar(db(), $lid, (int) ($_POST['id'] ?? 0)) ? 'Seguimiento cancelado.' : 'Ese seguimiento ya no se puede cancelar.', 'info');
            redirigir('seguimientos');
        }
        vista('seguimientos', 'Seguimientos', [
            'linea' => $linea, 'programados' => \TuWhatsApp\Seguimientos::lista(db(), $lid, true), 'hechos' => \TuWhatsApp\Seguimientos::lista(db(), $lid, false, 30),
        ]);

    case 'reportes':
        $rep = \TuWhatsApp\Reportes::resumen(db(), $lid, (int) ($_GET['d'] ?? 7));
        $st = db()->prepare("SELECT count(*), COALESCE(sum(total), 0) FROM pedidos WHERE linea_id = ? AND estado IN ('pagado', 'enviado', 'entregado') AND pagado_en >= ?");
        $st->execute([$lid, $rep['desde']->format('Y-m-d')]);
        [$np, $tp] = $st->fetch(PDO::FETCH_NUM);
        vista('reportes', 'Reportes', ['linea' => $linea, 'r' => $rep, 'anuncios' => \TuWhatsApp\Anuncios::reporte(db(), $lid, $rep['dias']),
                                       'pedidosRep' => ['n' => (int) $np, 'total' => (float) $tp]]);

    case 'ia':
        $emp = empresa_actual();
        if ($post) {
            if (($_POST['accion'] ?? '') === 'recargar_ia') {   // (6 dic 2026) Recarga de IA con tarjeta (la ruta ya es solo de administradores)
                accion_recargar_ia($emp, '/?r=ia&ia_recarga=1');
            }
            if (($_POST['accion'] ?? '') === 'probar') {
                $hist = $_SESSION['ia_prueba'][$lid] ?? [];
                $texto = (string) ($_POST['texto'] ?? '');
                $_SESSION['ia_prueba_idioma'] = isset(\TuWhatsApp\IdiomaCliente::IDIOMAS[$_POST['p_idioma'] ?? '']) ? (string) $_POST['p_idioma'] : '';
                $r = \TuWhatsApp\Bot::probar(db(), Lineas::buscar(db(), $lid), $hist, $texto, $_SESSION['ia_prueba_idioma']);
                if ($r['ok']) {
                    $hist[] = ['de' => 'cliente', 'texto' => trim($texto)];
                    $hist[] = ['de' => 'agente', 'texto' => $r['respuesta'], 'persona' => $r['persona'], 'nota' => $r['nota'], 'agregar' => $r['agregar'], 'confirmar' => $r['confirmar']];
                    $_SESSION['ia_prueba'][$lid] = array_slice($hist, -20);
                } else {
                    aviso($r['error'], 'error');
                }
                header('Location: ' . url('ia') . '#probar');
                exit;
            }
            if (($_POST['accion'] ?? '') === 'probar_borrar') {
                unset($_SESSION['ia_prueba'][$lid]);
                header('Location: ' . url('ia') . '#probar');
                exit;
            }
            if (($_POST['accion'] ?? '') === 'bot') {
                \TuWhatsApp\Bot::guardar(db(), $lid, $_POST);
                aviso(!empty($_POST['bot_activo']) ? 'Agente con IA encendido: desde ahora contesta solo.' : 'Agente con IA guardado (apagado).');
            } else {
                \TuWhatsApp\Asistente::guardarConocimiento(db(), $lid, (string) ($_POST['conocimiento'] ?? ''));
                if (isset($_POST['ia_tono'])) {
                    db()->prepare('UPDATE lineas SET ia_tono = ? WHERE id = ?')->execute([mb_substr(trim((string) $_POST['ia_tono']), 0, 300), $lid]);
                }
                aviso('Guardado. La IA usará esta información para contestar y sugerir respuestas.');
            }
            redirigir('ia');
        }
        revisar_recargas_ia($emp);   // (6 dic 2026) Recarga de IA: activa la que ya se pagó
        vista('ia', 'Agente con IA', [
            'linea' => $linea, 'empresa' => $emp, 'disponible' => \TuWhatsApp\Asistente::disponible(),
            'gastado' => \TuWhatsApp\Asistente::gastadoMes(db(), (int) $emp['id']), 'tope' => \TuWhatsApp\RecargaIa::tope($emp),
            'prueba' => $_SESSION['ia_prueba'][$lid] ?? [],
        ]);

    case 'asistente':   // "Pregúntale a la IA" (como Wati AI) y el resumen de cada mañana
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            $soloAdm = function (): void {
                if (!es_admin()) {
                    aviso('Solo el administrador de la cuenta puede hacer eso.', 'error');
                    redirigir('asistente');
                }
            };
            if ($accion === 'preguntar') {
                $q = \TuWhatsApp\Copiloto::preguntar(db(), $linea, (string) ($_POST['pregunta'] ?? ''), (int) usuario()['id']);
                redirigir('asistente', ['q' => $q['id']]);
            } elseif ($accion === 'etiqueta') {
                $soloAdm();
                $et = (string) ($_POST['etiqueta'] ?? '');
                $n = \TuWhatsApp\Copiloto::guardarEtiqueta(db(), $linea, (int) ($_POST['q'] ?? 0), $et);
                aviso($n . ' clientes guardados con la etiqueta "' . \TuWhatsApp\Copiloto::etiqueta($et) . '". En Campañas elige esa etiqueta para escribirles.');
                redirigir('asistente', ['q' => (int) ($_POST['q'] ?? 0)]);
            } elseif ($accion === 'campania') {
                $soloAdm();
                $cq = \TuWhatsApp\Copiloto::consulta(db(), $lid, (int) ($_POST['q'] ?? 0));
                if (!$cq || empty($cq['campania'])) {
                    throw new RuntimeException('Esa respuesta no trae una campaña.');
                }
                if (!empty($cq['contactos']) && !empty($cq['etiqueta'])) {
                    \TuWhatsApp\Copiloto::guardarEtiqueta(db(), $linea, (int) $cq['id'], (string) $cq['etiqueta']);
                    $_SESSION['campania_form'] = ['filtro_etiqueta' => $cq['etiqueta']];
                }
                $_SESSION['form_plantilla'] = ['nombre' => $cq['campania']['nombre'], 'categoria' => $cq['campania']['categoria'], 'idioma' => 'es', 'cuerpo' => $cq['campania']['texto']];
                aviso('La IA dejó lista la plantilla: revísala y tócala en "Crear plantilla". Cuando Meta la apruebe, ve a Campañas'
                      . (!empty($cq['etiqueta']) ? ' (ya está elegida la etiqueta "' . $cq['etiqueta'] . '")' : '') . '.', 'info');
                redirigir('plantillas');
            } elseif ($accion === 'resumen') {
                \TuWhatsApp\Copiloto::hacerResumen(db(), $linea);
                aviso('Resumen de hoy listo.');
                redirigir('asistente');
            } elseif ($accion === 'ajustes') {
                $soloAdm();
                $hora = (string) ($_POST['resumen_hora'] ?? '07:30');
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
                    throw new RuntimeException('Escribe la hora así: 07:30.');
                }
                db()->prepare('UPDATE lineas SET resumen_diario = ?, resumen_hora = ? WHERE id = ?')->execute([!empty($_POST['resumen_diario']) ? 't' : 'f', $hora, $lid]);
                aviso(!empty($_POST['resumen_diario']) ? 'Listo: cada día a las ' . $hora . ' te llega el resumen al celular.' : 'Resumen de cada mañana apagado.');
                redirigir('asistente');
            }
            redirigir('asistente');
        }
        vista('asistente', 'Pregúntale a la IA', [
            'linea' => $linea, 'consulta' => isset($_GET['q']) ? \TuWhatsApp\Copiloto::consulta(db(), $lid, (int) $_GET['q']) : null,
            'historial' => \TuWhatsApp\Copiloto::historial(db(), $lid), 'resumen' => \TuWhatsApp\Copiloto::resumenDeHoy(db(), $lid),
        ]);

    case 'acortador':   // (11 dic 2026) Achicar enlaces (src/Acortador.php). Achicar: todos; ajustes: solo el administrador
        $empAc = empresa_actual();
        $eidAc = (int) $empAc['id'];
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'ajustes') {
                if (!es_admin()) {
                    aviso('Solo el administrador de la cuenta puede cambiar eso.', 'error');
                } else {
                    \TuWhatsApp\Acortador::guardarAjustes(db(), $eidAc, (string) ($_POST['dominio'] ?? ''), !empty($_POST['auto']));
                    aviso('Ajustes guardados.');
                }
            } elseif ($accion === 'probar') {
                [$okAc, $txtAc] = \TuWhatsApp\Acortador::probar();
                aviso($txtAc, $okAc ? 'ok' : 'error');
            } else {
                $dAc = \TuWhatsApp\Acortador::dominioValido(db(), $eidAc, (string) ($_POST['dominio'] ?? ''));
                $rAc = \TuWhatsApp\Acortador::achicar(db(), $eidAc, (string) ($_POST['url'] ?? ''), $dAc, (string) ($_POST['palabra'] ?? ''), 'manual');
                if ($rAc['ok']) {
                    $_SESSION['acortador_ultimo'] = $rAc['corto'];
                    $_SESSION['acortador_dominio'] = $dAc;
                    aviso('Enlace achicado.');
                } else {
                    aviso($rAc['error'], 'error');
                }
            }
            redirigir('acortador');
        }
        $ultimoAc = (string) ($_SESSION['acortador_ultimo'] ?? '');
        unset($_SESSION['acortador_ultimo']);
        $ajAc = \TuWhatsApp\Acortador::ajustes(db(), $eidAc);
        vista('acortador', 'Achicar enlaces', ['ajustes' => $ajAc, 'ultimo' => $ultimoAc, 'configurado' => \TuWhatsApp\Acortador::configurado(),
                                               'dominioSel' => \TuWhatsApp\Acortador::dominioValido(db(), $eidAc, (string) ($_SESSION['acortador_dominio'] ?? $ajAc['dominio'])),
                                               'lista' => \TuWhatsApp\Acortador::lista(db(), $eidAc)]);

    case 'enlaces':
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'borrar') {
                \TuWhatsApp\Enlaces::borrar(db(), $lid, (int) ($_POST['id'] ?? 0));
                aviso('Enlace borrado.');
            } else {
                \TuWhatsApp\Enlaces::crear(db(), $lid, (string) ($_POST['nombre'] ?? ''), (string) ($_POST['texto'] ?? ''));
                aviso('Enlace creado.');
            }
            redirigir('enlaces');
        }
        vista('enlaces', 'Enlaces y QR', ['linea' => $linea, 'enlaces' => \TuWhatsApp\Enlaces::lista(db(), $lid)]);

    case 'claves_api':   // Módulo B «API v2 + MCP»: claves de API por empresa (src/ApiClaves.php)
        if (!modulo('api')) {
            aviso('La API no está incluida en tu plan. Escribe a Tukán para activarla.', 'info');
            redirigir('mas');
        }
        $e = empresa_actual();
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'revocar') {
                aviso(\TuWhatsApp\ApiClaves::revocar(db(), (int) $e['id'], (int) ($_POST['id'] ?? 0)) ? 'Clave revocada: ya no sirve.' : 'Esa clave no existe o ya estaba revocada.');
            } elseif ($accion === 'limite') {
                \TuWhatsApp\ApiClaves::cambiarLimite(db(), (int) $e['id'], (int) ($_POST['id'] ?? 0), (int) ($_POST['limite'] ?? 0));
                aviso('Límite cambiado.');
            } else {
                $nueva = \TuWhatsApp\ApiClaves::crear(db(), (int) $e['id'], (string) ($_POST['nombre'] ?? ''), (string) ($_POST['alcance'] ?? ''),
                    (int) ($_POST['limite'] ?? 60), (int) usuario()['id']);
                $_SESSION['clave_api_mostrar'] = $nueva + ['nombre' => trim((string) $_POST['nombre']), 'alcance' => \TuWhatsApp\ApiClaves::alcance((string) $_POST['alcance'])];
                aviso('Clave creada. Cópiala ahora: no se vuelve a mostrar.');
            }
            redirigir('claves_api');
        }
        $nueva = $_SESSION['clave_api_mostrar'] ?? null;
        unset($_SESSION['clave_api_mostrar']);
        vista('claves_api', 'Claves de API', ['linea' => $linea, 'empresa' => $e, 'claves' => \TuWhatsApp\ApiClaves::lista(db(), (int) $e['id']),
            'registro' => \TuWhatsApp\ApiClaves::registro(db(), (int) $e['id'], 30), 'nueva' => $nueva]);

    case 'integraciones':
        $bajar = (string) ($_GET['bajar'] ?? '');
        if (in_array($bajar, ['contactos', 'mensajes'], true)) {
            $csv = \TuWhatsApp\Integraciones::csv(\TuWhatsApp\Integraciones::filas(db(), $lid, $bajar, (int) ($_GET['d'] ?? 30)));
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $bajar . '-' . date('Y-m-d') . '.csv"');
            header('Cache-Control: no-store');
            echo $csv;
            exit;
        }
        $secreto = null;
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'probar') {
                $err = \TuWhatsApp\Integraciones::probar($linea);
                aviso($err === '' ? 'Aviso de prueba enviado: el otro programa respondió bien.' : 'No se pudo avisar: ' . $err, $err === '' ? 'ok' : 'error');
                redirigir('integraciones');
            }
            $secreto = \TuWhatsApp\Integraciones::guardarAviso(db(), $lid, (string) ($_POST['url'] ?? ''), $accion === 'secreto');
            aviso(trim((string) ($_POST['url'] ?? '')) === '' ? 'Aviso a otro programa apagado.' : 'Dirección guardada. Copia la clave secreta (se muestra una sola vez).');
            $linea = Lineas::buscar(db(), $lid);
        }
        vista('integraciones', 'Integraciones', ['linea' => $linea, 'secreto' => $secreto]);

    case 'conexiones':   // (29 nov 2026) Módulo E: avisos a otros sistemas (webhooks salientes), solo administradores
        $empId = (int) (empresa_actual()['id'] ?? 0);
        $secretoNuevo = null;
        $secretoDe = 0;
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            $did = (int) ($_POST['id'] ?? 0);
            try {
                if ($accion === 'crear') {
                    $r = \TuWhatsApp\Eventos::crear(db(), $empId, (string) ($_POST['nombre'] ?? ''), (string) ($_POST['url'] ?? ''), (array) ($_POST['eventos'] ?? []));
                    $secretoNuevo = $r['secreto'];
                    $secretoDe = $r['id'];
                    aviso('Destino creado. Copia la clave secreta: no se vuelve a mostrar.');
                } elseif ($accion === 'guardar') {
                    \TuWhatsApp\Eventos::editar(db(), $empId, $did, (string) ($_POST['nombre'] ?? ''), (string) ($_POST['url'] ?? ''), (array) ($_POST['eventos'] ?? []));
                    aviso('Cambios guardados.');
                } elseif ($accion === 'activar' || $accion === 'pausar') {
                    \TuWhatsApp\Eventos::activar(db(), $empId, $did, $accion === 'activar');
                    aviso($accion === 'activar' ? 'Destino activado.' : 'Destino en pausa.');
                } elseif ($accion === 'borrar') {
                    \TuWhatsApp\Eventos::borrar(db(), $empId, $did);
                    aviso('Destino borrado.');
                } elseif ($accion === 'secreto') {
                    $secretoNuevo = \TuWhatsApp\Eventos::secretoNuevo(db(), $empId, $did);
                    $secretoDe = $did;
                    aviso('Clave secreta nueva. Cópiala: no se vuelve a mostrar.');
                } elseif ($accion === 'prueba') {
                    $r = \TuWhatsApp\Eventos::prueba(db(), $empId, $did);
                    aviso($r['ok'] ? 'Aviso de prueba enviado: el otro sistema respondió bien (' . $r['http'] . ').' : 'La prueba falló: ' . $r['error'], $r['ok'] ? 'ok' : 'error');
                } elseif ($accion === 'reenviar') {
                    aviso(\TuWhatsApp\Eventos::reenviar(db(), $empId, (int) ($_POST['entrega'] ?? 0)) ? 'Se volverá a enviar en un minuto.' : 'No se encontró ese aviso.');
                }
            } catch (\RuntimeException $ex) {
                aviso($ex->getMessage(), 'error');
            }
            if ($secretoNuevo === null) {
                redirigir('conexiones');
            }
        }
        vista('conexiones', 'Conexiones salientes', ['destinos' => \TuWhatsApp\Eventos::destinos(db(), $empId), 'empId' => $empId, 'secreto' => $secretoNuevo, 'secretoDe' => $secretoDe]);

    case 'catalogo':
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'borrar') {
                \TuWhatsApp\Catalogo::borrar(db(), $lid, (int) ($_POST['id'] ?? 0));
                aviso('Producto borrado.');
            } elseif ($accion === 'importar') {
                $f = $_FILES['archivo'] ?? null;
                if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 5 * 1024 * 1024) {
                    throw new RuntimeException('No llegó el archivo (máximo 5 MB). Vuelve a elegirlo.');
                }
                $r = \TuWhatsApp\Catalogo::importarCsv(db(), $lid, (string) file_get_contents($f['tmp_name']));
                aviso("Listo: {$r['nuevos']} productos nuevos, {$r['cambiados']} actualizados" . ($r['malos'] ? ", {$r['malos']} filas con errores se saltaron" : '') . '.',
                      $r['nuevos'] + $r['cambiados'] > 0 ? 'ok' : 'info');
            } else {
                $id = \TuWhatsApp\Catalogo::guardar(db(), $lid, $_POST + ['activo' => null], isset($_POST['id']) ? (int) $_POST['id'] : null);
                $foto = $_FILES['foto'] ?? null;
                if (is_array($foto) && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $a = \TuWhatsApp\Archivos::deSubida($foto, (int) $linea['empresa_id']);
                    if ($a['tipo'] !== 'imagen') {
                        throw new RuntimeException('La foto debe ser JPG o PNG.');
                    }
                    \TuWhatsApp\Catalogo::guardarFoto(db(), $lid, $id, $a['ruta']);
                }
                aviso('Producto guardado.');
            }
            redirigir('catalogo');
        }
        $buscar = trim((string) ($_GET['b'] ?? ''));
        vista('catalogo', 'Catálogo', ['linea' => $linea, 'buscar' => $buscar, 'productos' => \TuWhatsApp\Catalogo::lista(db(), $lid, false, $buscar),
                                       'editar' => isset($_GET['editar']) ? \TuWhatsApp\Catalogo::buscar(db(), $lid, (int) $_GET['editar']) : null]);

    case 'foto_producto':
        $p = \TuWhatsApp\Catalogo::buscar(db(), $lid, (int) ($_GET['id'] ?? 0));
        $ruta = $p && $p['foto_ruta'] ? \TuWhatsApp\Archivos::ruta((string) $p['foto_ruta']) : null;
        if ($ruta === null) {
            http_response_code(404);
            exit('No existe');
        }
        header('Content-Type: ' . (str_ends_with($ruta, '.png') ? 'image/png' : 'image/jpeg'));
        header('Content-Length: ' . filesize($ruta));
        header('Cache-Control: private, max-age=3600');
        readfile($ruta);
        exit;

    case 'cobros':
        if ($post) {
            \TuWhatsApp\Plux::guardar(db(), $linea, $_POST);   // primero: si las credenciales de Plux están mal, no se guarda nada
            $iva = \TuWhatsApp\Embudo::valor((string) ($_POST['iva_pct'] ?? '0'));
            if ($iva > 30) {
                throw new RuntimeException('El IVA no puede ser más de 30 %.');
            }
            $enlace = trim((string) ($_POST['pago_enlace'] ?? ''));
            if ($enlace !== '' && !preg_match('#^https://\S+$#', $enlace)) {
                throw new RuntimeException('El enlace de pago debe empezar con https://');
            }
            db()->prepare('UPDATE lineas SET negocio_ruc = ?, negocio_direccion = ?, iva_pct = ?, cotizacion_dias = ?, cotizacion_pie = ?, pago_transferencia = ?, pago_enlace = ?, payphone_store = ? WHERE id = ?')
                ->execute([mb_substr(trim((string) ($_POST['negocio_ruc'] ?? '')), 0, 20), mb_substr(trim((string) ($_POST['negocio_direccion'] ?? '')), 0, 200), $iva,
                           max(1, min(365, (int) ($_POST['cotizacion_dias'] ?? 15))), mb_substr(trim((string) ($_POST['cotizacion_pie'] ?? '')), 0, 1000),
                           mb_substr(trim((string) ($_POST['pago_transferencia'] ?? '')), 0, 1000), mb_substr($enlace, 0, 500),
                           mb_substr(trim((string) ($_POST['payphone_store'] ?? '')), 0, 80), $lid]);
            $tok = trim((string) ($_POST['payphone_token'] ?? ''));
            if (!empty($_POST['quitar_payphone'])) {
                db()->prepare("UPDATE lineas SET payphone_token = '' WHERE id = ?")->execute([$lid]);
            } elseif ($tok !== '') {
                db()->prepare('UPDATE lineas SET payphone_token = ? WHERE id = ?')->execute([\TuWhatsApp\Cifrado::cifrar($tok), $lid]);
            }
            $cobro = (string) ($_POST['cobro_tarjeta'] ?? '');
            db()->prepare('UPDATE lineas SET cobro_tarjeta = ? WHERE id = ?')->execute([in_array($cobro, ['payphone', 'plux'], true) ? $cobro : '', $lid]);
            aviso('Guardado.');
            redirigir('cobros');
        }
        vista('cobros', 'Cobros y cotizaciones', ['linea' => $linea, 'pluxAviso' => \TuWhatsApp\Plux::aviso(db(), $linea)]);

    case 'pedidos':
        $estado = (string) ($_GET['e'] ?? '');
        $buscar = trim((string) ($_GET['b'] ?? ''));
        vista('pedidos', 'Pedidos', ['linea' => $linea, 'estado' => $estado, 'buscar' => $buscar,
                                     'pedidos' => \TuWhatsApp\Pedidos::lista(db(), $lid, $estado, $buscar), 'cuentas' => \TuWhatsApp\Pedidos::cuentas(db(), $lid)]);

    case 'pedido':
    case 'cotizacion':
        $p = \TuWhatsApp\Pedidos::buscar(db(), $lid, (int) ($_GET['id'] ?? 0));
        if (!$p) {
            aviso('Ese pedido no existe.', 'error');
            redirigir('pedidos');
        }
        $pid = (int) $p['id'];
        if ($ruta === 'cotizacion') {
            $pdf = \TuWhatsApp\Cotizacion::pdf($linea, $p, \TuWhatsApp\Pedidos::items(db(), $pid));
            header('Content-Type: application/pdf');
            header('Content-Length: ' . strlen($pdf));
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(\TuWhatsApp\Cotizacion::nombreArchivo($p)));
            header('Cache-Control: no-store');
            echo $pdf;
            exit;
        }
        $cont = $p['contacto_id'] ? Contactos::buscar(db(), $lid, (int) $p['contacto_id']) : null;
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'cantidad') {
                \TuWhatsApp\Pedidos::cambiarCantidad(db(), $linea, $pid, (int) ($_POST['item'] ?? 0), (int) ($_POST['cantidad'] ?? 0));
                aviso('Cantidad cambiada.');
            } elseif ($accion === 'agregar') {
                if (!$p['contacto_id']) {
                    throw new RuntimeException('Este pedido no tiene cliente.');
                }
                if ($p['estado'] !== 'carrito') {
                    throw new RuntimeException('Solo se agregan productos mientras es carrito.');
                }
                \TuWhatsApp\Pedidos::agregar(db(), $linea, (int) $p['contacto_id'], (int) ($_POST['producto_id'] ?? 0), (int) ($_POST['cantidad'] ?? 1), 'chat', (int) usuario()['id']);
                aviso('Agregado.');
            } elseif ($accion === 'libre') {
                \TuWhatsApp\Pedidos::agregarLibre(db(), $linea, $pid, (string) ($_POST['nombre'] ?? ''), (string) ($_POST['precio'] ?? '0'));
                aviso('Agregado.');
            } elseif (in_array($accion, ['enviar_resumen', 'enviar_cotizacion'], true)) {
                if (!$cont) {
                    throw new RuntimeException('Este pedido no tiene un número de WhatsApp.');
                }
                if (!\TuWhatsApp\Pedidos::items(db(), $pid)) {
                    throw new RuntimeException('El pedido no tiene productos.');
                }
                aviso_envio($accion === 'enviar_resumen' ? enviar_resumen($linea, $cont, $p) : enviar_cotizacion($linea, $cont, $p),
                            $accion === 'enviar_resumen' ? 'Resumen enviado' : 'Cotización enviada');
            } elseif ($accion === 'estado') {
                $nuevo = (string) ($_POST['estado'] ?? '');
                $p = \TuWhatsApp\Pedidos::cambiarEstado(db(), $linea, $pid, $nuevo);
                if ($cont && $cont['tipo'] !== 'personal' && in_array($nuevo, ['pagado', 'enviado', 'entregado'], true)) {
                    \TuWhatsApp\Embudo::mover(db(), $lid, (int) $cont['id'], 'ganado', number_format((float) $p['total'], 2, '.', ''));
                }
                aviso('Pedido: ' . \TuWhatsApp\Pedidos::ESTADOS[$nuevo] . '.');
            } elseif ($accion === 'notas') {
                \TuWhatsApp\Pedidos::guardarNotas(db(), $lid, $pid, (string) ($_POST['notas'] ?? ''));
                aviso('Notas guardadas.');
            }
            redirigir('pedido', ['id' => $pid]);
        }
        vista('pedido', 'Pedido #' . $p['numero'], ['linea' => $linea, 'p' => $p, 'items' => \TuWhatsApp\Pedidos::items(db(), $pid),
            'productos' => \TuWhatsApp\Catalogo::lista(db(), $lid, true, '', 300), 'ventana' => $cont ? Gasto::ventanaAbierta($cont, new DateTimeImmutable()) : false]);

    case 'tufactura':   // Factura electrónica con TuFactura (extra «facturacion», apagado de fábrica)
        $tfActivo = \TuWhatsApp\FacturaTukan::activo(db(), $lid);
        $tf = \TuWhatsApp\FacturaTukan::enlace(db());
        if ($tfActivo && isset($_GET['pdf'])) {
            try {
                $pdf = $tf->pdf($lid, (int) $_GET['pdf']);
                $d = $tf->documento($lid, (int) $_GET['pdf']);
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="factura-' . preg_replace('/[^0-9-]/', '', (string) $d['numero']) . '.pdf"');
                header('Cache-Control: no-store');
                echo $pdf;
                exit;
            } catch (RuntimeException $ex) {
                aviso($ex->getMessage(), 'error');
                redirigir('tufactura');
            }
        }
        if ($post && $tfActivo) {
            $acc = (string) ($_POST['tf_accion'] ?? '');
            if (!es_admin() && in_array($acc, ['conectar', 'opciones', 'desconectar'], true)) {
                aviso('Solo el administrador de la cuenta conecta TuFactura.', 'error');
            } elseif ($r = $tf->atender($lid, $_POST, fn(string $id) => \TuWhatsApp\FacturaTukan::datos(db(), $lid, $id), \TuWhatsApp\FacturaTukan::ORIGEN)) {
                aviso($r[1], $r[0]);
            }
            if (ctype_digit((string) ($_GET['volver'] ?? ''))) {
                redirigir('pedido', ['id' => (int) $_GET['volver']]);
            }
            redirigir('tufactura');
        }
        vista('tufactura', 'Factura electrónica', ['linea' => $linea, 'html' => $tfActivo
            ? $tf->pantalla($lid, ['modulo' => true, 'csrf' => csrf_campo(), 'accion' => url('tufactura'), 'es_admin' => es_admin(), 'sin_compras' => en_app_tienda(),
                'pdf' => fn(int $id) => url('tufactura', ['pdf' => $id]), 'cobros' => \TuWhatsApp\FacturaTukan::cobros(db(), $lid), 'origen' => \TuWhatsApp\FacturaTukan::ORIGEN,
                'programa' => \TuWhatsApp\FacturaTukan::PROGRAMA])
            : '<section class="bloque tarjeta"><h2>🧾 Factura electrónica con TuFactura</h2><p><span class="chip">Próximamente</span></p>'
              . '<p>Pronto cada pedido pagado podrá salir como factura electrónica del SRI. TuFactura (facturación electrónica del SRI): Próximamente.</p></section>']);

    case 'flujos':
        if ($post) {
            $id = \TuWhatsApp\Flujos::crear(db(), $lid, (string) ($_POST['nombre'] ?? ''), (string) ($_POST['disparador'] ?? 'palabras'), (string) ($_POST['palabras'] ?? ''));
            aviso('Chatbot creado con un ejemplo. Cámbialo a tu gusto y enciéndelo.');
            redirigir('flujo', ['id' => $id]);
        }
        vista('flujos', 'Chatbots', ['linea' => $linea, 'flujos' => \TuWhatsApp\Flujos::lista(db(), $lid)]);

    case 'flujo':
        $f = \TuWhatsApp\Flujos::buscar(db(), $lid, (int) ($_GET['id'] ?? 0));
        if (!$f) {
            aviso('Ese chatbot no existe.', 'error');
            redirigir('flujos');
        }
        $camposF = \TuWhatsApp\Campos::lista(db(), $lid);
        $prueba = null;
        $entradas = '';
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? 'guardar');
            if ($accion === 'borrar') {
                \TuWhatsApp\Flujos::borrar(db(), $lid, (int) $f['id']);
                aviso('Chatbot borrado.');
                redirigir('flujos');
            }
            if ($accion === 'secreto_nuevo') {   // (29 nov 2026) secreto con el que se firman las llamadas web de este chatbot
                \TuWhatsApp\PasosAvanzados::secretoNuevo(db(), (int) $f['id']);
                aviso('Secreto nuevo. Recuerda ponerlo también en tu servidor.');
                redirigir('flujo', ['id' => $f['id']]);
            }
            if ($accion === 'probar') {
                $entradas = (string) ($_POST['entradas'] ?? '');
                $lineasEntrada = array_values(array_filter(array_map('trim', preg_split('/\R/', $entradas) ?: []), fn ($x) => $x !== ''));
                $prueba = $lineasEntrada ? \TuWhatsApp\Flujos::simular($f, $lineasEntrada, (string) $linea['nombre'], \TuWhatsApp\IdiomaCliente::valido((string) ($_POST['p_idioma'] ?? 'es'))) : [];
            } else {
                $datos = $_POST;
                if ($accion === 'agregar_paso') {
                    $datos = \TuWhatsApp\Flujos::conPasoNuevo($f, $datos, array_column($camposF, 'clave'));
                }
                // (23 nov 2026) archivo (PDF, foto o video) de cada paso: archivo_paso[id del paso]
                $nuevosArch = [];
                foreach ((array) ($_FILES['archivo_paso']['name'] ?? []) as $pid => $nom) {
                    if ((int) ($_FILES['archivo_paso']['error'][$pid] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || !preg_match('/^p\d{1,4}$/', (string) $pid)) {
                        continue;
                    }
                    try {
                        $a = \TuWhatsApp\Archivos::deSubida(['name' => $nom, 'tmp_name' => $_FILES['archivo_paso']['tmp_name'][$pid] ?? '',
                            'error' => $_FILES['archivo_paso']['error'][$pid] ?? UPLOAD_ERR_NO_FILE, 'size' => $_FILES['archivo_paso']['size'][$pid] ?? 0], (int) $linea['empresa_id']);
                        if (!in_array($a['tipo'], \TuWhatsApp\Flujos::TIPOS_ARCHIVO, true)) {
                            throw new RuntimeException('En un paso solo se puede adjuntar un PDF u otro documento, una foto o un video.');
                        }
                        $nuevosArch[(string) $pid] = $a;
                    } catch (RuntimeException $e) {
                        aviso('No se adjuntó el archivo: ' . $e->getMessage(), 'error');
                    }
                }
                \TuWhatsApp\PasosAvanzados::revisarPermiso((array) ($datos['paso'] ?? []), empresa_actual());
                \TuWhatsApp\Flujos::guardar(db(), $lid, (int) $f['id'], $datos, array_column($camposF, 'clave'), $nuevosArch);
                aviso($accion === 'agregar_paso' ? 'Paso agregado al final. El chatbot quedó apagado mientras lo completas: enciéndelo al guardar.' : 'Chatbot guardado.');
                if ($accion === 'traducir') {   // (23 nov 2026) 🌐 con el extra de IA: una sola llamada, queda editable
                    try {
                        \TuWhatsApp\Traducir::traducirFlujo(db(), $linea, \TuWhatsApp\Flujos::buscar(db(), $lid, (int) $f['id']));
                        aviso('Chatbot guardado y traducido a inglés, portugués, francés e italiano. Revisa las traducciones.');
                    } catch (RuntimeException $e) {
                        aviso('Chatbot guardado, pero no se pudo traducir: ' . $e->getMessage(), 'error');
                    }
                }
                redirigir('flujo', ['id' => $f['id']]);
            }
        }
        vista('flujo', $f['nombre'], ['linea' => $linea, 'f' => $f, 'pasos' => \TuWhatsApp\Flujos::pasos($f), 'campos' => $camposF, 'prueba' => $prueba, 'entradas' => $entradas]);

    case 'formularios':
    case 'formulario':
        require RAIZ . '/app/rutas_formularios.php';

    case 'equipo':
        $emp = empresa_actual();
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'reparto') {
                \TuWhatsApp\Reparto::guardar(db(), $linea, $_POST);
                aviso('Reparto guardado.');
            } elseif ($accion === 'persona') {
                \TuWhatsApp\Reparto::cambiarPersona(db(), (int) $emp['id'], (int) ($_POST['id'] ?? 0), (string) ($_POST['que'] ?? ''), ($_POST['valor'] ?? '') === '1');
                aviso('Cambiado.');
            } elseif ($accion === 'recibe') {
                $si = array_map('intval', (array) ($_POST['recibe'] ?? []));
                foreach (Empresas::usuarios(db(), (int) $emp['id']) as $u) {
                    \TuWhatsApp\Reparto::cambiarPersona(db(), (int) $emp['id'], (int) $u['id'], 'recibe_chats', in_array((int) $u['id'], $si, true));
                }
                aviso('Guardado.');
            } elseif ($accion === 'pasar') {
                $a = (string) ($_POST['a'] ?? '') === '' ? null : (int) $_POST['a'];
                $n = \TuWhatsApp\Reparto::pasarTodas(db(), $lid, (int) $emp['id'], (int) ($_POST['de'] ?? 0), $a);
                aviso($n === 1 ? '1 conversación pasada.' : $n . ' conversaciones pasadas.');
            }
            redirigir('equipo');
        }
        $st = db()->prepare('SELECT id, nombre, rol, disponible, recibe_chats FROM usuarios WHERE empresa_id = ? AND activo AND NOT super ORDER BY nombre');
        $st->execute([(int) $emp['id']]);
        vista('equipo', 'Equipo y reparto', ['linea' => Lineas::buscar(db(), $lid), 't' => \TuWhatsApp\Reparto::tablero(db(), $linea), 'equipo' => $st->fetchAll()]);

    case 'transcripcion':   // (29 nov 2026, módulo D) transcripción de notas de voz: estado, contador del mes y opciones por número
        $emp = empresa_actual();
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? 'guardar');
            if ($accion === 'reintentar') {
                if (\TuWhatsApp\Transcripcion::reencolar(db(), $linea, (int) ($_POST['mensaje'] ?? 0))) {
                    \TuWhatsApp\Transcripcion::procesarPendientes(db(), 1);
                    aviso('Listo: se volvió a transcribir el audio.');
                } else {
                    aviso('No se pudo transcribir ese audio ahora.', 'error');
                }
                $st = db()->prepare('SELECT contacto_id FROM mensajes WHERE id = ? AND linea_id = ?');
                $st->execute([(int) ($_POST['mensaje'] ?? 0), $lid]);
                $cidAtras = (int) $st->fetchColumn();
                $cidAtras ? redirigir('chat', ['c' => $cidAtras]) : redirigir('transcripcion');
            }
            if ($accion === 'tope' && es_super()) {   // solo el personal de Tukán cambia el tope de minutos de una cuenta
                $v = trim((string) ($_POST['tope_min'] ?? ''));
                db()->prepare('UPDATE empresas SET stt_tope_min = ? WHERE id = ?')->execute([$v === '' ? null : max(0, min(100000, (int) $v)), (int) $emp['id']]);
                aviso($v === '' ? 'El tope vuelve al de siempre del servidor.' : 'Tope de minutos guardado.');
                redirigir('transcripcion');
            }
            \TuWhatsApp\Transcripcion::guardarLinea(db(), $lid, !empty($_POST['stt_activo']), !empty($_POST['stt_alimenta']));
            aviso('Guardado.');
            redirigir('transcripcion');
        }
        $emp = \TuWhatsApp\Empresas::buscar(db(), (int) $emp['id']);
        vista('transcripcion', 'Transcripción de audios', ['linea' => \TuWhatsApp\Lineas::buscar(db(), $lid), 'estado' => \TuWhatsApp\Transcripcion::estado($emp),
            'uso' => \TuWhatsApp\Transcripcion::uso(db(), $emp), 'empresaX' => $emp]);

    case 'redes':   // (6 dic 2026, redes) Contenido para redes: plan de la semana con IA, imagen, aprobar y publicar. Ver src/Redes.php
        if (isset($_GET['imagen'])) {   // la imagen de una publicación (solo de esta cuenta); ?bajar=1 la descarga
            $pubImg = \TuWhatsApp\Redes::buscar(db(), $lid, (int) $_GET['imagen']);
            $rutaImg = $pubImg && $pubImg['imagen_ruta'] ? \TuWhatsApp\Archivos::ruta((string) $pubImg['imagen_ruta']) : null;
            if ($rutaImg === null) {
                http_response_code(404);
                exit('No existe');
            }
            header('Content-Type: image/jpeg');
            header('Content-Length: ' . filesize($rutaImg));
            header('Content-Disposition: ' . (!empty($_GET['bajar']) ? 'attachment' : 'inline') . '; filename="publicacion-' . (int) $pubImg['id'] . '.jpg"');
            header('Cache-Control: private, max-age=60');
            header('X-Content-Type-Options: nosniff');
            readfile($rutaImg);
            exit;
        }
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            $idPub = (int) ($_POST['id'] ?? 0);
            if (str_starts_with($accion, 'equipo_') && !\TuWhatsApp\RedesEquipo::activo($emp ?? \TuWhatsApp\Empresas::buscar(db(), (int) $linea['empresa_id']))) {
                throw new RuntimeException('El equipo de marketing no está incluido en tu plan (viene en Todo incluido + IA). Pídelo a Tukán.');
            }
            if ($accion === 'plan') {
                $r = \TuWhatsApp\Redes::planDeLaSemana(db(), $linea, (int) ($_POST['cantidad'] ?? \TuWhatsApp\Redes::PLAN_NORMAL));
                aviso('Listo: ' . count($r['ids']) . ' publicaciones en borrador. Revísalas, cámbialas si quieres y apruébalas.'
                      . ($r['descartadas'] > 0 ? ' (' . $r['descartadas'] . ' no servían y se descartaron.)' : ''));
            } elseif ($accion === 'idea') {
                \TuWhatsApp\Redes::desdeIdea(db(), $linea, (string) ($_POST['idea'] ?? ''));
                aviso('Listo: tu publicación quedó en borrador. Revísala y apruébala.');
            } elseif ($accion === 'mano') {
                $d = $_POST;
                $d['programada'] = trim((string) ($_POST['programada'] ?? '')) !== '' ? \TuWhatsApp\Redes::fecha((string) $_POST['programada'])->format('c') : null;
                \TuWhatsApp\Redes::crear(db(), $linea, $d, 'mano');
                aviso('Publicación creada en borrador.');
            } elseif ($accion === 'guardar') {
                \TuWhatsApp\Redes::editar(db(), $linea, $idPub, $_POST);
                aviso('Guardado. Si ya estaba aprobada, vuelve a aprobarla.');
            } elseif ($accion === 'imagen_subir') {
                $f = $_FILES['imagen'] ?? null;
                if (!is_array($f)) {
                    throw new RuntimeException('Elige una imagen.');
                }
                \TuWhatsApp\Redes::cambiarImagen(db(), $linea, $idPub, $f);
                aviso('Imagen cambiada. Si ya estaba aprobada, vuelve a aprobarla.');
            } elseif ($accion === 'imagen_hacer') {
                \TuWhatsApp\Redes::hacerImagen(db(), $linea, $idPub);
                aviso('Imagen nueva lista.');
            } elseif ($accion === 'aprobar') {
                $estado = \TuWhatsApp\Redes::aprobar(db(), $linea, $idPub, (string) ($_POST['programada'] ?? ''));
                aviso($estado === 'programada' ? 'Aprobada y programada: se publicará sola a la hora elegida.'
                    : 'Aprobada. Como no hay una hora con la conexión lista, descarga la imagen, copia el texto y publícala tú, o usa «Publicar ahora» si ya conectaste Facebook e Instagram.');
            } elseif ($accion === 'desaprobar') {
                \TuWhatsApp\Redes::desaprobar(db(), $linea, $idPub);
                aviso('Volvió a borrador.');
            } elseif ($accion === 'publicar') {
                $r = \TuWhatsApp\Redes::publicarAhora(db(), $linea, $idPub);
                aviso($r['ok'] ? 'Publicada.' : 'No se pudo publicar: ' . $r['error'], $r['ok'] ? 'ok' : 'error');
            } elseif ($accion === 'marcar_publicada') {
                \TuWhatsApp\Redes::marcarPublicada(db(), $linea, $idPub);
                aviso('Anotada como publicada.');
            } elseif ($accion === 'borrar') {
                \TuWhatsApp\Redes::borrar(db(), $linea, $idPub);
                aviso('Publicación borrada.');
            } elseif ($accion === 'conexion') {
                \TuWhatsApp\Redes::guardarConfig(db(), $lid, $_POST);
                aviso('Conexión guardada. Toca «Probar conexión».');
            } elseif ($accion === 'probar') {
                $r = \TuWhatsApp\Redes::probarConexion(db(), $lid);
                aviso($r['mensaje'], $r['ok'] ? 'ok' : 'error');
            } elseif ($accion === 'equipo_armar' || $accion === 'equipo_otra_vez') {   // (6 dic 2026) Equipo de marketing: armar la semana que viene
                $pidEq = (int) ($_POST['pagina_id'] ?? 0);
                $resEq = \TuWhatsApp\RedesEquipo::armarTodas(db(), $linea, null, $pidEq > 0 ? $pidEq : null, $accion === 'equipo_otra_vez');
                $frasesEq = [];
                $hayError = false;
                foreach ($resEq as $x) {
                    if (isset($x['error'])) {
                        $hayError = true;
                        $frasesEq[] = $x['pagina'] . ': ' . $x['error'];
                    } elseif (!empty($x['ya'])) {
                        $frasesEq[] = $x['pagina'] . ': ya estaba armada (si quieres rehacerla, toca «Armar otra vez»).';
                    } else {
                        $frasesEq[] = $x['pagina'] . ': ' . count($x['ids']) . ' publicaciones' . ($x['sola'] ? ' (aprobadas)' : ' en borrador') . '.' . ($x['aviso'] !== '' ? ' ' . $x['aviso'] : '');
                    }
                }
                aviso($resEq ? implode(' ', $frasesEq) : 'No hay páginas activas. Agrega una página abajo.', $hayError || !$resEq ? 'error' : 'ok');
            } elseif ($accion === 'equipo_aprobar') {
                $semEq = (string) ($_POST['semana'] ?? '');
                if (!preg_match('/^\d{4}-W\d{2}$/', $semEq)) {
                    throw new RuntimeException('No se entendió la semana.');
                }
                $r = \TuWhatsApp\RedesEquipo::aprobarSemana(db(), $linea, $semEq, null);
                $txtEq = $r['aprobadas'] . ' aprobadas, ' . $r['programadas'] . ' programadas para publicarse solas.';
                if ($r['aprobadas'] > $r['programadas']) {
                    $txtEq .= ' Las demás quedaron aprobadas pero sin conexión: descarga la imagen y publícalas tú.';
                }
                if ($r['fallas']) {
                    $txtEq .= ' No se pudieron aprobar: ' . implode('; ', $r['fallas']);
                }
                aviso($r['aprobadas'] === 0 && !$r['fallas'] ? 'No había nada por aprobar en esa semana.' : $txtEq, $r['fallas'] ? 'error' : 'ok');
            } elseif ($accion === 'equipo_pagina') {
                $pidEq = (int) ($_POST['id'] ?? 0);
                \TuWhatsApp\RedesEquipo::guardarPagina(db(), $lid, $_POST, $pidEq > 0 ? $pidEq : null);
                aviso($pidEq > 0 ? 'Página guardada.' : 'Página agregada. Ahora agrégale temas.');
            } elseif ($accion === 'equipo_pagina_borrar') {
                \TuWhatsApp\RedesEquipo::borrarPagina(db(), $lid, (int) ($_POST['id'] ?? 0));
                aviso('Página borrada.');
            } elseif ($accion === 'equipo_tema') {
                $tidEq = (int) ($_POST['id'] ?? 0);
                \TuWhatsApp\RedesEquipo::guardarTema(db(), $lid, (int) ($_POST['pagina_id'] ?? 0), $_POST, $tidEq > 0 ? $tidEq : null);
                aviso($tidEq > 0 ? 'Tema guardado.' : 'Tema agregado.');
            } elseif ($accion === 'equipo_sincronizar') {   // suma los programas o productos nuevos de la lista de la página
                $rs = \TuWhatsApp\RedesEquipo::sincronizar(db(), $linea, (int) ($_POST['id'] ?? 0));
                aviso(($rs['nuevos'] ? 'Se sumaron: ' . implode(', ', $rs['nuevos']) . '.' : 'No hay temas nuevos en la lista.')
                      . ($rs['saltados'] ? ' No se pudieron sumar: ' . implode('; ', $rs['saltados']) : ''), $rs['saltados'] ? 'error' : 'ok');
            } elseif ($accion === 'equipo_tema_borrar') {
                \TuWhatsApp\RedesEquipo::borrarTema(db(), $lid, (int) ($_POST['pagina_id'] ?? 0), (int) ($_POST['id'] ?? 0));
                aviso('Tema borrado.');
            }
            redirigir('redes');
        }
        $semEq = isset($_GET['semana']) && preg_match('/^\d{4}-W\d{2}$/', (string) $_GET['semana']) ? (string) $_GET['semana'] : \TuWhatsApp\RedesEquipo::semanaPendiente(db(), $lid);
        $paginasEq = \TuWhatsApp\RedesEquipo::paginas(db(), $lid);
        $temasEq = [];
        foreach ($paginasEq as $pgEq) {
            $temasEq[(int) $pgEq['id']] = \TuWhatsApp\RedesEquipo::temas(db(), (int) $pgEq['id'], false);
        }
        $pubsEq = \TuWhatsApp\RedesEquipo::deLaSemana(db(), $lid, $semEq);
        vista('redes', 'Redes', ['linea' => $linea, 'pubs' => \TuWhatsApp\Redes::listar(db(), $lid), 'cfg' => \TuWhatsApp\Redes::config(db(), $lid),
            'equipoActivo' => \TuWhatsApp\RedesEquipo::activo(\TuWhatsApp\Empresas::buscar(db(), (int) $linea['empresa_id'])),
            'semanaEq' => $semEq, 'paginasEq' => $paginasEq, 'temasEq' => $temasEq, 'pubsEq' => $pubsEq,
            'resumenEq' => $pubsEq ? \TuWhatsApp\RedesEquipo::resumen(db(), $lid, $semEq) : '',
            'iaActiva' => modulo('ia'), 'iaDisponible' => \TuWhatsApp\Asistente::disponible(), 'productos' => \TuWhatsApp\Catalogo::lista(db(), $lid, true, '', 300)]);

    case 'campos':
        if ($post) {
            if (($_POST['accion'] ?? '') === 'borrar') {
                \TuWhatsApp\Campos::borrar(db(), $lid, (int) ($_POST['id'] ?? 0));
                aviso('Campo borrado.');
            } else {
                \TuWhatsApp\Campos::guardar(db(), $lid, (string) ($_POST['nombre'] ?? ''), (string) ($_POST['tipo'] ?? 'texto'), (string) ($_POST['opciones'] ?? ''));
                aviso('Campo agregado. Ya aparece en cada chat, en "Datos y notas".');
            }
            redirigir('campos');
        }
        vista('campos', 'Campos personalizados', ['linea' => $linea, 'campos' => \TuWhatsApp\Campos::lista(db(), $lid)]);

    case 'tienda':
        if ($post) {
            \TuWhatsApp\Tiendas::guardar(db(), $linea, $_POST);
            aviso(($_POST['tienda_tipo'] ?? '') === '' ? 'Tienda desconectada.' : 'Guardado. Ahora pega la dirección de abajo en tu tienda.');
            redirigir('tienda');
        }
        $lt = Lineas::buscar(db(), $lid);
        $pl = Meta::deLinea($lt)->plantillas();
        $st = db()->prepare("SELECT p.*, c.nombre AS c_nombre, c.nombre_whatsapp AS c_nombre_whatsapp, c.telefono AS c_telefono FROM pedidos p
                             LEFT JOIN contactos c ON c.id = p.contacto_id WHERE p.linea_id = ? AND p.origen IN ('shopify', 'woocommerce') ORDER BY p.id DESC LIMIT 10");
        $st->execute([$lid]);
        vista('tienda', 'Tienda en línea', ['linea' => $lt, 'plantillas' => $pl['ok'] ? $pl['plantillas'] : [], 'errorMeta' => $pl['ok'] ? null : $pl['error'],
                                            'carritos' => \TuWhatsApp\Tiendas::carritos(db(), $lid), 'pedidosTienda' => $st->fetchAll()]);

    case 'app':
        $uidApp = (int) usuario()['id'];
        if ($post) {   // respaldo por correo: ajustes de la persona, correo de copia de la empresa, correo de prueba, quitar un dispositivo
            $accion = (string) ($_POST['accion'] ?? '');
            try {
                if ($accion === 'correo') {
                    \TuWhatsApp\AvisoCorreo::guardar(db(), $uidApp, (int) ($_POST['minutos'] ?? 5), (string) ($_POST['correo'] ?? ''));
                    aviso('Guardado.');
                } elseif ($accion === 'copia' && es_admin() && !cuenta_muestra(empresa_actual())) {
                    \TuWhatsApp\AvisoCorreo::guardarCopia(db(), (int) empresa_actual()['id'], (string) ($_POST['copia'] ?? ''), (int) ($_POST['copia_min'] ?? 15));
                    aviso('Guardado.');
                } elseif ($accion === 'correo_prueba' && !es_super() && cuenta_muestra(empresa_actual())) {
                    aviso('Cuenta de demostración: esto se puede ver, pero no se cambia.', 'info');
                } elseif ($accion === 'correo_prueba') {
                    $para = \TuWhatsApp\AvisoCorreo::prueba(db(), $uidApp, tukan_idioma_actual());
                    aviso(tukan_tr('Correo de prueba enviado a') . ' ' . $para . '. ' . tukan_tr('Si no lo ves, revisa la carpeta de spam (correo no deseado).'));
                } elseif ($accion === 'quitar_dispositivo') {
                    \TuWhatsApp\Push::quitarId(db(), $uidApp, (int) ($_POST['id'] ?? 0));
                    aviso('Ese dispositivo ya no recibe avisos.');
                } elseif ($accion === 'quitar_app') {   // (14 nov 2026) celular con la app (avisos nativos)
                    \TuWhatsApp\Fcm::quitarId(db(), $uidApp, (int) ($_POST['id'] ?? 0));
                    aviso('Ese celular ya no recibe avisos.');
                } elseif ($accion === 'fcm_activar') {   // volver a activar después de apagarlos (solo con la cookie firmada de la app)
                    $okSi = \TuWhatsApp\Fcm::reactivar(db(), $uidApp);
                    aviso($okSi ? 'Listo: te llegarán los avisos en este celular, como en WhatsApp.'
                        : 'Este celular todavía no está listo. Cierra la app Tukán Mensajes y vuelve a abrirla.', $okSi ? 'ok' : 'error');
                } elseif ($accion === 'fcm_apagar') {
                    \TuWhatsApp\Fcm::apagar(db(), $uidApp);
                    aviso('Listo: en este celular no te llegarán avisos de la app. Puedes activarlos aquí cuando quieras.');
                } elseif ($accion === 'fcm_prueba' && !es_super() && cuenta_muestra(empresa_actual())) {
                    aviso('Cuenta de demostración: esto se puede ver, pero no se cambia.', 'info');
                } elseif ($accion === 'fcm_prueba') {
                    $nApp = \TuWhatsApp\Fcm::prueba(db(), $uidApp);
                    aviso($nApp > 0 ? 'Aviso de prueba enviado a tu celular con la app.' : 'No se pudo mandar el aviso a la app. Cierra la app y vuelve a abrirla.', $nApp > 0 ? 'ok' : 'error');
                } elseif ($accion === 'tg_conectar') {   // avisos por Telegram: abre el bot con un código de un solo uso
                    $enlaceTg = \TuWhatsApp\Telegram::crearCodigo(db(), $uidApp);
                    header('Location: ' . $enlaceTg, true, 302);
                    exit;
                } elseif ($accion === 'tg_modo') {
                    \TuWhatsApp\Telegram::guardarModo(db(), $uidApp, (int) ($_POST['modo'] ?? -1));
                    aviso('Guardado.');
                } elseif ($accion === 'tg_prueba' && !es_super() && cuenta_muestra(empresa_actual())) {
                    aviso('Cuenta de demostración: esto se puede ver, pero no se cambia.', 'info');
                } elseif ($accion === 'tg_prueba') {
                    $okTg = \TuWhatsApp\Telegram::prueba(db(), $uidApp, tukan_idioma_actual());
                    aviso($okTg ? 'Aviso de prueba enviado a tu Telegram.' : 'No se pudo mandar el aviso a tu Telegram. Vuelve a conectarlo.', $okTg ? 'ok' : 'error');
                } elseif ($accion === 'tg_desconectar') {
                    \TuWhatsApp\Telegram::desvincular(db(), $uidApp);
                    aviso('Tu Telegram ya no recibe avisos.');
                }
            } catch (\RuntimeException $ex) {
                aviso(tukan_tr($ex->getMessage()), 'error');
            }
            redirigir('app');
        }
        vista('app', 'App en el celular', ['vapid' => \TuWhatsApp\Push::clavePublica(db()), 'suscripciones' => \TuWhatsApp\Push::cuantas(db(), $uidApp),
                                           'dispositivos' => \TuWhatsApp\Push::dispositivos(db(), $uidApp), 'ajustesCorreo' => \TuWhatsApp\AvisoCorreo::ajustes(db(), $uidApp),
                                           'correoModo' => \TuWhatsApp\Correo::modo(), 'empresaApp' => empresa_actual(),
                                           'telegram' => \TuWhatsApp\Telegram::estado(db(), $uidApp),
                                           'appNativa' => \TuWhatsApp\Fcm::dispositivos(db(), $uidApp), 'estadoFcm' => (string) ($GLOBALS['estado_fcm'] ?? 'sin_cookie'),
                                           'fcmListo' => \TuWhatsApp\Fcm::configurado(db())]);

    case 'push':   // el navegador activa, quita o prueba los avisos (JSON)
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!$post) {
            http_response_code(405);
            exit;
        }
        $d = json_decode((string) ($_POST['datos'] ?? ''), true) ?: [];
        $accion = (string) ($_POST['accion'] ?? '');
        try {
            if ($accion === 'suscribir') {
                \TuWhatsApp\Push::suscribir(db(), (int) usuario()['id'], $d, \TuWhatsApp\Push::describir((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), en_app_android()));
                $r = ['ok' => true, 'mensaje' => tukan_tr('Listo: te llegarán avisos en este celular.')];
            } elseif ($accion === 'quitar') {
                \TuWhatsApp\Push::quitar(db(), (int) usuario()['id'], (string) ($d['endpoint'] ?? ''));
                $r = ['ok' => true, 'mensaje' => tukan_tr('Avisos desactivados en este celular.')];
            } else {
                $n = \TuWhatsApp\Push::enviar(db(), [(int) usuario()['id']], ['titulo' => 'WhatsApp Tukán', 'texto' => tukan_tr('Así te llegarán los mensajes nuevos.'), 'url' => '/?r=bandeja', 'tag' => 'tuwa-prueba']);
                $r = ['ok' => $n > 0, 'mensaje' => $n > 0 ? tukan_tr('Aviso de prueba enviado.') : tukan_tr('No se pudo mandar el aviso. Vuelve a activar los avisos.')];
            }
        } catch (\RuntimeException $ex) {
            $r = ['ok' => false, 'mensaje' => tukan_tr($ex->getMessage())];
        }
        echo json_encode($r, JSON_UNESCAPED_UNICODE);
        exit;

    case 'llamada':   // llamadas de WhatsApp: lo que hace el navegador (JSON)
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $accion = (string) ($_REQUEST['accion'] ?? '');
        $uid = (int) usuario()['id'];
        $idL = (int) ($_REQUEST['id'] ?? 0);
        try {
            if ($accion === 'sonando') {
                $r = ['ok' => true, 'llamada' => !empty($linea['llamadas_activo']) ? \TuWhatsApp\Llamadas::sonando(db(), $lid) : null];
            } elseif ($accion === 'estado') {
                $l = \TuWhatsApp\Llamadas::buscar(db(), $lid, $idL);
                $r = $l ? ['ok' => true, 'estado' => $l['estado'], 'texto' => tukan_tr(\TuWhatsApp\Llamadas::ESTADOS[$l['estado']] ?? $l['estado']),
                           'respuesta' => $l['direccion'] === 'sale' ? (string) $l['sdp_respuesta'] : '', 'error' => (string) $l['error'],
                           'duracion' => $l['duracion'] !== null ? (int) $l['duracion'] : null]
                        : ['ok' => false, 'error' => tukan_tr('Esa llamada no existe.')];
            } elseif (!$post) {
                http_response_code(405);
                $r = ['ok' => false];
            } elseif ($accion === 'tomar') {
                $r = ['ok' => true] + \TuWhatsApp\Llamadas::tomar(db(), $lid, $idL, $uid);
            } elseif ($accion === 'contestar') {
                \TuWhatsApp\Llamadas::contestar(db(), $linea, $idL, $uid, (string) ($_POST['sdp'] ?? ''));
                $r = ['ok' => true];
            } elseif ($accion === 'aceptar') {
                \TuWhatsApp\Llamadas::aceptar(db(), $linea, $idL, $uid);
                $r = ['ok' => true];
            } elseif ($accion === 'rechazar') {
                \TuWhatsApp\Llamadas::rechazar(db(), $linea, $idL);
                $r = ['ok' => true];
            } elseif ($accion === 'colgar') {
                \TuWhatsApp\Llamadas::colgar(db(), $linea, $idL);
                $r = ['ok' => true];
            } elseif ($accion === 'llamar') {
                $cl = Contactos::buscar(db(), $lid, (int) ($_POST['c'] ?? 0));
                if (!$cl) {
                    throw new RuntimeException('Ese contacto no existe.');
                }
                $r = ['ok' => true, 'id' => \TuWhatsApp\Llamadas::llamar(db(), $linea, $cl, $uid, (string) ($_POST['sdp'] ?? ''))];
            } else {
                $r = ['ok' => false, 'error' => 'Acción desconocida.'];
            }
        } catch (RuntimeException $ex) {
            $r = ['ok' => false, 'error' => tukan_tr($ex->getMessage())];
        }
        echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;

    case 'llamar':   // ventanita de la llamada (sigue abierta aunque cambies de página en el panel)
        $lla = isset($_GET['id']) ? \TuWhatsApp\Llamadas::buscar(db(), $lid, (int) $_GET['id']) : null;
        $cl = isset($_GET['c']) ? Contactos::buscar(db(), $lid, (int) $_GET['c'])
            : ($lla && $lla['contacto_id'] !== null ? Contactos::buscar(db(), $lid, (int) $lla['contacto_id']) : null);
        if (!$lla && !$cl) {
            aviso('Esa llamada no existe.', 'error');
            redirigir('llamadas');
        }
        $titulo = $cl ? Contactos::nombre($cl) : 'Llamada';
        require RAIZ . '/app/vistas/llamar.php';
        exit;

    case 'llamadas':
        if ($post) {
            if (!es_admin()) {
                aviso('Solo el administrador de la cuenta puede cambiar eso.', 'error');
                redirigir('llamadas');
            }
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'encender' || $accion === 'apagar') {
                $r = \TuWhatsApp\Llamadas::encender(db(), $linea, $accion === 'encender');
                $r['ok'] ? aviso($accion === 'encender' ? 'Llamadas encendidas: tus clientes ya ven el botón de llamar.' : 'Llamadas apagadas.')
                         : aviso('Meta no dejó cambiarlo: ' . $r['error'], 'error');
            } else {
                $fuera = ($_POST['llamadas_fuera'] ?? '') === 'meta' ? 'meta' : 'mensaje';
                db()->prepare('UPDATE lineas SET llamadas_perdida = ?, llamadas_fuera = ?, llamadas_fuera_texto = ? WHERE id = ?')
                    ->execute([mb_substr(trim((string) ($_POST['llamadas_perdida'] ?? '')), 0, 1000), $fuera,
                               mb_substr(trim((string) ($_POST['llamadas_fuera_texto'] ?? '')), 0, 1000), $lid]);
                $nueva = Lineas::buscar(db(), $lid);
                if (!empty($nueva['llamadas_activo']) && $fuera !== \TuWhatsApp\Llamadas::modoFuera($linea)) {
                    $r = \TuWhatsApp\Llamadas::encender(db(), $nueva, true);   // Meta tiene que saber si bloquea o no fuera de horario
                    $r['ok'] ? aviso('Guardado.') : aviso('Se guardó, pero Meta no aceptó el cambio: ' . $r['error'], 'error');
                } else {
                    aviso('Guardado.');
                }
            }
            redirigir('llamadas');
        }
        vista('llamadas', 'Llamadas', ['linea' => $linea, 'llamadas' => \TuWhatsApp\Llamadas::lista(db(), $lid)]);

    case 'pendientes':
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'agregar') {
                Pendientes::agregar(db(), $lid, (string) ($_POST['telefono'] ?? ''), (string) ($_POST['nombre'] ?? ''), (string) ($_POST['texto'] ?? ''));
                aviso('Agregado a la lista.');
            } elseif (in_array($accion, ['enviado', 'descartado', 'pendiente'], true)) {
                Pendientes::marcar(db(), $lid, (int) ($_POST['id'] ?? 0), $accion);
                if (($_POST['ajax'] ?? '') === '1') {
                    header('Content-Type: application/json');
                    echo json_encode(['ok' => true]);
                    exit;
                }
            }
            redirigir('pendientes');
        }
        vista('pendientes', 'Pendientes', [
            'linea' => $linea, 'abiertos' => Pendientes::abiertos(db(), $lid), 'recientes' => Pendientes::recientes(db(), $lid),
        ]);

    case 'contactos':
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            if ($accion === 'agregar') {
                Contactos::guardar(db(), $lid, (string) ($_POST['telefono'] ?? ''), (string) ($_POST['nombre'] ?? ''), (string) ($_POST['tipo'] ?? 'cliente'));
                aviso('Contacto guardado.');
            } elseif ($accion === 'importar') {
                $tipo = (string) ($_POST['tipo'] ?? 'personal');
                $soloNuevos = !empty($_POST['solo_nuevos']);
                $archivo = $_FILES['archivo'] ?? null;
                if (is_array($archivo) && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
                        throw new RuntimeException('No se pudo subir el archivo (puede ser muy grande). Intenta otra vez.');
                    }
                    if ($archivo['size'] > 30 * 1024 * 1024) {
                        throw new RuntimeException('El archivo es muy grande (máximo 30 MB).');
                    }
                    $filas = \TuWhatsApp\LectorContactos::leer((string) file_get_contents($archivo['tmp_name']), (string) $archivo['name']);
                } elseif (trim((string) ($_POST['contenido'] ?? '')) !== '') {   // el archivo leído en el celular (sin fotos)
                    $filas = \TuWhatsApp\LectorContactos::leer((string) $_POST['contenido'], (string) ($_POST['nombre_archivo'] ?? ''));
                } else {
                    $filas = \TuWhatsApp\LectorContactos::texto((string) ($_POST['lista'] ?? ''));
                }
                if (!$filas) {
                    throw new RuntimeException('No se encontró ningún contacto con número. Revisa que el archivo sea de contactos (.vcf o .csv).');
                }
                $r = Contactos::importar(db(), $lid, $filas, $tipo, $soloNuevos, !empty($_POST['acepta_promos']) && $tipo !== 'personal');
                $msg = "Listo: {$r['nuevos']} nuevos como " . tipo_contacto($tipo) . ($r['cambiados'] ? ", {$r['cambiados']} actualizados" : '')
                     . ($r['iguales'] ? ", {$r['iguales']} ya estaban y no se tocaron" : '') . '.';
                if ($r['malos']) {
                    $msg .= ' ' . count($r['malos']) . ' no son celulares (fijos o incompletos), se saltaron'
                          . (count($r['malos']) <= 10 ? ': ' . implode(' · ', $r['malos']) : '') . '.';
                }
                aviso($msg, $r['nuevos'] + $r['cambiados'] > 0 ? 'ok' : 'info');
            } elseif ($accion === 'tipo') {
                Contactos::cambiarTipo(db(), $lid, (int) ($_POST['id'] ?? 0), (string) ($_POST['tipo'] ?? ''));
                aviso('Cambiado.');
            }
            redirigir('contactos', array_filter(['t' => $_GET['t'] ?? null, 'b' => $_GET['b'] ?? null, 'i' => $_GET['i'] ?? null]));
        }
        $tipo = (string) ($_GET['t'] ?? '');
        $buscar = trim((string) ($_GET['b'] ?? ''));
        $idiomaF = (string) ($_GET['i'] ?? '');
        vista('contactos', 'Contactos', [
            'linea' => $linea, 'tipo' => $tipo, 'buscar' => $buscar, 'idiomaF' => $idiomaF,
            'contactos' => Contactos::lista(db(), $lid, $tipo, $buscar, $idiomaF), 'cuenta' => Contactos::contar(db(), $lid),
            'porIdioma' => Contactos::porIdioma(db(), $lid),
        ]);

    case 'reglas':
        if ($post) {
            Lineas::guardarReglas(db(), $lid, $_POST);
            $nueva = Lineas::buscar(db(), $lid);
            $r = !empty($nueva['llamadas_activo']) ? \TuWhatsApp\Llamadas::encender(db(), $nueva, true) : ['ok' => true];   // el horario también vale para las llamadas
            $r['ok'] ? aviso('Reglas guardadas.') : aviso('Reglas guardadas, pero Meta no aceptó el horario de las llamadas: ' . $r['error'], 'error');
            if (!empty($_POST['traducir'])) {   // (23 nov 2026) 🌐 Traducir automáticamente (extra de IA): una sola llamada, queda editable
                try {
                    \TuWhatsApp\Traducir::traducirLinea(db(), $nueva);
                    aviso('Reglas guardadas y menú traducido a inglés, portugués, francés e italiano. Revisa las traducciones abajo.');
                } catch (RuntimeException $e) {
                    aviso('Reglas guardadas, pero no se pudo traducir: ' . $e->getMessage(), 'error');
                }
            }
            redirigir('reglas');
        }
        vista('reglas', 'Respuestas automáticas', ['linea' => $linea]);

    case 'gasto':
        if ($post) {
            if (($_POST['accion'] ?? '') === 'precios') {
                if (!es_super()) {
                    throw new RuntimeException('Los precios de Meta los actualiza Tukán.');
                }
                Gasto::guardarPrecios(db(), (array) ($_POST['precio'] ?? []));
                aviso('Precios guardados.');
            } else {
                Lineas::guardarTope(db(), $lid, (string) ($_POST['tope'] ?? ''), (string) ($_POST['aviso_pct'] ?? '80'));
                aviso('Tope guardado.');
            }
            redirigir('gasto');
        }
        vista('gasto', 'Gasto en Meta', ['linea' => $linea, 'resumen' => Gasto::resumen(db(), $linea), 'precios' => Gasto::precios(db())]);

    case 'lineas':
        vista('lineas', 'Números', ['lineas' => Lineas::todas(db(), (int) empresa_actual()['id']), 'empresa' => empresa_actual()]);

    case 'linea':
        $editar = isset($_GET['id']) ? Lineas::buscar(db(), (int) $_GET['id'], (int) empresa_actual()['id']) : null;
        if (isset($_GET['id']) && !$editar) {
            aviso('Ese número no existe en tu cuenta.', 'error');
            redirigir('lineas');
        }
        $prueba = null;
        if ($post) {
            if (($_POST['accion'] ?? '') === 'probar' && $editar) {
                $prueba = Meta::deLinea($editar)->probar();
            } elseif (($_POST['accion'] ?? '') === 'borrar_linea' && $editar && es_admin()) {
                if (empty($_POST['confirmo'])) {
                    throw new RuntimeException('Marca la casilla para confirmar que quieres quitar este número.');
                }
                $nombre = Lineas::borrar(db(), (int) $editar['id'], (int) empresa_actual()['id']);
                if ((int) ($_SESSION['linea_id'] ?? 0) === (int) $editar['id']) {
                    unset($_SESSION['linea_id']);
                }
                aviso('Número "' . $nombre . '" quitado de WhatsApp Tukán. En Meta sigue existiendo.');
                redirigir('lineas');
            } elseif (($_POST['accion'] ?? '') === 'registrar_api' && $editar && es_admin()) {
                $r = Registro::registrarManual(db(), $editar);
                if ($r['ok']) {
                    $_SESSION['pin_mostrar'] = $r['pin'];
                    aviso('Número registrado en la API de WhatsApp. Ya puede mandar y recibir mensajes y tener llamadas.');
                } else {
                    aviso('Meta no registró el número: ' . $r['error'], 'error');
                }
                redirigir('linea', ['id' => $editar['id']]);
            } elseif (in_array($_POST['accion'] ?? '', ['sync_contactos', 'sync_historial'], true) && $editar) {
                $cual = $_POST['accion'] === 'sync_contactos' ? 'contactos' : 'historial';
                $x = Registro::sincronizar(db(), $editar, $cual);
                aviso($x['ok'] ? 'Pedido a Meta: los ' . $cual . ' van llegando en unos minutos. Deja abierta la app WhatsApp Business en el celular.'
                               : 'No se pudo pedir los ' . $cual . ': ' . $x['error'], $x['ok'] ? 'ok' : 'error');
                redirigir('linea', ['id' => $editar['id']]);
            } else {
                $id = Lineas::guardarConexion(db(), $editar ? (int) $editar['id'] : null, $_POST, (int) empresa_actual()['id']);
                $_SESSION['linea_id'] = $id;
                $nueva = Lineas::buscar(db(), $id);
                $prueba = Meta::deLinea($nueva)->probar();
                aviso($prueba['ok'] ? 'Guardado y conectado con Meta: ' . $prueba['numero'] . ' (' . $prueba['nombre'] . ').'
                                    : 'Guardado, pero Meta no respondió bien: ' . $prueba['error'], $prueba['ok'] ? 'ok' : 'error');
                if ($prueba['ok']) {   // que Meta avise a este programa los mensajes que llegan a esa cuenta
                    $sus = Meta::deLinea($nueva)->suscribirApp();
                    if (!$sus['ok']) {
                        aviso('Meta todavía no avisará los mensajes que lleguen: ' . $sus['error'], 'error');
                    }
                }
                redirigir('linea', ['id' => $id]);
            }
        }
        $pinNuevo = $_SESSION['pin_mostrar'] ?? null;
        unset($_SESSION['pin_mostrar']);
        vista('linea', $editar ? 'Número: ' . $editar['nombre'] : 'Conectar número', ['editar' => $editar, 'prueba' => $prueba, 'pinNuevo' => $pinNuevo]);

    case 'voz':   // (6 dic 2026, voz) «Dímelo por voz»: órdenes por voz o texto con borrador para aprobar, historial y celulares del dueño
        $emp = empresa_actual();
        if ($post) {
            $accion = (string) ($_POST['accion'] ?? '');
            $uid = (int) usuario()['id'];
            if ($accion === 'celulares') {
                $n = \TuWhatsApp\Voz::guardarCelulares(db(), (int) $emp['id'], (string) ($_POST['celulares'] ?? ''));
                aviso($n ? 'Guardado: ' . count($n) . (count($n) === 1 ? ' celular del dueño.' : ' celulares del dueño.') : 'Sin celulares del dueño: las órdenes solo se dan desde el panel.');
                redirigir('voz');
            }
            if ($accion === 'aprobar' || $accion === 'cancelar') {
                $oid = (int) ($_POST['o'] ?? 0);
                if ($accion === 'aprobar') {
                    $r = \TuWhatsApp\Voz::aprobar(db(), $linea, $oid, $uid);
                    aviso($r['texto'], $r['ok'] ? 'ok' : 'error');
                } else {
                    aviso(\TuWhatsApp\Voz::cancelar(db(), $linea, $oid) ? 'Cancelado: no se mandó nada.' : 'Esa orden ya no se puede cancelar.', 'info');
                }
                redirigir('voz', ['o' => $oid]);
            }
            $f = $_FILES['archivo'] ?? null;
            if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                    throw new RuntimeException('No llegó la nota de voz. Vuelve a grabarla.');
                }
                $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);
                $o = \TuWhatsApp\Voz::ordenarAudio(db(), $linea, (string) $f['tmp_name'], $mime, $uid);
            } else {
                $o = \TuWhatsApp\Voz::ordenar(db(), $linea, (string) ($_POST['texto'] ?? ''), $uid);
            }
            redirigir('voz', ['o' => (int) $o['id']]);
        }
        \TuWhatsApp\Voz::caducar(db());
        vista('voz', 'Dímelo por voz', [
            'estado' => \TuWhatsApp\Voz::estado($emp), 'orden' => isset($_GET['o']) ? \TuWhatsApp\Voz::buscar(db(), $lid, (int) $_GET['o']) : null,
            'historial' => \TuWhatsApp\Voz::historial(db(), $lid), 'celulares' => \TuWhatsApp\Voz::celulares(db(), (int) $emp['id']),
            'conAudio' => \TuWhatsApp\Transcripcion::configurado(),
        ]);
    }
} catch (\PDOException $e) {
    error_log('tuwhatsapp: ' . $e);
    aviso('Error del servidor. Intenta de nuevo.', 'error');
    redirigir('bandeja');
} catch (\RuntimeException $e) {
    aviso($e->getMessage(), 'error');
    header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/'));
    exit;
}
