<?php
declare(strict_types=1);

/*
 * TUKÁN AVISOS — pieza compartida de todos los programas Tukán (como tukan_idiomas.php, tukan_ia.php y tukan_apis.php).
 * Original: tukan-central/compartido/tukan_avisos.php. Cada programa guarda una COPIA SIN CAMBIOS. Guía: compartido/LEEME_AVISOS.md.
 *
 * Qué hace: muestra a los ADMINISTRADORES del programa los avisos que Dimitry escribe en el Panel Tukán Central
 * (Más → Avisos de Tukán → Enviar aviso):
 *   - al entrar, una VENTANA al centro con «Entendido» y «No mostrar más» (máximo UNA ventana por día por administrador;
 *     los urgentes salen siempre y solo tienen «Ya lo leí»),
 *   - recordatorios como FRANJA arriba de la página,
 *   - la CAMPANITA 🔔 con los no leídos (y todos los avisos vigentes al abrirla).
 * Seguridad: pide los avisos al Panel con un token v2 firmado con el secreto que ya comparten (TUKAN_CENTRAL_SECRET) y solo
 * acepta respuestas FIRMADAS por el Panel (X-Tukan-Firma, HMAC-SHA256 con ese mismo secreto) que traen su propio nonce.
 * Si el Panel no contesta (espera corta: 3 s), el programa sigue normal con la copia guardada (caché de 5 minutos;
 * la copia vieja sirve hasta 7 días) y lo que hagan los administradores se guarda y se manda después.
 * No necesita tablas: guarda todo en archivos (carpeta de caché). No necesita composer. PHP 8.1+ con curl.
 *
 * Uso en un programa:
 *   1) Al arrancar, DESPUÉS de saber quién entró y ANTES de imprimir nada:
 *        require_once __DIR__ . '/tukan_avisos.php';
 *        tukan_avisos_iniciar([
 *            'activo'   => fn () => modulo_activo('avisos'),          // (opcional) interruptor del módulo en este programa
 *            'es_admin' => fn () => ($usuario['rol'] ?? '') === 'admin', // OBLIGATORIO: solo administradores
 *            'admin'    => fn () => ['id' => $usuario['id'], 'nombre' => $usuario['nombre']],
 *            'cliente'  => fn () => $negocio['id'] ?? '',             // id del cliente (el mismo que ve el Panel); '' si es de una sola empresa
 *            'plan'     => fn () => $negocio['plan'] ?? '',           // (opcional) plan del cliente
 *            'nonce'    => fn () => $cspNonce,                        // (opcional) si el programa usa CSP con nonce
 *        ]);
 *   2) En el diseño de las páginas (layout), antes de </body>:   <?= tukan_avisos_html() ?>
 *      (opcional) la campanita dentro de la barra de arriba:     <?= tukan_avisos_campanita() ?>
 * Configuración: TUKAN_CENTRAL_ID, TUKAN_CENTRAL_SECRET y TUKAN_CENTRAL_URL (las mismas del conector del Panel; también
 * se pueden pasar como 'id', 'secreto', 'url'). TUKAN_AVISOS=0 apaga los avisos en este servidor.
 * Textos de la pantalla: en español; si el programa usa tukan_idiomas.php salen en el idioma elegido (diccionario del
 * programa y, si falta, el de esta pieza). Si el programa tiene su propia función de traducir: 't' => fn ($s) => t($s).
 * Probar desde la consola:  php tukan_avisos.php probar   (con las variables TUKAN_CENTRAL_* del programa)
 *
 * Versión 1 (2026-12-05). Si cambias este archivo en el Panel Tukán Central, copia la versión nueva a cada programa.
 */

if (!function_exists('tukan_avisos_config')) {

    define('TUKAN_AVISOS_VERSION', '1');

    /** Configuración (ver arriba). Con $c la cambia; sin $c la devuelve. */
    function tukan_avisos_config(?array $c = null): array
    {
        static $cfg = [
            'id' => null, 'secreto' => null, 'url' => null, 'programa' => null,
            'activo' => true, 'es_admin' => null, 'admin' => null, 'cliente' => null, 'plan' => null,
            'nonce' => null, 't' => null, 'cache' => null, 'timeout' => 3, 'ttl' => 300, 'reintento' => 60,
            'url_evento' => null, 'campanita_flotante' => true,
        ];
        if ($c !== null) {
            $cfg = array_merge($cfg, $c);
            $GLOBALS['__tukan_avisos_estado'] = null;
        }
        return $cfg;
    }

    /** Configura y atiende los clics de la ventana/campanita (pedidos POST a ?tukan_avisos=evento). Llamar antes de imprimir. */
    function tukan_avisos_iniciar(array $c = []): void
    {
        tukan_avisos_config($c);
        tukan_avisos_atender();
    }

    function tukan_avisos_valor(string $k): string
    {
        $cfg = tukan_avisos_config();
        $env = ['id' => 'TUKAN_CENTRAL_ID', 'secreto' => 'TUKAN_CENTRAL_SECRET', 'url' => 'TUKAN_CENTRAL_URL'][$k] ?? null;
        $v = $cfg[$k] ?? null;
        if (($v === null || $v === '') && $env !== null) $v = getenv($env) ?: ($_ENV[$env] ?? ($_SERVER[$env] ?? ''));
        return trim((string) $v);
    }

    /** Llama a una función de la configuración sin que un error del programa rompa la página. */
    function tukan_avisos_llamar(string $k, mixed $defecto = null): mixed
    {
        $f = tukan_avisos_config()[$k] ?? null;
        if (!is_callable($f)) return $f ?? $defecto;
        try {
            return $f();
        } catch (\Throwable $e) {
            error_log('Tukan avisos: la funcion «' . $k . '» fallo: ' . $e->getMessage());
            return $defecto;
        }
    }

    /** ¿Está todo para pedir avisos? (conector configurado y no apagado en el servidor). */
    function tukan_avisos_configurado(): bool
    {
        $apagado = getenv('TUKAN_AVISOS');
        $apagado = strtolower(trim($apagado === false ? (string) ($_ENV['TUKAN_AVISOS'] ?? ($_SERVER['TUKAN_AVISOS'] ?? '')) : $apagado));
        if (in_array($apagado, ['0', 'no', 'off', 'false'], true)) return false;
        return (bool) preg_match('/^[a-z0-9_-]{2,40}$/', tukan_avisos_valor('id'))
            && strlen(tukan_avisos_valor('secreto')) >= 32
            && (bool) preg_match('#^https?://[^\s"\'<>]+$#i', tukan_avisos_valor('url'));
    }

    /** Quién está viendo la página, o null si no es administrador / el módulo está apagado. */
    function tukan_avisos_quien(): ?array
    {
        if (!tukan_avisos_configurado()) return null;
        if (!tukan_avisos_llamar('activo', false)) return null;
        if (tukan_avisos_llamar('es_admin', false) !== true) return null;   // sin la función: nadie (solo administradores)
        $a = tukan_avisos_llamar('admin', null);
        $id = is_array($a) ? trim((string) ($a['id'] ?? '')) : trim((string) $a);
        if ($id === '') return null;
        $cliente = trim((string) tukan_avisos_llamar('cliente', ''));
        if ($cliente !== '' && !preg_match('/^[A-Za-z0-9_.:@-]{1,80}$/', $cliente)) $cliente = substr(hash('sha256', $cliente), 0, 40);
        return [
            'admin' => mb_substr($id, 0, 80), 'nombre' => mb_substr(is_array($a) ? trim((string) ($a['nombre'] ?? '')) : '', 0, 80),
            'cliente' => $cliente, 'plan' => mb_substr(trim((string) tukan_avisos_llamar('plan', '')), 0, 60),
        ];
    }

    // ============================================================================================ textos

    /** Traducciones de los textos de esta pieza (por si el diccionario del programa no los tiene). */
    function tukan_avisos_frases(): array
    {
        return [
            'Avisos de Tukán' => ['en' => 'Tukán notices', 'fr' => 'Avis de Tukán', 'pt' => 'Avisos da Tukán', 'it' => 'Avvisi di Tukán'],
            'Entendido' => ['en' => 'Got it', 'fr' => 'Compris', 'pt' => 'Entendi', 'it' => 'Ho capito'],
            'No mostrar más' => ['en' => "Don't show again", 'fr' => 'Ne plus afficher', 'pt' => 'Não mostrar mais', 'it' => 'Non mostrare più'],
            'Ya lo leí' => ['en' => 'I have read it', 'fr' => "Je l'ai lu", 'pt' => 'Já li', 'it' => "L'ho letto"],
            'Cerrar' => ['en' => 'Close', 'fr' => 'Fermer', 'pt' => 'Fechar', 'it' => 'Chiudi'],
            'No hay avisos.' => ['en' => 'No notices.', 'fr' => "Pas d'avis.", 'pt' => 'Não há avisos.', 'it' => 'Nessun avviso.'],
            'Vence el {s}' => ['en' => 'Ends on {s}', 'fr' => 'Expire le {s}', 'pt' => 'Vence em {s}', 'it' => 'Scade il {s}'],
            'Nuevo' => ['en' => 'New', 'fr' => 'Nouveau', 'pt' => 'Novo', 'it' => 'Nuovo'],
            'Novedad' => ['en' => 'New feature', 'fr' => 'Nouveauté', 'pt' => 'Novidade', 'it' => 'Novità'],
            'Promoción' => ['en' => 'Promotion', 'fr' => 'Promotion', 'pt' => 'Promoção', 'it' => 'Promozione'],
            'Recordatorio' => ['en' => 'Reminder', 'fr' => 'Rappel', 'pt' => 'Lembrete', 'it' => 'Promemoria'],
            'Urgente' => ['en' => 'Urgent', 'fr' => 'Urgent', 'pt' => 'Urgente', 'it' => 'Urgente'],
            'Avisos sin leer: {n}' => ['en' => 'Unread notices: {n}', 'fr' => 'Avis non lus : {n}', 'pt' => 'Avisos não lidos: {n}', 'it' => 'Avvisi non letti: {n}'],
        ];
    }

    /** Traduce un texto de la pantalla: función propia del programa ('t'), tukan_idiomas o las frases de esta pieza. */
    function tukan_avisos_t(string $s, array $reemplazos = []): string
    {
        $r = $s;
        $f = tukan_avisos_config()['t'] ?? null;
        if (is_callable($f)) {
            try { $r = (string) $f($s); } catch (\Throwable) { $r = $s; }
        } elseif (function_exists('tukan_idioma_actual') && function_exists('tukan_tr')) {
            $l = tukan_idioma_actual();
            if ($l !== 'es') {
                $r = tukan_tr($s, $l);
                if ($r === $s) $r = tukan_avisos_frases()[$s][$l] ?? $s;
            }
        }
        return strtr($r, $reemplazos);
    }

    // ============================================================================================ hablar con el Panel

    function tukan_avisos_b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** Token v2 «avisos» (docs/PROTOCOLO_V2.md §2.2): firma el payload con el hash del cuerpo exacto. */
    function tukan_avisos_token(string $cuerpo, string $nonce, ?int $ahora = null): string
    {
        $ahora ??= time();
        $p = ['v' => 2, 'tipo' => 'avisos', 'inst' => tukan_avisos_valor('id'), 'email' => 'avisos@tukansoftware.com',
              'nombre' => 'Avisos de Tukán', 'rol' => 'dueno', 'iat' => $ahora, 'exp' => $ahora + 60, 'nonce' => $nonce,
              'bh' => tukan_avisos_b64(hash('sha256', $cuerpo, true))];
        $a = tukan_avisos_b64(json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $a . '.' . tukan_avisos_b64(hash_hmac('sha256', $a, tukan_avisos_valor('secreto'), true));
    }

    /** ¿La respuesta la firmó el Panel con nuestro secreto? */
    function tukan_avisos_firma_valida(string $cuerpo, string $firma): bool
    {
        $esperada = 'sha256=' . hash_hmac('sha256', 'avisos|' . tukan_avisos_valor('id') . '|' . $cuerpo, tukan_avisos_valor('secreto'));
        return $firma !== '' && hash_equals($esperada, $firma);
    }

    /**
     * Pide algo al Panel (avisos_api.php). Devuelve ['datos' => …, 'cuerpo' => …, 'firma' => …] o null si no contestó,
     * contestó mal o la firma no sirve. Nunca lanza errores.
     */
    function tukan_avisos_pedir(array $cuerpoDatos): ?array
    {
        if (!function_exists('curl_init')) return null;
        try {
            $cuerpo = json_encode($cuerpoDatos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $nonce = bin2hex(random_bytes(16));
            $firma = '';
            $t = max(1, min(10, (int) tukan_avisos_config()['timeout']));
            $ch = curl_init(rtrim(tukan_avisos_valor('url'), '/') . '/avisos_api.php');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT_MS => min(2000, $t * 1000), CURLOPT_TIMEOUT => $t, CURLOPT_USERAGENT => 'TukanAvisos/' . TUKAN_AVISOS_VERSION,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'Accept: application/json', 'X-Tukan-Token: ' . tukan_avisos_token($cuerpo, $nonce)],
                CURLOPT_HEADERFUNCTION => function ($ch, string $h) use (&$firma): int {
                    if (stripos($h, 'X-Tukan-Firma:') === 0) $firma = trim(substr($h, 14));
                    return strlen($h);
                },
            ]);
            $r = curl_exec($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($r) || $http !== 200 || strlen($r) > 1048576) return null;
            if (!tukan_avisos_firma_valida($r, $firma)) {
                error_log('Tukan avisos: respuesta del Panel con firma que no sirve (¿secreto cambiado?)');
                return null;
            }
            $d = json_decode($r, true);
            if (!is_array($d) || ($d['ok'] ?? false) !== true || ($d['inst'] ?? '') !== tukan_avisos_valor('id') || ($d['pedido'] ?? '') !== $nonce) return null;
            return ['datos' => $d, 'cuerpo' => $r, 'firma' => $firma];
        } catch (\Throwable $e) {
            error_log('Tukan avisos: ' . $e->getMessage());
            return null;
        }
    }

    // ============================================================================================ caché (archivos)

    function tukan_avisos_carpeta(): string
    {
        $d = (string) (tukan_avisos_config()['cache'] ?? '');
        if ($d === '') $d = rtrim(sys_get_temp_dir(), '/') . '/tukan-avisos-' . preg_replace('/[^a-z0-9_-]/', '', tukan_avisos_valor('id'));
        if (!is_dir($d)) @mkdir($d, 0700, true);
        return $d;
    }

    function tukan_avisos_archivo(array $q): string
    {
        return tukan_avisos_carpeta() . '/' . hash('sha256', $q['cliente'] . '|' . $q['admin']) . '.json';
    }

    function tukan_avisos_leer(array $q): array
    {
        $c = json_decode((string) @file_get_contents(tukan_avisos_archivo($q)), true);
        $c = is_array($c) ? $c : [];
        $c += ['cuerpo' => null, 'firma' => null, 'traido' => 0, 'fallo' => 0, 'leidos' => [], 'cerrados' => [], 'ventana_dia' => '', 'ventana_id' => 0, 'franja_dia' => [], 'cola' => []];
        return $c;
    }

    function tukan_avisos_guardar(array $q, array $c): void
    {
        $f = tukan_avisos_archivo($q);
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
            @chmod($tmp, 0600);
            @rename($tmp, $f);
        }
    }

    /** Manda los eventos guardados (los que no se pudieron mandar antes). Devuelve true si el Panel los recibió. */
    function tukan_avisos_vaciar_cola(array $q, array &$c): bool
    {
        if (!$c['cola']) return true;
        $r = tukan_avisos_pedir(['accion' => 'eventos', 'cliente' => $q['cliente'], 'admin' => $q['admin'], 'admin_nombre' => $q['nombre'], 'eventos' => array_slice($c['cola'], 0, 50)]);
        if ($r === null) return false;
        $c['cola'] = array_slice($c['cola'], 50);
        return true;
    }

    /**
     * Lo que le toca al administrador que está viendo la página (ya con lo que hizo aquí mismo), o null.
     * @return ?array{q: array, avisos: list<array>, ventana: ?array, franjas: list<array>, no_leidos: int, sinleer: list<int>}
     */
    function tukan_avisos_estado(?int $ahora = null): ?array
    {
        if (isset($GLOBALS['__tukan_avisos_estado']) && $ahora === null) return $GLOBALS['__tukan_avisos_estado'];
        $q = tukan_avisos_quien();
        if ($q === null) return null;
        $ahora ??= time();
        $cfg = tukan_avisos_config();
        $c = tukan_avisos_leer($q);
        $fresco = $c['traido'] > $ahora - max(30, (int) $cfg['ttl']);
        $esperar = $c['fallo'] > $ahora - max(10, (int) $cfg['reintento']);
        if (!$fresco && !$esperar) {
            tukan_avisos_vaciar_cola($q, $c);
            $r = tukan_avisos_pedir(['accion' => 'pendientes', 'cliente' => $q['cliente'], 'plan' => $q['plan'], 'admin' => $q['admin'], 'admin_nombre' => $q['nombre']]);
            if ($r !== null) {
                $c['cuerpo'] = $r['cuerpo'];
                $c['firma'] = $r['firma'];
                $c['traido'] = $ahora;
                $c['fallo'] = 0;
            } else {
                $c['fallo'] = $ahora;
            }
            tukan_avisos_guardar($q, $c);
        }
        // La copia guardada se vuelve a revisar con la firma del Panel (nadie la pudo cambiar). Sirve hasta 7 días.
        $d = null;
        if (is_string($c['cuerpo']) && is_string($c['firma']) && $c['traido'] > $ahora - 7 * 86400 && tukan_avisos_firma_valida($c['cuerpo'], $c['firma'])) {
            $d = json_decode($c['cuerpo'], true);
        }
        $vacio = ['q' => $q, 'avisos' => [], 'ventana' => null, 'franjas' => [], 'no_leidos' => 0, 'sinleer' => []];
        if (!is_array($d) || !is_array($d['avisos'] ?? null)) return $GLOBALS['__tukan_avisos_estado'] = $vacio;
        $hoy = date('Y-m-d', $ahora);
        $inicioHoy = (int) strtotime($hoy . ' 00:00:00');
        $avisos = [];
        foreach ($d['avisos'] as $a) {
            if (!is_array($a) || !is_int($a['id'] ?? null) || !is_string($a['titulo'] ?? null) || !is_string($a['texto'] ?? null)) continue;
            if (!empty($a['vence']) && strtotime((string) $a['vence']) <= $ahora) continue;    // venció mientras estaba guardado
            if (isset($c['leidos'][(string) $a['id']])) $a['leido'] = true;
            $avisos[$a['id']] = $a;
        }
        $cerradoHoy = fn(int $id) => ($c['cerrados'][(string) $id] ?? 0) >= $inicioHoy;
        $ventana = null;
        $vid = is_int($d['ventana'] ?? null) ? $d['ventana'] : 0;
        if ($vid && isset($avisos[$vid]) && !$cerradoHoy($vid)) {
            $urgente = !empty($avisos[$vid]['urgente']);
            // Máximo una ventana por día por administrador (también aquí, por si el Panel no se enteró todavía)
            if ($urgente || $c['ventana_dia'] !== $hoy) $ventana = $avisos[$vid];
        }
        $franjas = [];
        foreach ((array) ($d['franjas'] ?? []) as $fid) {
            if (is_int($fid) && isset($avisos[$fid]) && !$cerradoHoy($fid)) $franjas[] = $avisos[$fid];
        }
        $sinleer = array_values(array_map(fn($a) => $a['id'], array_filter($avisos, fn($a) => empty($a['leido']))));
        return $GLOBALS['__tukan_avisos_estado'] = ['q' => $q, 'avisos' => array_values($avisos), 'ventana' => $ventana, 'franjas' => $franjas,
                                                    'no_leidos' => count($sinleer), 'sinleer' => $sinleer];
    }

    /** Anota un evento: lo guarda en la cola y, si se puede, lo manda ya. */
    function tukan_avisos_anotar(array $q, int $aviso, string $tipo, bool $mandarYa = true, ?int $ahora = null): void
    {
        $ahora ??= time();
        $c = tukan_avisos_leer($q);
        $c['cola'][] = ['aviso' => $aviso, 'tipo' => $tipo, 'momento' => $ahora];
        if (count($c['cola']) > 200) $c['cola'] = array_slice($c['cola'], -200);
        if (in_array($tipo, ['visto', 'cerrado', 'no_mostrar', 'clic'], true)) $c['leidos'][(string) $aviso] = $ahora;
        if (in_array($tipo, ['cerrado', 'no_mostrar'], true)) $c['cerrados'][(string) $aviso] = $ahora;
        if ($mandarYa && !($c['fallo'] > $ahora - max(10, (int) tukan_avisos_config()['reintento']))) {
            if (!tukan_avisos_vaciar_cola($q, $c)) $c['fallo'] = $ahora;
        }
        tukan_avisos_guardar($q, $c);
        $GLOBALS['__tukan_avisos_estado'] = null;
    }

    // ============================================================================================ clics (POST del navegador)

    /** Clave del formulario (contra CSRF): cambia cada día y es de este administrador. */
    function tukan_avisos_clave(array $q, ?int $ahora = null): string
    {
        $ahora ??= time();
        return hash_hmac('sha256', 'tka|' . tukan_avisos_valor('id') . '|' . $q['cliente'] . '|' . $q['admin'] . '|' . date('Y-m-d', $ahora), tukan_avisos_valor('secreto'));
    }

    function tukan_avisos_url_evento(): string
    {
        $u = (string) (tukan_avisos_config()['url_evento'] ?? '');
        if ($u !== '') return $u;
        $ruta = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
        return ($ruta !== '' && $ruta[0] === '/' ? $ruta : '/') . '?tukan_avisos=evento';
    }

    /**
     * Atiende POST ?tukan_avisos=evento {aviso, tipo, f} y termina (responde JSON). Si no es ese pedido, no hace nada.
     * tipo: ventana | franja (se mostró) · visto (abrió la campanita) · cerrado (Entendido / Ya lo leí) · no_mostrar · clic
     */
    function tukan_avisos_atender(): void
    {
        if (PHP_SAPI === 'cli' || ($_GET['tukan_avisos'] ?? '') !== 'evento') return;
        $responder = function (int $http, array $d): never {
            while (ob_get_level() > 0) @ob_end_clean();
            http_response_code($http);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode($d, JSON_UNESCAPED_UNICODE);
            exit;
        };
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $responder(405, ['ok' => false]);
        $q = tukan_avisos_quien();
        if ($q === null) $responder(403, ['ok' => false]);
        $b = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
        $f = is_array($b) && is_string($b['f'] ?? null) ? $b['f'] : '';
        if (!hash_equals(tukan_avisos_clave($q), $f) && !hash_equals(tukan_avisos_clave($q, time() - 86400), $f)) $responder(403, ['ok' => false]);
        $aviso = $b['aviso'] ?? null;
        $tipo = $b['tipo'] ?? null;
        if (!is_int($aviso) || $aviso < 1 || !in_array($tipo, ['ventana', 'franja', 'visto', 'cerrado', 'no_mostrar', 'clic'], true)) $responder(422, ['ok' => false]);
        tukan_avisos_anotar($q, $aviso, $tipo);
        $e = tukan_avisos_estado();
        $responder(200, ['ok' => true, 'no_leidos' => $e['no_leidos'] ?? 0]);
    }

    // ============================================================================================ pantalla

    function tukan_avisos_e(mixed $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function tukan_avisos_nonce(): string
    {
        $n = (string) tukan_avisos_llamar('nonce', '');
        return $n !== '' && preg_match('/^[A-Za-z0-9+\/=_-]{8,128}$/', $n) ? ' nonce="' . tukan_avisos_e($n) . '"' : '';
    }

    /** La campanita 🔔 con los no leídos (para ponerla en la barra de arriba). Si no hay nada que mostrar, ''. */
    function tukan_avisos_campanita(): string
    {
        $e = tukan_avisos_estado();
        if ($e === null) return '';
        $GLOBALS['__tukan_avisos_campanita'] = true;
        return tukan_avisos_boton($e, false);
    }

    function tukan_avisos_boton(array $e, bool $flotante): string
    {
        $n = $e['no_leidos'];
        $t = tukan_avisos_t('Avisos de Tukán') . ($n ? ' — ' . tukan_avisos_t('Avisos sin leer: {n}', ['{n}' => (string) $n]) : '');
        return '<!--notr--><button type="button" class="tka-campana' . ($flotante ? ' tka-flotante' : '') . '" aria-expanded="false" aria-controls="tka-panel" title="' . tukan_avisos_e($t) . '" aria-label="' . tukan_avisos_e($t) . '">'
             . '<span aria-hidden="true">🔔</span><span class="tka-num"' . ($n ? '' : ' hidden') . '>' . ($n > 9 ? '9+' : $n) . '</span></button><!--/notr-->';
    }

    function tukan_avisos_fecha(?string $iso): string
    {
        $t = $iso ? strtotime($iso) : false;
        return $t ? date('d/m/Y', $t) : '';
    }

    /** Cuerpo de un aviso (imagen, texto, botón y vencimiento), ya escapado. */
    function tukan_avisos_cuerpo(array $a): string
    {
        $h = '';
        $img = (string) ($a['imagen'] ?? '');
        if ($img !== '' && preg_match('#^https://[^\s"\'<>]+$#i', $img) || preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?/[^\s"\'<>]*$#', $img)) {
            $h .= '<img class="tka-img" src="' . tukan_avisos_e($img) . '" alt="" loading="lazy">';
        }
        $h .= '<p class="tka-texto">' . nl2br(tukan_avisos_e($a['texto'])) . '</p>';
        $b = is_array($a['boton'] ?? null) ? $a['boton'] : null;
        if ($b && preg_match('#^https://[^\s"\'<>]+$#i', (string) ($b['url'] ?? ''))) {
            $h .= '<p><a class="tka-enlace" href="' . tukan_avisos_e($b['url']) . '" target="_blank" rel="noopener noreferrer" data-tka-clic="' . (int) $a['id'] . '">'
                . tukan_avisos_e(($b['texto'] ?? '') !== '' ? $b['texto'] : 'Ver más') . ' ↗</a></p>';
        }
        if (!empty($a['vence'])) $h .= '<p class="tka-vence">' . tukan_avisos_e(tukan_avisos_t('Vence el {s}', ['{s}' => tukan_avisos_fecha($a['vence'])])) . '</p>';
        return $h;
    }

    function tukan_avisos_etiqueta(array $a): string
    {
        $t = ['novedad' => 'Novedad', 'promocion' => 'Promoción', 'recordatorio' => 'Recordatorio', 'urgente' => 'Urgente'][$a['tipo'] ?? ''] ?? 'Novedad';
        return '<span class="tka-tipo tka-' . tukan_avisos_e($a['tipo'] ?? 'novedad') . '">' . tukan_avisos_e(tukan_avisos_t($t)) . '</span>';
    }

    /**
     * Todo lo de los avisos para el final de la página: estilos, franjas, ventana, campanita (flotante si no se puso en la
     * barra) y su JavaScript. Si el usuario no es administrador, el módulo está apagado o no hay conector: ''.
     */
    function tukan_avisos_html(): string
    {
        try {
            $e = tukan_avisos_estado();
        } catch (\Throwable $ex) {
            error_log('Tukan avisos: ' . $ex->getMessage());
            return '';
        }
        if ($e === null) return '';
        $q = $e['q'];
        $ahora = time();
        $hoy = date('Y-m-d', $ahora);
        $nonce = tukan_avisos_nonce();
        $c = tukan_avisos_leer($q);
        $cambio = false;
        $h = '<!--notr--><style' . $nonce . '>' . tukan_avisos_css() . '</style>';
        foreach ($e['franjas'] as $a) {
            $h .= '<div class="tka-franja" role="status" data-id="' . (int) $a['id'] . '"><div class="tka-franja-in">' . tukan_avisos_etiqueta($a)
                . '<strong>' . tukan_avisos_e($a['titulo']) . '</strong> <span>' . tukan_avisos_e(mb_strimwidth($a['texto'], 0, 220, '…')) . '</span>';
            $b = is_array($a['boton'] ?? null) ? $a['boton'] : null;
            if ($b && preg_match('#^https://[^\s"\'<>]+$#i', (string) ($b['url'] ?? ''))) {
                $h .= ' <a class="tka-enlace" href="' . tukan_avisos_e($b['url']) . '" target="_blank" rel="noopener noreferrer" data-tka-clic="' . (int) $a['id'] . '">' . tukan_avisos_e($b['texto'] ?: 'Ver más') . ' ↗</a>';
            }
            $h .= '</div><button type="button" class="tka-x" data-tka-cerrar="' . (int) $a['id'] . '" aria-label="' . tukan_avisos_e(tukan_avisos_t('Entendido')) . '">✕</button></div>';
            if (($c['franja_dia'][(string) $a['id']] ?? '') !== $hoy) {   // «lo vio»: el navegador lo anota una vez al día
                $c['franja_dia'][(string) $a['id']] = $hoy;
                $h = substr_replace($h, ' data-tka-visto="1"', strrpos($h, '<div class="tka-franja"') + strlen('<div class="tka-franja"'), 0);
                $cambio = true;
            }
        }
        if (($v = $e['ventana']) !== null) {
            $urg = !empty($v['urgente']);
            $h .= '<div class="tka-fondo" id="tka-ventana" data-id="' . (int) $v['id'] . '" data-urgente="' . ($urg ? '1' : '0') . '">'
                . '<div class="tka-ventana' . ($urg ? ' tka-urgente' : '') . '" role="dialog" aria-modal="true" aria-labelledby="tka-v-titulo">'
                . tukan_avisos_etiqueta($v) . '<h2 id="tka-v-titulo">' . tukan_avisos_e($v['titulo']) . '</h2>' . tukan_avisos_cuerpo($v)
                . '<div class="tka-botones">'
                . ($urg ? '<button type="button" class="tka-btn tka-btn-principal" data-tka="cerrado">' . tukan_avisos_e(tukan_avisos_t('Ya lo leí')) . '</button>'
                        : '<button type="button" class="tka-btn tka-btn-suave" data-tka="no_mostrar">' . tukan_avisos_e(tukan_avisos_t('No mostrar más')) . '</button>'
                        . '<button type="button" class="tka-btn tka-btn-principal" data-tka="cerrado">' . tukan_avisos_e(tukan_avisos_t('Entendido')) . '</button>')
                . '</div></div></div>';
            if (!$urg) {   // ya tuvo su ventana de hoy
                $c['ventana_dia'] = $hoy;
                $c['ventana_id'] = (int) $v['id'];
            }
            $cambio = !$urg || $cambio;   // el navegador anota «ventana» en el Panel apenas la muestra
        }
        if (empty($GLOBALS['__tukan_avisos_campanita']) && tukan_avisos_config()['campanita_flotante']) $h .= tukan_avisos_boton($e, true);
        $h .= '<div class="tka-panel" id="tka-panel" hidden role="region" aria-label="' . tukan_avisos_e(tukan_avisos_t('Avisos de Tukán')) . '">'
            . '<div class="tka-panel-cab"><strong>🔔 ' . tukan_avisos_e(tukan_avisos_t('Avisos de Tukán')) . '</strong><button type="button" class="tka-x" data-tka-panel-cerrar aria-label="'
            . tukan_avisos_e(tukan_avisos_t('Cerrar')) . '">✕</button></div>';
        if (!$e['avisos']) $h .= '<p class="tka-vacio">' . tukan_avisos_e(tukan_avisos_t('No hay avisos.')) . '</p>';
        foreach ($e['avisos'] as $a) {
            $h .= '<article class="tka-item' . (empty($a['leido']) ? ' tka-sinleer' : '') . '">' . tukan_avisos_etiqueta($a)
                . (empty($a['leido']) ? '<span class="tka-nuevo">' . tukan_avisos_e(tukan_avisos_t('Nuevo')) . '</span>' : '')
                . '<h3>' . tukan_avisos_e($a['titulo']) . '</h3>' . tukan_avisos_cuerpo($a) . '</article>';
        }
        $h .= '</div>';
        $datos = ['url' => tukan_avisos_url_evento(), 'f' => tukan_avisos_clave($q), 'sinleer' => $e['sinleer']];
        $h .= '<script type="application/json" id="tka-datos">' . json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . '</script>';
        $h .= '<script' . $nonce . '>' . tukan_avisos_js() . '</script><!--/notr-->';
        if ($cambio) {
            if (count($c['cola']) > 200) $c['cola'] = array_slice($c['cola'], -200);
            tukan_avisos_guardar($q, $c);
        }
        return $h;
    }

    function tukan_avisos_css(): string
    {
        return '.tka-campana,.tka-panel,.tka-fondo,.tka-franja{box-sizing:border-box;font-family:inherit;line-height:1.4}'
            . '.tka-campana{position:relative;background:transparent;border:0;cursor:pointer;font-size:20px;padding:4px 8px;line-height:1}'
            . '.tka-flotante{position:fixed;right:16px;bottom:16px;z-index:2147483000;background:#fff;border-radius:999px;width:48px;height:48px;box-shadow:0 4px 16px rgba(0,0,0,.2)}'
            . '.tka-num{position:absolute;top:0;right:0;background:#d92d20;color:#fff;font-size:11px;font-weight:700;border-radius:999px;min-width:18px;height:18px;padding:0 4px;display:inline-flex;align-items:center;justify-content:center}'
            . '.tka-num[hidden]{display:none}'
            . '.tka-panel{position:fixed;right:16px;bottom:72px;z-index:2147483001;width:min(380px,calc(100vw - 32px));max-height:min(70vh,560px);overflow:auto;background:#fff;color:#1d2433;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.25);padding:0 0 8px}'
            . '.tka-panel[hidden]{display:none}'
            . '.tka-panel-cab{position:sticky;top:0;background:#fff;display:flex;justify-content:space-between;align-items:center;padding:12px 14px;border-bottom:1px solid #e5e7eb}'
            . '.tka-item{padding:12px 14px;border-bottom:1px solid #f0f1f3}.tka-item h3{font-size:15px;margin:6px 0 4px}.tka-sinleer{background:#fffbea}'
            . '.tka-nuevo{margin-left:6px;font-size:11px;font-weight:700;color:#d92d20}.tka-vacio{padding:14px;color:#6b7280}'
            . '.tka-tipo{display:inline-block;font-size:11px;font-weight:700;border-radius:999px;padding:2px 8px;background:#eef2ff;color:#3730a3}'
            . '.tka-promocion{background:#ecfdf3;color:#067647}.tka-recordatorio{background:#fff6e5;color:#b54708}.tka-urgente{background:#fee4e2;color:#b42318}'
            . '.tka-texto{margin:6px 0;font-size:14px;white-space:normal}.tka-vence{font-size:12px;color:#6b7280;margin:4px 0 0}'
            . '.tka-img{display:block;max-width:100%;max-height:220px;border-radius:10px;margin:8px 0}'
            . '.tka-enlace{font-weight:700;color:#1d4ed8}'
            . '.tka-x{background:transparent;border:0;font-size:16px;cursor:pointer;padding:4px 8px;color:inherit}'
            . '.tka-franja{position:relative;z-index:2147482999;display:flex;align-items:flex-start;gap:8px;background:#fff6e5;color:#1d2433;border-bottom:1px solid #fcd9a4;padding:10px 14px;font-size:14px}'
            . '.tka-franja-in{flex:1;display:flex;flex-wrap:wrap;gap:6px;align-items:center}'
            . '.tka-fondo{position:fixed;inset:0;z-index:2147483002;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;padding:16px}'
            . '.tka-ventana{background:#fff;color:#1d2433;border-radius:18px;max-width:520px;width:100%;max-height:calc(100vh - 32px);overflow:auto;padding:22px;box-shadow:0 20px 60px rgba(0,0,0,.35)}'
            . '.tka-ventana h2{font-size:20px;margin:8px 0}.tka-ventana.tka-urgente{border-top:6px solid #d92d20}'
            . '.tka-botones{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-top:16px}'
            . '.tka-btn{font:inherit;font-weight:700;border-radius:12px;padding:10px 16px;cursor:pointer;border:1px solid #d0d5dd;background:#fff;color:#1d2433}'
            . '.tka-btn-principal{background:#14254a;border-color:#14254a;color:#fff}'
            . 'html.tka-bloqueo{overflow:hidden}';
    }

    function tukan_avisos_js(): string
    {
        return <<<'JS'
(function(){var el=document.getElementById('tka-datos');if(!el)return;var d;try{d=JSON.parse(el.textContent)}catch(e){return}
function badge(n){document.querySelectorAll('.tka-num').forEach(function(b){b.textContent=n>9?'9+':String(n);b.hidden=n<1})}
function ev(id,tipo){try{fetch(d.url,{method:'POST',credentials:'same-origin',keepalive:true,headers:{'Content-Type':'application/json','X-Requested-With':'tukan-avisos'},body:JSON.stringify({aviso:id,tipo:tipo,f:d.f})}).then(function(r){return r.json()}).then(function(j){if(j&&typeof j.no_leidos==='number')badge(j.no_leidos)}).catch(function(){})}catch(e){}}
var v=document.getElementById('tka-ventana');
if(v){var id=+v.getAttribute('data-id'),urg=v.getAttribute('data-urgente')==='1';
 var cerrar=function(t){ev(id,t);v.remove();document.documentElement.classList.remove('tka-bloqueo');document.removeEventListener('keydown',esc)};
 var esc=function(e){if(e.key==='Escape')cerrar('cerrado')};
 v.querySelectorAll('[data-tka]').forEach(function(b){b.addEventListener('click',function(){cerrar(b.getAttribute('data-tka'))})});
 if(urg){document.documentElement.classList.add('tka-bloqueo')}else{v.addEventListener('click',function(e){if(e.target===v)cerrar('cerrado')});document.addEventListener('keydown',esc)}
 ev(id,'ventana');var p=v.querySelector('.tka-btn-principal');if(p)p.focus()}
document.querySelectorAll('.tka-franja[data-tka-visto]').forEach(function(f){ev(+f.getAttribute('data-id'),'franja')});
document.querySelectorAll('[data-tka-clic]').forEach(function(a){a.addEventListener('click',function(){ev(+a.getAttribute('data-tka-clic'),'clic')})});
document.querySelectorAll('[data-tka-cerrar]').forEach(function(b){b.addEventListener('click',function(){ev(+b.getAttribute('data-tka-cerrar'),'cerrado');var f=b.closest('.tka-franja');if(f)f.remove()})});
var panel=document.getElementById('tka-panel');
function abrir(btn){var ab=!panel.hidden;panel.hidden=ab;document.querySelectorAll('.tka-campana').forEach(function(x){x.setAttribute('aria-expanded',String(!ab))});
 if(!ab){(d.sinleer||[]).forEach(function(i){ev(i,'visto')});d.sinleer=[];badge(0);panel.querySelectorAll('.tka-nuevo').forEach(function(x){x.remove()});panel.querySelectorAll('.tka-sinleer').forEach(function(x){x.classList.remove('tka-sinleer')})}}
if(panel){document.querySelectorAll('.tka-campana').forEach(function(b){b.addEventListener('click',function(){abrir(b)})});
 var pc=panel.querySelector('[data-tka-panel-cerrar]');if(pc)pc.addEventListener('click',function(){panel.hidden=true})}
})();
JS;
    }
}

// Consola: php tukan_avisos.php probar  → revisa la configuración y pide los avisos de un administrador de prueba
if (PHP_SAPI === 'cli' && isset($argv) && realpath($argv[0] ?? '') === __FILE__) {
    $cmd = $argv[1] ?? 'probar';
    if ($cmd !== 'probar') { fwrite(STDERR, "Uso: php tukan_avisos.php probar\n"); exit(2); }
    echo 'Avisos de Tukan v' . TUKAN_AVISOS_VERSION . "\n";
    echo '  ID: ' . (tukan_avisos_valor('id') ?: '(falta TUKAN_CENTRAL_ID)') . "\n";
    echo '  Panel: ' . (tukan_avisos_valor('url') ?: '(falta TUKAN_CENTRAL_URL)') . "\n";
    echo '  Secreto: ' . (strlen(tukan_avisos_valor('secreto')) >= 32 ? 'si (' . strlen(tukan_avisos_valor('secreto')) . ' letras)' : 'NO (falta TUKAN_CENTRAL_SECRET)') . "\n";
    if (!tukan_avisos_configurado()) { echo "AVISOS: SIN CONFIGURAR (o apagados con TUKAN_AVISOS=0)\n"; exit(1); }
    $r = tukan_avisos_pedir(['accion' => 'pendientes', 'cliente' => $argv[2] ?? '', 'plan' => '', 'admin' => 'prueba-consola', 'admin_nombre' => 'Prueba desde la consola']);
    if ($r === null) { echo "AVISOS: EL PANEL NO CONTESTA (o la firma no coincide: revisa el secreto)\n"; exit(1); }
    echo '  Avisos vigentes para este programa: ' . count($r['datos']['avisos']) . "\n";
    echo "AVISOS: FUNCIONAN (respuesta firmada por el Panel)\n";
}
