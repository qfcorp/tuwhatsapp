<?php
/** @var array $linea @var array $f @var ?array $def @var list<array> $campos @var string $pestana @var ?array $previa @var list<array> $respuestas @var list<string> $claves */
use TuWhatsApp\{Embudo, FormulariosWa};
$errores = FormulariosWa::explicarErrores(FormulariosWa::erroresDe($f));
$borrador = $f['estado'] === 'borrador';
$tab = fn (string $k, string $n) => '<a href="' . e(url('formulario', ['id' => $f['id'], 'p' => $k])) . '" class="' . ($pestana === $k ? 'activo' : '') . '">' . e($n) . '</a>';
$mapa = FormulariosWa::mapeo($f);
?>
<div class="chat-cabeza">
    <a href="<?= e(url('formularios')) ?>" class="volver" aria-label="Volver a formularios">‹</a>
    <div><h1><?= u($f['nombre']) ?></h1><p class="suave"><?= e(FormulariosWa::ESTADOS[$f['estado']] ?? $f['estado']) ?> · <?= e(FormulariosWa::CATEGORIAS[$f['categoria']] ?? 'Otro') ?></p></div>
</div>
<?php if ($errores): ?><div class="aviso aviso-error tk-aviso mal"><b>Meta encontró estos problemas:</b><ul><?php foreach ($errores as $x): ?><li><?= u($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($previa !== null): ?>
<?php if ($previa['ok']): ?><p class="nota nota-ok">Vista previa lista: <a href="<?= e($previa['url']) ?>" target="_blank" rel="noopener noreferrer">abrir cómo se ve en el celular</a>.</p>
<?php else: ?><div class="aviso aviso-error tk-aviso mal"><?= e($previa['error']) ?></div><?php endif; ?>
<?php endif; ?>

<div class="fila-botones">
    <a class="boton boton-claro tk-boton secundario" href="<?= e(url('formulario', ['id' => $f['id'], 'previa' => 1, 'p' => $pestana])) ?>">👁 Vista previa</a>
    <?php if ($borrador): ?>
    <form method="post" onsubmit="return confirm('¿Publicar este formulario? Después de publicado ya no se puede cambiar (harás una copia para editarlo).')"><?= csrf_campo() ?><input type="hidden" name="accion" value="publicar"><button class="boton tk-boton">Publicar</button></form>
    <form method="post" onsubmit="return confirm('¿Borrar este borrador?')"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar"><button class="enlace enlace-rojo">Borrar borrador</button></form>
    <?php elseif ($f['estado'] === 'publicado'): ?>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="copiar"><button class="boton boton-claro tk-boton secundario">Hacer una copia para editar</button></form>
    <form method="post" onsubmit="return confirm('¿Dejarlo obsoleto? Ya no se podrá mandar.')"><?= csrf_campo() ?><input type="hidden" name="accion" value="deprecar"><button class="enlace enlace-rojo">Dejar obsoleto</button></form>
    <?php endif; ?>
</div>

<nav class="pestanas" aria-label="Secciones"><?= $tab('preguntas', 'Preguntas') ?><?= $tab('respuestas', 'Respuestas') ?><?= $tab('avanzado', 'Avanzado') ?></nav>

<?php if ($pestana === 'preguntas'): ?>
<?php if ($def === null): ?>
<p class="suave">Este formulario está en modo avanzado: se cambia en la pestaña "Avanzado".</p>
<?php else: $rows = $def['preguntas']; if ($borrador) { for ($i = 0; $i < 3; $i++) { $rows[] = ['id' => '', 'tipo' => 'texto', 'etiqueta' => '', 'requerida' => false, 'ayuda' => '', 'opciones' => []]; } } ?>
<form method="post" class="formulario"><?= csrf_campo() ?><input type="hidden" name="accion" value="guardar">
    <fieldset class="tarjeta tk-tarjeta" <?= $borrador ? '' : 'disabled' ?>>
        <label>Título de la pantalla (hasta 30 letras)<input name="titulo" maxlength="30" required value="<?= e($def['titulo']) ?>"></label>
        <label>Texto de arriba (opcional)<textarea name="intro" rows="2" maxlength="600"><?= e($def['intro']) ?></textarea></label>
        <label>Texto del botón de enviar<input name="boton" maxlength="35" value="<?= e($def['boton']) ?>"></label>
        <label>Mensaje con el que se manda al cliente<textarea name="texto_envio" rows="2" maxlength="1000"><?= e($def['texto_envio']) ?></textarea></label>
        <label>Botón que abre el formulario (hasta 30 letras)<input name="boton_envio" maxlength="30" value="<?= e($def['boton_envio']) ?>"></label>
    </fieldset>
    <?php foreach ($rows as $i => $q): $b = 'p[' . $i . ']'; ?>
    <fieldset class="tarjeta tk-tarjeta paso" <?= $borrador ? '' : 'disabled' ?>>
        <legend><b><?= $q['etiqueta'] === '' ? 'Pregunta nueva' : 'Pregunta ' . ($i + 1) ?></b></legend>
        <input type="hidden" name="<?= $b ?>[id]" value="<?= e($q['id']) ?>">
        <div class="fila-doble">
            <label>Pregunta<input name="<?= $b ?>[etiqueta]" maxlength="40" value="<?= e($q['etiqueta']) ?>" placeholder="Tu nombre"></label>
            <label>Tipo<select name="<?= $b ?>[tipo]"><?php foreach (FormulariosWa::TIPOS_PREGUNTA as $k => [$n, $max]): ?><option value="<?= e($k) ?>" <?= $q['tipo'] === $k ? 'selected' : '' ?>><?= e($n) ?> (hasta <?= (int) $max ?> letras)</option><?php endforeach; ?></select></label>
        </div>
        <label>Ayuda debajo (opcional, solo en cajas de texto)<input name="<?= $b ?>[ayuda]" maxlength="80" value="<?= e($q['ayuda']) ?>"></label>
        <label>Opciones, una por línea (solo para listas y opciones)<textarea name="<?= $b ?>[opciones]" rows="3"><?= e(implode("\n", $q['opciones'])) ?></textarea></label>
        <label class="check"><input type="checkbox" name="<?= $b ?>[requerida]" value="1" <?= $q['requerida'] ? 'checked' : '' ?>> Obligatoria</label>
        <?php if ($q['etiqueta'] !== ''): ?><label class="check pequeno"><input type="checkbox" name="<?= $b ?>[borrar]" value="1"> Borrar esta pregunta</label><?php endif; ?>
    </fieldset>
    <?php endforeach; ?>
    <?php if ($borrador): ?><button class="boton tk-boton">Guardar en Meta</button><?php else: ?><p class="suave pequeno">Está publicado: para cambiarlo haz una copia.</p><?php endif; ?>
</form>
<section class="tarjeta tk-tarjeta"><h2>Así se verá (resumen)</h2>
    <p><b><?= u($def['titulo']) ?></b></p><p class="suave"><?= u($def['intro']) ?></p>
    <ul><?php foreach ($def['preguntas'] as $q): ?><li><?= u($q['etiqueta']) ?><?= $q['requerida'] ? ' *' : '' ?> <small class="suave">(<?= e(FormulariosWa::TIPOS_PREGUNTA[$q['tipo']][0]) ?>)</small></li><?php endforeach; ?></ul>
    <p><span class="chip"><?= u($def['boton']) ?></span></p></section>
<?php endif; ?>

<?php elseif ($pestana === 'respuestas'): ?>
<section class="tarjeta tk-tarjeta">
    <h2>Qué hacer con lo que contestan</h2>
    <form method="post" class="formulario"><?= csrf_campo() ?><input type="hidden" name="accion" value="mapeo"><input type="hidden" name="pestana" value="respuestas">
        <?php foreach ($claves as $k): ?>
        <label>Guardar «<?= u(ucfirst(str_replace('_', ' ', $k))) ?>» en<select name="destino[<?= e($k) ?>]">
            <?php foreach (FormulariosWa::DESTINOS as $v => $n): ?><option value="<?= e($v) ?>" <?= ($mapa['campos'][$k] ?? '') === $v ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
            <?php foreach ($campos as $c): ?><option value="campo:<?= e($c['clave']) ?>" <?= ($mapa['campos'][$k] ?? '') === 'campo:' . $c['clave'] ? 'selected' : '' ?>>Campo: <?= u($c['nombre']) ?></option><?php endforeach; ?>
        </select></label>
        <?php endforeach; ?>
        <div class="fila-doble">
            <label>Poner etiqueta al contacto<input name="etiqueta" maxlength="60" value="<?= e($mapa['etiqueta']) ?>" placeholder="cita"></label>
            <label>Mover en el embudo a<select name="etapa"><option value="">No mover</option><?php foreach (Embudo::ETAPAS as $k => $n): ?><option value="<?= e($k) ?>" <?= $mapa['etapa'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
        </div>
        <button class="boton boton-claro tk-boton secundario">Guardar</button>
    </form>
</section>
<p><a class="boton boton-claro tk-boton secundario" href="<?= e(url('formulario', ['id' => $f['id'], 'exportar' => 1])) ?>">⬇ Bajar a Excel (CSV)</a></p>
<?php if (!$respuestas): ?><div class="vacio"><p class="suave">Todavía nadie ha contestado este formulario.</p></div>
<?php else: foreach ($respuestas as $x): $filas = FormulariosWa::filas($f, (array) json_decode((string) $x['respuestas'], true)); ?>
<section class="tarjeta tk-tarjeta">
    <p><b><?= u($x['c_nombre'] !== '' ? $x['c_nombre'] : ($x['nombre_whatsapp'] ?: $x['telefono'])) ?></b> <span class="suave pequeno"><?= e(hora_corta($x['creado'])) ?> · <a href="<?= e(url('chat', ['c' => $x['contacto_id']])) ?>">ver chat</a></span></p>
    <ul><?php foreach ($filas as [$q, $v]): ?><li><b><?= u($q) ?>:</b> <?= u($v) ?></li><?php endforeach; ?></ul>
</section>
<?php endforeach; endif; ?>

<?php else: ?>
<form method="post" class="formulario"><?= csrf_campo() ?>
    <?php if ($f['flow_json'] === ''): ?>
    <p class="suave">Este formulario se hizo fuera de este programa. <button class="boton boton-claro tk-boton secundario" name="accion" value="traer">Traer el contenido desde Meta</button></p>
    <?php else: ?>
    <label>Flow JSON (versión <?= e(FormulariosWa::VERSION_JSON) ?>)<textarea name="json" rows="16" maxlength="200000" <?= $borrador ? '' : 'readonly' ?>><?= e($f['flow_json']) ?></textarea></label>
    <?php if ($borrador): ?><p class="suave pequeno">Si lo cambias aquí, deja de usarse el editor simple de preguntas. No se pueden usar formularios con servidor de datos.</p>
    <button class="boton tk-boton" name="accion" value="guardar_avanzado">Revisar y guardar en Meta</button><?php endif; ?>
    <?php endif; ?>
</form>
<?php endif; ?>
