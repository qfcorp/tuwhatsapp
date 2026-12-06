<?php
declare(strict_types=1);

// (6 dic 2026, resenas) Pantalla «Reseñas de Google» (la llama el case 'resenas' de public/index.php).
// Guardar la configuración, ver cuántos tocaron el enlace, cancelar un pedido que espera y sugerir una respuesta a una reseña pegada.

use TuWhatsApp\Lineas;
use TuWhatsApp\Meta;
use TuWhatsApp\Resenas;

function resenas_pantalla(int $lid, bool $post): never
{
    $datosForm = [];
    $sugerencia = null;
    if ($post) {
        $accion = (string) ($_POST['accion'] ?? 'guardar');
        if ($accion === 'cancelar') {
            aviso(Resenas::cancelar(db(), $lid, (int) ($_POST['id'] ?? 0)) ? 'Pedido de reseña cancelado.' : 'Ese pedido ya no se puede cancelar.', 'info');
            redirigir('resenas');
        }
        if ($accion === 'sugerir') {   // la reseña pegada es un DATO para la IA; aquí no se guarda nada
            $datosForm = ['resena' => (string) ($_POST['resena'] ?? ''), 'estrellas' => (int) ($_POST['estrellas'] ?? 0)];
            $sugerencia = Resenas::sugerirRespuesta(db(), Lineas::buscar(db(), $lid), $datosForm['resena'], $datosForm['estrellas']);
        } else {
            Resenas::guardarConfig(db(), $lid, $_POST);
            aviso(!empty($_POST['activo']) ? 'Guardado. Las reseñas de Google están encendidas en este número.' : 'Guardado (las reseñas están apagadas en este número).');
            redirigir('resenas');
        }
    }
    $linea = Lineas::buscar(db(), $lid);
    $pl = Meta::deLinea($linea)->plantillas();
    vista('resenas', 'Reseñas de Google', [
        'linea' => $linea, 'cfg' => Resenas::config($linea), 'resumen' => Resenas::resumen(db(), $lid), 'pedidos' => Resenas::lista(db(), $lid),
        'plantillas' => $pl['ok'] ? array_values(array_filter($pl['plantillas'], fn ($p) => $p['categoria'] === 'utilidad')) : [],
        'errorMeta' => $pl['ok'] ? null : $pl['error'], 'sugerencia' => $sugerencia, 'datosForm' => $datosForm,
    ]);
}
