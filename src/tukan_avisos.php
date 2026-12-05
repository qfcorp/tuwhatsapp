<?php
declare(strict_types=1);

/**
 * Avisos de Tukán: librería de UN SOLO ARCHIVO (sin composer, sin tablas) que muestra a los ADMINISTRADORES de un programa los avisos que
 * Dimitry escribe en el Panel Tukán Central → Más → Avisos: una VENTANA al entrar (máximo una por día por administrador) y una
 * campanita 🔔 con todos los avisos. Pasos para conectarla: compartido/LEEME_AVISOS.md (5 pasos). Cada programa guarda una copia SIN CAMBIOS.
 *
 *   require_once __DIR__ . '/tukan_avisos.php';
 *   tukan_avisos_config(['dir' => __DIR__ . '/../datos/avisos', 'admin' => fn () => ..., 'cliente' => fn () => ..., 'activo' => fn () => ...]);
 *   tukan_avisos_iniciar();            // al arrancar (atiende las consultas de la campanita y sale)
 *   <?= tukan_avisos_html() ?>         // en la barra de arriba, solo una vez
 *
 * Reglas de oro:
 * - El programa NUNCA inventa avisos: solo muestra los que llegan del Panel firmados (HMAC con el secreto de conectar_central.sh,
 *   ligados al pedido: una respuesta vieja o de otro programa se rechaza).
 * - El contenido se dibuja con textContent (nunca HTML). Solo se entiende **negrita** y saltos de línea. Enlaces solo https:// o /ruta.
 * - Si el Panel no contesta, falla o la firma no sirve: el programa sigue igual (se usa la copia guardada; nunca un error en pantalla).
 * - Todo lo que se pide al Panel se hace en la consulta de la campanita (con tiempos cortos y pausa de 5 minutos después de un fallo),
 *   nunca mientras se arma la página.
 * - Probar desde la consola:  sudo -u www-data php tukan_avisos.php probar [ruta/.env] [cliente]
 *
 * Versión 1 (2026-12-04).
 */

if (!function_exists('tukan_avisos_config')) {

    define('TUKAN_AVISOS_VERSION', '1');

    define('TUKAN_AVISOS_TIPOS', ['novedad', 'promocion', 'recordatorio', 'urgente']);

    /**
     * Configura (o lee) la librería. Opciones:
     *   dir      carpeta donde guarda su copia y lo que ya leyó cada administrador (fuera de la carpeta pública, con permiso de escribir). Obligatoria.
     *   admin    fn(): ?array  → ['id' => '7', 'nombre' => 'Ana'] si quien mira la página es ADMINISTRADOR; null si no (no se muestra nada).
     *   cliente  fn(): ?array  → ['ref' => '12', 'plan' => 'pro'] el negocio de ese administrador; null en programas de una sola empresa.
     *   activo   fn(): bool    → ¿el cliente tiene encendido el módulo «Avisos»? (por defecto sí)
     *   nonce    fn(): string  → el nonce de la política de seguridad (CSP) del programa, si usa uno.
     *   id, secreto, url       del conector con el Panel; por defecto TUKAN_CENTRAL_ID, TUKAN_CENTRAL_SECRET y TUKAN_CENTRAL_URL (entorno o 'env').
     *   env      ruta de config/.env del programa si sus variables no están en el entorno de PHP.
     *   ttl      segundos que dura la copia (600). pausa: segundos sin molestar al Panel tras un fallo (300). espera: segundos de espera (4).
     *   ahora    fn(): int  SOLO pruebas: la hora que usa para decidir qué se muestra (el día, los vencimientos). Hablar con el Panel siempre usa la hora real.
     */
    function tukan_avisos_config(?array $nuevo = null): array
    {
        static $cfg = ['dir' => null, 'admin' => null, 'cliente' => null, 'activo' => null, 'nonce' => null, 'id' => null, 'secreto' => null, 'url' => null,
                       'env' => null, 'ttl' => 600, 'pausa' => 300, 'espera' => 4, 'ahora' => null];
        if ($nuevo !== null) {
            $cfg = array_replace($cfg, array_intersect_key($nuevo, $cfg));
        }
        return $cfg;
    }

    function tukan_avisos_ahora(): int
    {
        $f = tukan_avisos_config()['ahora'];
        return is_callable($f) ? (int) $f() : time();
    }

    /** Texto traducido con el módulo de idiomas (tukan_tr) si el programa lo tiene; si no, el mismo texto. */
    function tukan_avisos_tr(string $t): string
    {
        if ($t === '' || !function_exists('tukan_tr')) {
            return $t;
        }
        try {
            $r = tukan_tr($t);
            return is_string($r) && $r !== '' ? $r : $t;
        } catch (Throwable $e) {
            return $t;
        }
    }

    function tukan_avisos_b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    function tukan_avisos_unb64(string $s): string|false
    {
        return base64_decode(strtr($s, '-_', '+/'), true);
    }

    /** Valor de una variable del conector: entorno de PHP o el archivo .env del programa ('env'). */
    function tukan_avisos_valor(string $clave): string
    {
        $v = getenv($clave);
        if (is_string($v) && $v !== '') {
            return trim($v);
        }
        $archivo = tukan_avisos_config()['env'];
        if (is_string($archivo) && @is_readable($archivo)) {
            foreach (preg_split('/\n/', (string) @file_get_contents($archivo)) ?: [] as $linea) {
                $linea = rtrim($linea, "\r");
                if (str_starts_with(ltrim($linea), '#') || ($p = strpos($linea, '=')) === false) {
                    continue;
                }
                if (trim(substr($linea, 0, $p)) === $clave) {
                    return trim(trim(substr($linea, $p + 1)), "\"'");
                }
            }
        }
        return '';
    }

    /** ['id','secreto','url'] del conector con el Panel, o null si no está conectado o algo no es válido (entonces no se muestra nada). */
    function tukan_avisos_conector(): ?array
    {
        $c = tukan_avisos_config();
        $id = trim((string) ($c['id'] ?? '')) ?: tukan_avisos_valor('TUKAN_CENTRAL_ID');
        $secreto = trim((string) ($c['secreto'] ?? '')) ?: tukan_avisos_valor('TUKAN_CENTRAL_SECRET');
        $url = rtrim(trim((string) ($c['url'] ?? '')) ?: tukan_avisos_valor('TUKAN_CENTRAL_URL'), '/');
        if ($url === '') {
            $url = 'https://panel.tukanec.com';
        }
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $id) || strlen($secreto) < 32) {
            return null;
        }
        $p = parse_url($url);
        $local = in_array(strtolower((string) ($p['host'] ?? '')), ['127.0.0.1', 'localhost', '[::1]'], true);
        if (!$p || empty($p['host']) || isset($p['query']) || isset($p['user']) || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['https', 'http'], true)
            || (strtolower((string) $p['scheme']) !== 'https' && !$local)) {
            return null;
        }
        return ['id' => $id, 'secreto' => $secreto, 'url' => $url];
    }

    // ------------------------------------------------------------------ archivos (copia, lo leído, cola)

    function tukan_avisos_dir(): ?string
    {
        $d = tukan_avisos_config()['dir'];
        if (!is_string($d) || $d === '') {
            return null;
        }
        $d = rtrim($d, '/\\');
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
            return null;
        }
        return is_writable($d) ? $d : null;
    }

    function tukan_avisos_json_leer(string $archivo): array
    {
        $f = @fopen($archivo, 'rb');
        if (!$f) {
            return [];
        }
        @flock($f, LOCK_SH);
        $raw = (string) stream_get_contents($f);
        @flock($f, LOCK_UN);
        fclose($f);
        $d = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($d) ? $d : [];
    }

    /** Lee, cambia y guarda un archivo JSON con candado. $fn recibe el arreglo por referencia y devuelve lo que quiera. */
    function tukan_avisos_json_cambiar(string $archivo, callable $fn): mixed
    {
        $nuevo = !is_file($archivo);
        $f = @fopen($archivo, 'c+');
        if (!$f) {
            return null;
        }
        try {
            if (!flock($f, LOCK_EX)) {
                return null;
            }
            $raw = (string) stream_get_contents($f);
            $d = $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($d)) {
                $d = [];
            }
            $r = $fn($d);
            ftruncate($f, 0);
            rewind($f);
            fwrite($f, (string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            fflush($f);
            flock($f, LOCK_UN);
            if ($nuevo) {
                @chmod($archivo, 0640);
            }
            return $r;
        } finally {
            fclose($f);
        }
    }

    // ------------------------------------------------------------------ hablar con el Panel

    /** Revisa un enlace: https://… o una ruta del programa (/algo). '' si no sirve (nunca javascript:, data:, //otro-sitio). */
    function tukan_avisos_url_segura(string $u): string
    {
        $u = trim($u);
        if ($u === '' || strlen($u) > 300 || preg_match('/[\x00-\x20\x7F\\\\<>"\']/', $u)) {
            return '';
        }
        if ($u[0] === '/') {
            return str_starts_with($u, '//') ? '' : $u;
        }
        $p = parse_url($u);
        return $p && strtolower((string) ($p['scheme'] ?? '')) === 'https' && !empty($p['host']) && !isset($p['user']) ? $u : '';
    }

    /** Limpia UN aviso que llegó del Panel (aunque venga firmado). null si no sirve. */
    function tukan_avisos_limpiar_aviso(mixed $a, string $urlPanel): ?array
    {
        if (!is_array($a) || !is_int($a['id'] ?? null) || $a['id'] < 1 || !in_array($a['tipo'] ?? null, TUKAN_AVISOS_TIPOS, true)) {
            return null;
        }
        $una = fn(mixed $v, int $max): string => mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_string($v) ? $v : '')), 0, $max);
        $titulo = $una($a['titulo'] ?? '', 100);
        if ($titulo === '') {
            return null;
        }
        $texto = is_string($a['texto'] ?? null) ? mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', str_replace(["\r\n", "\r"], "\n", $a['texto']))), 0, 1500) : '';
        $boton = null;
        if (is_array($a['boton'] ?? null) && ($u = tukan_avisos_url_segura((string) ($a['boton']['url'] ?? ''))) !== '' && ($bt = $una($a['boton']['texto'] ?? '', 40)) !== '') {
            $boton = ['texto' => $bt, 'url' => $u];
        }
        $imagen = null;
        $pref = rtrim($urlPanel, '/') . '/aviso_imagen.php?f=';   // solo imágenes del propio Panel (nadie puede poner una imagen de otro sitio)
        if (is_string($a['imagen'] ?? null) && str_starts_with($a['imagen'], $pref) && preg_match('/^[0-9a-f]{24}\.(jpg|png|webp)$/', substr($a['imagen'], strlen($pref)))) {
            $imagen = $a['imagen'];
        }
        $rep = is_int($a['repetir_dias'] ?? null) && $a['repetir_dias'] >= 0 && $a['repetir_dias'] <= 365 ? $a['repetir_dias'] : 0;
        return ['id' => $a['id'], 'tipo' => $a['tipo'], 'titulo' => $titulo, 'texto' => $texto, 'imagen' => $imagen, 'boton' => $boton,
                'desde' => is_int($a['desde'] ?? null) ? $a['desde'] : 0, 'hasta' => is_int($a['hasta'] ?? null) ? $a['hasta'] : null, 'repetir_dias' => $rep];
    }

    /** Revisa el paquete firmado del Panel: firma, programa, pedido (nonce) y fecha. Devuelve el contenido o null. */
    function tukan_avisos_revisar_paquete(mixed $paquete, array $con, string $nonce, int $ahora): ?array
    {
        if (!is_string($paquete)) {
            return null;
        }
        $partes = explode('.', $paquete);
        if (count($partes) !== 2 || $partes[0] === '' || !hash_equals(tukan_avisos_b64(hash_hmac('sha256', $partes[0], $con['secreto'], true)), $partes[1])) {
            return null;
        }
        $json = tukan_avisos_unb64($partes[0]);
        $p = $json === false ? null : json_decode($json, true);
        if (!is_array($p) || ($p['v'] ?? null) !== 1 || ($p['tipo'] ?? null) !== 'avisos' || ($p['inst'] ?? null) !== $con['id']
            || !is_string($p['nonce'] ?? null) || !hash_equals($nonce, $p['nonce'])
            || !is_int($p['emitido'] ?? null) || abs($ahora - $p['emitido']) > 600 || !is_bool($p['activo'] ?? null) || !is_array($p['avisos'] ?? null)) {
            return null;
        }
        $lista = [];
        foreach (array_slice($p['avisos'], 0, 50) as $a) {
            if (($l = tukan_avisos_limpiar_aviso($a, $con['url'])) !== null) {
                $lista[] = $l;
            }
        }
        return ['activo' => $p['activo'], 'avisos' => $lista];
    }

    /**
     * Un pedido al Panel (POST /avisos_api.php con token v2 tipo «avisos»). Con tiempos cortos. Nunca lanza errores.
     * @return array{ok:bool,json:?array,nonce:string,error:string}
     */
    function tukan_avisos_pedir(array $con, array $cuerpoArr): array
    {
        $nonce = bin2hex(random_bytes(16));
        $mal = ['ok' => false, 'json' => null, 'nonce' => $nonce, 'error' => 'sin_respuesta'];
        try {
            $cuerpo = (string) json_encode($cuerpoArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $t = time();
            $payload = ['v' => 2, 'tipo' => 'avisos', 'inst' => $con['id'], 'email' => 'sistema@tukanec.com', 'nombre' => 'Avisos', 'rol' => 'dueno',
                        'iat' => $t, 'exp' => $t + 60, 'nonce' => $nonce, 'bh' => tukan_avisos_b64(hash('sha256', $cuerpo, true))];
            $a = tukan_avisos_b64((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $token = $a . '.' . tukan_avisos_b64(hash_hmac('sha256', $a, $con['secreto'], true));
            $espera = max(1, (int) tukan_avisos_config()['espera']);
            $url = $con['url'] . '/avisos_api.php';
            $cab = ['Content-Type: application/json', 'Accept: application/json', 'X-Tukan-Token: ' . $token];
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $cab,
                    CURLOPT_CONNECTTIMEOUT => min(2, $espera), CURLOPT_TIMEOUT => $espera, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXFILESIZE => 262144]);
                $r = curl_exec($ch);
                curl_close($ch);
            } else {
                $r = @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $cab), 'content' => $cuerpo,
                    'timeout' => $espera, 'ignore_errors' => true, 'follow_location' => 0]]));
            }
            $j = is_string($r) ? json_decode($r, true) : null;
            if (!is_array($j)) {
                return $mal;
            }
            return ['ok' => ($j['ok'] ?? false) === true, 'json' => $j, 'nonce' => $nonce, 'error' => (string) ($j['codigo'] ?? '')];
        } catch (Throwable $e) {
            return $mal;
        }
    }

    function tukan_avisos_en_pausa(string $dir): bool
    {
        $f = tukan_avisos_json_leer("$dir/panel.json");
        return isset($f['fallo']) && is_int($f['fallo']) && time() - $f['fallo'] < (int) tukan_avisos_config()['pausa'] && time() >= $f['fallo'];
    }

    function tukan_avisos_marcar_fallo(string $dir, bool $fallo): void
    {
        tukan_avisos_json_cambiar("$dir/panel.json", function (array &$d) use ($fallo) {
            if ($fallo) {
                $d['fallo'] = time();
            } else {
                unset($d['fallo']);
                $d['ok'] = time();
            }
        });
    }

    /**
     * Los avisos del negocio $cli (['ref','plan']): de la copia si es reciente; si no, se le pregunta al Panel (con pausa tras un fallo).
     * @return array{activo:bool,avisos:list<array>,de_copia:bool,error:?string}
     */
    function tukan_avisos_sincronizar(array $cli, bool $forzar = false): array
    {
        $vacio = ['activo' => false, 'avisos' => [], 'de_copia' => true, 'error' => null];
        $dir = tukan_avisos_dir();
        $con = tukan_avisos_conector();
        if ($dir === null || $con === null) {
            return $vacio + ['error' => $dir === null ? 'sin_carpeta' : 'sin_conector'];
        }
        $ahora = time();   // la copia y la pausa usan la hora de verdad; solo lo que se muestra usa tukan_avisos_ahora()
        $archivo = $dir . '/copia_' . substr(hash('sha256', $con['id'] . '|' . $cli['ref']), 0, 24) . '.json';
        $copia = tukan_avisos_json_leer($archivo);
        $fresca = isset($copia['t']) && is_int($copia['t']) && $ahora - $copia['t'] < (int) tukan_avisos_config()['ttl'] && $ahora >= $copia['t'];
        $deCopia = fn(?string $error) => ['activo' => ($copia['activo'] ?? false) === true && isset($copia['t']) && $ahora - (int) $copia['t'] < 14 * 86400,
            'avisos' => is_array($copia['avisos'] ?? null) ? $copia['avisos'] : [], 'de_copia' => true, 'error' => $error];
        if ($fresca && !$forzar) {
            return $deCopia(null);
        }
        if (tukan_avisos_en_pausa($dir)) {
            return $deCopia('en_pausa');
        }
        $r = tukan_avisos_pedir($con, ['accion' => 'listar', 'cliente' => ['ref' => $cli['ref'], 'plan' => $cli['plan'] ?? null]]);
        $p = $r['ok'] ? tukan_avisos_revisar_paquete($r['json']['paquete'] ?? null, $con, $r['nonce'], $ahora) : null;
        if ($p === null) {
            tukan_avisos_marcar_fallo($dir, true);
            return $deCopia($r['ok'] ? 'firma' : ($r['error'] !== '' ? $r['error'] : 'sin_respuesta'));
        }
        tukan_avisos_marcar_fallo($dir, false);
        tukan_avisos_json_cambiar($archivo, function (array &$d) use ($p, $ahora) {
            $d = ['t' => $ahora, 'activo' => $p['activo'], 'avisos' => $p['avisos']];
        });
        return ['activo' => $p['activo'], 'avisos' => $p['avisos'], 'de_copia' => false, 'error' => null];
    }

    // ------------------------------------------------------------------ eventos hacia el Panel (con cola si no contesta)

    /** Anota un evento (recibido, visto, cerrado, no_mas, clic) para mandarlo al Panel. Si el Panel no contesta, queda en cola y sale después. */
    function tukan_avisos_evento_panel(int $aviso, string $evento, string $adminRef, string $clienteRef): void
    {
        $dir = tukan_avisos_dir();
        if ($dir === null || tukan_avisos_conector() === null) {
            return;
        }
        tukan_avisos_json_cambiar("$dir/cola.json", function (array &$d) use ($aviso, $evento, $adminRef, $clienteRef) {
            $d['eventos'] = array_slice(array_merge(is_array($d['eventos'] ?? null) ? $d['eventos'] : [],
                [['aviso' => $aviso, 'evento' => $evento, 'admin' => $adminRef, 'cliente' => $clienteRef]]), -300);
        });
    }

    /** Manda al Panel lo que está en cola (hasta 100). Un solo intento; si falla, pausa. */
    function tukan_avisos_vaciar_cola(): void
    {
        $dir = tukan_avisos_dir();
        $con = tukan_avisos_conector();
        if ($dir === null || $con === null || !is_file("$dir/cola.json") || tukan_avisos_en_pausa($dir)) {
            return;
        }
        $cola = tukan_avisos_json_leer("$dir/cola.json");
        $lote = array_slice(is_array($cola['eventos'] ?? null) ? $cola['eventos'] : [], 0, 100);
        if (!$lote) {
            return;
        }
        $r = tukan_avisos_pedir($con, ['accion' => 'eventos', 'eventos' => $lote]);
        if (!$r['ok']) {
            tukan_avisos_marcar_fallo($dir, true);
            return;
        }
        tukan_avisos_marcar_fallo($dir, false);
        $n = count($lote);
        tukan_avisos_json_cambiar("$dir/cola.json", function (array &$d) use ($n) {
            $d['eventos'] = array_slice(is_array($d['eventos'] ?? null) ? $d['eventos'] : [], $n);
        });
    }

    // ------------------------------------------------------------------ qué ve cada administrador

    function tukan_avisos_admin_ref(string $adminId): string
    {
        $con = tukan_avisos_conector();
        return substr(hash('sha256', 'adm|' . ($con['id'] ?? '') . '|' . $adminId), 0, 24);
    }

    function tukan_avisos_vigente(array $a, int $ahora): bool
    {
        if ($a['desde'] > $ahora) {
            return false;
        }
        return $a['hasta'] !== null ? $a['hasta'] >= $ahora : ($a['desde'] > 0 ? $a['desde'] : $ahora) + 60 * 86400 >= $ahora;
    }

    /**
     * Decide qué se muestra a UN administrador. Función pura (se prueba sola). $estado se cambia por referencia (lo que se mostró hoy).
     *  - Ventana: máximo UNA por día por administrador. Primero un urgente; después el más nuevo. Lo demás va a la campanita.
     *    Excepción: una ventana URGENTE que ya salió y no se ha leído vuelve a salir hasta que se lea (es la misma ventana).
     *  - Franja de arriba: un recordatorio sin cerrar, o un urgente nuevo cuando la ventana de hoy ya se usó (no cuenta como ventana).
     *  - Repetir: pasados N días desde que se cerró, vuelve a salir hasta el vencimiento (salvo «No mostrar más»).
     * Estado por aviso: r recibido · m mostrada como ventana · v visto · l leído · c cerrado · n no mostrar más · k clics.
     * @return array{items:list<array>,ventana:?int,franja:?int,no_leidos:int,nuevos:list<int>}
     */
    function tukan_avisos_decidir(array $avisos, array &$estado, int $ahora): array
    {
        $estado['avisos'] = is_array($estado['avisos'] ?? null) ? $estado['avisos'] : [];
        $hoy = date('Y-m-d', $ahora);
        $items = [];
        $nuevos = [];
        foreach ($avisos as $a) {
            if (!tukan_avisos_vigente($a, $ahora)) {
                continue;
            }
            $e = &$estado['avisos'][$a['id']];
            if (!is_array($e)) {
                $e = ['r' => $ahora];
                $nuevos[] = $a['id'];
            }
            $dias = $a['repetir_dias'] * 86400;
            // Repetir: pasaron N días desde que se cerró (o se mostró) → vuelve a estar sin leer
            if ($dias > 0 && empty($e['n']) && !empty($e['l']) && $ahora >= (int) ($e['c'] ?? $e['l']) + $dias) {
                unset($e['l'], $e['c'], $e['v'], $e['m']);
            }
            unset($e);
        }
        $ventanaUrgentePendiente = null;
        $candidatas = [];
        $franjas = [];
        $urgenteSinVentana = null;
        $limiteUsado = ($estado['dia'] ?? '') === $hoy;
        $ordenados = $avisos;
        usort($ordenados, fn($x, $y) => [$y['desde'], $y['id']] <=> [$x['desde'], $x['id']]);
        foreach ($ordenados as $a) {
            if (!tukan_avisos_vigente($a, $ahora)) {
                continue;
            }
            $e = $estado['avisos'][$a['id']];
            $noMas = !empty($e['n']);
            $leido = !empty($e['l']);
            if ($a['tipo'] === 'recordatorio') {
                if (!$noMas && !$leido) {
                    $franjas[] = $a['id'];
                }
                continue;
            }
            if ($noMas || $leido) {
                continue;
            }
            if ($a['tipo'] === 'urgente' && !empty($e['m'])) {
                $ventanaUrgentePendiente ??= $a['id'];   // ya salió y no se leyó: sigue saliendo
            } elseif (empty($e['m'])) {
                $candidatas[] = $a;
            }
        }
        usort($candidatas, fn($x, $y) => [$x['tipo'] === 'urgente' ? 0 : 1, -$x['desde'], -$x['id']] <=> [$y['tipo'] === 'urgente' ? 0 : 1, -$y['desde'], -$y['id']]);
        $ventana = null;
        if ($ventanaUrgentePendiente !== null) {
            $ventana = $ventanaUrgentePendiente;
        } elseif (!$limiteUsado && $candidatas) {
            $ventana = $candidatas[0]['id'];
            $estado['avisos'][$ventana]['m'] = $ahora;
            $estado['dia'] = $hoy;
        }
        // Un urgente nuevo que no pudo ser ventana hoy: franja roja arriba (hasta que se lea o toque su día)
        $franja = null;
        foreach ($candidatas as $c) {
            if ($c['tipo'] === 'urgente' && $c['id'] !== $ventana) {
                $urgenteSinVentana = $c['id'];
                break;
            }
        }
        $franja = $urgenteSinVentana ?? ($franjas[0] ?? null);
        $noLeidos = 0;
        foreach ($ordenados as $a) {
            if (!tukan_avisos_vigente($a, $ahora)) {
                continue;
            }
            $e = $estado['avisos'][$a['id']] ?? [];
            $leido = !empty($e['l']);
            if (!$leido) {
                $noLeidos++;
            }
            $items[] = $a + ['leido' => $leido, 'no_mas' => !empty($e['n'])];
        }
        // Limpieza: lo que ya no llega del Panel se olvida a los 120 días
        $vivos = array_column($avisos, 'id');
        foreach ($estado['avisos'] as $id => $e) {
            if (!in_array($id, $vivos, true) && $ahora - (int) ($e['r'] ?? 0) > 120 * 86400) {
                unset($estado['avisos'][$id]);
            }
        }
        return ['items' => $items, 'ventana' => $ventana, 'franja' => $franja, 'no_leidos' => $noLeidos, 'nuevos' => $nuevos];
    }

    /** Anota lo que hizo el administrador (visto, cerrado, no_mas, clic) en SU estado. Función pura. */
    function tukan_avisos_aplicar_evento(array &$estado, int $aviso, string $evento, string $via, int $ahora): bool
    {
        if (!isset($estado['avisos'][$aviso]) || !is_array($estado['avisos'][$aviso])) {
            return false;   // un aviso que este administrador nunca recibió
        }
        $e = &$estado['avisos'][$aviso];
        switch ($evento) {
            case 'visto':
                $e['v'] ??= $ahora;
                if ($via === 'campana') {
                    $e['l'] ??= $ahora;   // abrirlo en la campanita es leerlo
                }
                return true;
            case 'cerrado':
                $e['v'] ??= $ahora;
                $e['c'] = $ahora;
                $e['l'] = $ahora;
                return true;
            case 'no_mas':
                $e['v'] ??= $ahora;
                $e['c'] = $ahora;
                $e['l'] = $ahora;
                $e['n'] = $ahora;
                return true;
            case 'clic':
                $e['v'] ??= $ahora;
                $e['l'] ??= $ahora;
                $e['k'] = (int) ($e['k'] ?? 0) + 1;
                return true;
        }
        return false;
    }

    /** Contexto de quien mira: ['admin'=>…, 'cli'=>…] o null si no hay que mostrar nada (no es administrador, módulo apagado, sin conector). */
    function tukan_avisos_contexto(): ?array
    {
        $c = tukan_avisos_config();
        try {
            if (tukan_avisos_conector() === null || tukan_avisos_dir() === null || !is_callable($c['admin'])) {
                return null;
            }
            $admin = ($c['admin'])();
            if (!is_array($admin) || !is_scalar($admin['id'] ?? null) || (string) $admin['id'] === '') {
                return null;
            }
            if (is_callable($c['activo']) && !($c['activo'])()) {
                return null;
            }
            $cli = is_callable($c['cliente']) ? ($c['cliente'])() : null;
            $ref = is_array($cli) && is_scalar($cli['ref'] ?? null) && preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', (string) $cli['ref']) ? (string) $cli['ref'] : 'unico';
            $plan = is_array($cli) && is_string($cli['plan'] ?? null) && preg_match('/^[A-Za-z0-9_.:-]{1,40}$/', $cli['plan']) ? $cli['plan'] : null;
            return ['admin' => ['id' => (string) $admin['id'], 'nombre' => is_string($admin['nombre'] ?? null) ? $admin['nombre'] : ''], 'cli' => ['ref' => $ref, 'plan' => $plan]];
        } catch (Throwable $e) {
            return null;   // un fallo de los datos del programa jamás rompe la página
        }
    }

    function tukan_avisos_csrf(array $ctx): string
    {
        $con = tukan_avisos_conector();
        return substr(hash_hmac('sha256', 'avisos-csrf|' . $ctx['cli']['ref'] . '|' . $ctx['admin']['id'], $con['secreto'] ?? ''), 0, 32);
    }

    /** Lo que se le muestra a este administrador (y se registra lo recibido). Es lo que contesta la consulta ?tukan_avisos=lista. */
    function tukan_avisos_lista(array $ctx, bool $forzar = false): array
    {
        $s = tukan_avisos_sincronizar($ctx['cli'], $forzar);
        if (!$s['activo']) {
            return ['ok' => true, 'activo' => false, 'items' => [], 'ventana' => null, 'franja' => null, 'no_leidos' => 0];
        }
        $dir = tukan_avisos_dir();
        $ahora = tukan_avisos_ahora();
        $archivo = $dir . '/admin_' . substr(hash('sha256', $ctx['cli']['ref'] . '|' . $ctx['admin']['id']), 0, 24) . '.json';
        $res = tukan_avisos_json_cambiar($archivo, function (array &$estado) use ($s, $ahora) {
            return tukan_avisos_decidir($s['avisos'], $estado, $ahora);
        });
        if (!is_array($res)) {
            return ['ok' => true, 'activo' => false, 'items' => [], 'ventana' => null, 'franja' => null, 'no_leidos' => 0];
        }
        $ref = tukan_avisos_admin_ref($ctx['admin']['id']);
        foreach ($res['nuevos'] as $id) {
            tukan_avisos_evento_panel($id, 'recibido', $ref, $ctx['cli']['ref']);
        }
        tukan_avisos_vaciar_cola();
        $items = array_map(fn($a) => [
            'id' => $a['id'], 'tipo' => $a['tipo'], 'titulo' => tukan_avisos_tr($a['titulo']), 'texto' => tukan_avisos_tr($a['texto']), 'imagen' => $a['imagen'],
            'boton' => $a['boton'] ? ['texto' => tukan_avisos_tr($a['boton']['texto']), 'url' => $a['boton']['url']] : null,
            'desde' => $a['desde'], 'hasta' => $a['hasta'], 'leido' => $a['leido'], 'repetir_dias' => $a['repetir_dias'],
        ], $res['items']);
        return ['ok' => true, 'activo' => true, 'items' => $items, 'ventana' => $res['ventana'], 'franja' => $res['franja'], 'no_leidos' => $res['no_leidos']];
    }

    /** Lo que hizo el administrador: se anota para él y se avisa al Panel (estadística). Con aviso 0 y evento «todo_leido» marca todo como leído. */
    function tukan_avisos_registrar(array $ctx, int $aviso, string $evento, string $via): array
    {
        $dir = tukan_avisos_dir();
        $ahora = tukan_avisos_ahora();
        $archivo = $dir . '/admin_' . substr(hash('sha256', $ctx['cli']['ref'] . '|' . $ctx['admin']['id']), 0, 24) . '.json';
        $copia = tukan_avisos_json_leer($dir . '/copia_' . substr(hash('sha256', (tukan_avisos_conector()['id'] ?? '') . '|' . $ctx['cli']['ref']), 0, 24) . '.json');
        $vigentes = array_values(array_filter(is_array($copia['avisos'] ?? null) ? $copia['avisos'] : [], fn($a) => is_array($a) && is_int($a['id'] ?? null) && tukan_avisos_vigente($a, $ahora)));
        $res = tukan_avisos_json_cambiar($archivo, function (array &$estado) use ($aviso, $evento, $via, $ahora, $vigentes) {
            $vistos = [];
            $ok = true;
            if ($evento === 'todo_leido') {
                foreach ($vigentes as $a) {
                    if (tukan_avisos_aplicar_evento($estado, $a['id'], 'visto', 'campana', $ahora)) {
                        $vistos[] = $a['id'];
                    }
                }
            } else {
                $ok = tukan_avisos_aplicar_evento($estado, $aviso, $evento, $via, $ahora);
                if ($ok) {
                    $vistos[] = $aviso;
                }
            }
            $no = 0;
            foreach ($vigentes as $a) {
                if (empty($estado['avisos'][$a['id']]['l'])) {
                    $no++;
                }
            }
            return ['ok' => $ok, 'no_leidos' => $no, 'vistos' => $vistos];
        });
        if (!is_array($res) || !$res['ok']) {
            return ['ok' => false, 'no_leidos' => 0];
        }
        $ref = tukan_avisos_admin_ref($ctx['admin']['id']);
        foreach ($res['vistos'] as $id) {
            tukan_avisos_evento_panel($id, $evento === 'todo_leido' ? 'visto' : $evento, $ref, $ctx['cli']['ref']);
        }
        tukan_avisos_vaciar_cola();
        return ['ok' => true, 'no_leidos' => $res['no_leidos']];
    }

    // ------------------------------------------------------------------ la consulta de la campanita

    function tukan_avisos_responder(int $http, array $datos): never
    {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        exit;
    }

    /**
     * Atiende ?tukan_avisos=lista (GET) y ?tukan_avisos=evento (POST JSON) y TERMINA la página. Llamar al arrancar el programa, después de abrir
     * la sesión y de tukan_avisos_config(). Si la petición no es de los avisos, no hace nada.
     */
    function tukan_avisos_iniciar(): void
    {
        $que = $_GET['tukan_avisos'] ?? null;
        if (!is_string($que) || !in_array($que, ['lista', 'evento'], true) || PHP_SAPI === 'cli') {
            return;
        }
        try {
            $ctx = tukan_avisos_contexto();
            if ($ctx === null) {
                tukan_avisos_responder(200, ['ok' => true, 'activo' => false, 'items' => [], 'ventana' => null, 'franja' => null, 'no_leidos' => 0]);
            }
            $sitio = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin'));
            if (!in_array($sitio, ['same-origin', 'none'], true) || ($_SERVER['HTTP_X_TUKAN_AVISOS'] ?? '') !== '1') {
                tukan_avisos_responder(403, ['ok' => false, 'error' => 'no']);
            }
            if ($que === 'lista') {
                if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
                    tukan_avisos_responder(405, ['ok' => false, 'error' => 'metodo']);
                }
                $r = tukan_avisos_lista($ctx) + ['csrf' => tukan_avisos_csrf($ctx)];
                tukan_avisos_responder(200, $r);
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                tukan_avisos_responder(405, ['ok' => false, 'error' => 'metodo']);
            }
            $b = json_decode((string) file_get_contents('php://input', false, null, 0, 2049), true);
            if (!is_array($b) || !is_string($b['csrf'] ?? null) || !hash_equals(tukan_avisos_csrf($ctx), $b['csrf'])) {
                tukan_avisos_responder(403, ['ok' => false, 'error' => 'csrf']);
            }
            $evento = (string) ($b['evento'] ?? '');
            $via = in_array($b['via'] ?? '', ['ventana', 'franja', 'campana'], true) ? $b['via'] : 'ventana';
            if (!in_array($evento, ['visto', 'cerrado', 'no_mas', 'clic', 'todo_leido'], true) || ($evento !== 'todo_leido' && !is_int($b['aviso'] ?? null))) {
                tukan_avisos_responder(422, ['ok' => false, 'error' => 'datos']);
            }
            tukan_avisos_responder(200, tukan_avisos_registrar($ctx, (int) ($b['aviso'] ?? 0), $evento, $via));
        } catch (Throwable $e) {
            error_log('tukan_avisos: ' . $e->getMessage());
            tukan_avisos_responder(200, ['ok' => true, 'activo' => false, 'items' => [], 'ventana' => null, 'franja' => null, 'no_leidos' => 0]);
        }
    }

    // ------------------------------------------------------------------ la pantalla (campanita, ventana y franja)

    /** Textos de la pantalla (se traducen con tukan_tr si el programa lo tiene). */
    function tukan_avisos_textos(): array
    {
        $t = ['Avisos' => 'Avisos', 'Entendido' => 'Entendido', 'No mostrar más' => 'No mostrar más', 'Cerrar' => 'Cerrar', 'Urgente' => 'Urgente', 'Novedad' => 'Novedad',
              'Promoción' => 'Promoción', 'Recordatorio' => 'Recordatorio', 'No tienes avisos.' => 'No tienes avisos.', 'Marcar todo como leído' => 'Marcar todo como leído',
              'Aviso nuevo' => 'Aviso nuevo', 'Aviso urgente sin leer' => 'Aviso urgente sin leer', 'Ver aviso' => 'Ver aviso'];
        return array_map('tukan_avisos_tr', $t);
    }

    /**
     * El HTML de la campanita 🔔 (poner UNA vez en la barra de arriba, solo para administradores) con la ventana y la franja. Vacío si no
     * hay que mostrar nada. No habla con el Panel: el JavaScript pide la lista a ?tukan_avisos=lista cuando la página ya cargó.
     */
    function tukan_avisos_html(): string
    {
        $ctx = tukan_avisos_contexto();
        if ($ctx === null) {
            return '';
        }
        $n = tukan_avisos_config()['nonce'];
        $nonce = is_callable($n) && is_string($v = $n()) && $v !== '' ? ' nonce="' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '"' : '';
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $url = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?') ?: '/';
        $t = tukan_avisos_textos();
        return "<!--notr-->\n<style$nonce>" . TUKAN_AVISOS_CSS . "</style>\n"
            . '<span id="tkav-raiz" class="tkav-raiz" hidden data-url="' . $h($url) . '" data-csrf="' . $h(tukan_avisos_csrf($ctx)) . '" data-t="' . $h((string) json_encode($t, JSON_UNESCAPED_UNICODE)) . '">'
            . '<button type="button" class="tkav-campana" aria-haspopup="dialog" aria-expanded="false" aria-label="' . $h($t['Avisos']) . '" title="' . $h($t['Avisos']) . '">'
            . '<span aria-hidden="true">🔔</span><span class="tkav-n" hidden></span></button></span>'
            . "\n<script$nonce>" . TUKAN_AVISOS_JS . "</script>\n<!--/notr-->\n";
    }

    define('TUKAN_AVISOS_CSS', <<<'CSS'
.tkav-raiz{display:inline-block;position:relative}.tkav-raiz[hidden]{display:none}
.tkav-campana{position:relative;background:transparent;border:0;cursor:pointer;font-size:20px;line-height:1;padding:6px 8px;border-radius:8px;color:inherit}
.tkav-campana:hover,.tkav-campana:focus-visible{background:rgba(127,127,127,.18)}
.tkav-n{position:absolute;top:0;right:0;min-width:17px;height:17px;border-radius:9px;background:#d92d20;color:#fff;font:700 11px/17px system-ui,sans-serif;text-align:center;padding:0 4px;box-sizing:border-box}
.tkav-n[hidden]{display:none}
.tkav-panel,.tkav-modal,.tkav-franja{font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#1c1f26;box-sizing:border-box}
.tkav-panel *,.tkav-modal *,.tkav-franja *{box-sizing:border-box}
.tkav-panel{position:fixed;top:56px;right:12px;width:min(390px,calc(100vw - 24px));max-height:min(70vh,560px);overflow:auto;background:#fff;border:1px solid #d6d9e0;border-radius:12px;box-shadow:0 12px 40px rgba(0,0,0,.25);z-index:2147482000}
.tkav-panel[hidden],.tkav-modal[hidden],.tkav-franja[hidden]{display:none}
.tkav-ph{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid #e6e8ee;font-weight:700}
.tkav-link{background:none;border:0;color:#1b5fd0;cursor:pointer;font:inherit;font-size:13px;padding:2px 0;text-decoration:underline}
.tkav-vacio{padding:22px 14px;text-align:center;color:#667085}
.tkav-item{border-bottom:1px solid #eef0f4}.tkav-item:last-child{border-bottom:0}
.tkav-ih{display:flex;gap:8px;align-items:flex-start;width:100%;background:none;border:0;text-align:left;cursor:pointer;padding:11px 14px;font:inherit;color:inherit}
.tkav-ih:hover{background:#f6f7fa}
.tkav-punto{flex:0 0 9px;height:9px;border-radius:50%;background:#1b5fd0;margin-top:7px}.tkav-punto.l{background:transparent}
.tkav-it{flex:1;min-width:0}.tkav-it b{display:block;font-weight:600;word-wrap:break-word}.tkav-it small{color:#667085;font-size:12px}
.tkav-cuerpo{padding:0 14px 14px 31px}.tkav-cuerpo[hidden]{display:none}
.tkav-chip{display:inline-block;font:600 11px/1 system-ui,sans-serif;padding:3px 7px;border-radius:9px;background:#e8f0fe;color:#1b4fa8;margin-right:6px;text-transform:uppercase;letter-spacing:.03em}
.tkav-chip.promocion{background:#e6f6ec;color:#127a3d}.tkav-chip.recordatorio{background:#fff3d6;color:#8a5a00}.tkav-chip.urgente{background:#fde8e6;color:#b42318}
.tkav-texto{margin:8px 0;word-wrap:break-word;overflow-wrap:anywhere}
.tkav-img{display:block;max-width:100%;max-height:240px;border-radius:8px;margin:8px 0;object-fit:contain}
.tkav-boton{display:inline-block;background:#1b5fd0;color:#fff!important;text-decoration:none;border-radius:8px;padding:9px 16px;font-weight:600;margin:4px 8px 4px 0}
.tkav-boton:hover{background:#174fad}
.tkav-fondo{position:fixed;inset:0;background:rgba(15,18,25,.55);z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px}
.tkav-fondo[hidden]{display:none}
.tkav-modal{background:#fff;border-radius:14px;width:min(520px,100%);max-height:90vh;overflow:auto;padding:22px 22px 18px;box-shadow:0 20px 60px rgba(0,0,0,.4);position:relative}
.tkav-modal.urgente{border-top:6px solid #d92d20}
.tkav-modal h2{margin:6px 0 4px;font-size:20px;line-height:1.25;color:#1c1f26}
.tkav-x{position:absolute;top:8px;right:8px;background:none;border:0;font-size:22px;line-height:1;cursor:pointer;color:#667085;padding:6px 10px;border-radius:8px}
.tkav-x:hover{background:#f0f1f4}
.tkav-pie{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:14px}
.tkav-sec{background:#fff;color:#1c1f26;border:1px solid #c5cad4;border-radius:8px;padding:9px 16px;font:inherit;font-weight:600;cursor:pointer}
.tkav-sec:hover{background:#f3f4f7}
.tkav-franja{display:flex;gap:10px;align-items:center;justify-content:space-between;background:#fff3d6;color:#4a3300;border-bottom:1px solid #f0d58a;padding:8px 14px}
.tkav-franja.urgente{background:#fde8e6;color:#7a1710;border-bottom-color:#f3b4ae}
.tkav-franja .tkav-ft{flex:1;min-width:0;word-wrap:break-word}.tkav-franja .tkav-ft b{margin-right:6px}
.tkav-franja button{background:none;border:0;cursor:pointer;font:inherit;color:inherit;text-decoration:underline;padding:4px}
.tkav-franja a{color:inherit;font-weight:600}
@media (prefers-reduced-motion:no-preference){.tkav-modal{animation:tkavin .18s ease-out}@keyframes tkavin{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}}
CSS
    );

    define('TUKAN_AVISOS_JS', <<<'JS'
(function(){
  var raiz=document.getElementById('tkav-raiz');
  if(!raiz||raiz.getAttribute('data-listo'))return;
  raiz.setAttribute('data-listo','1');
  var URL_=raiz.getAttribute('data-url'),CSRF=raiz.getAttribute('data-csrf'),T={};
  try{T=JSON.parse(raiz.getAttribute('data-t')||'{}')}catch(e){}
  var boton=raiz.querySelector('.tkav-campana'),num=raiz.querySelector('.tkav-n');
  var datos=null,panel=null,fondo=null,franja=null,abiertoVisto={},vistoFr={};
  function tr(k){return T[k]||k}
  function el(tag,cls,txt){var n=document.createElement(tag);if(cls)n.className=cls;if(txt!=null)n.textContent=txt;return n}
  function tipoTxt(t){return t==='urgente'?tr('Urgente'):t==='promocion'?tr('Promoción'):t==='recordatorio'?tr('Recordatorio'):tr('Novedad')}
  function chip(t){return el('span','tkav-chip '+t,tipoTxt(t))}
  /* Texto simple: **negrita** y saltos de línea. Todo con textContent: nunca se interpreta HTML. */
  function escribir(cont,s){
    String(s||'').split('\n').forEach(function(linea,i){
      if(i)cont.appendChild(el('br'));
      linea.split('**').forEach(function(p,j){if(!p)return;cont.appendChild(j%2?el('b',null,p):document.createTextNode(p))});
    });
  }
  function seguro(u){return typeof u==='string'&&(/^https:\/\/[^\s<>"']+$/.test(u)||(u.charAt(0)==='/'&&u.charAt(1)!=='/'&&!/[\s<>"'\\]/.test(u)))}
  function llamar(evento,id,via){
    return fetch(URL_+'?tukan_avisos=evento',{method:'POST',credentials:'same-origin',keepalive:true,
      headers:{'Content-Type':'application/json','X-Tukan-Avisos':'1'},body:JSON.stringify({csrf:CSRF,evento:evento,aviso:id,via:via})})
      .then(function(r){return r.ok?r.json():null}).then(function(j){if(j&&j.ok&&typeof j.no_leidos==='number')pintarNumero(j.no_leidos);return j}).catch(function(){return null});
  }
  function item(id){for(var i=0;datos&&i<datos.items.length;i++)if(datos.items[i].id===id)return datos.items[i];return null}
  function marcar(id,campo){var a=item(id);if(a){a[campo]=true}}
  function pintarNumero(n){num.textContent=n>99?'99+':String(n);num.hidden=!n;if(datos)datos.no_leidos=n;
    boton.setAttribute('aria-label',tr('Avisos')+(n?' ('+n+')':''))}
  function cuerpo(a,via){
    var c=el('div');
    if(a.imagen){var im=el('img','tkav-img');im.alt='';im.referrerPolicy='no-referrer';im.loading='lazy';im.src=a.imagen;im.onerror=function(){im.remove()};c.appendChild(im)}
    if(a.texto){var p=el('div','tkav-texto');escribir(p,a.texto);c.appendChild(p)}
    if(a.boton&&seguro(a.boton.url)){
      var b=el('a','tkav-boton',a.boton.texto);b.href=a.boton.url;
      if(a.boton.url.charAt(0)!=='/'){b.target='_blank';b.rel='noopener noreferrer'}
      b.addEventListener('click',function(){marcar(a.id,'leido');llamar('clic',a.id,via)});
      c.appendChild(b);
    }
    return c;
  }
  /* ---------- ventana ---------- */
  function cerrarVentana(){if(fondo){fondo.remove();fondo=null;document.removeEventListener('keydown',teclas,true)}if(anterior&&anterior.focus)try{anterior.focus()}catch(e){}}
  var anterior=null,ventanaActual=null;
  function teclas(e){
    if(!fondo)return;
    if(e.key==='Escape'&&ventanaActual&&ventanaActual.tipo!=='urgente'){e.preventDefault();cerrar(ventanaActual,'cerrado')}
    if(e.key==='Tab'){var f=fondo.querySelectorAll('button,a[href]');if(!f.length)return;var p=f[0],u=f[f.length-1];
      if(e.shiftKey&&document.activeElement===p){e.preventDefault();u.focus()}else if(!e.shiftKey&&document.activeElement===u){e.preventDefault();p.focus()}}
  }
  function cerrar(a,evento){marcar(a.id,'leido');llamar(evento,a.id,'ventana');cerrarVentana();recontar()}
  function recontar(){var n=0;(datos&&datos.items||[]).forEach(function(a){if(!a.leido)n++});pintarNumero(n)}
  function abrirVentana(a){
    anterior=document.activeElement;ventanaActual=a;
    fondo=el('div','tkav-fondo');
    var m=el('div','tkav-modal'+(a.tipo==='urgente'?' urgente':''));m.setAttribute('role','dialog');m.setAttribute('aria-modal','true');
    var h=el('h2',null,a.titulo);h.id='tkav-t';m.setAttribute('aria-labelledby','tkav-t');
    if(a.tipo!=='urgente'){var x=el('button','tkav-x','×');x.type='button';x.setAttribute('aria-label',tr('Cerrar'));x.addEventListener('click',function(){cerrar(a,'cerrado')});m.appendChild(x)}
    m.appendChild(chip(a.tipo));m.appendChild(h);m.appendChild(cuerpo(a,'ventana'));
    var pie=el('div','tkav-pie');
    var ok=el('button','tkav-boton',tr('Entendido'));ok.type='button';ok.style.border='0';ok.style.cursor='pointer';ok.style.font='inherit';ok.style.fontWeight='600';
    ok.addEventListener('click',function(){cerrar(a,'cerrado')});pie.appendChild(ok);
    if(a.tipo!=='urgente'){var nm=el('button','tkav-sec',tr('No mostrar más'));nm.type='button';nm.addEventListener('click',function(){cerrar(a,'no_mas')});pie.appendChild(nm)}
    m.appendChild(pie);fondo.appendChild(m);
    if(a.tipo!=='urgente')fondo.addEventListener('mousedown',function(e){if(e.target===fondo)cerrar(a,'cerrado')});
    document.body.appendChild(fondo);document.addEventListener('keydown',teclas,true);ok.focus();
    llamar('visto',a.id,'ventana');
  }
  /* ---------- franja de arriba ---------- */
  function mostrarFranja(a){
    franja=el('div','tkav-franja'+(a.tipo==='urgente'?' urgente':''));franja.setAttribute('role',a.tipo==='urgente'?'alert':'status');
    var t=el('div','tkav-ft');t.appendChild(el('b',null,a.tipo==='urgente'?tr('Aviso urgente sin leer'):a.titulo));
    if(a.tipo==='urgente'){var v=el('button',null,tr('Ver aviso'));v.type='button';v.addEventListener('click',function(){abrirPanel(a.id)});t.appendChild(v)}
    else{if(a.texto){var s=el('span');escribir(s,a.texto.split('\n')[0]);t.appendChild(s)}
      if(a.boton&&seguro(a.boton.url)){var l=el('a',null,' '+a.boton.texto);l.href=a.boton.url;if(a.boton.url.charAt(0)!=='/'){l.target='_blank';l.rel='noopener noreferrer'}
        l.addEventListener('click',function(){marcar(a.id,'leido');llamar('clic',a.id,'franja')});t.appendChild(l)}}
    franja.appendChild(t);
    if(a.tipo!=='urgente'){var c=el('button',null,tr('Cerrar'));c.type='button';c.addEventListener('click',function(){marcar(a.id,'leido');llamar('cerrado',a.id,'franja');franja.remove();franja=null;recontar()});franja.appendChild(c)}
    document.body.insertBefore(franja,document.body.firstChild);
    if(!vistoFr[a.id]){vistoFr[a.id]=1;llamar('visto',a.id,'franja')}
  }
  /* ---------- campanita ---------- */
  function fecha(ts){try{return new Date(ts*1000).toLocaleDateString(document.documentElement.lang||undefined,{day:'numeric',month:'short'})}catch(e){return ''}}
  function pintarPanel(abrirId){
    panel.textContent='';
    var cab=el('div','tkav-ph');cab.appendChild(el('span',null,tr('Avisos')));
    var items=datos.items;
    if(items.length){var t=el('button','tkav-link',tr('Marcar todo como leído'));t.type='button';t.addEventListener('click',function(){
      items.forEach(function(a){a.leido=true});llamar('todo_leido',0,'campana');pintarNumero(0);pintarPanel()});cab.appendChild(t)}
    panel.appendChild(cab);
    if(!items.length){panel.appendChild(el('div','tkav-vacio',tr('No tienes avisos.')));return}
    items.forEach(function(a){
      var it=el('div','tkav-item');var h=el('button','tkav-ih');h.type='button';h.setAttribute('aria-expanded','false');
      h.appendChild(el('span','tkav-punto'+(a.leido?' l':'')));
      var tx=el('span','tkav-it');var b=el('b',null,a.titulo);tx.appendChild(chip(a.tipo));tx.appendChild(b);tx.appendChild(el('small',null,fecha(a.desde)));h.appendChild(tx);
      var c=el('div','tkav-cuerpo');c.hidden=true;c.appendChild(cuerpo(a,'campana'));
      function alternar(){var abre=c.hidden;c.hidden=!abre;h.setAttribute('aria-expanded',abre?'true':'false');
        if(abre&&!abiertoVisto[a.id]){abiertoVisto[a.id]=1;if(!a.leido){a.leido=true;h.firstChild.className='tkav-punto l';recontar()}llamar('visto',a.id,'campana')}}
      h.addEventListener('click',alternar);it.appendChild(h);it.appendChild(c);panel.appendChild(it);
      if(abrirId===a.id)alternar();
    });
  }
  function abrirPanel(id){
    if(!panel){panel=el('div','tkav-panel');panel.hidden=true;panel.setAttribute('role','dialog');panel.setAttribute('aria-label',tr('Avisos'));document.body.appendChild(panel)}
    pintarPanel(id);panel.hidden=false;boton.setAttribute('aria-expanded','true');
  }
  function cerrarPanel(){if(panel){panel.hidden=true}boton.setAttribute('aria-expanded','false')}
  boton.addEventListener('click',function(e){e.stopPropagation();if(!datos)return;if(panel&&!panel.hidden)cerrarPanel();else abrirPanel()});
  document.addEventListener('click',function(e){if(!panel||panel.hidden)return;var ruta=e.composedPath?e.composedPath():[];if(ruta.indexOf(panel)<0&&ruta.indexOf(raiz)<0)cerrarPanel()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&panel&&!panel.hidden&&!fondo)cerrarPanel()});
  /* ---------- pedir la lista (cuando la página ya cargó) ---------- */
  fetch(URL_+'?tukan_avisos=lista',{credentials:'same-origin',headers:{'X-Tukan-Avisos':'1'}})
    .then(function(r){return r.ok?r.json():null})
    .then(function(j){
      if(!j||!j.ok||!j.activo||!Array.isArray(j.items))return;
      datos=j;CSRF=j.csrf||CSRF;raiz.hidden=false;pintarNumero(j.no_leidos||0);
      if(j.ventana){var a=item(j.ventana);if(a)abrirVentana(a)}
      if(j.franja&&j.franja!==j.ventana){var f=item(j.franja);if(f)mostrarFranja(f)}
    }).catch(function(){});
})();
JS
    );

    // ------------------------------------------------------------------ probar desde la consola

    if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath((string) $argv[0]) === __FILE__) {
        if (($argv[1] ?? '') !== 'probar') {
            fwrite(STDERR, "Uso: php tukan_avisos.php probar [ruta/config/.env] [id-del-cliente]\n");
            exit(1);
        }
        tukan_avisos_config(['env' => $argv[2] ?? null, 'dir' => sys_get_temp_dir() . '/tukan_avisos_prueba_' . getmypid(), 'espera' => 8]);
        $con = tukan_avisos_conector();
        if ($con === null) {
            echo "AVISOS: SIN CONECTAR (faltan TUKAN_CENTRAL_ID, TUKAN_CENTRAL_SECRET o TUKAN_CENTRAL_URL; corre conectar_central.sh)\n";
            exit(1);
        }
        $r = tukan_avisos_sincronizar(['ref' => $argv[3] ?? 'unico', 'plan' => null], true);
        @array_map('unlink', glob(sys_get_temp_dir() . '/tukan_avisos_prueba_' . getmypid() . '/*') ?: []);
        @rmdir(sys_get_temp_dir() . '/tukan_avisos_prueba_' . getmypid());
        if ($r['error'] !== null) {
            echo "AVISOS: FALLA ({$r['error']}) hablando con {$con['url']}\n";
            exit(1);
        }
        echo 'AVISOS: FUNCIONAN con ' . $con['url'] . ' · ' . ($r['activo'] ? count($r['avisos']) . ' aviso(s) para este cliente' : 'apagados para este programa o cliente') . "\n";
        exit(0);
    }
}
