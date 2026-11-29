<?php
// Rutas "formularios" (lista) y "formulario" (uno): Más → Formularios. Se carga desde public/index.php (aquí ya están $linea, $lid, $post, $ruta).
use TuWhatsApp\FormulariosWa;

$meta_error = null;
if ($ruta === 'formularios') {
    if ($post) {
        $accion = (string) ($_POST['accion'] ?? '');
        if ($accion === 'crear_plantilla') {
            $id = FormulariosWa::crearDesdePlantilla(db(), $linea, (string) ($_POST['plantilla'] ?? ''), (string) ($_POST['nombre'] ?? ''));
            aviso('Formulario creado como borrador. Cambia las preguntas a tu gusto, míralo en la vista previa y publícalo.');
            redirigir('formulario', ['id' => $id]);
        }
        if ($accion === 'crear_avanzado') {
            $flow = FormulariosWa::validarJson((string) ($_POST['json'] ?? ''));
            $nombre = mb_substr(trim((string) ($_POST['nombre'] ?? '')) ?: 'Formulario', 0, 80);
            $cat = isset(FormulariosWa::CATEGORIAS[(string) ($_POST['categoria'] ?? '')]) ? (string) $_POST['categoria'] : 'OTHER';
            $texto = (string) json_encode($flow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            $r = \TuWhatsApp\Meta::deLinea($linea)->crearFormulario($nombre, [$cat], $texto);
            if (!$r['ok']) {
                throw new RuntimeException('Meta no creó el formulario: ' . $r['error']);
            }
            $db = db();
            $st = $db->prepare("INSERT INTO formularios (linea_id, flow_id, nombre, categoria, estado, plantilla, flow_json, pantalla, errores) VALUES (?, ?, ?, ?, 'borrador', 'avanzado', ?, ?, ?) RETURNING id");
            $st->execute([$lid, $r['id'], $nombre, $cat, $texto, (string) ($flow['screens'][0]['id'] ?? ''), json_encode($r['errores'], JSON_UNESCAPED_UNICODE)]);
            aviso('Formulario creado como borrador en Meta.');
            redirigir('formulario', ['id' => (int) $st->fetchColumn()]);
        }
        redirigir('formularios');
    }
    $sync = FormulariosWa::sincronizar(db(), $linea);
    vista('formularios', 'Formularios', ['linea' => $linea, 'lista' => FormulariosWa::lista(db(), $lid), 'errorMeta' => $sync['ok'] ? null : $sync['error'],
                                         'plantillas' => FormulariosWa::plantillas()]);
}

// ---- un formulario
$f = FormulariosWa::buscar(db(), $lid, (int) ($_GET['id'] ?? 0));
if (!$f) {
    aviso('Ese formulario no existe.', 'error');
    redirigir('formularios');
}
$fid = (int) $f['id'];
$camposF = \TuWhatsApp\Campos::lista(db(), $lid);
if ($post) {
    $accion = (string) ($_POST['accion'] ?? '');
    $vuelta = ['id' => $fid] + (isset($_POST['pestana']) ? ['p' => (string) $_POST['pestana']] : []);
    switch ($accion) {
        case 'guardar':
            $x = FormulariosWa::guardarEditor(db(), $linea, $fid, $_POST);
            aviso($x['errores'] ? 'Guardado, pero Meta encontró problemas: corrígelos antes de publicar.' : 'Guardado en Meta. Todo bien.', $x['errores'] ? 'error' : 'ok');
            break;
        case 'guardar_avanzado':
            $x = FormulariosWa::guardarAvanzado(db(), $linea, $fid, (string) ($_POST['json'] ?? ''));
            aviso($x['errores'] ? 'Guardado, pero Meta encontró problemas: corrígelos antes de publicar.' : 'Guardado en Meta. Todo bien.', $x['errores'] ? 'error' : 'ok');
            $vuelta['p'] = 'avanzado';
            break;
        case 'traer':
            FormulariosWa::traerContenido(db(), $linea, $fid);
            aviso('Listo: trajimos el contenido desde Meta.');
            $vuelta['p'] = 'avanzado';
            break;
        case 'publicar':
            FormulariosWa::publicar(db(), $linea, $fid);
            aviso('Formulario publicado. Ya lo puedes mandar desde el chat o desde un chatbot.');
            break;
        case 'deprecar':
            FormulariosWa::deprecar(db(), $linea, $fid);
            aviso('El formulario quedó obsoleto: ya no se puede mandar.');
            break;
        case 'borrar':
            FormulariosWa::borrar(db(), $linea, $fid);
            aviso('Borrador borrado.');
            redirigir('formularios');
        case 'copiar':
            $nuevo = FormulariosWa::copiar(db(), $linea, $fid);
            aviso('Hicimos una copia como borrador: ahora sí puedes cambiarla.');
            redirigir('formulario', ['id' => $nuevo]);
        case 'mapeo':
            FormulariosWa::guardarMapeo(db(), $lid, $fid, $_POST, array_column($camposF, 'clave'), FormulariosWa::clavesConocidas(db(), $lid, $f));
            aviso('Guardado: así se usarán las respuestas.');
            $vuelta['p'] = 'respuestas';
            break;
    }
    redirigir('formulario', $vuelta);
}
if (isset($_GET['exportar'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="respuestas-' . $fid . '.csv"');
    echo FormulariosWa::exportarCsv(db(), $lid, $f);
    exit;
}
$pestana = in_array($_GET['p'] ?? '', ['preguntas', 'respuestas', 'avanzado'], true) ? (string) $_GET['p'] : 'preguntas';
$previa = null;
if (isset($_GET['previa'])) {
    $previa = FormulariosWa::vistaPrevia($linea, $f);
}
vista('formulario', $f['nombre'], ['linea' => $linea, 'f' => $f, 'def' => FormulariosWa::definicion($f), 'campos' => $camposF, 'pestana' => $pestana, 'previa' => $previa,
    'respuestas' => $pestana === 'respuestas' ? FormulariosWa::respuestas(db(), $lid, $fid, 100) : [],
    'claves' => FormulariosWa::clavesConocidas(db(), $lid, $f)]);
