<?php
/** @var list<array> $destinos @var int $empId @var ?string $secreto @var int $secretoDe */
use TuWhatsApp\Eventos;
?>
<div class="cabeza tk-titulo-pagina"><h1>Conexiones salientes</h1></div>
<p class="suave pequeno">Avisa a Make, Zapier, n8n o a tu propio sistema cuando pasa algo en tu WhatsApp. Cada aviso se manda por internet (POST con JSON) y lleva una firma para que tu sistema sepa que es nuestro.
Si tu sistema no contesta, lo intentamos otra vez a 1, 5, 30 y 120 minutos. Si falla 20 veces seguidas, pausamos el destino y te avisamos.</p>

<?php if ($secreto !== null): ?>
<p class="aviso aviso-info tk-aviso info">Clave secreta (cópiala ahora, no se vuelve a mostrar): <code><?= e($secreto) ?></code></p>
<?php endif; ?>

<?php foreach ($destinos as $d): $marcados = explode(',', (string) $d['eventos']); $entregas = Eventos::entregas(db(), $empId, (int) $d['id']); ?>
<section class="tarjeta tk-tarjeta">
    <h2><?= e($d['nombre']) ?> <?= $d['activo'] ? '<span class="etiqueta">Activo</span>' : '<span class="etiqueta">En pausa</span>' ?></h2>
    <?php if ((string) $d['pausado_motivo'] !== ''): ?><p class="aviso aviso-error tk-aviso mal"><?= e($d['pausado_motivo']) ?></p><?php endif; ?>
    <form method="post" class="formulario">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <label>Nombre<input name="nombre" maxlength="80" required value="<?= e($d['nombre']) ?>"></label>
        <label>Dirección (https://…)<input name="url" type="url" maxlength="500" required value="<?= e($d['url']) ?>"></label>
        <fieldset><legend>Avisar cuando…</legend>
            <?php foreach (Eventos::EVENTOS as $clave => $texto): ?>
            <label class="casilla"><input type="checkbox" name="eventos[]" value="<?= e($clave) ?>" <?= in_array($clave, $marcados, true) ? 'checked' : '' ?>> <?= e($texto) ?></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="fila-botones">
            <button class="boton tk-boton" name="accion" value="guardar">Guardar</button>
            <button class="boton boton-claro tk-boton secundario" name="accion" value="prueba">Enviar prueba</button>
            <button class="boton boton-claro tk-boton secundario" name="accion" value="<?= $d['activo'] ? 'pausar' : 'activar' ?>"><?= $d['activo'] ? 'Pausar' : 'Activar' ?></button>
            <button class="boton boton-claro tk-boton secundario" name="accion" value="secreto" onclick="return confirm('La clave anterior dejará de servir. ¿Seguir?')">Clave secreta nueva</button>
            <button class="boton boton-claro tk-boton secundario" name="accion" value="borrar" onclick="return confirm('¿Borrar este destino y su registro?')">Borrar</button>
        </div>
    </form>
    <h3>Últimas entregas</h3>
    <?php if (!$entregas): ?><p class="suave pequeno">Todavía no hay avisos.</p><?php else: ?>
    <table class="tabla"><thead><tr><th>Aviso</th><th>Estado</th><th>Respuesta</th><th>Tiempo</th><th>Intento</th><th>Cuándo</th><th></th></tr></thead><tbody>
    <?php foreach ($entregas as $x): ?>
        <tr>
            <td><?= e($x['evento']) ?></td>
            <td><?= e(['ok' => 'Entregado', 'pendiente' => 'Pendiente', 'fallido' => 'Falló', 'cancelado' => 'Cancelado'][$x['estado']] ?? $x['estado']) ?></td>
            <td><?= $x['http'] !== null ? (int) $x['http'] : '—' ?><?= $x['error'] !== '' ? ' · ' . e($x['error']) : '' ?></td>
            <td><?= $x['ms'] !== null ? (int) $x['ms'] . ' ms' : '—' ?></td>
            <td><?= (int) $x['intentos'] ?> de <?= Eventos::MAX_INTENTOS ?></td>
            <td><?= e(date('d/m H:i', strtotime((string) $x['creado']))) ?></td>
            <td><form method="post"><?= csrf_campo() ?><input type="hidden" name="entrega" value="<?= (int) $x['id'] ?>"><button class="boton boton-claro tk-boton secundario" name="accion" value="reenviar">Reenviar</button></form></td>
        </tr>
    <?php endforeach; ?></tbody></table>
    <?php endif; ?>
</section>
<?php endforeach; ?>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?>
    <h2>Nuevo destino</h2>
    <label>Nombre<input name="nombre" maxlength="80" required placeholder="Make: pedidos"></label>
    <label>Dirección (https://…)<input name="url" type="url" maxlength="500" required placeholder="https://hook.make.com/abc123"></label>
    <fieldset><legend>Avisar cuando…</legend>
        <?php foreach (Eventos::EVENTOS as $clave => $texto): ?>
        <label class="casilla"><input type="checkbox" name="eventos[]" value="<?= e($clave) ?>"> <?= e($texto) ?></label>
        <?php endforeach; ?>
    </fieldset>
    <p class="suave pequeno">Al crearlo te mostramos una clave secreta (una sola vez) para comprobar la firma de cada aviso.</p>
    <button class="boton tk-boton" name="accion" value="crear">Crear destino</button>
</form>
