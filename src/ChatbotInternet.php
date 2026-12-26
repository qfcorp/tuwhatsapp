<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;
use RuntimeException;

/**
 * (26 dic 2026, pedido de Dimitry) Bot de ayuda del internet que se vende en los conciertos (portal wifi.tukanec.com, repo
 * qfcorp/wifi-conciertos): precio y fecha, dónde funciona, cómo conectarse, «mi código no sirve» y pedidos de devolución.
 *
 * Es UN chatbot aparte: arranca solo con sus propias frases y no toca los demás. Se instala APAGADO.
 *   - Precio, fecha, cupos y estado del código los contesta el portal en ese momento (pasos «web», firmados): aquí no hay precios escritos.
 *   - Las devoluciones NO las decide el bot: anota el pedido en el portal y pasa el chat a una persona. Las reglas están en
 *     PORTAL/condiciones y se cambian allá.
 *   - No usa IA. Si el portal no contesta, dice dónde mirar o pasa a una persona.
 * El portal también usa el secreto de este chatbot para avisar que se llenaron los cupos (public/aviso_internet.php).
 * Instalar, encender y apagar: deploy/chatbot_internet.php
 */
final class ChatbotInternet
{
    public const NOMBRE = 'Internet del concierto';
    public const PORTAL = 'https://wifi.tukanec.com';

    /** Frases que lo arrancan. Siempre con «internet» o «wifi»: así no le quita clientes a los programas. */
    public static function palabras(): string
    {
        $r = [];
        foreach (['internet', 'wifi', 'wi fi'] as $w) {
            foreach (['del concierto', 'para el concierto', 'en el concierto', 'del estadio', 'en el estadio', 'para el estadio'] as $d) {
                $r[] = "$w $d";
            }
            foreach (['codigo de', 'codigo del', 'devolucion de', 'devolucion del', 'devolucion de mi', 'reembolso del', 'compre', 'compre el', 'pague', 'pague el'] as $a) {
                $r[] = "$a $w";
            }
        }
        return implode(', ', $r);
    }

    /** @return list<array> pasos con la forma del editor (los que valida Flujos::limpiarPasos) */
    public static function pasos(): array
    {
        $portal = self::PORTAL;
        $botones = fn (string $id, string $texto, array $ops, array $x = []) => ['id' => $id, 'tipo' => 'botones', 'texto' => $texto,
            'op_titulo' => array_column($ops, 0), 'op_ir' => array_column($ops, 1)] + $x;
        $web = fn (string $id, string $ruta, string $texto, array $trae, string $bien, string $mal) => ['id' => $id, 'tipo' => 'web', 'texto' => $texto,
            'url' => "$portal/bot/$ruta", 'ex_ruta' => $trae, 'ex_nombre' => $trae, 'siguiente' => $bien, 'si_falla' => $mal];
        $dice = fn (string $id, string $texto, string $sigue, string $directo = '') => ['id' => $id, 'tipo' => 'mensaje', 'texto' => $texto, 'siguiente' => $sigue, 'directo' => $directo];
        $pide = fn (string $id, string $texto, string $sigue, string $directo = '') => ['id' => $id, 'tipo' => 'pregunta', 'texto' => $texto, 'guardar' => 'notas', 'siguiente' => $sigue, 'directo' => $directo];
        $noEsta = 'No encontré ese código. 🔎 Tiene 6 letras y números, y está en la página que se abrió al terminar tu pago.';
        return [
            $botones('p1', "¡Hola! 👋 Soy el asistente del *internet del concierto*.\n\n¿En qué te ayudo?", [['Precio y fecha', 'p2'], ['Dónde funciona', 'p4'], ['Cómo conectarme', 'p5'],
                ['Mi código no sirve', 'p6'], ['Pedir una devolución', 'p10'], ['Hablar con alguien', 'p20']], ['etiqueta' => 'internet concierto']),
            $web('p2', 'info', "{detalle}\n\n{n1}\n{n2}\n{n3}", ['detalle', 'n1', 'n2', 'n3'], 'p19', 'p3')
                + ['directo' => 'precio, precios, costo, cuanto cuesta, cuanto vale, cuanto es, valor, fecha, cuando es, a que hora, hora, cupo, cupos, comprar, quiero comprar, como compro, como pago'],
            $dice('p3', "En este momento no pude revisar el precio. Míralo aquí: $portal", 'p19'),
            $dice('p4', "📍 Funciona en *palco y tribuna*, debajo de las cabinas de transmisión. En otras partes del estadio la señal puede no llegar.\n\nSirve para WhatsApp, redes sociales y subir fotos y videos. Un código sirve para un celular a la vez, la noche que compraste.",
                'p19', 'donde funciona, donde sirve, donde llega, zona, palco, tribuna, general, preferencia, cobertura, senal'),
            $dice('p5', "📶 *Cómo conectarte el día del concierto*, en palco o tribuna:\n\n1. Abre los ajustes de Wi-Fi de tu celular.\n2. Conéctate a la red del concierto. Se abre sola una página.\n3. Toca *Ya tengo un código*.\n4. Escribe tu código de 6 letras y números.\n\nSi la página no se abre, entra desde el navegador a $portal",
                'p19', 'como me conecto, como conectarme, como conectarse, conectarme, como funciona, como se usa, como entro, como lo uso, no se abre la pagina, no me abre la pagina, clave del wifi'),
            $pide('p6', 'Escríbeme solo tu *código* de 6 letras y números y lo reviso ahora mismo.', 'p7',
                'no funciona, no me funciona, no sirve, no me sirve, no tengo internet, no hay internet, sin internet, no conecta, no se conecta, no me conecta, no navega, no carga, codigo, mi codigo, tengo un codigo'),
            $web('p7', 'codigo', '{estado}', ['estado'], 'p8', 'p9'),
            $botones('p8', '¿Quedó resuelto?', [['Sí, gracias', 'p22'], ['Sigue sin funcionar', 'p20'], ['Pedir devolución', 'p10']]),
            $botones('p9', $noEsta, [['Escribirlo otra vez', 'p6'], ['Perdí mi código', 'p17'], ['Hablar con alguien', 'p20']]),
            $pide('p10', "Antes de pedirla, lee en qué casos se devuelve el dinero: $portal/condiciones\n\nSi el internet funcionó pero estuvo lento, no hay devolución.\n\nPara seguir, escríbeme solo tu *código* de 6 letras y números.", 'p11',
                'devolucion, la devolucion, una devolucion, quiero devolucion, quiero la devolucion, quiero una devolucion, pedir devolucion, pedir la devolucion, devolver, devuelvan, devuelvanme, devuelvan mi dinero, devuelvanme mi dinero, reembolso, un reembolso, el reembolso, quiero un reembolso, quiero mi dinero, quiero mi plata, mi dinero, mi plata'),
            $web('p11', 'devolucion', '', ['resumen'], 'p12', 'p13'),
            $botones('p12', "{resumen}\n\n¿Anoto tu pedido de devolución? Lo revisa una persona.", [['Sí, anótalo', 'p14'], ['No, gracias', 'p19']]),
            $botones('p13', $noEsta, [['Escribirlo otra vez', 'p10'], ['Perdí mi código', 'p17'], ['Hablar con alguien', 'p20']]),
            $pide('p14', "Cuéntame en un solo mensaje *qué pasó*.\n\n🔒 No envíes números ni fotos de tu tarjeta.", 'p15'),
            $web('p15', 'motivo', '', ['caso'], 'p16', 'p18'),
            ['id' => 'p16', 'tipo' => 'persona', 'etiqueta' => 'devolucion internet',
                'texto' => "📝 Tu pedido quedó anotado con el número *{caso}*.\n\nUna persona lo revisa y te contesta por este chat. Todavía no está aprobado. Si se aprueba, el dinero vuelve por el mismo método con que pagaste."],
            $dice('p17', "Recupera tu código aquí, con la cédula y el correo que usaste al comprar: $portal/recuperar", 'p19',
                'perdi mi codigo, perdi el codigo, no tengo codigo, no tengo el codigo, no tengo mi codigo, no encuentro mi codigo, no encuentro el codigo, no me llego el codigo, no me llego mi codigo, olvide mi codigo, recuperar mi codigo'),
            ['id' => 'p18', 'tipo' => 'persona', 'texto' => 'No pude anotar tu pedido en el sistema. Tu mensaje sí llegó: una persona lo revisa y te contesta por este chat.', 'etiqueta' => 'devolucion internet'],
            $botones('p19', '¿Te ayudo en algo más?', [['Ver opciones', 'p1'], ['Hablar con alguien', 'p20'], ['No, gracias', 'p22']]),
            ['id' => 'p20', 'tipo' => 'persona', 'texto' => 'Una persona te contesta por este mismo chat. Mientras tanto, escribe qué necesitas y tu código, si tienes uno.',
                'directo' => 'persona, una persona, alguien, hablar con alguien, asesor, un asesor, humano, un humano, llamenme'],
            $dice('p21', "🐢 La velocidad se reparte entre todos los que navegan, así que baja en los momentos de más gente.\n\nPrueba esto: apaga y prende el Wi-Fi, y acércate a la parte de abajo de las cabinas de transmisión.", 'p8',
                'lento, lenta, esta lento, muy lento, esta muy lento, va lento, va muy lento, demasiado lento, internet lento, el internet esta lento, el internet esta muy lento'),
            ['id' => 'p22', 'tipo' => 'fin', 'texto' => '¡Con gusto! 🎶 Disfruta el concierto. Si necesitas algo más, escribe *internet del concierto*.'],
        ];
    }

    public static function buscar(PDO $db, ?int $lineaId = null): ?array
    {
        $st = $db->prepare('SELECT * FROM flujos WHERE nombre = ?' . ($lineaId === null ? '' : ' AND linea_id = ' . $lineaId) . ' ORDER BY activo DESC, id LIMIT 1');
        $st->execute([self::NOMBRE]);
        return $st->fetch() ?: null;
    }

    /** Lo crea APAGADO, o le vuelve a poner los textos de fábrica sin encenderlo ni apagarlo. No toca ningún otro chatbot. Devuelve su id. */
    public static function instalar(PDO $db, int $lineaId): int
    {
        $st = $db->prepare('SELECT empresa_id FROM lineas WHERE id = ?');
        $st->execute([$lineaId]);
        $empresa = $st->fetchColumn();
        if ($empresa === false) {
            throw new RuntimeException('Ese número no existe.');
        }
        PasosAvanzados::revisarPermiso(self::pasos(), Empresas::buscar($db, (int) $empresa));
        $pasos = json_encode(Flujos::limpiarPasos(self::pasos(), [], true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($f = self::buscar($db, $lineaId)) {
            $db->prepare("UPDATE flujos SET disparador = 'palabras', palabras = ?, pasos = ? WHERE id = ?")->execute([self::palabras(), $pasos, $f['id']]);
            return (int) $f['id'];
        }
        $st = $db->prepare("INSERT INTO flujos (linea_id, nombre, activo, disparador, palabras, pasos) VALUES (?, ?, false, 'palabras', ?, ?) RETURNING id");
        $st->execute([$lineaId, self::NOMBRE, self::palabras(), $pasos]);
        return (int) $st->fetchColumn();
    }

    public static function encender(PDO $db, int $lineaId, bool $si): void
    {
        $f = self::buscar($db, $lineaId) ?? throw new RuntimeException('Primero instala el bot.');
        $db->prepare('UPDATE flujos SET activo = ? WHERE id = ?')->execute([$si ? 't' : 'f', $f['id']]);
    }

    /**
     * Avisos del portal: se llenaron los cupos de la preventa («cupos_llenos»), u otro con su título y texto («aviso», por ejemplo que
     * el router del estadio no responde). Va a los administradores de la cuenta por la app Tukán Mensajes, el
     * navegador y Telegram (gratis, no es un WhatsApp).
     * @return array{0:int, 1:array} [código HTTP, respuesta]
     */
    public static function aviso(PDO $db, string $cuerpo, string $ts, string $firma, ?int $ahora = null): array
    {
        $f = self::buscar($db);
        $secreto = $f ? Cifrado::descifrar((string) $f['web_secreto']) : '';
        if ($secreto === '' || !ctype_digit($ts) || abs(($ahora ?? time()) - (int) $ts) > 300 || !hash_equals(LlamadaWeb::firmar($secreto, $ts, $cuerpo), $firma)) {
            return [401, ['ok' => false]];
        }
        $d = json_decode($cuerpo, true);
        $limpio = fn (string $k): string => PasosAvanzados::limpioValor(is_string($d[$k] ?? null) ? $d[$k] : '');
        $evento = is_array($d) ? ($d['evento'] ?? '') : '';
        if ($evento === 'cupos_llenos' && is_int($d['cupos'] ?? null)) {
            [$titulo, $texto] = ['Se llenaron los ' . $d['cupos'] . ' cupos de la preventa', $limpio('concierto') . '. Decide si abres más cupos para el día del concierto.'];
            [$icono, $tag] = ['🎟️', (string) (int) ($d['id'] ?? 0)];
        } elseif ($evento === 'aviso' && $limpio('titulo') !== '') {
            [$titulo, $texto] = [$limpio('titulo'), $limpio('texto')];
            [$icono, $tag] = ['📡', 'aviso-' . crc32($titulo)];
        } else {
            return [422, ['ok' => false]];
        }
        $st = $db->prepare("SELECT u.id, l.empresa_id FROM lineas l JOIN usuarios u ON u.empresa_id = l.empresa_id AND u.activo AND u.rol = 'admin' WHERE l.id = ?");
        $st->execute([$f['linea_id']]);
        $admins = $st->fetchAll();
        if (!$admins) {
            return [503, ['ok' => false, 'entregados' => 0]];
        }
        $n = Push::enviar($db, array_map('intval', array_column($admins, 'id')), ['titulo' => $titulo, 'texto' => $texto, 'url' => '/?r=bandeja', 'tag' => "tuwa-internet-$tag"]);
        $n += Telegram::avisarAdmins($db, (int) $admins[0]['empresa_id'], "$icono $titulo\n$texto", '/?r=bandeja', 'Abrir WhatsApp Tukán');
        return [$n > 0 ? 200 : 503, ['ok' => $n > 0, 'entregados' => $n]];
    }
}
