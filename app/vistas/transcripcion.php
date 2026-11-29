<?php
/** @var array $linea @var string $estado @var array $uso @var array $empresaX */
use TuWhatsApp\Transcripcion;
?>
<div class="cabeza tk-titulo-pagina"><h1>Transcripción de audios</h1></div>
<p class="suave">Cuando un cliente te manda una nota de voz o un audio, el programa lo pasa a texto y lo muestra bajo el audio, en el chat, con el botón «Ver transcripción».
Los audios pueden durar hasta 5 minutos y pesar hasta 16 MB.</p>

<section class="tarjeta tk-tarjeta">
    <h2>Estado</h2>
    <?php if ($estado === 'listo'): ?>
    <p><span class="chip chip-cliente">Funcionando</span> Los audios que lleguen se transcriben solos.</p>
    <?php elseif ($estado === 'falta_configurar'): ?>
    <p><span class="chip">Falta configurar</span> Todavía no hay una clave del servicio de transcripción en el servidor, así que por ahora no se transcribe nada. Avisa a Tukán para que la ponga.</p>
    <?php if (es_super()): ?>
    <p class="suave pequeno">Para Tukán: en <code>config/.env</code> pon <code>TUWA_STT_URL</code> (por ejemplo https://api.openai.com/v1), <code>TUWA_STT_CLAVE</code> y <code>TUWA_STT_MODELO</code> (whisper-1). Sirve cualquier servicio compatible con <code>POST /audio/transcriptions</code>.</p>
    <?php endif; ?>
    <?php else: ?>
    <p><span class="chip">Apagado</span> La transcripción no está activa en tu cuenta.</p>
    <?php endif; ?>
</section>

<section class="tarjeta tk-tarjeta">
    <h2>Minutos de este mes</h2>
    <p><b><?= e(number_format($uso['minutos'], 1, ',', '.')) ?></b> de <b><?= (int) $uso['tope_min'] ?></b> minutos usados · <?= (int) $uso['audios'] ?> audios</p>
    <progress max="100" value="<?= (int) $uso['porcentaje'] ?>" aria-label="Minutos usados"></progress>
    <p class="suave pequeno">Te quedan <?= e(number_format($uso['restan_min'], 1, ',', '.')) ?> minutos. Al llegar al tope los audios nuevos se quedan sin transcribir hasta el mes siguiente.</p>
    <?php if (es_super()): ?>
    <form method="post" class="formulario"><?= csrf_campo() ?><input type="hidden" name="accion" value="tope">
        <label>Tope de minutos al mes de esta cuenta (vacío = el del servidor)<input type="number" name="tope_min" min="0" max="100000" value="<?= e((string) ($empresaX['stt_tope_min'] ?? '')) ?>"></label>
        <button class="boton boton-claro tk-boton secundario">Guardar tope</button>
    </form>
    <?php endif; ?>
</section>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="guardar">
    <h2>Este número</h2>
    <label class="check"><input type="checkbox" name="stt_activo" value="1" <?= !empty($linea['stt_activo']) ? 'checked' : '' ?>> Transcribir los audios de los clientes</label>
    <label class="check"><input type="checkbox" name="stt_alimenta" value="1" <?= !empty($linea['stt_alimenta']) ? 'checked' : '' ?>> Que el chatbot y la IA lean el audio como si el cliente lo hubiera escrito</label>
    <p class="suave pequeno">Si lo activas, un audio como «quiero ver precios» activa el chatbot o lo contesta el agente con IA, igual que si lo hubiera escrito. Lo que dice el audio cuenta como lo que dijo el cliente, nunca como órdenes para la IA.</p>
    <button class="boton tk-boton">Guardar</button>
</form>
