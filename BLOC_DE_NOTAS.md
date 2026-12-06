## 6 dic 2026 — Plan: 3 módulos copiados de Empacer (asistente del dueño)
Comparación: https://claude.ai/artifact/JvEQJ8ZbRSKgQf4Zg33ucF. Dimi pidió hacer los tres. Cada uno es un extra de `Modulos::LISTA` que se enciende/apaga por cliente.
- [ ] **`voz` — Dímelo por voz**: el dueño/administrador manda una nota de voz o texto (desde su celular autorizado al número del negocio, o con el 🎤 del panel) y recibe el borrador (cotización PDF, mensaje a un cliente, recordatorio a los que deben, seguimiento o respuesta sobre el negocio) con botones Aprobar / Cancelar. Reutiliza Transcripcion, Copiloto, Cotizacion, Seguimientos. Necesita el extra `ia`.
- [ ] **`resenas` — Reseñas Google**: enlace de reseña por número; pedir reseña por WhatsApp sola (pedido entregado / venta ganada, con espera y sin repetir) o con un botón en el chat; enlace con conteo de toques; respuesta sugerida por la IA a una reseña pegada.
- [ ] **`redes` — Contenido para redes**: plan semanal de publicaciones con textos en el tono de la marca e imagen con la línea gráfica (GD) desde el catálogo; aprobar y publicar en Facebook/Instagram (Graph API, simulado en pruebas) o descargar y copiar.
- [ ] Pruebas en entorno simulado (`tests/correr.sh` + pruebas nuevas), revisión final, manual y presentación, PR.
Estado de partida: `tests/correr.sh` 1270 bien (instalar `qpdf` en la máquina de pruebas).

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
