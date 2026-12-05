<?php
// Prepara un Panel Tukán Central DE PRUEBA (tukan-central, rama avisos-tukan o main con Avisos): crea el programa y avisos.
// Uso (con TUKAN_CENTRAL_DATOS, TUKAN_CENTRAL_ENV=/no/existe, TUKAN_CENTRAL_KEY ya puestos, dentro de la carpeta de tukan-central):
//   php /ruta/a/avisos_panel_preparar.php <id del programa>      -> imprime el secreto del conector
// Crea un aviso «novedad» para todos (ventana) y un «recordatorio» (franja).
require getcwd() . '/app/bootstrap.php';
$id = $argv[1] ?? 'programa';
$secreto = instancias()->crear(['id' => $id, 'producto' => $id, 'url' => 'http://127.0.0.1:1', 'nombre' => $id]);
$av = new Tukan\Avisos(db());
$av->crear(['titulo' => 'Novedad de prueba', 'texto' => 'Texto <b>del aviso</b> de prueba', 'tipo' => 'novedad', 'destino' => 'todos', 'cuando' => 'ahora', 'frecuencia' => 'una'], instancias());
$av->crear(['titulo' => 'Recordatorio de prueba', 'texto' => 'Haz tu respaldo', 'tipo' => 'recordatorio', 'destino' => 'todos', 'cuando' => 'ahora', 'frecuencia' => 'una'], instancias());
echo $secreto, "\n";
