<?php
/** @var array $linea @var array $f @var list<array> $pasos @var list<array> $campos @var ?list<array> $prueba @var string $entradas */
use TuWhatsApp\{Embudo, Flujos, Traducir, IdiomaCliente};
$trF = Traducir::datos($f);
$etiquetaPaso = function (array $p, int $n): string {
    return 'Paso ' . $n . ': ' . mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) $p['texto'])) ?: Flujos::TIPOS[$p['tipo']], 0, 34, '…');
};
$destinos = function (string $actual, string $sel, bool $conSiguiente = true) use ($pasos, $etiquetaPaso): string {
    $h = $conSiguiente ? '<option value=""' . ($sel === '' ? ' selected' : '') . '>El paso que sigue</option>' : '<option value="">Elegir…</option>';
    foreach ($pasos as $k => $p) {
        if ($p['id'] !== $actual) {
            $h .= '<option value="' . e($p['id']) . '"' . ($sel === $p['id'] ? ' selected' : '') . '>' . e($etiquetaPaso($p, $k + 1)) . '</option>';
        }
    }
    return $h . '<option value="fin"' . ($sel === 'fin' ? ' selected' : '') . '>Terminar</option>';
};
?>
<div class="chat-cabeza">
    <a href="<?= e(url('flujos')) ?>" class="volver" aria-label="Volver a chatbots">‹</a>
    <div><h1><?= u($f['nombre']) ?></h1><p class="suave"><?= $f['activo'] ? 'Encendido' : 'Apagado' ?> · usado <?= (int) $f['usos'] ?> veces</p></div>
</div>

<form method="post" class="formulario editor-flujo" enctype="multipart/form-data">
    <?= csrf_campo() ?>
    <section class="tarjeta tk-tarjeta">
        <label>Nombre<input name="nombre" maxlength="80" required value="<?= e($f['nombre']) ?>"></label>
        <div class="fila-doble">
            <label>Se activa con<select name="disparador">
                <option value="palabras" <?= $f['disparador'] === 'palabras' ? 'selected' : '' ?>>Palabras clave</option>
                <option value="nuevo" <?= $f['disparador'] === 'nuevo' ? 'selected' : '' ?>>El primer mensaje del cliente</option>
            </select></label>
            <label>Palabras clave<input name="palabras" maxlength="500" value="<?= e($f['palabras']) ?>" placeholder="hola, info, precios"></label>
        </div>
        <label class="check"><input type="checkbox" name="activo" value="1" <?= $f['activo'] ? 'checked' : '' ?>> Encendido</label>
        <p class="suave pequeno">En los textos puedes usar <code>{negocio}</code> para el nombre de tu negocio.</p>
    </section>

    <?php foreach ($pasos as $i => $p): $base = 'paso[' . $i . ']'; ?>
    <fieldset class="tarjeta tk-tarjeta paso paso-<?= e($p['tipo']) ?>">
        <legend><b>Paso <?= $i + 1 ?></b></legend>
        <input type="hidden" name="<?= $base ?>[id]" value="<?= e($p['id']) ?>">
        <div class="fila-doble">
            <label>Qué hace<select name="<?= $base ?>[tipo]">
                <?php foreach (Flujos::TIPOS as $k => $n): ?><option value="<?= e($k) ?>" <?= $p['tipo'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
            </select></label>
            <?php if (in_array($p['tipo'], ['mensaje', 'pregunta', 'formulario'], true)): ?>
            <label>Después va a<select name="<?= $base ?>[siguiente]"><?= $destinos($p['id'], (string) ($p['siguiente'] ?? '')) ?></select></label>
            <?php endif; ?>
        </div>
        <label>Mensaje<textarea name="<?= $base ?>[texto]" rows="2" maxlength="1000"><?= e($p['texto']) ?></textarea></label>
        <?php if ($p['tipo'] === 'pregunta'): ?>
        <label>Guardar la respuesta en<select name="<?= $base ?>[guardar]">
            <?php foreach (['nombre' => 'Nombre del contacto', 'correo' => 'Correo (en notas)', 'notas' => 'Notas del contacto'] as $k => $n): ?><option value="<?= $k ?>" <?= ($p['guardar'] ?? '') === $k ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
            <?php foreach ($campos as $c): ?><option value="campo:<?= e($c['clave']) ?>" <?= ($p['guardar'] ?? '') === 'campo:' . $c['clave'] ? 'selected' : '' ?>>Campo: <?= e($c['nombre']) ?></option><?php endforeach; ?>
        </select></label>
        <?php endif; ?>
        <?php if ($p['tipo'] === 'formulario'): $fpub = \TuWhatsApp\FormulariosWa::publicados(db(), (int) $linea['id']); ?>
        <div class="fila-doble">
            <label>Formulario<select name="<?= $base ?>[formulario_id]"><option value="">Elegir…</option><?php foreach ($fpub as $fp): ?><option value="<?= (int) $fp['id'] ?>" <?= (int) ($p['formulario_id'] ?? 0) === (int) $fp['id'] ? 'selected' : '' ?>><?= e($fp['nombre']) ?></option><?php endforeach; ?></select></label>
            <label>Texto del botón<input name="<?= $base ?>[boton]" maxlength="30" value="<?= e($p['boton'] ?? 'Abrir formulario') ?>"></label>
        </div>
        <label>Si no lo contesta, seguir después de (minutos)<input type="number" min="5" max="720" name="<?= $base ?>[espera]" value="<?= (int) ($p['espera'] ?? 60) ?>"></label>
        <p class="suave pequeno">Solo salen los formularios publicados. El chatbot sigue cuando el cliente lo contesta o pasa ese tiempo.</p>
        <?php endif; ?>
        <?php if ($p['tipo'] === 'botones'): $ops = $p['opciones'] ?? []; $ops = array_pad($ops, min(10, count($ops) + 2), ['titulo' => '', 'ir_a' => '']); ?>
        <p class="suave pequeno">Opciones (hasta 3 salen como botones; de 4 a 10, como lista). Máximo 24 letras cada una.</p>
        <?php foreach ($ops as $k => $o): ?>
        <div class="fila-doble opcion-flujo">
            <label>Opción <?= $k + 1 ?><input name="<?= $base ?>[op_titulo][<?= $k ?>]" maxlength="24" value="<?= e($o['titulo']) ?>"></label>
            <label>Lleva a<select name="<?= $base ?>[op_ir][<?= $k ?>]"><?= $destinos($p['id'], (string) $o['ir_a']) ?></select></label>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
        <div class="archivo-paso">
            <?php if (!empty($p['archivo'])): ?>
            <p class="pequeno">📎 Adjunto: <b><!--notr--><?= e($p['archivo']['nombre']) ?><!--/notr--></b> <span class="suave">(<?= e(\TuWhatsApp\Archivos::tamanio((int) $p['archivo']['bytes'])) ?>) · se manda antes del mensaje</span>
                <label class="check pequeno"><input type="checkbox" name="<?= $base ?>[quitar_archivo]" value="1"> Quitar el adjunto</label></p>
            <?php endif; ?>
            <label class="pequeno"><?= empty($p['archivo']) ? '📎 Adjuntar un PDF, foto o video (opcional)' : 'Cambiar el adjunto' ?>
                <input type="file" name="archivo_paso[<?= e($p['id']) ?>]" accept="application/pdf,image/jpeg,image/png,video/mp4,.doc,.docx,.xls,.xlsx,.ppt,.pptx"></label>
        </div>
        <details class="plegable-simple"><summary>Etiqueta y embudo (opcional)</summary>
            <div class="fila-doble">
                <label>Poner etiqueta<input name="<?= $base ?>[etiqueta]" maxlength="60" value="<?= e($p['etiqueta'] ?? '') ?>" placeholder="interesado"></label>
                <label>Mover en el embudo a<select name="<?= $base ?>[etapa]"><option value="">No mover</option>
                    <?php foreach (Embudo::ETAPAS as $k => $n): ?><option value="<?= e($k) ?>" <?= ($p['etapa'] ?? '') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            </div>
        </details>
        <label class="check pequeno"><input type="checkbox" name="<?= $base ?>[borrar]" value="1"> Borrar este paso</label>
    </fieldset>
    <?php endforeach; ?>

    <section class="tarjeta tk-tarjeta" id="idiomas">
        <h2>🌐 En otros idiomas</h2>
        <input type="hidden" name="tr_form" value="1">
        <p class="suave pequeno">Si el cliente escribe en inglés, portugués, francés o italiano, el chatbot le contesta en su idioma con estos textos (lo vacío sale en español). Las palabras clave de cada idioma también lo activan. Se enciende o apaga en <a href="<?= e(url('reglas')) ?>#idiomas">Respuestas automáticas</a>.</p>
        <?php if (modulo('ia')): ?>
        <p><button class="boton boton-claro tk-boton secundario" name="accion" value="traducir">🌐 Traducir automáticamente a inglés, portugués, francés e italiano</button></p>
        <p class="suave pequeno">Guarda y traduce todos los pasos con la IA (una sola vez). Después puedes corregir cada texto. Al contestar no se gasta IA.</p>
        <?php else: ?>
        <p class="suave pequeno">Escribe las traducciones a mano. <b>Con el extra de IA se traducen solos</b> con un botón.</p>
        <?php endif; ?>
        <?php foreach (Traducir::OTROS as $l): $x = (array) ($trF[$l] ?? []); $hay = trim(implode('', array_map(fn ($y) => (string) ($y['texto'] ?? ''), (array) ($x['pasos'] ?? [])))) !== ''; ?>
        <details class="plegable idioma-tr">
            <summary><?= IdiomaCliente::BANDERAS[$l] ?> <?= e(IdiomaCliente::IDIOMAS[$l]) ?> <small class="suave"><?= $hay ? '(traducido)' : '(sale en español)' ?></small></summary>
            <label>Palabras clave en este idioma<input name="tr[<?= $l ?>][palabras]" maxlength="500" value="<?= e((string) ($x['palabras'] ?? '')) ?>" placeholder="hello, info, prices"></label>
            <?php foreach ($pasos as $i => $p): $xp = (array) ($x['pasos'][$p['id']] ?? []); ?>
            <fieldset class="opcion-menu">
                <legend>Paso <?= $i + 1 ?></legend>
                <p class="suave pequeno"><!--notr--><?= e(mb_strimwidth((string) $p['texto'], 0, 120, '…')) ?><!--/notr--></p>
                <label>Mensaje<textarea name="tr[<?= $l ?>][paso][<?= e($p['id']) ?>][texto]" rows="2" maxlength="1000"><?= e((string) ($xp['texto'] ?? '')) ?></textarea></label>
                <?php foreach (($p['opciones'] ?? []) as $k => $o): ?>
                <label>Opción <?= $k + 1 ?> <small class="suave">(<!--notr--><?= e($o['titulo']) ?><!--/notr-->)</small><input name="tr[<?= $l ?>][paso][<?= e($p['id']) ?>][op][<?= $k ?>]" maxlength="24" value="<?= e((string) ($xp['opciones'][$k] ?? '')) ?>"></label>
                <?php endforeach; ?>
            </fieldset>
            <?php endforeach; ?>
        </details>
        <?php endforeach; ?>
    </section>

    <div class="fila-botones">
        <button class="boton tk-boton" name="accion" value="guardar">Guardar</button>
        <button class="boton boton-claro tk-boton secundario" name="accion" value="agregar_paso">+ Agregar paso</button>
    </div>
    <p class="suave pequeno">Al cambiar "Qué hace" de un paso, guarda para ver sus opciones.</p>
</form>

<section class="tarjeta tk-tarjeta">
    <h2>Probar (no manda nada)</h2>
    <form method="post" class="formulario"><?= csrf_campo() ?><input type="hidden" name="accion" value="probar">
        <label>Lo que escribiría el cliente, una línea por mensaje<textarea name="entradas" rows="3" maxlength="2000" placeholder="hola&#10;1&#10;María"><?= e($entradas) ?></textarea></label>
        <label>Idioma del cliente<select name="p_idioma"><?php foreach (IdiomaCliente::IDIOMAS as $l => $n): ?><option value="<?= $l ?>" <?= ($_POST['p_idioma'] ?? 'es') === $l ? 'selected' : '' ?>><?= IdiomaCliente::BANDERAS[$l] ?> <?= e($n) ?></option><?php endforeach; ?></select></label>
        <button class="boton boton-claro tk-boton secundario">Probar</button></form>
    <?php if ($prueba !== null): ?>
    <ol class="mensajes prueba-flujo">
        <?php foreach ($prueba as $x): ?>
        <li class="burbuja <?= $x['de'] === 'cliente' ? 'entra' : ($x['de'] === 'bot' ? 'sale' : 'sistema') ?>"><p><?= nl2br(e($x['texto'])) ?></p></li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>

<form method="post" class="tarjeta tk-tarjeta" onsubmit="return confirm('¿Borrar este chatbot?')"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar">
    <button class="enlace enlace-rojo">Borrar este chatbot</button></form>
