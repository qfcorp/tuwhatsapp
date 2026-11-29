<?php
declare(strict_types=1);

namespace TuWhatsApp;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * (29 nov 2026, módulo D «pasos_avanzados») Dos tipos de paso nuevos para los chatbots (src/Flujos.php):
 *
 *  web «Llamar a una dirección web»: manda un POST con JSON (datos del contacto + su última respuesta) a la dirección que puso el
 *      cliente, firmado con HMAC-SHA256 (secreto propio de cada chatbot). De la respuesta JSON toma hasta 5 valores (ruta como
 *      «datos.nombre») y los guarda como {variable} para los mensajes que siguen y, si se quiere, en un campo personalizado.
 *      Si falla (error, más de 8 segundos, dirección bloqueada, apagado el módulo) sigue por la rama «si falla».
 *      La parte de seguridad (SSRF, tamaño, redirecciones, registro) está en src/LlamadaWeb.php.
 *  ia «Preguntar a la IA»: usa la IA del programa (extra «ia», con su tope de gasto) con las instrucciones del paso y el historial
 *      reciente; la respuesta se manda al cliente o se guarda en un campo/variable. Si la IA está apagada o falla, rama «si falla».
 *
 * Las {variables}: los campos personalizados del contacto (por su clave) y lo que sacan los pasos «web»/«ia» en esa conversación.
 * Todo lo que llega de afuera (lo que contesta el servidor del cliente, lo que dice la IA, lo que escribe el cliente) es DATO:
 * se limpia, se corta, se pone en el mensaje en una sola pasada y nunca se vuelve a interpretar.
 */
final class PasosAvanzados
{
    public const TIPOS = ['web' => 'Llamar a una dirección web', 'ia' => 'Preguntar a la IA'];
    public const MAX_WEB_POR_TURNO = 3;
    public const MAX_IA_POR_TURNO = 2;
    /** Segundos en total que un mismo turno de chatbot puede gastar esperando direcciones web. */
    public const PRESUPUESTO_WEB = 16;

    public static function esAvanzado(array $paso): bool
    {
        return isset(self::TIPOS[(string) ($paso['tipo'] ?? '')]);
    }

    // ------------------------------------------------------------------ guardar el paso (lo que llega del editor)

    /**
     * Parte propia del paso (lo demás —id, tipo, siguiente, etiqueta— lo limpia Flujos::limpiarPasos).
     * @return array<string,mixed>
     */
    public static function limpiar(string $tipo, array $p, array $camposValidos): array
    {
        $r = [];
        $falla = (string) ($p['si_falla'] ?? '');
        $r['si_falla'] = $falla === 'fin' || preg_match('/^p\d{1,4}$/', $falla) ? $falla : '';
        if ($tipo === 'web') {
            $r['url'] = mb_substr(trim((string) ($p['url'] ?? '')), 0, 500);
            $ex = [];
            foreach ((array) ($p['ex_ruta'] ?? []) as $k => $ruta) {
                $ruta = mb_substr(trim((string) $ruta), 0, 100);
                $nombre = strtolower(trim((string) ($p['ex_nombre'][$k] ?? '')));
                $nombre = trim((string) preg_replace('/[^a-z0-9_]+/', '_', $nombre), '_');
                if ($ruta === '' || !preg_match('/^[a-z]/', $nombre) || $nombre === 'negocio' || count($ex) >= LlamadaWeb::MAX_VALORES) {
                    continue;
                }
                $campo = (string) ($p['ex_campo'][$k] ?? '');
                $ex[] = ['ruta' => $ruta, 'nombre' => substr($nombre, 0, 30), 'campo' => in_array($campo, $camposValidos, true) ? $campo : ''];
            }
            $r['extraer'] = $ex;
        } else {   // ia
            $r['instrucciones'] = mb_substr(trim((string) ($p['instrucciones'] ?? '')), 0, 1000);
            $g = (string) ($p['guardar_ia'] ?? $p['guardar'] ?? 'enviar');
            if (str_starts_with($g, 'campo:') && in_array(substr($g, 6), $camposValidos, true)) {
                $r['guardar'] = $g;
            } elseif (preg_match('/^var:[a-z][a-z0-9_]{0,29}$/', $g) && $g !== 'var:negocio') {
                $r['guardar'] = $g;
            } else {
                $r['guardar'] = 'enviar';
            }
        }
        return $r;
    }

    /** Un paso ya limpio → los nombres que usa el formulario del editor (para «+ Agregar paso», que vuelve a mostrar el formulario). */
    public static function aFormulario(array $p): array
    {
        $ex = (array) ($p['extraer'] ?? []);
        return ['ex_ruta' => array_column($ex, 'ruta'), 'ex_nombre' => array_column($ex, 'nombre'), 'ex_campo' => array_column($ex, 'campo'),
                'guardar_ia' => (string) ($p['guardar'] ?? 'enviar')];
    }

    /** Lanza un error claro si el paso (de un chatbot encendido) está incompleto. */
    public static function validar(array $p, string $donde): void
    {
        if ($p['tipo'] === 'web') {
            if (!preg_match('#^https://[^\s/]+#i', (string) ($p['url'] ?? ''))) {
                throw new RuntimeException($donde . ': escribe la dirección web completa, que empiece con https:// (o apaga el chatbot mientras lo armas).');
            }
        } elseif (trim((string) ($p['instrucciones'] ?? '')) === '') {
            throw new RuntimeException($donde . ': escribe qué quieres que haga la IA (o apaga el chatbot mientras lo armas).');
        }
    }

    /**
     * ¿Se puede guardar este chatbot en esta cuenta? Los pasos nuevos necesitan el módulo (y «ia» necesita además el extra de IA).
     * @param list<array> $pasosCrudos lo que viene del formulario
     */
    public static function revisarPermiso(array $pasosCrudos, ?array $empresa): void
    {
        foreach ($pasosCrudos as $p) {
            if (!is_array($p) || !empty($p['borrar']) || !isset(self::TIPOS[(string) ($p['tipo'] ?? '')])) {
                continue;
            }
            if (!Modulos::activo($empresa, 'pasos_avanzados')) {
                throw new RuntimeException('Los pasos avanzados («Llamar a una dirección web» y «Preguntar a la IA») no están incluidos en tu plan. Escribe a Tukán para activarlos.');
            }
            if ($p['tipo'] === 'ia' && !Modulos::activo($empresa, 'ia')) {
                throw new RuntimeException('El paso «Preguntar a la IA» necesita el extra de IA, que no está activo en tu cuenta.');
            }
        }
    }

    // ------------------------------------------------------------------ secreto del chatbot

    /** El secreto con el que se firman las llamadas de este chatbot (se crea la primera vez). */
    public static function secreto(PDO $db, int $flujoId): string
    {
        $st = $db->prepare('SELECT web_secreto FROM flujos WHERE id = ?');
        $st->execute([$flujoId]);
        $s = Cifrado::descifrar((string) $st->fetchColumn());
        return $s !== '' ? $s : self::secretoNuevo($db, $flujoId);
    }

    public static function secretoNuevo(PDO $db, int $flujoId): string
    {
        $s = 'whsec_' . bin2hex(random_bytes(24));
        $db->prepare('UPDATE flujos SET web_secreto = ? WHERE id = ?')->execute([Cifrado::cifrar($s), $flujoId]);
        return $s;
    }

    // ------------------------------------------------------------------ correr un paso (lo llama Flujos::avanzar)

    /**
     * @param ?callable $activo fn(array $paso, array $vars, string $texto): array{ok:bool, valores?:list<array{0:string,1:string,2:string}>, texto?:string, error?:string}
     * @param callable $render fn(string, array $vars): string  (pone las {variables} en el texto del paso)
     * @return array{salidas:list<array>, guardar:list<array{0:string,1:string}>, vars:array<string,string>, ir:string, ok:bool}
     */
    public static function correr(array $p, ?callable $activo, string $texto, array $vars, callable $render): array
    {
        $r = ['salidas' => [], 'guardar' => [], 'vars' => $vars, 'ir' => (string) ($p['siguiente'] ?? ''), 'ok' => false];
        try {
            $x = $activo ? $activo($p, $vars, $texto) : ['ok' => false];
        } catch (\Throwable $e) {
            error_log('tuwhatsapp paso avanzado: ' . $e->getMessage());
            $x = ['ok' => false];
        }
        $declaradas = $p['tipo'] === 'web' ? array_column((array) ($p['extraer'] ?? []), 'nombre')
            : (str_starts_with((string) ($p['guardar'] ?? ''), 'var:') ? [substr((string) $p['guardar'], 4)] : []);
        if (empty($x['ok'])) {
            foreach ($declaradas as $n) {
                $r['vars'][$n] = '';   // así no se ve un «{estado}» suelto en el mensaje siguiente
            }
            $r['ir'] = (string) ($p['si_falla'] ?? '');
            return $r;
        }
        $r['ok'] = true;
        if ($p['tipo'] === 'web') {
            foreach ($declaradas as $n) {
                $r['vars'][$n] = '';
            }
            foreach ((array) ($x['valores'] ?? []) as [$nombre, $campo, $valor]) {
                $r['vars'][(string) $nombre] = self::limpioValor((string) $valor);
                if ($campo !== '' && $campo !== null && $valor !== '') {
                    $r['guardar'][] = ['campo:' . $campo, self::limpioValor((string) $valor)];
                }
            }
            $t = $render((string) ($p['texto'] ?? ''), $r['vars']);
            if (trim($t) !== '') {
                $r['salidas'][] = ['tipo' => 'texto', 'texto' => $t];
            }
            return $r;
        }
        $resp = trim((string) ($x['texto'] ?? ''));
        $dest = (string) ($p['guardar'] ?? 'enviar');
        if ($dest === 'enviar') {
            if ($resp !== '') {
                $r['salidas'][] = ['tipo' => 'texto', 'texto' => mb_substr($resp, 0, 1000)];
            }
        } elseif (str_starts_with($dest, 'campo:')) {
            $r['guardar'][] = [$dest, self::limpioValor($resp)];
        } elseif (str_starts_with($dest, 'var:')) {
            $r['vars'][substr($dest, 4)] = self::limpioValor($resp);
        }
        return $r;
    }

    /** Un valor que viene de afuera: una sola línea, sin caracteres raros, máximo 300 letras. */
    public static function limpioValor(string $v): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $v)), 0, 300);
    }

    // ------------------------------------------------------------------ el que de verdad hace las llamadas

    /** Para el probador del editor: no llama a nada, solo muestra por dónde pasaría. */
    public static function simulador(): \Closure
    {
        return function (array $p, array $vars, string $texto): array {
            if ($p['tipo'] === 'web') {
                return ['ok' => true, 'valores' => array_map(fn ($e) => [(string) $e['nombre'], '', '(' . $e['nombre'] . ' de ejemplo)'], (array) ($p['extraer'] ?? []))];
            }
            return ['ok' => true, 'texto' => '(aquí contesta la IA)'];
        };
    }

    /**
     * El ejecutor real de un turno del chatbot: revisa el módulo, llama (con tiempo y cantidad limitados por turno) y anota.
     */
    public static function ejecutor(PDO $db, array $linea, array $contacto, array $flujo, ?DateTimeImmutable $ahora = null): \Closure
    {
        $web = 0;
        $ia = 0;
        $gastado = 0.0;
        return function (array $p, array $vars, string $texto) use ($db, $linea, $contacto, $flujo, &$web, &$ia, &$gastado): array {
            $empresa = Empresas::buscar($db, (int) $linea['empresa_id']);
            if (!Modulos::activo($empresa, 'pasos_avanzados')) {
                return ['ok' => false, 'error' => 'Módulo apagado'];
            }
            if ($p['tipo'] === 'web') {
                $falla = function (string $m) use ($db, $flujo, $p): array {
                    LlamadaWeb::anotar($db, (int) $flujo['id'], (string) $p['id'], (string) ($p['url'] ?? ''), false, 0, 0, $m);
                    return ['ok' => false, 'error' => $m];
                };
                if (++$web > self::MAX_WEB_POR_TURNO || $gastado >= self::PRESUPUESTO_WEB) {
                    return $falla('Demasiadas llamadas web en una misma conversación seguida.');
                }
                $datos = [
                    'evento' => 'chatbot_web',
                    'chatbot' => ['id' => (int) $flujo['id'], 'nombre' => (string) $flujo['nombre'], 'paso' => (string) $p['id']],
                    'negocio' => (string) $linea['nombre'],
                    'contacto' => ['telefono' => (string) $contacto['telefono'], 'nombre' => Contactos::nombre($contacto), 'campos' => (object) Campos::de($contacto)],
                    'ultima_respuesta' => mb_substr($texto, 0, 1000),
                    'variables' => (object) $vars,
                    'enviado_en' => date('c'),
                ];
                $r = LlamadaWeb::enviar((string) ($p['url'] ?? ''), self::secreto($db, (int) $flujo['id']), $datos,
                                        (int) max(1, min(LlamadaWeb::espera(), self::PRESUPUESTO_WEB - $gastado)));
                $gastado += $r['ms'] / 1000;
                if (!$r['ok']) {
                    LlamadaWeb::anotar($db, (int) $flujo['id'], (string) $p['id'], (string) $p['url'], false, (int) $r['http'], (int) $r['ms'], (string) $r['error']);
                    return ['ok' => false, 'error' => $r['error']];
                }
                $valores = [];
                foreach ((array) ($p['extraer'] ?? []) as $e) {
                    $v = LlamadaWeb::extraer((array) $r['json'], (string) $e['ruta']);
                    $valores[] = [(string) $e['nombre'], (string) ($e['campo'] ?? ''), $v ?? ''];
                }
                LlamadaWeb::anotar($db, (int) $flujo['id'], (string) $p['id'], (string) $p['url'], true, (int) $r['http'], (int) $r['ms'],
                                   'Bien: ' . implode(', ', array_map(fn ($v) => $v[0] . '=' . mb_substr($v[2], 0, 40), $valores)));
                return ['ok' => true, 'valores' => $valores];
            }
            // ia
            if (!Modulos::activo($empresa, 'ia')) {
                return ['ok' => false, 'error' => 'El extra de IA no está activo'];
            }
            if (++$ia > self::MAX_IA_POR_TURNO) {
                return ['ok' => false, 'error' => 'Demasiadas preguntas a la IA seguidas'];
            }
            $r = Asistente::paso($db, $linea, $contacto, (string) ($p['instrucciones'] ?? ''), ($p['guardar'] ?? 'enviar') !== 'enviar');
            return $r['ok'] ? ['ok' => true, 'texto' => (string) $r['texto']] : ['ok' => false, 'error' => (string) ($r['motivo'] ?? $r['error'] ?? 'La IA no contestó')];
        };
    }
}
