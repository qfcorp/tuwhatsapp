<?php
declare(strict_types=1);

namespace TuWhatsApp;

use RuntimeException;

/**
 * Imagen cuadrada (1080x1080, JPG) para una publicación de «Contenido para redes», hecha con PHP GD:
 * la foto del producto recortada al cuadrado (o un fondo con el color de la marca; si no hay, el naranja de Tukán),
 * la frase corta encima en letra grande con una franja semitransparente, y el nombre del negocio abajo.
 * Fuente: DejaVu Sans Bold, incluida en src/fuentes (licencia libre; el servidor puede no tener /usr/share/fonts).
 */
final class RedesImagen
{
    public const LADO = 1080;
    public const COLOR_TUKAN = '#F28C28';   // docs/LINEA_GRAFICA.md

    /** Ruta de la fuente: la del repositorio y, si faltara, una del sistema. */
    public static function fuente(): string
    {
        foreach ([__DIR__ . '/fuentes/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                  '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf'] as $f) {
            if (is_file($f)) {
                return $f;
            }
        }
        throw new RuntimeException('Falta la fuente para escribir sobre la imagen (src/fuentes/DejaVuSans-Bold.ttf).');
    }

    /** "#RRGGBB" (o "RRGGBB") -> [r, g, b]; si no es un color válido, el naranja de Tukán. */
    public static function color(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            $hex = ltrim(self::COLOR_TUKAN, '#');
        }
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Sin emojis ni símbolos que la fuente no tiene (saldrían como cuadritos). */
    public static function limpiarFrase(string $t): string
    {
        $t = (string) preg_replace('/[\x{1F000}-\x{1FFFF}\x{2190}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', $t);
        $t = (string) preg_replace('/\s+/u', ' ', $t);
        return trim($t);
    }

    /**
     * @param string      $frase     frase corta que va encima
     * @param string      $negocio   nombre del negocio (abajo)
     * @param string      $colorHex  color de la marca (vacío = naranja de Tukán)
     * @param string|null $fotoRuta  ruta COMPLETA de la foto del producto (o null)
     * @return string bytes del JPG
     */
    public static function generar(string $frase, string $negocio, string $colorHex = '', ?string $fotoRuta = null): string
    {
        $L = self::LADO;
        $fuente = self::fuente();
        $img = imagecreatetruecolor($L, $L);
        if ($img === false) {
            throw new RuntimeException('No se pudo crear la imagen.');
        }
        [$r, $g, $b] = self::color($colorHex);
        $conFoto = false;
        if ($fotoRuta !== null && is_file($fotoRuta)) {
            $origen = @imagecreatefromstring((string) file_get_contents($fotoRuta));
            if ($origen !== false) {
                $ancho = imagesx($origen);
                $alto = imagesy($origen);
                $lado = min($ancho, $alto);
                imagecopyresampled($img, $origen, 0, 0, intdiv($ancho - $lado, 2), intdiv($alto - $lado, 2), $L, $L, $lado, $lado);
                imagedestroy($origen);
                $conFoto = true;
            }
        }
        if (!$conFoto) {   // fondo con degradado suave del color de la marca (más oscuro abajo)
            for ($y = 0; $y < $L; $y++) {
                $f = 1 - 0.35 * ($y / $L);
                imageline($img, 0, $y, $L, $y, (int) imagecolorallocate($img, (int) ($r * $f), (int) ($g * $f), (int) ($b * $f)));
            }
        }

        // Nombre del negocio, abajo, sobre una franja oscura
        $negocio = self::limpiarFrase($negocio) ?: 'Tukán';
        $tamNegocio = 40;
        while ($tamNegocio > 20 && self::ancho($negocio, $tamNegocio, $fuente) > $L - 120) {
            $tamNegocio -= 2;
        }
        while (mb_strlen($negocio) > 3 && self::ancho($negocio, $tamNegocio, $fuente) > $L - 120) {
            $negocio = mb_substr($negocio, 0, -2);
        }
        $franjaAbajo = 130;
        imagealphablending($img, true);
        imagefilledrectangle($img, 0, $L - $franjaAbajo, $L, $L, (int) imagecolorallocatealpha($img, 0, 0, 0, 45));
        $blanco = (int) imagecolorallocate($img, 255, 255, 255);
        [$bw, $bh] = self::medida($negocio, $tamNegocio, $fuente);
        imagettftext($img, $tamNegocio, 0, intdiv($L - $bw, 2), $L - $franjaAbajo + intdiv($franjaAbajo + $bh, 2), $blanco, $fuente, $negocio);

        // Frase grande, centrada, en una franja semitransparente (con foto, abajo; sin foto, en el centro)
        $frase = self::limpiarFrase($frase);
        if ($frase !== '') {
            $maxAncho = $L - 160;
            $maxAlto = 520;
            $tam = 96;
            do {
                $lineas = self::partir($frase, $tam, $fuente, $maxAncho);
                $alto = count($lineas) * (int) round($tam * 1.35);
                if ($alto <= $maxAlto && count($lineas) <= 5) {
                    break;
                }
                $tam -= 4;
            } while ($tam > 34);
            $lineas = array_slice(self::partir($frase, $tam, $fuente, $maxAncho), 0, 6);
            $paso = (int) round($tam * 1.35);
            $alto = count($lineas) * $paso;
            $banda = $alto + 90;
            $top = $conFoto ? $L - $franjaAbajo - $banda - 40 : intdiv($L - $banda, 2);
            imagefilledrectangle($img, 0, $top, $L, $top + $banda, (int) imagecolorallocatealpha($img, 0, 0, 0, 40));
            $y = $top + 45 + (int) round($tam * 1.0);
            foreach ($lineas as $l) {
                [$lw] = self::medida($l, $tam, $fuente);
                imagettftext($img, $tam, 0, intdiv($L - $lw, 2), $y, $blanco, $fuente, $l);
                $y += $paso;
            }
        }

        ob_start();
        imagejpeg($img, null, 88);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        if ($bytes === '') {
            throw new RuntimeException('No se pudo guardar la imagen.');
        }
        return $bytes;
    }

    /**
     * Una foto subida por la persona: se recorta al cuadrado y se guarda como JPG de 1080x1080, sin letras encima
     * (Instagram solo acepta JPG y proporciones parecidas al cuadrado).
     */
    public static function cuadrarFoto(string $bytes): string
    {
        $origen = @imagecreatefromstring($bytes);
        if ($origen === false) {
            throw new RuntimeException('Esa imagen no se puede leer. Sube una foto JPG o PNG.');
        }
        $L = self::LADO;
        $img = imagecreatetruecolor($L, $L);
        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        $lado = min($ancho, $alto);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 255, 255, 255));   // PNG transparente: fondo blanco
        imagecopyresampled($img, $origen, 0, 0, intdiv($ancho - $lado, 2), intdiv($alto - $lado, 2), $L, $L, $lado, $lado);
        imagedestroy($origen);
        ob_start();
        imagejpeg($img, null, 90);
        $out = (string) ob_get_clean();
        imagedestroy($img);
        return $out;
    }

    /** [ancho, alto] en píxeles de un texto. */
    private static function medida(string $t, int $tam, string $fuente): array
    {
        $bb = imagettfbbox($tam, 0, $fuente, $t);
        if ($bb === false) {
            return [0, 0];
        }
        return [abs($bb[2] - $bb[0]), abs($bb[1] - $bb[7])];
    }

    private static function ancho(string $t, int $tam, string $fuente): int
    {
        return self::medida($t, $tam, $fuente)[0];
    }

    /** Parte el texto en líneas que caben en el ancho. @return list<string> */
    private static function partir(string $texto, int $tam, string $fuente, int $maxAncho): array
    {
        $lineas = [];
        $actual = '';
        foreach (preg_split('/\s+/u', $texto) ?: [] as $palabra) {
            $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            if ($actual !== '' && self::ancho($prueba, $tam, $fuente) > $maxAncho) {
                $lineas[] = $actual;
                $actual = $palabra;
            } else {
                $actual = $prueba;
            }
        }
        if ($actual !== '') {
            $lineas[] = $actual;
        }
        return $lineas;
    }
}
