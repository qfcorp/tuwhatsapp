<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;
use RuntimeException;

/**
 * (23 nov 2026, pedido de Dimitry) Los chatbots de ventas del número de Tukán Software, listos y en 5 idiomas
 * (español, inglés, portugués, francés e italiano), sin gastar IA:
 *   - Pedir demo       (demo, quiero una demo…)   → elige su tipo de negocio y le da el enlace de la demo de su programa
 *   - Precios y planes (precio, cuánto cuesta…)   → precios de cada programa (sin IVA) y promociones
 *   - Soporte          (soporte, problema, error…) → toma el problema y lo pasa al equipo, o el grupo de Telegram
 *   - Hablar con un asesor (asesor, humano…)      → pasa directo a una persona
 *   - Tienda gráficos vMix (vmix, obs, tienda tukan…) → (24 nov 2026) qué trae y precio, OBS y cintillos (15 dic 2026), cómo comprar, ayuda con una compra,
 *                                                  cómo se instala; arranca con el botón «¿Dudas? Escríbenos» de tienda.tukansoftware.com
 *   - Títulos vMix a medida (titulos a medida…)  → (29 nov 2026) pregunta qué tipo de título necesita, toma los datos y pasa a una persona
 *                                                  para cotizar; arranca con el formulario «Títulos a medida» de tienda.tukansoftware.com
 * (29 nov 2026) Si un mensaje tiene palabras de varios chatbots, gana el de la palabra más específica (Flujos::elegir).
 * Se arrancan solo con sus palabras (no con el primer mensaje), así no tapan el menú de respuestas automáticas.
 * WhatsApp Tukán, TuDron y TuBroadcast no ofrecen demo; TuFactura no sale (todavía no se vende).
 * (23 nov 2026) Al elegir un programa se manda su PDF de planes y precios (deploy/pdf_planes, hecho con su generador).
 * Instalar o volver a poner los textos de fábrica: php deploy/chatbots_tukan.php
 */
final class ChatbotsTukan
{
    /** Nombre de cada chatbot (con esto se reconocen al volver a instalarlos). */
    public const NOMBRES = ['Pedir demo', 'Precios y planes', 'Soporte', 'Hablar con un asesor', 'Tienda gráficos vMix', 'Títulos vMix a medida',
        'Info TuSalón', 'Info TuSpa', 'Info TuGroomer', 'Info TuGuardería Canina', 'Info TuEvento', 'Info TuPlanner', 'Info TuLavadora', 'Info TuMecánica',
        'Info Flota Tukán', 'Info TuHospedaje', 'Info TuAcademia', 'Info TuVocalía Ligas', 'Info TuVocalía Escuelas', 'Info TuVocalía Federaciones',
        'Info TuGym', 'Info TuConsultorio', 'Info TuCondominio', 'Info TuDron', 'Info TuBroadcast', 'Info WhatsApp Tukán',
        'Info TuPass', 'Info ERP Productoras', 'Info TuRemolque', 'Info TuRenta'];

    /**
     * (30 nov 2026) Programas que se cotizan a medida: no tienen enlace corto (su QR abre wa.me con «Quiero información de <nombre>»)
     * y su paso manda la presentación (Ficha_<archivo>.pdf, solo la hoja de planes con el QR) y pasa a una persona.
     */
    public const COTIZAN = ['TuPass' => ['p29', 'TuPass'], 'ERP Productoras' => ['p30', 'ERP_Productoras'], 'TuRemolque' => ['p31', 'TuRemolque'], 'TuRenta' => ['p32', 'TuRenta']];

    /**
     * (30 nov 2026) Programa del enlace/QR → paso de «Precios y planes» con su ficha. El nombre es el que va en el mensaje del enlace
     * («Quiero información de <nombre>») y el código es el del enlace corto (whatsapp.tukanec.com/w.php?c=<código>), el mismo que
     * docs/publicidad/hacer_pdf_qr.py y que el QR impreso en la ficha (docs/publicidad/qr_en_fichas.py).
     */
    public const ENLACES = [
        'TuSalón' => ['p7', 'jw3qcz'], 'TuSpa' => ['p8', 'a3vseq'], 'TuGroomer' => ['p9', 'rxh9wr'], 'TuGuardería Canina' => ['p10', 'z83xgs'],
        'TuEvento' => ['p14', 'rtjs8r'], 'TuPlanner' => ['p15', 'uezxat'], 'TuLavadora' => ['p11', 'dtx5hs'], 'TuMecánica' => ['p12', 'ghpw76'],
        'Flota Tukán' => ['p13', 'c2yrhy'], 'TuHospedaje' => ['p16', 'zen8uu'], 'TuAcademia' => ['p18', 'cmy3px'], 'TuVocalía Ligas' => ['p34', 'p6zaua'],
        'TuVocalía Escuelas' => ['p35', 'acv2dj'], 'TuVocalía Federaciones' => ['p36', 'b3sk9v'], 'TuGym' => ['p26', 'u95z74'],
        'TuConsultorio' => ['p27', 'gzk825'], 'TuCondominio' => ['p28', 'uy6495'], 'TuDron' => ['p21', '3zvbse'], 'TuBroadcast' => ['p22', 'k3g9ts'],
        'WhatsApp Tukán' => ['p20', 'ya5jqt'],
    ];

    /**
     * (9 dic 2026, pedido de Dimitry) Palabras que ya dicen el programa o el tipo de negocio. Si el mensaje que arranca «Pedir demo»
     * o «Precios y planes» trae una, el chatbot salta el menú «¿Qué tipo de negocio tienes?» y va directo a ese programa
     * («quiero una demo de TuSalón para mi peluquería» → la demo de TuSalón). Gana la palabra más larga, así «peluquería de mascotas»
     * va a TuGroomer y no a TuSalón, y «hotel para perros» a TuGuardería Canina y no a TuHospedaje. Sin tildes da igual.
     * Para sumar un sinónimo o un programa nuevo basta con agregarlo aquí (y su paso en DEMO_DIRECTO / PRECIOS_DIRECTO).
     */
    public const DIRECTO = [
        'TuSalón' => 'tusalon, peluqueria, peluquerias, barberia, barberias, barbero, salon de belleza, salones de belleza, sala de belleza, salon, estilista, estetica, salon de unas, manicure, manicurista, hair salon, beauty salon, barbershop, barber shop, barber, hairdresser, nail salon, salao de beleza, salao, barbearia, cabeleireiro, cabeleireira, salon de coiffure, coiffeur, coiffeuse, coiffure, barbier, parrucchiere, parrucchieria, barbiere, salone di bellezza',
        'TuSpa' => 'tuspa, spa, spas, day spa, masajes, centro de masajes, masajista, centro estetico, centro de estetica, cosmetologia, cosmiatria, tratamientos faciales, massage, massages, massage center, wellness, wellness center, massagem, massagens, centre de bien etre, institut de beaute, massaggi, centro benessere, centro estetico, clinica estetica, medicina estetica',
        'TuGroomer' => 'tugroomer, peluqueria de mascotas, peluqueria canina, peluqueria de perros, peluqueria para mascotas, peluqueria para perros, estetica canina, estetica de mascotas, spa de mascotas, spa canino, spa para perros, grooming, groomer, pet grooming, dog grooming, pet groomer, banho e tosa, pet shop, toilettage, toiletteur, toelettatura, spa para mascotas, peluqueria de gatos, peluqueria felina, peluqueria de perritos',
        'TuGuardería Canina' => 'tuguarderia, tuguarderia canina, guarderia canina, guarderia de perros, guarderia para perros, guarderia de mascotas, hotel para perros, hotel de perros, hotel canino, hotel para mascotas, hotel de mascotas, pension canina, dog daycare, doggy daycare, dog hotel, dog boarding, pet hotel, creche para caes, creche canina, hotel para caes, hotel para cachorros, pension pour chiens, garderie pour chiens, garderie canine, pensione per cani, asilo per cani, guarderia para mascotas, guarderia de perritos, guarderia para perritos, guarderia de gatos, hospedaje canino, hospedaje para perros, hospedaje de mascotas, hospedaje para mascotas, hotel para gatos, hotel pour chiens, pension para perros',
        'TuGuardería Infantil' => 'tuguarderia infantil, guarderia infantil, guarderia, guarderias, centro infantil, centro de desarrollo infantil, cdi, jardin de infantes, jardin infantil, preescolar, maternal, daycare, day care, childcare, child care, childcare center, kindergarten, preschool, creche, escola infantil, bercario, garderie, creche pour enfants, asilo nido, scuola dell infanzia, day nursery, nursery school',
        'TuVeterinaria' => 'tuveterinaria, veterinaria, veterinarias, clinica veterinaria, consultorio veterinario, hospital veterinario, veterinario, veterinarios, medico veterinario, vet, vets, veterinary, veterinary clinic, veterinarian, animal hospital, clinica veterinaria, veterinario, clinique veterinaire, veterinaire, ambulatorio veterinario, clinica de mascotas, clinica para mascotas, veterinaria con peluqueria, veterinaria con peluqueria canina',
        'TuConsultorio' => 'tuconsultorio, consultorio, consultorios, consultorio medico, clinica, clinicas, centro medico, medico, medica, doctor, doctora, pediatra, ginecologo, psicologo, psicologa, fisioterapia, fisioterapeuta, nutricionista, dermatologo, medical office, medical practice, doctor office, clinic, consultorio medico, clinica medica, cabinet medical, clinique, medecin, studio medico, ambulatorio, medico di base',
        'TuConsultorio Dental' => 'tuconsultorio dental, tuconsultoriodental, tudental, consultorio dental, consultorio odontologico, clinica dental, clinica odontologica, odontologia, odontologo, odontologa, odontologos, dentista, dentistas, dental, ortodoncia, ortodoncista, dentist, dental practice, dental clinic, dental office, orthodontist, clinica odontologica, consultorio odontologico, dentiste, cabinet dentaire, studio dentistico, odontoiatra',
        'TuÓptica' => 'tuoptica, optica, opticas, optometria, optometrista, optometra, lentes, gafas, anteojos, optical, optical shop, optical store, optician, optometrist, eyewear, otica, oticas, oculos, opticien, lunetterie, ottica, ottico, occhiali',
        'TuAbogado' => 'tuabogado, abogado, abogada, abogados, estudio juridico, estudios juridicos, bufete, bufete de abogados, despacho juridico, despacho de abogados, firma de abogados, consultorio juridico, asesoria legal, law firm, lawyer, lawyers, attorney, legal practice, advogado, advogada, escritorio de advocacia, avocat, avocats, cabinet d avocats, avvocato, avvocati, studio legale',
        'TuTour' => 'tutour, agencia de viajes, agencias de viajes, agencia de viaje, agencia de turismo, operadora de turismo, operadora turistica, operador turistico, operador de tours, tour operador, tours, turismo, guia turistico, travel agency, tour operator, tour company, tours company, agencia de viagens, agencia de turismo, agence de voyages, voyagiste, agenzia di viaggi, tour operator',
        'TuInmobiliaria' => 'tuinmobiliaria, inmobiliaria, inmobiliarias, bienes raices, corredor de bienes raices, corredora de bienes raices, corredor inmobiliario, agente inmobiliario, agentes inmobiliarios, real estate, real estate agency, realtor, realtors, real estate agent, imobiliaria, imobiliarias, corretor de imoveis, agence immobiliere, immobilier, agenzia immobiliare, immobiliare',
        'TuGym' => 'tugym, gimnasio, gimnasios, gym, gyms, crossfit, box de crossfit, estudio de yoga, yoga, pilates, estudio de pilates, artes marciales, academia de artes marciales, fitness, centro fitness, fitness center, fitness studio, academia de ginastica, salle de sport, salle de fitness, palestra, palestre, academia de musculacao, academia de ginastica e musculacao',
        'TuCondominio' => 'tucondominio, condominio, condominios, conjunto residencial, conjuntos residenciales, conjunto habitacional, urbanizacion, urbanizaciones, edificio, edificios, propiedad horizontal, administracion de condominios, administrador de condominio, residential complex, condo, condos, condominium, homeowners association, apartment building, condominio residencial, copropriete, syndic de copropriete, condominio',
        'TuLavadora' => 'tulavadora, lavadora de autos, lavadora y lubricadora, lavadora, lavadoras, lavadero de autos, lavado de autos, lavadora de carros, lavado de carros, lubricadora, lubricadoras, autolavado, car wash, carwash, car detailing, auto detailing, lava rapido, lava jato, lavagem de carros, lavage auto, station de lavage, autolavaggio, estetica automotriz, estetica vehicular, detailing',
        'TuMecánica' => 'tumecanica, mecanica, mecanicas, mecanica automotriz, taller mecanico, talleres mecanicos, taller automotriz, mecanico, tecnicentro, auto repair, auto repair shop, mechanic, mechanics, repair shop, car repair, garage, oficina mecanica, mecanico, garagiste, garage automobile, officina meccanica, autofficina, meccanico, taller de autos, taller de carros, taller de motos, mechanic workshop, car workshop',
        'TuEvento' => 'tuevento, salon de eventos, salones de eventos, salon de recepciones, salon de fiestas, centro de eventos, local de eventos, hacienda, haciendas, eventos, event hall, event venue, events venue, banquet hall, venue, salao de festas, espaco de eventos, salle de reception, salle des fetes, sala ricevimenti, location per eventi, salon para eventos, salon para fiestas, salon de banquetes, salon para bodas, salon de bodas, quinta para eventos, quinta de eventos, hacienda para eventos',
        'TuPlanner' => 'tuplanner, wedding planner, wedding planners, planner, organizador de eventos, organizadora de eventos, organizar eventos, organizacion de eventos, planificador de eventos, planificacion de eventos, organizar bodas, organizadora de bodas, bodas, event planner, event planning, wedding planning, assessoria de casamento, cerimonialista, organisateur d evenements, organisatrice de mariage, organizzatore di eventi, organizo eventos, organizamos eventos, organizo bodas',
        'TuHospedaje' => 'tuhospedaje, hotel, hoteles, hostal, hostales, hosteria, hosterias, hospedaje, alojamiento, posada, glamping, cabanas, hotel boutique, airbnb, hostel, hostels, lodge, bed and breakfast, guest house, guesthouse, pousada, pousadas, auberge, chambre d hotes, albergo, agriturismo, bed breakfast',
        'Flota Tukán' => 'tuflota, flota tukan, flota, flotas, flota de vehiculos, flotas de vehiculos, transporte, transportista, transporte pesado, camiones, control de combustible, fleet, fleets, fleet management, trucking, frota, frotas, gestao de frota, flotte, gestion de flotte, flotta, gestione flotta',
        'TuDron' => 'tudron, dron, drones, piloto de drones, pilotos de drones, operador de drones, drone, drone pilot, drone operator, piloto de drone, pilote de drone, pilota di droni',
        'TuBroadcast' => 'tubroadcast, transmision en vivo, transmisiones en vivo, transmitir en vivo, transmitir desde el celular, live streaming, livestream, streaming, transmissao ao vivo, diffusion en direct, diretta streaming',
        'WhatsApp Tukán' => 'whatsapp tukan, tukan mensajes, whatsapp business, whatsapp para mi negocio, whatsapp para negocios, api de whatsapp, chatbot de whatsapp, whatsapp api, whatsapp for business, whatsapp para empresas, whatsapp pour entreprise, whatsapp per aziende',
        'TuVocalía' => 'tuvocalia, vocalia, vocalias, vocal de turno',
        'TuVocalía Ligas' => 'tuvocalia ligas, liga, ligas, liga deportiva, liga barrial, liga parroquial, liga cantonal, campeonato, campeonatos, torneo, torneos, league, leagues, tournament, tournaments, campeonato de futebol, ligue, tournoi, lega, torneo di calcio',
        'TuVocalía Escuelas' => 'tuvocalia escuelas, escuela deportiva, escuelas deportivas, escuela de futbol, escuelita de futbol, escuela de futbol sala, escuela de basquet, club deportivo, sports school, football school, soccer school, escolinha de futebol, ecole de foot, scuola calcio',
        'TuVocalía Federaciones' => 'tuvocalia federaciones, federacion, federaciones, federacion deportiva, asociacion de ligas, federation, federacao, federazione',
        'TuAcademia' => 'tuacademia, academia, academias, academia de baile, escuela de baile, academia de danza, escuela de danza, academia de musica, escuela de musica, conservatorio, escuela de natacion, academia de natacion, natacion, baile, danza, academy, dance school, dance academy, music school, swimming school, escola de danca, escola de musica, ecole de danse, ecole de musique, scuola di danza, scuola di musica',
        'TuPass' => 'tupass, venta de boletos, venta de entradas, boletos, boleteria, entradas para eventos, ticketing, ticket sales, ingressos, billetterie, biglietteria, venta de tickets, event tickets',
        'ERP Productoras' => 'erp productoras, erp para productoras, productora, productoras, productora audiovisual, casa productora, production company, video production, produtora, maison de production, casa di produzione',
        'TuRemolque' => 'turemolque, remolque, remolques, fabrica de remolques, trailers, trailer manufacturer',
        'TuRenta' => 'turenta, renta de autos, alquiler de autos, alquiler de carros, renta de carros, rent a car, car rental, aluguel de carros, location de voitures, noleggio auto',
    ];

    /** (9 dic 2026) Programa (de DIRECTO) → paso de «Pedir demo» al que va directo. */
    public const DEMO_DIRECTO = [
        'TuSalón' => 'p7', 'TuSpa' => 'p8', 'TuGroomer' => 'p9', 'TuGuardería Canina' => 'p10', 'TuLavadora' => 'p11', 'TuMecánica' => 'p12',
        'TuEvento' => 'p13', 'TuPlanner' => 'p14', 'TuHospedaje' => 'p15', 'TuDron' => 'p17', 'WhatsApp Tukán' => 'p18',
        'TuVocalía' => 'p6', 'TuVocalía Ligas' => 'p6', 'TuVocalía Escuelas' => 'p6', 'TuVocalía Federaciones' => 'p6', 'TuAcademia' => 'p6',
        'TuGym' => 'p22', 'TuConsultorio' => 'p23', 'TuCondominio' => 'p24', 'Flota Tukán' => 'p25', 'TuVeterinaria' => 'p26',
        'TuConsultorio Dental' => 'p27', 'TuÓptica' => 'p28', 'TuAbogado' => 'p29', 'TuGuardería Infantil' => 'p30', 'TuTour' => 'p31',
        'TuInmobiliaria' => 'p32', 'TuBroadcast' => 'p33', 'TuPass' => 'p34', 'ERP Productoras' => 'p35', 'TuRemolque' => 'p36', 'TuRenta' => 'p37',
    ];

    /** (9 dic 2026) Programa (de DIRECTO) → paso de «Precios y planes» al que va directo (los que no están aquí ven el menú). */
    public const PRECIOS_DIRECTO = [
        'TuSalón' => 'p7', 'TuSpa' => 'p8', 'TuGroomer' => 'p9', 'TuGuardería Canina' => 'p10', 'TuLavadora' => 'p11', 'TuMecánica' => 'p12',
        'Flota Tukán' => 'p13', 'TuEvento' => 'p14', 'TuPlanner' => 'p15', 'TuHospedaje' => 'p16', 'TuAcademia' => 'p18', 'WhatsApp Tukán' => 'p20',
        'TuDron' => 'p21', 'TuBroadcast' => 'p22', 'TuGym' => 'p26', 'TuConsultorio' => 'p27', 'TuCondominio' => 'p28', 'TuPass' => 'p29',
        'ERP Productoras' => 'p30', 'TuRemolque' => 'p31', 'TuRenta' => 'p32', 'TuVocalía' => 'p33', 'TuVocalía Ligas' => 'p34',
        'TuVocalía Escuelas' => 'p35', 'TuVocalía Federaciones' => 'p36',
        // sin precios propios (se cotizan): pasan a una persona, y así «clínica veterinaria» no cae en TuConsultorio por «clínica»
        'TuVeterinaria' => 'p23', 'TuConsultorio Dental' => 'p23', 'TuÓptica' => 'p23', 'TuAbogado' => 'p23', 'TuGuardería Infantil' => 'p23',
        'TuTour' => 'p23', 'TuInmobiliaria' => 'p23',
    ];

    /** Pone en cada paso las palabras para ir directo (campo «directo» de Flujos). $mapa: programa → paso. */
    public static function conDirecto(array $pasos, array $mapa): array
    {
        $por = [];
        foreach ($mapa as $prog => $pid) {
            if (!isset(self::DIRECTO[$prog])) {
                throw new RuntimeException("Faltan las palabras de $prog en DIRECTO.");
            }
            $por[$pid] = array_merge($por[$pid] ?? [], Reglas::listaPalabras(self::DIRECTO[$prog]));
        }
        foreach ($pasos as $k => $p) {
            if (isset($por[$p['id']])) {
                $pasos[$k]['directo'] = implode(', ', array_values(array_unique($por[$p['id']])));
                unset($por[$p['id']]);
            }
        }
        if ($por) {
            throw new RuntimeException('Pasos que no existen para ir directo: ' . implode(', ', array_keys($por)));
        }
        return $pasos;
    }

    /** (9 dic 2026) Palabras que arrancan «Pedir demo» con el nombre de cada programa, por idioma (para que no gane «Precios y planes»). */
    private static function palabrasDemo(string $idioma): string
    {
        $f = ['es' => ['demo de %s', 'demo %s', 'probar %s'], 'en' => ['%s demo', 'demo of %s', 'try %s'], 'pt' => ['demo do %s', 'demonstracao do %s', 'testar o %s'],
              'fr' => ['demo de %s', 'demo du %s', 'essayer %s'], 'it' => ['demo di %s', 'demo del %s', 'provare %s']][$idioma];
        $r = [];
        foreach (array_keys(self::DEMO_DIRECTO) as $prog) {
            // el nombre del programa y la primera palabra de DIRECTO (tuguarderia canina y tuguarderia, flota tukan y tuflota…)
            foreach (array_unique([Reglas::simple($prog), Reglas::simple(explode(',', self::DIRECTO[$prog])[0])]) as $n) {
                foreach ($f as $x) {
                    $r[] = sprintf($x, $n);
                }
            }
        }
        return implode(', ', array_unique($r));
    }

    /**
     * Un chatbot «Info <programa>» por cada enlace: un solo paso con la ficha y los precios, copiado del paso de «Precios y planes».
     * Palabras: «información de <programa>» y variantes (sin tildes da igual), en los 5 idiomas, para que también lo detecte si el
     * cliente escribe el pedido a mano o en otro idioma.
     * @param list<array> $D las definiciones de los otros chatbots (para sacar los pasos de «Precios y planes»)
     * @return list<array>
     */
    private static function infoPorPrograma(array $D): array
    {
        $precios = null;
        foreach ($D as $d) {
            if ($d['nombre'] === 'Precios y planes') {
                $precios = $d;
            }
        }
        $pasos = [];
        foreach ($precios['pasos'] ?? [] as $p) {
            $pasos[$p['id']] = $p;
        }
        $frases = ['es' => ['informacion de %s', 'quiero informacion de %s', 'info de %s', 'mas informacion de %s', 'informacion sobre %s', 'saber mas de %s'],
                   'en' => ['information about %s', 'info about %s', 'more information about %s', 'information on %s', 'know more about %s'],
                   'pt' => ['informacoes sobre %s', 'informacao sobre %s', 'quero informacoes sobre %s', 'info sobre %s'],
                   'fr' => ['informations sur %s', 'information sur %s', 'je veux des informations sur %s', 'infos sur %s'],
                   'it' => ['informazioni su %s', 'informazioni di %s', 'voglio informazioni su %s', 'info su %s']];
        $r = [];
        foreach (array_merge(self::ENLACES, self::COTIZAN) as $nombre => [$pid]) {
            if (!isset($pasos[$pid])) {
                throw new RuntimeException("Falta el paso $pid de $nombre en Precios y planes.");
            }
            $paso = $pasos[$pid];
            $paso['id'] = 'p1';
            unset($paso['directo']);   // un solo paso: no hace falta ir directo
            $simple = Reglas::simple($nombre);   // «TuVocalía Ligas» → «tuvocalia ligas»
            // cada palabra puede tener hasta 40 letras (Reglas::listaPalabras): las frases más largas se dejan fuera
            $pal = fn (string $l) => implode(', ', array_filter(array_map(fn ($f) => sprintf($f, $simple), $frases[$l]), fn ($x) => strlen($x) <= 40));
            $tr = [];
            foreach (['en', 'pt', 'fr', 'it'] as $l) {
                $tr[$l] = ['palabras' => $pal($l), 'pasos' => ['p1' => ['texto' => (string) ($precios['tr'][$l]['pasos'][$pid]['texto'] ?? '')]]];
            }
            $r[] = ['nombre' => 'Info ' . $nombre, 'palabras' => $pal('es'), 'pasos' => [$paso], 'tr' => $tr];
        }
        return $r;
    }

    /**
     * Crea los chatbots en el número o, si ya existen con ese nombre, les vuelve a poner los textos de fábrica. Quedan encendidos.
     * (23 dic 2026) $definiciones: otros chatbots con la misma forma (ChatbotsExperiencias); sin eso, los de esta clase.
     * @return array{creados:list<string>, actualizados:list<string>, pdf:int, faltan:list<string>}
     */
    public static function instalar(PDO $db, int $lineaId, ?array $definiciones = null): array
    {
        $st = $db->prepare('SELECT empresa_id FROM lineas WHERE id = ?');
        $st->execute([$lineaId]);
        $empresaId = $st->fetchColumn();
        if ($empresaId === false) {
            throw new RuntimeException('Ese número no existe.');
        }
        $r = ['creados' => [], 'actualizados' => [], 'pdf' => 0, 'faltan' => []];
        $propia = !$db->inTransaction();   // quien la llama puede traer su propia transacción
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            foreach ($definiciones ?? self::definiciones() as $d) {
                $st = $db->prepare('SELECT * FROM flujos WHERE linea_id = ? AND nombre = ? ORDER BY id LIMIT 1');
                $st->execute([$lineaId, $d['nombre']]);
                $antes = $st->fetch() ?: null;
                $d['pasos'] = self::conPdf($d['pasos'], $antes, (int) $empresaId, $r);
                $pasos = Flujos::limpiarPasos(self::alEditor($d['pasos']), [], true);
                $tr = Traducir::limpiarFlujo($d['tr'], $pasos);
                $palabras = implode(', ', Reglas::listaPalabras($d['palabras']));
                $id = $antes['id'] ?? null;
                $json = [json_encode($pasos, JSON_UNESCAPED_UNICODE), json_encode($tr, JSON_UNESCAPED_UNICODE)];
                if ($id) {
                    $db->prepare("UPDATE flujos SET disparador = 'palabras', palabras = ?, pasos = ?, traducciones = ?, activo = true WHERE id = ?")
                       ->execute([$palabras, $json[0], $json[1], $id]);
                    $r['actualizados'][] = $d['nombre'];
                } else {
                    $db->prepare("INSERT INTO flujos (linea_id, nombre, activo, disparador, palabras, pasos, traducciones) VALUES (?, ?, true, 'palabras', ?, ?, ?)")
                       ->execute([$lineaId, $d['nombre'], $palabras, $json[0], $json[1]]);
                    $r['creados'][] = $d['nombre'];
                }
            }
            if ($propia) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($propia) {
                $db->rollBack();
            }
            throw $e;
        }
        return $r;
    }

    /** Pasos sencillos → el formato del editor que valida Flujos::limpiarPasos. */
    private static function alEditor(array $pasos): array
    {
        $r = [];
        foreach ($pasos as $p) {
            $e = ['id' => $p['id'], 'tipo' => $p['tipo'], 'texto' => $p['texto'], 'siguiente' => $p['siguiente'] ?? '',
                  'guardar' => $p['guardar'] ?? 'notas', 'etiqueta' => $p['etiqueta'] ?? '', 'etapa' => $p['etapa'] ?? '', 'archivo' => $p['archivo'] ?? null,
                  'directo' => $p['directo'] ?? '', 'directo_ultimo' => $p['directo_ultimo'] ?? false];   // (9 dic 2026) palabras para ir directo a este paso
            foreach ($p['opciones'] ?? [] as [$titulo, $ir]) {
                $e['op_titulo'][] = $titulo;
                $e['op_ir'][] = $ir;
            }
            $r[] = $e;
        }
        return $r;
    }

    /** Carpeta con los PDF de planes y precios de cada programa (salen del generador de deploy/pdf_planes/generador). */
    public static function carpetaPdf(): string
    {
        return dirname(__DIR__) . '/deploy/pdf_planes';
    }

    /**
     * Cambia 'pdf' => 'archivo.pdf' de cada paso por el archivo guardado en la carpeta de archivos de la cuenta.
     * Si el chatbot ya tenía ese mismo PDF (mismo nombre y tamaño, y sigue en el disco), lo reutiliza: reinstalar no duplica.
     */
    private static function conPdf(array $pasos, ?array $antes, int $empresaId, array &$r): array
    {
        $viejos = [];
        foreach ($antes ? Flujos::pasos($antes) : [] as $p) {
            if (!empty($p['archivo']['nombre'])) {
                $viejos[$p['archivo']['nombre'] . '|' . (int) $p['archivo']['bytes']] = $p['archivo'];
            }
        }
        foreach ($pasos as $k => $p) {
            if (empty($p['pdf'])) {
                continue;
            }
            $ruta = self::carpetaPdf() . '/' . basename((string) $p['pdf']);
            unset($pasos[$k]['pdf']);
            if (!is_file($ruta)) {
                $r['faltan'][] = basename($ruta);
                continue;
            }
            $bytes = (int) filesize($ruta);
            $clave = basename($ruta) . '|' . $bytes;
            if (isset($viejos[$clave]) && Archivos::ruta((string) $viejos[$clave]['ruta'])) {
                $pasos[$k]['archivo'] = $viejos[$clave];
            } else {
                $pasos[$k]['archivo'] = ['tipo' => 'documento', 'mime' => 'application/pdf', 'nombre' => basename($ruta), 'bytes' => $bytes,
                                         'ruta' => Archivos::guardarBytes((string) file_get_contents($ruta), 'application/pdf', $empresaId)];
                $viejos[$clave] = $pasos[$k]['archivo'];
            }
            $r['pdf']++;
        }
        return $pasos;
    }

    /** "Arriba tienes el PDF…" + precios de un programa por módulos (Básico $12,99 / Completo $25), en los 5 idiomas. */
    private static function precioModular(string $p, bool $dominio, string $extra = ''): array
    {
        $x = $extra === '' ? ['', '', '', '', ''] : explode('|', $extra);
        return [
            "📄 Arriba tienes el PDF con todos los planes y módulos de *$p*.\n\n• *Básico:* \$12,99 + IVA al mes, con 3 módulos a elegir (cada módulo más, \$5).\n• *Completo:* \$25 + IVA al mes, con todos los módulos y el Asistente IA.\n\n🎁 Pagando 6 meses pagas 5, y pagando el año pagas 10" . ($dominio ? ' y te regalamos tu dominio propio' : '') . ".{$x[0]}\n\nPruébalo 3 días: escribe *demo*.",
            "📄 Above is the PDF with all the plans and modules of *$p* (in Spanish).\n\n• *Basic:* \$12.99 + VAT per month, with 3 modules of your choice (each extra module, \$5).\n• *Complete:* \$25 + VAT per month, with every module and the AI Assistant.\n\n🎁 Pay 6 months and get 1 free; pay the year and get 2 free" . ($dominio ? ' plus your own domain' : '') . ".{$x[1]}\n\nTry it for 3 days: type *demo*.",
            "📄 Acima está o PDF com todos os planos e módulos do *$p* (em espanhol).\n\n• *Básico:* US\$ 12,99 + impostos por mês, com 3 módulos à escolha (cada módulo extra, US\$ 5).\n• *Completo:* US\$ 25 + impostos por mês, com todos os módulos e o Assistente de IA.\n\n🎁 Pagando 6 meses você paga 5, e pagando o ano paga 10" . ($dominio ? ' e ganha seu domínio próprio' : '') . ".{$x[2]}\n\nTeste por 3 dias: escreva *demo*.",
            "📄 Ci-dessus, le PDF avec tous les forfaits et modules de *$p* (en espagnol).\n\n• *Basique :* 12,99 \$ + TVA par mois, avec 3 modules au choix (chaque module en plus : 5 \$).\n• *Complet :* 25 \$ + TVA par mois, avec tous les modules et l'Assistant IA.\n\n🎁 6 mois payés = 1 mois offert ; l'année payée = 2 mois offerts" . ($dominio ? ' et votre nom de domaine' : '') . ".{$x[3]}\n\nEssayez-le 3 jours : écrivez *demo*.",
            "📄 Qui sopra trovi il PDF con tutti i piani e i moduli di *$p* (in spagnolo).\n\n• *Base:* 12,99 \$ + IVA al mese, con 3 moduli a scelta (ogni modulo in più, 5 \$).\n• *Completo:* 25 \$ + IVA al mese, con tutti i moduli e l'Assistente IA.\n\n🎁 Pagando 6 mesi ne paghi 5, pagando l'anno ne paghi 10" . ($dominio ? ' e ti regaliamo il tuo dominio' : '') . ".{$x[4]}\n\nProvalo per 3 giorni: scrivi *demo*.",
        ];
    }

    /** El mensaje con el enlace de la demo de un programa, en los 5 idiomas: [es, en, pt, fr, it]. */
    private static function demo(string $programa, string $enlace, string $extra = ''): array
    {
        $x = $extra === '' ? ['', '', '', '', ''] : explode('|', $extra);
        return [
            "¡Excelente! 🎉 Pide tu demo de *$programa* aquí:\n$enlace\n\n• Dura 3 días y trae todos los módulos.\n• Usa tus datos reales: los necesitamos para activar tu demo.\n• Se crea en 5 a 10 minutos y la clave te llega a tu correo.\n• Arriba te dejé el PDF con los planes y precios.{$x[0]}\n\nSi algo no te funciona, escribe *asesor*.",
            "Great! 🎉 Request your *$programa* demo here:\n$enlace\n\n• It lasts 3 days and includes every module.\n• Please use your real details: we need them to activate your demo.\n• It is ready in 5 to 10 minutes and the password is sent to your email.\n• The PDF above has the plans and prices (in Spanish).{$x[1]}\n\nIf anything goes wrong, type *agent*.",
            "Ótimo! 🎉 Peça sua demonstração do *$programa* aqui:\n$enlace\n\n• Dura 3 dias e traz todos os módulos.\n• Use seus dados reais: precisamos deles para ativar sua demonstração.\n• Fica pronta em 5 a 10 minutos e a senha chega no seu e-mail.\n• Acima deixei o PDF com os planos e preços (em espanhol).{$x[2]}\n\nSe algo não funcionar, escreva *atendente*.",
            "Parfait ! 🎉 Demandez votre démo de *$programa* ici :\n$enlace\n\n• Elle dure 3 jours et inclut tous les modules.\n• Utilisez vos vraies coordonnées : nous en avons besoin pour activer votre démo.\n• Elle est prête en 5 à 10 minutes et le mot de passe arrive par e-mail.\n• Le PDF ci-dessus contient les forfaits et les prix (en espagnol).{$x[3]}\n\nEn cas de souci, écrivez *conseiller*.",
            "Ottimo! 🎉 Richiedi la demo di *$programa* qui:\n$enlace\n\n• Dura 3 giorni e include tutti i moduli.\n• Usa i tuoi dati reali: ci servono per attivare la demo.\n• È pronta in 5-10 minuti e la password arriva alla tua email.\n• Qui sopra trovi il PDF con piani e prezzi (in spagnolo).{$x[4]}\n\nSe qualcosa non funziona, scrivi *operatore*.",
        ];
    }

    /** (24 nov 2026) Qué trae la Tienda de gráficos para vMix y cuánto cuesta, en los 5 idiomas: [es, en, pt, fr, it]. */
    private static function tiendaVmix(): array
    {
        $u = 'https://tienda.tukansoftware.com';
        return [
            "🎬 *Gráficos para vMix* de la Tienda Tukán\n\n• 8 estilos y 14 deportes (fútbol, futsal, vóley, ecuavóley, básquet, tenis, béisbol, boxeo y más).\n• Marcador, reloj, alineaciones, cambios, avisos, tabla de posiciones y más.\n• Diseñador fácil para poner tus equipos, colores y escudos.\n• Panel listo (*UTC Edición QF*), transiciones y manual en PDF.\n• Teclas para Ulanzi D200H o Elgato Stream Deck (una incluida).\n\n💳 *¿Cuánto cuesta?* Cada *estilo* vale *USD 12 + IVA* y es para *un deporte* (por ejemplo, Estilo Copa · Fútbol). Pago único, con 6 meses de soporte.\n• Los 8 estilos de un deporte: pagas 7 (\$84 + IVA), 1 va de regalo.\n• 1 estilo para los 14 deportes: pagas 12 (\$144 + IVA), 2 van de regalo.\nCon la tarjeta de socio, por cada 5 que compras el siguiente va de regalo.\nNecesitas vMix en Windows.\n\n🎥 También: *títulos para OBS* (USD 10 + IVA) y *cintillos* (USD 6.50 + IVA). Escribe *OBS*.\n\nMira los videos y compra aquí:\n$u\n\nSi tienes otra duda, escribe *asesor*.",
            "🎬 *vMix graphics* from the Tukán Store\n\n• 8 styles and 14 sports (football, futsal, volleyball, basketball, tennis, baseball, boxing and more).\n• Scoreboard, clock, line-ups, substitutions, alerts, league table and more.\n• An easy Designer for your teams, colors and crests.\n• Ready-made panel (*UTC Edición QF*), transitions and a PDF manual.\n• Keys for Ulanzi D200H or Elgato Stream Deck (one included).\n\n💳 *How much is it?* Each *style* costs *USD 12 + VAT* and is for *one sport* (for example, Copa style · Football). One-time payment, with 6 months of support.\n• All 8 styles for one sport: you pay 7 (\$84 + VAT), 1 is on us.\n• 1 style for all 14 sports: you pay 12 (\$144 + VAT), 2 are on us.\nWith the member card, for every 5 you buy the next one is on us.\nYou need vMix on Windows. The store is in Spanish.\n\n🎥 Also: *OBS titles* (USD 10 + VAT) and *lower thirds* (USD 6.50 + VAT). Type *OBS*.\n\nVideos and store:\n$u\n\nAny other question? Type *agent*.",
            "🎬 *Gráficos para vMix* da Loja Tukán\n\n• 8 estilos e 14 esportes (futebol, futsal, vôlei, basquete, tênis, beisebol, boxe e mais).\n• Placar, cronômetro, escalações, substituições, avisos, tabela e mais.\n• Designer fácil para seus times, cores e escudos.\n• Painel pronto (*UTC Edición QF*), transições e manual em PDF.\n• Teclas para Ulanzi D200H ou Elgato Stream Deck (uma incluída).\n\n💳 *Quanto custa?* Cada *estilo* custa *US\$ 12 + impostos* e é para *um esporte* (por exemplo, Estilo Copa · Futebol). Pagamento único, com 6 meses de suporte.\n• Os 8 estilos de um esporte: você paga 7 (US\$ 84 + impostos), 1 é por nossa conta.\n• 1 estilo para os 14 esportes: você paga 12 (US\$ 144 + impostos), 2 são por nossa conta.\nCartão de sócio: a cada 5 compras, a próxima é por nossa conta.\nPrecisa do vMix no Windows. Loja em espanhol.\n\n🎥 Também: *títulos para OBS* (US\$ 10) e *tarjas* (US\$ 6,50), + impostos. Escreva *OBS*.\n\nVídeos e loja:\n$u\n\nOutra dúvida? Escreva *atendente*.",
            "🎬 *Habillages pour vMix* de la Boutique Tukán\n\n• 8 styles et 14 sports (football, futsal, volley, basket, tennis, baseball, boxe et plus).\n• Score, chrono, compositions, changements, alertes, classement et plus.\n• Designer simple pour vos équipes, couleurs et écussons.\n• Panneau prêt (*UTC Edición QF*), transitions et manuel PDF.\n• Touches pour Ulanzi D200H ou Elgato Stream Deck (une incluse).\n\n💳 *Combien ça coûte ?* Chaque *style* coûte *12 \$ + TVA* et sert pour *un sport* (par exemple, style Copa · Football). Paiement unique, 6 mois d'assistance.\n• Les 8 styles d'un sport : vous en payez 7 (84 \$ + TVA), 1 est offert.\n• 1 style pour les 14 sports : vous en payez 12 (144 \$ + TVA), 2 sont offerts.\nCarte de membre : tous les 5 achats, le suivant est offert.\nIl faut vMix sous Windows. Boutique en espagnol.\n\n🎥 Aussi : *titres OBS* (10 \$ + TVA) et *bandeaux* (6,50 \$ + TVA). Écrivez *OBS*.\n\nVidéos et boutique :\n$u\n\nUne autre question ? Écrivez *conseiller*.",
            "🎬 *Grafiche per vMix* del Negozio Tukán\n\n• 8 stili e 14 sport (calcio, calcio a 5, pallavolo, basket, tennis, baseball, boxe e altro).\n• Tabellone, cronometro, formazioni, sostituzioni, avvisi, classifica e altro.\n• Designer facile per squadre, colori e stemmi.\n• Pannello pronto (*UTC Edición QF*), transizioni e manuale PDF.\n• Tasti per Ulanzi D200H o Elgato Stream Deck (uno incluso).\n\n💳 *Quanto costa?* Ogni *stile* costa *12 \$ + IVA* e vale per *uno sport* (per esempio, stile Copa · Calcio). Pagamento unico, con 6 mesi di assistenza.\n• Gli 8 stili di uno sport: ne paghi 7 (84 \$ + IVA), 1 è in regalo.\n• 1 stile per i 14 sport: ne paghi 12 (144 \$ + IVA), 2 sono in regalo.\nCon la tessera socio, ogni 5 acquisti il successivo è in regalo.\nServe vMix su Windows. Il negozio è in spagnolo.\n\n🎥 Anche: *titoli per OBS* (10 \$ + IVA) e *sottopancia* (6,50 \$ + IVA). Scrivi *OBS*.\n\nVideo e negozio:\n$u\n\nAltre domande? Scrivi *operatore*.",
        ];
    }

    /** (15 dic 2026) Títulos QF para OBS y cintillos para vMix de la Tienda Tukán, en los 5 idiomas: [es, en, pt, fr, it]. */
    private static function tiendaObsCintillos(): array
    {
        $u = 'https://tienda.tukansoftware.com';
        return [
            "🎥 *Títulos QF para OBS*\n• Los mismos 8 estilos y 14 deportes, para OBS Studio.\n• Una capa (Fuente de navegador) y un panel en español para el marcador y todos los títulos. Funciona sin internet y también lo manejas desde el celular.\n• *USD 10 + IVA* por estilo y deporte, pago único. No trae Diseñador ni UTC.\n\n📰 *Cintillos para vMix*\n• Juegos de 5 cintillos animados: Navidad, Año Nuevo, Noticias, Encuestas, Redes sociales y Halloween.\n• Cambias los textos desde vMix.\n• *USD 6.50 + IVA* cada juego, pago único.\n\nMíralos y compra aquí:\n$u\n\nSi tienes otra duda, escribe *asesor*.",
            "🎥 *QF titles for OBS*\n• The same 8 styles and 14 sports, for OBS Studio.\n• An overlay (Browser source) and a panel (in Spanish) for the scoreboard and all the titles. Works offline and you can also run it from your phone.\n• *USD 10 + VAT* per style and sport, one-time payment. No Designer or UTC.\n\n📰 *Lower thirds for vMix*\n• Sets of 5 animated lower thirds: Christmas, New Year, News, Polls, Social media and Halloween.\n• You edit the texts in vMix.\n• *USD 6.50 + VAT* per set, one-time payment.\n\nSee them and buy here:\n$u\n\nAny other question? Type *agent*.",
            "🎥 *Títulos QF para OBS*\n• Os mesmos 8 estilos e 14 esportes, para OBS Studio.\n• Uma camada (Fonte de navegador) e um painel (em espanhol) para o placar e todos os títulos. Funciona sem internet e também pelo celular.\n• *US\$ 10 + impostos* por estilo e esporte, pagamento único. Sem Designer nem UTC.\n\n📰 *Tarjas para vMix*\n• Kits de 5 tarjas animadas: Natal, Ano Novo, Notícias, Enquetes, Redes sociais e Halloween.\n• Você edita os textos no vMix.\n• *US\$ 6,50 + impostos* cada kit, pagamento único.\n\nVeja e compre aqui:\n$u\n\nOutra dúvida? Escreva *atendente*.",
            "🎥 *Titres QF pour OBS*\n• Les mêmes 8 styles et 14 sports, pour OBS Studio.\n• Un calque (Source navigateur) et un panneau (en espagnol) pour le score et tous les titres. Fonctionne sans internet et aussi depuis le téléphone.\n• *10 \$ + TVA* par style et sport, paiement unique. Sans Designer ni UTC.\n\n📰 *Bandeaux pour vMix*\n• Lots de 5 bandeaux animés : Noël, Nouvel An, Infos, Sondages, Réseaux sociaux et Halloween.\n• Vous modifiez les textes dans vMix.\n• *6,50 \$ + TVA* le lot, paiement unique.\n\nVoyez-les et achetez ici :\n$u\n\nUne autre question ? Écrivez *conseiller*.",
            "🎥 *Titoli QF per OBS*\n• Gli stessi 8 stili e 14 sport, per OBS Studio.\n• Un livello (Sorgente browser) e un pannello (in spagnolo) per il tabellone e tutti i titoli. Funziona senza internet e anche dal cellulare.\n• *10 \$ + IVA* per stile e sport, pagamento unico. Senza Designer né UTC.\n\n📰 *Sottopancia per vMix*\n• Set di 5 sottopancia animati: Natale, Capodanno, Notizie, Sondaggi, Social e Halloween.\n• Modifichi i testi in vMix.\n• *6,50 \$ + IVA* ogni set, pagamento unico.\n\nGuardali e acquista qui:\n$u\n\nAltre domande? Scrivi *operatore*.",
        ];
    }

    /** Todos los chatbots. Cada texto: [es, en, pt, fr, it]. */
    public static function definiciones(): array
    {
        $D = [];

        // ============================================================ 1. PEDIR DEMO
        $tusalon = self::demo('TuSalón', 'https://tusalon.tukanec.com/?r=registro');
        $tuspa = self::demo('TuSpa', 'https://tuspa.tukanec.com/?r=registro');
        $tugroomer = self::demo('TuGroomer', 'https://tugroomer.tukanec.com/?r=registro');
        $tuguarderia = self::demo('TuGuardería Canina', 'https://tuguarderia.tukanec.com/pedir_demo.php');
        $tulavadora = self::demo('TuLavadora', 'https://tulavadora.tukanec.com/?r=registro');
        $tumecanica = self::demo('TuMecánica', 'https://tumecanica.tukanec.com/?r=registro');
        $tuevento = self::demo('TuEvento', 'https://tuevento.tukanec.com/?r=registro');
        $tuplanner = self::demo('TuPlanner', 'https://tuplanner.tukanec.com/?r=registro');
        $tuhospedaje = self::demo('TuHospedaje', 'https://tuhospedaje.tukanec.com/?r=registro');
        $tudron = [   // (23 nov 2026) TuDron NO tiene demo (decisión del 10 nov): tiene el Plan Inicial sin costo
            "🚁 *TuDron* no tiene demo: empiezas *sin costo* con el Plan Inicial (1 dron, 1 piloto, hasta 20 vuelos, sin vencimiento). Arriba tienes el PDF con los planes.\n\nRegístrate aquí: https://tudron.tukanec.com/?r=registro\n\nSi algo no te funciona, escribe *asesor*.",
            "🚁 *TuDron* has no demo: you start at *no cost* with the Starter Plan (1 drone, 1 pilot, up to 20 flights, no expiry). The PDF above has the plans (in Spanish).\n\nSign up here: https://tudron.tukanec.com/?r=registro\n\nIf anything goes wrong, type *agent*.",
            "🚁 O *TuDron* não tem demonstração: você começa *sem custo* com o Plano Inicial (1 drone, 1 piloto, até 20 voos, sem vencimento). Acima está o PDF com os planos (em espanhol).\n\nCadastre-se aqui: https://tudron.tukanec.com/?r=registro\n\nSe algo não funcionar, escreva *atendente*.",
            "🚁 *TuDron* n'a pas de démo : vous commencez *sans frais* avec le Plan Initial (1 drone, 1 pilote, jusqu'à 20 vols, sans expiration). Le PDF ci-dessus contient les forfaits (en espagnol).\n\nInscrivez-vous ici : https://tudron.tukanec.com/?r=registro\n\nEn cas de souci, écrivez *conseiller*.",
            "🚁 *TuDron* non ha una demo: inizi *senza costi* con il Piano Iniziale (1 drone, 1 pilota, fino a 20 voli, senza scadenza). Qui sopra trovi il PDF con i piani (in spagnolo).\n\nRegistrati qui: https://tudron.tukanec.com/?r=registro\n\nSe qualcosa non funziona, scrivi *operatore*.",
        ];

        $elige = [
            'es' => '¿Cuál programa quieres probar?', 'en' => 'Which program would you like to try?', 'pt' => 'Qual programa você quer testar?',
            'fr' => 'Quel programme voulez-vous essayer ?', 'it' => 'Quale programma vuoi provare?',
        ];
        $pasos = [
            ['id' => 'p1', 'tipo' => 'botones', 'texto' => "¡Hola! 👋 Con gusto te preparamos una *demo de 3 días* con todos los módulos.\n\n¿Qué tipo de negocio tienes?",
             'opciones' => [['Belleza y spa', 'p2'], ['Mascotas', 'p3'], ['Autos', 'p4'], ['Eventos y hoteles', 'p5'], ['Deportes y academias', 'p6'],
                            ['Drones', 'p17'], ['WhatsApp de mi negocio', 'p18'], ['Otro negocio', 'p19']]],
            ['id' => 'p2', 'tipo' => 'botones', 'texto' => "*TuSalón*: peluquerías y barberías.\n*TuSpa*: spas, masajes y tratamientos.\n\n" . $elige['es'],
             'opciones' => [['TuSalón', 'p7'], ['TuSpa', 'p8']]],
            ['id' => 'p3', 'tipo' => 'botones', 'texto' => "*TuGroomer*: peluquería y spa de mascotas.\n*TuGuardería Canina*: guarderías y hoteles de perros.\n\n" . $elige['es'],
             'opciones' => [['TuGroomer', 'p9'], ['TuGuardería Canina', 'p10']]],
            ['id' => 'p4', 'tipo' => 'botones', 'texto' => "*TuLavadora*: lavadoras y lubricadoras de autos.\n*TuMecánica*: mecánicas y talleres.\n\n" . $elige['es'],
             'opciones' => [['TuLavadora', 'p11'], ['TuMecánica', 'p12']]],
            ['id' => 'p5', 'tipo' => 'botones', 'texto' => "*TuEvento*: salones de eventos, quintas y haciendas.\n*TuPlanner*: wedding planners y organizadores de eventos.\n*TuHospedaje*: hoteles, hostales y hosterías.\n\n" . $elige['es'],
             'opciones' => [['TuEvento', 'p13'], ['TuPlanner', 'p14'], ['TuHospedaje', 'p15']]],
            ['id' => 'p6', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p16', 'etiqueta' => 'demo deportes', 'etapa' => 'interesado',
             'texto' => "⚽ *TuVocalía* es para ligas, campeonatos y escuelas deportivas, y *TuAcademia* para academias de baile, música y natación. Su demo la prepara una persona del equipo.\n\nCuéntanos en un mensaje: el *nombre* de tu liga, escuela o academia, la *ciudad* y el *deporte o disciplina*."],
            ['id' => 'p7', 'tipo' => 'fin', 'pdf' => 'Tukan_TuSalon_Planes_y_Precios.pdf', 'texto' => $tusalon[0], 'etiqueta' => 'demo tusalon', 'etapa' => 'interesado'],
            ['id' => 'p8', 'tipo' => 'fin', 'pdf' => 'Tukan_TuSpa_Planes_y_Precios.pdf', 'texto' => $tuspa[0], 'etiqueta' => 'demo tuspa', 'etapa' => 'interesado'],
            ['id' => 'p9', 'tipo' => 'fin', 'pdf' => 'Tukan_TuGroomer_Planes_y_Precios.pdf', 'texto' => $tugroomer[0], 'etiqueta' => 'demo tugroomer', 'etapa' => 'interesado'],
            ['id' => 'p10', 'tipo' => 'fin', 'pdf' => 'Tukan_TuGuarderia_Canina_Planes_y_Precios.pdf', 'texto' => $tuguarderia[0], 'etiqueta' => 'demo tuguarderia', 'etapa' => 'interesado'],
            ['id' => 'p11', 'tipo' => 'fin', 'pdf' => 'Tukan_TuLavadora_Planes_y_Precios.pdf', 'texto' => $tulavadora[0], 'etiqueta' => 'demo tulavadora', 'etapa' => 'interesado'],
            ['id' => 'p12', 'tipo' => 'fin', 'pdf' => 'Tukan_TuMecanica_Planes_y_Precios.pdf', 'texto' => $tumecanica[0], 'etiqueta' => 'demo tumecanica', 'etapa' => 'interesado'],
            ['id' => 'p13', 'tipo' => 'fin', 'pdf' => 'Tukan_TuEvento_Planes_y_Precios.pdf', 'texto' => $tuevento[0], 'etiqueta' => 'demo tuevento', 'etapa' => 'interesado'],
            ['id' => 'p14', 'tipo' => 'fin', 'pdf' => 'Tukan_TuPlanner_Planes_y_Precios.pdf', 'texto' => $tuplanner[0], 'etiqueta' => 'demo tuplanner', 'etapa' => 'interesado'],
            ['id' => 'p15', 'tipo' => 'fin', 'pdf' => 'Tukan_TuHospedaje_Planes_y_Precios.pdf', 'texto' => $tuhospedaje[0], 'etiqueta' => 'demo tuhospedaje', 'etapa' => 'interesado'],
            ['id' => 'p16', 'tipo' => 'persona', 'texto' => '¡Gracias! 🙌 En un momento te atiende una persona del equipo para preparar tu demo.'],
            ['id' => 'p17', 'tipo' => 'fin', 'pdf' => 'Tukan_TuDron_Planes_y_Precios.pdf', 'texto' => $tudron[0], 'etiqueta' => 'interesado tudron', 'etapa' => 'interesado'],
            ['id' => 'p18', 'tipo' => 'persona', 'pdf' => 'Tukan_WhatsApp_Tukan_Planes_y_Precios.pdf', 'etiqueta' => 'interesado whatsapp tukan', 'etapa' => 'interesado',
             'texto' => "📲 *WhatsApp Tukán* no tiene demo, porque se conecta al WhatsApp Business de *tu propio número*: bandeja para todo tu equipo, chatbots, campañas, catálogo y pedidos. Arriba tienes el PDF con los planes.\n\nEn un momento una persona del equipo te explica cómo funciona y te ayuda a conectarlo."],
            ['id' => 'p19', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p20', 'etiqueta' => 'demo otro', 'etapa' => 'interesado',
             'texto' => 'Cuéntanos qué tipo de negocio tienes y qué te gustaría controlar, y te recomendamos el programa ideal.'],
            ['id' => 'p20', 'tipo' => 'persona', 'texto' => '¡Gracias! 🙌 En un momento te atiende una persona del equipo.'],
        ];
        $tr = [
            'en' => ['palabras' => 'trial, free trial, request a demo, try it', 'pasos' => [
                'p1' => ['texto' => "Hi! 👋 We'll gladly set up a *3-day demo* with every module for you.\n\nWhat kind of business do you have?",
                         'opciones' => ['Beauty and spa', 'Pets', 'Cars', 'Events and hotels', 'Sports and academies', 'Drones', 'WhatsApp for business', 'Other business']],
                'p2' => ['texto' => "*TuSalón*: hair salons and barbershops.\n*TuSpa*: spas, massages and treatments.\n\n" . $elige['en'], 'opciones' => ['TuSalón', 'TuSpa']],
                'p3' => ['texto' => "*TuGroomer*: pet grooming and spa.\n*TuGuardería Canina*: dog daycares and dog hotels.\n\n" . $elige['en'], 'opciones' => ['TuGroomer', 'TuGuardería Canina']],
                'p4' => ['texto' => "*TuLavadora*: car washes and lube shops.\n*TuMecánica*: mechanics and auto repair shops.\n\n" . $elige['en'], 'opciones' => ['TuLavadora', 'TuMecánica']],
                'p5' => ['texto' => "*TuEvento*: event venues and estates.\n*TuPlanner*: wedding planners and event organizers.\n*TuHospedaje*: hotels, hostels and inns.\n\n" . $elige['en'], 'opciones' => ['TuEvento', 'TuPlanner', 'TuHospedaje']],
                'p6' => ['texto' => "⚽ *TuVocalía* is for leagues, tournaments and sports schools, and *TuAcademia* for dance, music and swimming academies. A team member prepares their demo.\n\nTell us in one message: the *name* of your league, school or academy, the *city* and the *sport or discipline*."],
                'p7' => ['texto' => $tusalon[1]], 'p8' => ['texto' => $tuspa[1]], 'p9' => ['texto' => $tugroomer[1]], 'p10' => ['texto' => $tuguarderia[1]],
                'p11' => ['texto' => $tulavadora[1]], 'p12' => ['texto' => $tumecanica[1]], 'p13' => ['texto' => $tuevento[1]], 'p14' => ['texto' => $tuplanner[1]],
                'p15' => ['texto' => $tuhospedaje[1]], 'p17' => ['texto' => $tudron[1]],
                'p16' => ['texto' => 'Thank you! 🙌 Someone from our team will be with you shortly to prepare your demo.'],
                'p18' => ['texto' => "📲 *WhatsApp Tukán* has no demo, because it connects to the WhatsApp Business of *your own number*: one inbox for your whole team, chatbots, campaigns, catalog and orders. The PDF above has the plans (in Spanish).\n\nSomeone from our team will explain how it works and help you connect it shortly."],
                'p19' => ['texto' => 'Tell us what kind of business you have and what you would like to manage, and we will recommend the right program.'],
                'p20' => ['texto' => 'Thank you! 🙌 Someone from our team will be with you shortly.'],
            ]],
            'pt' => ['palabras' => 'demonstracao, teste, quero testar, pedir demonstracao', 'pasos' => [
                'p1' => ['texto' => "Olá! 👋 Preparamos com prazer uma *demonstração de 3 dias* com todos os módulos.\n\nQue tipo de negócio você tem?",
                         'opciones' => ['Beleza e spa', 'Pets', 'Carros', 'Eventos e hotéis', 'Esportes e academias', 'Drones', 'WhatsApp do negócio', 'Outro negócio']],
                'p2' => ['texto' => "*TuSalón*: salões de beleza e barbearias.\n*TuSpa*: spas, massagens e tratamentos.\n\n" . $elige['pt'], 'opciones' => ['TuSalón', 'TuSpa']],
                'p3' => ['texto' => "*TuGroomer*: banho e tosa de pets.\n*TuGuardería Canina*: creches e hotéis para cães.\n\n" . $elige['pt'], 'opciones' => ['TuGroomer', 'TuGuardería Canina']],
                'p4' => ['texto' => "*TuLavadora*: lava-rápidos e troca de óleo.\n*TuMecánica*: oficinas mecânicas.\n\n" . $elige['pt'], 'opciones' => ['TuLavadora', 'TuMecánica']],
                'p5' => ['texto' => "*TuEvento*: salões de festas e chácaras.\n*TuPlanner*: wedding planners e organizadores de eventos.\n*TuHospedaje*: hotéis, hostels e pousadas.\n\n" . $elige['pt'], 'opciones' => ['TuEvento', 'TuPlanner', 'TuHospedaje']],
                'p6' => ['texto' => "⚽ *TuVocalía* é para ligas, campeonatos e escolinhas esportivas, e *TuAcademia* para academias de dança, música e natação. A demonstração é preparada por uma pessoa da equipe.\n\nConte em uma mensagem: o *nome* da sua liga, escola ou academia, a *cidade* e o *esporte ou modalidade*."],
                'p7' => ['texto' => $tusalon[2]], 'p8' => ['texto' => $tuspa[2]], 'p9' => ['texto' => $tugroomer[2]], 'p10' => ['texto' => $tuguarderia[2]],
                'p11' => ['texto' => $tulavadora[2]], 'p12' => ['texto' => $tumecanica[2]], 'p13' => ['texto' => $tuevento[2]], 'p14' => ['texto' => $tuplanner[2]],
                'p15' => ['texto' => $tuhospedaje[2]], 'p17' => ['texto' => $tudron[2]],
                'p16' => ['texto' => 'Obrigado! 🙌 Em instantes uma pessoa da equipe vai te atender para preparar sua demonstração.'],
                'p18' => ['texto' => "📲 O *WhatsApp Tukán* não tem demonstração, porque se conecta ao WhatsApp Business do *seu próprio número*: uma caixa de entrada para toda a equipe, chatbots, campanhas, catálogo e pedidos. Acima está o PDF com os planos (em espanhol).\n\nEm instantes uma pessoa da equipe explica como funciona e te ajuda a conectar."],
                'p19' => ['texto' => 'Conte que tipo de negócio você tem e o que gostaria de controlar, e indicamos o programa ideal.'],
                'p20' => ['texto' => 'Obrigado! 🙌 Em instantes uma pessoa da equipe vai te atender.'],
            ]],
            'fr' => ['palabras' => 'essai, demonstration, essayer, demander une demo', 'pasos' => [
                'p1' => ['texto' => "Bonjour ! 👋 Nous vous préparons volontiers une *démo de 3 jours* avec tous les modules.\n\nQuel type d'entreprise avez-vous ?",
                         'opciones' => ['Beauté et spa', 'Animaux', 'Voitures', 'Événements et hôtels', 'Sports et académies', 'Drones', 'WhatsApp entreprise', 'Autre activité']],
                'p2' => ['texto' => "*TuSalón* : salons de coiffure et barbiers.\n*TuSpa* : spas, massages et soins.\n\n" . $elige['fr'], 'opciones' => ['TuSalón', 'TuSpa']],
                'p3' => ['texto' => "*TuGroomer* : toilettage et spa pour animaux.\n*TuGuardería Canina* : garderies et pensions pour chiens.\n\n" . $elige['fr'], 'opciones' => ['TuGroomer', 'TuGuardería Canina']],
                'p4' => ['texto' => "*TuLavadora* : stations de lavage et vidange.\n*TuMecánica* : garages et ateliers mécaniques.\n\n" . $elige['fr'], 'opciones' => ['TuLavadora', 'TuMecánica']],
                'p5' => ['texto' => "*TuEvento* : salles de réception et domaines.\n*TuPlanner* : wedding planners et organisateurs d'événements.\n*TuHospedaje* : hôtels, auberges et maisons d'hôtes.\n\n" . $elige['fr'], 'opciones' => ['TuEvento', 'TuPlanner', 'TuHospedaje']],
                'p6' => ['texto' => "⚽ *TuVocalía* est pour les ligues, tournois et écoles de sport, et *TuAcademia* pour les académies de danse, musique et natation. Leur démo est préparée par un membre de l'équipe.\n\nIndiquez-nous en un message : le *nom* de votre ligue, école ou académie, la *ville* et le *sport ou la discipline*."],
                'p7' => ['texto' => $tusalon[3]], 'p8' => ['texto' => $tuspa[3]], 'p9' => ['texto' => $tugroomer[3]], 'p10' => ['texto' => $tuguarderia[3]],
                'p11' => ['texto' => $tulavadora[3]], 'p12' => ['texto' => $tumecanica[3]], 'p13' => ['texto' => $tuevento[3]], 'p14' => ['texto' => $tuplanner[3]],
                'p15' => ['texto' => $tuhospedaje[3]], 'p17' => ['texto' => $tudron[3]],
                'p16' => ['texto' => "Merci ! 🙌 Un membre de l'équipe va vous répondre dans un instant pour préparer votre démo."],
                'p18' => ['texto' => "📲 *WhatsApp Tukán* n'a pas de démo, car il se connecte au WhatsApp Business de *votre propre numéro* : une boîte de réception pour toute l'équipe, chatbots, campagnes, catalogue et commandes. Le PDF ci-dessus contient les forfaits (en espagnol).\n\nUn membre de l'équipe va vous expliquer son fonctionnement et vous aider à le connecter."],
                'p19' => ['texto' => "Dites-nous quel type d'entreprise vous avez et ce que vous souhaitez gérer, et nous vous conseillerons le bon programme."],
                'p20' => ['texto' => "Merci ! 🙌 Un membre de l'équipe va vous répondre dans un instant."],
            ]],
            'it' => ['palabras' => 'prova, dimostrazione, provare, richiedere una demo', 'pasos' => [
                'p1' => ['texto' => "Ciao! 👋 Ti prepariamo volentieri una *demo di 3 giorni* con tutti i moduli.\n\nChe tipo di attività hai?",
                         'opciones' => ['Bellezza e spa', 'Animali', 'Auto', 'Eventi e hotel', 'Sport e accademie', 'Droni', 'WhatsApp aziendale', 'Altra attività']],
                'p2' => ['texto' => "*TuSalón*: parrucchieri e barbieri.\n*TuSpa*: spa, massaggi e trattamenti.\n\n" . $elige['it'], 'opciones' => ['TuSalón', 'TuSpa']],
                'p3' => ['texto' => "*TuGroomer*: toelettatura e spa per animali.\n*TuGuardería Canina*: asili e pensioni per cani.\n\n" . $elige['it'], 'opciones' => ['TuGroomer', 'TuGuardería Canina']],
                'p4' => ['texto' => "*TuLavadora*: autolavaggi e cambio olio.\n*TuMecánica*: officine meccaniche.\n\n" . $elige['it'], 'opciones' => ['TuLavadora', 'TuMecánica']],
                'p5' => ['texto' => "*TuEvento*: sale ricevimenti e tenute.\n*TuPlanner*: wedding planner e organizzatori di eventi.\n*TuHospedaje*: hotel, ostelli e agriturismi.\n\n" . $elige['it'], 'opciones' => ['TuEvento', 'TuPlanner', 'TuHospedaje']],
                'p6' => ['texto' => "⚽ *TuVocalía* è per leghe, tornei e scuole sportive, e *TuAcademia* per accademie di danza, musica e nuoto. La demo la prepara una persona del team.\n\nScrivici in un messaggio: il *nome* della tua lega, scuola o accademia, la *città* e lo *sport o disciplina*."],
                'p7' => ['texto' => $tusalon[4]], 'p8' => ['texto' => $tuspa[4]], 'p9' => ['texto' => $tugroomer[4]], 'p10' => ['texto' => $tuguarderia[4]],
                'p11' => ['texto' => $tulavadora[4]], 'p12' => ['texto' => $tumecanica[4]], 'p13' => ['texto' => $tuevento[4]], 'p14' => ['texto' => $tuplanner[4]],
                'p15' => ['texto' => $tuhospedaje[4]], 'p17' => ['texto' => $tudron[4]],
                'p16' => ['texto' => 'Grazie! 🙌 Tra un momento una persona del team ti risponde per preparare la tua demo.'],
                'p18' => ['texto' => "📲 *WhatsApp Tukán* non ha una demo, perché si collega al WhatsApp Business del *tuo numero*: una casella per tutto il team, chatbot, campagne, catalogo e ordini. Qui sopra trovi il PDF con i piani (in spagnolo).\n\nTra un momento una persona del team ti spiega come funziona e ti aiuta a collegarlo."],
                'p19' => ['texto' => 'Raccontaci che tipo di attività hai e cosa vorresti gestire, e ti consigliamo il programma giusto.'],
                'p20' => ['texto' => 'Grazie! 🙌 Tra un momento una persona del team ti risponde.'],
            ]],
        ];
        // (9 dic 2026, pedido de Dimitry) Programas que no estaban en el menú de la demo: se llega a ellos directo cuando el mensaje
        // ya dice el programa o el negocio («quiero una demo de TuVeterinaria para mi veterinaria»). Su demo la prepara una persona:
        // se dice qué es el programa (con su ficha si hay), se piden nombre del negocio y ciudad (p21) y pasa a una persona (p16).
        $persona = [   // programa => [ficha o '', etiqueta, [es, en, pt, fr, it]]
            'p22' => ['Ficha_TuGym.pdf', 'demo tugym', ['💪 *TuGym* es para gimnasios, crossfit y estudios de yoga, pilates o artes marciales: socios, membresías, asistencia con QR, clases y cobros.', '💪 *TuGym* is for gyms, crossfit boxes and yoga, pilates or martial arts studios: members, memberships, QR check-in, classes and payments.', '💪 O *TuGym* é para academias, crossfit e estúdios de yoga, pilates ou artes marciais: alunos, planos, presença com QR, aulas e cobranças.', '💪 *TuGym* est pour les salles de sport, le crossfit et les studios de yoga, pilates ou arts martiaux : membres, abonnements, présence par QR, cours et paiements.', '💪 *TuGym* è per palestre, crossfit e studi di yoga, pilates o arti marziali: iscritti, abbonamenti, presenze con QR, lezioni e pagamenti.']],
            'p23' => ['Ficha_TuConsultorio.pdf', 'demo tuconsultorio', ['🩺 *TuConsultorio* es para consultorios y clínicas: agenda, historia clínica, recetas, recordatorios por WhatsApp y cobros.', '🩺 *TuConsultorio* is for medical offices and clinics: appointments, medical records, prescriptions, WhatsApp reminders and payments.', '🩺 O *TuConsultorio* é para consultórios e clínicas: agenda, prontuário, receitas, lembretes por WhatsApp e cobranças.', '🩺 *TuConsultorio* est pour les cabinets médicaux et les cliniques : agenda, dossier médical, ordonnances, rappels WhatsApp et paiements.', '🩺 *TuConsultorio* è per studi medici e cliniche: agenda, cartella clinica, ricette, promemoria WhatsApp e pagamenti.']],
            'p24' => ['Ficha_TuCondominio.pdf', 'demo tucondominio', ['🏢 *TuCondominio* es para conjuntos, condominios, urbanizaciones y edificios: alícuotas, pagos, reservas de áreas comunes, comunicados y garita.', '🏢 *TuCondominio* is for residential complexes, condos and buildings: HOA fees, payments, amenity bookings, notices and gatehouse.', '🏢 O *TuCondominio* é para condomínios e edifícios: taxas, pagamentos, reservas de áreas comuns, comunicados e portaria.', '🏢 *TuCondominio* est pour les résidences, copropriétés et immeubles : charges, paiements, réservations des espaces communs, annonces et loge.', '🏢 *TuCondominio* è per condomini, complessi residenziali ed edifici: quote, pagamenti, prenotazioni delle aree comuni, comunicazioni e portineria.']],
            'p25' => ['Ficha_Flota_Tukan.pdf', 'demo flota tukan', ['🚚 *Flota Tukán* controla la gasolina, los gastos y el mantenimiento de tus vehículos, con avisos antes de cada vencimiento.', '🚚 *Flota Tukán* tracks the fuel, expenses and maintenance of your vehicles, with alerts before every due date.', '🚚 O *Flota Tukán* controla o combustível, os gastos e a manutenção dos seus veículos, com avisos antes de cada vencimento.', "🚚 *Flota Tukán* suit le carburant, les dépenses et l'entretien de vos véhicules, avec des alertes avant chaque échéance.", '🚚 *Flota Tukán* controlla carburante, spese e manutenzione dei tuoi veicoli, con avvisi prima di ogni scadenza.']],
            'p26' => ['', 'demo tuveterinaria', ['🐾 *TuVeterinaria* es para veterinarias y clínicas veterinarias: historia clínica, vacunas con carnet, cirugías, hospitalización, peluquería, hospedaje e inventario.', '🐾 *TuVeterinaria* is for veterinary clinics: medical records, vaccination cards, surgeries, hospitalization, grooming, boarding and inventory.', '🐾 O *TuVeterinaria* é para clínicas veterinárias: prontuário, carteira de vacinação, cirurgias, internação, banho e tosa, hospedagem e estoque.', '🐾 *TuVeterinaria* est pour les cliniques vétérinaires : dossier médical, carnet de vaccination, chirurgies, hospitalisation, toilettage, pension et stock.', '🐾 *TuVeterinaria* è per cliniche veterinarie: cartella clinica, libretto vaccinale, interventi, ricoveri, toelettatura, pensione e magazzino.']],
            'p27' => ['', 'demo tuconsultorio dental', ['🦷 *TuConsultorio Dental* es para dentistas y clínicas dentales: odontograma, periodontograma, ortodoncia, planes de tratamiento, radiografías y agenda.', '🦷 *TuConsultorio Dental* is for dentists and dental clinics: dental chart, periodontal chart, orthodontics, treatment plans, X-rays and appointments.', '🦷 O *TuConsultorio Dental* é para dentistas e clínicas odontológicas: odontograma, periograma, ortodontia, planos de tratamento, radiografias e agenda.', '🦷 *TuConsultorio Dental* est pour les dentistes et cabinets dentaires : schéma dentaire, parodontogramme, orthodontie, plans de traitement, radios et agenda.', '🦷 *TuConsultorio Dental* è per dentisti e studi dentistici: odontogramma, parodontogramma, ortodonzia, piani di cura, radiografie e agenda.']],
            'p28' => ['', 'demo tuoptica', ['👓 *TuÓptica* es para ópticas: exámenes de la vista, recetas, pedidos al laboratorio, inventario de armazones y lentes, y ventas.', '👓 *TuÓptica* is for optical shops: eye exams, prescriptions, lab orders, frame and lens inventory, and sales.', '👓 O *TuÓptica* é para óticas: exames de vista, receitas, pedidos ao laboratório, estoque de armações e lentes, e vendas.', '👓 *TuÓptica* est pour les opticiens : examens de vue, ordonnances, commandes au laboratoire, stock de montures et verres, et ventes.', '👓 *TuÓptica* è per ottici: esami della vista, prescrizioni, ordini al laboratorio, magazzino di montature e lenti, e vendite.']],
            'p29' => ['', 'demo tuabogado', ['⚖️ *TuAbogado* es para abogados y estudios jurídicos: causas, plazos y audiencias, honorarios, escritos y un portal para tus clientes.', '⚖️ *TuAbogado* is for lawyers and law firms: cases, deadlines and hearings, fees, documents and a portal for your clients.', '⚖️ O *TuAbogado* é para advogados e escritórios: processos, prazos e audiências, honorários, petições e um portal para seus clientes.', '⚖️ *TuAbogado* est pour les avocats et cabinets : dossiers, délais et audiences, honoraires, actes et un portail pour vos clients.', '⚖️ *TuAbogado* è per avvocati e studi legali: pratiche, scadenze e udienze, parcelle, atti e un portale per i tuoi clienti.']],
            'p30' => ['', 'demo tuguarderia infantil', ['🧸 *TuGuardería Infantil* es para guarderías, centros infantiles y CDI: niños, asistencia, avisos a los padres, pensiones y desarrollo.', '🧸 *TuGuardería Infantil* is for childcare centers and nurseries: children, attendance, notices to parents, fees and development.', '🧸 O *TuGuardería Infantil* é para creches e escolas infantis: crianças, presença, avisos aos pais, mensalidades e desenvolvimento.', '🧸 *TuGuardería Infantil* est pour les crèches et garderies : enfants, présences, messages aux parents, frais et développement.', '🧸 *TuGuardería Infantil* è per asili nido e scuole dell’infanzia: bambini, presenze, avvisi ai genitori, rette e sviluppo.']],
            'p31' => ['', 'demo tutour', ['🧭 *TuTour* es para agencias de viajes y operadoras de turismo: reservas, salidas, cotizaciones, manifiestos y la página de tus tours.', '🧭 *TuTour* is for travel agencies and tour operators: bookings, departures, quotes, manifests and your tours page.', '🧭 O *TuTour* é para agências de viagens e operadoras de turismo: reservas, saídas, orçamentos, manifestos e a página dos seus passeios.', '🧭 *TuTour* est pour les agences de voyages et voyagistes : réservations, départs, devis, manifestes et la page de vos circuits.', '🧭 *TuTour* è per agenzie di viaggi e tour operator: prenotazioni, partenze, preventivi, manifesti e la pagina dei tuoi tour.']],
            'p32' => ['', 'demo tuinmobiliaria', ['🏠 *TuInmobiliaria* es para inmobiliarias y corredores: propiedades, interesados, visitas, arriendos, comisiones y tu web de propiedades.', '🏠 *TuInmobiliaria* is for real estate agencies and agents: listings, leads, viewings, rentals, commissions and your property website.', '🏠 O *TuInmobiliaria* é para imobiliárias e corretores: imóveis, interessados, visitas, aluguéis, comissões e seu site de imóveis.', '🏠 *TuInmobiliaria* est pour les agences immobilières : biens, prospects, visites, locations, commissions et votre site d’annonces.', '🏠 *TuInmobiliaria* è per agenzie immobiliari: immobili, interessati, visite, affitti, provvigioni e il tuo sito di annunci.']],
        ];
        $prepara = ['Su demo la prepara una persona del equipo.', 'A team member prepares its demo.', 'A demonstração é preparada por uma pessoa da equipe.', "Sa démo est préparée par un membre de l'équipe.", 'La demo la prepara una persona del team.'];
        $conFicha = ['Arriba tienes su ficha.', 'Its brochure is above (in Spanish).', 'Acima está a ficha (em espanhol).', 'Sa fiche est ci-dessus (en espagnol).', 'Qui sopra trovi la scheda (in spagnolo).'];
        $p21 = ["Cuéntanos en un mensaje el *nombre* de tu negocio y la *ciudad*, y preparamos tu demo.", 'Tell us in one message the *name* of your business and the *city*, and we will prepare your demo.',
                'Conte em uma mensagem o *nome* do seu negócio e a *cidade*, e preparamos sua demonstração.', "Indiquez-nous en un message le *nom* de votre entreprise et la *ville*, et nous préparons votre démo.",
                'Scrivici in un messaggio il *nome* della tua attività e la *città*, e prepariamo la tua demo.'];
        $pasos[] = ['id' => 'p21', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p16', 'etapa' => 'interesado', 'texto' => $p21[0]];
        $trNuevos = ['p21' => $p21];
        foreach ($persona as $pid => [$ficha, $etq, $t]) {
            $txt = [];
            foreach ($t as $n => $x) {
                $txt[$n] = $x . "\n\n" . ($ficha !== '' ? $conFicha[$n] . ' ' : '') . $prepara[$n];
            }
            $pasos[] = ['id' => $pid, 'tipo' => 'mensaje', 'siguiente' => 'p21', 'etiqueta' => $etq, 'etapa' => 'interesado', 'texto' => $txt[0]] + ($ficha !== '' ? ['pdf' => $ficha] : []);
            $trNuevos[$pid] = $txt;
        }
        $bc = ["📡 *TuBroadcast* no tiene demo: se compra directo y transmites en vivo desde tu celular. Arriba tienes su ficha.\n\nCómpralo aquí: https://tuner.tukanec.com/?r=comprar\n\nSi tienes dudas, escribe *asesor*.",
               "📡 *TuBroadcast* has no demo: you buy it directly and stream live from your phone. Its brochure is above (in Spanish).\n\nBuy it here: https://tuner.tukanec.com/?r=comprar\n\nAny questions? Type *agent*.",
               "📡 O *TuBroadcast* não tem demonstração: você compra direto e transmite ao vivo pelo celular. Acima está a ficha (em espanhol).\n\nCompre aqui: https://tuner.tukanec.com/?r=comprar\n\nDúvidas? Escreva *atendente*.",
               "📡 *TuBroadcast* n'a pas de démo : vous l'achetez directement et diffusez en direct depuis votre téléphone. Sa fiche est ci-dessus (en espagnol).\n\nAchetez-le ici : https://tuner.tukanec.com/?r=comprar\n\nDes questions ? Écrivez *conseiller*.",
               "📡 *TuBroadcast* non ha una demo: si compra direttamente e trasmetti in diretta dal telefono. Qui sopra trovi la scheda (in spagnolo).\n\nAcquistalo qui: https://tuner.tukanec.com/?r=comprar\n\nDomande? Scrivi *operatore*."];
        $pasos[] = ['id' => 'p33', 'tipo' => 'fin', 'pdf' => 'Ficha_TuBroadcast.pdf', 'etiqueta' => 'interesado tubroadcast', 'etapa' => 'interesado', 'texto' => $bc[0]];
        $trNuevos['p33'] = $bc;
        foreach (['p34' => 'TuPass', 'p35' => 'ERP Productoras', 'p36' => 'TuRemolque', 'p37' => 'TuRenta'] as $pid => $nombre) {
            $archivo = self::COTIZAN[$nombre][1];
            $t = ["*$nombre* se cotiza según cada negocio. 🙌 Arriba tienes su ficha; en un momento te atiende una persona del equipo con la propuesta y la demo.",
                  "*$nombre* is quoted for each business. 🙌 Its brochure is above (in Spanish); someone from our team will be with you shortly with a proposal and the demo.",
                  "O *$nombre* é cotado conforme cada negócio. 🙌 Acima está a ficha (em espanhol); em instantes uma pessoa da equipe te atende com a proposta e a demonstração.",
                  "*$nombre* est sur devis selon chaque entreprise. 🙌 Sa fiche est ci-dessus (en espagnol) ; un membre de l'équipe va vous répondre avec une proposition et la démo.",
                  "*$nombre* si quota in base a ogni attività. 🙌 Qui sopra trovi la scheda (in spagnolo); tra un momento una persona del team ti risponde con la proposta e la demo."];
            $pasos[] = ['id' => $pid, 'tipo' => 'persona', 'pdf' => 'Ficha_' . $archivo . '.pdf', 'etiqueta' => 'demo ' . mb_strtolower($nombre), 'etapa' => 'interesado', 'texto' => $t[0]];
            $trNuevos[$pid] = $t;
        }
        foreach (['en' => 1, 'pt' => 2, 'fr' => 3, 'it' => 4] as $l => $n) {
            foreach ($trNuevos as $pid => $t) {
                $tr[$l]['pasos'][$pid] = ['texto' => $t[$n]];
            }
            $tr[$l]['palabras'] .= ', ' . self::palabrasDemo($l);
        }
        $pasos = self::conDirecto($pasos, self::DEMO_DIRECTO);
        $D[] = ['nombre' => 'Pedir demo', 'palabras' => 'demo, demos, una demo, quiero una demo, pedir demo, solicitar demo, prueba del programa, demostracion, demostraciones, una demostracion, quiero una demostracion, demo gratis, prueba gratis, version de prueba, quiero probar, ' . self::palabrasDemo('es'), 'pasos' => $pasos, 'tr' => $tr];

        // ============================================================ 2. PRECIOS Y PLANES (precios sin IVA, 12 nov 2026) — con el PDF de cada programa
        $sede = "\n• Cada sede extra: \$10 al mes.|\n• Each extra location: \$10 per month.|\n• Cada unidade extra: US\$ 10 por mês.|\n• Chaque site en plus : 10 \$ par mois.|\n• Ogni sede in più: 10 \$ al mese.";
        $P = [
            'p7' => ['TuSalon', self::precioModular('TuSalón', true)],
            'p8' => ['TuSpa', self::precioModular('TuSpa', true)],
            'p9' => ['TuGroomer', self::precioModular('TuGroomer', true, $sede)],
            'p10' => ['TuGuarderia_Canina', self::precioModular('TuGuardería Canina', false, $sede)],
            'p11' => ['TuLavadora', self::precioModular('TuLavadora', true, $sede)],
            'p12' => ['TuMecanica', self::precioModular('TuMecánica', true, $sede)],
            'p14' => ['TuEvento', self::precioModular('TuEvento', true)],
            'p15' => ['TuPlanner', self::precioModular('TuPlanner', true)],
            'p34' => ['TuVocalia_Ligas', self::precioModular('TuVocalía', true,
                "\n• Para ligas los planes son Básico y Profesional; para escuelas, Escuela Básico y Escuela Completo. Cada deporte adicional: \$7 al mes."
                . "|\n• Leagues: Basic and Professional; schools: School Basic and School Complete. Each extra sport: \$7 per month."
                . "|\n• Ligas: Básico e Profissional; escolas: Escola Básico e Escola Completo. Cada esporte adicional: US\$ 7 por mês."
                . "|\n• Ligues : Basique et Professionnel ; écoles : École Basique et École Complet. Chaque sport en plus : 7 \$ par mois."
                . "|\n• Leghe: Base e Professionale; scuole: Scuola Base e Scuola Completo. Ogni sport in più: 7 \$ al mese.")],
            'p18' => ['TuAcademia', self::precioModular('TuAcademia', true,
                "\n• Cada disciplina adicional: \$7 al mes.|\n• Each extra discipline: \$7 per month.|\n• Cada modalidade adicional: US\$ 7 por mês.|\n• Chaque discipline en plus : 7 \$ par mois.|\n• Ogni disciplina in più: 7 \$ al mese.")],
        ];
        $P['p35'] = ['TuVocalia_Escuelas', $P['p34'][1]];   // mismo texto de precios; cambia la ficha
        $P['p36'] = ['TuVocalia_Federaciones', ["📄 Arriba tienes la ficha de *TuVocalía para federaciones*.\n\nLos planes para federaciones y redes de ligas se cotizan según el caso. Escribe *asesor* y una persona del equipo te prepara la propuesta.", '', '', '', '']];
        $arriba = ["📄 Arriba tienes el PDF con todos los detalles.\n\n", "📄 Above is the PDF with all the details (in Spanish).\n\n", "📄 Acima está o PDF com todos os detalhes (em espanhol).\n\n",
                   "📄 Ci-dessus, le PDF avec tous les détails (en espagnol).\n\n", "📄 Qui sopra trovi il PDF con tutti i dettagli (in spagnolo).\n\n"];
        $esp = [   // programas con planes propios: [archivo, [es, en, pt, fr, it]]
            'p13' => ['Flota_Tukan', [
                "*Flota Tukán* (gasolina, gastos y mantenimiento de tus vehículos)\n\n• \$5 + IVA al mes: hasta 5 vehículos y 5 conductores, todo incluido.\n🎁 Pagando 6 meses pagas 5, y pagando el año pagas 10.\n\nEscribe *asesor* y te preparamos una demo de 3 días.",
                "*Flota Tukán* (fuel, expenses and maintenance of your vehicles)\n\n• \$5 + VAT per month: up to 5 vehicles and 5 drivers, everything included.\n🎁 Pay 6 months and get 1 free; pay the year and get 2 free.\n\nType *agent* and we will set up a 3-day demo for you.",
                "*Flota Tukán* (combustível, gastos e manutenção dos seus veículos)\n\n• US\$ 5 + impostos por mês: até 5 veículos e 5 motoristas, tudo incluído.\n🎁 Pagando 6 meses você paga 5, e pagando o ano paga 10.\n\nEscreva *atendente* e preparamos uma demonstração de 3 dias.",
                "*Flota Tukán* (carburant, dépenses et entretien de vos véhicules)\n\n• 5 \$ + TVA par mois : jusqu'à 5 véhicules et 5 conducteurs, tout compris.\n🎁 6 mois payés = 1 mois en plus ; l'année payée = 2 mois en plus.\n\nÉcrivez *conseiller* et nous vous préparons une démo de 3 jours.",
                "*Flota Tukán* (carburante, spese e manutenzione dei tuoi veicoli)\n\n• 5 \$ + IVA al mese: fino a 5 veicoli e 5 autisti, tutto incluso.\n🎁 Pagando 6 mesi ne paghi 5, pagando l'anno ne paghi 10.\n\nScrivi *operatore* e ti prepariamo una demo di 3 giorni."]],
            'p16' => ['TuHospedaje', [
                "*TuHospedaje* (hoteles, hostales y hosterías)\n\n• *Hotel / Hostería:* \$33,99 + IVA al mes, hasta 30 habitaciones.\n• *Hostería Total:* \$55 + IVA al mes, hasta 50 habitaciones, todo incluido con IA.\n\n🎁 Pagando 6 meses pagas 5, y pagando el año pagas 10.\n\nPruébalo 3 días: escribe *demo*.",
                "*TuHospedaje* (hotels, hostels and inns)\n\n• *Hotel / Inn:* \$33.99 + VAT per month, up to 30 rooms.\n• *Inn Total:* \$55 + VAT per month, up to 50 rooms, everything included with AI.\n\n🎁 Pay 6 months and get 1 free; pay the year and get 2 free.\n\nTry it for 3 days: type *demo*.",
                "*TuHospedaje* (hotéis, hostels e pousadas)\n\n• *Hotel / Pousada:* US\$ 33,99 + impostos por mês, até 30 quartos.\n• *Pousada Total:* US\$ 55 + impostos por mês, até 50 quartos, tudo incluído com IA.\n\n🎁 Pagando 6 meses você paga 5, e pagando o ano paga 10.\n\nTeste por 3 dias: escreva *demo*.",
                "*TuHospedaje* (hôtels, auberges et maisons d'hôtes)\n\n• *Hôtel / Auberge :* 33,99 \$ + TVA par mois, jusqu'à 30 chambres.\n• *Auberge Total :* 55 \$ + TVA par mois, jusqu'à 50 chambres, tout compris avec l'IA.\n\n🎁 6 mois payés = 1 mois en plus ; l'année payée = 2 mois en plus.\n\nEssayez-le 3 jours : écrivez *demo*.",
                "*TuHospedaje* (hotel, ostelli e agriturismi)\n\n• *Hotel / Locanda:* 33,99 \$ + IVA al mese, fino a 30 camere.\n• *Locanda Total:* 55 \$ + IVA al mese, fino a 50 camere, tutto incluso con IA.\n\n🎁 Pagando 6 mesi ne paghi 5, pagando l'anno ne paghi 10.\n\nProvalo per 3 giorni: scrivi *demo*."]],
            'p20' => ['WhatsApp_Tukan', [
                "*WhatsApp Tukán* (la API oficial de WhatsApp para tu negocio)\n\n• *Todo incluido:* \$15 + IVA al mes: bandeja para tu equipo, chatbots, campañas, catálogo y pedidos.\n• *Todo incluido + IA:* \$20 + IVA al mes: además, un agente con IA contesta solo las 24 horas.\n\nMes a mes, sin contrato. Los mensajes que cobra Meta se pagan directo a Meta.\n\nEscribe *asesor* y te explicamos cómo conectarlo a tu número.",
                "*WhatsApp Tukán* (the official WhatsApp API for your business)\n\n• *All included:* \$15 + VAT per month: inbox for your team, chatbots, campaigns, catalog and orders.\n• *All included + AI:* \$20 + VAT per month: plus an AI agent that replies on its own 24/7.\n\nMonth to month, no contract. Messages charged by Meta are paid directly to Meta.\n\nType *agent* and we will explain how to connect it to your number.",
                "*WhatsApp Tukán* (a API oficial do WhatsApp para o seu negócio)\n\n• *Tudo incluído:* US\$ 15 + impostos por mês: caixa de entrada para a equipe, chatbots, campanhas, catálogo e pedidos.\n• *Tudo incluído + IA:* US\$ 20 + impostos por mês: além disso, um agente de IA responde sozinho 24 horas.\n\nMês a mês, sem contrato. As mensagens cobradas pela Meta são pagas direto à Meta.\n\nEscreva *atendente* e explicamos como conectar ao seu número.",
                "*WhatsApp Tukán* (l'API officielle de WhatsApp pour votre entreprise)\n\n• *Tout compris :* 15 \$ + TVA par mois : boîte de réception pour l'équipe, chatbots, campagnes, catalogue et commandes.\n• *Tout compris + IA :* 20 \$ + TVA par mois : en plus, un agent IA répond tout seul 24 h/24.\n\nSans engagement, mois par mois. Les messages facturés par Meta se paient directement à Meta.\n\nÉcrivez *conseiller* et nous vous expliquons comment le connecter à votre numéro.",
                "*WhatsApp Tukán* (l'API ufficiale di WhatsApp per la tua attività)\n\n• *Tutto incluso:* 15 \$ + IVA al mese: casella per il team, chatbot, campagne, catalogo e ordini.\n• *Tutto incluso + IA:* 20 \$ + IVA al mese: in più un agente IA risponde da solo 24 ore su 24.\n\nMese per mese, senza contratto. I messaggi addebitati da Meta si pagano direttamente a Meta.\n\nScrivi *operatore* e ti spieghiamo come collegarlo al tuo numero."]],
            'p21' => ['TuDron', [
                "*TuDron* (para operadores de drones)\n\n• *Plan Inicial:* sin costo (1 dron, 1 piloto, hasta 20 vuelos).\n• *Plan TuDron:* \$12,99 + IVA al mes: hasta 10 drones, pilotos y vuelos ilimitados y 10 ha de mapas al mes.\n\nRegístrate aquí: https://tudron.tukanec.com/?r=registro",
                "*TuDron* (for drone operators)\n\n• *Starter Plan:* no cost (1 drone, 1 pilot, up to 20 flights).\n• *TuDron Plan:* \$12.99 + VAT per month: up to 10 drones, unlimited pilots and flights, and 10 ha of maps per month.\n\nSign up here: https://tudron.tukanec.com/?r=registro",
                "*TuDron* (para operadores de drones)\n\n• *Plano Inicial:* sem custo (1 drone, 1 piloto, até 20 voos).\n• *Plano TuDron:* US\$ 12,99 + impostos por mês: até 10 drones, pilotos e voos ilimitados e 10 ha de mapas por mês.\n\nCadastre-se aqui: https://tudron.tukanec.com/?r=registro",
                "*TuDron* (pour les opérateurs de drones)\n\n• *Plan Initial :* sans frais (1 drone, 1 pilote, jusqu'à 20 vols).\n• *Plan TuDron :* 12,99 \$ + TVA par mois : jusqu'à 10 drones, pilotes et vols illimités et 10 ha de cartes par mois.\n\nInscrivez-vous ici : https://tudron.tukanec.com/?r=registro",
                "*TuDron* (per operatori di droni)\n\n• *Piano Iniziale:* senza costi (1 drone, 1 pilota, fino a 20 voli).\n• *Piano TuDron:* 12,99 \$ + IVA al mese: fino a 10 droni, piloti e voli illimitati e 10 ha di mappe al mese.\n\nRegistrati qui: https://tudron.tukanec.com/?r=registro"]],
            'p22' => ['TuBroadcast', [
                "*TuBroadcast* (transmite en vivo desde tu celular)\n\n• *Básico:* \$5,99 + IVA al mes por celular.\n• *Completo:* \$9,99 + IVA al mes por celular (SRT, grabación y control remoto).\n• *Pase de 24 horas:* \$3 + IVA por celular, ideal para un evento.\n\nCómpralo aquí: https://tuner.tukanec.com/?r=comprar",
                "*TuBroadcast* (stream live from your phone)\n\n• *Basic:* \$5.99 + VAT per month per phone.\n• *Complete:* \$9.99 + VAT per month per phone (SRT, recording and remote control).\n• *24-hour pass:* \$3 + VAT per phone, ideal for a single event.\n\nBuy it here: https://tuner.tukanec.com/?r=comprar",
                "*TuBroadcast* (transmita ao vivo pelo celular)\n\n• *Básico:* US\$ 5,99 + impostos por mês por celular.\n• *Completo:* US\$ 9,99 + impostos por mês por celular (SRT, gravação e controle remoto).\n• *Passe de 24 horas:* US\$ 3 + impostos por celular, ideal para um evento.\n\nCompre aqui: https://tuner.tukanec.com/?r=comprar",
                "*TuBroadcast* (diffusez en direct depuis votre téléphone)\n\n• *Basique :* 5,99 \$ + TVA par mois et par téléphone.\n• *Complet :* 9,99 \$ + TVA par mois et par téléphone (SRT, enregistrement et contrôle à distance).\n• *Pass 24 heures :* 3 \$ + TVA par téléphone, idéal pour un événement.\n\nAchetez-le ici : https://tuner.tukanec.com/?r=comprar",
                "*TuBroadcast* (trasmetti in diretta dal telefono)\n\n• *Base:* 5,99 \$ + IVA al mese per telefono.\n• *Completo:* 9,99 \$ + IVA al mese per telefono (SRT, registrazione e controllo remoto).\n• *Pass 24 ore:* 3 \$ + IVA per telefono, ideale per un evento.\n\nAcquistalo qui: https://tuner.tukanec.com/?r=comprar"]],
        ];
        foreach ($esp as $k => [$a, $t]) {
            $P[$k] = [$a, array_map(fn ($x, $y) => $x . $y, $arriba, $t)];
        }
        $de = ['¿De cuál quieres los precios?', 'Which one would you like prices for?', 'De qual você quer os preços?', 'Pour lequel voulez-vous les prix ?', 'Di quale vuoi i prezzi?'];
        $grupos = [   // submenús: [opciones, [descripción es, en, pt, fr, it]]
            'p2' => [[['TuSalón', 'p7'], ['TuSpa', 'p8']], ["*TuSalón*: peluquerías y barberías.\n*TuSpa*: spas, masajes y tratamientos.", "*TuSalón*: hair salons and barbershops.\n*TuSpa*: spas, massages and treatments.",
                "*TuSalón*: salões de beleza e barbearias.\n*TuSpa*: spas, massagens e tratamentos.", "*TuSalón* : salons de coiffure et barbiers.\n*TuSpa* : spas, massages et soins.", "*TuSalón*: parrucchieri e barbieri.\n*TuSpa*: spa, massaggi e trattamenti."]],
            'p3' => [[['TuGroomer', 'p9'], ['TuGuardería Canina', 'p10']], ["*TuGroomer*: peluquería y spa de mascotas.\n*TuGuardería Canina*: guarderías y hoteles de perros.", "*TuGroomer*: pet grooming and spa.\n*TuGuardería Canina*: dog daycares and dog hotels.",
                "*TuGroomer*: banho e tosa de pets.\n*TuGuardería Canina*: creches e hotéis para cães.", "*TuGroomer* : toilettage et spa pour animaux.\n*TuGuardería Canina* : garderies et pensions pour chiens.", "*TuGroomer*: toelettatura e spa per animali.\n*TuGuardería Canina*: asili e pensioni per cani."]],
            'p4' => [[['TuLavadora', 'p11'], ['TuMecánica', 'p12'], ['Flota Tukán', 'p13']], ["*TuLavadora*: lavadoras y lubricadoras de autos.\n*TuMecánica*: mecánicas y talleres.\n*Flota Tukán*: gasolina, gastos y mantenimiento de tus vehículos.",
                "*TuLavadora*: car washes and lube shops.\n*TuMecánica*: mechanics and auto repair shops.\n*Flota Tukán*: fuel, expenses and maintenance of your vehicles.",
                "*TuLavadora*: lava-rápidos e troca de óleo.\n*TuMecánica*: oficinas mecânicas.\n*Flota Tukán*: combustível, gastos e manutenção dos seus veículos.",
                "*TuLavadora* : stations de lavage et vidange.\n*TuMecánica* : garages et ateliers mécaniques.\n*Flota Tukán* : carburant, dépenses et entretien de vos véhicules.",
                "*TuLavadora*: autolavaggi e cambio olio.\n*TuMecánica*: officine meccaniche.\n*Flota Tukán*: carburante, spese e manutenzione dei tuoi veicoli."]],
            'p5' => [[['TuEvento', 'p14'], ['TuPlanner', 'p15'], ['TuHospedaje', 'p16']], ["*TuEvento*: salones de eventos, quintas y haciendas.\n*TuPlanner*: wedding planners y organizadores de eventos.\n*TuHospedaje*: hoteles, hostales y hosterías.",
                "*TuEvento*: event venues and estates.\n*TuPlanner*: wedding planners and event organizers.\n*TuHospedaje*: hotels, hostels and inns.",
                "*TuEvento*: salões de festas e chácaras.\n*TuPlanner*: wedding planners e organizadores de eventos.\n*TuHospedaje*: hotéis, hostels e pousadas.",
                "*TuEvento* : salles de réception et domaines.\n*TuPlanner* : wedding planners et organisateurs d'événements.\n*TuHospedaje* : hôtels, auberges et maisons d'hôtes.",
                "*TuEvento*: sale ricevimenti e tenute.\n*TuPlanner*: wedding planner e organizzatori di eventi.\n*TuHospedaje*: hotel, ostelli e agriturismi."]],
            'p25' => [[['TuDron', 'p21'], ['TuBroadcast', 'p22'], ['TuGym', 'p26'], ['TuConsultorio', 'p27'], ['TuCondominio', 'p28'], ['TuPass', 'p29'], ['ERP Productoras', 'p30'], ['TuRemolque', 'p31'], ['TuRenta', 'p32']],
                ["*TuDron*: operadores de drones.\n*TuBroadcast*: transmite en vivo desde tu celular.\n*TuGym*: gimnasios y estudios.\n*TuConsultorio*: consultorios y clínicas.\n*TuCondominio*: conjuntos y edificios.\n*TuPass*: venta de boletos y eventos.\n*ERP Productoras*: productoras audiovisuales.\n*TuRemolque*: fábricas de remolques.\n*TuRenta*: rentas.",
                 "*TuDron*: drone operators.\n*TuBroadcast*: stream live from your phone.\n*TuGym*: gyms and studios.\n*TuConsultorio*: medical offices and clinics.\n*TuCondominio*: gated communities and buildings.\n*TuPass*: ticket and event sales.\n*ERP Productoras*: production companies.\n*TuRemolque*: trailer manufacturers.\n*TuRenta*: rentals.",
                 "*TuDron*: operadores de drones.\n*TuBroadcast*: transmita ao vivo pelo celular.\n*TuGym*: academias e estúdios.\n*TuConsultorio*: consultórios e clínicas.\n*TuCondominio*: condomínios e prédios.\n*TuPass*: venda de ingressos e eventos.\n*ERP Productoras*: produtoras audiovisuais.\n*TuRemolque*: fábricas de reboques.\n*TuRenta*: aluguéis.",
                 "*TuDron* : opérateurs de drones.\n*TuBroadcast* : diffusez en direct depuis votre téléphone.\n*TuGym* : salles de sport et studios.\n*TuConsultorio* : cabinets et cliniques.\n*TuCondominio* : résidences et immeubles.\n*TuPass* : vente de billets et d'événements.\n*ERP Productoras* : sociétés de production.\n*TuRemolque* : fabricants de remorques.\n*TuRenta* : locations.",
                 "*TuDron*: operatori di droni.\n*TuBroadcast*: trasmetti in diretta dal telefono.\n*TuGym*: palestre e studi.\n*TuConsultorio*: studi medici e cliniche.\n*TuCondominio*: condomini ed edifici.\n*TuPass*: vendita di biglietti ed eventi.\n*ERP Productoras*: case di produzione.\n*TuRemolque*: produttori di rimorchi.\n*TuRenta*: affitti."]],
            'p33' => [[['Ligas', 'p34'], ['Escuelas', 'p35'], ['Federaciones', 'p36']], ["*Ligas*: campeonatos y torneos.\n*Escuelas*: escuelas deportivas.\n*Federaciones*: federaciones y redes de ligas.",
                "*Leagues*: championships and tournaments.\n*Schools*: sports schools.\n*Federations*: federations and league networks.",
                "*Ligas*: campeonatos e torneios.\n*Escolas*: escolinhas esportivas.\n*Federações*: federações e redes de ligas.",
                "*Ligues* : championnats et tournois.\n*Écoles* : écoles de sport.\n*Fédérations* : fédérations et réseaux de ligues.",
                "*Leghe*: campionati e tornei.\n*Scuole*: scuole sportive.\n*Federazioni*: federazioni e reti di leghe."]],
            'p6' => [[['TuVocalía', 'p33'], ['TuAcademia', 'p18']], ["*TuVocalía*: ligas, campeonatos y escuelas deportivas.\n*TuAcademia*: academias de baile, música y natación.",
                "*TuVocalía*: leagues, tournaments and sports schools.\n*TuAcademia*: dance, music and swimming academies.",
                "*TuVocalía*: ligas, campeonatos e escolinhas esportivas.\n*TuAcademia*: academias de dança, música e natação.",
                "*TuVocalía* : ligues, tournois et écoles de sport.\n*TuAcademia* : académies de danse, musique et natation.",
                "*TuVocalía*: leghe, tornei e scuole sportive.\n*TuAcademia*: accademie di danza, musica e nuoto."]],
        ];
        $pasos = [['id' => 'p1', 'tipo' => 'botones', 'texto' => "💰 Con gusto te cuento los precios y te mando el PDF con todos los detalles.\n\n¿De qué tipo de negocio es?",
                   'opciones' => [['Belleza y spa', 'p2'], ['Mascotas', 'p3'], ['Autos y flotas', 'p4'], ['Eventos y hoteles', 'p5'], ['Deportes y academias', 'p6'],
                                  ['WhatsApp Tukán', 'p20'], ['Gráficos vMix', 'p24'], ['Más programas', 'p25'], ['Hablar con asesor', 'p23']]]];
        foreach ($grupos as $id => [$ops, $txt]) {
            $pasos[] = ['id' => $id, 'tipo' => 'botones', 'texto' => $txt[0] . "\n\n" . $de[0], 'opciones' => $ops];
        }
        foreach ($P as $id => [$archivo, $t]) {
            $pasos[] = ['id' => $id, 'tipo' => 'fin', 'pdf' => 'Ficha_' . $archivo . '.pdf', 'texto' => $t[0], 'etiqueta' => 'precios ' . str_replace('_', ' ', mb_strtolower($archivo)), 'etapa' => 'cotizado'];   // (30 nov 2026) etiqueta por programa; recibió la ficha = cotizado
        }
        $pasos[] = ['id' => 'p23', 'tipo' => 'persona', 'texto' => '¡Claro! 🙌 En un momento te atiende una persona del equipo.'];
        // (29 nov 2026) Programas que faltaban en el menú. Sin PDF todavía: TuGym y TuConsultorio con el plan de siempre,
        // TuCondominio por escalas, y los que se cotizan a medida pasan a una persona (no se inventan precios).
        $modular = fn (string $p, string $que) => "📄 Arriba tienes la ficha con todos los detalles de *$p* ($que).\n\n• *Básico:* \$12,99 + IVA al mes, con 3 módulos a elegir (cada módulo más, \$5).\n• *Completo:* \$25 + IVA al mes, con todos los módulos.\n• Cada sede extra: \$5 al mes.\n\n🎁 Pagando 6 meses pagas 5, y pagando el año pagas 10.\n\nSu demo la prepara una persona del equipo: escribe *asesor* y te atendemos.";
        $pasos[] = ['id' => 'p26', 'tipo' => 'fin', 'pdf' => 'Ficha_TuGym.pdf', 'texto' => $modular('TuGym', 'gimnasios, crossfit y estudios de yoga, pilates o artes marciales'), 'etiqueta' => 'precios tugym', 'etapa' => 'cotizado'];
        $pasos[] = ['id' => 'p27', 'tipo' => 'fin', 'pdf' => 'Ficha_TuConsultorio.pdf', 'texto' => $modular('TuConsultorio', 'consultorios y clínicas'), 'etiqueta' => 'precios tuconsultorio', 'etapa' => 'cotizado'];
        $pasos[] = ['id' => 'p28', 'tipo' => 'fin', 'pdf' => 'Ficha_TuCondominio.pdf', 'texto' => "📄 Arriba tienes la ficha con todos los detalles de *TuCondominio* (conjuntos, condominios, urbanizaciones y edificios).\n\nTodos los módulos incluidos; el precio depende de cuántos condóminos tengas, + IVA al mes:\n• Hasta 30: \$15\n• De 31 a 80: \$35\n• De 81 a 200: \$75\n• Más de 200: \$150\n\nSu demo la prepara una persona del equipo: escribe *asesor* y te atendemos.", 'etiqueta' => 'precios tucondominio', 'etapa' => 'cotizado'];
        foreach (self::COTIZAN as $nombre => [$pid, $archivo]) {   // (30 nov 2026) con su presentación en PDF
            $pasos[] = ['id' => $pid, 'tipo' => 'persona', 'pdf' => 'Ficha_' . $archivo . '.pdf', 'texto' => "*$nombre* se cotiza según cada negocio. 🙌 En un momento te atiende una persona del equipo con la propuesta.", 'etiqueta' => 'precios ' . mb_strtolower($nombre), 'etapa' => 'interesado'];
        }

        // Traducciones de los pasos nuevos (en, pt, fr, it)
        $modTr = fn (string $p, array $que) => [
            "📄 Above is the sheet with all the details of *$p* ({$que[0]}) (in Spanish).\n\n• *Basic:* \$12.99 + VAT per month, with 3 modules of your choice (each extra module, \$5).\n• *Complete:* \$25 + VAT per month, with every module.\n• Each extra location: \$5 per month.\n\n🎁 Pay for 6 months and get 1 extra month; pay for the year and get 2 extra months.\n\nYour demo is prepared by someone on our team: type *agent* and we will help you.",
            "📄 Acima está a ficha com todos os detalhes do *$p* ({$que[1]}) (em espanhol).\n\n• *Básico:* US\$ 12,99 + impostos por mês, com 3 módulos à escolha (cada módulo extra, US\$ 5).\n• *Completo:* US\$ 25 + impostos por mês, com todos os módulos.\n• Cada unidade extra: US\$ 5 por mês.\n\n🎁 Pagando 6 meses você recebe 1 mês a mais; pagando o ano, recebe 2 meses a mais.\n\nSua demonstração é preparada por uma pessoa da equipe: escreva *atendente* e atendemos você.",
            "📄 Ci-dessus, la fiche avec tous les détails de *$p* ({$que[2]}) (en espagnol).\n\n• *Basique :* 12,99 \$ + TVA par mois, avec 3 modules au choix (chaque module en plus : 5 \$).\n• *Complet :* 25 \$ + TVA par mois, avec tous les modules.\n• Chaque site en plus : 5 \$ par mois.\n\n🎁 6 mois payés = 1 mois en plus ; l'année payée = 2 mois en plus.\n\nVotre démo est préparée par une personne de l'équipe : écrivez *conseiller* et nous vous aidons.",
            "📄 Qui sopra trovi la scheda con tutti i dettagli di *$p* ({$que[3]}) (in spagnolo).\n\n• *Base:* 12,99 \$ + IVA al mese, con 3 moduli a scelta (ogni modulo in più, 5 \$).\n• *Completo:* 25 \$ + IVA al mese, con tutti i moduli.\n• Ogni sede in più: 5 \$ al mese.\n\n🎁 Pagando 6 mesi ne ricevi 1 in più; pagando l'anno ne ricevi 2 in più.\n\nLa tua demo la prepara una persona del team: scrivi *operatore* e ti aiutiamo.",
        ];
        $nuevosTr = [
            'p26' => $modTr('TuGym', ['gyms, crossfit and yoga, pilates or martial arts studios', 'academias, crossfit e estúdios de yoga, pilates ou artes marciais', 'salles de sport, crossfit et studios de yoga, pilates ou arts martiaux', 'palestre, crossfit e studi di yoga, pilates o arti marziali']),
            'p27' => $modTr('TuConsultorio', ['medical offices and clinics', 'consultórios e clínicas', 'cabinets médicaux et cliniques', 'studi medici e cliniche']),
            'p28' => [
                "📄 Above is the sheet with all the details of *TuCondominio* (gated communities, condominiums and buildings) (in Spanish).\n\nEvery module is included; the price depends on how many owners you have, + VAT per month:\n• Up to 30: \$15\n• 31 to 80: \$35\n• 81 to 200: \$75\n• Over 200: \$150\n\nYour demo is prepared by someone on our team: type *agent* and we will help you.",
                "📄 Acima está a ficha com todos os detalhes do *TuCondominio* (condomínios, loteamentos e prédios) (em espanhol).\n\nTodos os módulos incluídos; o preço depende de quantos condôminos você tem, + impostos por mês:\n• Até 30: US\$ 15\n• De 31 a 80: US\$ 35\n• De 81 a 200: US\$ 75\n• Mais de 200: US\$ 150\n\nSua demonstração é preparada por uma pessoa da equipe: escreva *atendente* e atendemos você.",
                "📄 Ci-dessus, la fiche avec tous les détails de *TuCondominio* (résidences, copropriétés et immeubles) (en espagnol).\n\nTous les modules sont inclus ; le prix dépend du nombre de copropriétaires, + TVA par mois :\n• Jusqu'à 30 : 15 \$\n• De 31 à 80 : 35 \$\n• De 81 à 200 : 75 \$\n• Plus de 200 : 150 \$\n\nVotre démo est préparée par une personne de l'équipe : écrivez *conseiller* et nous vous aidons.",
                "📄 Qui sopra trovi la scheda con tutti i dettagli di *TuCondominio* (condomini, residence ed edifici) (in spagnolo).\n\nTutti i moduli sono inclusi; il prezzo dipende da quanti condomini hai, + IVA al mese:\n• Fino a 30: 15 \$\n• Da 31 a 80: 35 \$\n• Da 81 a 200: 75 \$\n• Oltre 200: 150 \$\n\nLa tua demo la prepara una persona del team: scrivi *operatore* e ti aiutiamo."],
            'p36' => [
                "📄 Above is the sheet for *TuVocalía for federations* (in Spanish).\n\nPlans for federations and league networks are quoted case by case. Type *agent* and someone on our team will prepare your proposal.",
                "📄 Acima está a ficha do *TuVocalía para federações* (em espanhol).\n\nOs planos para federações e redes de ligas são cotados caso a caso. Escreva *atendente* e uma pessoa da equipe prepara sua proposta.",
                "📄 Ci-dessus, la fiche de *TuVocalía pour les fédérations* (en espagnol).\n\nLes forfaits pour fédérations et réseaux de ligues sont sur devis. Écrivez *conseiller* et une personne de l'équipe prépare votre proposition.",
                "📄 Qui sopra trovi la scheda di *TuVocalía per federazioni* (in spagnolo).\n\nI piani per federazioni e reti di leghe si quotano caso per caso. Scrivi *operatore* e una persona del team prepara la tua proposta."],
        ];
        $quien = ['p29' => 'TuPass', 'p30' => 'ERP Productoras', 'p31' => 'TuRemolque', 'p32' => 'TuRenta'];
        foreach ($quien as $pid => $nombre) {
            $nuevosTr[$pid] = [
                "*$nombre* is quoted for each business. 🙌 Someone from our team will be with you shortly with a proposal.",
                "O *$nombre* é cotado conforme cada negócio. 🙌 Em instantes uma pessoa da equipe te atende com a proposta.",
                "*$nombre* est sur devis selon chaque entreprise. 🙌 Un membre de l'équipe va vous répondre dans un instant avec une proposition.",
                "*$nombre* si quota in base a ogni attività. 🙌 Tra un momento una persona del team ti risponde con una proposta."];
        }
        $vmix = self::tiendaVmix();
        $obs = self::tiendaObsCintillos();
        $pasos[] = ['id' => 'p24', 'tipo' => 'fin', 'texto' => $vmix[0], 'etiqueta' => 'tienda vmix', 'etapa' => 'interesado'];   // (24 nov 2026) sin PDF: la tienda tiene videos
        $L = ['en' => 1, 'pt' => 2, 'fr' => 3, 'it' => 4];
        $p1 = [
            'en' => ["💰 Happy to tell you our prices and send you the PDF with all the details.\n\nWhat kind of business is it?", ['Beauty and spa', 'Pets', 'Cars and fleets', 'Events and hotels', 'Sports and academies', 'WhatsApp Tukán', 'vMix graphics', 'More programs', 'Talk to an agent']],
            'pt' => ["💰 Com prazer te conto os preços e envio o PDF com todos os detalhes.\n\nDe que tipo de negócio é?", ['Beleza e spa', 'Pets', 'Carros e frotas', 'Eventos e hotéis', 'Esportes e academias', 'WhatsApp Tukán', 'Gráficos vMix', 'Mais programas', 'Falar com atendente']],
            'fr' => ["💰 Avec plaisir, voici nos prix et le PDF avec tous les détails.\n\nQuel type d'entreprise est-ce ?", ['Beauté et spa', 'Animaux', 'Voitures et flottes', 'Événements et hôtels', 'Sports et académies', 'WhatsApp Tukán', 'Habillages vMix', 'Autres programmes', 'Parler à un conseiller']],
            'it' => ["💰 Volentieri ti dico i prezzi e ti mando il PDF con tutti i dettagli.\n\nChe tipo di attività è?", ['Bellezza e spa', 'Animali', 'Auto e flotte', 'Eventi e hotel', 'Sport e accademie', 'WhatsApp Tukán', 'Grafiche vMix', 'Altri programmi', 'Parla con operatore']],
        ];
        $p23 = ['en' => 'Of course! 🙌 Someone from our team will be with you shortly.', 'pt' => 'Claro! 🙌 Em instantes uma pessoa da equipe vai te atender.',
                'fr' => "Bien sûr ! 🙌 Un membre de l'équipe va vous répondre dans un instant.", 'it' => 'Certo! 🙌 Tra un momento una persona del team ti risponde.'];
        $palabras = ['en' => 'price, prices, pricing, cost, how much, plans, fee, fees', 'pt' => 'preco, precos, quanto custa, valor, valores, planos, mensalidade',
                     'fr' => 'prix, tarif, tarifs, combien, combien ca coute, forfaits, abonnement', 'it' => 'prezzo, prezzi, quanto costa, costo, piani, tariffe, abbonamento'];
        $tr = [];
        foreach ($L as $l => $n) {
            $ps = ['p1' => ['texto' => $p1[$l][0], 'opciones' => $p1[$l][1]], 'p23' => ['texto' => $p23[$l]], 'p24' => ['texto' => $vmix[$n]]];
            foreach ($grupos as $id => [$ops, $txt]) {
                $ps[$id] = ['texto' => $txt[$n] . "\n\n" . $de[$n], 'opciones' => array_column($ops, 0)];
            }
            foreach ($P as $id => [, $t]) {
                $ps[$id] = ['texto' => $t[$n]];
            }
            foreach ($nuevosTr as $id => $t) {
                $ps[$id] = ['texto' => $t[$n - 1]];
            }
            $tr[$l] = ['palabras' => $palabras[$l], 'pasos' => $ps];
        }
        $pasos = self::conDirecto($pasos, self::PRECIOS_DIRECTO);   // (9 dic 2026) «cuánto cuesta TuSalón» → directo a TuSalón
        $D[] = ['nombre' => 'Precios y planes', 'palabras' => 'precio, precios, costo, costos, cuanto cuesta, cuanto vale, cuanto sale, planes, tarifa, tarifas, mensualidad, tusalon, tuspa, tugroomer, tuguarderia, tulavadora, tumecanica, tuevento, tuplanner, tuhospedaje, tuvocalia, tuacademia, tudron, tubroadcast, tugym, tuconsultorio, tucondominio, tupass, erp productoras, tuflota, flota tukan, turemolque, turenta', 'pasos' => $pasos, 'tr' => $tr];

        // ============================================================ 3. SOPORTE
        $pasos = [
            ['id' => 'p1', 'tipo' => 'botones', 'texto' => "Hola 👋 Estamos para ayudarte. ¿Qué necesitas?",
             'opciones' => [['Tengo un problema', 'p2'], ['Olvidé mi clave', 'p4'], ['Grupo de ayuda', 'p5']]],
            ['id' => 'p2', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p3', 'etiqueta' => 'soporte',
             'texto' => "Cuéntanos en un solo mensaje *qué programa usas* y *qué pasa*. Después, si puedes, envía una foto de la pantalla."],
            ['id' => 'p3', 'tipo' => 'persona', 'texto' => "¡Gracias! 🙏 Ya lo pasamos al equipo de soporte. Te contestamos lo antes posible en horario de oficina (Ecuador)."],
            ['id' => 'p4', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p3', 'etiqueta' => 'soporte',
             'texto' => "Te ayudamos a recuperarla 🔑 Escríbenos *qué programa usas* y *el correo con el que entras*."],
            ['id' => 'p5', 'tipo' => 'fin', 'texto' => "Únete a nuestro grupo de ayuda en Telegram, donde respondemos dudas y avisamos las novedades:\nhttps://t.me/+dQfU0W9yvo85MzRh"],
        ];
        $tr = [
            'en' => ['palabras' => 'support, help desk, i have a problem, i have an issue, i get an error, getting an error, not working, doesnt work, cant log in, forgot my password', 'pasos' => [
                'p1' => ['texto' => 'Hi 👋 We are here to help. What do you need?', 'opciones' => ['I have a problem', 'Forgot my password', 'Help group']],
                'p2' => ['texto' => "Tell us in one message *which program you use* and *what is happening*. Then, if you can, send a screenshot."],
                'p3' => ['texto' => 'Thank you! 🙏 We have passed it to our support team. We will reply as soon as possible during office hours (Ecuador time).'],
                'p4' => ['texto' => "We'll help you recover it 🔑 Tell us *which program you use* and *the email you log in with*."],
                'p5' => ['texto' => "Join our help group on Telegram, where we answer questions and share news:\nhttps://t.me/+dQfU0W9yvo85MzRh"],
            ]],
            'pt' => ['palabras' => 'suporte, tenho um problema, da erro, aparece um erro, nao funciona, nao consigo entrar, esqueci minha senha', 'pasos' => [
                'p1' => ['texto' => 'Olá 👋 Estamos aqui para ajudar. Do que você precisa?', 'opciones' => ['Tenho um problema', 'Esqueci minha senha', 'Grupo de ajuda']],
                'p2' => ['texto' => "Conte em uma só mensagem *qual programa você usa* e *o que está acontecendo*. Depois, se puder, envie uma foto da tela."],
                'p3' => ['texto' => 'Obrigado! 🙏 Já passamos para a equipe de suporte. Respondemos o quanto antes em horário comercial (Equador).'],
                'p4' => ['texto' => "Vamos te ajudar a recuperá-la 🔑 Escreva *qual programa você usa* e *o e-mail com que entra*."],
                'p5' => ['texto' => "Entre no nosso grupo de ajuda no Telegram, onde respondemos dúvidas e avisamos as novidades:\nhttps://t.me/+dQfU0W9yvo85MzRh"],
            ]],
            'fr' => ['palabras' => 'support, assistance, j ai un probleme, j ai une erreur, ne marche pas, ne fonctionne pas, mot de passe oublie', 'pasos' => [
                'p1' => ['texto' => 'Bonjour 👋 Nous sommes là pour vous aider. De quoi avez-vous besoin ?', 'opciones' => ["J'ai un problème", 'Mot de passe oublié', "Groupe d'aide"]],
                'p2' => ['texto' => "Dites-nous en un seul message *quel programme vous utilisez* et *ce qui se passe*. Ensuite, si possible, envoyez une capture d'écran."],
                'p3' => ['texto' => "Merci ! 🙏 Nous l'avons transmis à l'équipe d'assistance. Nous répondons au plus vite pendant les heures de bureau (heure de l'Équateur)."],
                'p4' => ['texto' => "Nous allons vous aider à le récupérer 🔑 Indiquez *quel programme vous utilisez* et *l'e-mail avec lequel vous vous connectez*."],
                'p5' => ['texto' => "Rejoignez notre groupe d'aide sur Telegram, où nous répondons aux questions et annonçons les nouveautés :\nhttps://t.me/+dQfU0W9yvo85MzRh"],
            ]],
            'it' => ['palabras' => 'supporto, assistenza, ho un problema, mi da errore, non funziona, non riesco ad accedere, password dimenticata', 'pasos' => [
                'p1' => ['texto' => 'Ciao 👋 Siamo qui per aiutarti. Di cosa hai bisogno?', 'opciones' => ['Ho un problema', 'Password dimenticata', 'Gruppo di aiuto']],
                'p2' => ['texto' => "Scrivici in un solo messaggio *quale programma usi* e *cosa succede*. Poi, se puoi, invia una foto dello schermo."],
                'p3' => ['texto' => "Grazie! 🙏 L'abbiamo passato al team di assistenza. Ti rispondiamo il prima possibile in orario d'ufficio (Ecuador)."],
                'p4' => ['texto' => "Ti aiutiamo a recuperarla 🔑 Scrivici *quale programma usi* e *l'email con cui accedi*."],
                'p5' => ['texto' => "Unisciti al nostro gruppo di aiuto su Telegram, dove rispondiamo ai dubbi e annunciamo le novità:\nhttps://t.me/+dQfU0W9yvo85MzRh"],
            ]],
        ];
        $D[] = ['nombre' => 'Soporte', 'palabras' => 'soporte, soporte tecnico, tengo un problema, tengo problemas, me sale error, sale error, me da error, da error, no funciona, no me funciona, no puedo entrar, no me deja entrar, tengo una falla, olvide mi clave, olvide mi contrasena', 'pasos' => $pasos, 'tr' => $tr];

        // ============================================================ 4. HABLAR CON UN ASESOR
        $pasos = [
            ['id' => 'p1', 'tipo' => 'persona', 'etiqueta' => 'pidio asesor',
             'texto' => "¡Claro! 🙌 En un momento te atiende una persona del equipo. Si es fuera del horario de oficina (Ecuador), te contestamos apenas abramos."],
        ];
        $tr = [
            'en' => ['palabras' => 'agent, human, real person, talk to someone, talk to a person, representative, call me', 'pasos' => [
                'p1' => ['texto' => 'Of course! 🙌 Someone from our team will be with you shortly. If it is outside office hours (Ecuador time), we will reply as soon as we open.']]],
            'pt' => ['palabras' => 'atendente, humano, falar com alguem, falar com uma pessoa, me liga', 'pasos' => [
                'p1' => ['texto' => 'Claro! 🙌 Em instantes uma pessoa da equipe vai te atender. Se for fora do horário comercial (Equador), respondemos assim que abrirmos.']]],
            'fr' => ['palabras' => 'conseiller, conseillere, humain, parler a quelqu un, parler a une personne, appelez moi', 'pasos' => [
                'p1' => ['texto' => "Bien sûr ! 🙌 Un membre de l'équipe va vous répondre dans un instant. En dehors des heures de bureau (heure de l'Équateur), nous répondons dès l'ouverture."]]],
            'it' => ['palabras' => 'operatore, consulente, umano, parlare con qualcuno, parlare con una persona, chiamatemi', 'pasos' => [
                'p1' => ['texto' => "Certo! 🙌 Tra un momento una persona del team ti risponde. Se è fuori orario d'ufficio (Ecuador), ti rispondiamo appena apriamo."]]],
        ];
        $D[] = ['nombre' => 'Hablar con un asesor', 'palabras' => 'asesor, asesora, humano, hablar con alguien, hablar con una persona, hablar con un asesor, llamenme, llamame', 'pasos' => $pasos, 'tr' => $tr];

        // ============================================================ 5. TIENDA GRÁFICOS vMIX (24 nov 2026, pedido de Dimitry)
        // Lo arranca el botón «¿Dudas? Escríbenos» de tienda.tukansoftware.com («…los gráficos para vMix de la Tienda Tukán…»
        // y, desde Mis compras, «compré en la Tienda Tukán (pedido N° …)»), o quien escriba vmix, marcador vmix…
        $u = 'https://tienda.tukansoftware.com';
        $pasos = [
            ['id' => 'p1', 'tipo' => 'botones', 'texto' => "¡Hola! 👋 Gracias por escribir a la *Tienda Tukán* (gráficos para vMix y OBS). ¿En qué te ayudamos?",
             'opciones' => [['Qué trae y precio', 'p2'], ['OBS y cintillos', 'p8'], ['Cómo comprar', 'p3'], ['Ya compré: ayuda', 'p4'], ['Cómo se instala', 'p5'], ['Hablar con asesor', 'p7']]],
            ['id' => 'p2', 'tipo' => 'fin', 'texto' => $vmix[0], 'etiqueta' => 'tienda vmix', 'etapa' => 'interesado'],
            ['id' => 'p3', 'tipo' => 'fin', 'etiqueta' => 'tienda vmix', 'etapa' => 'interesado',
             'texto' => "🛒 Así compras:\n1. Entra a $u y elige el estilo y el deporte.\n2. Crea tu cuenta con tu correo y una contraseña.\n3. Paga con tarjeta (en dólares).\n4. Al instante te llega un correo y bajas todo en *Mis compras*: un solo zip con UTC Edición QF, tu Diseñador, los paneles y el manual.\n\nPor ser un producto digital que se entrega al instante, no hay reembolsos. Si tienes otra duda, escribe *asesor*."],
            ['id' => 'p4', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p6', 'etiqueta' => 'soporte tienda',
             'texto' => "Con gusto te ayudamos 🙌 Cuéntanos en un solo mensaje tu *número de pedido* (o el correo de tu cuenta) y *qué pasa*. Si puedes, después envía una foto de la pantalla."],
            ['id' => 'p5', 'tipo' => 'fin', 'etiqueta' => 'tienda vmix',
             'texto' => "🛠️ La guía paso a paso está aquí:\n$u/instalar\n\nEn resumen: descomprime el zip en una carpeta fija (por ejemplo C:\\UTC QF) y abre primero «LEEME - Empieza aqui.txt». Después abre vMix y luego vMixController.exe. Todo viene explicado en el *Manual de operaciones QF.pdf*.\n\nSi te trabas, escribe *asesor*."],
            ['id' => 'p6', 'tipo' => 'persona', 'texto' => "¡Gracias! 🙏 Ya lo pasamos al equipo. Te contestamos lo antes posible en horario de oficina (Ecuador)."],
            ['id' => 'p7', 'tipo' => 'persona', 'etiqueta' => 'pidio asesor', 'texto' => "¡Claro! 🙌 En un momento te atiende una persona del equipo."],
            // (15 dic 2026) títulos para OBS y cintillos: «quiero títulos para OBS» o «cintillos de Navidad» van directo aquí
            ['id' => 'p8', 'tipo' => 'fin', 'texto' => $obs[0], 'etiqueta' => 'tienda obs', 'etapa' => 'interesado',
             'directo' => 'obs, obs studio, cintillo, cintillos, lower third, lower thirds, tarjas, bandeaux, sottopancia'],
        ];
        $tr = [
            'en' => ['palabras' => 'vmix, vmix graphics, vmix scoreboard, tukan store, graphics store, obs, obs studio, obs graphics, obs scoreboard, vmix lower thirds', 'pasos' => [
                'p1' => ['texto' => "Hi! 👋 Thanks for writing to the *Tukán Store* (vMix and OBS graphics). How can we help?",
                         'opciones' => ["What's in it and price", 'OBS and lower thirds', 'How to buy', 'I bought: need help', 'How to install', 'Talk to an agent']],
                'p2' => ['texto' => $vmix[1]],
                'p8' => ['texto' => $obs[1]],
                'p3' => ['texto' => "🛒 How to buy:\n1. Go to $u and choose the style and the sport.\n2. Create your account with your email and a password.\n3. Pay by card (in US dollars).\n4. You instantly get an email and download everything in *Mis compras* (My purchases): one zip with UTC Edición QF, your Designer, the panels and the manual.\n\nAs a digital product delivered instantly, there are no refunds. Any other question? Type *agent*."],
                'p4' => ['texto' => "Happy to help 🙌 Tell us in one message your *order number* (or your account email) and *what is happening*. If you can, then send a screenshot."],
                'p5' => ['texto' => "🛠️ The step-by-step guide is here (in Spanish):\n$u/instalar\n\nIn short: unzip the file into a fixed folder (for example C:\\UTC QF) and open «LEEME - Empieza aqui.txt» first. Then open vMix and after that vMixController.exe. Everything is explained in the *Manual de operaciones QF.pdf*.\n\nIf you get stuck, type *agent*."],
                'p6' => ['texto' => 'Thank you! 🙏 We have passed it to our team. We will reply as soon as possible during office hours (Ecuador time).'],
                'p7' => ['texto' => 'Of course! 🙌 Someone from our team will be with you shortly.'],
            ]],
            'pt' => ['palabras' => 'vmix, graficos vmix, placar vmix, loja tukan, obs, obs studio, graficos obs, placar obs, tarjas vmix', 'pasos' => [
                'p1' => ['texto' => "Olá! 👋 Obrigado por escrever para a *Loja Tukán* (gráficos para vMix e OBS). Como podemos ajudar?",
                         'opciones' => ['O que inclui e preço', 'OBS e tarjas', 'Como comprar', 'Já comprei: ajuda', 'Como instalar', 'Falar com atendente']],
                'p2' => ['texto' => $vmix[2]],
                'p8' => ['texto' => $obs[2]],
                'p3' => ['texto' => "🛒 Como comprar:\n1. Entre em $u e escolha o estilo e o esporte.\n2. Crie sua conta com seu e-mail e uma senha.\n3. Pague com cartão (em dólares).\n4. Na hora chega um e-mail e você baixa tudo em *Mis compras* (Minhas compras): um só zip com o UTC Edición QF, seu Designer, os painéis e o manual.\n\nPor ser um produto digital entregue na hora, não há reembolso. Outra dúvida? Escreva *atendente*."],
                'p4' => ['texto' => "Com prazer te ajudamos 🙌 Conte em uma só mensagem o *número do pedido* (ou o e-mail da sua conta) e *o que está acontecendo*. Se puder, depois envie uma foto da tela."],
                'p5' => ['texto' => "🛠️ O guia passo a passo está aqui (em espanhol):\n$u/instalar\n\nResumindo: descompacte o zip numa pasta fixa (por exemplo C:\\UTC QF) e abra primeiro «LEEME - Empieza aqui.txt». Depois abra o vMix e em seguida o vMixController.exe. Tudo está explicado no *Manual de operaciones QF.pdf*.\n\nSe travar, escreva *atendente*."],
                'p6' => ['texto' => 'Obrigado! 🙏 Já passamos para a equipe. Respondemos o quanto antes em horário comercial (Equador).'],
                'p7' => ['texto' => 'Claro! 🙌 Em instantes uma pessoa da equipe vai te atender.'],
            ]],
            'fr' => ['palabras' => 'vmix, habillage vmix, habillages vmix, tableau de score vmix, boutique tukan, obs, obs studio, habillage obs, bandeaux vmix', 'pasos' => [
                'p1' => ['texto' => "Bonjour ! 👋 Merci d'écrire à la *Boutique Tukán* (habillages pour vMix et OBS). Comment pouvons-nous vous aider ?",
                         'opciones' => ['Contenu et prix', 'OBS et bandeaux', 'Comment acheter', "J'ai acheté : aide", 'Comment installer', 'Parler à un conseiller']],
                'p2' => ['texto' => $vmix[3]],
                'p8' => ['texto' => $obs[3]],
                'p3' => ['texto' => "🛒 Comment acheter :\n1. Allez sur $u et choisissez le style et le sport.\n2. Créez votre compte avec votre e-mail et un mot de passe.\n3. Payez par carte (en dollars).\n4. Vous recevez aussitôt un e-mail et vous téléchargez tout dans *Mis compras* (Mes achats) : un seul zip avec UTC Edición QF, votre Designer, les panneaux et le manuel.\n\nProduit numérique livré immédiatement : pas de remboursement. Une autre question ? Écrivez *conseiller*."],
                'p4' => ['texto' => "Avec plaisir 🙌 Indiquez-nous en un seul message votre *numéro de commande* (ou l'e-mail de votre compte) et *ce qui se passe*. Si possible, envoyez ensuite une capture d'écran."],
                'p5' => ['texto' => "🛠️ Le guide pas à pas est ici (en espagnol) :\n$u/instalar\n\nEn bref : décompressez le zip dans un dossier fixe (par exemple C:\\UTC QF) et ouvrez d'abord «LEEME - Empieza aqui.txt». Ouvrez ensuite vMix, puis vMixController.exe. Tout est expliqué dans le *Manual de operaciones QF.pdf*.\n\nEn cas de blocage, écrivez *conseiller*."],
                'p6' => ['texto' => "Merci ! 🙏 Nous l'avons transmis à l'équipe. Nous répondons au plus vite pendant les heures de bureau (heure de l'Équateur)."],
                'p7' => ['texto' => "Bien sûr ! 🙌 Un membre de l'équipe va vous répondre dans un instant."],
            ]],
            'it' => ['palabras' => 'vmix, grafiche vmix, tabellone vmix, negozio tukan, obs, obs studio, grafiche obs, tabellone obs, sottopancia vmix', 'pasos' => [
                'p1' => ['texto' => "Ciao! 👋 Grazie per aver scritto al *Negozio Tukán* (grafiche per vMix e OBS). Come possiamo aiutarti?",
                         'opciones' => ['Contenuto e prezzo', 'OBS e sottopancia', 'Come acquistare', 'Ho acquistato: aiuto', 'Come installare', 'Parla con operatore']],
                'p2' => ['texto' => $vmix[4]],
                'p8' => ['texto' => $obs[4]],
                'p3' => ['texto' => "🛒 Come acquistare:\n1. Vai su $u e scegli lo stile e lo sport.\n2. Crea il tuo account con la tua email e una password.\n3. Paga con carta (in dollari).\n4. Subito ti arriva un'email e scarichi tutto in *Mis compras* (I miei acquisti): un solo zip con UTC Edición QF, il tuo Designer, i pannelli e il manuale.\n\nEssendo un prodotto digitale consegnato subito, non ci sono rimborsi. Altre domande? Scrivi *operatore*."],
                'p4' => ['texto' => "Ti aiutiamo volentieri 🙌 Scrivici in un solo messaggio il *numero d'ordine* (o l'email del tuo account) e *cosa succede*. Se puoi, poi invia una foto dello schermo."],
                'p5' => ['texto' => "🛠️ La guida passo passo è qui (in spagnolo):\n$u/instalar\n\nIn breve: estrai lo zip in una cartella fissa (per esempio C:\\UTC QF) e apri prima «LEEME - Empieza aqui.txt». Poi apri vMix e dopo vMixController.exe. È tutto spiegato nel *Manual de operaciones QF.pdf*.\n\nSe ti blocchi, scrivi *operatore*."],
                'p6' => ['texto' => "Grazie! 🙏 L'abbiamo passato al team. Ti rispondiamo il prima possibile in orario d'ufficio (Ecuador)."],
                'p7' => ['texto' => 'Certo! 🙌 Tra un momento una persona del team ti risponde.'],
            ]],
        ];
        $D[] = ['nombre' => 'Tienda gráficos vMix', 'palabras' => 'vmix, graficos vmix, graficos para vmix, graficos de vmix, marcador vmix, marcadores vmix, titulos vmix, tienda tukan, tienda de graficos, utc edicion qf, utc qf, disenador qf, compre en la tienda, obs, obs studio, titulos obs, titulos para obs, graficos obs, graficos para obs, marcador obs, marcadores obs, cintillos vmix, cintillos para vmix, cintillos animados', 'pasos' => $pasos, 'tr' => $tr];
        // ============================================================ 6. TÍTULOS vMIX A MEDIDA (29 nov 2026, pedido de Dimitry)
        // Lo arranca el formulario «Títulos a medida» de tienda.tukansoftware.com («Hola Tukán 👋 Quiero *títulos vMix a medida*
        // (solicitud N° … de la Tienda Tukán)…») o quien escriba «títulos a medida», «gráficos exclusivos»…
        // Gana al de la tienda aunque el mensaje diga «vMix»: Flujos::elegir prefiere la palabra más larga.
        $pasos = [
            ['id' => 'p1', 'tipo' => 'botones', 'etiqueta' => 'titulos a medida', 'etapa' => 'interesado',
             'texto' => "¡Hola! 👋 Gracias por pedir *títulos vMix a medida* 🎨. Los diseñamos exclusivos para ti (tus colores, tu marca, tu deporte o evento) y te los entregamos listos para vMix con su panel UTC.\n\n¿Qué tipo de título necesitas?",
             'opciones' => [['Marcador deportivo', 'p2'], ['Paquete deportivo', 'p5'], ['Créditos y lower thirds', 'p6'], ['Evento o empresa', 'p7'], ['Otro', 'p8']]],
            ['id' => 'p2', 'tipo' => 'mensaje', 'siguiente' => 'p3', 'etiqueta' => 'a medida marcador', 'etapa' => 'interesado',
             'texto' => "⏱️ *Marcador deportivo*: reloj, goles o puntos, faltas, tiempos, posesión y lo que use tu deporte, con tus colores y escudos."],
            ['id' => 'p5', 'tipo' => 'mensaje', 'siguiente' => 'p3', 'etiqueta' => 'a medida paquete deportivo', 'etapa' => 'interesado',
             'texto' => "🏆 *Paquete deportivo*: marcador, alineaciones, cambios, tarjetas, repeticiones, intro y transiciones (stingers), todo con la misma imagen."],
            ['id' => 'p6', 'tipo' => 'mensaje', 'siguiente' => 'p3', 'etiqueta' => 'a medida creditos', 'etapa' => 'interesado',
             'texto' => "🎙️ *Créditos y lower thirds*: nombres y cargos, redes sociales, cintillos de noticias o avisos, con tu marca."],
            ['id' => 'p7', 'tipo' => 'mensaje', 'siguiente' => 'p3', 'etiqueta' => 'a medida evento', 'etapa' => 'interesado',
             'texto' => "🎬 *Evento o empresa*: apertura, cortinillas, cintillos, contadores regresivos y espacios para patrocinadores."],
            ['id' => 'p8', 'tipo' => 'mensaje', 'siguiente' => 'p3', 'etiqueta' => 'a medida otro', 'etapa' => 'interesado',
             'texto' => "✨ ¡Perfecto! Cuéntanos qué tienes en mente y lo diseñamos."],
            ['id' => 'p3', 'tipo' => 'pregunta', 'guardar' => 'notas', 'siguiente' => 'p4',
             'texto' => "Cuéntanos en un solo mensaje: deporte o evento, nombre del equipo, liga o empresa, colores y si tienes logo, y para qué fecha lo necesitas.\n\nSi tienes referencias (fotos o videos de títulos que te gusten), envíalas después de este mensaje."],
            // Sin precio fijo: cada diseño a medida se cotiza según el proyecto (Dimitry, 29 nov 2026)
            ['id' => 'p4', 'tipo' => 'persona',
             'texto' => "¡Gracias! 🙌 Una persona del equipo revisa tu pedido y te manda la cotización. Cada diseño a medida se *cotiza de acuerdo a tu proyecto*, antes de empezar."],
        ];
        $tr = [
            'en' => ['palabras' => 'custom vmix graphics, custom graphics, custom titles, exclusive graphics, exclusive titles, bespoke graphics, made to order graphics', 'pasos' => [
                'p1' => ['texto' => "Hi! 👋 Thanks for asking for *custom vMix titles* 🎨. We design them exclusively for you (your colors, your brand, your sport or event) and deliver them ready for vMix with their UTC panel.\n\nWhat kind of title do you need?",
                         'opciones' => ['Sports scoreboard', 'Sports package', 'Credits & lower thirds', 'Event or company', 'Other']],
                'p2' => ['texto' => "⏱️ *Sports scoreboard*: clock, goals or points, fouls, periods, possession and whatever your sport uses, with your colors and crests."],
                'p5' => ['texto' => "🏆 *Sports package*: scoreboard, line-ups, substitutions, cards, replays, intro and transitions (stingers), all with the same look."],
                'p6' => ['texto' => "🎙️ *Credits and lower thirds*: names and roles, social media, news or announcement tickers, with your brand."],
                'p7' => ['texto' => "🎬 *Event or company*: opener, wipes, tickers, countdowns and spaces for sponsors."],
                'p8' => ['texto' => "✨ Great! Tell us what you have in mind and we will design it."],
                'p3' => ['texto' => "Tell us in one message: sport or event, name of the team, league or company, colors and whether you have a logo, and the date you need it by.\n\nIf you have references (photos or videos of titles you like), send them after this message."],
                'p4' => ['texto' => "Thank you! 🙌 Someone from our team will review your request and send you a quote. Each custom design is *quoted according to your project*, before we start."],
            ]],
            'pt' => ['palabras' => 'graficos vmix personalizados, graficos personalizados, titulos personalizados, graficos exclusivos, titulos exclusivos, sob medida', 'pasos' => [
                'p1' => ['texto' => "Olá! 👋 Obrigado por pedir *títulos vMix sob medida* 🎨. Nós os criamos exclusivos para você (suas cores, sua marca, seu esporte ou evento) e entregamos prontos para o vMix com o painel UTC.\n\nQue tipo de título você precisa?",
                         'opciones' => ['Placar esportivo', 'Pacote esportivo', 'Créditos e lower thirds', 'Evento ou empresa', 'Outro']],
                'p2' => ['texto' => "⏱️ *Placar esportivo*: cronômetro, gols ou pontos, faltas, tempos, posse de bola e o que o seu esporte usar, com suas cores e escudos."],
                'p5' => ['texto' => "🏆 *Pacote esportivo*: placar, escalações, substituições, cartões, replays, abertura e transições (stingers), tudo com a mesma identidade."],
                'p6' => ['texto' => "🎙️ *Créditos e lower thirds*: nomes e cargos, redes sociais, faixas de notícias ou avisos, com a sua marca."],
                'p7' => ['texto' => "🎬 *Evento ou empresa*: abertura, vinhetas, faixas, contagens regressivas e espaços para patrocinadores."],
                'p8' => ['texto' => "✨ Perfeito! Conte o que você tem em mente e nós criamos."],
                'p3' => ['texto' => "Conte em uma só mensagem: esporte ou evento, nome do time, liga ou empresa, cores e se tem logo, e para quando precisa.\n\nSe tiver referências (fotos ou vídeos de títulos que você gosta), envie depois desta mensagem."],
                'p4' => ['texto' => "Obrigado! 🙌 Uma pessoa da equipe revisa o seu pedido e envia o orçamento. Cada design sob medida é *orçado de acordo com o seu projeto*, antes de começar."],
            ]],
            'fr' => ['palabras' => 'habillage vmix sur mesure, habillage sur mesure, titres sur mesure, habillage personnalise, titres personnalises, habillage exclusif, sur mesure', 'pasos' => [
                'p1' => ['texto' => "Bonjour ! 👋 Merci de demander des *titres vMix sur mesure* 🎨. Nous les créons en exclusivité pour vous (vos couleurs, votre marque, votre sport ou événement) et les livrons prêts pour vMix avec leur panneau UTC.\n\nDe quel type de titre avez-vous besoin ?",
                         'opciones' => ['Tableau de score', 'Pack sportif', 'Crédits et bandeaux', 'Événement ou entreprise', 'Autre']],
                'p2' => ['texto' => "⏱️ *Tableau de score* : chrono, buts ou points, fautes, périodes, possession et tout ce qu'utilise votre sport, avec vos couleurs et écussons."],
                'p5' => ['texto' => "🏆 *Pack sportif* : tableau de score, compositions, changements, cartons, ralentis, générique et transitions (stingers), le tout avec la même identité."],
                'p6' => ['texto' => "🎙️ *Crédits et bandeaux* : noms et fonctions, réseaux sociaux, bandeaux d'infos ou d'annonces, avec votre marque."],
                'p7' => ['texto' => "🎬 *Événement ou entreprise* : ouverture, volets, bandeaux, comptes à rebours et espaces pour les sponsors."],
                'p8' => ['texto' => "✨ Parfait ! Dites-nous ce que vous avez en tête et nous le concevons."],
                'p3' => ['texto' => "Indiquez-nous en un seul message : sport ou événement, nom de l'équipe, de la ligue ou de l'entreprise, couleurs et si vous avez un logo, et pour quelle date vous en avez besoin.\n\nSi vous avez des références (photos ou vidéos de titres qui vous plaisent), envoyez-les après ce message."],
                'p4' => ['texto' => "Merci ! 🙌 Un membre de l'équipe examine votre demande et vous envoie un devis. Chaque création sur mesure est *chiffrée selon votre projet*, avant de commencer."],
            ]],
            'it' => ['palabras' => 'grafiche vmix su misura, grafiche su misura, titoli su misura, grafiche personalizzate, titoli personalizzati, grafiche esclusive, su misura', 'pasos' => [
                'p1' => ['texto' => "Ciao! 👋 Grazie per aver chiesto *titoli vMix su misura* 🎨. Li progettiamo in esclusiva per te (i tuoi colori, il tuo marchio, il tuo sport o evento) e te li consegniamo pronti per vMix con il loro pannello UTC.\n\nChe tipo di titolo ti serve?",
                         'opciones' => ['Tabellone sportivo', 'Pacchetto sportivo', 'Crediti e sottopancia', 'Evento o azienda', 'Altro']],
                'p2' => ['texto' => "⏱️ *Tabellone sportivo*: cronometro, gol o punti, falli, tempi, possesso e tutto ciò che usa il tuo sport, con i tuoi colori e stemmi."],
                'p5' => ['texto' => "🏆 *Pacchetto sportivo*: tabellone, formazioni, sostituzioni, cartellini, replay, sigla e transizioni (stinger), tutto con la stessa grafica."],
                'p6' => ['texto' => "🎙️ *Crediti e sottopancia*: nomi e ruoli, social, barre di notizie o avvisi, con il tuo marchio."],
                'p7' => ['texto' => "🎬 *Evento o azienda*: apertura, tendine, barre, conti alla rovescia e spazi per gli sponsor."],
                'p8' => ['texto' => "✨ Perfetto! Raccontaci cosa hai in mente e lo progettiamo."],
                'p3' => ['texto' => "Scrivici in un solo messaggio: sport o evento, nome della squadra, lega o azienda, colori e se hai un logo, e per quando ti serve.\n\nSe hai riferimenti (foto o video di titoli che ti piacciono), inviali dopo questo messaggio."],
                'p4' => ['texto' => "Grazie! 🙌 Una persona del team esamina la tua richiesta e ti invia il preventivo. Ogni design su misura viene *preventivato in base al tuo progetto*, prima di iniziare."],
            ]],
        ];
        $D[] = ['nombre' => 'Títulos vMix a medida', 'palabras' => 'titulos vmix a medida, titulos a medida, titulo a medida, graficos a medida, graficos vmix a medida, titulos exclusivos, titulo exclusivo, graficos exclusivos, titulos personalizados, graficos personalizados, diseno a medida, quiero titulos a medida', 'pasos' => $pasos, 'tr' => $tr];


        // ============================================================ 7. INFO POR PROGRAMA (30 nov 2026, pedido de Dimitry) — enlaces y QR
        // Cada programa tiene su enlace y su QR (docs/publicidad/Enlaces_y_QR_Tukan.pdf, y desde hoy también en su ficha de venta).
        // El enlace abre WhatsApp con «Hola Tukán 👋 Quiero información de <programa>». Ese mensaje antes arrancaba «Precios y planes»
        // desde el menú de tipos de negocio; ahora lo detecta el chatbot «Info <programa>» (su palabra es más larga, así que gana)
        // y manda directo la ficha y los precios de ESE programa, con su etiqueta y la etapa Cotizado. Los textos son los mismos de
        // «Precios y planes» (se copian del paso de cada programa), así que no hay que mantenerlos dos veces.
        foreach (self::infoPorPrograma($D) as $x) {
            $D[] = $x;
        }
        return $D;
    }
}
