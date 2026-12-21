<?php
/** @var array $linea @var array $cfg @var array $resumen @var list<array> $pedidos @var list<array> $plantillas @var ?string $errorMeta @var ?array $sugerencia @var array $datosForm */
use TuWhatsApp\Contactos;
use TuWhatsApp\IdiomaCliente;
use TuWhatsApp\Resenas;
$fecha = fn (?string $t) => $t ? (new DateTimeImmutable($t))->format('d/m H:i') : '';
$conIa = modulo('ia');
?>
<div class="cabeza tk-titulo-pagina"><div class="titulo"><h1>⭐ Reseñas de Google</h1><?= ayuda_inicio() ?>Pide la reseña de Google a tus clientes por WhatsApp, solo o con un botón en el chat.
El enlace que recibe el cliente es de WhatsApp Tukán: cuenta cuántos lo tocaron y los manda a Google.<?= ayuda_fin() ?></div></div>

<section class="tarjeta tk-tarjeta">
    <h2>Cómo va</h2>
    <p><b><?= (int) $resumen['enviados'] ?></b> pedidos enviados · <b><?= (int) $resumen['tocados'] ?></b> tocaron el enlace · <b><?= e(number_format((float) $resumen['porcentaje'], 1, ',', '.')) ?>%</b></p>
    <p class="suave pequeno"><?= (int) $resumen['programados'] ?> esperando su hora · <?= (int) $resumen['pendientes'] ?> en <a href="<?= e(url('pendientes')) ?>">Pendientes</a> (mándalos gratis desde el celular).
    Tocar el enlace no significa que dejaron la reseña: eso solo lo ve Google.</p>
</section>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="guardar">
    <h2>Configuración de este número</h2>
    <label class="check"><input type="checkbox" name="activo" value="1" <?= $cfg['activo'] ? 'checked' : '' ?>> Pedir reseñas de Google en este número</label>
    <label>Enlace de reseña de Google (o el Place ID)<input name="enlace" maxlength="300" value="<?= e($cfg['enlace']) ?>" placeholder="https://g.page/r/XXXX/review"></label>
    <p class="suave pequeno">Sirve el enlace corto de tu ficha (<code>g.page/…/review</code>), el de <code>search.google.com/local/writereview?placeid=…</code> o solo el Place ID. En tu ficha de Google: «Pedir reseñas».</p>
    <label>Cuándo pedirla<select name="cuando">
        <?php foreach (Resenas::CUANDO as $k => $n): ?><option value="<?= e($k) ?>" <?= $cfg['cuando'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
    </select></label>
    <div class="fila-doble">
        <label>Esperar (horas)<input name="horas" type="number" min="0" max="720" value="<?= (int) $cfg['horas'] ?>"></label>
        <label>No volver a pedírsela al mismo contacto antes de (días)<input name="dias" type="number" min="0" max="3650" value="<?= (int) $cfg['dias'] ?>"></label>
    </div>
    <h3>Texto del pedido</h3>
    <p class="suave pequeno">Usa <code>{nombre}</code> y <code>{negocio}</code>. El enlace se agrega solo al final (o ponlo donde quieras con <code>{enlace}</code>). Vacío = texto de siempre. Se manda en el idioma del cliente.</p>
    <?php foreach (IdiomaCliente::IDIOMAS as $cod => $nombre): if ($cod === 'ht') { continue; } /* al kreyòl se le manda en francés */ ?>
    <label><?= e(IdiomaCliente::BANDERAS[$cod] . ' ' . $nombre) ?><textarea name="texto_<?= e($cod) ?>" rows="2" maxlength="600" placeholder="<?= e(\TuWhatsApp\FrasesCliente::t('resena_pedido', $cod)) ?>"><?= e($cfg['textos'][$cod] ?? '') ?></textarea></label>
    <?php endforeach; ?>
    <h3>Si pasaron más de 24 horas desde su último mensaje</h3>
    <?php if ($errorMeta): ?><p class="aviso aviso-error tk-aviso mal">No se pudieron traer las plantillas de Meta: <?= e($errorMeta) ?></p><?php endif; ?>
    <label>Plantilla aprobada (categoría Utilidad)<select name="plantilla">
        <option value="">Ninguna: dejarlo en Pendientes para mandarlo gratis desde el celular</option>
        <?php foreach ($plantillas as $p): $v = $p['nombre'] . '|' . $p['idioma']; ?>
        <option value="<?= e($v) ?>" <?= $cfg['plantilla'] === $v ? 'selected' : '' ?>><?= e($p['nombre'] . ' (' . $p['idioma'] . ') · ' . $p['espacios'] . ' datos') ?></option>
        <?php endforeach; ?>
    </select></label>
    <p class="suave pequeno">Los datos de la plantilla se llenan en orden: <code>{{1}}</code> nombre, <code>{{2}}</code> enlace, <code>{{3}}</code> nombre del negocio. Créala en <a href="<?= e(url('plantillas')) ?>">Plantillas</a>.
    Cuesta lo de una plantilla de utilidad y respeta el tope de gasto de Meta; si se llegó al tope, queda en Pendientes.</p>
    <button class="boton tk-boton">Guardar</button>
</form>

<section class="tarjeta tk-tarjeta" id="contestar">
    <h2>Contestar una reseña</h2>
    <?php if (!$conIa): ?>
    <p class="suave">Sugerir cómo contestar una reseña es parte del <b>extra de IA</b> (Agente con IA). Pídelo a Tukán y aquí pegas la reseña y te sugiere una respuesta corta con el tono de tu marca.</p>
    <?php else: ?>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="sugerir">
        <label>Texto de la reseña<textarea name="resena" rows="4" maxlength="3000" required placeholder="Pega aquí lo que escribió el cliente en Google"><?= e((string) ($datosForm['resena'] ?? '')) ?></textarea></label>
        <label>Estrellas<select name="estrellas">
            <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= (int) ($datosForm['estrellas'] ?? 5) === $i ? 'selected' : '' ?>><?= str_repeat('⭐', $i) ?></option><?php endfor; ?>
        </select></label>
        <button class="boton boton-claro tk-boton secundario">Sugerir respuesta</button>
    </form>
    <?php if ($sugerencia && !$sugerencia['ok']): ?><p class="aviso aviso-error tk-aviso mal"><?= e($sugerencia['error']) ?></p>
    <?php elseif ($sugerencia): ?>
    <p class="suave pequeno">Revísala antes de publicarla en Google (el tono sale de «Tono de la marca» en el Agente con IA).</p>
    <textarea readonly rows="4" class="codigo" id="respuesta-resena"><?= e($sugerencia['texto']) ?></textarea>
    <div class="fila-botones"><button type="button" class="boton boton-claro copiar" data-copiar="<?= e($sugerencia['texto']) ?>">Copiar</button></div>
    <?php endif; ?>
    <?php endif; ?>
    <p class="suave pequeno">Todavía no se conecta con tu ficha de Google para publicar la respuesta sola: la copias y la pegas en Google.</p>
</section>

<h2 class="separador">Pedidos de reseña</h2>
<?php if (!$pedidos): ?>
<div class="vacio"><p><b>Todavía no se ha pedido ninguna reseña.</b></p><p class="suave">Se piden solas según lo que elegiste arriba, o con el botón «⭐ Pedir reseña» en cada chat.</p></div>
<?php else: ?>
<ul class="lista-simple">
    <?php foreach ($pedidos as $p): ?>
    <li>
        <span><b><a href="<?= e(url('chat', ['c' => $p['contacto_id']])) ?>"><?= u(Contactos::nombre($p)) ?></a></b> · <?= e(Resenas::ESTADOS[$p['estado']] ?? $p['estado']) ?>
            · <?= e($p['estado'] === 'programado' ? 'sale ' . $fecha($p['enviar_en']) : $fecha($p['hecho_en'] ?? $p['creado'])) ?> · <?= e(Resenas::ORIGENES[$p['origen']] ?? $p['origen']) ?>
            <?php if (in_array($p['estado'], ['enviado', 'pendiente'], true)): ?>· <?= (int) $p['toques'] > 0 ? '👆 tocó el enlace ' . (int) $p['toques'] . ((int) $p['toques'] === 1 ? ' vez' : ' veces') : 'no lo ha tocado' ?><?php endif; ?><br>
            <span class="suave"><?= u(mb_strimwidth((string) $p['resultado'], 0, 120, '…')) ?></span></span>
        <?php if ($p['estado'] === 'programado'): ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="enlace enlace-rojo">Cancelar</button></form>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
