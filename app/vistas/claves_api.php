<?php
/** @var array $empresa @var list<array> $claves @var list<array> $registro @var ?array $nueva */
use TuWhatsApp\ApiClaves;
$base = rtrim((string) (getenv('TUWA_URL') ?: ''), '/');
$activas = array_filter($claves, fn ($k) => $k['revocada_en'] === null);
?>
<div class="cabeza tk-titulo-pagina"><div class="titulo"><h1>Claves de API</h1><?= ayuda_inicio() ?>Una clave deja que <b>Claude</b> u otro programa vea tus conversaciones y, si tú quieres, mande mensajes por ti.
Cada clave es solo de tu cuenta. Se muestra <b>una sola vez</b> al crearla: cópiala y guárdala. Si se pierde o se filtra, revócala y crea otra.<?= ayuda_fin() ?></div></div>

<?php if ($nueva): ?>
<section class="tarjeta tk-tarjeta">
    <h2>Tu clave nueva: <?= u($nueva['nombre']) ?></h2>
    <p class="aviso aviso-info tk-aviso info">Cópiala ahora, no se vuelve a mostrar:</p>
    <p><code class="copiable"><?= e($nueva['clave']) ?></code></p>
    <div class="fila-botones"><button type="button" class="boton boton-claro copiar" data-copiar="<?= e($nueva['clave']) ?>">Copiar clave</button></div>
    <p class="suave pequeno">Alcance: <b><?= e(ApiClaves::ALCANCES[$nueva['alcance']] ?? $nueva['alcance']) ?></b></p>
    <p class="suave pequeno">Para Claude con cabecera (Claude Code, Cursor): dirección <code><?= e($base) ?>/mcp.php</code> y cabecera <code>Authorization: Bearer <?= e($nueva['clave']) ?></code>.</p>
    <p class="suave pequeno">Para Claude.ai (conector personalizado, solo pide una dirección): <code><?= e($base) ?>/mcp.php?clave=<?= e($nueva['clave']) ?></code>. Esa dirección es secreta, como una contraseña.</p>
</section>
<?php endif; ?>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="crear">
    <h2>Crear una clave</h2>
    <label>Nombre (solo lo ves tú)<input name="nombre" required maxlength="60" placeholder="Claude"></label>
    <label>Qué puede hacer
        <select name="alcance">
            <option value="lectura">Solo leer (ver conversaciones, contactos y estadísticas)</option>
            <option value="lectura+envio">Leer y enviar (además: cambiar contactos y mandar mensajes)</option>
        </select>
    </label>
    <label>Pedidos por minuto (5 a 600)<input name="limite" type="number" min="5" max="600" value="60"></label>
    <p class="suave pequeno">Recomendado: empieza con «Solo leer». Aunque la clave pueda enviar, nunca se escribe a contactos personales y se respeta el tope de gasto de Meta y la regla de las 24 horas.</p>
    <button class="boton tk-boton">Crear clave</button>
</form>

<h2 class="separador">Tus claves</h2>
<?php if (!$claves): ?>
<div class="vacio"><p><b>Todavía no tienes claves.</b></p></div>
<?php endif; ?>
<?php foreach ($claves as $k): $viva = $k['revocada_en'] === null; ?>
<section class="tarjeta tk-tarjeta">
    <div class="cabeza tk-titulo-pagina"><h2><?= u($k['nombre']) ?></h2>
        <span class="chip <?= $viva ? 'chip-cliente' : 'chip-estado-suspendida' ?>"><?= $viva ? 'Activa' : 'Revocada' ?></span></div>
    <p class="suave pequeno">Empieza con <code><?= e($k['prefijo']) ?>…</code> · <?= e(ApiClaves::ALCANCES[$k['alcance']] ?? $k['alcance']) ?> · creada el <?= e(substr((string) $k['creada'], 0, 10)) ?></p>
    <p class="suave pequeno">Última vez usada: <?= $k['ultimo_uso'] ? e(substr((string) $k['ultimo_uso'], 0, 16)) : 'nunca' ?> · Pedidos en las últimas 24 horas: <?= (int) $k['pedidos_24h'] ?> · Límite: <?= (int) $k['limite_minuto'] ?> por minuto</p>
    <?php if ($viva): ?>
    <form method="post" class="fila-botones">
        <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
        <input name="limite" type="number" min="5" max="600" value="<?= (int) $k['limite_minuto'] ?>" aria-label="Pedidos por minuto">
        <button class="boton boton-claro tk-boton secundario" name="accion" value="limite">Cambiar límite</button>
        <button class="enlace enlace-rojo" name="accion" value="revocar" onclick="return confirm('¿Revocar esta clave? Dejará de servir ahora mismo.')">Revocar</button>
    </form>
    <?php endif; ?>
</section>
<?php endforeach; ?>

<?php if ($activas): ?>
<section class="tarjeta tk-tarjeta">
    <h2>Cómo conectarla</h2>
    <p class="suave pequeno">API REST (JSON). Ejemplo: ver las conversaciones sin leer.</p>
    <pre class="codigo">curl -H "Authorization: Bearer TU_CLAVE" "<?= e($base) ?>/api_v2.php/conversaciones?filtro=sin_leer"</pre>
    <p class="suave pequeno">Servidor MCP para Claude y otros agentes:</p>
    <pre class="codigo"><?= e($base) ?>/mcp.php</pre>
    <p class="suave pequeno">Claude Code: <code>claude mcp add --transport http whatsapp <?= e($base) ?>/mcp.php --header "Authorization: Bearer TU_CLAVE"</code></p>
</section>
<?php endif; ?>

<h2 class="separador">Registro de uso</h2>
<?php if (!$registro): ?>
<p class="suave">Todavía nadie usó la API.</p>
<?php else: ?>
<div class="tabla-desliza"><table class="tabla tk-tabla">
    <thead><tr><th>Cuándo</th><th>Clave</th><th>Acción</th><th>IP</th><th>Resultado</th></tr></thead>
    <tbody>
    <?php foreach ($registro as $r): ?>
    <tr><td><?= e(substr((string) $r['creado'], 0, 19)) ?></td><td><?= $r['clave_nombre'] !== null ? u($r['clave_nombre']) . ' <small>(' . e($r['prefijo']) . '…)</small>' : '—' ?></td>
        <td><?= e(($r['via'] === 'mcp' ? 'MCP · ' : '') . ($r['accion'] !== '' ? $r['accion'] : '—')) ?></td><td><?= e($r['ip']) ?></td><td><?= $r['http'] === null ? '—' : (int) $r['http'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
