<?php
/** @var array $linea @var list<array> $pubs @var array $cfg @var bool $iaActiva @var bool $iaDisponible @var list<array> $productos @var string $semanaEq @var list<array> $paginasEq @var array $temasEq @var list<array> $pubsEq @var string $resumenEq */
use TuWhatsApp\Redes;
use TuWhatsApp\RedesEquipo;

$conFb = Redes::conectada($cfg, 'facebook');
$conIg = Redes::conectada($cfg, 'instagram');
$cuando = function (?string $v): string {
    return $v ? (new DateTimeImmutable($v))->format('Y-m-d\TH:i') : '';
};
$bonito = function (?string $v): string {
    return $v ? (new DateTimeImmutable($v))->format('d/m/Y H:i') : 'sin hora';
};
$chipsEstado = ['borrador' => 'chip', 'aprobada' => 'chip chip-cliente', 'programada' => 'chip chip-cliente', 'publicada' => 'chip chip-cliente', 'fallo' => 'chip'];
?>
<div class="cabeza tk-titulo-pagina"><h1>Redes</h1></div>
<?php if (!empty($equipoActivo)): require __DIR__ . '/redes_equipo.php'; else: ?>
<section class="tarjeta tk-tarjeta">
    <h2>Equipo de marketing <span class="chip">Extra</span></h2>
    <p class="suave">Cada sábado arma solo las publicaciones de la semana siguiente de tus páginas, turnando tus productos o servicios, y tú las apruebas con un botón o diciendo «aprueba la semana». Viene en el plan Todo incluido + IA.</p>
    <a class="boton tk-boton secundario" href="<?= e(url('cuenta')) ?>">Pedir a Tukán</a>
</section>
<?php endif; ?>
<p class="suave">La IA arma tus publicaciones de la semana para Facebook e Instagram con lo que sabe de tu negocio, el tono de tu marca y tu catálogo, con una imagen cuadrada lista.
Tú las revisas y las apruebas. Si conectas tu página y tu Instagram (abajo, en «Conexión») se publican solas a la hora elegida; si no, descargas la imagen, copias el texto y publicas tú.</p>

<?php if (!$iaActiva): ?>
<p class="aviso aviso-info">Armar publicaciones con la IA necesita el extra de IA, y no está incluido en tu plan. Puedes escribir tus publicaciones a mano (abajo) y todo lo demás funciona igual.</p>
<?php elseif (!$iaDisponible): ?>
<p class="aviso aviso-info">La IA no está disponible en este momento. Puedes escribir tus publicaciones a mano (abajo).</p>
<?php endif; ?>

<section class="tarjeta tk-tarjeta">
    <h2>Armar el plan de la semana</h2>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="plan">
        <label>Cuántas publicaciones
            <select name="cantidad"><?php for ($i = Redes::MIN_PLAN; $i <= Redes::MAX_PLAN; $i++): ?><option value="<?= $i ?>" <?= $i === Redes::PLAN_NORMAL ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select>
        </label>
        <button class="boton tk-boton" <?= $iaActiva ? '' : 'disabled' ?>>Armar el plan de la semana</button>
        <p class="suave pequeno">La IA usa «Lo que sabe la IA» (en Agente con IA), el tono de la marca y los productos de tu catálogo (con foto, precio y stock). Tarda unos segundos.</p>
    </form>
    <h2>Una publicación desde una idea</h2>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="idea">
        <label>Tu idea<textarea name="idea" rows="2" maxlength="500" placeholder="Ejemplo: promoción de fin de mes en los zapatos deportivos" required></textarea></label>
        <button class="boton tk-boton secundario" <?= $iaActiva ? '' : 'disabled' ?>>Armar la publicación</button>
    </form>
    <details>
        <summary>Escribir yo mismo</summary>
        <form method="post" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="mano">
            <label>Texto<textarea name="texto" rows="3" maxlength="2000" required></textarea></label>
            <label>Hashtags<input name="hashtags" placeholder="#tienda #oferta"></label>
            <label>Frase para la imagen<input name="frase" maxlength="90" placeholder="Oferta de la semana"></label>
            <div class="fila-doble">
                <label>Red<select name="red"><?php foreach (Redes::REDES as $k => $n): ?><option value="<?= e($k) ?>" <?= $k === 'ambas' ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
                <label>Producto (opcional)<select name="producto_id"><option value="">Ninguno</option><?php foreach ($productos as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['nombre']) ?></option><?php endforeach; ?></select></label>
            </div>
            <label>Día y hora (opcional)<input type="datetime-local" name="programada"></label>
            <button class="boton tk-boton secundario">Crear en borrador</button>
        </form>
    </details>
</section>

<section class="tarjeta tk-tarjeta">
    <h2>Publicaciones</h2>
    <?php if (!$pubs): ?>
    <p class="suave">Todavía no hay publicaciones. Arma el plan de la semana arriba.</p>
    <?php endif; ?>
    <?php foreach ($pubs as $p): $id = (int) $p['id']; $cerrada = $p['estado'] === 'publicada'; ?>
    <article class="tarjeta tk-tarjeta" id="pub<?= $id ?>">
        <p><span class="<?= e($chipsEstado[$p['estado']] ?? 'chip') ?>"><?= e(Redes::ESTADOS[$p['estado']] ?? $p['estado']) ?></span>
            <b><?= e(Redes::REDES[$p['red']] ?? $p['red']) ?></b> · <?= e($bonito($p['programada'])) ?>
            <?= $p['producto_nombre'] ? ' · ' . e($p['producto_nombre']) : '' ?>
            <?= !empty($p['pagina_nombre']) ? '<span class="chip">' . e($p['pagina_nombre']) . '</span>' : '' ?>
            <?= !empty($p['tema_nombre']) ? '<span class="chip">' . e($p['tema_nombre']) . '</span>' : '' ?></p>
        <?php if ($p['estado'] === 'fallo' && $p['error'] !== ''): ?><p class="aviso aviso-error pequeno"><?= e($p['error']) ?></p><?php endif; ?>
        <?php if ($p['estado'] === 'publicada'): ?><p class="suave pequeno"><?= $p['publicado_en'] ? 'Publicada el ' . e($bonito($p['publicado_en'])) . '.' : 'Publicada.' ?>
            <?php if ($p['fb_post_id'] !== ''): ?><span class="chip">Facebook</span><?php endif; ?> <?php if ($p['ig_post_id'] !== ''): ?><span class="chip">Instagram</span><?php endif; ?></p><?php endif; ?>
        <?php if ($p['imagen_ruta']): ?>
        <p><a href="<?= e(url('redes', ['imagen' => $id])) ?>" target="_blank" rel="noopener"><img src="<?= e(url('redes', ['imagen' => $id])) ?>" alt="Imagen de la publicación" width="240" height="240" loading="lazy" style="border-radius:8px;max-width:100%;height:auto"></a></p>
        <?php else: ?><p class="suave pequeno">Esta publicación no tiene imagen: genérala o sube una.</p><?php endif; ?>
        <?php if ($cerrada): ?>
        <p style="white-space:pre-wrap"><?= e(Redes::pie($p)) ?></p>
        <?php else: ?>
        <form method="post" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $id ?>">
            <label>Texto<textarea name="texto" rows="4" maxlength="2000"><?= e($p['texto']) ?></textarea></label>
            <label>Hashtags<input name="hashtags" value="<?= e($p['hashtags']) ?>"></label>
            <label>Frase sobre la imagen<input name="frase" maxlength="90" value="<?= e($p['frase']) ?>"></label>
            <div class="fila-doble">
                <label>Red<select name="red"><?php foreach (Redes::REDES as $k => $n): ?><option value="<?= e($k) ?>" <?= $p['red'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
                <label>Producto<select name="producto_id"><option value="0">Ninguno</option><?php foreach ($productos as $pr): ?><option value="<?= (int) $pr['id'] ?>" <?= (int) $p['producto_id'] === (int) $pr['id'] ? 'selected' : '' ?>><?= e($pr['nombre']) ?></option><?php endforeach; ?></select></label>
            </div>
            <label>Día y hora<input type="datetime-local" name="programada" value="<?= e($cuando($p['programada'])) ?>"></label>
            <button class="boton tk-boton secundario" name="accion" value="guardar">Guardar cambios</button>
            <?php if (in_array($p['estado'], ['borrador', 'fallo'], true)): ?>
            <button class="boton tk-boton" name="accion" value="aprobar">Aprobar<?= ($conFb || $conIg) ? ' y programar' : '' ?></button>
            <?php else: ?>
            <button class="boton tk-boton secundario" name="accion" value="desaprobar">Volver a borrador</button>
            <?php endif; ?>
            <?php if (in_array($p['estado'], ['aprobada', 'programada', 'fallo'], true) && Redes::conectada($cfg, (string) $p['red'])): ?>
            <button class="boton tk-boton" name="accion" value="publicar">Publicar ahora</button>
            <?php endif; ?>
        </form>
        <form method="post" enctype="multipart/form-data" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $id ?>">
            <label>Cambiar la imagen (JPG o PNG)<input type="file" name="imagen" accept="image/jpeg,image/png"></label>
            <button class="boton tk-boton secundario" name="accion" value="imagen_subir">Subir esta imagen</button>
            <button class="boton tk-boton secundario" name="accion" value="imagen_hacer">Hacer la imagen otra vez</button>
        </form>
        <?php endif; ?>
        <div class="fila-botones">
            <?php if ($p['imagen_ruta']): ?><a class="boton boton-claro tk-boton secundario" href="<?= e(url('redes', ['imagen' => $id, 'bajar' => 1])) ?>">Descargar imagen</a><?php endif; ?>
            <button type="button" class="boton boton-claro tk-boton secundario copiar" data-copiar="<?= e(Redes::pie($p)) ?>">Copiar texto</button>
            <?php if (in_array($p['estado'], ['aprobada', 'programada', 'fallo'], true)): ?>
            <form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="marcar_publicada"><button class="boton boton-claro tk-boton secundario">Ya la publiqué yo</button></form>
            <?php endif; ?>
            <form method="post" style="display:inline" onsubmit="return confirm('¿Borrar esta publicación?')"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="borrar"><button class="boton boton-claro tk-boton peligro">Borrar</button></form>
        </div>
    </article>
    <?php endforeach; ?>
</section>

<form method="post" class="tarjeta tk-tarjeta formulario" id="conexion">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="conexion">
    <h2>Conexión con Facebook e Instagram (opcional)</h2>
    <p class="suave pequeno">Sin conexión todo funciona: descargas la imagen y copias el texto. Con conexión, lo aprobado con hora se publica solo. Necesitas la página de Facebook, la cuenta de Instagram
    empresarial enlazada a esa página y un token de la página (con los permisos de publicar de la app «Tukan Mensajes»). El token se guarda cifrado y no se vuelve a mostrar.</p>
    <div class="fila-doble">
        <label>ID de la página de Facebook<input name="fb_pagina_id" value="<?= e($cfg['fb_pagina_id']) ?>" inputmode="numeric" maxlength="25"></label>
        <label>ID de la cuenta de Instagram<input name="ig_id" value="<?= e($cfg['ig_id']) ?>" inputmode="numeric" maxlength="25"></label>
    </div>
    <label>Token de la página <?= $cfg['token'] !== '' ? '<span class="chip chip-cliente">Guardado</span>' : '' ?>
        <input name="token" type="password" autocomplete="off" maxlength="600" placeholder="<?= $cfg['token'] !== '' ? 'Déjalo vacío para conservar el que ya está' : 'Pega aquí el token' ?>"></label>
    <?php if ($cfg['token'] !== ''): ?><label class="check"><input type="checkbox" name="quitar_token" value="1"> Borrar el token guardado</label><?php endif; ?>
    <label>Color de tu marca para las imágenes (opcional)<input name="color" value="<?= e($cfg['color']) ?>" placeholder="#F28C28" maxlength="7"></label>
    <button class="boton tk-boton">Guardar conexión</button>
    <?php if ($cfg['prueba_msj'] !== ''): ?><p class="<?= $cfg['prueba_ok'] ? 'aviso aviso-ok' : 'aviso aviso-error' ?> pequeno"><?= e($cfg['prueba_msj']) ?></p><?php endif; ?>
</form>
<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="probar">
    <button class="boton tk-boton secundario">Probar conexión</button>
</form>
