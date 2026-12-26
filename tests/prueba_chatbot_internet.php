<?php
declare(strict_types=1);

/**
 * (26 dic 2026) Bot de ayuda del internet de los conciertos (src/ChatbotInternet.php) con Meta, Firebase y portal simulados:
 * conversaciones completas por el webhook, sin quitarle mensajes a los otros chatbots, y el aviso de cupos llenos.
 * Con el portal de verdad (repo wifi-conciertos): PORTAL_URL y CODIGO_BUENO. VER_CHAT=1 muestra las conversaciones.
 * Uso: bash tests/correr.sh   → termina en "INTERNET: TODO BIEN"
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
$portal = rtrim((string) (getenv('PORTAL_URL') ?: getenv('WEBF_URL') ?: 'http://127.0.0.1:8091'), '/');
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba', 'TUKAN_IA_ENV' => '/no/existe',
          'TUWA_WEB_PRUEBA_PERMITIR' => parse_url($portal, PHP_URL_HOST) . ':' . parse_url($portal, PHP_URL_PORT),
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba_int'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{ChatbotInternet as Inter, ChatbotsExperiencias, ChatbotsTukan, Contactos, Empresas, Flujos, Lineas, LlamadaWeb, Modulos, PasosAvanzados, Reglas, Webhook};

$bien = 0;
$mal = 0;
function ok(bool $c, string $que): void
{
    global $bien, $mal;
    $c ? $bien++ : $mal++;
    if (!$c) {
        echo "  FALLA: $que\n";
    }
}
$db = db();
if (!str_contains((string) $db->query('SELECT current_database()')->fetchColumn(), 'prueba')) {
    exit("Solo en una base de prueba\n");
}
$tag = bin2hex(random_bytes(3));
$e = Empresas::crear($db, ['nombre' => "Internet $tag", 'estado' => 'activa', 'admin_correo' => "int$tag@tienda.ec", 'admin_nombre' => 'Dueño'])['empresa_id'];
Modulos::aplicarPlan($db, $e, 'todo');
$db->exec("DELETE FROM lineas WHERE phone_number_id = '950'");
$l = Lineas::guardarConexion($db, null, ['nombre' => 'Tukán Software', 'telefono' => '0983662181', 'phone_number_id' => '950', 'waba_id' => '951', 'token' => 'EAAGtokenDePrueba1234567890'], $e);
ChatbotsTukan::instalar($db, $l);
ChatbotsExperiencias::instalar($db, $l);
$huella = fn () => $db->query("SELECT md5(string_agg(nombre || activo || palabras || pasos || traducciones, '' ORDER BY id)) FROM flujos WHERE linea_id = $l AND nombre <> '" . Inter::NOMBRE . "'")->fetchColumn();
$antes = $huella();

echo "== Instalar\n";
// El chatbot solo acepta https: se instala con la dirección de verdad y, solo en la base de prueba, se cambia por la del portal simulado
$instalar = function () use ($db, $l, $portal): int {
    $id = Inter::instalar($db, $l);
    $db->prepare('UPDATE flujos SET pasos = replace(pasos, ?, ?) WHERE id = ?')->execute([Inter::PORTAL . '/bot/', "$portal/bot/", $id]);
    return $id;
};
$id = $instalar();
ok(!Inter::buscar($db, $l)['activo'], 'queda apagado');
ok(Flujos::elegir(Flujos::lista($db, $l), 'ayuda con el internet del concierto', 'es', false) === null, 'apagado no contesta');
$secreto = PasosAvanzados::secreto($db, $id);
Inter::encender($db, $l, true);
ok($instalar() === $id && Inter::buscar($db, $l)['activo'] && PasosAvanzados::secreto($db, $id) === $secreto, 'reinstalar no duplica, no lo apaga y conserva el secreto');
ok($antes === $huella(), 'los otros chatbots quedan idénticos');
if ($s = getenv('PORTAL_SECRETO')) {   // portal de verdad: usa el secreto que él ya tiene
    $db->prepare('UPDATE flujos SET web_secreto = ? WHERE id = ?')->execute([TuWhatsApp\Cifrado::cifrar($s), $id]);
    $secreto = $s;
}

echo "== Textos y caminos\n";
$pasos = array_column(Flujos::pasos(Inter::buscar($db, $l)), null, 'id');
$visto = ['p1' => true];
$cola = ['p1'];
foreach ($pasos as $p) {
    if (!empty($p['directo'])) {
        $cola[] = $p['id'];
    }
    foreach ($p['opciones'] ?? [] as $o) {
        ok(mb_strlen($o['titulo']) <= (count($p['opciones']) <= 3 ? 20 : 24), "«{$o['titulo']}» cabe en el botón");
    }
    ok(!preg_match('/\d+[.,]\d\d|USD|\$/', $p['texto']), "{$p['id']}: no lleva precios escritos");
}
while ($x = array_shift($cola)) {
    $visto[$x] = true;
    foreach (array_filter(array_merge([$pasos[$x]['siguiente'] ?? '', $pasos[$x]['si_falla'] ?? ''], array_column($pasos[$x]['opciones'] ?? [], 'ir_a'))) as $y) {
        if (!isset($visto[$y])) {
            $cola[] = $y;
        }
    }
}
ok(count($visto) === count($pasos), 'se puede llegar a todos los pasos');
$frases = array_merge(Reglas::listaPalabras(Inter::palabras()), ...array_map(fn ($p) => Reglas::listaPalabras($p['directo'] ?? ''), array_values($pasos)));
ok(!array_filter($frases, fn ($p) => mb_strlen($p) >= 40), 'ninguna frase se corta');

echo "== No le quita mensajes a los otros chatbots\n";
$todos = Flujos::lista($db, $l);
$otros = array_values(array_filter($todos, fn ($x) => $x['nombre'] !== Inter::NOMBRE));
$n = 0;
foreach ($otros as $f) {
    foreach (Reglas::listaPalabras($f['palabras']) as $p) {
        foreach (['%s', 'Hola, quiero información de %s', '¿Cuánto cuesta %s?', 'no funciona %s'] as $m) {
            $t = sprintf($m, $p);
            $n++;
            if ((Flujos::elegir($otros, $t, 'es', false)['nombre'] ?? '') !== (Flujos::elegir($todos, $t, 'es', false)['nombre'] ?? '')) {
                ok(false, "«{$t}» cambió de chatbot");
            }
        }
    }
}
ok($n > 1000, "$n mensajes de los otros siguen igual");
foreach (['precio del internet del concierto', 'no funciona el wifi del estadio', 'quiero la devolución del internet', 'el código del wifi no funciona', 'soporte, compré internet y no me funciona'] as $t) {
    ok((Flujos::elegir($todos, $t, 'es', false)['nombre'] ?? '') === Inter::NOMBRE, "«{$t}» llega a este bot");
}

echo "== Conversaciones completas\n";
$log = (string) getenv('SIM_LOG');
$ver = getenv('VER_CHAT') === '1';
$num = 0;
$llega = function (string $de, string $texto) use (&$num, $db, $log, $ver): string {
    file_put_contents($log, '');
    $num++;
    (new Webhook($db))->procesar(json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '951', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '593983662181', 'phone_number_id' => '950'],
        'contacts' => [['profile' => ['name' => 'Cliente'], 'wa_id' => $de]], 'messages' => [['from' => $de, 'id' => 'wamid.INT' . $num . bin2hex(random_bytes(3)), 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $texto]]]]]]]]]));
    $r = [];
    foreach (file($log) ?: [] as $x) {
        $x = json_decode($x, true);
        if (str_ends_with((string) $x['ruta'], '/950/messages') && ($x['cuerpo']['status'] ?? '') !== 'read') {
            $i = $x['cuerpo']['interactive'] ?? [];
            $ops = array_merge(array_column(array_column($i['action']['buttons'] ?? [], 'reply'), 'title'), array_column($i['action']['sections'][0]['rows'] ?? [], 'title'));
            $r[] = (string) ($x['cuerpo']['text']['body'] ?? $i['body']['text'] ?? '') . ($ops ? "\n[" . implode('] [', $ops) . ']' : '');
        }
    }
    if ($ver) {
        echo "\n  CLIENTE: $texto\n" . implode('', array_map(fn ($t) => '  BOT: ' . str_replace("\n", "\n       ", $t) . "\n", $r));
    }
    return implode("\n---\n", $r);
};
$tiene = function (string $r, array $que, string $caso): void {
    foreach ($que as $q) {
        ok(str_contains($r, $q), "$caso: falta «{$q}» (salió: " . mb_substr(str_replace("\n", ' ', $r) ?: 'nada', 0, 160) . ')');
    }
    ok(!preg_match('/\{\w+\}/', $r), "$caso: no queda ninguna variable suelta");
};
$bueno = getenv('CODIGO_BUENO') ?: 'ABC234';
$t = '593981130001';
$tiene($llega($t, 'Hola, necesito ayuda con el internet del concierto'), ['¿En qué te ayudo?', '[Precio y fecha]', '[Pedir una devolución]'], 'enlace del portal');
$tiene($llega($t, 'Precio y fecha'), ['USD', '¿Te ayudo en algo más?'], 'precio');
$tiene($llega($t, 'y sirve en general?'), ['palco y tribuna'], 'pregunta escrita: zona');
$tiene($llega($t, 'cómo me conecto'), ['Ya tengo un código'], 'pregunta escrita: conectarse');
$tiene($llega($t, 'No, gracias'), ['Disfruta el concierto'], 'despedida');
ok(Contactos::porTelefono($db, $l, $t)['flujo_id'] === null, 'al despedirse, el chat queda libre para los otros chatbots');
$tiene($llega($t, 'el internet del concierto está muy lento'), ['se reparte entre todos', '[Sigue sin funcionar]'], 'lento');

$t = '593981130002';
$tiene($llega($t, 'el wifi del concierto no me funciona'), ['Escríbeme solo tu *código*'], 'no funciona');
$tiene($llega($t, 'ZZZZZZ'), ['No encontré ese código', '[Perdí mi código]'], 'código malo');
$tiene($llega($t, 'Escribirlo otra vez'), ['Escríbeme solo tu *código*'], 'otra vez');
$tiene($llega($t, "mi código es " . strtolower($bueno)), ['ódigo', '¿Quedó resuelto?'], 'código bueno');
$tiene($llega($t, 'Sigue sin funcionar'), ['Una persona te contesta'], 'pasa a una persona');
ok($llega($t, 'hola?') === '', 'mientras atiende la persona, el bot no se mete');

$t = '593981130003';
$tiene($llega($t, 'quiero la devolución del internet porque no funciona'), ['/condiciones', 'lento, no hay devolución'], 'devolución');
$tiene($llega($t, $bueno), ['¿Anoto tu pedido', $bueno, '[Sí, anótalo]'], 'devolución: confirma');
$tiene($llega($t, 'Sí, anótalo'), ['qué pasó', 'tarjeta'], 'devolución: motivo');
$r = $llega($t, 'Se cayó el internet a las 9');
$tiene($r, ['anotado con el número', 'Todavía no está aprobado'], 'devolución: anotada');
ok((bool) preg_match('/número \*\d+\*/', $r), 'devolución: da el número del pedido');
$c = Contactos::porTelefono($db, $l, $t);
ok(str_contains((string) $c['etiquetas'], 'devolucion internet') && str_contains((string) $c['notas'], 'Se cayó el internet') && str_contains((string) $c['notas'], $bueno)
   && new DateTimeImmutable((string) $c['silencio_hasta']) > new DateTimeImmutable('+11 hours'), 'devolución: etiqueta, código y motivo quedan en el chat, y pasa a una persona');
$tiene($llega('593981130004', 'perdí mi código del wifi'), ['/recuperar'], 'código perdido');
$tiene($llega('593981130005', 'precio de TuSalón'), ['TuSalón'], 'los programas siguen contestando');

echo "== Portal caído\n";
$db->prepare("UPDATE flujos SET pasos = replace(pasos, '/bot/', '/no/') WHERE id = ?")->execute([$id]);
$t = '593981130006';
$tiene($llega($t, 'precio del internet del concierto'), ['no pude revisar el precio'], 'precio sin portal');
$instalar();

echo "== Aviso de cupos llenos\n";
$cuerpo = json_encode(['evento' => 'cupos_llenos', 'id' => 7, 'concierto' => 'Concierto de prueba', 'cupos' => 50]);
$ts = (string) time();
$firma = LlamadaWeb::firmar($secreto, $ts, $cuerpo);
ok(Inter::aviso($db, $cuerpo, $ts, 'sha256=mala')[0] === 401 && Inter::aviso($db, $cuerpo, (string) (time() - 600), LlamadaWeb::firmar($secreto, (string) (time() - 600), $cuerpo))[0] === 401, 'firma mala o vieja: no entra');
ok(Inter::aviso($db, $cuerpo, $ts, $firma)[0] === 503, 'si nadie tiene la app, lo dice y el portal lo intenta de nuevo');
// El celular del dueño, con Firebase simulado
putenv('TUWA_FCM_URL=' . getenv('FCM_URL'));
putenv('TUWA_FCM_TOKEN_URL=' . getenv('FCM_URL') . '/token');
$db->prepare("INSERT INTO ajustes (clave, valor) VALUES ('fcm_clave', ?) ON CONFLICT (clave) DO UPDATE SET valor = EXCLUDED.valor")->execute([TuWhatsApp\Cifrado::cifrar(json_encode(['type' => 'service_account',
    'project_id' => 'tukan-mensajes-prueba', 'client_email' => getenv('FCM_SIM_CORREO'), 'private_key' => file_get_contents((string) getenv('FCM_SIM_PRIVADA')), 'token_uri' => 'https://oauth2.googleapis.com/token']))]);
$db->prepare("INSERT INTO fcm_dispositivos (dispositivo, secreto_hash, token, usuario_id, vinculado) SELECT ?, 'x', 'token-duenio', id, now() FROM usuarios WHERE empresa_id = ? AND rol = 'admin'")->execute([bin2hex(random_bytes(16)), $e]);
file_put_contents((string) getenv('FCM_LOG'), '');
$r = Inter::aviso($db, $cuerpo, $ts, $firma);
ok($r === [200, ['ok' => true, 'entregados' => 1]], 'le llega al dueño en la app (salió: ' . json_encode($r) . ')');
$enviado = (string) file_get_contents((string) getenv('FCM_LOG'));
ok(str_contains($enviado, 'Se llenaron los 50 cupos') && str_contains($enviado, 'Concierto de prueba'), 'dice cuántos cupos y qué concierto');
ok(Inter::aviso($db, $x = json_encode(['evento' => 'otro']), $ts, LlamadaWeb::firmar($secreto, $ts, $x))[0] === 422, 'otro aviso: no se manda');
file_put_contents((string) getenv('FCM_LOG'), '');
$x = json_encode(['evento' => 'aviso', 'titulo' => 'El router no responde', 'texto' => 'Desde las 20:00']);
ok(Inter::aviso($db, $x, $ts, LlamadaWeb::firmar($secreto, $ts, $x))[0] === 200 && str_contains((string) file_get_contents((string) getenv('FCM_LOG')), 'El router no responde'), 'aviso general del portal: llega con su título');
$x = json_encode(['evento' => 'aviso', 'texto' => 'sin título']);
ok(Inter::aviso($db, $x, $ts, LlamadaWeb::firmar($secreto, $ts, $x))[0] === 422, 'aviso sin título: no se manda');

echo $mal === 0 ? "INTERNET: TODO BIEN ($bien)\n" : "INTERNET: $mal FALLAS ($bien bien)\n";
exit($mal === 0 ? 0 : 1);
