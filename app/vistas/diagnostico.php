<?php
/**
 * Diagnóstico de entregas (módulo `diagnostico`, solo administradores).
 * @var string $pestana @var int $dias @var list<array> $lineas @var list<array> $picos
 * @var ?array $fallidos @var ?array $registro @var ?array $filtros @var ?array $ruta @var ?array $reintento @var ?array $salud
 */
use TuWhatsApp\Diagnostico;

$luz = ['verde' => ['estado-ok', 'Todo bien'], 'amarillo' => ['estado-espera', 'Conviene revisar'], 'rojo' => ['estado-mal', 'Hay un problema']];
$pl = fn (int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);
$hora = fn (?string $ts) => $ts ? (new DateTimeImmutable($ts))->format('d/m/Y H:i:s') : '';
?>
<div class="cabeza tk-titulo-pagina"><div class="titulo"><h1>Diagnóstico</h1><?= ayuda_inicio() ?>Aquí ves los mensajes que no llegaron y por qué, lo que Meta nos avisó, el camino de cada mensaje y si tu número está sano. Si algo falla, te decimos qué hacer.<?= ayuda_fin() ?></div></div>

<?php foreach ($picos as $p): ?>
<div class="aviso aviso-error"><b><?= u($p['linea']) ?></b><br><?= (int) $p['n'] ?> mensajes fallaron en los últimos 15 minutos. Mira abajo qué está pasando.</div>
<?php endforeach; ?>

<nav class="pestanas" aria-label="Diagnóstico">
    <a href="<?= e(url('diagnostico')) ?>" class="<?= $pestana === 'fallidos' ? 'activo' : '' ?>">Mensajes fallidos</a>
    <a href="<?= e(url('diagnostico', ['t' => 'registro'])) ?>" class="<?= $pestana === 'registro' ? 'activo' : '' ?>">Registro de Meta</a>
    <a href="<?= e(url('diagnostico', ['t' => 'salud'])) ?>" class="<?= $pestana === 'salud' ? 'activo' : '' ?>">Salud de los números</a>
</nav>

<?php if ($pestana === 'fallidos'): ?>
<nav class="pestanas" aria-label="Período">
    <?php foreach (Diagnostico::DIAS as $d): ?><a href="<?= e(url('diagnostico', ['d' => $d])) ?>" class="<?= $dias === $d ? 'activo' : '' ?>">Últimos <?= (int) $d ?> días</a><?php endforeach; ?>
</nav>
<?php if (!$fallidos['grupos']): ?>
<div class="vacio"><p><b>No falló ningún mensaje en los últimos <?= (int) $dias ?> días.</b></p><p class="suave">Si alguno no llega, aparecerá aquí con el motivo.</p></div>
<?php else: ?>
<p class="suave"><?= e($pl((int) $fallidos['total'], 'mensaje no llegó', 'mensajes no llegaron')) ?> en los últimos <?= (int) $dias ?> días.</p>
<?php endif; ?>
<?php if ($fallidos['bloqueados'] > 0): ?>
<div class="aviso aviso-info"><?= e($pl((int) $fallidos['bloqueados'], 'mensaje no se envió', 'mensajes no se enviaron')) ?> por llegar al tope de gasto del mes. <a href="<?= e(url('gasto')) ?>">Ver el gasto en Meta</a></div>
<?php endif; ?>
<?php foreach ($fallidos['grupos'] as $g): ?>
<section class="tarjeta tk-tarjeta">
    <h2><?= $g['codigo'] ? 'Error ' . (int) $g['codigo'] : 'Otros errores' ?> · <?= e($pl((int) $g['cuantos'], 'mensaje', 'mensajes')) ?></h2>
    <p><b>Qué pasó</b></p>
    <p><?= e($g['explicacion']) ?></p>
    <p><b>Qué hacer</b></p>
    <p><?= e($g['que_hacer']) ?></p>
    <table class="tabla tk-tabla">
        <thead><tr><th>Cuándo</th><th>Número</th><th>Cliente</th><th>Mensaje</th><th></th></tr></thead>
        <tbody>
        <?php foreach (array_slice($g['mensajes'], 0, 15) as $m): ?>
        <tr>
            <td><?= e($hora($m['cuando'])) ?></td>
            <td><?= u($m['linea']) ?></td>
            <td><?= u($m['contacto']) ?></td>
            <td><?= u(mb_strimwidth($m['plantilla'] ? $m['plantilla'] : $m['texto'], 0, 80, '…')) ?></td>
            <td>
                <a class="chip" href="<?= e(url('diagnostico', ['t' => 'mensaje', 'm' => $m['id']])) ?>">Ver su ruta</a>
                <?php if ($m['reintentado']): ?><small class="chip estado-ok">Ya se reintentó</small>
                <?php elseif ($m['puede_reintentar']): ?>
                <form method="post" class="en-linea"><?= csrf_campo() ?><input type="hidden" name="accion" value="reintentar"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="d" value="<?= (int) $dias ?>">
                    <button class="boton tk-boton chico">Reintentar</button></form>
                <?php else: ?><small class="suave" title="<?= e($m['motivo']) ?>">No se puede reintentar</small><?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (count($g['mensajes']) > 15): ?><p class="suave pequeno">Se muestran los 15 más recientes.</p><?php endif; ?>
</section>
<?php endforeach; ?>

<?php elseif ($pestana === 'registro'): $f = $filtros; ?>
<form method="get" class="tarjeta tk-tarjeta formulario">
    <input type="hidden" name="r" value="diagnostico"><input type="hidden" name="t" value="registro">
    <h2>Buscar en lo que Meta nos avisó</h2>
    <div class="fila-doble">
        <label>Teléfono<input name="telefono" value="<?= e($f['telefono'] ?? '') ?>" inputmode="tel" placeholder="Ejemplo: 0991234567"></label>
        <label>Estado
            <select name="estado"><option value="">Todos</option>
            <?php foreach (Diagnostico::ESTADOS_LOG as $k => $n): ?><option value="<?= e($k) ?>" <?= ($f['estado'] ?? '') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
            </select></label>
    </div>
    <label>Texto del error<input name="error" value="<?= e($f['error'] ?? '') ?>" placeholder="Ejemplo: 131047 o Re-engagement"></label>
    <div class="fila-doble">
        <label>Desde<input type="date" name="desde" value="<?= e($f['desde'] ?? '') ?>"></label>
        <label>Hasta<input type="date" name="hasta" value="<?= e($f['hasta'] ?? '') ?>"></label>
    </div>
    <label class="casilla"><input type="checkbox" name="solo_error" value="1" <?= !empty($f['solo_error']) ? 'checked' : '' ?>> Solo los que tuvieron error</label>
    <button class="boton tk-boton">Buscar</button>
</form>
<?php if (!$registro['filas']): ?>
<div class="vacio"><p><b>No hay avisos de Meta con esos datos.</b></p><p class="suave">El registro guarda los últimos 30 días.</p></div>
<?php else: ?>
<p class="suave"><?= e($pl((int) $registro['total'], 'aviso encontrado', 'avisos encontrados')) ?> · página <?= (int) $registro['pagina'] ?> de <?= (int) $registro['paginas'] ?></p>
<section class="tarjeta tk-tarjeta">
    <table class="tabla tk-tabla">
        <thead><tr><th>Hora</th><th>Número</th><th>Teléfono</th><th>Aviso</th><th>Estado</th><th>Error</th></tr></thead>
        <tbody>
        <?php foreach ($registro['filas'] as $r): ?>
        <tr>
            <td><?= e($hora($r['recibido'])) ?></td>
            <td><?= u($r['linea']) ?></td>
            <td><?= u($r['telefono']) ?></td>
            <td><?= u($r['tipo']) ?></td>
            <td><?= e(Diagnostico::ESTADOS_LOG[$r['estado']] ?? ($r['estado'] !== '' ? $r['estado'] : '—')) ?></td>
            <td><?= $r['error'] ? u(mb_strimwidth((string) $r['error'], 0, 90, '…')) : '—' ?>
                <details><summary class="suave pequeno">Ver el aviso completo</summary><!--notr--><pre class="registro-json"><?= e($r['cuerpo']) ?></pre><!--/notr--></details></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php $q = array_filter($f, fn ($v) => $v !== ''); $q['t'] = 'registro'; ?>
<nav class="pestanas" aria-label="Páginas">
    <?php if ($registro['pagina'] > 1): ?><a href="<?= e(url('diagnostico', $q + ['p' => $registro['pagina'] - 1])) ?>">← Anterior</a><?php endif; ?>
    <?php if ($registro['pagina'] < $registro['paginas']): ?><a href="<?= e(url('diagnostico', $q + ['p' => $registro['pagina'] + 1])) ?>">Siguiente →</a><?php endif; ?>
</nav>
<?php endif; ?>

<?php elseif ($pestana === 'mensaje'): $m = $ruta['mensaje']; ?>
<p><a href="<?= e(url('diagnostico')) ?>">← Volver a los mensajes fallidos</a></p>
<section class="tarjeta tk-tarjeta">
    <h2>Ruta del mensaje</h2>
    <p class="suave"><?= u($m['linea']) ?> · <?= u($m['contacto']) ?> · <?= u($m['telefono']) ?></p>
    <p><?= u($m['plantilla'] ? $m['plantilla'] . ': ' . $m['texto'] : $m['texto']) ?></p>
    <ol class="ruta-mensaje">
        <?php foreach ($ruta['pasos'] as $p): ?>
        <li class="paso-<?= e($p['estado']) ?>">
            <?= ['hecho' => '✅', 'mal' => '❌', 'pendiente' => '⏳', 'omitido' => '➖'][$p['estado']] ?>
            <b><?= e($p['titulo']) ?></b>
            <?php if ($p['hora']): ?><span class="suave"> · <?= e($hora($p['hora'])) ?></span>
            <?php elseif ($p['estado'] === 'hecho'): ?><span class="suave"> · no se anotó la hora</span><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>
    <?php if (!empty($ruta['error'])): $er = $ruta['error']; ?>
    <div class="aviso aviso-error"><b><?= $er['codigo'] ? 'Error ' . (int) $er['codigo'] : 'Qué pasó' ?></b><br><?= e($er['explicacion']) ?><br><b>Qué hacer:</b> <?= e($er['que_hacer']) ?></div>
    <?php endif; ?>
    <?php if ($m['reintento_de']): ?><p class="suave pequeno">Este mensaje es un reintento de <a href="<?= e(url('diagnostico', ['t' => 'mensaje', 'm' => $m['reintento_de']])) ?>">otro que falló</a>.</p><?php endif; ?>
    <?php if ($m['reintentado_por']): ?><p class="suave pequeno">Este mensaje ya se reintentó: <a href="<?= e(url('diagnostico', ['t' => 'mensaje', 'm' => $m['reintentado_por']])) ?>">ver cómo le fue</a>.</p>
    <?php elseif ($reintento[0]): ?>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="reintentar"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="t" value="mensaje"><input type="hidden" name="m" value="<?= (int) $m['id'] ?>">
        <button class="boton tk-boton">Reintentar</button></form>
    <?php endif; ?>
</section>
<?php if ($ruta['avisos']): ?>
<section class="tarjeta tk-tarjeta">
    <h2>Lo que Meta avisó de este mensaje</h2>
    <table class="tabla tk-tabla">
        <thead><tr><th>Hora</th><th>Aviso</th><th>Estado</th><th>Error</th></tr></thead>
        <tbody>
        <?php foreach ($ruta['avisos'] as $a): ?>
        <tr><td><?= e($hora($a['recibido'])) ?></td><td><?= u($a['tipo']) ?></td><td><?= e(Diagnostico::ESTADOS_LOG[$a['estado']] ?? ($a['estado'] !== '' ? $a['estado'] : '—')) ?></td><td><?= $a['error'] ? u($a['error']) : '—' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<?php else: /* salud */ ?>
<p class="suave">Revisamos con Meta que tu número esté bien conectado. Tarda unos segundos.</p>
<?php if (!$lineas): ?><div class="vacio"><p><b>Todavía no hay números conectados.</b></p></div><?php endif; ?>
<?php foreach ($lineas as $l): $s = $salud[(int) $l['id']] ?? null; ?>
<section class="tarjeta tk-tarjeta">
    <h2><?= u($l['nombre']) ?> <?php if ($s): ?><small class="chip <?= e($luz[$s['color']][0]) ?>"><?= e($luz[$s['color']][1]) ?></small><?php endif; ?></h2>
    <?php if (!$s): ?>
    <p class="suave"><?= u($l['telefono'] !== '' ? \TuWhatsApp\Telefono::bonito((string) $l['telefono']) : '') ?></p>
    <a class="boton tk-boton" href="<?= e(url('diagnostico', ['t' => 'salud', 'revisar' => $l['id']])) ?>">Revisar ahora</a>
    <?php else: ?>
    <ul class="lista-simple revisiones">
        <?php foreach ($s['revisiones'] as $x): ?>
        <li>
            <span><b><?= e($x['titulo']) ?></b> <small class="chip <?= e($luz[$x['color']][0]) ?>"><?= e(['verde' => 'Bien', 'amarillo' => 'Revisar', 'rojo' => 'Problema'][$x['color']]) ?></small><br>
            <span class="suave"><?= e($x['detalle']) ?></span>
            <?php if ($x['que_hacer'] !== ''): ?><br><span><b>Qué hacer:</b> <?= e($x['que_hacer']) ?></span><?php endif; ?></span>
            <?php if ($x['clave'] === 'suscrita' && $x['color'] === 'rojo' && empty($l['waba_id']) === false): ?>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="suscribir"><input type="hidden" name="linea" value="<?= (int) $l['id'] ?>"><button class="boton tk-boton chico">Suscribir ahora</button></form>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php if (!empty($s['numero']['limite'])): ?><p class="suave pequeno">Límite de mensajes de Meta: <?= e($s['numero']['limite']) ?></p><?php endif; ?>
    <a class="boton boton-claro tk-boton secundario" href="<?= e(url('diagnostico', ['t' => 'salud', 'revisar' => $l['id']])) ?>">Volver a revisar</a>
    <?php endif; ?>
</section>
<?php endforeach; ?>
<?php endif; ?>
