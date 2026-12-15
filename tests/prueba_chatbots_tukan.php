<?php
declare(strict_types=1);

/**
 * (23 nov 2026) Los chatbots de ventas de Tukán (desde el 24 nov también «Tienda gráficos vMix») (src/ChatbotsTukan.php): se instalan, se reinstalan sin duplicar,
 * arrancan con las palabras correctas en cada idioma, contestan en el idioma del cliente y llegan a cada enlace.
 * Uso: bash tests/correr.sh (necesita la base de prueba)   → termina en "CHATBOTS TUKAN: TODO BIEN"
 */
putenv('TUWA_LLAVE=' . str_repeat('ab', 32));
if (!getenv('TUWA_ARCHIVOS')) {
    putenv('TUWA_ARCHIVOS=' . sys_get_temp_dir() . '/tuwa_archivos_prueba_chatbots');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use TuWhatsApp\{Archivos, ChatbotsTukan, Flujos, Reglas, Traducir};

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
$e = (int) $db->query("INSERT INTO empresas (nombre) VALUES ('Tukan Software prueba chatbots') RETURNING id")->fetchColumn();
$l = (int) $db->query("INSERT INTO lineas (empresa_id, nombre, telefono) VALUES ($e, 'Tukán Software', '593983662181') RETURNING id")->fetchColumn();
$otro = (int) $db->query("INSERT INTO flujos (linea_id, nombre, activo, palabras, pasos) VALUES ($l, 'Mi chatbot', true, 'hola', '[]') RETURNING id")->fetchColumn();

echo "== Instalar y reinstalar\n";
$r = ChatbotsTukan::instalar($db, $l);
ok($r['creados'] === ChatbotsTukan::NOMBRES && $r['actualizados'] === [], 'crea los 6 chatbots');
ok($r['faltan'] === [] && $r['pdf'] >= 25, 'pone los PDF de planes en los pasos (' . $r['pdf'] . ')');
$rutas1 = $db->query("SELECT pasos FROM flujos WHERE linea_id = $l AND nombre = 'Precios y planes'")->fetchColumn();
$db->exec("UPDATE flujos SET activo = false, palabras = 'cambiada' WHERE linea_id = $l AND nombre = 'Soporte'");
$r = ChatbotsTukan::instalar($db, $l);
ok($r['creados'] === [] && $r['actualizados'] === ChatbotsTukan::NOMBRES, 'la segunda vez los actualiza (no duplica)');
ok($db->query("SELECT pasos FROM flujos WHERE linea_id = $l AND nombre = 'Precios y planes'")->fetchColumn() === $rutas1, 'reinstalar reutiliza los mismos PDF (no copia otra vez)');
ok((int) $db->query("SELECT count(*) FROM flujos WHERE linea_id = $l")->fetchColumn() === count(ChatbotsTukan::NOMBRES) + 1, 'quedan los de Tukán (6 + 24 «Info») + el chatbot propio del negocio');
ok((bool) $db->query("SELECT activo AND palabras LIKE 'soporte%' FROM flujos WHERE linea_id = $l AND nombre = 'Soporte'")->fetchColumn(), 'vuelve a poner textos de fábrica y lo enciende');
ok($db->query("SELECT palabras FROM flujos WHERE id = $otro")->fetchColumn() === 'hola', 'no toca otros chatbots');
try {
    ChatbotsTukan::instalar($db, 999999);
    ok(false, 'número que no existe');
} catch (RuntimeException) {
    ok(true, '');
}

$flujos = [];
foreach (Flujos::lista($db, $l) as $f) {
    if ($f['nombre'] !== 'Mi chatbot') {
        $flujos[$f['nombre']] = $f;
    }
}
$linea = ['id' => $l, 'nombre' => 'Tukán Software', 'idioma_auto' => true, 'idiomas' => 'es,en,pt,fr,it'];

echo "== Todo traducido, botones que caben y nada prohibido\n";
foreach ($flujos as $nombre => $f) {
    ok($f['disparador'] === 'palabras' && $f['activo'], "$nombre: arranca solo con palabras (no tapa el menú del primer mensaje)");
    $tr = Traducir::datos($f);
    foreach (Flujos::pasos($f) as $p) {
        foreach (Traducir::OTROS as $i) {
            ok(trim((string) ($tr[$i]['pasos'][$p['id']]['texto'] ?? '')) !== '', "$nombre {$p['id']}: tiene texto en $i");
            foreach ($p['opciones'] ?? [] as $k => $o) {
                $t = (string) ($tr[$i]['pasos'][$p['id']]['opciones'][$k] ?? '');
                ok($t !== '', "$nombre {$p['id']}: opción $k traducida al $i");
                ok(mb_strlen($t) <= (count($p['opciones']) <= 3 ? 20 : 24), "$nombre {$p['id']}: «{$t}» cabe en el botón");
            }
            ok(trim((string) ($tr[$i]['palabras'] ?? '')) !== '', "$nombre: palabras en $i");
        }
        foreach ($p['opciones'] ?? [] as $o) {
            ok(mb_strlen($o['titulo']) <= (count($p['opciones']) <= 3 ? 20 : 24), "$nombre {$p['id']}: «{$o['titulo']}» cabe en el botón");
        }
    }
    $todo = $f['pasos'];   // lo que el chatbot dice (las palabras que lo arrancan pueden decir "free trial": eso lo escribe el cliente)
    foreach ($tr as $x) {
        $todo .= json_encode($x['pasos'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    ok(!str_contains($todo, 'TuFactura'), "$nombre: no ofrece TuFactura (todavía no se vende)");
    ok(!preg_match('/gratis|grátis|free trial|prueba gratuita/iu', $todo), "$nombre: no ofrece nada gratis");
    ok(!preg_match('/whatsapp\.tukanec\.com\/\?r=registro|tuner\.tukanec\.com\/\?r=registro|demo=1/u', $todo), "{$nombre}: WhatsApp Tukán, TuDron y TuBroadcast sin demo");
}

/** Qué chatbot arranca con este mensaje para un cliente de este idioma ('' = ninguno): la misma regla de Flujos::responder. */
function cual(array $flujos, string $texto, string $idioma): string
{
    $f = Flujos::elegir(array_values($flujos), $texto, $idioma, false);
    return $f === null ? '' : (string) $f['nombre'];
}

echo "== Qué chatbot arranca con mensajes reales\n";
foreach ([
    ['Hola Tukán, quiero una demo de TuSalón para mi peluquería.', 'es', 'Pedir demo'],   // el botón de tukansoftware.com
    ['Hola Tukán, quiero una demo para mi negocio.', 'es', 'Pedir demo'],
    ['Hola, vengo del anuncio de TuVocalía y quiero una demostración', 'es', 'Pedir demo'],   // (23 nov) mensaje real del anuncio
    ['¿Tienen versión de prueba?', 'es', 'Pedir demo'],
    ['Hi, I would like a demo', 'en', 'Pedir demo'],
    ['Can I get a free trial?', 'en', 'Pedir demo'],
    ['Quero testar o programa', 'pt', 'Pedir demo'],
    ['¿Cuánto cuesta?', 'es', 'Precios y planes'],
    ['Hola, precios por favor', 'es', 'Precios y planes'],
    ['Hi, how much is it?', 'en', 'Precios y planes'],
    ['What are your prices?', 'en', 'Precios y planes'],
    ['Quanto custa?', 'pt', 'Precios y planes'],
    ['Bonjour, combien ça coûte ?', 'fr', 'Precios y planes'],
    ['Quanto costa?', 'it', 'Precios y planes'],
    ['Tengo un problema con TuSalón', 'es', 'Soporte'],
    ['No puedo entrar a mi cuenta', 'es', 'Soporte'],
    ['Olvidé mi contraseña', 'es', 'Soporte'],
    ['It is not working', 'en', 'Soporte'],
    ['Quiero hablar con un asesor', 'es', 'Hablar con un asesor'],
    ['I want to talk to someone', 'en', 'Hablar con un asesor'],
    ['Posso falar com alguém?', 'pt', 'Hablar con un asesor'],
    // (29 nov 2026) el cliente escribe solo el nombre del programa: antes no arrancaba ningún chatbot
    ['TuVocalía', 'es', 'Precios y planes'],
    ['Hola, información de TuGym', 'es', 'Info TuGym'],    // (30 nov 2026) «información de <programa>» va directo a su ficha
    ['quiero saber de tuconsultorio', 'es', 'Precios y planes'],
    ['demo de TuVocalía', 'es', 'Pedir demo'],           // «demo de <programa>» le gana al nombre solo
    ['Tengo un problema con TuGym', 'es', 'Soporte'],    // soporte le gana al nombre solo
    ['precio de gráficos vMix', 'es', 'Tienda gráficos vMix'],
    ['No hay problema, gracias', 'es', ''],          // "problema" suelto no es soporte
    ['Le escribí por error', 'es', ''],
    ['Hola', 'es', ''],                              // el saludo lo contesta el menú de siempre
    ['Buenos días, info', 'es', ''],
    ['Hello', 'en', ''],
    ['how much is it?', 'es', ''],                  // las palabras en inglés solo para clientes en inglés
    // (24 nov 2026) el botón «¿Dudas? Escríbenos» de tienda.tukansoftware.com y Mis compras
    ['Hola, tengo una duda sobre los gráficos para vMix de la Tienda Tukán: ', 'es', 'Tienda gráficos vMix'],
    ['Hola, compré en la Tienda Tukán (pedido N° 12) y tengo una duda: ', 'es', 'Tienda gráficos vMix'],
    ['¿Tienen marcadores para vMix de ecuavóley?', 'es', 'Tienda gráficos vMix'],
    ['Hi, do you sell vMix graphics?', 'en', 'Tienda gráficos vMix'],
    ['Olá, vocês têm placar para vMix?', 'pt', 'Tienda gráficos vMix'],
    ['Quiero una tienda en línea para mi negocio', 'es', ''],   // «tienda» suelta no es la de vMix
    // (29 nov 2026) el formulario «Títulos a medida» de la tienda: dice «vMix» y «títulos vMix», pero gana el chatbot más específico
    ["Hola Tukán 👋 Quiero *títulos vMix a medida* (solicitud N° 12 de la Tienda Tukán).\nNombre: Juan Pérez\nTipo: Marcador deportivo\nDeporte o evento: Fútbol\nPara cuándo: 15/12/2026\nDetalle: colores azul y blanco", 'es', 'Títulos vMix a medida'],
    ['Quiero gráficos para vMix', 'es', 'Tienda gráficos vMix'],
    ['quiero graficos para vmix', 'es', 'Tienda gráficos vMix'],
    // (15 dic 2026) OBS y cintillos arrancan el chatbot de la tienda
    ['¿Tienen títulos para OBS?', 'es', 'Tienda gráficos vMix'],
    ['OBS', 'es', 'Tienda gráficos vMix'],
    ['Quiero cintillos de Navidad para vMix', 'es', 'Tienda gráficos vMix'],
    ['Do you have an OBS scoreboard?', 'en', 'Tienda gráficos vMix'],
    ['Hola, tengo una duda sobre los gráficos para vMix y OBS de la Tienda Tukán: ', 'es', 'Tienda gráficos vMix'],
    ['Quiero títulos a medida para OBS', 'es', 'Títulos vMix a medida'],
    ['¿Hacen títulos personalizados para mi liga?', 'es', 'Títulos vMix a medida'],
    ['Necesito gráficos exclusivos para un evento', 'es', 'Títulos vMix a medida'],
    ['Hi, do you make custom vMix graphics?', 'en', 'Títulos vMix a medida'],
    ['Vocês fazem gráficos personalizados?', 'pt', 'Títulos vMix a medida'],
    ['Vous faites un habillage sur mesure ?', 'fr', 'Títulos vMix a medida'],
    ['Fate grafiche su misura?', 'it', 'Títulos vMix a medida'],
] as [$texto, $idioma, $esperado]) {
    $sale = cual($flujos, $texto, $idioma);
    ok($sale === $esperado, "«{$texto}» ($idioma) → esperaba «{$esperado}», salió «{$sale}»");
}

echo "== Recorridos completos en cada idioma\n";
$caminos = [
    // [chatbot, idioma, toques (número de opción o texto), lo que debe decir el último mensaje]
    ['Pedir demo', 'es', ['1', '1'], 'https://tusalon.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['1', '2'], 'https://tuspa.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['2', '1'], 'https://tugroomer.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['2', '2'], 'https://tuguarderia.tukanec.com/pedir_demo.php'],
    ['Pedir demo', 'es', ['3', '1'], 'https://tulavadora.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['3', '2'], 'https://tumecanica.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['4', '1'], 'https://tuevento.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['4', '2'], 'https://tuplanner.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['4', '3'], 'https://tuhospedaje.tukanec.com/?r=registro'],
    ['Pedir demo', 'es', ['6'], 'TuDron* no tiene demo'],
    ['Pedir demo', 'en', ['Pets', 'TuGroomer'], 'Request your *TuGroomer* demo'],
    ['Pedir demo', 'pt', ['Carros', '2'], 'Peça sua demonstração do *TuMecánica*'],
    ['Pedir demo', 'fr', ['1', 'TuSpa'], 'Demandez votre démo de *TuSpa*'],
    ['Pedir demo', 'it', ['Eventi e hotel', 'TuHospedaje'], 'Richiedi la demo di *TuHospedaje*'],
    ['Precios y planes', 'es', ['1', '1'], '$12,99 + IVA'],
    ['Precios y planes', 'es', ['2', 'TuGuardería Canina'], 'Cada sede extra: $10'],
    ['Precios y planes', 'es', ['3', '3'], 'Flota Tukán'],
    ['Precios y planes', 'es', ['5', '1', '1'], 'Cada deporte adicional: $7'],
    ['Precios y planes', 'en', ['Sports and academies', 'TuAcademia'], 'Each extra discipline: $7'],
    ['Precios y planes', 'en', ['WhatsApp Tukán'], '$15 + VAT'],
    ['Precios y planes', 'pt', ['Eventos e hotéis', 'TuHospedaje'], 'US$ 33,99'],
    ['Precios y planes', 'es', ['Más programas', 'TuBroadcast'], 'https://tuner.tukanec.com/?r=comprar'],
    // (29 nov 2026) programas que faltaban en el menú de precios, con su ficha de venta
    ['Precios y planes', 'es', ['Más programas', 'TuGym'], '*Básico:* $12,99'],
    ['Precios y planes', 'es', ['Más programas', 'TuConsultorio'], 'Cada sede extra: $5'],
    ['Precios y planes', 'es', ['Más programas', 'TuCondominio'], 'Hasta 30: $15'],
    ['Precios y planes', 'es', ['Más programas', 'TuPass'], 'se cotiza según cada negocio'],
    ['Precios y planes', 'es', ['Más programas', 'ERP Productoras'], 'se cotiza según cada negocio'],
    ['Precios y planes', 'es', ['Más programas', 'TuRemolque'], 'se cotiza según cada negocio'],
    ['Precios y planes', 'es', ['Más programas', 'TuRenta'], 'se cotiza según cada negocio'],
    ['Precios y planes', 'es', ['5', '1', '3'], 'federaciones'],
    ['Precios y planes', 'en', ['More programs', 'TuGym'], 'Each extra location: $5'],
    ['Precios y planes', 'it', ['Altri programmi', 'TuCondominio'], 'Fino a 30: 15 $'],
    ['Soporte', 'es', ['3'], 'https://t.me/+dQfU0W9yvo85MzRh'],
    ['Precios y planes', 'es', ['Gráficos vMix'], 'USD 12 + IVA'],                       // (24 nov 2026)
    ['Precios y planes', 'en', ['vMix graphics'], 'https://tienda.tukansoftware.com'],
    ['Tienda gráficos vMix', 'es', ['1'], 'https://tienda.tukansoftware.com'],
    ['Tienda gráficos vMix', 'es', ['Qué trae y precio'], 'Cada *estilo* vale *USD 12 + IVA* y es para *un deporte*'],
    ['Tienda gráficos vMix', 'es', ['1'], 'Los 8 estilos de un deporte: pagas 7 ($84 + IVA)'],
    ['Tienda gráficos vMix', 'en', ['1'], 'All 8 styles for one sport: you pay 7 ($84 + VAT)'],
    ['Tienda gráficos vMix', 'es', ['3'], 'Crea tu cuenta'],
    ['Tienda gráficos vMix', 'es', ['5'], 'https://tienda.tukansoftware.com/instalar'],
    ['Tienda gráficos vMix', 'es', ['4', 'Pedido 12, no me baja el zip'], 'Ya lo pasamos al equipo'],
    ['Tienda gráficos vMix', 'es', ['6'], 'te atiende una persona'],
    // (15 dic 2026) OBS y cintillos
    ['Tienda gráficos vMix', 'es', ['2'], '*USD 10 + IVA* por estilo y deporte'],
    ['Tienda gráficos vMix', 'es', ['OBS y cintillos'], '*USD 6.50 + IVA* cada juego'],
    ['Tienda gráficos vMix', 'es', ['1'], 'Escribe *OBS*'],
    ['Tienda gráficos vMix', 'en', ['OBS and lower thirds'], '*USD 10 + VAT* per style and sport'],
    ['Tienda gráficos vMix', 'pt', ['OBS e tarjas'], 'US$ 6,50 + impostos'],
    ['Tienda gráficos vMix', 'fr', ['OBS et bandeaux'], '6,50 $ + TVA'],
    ['Tienda gráficos vMix', 'it', ['OBS e sottopancia'], 'Titoli QF per OBS'],
    ['Tienda gráficos vMix', 'en', ['How to buy'], 'Create your account'],
    ['Tienda gráficos vMix', 'pt', ['O que inclui e preço'], 'Os 8 estilos de um esporte: você paga 7 (US$ 84 + impostos)'],
    ['Tienda gráficos vMix', 'fr', ['Comment installer'], 'C:\\UTC QF'],
    ['Tienda gráficos vMix', 'it', ['Contenuto e prezzo'], '12 $ + IVA'],
    ['Soporte', 'en', ['Help group'], 'https://t.me/+dQfU0W9yvo85MzRh'],
    // (29 nov 2026) títulos a medida: tipo → datos → pasa a una persona con la cotización
    ['Títulos vMix a medida', 'es', ['1', 'Fútbol, Liga Barrial La Floresta, azul y blanco, tengo logo, para el 15 de diciembre'], 'cotiza de acuerdo a tu proyecto'],
    ['Títulos vMix a medida', 'es', ['Paquete deportivo', 'Ecuavóley, Copa Quito'], 'te manda la cotización'],
    ['Títulos vMix a medida', 'es', ['5', 'Un reloj para una boda'], 'cotiza de acuerdo a tu proyecto'],
    ['Títulos vMix a medida', 'en', ['Credits & lower thirds', 'Podcast, blue'], 'quoted according to your project'],
    ['Títulos vMix a medida', 'pt', ['Evento ou empresa', 'Congresso'], 'orçado de acordo com o seu projeto'],
    ['Títulos vMix a medida', 'fr', ['1', 'Basket'], 'chiffrée selon votre projet'],
    ['Títulos vMix a medida', 'it', ['Altro', 'Gara di nuoto'], 'preventivato in base al tuo progetto'],
];
foreach ($caminos as [$nombre, $idioma, $toques, $debe]) {
    $f = $flujos[$nombre];
    $pasos = Traducir::pasos($f, $idioma);
    $r = Flujos::avanzar((int) $f['id'], $pasos, null, 'x', '', null, 'Tukán Software', $idioma);
    foreach ($toques as $t) {
        $r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], $t, '', null, 'Tukán Software', $idioma);
    }
    $ultimo = (string) (end($r['salidas'])['texto'] ?? '');
    ok($r['fin'] && str_contains($ultimo, $debe), "$nombre ($idioma) " . implode(' > ', $toques) . " → «{$debe}»" . ($r['fin'] ? '' : ' (no terminó)'));
}

// (4 dic 2026) Cada mensaje (texto con saltos de línea; las listas de palabras clave no cuentan) entra entero en un paso (Flujos corta en 1000 letras): si se pasa, se pierde el final (el enlace de la tienda).
$largos = [];
$_def = ChatbotsTukan::definiciones();
array_walk_recursive($_def, function ($v) use (&$largos) { if (is_string($v) && str_contains($v, "\n") && mb_strlen($v) > 1000) $largos[] = mb_substr($v, 0, 40) . '… (' . mb_strlen($v) . ')'; });
ok(!$largos, 'ningún texto de los chatbots pasa de 1000 letras' . ($largos ? ': ' . implode(' | ', $largos) : ''));

echo "== Enlaces y QR por programa (30 nov 2026)\n";
// El mensaje que escribe cada enlace corto (whatsapp.tukanec.com/w.php?c=…) arranca su chatbot «Info <programa>», que manda
// directo la ficha de ese programa (la misma de «Precios y planes»), con su etiqueta y la etapa Cotizado.
$pp = [];
foreach (Flujos::pasos($flujos['Precios y planes']) as $p) {
    $pp[$p['id']] = $p;
}
ok(count(ChatbotsTukan::ENLACES) === 20 && count(array_unique(array_column(ChatbotsTukan::ENLACES, 1))) === 20, 'hay 20 enlaces, cada uno con su código');
foreach (ChatbotsTukan::ENLACES as $nombre => [$pid, $cod]) {
    ok(preg_match('/^[a-z2-9]{6}$/', $cod) === 1, "$nombre: código de enlace válido ($cod)");
    ok(cual($flujos, "Hola Tukán 👋 Quiero información de $nombre", 'es') === "Info $nombre", "$nombre: el mensaje del enlace arranca «Info $nombre»");
    ok(cual($flujos, 'hola quiero informacion de ' . mb_strtolower($nombre), 'es') === "Info $nombre", "$nombre: también escrito a mano, sin tildes");
    $f = $flujos["Info $nombre"] ?? null;
    if (!$f) {
        ok(false, "$nombre: existe el chatbot");
        continue;
    }
    $r = Flujos::avanzar((int) $f['id'], Traducir::pasos($f, 'es'), null, "Quiero información de $nombre", '', null, 'Tukán Software', 'es');
    $ficha = (string) ($pp[$pid]['archivo']['nombre'] ?? '');
    ok(count($r['salidas']) === 2 && $r['salidas'][0]['tipo'] === 'archivo' && $r['salidas'][0]['archivo']['nombre'] === $ficha && $ficha !== '',
       "$nombre: manda primero su ficha ($ficha)");
    ok(($r['salidas'][1]['texto'] ?? '') === $pp[$pid]['texto'], "$nombre: con el mismo texto de precios de «Precios y planes»");
    ok($r['esperando'] === null && $r['etapa'] === 'cotizado' && $r['etiquetas'] === [$pp[$pid]['etiqueta']], "$nombre: termina, etiqueta {$pp[$pid]['etiqueta']} y pasa a Cotizado");
    $en = Flujos::avanzar((int) $f['id'], Traducir::pasos($f, 'en'), null, "information about $nombre", '', null, 'Tukán Software', 'en');
    ok(($en['salidas'][1]['texto'] ?? '') !== '' && $en['salidas'][1]['texto'] !== $pp[$pid]['texto'], "$nombre: en inglés contesta en inglés");
    ok(cual($flujos, 'information about ' . $nombre, 'en') === "Info $nombre", "$nombre: lo detecta en inglés");
    // el QR y el enlace de la ficha llevan este mismo código (docs/publicidad/qr_en_fichas.py lo marca en el PDF)
    $pdf = (string) file_get_contents(ChatbotsTukan::carpetaPdf() . '/' . $ficha);
    ok(str_contains($pdf, "/TukanQR ($cod)"), "$nombre: la ficha $ficha tiene el QR y el enlace w.php?c=$cod");
}
foreach (ChatbotsTukan::COTIZAN as $nombre => [$pid, $archivo]) {   // se cotizan: su presentación y pasa a una persona
    ok(cual($flujos, "Hola Tukán 👋 Quiero información de $nombre", 'es') === "Info $nombre", "$nombre: el mensaje de su QR arranca «Info {$nombre}»");
    $f = $flujos["Info $nombre"] ?? null;
    $r = $f ? Flujos::avanzar((int) $f['id'], Traducir::pasos($f, 'es'), null, "Quiero información de $nombre", '', null, 'Tukán Software', 'es') : ['salidas' => [], 'persona' => false];
    ok(($r['salidas'][0]['archivo']['nombre'] ?? '') === "Ficha_$archivo.pdf" && $r['persona'], "$nombre: manda su presentación (Ficha_$archivo.pdf) y pasa a una persona");
}
ok(cual($flujos, 'precios de tuvocalia', 'es') === 'Precios y planes', 'el nombre solo (sin «información de») sigue con el menú de precios');
ok(cual($flujos, 'demo de tugym', 'es') === 'Pedir demo', '«demo de <programa>» sigue pidiendo demo');
ok(cual($flujos, 'quiero informacion de tuvocalia escuelas', 'es') === 'Info TuVocalía Escuelas' && cual($flujos, 'informacion de tuvocalia ligas', 'es') === 'Info TuVocalía Ligas',
   'TuVocalía: ligas y escuelas no se confunden');

echo "== El PDF de cada programa\n";
$usados = [];
foreach ($flujos as $nombre => $f) {
    foreach (Flujos::pasos($f) as $p) {
        if (!empty($p['archivo'])) {
            $a = $p['archivo'];
            $usados[$a['nombre']] = true;
            ok($a['tipo'] === 'documento' && $a['mime'] === 'application/pdf' && Archivos::ruta($a['ruta']) !== null && filesize(Archivos::ruta($a['ruta'])) === $a['bytes'],
               "{$nombre} {$p['id']}: el PDF {$a['nombre']} está guardado y completo");
            ok(str_starts_with($a['ruta'], $e . '/'), "{$nombre} {$p['id']}: el PDF queda en la carpeta de la cuenta");
        }
    }
}
$enCarpeta = array_map('basename', glob(ChatbotsTukan::carpetaPdf() . '/*.pdf') ?: []);
sort($enCarpeta);
$u = array_keys($usados);
sort($u);
ok(count($enCarpeta) === 35 && $u === $enCarpeta, 'los 35 PDF de la carpeta (11 de planes de las demos, 20 fichas de venta y 4 presentaciones de los que se cotizan) se usan en los chatbots (' . count($u) . ')');
foreach (glob(ChatbotsTukan::carpetaPdf() . '/Ficha_*.pdf') ?: [] as $fp) {   // (30 nov 2026) un solo PDF por programa, con su QR
    ok(preg_match('#/TukanQR \\(([a-z2-9]{6}|wa\\\\056me)\\)#', (string) file_get_contents($fp)) === 1, basename($fp) . ': lleva el QR y el enlace de su programa');
}
ok(!array_filter($enCarpeta, fn ($x) => stripos($x, 'factura') !== false), 'no hay PDF de TuFactura (todavía no se vende)');
foreach ([['es', ['1', '1'], 'Ficha_TuSalon.pdf'], ['en', ['Pets', 'TuGroomer'], 'Ficha_TuGroomer.pdf'],
          ['es', ['WhatsApp Tukán'], 'Ficha_WhatsApp_Tukan.pdf'], ['it', ['Auto e flotte', 'Flota Tukán'], 'Ficha_Flota_Tukan.pdf'],
          ['es', ['Más programas', 'TuGym'], 'Ficha_TuGym.pdf'], ['es', ['Más programas', 'TuConsultorio'], 'Ficha_TuConsultorio.pdf'], ['es', ['Más programas', 'TuCondominio'], 'Ficha_TuCondominio.pdf'],
          ['es', ['5', '1', '2'], 'Ficha_TuVocalia_Escuelas.pdf'], ['es', ['5', '1', '3'], 'Ficha_TuVocalia_Federaciones.pdf']] as [$i, $toques, $pdf]) {
    $f = $flujos['Precios y planes'];
    $pasos = Traducir::pasos($f, $i);
    $r = Flujos::avanzar((int) $f['id'], $pasos, null, 'x', '', null, 'Tukán Software', $i);
    foreach ($toques as $t) {
        $r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], $t, '', null, 'Tukán Software', $i);
    }
    ok(count($r['salidas']) === 2 && $r['salidas'][0]['tipo'] === 'archivo' && $r['salidas'][0]['archivo']['nombre'] === $pdf && $r['salidas'][1]['tipo'] === 'texto',
       "precios ($i) " . implode(' > ', $toques) . ": primero el PDF $pdf y después el texto");
}
$f = $flujos['Pedir demo'];
$r = Flujos::avanzar((int) $f['id'], Traducir::pasos($f, 'es'), 'p2', '1', '', null, 'Tukán Software', 'es');
ok(($r['salidas'][0]['archivo']['nombre'] ?? '') === 'Tukan_TuSalon_Planes_y_Precios.pdf' && str_contains($r['salidas'][1]['texto'], 'tusalon.tukanec.com'), 'la demo de TuSalón manda su PDF y el enlace');
$sim = Flujos::simular($flujos['Precios y planes'], ['precios', '1', '1'], 'Tukán Software');
ok((bool) array_filter($sim, fn ($x) => str_contains($x['texto'], '📎 Ficha_TuSalon.pdf')), 'el probador muestra el PDF que se mandaría');

echo "== Archivos en los pasos (editor)\n";
$fid = (int) $db->query("INSERT INTO flujos (linea_id, nombre, activo, palabras, pasos) VALUES ($l, 'Con archivo', false, 'catalogo', '[]') RETURNING id")->fetchColumn();
$doc = ['tipo' => 'documento', 'mime' => 'application/pdf', 'nombre' => 'catalogo.pdf', 'bytes' => 9, 'ruta' => Archivos::guardarBytes('%PDF-1.4 ', 'application/pdf', $e)];
$form = ['nombre' => 'Con archivo', 'disparador' => 'palabras', 'palabras' => 'catalogo', 'activo' => '1',
         'paso' => [['id' => 'p1', 'tipo' => 'fin', 'texto' => '', 'archivo' => ['tipo' => 'documento', 'mime' => 'application/pdf', 'nombre' => 'x.pdf', 'bytes' => 1, 'ruta' => '999/2026-11/robado.pdf']]]];
try {
    Flujos::guardar($db, $l, $fid, $form);
    ok(false, 'un paso "terminar" vacío y sin archivo no se puede guardar encendido');
} catch (RuntimeException) {
    ok(true, '');
}
$p = Flujos::pasos(Flujos::buscar($db, $l, $fid));
ok(!isset($p[0]['archivo']), 'el archivo escrito en el formulario se ignora (nadie apunta a archivos de otra cuenta)');
Flujos::guardar($db, $l, $fid, $form, [], ['p1' => $doc]);
$p = Flujos::pasos(Flujos::buscar($db, $l, $fid));
ok(($p[0]['archivo']['ruta'] ?? '') === $doc['ruta'], 'el archivo subido queda en el paso (un "terminar" solo con archivo vale)');
Flujos::guardar($db, $l, $fid, ['paso' => [['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'Mira nuestro catálogo']]] + $form);
$p = Flujos::pasos(Flujos::buscar($db, $l, $fid));
ok(($p[0]['archivo']['ruta'] ?? '') === $doc['ruta'] && $p[0]['texto'] === 'Mira nuestro catálogo', 'al guardar otra vez se mantiene el archivo');
$r = Flujos::avanzar($fid, $p, null, 'catalogo', '', null, 'Tienda', 'es');
ok(array_column($r['salidas'], 'tipo') === ['archivo', 'texto'], 'manda el archivo y después el texto');
Flujos::guardar($db, $l, $fid, ['paso' => [['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'Sin archivo', 'quitar_archivo' => '1']]] + $form);
ok(!isset(Flujos::pasos(Flujos::buscar($db, $l, $fid))[0]['archivo']), '"Quitar el adjunto" lo quita');
// "+ Agregar paso" (revisión): el paso nuevo no hereda el adjunto de uno borrado, y "Quitar el adjunto" se respeta
Flujos::guardar($db, $l, $fid, ['paso' => [['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'Uno'], ['id' => 'p2', 'tipo' => 'fin', 'texto' => 'Dos']]] + $form, [], ['p2' => $doc]);
$fx = Flujos::buscar($db, $l, $fid);
$dx = Flujos::conPasoNuevo($fx, ['paso' => [['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'Uno'], ['id' => 'p2', 'tipo' => 'fin', 'texto' => 'Dos', 'borrar' => '1']]] + $form);
Flujos::guardar($db, $l, $fid, $dx);
$px = Flujos::pasos(Flujos::buscar($db, $l, $fid));
ok(count($px) === 2 && $px[1]['id'] === 'p3' && !isset($px[1]['archivo']) && !isset($px[0]['archivo']), 'agregar paso tras borrar uno con adjunto: el nuevo sale vacío (p3, sin adjunto)');
Flujos::guardar($db, $l, $fid, ['paso' => [['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'Uno'], ['id' => 'p3', 'tipo' => 'fin', 'texto' => 'Tres']]] + $form, [], ['p1' => $doc]);
$dx = Flujos::conPasoNuevo(Flujos::buscar($db, $l, $fid), ['paso' => [['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'Uno', 'quitar_archivo' => '1'], ['id' => 'p3', 'tipo' => 'fin', 'texto' => 'Tres']]] + $form);
Flujos::guardar($db, $l, $fid, $dx);
$px = Flujos::pasos($fy = Flujos::buscar($db, $l, $fid));
ok(count($px) === 3 && !isset($px[0]['archivo']) && $px[2]['id'] === 'p4' && !$fy['activo'], 'agregar paso con "Quitar el adjunto" marcado: lo quita; el chatbot queda apagado');
ok(Flujos::archivoValido(['tipo' => 'audio', 'mime' => 'audio/ogg', 'ruta' => '1/a.ogg']) === null && Flujos::archivoValido(['tipo' => 'documento', 'mime' => 'application/pdf', 'ruta' => '../x.pdf']) === null
   && Flujos::archivoValido(['tipo' => 'imagen', 'mime' => 'image/png', 'nombre' => 'f.png', 'bytes' => 3, 'ruta' => '1/2026-11/a.png']) !== null, 'solo PDF/documentos, fotos y videos, y nunca rutas con ".."');

echo "== Pasa a una persona y guarda lo que escribe\n";
$f = $flujos['Pedir demo'];
$pasos = Traducir::pasos($f, 'es');
$r = Flujos::avanzar((int) $f['id'], $pasos, null, 'demo', '', null, 'Tukán Software', 'es');
$r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], '5', '', null, 'Tukán Software', 'es');
ok(str_contains($r['salidas'][0]['texto'], 'TuVocalía') && $r['esperando'] === 'p6', 'deportes: pregunta los datos de la liga o academia');
$r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], 'Liga Barrial La Floresta, Quito, fútbol', '', null, 'Tukán Software', 'es');
ok($r['persona'] && $r['guardar'] === [['notas', 'Liga Barrial La Floresta, Quito, fútbol']], 'guarda la nota y pasa a una persona');
$r = Flujos::avanzar((int) $f['id'], $pasos, null, 'demo', '', null, 'Tukán Software', 'es');
$r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], 'WhatsApp de mi negocio', '', null, 'Tukán Software', 'es');
ok($r['persona'] && $r['salidas'][0]['tipo'] === 'archivo' && str_contains($r['salidas'][1]['texto'], 'no tiene demo'), 'WhatsApp Tukán: manda su PDF, dice que no tiene demo y pasa a una persona');
$r = Flujos::avanzar((int) $flujos['Hablar con un asesor']['id'], Traducir::pasos($flujos['Hablar con un asesor'], 'en'), null, 'agent', '', null, 'Tukán Software', 'en');
ok($r['persona'] && str_contains($r['salidas'][0]['texto'], 'Someone from our team'), 'asesor en inglés: contesta en inglés y pasa a una persona');
$r = Flujos::avanzar((int) $flujos['Pedir demo']['id'], Traducir::pasos($flujos['Pedir demo'], 'es'), null, 'demo', '', null, 'Tukán Software', 'es');
ok($r['etiquetas'] === [] && count($r['salidas'][0]['opciones']) === 8, 'el primer paso muestra los 8 tipos de negocio en una lista');

// (15 dic 2026) «quiero títulos para OBS» o «cintillos» van directo a OBS y cintillos, sin el menú de la tienda
$ft = $flujos['Tienda gráficos vMix'];
foreach ([['¿Tienen títulos para OBS?', 'es', 'USD 10 + IVA'], ['Quiero cintillos de Navidad para vMix', 'es', 'USD 6.50 + IVA'], ['OBS', 'es', 'Títulos QF para OBS'],
          ['Do you have an OBS scoreboard?', 'en', 'QF titles for OBS']] as [$msg, $l, $debe]) {
    $r = Flujos::avanzar((int) $ft['id'], Traducir::pasos($ft, $l), null, $msg, '', null, 'Tukán Software', $l);
    ok($r['fin'] && str_contains((string) ($r['salidas'][0]['texto'] ?? ''), $debe) && in_array('tienda obs', $r['etiquetas'], true), "«{$msg}» va directo a OBS y cintillos ({$l}) con la etiqueta «tienda obs»");
}
$r = Flujos::avanzar((int) $ft['id'], Traducir::pasos($ft, 'es'), null, 'Hola, tengo una duda sobre los gráficos para vMix de la Tienda Tukán: ', '', null, 'Tukán Software', 'es');
ok(!$r['fin'] && count($r['salidas'][0]['opciones'] ?? []) === 6, 'el botón de la tienda sigue mostrando el menú (6 opciones)');

echo "== Embudo y etiqueta por programa (30 nov 2026)\n";
$f = $flujos['Precios y planes'];
$pasos = Traducir::pasos($f, 'es');
foreach ([[['1', '1'], 'precios tusalon'], [['Mascotas', 'TuGroomer'], 'precios tugroomer'], [['3', '3'], 'precios flota tukan'], [['Deportes y academias', 'TuVocalía', 'Ligas'], 'precios tuvocalia ligas'],
          [['Más programas', 'TuGym'], 'precios tugym'], [['Más programas', 'TuCondominio'], 'precios tucondominio'], [['Más programas', 'TuPass'], 'precios tupass']] as [$camino, $etq]) {
    $r = Flujos::avanzar((int) $f['id'], $pasos, null, 'precios', '', null, 'Tukán Software', 'es');
    foreach ($camino as $op) {
        $r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], $op, '', null, 'Tukán Software', 'es');
    }
    ok(in_array($etq, $r['etiquetas'], true), "precios: la etiqueta «{$etq}» queda puesta");
    ok($r['etapa'] === ($etq === 'precios tupass' ? 'interesado' : 'cotizado'), "precios $etq: etapa " . ($etq === 'precios tupass' ? 'Interesado (se cotiza con una persona)' : 'Cotizado (recibió la ficha)'));
}
echo "== Títulos vMix a medida (29 nov 2026)\n";
$f = $flujos['Títulos vMix a medida'];
$pasos = Traducir::pasos($f, 'es');
$r = Flujos::avanzar((int) $f['id'], $pasos, null, 'Hola Tukán 👋 Quiero *títulos vMix a medida* (solicitud N° 12 de la Tienda Tukán).', '', null, 'Tukán Software', 'es');
ok($r['esperando'] === 'p1' && count($r['salidas'][0]['opciones']) === 5 && str_contains($r['salidas'][0]['texto'], '¿Qué tipo de título necesitas?') && in_array('titulos a medida', $r['etiquetas'], true),
   'el mensaje de la tienda pregunta qué tipo de título necesita (5 opciones) y etiqueta «titulos a medida»');
$r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], 'Marcador deportivo', '', null, 'Tukán Software', 'es');
ok($r['esperando'] === 'p3' && str_contains($r['salidas'][0]['texto'], 'Marcador deportivo') && str_contains($r['salidas'][1]['texto'], 'para qué fecha') && in_array('a medida marcador', $r['etiquetas'], true) && $r['etapa'] === 'interesado',
   'elige marcador: explica qué incluye, etiqueta «a medida marcador» y pide los datos');
$r = Flujos::avanzar((int) $f['id'], $pasos, $r['esperando'], 'Fútbol, Liga La Floresta, azul y blanco, 15 de diciembre', '', null, 'Tukán Software', 'es');
ok($r['persona'] && $r['fin'] && $r['guardar'] === [['notas', 'Fútbol, Liga La Floresta, azul y blanco, 15 de diciembre']], 'guarda los datos en las notas y pasa a una persona');
$sinV = $flujos;
unset($sinV['Títulos vMix a medida']);
ok(cual($sinV, 'Hola Tukán 👋 Quiero *títulos vMix a medida* (solicitud N° 12 de la Tienda Tukán).', 'es') === 'Tienda gráficos vMix', 'sin el chatbot nuevo, ese mensaje iría al de la tienda (por eso gana el más específico)');
$nuevo = ['id' => 1, 'nombre' => 'Bienvenida', 'activo' => true, 'disparador' => 'nuevo', 'palabras' => '', 'traducciones' => null];
ok((Flujos::elegir(array_merge([$nuevo], array_values($flujos)), 'precios', 'es', true)['nombre'] ?? '') === 'Bienvenida', 'el chatbot de primer mensaje sigue ganando si está primero');
ok((Flujos::elegir(array_merge(array_values($flujos), [$nuevo]), 'precios', 'es', true)['nombre'] ?? '') === 'Precios y planes', 'y si está después de uno de palabras que coincide, gana el de palabras (como antes)');
ok((Flujos::elegir(array_merge(array_values($flujos), [$nuevo]), 'hola', 'es', true)['nombre'] ?? '') === 'Bienvenida', 'si ningún chatbot de palabras coincide, el de primer mensaje arranca');
ok(Reglas::palabraMasLarga('Quiero títulos vMix a medida', ['vmix', 'titulos vmix', 'titulos vmix a medida']) === strlen('titulos vmix a medida') && Reglas::palabraMasLarga('hola', ['vmix']) === 0, 'palabraMasLarga: la más larga que aparece completa; 0 si ninguna');

echo "== Ir directo al programa (9 dic 2026): si el mensaje ya dice el programa o el negocio, no pregunta «¿Qué tipo de negocio tienes?»\n";
/** El chatbot que arranca y la etiqueta del paso al que llega (o «espera pX» si hace una pregunta). */
function directo(array $flujos, string $texto, string $idioma): string
{
    $f = Flujos::elegir(array_values($flujos), $texto, $idioma, false);
    if ($f === null) {
        return '';
    }
    $r = Flujos::avanzar((int) $f['id'], Traducir::pasos($f, $idioma), null, $texto, '', null, 'Tukán Software', $idioma);
    return $f['nombre'] . ' → ' . (implode(',', $r['etiquetas']) ?: 'espera ' . $r['esperando']);
}
foreach ([
    // los botones «Pedir demo» de tukansoftware.com (mismos textos que la web, en español e inglés)
    ['Hola Tukán, quiero una demo de TuSalón para mi peluquería.', 'es', 'Pedir demo → demo tusalon'],   // el caso de la captura de dimi
    ['Hola Tukán, quiero una demo de TuSpa para mi spa.', 'es', 'Pedir demo → demo tuspa'],
    ['Hola Tukán, quiero una demo de TuGroomer para mi peluquería de mascotas.', 'es', 'Pedir demo → demo tugroomer'],
    ['Hola Tukán, quiero una demo de TuGuardería Canina para mi guardería de perros.', 'es', 'Pedir demo → demo tuguarderia'],
    ['Hola Tukán, quiero una demo de TuGuardería Infantil para mi guardería infantil.', 'es', 'Pedir demo → demo tuguarderia infantil'],
    ['Hola Tukán, quiero una demo de TuVeterinaria para mi veterinaria.', 'es', 'Pedir demo → demo tuveterinaria'],
    ['Hola Tukán, quiero una demo de TuConsultorio Dental para mi consultorio dental.', 'es', 'Pedir demo → demo tuconsultorio dental'],
    ['Hola Tukán, quiero una demo de TuConsultorio para mi consultorio.', 'es', 'Pedir demo → demo tuconsultorio'],
    ['Hola Tukán, quiero una demo de TuÓptica para mi óptica.', 'es', 'Pedir demo → demo tuoptica'],
    ['Hola Tukán, quiero una demo de TuAbogado para mi estudio jurídico.', 'es', 'Pedir demo → demo tuabogado'],
    ['Hola Tukán, quiero una demo de TuTour para mi agencia de viajes.', 'es', 'Pedir demo → demo tutour'],
    ['Hola Tukán, quiero una demo de TuInmobiliaria para mi inmobiliaria.', 'es', 'Pedir demo → demo tuinmobiliaria'],
    ['Hola Tukán, quiero una demo de TuGym para mi gimnasio.', 'es', 'Pedir demo → demo tugym'],
    ['Hola Tukán, quiero una demo de TuCondominio para mi conjunto residencial.', 'es', 'Pedir demo → demo tucondominio'],
    ['Hola Tukán, quiero una demo de TuEvento para mi salón de eventos.', 'es', 'Pedir demo → demo tuevento'],
    ['Hola Tukán, quiero una demo de TuPlanner para organizar eventos.', 'es', 'Pedir demo → demo tuplanner'],
    ['Hola Tukán, quiero una demo de TuHospedaje para mi hotel.', 'es', 'Pedir demo → demo tuhospedaje'],
    ['Hola Tukán, quiero una demo de TuLavadora para mi lavadora de autos.', 'es', 'Pedir demo → demo tulavadora'],
    ['Hola Tukán, quiero una demo de TuMecánica para mi taller.', 'es', 'Pedir demo → demo tumecanica'],
    ['Hola Tukán, quiero una demo de TuVocalía para mi liga.', 'es', 'Pedir demo → demo deportes'],
    ['Hola Tukán, quiero una demo de TuAcademia para mi academia.', 'es', 'Pedir demo → demo deportes'],
    ['Hola Tukán, quiero una demo para mi negocio.', 'es', 'Pedir demo → espera p1'],   // no dice cuál: menú
    ['Hello Tukán, I would like a TuSalón demo for my hair salon.', 'en', 'Pedir demo → demo tusalon'],
    ['Hello Tukán, I would like a TuGuardería Canina demo for my dog daycare.', 'en', 'Pedir demo → demo tuguarderia'],
    ['Hello Tukán, I would like a TuVeterinaria demo for my veterinary clinic.', 'en', 'Pedir demo → demo tuveterinaria'],
    ["Hi Tukán, I'd like a demo of TuConsultorio Dental for my dental practice.", 'en', 'Pedir demo → demo tuconsultorio dental'],
    ['Hello Tukán, I would like a TuMecánica demo for my workshop.', 'en', 'Pedir demo → demo tumecanica'],
    // escritos a mano: solo el tipo de negocio
    ['Buenas, quiero una demo para mi barbería', 'es', 'Pedir demo → demo tusalon'],
    ['Demo para peluquería canina por favor', 'es', 'Pedir demo → demo tugroomer'],   // «peluquería canina» le gana a «peluquería»
    ['quiero una demo, tengo un hotel para perros', 'es', 'Pedir demo → demo tuguarderia'],   // y «hotel para perros» a «hotel»
    ['una demo para mi consultorio odontológico', 'es', 'Pedir demo → demo tuconsultorio dental'],
    ['quiero probar el sistema para mi veterinaria', 'es', 'Pedir demo → demo tuveterinaria'],
    ['quiero una demo para controlar mi flota de camiones', 'es', 'Pedir demo → demo flota tukan'],
    ['quiero una demo de TuBroadcast', 'es', 'Pedir demo → interesado tubroadcast'],
    ['quiero una demo', 'es', 'Pedir demo → espera p1'],
    ['Quero uma demonstração para minha barbearia', 'pt', 'Pedir demo → demo tusalon'],
    // precios: también directo
    ['¿Cuánto cuesta TuSalón?', 'es', 'Precios y planes → precios tusalon'],
    ['precio para mi peluquería', 'es', 'Precios y planes → precios tusalon'],
    ['cuanto cuesta para mi liga', 'es', 'Precios y planes → precios tuvocalia ligas'],
    ['¿Cuánto cuesta?', 'es', 'Precios y planes → espera p1'],
    ['Hola Tukán, quiero saber más de WhatsApp Tukán.', 'es', 'Info WhatsApp Tukán → precios whatsapp tukan'],
] as [$texto, $idioma, $espera]) {
    $x = directo($flujos, $texto, $idioma);
    ok($x === $espera, "«{$texto}» ($idioma) → «{$espera}» (salió «{$x}»)");
}
$f = $flujos['Pedir demo'];
$pasos = Traducir::pasos($f, 'es');
$r = Flujos::avanzar((int) $f['id'], $pasos, null, 'Hola Tukán, quiero una demo de TuSalón para mi peluquería.', '', null, 'Tukán Software', 'es');
ok($r['fin'] && $r['salidas'][0]['tipo'] === 'archivo' && str_contains($r['salidas'][0]['texto'], 'TuSalon') && str_contains($r['salidas'][1]['texto'], 'tusalon.tukanec.com/?r=registro'),
   'el mensaje de la captura recibe el PDF de TuSalón y el enlace de su demo (sin el menú)');
$r = Flujos::avanzar((int) $f['id'], $pasos, 'p1', 'tengo una peluquería', '', null, 'Tukán Software', 'es');
ok(in_array('demo tusalon', $r['etiquetas'], true), 'en el menú, escribir «tengo una peluquería» en vez de tocar un botón también va directo');
$r = Flujos::avanzar((int) $f['id'], $pasos, 'p1', 'xyz', '', null, 'Tukán Software', 'es');
ok($r['esperando'] === 'p1' && !$r['etiquetas'], 'si no se entiende, vuelve a mostrar el menú');
$r = Flujos::avanzar((int) $f['id'], $pasos, 'p1', 'Belleza y spa', '', null, 'Tukán Software', 'es');
ok($r['esperando'] === 'p2', 'tocar un botón sigue igual');
$r = Flujos::avanzar((int) $f['id'], $pasos, null, 'quiero una demo para mi veterinaria', '', null, 'Tukán Software', 'es');
ok($r['esperando'] === 'p21' && str_contains($r['salidas'][0]['texto'], 'TuVeterinaria') && str_contains($r['salidas'][1]['texto'], 'ciudad'), 'TuVeterinaria: dice qué es y pide nombre del negocio y ciudad');
$r = Flujos::avanzar((int) $f['id'], $pasos, 'p21', 'Peluquería Bella, Quito', '', null, 'Tukán Software', 'es');
ok($r['persona'] && $r['guardar'] === [['notas', 'Peluquería Bella, Quito']], 'la respuesta abierta se guarda tal cual (no salta aunque diga «peluquería») y pasa a una persona');
foreach (['Pedir demo' => ChatbotsTukan::DEMO_DIRECTO, 'Precios y planes' => ChatbotsTukan::PRECIOS_DIRECTO] as $n => $mapa) {
    $ids = array_column(Flujos::pasos($flujos[$n]), 'directo', 'id');
    foreach (array_unique($mapa) as $pid) {
        ok(!empty($ids[$pid]), "$n $pid: guardado con sus palabras para ir directo");
    }
}
ok(count(Flujos::pasos($flujos['Pedir demo'])) <= Flujos::MAX_PASOS, 'Pedir demo cabe en el máximo de pasos');
ok(Flujos::pasoDirecto([['id' => 'p2', 'directo' => 'peluqueria'], ['id' => 'p3', 'directo' => 'peluqueria de mascotas']], 'tengo una Peluquería de mascotas') === 'p3'
   && Flujos::pasoDirecto([['id' => 'p2', 'directo' => 'spa']], 'espalda') === null, 'pasoDirecto: gana la más larga; solo palabras completas');
$pp = Flujos::limpiarPasos([['id' => 'p1', 'tipo' => 'mensaje', 'texto' => 'hola', 'directo' => " Peluquería ,barbería,, peluquería"]]);
ok(($pp[0]['directo'] ?? '') === 'peluquería, barbería', 'el editor guarda las palabras para ir directo limpias y sin repetir');

$db->exec("DELETE FROM empresas WHERE id = $e");
echo $mal === 0 ? "CHATBOTS TUKAN: TODO BIEN ($bien pruebas)\n" : "CHATBOTS TUKAN: $mal FALLAS de " . ($bien + $mal) . "\n";
exit($mal === 0 ? 0 : 1);
