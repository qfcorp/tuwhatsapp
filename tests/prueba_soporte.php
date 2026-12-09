<?php
declare(strict_types=1);

/**
 * Pruebas del bot de soporte Tukán (src/Soporte.php) con Meta y un Panel Tukán Central de mentira (tests/soporte_simulado.php):
 * quién entra al soporte, el menú, mandar fotos y textos al Panel, límites, Panel caído, volver a ventas, hablar con una persona,
 * y la operación soporte_responder (el Panel le contesta al cliente). Uso: bash tests/correr.sh
 */

$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
$sop = getenv('SOP_URL') ?: 'http://127.0.0.1:8092';
$SEC = str_repeat('c3', 32);
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba', 'TUKAN_IA_ENV' => '/no/existe',
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba', 'SOPORTE_ACTIVO' => '1',
          'TUKAN_CENTRAL_ID' => 'tuwhatsapp', 'TUKAN_CENTRAL_SECRET' => $SEC, 'TUKAN_CENTRAL_URL' => $sop] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';
$db = db();

use TuWhatsApp\{Archivos, Contactos, Lineas, Soporte, TukanCentralV2, Webhook};

$bien = 0;
$mal = 0;
function ok(bool $c, string $que): void
{
    global $bien, $mal;
    if ($c) { $bien++; } else { $mal++; echo "  FALLA: $que\n"; }
}
function igual(mixed $a, mixed $b, string $que): void
{
    ok($a === $b, $que . ' (esperaba ' . var_export($b, true) . ', salió ' . var_export($a, true) . ')');
}
$logSim = (string) getenv('SIM_LOG');
$logSop = (string) getenv('SOP_LOG');
function lee(string $f): array
{
    $r = [];
    foreach (file($f) ?: [] as $l) { $r[] = json_decode($l, true); }
    return $r;
}
$enviados = fn () => array_values(array_filter(lee($logSim), fn ($r) => preg_match('#^/v[\d.]+/100/messages$#', $r['ruta']) === 1 && ($r['cuerpo']['status'] ?? '') !== 'read'));
$textos = fn () => array_map(fn ($r) => (string) ($r['cuerpo']['text']['body'] ?? $r['cuerpo']['interactive']['body']['text'] ?? ''), $enviados());
$llamadas = fn () => array_values(array_filter(lee($logSop), fn ($r) => $r['accion'] !== 'identificar'));
$limpiar = function () use ($logSim, $logSop) { file_put_contents($logSim, ''); file_put_contents($logSop, ''); };
$n = 0;
$llega = function (string $de, string $texto, array $extra = []) use (&$n, $db): void {
    $n++;
    $cuerpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '200', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '593983662181', 'phone_number_id' => '100'],
        'contacts' => [['profile' => ['name' => 'Danny'], 'wa_id' => $de]],
        'messages' => [array_merge(['from' => $de, 'id' => 'wamid.S' . $n, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $texto]], $extra)]]]]]]]);
    (new Webhook($db))->procesar($cuerpo);
};

$db = db();
if (!str_contains((string) $db->query('SELECT current_database()')->fetchColumn(), 'prueba')) {
    exit("Por seguridad, estas pruebas solo corren en una base cuyo nombre contenga 'prueba'.\n");
}
$lid = Lineas::guardarConexion($db, null, ['nombre' => 'Tukán ventas', 'telefono' => '0983662181', 'phone_number_id' => '100', 'waba_id' => '200', 'token' => 'EAAGtokenDePrueba1234567890']);
$linea = Lineas::buscar($db, $lid);
$DANNY = '593986833077';
$estadoDe = function (string $tel) use ($db, $lid): ?string {
    $c = Contactos::porTelefono($db, $lid, $tel);
    return $c ? Soporte::estado($db, (int) $c['id'], new DateTimeImmutable()) : null;
};
$motivoUltimo = fn () => (string) $db->query("SELECT motivo FROM mensajes WHERE direccion = 'entra' ORDER BY id DESC LIMIT 1")->fetchColumn();

echo "== Soporte: quién entra\n";
ok(Soporte::activo(), 'con SOPORTE_ACTIVO=1 y el conector está activo');
putenv('SOPORTE_ACTIVO=0');
ok(!Soporte::activo(), 'apagado con SOPORTE_ACTIVO=0');
putenv('SOPORTE_ACTIVO=1');
$limpiar();
$r = Soporte::identificar($db, '+593 98 683 3077');
igual($r['numero_id'] ?? null, 7, 'un número autorizado se reconoce (aunque venga con espacios y +)');
igual($r['programa'] ?? null, 'tuvocalia', 'sabe de qué programa es');
Soporte::identificar($db, $DANNY);
igual(count(lee($logSop)), 1, 'la segunda vez sale de la memoria: no le pregunta otra vez al Panel');
igual(Soporte::identificar($db, '593981234567'), null, 'un número cualquiera: no es de soporte');
Soporte::identificar($db, '593981234567');
igual(count(lee($logSop)), 2, 'también se recuerda que NO es de soporte (pregunta 1 vez)');
igual(Soporte::identificar($db, '123'), null, 'un número muy corto ni se pregunta');
igual(count(lee($logSop)), 2, '...sin llamar al Panel');
putenv('TUKAN_CENTRAL_URL=http://127.0.0.1:1');
igual(Soporte::identificar($db, '593987654321'), null, 'Panel caído: se sigue como venta');
igual((int) $db->query("SELECT count(*) FROM soporte_cache WHERE telefono = '593987654321'")->fetchColumn(), 0, '...y no se guarda nada falso en la memoria');
putenv("TUKAN_CENTRAL_URL=$sop");
$db->exec("UPDATE soporte_cache SET hasta = now() - interval '1 minute' WHERE telefono = '$DANNY'");
$limpiar();
Soporte::identificar($db, $DANNY);
igual(count(lee($logSop)), 1, 'la memoria vence y se vuelve a preguntar');
ok(!in_array('TOKEN_MALO', array_column(lee($logSop), 'accion'), true), 'el Panel aceptó nuestro token (tipo soporte, firma y huella del cuerpo bien)');

echo "== Soporte: ventas sigue igual para los demás\n";
$limpiar();
$llega('593981234567', 'Hola, quiero el precio');
igual($llamadas(), [], 'un número desconocido no manda nada al Panel');
ok(!str_starts_with($motivoUltimo(), 'Soporte'), 'su mensaje lo atiende el flujo de siempre (' . $motivoUltimo() . ')');
ok(!in_array(true, array_map(fn ($t) => str_contains($t, '1️⃣ Subir'), $textos()), true), 'no recibe el menú de soporte');
putenv('SOPORTE_ACTIVO=0');
$limpiar();
$llega($DANNY, 'Hola');
ok(!str_starts_with($motivoUltimo(), 'Soporte'), 'con el soporte apagado, ni el número autorizado entra (' . $motivoUltimo() . ')');
putenv('SOPORTE_ACTIVO=1');

echo "== Soporte: menú y opciones\n";
$db->exec("DELETE FROM soporte_estado");
$limpiar();
$llega($DANNY, 'Hola');
igual($estadoDe($DANNY), 'menu', 'un número autorizado que saluda: queda en el menú');
$t = $textos();
ok(count($t) === 1 && str_contains($t[0], '1️⃣ Subir una vocalía') && str_contains($t[0], '4️⃣ Ventas') && str_contains($t[0], '5️⃣ Partidos') && str_contains($t[0], '6️⃣ Preguntas'), 'recibe el menú con las 6 opciones');
ok(str_contains($t[0], 'Hola Danny'), '...saludando por el nombre del Panel');
igual($motivoUltimo(), 'Soporte: se mostró el menú', 'se anota el motivo');
$limpiar();
$llega($DANNY, '1');
igual($estadoDe($DANNY), 'foto', 'opción 1: espera la foto');
ok(str_contains($textos()[0], 'foto de la vocalía'), '...y se lo pide');
igual($llamadas(), [], 'elegir una opción no manda nada al Panel');
$limpiar();
$llega($DANNY, 'Deportivo A 1 - 0 Club B, fecha 3');
$c = $llamadas();
igual(count($c), 1, 'el texto se manda al Panel (1 pedido)');
igual([$c[0]['accion'], $c[0]['numero_id'], $c[0]['telefono'], $c[0]['texto']], ['crear', 7, $DANNY, 'Deportivo A 1 - 0 Club B, fecha 3'], 'con el número autorizado, el teléfono y el texto');
igual($c[0]['ref'], 'wamid.S' . $n, 'y el id del mensaje de WhatsApp (para no repetir)');
ok(str_contains($textos()[0], '✅ Recibido: Acta recibida: Deportivo A 1 - 0 Club B') && str_contains($textos()[0], 'te confirmamos'), 'al cliente se le confirma con el resumen');
igual($estadoDe($DANNY), 'menu', 'queda otra vez en el menú');
echo "== Soporte: robot automático del Panel (9 dic 2026)\n";
$limpiar();
$llega($DANNY, 'AUTO_OK acta de anoche, Deportivo A 2 - 1 Club B');
ok(count($textos()) === 1 && str_starts_with($textos()[0], '¡Listo! ✅ Acta cargada') && !str_contains($textos()[0], 'Recibido'), 'modo automático: el cliente recibe lo que hizo el robot (no «Recibido, lo revisamos»)');
igual([$estadoDe($DANNY), $motivoUltimo()], ['menu', 'Soporte: el robot lo hizo solo (pedido #50)'], '...queda en el menú y se anota');
$limpiar();
$llega($DANNY, 'AUTO_PREG acta con un gol sin nombre del partido de ayer');
ok(str_contains($textos()[0] ?? '', '¿quién hizo el gol 7?'), 'si el robot tiene dudas, se le pregunta al cliente');
igual($estadoDe($DANNY), 'aclarar:51', '...y se espera su respuesta para ese pedido');
$limpiar();
@unlink($logSop . '.aclarar');
$llega($DANNY, 'no sé');
$acl = lee($logSop . '.aclarar');
igual([count($acl), $acl[0]['solicitud'] ?? null, $acl[0]['texto'] ?? null], [1, 51, 'no sé'], 'su respuesta (aunque sea corta) va al Panel como aclaración de ese pedido');
ok(str_contains($textos()[0] ?? '', 'Todavía no entiendo') && $estadoDe($DANNY) === 'aclarar:51', 'si sigue sin entender, vuelve a preguntar');
$limpiar();
$llega($DANNY, 'el gol 7 es de Juan');
ok(str_starts_with($textos()[0] ?? '', '¡Listo! ✅ Acta cargada con el gol de Juan') && $estadoDe($DANNY) === 'menu', 'con la aclaración, el robot lo carga y vuelve al menú');
$limpiar();
$llega($DANNY, 'AUTO_PREG otra acta del partido de hoy en la tarde');
$llega($DANNY, '3');
igual($estadoDe($DANNY), 'humano', 'mientras pregunta, el cliente puede escribir 3 y lo atiende una persona');
$db->exec("DELETE FROM soporte_estado");
$db->exec("UPDATE contactos SET silencio_hasta = NULL");
$limpiar();
$llega($DANNY, 'AUTO_NO algo que el robot no sabe hacer todavía, por favor');
ok(str_contains($textos()[0] ?? '', 'No pude hacerlo solo') && $estadoDe($DANNY) === 'humano', 'si el robot no puede, le dice por qué y lo pasa a una persona');
$db->exec("DELETE FROM soporte_estado");
$db->exec("UPDATE contactos SET silencio_hasta = NULL");
$llega($DANNY, 'menu');

echo "== Soporte: partidos de la semana (enlaces de vocales y hojas)\n";
$limpiar();
$llega($DANNY, '5');
$c = $llamadas();
igual([count($c), $c[0]['accion'] ?? null, $c[0]['numero_id'] ?? null, $c[0]['filtros'] ?? 'x'], [1, 'consultar', 7, []], 'opción 5: pide la consulta al Panel (sin filtros, sin crear solicitud)');
$t = $textos();
ok(count($t) === 3 && str_contains($t[0], 'vocal.php?k=abc') && $t[1] === 'segundo mensaje' && str_contains($t[2], 'partidos Abierta'), 'recibe los textos del programa y cómo pedir otro campeonato o día');
$limpiar();
$llega($DANNY, 'Partidos Abierta sábado');
$c = $llamadas();
igual($c[0]['filtros']['torneo'] ?? null, 'abierta', 'escribir «partidos Abierta sábado»: el campeonato va como filtro');
ok(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($c[0]['filtros']['desde'] ?? '')) === 1 && ($c[0]['filtros']['desde'] ?? '') === ($c[0]['filtros']['hasta'] ?? 'x'), '...y el sábado como un solo día');
$f = Soporte::filtrosPartidos('partidos hoy', new DateTimeImmutable('2026-11-29 10:00'));
igual($f, ['desde' => '2026-11-29', 'hasta' => '2026-11-29'], '«partidos hoy»: solo hoy');
$f = Soporte::filtrosPartidos('links de la copa maradona mañana', new DateTimeImmutable('2026-11-29 10:00'));
igual($f, ['desde' => '2026-11-30', 'hasta' => '2026-11-30', 'torneo' => 'copa maradona'], '«links de la copa maradona mañana»');
$f = Soporte::filtrosPartidos('partidos fin de semana', new DateTimeImmutable('2026-11-25 10:00'));
igual($f, ['desde' => '2026-11-27', 'hasta' => '2026-11-29'], '«fin de semana» desde el miércoles: viernes a domingo');
$limpiar();
$llega($DANNY, 'partidos caido');
ok(str_contains($textos()[0], 'No pude consultar'), 'si el Panel falla: mensaje amable');
$limpiar();
$llega('593981234567', 'partidos');
igual($llamadas(), [], 'un número que no es de soporte no recibe nada de soporte (sigue el flujo de ventas)');
$limpiar();

echo "== Soporte: preguntas frecuentes\n";
$limpiar();
$llega($DANNY, 'menu');
$limpiar();
$llega($DANNY, '6');
igual($estadoDe($DANNY), 'faq', 'opción 6: queda en preguntas frecuentes');
ok(str_contains($textos()[0], '1. Cambiar el número o el nombre de un jugador') && str_contains($textos()[0], 'menu'), 'recibe la lista de preguntas');
$limpiar();
$llega($DANNY, '1');
ok(str_contains($textos()[0], 'Cambia el número de Pedro Salazar'), 'un número elige la pregunta y recibe la respuesta');
igual($llamadas(), [], 'las preguntas frecuentes no molestan al Panel ni usan IA');
$limpiar();
$llega($DANNY, '99');
ok(str_contains($textos()[0], 'Preguntas frecuentes'), 'un número que no existe: vuelve a mostrar la lista');
$llega($DANNY, 'menu');
igual($estadoDe($DANNY), 'menu', '«menu» vuelve al menú');
$limpiar();
$llega($DANNY, '1');
igual($estadoDe($DANNY), 'foto', 'y desde el menú el 1 vuelve a ser subir una foto');
$llega($DANNY, 'menu');
$limpiar();

echo "== Soporte: equipo de Tukán (varios clientes)\n";
$QF = '593995550001';
$limpiar();
$llega($QF, 'Hola');
igual($estadoDe($QF), 'cliente', 'quien atiende a varios clientes primero elige con cuál habla');
ok(str_contains($textos()[0], '1. Liga Alfa') && str_contains($textos()[0], '2. Torneo SDQ'), 'recibe la lista de clientes');
$limpiar();
$llega($QF, 'sdq');
igual($estadoDe($QF), 'menu', 'escribir parte del nombre elige el cliente');
ok(str_contains($textos()[0], 'Torneo SDQ') && str_contains($textos()[0], '5️⃣'), '...y le muestra el menú');
$limpiar();
$llega($QF, '5');
$c = $llamadas();
igual([$c[0]['accion'] ?? null, $c[0]['numero_id'] ?? null], ['consultar', 22], 'sus pedidos van al cliente elegido (numero_id 22)');
$limpiar();
$llega($QF, 'cliente');
ok(str_contains($textos()[0], '1. Liga Alfa'), 'la palabra «cliente» deja cambiar de cliente');
$limpiar();
$llega($QF, '1');
$limpiar();
$llega($QF, '5');
igual(($llamadas()[0]['numero_id'] ?? null), 21, 'elegir por número: ahora los pedidos van a Liga Alfa (21)');
$llega($QF, 'menu');
$limpiar();
$llega($QF, 'cliente');
$llega($QF, 'Por favor tu ayuda para subir la programación');
$llega($QF, 'Torneo Abierto xyz Miércoles 2 de Dic en el estadio de Napo');
igual(count($textos()), 1, 'dos mensajes seguidos sin elegir cliente: una sola lista, no una por mensaje');
$llega($QF, 'torneo abierto sdq');
igual($estadoDe($QF), 'menu', '«torneo abierto sdq» ya elige Torneo SDQ aunque sobre una palabra');
$limpiar();

echo "== Soporte: tabla y goleadores\n";
$limpiar();
$llega($DANNY, 'Tabla de la Abierta');
$c = $llamadas();
igual([$c[0]['op'] ?? null, $c[0]['filtros'] ?? null], ['consultar_tabla', ['torneo' => 'abierta', 'que' => 'tabla']], '«tabla de la Abierta»: pide la tabla del campeonato');
$limpiar();
$llega($DANNY, 'goleadores maestros');
igual([$llamadas()[0]['op'] ?? null, $llamadas()[0]['filtros']['que'] ?? null], ['consultar_tabla', 'goleadores'], '«goleadores …»: pide los goleadores');
$limpiar();

echo "== Soporte: agenda y morosos de otros programas\n";
$limpiar();
$llega($DANNY, 'Agenda mañana');
$c = $llamadas();
igual([$c[0]['op'] ?? null, isset($c[0]['filtros']['fecha'])], ['agenda', true], '«agenda mañana»: pide la agenda con la fecha');
$limpiar();
$llega($DANNY, 'deudores');
igual($llamadas()[0]['op'] ?? null, 'morosos', '«deudores» se entiende como «morosos»');
$limpiar();

echo "== Soporte: el menú anuncia las consultas del programa\n";
$mm = Soporte::menu('Ana', ['agenda', 'caja']);
igual([str_contains($mm, 'Consultas rápidas'), str_contains($mm, '*agenda*, *caja*')], [true, true], 'el menú lista agenda y caja');
igual(str_contains(Soporte::menu('Ana', ['consultar_partidos']), 'Consultas rápidas'), false, 'TuVocalía no repite lo que ya está en el menú');
igual(str_contains(Soporte::menu('Ana'), 'Consultas rápidas'), false, 'sin consultas no se agrega nada');

echo "== Soporte: buscar cliente con palabras sueltas\n";
$cl = [['cliente_nombre' => 'Torneo SDQ', 'programa_nombre' => 'TuVocalía'], ['cliente_nombre' => 'Hotel Sol', 'programa_nombre' => 'TuHospedaje'], ['cliente_nombre' => 'Torneo Juvenil', 'programa_nombre' => 'TuVocalía']];
igual(array_column(Soporte::buscarClientes($cl, 'torneo abierto sdq'), 'cliente_nombre'), ['Torneo SDQ'], '«torneo abierto sdq» encuentra Torneo SDQ');
igual(count(Soporte::buscarClientes($cl, 'torneo')), 2, '«torneo» deja dos para elegir');
igual(Soporte::buscarClientes($cl, 'zzz'), [], 'sin coincidencia no inventa');

echo "== Soporte: dos clientes con el mismo nombre\n";
$dup = Soporte::listaClientes([['cliente_nombre' => 'Torneo SDQ', 'programa_nombre' => 'TuVocalía', 'cliente_ref' => '150'], ['cliente_nombre' => 'Torneo SDQ', 'programa_nombre' => 'TuVocalía', 'cliente_ref' => '7'], ['cliente_nombre' => 'Hotel Sol', 'programa_nombre' => 'TuHospedaje', 'cliente_ref' => '3']], true);
ok(str_contains($dup, '1. Torneo SDQ (TuVocalía · código 150)') && str_contains($dup, '2. Torneo SDQ (TuVocalía · código 7)') && str_contains($dup, '3. Hotel Sol (TuHospedaje)'), 'los nombres repetidos se distinguen por código');

echo "== Soporte: Meta repite el mensaje\n";
$limpiar();
$cuerpoRepetido = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '200', 'changes' => [['field' => 'messages', 'value' => [
    'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '593983662181', 'phone_number_id' => '100'],
    'contacts' => [['profile' => ['name' => 'Danny'], 'wa_id' => $DANNY]],
    'messages' => [['from' => $DANNY, 'id' => 'wamid.S' . $n, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Deportivo A 1 - 0 Club B, fecha 3']]]]]]]]]);
(new Webhook($db))->procesar($cuerpoRepetido);
igual([$llamadas(), $textos()], [[], []], 'el mismo mensaje dos veces: no se manda otro pedido ni otra respuesta');

$limpiar();
$llega($DANNY, '2');
igual($estadoDe($DANNY), 'lista', 'opción 2: espera la lista');
$llega($DANNY, 'Jugadores: 1 Pérez, 2 Gómez');
igual(count($llamadas()), 1, 'la lista también va al Panel');
$limpiar();
$llega($DANNY, 'Escuadrón completo del torneo: lista de la fecha cinco con todos los equipos');
igual(count($llamadas()), 1, 'un texto largo sin haber elegido nada se toma como pedido');

echo "== Soporte: respuestas del Panel\n";
foreach ([['LIMITE por hora', 'Has mandado muchos pedidos'], ['ADJUNTO malo', 'No pude leer esa foto']] as [$txt, $esperado]) {
    $limpiar();
    $llega($DANNY, '1');
    $llega($DANNY, $txt);
    ok(str_contains(implode(' ', $textos()), $esperado), "Panel dice «{$txt}»: se le explica al cliente");
}
$limpiar();
$llega($DANNY, '1');
$llega($DANNY, 'CAIDO todo el panel');
igual($estadoDe($DANNY), 'humano', 'Panel con error: el chat pasa a una persona');
ok(str_contains(implode(' ', $textos()), 'no pude registrarlo ahora'), '...y al cliente se le avisa que lo revisa una persona');
igual($motivoUltimo(), 'Soporte: el Panel no contestó, lo atiende una persona', '...con su motivo');
$silencio = (string) $db->query("SELECT silencio_hasta FROM contactos WHERE telefono = '$DANNY'")->fetchColumn();
ok($silencio !== '' && new DateTimeImmutable($silencio) > new DateTimeImmutable('+3 hours'), '...y el bot calla unas horas');
$limpiar();
$llega($DANNY, 'hola?');
igual([$textos(), $llamadas(), $motivoUltimo()], [[], [], 'Soporte: espera a una persona'], 'con una persona atendiendo, el bot no contesta ni manda nada');
$llega($DANNY, 'menu');
igual($estadoDe($DANNY), 'menu', 'escribir menu siempre vuelve al menú');

echo "== Soporte: hablar con una persona y volver a ventas\n";
$limpiar();
$llega($DANNY, '3');
igual($estadoDe($DANNY), 'humano', 'opción 3: una persona');
ok(str_contains(implode(' ', $textos()), 'aviso a una persona'), '...se le avisa al cliente');
$llega($DANNY, 'menu');
$limpiar();
$llega($DANNY, '4');
igual($estadoDe($DANNY), 'ventas', 'opción 4: ventas');
$llega($DANNY, 'Cuánto cuesta el programa');
ok(!str_starts_with($motivoUltimo(), 'Soporte'), 'en ventas, el mensaje lo atiende el flujo de ventas de siempre (' . $motivoUltimo() . ')');
igual($llamadas(), [], '...y no se manda nada al Panel');
$llega($DANNY, 'soporte');
igual($estadoDe($DANNY), 'menu', 'escribir soporte vuelve al menú');
$llega($DANNY, 'cancelar');
igual($estadoDe($DANNY), 'menu', 'cancelar deja el menú');

echo "== Soporte: número que dejó de estar autorizado\n";
$limpiar();
$llega('593992222222', 'Hola');
$llega('593992222222', 'Escuadrón completo del torneo: lista de la fecha cinco con todos los equipos');
igual($estadoDe('593992222222'), 'ventas', 'si el Panel dice «no autorizado», vuelve a ventas');
igual((int) $db->query("SELECT count(*) FROM soporte_cache WHERE telefono = '593992222222'")->fetchColumn(), 0, '...y se olvida lo que se sabía de ese número');

echo "== Soporte: fotos\n";
$contacto = Contactos::porTelefono($db, $lid, $DANNY);
$foto = "\xFF\xD8\xFF\xE0" . str_repeat('x', 400);
$mensaje = function (string $wamid, ?string $ruta) use ($db, $lid, $contacto): int {
    $st = $db->prepare("INSERT INTO mensajes (linea_id, contacto_id, direccion, origen, tipo, texto, wamid, estado, leido, media_id, media_mime, media_ruta)
                        VALUES (?, ?, 'entra', 'cliente', 'imagen', '', ?, 'recibido', false, 'M1', 'image/jpeg', ?) RETURNING id");
    $st->execute([$lid, $contacto['id'], $wamid, $ruta]);
    return (int) $st->fetchColumn();
};
$db->exec("UPDATE contactos SET ultimo_entrante = now(), silencio_hasta = NULL WHERE id = " . (int) $contacto['id']);
$contacto = Contactos::porTelefono($db, $lid, $DANNY);
Soporte::fijarEstado($db, (int) $contacto['id'], 'menu', new DateTimeImmutable());
$limpiar();
$ruta = Archivos::guardarBytes($foto, 'image/jpeg', (int) $linea['empresa_id']);
$id = $mensaje('wamid.FOTO1', $ruta);
$r = Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.FOTO1', 'tipo' => 'imagen'], '', '', new DateTimeImmutable());
$c = $llamadas();
igual([count($c), $c[0]['imagen_bytes'] ?? null, $c[0]['numero_id'] ?? null], [1, strlen($foto), 7], 'una foto llega completa al Panel');
ok(str_starts_with((string) $r, 'Soporte: pedido #'), 'se anota el pedido (' . $r . ')');
ok(str_contains(implode(' ', $textos()), '✅ Recibido'), 'y se le confirma al cliente');
$limpiar();
$grande = Archivos::guardarBytes("\xFF\xD8\xFF\xE0" . str_repeat('x', Soporte::MAX_FOTO + 10), 'image/jpeg', (int) $linea['empresa_id']);
$id = $mensaje('wamid.FOTO2', $grande);
Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.FOTO2', 'tipo' => 'imagen'], '', '', new DateTimeImmutable());
igual($llamadas(), [], 'una foto de más de 5 MB no se manda');
ok(str_contains(implode(' ', $textos()), 'pesa demasiado'), '...se le dice al cliente cómo mandarla');
$limpiar();
$id = $mensaje('wamid.FOTO3', null);
Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.FOTO3', 'tipo' => 'imagen'], '', '', new DateTimeImmutable());
igual($estadoDe($DANNY), 'humano', 'una foto que no se pudo bajar de Meta: pasa a una persona (no se pierde)');
$llega($DANNY, 'menu');
$limpiar();
$llega($DANNY, '', ['type' => 'audio', 'audio' => ['id' => 'A1', 'mime_type' => 'audio/ogg']]);
ok(str_contains(implode(' ', $textos()), 'fotos, texto, Excel'), 'un audio: se le explica qué sí se lee (fotos, texto, Excel, CSV, PDF)');
igual($llamadas(), [], '...y no se manda nada al Panel');

echo "== Soporte: Excel, CSV y PDF (nóminas)\n";
$docMsg = function (string $wamid, ?string $ruta, string $nombre, string $mime) use ($db, $lid, $contacto): int {
    $st = $db->prepare("INSERT INTO mensajes (linea_id, contacto_id, direccion, origen, tipo, texto, wamid, estado, leido, media_id, media_mime, media_nombre, media_ruta)
                        VALUES (?, ?, 'entra', 'cliente', 'documento', '', ?, 'recibido', false, 'M2', ?, ?, ?) RETURNING id");
    $st->execute([$lid, $contacto['id'], $wamid, $mime, $nombre, $ruta]);
    return (int) $st->fetchColumn();
};
$xlsxMime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
$excel = "PK\x03\x04" . str_repeat('x', 600);
$ruta = Archivos::guardarBytes($excel, $xlsxMime, (int) $linea['empresa_id']);
$limpiar();
$id = $docMsg('wamid.XLS1', $ruta, 'nomina.xlsx', $xlsxMime);
$r = Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.XLS1', 'tipo' => 'documento', 'media_nombre' => 'nomina.xlsx', 'media_mime' => $xlsxMime], '', '', new DateTimeImmutable());
$c = $llamadas();
igual([count($c), $c[0]['archivo_bytes'] ?? null, $c[0]['archivo_nombre'] ?? null, $c[0]['imagen_bytes'] ?? null], [1, strlen($excel), 'nomina.xlsx', 0], 'un Excel llega completo al Panel, con su nombre y sin pasar por foto');
ok(str_starts_with((string) $r, 'Soporte: pedido #'), 'se anota el pedido del Excel (' . $r . ')');
ok(str_contains(implode(' ', $textos()), '✅ Recibido'), '...y se le confirma al cliente');
$limpiar();
$id = $docMsg('wamid.XLS2', $ruta, 'vieja.xls', 'application/vnd.ms-excel');
Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.XLS2', 'tipo' => 'documento', 'media_nombre' => 'vieja.xls', 'media_mime' => 'application/vnd.ms-excel'], '', '', new DateTimeImmutable());
igual($llamadas(), [], 'un Excel viejo (.xls) no se manda');
ok(str_contains(implode(' ', $textos()), 'Libro de Excel (.xlsx)'), '...se le explica cómo guardarlo');
$limpiar();
$id = $docMsg('wamid.DOC1', $ruta, 'carta.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.DOC1', 'tipo' => 'documento', 'media_nombre' => 'carta.docx', 'media_mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], '', '', new DateTimeImmutable());
igual($llamadas(), [], 'un Word no se manda');
ok(str_contains(implode(' ', $textos()), 'fotos, texto, Excel'), '...se le dice qué sí se lee');
$limpiar();
$grandeX = Archivos::guardarBytes("PK\x03\x04" . str_repeat('x', Soporte::MAX_ARCHIVO + 10), $xlsxMime, (int) $linea['empresa_id']);
$id = $docMsg('wamid.XLS3', $grandeX, 'enorme.xlsx', $xlsxMime);
Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.XLS3', 'tipo' => 'documento', 'media_nombre' => 'enorme.xlsx', 'media_mime' => $xlsxMime], '', '', new DateTimeImmutable());
igual($llamadas(), [], 'un Excel de más de 5 MB no se manda');
ok(str_contains(implode(' ', $textos()), 'pesa demasiado'), '...se le avisa');
$limpiar();
$id = $docMsg('wamid.XLS4', null, 'sinbajar.xlsx', $xlsxMime);
Soporte::alLlegar($db, $linea, $contacto, ['id' => $id, 'wamid' => 'wamid.XLS4', 'tipo' => 'documento', 'media_nombre' => 'sinbajar.xlsx', 'media_mime' => $xlsxMime], '', '', new DateTimeImmutable());
igual($estadoDe($DANNY), 'humano', 'un Excel que no se pudo bajar de Meta: pasa a una persona (no se pierde)');
$llega($DANNY, 'menu');

// Por el webhook de verdad, como lo manda Meta (el nombre del archivo llega en document.filename)
$limpiar();
$llega($DANNY, '', ['type' => 'document', 'document' => ['id' => '7770001', 'mime_type' => $xlsxMime, 'filename' => 'Plantilla Bayern F.C.xlsx']]);
$c = $llamadas();
ok(count($c) === 1 && ($c[0]['archivo_nombre'] ?? '') === 'Plantilla Bayern F.C.xlsx', 'webhook real: un Excel reenviado llega al Panel con su nombre (' . json_encode($c) . ')');
ok(!str_contains(implode(' ', $textos()), 'fotos, texto, Excel'), '...y el bot NO le dice que solo lee fotos y texto');
$limpiar();
$llega($DANNY, 'menu');

echo "== Soporte: estado que vence y contactos personales\n";
$cid = (int) $contacto['id'];
Soporte::fijarEstado($db, $cid, 'foto', new DateTimeImmutable('-3 hours'));
igual(Soporte::estado($db, $cid, new DateTimeImmutable()), null, 'pasadas 2 horas, el menú vuelve a empezar');
Soporte::fijarEstado($db, $cid, 'humano', new DateTimeImmutable('-3 hours'));
igual(Soporte::estado($db, $cid, new DateTimeImmutable()), 'humano', '«una persona» dura 4 horas');
Soporte::fijarEstado($db, $cid, 'humano', new DateTimeImmutable('-5 hours'));
igual(Soporte::estado($db, $cid, new DateTimeImmutable()), null, '...y luego se acaba');
$db->exec("UPDATE contactos SET tipo = 'personal' WHERE id = $cid");
$limpiar();
$llega($DANNY, 'Hola');
igual([$llamadas(), str_starts_with($motivoUltimo(), 'Soporte')], [[], false], 'un contacto personal (familia, amigos) nunca entra al soporte');
$db->exec("UPDATE contactos SET tipo = 'cliente' WHERE id = $cid");

echo "== Operación soporte_responder (el Panel le contesta al cliente)\n";
$b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
const FL = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
$ip = 0;
$ejecutar = function (array $datos, ?string $op = null) use ($db, $SEC, $b64, &$ip): array {
    $cuerpo = json_encode(['operacion_id' => $op ?? bin2hex(random_bytes(16)), 'accion' => 'soporte_responder', 'datos' => $datos], FL);
    $t = time();
    $a = $b64(json_encode(['v' => 2, 'tipo' => 'ejecutar', 'inst' => 'tuwhatsapp', 'email' => 'soporte@tukanec.com', 'nombre' => 'Bot de soporte', 'rol' => 'dueno',
        'iat' => $t, 'exp' => $t + 30, 'nonce' => bin2hex(random_bytes(16)), 'bh' => $b64(hash('sha256', $cuerpo, true))], FL));
    $ip++;
    return (new TukanCentralV2($db))->procesar('ejecutar', 'POST', 'application/json; charset=utf-8', $cuerpo, $a . '.' . $b64(hash_hmac('sha256', $a, $SEC, true)), '10.9.0.' . $ip);
};
$db->exec("UPDATE contactos SET ultimo_entrante = now() WHERE id = $cid");
$limpiar();
$op = bin2hex(random_bytes(16));
[$h, $j] = $ejecutar(['telefono' => '+593 98 683 3077', 'texto' => 'Ya quedó cargada la vocalía ✅', 'solicitud' => 12], $op);
igual([$h, $j['ok'] ?? null, $j['operacion'] ?? null], [200, true, 'soporte_responder'], 'el Panel contesta: se acepta');
igual($textos(), ['Ya quedó cargada la vocalía ✅'], 'al cliente le llega por WhatsApp el mensaje');
[$h, $j] = $ejecutar(['telefono' => '+593 98 683 3077', 'texto' => 'Ya quedó cargada la vocalía ✅', 'solicitud' => 12], $op);
igual([$h, $j['repetida'] ?? null, count($textos())], [200, true, 1], 'la misma operación otra vez (reintento): no se manda dos veces');
[$h, $j] = $ejecutar(['telefono' => '593970000011', 'texto' => 'Hola']);
igual([$h, $j['codigo'] ?? null], [422, 'invalido'], 'a alguien que nunca escribió: no se le escribe primero');
$db->exec("UPDATE contactos SET ultimo_entrante = now() - interval '2 days' WHERE id = $cid");
[$h, $j] = $ejecutar(['telefono' => $DANNY, 'texto' => 'Hola']);
ok($h === 422 && str_contains((string) ($j['error'] ?? ''), '24 horas'), 'pasadas 24 horas: no se puede y se explica por qué');
[$h, $j] = $ejecutar(['telefono' => 'hola', 'texto' => 'Hola']);
igual([$h, $j['campo'] ?? null], [422, 'datos.telefono'], 'teléfono malo: 422');
[$h, $j] = $ejecutar(['telefono' => $DANNY, 'texto' => '   ']);
igual([$h, $j['campo'] ?? null], [422, 'datos.texto'], 'mensaje vacío: 422');
[$h, $j] = $ejecutar(['telefono' => $DANNY, 'texto' => str_repeat('a', 1001)]);
igual($h, 422, 'más de 1000 letras: 422');

echo "\nSoporte: $bien bien, $mal mal\n";
exit($mal > 0 ? 1 : 0);
