## 6 dic 2026 · Recarga de IA
- [x] Módulo `recarga_ia` (`src/RecargaIa.php`, entrada en `src/Modulos.php`, dentro del plan «Todo incluido + IA», necesita `ia`). Si se acaba la IA del mes, el administrador recarga con tarjeta (Plux vía Panel Tukán Central) y la IA sigue ese mes. $5 + IVA por recarga, suma $5 de IA; máximo 10 al mes. Ajustes: `ia_recarga_precio`, `ia_paquete_usd`, `ia_recargas_max_mes`. Android/iPhone: solo % usado.
- [x] Manual: capítulo 34 «Recarga de IA» (`docs/nuevo/recarga_ia.md`); presentación: diapositiva nueva; PDF regenerados. README con la fila nueva. Sin precios en manual ni presentación.
- [ ] Pendiente: el Panel Tukán Central debe aceptar cobros con plan `ia_recarga` y avisar con la operación `confirmar_pago_ia`; instalar en el servidor (`git pull` + `psql -f db/schema.sql`).

## 6 dic 2026 — Hechos: 3 módulos copiados de Empacer (asistente del dueño)
Comparación: https://claude.ai/artifact/JvEQJ8ZbRSKgQf4Zg33ucF. Dimi pidió hacer los tres; los hicieron 3 auxiliares en paralelo (una rama cada uno) y un revisor final.
- [x] **`voz` — Dímelo por voz** (`src/Voz.php`, `app/vistas/voz.php`, gancho en `src/Webhook.php` antes del soporte/agente/chatbots; tablas `voz_celulares`, `voz_ordenes`). Prueba `tests/prueba_voz.php`.
- [x] **`resenas` — Reseñas de Google** (`src/Resenas.php`, `public/r.php`, `app/resenas_ruta.php`, `app/vistas/resenas.php`; disparos en Pedidos, Embudo y Tiendas; cron en `bin/campanias.php`; tabla `resenas_pedidos` + columnas `lineas.resenas_*`). Prueba `tests/prueba_resenas.php`.
- [x] **`redes` — Contenido para redes** (`src/Redes.php`, `src/RedesImagen.php`, `public/redes_imagen.php`, `app/vistas/redes.php`, fuente libre en `src/fuentes/`; cron en `bin/campanias.php`; simulador de Facebook/Instagram en `tests/meta_simulado.php`). Prueba `tests/prueba_redes.php`.
- [x] Revisión final: arreglados publicación doble en redes, reseña doble con el botón, cron de redes con cuentas sin pagar y transcripción de voz con el módulo apagado.
- [x] Pruebas: `tests/correr.sh` completo en verde. `tests/prueba_web.sh` lee `TF_PUERTO` (antes 8291 fijo) y `EV_PUERTO` por defecto pasó a 8089 (chocaba con `WEBF_PUERTO`).
- [x] Manual (capítulos 31 a 33) y presentación (3 diapositivas) regenerados. Para regenerar los PDF en la nube: venv con `pip install playwright==1.63.0` (la misma versión del Chromium instalado).
- [ ] Pendiente: desplegar (`git pull` + `psql -f db/schema.sql`), probar Dímelo por voz con el celular de dimi, pedir a Meta los permisos de páginas/Instagram (App Review) para publicar en redes de clientes, y conectar Google Business Profile cuando haya verificación.

## 4 dic 2026 — Avisos de Tukán conectados (ventana al entrar y campanita para administradores)
- `src/tukan_avisos.php` (copia SIN cambios de tukan-central/compartido, v1). Bloque en `app/bootstrap.php` antes del idioma: `tukan_avisos_config()` + `tukan_avisos_iniciar()`; solo en la parte web (no corre donde se define `TUWA_SIN_SESION`: API, API v2, MCP, webhook, Plux, tienda, Telegram, FCM). Campanita en `.tk-usuario` de `app/vistas/_diseno.php` (no en `aceptar` ni `bloqueada`).
- Módulo **`avisos_tukan`** (no `avisos`: ya hay avisos del celular/correo/Telegram): en `Modulos::LISTA`, dentro de `todo` y `todo_ia`, precio 0, grupo Extras. `Modulos::OCULTOS_AL_CLIENTE` lo esconde de «Qué incluye» (`cuenta.php`) y del texto del plan (`PagosCentral::planes`). `db/schema.sql` lo agrega UNA vez a las cuentas existentes (marca `migr_modulos_avisos_tukan` en `ajustes`). Se apaga por cliente y no cambia el precio.
- Solo ve avisos: usuario `rol = admin`, NO super, cuenta no demo ni de muestra de Google, fuera de la app de iPhone, con el módulo prendido. El súper de Tukán mirando la cuenta de un cliente (`ver_cuenta`) tampoco los ve (es super). Cliente = id de la empresa; plan = `Modulos::planDe`.
- CSP: la app web no tiene CSP (solo la de `/archivo`, que no lleva avisos): no hizo falta tocarla.
- `deploy/instalar.sh` crea `datos/avisos` (2770, www-data); `.gitignore` agrega `datos/`. Idiomas: 15 frases en `idiomas/en|fr|pt|it.php` (iguales a las de TuFlota).
- Pruebas: `tests/prueba_web_avisos.sh` (nuevo, 49 OK con Chromium: ventana, una por día, urgente, campanita, agente, demo, muestra Google, módulo apagado, iPhone, Android, super mirando cuenta, API/MCP/webhook, celular 390 px, Panel caído); `tests/correr.sh` completo; `prueba_logica` +5 y `prueba_web.sh` con la lista de módulos nueva.
- Manual: capítulo 30 «Avisos de Tukán» (`docs/nuevo/avisos_tukan.md`, `python3 docs/integrar_manual.py`) y diapositiva nueva (`agregar_diapositivas.py`). Las capturas del PDF no llevan la campanita.
- Pendiente: desplegar (`bash deploy/instalar.sh` y luego `sudo -u www-data php src/tukan_avisos.php probar config/.env <id de cuenta>`), crear un aviso en el Panel y verlo entrando como administrador.


## 29 nov 2026 — Soporte: tabla/goleadores y postergar partido
- Comandos nuevos del bot: «tabla <campeonato>», «goleadores <campeonato>» (consulta de solo lectura, sin aprobación).
- Acción nueva (automática, con Aprobar): postergar o suspender partido.
- Pruebas: Soporte 107/0.
- Pendiente (inventario de otros programas hecho por ayudantes, nada implementado aún): ninguno de los demás programas tiene operaciones de negocio en su conector; primero lecturas (agenda del día, morosos, cartera, caja) y cambios de riesgo bajo (confirmar/cancelar cita, mover etapa, bloquear horario). Cobros/pagos y datos médicos = no automatizar.

## 29 nov 2026 (tarde) — Soporte: consultas de todos los programas
- Palabras nuevas del bot (solo leen): agenda, citas, caja, morosos/deudores/deudas, clases, cartera, asistencia, recordatorios, ordenes, mantenimientos; «agenda mañana». El Panel (Soporte::CONSULTAS) traduce cada palabra a la operación del programa del cliente.
- Hechas en los programas: TuConsultorio, TuGym, TuCondominio (más Salón, Academia, Guardería, Evento, Flota, Lavadora, Mecánica, Dron según avance de ayudantes). Pruebas Soporte 109/0.
