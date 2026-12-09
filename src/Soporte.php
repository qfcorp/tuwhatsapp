<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;

/**
 * Bot de soporte Tukán (28 nov 2026). Cuando Tukán maneja un programa POR el cliente (vocalías, listas), el cliente le escribe
 * a este mismo WhatsApp y manda la foto o la lista. Aquí solo se RECIBE: el pedido va al Panel Tukán Central (soporte_api.php),
 * que lo lee con IA y se lo manda a Dimitry por Telegram con botones. Nada se cambia en ningún programa sin que él apruebe.
 *
 *  - Un número desconocido sigue exactamente igual que siempre (ventas / atención). Solo los números que el Panel tiene
 *    registrados como autorizados de un cliente (máximo 4 por cliente) entran al modo soporte.
 *  - El cliente siempre puede volver a ventas (opción 4) o hablar con una persona (opción 3).
 *  - Si algo falla (Panel caído, foto rara), el mensaje igual queda en el chat y se pasa a una persona. Nunca se pierde.
 *  - Lo que escribe o muestra el cliente es DATO: este código nunca lo obedece ni lo mezcla con instrucciones.
 *
 * Se prende con SOPORTE_ACTIVO=1 en config/.env (y necesita el conector con el Panel: TUKAN_CENTRAL_ID y TUKAN_CENTRAL_SECRET).
 */
final class Soporte
{
    public const CACHE_SI = 300;          // segundos que se recuerda que un número SÍ es de un cliente
    public const CACHE_NO = 120;          // y que NO lo es (así los mensajes de ventas no le piden nada al Panel cada vez)
    public const MENU_SI_PASARON = 7200;  // pasadas 2 horas sin hablar, vuelve a salir el menú
    public const HUMANO_SEGUNDOS = 14400; // «hablar con una persona»: el bot calla 4 horas
    public const VENTAS_SEGUNDOS = 86400; // «ventas»: el flujo de ventas manda 24 horas
    public const TEXTO_LARGO = 30;        // un texto así de largo sin haber elegido nada se toma como pedido
    public const MAX_FOTO = 5242880;
    public const MAX_ARCHIVO = 5242880;   // Excel, CSV o PDF: lo mismo que acepta el Panel      // 5 MB: lo mismo que acepta el Panel
    public const ESPERA_PANEL = 45;       // segundos (la IA lee la foto mientras tanto)

    public static function activo(): bool
    {
        return trim((string) getenv('SOPORTE_ACTIVO')) === '1' && TukanCentral::config() !== null;
    }

    // ------------------------------------------------------------------
    // Hablar con el Panel
    // ------------------------------------------------------------------

    /**
     * Le pide algo a soporte_api.php del Panel. Siempre devuelve ['ok'=>bool, ...]; si no se pudo hablar con el Panel,
     * ['ok'=>false,'codigo'=>'red'] (nunca lanza error). $http se usa en las pruebas: fn(string $url, string $cuerpo, string $token): ?string.
     */
    public static function llamar(array $cuerpoArr, int $espera = 10, ?callable $http = null): array
    {
        $c = TukanCentral::config();
        $red = ['ok' => false, 'codigo' => 'red'];
        if ($c === null) {
            return $red;
        }
        $cuerpo = (string) json_encode($cuerpoArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ahora = time();
        $token = TukanCentral::firmar(['v' => 2, 'tipo' => 'soporte', 'inst' => $c['id'], 'email' => 'sistema@tukanec.com', 'nombre' => TukanCentral::NOMBRE,
            'rol' => 'dueno', 'iat' => $ahora, 'exp' => $ahora + 30, 'nonce' => bin2hex(random_bytes(16)),
            'bh' => TukanCentral::b64(hash('sha256', $cuerpo, true))], $c['secreto']);
        $url = TukanCentral::urlCentral() . '/soporte_api.php';
        if ($http !== null) {
            $r = $http($url, $cuerpo, $token);
        } else {
            if (!function_exists('curl_init')) {
                return $red;
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => $espera, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Tukan-Token: ' . $token]]);
            $r = curl_exec($ch);
            curl_close($ch);
            $r = $r === false ? null : (string) $r;
        }
        $j = $r === null ? null : json_decode($r, true);
        return is_array($j) && array_key_exists('ok', $j) ? $j : $red;
    }

    /**
     * ¿Este número es de un cliente con soporte? Devuelve su registro del Panel o null. Con memoria corta en la base:
     * un mensaje de ventas no espera al Panel. Si el Panel no contesta, null (se sigue como venta) y no se guarda nada.
     * @return ?array{numero_id:int, programa:string, cliente_nombre:string, nombre:string}
     */
    public static function identificar(PDO $db, string $telefono, ?callable $http = null, ?DateTimeImmutable $ahora = null): ?array
    {
        $ahora ??= new DateTimeImmutable();
        $tel = preg_replace('/\D+/', '', $telefono);
        if (strlen((string) $tel) < 8) {
            return null;
        }
        $st = $db->prepare('SELECT coincidencias FROM soporte_cache WHERE telefono = ? AND hasta > ?');
        $st->execute([$tel, $ahora->format('c')]);
        $guardado = $st->fetchColumn();
        if ($guardado !== false) {
            $lista = json_decode((string) $guardado, true);
        } else {
            $r = self::llamar(['accion' => 'identificar', 'telefono' => $tel], 8, $http);
            if (empty($r['ok']) || !is_array($r['coincidencias'] ?? null)) {
                return null;
            }
            $lista = array_values(array_filter($r['coincidencias'], fn ($x) => is_array($x) && (int) ($x['numero_id'] ?? 0) > 0));
            $seg = $lista ? self::CACHE_SI : self::CACHE_NO;
            $db->prepare('INSERT INTO soporte_cache (telefono, coincidencias, hasta) VALUES (?, ?, ?)
                          ON CONFLICT (telefono) DO UPDATE SET coincidencias = EXCLUDED.coincidencias, hasta = EXCLUDED.hasta')
               ->execute([$tel, json_encode($lista, JSON_UNESCAPED_UNICODE), $ahora->modify("+$seg seconds")->format('c')]);
        }
        if (!is_array($lista) || !$lista) {
            return null;
        }
        $x = $lista[0];   // si hay varios clientes (equipo de Tukán), alLlegar pregunta cuál; aquí va el primero
        return ['numero_id' => (int) $x['numero_id'], 'programa' => (string) ($x['programa'] ?? ''),
                'cliente_nombre' => (string) ($x['cliente_nombre'] ?? ''), 'nombre' => (string) ($x['nombre'] ?? ''), 'todos' => $lista, 'consultas' => is_array($x['consultas'] ?? null) ? array_values(array_filter($x['consultas'], 'is_string')) : []];
    }

    // ------------------------------------------------------------------
    // La conversación
    // ------------------------------------------------------------------

    /** «tabla Abierta» / «goleadores Máster» → ['torneo' => 'abierta', 'que' => 'tabla'|'goleadores']. */
    public static function filtrosTabla(string $limpio, string $palabra): array
    {
        $t = trim(preg_replace('/^(tabla|posiciones|goleadores)\s*/u', '', $limpio) ?? '');
        $t = trim(preg_replace('/\b(de|del|la|el|los|las|torneo|campeonato|categoria|categoría)\b/u', ' ', $t) ?? '');
        return ['torneo' => mb_substr(trim(preg_replace('/\s+/u', ' ', $t) ?? ''), 0, 60), 'que' => $palabra === 'goleadores' ? 'goleadores' : 'tabla'];
    }

    /**
     * «partidos Abierta sábado» → ['torneo' => 'abierta', 'desde' => ..., 'hasta' => ...]. Las palabras de día se leen aparte;
     * lo que sobra es el campeonato (el programa decide si coincide con uno solo; si no, lo dice).
     * @return array<string,string>
     */
    public static function filtrosPartidos(string $limpio, DateTimeImmutable $ahora): array
    {
        $t = preg_replace('/^(partidos|links?|enlaces|hojas?)\s*/u', '', $limpio) ?? '';
        $f = [];
        $dia = fn (string $d) => $ahora->modify($d)->format('Y-m-d');
        if (preg_match('/\bfin de semana\b/u', $t)) {
            $sab = $ahora->format('N') === '7' ? $ahora->modify('-1 day') : ($ahora->format('N') === '6' ? $ahora : $ahora->modify('next saturday'));
            $f['desde'] = $ahora->format('N') === '5' || $ahora->format('N') === '6' || $ahora->format('N') === '7' ? $ahora->format('Y-m-d') : $sab->modify('-1 day')->format('Y-m-d');
            $f['hasta'] = $sab->modify('+1 day')->format('Y-m-d');
            $t = preg_replace('/\bfin de semana\b/u', ' ', $t) ?? $t;
        } elseif (preg_match('/\bma[ñn]ana\b/u', $t)) {
            $f['desde'] = $dia('+1 day');
            $f['hasta'] = $f['desde'];
            $t = preg_replace('/\bma[ñn]ana\b/u', ' ', $t) ?? $t;
        } elseif (preg_match('/\bhoy\b/u', $t)) {
            $f['desde'] = $ahora->format('Y-m-d');
            $f['hasta'] = $f['desde'];
            $t = preg_replace('/\bhoy\b/u', ' ', $t) ?? $t;
        } else {
            foreach (['lunes' => 'monday', 'martes' => 'tuesday', 'miercoles' => 'wednesday', 'miércoles' => 'wednesday', 'jueves' => 'thursday', 'viernes' => 'friday', 'sabado' => 'saturday', 'sábado' => 'saturday', 'domingo' => 'sunday'] as $es => $en) {
                if (preg_match('/\b' . $es . '\b/u', $t)) {
                    $f['desde'] = $ahora->format('N') === (string) date('N', strtotime($en)) ? $ahora->format('Y-m-d') : $ahora->modify('next ' . $en)->format('Y-m-d');
                    $f['hasta'] = $f['desde'];
                    $t = preg_replace('/\b' . $es . '\b/u', ' ', $t) ?? $t;
                    break;
                }
            }
        }
        $t = trim(preg_replace('/\b(de|del|la|el|los|las|el torneo|torneo|campeonato|categoria|categoría)\b/u', ' ', $t) ?? '');
        $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
        if ($t !== '') {
            $f['torneo'] = mb_substr($t, 0, 60);
        }
        return $f;
    }

    /** Preguntas frecuentes de los administradores de TuVocalía: título corto → respuesta lista para copiar. Sin IA, sin costo. */
    public const FAQ = [
        ['Cambiar el número o el nombre de un jugador', "Escríbeme aquí, por ejemplo:\n«Cambia el número de Pedro Salazar de Bayern al 10»\n«Corrige el nombre de Pedro Salazar de Bayern a Pedro Salazar Vera»\nTe aviso cuando quede hecho. Si el número ya lo usa otro jugador de ese equipo, te lo digo y no cambio nada."],
        ['Dar de baja a un jugador', "Escríbeme: «Da de baja a Pedro Salazar de Bayern». Queda fuera de la plantilla pero su historial (goles y tarjetas) se conserva."],
        ['Inscribir un equipo o pasarlo a otro campeonato', "Escríbeme: «Inscribe a Bayern FC en la Abierta» o «Pasa a Bayern FC de Máster a la Abierta». Si el equipo ya tiene partidos en el campeonato del que sale, no se mueve (para no perder resultados) y te aviso."],
        ['Armar los partidos de un equipo que entró tarde', "Escríbeme: «Arma el fixture de Bayern FC en la Abierta». Le pongo un rival en cada fecha que falta, sin tocar los partidos que ya existen. Si algún rival ya jugó esa fecha, el partido queda pendiente como fecha extra."],
        ['Cambiar fecha, hora o cancha de un partido', "Escríbeme: «Pasa el partido Bayern vs HUB para el sábado 5 de diciembre a las 15:00 en la cancha 2». Solo funciona con partidos que todavía no se juegan."],
        ['Corregir goles o tarjetas de un partido ya jugado', "Escríbeme qué quitar o agregar: «En Bayern vs HUB quita el gol del 9 de Bayern y pon una amarilla al 4 de HUB». El marcador se recalcula solo."],
        ['Cargar la nómina de un equipo', "Mándame el Excel (.xlsx), la foto o pega la lista, y dime el equipo y el campeonato. Mejor con número y nombre completo de cada jugador. Si hay varios campeonatos parecidos te pregunto cuál."],
        ['Ver la agenda, los morosos, la caja o las clases', "Escríbeme una sola palabra: *agenda* (citas de hoy; o *agenda mañana*), *caja*, *morosos*, *clases*, *cartera*, *asistencia*, *recordatorios*, *ordenes* o *mantenimientos*. Respondo con lo que tenga tu programa. Solo leo: no cambio nada."],
        ['Ver la tabla de posiciones o los goleadores', "Escríbeme: *tabla Abierta* o *goleadores Abierta* (con el nombre del campeonato). Te mando la tabla con PJ, PG-PE-PP, diferencia de goles y puntos, o los 15 máximos goleadores."],
        ['Postergar o suspender un partido', "Escríbeme: «Posterga el partido Bayern vs HUB por lluvia» o «Suspende el partido Bayern vs HUB». Queda marcado, sin borrar nada. Después me dices la fecha nueva: «Pasa Bayern vs HUB para el sábado 12 a las 15:00»."],
        ['Sacar los enlaces de vocalía y la hoja para imprimir', "Escribe *5* (o *partidos Abierta sábado*). Te mando, partido por partido, el enlace para el vocal y el enlace de la hoja de vocalía para imprimir. Cada enlace es solo para el vocal de ese partido."],
        ['Subir el acta de un partido', "Escribe *1* y mándame la foto de la hoja de vocalía (varias fotos, una por una). Yo leo goles y tarjetas y tú apruebas antes de que se cargue."],
    ];

    public static function menuFaq(): string
    {
        $t = "Preguntas frecuentes. ¿Cuál necesitas?\n\n";
        foreach (self::FAQ as $i => $f) {
            $t .= ($i + 1) . '. ' . $f[0] . "\n";
        }
        return $t . "\nResponde con el número. Para volver, escribe *menu*. Si tu duda es otra, escríbela con tus palabras o escribe *3* para hablar con una persona.";
    }

    /** El cliente que eligió este contacto (vale 12 horas) o null. @param array[] $todos */
    private static function clienteElegido(PDO $db, int $contactoId, array $todos, DateTimeImmutable $ahora): ?array
    {
        $st = $db->prepare('SELECT numero_id FROM soporte_cliente WHERE contacto_id = ? AND actualizado > ?');
        $st->execute([$contactoId, $ahora->modify('-12 hours')->format('c')]);
        $id = (int) $st->fetchColumn();
        foreach ($todos as $c) {
            if ($id > 0 && (int) $c['numero_id'] === $id) {
                return $c;
            }
        }
        return null;
    }

    private static function guardarCliente(PDO $db, int $contactoId, int $numeroId, DateTimeImmutable $ahora): void
    {
        $db->prepare('INSERT INTO soporte_cliente (contacto_id, numero_id, actualizado) VALUES (?, ?, ?)
                      ON CONFLICT (contacto_id) DO UPDATE SET numero_id = EXCLUDED.numero_id, actualizado = EXCLUDED.actualizado')
           ->execute([$contactoId, $numeroId, $ahora->format('c')]);
    }

    /** @param array[] $lista */
    /** Clientes que coinciden con lo escrito: primero el texto completo; si no, el que más palabras tenga en su nombre o programa («torneo abierto sdq» → «Torneo SDQ»). */
    public static function buscarClientes(array $todos, string $limpio): array
    {
        $nombre = fn (array $c) => mb_strtolower((string) ($c['cliente_nombre'] ?? '') . ' ' . (string) ($c['programa_nombre'] ?? ''));
        $exactos = array_values(array_filter($todos, fn ($c) => str_contains(mb_strtolower((string) ($c['cliente_nombre'] ?? '')), $limpio)));
        if ($exactos) {
            return $exactos;
        }
        if (mb_strlen($limpio) > 40) {   // un texto largo es un pedido, no el nombre de un cliente
            return [];
        }
        $palabras = array_values(array_filter(preg_split('/\s+/u', $limpio) ?: [], fn ($w) => mb_strlen($w) >= 3 && !in_array($w, ['del', 'los', 'las', 'con', 'para'], true)));
        if (!$palabras) {
            return [];
        }
        $mejor = 0;
        $punt = [];
        foreach ($todos as $i => $c) {
            $n = $nombre($c);
            $punt[$i] = count(array_filter($palabras, fn ($w) => str_contains($n, $w)));
            $mejor = max($mejor, $punt[$i]);
        }
        if ($mejor === 0) {
            return [];
        }
        return array_values(array_filter($todos, fn ($c, $i) => $punt[$i] === $mejor, ARRAY_FILTER_USE_BOTH));
    }

    /** ¿Ya se le mandó la lista de clientes a este contacto hace pocos segundos? (evita contestar dos veces a mensajes seguidos) */
    private static function listaReciente(PDO $db, int $contactoId): bool
    {
        $st = $db->prepare("SELECT 1 FROM mensajes WHERE contacto_id = ? AND direccion = 'sale' AND creado > now() - interval '10 seconds' AND texto LIKE '¿Con qué cliente quieres trabajar?%' LIMIT 1");
        $st->execute([$contactoId]);
        return (bool) $st->fetchColumn();
    }

    public static function listaClientes(array $lista, bool $todos): string
    {
        $t = $todos ? "¿Con qué cliente quieres trabajar?\n\n" : "Encontré varios, ¿cuál?\n\n";
        $veces = array_count_values(array_map(fn ($c) => mb_strtolower((string) ($c['cliente_nombre'] ?? '')), $lista));
        foreach (array_slice($lista, 0, 45) as $i => $c) {
            $rep = ($veces[mb_strtolower((string) ($c['cliente_nombre'] ?? ''))] ?? 0) > 1 && ($c['cliente_ref'] ?? '') !== '' ? ' · código ' . $c['cliente_ref'] : '';   // dos clientes con el mismo nombre se distinguen por su código
            $t .= ($i + 1) . '. ' . $c['cliente_nombre'] . (isset($c['programa_nombre']) ? ' (' . $c['programa_nombre'] . $rep . ')' : ($rep !== '' ? ' (' . trim($rep, ' ·') . ')' : '')) . "\n";
        }
        if (count($lista) > 45) {
            $t .= "…y " . (count($lista) - 45) . " más.\n";
        }
        return $t . "\nResponde con el número o escribe parte del nombre.";
    }

    public static function menu(string $nombre, array $consultas = []): string
    {
        $hola = trim($nombre) !== '' ? 'Hola ' . mb_substr(trim($nombre), 0, 30) . ' 👋' : 'Hola 👋';
        $rapidas = array_values(array_filter($consultas, fn ($c) => !str_starts_with((string) $c, 'consultar_')));
        $extra = $rapidas ? "\n⚡ Consultas rápidas (escribe la palabra): *" . implode('*, *', $rapidas) . "*\n" : '';
        return $hola . ' Soy el asistente de soporte de Tukán. ¿Qué necesitas?' . "\n\n"
            . "1️⃣ Subir una vocalía o una foto\n2️⃣ Actualizar una lista o nómina (Excel)\n3️⃣ Hablar con una persona\n4️⃣ Ventas e información\n5️⃣ Partidos de la semana: enlaces de vocales y hojas para imprimir\n6️⃣ Preguntas frecuentes (cómo hago…)\n" . $extra . "\n"
            . 'Responde con el número, mándame la foto o el Excel, o escríbeme lo que necesitas (ej.: «arma el fixture de Bayern», «partidos Abierta sábado»).';
    }

    /**
     * Se llama cuando llega un mensaje de un cliente (antes del chatbot, la IA y el menú de ventas).
     * Devuelve el motivo (para el registro del mensaje) si el soporte se encargó, o null si NO es de soporte y sigue el flujo de siempre.
     * @param array{id:int, wamid:string, tipo:string} $msg el mensaje ya guardado (tipo: texto, imagen, audio...)
     */
    public static function alLlegar(PDO $db, array $linea, array $contacto, array $msg, string $texto, string $idBoton, DateTimeImmutable $ahora,
                                    ?callable $http = null, ?DateTimeImmutable $reloj = null): ?string
    {
        if (!self::activo() || ($contacto['tipo'] ?? '') === 'personal') {
            return null;
        }
        $reg = self::identificar($db, (string) $contacto['telefono'], $http, $ahora);
        if ($reg === null) {
            return null;
        }
        $estado = self::estado($db, (int) $contacto['id'], $ahora);
        $limpio = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''));
        $limpio = trim($limpio, " \t.!¡¿?");
        $esTexto = $msg['tipo'] === 'texto';
        $mens = new Mensajeria($db, $reloj);
        $decir = function (string $t) use ($mens, $linea, $contacto): void {
            $r = $mens->texto($linea, $contacto, $t, 'auto');
            if (!$r['ok']) {
                error_log('tuwhatsapp soporte: no se pudo contestar: ' . ($r['error'] ?? ''));
            }
        };
        $fija = fn (string $e, int $seg = 0) => self::fijarEstado($db, (int) $contacto['id'], $e, $ahora);

        // Quien atiende a varios clientes (el equipo de Tukán) elige con quién habla: «cliente», un número o parte del nombre
        $pie = '';
        $todos = is_array($reg['todos'] ?? null) ? $reg['todos'] : [];
        if (count($todos) > 1) {
            $elegido = self::clienteElegido($db, (int) $contacto['id'], $todos, $ahora);
            $pideCambio = $esTexto && in_array($limpio, ['cliente', 'clientes', 'cambiar cliente', 'cambiar de cliente'], true);
            if ($esTexto && (($estado === 'cliente' && !in_array($limpio, ['menu', 'menú', 'soporte', 'ayuda', 'inicio', 'cancelar', 'cancel'], true)) || $pideCambio)) {
                $coinc = [];
                if (!$pideCambio) {
                    if (preg_match('/^\d{1,3}$/', $limpio) === 1) {
                        $coinc = isset($todos[(int) $limpio - 1]) ? [$todos[(int) $limpio - 1]] : [];
                    } else {
                        $coinc = self::buscarClientes($todos, $limpio);
                    }
                }
                if (count($coinc) === 1) {
                    self::guardarCliente($db, (int) $contacto['id'], (int) $coinc[0]['numero_id'], $ahora);
                    $fija('menu');
                    $decir('Listo, ahora atiendo a *' . $coinc[0]['cliente_nombre'] . "*. Para cambiar de cliente escribe *cliente*.\n\n" . self::menu($reg['nombre'], (array) ($reg['consultas'] ?? [])) . $pie);
                    return 'Soporte: eligió cliente ' . $coinc[0]['cliente_nombre'];
                }
                $fija('cliente');
                if (!$pideCambio && !$coinc && self::listaReciente($db, (int) $contacto['id'])) {   // dos mensajes seguidos: una sola lista
                    return 'Soporte: ya se mandó la lista de clientes';
                }
                $decir(self::listaClientes($coinc ?: $todos, !$coinc));
                return 'Soporte: se mostró la lista de clientes';
            }
            if ($elegido === null) {
                $fija('cliente');
                if (self::listaReciente($db, (int) $contacto['id'])) {   // varios mensajes seguidos: una sola lista
                    return 'Soporte: ya se mandó la lista de clientes';
                }
                $decir(self::listaClientes($todos, true) . "\n\nCuando elijas, vuelve a mandarme tu pedido (foto, lista o texto).");
                return 'Soporte: se pidió elegir cliente';
            }
            $reg['numero_id'] = (int) $elegido['numero_id'];
            $reg['programa'] = (string) ($elegido['programa'] ?? $reg['programa']);
            $reg['cliente_nombre'] = (string) ($elegido['cliente_nombre'] ?? '');
            $reg['consultas'] = is_array($elegido['consultas'] ?? null) ? $elegido['consultas'] : [];
            $pie = "\n\n📌 Cliente: *" . $reg['cliente_nombre'] . '* (escribe *cliente* para cambiar)';
        }

        // Palabras que siempre se entienden
        if ($esTexto && in_array($limpio, ['menu', 'menú', 'soporte', 'ayuda', 'inicio'], true)) {
            $fija('menu');
            $decir(self::menu($reg['nombre'], (array) ($reg['consultas'] ?? [])) . $pie);
            return 'Soporte: se mostró el menú';
        }
        if ($estado === 'humano') {
            return 'Soporte: espera a una persona';   // no se le contesta solo
        }
        if ($estado === 'ventas') {
            return null;                              // el flujo de ventas de siempre
        }
        if ($esTexto && in_array($limpio, ['cancelar', 'cancel'], true)) {
            $fija('menu');
            $decir('Listo, cancelado. Escribe *menu* cuando quieras.');
            return 'Soporte: canceló';
        }

        // (9 dic 2026) Robot automático: el cliente contesta la pregunta que le hizo el robot sobre su pedido
        if ($esTexto && is_string($estado) && str_starts_with($estado, 'aclarar:') && trim($texto) !== '') {
            if ($limpio === '3') {
                return self::aPersona($db, $linea, $contacto, $texto, $ahora, $decir, 'Listo, ya aviso a una persona del equipo. Te escribe por aquí en cuanto pueda.');
            }
            $solId = (int) substr($estado, 8);
            $r = self::llamar(['accion' => 'aclarar', 'numero_id' => $reg['numero_id'], 'telefono' => preg_replace('/\D+/', '', (string) $contacto['telefono']),
                               'solicitud' => $solId, 'texto' => mb_substr(trim($texto), 0, 1000)], self::ESPERA_PANEL, $http);
            if (!empty($r['ok'])) {
                return self::respuestaRobot($db, $linea, $contacto, $texto, $ahora, $decir, $fija, $r, $solId);
            }
            $fija('menu');
            if (($r['codigo'] ?? '') === 'datos' && !empty($r['error'])) {
                $decir((string) $r['error'] . "\nSi es otro pedido, mándamelo de nuevo, o escribe *menu*.");
                return 'Soporte: aclaración no aceptada';
            }
            return self::aPersona($db, $linea, $contacto, $texto, $ahora, $decir,
                'Recibí tu respuesta, pero no pude registrarla ahora. Una persona del equipo la revisa y te escribe por aquí.', 'Soporte: el Panel no contestó la aclaración, lo atiende una persona');
        }

        // Preguntas frecuentes (sin IA): el número elige el tema; «menu» vuelve
        if ($esTexto && $estado === 'faq' && preg_match('/^\d{1,2}$/', $limpio) === 1) {
            $i = (int) $limpio - 1;
            if (isset(self::FAQ[$i])) {
                $decir(self::FAQ[$i][0] . "\n\n" . self::FAQ[$i][1] . "\n\nOtra pregunta: escribe su número, o *menu* para volver.");
                return 'Soporte: pregunta frecuente ' . ($i + 1);
            }
            $decir(self::menuFaq());
            return 'Soporte: se mostraron las preguntas frecuentes';
        }
        if ($esTexto && (($limpio === '6' && in_array($estado, ['menu', 'foto', 'lista'], true)) || in_array($limpio, ['preguntas', 'preguntas frecuentes', 'faq', 'como hago', 'cómo hago'], true))) {
            $fija('faq');
            $decir(self::menuFaq());
            return 'Soporte: se mostraron las preguntas frecuentes';
        }

        // Partidos de la semana con los enlaces de los vocales y las hojas para imprimir (solo lee: no pide aprobación)
        if ($esTexto && (($limpio === '5' && in_array($estado, ['menu', 'foto', 'lista'], true)) || preg_match('/^(partidos|links?|enlaces|hojas?)(\s|$)/u', $limpio) === 1 || preg_match('/^(tabla|posiciones|goleadores)(\s|$)/u', $limpio) === 1)) {
            $tabla = preg_match('/^(tabla|posiciones|goleadores)(\s|$)/u', $limpio, $mt) === 1;
            $filtros = $limpio === '5' ? [] : ($tabla ? self::filtrosTabla($limpio, $mt[1]) : self::filtrosPartidos($limpio, $ahora));
            $r = self::llamar(['accion' => 'consultar', 'op' => $tabla ? 'consultar_tabla' : 'consultar_partidos', 'telefono' => preg_replace('/\D+/', '', (string) $contacto['telefono']), 'numero_id' => $reg['numero_id'],
                'filtros' => $filtros], 25, $http);
            if (!empty($r['ok']) && is_array($r['mensajes'] ?? null) && $r['mensajes']) {
                foreach ($r['mensajes'] as $m) {
                    $decir((string) $m);
                }
                $decir($tabla ? 'Otro campeonato: escribe *tabla Abierta* o *goleadores Abierta*.' : "Para otro campeonato o día escribe, por ejemplo: *partidos Abierta*, *partidos hoy*, *partidos mañana*, *partidos fin de semana* o *partidos Bayern*.");
                return $tabla ? 'Soporte: tabla o goleadores' : 'Soporte: partidos y enlaces de vocalía';
            }
            $decir(!empty($r['error']) ? (string) $r['error'] : 'No pude consultar los partidos ahora. Intenta en unos minutos o escribe *3* para hablar con una persona.');
            return 'Soporte: consulta de partidos sin respuesta';
        }

        // Consultas de los demás programas (agenda, morosos, caja…): solo leen, no piden aprobación
        if ($esTexto && preg_match('/^(agenda|citas|caja|morosos|deudores|deudas|clases|cartera|asistencia|recordatorios|[oó]rdenes|ordenes|mantenimientos)(\s|$)/u', $limpio, $mg) === 1) {
            $mapa = ['citas' => 'agenda', 'deudores' => 'morosos', 'deudas' => 'morosos', 'órdenes' => 'ordenes'];
            $palabra = $mapa[$mg[1]] ?? $mg[1];
            $f = [];
            if (preg_match('/\bma[ñn]ana\b/u', $limpio)) $f['fecha'] = $ahora->modify('+1 day')->format('Y-m-d');
            $r = self::llamar(['accion' => 'consultar', 'op' => $palabra, 'telefono' => preg_replace('/\D+/', '', (string) $contacto['telefono']), 'numero_id' => $reg['numero_id'], 'filtros' => $f], 25, $http);
            if (!empty($r['ok']) && is_array($r['mensajes'] ?? null) && $r['mensajes']) {
                foreach ($r['mensajes'] as $m) {
                    $decir((string) $m);
                }
                return 'Soporte: consulta «' . $palabra . '»';
            }
            $decir(!empty($r['error']) ? (string) $r['error'] : 'No pude consultar el programa ahora. Intenta en unos minutos o escribe *3* para hablar con una persona.');
            return 'Soporte: consulta «' . $palabra . '» sin respuesta';
        }

        // Una opción del menú
        if ($esTexto && in_array($estado, ['menu', 'foto', 'lista'], true) && in_array($limpio, ['1', '2', '3', '4'], true)) {   // un pedido que sea solo un dígito no existe
            switch ($limpio) {
                case '1':
                    $fija('foto');
                    $decir("Perfecto. Mándame la foto de la vocalía (o varias, una por una). Si quieres, escribe abajo el partido y la fecha.\nPara volver, escribe *menu*.");
                    return 'Soporte: pidió subir una foto';
                case '2':
                    $fija('lista');
                    $decir("Perfecto. Pégame aquí la lista, mándame la foto o el *Excel (.xlsx)* con la nómina, y dime de qué equipo o torneo es.\nPara volver, escribe *menu*.");
                    return 'Soporte: pidió actualizar una lista';
                case '3':
                    return self::aPersona($db, $linea, $contacto, $texto, $ahora, $decir, 'Listo, ya aviso a una persona del equipo. Te escribe por aquí en cuanto pueda.');
                default:
                    $fija('ventas');
                    $decir('Listo, volvemos a ventas e información. ¿En qué te puedo ayudar? (Para soporte escribe *menu*).');
                    return 'Soporte: volvió a ventas';
            }
        }

        if ($msg['tipo'] === 'documento' && !isset($msg['media_nombre']) && !isset($msg['media_mime'])) {   // si no vinieron, se leen de la base
            $st = $db->prepare('SELECT media_nombre, media_mime FROM mensajes WHERE id = ?');
            $st->execute([$msg['id']]);
            $msg = array_merge($msg, $st->fetch() ?: []);
        }
        $esFoto = $msg['tipo'] === 'imagen';
        $esTabla = $msg['tipo'] === 'documento' && self::esArchivoLeible($msg);   // Excel (.xlsx), CSV o PDF: nóminas y listas
        $esXlsViejo = $msg['tipo'] === 'documento' && !$esTabla && preg_match('/\.xls$/i', (string) ($msg['media_nombre'] ?? '')) === 1;
        $textoLargo = $esTexto && mb_strlen($texto) >= self::TEXTO_LARGO;
        $esperando = in_array($estado, ['foto', 'lista'], true);
        if ($esFoto || $esTabla || $textoLargo || ($esperando && $esTexto && trim($texto) !== '')) {
            return self::pedido($db, $linea, $contacto, $reg, $msg, $texto, $ahora, $http, $decir, $fija);
        }
        if ($esXlsViejo) {
            $decir("Ese Excel es del formato viejo (.xls) y no lo puedo leer. Ábrelo, elige *Guardar como* → *Libro de Excel (.xlsx)* y mándamelo de nuevo. O escribe *3* para hablar con una persona.");
            return 'Soporte: Excel .xls viejo, se pidió .xlsx';
        }
        if (!$esTexto && !$esFoto) {   // audio, video, otros documentos, ubicación...
            $decir("Por ahora puedo leer fotos, texto, Excel (.xlsx), CSV y PDF. Mándalo así, o escribe *3* para hablar con una persona.");
            return 'Soporte: ese tipo de archivo no se lee';
        }
        // Texto corto sin haber elegido nada ("hola", "buenas"): el menú
        $fija('menu');
        $decir(self::menu($reg['nombre'], (array) ($reg['consultas'] ?? [])) . $pie);
        return 'Soporte: se mostró el menú';
    }

    /** ¿Es un documento que el Panel sabe leer? Excel moderno, CSV o PDF (por su nombre o por su tipo). */
    private static function esArchivoLeible(array $msg): bool
    {
        $nombre = (string) ($msg['media_nombre'] ?? '');
        $mime = (string) ($msg['media_mime'] ?? '');
        return preg_match('/\.(xlsx|csv|pdf)$/i', $nombre) === 1
            || in_array($mime, ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/pdf'], true);
    }

    /** Manda el pedido (texto y/o foto) al Panel y le contesta al cliente. Nunca lanza error. */
    private static function pedido(PDO $db, array $linea, array $contacto, array $reg, array $msg, string $texto, DateTimeImmutable $ahora,
                                   ?callable $http, callable $decir, callable $fija): string
    {
        $body = ['accion' => 'crear', 'numero_id' => $reg['numero_id'], 'telefono' => (string) $contacto['telefono'],
                 'texto' => mb_substr(trim($texto), 0, 4000), 'ref_externa' => (string) $msg['wamid']];
        if ($msg['tipo'] === 'imagen' || $msg['tipo'] === 'documento') {
            $esDoc = $msg['tipo'] === 'documento';
            $que = $esDoc ? 'archivo' : 'foto';
            $st = $db->prepare('SELECT media_ruta FROM mensajes WHERE id = ?');
            $st->execute([$msg['id']]);
            $ruta = (string) $st->fetchColumn();
            if ($ruta === '') {   // no se había podido bajar: se intenta otra vez
                $st = $db->prepare('SELECT * FROM mensajes WHERE id = ?');
                $st->execute([$msg['id']]);
                $fila = $st->fetch();
                $ruta = $fila ? (string) Archivos::bajarDeMensaje($db, $fila, $linea) : '';
            }
            $archivo = $ruta !== '' ? Archivos::ruta($ruta) : null;
            $bytes = $archivo !== null ? (string) file_get_contents($archivo) : '';
            if ($bytes === '') {
                return self::aPersona($db, $linea, $contacto, $texto, $ahora, $decir, "No pude abrir ese $que. Ya aviso a una persona del equipo para que lo revise.", "Soporte: no se pudo bajar el $que");
            }
            if (strlen($bytes) > self::MAX_FOTO) {
                $decir($esDoc ? 'Ese archivo pesa demasiado (máximo 5 MB). Quita hojas o filas que no hagan falta y mándalo de nuevo.' : 'Esa foto pesa demasiado (máximo 5 MB). Mándala de nuevo como foto normal, no como archivo.');
                return 'Soporte: ' . $que . ' muy pesado';
            }
            if ($esDoc) {
                $body['archivo_base64'] = base64_encode($bytes);
                $body['archivo_nombre'] = (string) ($msg['media_nombre'] ?? '');
            } else {
                $body['imagen_base64'] = base64_encode($bytes);
            }
        } elseif (trim($texto) === '') {
            $decir('No recibí nada para anotar. Mándame la foto, el Excel o el texto.');
            return 'Soporte: mensaje vacío';
        }
        $r = self::llamar($body, self::ESPERA_PANEL, $http);
        if (!empty($r['ok']) && !empty($r['auto']) && trim((string) ($r['mensaje_cliente'] ?? '')) !== '') {   // (9 dic 2026) modo automático: contesta el robot
            return self::respuestaRobot($db, $linea, $contacto, $texto, $ahora, $decir, $fija, $r, (int) ($r['solicitud'] ?? 0));
        }
        if (!empty($r['ok'])) {
            $fija('menu');
            $resumen = trim((string) preg_replace('/\s+/u', ' ', (string) ($r['resumen'] ?? '')));
            $decir('✅ Recibido' . ($resumen !== '' ? ': ' . mb_substr($resumen, 0, 200) : '') . "\n\nLo revisamos y te confirmamos por aquí cuando esté aplicado.\n¿Otra foto? Mándala, o escribe *menu*.");
            return 'Soporte: pedido #' . (int) ($r['solicitud'] ?? 0) . (!empty($r['duplicada']) ? ' (repetido)' : '') . ' enviado al Panel';
        }
        $codigo = (string) ($r['codigo'] ?? 'red');
        if ($codigo === 'limite') {
            $decir('Has mandado muchos pedidos en esta hora. Espera un rato y vuelve a intentarlo, o escribe *3* para hablar con una persona.');
            return 'Soporte: llegó al límite por hora';
        }
        if ($codigo === 'adjunto') {
            $err = trim((string) ($r['error'] ?? ''));
            $decir($msg['tipo'] === 'documento'
                ? ($err !== '' ? "No pude leer ese archivo: $err" : 'No pude leer ese archivo.') . "\nPrueba guardándolo como Excel (.xlsx) o CSV, o escribe *3* para hablar con una persona."
                : 'No pude leer esa foto. Mándala de nuevo como foto normal (JPG o PNG), o escribe *3* para hablar con una persona.');
            return 'Soporte: ' . ($msg['tipo'] === 'documento' ? 'archivo' : 'foto') . ' no válido';
        }
        if ($codigo === 'no_autorizado') {
            self::olvidar($db, (string) $contacto['telefono']);   // ya no está autorizado: vuelve a ventas
            $fija('ventas');
            return 'Soporte: el número ya no está autorizado';
        }
        // Panel caído u otro error: el mensaje no se pierde, queda en el chat y lo ve una persona
        return self::aPersona($db, $linea, $contacto, $texto, $ahora, $decir,
            'Recibimos tu mensaje, pero no pude registrarlo ahora. Una persona del equipo lo revisa y te escribe por aquí.', 'Soporte: el Panel no contestó, lo atiende una persona');
    }

    /**
     * (9 dic 2026) Lo que decidió el robot automático del Panel: aplicada (listo), preguntando (espera la aclaración del cliente)
     * o a_persona (no pudo: se pasa a una persona). El texto para el cliente lo arma el Panel.
     */
    private static function respuestaRobot(PDO $db, array $linea, array $contacto, string $texto, DateTimeImmutable $ahora, callable $decir, callable $fija, array $r, int $solId): string
    {
        $msj = trim((string) ($r['mensaje_cliente'] ?? ''));
        $auto = (string) ($r['auto'] ?? '');
        if ($auto === 'preguntando' && $solId > 0) {
            $fija('aclarar:' . $solId);
            $decir($msj);
            return 'Soporte: el robot le preguntó al cliente (pedido #' . $solId . ')';
        }
        if ($auto === 'a_persona') {
            return self::aPersona($db, $linea, $contacto, $texto, $ahora, $decir, $msj !== '' ? $msj : 'Ya aviso a una persona del equipo para que lo revise.', 'Soporte: el robot no pudo (pedido #' . $solId . '), lo atiende una persona');
        }
        $fija('menu');
        $decir(($msj !== '' ? $msj : '¡Listo! ✅') . "\n\n¿Algo más? Mándalo, o escribe *menu*.");
        return 'Soporte: el robot lo hizo solo (pedido #' . $solId . ')';
    }

    /** Pasa la conversación a una persona: el bot calla un rato y suena el aviso normal del equipo. */
    private static function aPersona(PDO $db, array $linea, array $contacto, string $texto, DateTimeImmutable $ahora, callable $decir, string $aviso,
                                     string $motivo = 'Soporte: pidió hablar con una persona'): string
    {
        self::fijarEstado($db, (int) $contacto['id'], 'humano', $ahora);
        $db->prepare('UPDATE contactos SET silencio_hasta = ? WHERE id = ?')
           ->execute([$ahora->modify('+' . self::HUMANO_SEGUNDOS . ' seconds')->format('c'), $contacto['id']]);
        $decir($aviso);
        try {
            Reparto::alLlegar($db, $linea, Contactos::buscar($db, (int) $linea['id'], (int) $contacto['id']), $texto, $ahora);
        } catch (\Throwable $e) {
            error_log('tuwhatsapp soporte reparto: ' . $e->getMessage());
        }
        return $motivo;
    }

    // ------------------------------------------------------------------
    // Estado de cada conversación y memoria de números
    // ------------------------------------------------------------------

    /** menu | foto | lista | humano | ventas, o null si no hay (o ya venció). */
    public static function estado(PDO $db, int $contactoId, DateTimeImmutable $ahora): ?string
    {
        $st = $db->prepare('SELECT estado, actualizado FROM soporte_estado WHERE contacto_id = ?');
        $st->execute([$contactoId]);
        $f = $st->fetch();
        if (!$f) {
            return null;
        }
        $vida = match ($f['estado']) { 'humano' => self::HUMANO_SEGUNDOS, 'ventas' => self::VENTAS_SEGUNDOS, default => self::MENU_SI_PASARON };
        return new DateTimeImmutable((string) $f['actualizado']) > $ahora->modify("-$vida seconds") ? (string) $f['estado'] : null;
    }

    public static function fijarEstado(PDO $db, int $contactoId, string $estado, DateTimeImmutable $ahora): void
    {
        $db->prepare('INSERT INTO soporte_estado (contacto_id, estado, actualizado) VALUES (?, ?, ?)
                      ON CONFLICT (contacto_id) DO UPDATE SET estado = EXCLUDED.estado, actualizado = EXCLUDED.actualizado')
           ->execute([$contactoId, $estado, $ahora->format('c')]);
    }

    /** Olvida lo que se sabía de un número (por ejemplo si el Panel dice que ya no está autorizado). */
    public static function olvidar(PDO $db, string $telefono): void
    {
        $db->prepare('DELETE FROM soporte_cache WHERE telefono = ?')->execute([preg_replace('/\D+/', '', $telefono)]);
    }
}
