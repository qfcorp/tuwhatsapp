<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;

/**
 * Precio TODO INCLUIDO (decisión de Dimitry, 28 oct 2026): un solo plan con todo el programa por $15 al mes más IVA
 * (10 nov 2026; antes $20; con IA $20, antes $25),
 * para romper el mercado (Mercately cobra desde $299). El ÚNICO extra que se cobra aparte es la IA
 * (asistente que sugiere y resume + agente IA que contesta solo 24/7), unos $5 más.
 *
 * Todo lo demás (campañas, varios agentes, reparto automático, embudo, seguimientos, reportes, enlaces y QR, integraciones,
 * catálogo, pedidos, cobros, cotizaciones en PDF, chatbots por pasos, campos personalizados, anuncios, tiendas Shopify y
 * WooCommerce, app en el celular) viene siempre: Modulos::activo() devuelve true para cualquier clave que no sea un extra.
 * La cuenta de Tukán (empresa 1) tiene todo siempre.
 */
final class Modulos
{
    /** Extras que se encienden o apagan por cliente: clave => [nombre, para qué sirve, rutas que necesita] */
    public const LISTA = [
        'ia' => ['Asistente con IA y agente que contesta solo',
                 'Agente con IA que contesta solo las 24 horas con lo que sabe tu negocio y tu catálogo, y pasa a una persona cuando hace falta. Además sugiere respuestas, resume conversaciones, contesta preguntas sobre tu negocio ("¿quién está listo para comprar?"), arma campañas y te manda un resumen cada mañana.',
                 ['ia', 'asistente']],
        'facturacion' => ['Factura electrónica con TuFactura',
                 'Cada pedido pagado sale como factura electrónica autorizada por el SRI (a la cédula o RUC del cliente si está en sus datos; si no, a consumidor final), con un toque o sola al pagarse, y le llega por correo. Se conecta con la cuenta de TuFactura del negocio (TuFactura: Próximamente).',
                 []],   // la pantalla «tufactura» se abre igual: apagado dice «Próximamente»
        // (29 nov 2026, módulo D) Vienen incluidos en el plan Todo incluido ($0 aparte); se pueden apagar por cliente.
        'pasos_avanzados' => ['Pasos avanzados en los chatbots',
                 'Dos pasos nuevos para los chatbots: «Llamar a una dirección web» (tu sistema recibe los datos del cliente, contesta y el chatbot usa la respuesta) y «Preguntar a la IA» (necesita el extra de IA).',
                 []],
        'transcripcion' => ['Transcripción de notas de voz',
                 'Convierte en texto las notas de voz y audios que te mandan los clientes, con un botón «Ver transcripción» en el chat. Opcional: que el chatbot y la IA lo lean como si el cliente lo hubiera escrito. Con tope de minutos al mes.',
                 ['transcripcion']],
        // (4 dic 2026) Avisos de Tukán: ventana al entrar y campanita 🔔 para los administradores, con los mensajes que Tukán Software
        // manda desde el Panel Tukán Central. Sin precio, incluido en los dos planes; se apaga por cliente. (No se llama «avisos»: ya existen
        // los avisos del celular y por correo.) El cliente no lo ve en «Qué incluye» (OCULTOS_AL_CLIENTE).
        'avisos_tukan' => ['Avisos de Tukán',
                 'Ventana al entrar (máximo una por día) y campanita 🔔 para los administradores, con las novedades, promociones y recordatorios que manda Tukán Software.',
                 []],
        // (11 dic 2026) Bienvenida de Tukán (src/tukan_bienvenida.php): saludo con botón al WhatsApp de soporte de Tukán al administrador de una cuenta
        // nueva (30 días o menos). Sin precio, incluido en los dos planes; se apaga por cliente. El cliente no lo ve en «Qué incluye» (OCULTOS_AL_CLIENTE).
        'bienvenida_tukan' => ['Bienvenida de Tukán',
                 'Al crear la cuenta, saluda al dueño y le ofrece ayuda de Tukán Software por WhatsApp en sus primeros pasos. Va en todos los planes; se puede apagar.',
                 []],
        // (6 dic 2026, voz) «Dímelo por voz» (src/Voz.php): va dentro del extra de IA (necesita `ia`; sin él se ve «necesita el extra de IA»). Precio 0.
        'voz' => ['Dímelo por voz',
                 'Da órdenes por nota de voz o por texto desde tu celular o desde el panel («cotízale a Ana 2 cortes», «recuérdales a los que deben») y recibe el borrador listo para aprobar con un toque. Nada se manda sin tu aprobación. Necesita el extra de IA.',
                 ['voz']],
        // (6 dic 2026, resenas) Reseñas de Google: pedirlas por WhatsApp (sola o con un botón), enlace con conteo de toques y respuesta sugerida por la IA.
        'resenas' => ['Reseñas de Google',
                 'Pide la reseña de Google por WhatsApp cuando un pedido pasa a «Entregado» o una venta a «Ganado» (con espera y sin repetir), o con el botón «⭐ Pedir reseña» del chat. Cuenta cuántos tocaron el enlace y, con el extra de IA, sugiere cómo contestar cada reseña.',
                 ['resenas']],
        // (6 dic 2026, redes) Contenido para redes: plan semanal de publicaciones con IA e imagen con la línea gráfica; publica en Facebook e Instagram o se descarga.
        // Sin precio, incluido en el plan «Todo incluido + IA» (necesita el extra `ia`); se enciende o apaga por cliente.
        'redes' => ['Contenido para redes',
                 'La IA arma el plan de publicaciones de la semana (textos en el tono de tu marca, hashtags y una imagen cuadrada con tus productos). Tú las revisas y las apruebas; se publican solas en Facebook e Instagram a la hora elegida, o las descargas y las copias para publicarlas tú. Necesita el extra de IA.',
                 ['redes']],
        // (6 dic 2026) Equipo de marketing (src/RedesEquipo.php): varias páginas, la semana se arma sola cada sábado con los temas que se turnan, se aprueba
        // con un botón o diciendo «aprueba la semana», y se suman solos los programas o productos nuevos. Incluido en «Todo incluido + IA» (decisión de dimi);
        // necesita «redes». Cuesta ~1 centavo de IA al mes por página (Haiku, una consulta por semana).
        'marketing' => ['Equipo de marketing',
                 'Cada sábado arma solo las publicaciones de la semana siguiente de tus páginas de Facebook e Instagram (puedes tener varias), turnando tus productos o servicios, con imagen, tus datos de contacto al final y sin precios. Te avisa para que las apruebes con un botón o diciendo «aprueba la semana» por WhatsApp o por voz, y se publican solas a su hora. Necesita «Contenido para redes».',
                 []],
        // (6 dic 2026, recarga_ia) Recarga de IA (src/RecargaIa.php): si se acaba la IA del mes, el administrador recarga al instante con tarjeta
        // (Panel Tukán Central + Plux) y la IA sigue ese mismo mes. Incluido en el plan con IA (precio 0: se cobra cada recarga). Necesita `ia`.
        // (11 dic 2026) «Achicar enlaces» con el acortador propio (src/Acortador.php): ec.qfproducciones.com, ir.tukansoftware.com o ir.qfcorp.pro.
        // Solo a pedido (va APAGADO, ni la demo lo trae): son direcciones de Tukán/QF. La cuenta de Tukán lo tiene siempre. Oculto al cliente.
        'acortador' => ['Achicar enlaces',
                 'Convierte enlaces largos en cortos (ec.qfproducciones.com, ir.tukansoftware.com o ir.qfcorp.pro): pantalla para achicar, botón «Achicar enlaces» en las cajas de mensajes y, si se prende, los mensajes salen con los enlaces achicados solos.',
                 ['acortador', 'acortador_texto']],
        'recarga_ia' => ['Recarga de IA',
                 'Si la IA del mes se acaba antes de fin de mes, el administrador toca «Recargar IA» y paga al instante con tarjeta: la IA sigue funcionando ese mismo mes, sin esperar ni llamar a Tukán. Muestra cuánto se lleva usado y el historial de recargas. Necesita el extra de IA.',
                 []],
    ];

    /** Módulos que no se muestran al cliente en «Qué incluye» ni en el detalle del plan (no se venden: vienen siempre). */
    public const OCULTOS_AL_CLIENTE = ['avisos_tukan', 'bienvenida_tukan', 'acortador'];

    /** Vienen APAGADOS, ni la demo ni ningún plan los traen (9 nov 2026): la factura electrónica se enciende como extra. */
    public const SOLO_A_PEDIDO = ['facturacion', 'acortador'];

    /**
     * Planes de venta (precio mensual en dólares, sin IVA, sin contrato; Meta cobra aparte directo a la tarjeta del cliente, sin recargo).
     * clave => [nombre, precio, números, usuarios, extras incluidos, tope de IA en dólares]
     */
    public const PLANES = [
        'todo'    => ['Todo incluido', 15, 1, 50, ['pasos_avanzados', 'transcripcion', 'avisos_tukan', 'bienvenida_tukan', 'resenas'], 3],      // (10 nov 2026) antes $20; (6 dic 2026) + resenas
        'todo_ia' => ['Todo incluido + IA', 20, 1, 50, ['ia', 'pasos_avanzados', 'transcripcion', 'avisos_tukan', 'bienvenida_tukan', 'voz', 'resenas', 'redes', 'marketing', 'recarga_ia'], 3], // (10 nov 2026) antes $25; (6 dic 2026) + voz, resenas, redes, marketing
    ];

    /** Precio mensual de cada extra (dólares, sin IVA): se suma si se enciende fuera del plan y se descuenta si se apaga. */
    public const PRECIOS = ['ia' => 5, 'facturacion' => 0, 'pasos_avanzados' => 0, 'transcripcion' => 0, 'avisos_tukan' => 0, 'bienvenida_tukan' => 0, 'voz' => 0, 'resenas' => 0, 'redes' => 0, 'marketing' => 0, 'recarga_ia' => 0, 'acortador' => 0];   // (6 dic 2026) voz, resenas, redes; (11 dic 2026) acortador
    /** Ícono y grupo de cada extra (solo para mostrar en el Panel Tukán Central). */
    public const GRUPOS = ['ia' => ['✨', 'Extras'], 'facturacion' => ['🧾', 'Extras'], 'pasos_avanzados' => ['🔌', 'Automático'], 'transcripcion' => ['🎙️', 'Automático'], 'avisos_tukan' => ['🔔', 'Extras'], 'bienvenida_tukan' => ['👋', 'Extras'],
        'voz' => ['🎙️', 'Extras'], 'resenas' => ['⭐', 'Automático'], 'redes' => ['📣', 'Extras'], 'marketing' => ['📅', 'Extras'], 'recarga_ia' => ['🔋', 'Extras'], 'acortador' => ['🔗', 'Extras']];   // (6 dic 2026) voz, resenas, redes
    /** Lo que todo cliente tiene siempre (no se apaga). */
    public const BASE = [
        'Bandeja y chat con fotos, audios, notas de voz y documentos', 'Contactos (traer del celular) con campos personalizados',
        'Pendientes para enviar gratis desde el celular', 'Respuestas automáticas con botones', 'Chatbots por pasos (sin programar)',
        'Plantillas de Meta', 'Respuestas rápidas', 'Gasto en Meta con tope', 'Varios agentes con reparto automático y vista del supervisor',
        'Campañas masivas', 'Embudo de ventas', 'Seguimientos automáticos', 'Reportes y origen de cada cliente por anuncio',
        'Catálogo, carrito y pedidos en el chat', 'Enlaces de pago (Payphone, DeUna, transferencia)', 'Cotizaciones en PDF',
        'Tienda en línea: Shopify y WooCommerce', 'Enlaces, QR y botón para la web', 'Integraciones (Excel, Make, Zapier, n8n)',
        'App en el celular con avisos',
        'Diagnóstico de entregas: mensajes fallidos explicados, reintento y salud del número',   // clave `diagnostico` (29 nov 2026): viene siempre
        'Formularios de WhatsApp (Flows): crear, enviar y recibir respuestas',
    ];

    /**
     * Pone el plan: números, usuarios y tope de IA, y sus extras.
     * $modulos: si viene, se encienden esos en vez de los del plan (demo con todo, o cambiar de plan conservando lo encendido).
     */
    public static function aplicarPlan(PDO $db, int $empresaId, string $plan, ?array $modulos = null): array
    {
        if (!isset(self::PLANES[$plan])) {
            throw new \RuntimeException('Ese plan no existe.');
        }
        [, , $numeros, $usuarios, $delPlan, $ia] = self::PLANES[$plan];
        $db->prepare('UPDATE empresas SET plan = ?, modulos = ?, max_numeros = GREATEST(max_numeros, ?), max_usuarios = GREATEST(max_usuarios, ?), ia_tope = ? WHERE id = ?')
           ->execute([$plan, implode(',', self::limpiar($modulos ?? $delPlan)), $numeros, $usuarios, $ia, $empresaId]);
        return self::PLANES[$plan];
    }

    /**
     * El plan de una empresa: el guardado; si no hay o es uno viejo (básico, negocio, pro), el que tiene esos mismos extras.
     */
    public static function planDe(array $e): string
    {
        if (isset(self::PLANES[(string) ($e['plan'] ?? '')])) {
            return (string) $e['plan'];
        }
        return self::activo($e, 'ia') ? 'todo_ia' : 'todo';
    }

    /**
     * Precio del mes: plan + extras encendidos fuera del plan − extras del plan apagados (mínimo 0).
     * @return array{plan:string, del_plan:list<string>, extra:list<string>, quitados:list<string>, activos:list<string>,
     *               precio_plan:float, precio_extra:float, descuento:float, mensual:float}
     */
    public static function detalle(array $e, ?string $plan = null): array
    {
        $plan ??= self::planDe($e);
        $delPlan = self::PLANES[$plan][4];
        $activos = self::deEmpresa($e);
        $extra = array_values(array_diff($activos, $delPlan));
        $quitados = array_values(array_diff($delPlan, $activos));
        $pp = (float) self::PLANES[$plan][1];
        $pe = (float) array_sum(array_map(fn ($m) => self::PRECIOS[$m] ?? 0, $extra));
        $de = (float) array_sum(array_map(fn ($m) => self::PRECIOS[$m] ?? 0, $quitados));
        return ['plan' => $plan, 'del_plan' => array_values(self::limpiar($delPlan)), 'extra' => $extra, 'quitados' => $quitados, 'activos' => $activos,
                'precio_plan' => round($pp, 2), 'precio_extra' => round($pe, 2), 'descuento' => round($de, 2), 'mensual' => round(max(0, $pp + $pe - $de), 2)];
    }

    /** Lo que se enciende al crear una demo: todo, para que el cliente vea el programa completo (incluida la IA). */
    public static function todos(): array
    {
        return array_values(array_diff(array_keys(self::LISTA), self::SOLO_A_PEDIDO));   // la factura electrónica va a pedido
    }

    /** @return list<string> extras encendidos */
    public static function deEmpresa(?array $e): array
    {
        if (!$e) {
            return [];
        }
        if ((int) $e['id'] === Empresas::TUKAN) {   // la cuenta de Tukán: todo, y la factura electrónica si se encendió
            return array_values(array_unique(array_merge(self::todos(), ['acortador'], self::limpiar((string) ($e['modulos'] ?? '')))));   // (11 dic 2026) + acortador
        }
        return self::limpiar((string) ($e['modulos'] ?? ''));
    }

    /** ¿Tiene esta función? Todo lo que no es un extra viene siempre incluido. */
    public static function activo(?array $e, string $clave): bool
    {
        if (!isset(self::LISTA[$clave])) {
            return $e !== null;
        }
        return in_array($clave, self::deEmpresa($e), true);
    }

    /** Ruta del panel que pertenece a un extra apagado. */
    public static function rutaBloqueada(?array $e, string $ruta): ?string
    {
        foreach (self::LISTA as $clave => [$nombre, , $rutas]) {
            if (in_array($ruta, $rutas, true) && !self::activo($e, $clave)) {
                return $nombre;
            }
        }
        return null;
    }

    /** @return list<string> solo claves válidas, sin repetir */
    public static function limpiar(string|array $v): array
    {
        $lista = is_array($v) ? $v : explode(',', $v);
        $r = [];
        foreach ($lista as $x) {
            $x = trim((string) $x);
            if (isset(self::LISTA[$x]) && !in_array($x, $r, true)) {
                $r[] = $x;
            }
        }
        return $r;
    }

    public static function guardar(PDO $db, int $empresaId, array $claves): void
    {
        $db->prepare('UPDATE empresas SET modulos = ? WHERE id = ?')->execute([implode(',', self::limpiar($claves)), $empresaId]);
    }
}
