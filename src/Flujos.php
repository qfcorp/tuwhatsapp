<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Chatbots por pasos, sin programar. Un chatbot (flujo) es una lista de pasos:
 *   mensaje  -> manda un texto y sigue con el siguiente paso
 *   botones  -> manda una pregunta con hasta 10 opciones (botones o lista); cada opción lleva a un paso
 *   pregunta -> pregunta algo y guarda la respuesta (nombre, nota o un campo personalizado) y sigue
 *   persona  -> manda un texto y pasa la conversación a una persona del equipo (reparto automático)
 *   fin      -> manda un texto y termina
 * Cada paso puede además poner una etiqueta y mover la conversación a una etapa del embudo.
 * (23 nov 2026) Cada paso puede llevar un archivo (PDF, foto o video): se manda justo antes del texto del paso.
 * "siguiente" vacío = el paso que sigue en la lista; "fin" = terminar.
 * (9 dic 2026, pedido de Dimitry) «Ir directo aquí si el mensaje dice…» (campo 'directo' del paso): si el mensaje que arranca el
 * chatbot (o lo que el cliente escribe en vez de tocar un botón) ya trae una de esas palabras, el chatbot salta a ese paso sin
 * hacer las preguntas de antes. Ej.: «quiero una demo de TuSalón para mi peluquería» → directo a la demo de TuSalón.
 * Si varias coinciden, gana la palabra más larga («peluquería de mascotas» le gana a «peluquería»).
 *
 * Arranca cuando el cliente escribe una palabra clave (disparador "palabras") o en su primer mensaje (disparador "nuevo").
 * Mientras espera una respuesta, el estado queda en el contacto (flujo_id, flujo_paso) por 24 horas.
 * Tiene prioridad sobre el agente con IA y sobre el menú de respuestas automáticas. Nunca contesta a contactos personales
 * ni a quien está siendo atendido por una persona.
 */
final class Flujos
{
    public const TIPOS = ['mensaje' => 'Mensaje', 'botones' => 'Pregunta con botones', 'pregunta' => 'Pregunta abierta (guarda la respuesta)',
                          'persona' => 'Pasar a una persona', 'fin' => 'Terminar',
                          'formulario' => 'Enviar un formulario de WhatsApp',
                          'web' => 'Llamar a una dirección web', 'ia' => 'Preguntar a la IA'];   // web e ia: módulo pasos_avanzados (src/PasosAvanzados.php)
    public const MAX_PASOS = 40;
    /** Lo que se puede adjuntar a un paso (lo demás de Archivos::TIPOS, como audios o stickers, no). */
    public const TIPOS_ARCHIVO = ['documento', 'imagen', 'video'];
    private const MAX_SEGUIDOS = 8;
    /** {variables} del turno en curso (campos del contacto + lo que sacan los pasos web/ia); las pone avanzar() y las usa rellenar(). */
    private static array $vars = [];

    // ------------------------------------------------------------------ guardar y leer

    /** @return list<array> */
    /**
     * Qué chatbot arranca con este mensaje (null = ninguno). Recorre los chatbots encendidos en orden (lista()).
     * (29 nov 2026, pedido de Dimitry) Entre los de palabras gana el de la palabra MÁS ESPECÍFICA (la más larga que aparece),
     * no el primero: lo que viene del formulario «Títulos a medida» de la tienda dice «títulos vMix a medida» y debe ir a ese
     * chatbot, no al de la tienda (que arranca con «vmix»). Empate: el primero de la lista. Un chatbot «nuevo» (primer mensaje)
     * gana como antes si está antes en la lista que el primer chatbot de palabras que coincide.
     */
    public static function elegir(array $flujos, string $texto, string $idioma, bool $primerMensaje): ?array
    {
        $mejor = null;
        $largo = 0;
        foreach ($flujos as $f) {
            if (!$f['activo']) {
                continue;
            }
            if ($f['disparador'] === 'nuevo') {
                if ($primerMensaje && $mejor === null) {
                    return $f;
                }
                continue;
            }
            if ($f['disparador'] === 'palabras') {
                $n = Reglas::palabraMasLarga($texto, Traducir::palabrasFlujo($f, $idioma));   // las del español + las de su idioma
                if ($n > $largo) {
                    $mejor = $f;
                    $largo = $n;
                }
            }
        }
        return $mejor;
    }

    public static function lista(PDO $db, int $lineaId): array
    {
        $st = $db->prepare('SELECT * FROM flujos WHERE linea_id = ? ORDER BY activo DESC, id');
        $st->execute([$lineaId]);
        return $st->fetchAll();
    }

    public static function buscar(PDO $db, int $lineaId, int $id): ?array
    {
        $st = $db->prepare('SELECT * FROM flujos WHERE id = ? AND linea_id = ?');
        $st->execute([$id, $lineaId]);
        return $st->fetch() ?: null;
    }

    /** @return list<array> pasos guardados */
    public static function pasos(array $flujo): array
    {
        $p = json_decode((string) $flujo['pasos'], true);
        return is_array($p) ? array_values(array_filter($p, 'is_array')) : [];
    }

    /** Chatbot nuevo con un ejemplo de 3 pasos para que se entienda cómo funciona. */
    public static function crear(PDO $db, int $lineaId, string $nombre, string $disparador = 'palabras', string $palabras = ''): int
    {
        $nombre = trim($nombre);
        if ($nombre === '') {
            throw new RuntimeException('Escribe un nombre para el chatbot (ejemplo: Bienvenida).');
        }
        $ejemplo = [
            ['id' => 'p1', 'tipo' => 'botones', 'texto' => '¡Hola! 👋 Soy el asistente de ' . '{negocio}' . '. ¿En qué te ayudo?',
             'opciones' => [['titulo' => 'Ver productos', 'ir_a' => 'p2'], ['titulo' => 'Hablar con alguien', 'ir_a' => 'p3']]],
            ['id' => 'p2', 'tipo' => 'fin', 'texto' => 'Escribe "catálogo" o dime qué buscas y te ayudo.'],
            ['id' => 'p3', 'tipo' => 'persona', 'texto' => 'Perfecto, en un momento te atiende una persona del equipo.'],
        ];
        // Sin traducciones: si el negocio cambia el español, una traducción hecha de antemano quedaría desfasada.
        // Las traducciones se escriben (o se traducen con IA) cuando el chatbot ya está listo.
        $st = $db->prepare('INSERT INTO flujos (linea_id, nombre, disparador, palabras, pasos) VALUES (?, ?, ?, ?, ?) RETURNING id');
        $st->execute([$lineaId, mb_substr($nombre, 0, 80), in_array($disparador, ['palabras', 'nuevo'], true) ? $disparador : 'palabras',
                      implode(', ', Reglas::listaPalabras($palabras)), json_encode($ejemplo, JSON_UNESCAPED_UNICODE)]);
        return (int) $st->fetchColumn();
    }

    /**
     * Guarda el chatbot con lo que viene del editor. $d['paso'][i] = [id, tipo, texto, siguiente, guardar, etiqueta, etapa, op_titulo[], op_ir[]].
     */
    public static function guardar(PDO $db, int $lineaId, int $id, array $d, array $camposValidos = [], array $archivosNuevos = []): void
    {
        $f = self::buscar($db, $lineaId, $id);
        if (!$f) {
            throw new RuntimeException('Ese chatbot no existe.');
        }
        $d['paso'] = self::conArchivos($f, (array) ($d['paso'] ?? []), $archivosNuevos);
        $nombre = trim((string) ($d['nombre'] ?? $f['nombre']));
        $disparador = in_array($d['disparador'] ?? '', ['palabras', 'nuevo'], true) ? (string) $d['disparador'] : 'palabras';
        $palabras = implode(', ', Reglas::listaPalabras((string) ($d['palabras'] ?? '')));
        $activo = !empty($d['activo']);
        $mapaOps = [];   // por paso: índice de la opción en el formulario -> índice guardado (para alinear las traducciones)
        $pasos = self::limpiarPasos((array) ($d['paso'] ?? []), $camposValidos, $activo, $mapaOps);
        if ($nombre === '') {
            throw new RuntimeException('Escribe un nombre para el chatbot.');
        }
        if ($activo && $disparador === 'palabras' && $palabras === '') {
            throw new RuntimeException('Escribe al menos una palabra que lo active (ejemplo: hola, info, precios) o elige "Primer mensaje".');
        }
        if ($activo && !$pasos) {
            throw new RuntimeException('El chatbot no tiene pasos.');
        }
        $db->prepare('UPDATE flujos SET nombre = ?, disparador = ?, palabras = ?, pasos = ?, activo = ? WHERE id = ? AND linea_id = ?')
           ->execute([mb_substr($nombre, 0, 80), $disparador, $palabras, json_encode($pasos, JSON_UNESCAPED_UNICODE), $activo ? 't' : 'f', $id, $lineaId]);
        if (isset($d['tr_form'])) {   // (23 nov 2026) traducciones escritas a mano en el editor
            $db->prepare('UPDATE flujos SET traducciones = ? WHERE id = ? AND linea_id = ?')
               ->execute([json_encode(Traducir::limpiarFlujo((array) ($d['tr'] ?? []), $pasos, $mapaOps), JSON_UNESCAPED_UNICODE), $id, $lineaId]);
        }
    }

    /**
     * (23 nov 2026) Pone el archivo de cada paso SOLO desde fuentes de confianza: el que ya tenía guardado (por id de paso)
     * o el que se acaba de subir ($archivosNuevos[id de paso], ya revisado con Archivos::deSubida). Lo que venga escrito
     * en el formulario se ignora (así nadie apunta a un archivo de otra cuenta). "quitar_archivo" lo saca.
     */
    private static function conArchivos(array $flujo, array $crudos, array $archivosNuevos): array
    {
        $antes = [];
        foreach (self::pasos($flujo) as $p) {
            if (!empty($p['archivo'])) {
                $antes[(string) $p['id']] = $p['archivo'];
            }
        }
        foreach ($crudos as $k => $p) {
            if (!is_array($p)) {
                continue;
            }
            unset($p['archivo']);
            $pid = (string) ($p['id'] ?? '');
            if (isset($archivosNuevos[$pid])) {
                $p['archivo'] = $archivosNuevos[$pid];
            } elseif (empty($p['quitar_archivo']) && isset($antes[$pid])) {
                $p['archivo'] = $antes[$pid];
            }
            $crudos[$k] = $p;
        }
        return $crudos;
    }

    /** El archivo de un paso, limpio, o null si no sirve. */
    public static function archivoValido(mixed $a): ?array
    {
        if (!is_array($a)) {
            return null;
        }
        $ruta = (string) ($a['ruta'] ?? '');
        $tipo = (string) ($a['tipo'] ?? '');
        if (!in_array($tipo, self::TIPOS_ARCHIVO, true) || $ruta === '' || str_contains($ruta, '..') || !preg_match('#^[a-z0-9/_\-.]+$#i', $ruta)) {
            return null;
        }
        $mime = (string) ($a['mime'] ?? '');
        if (!isset(Archivos::TIPOS[$tipo][0][$mime])) {
            return null;
        }
        return ['tipo' => $tipo, 'mime' => $mime, 'nombre' => mb_substr(trim((string) ($a['nombre'] ?? '')) ?: 'archivo', 0, 120),
                'bytes' => max(0, (int) ($a['bytes'] ?? 0)), 'ruta' => $ruta];
    }

    /**
     * Valida los pasos del editor y los deja limpios. Lanza errores claros (en qué paso está el problema).
     * $estricto (chatbot encendido): cada paso necesita su mensaje y cada pregunta con botones, al menos una opción.
     */
    public static function limpiarPasos(array $crudos, array $camposValidos = [], bool $estricto = true, ?array &$mapaOps = null): array
    {
        $mapaOps = [];
        $pasos = [];
        $ids = [];
        foreach (array_values($crudos) as $p) {
            if (!is_array($p) || !empty($p['borrar'])) {
                continue;
            }
            $id = preg_match('/^p\d{1,4}$/', (string) ($p['id'] ?? '')) ? (string) $p['id'] : '';
            $tipo = (string) ($p['tipo'] ?? 'mensaje');
            $texto = trim((string) ($p['texto'] ?? ''));
            if ($id === '' || !isset(self::TIPOS[$tipo])) {
                continue;
            }
            $ids[$id] = true;
            $paso = ['id' => $id, 'tipo' => $tipo, 'texto' => mb_substr($texto, 0, 1000)];
            if (in_array($tipo, ['mensaje', 'pregunta', 'formulario', 'web', 'ia'], true)) {
                $sig = (string) ($p['siguiente'] ?? '');
                $paso['siguiente'] = $sig === 'fin' || preg_match('/^p\d{1,4}$/', $sig) ? $sig : '';
            }
            if ($tipo === 'pregunta') {
                $g = (string) ($p['guardar'] ?? 'notas');
                $paso['guardar'] = in_array($g, ['nombre', 'notas', 'correo'], true) || (str_starts_with($g, 'campo:') && in_array(substr($g, 6), $camposValidos, true)) ? $g : 'notas';
            }
            if ($tipo === 'formulario') {
                $paso += FormulariosWa::datosPaso($p);
                if ($estricto && $paso['formulario_id'] < 1) {
                    throw new RuntimeException('Paso ' . (count($pasos) + 1) . ': elige el formulario (o apaga el chatbot mientras lo armas).');
                }
            }
            if ($tipo === 'botones') {
                $ops = [];
                foreach ((array) ($p['op_titulo'] ?? []) as $k => $t) {
                    $t = trim((string) $t);
                    if ($t === '') {
                        continue;
                    }
                    $ir = (string) ($p['op_ir'][$k] ?? '');
                    if (count($ops) < 10) {
                        $mapaOps[$id][$k] = count($ops);
                    }
                    $ops[] = ['titulo' => mb_substr($t, 0, 24), 'ir_a' => $ir === 'fin' || preg_match('/^p\d{1,4}$/', $ir) ? $ir : ''];
                }
                $paso['opciones'] = array_slice($ops, 0, 10);
            }
            if (isset(PasosAvanzados::TIPOS[$tipo])) {   // web / ia (módulo pasos_avanzados)
                $paso += PasosAvanzados::limpiar($tipo, $p, $camposValidos);
            }
            if ($archivo = self::archivoValido($p['archivo'] ?? null)) {
                $paso['archivo'] = $archivo;
            }
            $etq = Contactos::limpiarEtiquetas((string) ($p['etiqueta'] ?? ''));
            if ($etq !== '') {
                $paso['etiqueta'] = $etq;
            }
            $etapa = (string) ($p['etapa'] ?? '');
            if (isset(Embudo::ETAPAS[$etapa])) {
                $paso['etapa'] = $etapa;
            }
            $directo = implode(', ', Reglas::listaPalabras((string) ($p['directo'] ?? '')));
            if ($directo !== '') {
                $paso['directo'] = $directo;
                if (!empty($p['directo_ultimo'])) {
                    $paso['directo_ultimo'] = true;
                }
            }
            $pasos[] = $paso;
        }
        if (count($pasos) > self::MAX_PASOS) {
            throw new RuntimeException('Máximo ' . self::MAX_PASOS . ' pasos por chatbot.');
        }
        foreach ($pasos as $n => $p) {
            $donde = 'Paso ' . ($n + 1);
            if ($estricto && isset(PasosAvanzados::TIPOS[$p['tipo']])) {
                PasosAvanzados::validar($p, $donde);
            }
            if ($estricto && $p['texto'] === '' && $p['tipo'] !== 'persona' && !isset(PasosAvanzados::TIPOS[$p['tipo']]) && !(isset($p['archivo']) && in_array($p['tipo'], ['mensaje', 'fin'], true))) {
                throw new RuntimeException($donde . ': escribe el mensaje (o apaga el chatbot mientras lo armas).');
            }
            if ($estricto && $p['tipo'] === 'botones' && count($p['opciones']) < 1) {
                throw new RuntimeException($donde . ': pon al menos una opción (o apaga el chatbot mientras lo armas).');
            }
            foreach (array_merge([$p['siguiente'] ?? '', $p['si_falla'] ?? ''], array_column($p['opciones'] ?? [], 'ir_a')) as $destino) {
                if ($destino !== '' && $destino !== 'fin' && !isset($ids[$destino])) {
                    throw new RuntimeException($donde . ': lleva a un paso que ya no existe. Elige otro.');
                }
            }
        }
        return $pasos;
    }

    /**
     * "+ Agregar paso": los pasos del formulario ya limpios + uno nuevo vacío al final, y el chatbot apagado mientras se arma.
     * (23 nov 2026, revisión) El id nuevo nunca reutiliza el de un paso guardado o marcado para borrar (si no, heredaría su
     * adjunto), y "Quitar el adjunto" se respeta también aquí.
     */
    public static function conPasoNuevo(array $flujo, array $datos, array $camposValidos = []): array
    {
        $crudos = (array) ($datos['paso'] ?? []);
        $quitar = [];
        foreach ($crudos as $p) {
            if (is_array($p) && !empty($p['quitar_archivo'])) {
                $quitar[(string) ($p['id'] ?? '')] = true;
            }
        }
        $actuales = self::limpiarPasos($crudos, $camposValidos, false, $mapaOps);
        if (isset($datos['tr_form'])) {   // las opciones se renumeran: las traducciones van alineadas con ellas
            $datos['tr'] = Traducir::limpiarFlujo((array) ($datos['tr'] ?? []), $actuales, $mapaOps);
        }
        $nuevo = self::idNuevo(array_merge($actuales, array_filter($crudos, 'is_array'), self::pasos($flujo)));
        $datos['paso'] = array_merge(array_map(fn ($x) => $x + ['op_titulo' => array_column($x['opciones'] ?? [], 'titulo'), 'op_ir' => array_column($x['opciones'] ?? [], 'ir_a')]
                                                      + PasosAvanzados::aFormulario($x) + (isset($quitar[$x['id']]) ? ['quitar_archivo' => '1'] : []), $actuales),
                                     [['id' => $nuevo, 'tipo' => 'mensaje', 'texto' => '']]);
        $datos['activo'] = '';
        return $datos;
    }

    /** Id para un paso nuevo (p1, p2…, el siguiente libre). */
    public static function idNuevo(array $pasos): string
    {
        $max = 0;
        foreach ($pasos as $p) {
            $max = max($max, (int) substr((string) ($p['id'] ?? 'p0'), 1));
        }
        return 'p' . ($max + 1);
    }

    public static function borrar(PDO $db, int $lineaId, int $id): void
    {
        $db->prepare('DELETE FROM flujos WHERE id = ? AND linea_id = ?')->execute([$id, $lineaId]);
    }

    // ------------------------------------------------------------------ el motor (sin base ni Meta: fácil de probar)

    /**
     * Avanza el chatbot.
     * @param ?string $esperando paso que esperaba respuesta (null = empezar)
     * @return array{salidas:list<array>, esperando:?string, guardar:list<array{0:string,1:string}>, etiquetas:list<string>, etapa:?string, persona:bool, fin:bool}
     */
    public static function avanzar(int $flujoId, array $pasos, ?string $esperando, string $texto, string $idBoton = '', ?callable $validar = null, string $negocio = '', string $idioma = 'es', ?callable $activo = null, array $vars = []): array
    {
        self::$vars = $vars;   // $activo: ejecutor de los pasos web/ia (PasosAvanzados::ejecutor); sin él esos pasos siguen por «si falla»
        $r = ['salidas' => [], 'esperando' => null, 'guardar' => [], 'etiquetas' => [], 'etapa' => null, 'persona' => false, 'fin' => false];
        $porId = [];
        foreach ($pasos as $i => $p) {
            $porId[$p['id']] = $i;
        }
        if (!$pasos) {
            $r['fin'] = true;
            return $r;
        }
        $ir = null;
        if ($esperando === null || !isset($porId[$esperando])) {
            $ir = self::pasoDirecto($pasos, $texto) ?? $pasos[0]['id'];   // (9 dic 2026) si ya dijo qué quiere, va directo
        } else {
            $p = $pasos[$porId[$esperando]];
            if ($p['tipo'] === 'botones') {
                $k = self::opcionTocada($flujoId, $p, $texto, $idBoton);
                if ($k === null && $idBoton === '' && ($d = self::pasoDirecto($pasos, $texto, $p['id'])) !== null) {
                    $ir = $d;   // escribió «peluquería» en vez de tocar «Belleza y spa»: directo a ese paso
                } elseif ($k === null) {   // no eligió una opción: se repite la pregunta
                    $r['salidas'][] = self::salidaBotones($flujoId, $p, FrasesCliente::t('elige_boton', $idioma), $negocio);
                    $r['esperando'] = $p['id'];
                    return $r;
                } else {
                    $ir = self::destino($pasos, $porId, $p['id'], (string) ($p['opciones'][$k]['ir_a'] ?? ''));
                }
            } elseif ($p['tipo'] === 'formulario') {
                if (!str_starts_with($idBoton, 'form:')) {   // escribió otra cosa: se le vuelve a mandar el formulario
                    $r['salidas'][] = ['tipo' => 'formulario', 'texto' => self::rellenar((string) $p['texto'], $negocio), 'paso' => $p];
                    $r['esperando'] = $p['id'];
                    return $r;
                }
                $ir = self::destino($pasos, $porId, $p['id'], (string) ($p['siguiente'] ?? ''));
            } elseif ($p['tipo'] === 'pregunta') {
                $valor = trim($texto);
                $error = $validar ? $validar((string) $p['guardar'], $valor) : null;
                if ($valor === '' || $error !== null) {
                    $r['salidas'][] = ['tipo' => 'texto', 'texto' => ($error ?? FrasesCliente::t('no_entendi', $idioma)) . ' ' . self::rellenar((string) $p['texto'], $negocio)];
                    $r['esperando'] = $p['id'];
                    return $r;
                }
                $r['guardar'][] = [(string) $p['guardar'], mb_substr($valor, 0, 300)];
                $ir = self::destino($pasos, $porId, $p['id'], (string) ($p['siguiente'] ?? ''));
            } else {
                $ir = self::destino($pasos, $porId, $p['id'], (string) ($p['siguiente'] ?? ''));
            }
        }
        for ($n = 0; $n < self::MAX_SEGUIDOS && $ir !== null; $n++) {
            $p = $pasos[$porId[$ir]];
            if (!empty($p['etiqueta'])) {
                $r['etiquetas'][] = (string) $p['etiqueta'];
            }
            if (!empty($p['etapa'])) {
                $r['etapa'] = (string) $p['etapa'];
            }
            if (!empty($p['archivo'])) {   // el archivo va antes del texto del paso
                $r['salidas'][] = ['tipo' => 'archivo', 'archivo' => $p['archivo'], 'texto' => '📎 ' . $p['archivo']['nombre']];
            }
            if (PasosAvanzados::esAvanzado($p)) {   // web / ia: hacen su trabajo y siguen por «siguiente» o por «si falla»
                $x = PasosAvanzados::correr($p, $activo, $texto, self::$vars, function (string $t, array $v) use ($negocio): string {
                    self::$vars = $v;
                    return self::rellenar($t, $negocio);
                });
                self::$vars = $x['vars'];
                $r['guardar'] = array_merge($r['guardar'], $x['guardar']);
                $r['salidas'] = array_merge($r['salidas'], $x['salidas']);
                $ir = self::destino($pasos, $porId, $p['id'], $x['ir']);
                continue;
            }
            $t = self::rellenar((string) $p['texto'], $negocio);
            $tipo = $p['tipo'] === 'botones' && empty($p['opciones']) ? 'mensaje' : $p['tipo'];
            switch ($tipo) {
                case 'botones':
                    $r['salidas'][] = self::salidaBotones($flujoId, $p, $t, $negocio);
                    $r['esperando'] = $p['id'];
                    return $r;
                case 'pregunta':
                    $r['salidas'][] = ['tipo' => 'texto', 'texto' => $t];
                    $r['esperando'] = $p['id'];
                    return $r;
                case 'formulario':
                    $r['salidas'][] = ['tipo' => 'formulario', 'texto' => $t, 'paso' => $p];
                    $r['esperando'] = $p['id'];
                    return $r;
                case 'persona':
                    if ($t !== '') {
                        $r['salidas'][] = ['tipo' => 'texto', 'texto' => $t];
                    }
                    $r['persona'] = true;
                    $r['fin'] = true;
                    return $r;
                case 'fin':
                    if (trim($t) !== '' || empty($p['archivo'])) {
                        $r['salidas'][] = ['tipo' => 'texto', 'texto' => $t];
                    }
                    $r['fin'] = true;
                    return $r;
                default:   // mensaje (si está vacío, se salta)
                    if (trim($t) !== '') {
                        $r['salidas'][] = ['tipo' => 'texto', 'texto' => $t];
                    }
                    $ir = self::destino($pasos, $porId, $p['id'], (string) ($p['siguiente'] ?? ''));
            }
        }
        $r['fin'] = true;
        return $r;
    }

    /**
     * (9 dic 2026) El paso al que el mensaje lleva directo (campo «directo»: palabras separadas por comas), o null.
     * Gana la palabra más larga que aparece; empate: el primer paso de la lista. Palabras completas, sin tildes ni mayúsculas.
     * (23 dic 2026) Un paso con «directo_ultimo» solo se usa si ningún otro coincide: «¿cuánto cuesta lo de los inflables?» va a inflables.
     */
    public static function pasoDirecto(array $pasos, string $texto, string $menos = ''): ?string
    {
        $mejor = null;
        $largo = 0;
        $ultimo = null;
        foreach ($pasos as $p) {
            if (empty($p['directo']) || $p['id'] === $menos) {
                continue;
            }
            $n = Reglas::palabraMasLarga($texto, Reglas::listaPalabras((string) $p['directo']));
            if (!empty($p['directo_ultimo'])) {
                $ultimo ??= $n > 0 ? (string) $p['id'] : null;
            } elseif ($n > $largo) {
                $mejor = (string) $p['id'];
                $largo = $n;
            }
        }
        return $mejor ?? $ultimo;
    }

    /** A dónde va después de un paso: el elegido, el siguiente de la lista, o null (fin). */
    private static function destino(array $pasos, array $porId, string $desde, string $elegido): ?string
    {
        if ($elegido === 'fin') {
            return null;
        }
        if ($elegido !== '' && isset($porId[$elegido])) {
            return $elegido;
        }
        $i = $porId[$desde] + 1;
        return isset($pasos[$i]) ? (string) $pasos[$i]['id'] : null;
    }

    private static function rellenar(string $t, string $negocio): string
    {
        $m = ['{negocio}' => $negocio];
        foreach (self::$vars as $k => $v) {
            $m['{' . $k . '}'] = (string) $v;
        }
        return strtr($t, $m);   // una sola pasada: lo que trae una variable nunca se vuelve a interpretar
    }

    private static function salidaBotones(int $flujoId, array $p, string $texto, string $negocio): array
    {
        $ops = [];
        foreach ($p['opciones'] as $k => $o) {
            $ops[] = ['id' => 'f' . $flujoId . ':' . $p['id'] . ':' . $k, 'titulo' => (string) $o['titulo']];
        }
        return ['tipo' => 'botones', 'texto' => self::rellenar($texto, $negocio), 'opciones' => $ops];
    }

    /** Qué opción eligió: por el botón tocado, por el número o por el nombre escrito. */
    public static function opcionTocada(int $flujoId, array $paso, string $texto, string $idBoton): ?int
    {
        if (preg_match('/^f(\d+):(p\d+):(\d+)$/', $idBoton, $m) && (int) $m[1] === $flujoId && $m[2] === $paso['id'] && isset($paso['opciones'][(int) $m[3]])) {
            return (int) $m[3];
        }
        $n = Reglas::opcionElegida($texto, count($paso['opciones']), $paso['opciones']);
        return $n === null ? null : $n - 1;
    }

    // ------------------------------------------------------------------ conectado con WhatsApp

    /**
     * Si un chatbot debe contestar este mensaje, lo hace (manda los mensajes, guarda los datos y el estado).
     * @return ?array{enviados:int, persona:bool, motivo:string} null = ningún chatbot se encarga
     */
    public static function responder(PDO $db, array $linea, array $contacto, string $texto, string $idBoton, DateTimeImmutable $ahora, bool $primerMensaje): ?array
    {
        $lid = (int) $linea['id'];
        $idioma = Traducir::idiomaPara($linea, $contacto);   // (23 nov 2026) contesta en el idioma del cliente
        $flujo = null;
        $esperando = null;
        if (!empty($contacto['flujo_id']) && !empty($contacto['flujo_hasta']) && new DateTimeImmutable($contacto['flujo_hasta']) > $ahora) {
            $flujo = self::buscar($db, $lid, (int) $contacto['flujo_id']);
            $esperando = $flujo && $flujo['activo'] ? (string) $contacto['flujo_paso'] : null;
            if (!$flujo || !$flujo['activo']) {
                $flujo = null;
            }
        }
        if ($flujo === null && preg_match('/^f(\d+):(p\d+):\d+$/', $idBoton, $m)) {   // tocó un botón de un chatbot viejo
            $f = self::buscar($db, $lid, (int) $m[1]);
            if ($f && $f['activo']) {
                $flujo = $f;
                $esperando = $m[2];
            }
        }
        if ($flujo === null) {
            $todos = self::lista($db, $lid);
            $flujo = ChatbotsExperiencias::preferir($todos, $contacto, self::elegir($todos, $texto, $idioma, $primerMensaje), $texto);   // (23 dic 2026)
            if ($flujo !== null) {
                $db->prepare('UPDATE flujos SET usos = usos + 1 WHERE id = ?')->execute([$flujo['id']]);
            }
        }
        if ($flujo === null) {
            return null;
        }
        $campos = [];
        foreach (Campos::lista($db, $lid) as $c) {
            $campos[$c['clave']] = $c;
        }
        $validar = function (string $guardar, string $valor) use ($campos, $idioma): ?string {
            if ($guardar === 'correo' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                return FrasesCliente::t('correo_mal', $idioma);
            }
            if (str_starts_with($guardar, 'campo:') && isset($campos[substr($guardar, 6)])) {
                try {
                    Campos::valor($campos[substr($guardar, 6)], $valor);
                } catch (RuntimeException $e) {
                    return $e->getMessage();
                }
            }
            return null;
        };
        $r = self::avanzar((int) $flujo['id'], Traducir::pasos($flujo, $idioma), $esperando, $texto, $idBoton, $validar, (string) $linea['nombre'], $idioma,
                           PasosAvanzados::ejecutor($db, $linea, $contacto, $flujo, $ahora), Campos::de($contacto));
        $cid = (int) $contacto['id'];

        foreach ($r['guardar'] as [$donde, $valor]) {
            if ($donde === 'nombre') {
                $db->prepare('UPDATE contactos SET nombre = ? WHERE id = ?')->execute([mb_substr($valor, 0, 100), $cid]);
            } elseif ($donde === 'correo' || $donde === 'notas') {
                $db->prepare("UPDATE contactos SET notas = left(trim(notas || CASE WHEN notas = '' THEN '' ELSE E'\\n' END || ?), 2000) WHERE id = ?")
                   ->execute([($donde === 'correo' ? 'Correo: ' : '') . $valor, $cid]);
            } elseif (str_starts_with($donde, 'campo:')) {
                try {
                    Campos::guardarUno($db, $lid, $cid, substr($donde, 6), $valor);
                } catch (RuntimeException) {
                    // ya se validó; si el campo se borró en medio, no pasa nada
                }
            }
        }
        if ($r['etiquetas']) {
            $c = Contactos::buscar($db, $lid, $cid);
            Contactos::guardarEtiquetas($db, $lid, $cid, trim((string) $c['etiquetas'] . ', ' . implode(', ', $r['etiquetas']), ', '));
        }
        if ($r['etapa'] !== null && ($contacto['tipo'] ?? '') !== 'personal') {
            // (30 nov 2026) El chatbot solo hace avanzar el embudo (nuevo → interesado → cotizado): nunca baja a un
            // contacto que ya compró o que alguien marcó como perdido. Ganado y Perdido sí se pueden poner.
            $orden = ['nuevo' => 1, 'interesado' => 2, 'cotizado' => 3];
            $actual = (string) ($contacto['etapa'] ?? '');
            $nueva = (string) $r['etapa'];
            if (!isset($orden[$nueva]) || $actual === '' || (isset($orden[$actual]) && $orden[$nueva] > $orden[$actual])) {
                Embudo::mover($db, $lid, $cid, $r['etapa']);
            }
        }
        $db->prepare('UPDATE contactos SET flujo_id = ?, flujo_paso = ?, flujo_hasta = ? WHERE id = ?')
           ->execute([$r['esperando'] !== null ? $flujo['id'] : null, $r['esperando'], $r['esperando'] !== null ? $ahora->modify('+24 hours')->format('c') : null, $cid]);

        $contacto = Contactos::buscar($db, $lid, $cid);
        $mens = new Mensajeria($db, $ahora);
        $enviados = 0;
        foreach ($r['salidas'] as $s) {
            if ($s['tipo'] === 'archivo') {   // (23 nov 2026) PDF, foto o video del paso
                $res = $mens->medio($linea, $contacto, $s['archivo'], '', 'flujo');
                if (!$res['ok'] && empty($res['ventana']) && empty($res['bloqueado'])) {
                    continue;   // si el archivo ya no está o Meta no lo acepta, igual sigue con el texto (queda "falló" en el chat)
                }
            } elseif ($s['tipo'] === 'formulario') {
                $res = FormulariosWa::enviarDeChatbot($db, $linea, $contacto, $s['paso'] + ['texto' => $s['texto']], $flujo, $ahora);
            } else {
                $res = $s['tipo'] === 'botones'
                    ? $mens->botones($linea, $contacto, $s['texto'], $s['opciones'], 'flujo')
                    : $mens->texto($linea, $contacto, $s['texto'], 'flujo');
            }
            if (!$res['ok']) {
                return ['enviados' => $enviados, 'persona' => $r['persona'], 'motivo' => 'Chatbot "' . $flujo['nombre'] . '": ' . (!empty($res['bloqueado']) ? 'llegaste al tope del mes' : $res['error'])];
            }
            $enviados++;
        }
        if ($r['persona']) {
            $db->prepare('UPDATE contactos SET silencio_hasta = ? WHERE id = ?')->execute([$ahora->modify('+' . (int) $linea['horas_silencio'] . ' hours')->format('c'), $cid]);
            Reparto::alLlegar($db, $linea, Contactos::buscar($db, $lid, $cid), $texto, $ahora);
        }
        return ['enviados' => $enviados, 'persona' => $r['persona'],
                'motivo' => 'Chatbot "' . $flujo['nombre'] . '"' . ($r['persona'] ? ': pasó a una persona' : ($r['esperando'] !== null ? ': esperando respuesta' : ': terminó'))
                            . ($idioma !== 'es' && isset(Traducir::datos($flujo)[$idioma]) ? ' (en ' . IdiomaCliente::IDIOMAS[$idioma] . ')' : '')];
    }

    /** ¿El chatbot está esperando que este cliente escriba un dato (pregunta abierta: nombre, correo, talla…)? */
    public static function esperaDato(PDO $db, array $linea, array $contacto, DateTimeImmutable $ahora): bool
    {
        if (empty($contacto['flujo_id']) || empty($contacto['flujo_paso']) || empty($contacto['flujo_hasta'])
            || new DateTimeImmutable((string) $contacto['flujo_hasta']) <= $ahora) {
            return false;
        }
        $f = self::buscar($db, (int) $linea['id'], (int) $contacto['flujo_id']);
        foreach ($f ? self::pasos($f) : [] as $p) {
            if (($p['id'] ?? '') === $contacto['flujo_paso']) {
                return ($p['tipo'] ?? '') === 'pregunta';
            }
        }
        return false;
    }

    /**
     * Probador: simula una conversación sin mandar nada.
     * @param list<string> $entradas lo que escribiría el cliente (la primera arranca el chatbot)
     * @return list<array{de:string, texto:string}>
     */
    public static function simular(array $flujo, array $entradas, string $negocio = '', string $idioma = 'es'): array
    {
        $pasos = Traducir::pasos($flujo, $idioma);
        $esperando = null;
        $r = [];
        foreach (array_slice($entradas, 0, 15) as $i => $e) {
            $r[] = ['de' => 'cliente', 'texto' => $e];
            $x = self::avanzar((int) $flujo['id'], $pasos, $i === 0 ? null : $esperando, $e, '', null, $negocio, $idioma, PasosAvanzados::simulador());
            foreach ($x['salidas'] as $s) {
                $r[] = ['de' => 'bot', 'texto' => ($s['tipo'] === 'archivo' ? $s['texto'] . ' (' . Archivos::tamanio((int) $s['archivo']['bytes']) . ')' : $s['texto']) . ($s['tipo'] === 'botones' ? "\n" . implode("\n", array_map(fn ($o, $k) => '[' . ($k + 1) . '] ' . $o['titulo'], $s['opciones'], array_keys($s['opciones']))) : '')];
            }
            if ($x['persona']) {
                $r[] = ['de' => 'sistema', 'texto' => 'Aquí pasa a una persona del equipo.'];
            }
            if ($x['fin'] && $x['esperando'] === null) {
                $r[] = ['de' => 'sistema', 'texto' => 'Fin del chatbot.'];
                break;
            }
            $esperando = $x['esperando'];
        }
        return $r;
    }
}
