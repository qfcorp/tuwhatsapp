<?php
/** @var array $linea @var list<array> $lista @var ?string $errorMeta @var array $plantillas */
use TuWhatsApp\FormulariosWa;
$clase = ['borrador' => '', 'publicado' => 'chip-cliente', 'obsoleto' => '', 'bloqueado' => '', 'limitado' => ''];
?>
<div class="cabeza tk-titulo-pagina"><div class="titulo"><h1>Formularios</h1><?= ayuda_inicio() ?>Son los formularios de WhatsApp: el cliente los abre dentro del chat, los llena y toca Enviar.
Sirven para pedir datos, reservar citas o hacer encuestas de satisfacción. Los crea y los revisa Meta; aquí los armas sin escribir código.<?= ayuda_fin() ?></div></div>
<?php if ($errorMeta): ?><div class="aviso aviso-error tk-aviso mal"><?= e($errorMeta) ?></div><?php endif; ?>

<?php if (!$lista): ?>
<div class="vacio"><p><b>Todavía no tienes formularios.</b></p><p class="suave">Crea el primero abajo con una plantilla lista.</p></div>
<?php else: ?>
<ul class="lista-simple">
    <?php foreach ($lista as $f): ?>
    <li><a href="<?= e(url('formulario', ['id' => $f['id']])) ?>">
        <span><b><?= u($f['nombre']) ?></b><br><span class="suave pequeno"><?= e(FormulariosWa::CATEGORIAS[$f['categoria']] ?? 'Otro') ?> · <?= (int) $f['n_respuestas'] ?> <?= (int) $f['n_respuestas'] === 1 ? 'respuesta' : 'respuestas' ?></span></span>
        <span class="derecha"><small class="chip <?= e($clase[$f['estado']] ?? '') ?>"><?= e(FormulariosWa::ESTADOS[$f['estado']] ?? $f['estado']) ?></small></span>
    </a></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<form method="post" class="tarjeta tk-tarjeta formulario">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="crear_plantilla">
    <h2>Formulario nuevo</h2>
    <label>Nombre (solo para ti)<input name="nombre" maxlength="80" placeholder="Formulario de contacto"></label>
    <label>Plantilla<select name="plantilla" required>
        <?php foreach ($plantillas as $k => $p): ?><option value="<?= e($k) ?>"><?= e($p['titulo_plantilla']) ?> — <?= e($p['descripcion']) ?></option><?php endforeach; ?>
    </select></label>
    <p class="suave pequeno">Se crea como borrador en Meta. Después cambias las preguntas, lo ves en la vista previa y lo publicas.</p>
    <button class="boton tk-boton">Crear</button>
</form>

<details class="tarjeta tk-tarjeta plegable">
    <summary>Modo avanzado: pegar el JSON del formulario</summary>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="crear_avanzado">
        <label>Nombre<input name="nombre" maxlength="80" required></label>
        <label>Tipo<select name="categoria"><?php foreach (FormulariosWa::CATEGORIAS as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
        <label>Flow JSON<textarea name="json" rows="8" maxlength="200000" required placeholder='{"version":"<?= e(FormulariosWa::VERSION_JSON) ?>","screens":[...]}'></textarea></label>
        <p class="suave pequeno">Solo para quien ya sabe armar Flows. No se pueden usar formularios con servidor de datos.</p>
        <button class="boton boton-claro tk-boton secundario">Crear borrador</button>
    </form>
</details>
<p class="suave pequeno"><b>Qué pide Meta:</b> tu cuenta de WhatsApp Business debe estar verificada y el número conectado. Solo puedes mandar un formulario a quien te escribió en las últimas 24 horas.</p>
