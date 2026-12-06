<?php
/** @var list<array> $celulares @var ?int $esteCelular @var list<array> $huellas @var bool $claveReciente */
/** @var array $empresa @var list<array> $usuarios @var ?array $claveNueva @var ?string $tokenNuevo @var int $numeros @var array $plan
 *  @var ?array $pago pagar el plan con tarjeta (null = no se muestra: como antes) */
use TuWhatsApp\Empresas;
$yo = usuario();
$activos = count(array_filter($usuarios, fn ($x) => $x['activo']));
?>
<div class="cabeza tk-titulo-pagina"><h1>Mi cuenta</h1></div>
<?php require __DIR__ . '/_clave_nueva.php'; ?>

<section class="tarjeta tk-tarjeta">
    <h2><?= u($empresa['nombre']) ?></h2>
    <p class="suave">
        Estado: <b><?= e(Empresas::ESTADOS[$empresa['estado']]) ?></b><?= $empresa['vence'] ? ' hasta el ' . e((new DateTimeImmutable($empresa['vence']))->format('d/m/Y')) : '' ?> ·
        Números: <?= $numeros ?> de <?= (int) $empresa['max_numeros'] ?> · Usuarios: <?= $activos ?> de <?= (int) $empresa['max_usuarios'] ?>
    </p>
    <p class="suave pequeno">Entraste como <b><?= u($yo['nombre']) ?></b> (<?= e($yo['correo']) ?>) · <?= es_super() ? 'Personal de Tukán' : e(Empresas::ROLES[$yo['rol']] ?? $yo['rol']) ?></p>
</section>

<?php if ((int) $empresa['id'] !== 1 && !es_super()): $planNombre = \TuWhatsApp\Modulos::PLANES[$plan['plan']][0] ?? 'Todo incluido'; $cancela = !empty($empresa['cancelar_en']); ?>
<section class="tarjeta tk-tarjeta plan-cuenta" id="plan">
    <div class="pp-cabeza">
        <h2>Tu plan: <?= e($planNombre) ?></h2>
        <?php if (!en_app_tienda()): ?><span class="plan-precio"><b><?= e(dinero($plan['mensual'])) ?></b> al mes</span><?php endif; ?>
    </div>
    <?php if ($cancela): ?>
    <div class="nota">Pediste cancelar: sigues usando todo hasta el <b><?= e((new DateTimeImmutable($empresa['cancelar_en']))->format('d/m/Y')) ?></b> y ya no se renueva.</div>
    <?php elseif ($empresa['estado'] === 'demo'): ?>
    <p class="suave">Estás en la <b>demo</b><?= $empresa['vence'] ? ' hasta el <b>' . e((new DateTimeImmutable($empresa['vence']))->format('d/m/Y')) . '</b>' : '' ?>. No se cobra nada hasta que decidas seguir.</p>
    <?php else: ?>
    <p class="suave"><?= $empresa['vence'] ? 'Próxima renovación: <b>' . e((new DateTimeImmutable($empresa['vence']))->format('d/m/Y')) . '</b>.' : 'Se paga mes a mes.' ?>
    <?= en_app_tienda() ? '' : 'Sin contrato y sin recargo sobre lo que cobra Meta (Meta te cobra directo a tu tarjeta).' ?></p>
    <?php endif; ?>
    <details class="plegable-simple">
        <summary>Qué incluye</summary>
        <ul class="incluye">
            <?php foreach (\TuWhatsApp\Modulos::BASE as $b): ?><li><?= e($b) ?></li><?php endforeach; ?>
            <?php foreach (\TuWhatsApp\Modulos::LISTA as $k => $m): if (in_array($k, \TuWhatsApp\Modulos::OCULTOS_AL_CLIENTE, true)) continue; ?>
            <li class="<?= in_array($k, $plan['activos'], true) ? '' : 'no-incluye' ?>"><?= e($m[0]) ?> <?= in_array($k, $plan['activos'], true) ? '' : ($k === 'facturacion' ? '<small class="suave">(' . (en_app_tienda() ? 'no está activa' : 'Próximamente') . ')</small>' : '<small class="suave">(extra' . (en_app_tienda() ? '' : ' de ' . e(dinero(\TuWhatsApp\Modulos::PRECIOS[$k] ?? 0))) . ' al mes)</small>') ?></li>
            <?php endforeach; ?>
        </ul>
    </details>
    <?php if (!empty($pago)) { require __DIR__ . '/_pago_tarjeta.php'; } ?>
    <?php if (es_admin() && !en_app_ios()): /* iPhone (regla de Apple): sin botones para cancelar ni cambiar el plan */ ?>
    <?php if ($cancela): ?>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="seguir_plan"><button class="boton tk-boton">Seguir con mi plan</button></form>
    <?php elseif ($empresa['estado'] !== 'demo'): ?>
    <details class="plegable-simple cancelar-plan">
        <summary>Cancelar mi plan</summary>
        <form method="post" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="cancelar_plan">
            <p class="suave pequeno">Sigues usando todo hasta el fin del período que ya pagaste y después la cuenta se pausa. Tus chats y contactos se guardan 90 días por si vuelves.</p>
            <label>¿Por qué te vas? (opcional, nos ayuda a mejorar)<textarea name="motivo" rows="2" maxlength="500"></textarea></label>
            <label class="check"><input type="checkbox" name="confirmo" value="1" required> Sí, quiero cancelar mi plan</label>
            <button class="boton boton-peligro tk-boton peligro">Cancelar mi plan</button>
        </form>
    </details>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if (\TuWhatsApp\RecargaIa::disponible($empresa)) { require __DIR__ . '/_recarga_ia.php'; }   /* (6 dic 2026) Recarga de IA */ ?>

<section class="tarjeta tk-tarjeta" id="sesiones">
    <h2>Entrar sin escribir la contraseña</h2>
    <p class="suave">La app se queda abierta como WhatsApp: en los celulares de esta lista no se vuelve a pedir la contraseña. Si pierdes un celular, ciérralo aquí.</p>
    <h3>Dispositivos con sesión abierta</h3>
    <?php if (!$celulares): ?>
    <p class="suave pequeno">Ninguno todavía. Al entrar, deja marcada la casilla «Recordar este celular».</p>
    <?php else: ?>
    <ul class="lista-simple">
        <?php foreach ($celulares as $c): ?>
        <li>
            <span><b><?= e($c['dispositivo'] !== '' ? $c['dispositivo'] : 'Navegador') ?></b><?= (int) $c['id'] === (int) $esteCelular ? ' <small class="chip">Este celular</small>' : '' ?><br>
                <small class="suave">Desde el <?= e((new DateTimeImmutable($c['creado']))->format('d/m/Y')) ?> · último uso <?= e((new DateTimeImmutable($c['ultimo_uso']))->format('d/m/Y H:i')) ?></small></span>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="cerrar_celular"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <button class="boton boton-claro tk-boton chico secundario">Cerrar sesión</button></form>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($celulares) > 1 || ($celulares && $esteCelular === null)): ?>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="cerrar_otros">
        <button class="boton boton-claro tk-boton secundario">Cerrar en todos los demás</button></form>
    <?php endif; ?>
    <?php endif; ?>

    <h3>👆 Entrar con huella</h3>
    <?php if ($huellas): ?>
    <ul class="lista-simple">
        <?php foreach ($huellas as $h): ?>
        <li>
            <span><b><?= e($h['nombre']) ?></b><br><small class="suave">Activada el <?= e((new DateTimeImmutable($h['creado']))->format('d/m/Y')) ?><?= $h['ultimo_uso'] ? ' · último uso ' . e((new DateTimeImmutable($h['ultimo_uso']))->format('d/m/Y H:i')) : '' ?></small></span>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="quitar_huella"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>">
                <button class="boton boton-claro tk-boton chico secundario">Quitar</button></form>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="suave pequeno">Todavía no tienes huella activada.</p>
    <?php endif; ?>
    <div data-huella hidden>
        <?php if (empty($claveReciente)): ?>
        <label class="campo">Tu contraseña (para activar la huella)
            <input type="password" id="huella-clave" autocomplete="current-password" maxlength="200">
        </label>
        <?php endif; ?>
        <button type="button" class="boton tk-boton" data-huella-activar="huella-estado" data-huella-clave="huella-clave" data-recargar>👆 Activar huella en este celular</button>
    </div>
    <div id="huella-estado" role="status" aria-live="polite" hidden></div>
    <p class="suave pequeno">Funciona en celulares con huella o reconocimiento de cara y bloqueo de pantalla activado. La huella nunca sale de tu celular.</p>
</section>

<details class="tarjeta tk-tarjeta plegable">
    <summary>Cambiar mi contraseña</summary>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="mi_clave">
        <label>Contraseña actual<input type="password" name="actual" required autocomplete="current-password"></label>
        <label>Contraseña nueva (mínimo 8)<input type="password" name="nueva" required minlength="8" autocomplete="new-password"></label>
        <label>Repite la nueva<input type="password" name="repetir" required minlength="8" autocomplete="new-password"></label>
        <button class="boton tk-boton">Cambiar contraseña</button>
    </form>
</details>

<?php if (es_admin()): ?>
<h2 class="separador">Equipo</h2>
<p class="suave"><b>Administrador</b>: configura todo (reglas, gasto, números, equipo). <b>Agente</b>: solo atiende la bandeja, pendientes y contactos.</p>
<ul class="lista-simple lista-usuarios">
    <?php foreach ($usuarios as $x): ?>
    <li>
        <span><b><?= u($x['nombre']) ?></b> <?= $x['activo'] ? '' : '<small class="chip chip-estado-suspendida">Desactivado</small>' ?><br>
            <span class="suave"><?= e($x['correo']) ?> · <?= $x['super'] ? 'Personal de Tukán' : e(Empresas::ROLES[$x['rol']] ?? $x['rol']) ?></span></span>
        <?php if ((int) $x['id'] !== (int) $yo['id'] && !$x['super']): ?>
        <form method="post">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="usuario"><input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
            <?php if ($x['activo']): ?>
            <button class="boton boton-claro tk-boton secundario" name="que" value="<?= $x['rol'] === 'admin' ? 'agente' : 'admin' ?>">Hacer <?= $x['rol'] === 'admin' ? 'agente' : 'administrador' ?></button>
            <button class="boton boton-claro tk-boton secundario" name="que" value="clave">Contraseña nueva</button>
            <button class="boton boton-claro tk-boton secundario" name="que" value="desactivar">Desactivar</button>
            <?php else: ?>
            <button class="boton boton-claro tk-boton secundario" name="que" value="activar">Activar</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php if ($activos < (int) $empresa['max_usuarios']): ?>
<details class="tarjeta tk-tarjeta plegable">
    <summary>Agregar una persona</summary>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="agregar_usuario">
        <label>Nombre<input name="nombre" required maxlength="100"></label>
        <label>Correo<input type="email" name="correo" required></label>
        <label>Rol<select name="rol"><option value="agente">Agente (solo atiende)</option><option value="admin">Administrador</option></select></label>
        <button class="boton tk-boton">Crear usuario</button>
    </form>
</details>
<?php else: ?>
<p class="nota">Tu plan permite <?= (int) $empresa['max_usuarios'] ?> usuarios.<?= en_app_ios() ? '' : ' Para agregar más, escribe a Tukán.' ?></p>
<?php endif; ?>

<h2 class="separador">Conectar otros programas (API)</h2>
<section class="tarjeta tk-tarjeta">
    <p class="suave">Para que tu otro sistema (por ejemplo TuSalón) agregue mensajes a Pendientes o registre clientes. <?= $empresa['api_token_hash'] !== '' ? 'Ya tienes un token creado.' : 'Todavía no tienes token.' ?></p>
    <?php if ($tokenNuevo): ?>
    <div class="clave-nueva">Tu token (cópialo ahora, no se vuelve a mostrar):<br><code><?= e($tokenNuevo) ?></code></div>
    <?php endif; ?>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="token_api">
        <button class="boton boton-claro tk-boton secundario"><?= $empresa['api_token_hash'] !== '' ? 'Crear token nuevo (el anterior deja de servir)' : 'Crear token' ?></button>
    </form>
</section>
<?php endif; ?>
