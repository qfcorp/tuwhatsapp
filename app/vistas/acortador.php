<?php
/**
 * (11 dic 2026) Achicar enlaces (src/Acortador.php): achicar un enlace con la dirección elegida, últimos enlaces y ajustes de la cuenta.
 * @var array{dominio:string, auto:bool} $ajustes @var string $ultimo @var bool $configurado @var string $dominioSel @var list<array> $lista
 */
use TuWhatsApp\Acortador;
$origenes = ['manual' => 'Esta pantalla', 'boton' => 'Botón en un mensaje', 'auto' => 'Automático'];
?>
<div class="cabeza tk-titulo-pagina"><div class="titulo"><h1>Achicar enlaces</h1><?= ayuda_inicio() ?>Convierte un enlace largo en uno corto con la dirección que elijas.
Debajo de las cajas de mensajes también sale el botón <b>🔗 Achicar enlaces</b> cuando escribes un enlace largo. Si prendes el <b>automático</b>,
los mensajes que envía el programa salen con los enlaces achicados solos.<?= ayuda_fin() ?></div></div>

<?php if (!$configurado): ?>
<div class="aviso aviso-error">El acortador no está configurado en el servidor (deploy/conectar_acortador.sh).</div>
<?php endif; ?>

<?php if ($ultimo !== ''): ?>
<section class="tarjeta tk-tarjeta">
    <h2>Tu enlace corto</h2>
    <p><code class="copiable" style="font-size:1.15em"><?= e($ultimo) ?></code></p>
    <div class="fila-botones">
        <button type="button" class="boton tk-boton copiar" data-copiar="<?= e($ultimo) ?>">Copiar enlace</button>
        <a class="boton boton-claro" href="<?= e($ultimo) ?>.qr" target="_blank" rel="noopener">Código QR</a>
    </div>
</section>
<?php endif; ?>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="achicar">
    <h2>Achicar un enlace</h2>
    <label>Enlace largo<input type="url" name="url" required placeholder="https://..." autocomplete="off"></label>
    <label>Dirección
        <select name="dominio"><?php foreach (Acortador::DOMINIOS as $d => $n): ?><option value="<?= e($d) ?>"<?= $d === $dominioSel ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    </label>
    <label>Palabra (opcional; vacío = una al azar)<input name="palabra" maxlength="100" pattern="[A-Za-z0-9]*" placeholder="promomayo (solo letras y números)" autocomplete="off"></label>
    <button class="boton tk-boton"<?= $configurado ? '' : ' disabled' ?>>🔗 Achicar</button>
</form>

<section class="tarjeta tk-tarjeta">
    <h2>Últimos enlaces</h2>
    <?php if (!$lista): ?><p class="suave">Todavía no hay enlaces.</p><?php endif; ?>
    <?php foreach ($lista as $x): $c = 'https://' . $x['dominio'] . '/' . $x['palabra']; ?>
    <div class="fila-enlace" style="padding:8px 0;border-bottom:1px solid var(--borde, #eee)">
        <div><a href="<?= e($c) ?>" target="_blank" rel="noopener"><b><?= e($c) ?></b></a>
            · <button type="button" class="enlace copiar" data-copiar="<?= e($c) ?>">Copiar</button>
            · <a href="<?= e($c) ?>.qr" target="_blank" rel="noopener">QR</a></div>
        <div class="suave pequeno" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($x['url_larga']) ?></div>
        <div class="suave pequeno"><?= e($origenes[$x['origen']] ?? $x['origen']) ?> · <?= e(date('d/m/Y H:i', strtotime((string) $x['creado']))) ?></div>
    </div>
    <?php endforeach; ?>
</section>

<?php if (es_admin()): ?>
<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="ajustes">
    <h2>Ajustes</h2>
    <label>Dirección por defecto (la usan el botón y el automático)
        <select name="dominio"><?php foreach (Acortador::DOMINIOS as $d => $n): ?><option value="<?= e($d) ?>"<?= $d === $ajustes['dominio'] ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    </label>
    <label class="casilla"><input type="checkbox" name="auto" value="1"<?= $ajustes['auto'] ? ' checked' : '' ?>> Achicar solos los enlaces largos de los mensajes que envía el programa (chat, respuestas automáticas y chatbots)</label>
    <p class="suave pequeno">Los enlaces de menos de <?= Acortador::LARGO_MINIMO ?> letras se dejan como están. Si el acortador no contesta, el mensaje sale igual con el enlace largo. Las plantillas de Meta no se cambian.</p>
    <button class="boton tk-boton">Guardar ajustes</button>
</form>
<form method="post" class="derecha"><?= csrf_campo() ?><input type="hidden" name="accion" value="probar"><button class="enlace">Probar la conexión</button></form>
<?php endif; ?>
