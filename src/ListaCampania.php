<?php
declare(strict_types=1);

namespace TuWhatsApp;

use RuntimeException;

/**
 * Lee la lista de una campaña desde un Excel (.xlsx) o un CSV. Una fila por persona:
 *   telefono | nombre | dato2 | dato3 | dato4 ...
 * (los encabezados pueden estar en cualquier orden; "dato2" también se acepta como "{{2}}" o solo "2").
 * Sin encabezados: columna 1 = teléfono, columna 2 = nombre, columna 3 = {{2}}, columna 4 = {{3}}...
 * Devuelve filas ['tel' => 593..., 'nombre' => '', 'datos' => [2 => 'TuSalón', ...]] y las filas con número malo aparte.
 */
final class ListaCampania
{
    public const MAX_FILAS = 5000;
    private const TEL = ['tel', 'telefono', 'celular', 'whatsapp', 'numero', 'movil', 'phone', 'cel', 'telefono celular'];
    private const NOMBRE = ['nombre', 'name', 'cliente', 'contacto'];

    /** @return array{filas:list<array{tel:string,nombre:string,datos:array<int,string>}>, malos:list<string>, columnas:list<int>} */
    public static function leer(string $bytes, string $nombreArchivo): array
    {
        $ext = strtolower(pathinfo($nombreArchivo, PATHINFO_EXTENSION));
        $celdas = ($ext === 'xlsx' || str_starts_with($bytes, 'PK')) ? self::xlsx($bytes) : self::csv($bytes);
        return self::armar($celdas);
    }

    /** @param list<list<string>> $celdas */
    public static function armar(array $celdas): array
    {
        $celdas = array_values(array_filter($celdas, fn ($f) => trim(implode('', $f)) !== ''));
        if (!$celdas) {
            throw new RuntimeException('El archivo está vacío.');
        }
        $mapa = [];   // columna => 'tel' | 'nombre' | número de dato
        $primera = $celdas[0];
        foreach ($primera as $i => $h) {
            $h = Reglas::simple((string) $h);
            if (in_array($h, self::TEL, true)) {
                $mapa[$i] = 'tel';
            } elseif (in_array($h, self::NOMBRE, true)) {
                $mapa[$i] = 'nombre';
            } elseif (preg_match('/^(?:dato\s*|\{\{\s*)?(\d{1,2})\s*\}?\}?$/', $h, $m) && (int) $m[1] >= 2) {
                $mapa[$i] = (int) $m[1];
            }
        }
        if (in_array('tel', $mapa, true)) {
            array_shift($celdas);   // la primera fila eran los encabezados
        } else {
            $mapa = [0 => 'tel', 1 => 'nombre'];
            foreach (array_keys($primera) as $i) {
                if ($i >= 2) {
                    $mapa[$i] = $i;   // columna 3 = {{2}}, columna 4 = {{3}}...
                }
            }
        }
        if (count($celdas) > self::MAX_FILAS) {
            throw new RuntimeException('Son demasiadas filas (máximo ' . self::MAX_FILAS . ' por campaña). Divide el archivo.');
        }
        $filas = $malos = $vistos = [];
        $columnas = [];
        foreach ($celdas as $f) {
            $tel = $nombre = '';
            $datos = [];
            foreach ($mapa as $i => $que) {
                $v = trim((string) ($f[$i] ?? ''));
                if ($que === 'tel') {
                    $tel = $v;
                } elseif ($que === 'nombre') {
                    $nombre = mb_substr($v, 0, 100);
                } elseif ($v !== '') {
                    $datos[$que] = mb_substr($v, 0, 500);
                    $columnas[$que] = true;
                }
            }
            $n = Telefono::normalizar(preg_match('/^[\d.]+E\+?\d+$/i', $tel) ? sprintf('%.0f', (float) $tel) : $tel);
            if ($n === null) {
                if ($tel !== '' || $nombre !== '') {
                    $malos[] = trim($tel . ' ' . $nombre);
                }
                continue;
            }
            if (isset($vistos[$n])) {
                continue;   // el mismo número dos veces
            }
            $vistos[$n] = true;
            $filas[] = ['tel' => $n, 'nombre' => $nombre, 'datos' => $datos];
        }
        $columnas = array_keys($columnas);
        sort($columnas);
        return ['filas' => $filas, 'malos' => $malos, 'columnas' => $columnas];
    }

    /** @return list<list<string>> */
    public static function csv(string $s): array
    {
        $s = ltrim($s, "\xEF\xBB\xBF");
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = (string) mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        }
        $primera = strtok($s, "\n") ?: '';
        $cuenta = [',' => substr_count($primera, ','), ';' => substr_count($primera, ';'), "\t" => substr_count($primera, "\t")];
        arsort($cuenta);   // el separador que más se repite en la primera línea (Excel en español guarda con ;)
        $sep = (string) array_key_first($cuenta);
        $h = fopen('php://temp', 'r+');
        fwrite($h, $s);
        rewind($h);
        $r = [];
        while (($f = fgetcsv($h, 0, $sep, '"', '')) !== false) {
            $r[] = array_map(fn ($x) => (string) $x, $f);
        }
        fclose($h);
        return $r;
    }

    /** @return list<list<string>> primera hoja del Excel */
    public static function xlsx(string $bytes): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('El servidor no puede leer Excel (.xlsx). Guarda el archivo como CSV y súbelo otra vez.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xl');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        try {
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException('No se pudo abrir el Excel. Guárdalo otra vez como .xlsx o como CSV.');
            }
            $compartidas = [];
            if (($x = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $sx = @simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET);
                foreach ($sx ? $sx->si : [] as $si) {
                    $t = '';
                    if (isset($si->t)) {
                        $t = (string) $si->t;
                    } else {
                        foreach ($si->r as $r) {
                            $t .= (string) $r->t;
                        }
                    }
                    $compartidas[] = $t;
                }
            }
            $hoja = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string) $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n) && ($hoja === null || strnatcmp($n, $hoja) < 0)) {
                    $hoja = $n;
                }
            }
            if ($hoja === null || ($x = $zip->getFromName($hoja)) === false) {
                throw new RuntimeException('El Excel no tiene ninguna hoja con datos.');
            }
            $sx = @simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET);
            $filas = [];
            foreach ($sx ? $sx->sheetData->row : [] as $row) {
                $f = [];
                foreach ($row->c as $c) {
                    $col = 0;
                    foreach (str_split(strtoupper((string) preg_replace('/\d+/', '', (string) $c['r']))) as $ch) {
                        $col = $col * 26 + (ord($ch) - 64);
                    }
                    $t = (string) $c['t'];
                    $v = $t === 's' ? ($compartidas[(int) $c->v] ?? '') : ($t === 'inlineStr' ? (string) $c->is->t : (string) $c->v);
                    if ($t === '' || $t === 'n') {
                        $v = preg_match('/^-?\d+(\.\d+)?E[+-]?\d+$/i', $v) ? sprintf('%.0f', (float) $v) : $v;
                    }
                    $f[$col - 1] = $v;
                }
                if ($f) {
                    $max = max(array_keys($f));
                    $fila = [];
                    for ($i = 0; $i <= $max; $i++) {
                        $fila[] = $f[$i] ?? '';
                    }
                    $filas[] = $fila;
                }
            }
            return $filas;
        } finally {
            $zip->close();
            @unlink($tmp);
        }
    }
}
