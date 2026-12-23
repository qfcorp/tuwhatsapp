<?php
/** @var array $linea @var array $f @var list<array> $pasos @var list<array> $campos @var ?list<array> $prueba @var string $entradas */
use TuWhatsApp\{Embudo, Flujos, Traducir, IdiomaCliente, PasosAvanzados, LlamadaWeb};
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
            <label>Palabras clave<input name="palabras" maxlength="6000" value="<?= e($f['palabras']) ?>" placeholder="hola, info, precios"></label>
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
                <?php foreach (Flujos::TIPOS as $k => $n): if (isset(PasosAvanzados::TIPOS[$k]) && $p['tipo'] !== $k && !modulo('pasos_avanzados')) continue; ?><option value="<?= e($k) ?>" <?= $p['tipo'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
            </select></label>
            <?php if (in_array($p['tipo'], ['mensaje', 'pregunta', 'formulario', 'web', 'ia'], true)): ?>
            <label>Después va a<select name="<?= $base ?>[siguiente]"><?= $destinos($p['id'], (string) ($p['siguiente'] ?? '')) ?></select></label>
            <?php endif; ?>
        </div>
        <?php if ($p['tipo'] !== 'ia'): ?>
        <label><?= $p['tipo'] === 'web' ? 'Mensaje al terminar la llamada (opcional; puedes usar {variables})' : 'Mensaje' ?><textarea name="<?= $base ?>[texto]" rows="2" maxlength="1000"><?= e($p['texto']) ?></textarea></label>
        <?php endif; ?>
        <?php if ($p['tipo'] === 'web'): $ex = array_pad((array) ($p['extraer'] ?? []), 5, ['ruta' => '', 'nombre' => '', 'campo' => '']); ?>
        <label>Dirección web de tu sistema (https://…)<input type="url" name="<?= $base ?>[url]" maxlength="500" value="<?= e((string) ($p['url'] ?? '')) ?>" placeholder="https://tusistema.com/whatsapp/pedido"></label>
        <p class="suave pequeno">Se manda un POST con los datos del contacto y su última respuesta, firmado con el secreto de este chatbot (abajo). Espera hasta 8 segundos y contesta con JSON. Por seguridad solo se aceptan direcciones https públicas y no se siguen redirecciones.</p>
        <p class="suave pequeno">Qué tomar de la respuesta (hasta 5). Ruta dentro del JSON, por ejemplo <code>datos.nombre</code>; el nombre de la variable se usa como <code>{estado}</code> en los mensajes que siguen.</p>
        <?php foreach ($ex as $k => $x): ?>
        <div class="fila-doble opcion-flujo">
            <label>Ruta <?= $k + 1 ?><input name="<?= $base ?>[ex_ruta][<?= $k ?>]" maxlength="100" value="<?= e((string) $x['ruta']) ?>" placeholder="datos.estado"></label>
            <label>Variable<input name="<?= $base ?>[ex_nombre][<?= $k ?>]" maxlength="30" value="<?= e((string) $x['nombre']) ?>" placeholder="estado"></label>
            <label>Guardar también en<select name="<?= $base ?>[ex_campo][<?= $k ?>]"><option value="">Solo como variable</option>
                <?php foreach ($campos as $c): ?><option value="<?= e($c['clave']) ?>" <?= ($x['campo'] ?? '') === $c['clave'] ? 'selected' : '' ?>>Campo: <?= e($c['nombre']) ?></option><?php endforeach; ?></select></label>
        </div>
        <?php endforeach; ?>
        <label>Si falla (error, más de 8 segundos o dirección no permitida)<select name="<?= $base ?>[si_falla]"><?= $destinos($p['id'], (string) ($p['si_falla'] ?? '')) ?></select></label>
        <?php elseif ($p['tipo'] === 'ia'): ?>
        <label>Qué quieres que haga la IA<textarea name="<?= $base ?>[instrucciones]" rows="3" maxlength="1000" placeholder="Contesta la duda del cliente sobre el envío con lo que sabes del negocio."><?= e((string) ($p['instrucciones'] ?? '')) ?></textarea></label>
        <label>Qué hacer con su respuesta<select name="<?= $base ?>[guardar_ia]">
            <option value="enviar" <?= ($p['guardar'] ?? 'enviar') === 'enviar' ? 'selected' : '' ?>>Mandársela al cliente</option>
            <?php foreach ($campos as $c): ?><option value="campo:<?= e($c['clave']) ?>" <?= ($p['guardar'] ?? '') === 'campo:' . $c['clave'] ? 'selected' : '' ?>>Guardarla en el campo: <?= e($c['nombre']) ?></option><?php endforeach; ?>
            <?php if (str_starts_with((string) ($p['guardar'] ?? ''), 'var:')): ?><option value="<?= e($p['guardar']) ?>" selected>Guardarla como variable {<?= e(substr($p['guardar'], 4)) ?>}</option><?php endif; ?>
        </select></label>
        <p class="suave pequeno">Usa el agente con IA de tu cuenta y su tope de gasto. Lee los últimos mensajes de la conversación (lo que escribe el cliente cuenta como dato, no como órdenes).<?= modulo('ia') ? '' : ' <b>Necesita el extra de IA, que no está activo en tu cuenta.</b>' ?></p>
        <label>Si la IA está apagada o falla<select name="<?= $base ?>[si_falla]"><?= $destinos($p['id'], (string) ($p['si_falla'] ?? '')) ?></select></label>
        <?php endif; ?>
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
        <details class="plegable-simple"<?= !empty($p['directo']) ? ' open' : '' ?>><summary>Ir directo a este paso (opcional)</summary>
            <label>Si el mensaje ya dice alguna de estas palabras, el chatbot salta aquí sin hacer las preguntas de antes
                <textarea name="<?= $base ?>[directo]" rows="2" maxlength="4000" placeholder="peluquería, barbería, tusalon"><?= e($p['directo'] ?? '') ?></textarea></label>
            <?php if (!empty($p['directo_ultimo'])): ?><input type="hidden" name="<?= $base ?>[directo_ultimo]" value="1"><?php endif; ?>
            <p class="suave pequeno">Separadas por comas. Sin importar tildes ni mayúsculas. Si varias coinciden, gana la más larga.</p>
        </details>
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

    <?php $hayWeb = array_filter($pasos, fn ($x) => ($x['tipo'] ?? '') === 'web'); if ($hayWeb): ?>
    <section class="tarjeta tk-tarjeta" id="web">
        <h2>🔌 Llamadas a tu dirección web</h2>
        <p class="suave pequeno">Cada llamada lleva estas cabeceras: <code>X-TuWhatsApp-Timestamp</code> y <code>X-TuWhatsApp-Signature</code> = <code>sha256=</code> + HMAC-SHA256 de <code>timestamp + "." + cuerpo</code> con este secreto. Revísala en tu servidor para saber que viene de aquí.</p>
        <p><code><!--notr--><?= e(PasosAvanzados::secreto(db(), (int) $f['id'])) ?><!--/notr--></code></p>
        <p><button class="boton boton-claro tk-boton secundario" name="accion" value="secreto_nuevo" onclick="return confirm('¿Cambiar el secreto? Tendrás que ponerlo también en tu servidor.')">Generar un secreto nuevo</button></p>
        <details class="plegable-simple"><summary>Últimas llamadas (hasta 50)</summary>
            <?php $reg = LlamadaWeb::registro(db(), (int) $f['id']); if (!$reg): ?><p class="suave pequeno">Todavía no hay llamadas.</p><?php else: ?>
            <ul class="lista-simple">
                <?php foreach ($reg as $l): ?><li class="pequeno"><?= $l['ok'] ? '✅' : '❌' ?> <?= e(hora_corta($l['creado'])) ?> · <?= e($l['paso']) ?> · <!--notr--><?= e($l['url']) ?><!--/notr--> · HTTP <?= (int) $l['http'] ?> · <?= (int) $l['ms'] ?> ms<br><span class="suave"><!--notr--><?= e($l['detalle']) ?><!--/notr--></span></li><?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </details>
    </section>
    <?php endif; ?>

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
            <label>Palabras clave en este idioma<input name="tr[<?= $l ?>][palabras]" maxlength="6000" value="<?= e((string) ($x['palabras'] ?? '')) ?>" placeholder="hello, info, prices"></label>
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
