<?php
declare(strict_types=1);

namespace TuWhatsApp;

use PDO;

/** Archivo (PDF, video o imagen) que va arriba de una plantilla. Se guarda al crearla y se usa si al enviar no se sube otro. */
final class PlantillaAdjuntos
{
    public static function guardar(PDO $db, int $lineaId, string $nombre, string $idioma, string $formato, array $archivo): void
    {
        $db->prepare('INSERT INTO plantilla_adjuntos (linea_id, nombre, idioma, formato, ruta, mime, nombre_archivo) VALUES (?, ?, ?, ?, ?, ?, ?)
                      ON CONFLICT (linea_id, nombre, idioma) DO UPDATE SET formato = EXCLUDED.formato, ruta = EXCLUDED.ruta, mime = EXCLUDED.mime, nombre_archivo = EXCLUDED.nombre_archivo')
           ->execute([$lineaId, $nombre, $idioma, $formato, $archivo['ruta'], $archivo['mime'], $archivo['nombre']]);
    }

    /** @return ?array{formato:string,ruta:string,mime:string,nombre:string} */
    public static function buscar(PDO $db, int $lineaId, string $nombre, string $idioma): ?array
    {
        $st = $db->prepare('SELECT formato, ruta, mime, nombre_archivo AS nombre FROM plantilla_adjuntos WHERE linea_id = ? AND nombre = ? AND idioma = ?');
        $st->execute([$lineaId, $nombre, $idioma]);
        $f = $st->fetch(PDO::FETCH_ASSOC);
        return $f ?: null;
    }

    /** Revisa que el archivo sirva para ese formato de Meta. Lanza el error en palabras simples. */
    public static function revisar(string $formato, array $archivo): void
    {
        [$nombreSimple, , $mimes] = Plantillas::ADJUNTOS[$formato];
        if (!in_array($archivo['mime'], $mimes, true)) {
            throw new \RuntimeException('Para ' . $nombreSimple . ' Meta solo acepta ' . implode(' o ', array_map(fn ($m) => strtoupper(explode('/', $m)[1]), $mimes)) . '. Ese archivo es ' . $archivo['mime'] . '.');
        }
    }
}
