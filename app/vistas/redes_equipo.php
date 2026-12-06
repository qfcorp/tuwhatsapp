<?php
/** Sección «Equipo de marketing» de la pantalla Redes. Usa las variables de redes.php. */
use TuWhatsApp\Redes;
use TuWhatsApp\RedesEquipo;

$chipPub = ['borrador' => 'chip', 'aprobada' => 'chip chip-cliente', 'programada' => 'chip chip-cliente', 'publicada' => 'chip chip-cliente', 'fallo' => 'chip'];
$faltanEq = 0;
foreach ($pubsEq as $x) {
    if (in_array($x['estado'], ['borrador', 'fallo'], true)) {
        $faltanEq++;
    }
}
$camposPagina = function (?array $pg) use ($cfg): void {
    $n = $pg ? (int) $pg['id'] : 0;
    $v = fn (string $k, string $def = '') => e((string) ($pg[$k] ?? $def));
    ?>
    <label>Nombre de la página<input name="nombre" value="<?= $v('nombre') ?>" maxlength="60" required></label>
    <div class="fila-doble">
        <label>Nombre corto (sin espacios)<input name="clave" value="<?= $v('clave') ?>" maxlength="30" placeholder="tuvocalia"></label>
        <label>Dónde publica<select name="redes"><?php foreach (Redes::REDES as $k => $nom): ?><option value="<?= e($k) ?>" <?= ($pg['redes'] ?? 'ambas') === $k ? 'selected' : '' ?>><?= e($nom) ?></option><?php endforeach; ?></select></label>
    </div>
    <label>Color de la marca<input name="color" value="<?= $v('color') ?>" placeholder="#F28C28" maxlength="7"></label>
    <div class="fila-doble">
        <label>ID de la página de Facebook<input name="fb_pagina_id" value="<?= $v('fb_pagina_id') ?>" inputmode="numeric" maxlength="25"></label>
        <label>ID de la cuenta de Instagram<input name="ig_id" value="<?= $v('ig_id') ?>" inputmode="numeric" maxlength="25"></label>
    </div>
    <label>Token de esta página <?= ($pg['token'] ?? '') !== '' ? '<span class="chip chip-cliente">Guardado</span>' : '' ?>
        <input name="token" type="password" autocomplete="off" maxlength="600" placeholder="<?= ($pg['token'] ?? '') !== '' ? 'Déjalo vacío para conservar el que ya está' : 'Pega aquí el token (opcional)' ?>"></label>
    <p class="suave pequeno">Si lo dejas vacío, usa el token de la conexión principal (más abajo).</p>
    <?php if (($pg['token'] ?? '') !== ''): ?><label class="check"><input type="checkbox" name="quitar_token" value="1"> Borrar el token guardado de esta página</label><?php endif; ?>
    <label>Quién es la marca y qué hace (lo que la IA puede decir)<textarea name="conocimiento" rows="4" maxlength="3000"><?= $v('conocimiento') ?></textarea></label>
    <label>Cierre fijo de cada publicación (WhatsApp, web, «Pide tu demo»)<textarea name="cierre" rows="3" maxlength="300"><?= $v('cierre') ?></textarea></label>
    <label>Lista de temas en internet (opcional)<input name="fuente" value="<?= $v('fuente') ?>" maxlength="300" placeholder="https://tukansoftware.com/programas.json"></label>
    <p class="suave pequeno">Si la pones, cada sábado se suman solos los programas o productos nuevos de esa lista (los que ya tienes no se cambian).</p>
    <label>Calendario de la semana<textarea name="calendario" rows="5"><?= e(RedesEquipo::calendarioTexto($pg['calendario'] ?? [])) ?></textarea></label>
    <p class="suave pequeno">Una por línea: «lunes 10:00». O con tema fijo: «sábado 11:00 Tienda Tukán».</p>
    <label>Aprobación<select name="aprobacion"><?php foreach (RedesEquipo::APROBACION as $k => $nom): ?><option value="<?= e($k) ?>" <?= ($pg['aprobacion'] ?? 'revisar') === $k ? 'selected' : '' ?>><?= e($nom) ?></option><?php endforeach; ?></select></label>
    <input type="hidden" name="activa" value="0"><label class="check"><input type="checkbox" name="activa" value="1" <?= !$pg || $pg['activa'] ? 'checked' : '' ?>> Página activa</label>
    <input type="hidden" name="automatico" value="0"><label class="check"><input type="checkbox" name="automatico" value="1" <?= !$pg || $pg['automatico'] ? 'checked' : '' ?>> Armar la semana sola cada sábado</label>
    <?php
};
$camposTema = function (?array $t): void {
    $v = fn (string $k, string $def = '') => e((string) ($t[$k] ?? $def));
    ?>
    <label>Nombre del tema (programa o producto)<input name="nombre" value="<?= $v('nombre') ?>" maxlength="60" required></label>
    <label>Enlace<input name="enlace" value="<?= $v('enlace') ?>" placeholder="https://..." maxlength="200"></label>
    <label>Ficha: qué es y qué hace (la IA solo dice lo que está aquí)<textarea name="ficha" rows="4" maxlength="2000" required><?= $v('ficha') ?></textarea></label>
    <label>Frases para la imagen (una por línea)<textarea name="frases" rows="3"><?= $v('frases') ?></textarea></label>
    <label>Hashtags<input name="hashtags" value="<?= $v('hashtags') ?>"></label>
    <label>Cierre propio (opcional)<textarea name="cierre" rows="2" maxlength="300"><?= $v('cierre') ?></textarea></label>
    <div class="fila-doble">
        <label>Orden<input type="number" name="orden" value="<?= (int) ($t['orden'] ?? 0) ?>"></label>
        <div><input type="hidden" name="activo" value="0"><label class="check"><input type="checkbox" name="activo" value="1" <?= !$t || $t['activo'] ? 'checked' : '' ?>> Activo</label></div>
    </div>
    <?php
};
?>
<section class="tarjeta tk-tarjeta" id="equipo">
    <h2>Equipo de marketing</h2>
    <p class="suave">Cada semana el equipo arma las publicaciones de tus páginas. Tú solo las revisas y las apruebas.</p>

    <h3>La semana</h3>
    <p><b><?= e(ucfirst(RedesEquipo::semanaBonita($semanaEq))) ?></b></p>
    <?php if (!$pubsEq): ?>
    <p class="suave">Todavía no hay publicaciones armadas para esta semana. Toca «Armar la semana que viene».</p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="tabla">
        <thead><tr><th>Imagen</th><th>Día</th><th>Página</th><th>Tema</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($pubsEq as $x): $f = $x['programada'] ? new DateTimeImmutable((string) $x['programada']) : null; ?>
        <tr>
            <td><?php if ($x['imagen_ruta']): ?><a href="#pub<?= (int) $x['id'] ?>"><img src="<?= e(url('redes', ['imagen' => (int) $x['id']])) ?>" alt="" width="56" height="56" loading="lazy" style="border-radius:6px;display:block"></a><?php endif; ?></td>
            <td><a href="#pub<?= (int) $x['id'] ?>"><?= $f ? e(ucfirst(RedesEquipo::DIAS[(int) $f->format('N')]) . ' ' . $f->format('H:i')) : 'sin hora' ?></a></td>
            <td><?= e((string) $x['pagina_nombre']) ?></td>
            <td><?= e((string) ($x['tema_nombre'] ?? '')) ?></td>
            <td><span class="<?= e($chipPub[$x['estado']] ?? 'chip') ?>"><?= e(Redes::ESTADOS[$x['estado']] ?? $x['estado']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($resumenEq !== ''): ?><p class="suave pequeno" style="white-space:pre-wrap"><?= e($resumenEq) ?></p><?php endif; ?>
    <?php endif; ?>

    <div class="fila-botones">
        <form method="post" class="formulario" style="display:inline">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_armar">
            <?php if (count($paginasEq) > 1): ?><label>Página<select name="pagina_id"><option value="">Todas</option><?php foreach ($paginasEq as $pg): ?><option value="<?= (int) $pg['id'] ?>"><?= e($pg['nombre']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
            <button class="boton tk-boton">Armar la semana que viene</button>
        </form>
        <form method="post" class="formulario" style="display:inline" onsubmit="return confirm('Se borran los borradores de la semana que viene y se arman de nuevo. Lo ya aprobado se queda. ¿Seguir?')">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_otra_vez">
            <button class="boton tk-boton secundario">Armar otra vez</button>
        </form>
        <?php if ($faltanEq > 0): ?>
        <form method="post" class="formulario" style="display:inline">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_aprobar"><input type="hidden" name="semana" value="<?= e($semanaEq) ?>">
            <button class="boton tk-boton">✅ Aprobar toda la semana</button>
        </form>
        <?php endif; ?>
    </div>
    <p class="suave pequeno">También puedes pedirlo por WhatsApp o por voz desde tu celular: «arma la semana», «aprueba la semana», «cómo va la semana».</p>

    <h3>Tus páginas</h3>
    <?php if (!$paginasEq): ?><p class="suave">Todavía no tienes páginas. Agrega la primera abajo.</p><?php endif; ?>
    <?php foreach ($paginasEq as $pg): $pid = (int) $pg['id'];
        $cfgPg = ['token' => (string) $pg['token'] !== '' ? $pg['token'] : $cfg['token'], 'fb_pagina_id' => $pg['fb_pagina_id'], 'ig_id' => $pg['ig_id']];
        $con = Redes::conectada($cfgPg, (string) $pg['redes']);
        $temas = $temasEq[$pid] ?? []; ?>
    <article class="tarjeta tk-tarjeta" id="pagina<?= $pid ?>">
        <p><b><?= e($pg['nombre']) ?></b> <span class="chip"><?= e(Redes::REDES[$pg['redes']] ?? $pg['redes']) ?></span>
            <span class="<?= $con ? 'chip chip-cliente' : 'chip' ?>"><?= $con ? 'Conectada' : 'Sin conexión' ?></span>
            <?= $pg['activa'] ? '' : '<span class="chip">Apagada</span>' ?></p>
        <p class="suave pequeno">Semanas aprobadas: <?= (int) $pg['semanas_aprobadas'] ?> · Aprobación: <?= e(RedesEquipo::APROBACION[$pg['aprobacion']] ?? $pg['aprobacion']) ?>.
            <?php if ($pg['aprobacion'] === 'sola' && (int) $pg['semanas_aprobadas'] < 1): ?>«Sola» empieza después de que apruebes una semana a mano.<?php endif; ?>
            <?php if (!$con): ?> Sin conexión, descargas la imagen y publicas tú.<?php endif; ?></p>
        <details>
            <summary>Cambiar</summary>
            <form method="post" class="formulario">
                <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_pagina"><input type="hidden" name="id" value="<?= $pid ?>">
                <?php $camposPagina($pg); ?>
                <button class="boton tk-boton">Guardar la página</button>
            </form>
            <form method="post" class="formulario" onsubmit="return confirm('¿Borrar esta página con sus temas y publicaciones sin publicar?')">
                <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_pagina_borrar"><input type="hidden" name="id" value="<?= $pid ?>">
                <button class="boton boton-claro tk-boton peligro">Borrar la página</button>
            </form>
        </details>
        <?php if (trim((string) ($pg['fuente'] ?? '')) !== ''): ?>
        <form method="post" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_sincronizar"><input type="hidden" name="id" value="<?= $pid ?>">
            <button class="boton tk-boton secundario">Buscar programas nuevos ahora</button>
            <span class="suave pequeno"><?= !empty($pg['fuente_revisada']) ? 'Revisada el ' . e((new DateTimeImmutable((string) $pg['fuente_revisada']))->format('d/m/Y H:i')) : 'Se revisa sola cada sábado.' ?></span>
        </form>
        <?php endif; ?>
        <details>
            <summary>Temas (<?= count($temas) ?>)</summary>
            <?php foreach ($temas as $t): ?>
            <details>
                <summary><?= e($t['nombre']) ?><?= $t['activo'] ? '' : ' (apagado)' ?></summary>
                <form method="post" class="formulario">
                    <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_tema"><input type="hidden" name="pagina_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <?php $camposTema($t); ?>
                    <button class="boton tk-boton secundario">Guardar el tema</button>
                </form>
                <form method="post" class="formulario" onsubmit="return confirm('¿Borrar este tema?')">
                    <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_tema_borrar"><input type="hidden" name="pagina_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <button class="boton boton-claro tk-boton peligro">Borrar el tema</button>
                </form>
            </details>
            <?php endforeach; ?>
            <details>
                <summary>Agregar un tema</summary>
                <form method="post" class="formulario">
                    <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_tema"><input type="hidden" name="pagina_id" value="<?= $pid ?>">
                    <?php $camposTema(null); ?>
                    <button class="boton tk-boton secundario">Agregar el tema</button>
                </form>
            </details>
        </details>
    </article>
    <?php endforeach; ?>

    <details>
        <summary>Agregar una página</summary>
        <form method="post" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="equipo_pagina">
            <?php $camposPagina(null); ?>
            <button class="boton tk-boton">Agregar la página</button>
        </form>
    </details>
</section>
