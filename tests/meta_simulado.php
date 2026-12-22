<?php
// Meta (Graph API) y Telegram de mentira para las pruebas. Uso: SIM_LOG=archivo php -S 127.0.0.1:8097 tests/meta_simulado.php
declare(strict_types=1);

$log = getenv('SIM_LOG') ?: sys_get_temp_dir() . '/tuwa_sim.log';
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$cuerpo = (string) file_get_contents('php://input');
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
file_put_contents($log, json_encode(['metodo' => $_SERVER['REQUEST_METHOD'], 'ruta' => $ruta, 'auth' => $auth, 'cuerpo' => json_decode($cuerpo, true) ?? $cuerpo, 't' => microtime(true)], JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');

function sale(int $c, array $d): never { http_response_code($c); echo json_encode($d); exit; }

// (6 dic 2026) Lista pública de programas (como tukansoftware.com/programas.json) para el Equipo de marketing
if ($ruta === '/programas.json') {
    sale(200, ['actualizado' => '2026-12-06', 'programas' => [
        ['nombre' => 'TuSalón', 'enlace' => 'https://tukansoftware.com/tusalon/', 'ficha' => 'Esto no debe cambiar el tema que ya existe: agenda y caja de salones.', 'frases' => ['No cambia'], 'hashtags' => '#TuSalon'],
        ['nombre' => 'TuVeterinaria', 'enlace' => 'https://tukansoftware.com/tuveterinaria/', 'ficha' => 'Para clínicas veterinarias: historia clínica de cada mascota, vacunas con recordatorio por WhatsApp, agenda y caja.',
         'frases' => ['La historia de cada mascota en un clic', 'Vacunas con recordatorio por WhatsApp'], 'hashtags' => '#TuVeterinaria #Veterinaria #Mascotas', 'demo' => true,
         'cierre' => '📲 Pide tu demo por WhatsApp: 098 366 2181'],
        ['nombre' => 'TuGuardería Infantil', 'enlace' => 'https://tukansoftware.com/tuguarderiainfantil/', 'ficha' => 'Para guarderías y centros infantiles: ingreso y salida de los niños, avisos a los padres y pagos al día.',
         'frases' => ['Los padres saben cómo está su niño'], 'hashtags' => '#TuGuarderiaInfantil'],
        ['nombre' => 'Programa Malo', 'enlace' => 'https://tukansoftware.com/malo/', 'ficha' => 'Un programa que regalamos gratis a todos los que escriban hoy mismo.', 'frases' => ['Gratis'], 'hashtags' => '#Gratis'],
        ['nombre' => 'Mensajes Sin Demo', 'enlace' => 'https://tukansoftware.com/sindemo/', 'ficha' => 'Un programa de mensajes que se une al WhatsApp del negocio, sin instalar nada.',
         'frases' => ['Tus mensajes en orden'], 'hashtags' => '#Mensajes', 'demo' => false, 'cierre' => '📲 WhatsApp: 098 366 2181'],
    ]]);
}
if ($ruta === '/programas_malo.json') {
    sale(200, ['esto' => 'no es una lista']);
}
// IA (Anthropic Messages API de mentira)
if ($ruta === '/v1/messages' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_SERVER['HTTP_X_API_KEY'] ?? '') === '' || ($_SERVER['HTTP_ANTHROPIC_VERSION'] ?? '') === '') {
        sale(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
    }
    $d = json_decode($cuerpo, true) ?: [];
    if (array_key_exists('temperature', $d)) {   // (23 nov 2026) como la API de verdad con los modelos 5.5
        sale(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => '`temperature` is deprecated for this model']]);
    }
    $sis = (string) ($d['system'] ?? '');
    if (str_contains($sis, 'TRADUCTOR_TUKAN_CHAT')) {   // traductor del chat: "[EN] texto" (el código del idioma de destino)
        $todo = (string) ($d['messages'][0]['content'] ?? '');
        if (is_array($d['messages'][0]['content'] ?? null)) {
            $todo = implode(' ', array_map(fn ($b) => (string) ($b['text'] ?? ''), $d['messages'][0]['content']));
        }
        $t = preg_match('/<texto[^>]*>(.*)<\/texto>/su', $todo, $mt) ? trim($mt[1]) : trim($todo);
        if (str_contains($t, 'ROMPER')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        if (str_contains($t, 'bgy') && (int) ($d['max_tokens'] ?? 0) < 2000) {   // (22 dic) kreyòl abreviado: con poco margen la IA real devolvía vacío
            sale(200, ['id' => 'msg_sim', 'type' => 'message', 'role' => 'assistant', 'content' => [], 'stop_reason' => 'max_tokens',
                       'model' => (string) ($d['model'] ?? ''), 'usage' => ['input_tokens' => 50, 'output_tokens' => (int) ($d['max_tokens'] ?? 0)]]);
        }
        preg_match('/\(código ([a-z]{2})\)/u', $sis, $mc);
        sale(200, ['id' => 'msg_tr', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '',
                   'content' => [['type' => 'text', 'text' => '[' . strtoupper($mc[1] ?? 'xx') . '] ' . $t]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 120, 'output_tokens' => 60]]);
    }
    if (str_contains($sis, 'VOZ_TUKAN')) {   // (6 dic 2026, voz) «Dímelo por voz»: la orden trae «JSON:{...}» = lo que contesta; BASURA = no es JSON; ROMPER = 529
        $todo = $d['messages'][0]['content'] ?? '';
        $todo = is_array($todo) ? implode("\n", array_map(fn ($x) => (string) ($x['text'] ?? ''), $todo)) : (string) $todo;
        $orden = preg_match('/<orden_del_dueno>\s*(.*?)\s*<\/orden_del_dueno>/su', $todo, $mo) ? $mo[1] : '';
        if (str_contains($orden, 'ROMPER')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        $txt = str_contains($orden, 'BASURA') ? 'esto no es json'
            : (preg_match('/JSON:(\{.*\})/su', $orden, $mj) ? $mj[1] : json_encode(['accion' => 'pregunta', 'pregunta' => $orden], JSON_UNESCAPED_UNICODE));
        sale(200, ['id' => 'msg_voz', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '', 'content' => [['type' => 'text', 'text' => $txt]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 900, 'output_tokens' => 120]]);
    }
    if (str_contains($sis, 'MARKETING_TUKAN')) {   // (6 dic 2026) Equipo de marketing: una publicación por [espacio:N]. En la ficha: ROMPER = 529,
        // PONER_PRECIO = el texto trae «$20», PONER_GRATIS = «gratis», PONER_TELEFONO = un teléfono, PONER_ENLACE = una web, SALTAR = no devuelve ese espacio
        $texto = $d['messages'][0]['content'] ?? '';
        $texto = is_array($texto) ? implode("\n", array_map(fn ($b) => (string) ($b['text'] ?? ''), $texto)) : (string) $texto;
        if (str_contains($texto, 'ROMPER')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        preg_match_all('/\[espacio:(\d+)\][^\n]*?tema: ([^·\n]+)·([^\n]*)/u', $texto, $me, PREG_SET_ORDER);
        $lista = [];
        foreach ($me as $e) {
            $resto = $e[3];
            if (str_contains($resto, 'SALTAR')) {
                continue;
            }
            $t = '¿Tu negocio todavía se maneja en cuadernos? Con ' . trim($e[2]) . ' tienes todo ordenado desde el celular, con recordatorios por WhatsApp y reportes claros. Escríbenos por WhatsApp y te lo mostramos funcionando en una demo. 🚀';
            $t .= str_contains($resto, 'PONER_PRECIO') ? ' Desde $20 al mes.' : '';
            $t .= str_contains($resto, 'PONER_GRATIS') ? ' ¡Pruébalo gratis!' : '';
            $t .= str_contains($resto, 'PONER_TELEFONO') ? ' Llama al 099 123 4567.' : '';
            $t .= str_contains($resto, 'PONER_ENLACE') ? ' Entra a www.ejemplo.com' : '';
            $lista[] = ['espacio' => (int) $e[1], 'texto' => $t, 'frase_imagen' => 'Ordena tu negocio con ' . trim($e[2]), 'hashtags' => ['#Emprendedores', '#Ecuador', '#Oferta']];
        }
        sale(200, ['id' => 'msg_mk', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '', 'content' => [['type' => 'text', 'text' => json_encode(['publicaciones' => $lista], JSON_UNESCAPED_UNICODE)]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 3000, 'output_tokens' => 1500]]);
    }
    if (str_contains($sis, 'REDES_TUKAN')) {   // (6 dic 2026, redes) plan de la semana o publicación desde una idea: JSON con publicaciones
        $texto = (string) ($d['messages'][0]['content'] ?? '');
        if (is_array($d['messages'][0]['content'] ?? null)) {
            $texto = implode("\n", array_map(fn ($b) => (string) ($b['text'] ?? ''), $d['messages'][0]['content']));
        }
        if (str_contains($texto, 'ROMPER')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        $resp = fn (string $t) => sale(200, ['id' => 'msg_r', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '', 'content' => [['type' => 'text', 'text' => $t]],
                                             'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 2500, 'output_tokens' => 900]]);
        if (str_contains($texto, 'RESPUESTA_BASURA')) {
            $resp('Lo siento, no puedo armar eso. {esto no es json');
        }
        preg_match('/Cantidad de publicaciones: (\d+)/', $texto, $mn);
        $n = (int) ($mn[1] ?? 5);
        preg_match_all('/\[producto:(\d+)\]/', $texto, $mp);
        $prods = array_map('intval', $mp[1]);
        $lista = [];
        for ($i = 0; $i < $n; $i++) {
            $hash = [];
            for ($h = 1; $h <= 8; $h++) {
                $hash[] = '#etiqueta' . $h;
            }
            $lista[] = ['dia' => date('Y-m-d', strtotime('+' . ($i + 1) . ' days')), 'hora' => $i % 2 ? '18:30' : '10:00', 'red' => ['facebook', 'instagram', 'ambas'][$i % 3],
                        'texto' => '¡Mira lo nuevo de esta semana! Escríbenos por WhatsApp y te contamos. (publicación ' . ($i + 1) . ')', 'hashtags' => $hash,
                        'producto_id' => $prods ? $prods[$i % count($prods)] : null, 'frase_imagen' => 'Novedad de la semana ' . ($i + 1)];
        }
        if (str_contains($texto, 'PRODUCTO_AJENO')) {   // la IA inventa un producto que no es de esta línea (y deja una buena)
            $lista[0]['producto_id'] = 999999;
            $lista[1]['producto_id'] = $prods ? $prods[0] : null;
        }
        if (str_contains($texto, 'LIMITES_IG')) {   // 40 hashtags; un texto que con 30 hashtags pasa de 2200 letras; y un texto que solo ya pasa de lo permitido
            $lista[0]['hashtags'] = array_map(fn ($x) => '#tag' . $x, range(1, 40));
            $lista[1]['texto'] = str_repeat('a', 1995);
            $lista[1]['red'] = 'instagram';
            $lista[1]['hashtags'] = array_map(fn ($x) => '#etiqueta_larga_' . $x, range(1, 30));
            $lista[2]['texto'] = str_repeat('b', 2300);
            $lista[2]['red'] = 'instagram';
        }
        if (preg_match('/<idea_del_dueno>\s*(.*?)\s*<\/idea_del_dueno>/su', $texto, $mi) && !empty($mi[1])) {
            $lista = [$lista[0]];
            $lista[0]['texto'] = 'Idea: ' . mb_substr($mi[1], 0, 200);
            $lista[0]['red'] = 'ambas';
        }
        $resp(json_encode(['publicaciones' => $lista], JSON_UNESCAPED_UNICODE));
    }
    if (str_contains($sis, 'COPILOTO_TUKAN')) {   // "Pregúntale a la IA": JSON según la pregunta, con ids que vienen en los datos
        $texto = (string) ($d['messages'][0]['content'] ?? '');
        if (is_array($d['messages'][0]['content'] ?? null)) {
            $texto = (string) json_encode($d['messages'][0]['content'], JSON_UNESCAPED_UNICODE);
        }
        preg_match_all('/\[id:(\d+)\]/', $texto, $mm);
        $pregunta = mb_strtolower((string) preg_replace('/^.*Pregunta: /su', '', $texto));
        $j = ['respuesta' => 'Esta semana te escribieron varias personas.', 'contactos' => [], 'etiqueta' => null, 'campania' => null];
        if (str_contains($pregunta, 'listos')) {
            $j = ['respuesta' => 'Estos clientes preguntaron precios y tienen carrito.', 'contactos' => array_merge(array_map(fn ($i) => ['id' => (int) $i, 'motivo' => 'Preguntó precios'], array_slice($mm[1], 0, 2)), [['id' => 999999, 'motivo' => 'inventado']]),
                  'etiqueta' => 'Listos para Comprar!', 'campania' => null];
        } elseif (str_contains($pregunta, 'campaña')) {
            $j = ['respuesta' => 'Te armé una campaña para reactivarlos.', 'contactos' => array_map(fn ($i) => ['id' => (int) $i, 'motivo' => 'No escribe hace tiempo'], array_slice($mm[1], 0, 3)),
                  'etiqueta' => 'reactivar', 'campania' => ['nombre' => 'Vuelve Pronto!', 'texto' => 'Hola {{1}}, te extrañamos. Esta semana tenemos novedades para ti.', 'categoria' => 'MARKETING']];
        } elseif (str_contains($pregunta, 'romper')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        sale(200, ['id' => 'msg_3', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '', 'content' => [['type' => 'text', 'text' => json_encode($j, JSON_UNESCAPED_UNICODE)]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 3000, 'output_tokens' => 300]]);
    }
    if (str_contains($sis, 'RESUMEN_DIARIO_TUKAN')) {
        sale(200, ['id' => 'msg_4', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '',
                   'content' => [['type' => 'text', 'text' => "Ayer fue un buen día.\nPara hoy:\n1. Contesta a los que esperan.\n2. Cobra los pendientes.\n3. Devuelve las llamadas perdidas."]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 2000, 'output_tokens' => 80]]);
    }
    if (str_contains($sis, 'TRADUCIR_TUKAN')) {   // traducción automática: "[EN] texto" (y palabras fijas por idioma)
        $todo = $d['messages'][0]['content'] ?? '';
        $todo = is_array($todo) ? implode("\n", array_map(fn ($x) => (string) ($x['text'] ?? ''), $todo)) : (string) $todo;
        $ini = strpos($todo, '{');
        $fin = strrpos($todo, '}');
        $fuente = $ini !== false && $fin !== false ? json_decode(substr($todo, $ini, $fin - $ini + 1), true) : null;
        if (!is_array($fuente) || str_contains($todo, 'ROMPER')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        $palabras = ['en' => 'price, how much', 'pt' => 'preço, quanto', 'fr' => 'prix, combien', 'it' => 'prezzo, quanto'];
        $j = [];
        foreach ($palabras as $l => $pal) {
            $trad = function ($v, $k = '') use (&$trad, $l, $pal) {
                if (is_array($v)) {
                    $r = [];
                    foreach ($v as $kk => $vv) {
                        $r[$kk] = $trad($vv, (string) $kk);
                    }
                    return $r;
                }
                return $k === 'palabras' ? $pal : ($v === '' ? '' : '[' . strtoupper($l) . '] ' . $v);
            };
            $j[$l] = $trad($fuente);
        }
        sale(200, ['id' => 'msg_5', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '',
                   'content' => [['type' => 'text', 'text' => json_encode($j, JSON_UNESCAPED_UNICODE)]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 800, 'output_tokens' => 900]]);
    }
    if (str_contains($sis, 'AGENTE_IA_TUKAN')) {   // agente con IA: contesta en JSON según lo último que dijo el cliente
        $todo = (string) json_encode($d['messages'] ?? [], JSON_UNESCAPED_UNICODE);
        if (str_contains($todo, 'ROMPER')) {
            sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
        }
        preg_match_all('/Cliente: ([^\\\\]*)/u', $todo, $mm);
        $ultimo = mb_strtolower(end($mm[1]) ?: '');
        preg_match('/\[(\d+)\]/', $sis, $pid);
        $j = ['respuesta' => '¡Hola! Con gusto te ayudo. ¿Qué buscas?', 'persona' => false, 'agregar' => [], 'confirmar' => false];
        if (str_contains($sis, 'IDIOMA DEL CLIENTE: English')) {   // (23 nov 2026) contesta en el idioma que le dice el sistema
            $j['respuesta'] = 'Hi! Happy to help. What are you looking for?';
        }
        if (str_contains($ultimo, 'persona') || str_contains($ultimo, 'reclamo')) {
            $j = ['respuesta' => 'Entiendo, en un momento te atiende una persona del equipo.', 'persona' => true, 'nota' => 'Quiere hablar con una persona del equipo.'];
        } elseif (str_contains($ultimo, 'quiero 2') && $pid) {
            $j = ['respuesta' => 'Listo, te agregué 2 al carrito.', 'persona' => false, 'agregar' => [['id' => (int) $pid[1], 'cantidad' => 2], ['id' => 999999, 'cantidad' => 1]], 'confirmar' => false];
        } elseif (str_contains($ultimo, 'confirmo')) {
            $j = ['respuesta' => '¡Perfecto! Te mando el resumen.', 'persona' => false, 'agregar' => [], 'confirmar' => true];
        } elseif (str_contains($ultimo, 'json malo')) {
            $j = null;
        }
        sale(200, ['id' => 'msg_2', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '',
                   'content' => [['type' => 'text', 'text' => $j === null ? 'no es json' : json_encode($j, JSON_UNESCAPED_UNICODE)]],
                   'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 1500, 'output_tokens' => 120]]);
    }
    $txt = str_contains($sis, 'resume') ? "Quiere el plan Pro.\nSiguiente paso: mandarle la cotización." : '¡Hola! El plan Pro cuesta $45 al mes. ¿Te lo activo?';
    if (str_contains((string) json_encode($d['messages'] ?? []), 'ROMPER')) {
        sale(529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
    }
    sale(200, ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => $d['model'] ?? '', 'content' => [['type' => 'text', 'text' => $txt]],
               'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 1000, 'output_tokens' => 200]]);
}
// (6 dic 2026, redes) Facebook e Instagram de mentira: probar conexión, foto de la página, contenedor de Instagram y publicar. Con token «VENCIDO» responde 190.
// (19 dic 2026, carrusel) Facebook: fotos sin publicar (published=false) + POST /{pagina}/feed con attached_media; Instagram: hijos con
// is_carousel_item y contenedor CAROUSEL con children.
if (preg_match('#^/v[\d.]+/(\d+)(/photos|/media|/media_publish|/feed)?$#', $ruta, $mr)) {
    $esFb = ($mr[2] ?? '') === '/photos';
    $esFeed = ($mr[2] ?? '') === '/feed' && $_SERVER['REQUEST_METHOD'] === 'POST';
    $esIgCarrusel = ($mr[2] ?? '') === '/media' && ($_POST['media_type'] ?? '') === 'CAROUSEL';
    $esIgMedia = ($mr[2] ?? '') === '/media' && isset($_POST['image_url']);
    $esIgPub = ($mr[2] ?? '') === '/media_publish' && $_SERVER['REQUEST_METHOD'] === 'POST';
    $esGet = ($mr[2] ?? '') === '' && $_SERVER['REQUEST_METHOD'] === 'GET' && in_array($_GET['fields'] ?? '', ['id,name', 'id,username', 'status_code'], true);
    if ($esFb || $esFeed || $esIgCarrusel || $esIgMedia || $esIgPub || $esGet) {
        if (str_contains($auth, 'VENCIDO')) {
            sale(401, ['error' => ['message' => 'Error validating access token: Session has expired', 'type' => 'OAuthException', 'code' => 190, 'error_subcode' => 463]]);
        }
        if (str_ends_with($mr[1], '0000')) {
            sale(400, ['error' => ['message' => 'Unsupported get request. Object with ID does not exist', 'type' => 'GraphMethodException', 'code' => 100, 'error_subcode' => 33]]);
        }
        $pie = (string) ($_POST['caption'] ?? '');
        if ($esGet) {
            if (($_GET['fields'] ?? '') === 'status_code') {
                sale(200, ['status_code' => 'FINISHED', 'id' => $mr[1]]);
            }
            sale(200, ($_GET['fields'] === 'id,name') ? ['id' => $mr[1], 'name' => 'Tienda de prueba'] : ['id' => $mr[1], 'username' => 'tienda_prueba']);
        }
        if ($esFb) {
            if (str_contains($pie, 'FALLAR_FB')) {
                sale(403, ['error' => ['message' => '(#200) The user hasn\'t authorized the application to perform this action', 'type' => 'OAuthException', 'code' => 200]]);
            }
            $f = $_FILES['source'] ?? null;
            file_put_contents($log, json_encode(['metodo' => 'FB_FOTO', 'ruta' => $ruta, 'auth' => $auth, 'post' => $_POST, 'archivo' => $f['name'] ?? '', 'bytes' => (int) ($f['size'] ?? 0)], JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
            $img = $f && is_uploaded_file($f['tmp_name']) ? @getimagesize($f['tmp_name']) : false;
            if (!$img || $img[2] !== IMAGETYPE_JPEG) {
                sale(400, ['error' => ['message' => 'Invalid image', 'type' => 'OAuthException', 'code' => 324]]);
            }
            if (($_POST['published'] ?? '') === 'false') {   // foto sin publicar (para un carrusel): solo devuelve su id, como Meta
                sale(200, ['id' => (string) random_int(9100000000, 9199999999)]);
            }
            sale(200, ['id' => 'foto_' . substr(md5($pie . microtime()), 0, 8), 'post_id' => $mr[1] . '_' . random_int(1000, 9999),
                       'ancho' => $img[0], 'alto' => $img[1]]);
        }
        if ($esFeed) {
            $msj = (string) ($_POST['message'] ?? '');
            $adj = $_POST['attached_media'] ?? null;
            file_put_contents($log, json_encode(['metodo' => 'FB_FEED', 'ruta' => $ruta, 'auth' => $auth, 'post' => $_POST], JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
            if (str_contains($msj, 'FALLAR_FB')) {
                sale(403, ['error' => ['message' => '(#200) The user hasn\'t authorized the application to perform this action', 'type' => 'OAuthException', 'code' => 200]]);
            }
            if (!is_array($adj) || count($adj) < 2 || count($adj) > 10) {
                sale(400, ['error' => ['message' => 'Invalid attached_media', 'type' => 'OAuthException', 'code' => 100]]);
            }
            foreach ($adj as $a) {
                $j = is_string($a) ? json_decode($a, true) : null;
                if (!is_array($j) || !preg_match('/^\d+$/', (string) ($j['media_fbid'] ?? ''))) {
                    sale(400, ['error' => ['message' => 'Invalid attached_media item', 'type' => 'OAuthException', 'code' => 100]]);
                }
            }
            sale(200, ['id' => $mr[1] . '_' . random_int(10000, 99999)]);
        }
        if ($esIgCarrusel) {
            if (str_contains($pie, 'FALLAR_IG')) {
                sale(400, ['error' => ['message' => 'The media could not be fetched from this URI', 'type' => 'OAuthException', 'code' => 9004, 'error_subcode' => 2207052]]);
            }
            $hijos = array_filter(explode(',', (string) ($_POST['children'] ?? '')));
            if (count($hijos) < 2 || count($hijos) > 10 || isset($_POST['image_url'])) {
                sale(400, ['error' => ['message' => 'Invalid children for carousel', 'type' => 'OAuthException', 'code' => 100]]);
            }
            sale(200, ['id' => (string) random_int(1790000000, 1799999999)]);
        }
        if ($esIgMedia) {
            if (str_contains($pie, 'FALLAR_IG')) {
                sale(400, ['error' => ['message' => 'The media could not be fetched from this URI', 'type' => 'OAuthException', 'code' => 9004, 'error_subcode' => 2207052]]);
            }
            if (str_contains($pie, 'LIMITE_IG')) {
                sale(400, ['error' => ['message' => 'Publishing limit reached', 'type' => 'OAuthException', 'code' => 9, 'error_subcode' => 2207042]]);
            }
            // Instagram baja la imagen de la dirección pública (aquí solo si es de esta misma máquina): tiene que ser un JPG cuadrado
            $u = (string) $_POST['image_url'];
            $host = (string) parse_url($u, PHP_URL_HOST);
            if (in_array($host, ['127.0.0.1', 'localhost'], true)) {
                $bytes = @file_get_contents($u, false, stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]));
                $img = $bytes ? @getimagesizefromstring($bytes) : false;
                if (!$img || $img[2] !== IMAGETYPE_JPEG || $img[0] !== 1080 || $img[1] !== 1080) {
                    sale(400, ['error' => ['message' => 'The media could not be fetched from this URI', 'type' => 'OAuthException', 'code' => 9004, 'error_subcode' => 2207052]]);
                }
            }
            sale(200, ['id' => (string) random_int(1790000000, 1799999999)]);   // contenedor de Instagram (un número)
        }
        if (empty($_POST['creation_id'])) {
            sale(400, ['error' => ['message' => 'Missing creation_id', 'code' => 100]]);
        }
        sale(200, ['id' => 'igpost_' . substr(md5((string) $_POST['creation_id']), 0, 8)]);
    }
}
// Payphone: link de cobro (responde la URL como texto)
if ($ruta === '/api/Links' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($auth !== 'Bearer payphone_bueno') {
        http_response_code(401);
        echo json_encode(['message' => 'Unauthorized', 'errorCode' => 401]);
        exit;
    }
    $d = json_decode($cuerpo, true) ?: [];
    if (($d['amount'] ?? 0) !== ($d['amountWithoutTax'] ?? 0) + ($d['amountWithTax'] ?? 0) + ($d['tax'] ?? 0)) {
        http_response_code(400);
        echo json_encode(['message' => 'El monto no cuadra', 'errorCode' => 3]);
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode('https://payp.page.link/SIM' . $d['amount']);
    exit;
}
// Servidor de avisos (Web Push) de mentira: guarda cabeceras y cuerpo cifrado
if (preg_match('#^/push/(ok|gone)/#', $ruta, $m)) {
    file_put_contents($log, json_encode(['metodo' => 'PUSH', 'ruta' => $ruta, 'vapid' => $auth, 'enc' => $_SERVER['HTTP_CONTENT_ENCODING'] ?? '',
                                         'ttl' => $_SERVER['HTTP_TTL'] ?? '', 'cuerpo64' => base64_encode($cuerpo)]) . "\n", FILE_APPEND | LOCK_EX);
    http_response_code($m[1] === 'ok' ? 201 : 410);
    exit;
}
// Otro programa que recibe los avisos (webhook de salida)
if ($ruta === '/aviso' || $ruta === '/aviso_malo') {
    file_put_contents($log, json_encode(['metodo' => 'AVISO', 'ruta' => $ruta, 'firma' => $_SERVER['HTTP_X_TUKAN_FIRMA'] ?? '', 'crudo' => $cuerpo, 'cuerpo' => json_decode($cuerpo, true)]) . "\n", FILE_APPEND | LOCK_EX);
    sale($ruta === '/aviso' ? 200 : 500, ['ok' => $ruta === '/aviso']);
}
if (preg_match('#^/bot[^/]+/sendMessage$#', $ruta)) {
    sale(200, ['ok' => true]);
}
if ($auth === 'Bearer token_malo_0000000000000000000') {
    sale(401, ['error' => ['message' => 'Invalid OAuth access token', 'code' => 190]]);
}
if (preg_match('#^/v[\d.]+/oauth/access_token$#', $ruta)) {   // botón QR: código -> token del negocio
    if (($_GET['client_secret'] ?? '') !== 'secreto_de_prueba' || ($_GET['client_id'] ?? '') === '') {
        sale(400, ['error' => ['message' => 'Error validating client secret', 'code' => 1]]);
    }
    if (str_starts_with((string) ($_GET['code'] ?? ''), 'codigo_vencido')) {
        sale(400, ['error' => ['message' => 'This authorization code has expired', 'code' => 100]]);
    }
    sale(200, ['access_token' => 'EAAGnegocio' . substr(md5((string) $_GET['code']), 0, 20), 'token_type' => 'bearer']);
}
if (preg_match('#^/v[\d.]+/debug_token$#', $ruta)) {   // botón QR: qué cuenta autorizó el token
    if (($_GET['access_token'] ?? '') !== '2592670637899782|secreto_de_prueba') {
        sale(400, ['error' => ['message' => 'Invalid app token', 'code' => 190]]);
    }
    sale(200, ['data' => ['is_valid' => true, 'granular_scopes' => [
        ['scope' => 'business_management', 'target_ids' => ['111']],
        ['scope' => 'whatsapp_business_management', 'target_ids' => ['600']],
    ]]]);
}
if (preg_match('#^/v[\d.]+/(\d+)/phone_numbers$#', $ruta, $m)) {
    $nums = [
        '500' => [['id' => '502', 'display_phone_number' => '+593 98 000 0502', 'is_on_biz_app' => false],
                  ['id' => '501', 'display_phone_number' => '+593 98 366 2181', 'verified_name' => 'Tukán Software', 'is_on_biz_app' => true]],
        '600' => [['id' => '601', 'display_phone_number' => '+593 99 640 8301', 'verified_name' => 'Tukán Software', 'is_on_biz_app' => true]],
        '700' => [['id' => '701', 'display_phone_number' => '+593 99 640 8302', 'is_on_biz_app' => false]],
    ];
    sale(200, ['data' => $nums[$m[1]] ?? []]);
}
if (preg_match('#^/v[\d.]+/(\d+)/subscribed_apps$#', $ruta, $m) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($m[1] === '998') {   // Diagnóstico: esta cuenta no deja suscribir
        sale(400, ['error' => ['message' => 'Permission denied', 'code' => 10]]);
    }
    @unlink($log . '.sin_suscribir.' . $m[1]);   // al suscribir, queda suscrita
    sale(200, ['success' => true]);
}
if (preg_match('#^/v[\d.]+/(\d+)/subscribed_apps$#', $ruta, $m) && $_SERVER['REQUEST_METHOD'] === 'GET') {   // Diagnóstico: ¿está suscrita la app?
    if ($m[1] === '999' || is_file($log . '.sin_suscribir.' . $m[1])) {
        sale(200, ['data' => []]);
    }
    sale(200, ['data' => [['whatsapp_business_api_data' => ['id' => '2592670637899782', 'name' => 'Tukán Mensajes', 'link' => 'https://www.facebook.com/games/?app_id=2592670637899782'], 'override_callback_uri' => '']]]);
}
if (preg_match('#^/v[\d.]+/(\d+)/subscriptions$#', $ruta, $m) && $_SERVER['REQUEST_METHOD'] === 'GET') {   // Diagnóstico: campos del webhook de la app (token de la app)
    if ($auth !== 'Bearer ' . $m[1] . '|secreto_de_prueba') {
        sale(400, ['error' => ['message' => 'Invalid app token', 'code' => 190]]);
    }
    $campos = is_file($log . '.campos') ? (json_decode((string) file_get_contents($log . '.campos'), true) ?: []) : ['messages', 'calls'];
    sale(200, ['data' => [['object' => 'whatsapp_business_account', 'callback_url' => 'https://whatsapp.ejemplo.com/webhook.php', 'active' => $campos !== [],
                           'fields' => array_map(fn ($c) => ['name' => $c, 'version' => 'v24.0'], $campos)]]]);
}
if (preg_match('#^/v[\d.]+/(\d+)/register$#', $ruta) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = json_decode($cuerpo, true);
    preg_match('/^\d{6}$/', (string) ($d['pin'] ?? '')) ? sale(200, ['success' => true]) : sale(400, ['error' => ['message' => 'PIN', 'code' => 100]]);
}
if (preg_match('#^/v[\d.]+/(\d+)/smb_app_data$#', $ruta, $m) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($m[1] === '666') {
        sale(400, ['error' => ['message' => 'Sync window expired', 'code' => 100]]);
    }
    sale(200, ['messaging_product' => 'whatsapp', 'request_id' => 'REQ' . bin2hex(random_bytes(4))]);
}
// Archivo de ejemplo de una plantilla (subida por partes de Meta): 1) pedir sesión, 2) mandar los bytes y recibir el "handle"
if (preg_match('#^/v[\d.]+/(\d+)/uploads$#', $ruta) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    ($_GET['file_length'] ?? '') !== '' && ($_GET['file_type'] ?? '') !== '' ? sale(200, ['id' => 'upload:SES' . random_int(1000, 9999)]) : sale(400, ['error' => ['message' => 'Falta file_length', 'code' => 100]]);
}
if (preg_match('#^/v[\d.]+/upload:SES\d+$#', $ruta) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    ($_SERVER['HTTP_FILE_OFFSET'] ?? '') === '0' && strlen($cuerpo) > 0 ? sale(200, ['h' => '4::EJEMPLO' . strlen($cuerpo)]) : sale(400, ['error' => ['message' => 'Sin bytes', 'code' => 100]]);
}
// Archivos: subir (multipart), pedir dirección y bajar bytes. Los ids de archivo de prueba empiezan con 777.
if (preg_match('#^/v[\d.]+/(\d+)/media$#', $ruta) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = $_FILES['file'] ?? null;
    if (!$f || ($_POST['messaging_product'] ?? '') !== 'whatsapp' || ($_POST['type'] ?? '') === '') {
        sale(400, ['error' => ['message' => 'Falta el archivo', 'code' => 100]]);
    }
    file_put_contents($log, json_encode(['metodo' => 'SUBIDO', 'ruta' => '/subido', 'subido' => ['nombre' => $f['name'], 'tipo' => $_POST['type'], 'bytes' => $f['size']]]) . "\n", FILE_APPEND | LOCK_EX);
    sale(200, ['id' => '777' . random_int(100000, 999999)]);
}
if (preg_match('#^/v[\d.]+/(777\d+)$#', $ruta, $m)) {
    if ($m[1] === '7770000') {
        sale(404, ['error' => ['message' => 'Media not found', 'code' => 100]]);
    }
    $sim = 'http://' . $_SERVER['HTTP_HOST'];
    sale(200, ['url' => $sim . '/descarga/' . $m[1], 'mime_type' => 'image/jpeg', 'file_size' => 4, 'id' => $m[1]]);
}
if (preg_match('#^/descarga/(777\d+)$#', $ruta, $m)) {
    if ($auth === '') {
        http_response_code(401);
        exit;
    }
    header('Content-Type: image/jpeg');
    echo "\xFF\xD8\xFF\xE0" . 'JPEGPRUEBA' . $m[1];
    exit;
}
// ---- Formularios de WhatsApp (Flows). Los ids de formulario empiezan con 888.
function flows_estado(): array { global $log; $f = $log . '.flows.json'; return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : []; }
function flows_guardar(array $x): void { global $log; file_put_contents($log . '.flows.json', json_encode($x)); }
function flows_errores(string $json): array
{
    $d = json_decode($json, true);
    if (!is_array($d)) {
        return [['error' => 'JSON_PARSING_ERROR', 'error_type' => 'JSON_PARSING_ERROR', 'message' => 'Unexpected token', 'line_start' => 1]];
    }
    $e = [];
    if (empty($d['version'])) { $e[] = ['error' => 'MISSING_PROPERTY', 'message' => 'Property version is required', 'line_start' => 1]; }
    $term = false;
    foreach ((array) ($d['screens'] ?? []) as $p) {
        if (!preg_match('/^[A-Za-z_]+$/', (string) ($p['id'] ?? ''))) { $e[] = ['error' => 'INVALID_PROPERTY_VALUE', 'message' => 'Screen id must be alphabetic', 'line_start' => 3]; }
        $term = $term || !empty($p['terminal']);
    }
    if (!$term) { $e[] = ['error' => 'INVALID_PROPERTY_VALUE', 'message' => 'A terminal screen is required', 'line_start' => 2]; }
    return $e;
}
if (preg_match('#^/simular/nfm_reply$#', $ruta)) {   // el "cliente" llena el formulario: devuelve el aviso (webhook) que mandaría Meta
    $d = json_decode($cuerpo, true) ?: [];
    $token = (string) ($d['token'] ?? '');
    if ($token === '') {   // el último formulario que se le mandó a ese teléfono
        foreach (file($log) ?: [] as $l) {
            $r = json_decode($l, true);
            if (($r['cuerpo']['to'] ?? '') === ($d['de'] ?? '') && ($r['cuerpo']['interactive']['type'] ?? '') === 'flow') {
                $token = (string) $r['cuerpo']['interactive']['action']['parameters']['flow_token'];
            }
        }
    }
    $resp = json_encode(['flow_token' => $token] + (array) ($d['respuestas'] ?? []), JSON_UNESCAPED_UNICODE);
    sale(200, ['object' => 'whatsapp_business_account', 'entry' => [['id' => '200', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => (string) ($d['phone_number_id'] ?? '400')],
        'contacts' => [['profile' => ['name' => 'Cliente'], 'wa_id' => $d['de']]],
        'messages' => [['from' => $d['de'], 'id' => 'wamid.NFM' . bin2hex(random_bytes(5)), 'timestamp' => (string) ($d['ts'] ?? time()), 'type' => 'interactive',
            'interactive' => ['type' => 'nfm_reply', 'nfm_reply' => ['response_json' => $d['crudo'] ?? $resp, 'body' => 'Sent', 'name' => 'flow']]]]]]]]]]);
}
if (preg_match('#^/v[\d.]+/(\d+)/flows$#', $ruta, $m)) {
    $todos = flows_estado();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = json_decode($cuerpo, true) ?: [];
        if (empty($d['name']) || empty($d['categories'])) { sale(400, ['error' => ['message' => 'Invalid parameter', 'code' => 100, 'error_user_msg' => 'Faltan el nombre o las categorías']]); }
        $id = '888' . random_int(10000, 99999);
        $json = (string) ($d['flow_json'] ?? '');
        $todos[$id] = ['id' => $id, 'waba' => $m[1], 'name' => $d['name'], 'status' => 'DRAFT', 'categories' => $d['categories'], 'json' => $json, 'errores' => $json !== '' ? flows_errores($json) : []];
        flows_guardar($todos);
        sale(200, ['id' => $id, 'success' => true, 'validation_errors' => $todos[$id]['errores']]);
    }
    $lista = [];
    foreach ($todos as $f) {
        if ($f['waba'] === $m[1]) { $lista[] = ['id' => $f['id'], 'name' => $f['name'], 'status' => $f['status'], 'categories' => $f['categories'], 'validation_errors' => $f['errores']]; }
    }
    sale(200, ['data' => $lista]);
}
if (preg_match('#^/v[\d.]+/(888\d+)(/assets|/publish|/deprecate)?$#', $ruta, $m)) {
    $todos = flows_estado();
    $id = $m[1];
    $acc = $m[2] ?? '';
    if (!isset($todos[$id])) { sale(400, ['error' => ['message' => 'Flow not found', 'code' => 100, 'error_user_msg' => 'No existe ese formulario']]); }
    $f = &$todos[$id];
    $metodo = $_SERVER['REQUEST_METHOD'];
    if ($acc === '/assets' && $metodo === 'POST') {
        if ($f['status'] !== 'DRAFT') { sale(400, ['error' => ['message' => 'Flow is not a draft', 'code' => 100, 'error_user_msg' => 'Solo se pueden editar borradores']]); }
        $json = isset($_FILES['file']['tmp_name']) ? (string) file_get_contents($_FILES['file']['tmp_name']) : '';
        $f['json'] = $json;
        $f['errores'] = flows_errores($json);
        flows_guardar($todos);
        sale(200, ['success' => true, 'validation_errors' => $f['errores']]);
    }
    if ($acc === '/assets') {
        sale(200, ['data' => [['name' => 'flow.json', 'asset_type' => 'FLOW_JSON', 'download_url' => 'http://' . $_SERVER['HTTP_HOST'] . '/flowjson/' . $id]]]);
    }
    if ($acc === '/publish') {
        if ($f['errores']) { sale(400, ['error' => ['message' => 'Flow has validation errors', 'code' => 100, 'error_user_msg' => 'El formulario tiene errores']]); }
        $f['status'] = 'PUBLISHED';
        flows_guardar($todos);
        sale(200, ['success' => true]);
    }
    if ($acc === '/deprecate') {
        if ($f['status'] !== 'PUBLISHED') { sale(400, ['error' => ['message' => 'Only published flows', 'code' => 100]]); }
        $f['status'] = 'DEPRECATED';
        flows_guardar($todos);
        sale(200, ['success' => true]);
    }
    if ($metodo === 'DELETE') {
        if ($f['status'] !== 'DRAFT') { sale(400, ['error' => ['message' => 'Only drafts', 'code' => 100, 'error_user_msg' => 'Solo se borran borradores']]); }
        unset($todos[$id]);
        flows_guardar($todos);
        sale(200, ['success' => true]);
    }
    sale(200, ['id' => $id, 'preview' => ['preview_url' => 'https://business.facebook.com/wa/manage/flows/' . $id . '/preview/?token=SIM', 'expires_at' => '2030-01-01T00:00:00+0000']]);
}
if (preg_match('#^/flowjson/(888\d+)$#', $ruta, $m)) {
    header('Content-Type: application/json');
    echo flows_estado()[$m[1]]['json'] ?? '{}';
    exit;
}
if (preg_match('#^/v[\d.]+/(\d+)/messages$#', $ruta, $m) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = json_decode($cuerpo, true);
    if (($d['status'] ?? '') === 'read') {
        sale(200, ['success' => true]);
    }
    if (($d['interactive']['type'] ?? '') === 'flow') {   // mensaje que abre un formulario
        $pa = $d['interactive']['action']['parameters'] ?? [];
        $fl = flows_estado()[(string) ($pa['flow_id'] ?? '')] ?? null;
        if (!$fl || empty($pa['flow_token']) || empty($pa['flow_cta']) || mb_strlen((string) $pa['flow_cta']) > 30 || empty($pa['flow_action_payload']['screen'])) {
            sale(400, ['error' => ['message' => 'Parameter value is not valid', 'code' => 131009]]);
        }
        if ($fl['status'] === 'DRAFT' && ($pa['mode'] ?? '') !== 'draft') {
            sale(400, ['error' => ['message' => 'Flow is in draft mode', 'code' => 131009]]);
        }
    }
    if (str_ends_with((string) ($d['to'] ?? ''), '0000')) {
        sale(400, ['error' => ['message' => 'Recipient not on WhatsApp', 'code' => 131026]]);
    }
    if (str_ends_with((string) ($d['to'] ?? ''), '4747')) {
        sale(400, ['error' => ['message' => 'Re-engagement message', 'code' => 131047]]);
    }
    if (str_ends_with((string) ($d['to'] ?? ''), '7878')) {   // Diagnóstico (números que terminan en 7878): falla la primera vez (Meta saturado) y la segunda sale bien
        $marca = $log . '.una_vez.' . $d['to'];
        if (!is_file($marca)) {
            file_put_contents($marca, '1');
            sale(503, ['error' => ['message' => 'Service unavailable', 'code' => 131016]]);
        }
    }
    if (str_ends_with((string) ($d['to'] ?? ''), '5151')) {   // Diagnóstico: error que no está en nuestra lista
        sale(400, ['error' => ['message' => 'Rarísimo', 'code' => 999777, 'error_data' => ['details' => 'Detalle raro de Meta']]]);
    }
    sale(200, ['messaging_product' => 'whatsapp', 'contacts' => [['input' => $d['to'], 'wa_id' => $d['to']]], 'messages' => [['id' => 'wamid.SIM' . bin2hex(random_bytes(6))]]]);
}
if (preg_match('#^/v[\d.]+/(\d+)/calls$#', $ruta) && $_SERVER['REQUEST_METHOD'] === 'POST') {   // llamadas
    $d = json_decode($cuerpo, true) ?: [];
    if (($d['action'] ?? '') === 'connect') {
        if (str_ends_with((string) ($d['to'] ?? ''), '6006')) {
            sale(400, ['error' => ['message' => 'No call permission', 'code' => 138006]]);
        }
        sale(200, ['messaging_product' => 'whatsapp', 'calls' => [['id' => 'wacid.SIM' . bin2hex(random_bytes(5))]]]);
    }
    if (in_array($d['action'] ?? '', ['pre_accept', 'accept'], true) && !str_contains((string) ($d['session']['sdp'] ?? ''), 'm=audio')) {
        sale(400, ['error' => ['message' => 'Invalid SDP', 'code' => 100]]);
    }
    sale(200, ['messaging_product' => 'whatsapp', 'success' => true]);
}
if (preg_match('#^/v[\d.]+/(\d+)/settings$#', $ruta) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = json_decode($cuerpo, true) ?: [];
    if (($d['calling']['status'] ?? '') === 'ENABLED' && str_starts_with($ruta, '/v24.0/555')) {
        sale(400, ['error' => ['message' => 'Calling not available', 'code' => 100, 'error_user_msg' => 'El número necesita un límite de 2000 mensajes']]);
    }
    sale(200, ['success' => true]);
}
if (preg_match('#^/v[\d.]+/(\d+)/message_templates$#', $ruta)) {
    $archivo = $log . '.plantillas.json';
    $creadas = is_file($archivo) ? (json_decode((string) file_get_contents($archivo), true) ?: []) : [];
    $fijas = [
        ['id' => '1', 'name' => 'recordatorio_pago', 'language' => 'es', 'status' => 'APPROVED', 'category' => 'UTILITY',
         'components' => [['type' => 'BODY', 'text' => 'Hola {{1}}, tu plan vence el {{2}}.']]],
        ['id' => '2', 'name' => 'promo_octubre', 'language' => 'es', 'status' => 'APPROVED', 'category' => 'MARKETING',
         'components' => [['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Oferta'], ['type' => 'BODY', 'text' => 'Este mes tenemos descuento en TuSalón.'],
                          ['type' => 'FOOTER', 'text' => 'Tukán'], ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Me interesa']]]]],
        ['id' => '3', 'name' => 'en_revision', 'language' => 'es', 'status' => 'PENDING', 'category' => 'MARKETING',
         'components' => [['type' => 'BODY', 'text' => 'No debe salir']]],
        ['id' => '4', 'name' => 'rechazada_vieja', 'language' => 'es', 'status' => 'REJECTED', 'category' => 'MARKETING', 'rejected_reason' => 'PROMOTIONAL',
         'components' => [['type' => 'BODY', 'text' => 'Gana dinero fácil']]],
    ];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = json_decode($cuerpo, true) ?: [];
        foreach (array_merge($fijas, $creadas) as $p) {
            if ($p['name'] === ($d['name'] ?? '') && $p['language'] === ($d['language'] ?? '')) {
                sale(400, ['error' => ['message' => 'Invalid parameter', 'code' => 100, 'error_subcode' => 2388024]]);
            }
        }
        if (empty($d['name']) || empty($d['category']) || empty($d['components'])) {
            sale(400, ['error' => ['message' => 'Invalid parameter', 'code' => 100, 'error_user_msg' => 'Faltan datos']]);
        }
        $nueva = ['id' => (string) random_int(1000, 9999), 'name' => $d['name'], 'language' => $d['language'], 'category' => $d['category'],
                  'status' => str_starts_with($d['name'], 'auto_') ? 'APPROVED' : 'PENDING', 'components' => $d['components']];
        $creadas[] = $nueva;
        file_put_contents($archivo, json_encode($creadas));
        sale(200, ['id' => $nueva['id'], 'status' => $nueva['status'], 'category' => $d['category']]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        $nombre = (string) ($_GET['name'] ?? '');
        $antes = count($creadas);
        $creadas = array_values(array_filter($creadas, fn ($p) => $p['name'] !== $nombre));
        if ($antes === count($creadas) && !in_array($nombre, array_column($fijas, 'name'), true)) {
            sale(400, ['error' => ['message' => 'Template not found', 'code' => 100, 'error_user_msg' => 'No existe esa plantilla']]);
        }
        file_put_contents($archivo, json_encode($creadas));
        sale(200, ['success' => true]);
    }
    sale(200, ['data' => array_merge($fijas, $creadas)]);
}
if (preg_match('#^/v[\d.]+/(\d+)$#', $ruta, $m)) {
    if (($m[1] ?? '') === '401') {   // chip nuevo (otro número)
        sale(200, ['display_phone_number' => '+593 98 000 0401', 'verified_name' => 'Chip nuevo', 'is_on_biz_app' => false, 'id' => '401']);
    }
    if (($m[1] ?? '') === '402') {   // Boutique Mía, que pasó de la app del celular a "solo API"
        sale(200, ['display_phone_number' => '+593 99 640 1111', 'verified_name' => 'Boutique Mía', 'is_on_biz_app' => false, 'id' => '402']);
    }
    if (($m[1] ?? '') === '4001') {   // Diagnóstico: número con mala calidad
        sale(200, ['display_phone_number' => '+593 98 000 4001', 'verified_name' => 'Calidad baja', 'quality_rating' => 'RED', 'status' => 'FLAGGED', 'id' => '4001']);
    }
    sale(200, ['display_phone_number' => '+593 98 366 2181', 'verified_name' => 'Tukán Software', 'quality_rating' => 'GREEN', 'status' => 'CONNECTED', 'messaging_limit_tier' => 'TIER_1K', 'id' => $m[1] ?? '']);
}
sale(404, ['error' => ['message' => 'ruta desconocida ' . $ruta, 'code' => 100]]);
