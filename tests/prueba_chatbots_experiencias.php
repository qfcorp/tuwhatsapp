<?php
declare(strict_types=1);

/**
 * (23 dic 2026) El bot de los negocios nuevos (src/ChatbotsExperiencias.php) con Meta simulado: conversaciones completas por el
 * webhook, sin precios, y sin quitarle ningún mensaje a los chatbots de los programas.
 * Uso: bash tests/correr.sh   → termina en "EXPERIENCIAS: TODO BIEN"
 */
$sim = getenv('SIM_URL') ?: 'http://127.0.0.1:8097';
foreach (['TUWA_LLAVE' => str_repeat('ab', 32), 'META_GRAPH_URL' => $sim, 'META_APP_SECRET' => 'secreto_de_prueba', 'TUKAN_IA_ENV' => '/no/existe',
          'TUWA_ARCHIVOS' => getenv('TUWA_ARCHIVOS') ?: sys_get_temp_dir() . '/tuwa_archivos_prueba_exp'] as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Bot, ChatbotsExperiencias as Exp, ChatbotsTukan, Contactos, Enlaces, Flujos, Lineas, Reglas, Traducir, Webhook};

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
$db->exec("DELETE FROM lineas WHERE phone_number_id = '930'");
$l = Lineas::guardarConexion($db, null, ['nombre' => 'Tukán Software', 'telefono' => '0983662181', 'phone_number_id' => '930', 'waba_id' => '931', 'token' => 'EAAGtokenDePrueba1234567890']);
ChatbotsTukan::instalar($db, $l);
$antes = $db->query("SELECT md5(string_agg(nombre || palabras || pasos || traducciones, '' ORDER BY id)) FROM flujos WHERE linea_id = $l")->fetchColumn();
$db->exec("UPDATE lineas SET ia_conocimiento = 'Lo de siempre.', idioma_auto = true, idiomas = 'es,en,pt,fr,it' WHERE id = $l");

echo "== Instalar y reinstalar\n";
$r = Exp::instalar($db, $l);
ok($r['creados'] === [Exp::NOMBRE] && count($r['enlaces']) === count(Exp::ENLACES), 'crea el chatbot y sus enlaces');
$c1 = $db->query("SELECT ia_conocimiento FROM lineas WHERE id = $l")->fetchColumn();
$r = Exp::instalar($db, $l);
$c2 = $db->query("SELECT ia_conocimiento FROM lineas WHERE id = $l")->fetchColumn();
ok($r['actualizados'] === [Exp::NOMBRE] && $c1 === $c2 && str_starts_with($c1, "Lo de siempre.\n\n") && substr_count($c1, Exp::MARCA_INI) === 1, 'reinstalar no duplica, y lo que ya sabía la IA queda');
ok(Exp::conConocimiento('A ' . Exp::MARCA_INI . ' viejo ' . Exp::MARCA_FIN . ' Z') === 'A ' . Exp::conocimiento() . ' Z', 'cambia solo su bloque');
ok(mb_strlen(Exp::conocimiento()) < 3300, 'cabe en «Lo que sabe la IA» (8000) junto a lo de los programas: ' . mb_strlen(Exp::conocimiento()));
$ahoraMd5 = $db->query("SELECT md5(string_agg(nombre || palabras || pasos || traducciones, '' ORDER BY id)) FROM flujos WHERE linea_id = $l AND nombre <> '" . Exp::NOMBRE . "'")->fetchColumn();
ok($antes === $ahoraMd5, 'los chatbots de los programas quedan idénticos');

echo "== Textos: sin precios, completos en inglés y que caben\n";
$todos = Flujos::lista($db, $l);
$f = array_values(array_filter($todos, fn ($x) => $x['nombre'] === Exp::NOMBRE))[0];
$tukan = array_values(array_filter($todos, fn ($x) => $x['nombre'] !== Exp::NOMBRE));
$def = Exp::definicion();
foreach (Reglas::listaPalabras($def['palabras']) as $p) {
    ok(mb_strlen($p) < 40, "«{$p}» no se corta");
}
ok(count(Reglas::listaPalabras($def['palabras'])) === count(array_unique(array_map('trim', explode(',', $def['palabras'])))), 'ninguna palabra se pierde por el máximo');
$tr = Traducir::datos($f)['en']['pasos'];
foreach (Flujos::pasos($f) as $p) {
    foreach ([$p['texto'], $tr[$p['id']]['texto']] as $t) {
        ok($t !== '' && mb_strlen($t) < 1000, "{$p['id']}: tiene texto y no se corta (" . mb_strlen($t) . ')');
        ok(!preg_match('/[$€]|USD|\bIVA\b|gratis|\bfree\b|d[oó]lar|TuFactura/iu', $t), "{$p['id']}: sin precios ni nada gratis");
    }
    foreach ($p['opciones'] ?? [] as $k => $o) {
        foreach ([$o['titulo'], $tr[$p['id']]['opciones'][$k]] as $t) {
            ok($t !== '' && mb_strlen($t) <= (count($p['opciones']) <= 3 ? 20 : 24), "{$p['id']}: «{$t}» cabe en el botón");
        }
    }
}
ok(!preg_match('/\$\s?\d|\d\s?USD/u', Exp::conocimiento()), 'lo que sabe la IA no trae precios');
ok(!str_contains(json_encode($def, JSON_UNESCAPED_SLASHES) . Exp::conocimiento(), 'hincha.tukanec'), 'las demos van en vitrina.tukanec.com, sin «hincha»');

echo "== No le quita mensajes a los programas\n";
$n = 0;
foreach (ChatbotsTukan::DIRECTO as $prog => $lista) {
    foreach (array_unique(array_merge([$prog], Reglas::listaPalabras($lista))) as $p) {
        foreach (['Hola, quiero una demo para mi %s', 'precios para %s', '¿Cuánto cuesta %s?', 'información de %s', 'soy %s y quiero información', '%s', 'I want a demo for my %s', 'how much is %s'] as $m) {
            foreach (['es', 'en'] as $i) {
                $t = sprintf($m, $p);
                $a = Flujos::elegir($tukan, $t, $i, false);
                $b = Exp::preferir($todos, ['etiquetas' => ''], Flujos::elegir($todos, $t, $i, false), $t);
                $n++;
                if (($a['nombre'] ?? '') !== ($b['nombre'] ?? '')) {
                    ok(false, "«{$t}» ($i) iba a «" . ($a['nombre'] ?? 'nadie') . '» y ahora a «' . ($b['nombre'] ?? 'nadie') . '»');
                }
            }
        }
    }
}
ok($n > 5000, "$n mensajes de los programas siguen llegando a donde llegaban");
foreach (['Hola', 'Buenos días, info', 'Gracias', 'Me interesa', 'tengo un problema con TuEvento', 'marcador vmix', 'títulos vMix a medida', 'quiero hablar con un asesor'] as $t) {
    ok((Flujos::elegir($tukan, $t, 'es', false)['nombre'] ?? '') === (Flujos::elegir($todos, $t, 'es', false)['nombre'] ?? ''), "«{$t}» sigue igual");
}

echo "== Conversaciones completas (webhook, Meta simulado)\n";
$log = (string) getenv('SIM_LOG');
$num = 0;
$llega = function (string $de, string $texto, string $boton = '') use (&$num, $db, $log): array {
    file_put_contents($log, '');
    $num++;
    $m = ['from' => $de, 'id' => 'wamid.EXP' . $num, 'timestamp' => (string) time()] + ($boton === '' ? ['type' => 'text', 'text' => ['body' => $texto]]
        : ['type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => $boton, 'title' => $texto]]]);
    (new Webhook($db))->procesar(json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '931', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '593983662181', 'phone_number_id' => '930'],
        'contacts' => [['profile' => ['name' => 'Cliente'], 'wa_id' => $de]], 'messages' => [$m]]]]]]]));
    $r = [];
    foreach (file($log) ?: [] as $x) {
        $x = json_decode($x, true);
        if (str_ends_with((string) $x['ruta'], '/930/messages') && ($x['cuerpo']['status'] ?? '') !== 'read') {
            $r[] = (string) ($x['cuerpo']['text']['body'] ?? $x['cuerpo']['interactive']['body']['text'] ?? '');
        }
    }
    return $r;
};
$contacto = fn (string $tel) => Contactos::porTelefono($db, $l, $tel);
$i = 0;
$ver = getenv('VER_CHAT') === '1';
foreach (Exp::ENLACES as $codigo => [$nombre, $texto, $paso]) {
    $url = (string) Enlaces::abrir($db, $codigo);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    ok(str_contains($url, '593983662181') && ($q['text'] ?? '') === $texto, "enlace $codigo: abre el WhatsApp de Tukán con su frase");
    $tel = (str_starts_with($texto, 'Hi') ? '1786555' : '59398111') . sprintf('%04d', ++$i);
    $en = str_starts_with($texto, 'Hi');
    $esp = $en ? $tr[$paso]['texto'] : array_column($def['pasos'], 'texto', 'id')[$paso];
    $r = $llega($tel, $texto);
    ok($r === [$esp], "$codigo: contesta su tema" . ($en ? ' en inglés' : '') . ' (salió: ' . mb_substr($r[0] ?? 'nada', 0, 60) . ')');
    $c = $contacto($tel);
    ok(str_contains((string) $c['etiquetas'], 'experiencias') && $c['etapa'] === 'interesado', "$codigo: queda con su etiqueta y en Interesado");
    if ($paso === 'p1') {
        continue;
    }
    $d = $en ? 'Jump Party, Miami, 12 units, no website' : 'Empresa Uno, Quito, 200 personas, ¿cuánto cuesta?';
    $r = $llega($tel, $d);
    $c = $contacto($tel);
    ok(count($r) === 1 && str_starts_with($r[0], $en ? 'Thank you' : '¡Gracias!') && str_contains((string) $c['notas'], $d) && new DateTimeImmutable((string) $c['silencio_hasta']) > new DateTimeImmutable('+11 hours'),
       "$codigo: guarda los datos, pasa a una persona y se calla");
    ok($llega($tel, 'precio') === [], "$codigo: mientras atiende la persona, el bot no se mete");
}
// Al otro día preguntan el precio: no salen los precios de los programas
$tel = '593981110001';
$db->exec("UPDATE contactos SET silencio_hasta = NULL WHERE linea_id = $l");
$r = $llega($tel, 'Buenas, ¿y cuánto cuesta?');
ok(count($r) === 1 && str_contains($r[0], 'Cada proyecto se cotiza'), 'al día siguiente «¿cuánto cuesta?» no recibe los precios de los programas (salió: ' . mb_substr($r[0] ?? 'nada', 0, 80) . ')');
$db->exec("UPDATE contactos SET flujo_id = NULL, flujo_hasta = NULL WHERE linea_id = $l");
$r = $llega($tel, 'precio de TuSalón');
ok(str_contains(implode(' ', $r), 'TuSalón'), 'pero si nombra un programa, recibe el programa');
$r = $llega('593981119001', '¿Cuánto cuesta lo de los inflables?');
ok(count($r) === 1 && str_contains($r[0], 'carritos de comida'), 'alguien nuevo que pregunta el precio de los inflables cae en inflables');
$r = $llega('593981119002', 'precio');
ok(str_contains(implode(' ', $r), 'los precios'), 'alguien nuevo que solo dice «precio» sigue en los programas');
// Menú de la Vitrina: toca una opción, escribe otra cosa, y precio desde el menú
$tel = '593981119003';
$r = $llega($tel, 'Hola Tukán, vengo de la Vitrina 3D.');
ok(count($r) === 1 && str_contains($r[0], '¿Qué te interesa?'), 'la portada de la Vitrina muestra el menú');
$r = $llega($tel, 'Bodas', "f{$f['id']}:p1:1");
ok(str_contains($r[0] ?? '', 'demo-boda'), 'tocar Bodas lleva a bodas');
$tel = '593981119004';
$llega($tel, 'Hola Tukán, vengo de la Vitrina 3D.');
ok(str_contains($llega($tel, 'cuanto cuesta')[0] ?? '', 'se cotiza'), 'preguntar el precio en el menú: se cotiza, sin valores');
foreach (['inflables' => 'espacio.html?c=fiesta', 'carritos de comida' => 'carritos de comida', 'autos' => 'carro.html', 'carros' => 'carro.html', 'departamentos' => 'depa.html', 'viajes' => 'c=viaje',
          'contenedores' => 'contenedor', 'lotes' => 'lotización', 'domos' => 'domo', 'juegos infantiles' => 'juego infantil'] as $tema => $debe) {
    $r = $llega('59398112' . sprintf('%04d', ++$i), "Hola Tukán, vengo de la Vitrina 3D ($tema). Me interesa el rojo.");
    ok(count($r) === 1 && str_contains($r[0], $debe), "Vitrina 3D ($tema): directo a su tema");
}
foreach (['inflatables' => 'food carts', 'dumpsters' => 'driveway'] as $tema => $debe) {
    ok(str_contains($llega('1786556' . sprintf('%04d', ++$i), "Hi Tukán, I come from the 3D Showroom ($tema). I like the castle.")[0] ?? '', $debe), "3D Showroom ($tema): directo y en inglés");
}
// (23 dic 2026) Botón «Me interesa» de la Vitrina 3D: lo escogido y el enlace de la demostración, con la dirección nueva y la de antes
foreach ([
    ["Hola, me interesa el Sedán Ejemplo (ejemplo). Lo armé así:\n- Pintura: Azul pacífico\n- Interior: Camel\n- Aros: Bronce", 'carro.html?c=ejemplo#pintura=azul', 'carro.html'],
    ["Hola, me interesa el Sedán Ejemplo.", 'carro.html', 'carro.html'],
    ["Hola, me interesa (ejemplo):\n- Castillo inflable: 4 m de ancho", 'espacio.html?c=fiesta#producto=castillo', 'espacio.html?c=fiesta'],
    ["Hola, me interesan estos productos (ejemplo):\n- Mesa redonda con 8 sillas: 1,8 m\n- Arco de globos: 2 m", 'espacio.html?c=fiesta', 'espacio.html?c=fiesta'],
    ["Hola, me interesa (ejemplo):\n- Sedán: 4,6 m", 'espacio.html?c=carro', 'carro.html'],
    ["Hola, me interesa Departamento Ejemplo (82 m²). Escogí piso roble. Estoy viendo: Cocina.", 'depa.html?c=ejemplo', 'depa.html'],
    ["Hola, me imaginé en «Montaña nevada» y me interesa.", 'selfi.html?c=viaje#lugar=nieve', 'c=viaje'],
    ["Hola, me imaginé en «Sala» y me interesa.", 'selfi.html?c=depa', 'depa.html'],
    ["Hola, me interesa el lote 14 de Lotización Ejemplo (250 m², reservado). Avíseme si queda libre.", 'lotes.html?c=ejemplo#lote=14', 'lotes.html?c=ejemplo'],
    ["Hola, me interesa un lote en Lotización Ejemplo.", 'lotes.html?c=ejemplo', 'lotes.html?c=ejemplo'],
    ["Hola, me interesa (ejemplo):\n- Contenedor de 15,3 m³: 6,7 m de largo", 'espacio.html?c=contenedores', 'espacio.html?c=contenedores'],
    ["Hola, me interesa (ejemplo):\n- Cabaña en A: 6 m", 'espacio.html?c=domos', 'espacio.html?c=domos'],
    ["Hola, me interesa (ejemplo):\n- Sube y baja: 2 m", 'espacio.html?c=juegos', 'espacio.html?c=juegos'],
    ["Hola, me interesa (ejemplo):\n- Carrito de canguil: 1 m", 'espacio.html?c=fiesta', 'espacio.html?c=fiesta'],
    ["Hola, vi la Vitrina 3D y me interesa mostrar mis productos así.", '', '¿Qué te interesa?'],
    ["Hi, I am interested in (sample):\n- 10-yard dumpster: 12 ft long", 'espacio.html?c=contenedores-en', 'espacio.html?c=contenedores-en'],
    ["Hi, I am interested in (sample):\n- Popcorn cart: 3 ft wide", 'espacio.html?c=fiesta-en', 'espacio.html?c=fiesta-en'],
    ["Hola, me imaginé en «Playa» y me interesa.", 'selfi.html', 'c=viaje'],
    ["Hola, me interesa (ejemplo):\n- Contenedor de 20 yardas: 6,7 m de largo", 'espacio.html?c=contenedores', 'contenedor en la entrada'],
    ["Hola, me interesa (ejemplo):\n- Casa contenedor: 12 m de largo", 'espacio.html?c=domos', 'Tu domo'],
    ["Hola, me interesa (ejemplo):\n- Torre con columpio: 4 m", 'espacio.html?c=juegos', 'juego infantil'],
    ["Hola, me interesa el lote 14 (ejemplo): 250 m², libre.", 'lotes.html?c=ejemplo', 'lotización'],
    ["Hola, vi la Vitrina 3D y me interesa mostrar mis productos en 3D.", '', '¿Qué te interesa?'],
    ["Hola, me interesa mostrar mis productos en 3D.", '', '¿Qué te interesa?'],
    ["Hola, me interesa algo nuevo.", 'otrapagina.html?c=ejemplo', '¿Qué te interesa?'],
] as [$t, $pag, $debe]) {
    foreach (['https://vitrina.tukanec.com/', 'https://hincha.tukanec.com/vitrina/'] as $base) {
        $r = $llega('59398113' . sprintf('%04d', ++$i), "$t\n$base$pag");
        ok(count($r) === 1 && str_contains($r[0], $debe), "Me interesa «{$base}{$pag}» (" . mb_substr($t, 0, 45) . ') (salió: ' . mb_substr($r[0] ?? 'nada', 0, 60) . ')');
    }
}
if ($ver) {
    foreach ([['Hola Tukán 👋 Quiero información para agencias y marcas', 'Agencia Uno, lanzamiento de una bebida, Quito, 20 de febrero, 300 personas']] as $ch) {
        foreach (Flujos::simular($f, $ch, 'Tukán') as $x) {
            echo "[{$x['de']}] {$x['texto']}\n\n";
        }
    }
}
$db->exec("DELETE FROM lineas WHERE id = $l");
echo $mal === 0 ? "EXPERIENCIAS: TODO BIEN ($bien pruebas)\n" : "EXPERIENCIAS: $mal FALLAS de " . ($bien + $mal) . "\n";
exit($mal === 0 ? 0 : 1);
