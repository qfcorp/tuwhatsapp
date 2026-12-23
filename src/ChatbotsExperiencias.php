<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;
use RuntimeException;

/**
 * (23 dic 2026, pedido de Dimitry) El bot de los negocios nuevos en el mismo WhatsApp de Tukán (+593 98 366 2181):
 * la marca en el celular de los invitados (agencias BTL, bodas, congresos) y ver en 3D (inflables, contenedores, lotizaciones,
 * domos, juegos infantiles, carros, departamentos, viajes) y el álbum digital de colegios.
 *
 * Es UN chatbot aparte: arranca solo con sus propias frases y no toca los de los programas (src/ChatbotsTukan.php).
 *   - Cada presentación lleva un enlace corto (ENLACES) que abre el chat con la frase de su tema: cae directo en ese paso.
 *   - La Vitrina 3D escribe «vengo de la Vitrina 3D (tema)».
 *   - Cada tema: qué es, la demostración para abrir en el celular y una pregunta; con la respuesta pasa a una persona.
 * NUNCA da precios (Dimitry): si preguntan, dice que se cotiza según el proyecto y toma los datos.
 * Español e inglés (los inflables y los contenedores se ofrecen en Estados Unidos).
 *
 * Ojo al agregar palabras: ninguna puede ser de las de ChatbotsTukan::DIRECTO (por ejemplo «wedding planner» o «inmobiliaria»):
 * gana la más larga y se robaría a quien pide una demo o el precio de un programa. tests/prueba_chatbots_experiencias.php lo revisa.
 * Instalar o volver a poner los textos de fábrica: php deploy/chatbots_experiencias.php
 */
final class ChatbotsExperiencias
{
    public const NOMBRE = 'Experiencias y 3D';
    private const VITRINA = 'https://vitrina.tukanec.com/';

    /** Código del enlace corto (w.php?c=…) → [nombre, texto con el que se abre el chat, paso]. Van impresos en QR: no cambiar los códigos. */
    public const ENLACES = [
        'marcas' => ['Agencias y marcas', 'Hola Tukán 👋 Quiero información para agencias y marcas', 'p2'],
        'novios' => ['Bodas', 'Hola Tukán 👋 Quiero información para bodas en el celular de los invitados', 'p3'],
        'evento' => ['Congresos y empresas', 'Hola Tukán 👋 Quiero información para congresos y empresas', 'p4'],
        'bounce' => ['Inflables (inglés)', 'Hi Tukán 👋 I want to know more about bounce houses in 3D', 'p5'],
        'fiesta' => ['Inflables y equipos de fiesta', 'Hola Tukán 👋 Quiero información para ver equipos para fiestas en 3D', 'p5'],
        'autos2' => ['Autos en 3D', 'Hola Tukán 👋 Quiero información para mostrar autos en 3D', 'p11'],
        'dumpst' => ['Contenedores (inglés)', 'Hi Tukán 👋 I want to know more about dumpsters in 3D', 'p6'],
        'lotes2' => ['Lotizaciones', 'Hola Tukán 👋 Quiero información del mapa de lotes para mi lotización', 'p7'],
        'domos2' => ['Domos y cabañas', 'Hola Tukán 👋 Quiero información para ver domos y cabañas en 3D', 'p8'],
        'juegos' => ['Juegos infantiles', 'Hola Tukán 👋 Quiero información para ver juegos infantiles en 3D', 'p9'],
        'cromos' => ['Álbum de colegios', 'Hola Tukán 👋 Quiero información del álbum digital para colegios', 'p10'],
        'vitri3' => ['Presentación general', 'Hola Tukán, vengo de la Vitrina 3D.', 'p1'],
    ];

    /** Frases de cada tema (español e inglés): arrancan el chatbot y llevan directo a su paso. */
    private const TEMAS = [
        'p2' => 'agencias y marcas, agencia btl, agencias btl, btl, activacion de marca, activaciones de marca, lanzamiento de producto, lanzamiento de marca, lanzamiento de un producto, brand activation, brand activations, product launch',
        'p3' => 'celular de los invitados, bodas en el celular, fotos de los invitados, juegos para la boda, juegos para bodas, experiencia para bodas, experiencias para bodas, wedding guests',
        'p4' => 'congresos y empresas, congreso, congresos, convencion de empresa, evento corporativo, eventos corporativos, evento de empresa, corporate event, corporate events',
        'p5' => 'inflable, inflables, inflatable, inflatables, bounce house, bounce houses, bounce house in 3d, bounce houses in 3d, party rental, party rentals, alquiler de inflables, renta de inflables, carrito de comida, carritos de comida, food cart, food carts, equipos para fiestas, equipos para fiestas en 3d, alquiler para fiestas, vitrina 3d carritos de comida, vitrina 3d inflables, 3d showroom inflatables',
        'p6' => 'dumpster, dumpsters, dumpsters in 3d, dumpster rental, contenedor de escombros, contenedores de escombros, contenedores en 3d, vitrina 3d contenedores, 3d showroom dumpsters',
        'p7' => 'mapa de lotes, el mapa de lotes, del mapa de lotes, mapa de lotes para mi lotizacion, lotizacion, lotizaciones, lotizadora, venta de lotes, vitrina 3d lotes, 3d showroom lots',
        'p8' => 'domos y cabanas, domos en 3d, domos y cabanas en 3d, domo geodesico, domos geodesicos, casa contenedor, casas contenedor, cabanas en 3d, vitrina 3d domos, 3d showroom domes',
        'p9' => 'juegos infantiles, juegos infantiles en 3d, juego infantil, parque infantil, parques infantiles, playground, playgrounds, vitrina 3d juegos infantiles, 3d showroom playgrounds',
        'p10' => 'album digital, el album digital, del album digital, album digital para colegios, album de cromos, album de cromos digital, digital sticker album, sticker album',
        'p11' => 'carros en 3d, autos en 3d, mostrar autos en 3d, auto en 3d, carro en 3d, cars in 3d, concesionario, concesionarios, concesionaria, car dealership, vitrina 3d autos, vitrina 3d carros, 3d showroom cars',
        'p12' => 'departamentos en 3d, departamento en 3d, casas en 3d, vitrina 3d departamentos, 3d showroom apartments',
        'p13' => 'selfi html, viajes en 3d, vitrina 3d viajes, 3d showroom travel',
    ];
    /**
     * (23 dic 2026) Lo que queda del enlace de cada demostración, sin signos: el botón «Me interesa» de la Vitrina manda lo escogido
     * y ese enlace («…/espacio.html?c=fiesta» = «espacio html c fiesta»). Es más largo que el nombre de un producto, así que manda.
     */
    private const PAGINAS = [
        'p5' => ['espacio c' => 'fiesta fiestas inflables fiesta-en party inflatables'],
        'p6' => ['espacio c' => 'contenedor contenedores escombros dumpster dumpsters', '' => 'contenedor contenedores dumpsters'],
        'p7' => ['espacio c' => 'lote lotes', '' => 'lote lotes lotizacion mapa'],
        'p8' => ['espacio c' => 'domo domos cabana cabanas', '' => 'domos cabanas'],
        'p9' => ['espacio c' => 'juego juegos infantil infantiles juegos-infantiles playground', '' => 'juegos'],
        'p11' => ['espacio c' => 'carro', 'selfi c' => 'carro', '' => 'carro'],
        'p12' => ['selfi c' => 'depa', '' => 'depa'],
        'p13' => ['selfi c' => 'viaje'],
    ];
    private const GENERAL = 'vitrina tukanec com, hincha tukanec com vitrina, vitrina 3d, la vitrina 3d, de la vitrina 3d, 3d showroom, the 3d showroom, experiencias en el celular, realidad aumentada, augmented reality';
    private const PRECIO = 'precio, precios, costo, costos, cuanto cuesta, cuanto vale, cuanto sale, cuanto cobran, tarifa, tarifas, price, prices, pricing, cost, how much';

    public static function palabras(): string
    {
        return self::GENERAL . ', ' . implode(', ', array_map(self::tema(...), array_keys(self::TEMAS)));
    }

    /** Las frases de un tema y las páginas de la Vitrina que son de ese tema. */
    private static function tema(string $paso): string
    {
        $r = [];
        foreach (self::PAGINAS[$paso] ?? [] as $donde => $nombres) {
            foreach (explode(' ', $nombres) as $n) {
                $n = str_replace('-', ' ', $n);
                $r[] = $donde === '' ? "tukanec com $n html" : str_replace(' c', ' html c', $donde) . " $n";
                if ($donde === '') {
                    $r[] = "tukanec com vitrina $n html";
                }
            }
        }
        return implode(', ', [self::TEMAS[$paso], ...$r]);
    }

    /** @return array{nombre:string, palabras:string, pasos:list<array>, tr:array} con la misma forma que ChatbotsTukan::definiciones() */
    public static function definicion(): array
    {
        $v = self::VITRINA;
        // Las medidas son aproximadas (Dimitry, 23 dic 2026): cerca del 90 % y por qué pueden variar
        $medidaEs = '📏 Las medidas se acercan en un 90 %: pueden variar por la cámara del celular, la luz, el piso y el ángulo de la foto. Antes de reservar, confirma con cinta métrica.';
        $medidaEn = '📏 Measurements are about 90% accurate: they can vary with the phone camera, the light, the ground and the angle of the photo. Confirm with a tape measure before booking.';
        // paso => [etiqueta, español, inglés]
        $t = [
            'p2' => ['agencias y marcas',
                "🎯 *Tu marca en el celular de cada invitado*, para lanzamientos y activaciones.\n\nSe abre con un QR, sin instalar nada: foto con el marco de la marca, trivia, votación y cupones de un solo uso. Al final recibes un informe con las cifras.\n\n📱 Pruébalo (la marca es inventada): https://vitrina.tukanec.com/demo-marca\n\nCuéntanos en un solo mensaje: *tu agencia o marca, qué evento es, ciudad, fecha y cuántas personas esperas*.",
                "🎯 *Your brand on every guest's phone*, for launches and brand activations.\n\nIt opens with a QR code, nothing to install: branded photo frame, trivia, voting and single-use coupons. You get a report with the numbers at the end.\n\n📱 Try it (made-up brand, in Spanish): https://vitrina.tukanec.com/demo-marca\n\nTell us in one message: *your agency or brand, the event, city, date and how many people you expect*."],
            'p3' => ['bodas',
                "💍 *La boda en el celular de los invitados*. Se abre con un QR, sin instalar nada: foto con el marco de los novios, el juego «¿Cuánto los conoces?» y votación del ritmo del baile.\n\n📱 Pruébalo (los novios son inventados): https://vitrina.tukanec.com/demo-boda\n\nCuéntanos en un solo mensaje: *si eres wedding planner o es tu boda, ciudad, fecha y cuántos invitados son*.",
                "💍 *The wedding on every guest's phone*. It opens with a QR code, nothing to install: photo frame of the couple, the game \"How well do you know them?\" and voting for the dance music.\n\n📱 Try it (made-up couple, in Spanish): https://vitrina.tukanec.com/demo-boda\n\nTell us in one message: *whether you are a planner or it is your wedding, city, date and number of guests*."],
            'p4' => ['congresos',
                "🎤 *Tu congreso o evento de empresa en el celular de los asistentes*. Se abre con un QR, sin instalar nada: preguntas para la charla, votación, foto y un cupón por cada stand.\n\n📱 Pruébalo (el congreso es inventado): https://vitrina.tukanec.com/demo-congreso\n\nCuéntanos en un solo mensaje: *tu empresa, qué evento es, ciudad, fecha y cuántos asistentes esperas*.",
                "🎤 *Your conference or company event on every attendee's phone*. It opens with a QR code, nothing to install: questions for the speaker, voting, photo and a coupon for each booth.\n\n📱 Try it (made-up conference, in Spanish): https://vitrina.tukanec.com/demo-congreso\n\nTell us in one message: *your company, the event, city, date and how many people you expect*."],
            'p5' => ['fiestas',
                "🎈 *Tus inflables, carritos de comida, carpas y mesas en el patio del cliente*. Tu cliente los ve en su celular, sobre su propio espacio, y revisa si entran. No instala nada.\n\nEs un servicio: nosotros armamos todo con tus equipos, tu logo y tus colores. Si ya tienes página o app de renta, se puede unir a ella.\n\n📱 Pruébalo con equipos de ejemplo: {$v}espacio.html?c=fiesta\n\n$medidaEs\n\nCuéntanos en un solo mensaje: *tu empresa, ciudad, qué equipos rentas y si tienes página o app*.",
                "🎈 *Your bounce houses, food carts, tents and tables in your customer's yard*. Your customers see them on their phone, in their own space, and check whether they fit. No app to install.\n\nIt is a service: we build everything with your units, your logo and your colors. If you already have a website or a rental app, we can connect to it.\n\n📱 Try it with sample units: {$v}espacio.html?c=fiesta-en\n\n$medidaEn\n\nTell us in one message: *your company, city, what you rent and your website or app, if you have one*."],
            'p6' => ['contenedores',
                "🚛 *Tu contenedor en la entrada del cliente*. Antes de pedirlo, tu cliente ve en su celular cómo queda cada tamaño y si cabe. No instala nada.\n\n📱 Pruébalo con contenedores de ejemplo: {$v}espacio.html?c=contenedores\n\nEs un servicio: lo armamos con tus medidas, tu logo y tus colores, y se puede unir a tu página o app de renta.\n\n$medidaEs\n\nCuéntanos en un solo mensaje: *tu empresa, ciudad, qué tamaños rentas y si tienes página web*.",
                "🚛 *Your dumpster in your customer's driveway*. Before ordering, your customers see each size on their phone and check whether it fits. No app to install.\n\n📱 Try it with sample dumpsters: {$v}espacio.html?c=contenedores-en\n\nIt is a service: we build it with your sizes, your logo and your colors, and it can connect to your website or rental app.\n\n$medidaEn\n\nTell us in one message: *your company, city, the sizes you rent and your website, if you have one*."],
            'p7' => ['lotizaciones',
                "🗺️ *El mapa de tu lotización, visto desde el aire*. El comprador toca un lote en su celular y ve si está libre, reservado o vendido.\n\n📱 Pruébalo con una lotización de ejemplo: {$v}lotes.html?c=ejemplo\n\nCuéntanos en un solo mensaje: *el nombre del proyecto, dónde queda, cuántos lotes tiene y si ya cuenta con la aprobación del municipio*.",
                "🗺️ *A map of your lots, seen from the air*. Buyers tap a lot on their phone and see whether it is available, reserved or sold.\n\n📱 Try it with a sample project (in Spanish): {$v}lotes.html?c=ejemplo\n\nTell us in one message: *the project name, where it is, how many lots it has and whether it already has its permits*."],
            'p8' => ['domos y cabanas',
                "🏕️ *Tu domo, cabaña o casa contenedor en el terreno del comprador*. Lo ve desde su celular antes de decidir, sin instalar nada. Lo armamos nosotros con tus modelos y tu marca.\n\n📱 Pruébalo con domos y cabañas de ejemplo: {$v}espacio.html?c=domos\n\nCuéntanos en un solo mensaje: *tu empresa, ciudad, qué modelos vendes y si tienes planos o fotos con medidas*.",
                "🏕️ *Your dome, cabin or container home on the buyer's land*. They see it on their phone before deciding, with nothing to install. We build it with your models and your brand.\n\n📱 Try it with sample domes and cabins (in Spanish): {$v}espacio.html?c=domos\n\nTell us in one message: *your company, city, the models you sell and whether you have plans or photos with measurements*."],
            'p9' => ['juegos infantiles',
                "🛝 *El juego infantil en el patio de la escuela o el conjunto*, antes de comprarlo. Todos lo ven en el celular y la foto puede ir en la proforma.\n\n📱 Pruébalo con juegos de ejemplo: {$v}espacio.html?c=juegos\n\n$medidaEs\n\nCuéntanos en un solo mensaje: *tu empresa, escuela o conjunto, ciudad y qué juegos vendes o buscas*.",
                "🛝 *The playground in the school or community yard*, before buying it. Everyone sees it on their phone, and the picture can go in the quote.\n\n📱 Try it with sample playgrounds (in Spanish): {$v}espacio.html?c=juegos\n\n$medidaEn\n\nTell us in one message: *your company, school or community, city and which playgrounds you sell or need*."],
            'p10' => ['album colegios',
                "📒 *El álbum de cromos digital de tu colegio o academia*. Las familias abren sobres en el celular, llenan el álbum y cambian las repetidas.\n\nComo hay menores de edad, solo se usan fotos con el permiso firmado de los padres.\n\nCuéntanos en un solo mensaje: *el colegio o academia, ciudad y cuántos alumnos son*. Por favor, no envíes fotos de los alumnos por aquí.",
                "📒 *A digital sticker album for your school or academy*. Families open packs on their phone, fill the album and trade duplicates.\n\nBecause children are involved, we only use photos with written permission from their parents.\n\nTell us in one message: *the school or academy, city and number of students*. Please do not send photos of students here."],
            'p11' => ['carros 3d',
                "🚗 *Tu carro en 3D*: el cliente lo gira, abre las puertas, cambia el color, lo ve por dentro y lo pone en su propio garaje. Es un servicio: lo armamos con tus modelos y tu marca.\n\n📱 Pruébalo con un carro de ejemplo: {$v}carro.html\n\nCuéntanos en un solo mensaje: *tu concesionario o marca, ciudad y qué modelos quieres mostrar*.",
                "🚗 *Your car in 3D*: customers turn it, open the doors, change the color, look inside and place it in their own garage. It is a service: we build it with your models and your brand.\n\n📱 Try it with a sample car: {$v}carro.html\n\nTell us in one message: *your dealership or brand, city and which models you want to show*."],
            'p12' => ['departamentos 3d',
                "🏢 *Tu departamento en 3D, antes de construirlo*: el comprador camina por dentro, mide y cambia pisos y cocina, de día o de noche.\n\n📱 Pruébalo con un departamento de ejemplo: {$v}depa.html\n\nCuéntanos en un solo mensaje: *tu empresa, el proyecto, ciudad y si tienes los planos*.",
                "🏢 *Your apartment in 3D, before it is built*: buyers walk through it, measure, and change floors and kitchen, by day or by night.\n\n📱 Try it with a sample apartment: {$v}depa.html\n\nTell us in one message: *your company, the project, city and whether you have the floor plans*."],
            'p13' => ['viajes 3d',
                "✈️ *«Imagínate en tu destino»*: tu cliente se toma una selfi y se ve en la playa, la nieve o el desierto. La foto no sale de su celular.\n\n📱 Pruébalo: {$v}selfi.html?c=viaje\n\nCuéntanos en un solo mensaje: *tu agencia, ciudad y qué destinos quieres mostrar*.",
                "✈️ *\"Picture yourself there\"*: your customers take a selfie and see themselves at the beach, in the snow or in the desert. The photo never leaves their phone.\n\n📱 Try it: {$v}selfi.html?c=viaje\n\nTell us in one message: *your agency, city and which destinations you want to show*."],
            'p14' => ['otra idea',
                "✨ ¡Nos encanta! Cuéntanos en un solo mensaje: *qué quieres mostrar o lograr, tu empresa y tu ciudad*.\n\n📱 Si quieres, mira antes nuestras demostraciones: {$v}",
                "✨ We'd love to hear it! Tell us in one message: *what you want to show or achieve, your company and your city*.\n\n📱 You can see our demos first: {$v}"],
            'p15' => ['pidio cotizacion',
                "Cada proyecto se cotiza según lo que necesitas, por eso no damos valores por aquí. Una persona del equipo te envía la propuesta. 🙌\n\nCuéntanos en un solo mensaje: *qué te interesa, tu empresa, ciudad y para qué fecha*.",
                "Every project is quoted according to what you need, so we don't give figures here. Someone from our team will send you a proposal. 🙌\n\nTell us in one message: *what you are interested in, your company, city and date*."],
        ];
        $menu = [['Agencias y marcas', 'p2', 'Agencies and brands'], ['Bodas', 'p3', 'Weddings'], ['Congresos y empresas', 'p4', 'Conferences, companies'],
                 ['Inflables y fiestas', 'p5', 'Party rentals'], ['Autos', 'p11', 'Cars'], ['Lotizaciones', 'p7', 'Land lots'], ['Domos y cabañas', 'p8', 'Domes and cabins'],
                 ['Juegos infantiles', 'p9', 'Playgrounds'], ['Álbum para colegios', 'p10', 'School sticker album'], ['Otra cosa', 'p17', 'Something else']];
        $menu2 = [['Departamentos', 'p12', 'Apartments'], ['Viajes', 'p13', 'Travel'], ['Otra idea', 'p14', 'Another idea']];
        $botones = fn (string $id, string $es, array $ops, array $x = []) => ['id' => $id, 'tipo' => 'botones', 'texto' => $es, 'opciones' => array_map(fn ($o) => [$o[0], $o[1]], $ops)] + $x;
        $pasos = [$botones('p1', "¡Hola! 👋 Gracias por escribir a *Tukán*. Hacemos experiencias para el celular y demostraciones en 3D, sin instalar nada. Es un servicio: lo armamos nosotros, personalizado con tu marca.\n\n¿Qué te interesa?", $menu, ['etiqueta' => 'experiencias', 'etapa' => 'interesado'])];
        $en = ['p1' => ['texto' => "Hi! 👋 Thanks for writing to *Tukán*. We make phone experiences and 3D demos, with nothing to install. It is a service: we build it for you, customized with your brand.\n\nWhat are you interested in?", 'opciones' => array_column($menu, 2)]];
        foreach ($t as $id => [$etq, $es, $ing]) {
            $pasos[] = ['id' => $id, 'tipo' => 'pregunta', 'texto' => $es, 'guardar' => 'notas', 'siguiente' => 'p16', 'etiqueta' => 'experiencias, ' . $etq, 'etapa' => 'interesado',
                        'directo' => $id === 'p15' ? self::PRECIO : (isset(self::TEMAS[$id]) ? self::tema($id) : ''), 'directo_ultimo' => $id === 'p15'];
            $en[$id] = ['texto' => $ing];
        }
        $pasos[] = ['id' => 'p16', 'tipo' => 'persona',
                    'texto' => "¡Gracias! 🙌 Ya le pasamos tus datos a una persona del equipo, que te escribe por este mismo chat con la propuesta para tu proyecto.\n\nAtendemos de lunes a viernes de 8:00 a 18:00 y sábados de 9:00 a 13:00 (hora de Ecuador)."];
        $en['p16'] = ['texto' => "Thank you! 🙌 We passed your details to someone on our team, who will write to you in this same chat with a proposal for your project.\n\nWe are open Monday to Friday 8:00 to 18:00 and Saturday 9:00 to 13:00 (Ecuador time, UTC-5)."];
        $pasos[] = $botones('p17', '¿Cuál de estas te interesa?', $menu2);
        $en['p17'] = ['texto' => 'Which one are you interested in?', 'opciones' => array_column($menu2, 2)];
        return ['nombre' => self::NOMBRE, 'palabras' => self::palabras(), 'pasos' => $pasos, 'tr' => ['en' => ['palabras' => self::palabras(), 'pasos' => $en]]];
    }

    /**
     * Quien pregunta «¿cuánto cuesta?» o pide una demo por un negocio nuevo no debe recibir los precios de los programas. Si iba a
     * arrancar «Precios y planes» o «Pedir demo», pasa a este chatbot cuando:
     *  - el mensaje habla de uno de nuestros temas y de ningún programa ni su tipo de negocio, o
     *  - el contacto ya conversó de esto (etiqueta «experiencias») y no nombra un programa de Tukán.
     */
    public static function preferir(array $flujos, array $contacto, ?array $elegido, string $texto): ?array
    {
        if ($elegido === null || !in_array($elegido['nombre'] ?? '', ['Precios y planes', 'Pedir demo'], true)) {
            return $elegido;
        }
        $nuestro = null;
        foreach ($flujos as $f) {
            if ($f['activo'] && $f['nombre'] === self::NOMBRE) {
                $nuestro = $f;
            }
        }
        if ($nuestro === null) {
            return $elegido;
        }
        $programas = array_keys(ChatbotsTukan::DIRECTO);
        foreach (ChatbotsTukan::DIRECTO as $lista) {
            $programas[] = explode(',', $lista)[0];   // «tuflota», «tuguarderia»…
        }
        $etiquetas = array_map('trim', explode(',', (string) ($contacto['etiquetas'] ?? '')));
        $conocido = in_array('experiencias', $etiquetas, true) && !Reglas::tienePalabra($texto, $programas);
        $tema = Reglas::tienePalabra($texto, Reglas::listaPalabras(self::palabras())) && Flujos::pasoDirecto(Flujos::pasos($elegido), $texto) === null;
        return $conocido || $tema ? $nuestro : $elegido;
    }

    /** Lo que el agente con IA debe saber de estos negocios. Va entre marcas: reinstalar cambia solo este bloque. */
    public const MARCA_INI = 'EXPERIENCIAS Y 3D (negocios nuevos)';
    public const MARCA_FIN = 'FIN DE EXPERIENCIAS Y 3D';

    public static function conocimiento(): string
    {
        $v = self::VITRINA;
        return self::MARCA_INI . "\n"
            . "Además de los programas, Tukán hace experiencias para el celular y demostraciones en 3D, sin instalar nada. Vendemos el SERVICIO, no el programa: Tukán lo arma y lo personaliza con la marca, los productos y las medidas de cada empresa, y se puede unir a la página o app de renta del cliente. No tienen demo de 3 días, planes ni mensualidad publicada. NUNCA des precios ni rangos: cada proyecto se cotiza y una persona envía la propuesta. Pregunta empresa, ciudad, fecha y qué necesita, y pasa el chat a una persona.\n"
            . "- Agencias BTL y marcas: foto con marco, trivia, votación, cupones e informe. Muestra: https://vitrina.tukanec.com/demo-marca\n"
            . "- Bodas y wedding planners: foto con marco, juego y votación para los invitados. Muestra: https://vitrina.tukanec.com/demo-boda (si el planner quiere organizar su trabajo, eso es el programa TuPlanner).\n"
            . "- Congresos y empresas: preguntas, votación, foto y cupones por stand. Muestra: https://vitrina.tukanec.com/demo-congreso\n"
            . "- Ver el producto en el espacio del cliente: inflables, carritos de comida y equipos de fiesta ({$v}espacio.html?c=fiesta), contenedores de escombros ({$v}espacio.html?c=contenedores), domos, cabañas y casas contenedor ({$v}espacio.html?c=domos) y juegos infantiles ({$v}espacio.html?c=juegos). En inglés: c=fiesta-en y c=contenedores-en. Las medidas se acercan en un 90 %: varían por la cámara del celular, la luz, el piso y el ángulo de la foto; antes de reservar hay que confirmar con cinta.\n"
            . "- Lotizaciones: mapa desde el aire donde se toca un lote y se ve si está libre ({$v}lotes.html?c=ejemplo).\n"
            . "- Autos ({$v}carro.html), departamentos ({$v}depa.html) y viajes ({$v}selfi.html?c=viaje) en 3D.\n"
            . "- Álbum de cromos digital para colegios y academias, solo con permiso firmado de los padres.\n"
            . "Todas las demostraciones: {$v} . Son ejemplos inventados: no digas que son clientes ni inventes casos.\n"
            . self::MARCA_FIN;
    }

    /** Pone (o cambia) solo nuestro bloque en «Lo que sabe la IA»; lo demás queda igual. */
    public static function conConocimiento(string $actual): string
    {
        $i = strpos($actual, self::MARCA_INI);
        $f = strpos($actual, self::MARCA_FIN);
        if ($i !== false && $f !== false && $f > $i) {
            return substr($actual, 0, $i) . self::conocimiento() . substr($actual, $f + strlen(self::MARCA_FIN));
        }
        return rtrim($actual) . "\n\n" . self::conocimiento();
    }

    /**
     * Crea el chatbot y sus enlaces en el número (o les vuelve a poner los textos de fábrica) y agrega el bloque de la IA.
     * No toca ningún otro chatbot ni enlace.
     * @return array{creados:list<string>, actualizados:list<string>, enlaces:list<string>}
     */
    public static function instalar(PDO $db, int $lineaId): array
    {
        $db->beginTransaction();
        try {
            $r = ChatbotsTukan::instalar($db, $lineaId, [self::definicion()]);
            $r['enlaces'] = [];
            foreach (self::ENLACES as $codigo => [$nombre, $texto]) {
                $st = $db->prepare('INSERT INTO enlaces (linea_id, codigo, nombre, texto) VALUES (?, ?, ?, ?)
                                    ON CONFLICT (codigo) DO UPDATE SET nombre = EXCLUDED.nombre, texto = EXCLUDED.texto, activo = true
                                    WHERE enlaces.linea_id = EXCLUDED.linea_id RETURNING codigo');
                $st->execute([$lineaId, $codigo, $nombre, $texto]);
                if (!$st->fetchColumn()) {
                    throw new RuntimeException("El enlace $codigo ya lo usa otro número.");
                }
                $r['enlaces'][] = $codigo;
            }
            $st = $db->prepare('SELECT ia_conocimiento FROM lineas WHERE id = ? FOR UPDATE');
            $st->execute([$lineaId]);
            $db->prepare('UPDATE lineas SET ia_conocimiento = ? WHERE id = ?')->execute([self::conConocimiento((string) $st->fetchColumn()), $lineaId]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $r;
    }
}
