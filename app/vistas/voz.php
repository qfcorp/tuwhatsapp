<?php
/**
 * (6 dic 2026, voz) «Dímelo por voz»: el dueño da una orden por voz (🎤, usa el mismo grabador que las notas de voz del chat) o escrita,
 * ve el borrador con Aprobar / Cancelar, el historial de órdenes y los celulares del dueño (hasta 4) que pueden mandar órdenes por WhatsApp.
 * @var string $estado @var ?array $orden @var list<array> $historial @var list<array> $celulares @var bool $conAudio
 */
use TuWhatsApp\Telefono;
use TuWhatsApp\Voz;

$fecha = fn ($f) => $f ? (new DateTimeImmutable((string) $f))->format('d/m H:i') : '';
?>
<div class="cabeza tk-titulo-pagina"><div class="titulo"><h1>🎙️ Dímelo por voz</h1><?= ayuda_inicio() ?>Di lo que necesitas como se lo dirías a un empleado: «cotízale a Ana 2 cortes», «recuérdales a los que deben», «hazle seguimiento a Carlos en 3 días». Te dejamos el borrador listo y nada se manda hasta que lo apruebes.<?= ayuda_fin() ?></div></div>

<?php if ($estado === 'sin_ia'): ?>
<p class="aviso aviso-info">«Dímelo por voz» necesita el extra de IA. <?= en_app_tienda() ? 'No está activo en tu cuenta.' : 'Escribe a Tukán para activarlo.' ?></p>
<?php else: ?>
<form method="post" enctype="multipart/form-data" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="orden">
    <label for="texto">¿Qué necesitas?</label>
    <textarea id="texto" name="texto" rows="2" maxlength="2000" required placeholder="Cotízale a Ana 2 cortes y 1 tinte"></textarea>
    <div class="chips-ia">
        <?php foreach (Voz::EJEMPLOS as $s): ?>
        <button type="button" class="chip chip-boton" onclick="var t=document.getElementById('texto'); t.value=this.textContent; t.focus()"><?= e($s) ?></button>
        <?php endforeach; ?>
    </div>
    <?php if ($conAudio): ?>
    <div class="adjuntar">
        <input type="file" id="archivo" name="archivo" class="oculto" accept="audio/*">
        <button type="button" class="boton boton-claro tk-boton secundario" id="grabar" hidden>🎤 Nota de voz</button>
        <span id="adjunto-nombre" class="suave pequeno" aria-live="polite"></span>
    </div>
    <?php endif; ?>
    <button class="boton tk-boton">Preparar borrador</button>
    <p class="suave pequeno">Puedes pedir: una respuesta sobre tu negocio, un mensaje para un cliente, una cotización en PDF con productos de tu catálogo,
    un recordatorio a los que tienen pedidos pendientes de pago o un seguimiento en unos días. El borrador caduca a las <?= Voz::HORAS_CADUCA ?> horas.</p>
</form>
<?php endif; ?>

<?php if ($orden): ?>
<section class="tarjeta tk-tarjeta respuesta-ia" id="orden">
    <p class="suave pequeno"><?= $orden['entrada'] === 'audio' ? '🎤 Dijiste' : 'Pediste' ?>: <b><?= u($orden['orden']) ?></b></p>
    <p><span class="chip"><?= e(Voz::ESTADOS[$orden['estado']] ?? $orden['estado']) ?></span>
       <?php if ($orden['accion'] !== ''): ?><span class="suave pequeno"><?= e(Voz::ACCIONES[$orden['accion']] ?? $orden['accion']) ?></span><?php endif; ?></p>
    <?php if ($orden['resumen'] !== ''): ?><div class="texto-ia"><?= nl2br(u($orden['resumen'])) ?></div><?php endif; ?>
    <?php if ($orden['resultado'] !== ''): ?><p class="<?= $orden['estado'] === 'fallida' ? 'aviso aviso-error' : 'suave' ?>"><?= u($orden['resultado']) ?></p><?php endif; ?>
    <?php if ($orden['estado'] === 'borrador'): ?>
    <div class="fila-botones">
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="aprobar"><input type="hidden" name="o" value="<?= (int) $orden['id'] ?>">
            <button class="boton tk-boton">✅ Aprobar</button></form>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="o" value="<?= (int) $orden['id'] ?>">
            <button class="boton boton-claro tk-boton secundario">❌ Cancelar</button></form>
    </div>
    <p class="suave pequeno">Caduca el <?= e($fecha($orden['caduca'])) ?>. Si la persona no te escribió en las últimas 24 horas, el mensaje queda en <a href="<?= e(url('pendientes')) ?>">Pendientes</a> para mandarlo gratis desde el celular.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="tarjeta tk-tarjeta">
    <h2>Historial de órdenes</h2>
    <?php if (!$historial): ?>
    <p class="suave">Todavía no hay órdenes.</p>
    <?php else: ?>
    <div class="tabla-scroll"><table class="tabla">
        <thead><tr><th>Cuándo</th><th>Desde</th><th>Orden</th><th>Qué es</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($historial as $h): ?>
        <tr>
            <td class="pequeno"><a href="<?= e(url('voz', ['o' => $h['id']])) ?>#orden"><?= e($fecha($h['creado'])) ?></a></td>
            <td class="pequeno"><?= $h['origen'] === 'whatsapp' ? '📱 ' . e(Telefono::bonito((string) $h['telefono'])) : '💻 ' . u($h['quien'] ?? 'Panel') ?><?= $h['entrada'] === 'audio' ? ' 🎤' : '' ?></td>
            <td><?= u(mb_strimwidth((string) $h['orden'], 0, 80, '…')) ?></td>
            <td class="pequeno"><?= e(Voz::ACCIONES[$h['accion']] ?? '') ?></td>
            <td class="pequeno"><?= e(Voz::ESTADOS[$h['estado']] ?? $h['estado']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="celulares">
    <h2>📱 Celulares del dueño</h2>
    <p class="suave pequeno">Desde estos celulares (hasta <?= Voz::MAX_CELULARES ?>) puedes mandar una nota de voz o un texto al número del negocio y te contestamos con el borrador
    y los botones «Aprobar» y «Cancelar». Sus mensajes no los contesta el agente IA, las respuestas automáticas ni los chatbots. Uno por línea; el nombre es opcional.</p>
    <label class="oculto" for="celulares">Celulares del dueño</label>
    <textarea id="celulares" name="celulares" rows="4" placeholder="0991234567 Dimitry"><?= e(implode("\n", array_map(fn ($c) => trim('+' . $c['telefono'] . ' ' . $c['nombre']), $celulares))) ?></textarea>
    <button class="boton tk-boton">Guardar</button>
    <?php if (!$conAudio): ?><p class="suave pequeno">Las notas de voz todavía no se pueden pasar a texto en este servidor: por ahora escribe las órdenes.</p><?php endif; ?>
</form>
