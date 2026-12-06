<?php
/**
 * (6 dic 2026) Recarga de IA (src/RecargaIa.php, módulo «recarga_ia»): cuánto lleva usado de la IA del mes (solo en %: nunca el tope
 * ni lo gastado en dólares) y, para el administrador fuera de las apps de tienda, el botón para recargar con tarjeta.
 * En las apps de Android y de iPhone (reglas de Google y Apple): sin precio, sin botón y sin decir dónde se paga.
 * Se incluye en Mi cuenta y en el Agente con IA solo si RecargaIa::disponible($empresa).
 * @var array $empresa
 */
use TuWhatsApp\RecargaIa;

$riUso = RecargaIa::uso($empresa);
$riTienda = en_app_tienda();
$riPct = max(0, min(100, (int) $riUso['porcentaje']));
$riColor = $riUso['agotado'] ? 'var(--tk-mal)' : ($riPct >= 80 ? 'var(--tk-aviso)' : 'var(--tk-ok)');
$riAdmin = es_admin() && !es_super();   // el personal de Tukán anota recargas desde el Panel
[$riPuede, $riMotivo] = $riAdmin && !$riTienda ? RecargaIa::puedeRecargar($empresa) : [false, ''];
$riHist = RecargaIa::historial((int) $empresa['id'], 5);
$riFecha = fn (?string $f): string => $f && strtotime($f) ? date('d/m/Y H:i', strtotime($f)) : '';
?>
<section class="tarjeta tk-tarjeta recarga-ia" id="recarga-ia">
    <h2>🤖 IA de este mes</h2>
    <?php if ($riUso['agotado']): ?>
    <div class="tk-aviso mal aviso aviso-error" role="alert"><b>Se acabó la IA de este mes.</b>
        <?php if (!$riTienda && $riAdmin): ?>Recarga para que el agente y las sugerencias sigan funcionando.<?php endif; ?></div>
    <?php endif; ?>
    <p class="suave">Usado: <b><?= $riPct ?> %</b></p>
    <div class="tk-barra" role="progressbar" aria-label="IA usada este mes" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $riPct ?>"><i style="width: <?= $riPct ?>%; background: <?= $riColor ?>"></i></div>
    <?php if ($riAdmin && !$riTienda): ?>
    <?php if ($riPuede): ?>
    <form method="post" class="formulario recarga-ia-form" style="margin-top: 14px">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="recargar_ia">
        <button class="boton tk-boton<?= $riUso['agotado'] ? ' grande' : '' ?>">Recargar IA (<?= e(dinero(RecargaIa::precio())) ?> + IVA)</button>
        <p class="suave pequeno">Pagas al instante con tarjeta y la IA sigue funcionando este mes.</p>
    </form>
    <?php else: ?>
    <p class="suave pequeno"><?= e($riMotivo) ?></p>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($riHist): ?>
    <h3>Últimas recargas</h3>
    <ul class="lista-simple">
        <?php foreach ($riHist as $h): ?>
        <li><span><b><?= e($riFecha((string) $h['creada_en'])) ?></b> · <?= e(RecargaIa::estadoTexto($h)) ?>
            <?php if (!$riTienda): ?><small class="suave">· <?= e(dinero((float) $h['precio_usd'])) ?> + IVA</small><?php endif; ?></span></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
