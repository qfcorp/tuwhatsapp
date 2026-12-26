# WhatsApp Tukán

Bandeja propia de WhatsApp (como WhatChimp, Wati o Mercately, pero nuestra, más barata y con todo incluido) conectada a la **API oficial de Meta**.
Sirve para el número de ventas de Tukán y, después, para QF Producciones en el mismo programa (cada número con sus propias reglas, contactos y tope).

Dirección: **whatsapp.tukanec.com** (servidor qfcorp, por el túnel de Cloudflare).

## Qué hace
- **Bandeja**: todas las conversaciones del número, con sin leer, filtros (clientes, desconocidos, personales) y búsqueda. Se actualiza sola.
- **Avisos de mensaje nuevo**: número en la pestaña del navegador, círculo rojo en el ícono, sonido y aviso del navegador (botón 🔔 en la Bandeja; al tocarlo abre el chat).
- **Chat** con dos botones: **Enviar desde el celular (gratis)** abre WhatsApp con el texto listo; **Enviar por el sistema** (pagado, se ve el costo). Pasadas 24 horas del último mensaje del cliente, Meta solo deja enviar **plantillas aprobadas**.
- **Respuestas automáticas** con reglas (la primera que dice "no" gana):
  1. **Personal: nunca** (siempre activa).
  2. **Solo clientes registrados**.
  3. **Solo fuera de mi horario**.
  4. **Solo si habla de negocio** (palabras clave, sin importar tildes ni mayúsculas).
  5. **Una sola respuesta**: el menú una vez; después solo las opciones elegidas; una opción puede "pasar a una persona" (deja de contestar solo).
  Cada mensaje que llega muestra **por qué** se contestó o no. Hay un **probador** de reglas que no envía nada.
- **Tope de gasto mensual** (por defecto $12): antes de cada envío pagado se suma lo gastado del mes; si se pasa, **no se envía** y se ofrece mandarlo gratis desde el celular. Aviso al 80 % (o el % que elijas) y al 100 %, arriba en el panel y por Telegram (opcional).
- **Traer contactos del celular** (Contactos): botón **Elegir de la agenda del celular** (Android con Chrome) o **Subir archivo de contactos** (.vcf de Android o iPhone, .vcf o CSV de Google). La pantalla explica cómo exportarlos en cada celular. Los fijos se saltan solos y, por defecto, no se cambian los contactos que ya estaban.
- **Pendientes**: lista de mensajes para mandar gratis desde el celular, uno por uno. Si el número está también en la app del celular (coexistencia), al enviarlo desde el celular se marca solo.
- **Gratis automático**: si el cliente llegó desde un anuncio "Enviar WhatsApp", 72 horas sin cobro; las plantillas de utilidad con la ventana abierta tampoco se cobran.
- **Conectar con WhatsApp Business (código QR)**: el número sigue en la app del celular y además aparece aquí, con contactos e historial (hasta 6 meses).
- **Fotos, audios, videos y documentos** en el chat: se ven y se escuchan en el panel; se envían con **📎 Adjuntar** y se graban **🎤 notas de voz** desde el navegador (se pasan solas al formato de WhatsApp con ffmpeg).
- **Menú con botones de WhatsApp**: las opciones de la respuesta automática salen como botones (hasta 3) o como lista (hasta 10). El cliente toca en lugar de escribir el número.
- **API** para otros programas (TuSalón, Panel Tukán Central): agregar pendientes y registrar clientes.

## Plan: todo incluido (desde el 28 oct 2026 ya no va por módulos)
Todo viene en **un solo plan**. Lo único que se cobra aparte es el **agente con IA**.

| Plan | Precio | Números | Usuarios | Incluye |
|---|---|---|---|---|
| Todo incluido | $15/mes + IVA | 1 | 50 | Todo lo de esta página, menos el agente con IA |
| Todo incluido + IA | $20/mes + IVA | 1 | 50 | Todo + agente con IA que contesta solo, ✨ Sugerir respuesta, Resumir, Pregúntale a la IA y resumen de cada mañana |

Los precios están en `src/Modulos.php` (PLANES y PRECIOS) y se cambian ahí. Las cuentas que tenían los planes viejos (Básico, Negocio, Pro) pasan solas a "Todo incluido" o a "Todo incluido + IA" según tuvieran IA. En **Más**, si la cuenta no tiene IA, el agente aparece con la etiqueta *Extra* y el botón **Pedir a Tukán**. En la web, las presentaciones y los manuales **no se publican precios** (regla de la marca): se pide cotización.

### Lo que trae el plan (dónde está)
| Función | Qué hace | Dónde |
|---|---|---|
| **Inicio** | Al entrar: mensajes sin leer, quién espera respuesta (24 h), te escribieron hoy, clientes nuevos, cobrado hoy, pedidos por cobrar, lo que está en juego en el embudo y llamadas perdidas. El administrador ve los **Primeros pasos** (se tachan solos) | Menú → Inicio |
| **Chat en tres paneles** | En computadora (1100 px o más): menú a la izquierda, lista de chats, conversación y **ficha del cliente** lado a lado; la lista se actualiza sola. En el celular la ficha se abre con el botón *Ficha* | Bandeja → un chat |
| **Modo oscuro** | Botón 🌙 arriba; sin elegir, sigue al celular o la computadora (se recuerda en ese equipo) | Barra de arriba |
| **Ayuda ?** | Las explicaciones largas quedan en un botón ? junto al título | Contactos, Embudo, Catálogo, Campañas, Automático, Chatbots, Enlaces, Pregúntale a la IA |
| **Mi plan** | Plan, precio (no se muestra dentro de las apps de Android ni de iPhone; en iPhone tampoco Cancelar mi plan), qué incluye, próxima renovación y **Cancelar mi plan** (sigue hasta el fin del período pagado, no se renueva, aviso a Tukán por Telegram; *Seguir con mi plan* lo deshace) | Mi cuenta |
| **Pagar el plan solo, con tarjeta** | Si Tukán lo tiene encendido en el Panel Tukán Central (Más → Pagos con Plux), el administrador del cliente (en demo, pagando o con la cuenta vencida) elige su plan y toca **Pagar con tarjeta**: suscripción mensual que se cobra sola (valor del plan + IVA). El cobro lo hace el Panel (Tukán Pagos + Plux) y al aprobarse avisa con `registrar_pago`: la cuenta queda activa un mes más. No aparece dentro de la app de Android. Si el Panel no contesta o está apagado, todo queda como antes | Mi cuenta · Cuenta no disponible |
| Campañas masivas | Plantilla a muchos contactos, por etiqueta, con el costo antes de enviar | Más → Campañas |
| Varios agentes | Asignar conversaciones, filtros Míos / Sin asignar | Chat → Atiende |
| **Reparto automático** | A mano, por turnos o a quien tenga menos chats; reglas por tema (palabras clave → persona); cada persona se marca *disponible*; el supervisor ve quién tiene cuántos chats esperando y pasa los chats de una persona a otra | Más → Equipo y reparto |
| **Catálogo** | Productos o servicios con foto, precio, stock, código y descripción; se cargan uno por uno o con un CSV de Excel (nombre, precio, stock, código, descripción). El cliente escribe "catálogo" y elige tocando de una lista | Más → Catálogo |
| **Carrito y pedidos** | Desde el chat se agregan productos al carrito y se manda el resumen con cómo pagar. Estados: carrito → pendiente de pago → pagado → enviado → entregado (o cancelado). El stock se descuenta solo y vuelve si se cancela | Chat → Carrito y cotización; menú de abajo → Pedidos (o Más → Pedidos) |
| **Cobros** | **Pago Plux** (tarjeta): página de pago por pedido (`/pagar.php?p=…`) con el valor exacto, OTP y 3D Secure; el pedido pasa solo a *Pagado*, al cliente le llega la confirmación y al equipo un aviso; aviso de pago de Plux en `/plux.php`. También **Payphone** (enlace por pedido), un enlace fijo o los datos de transferencia; IVA del negocio. Guía para el cliente: [docs/GUIA_PLUX.md](docs/GUIA_PLUX.md) | Más → Cobros y cotizaciones |
| **Cotización en PDF** | Con nombre, RUC, dirección, número, validez y condiciones al pie; se manda por el chat o se descarga | Chat → Mandar cotización PDF |
| **Chatbots por pasos** | Mensaje, botones (hasta 3, o lista hasta 10), pregunta (guarda nombre, correo, notas o un campo propio) y pasar a una persona; etiquetas y etapa del embudo por opción; cada paso puede llevar un PDF, foto o video adjunto. Se encienden con palabras clave o con el primer mensaje; si un mensaje tiene palabras de varios chatbots, gana el de la palabra más específica (la más larga) | Más → Chatbots |
| **Campos propios** | Datos extra de cada contacto (texto, número, fecha o lista de opciones) que se llenan en el chat o con un chatbot y salen en el Excel | Más → Campos de contactos |
| **Origen por anuncio** | Si el cliente llega desde un anuncio de clic a WhatsApp, el chat dice de qué anuncio y el reporte cuenta cuántos trajo cada uno | Chat y Más → Reportes |
| Embudo de ventas | Nuevo → Interesado → Cotizado → Ganado / Perdido con el valor de cada venta; en computadora se **arrastran las tarjetas** | Menú de abajo → Embudo |
| Seguimientos | "Si no responde en 2 días, escribirle" | Chat → Programar seguimiento |
| Reportes | Personas que escribieron, mensajes, tiempo de respuesta, pedidos pagados, anuncios | Más → Reportes |
| Enlaces, QR y botón web | Enlace corto que cuenta los clics, su QR y botón para la página web | Más → Enlaces y QR |
| Integraciones | Excel de contactos y mensajes; aviso firmado a Make, Zapier o n8n | Más → Integraciones |
| **Tienda en línea** | **Shopify** o **WooCommerce**: cada pedido le avisa al cliente por WhatsApp (pedido recibido, enviado) con plantillas aprobadas; con Shopify, recordatorio del carrito abandonado (lo manda el cron cada minuto) | Más → Tienda en línea |
| **App en el celular** | Se instala desde el navegador (Android, iPhone, computadora) y avisa cada mensaje nuevo aunque esté cerrada (Web Push); el aviso le llega a quien tiene el chat (y a los administradores si a esa persona no le llegan avisos). El servidor de push guarda el aviso 24 horas si el celular está apagado | Más → App en el celular |
| **Respaldo por correo** | Si nadie lee ni contesta un mensaje de un cliente en 5/15/30/60 minutos (lo elige cada persona), le llega un correo con el enlace al chat; un solo correo con todo lo pendiente, máximo uno cada 15 min; copia opcional para la empresa (ventas@…). Cinta amarilla en Inicio/Bandeja si a la persona no le llegaría ningún aviso | Más → App en el celular → Respaldo por correo |
| **Llamadas de WhatsApp** | Los clientes llaman con el botón 📞 de WhatsApp y suena en el panel (Contestar / Rechazar); se contesta en una ventanita (WebRTC, el audio va directo entre el navegador y Meta). Llamar al cliente después de que acepte el **pedido de permiso** (7 días o siempre). Historial, llamadas perdidas con aviso y mensaje automático. **Fuera de horario** no suena y al cliente le llega un WhatsApp con el horario (o, si se elige, Meta bloquea la llamada). Gratis las que entran; Meta cobra por minuto las que salen | Más → Llamadas · Chat |

### El extra: agente con IA (`ia`)
- Contesta solo con lo que el negocio escribe en **Lo que sabe la IA** y con el **catálogo** (precios y stock). Siempre o solo fuera del horario; con nombre propio y un máximo de respuestas al día por persona.
- Puede armar el carrito y, cuando el cliente confirma, deja el pedido en *pendiente de pago* y le manda el resumen con cómo pagar.
- Pasa la conversación a una persona del equipo (con el reparto) si se la piden, si el cliente está molesto o si no sabe la respuesta, y deja una **nota para el equipo** arriba del chat ("🤖 La IA te pasó este chat: …").
- **Pruébalo aquí** (Más → Agente con IA): chat de prueba que muestra qué contestaría, qué pondría en el carrito y si pasaría a una persona, **sin mandar nada** ni tocar carritos o pedidos.
- **Se calla** cuando alguien del equipo contesta (desde el panel o desde el celular), por las horas de silencio de Respuestas automáticas.
- Si la IA falla o está fuera del horario elegido, siguen las respuestas automáticas de siempre.
- Orden de lo que contesta: chatbot en curso → catálogo (palabras "catálogo", "comprar"…) → chatbot que se enciende → agente con IA → respuestas automáticas.
- **Pregúntale a la IA** (como Wati AI, Más → Pregúntale a la IA): preguntas en palabras sobre el negocio ("¿quiénes están listos para comprar?", "arma una campaña para los que no escriben hace un mes", "¿cómo nos fue esta semana?"). Devuelve la respuesta, la lista de clientes con el porqué (se guarda como etiqueta para Campañas) y el texto de la campaña (se abre en Plantillas para la aprobación de Meta). No ve contactos personales ni manda nada sola.
- **Resumen de cada mañana**: a la hora elegida, aviso al celular de los administradores con cómo fue ayer, lo pendiente y 3 cosas para hoy (lo hace el cron; sin IA manda solo las cifras).
- **Tono de la marca** (Más → Agente con IA): lo usan el agente, Sugerir respuesta y las campañas.
- **Traductor del chat** (23 nov 2026): **Traducir** debajo de cada mensaje del cliente que no está en el idioma del panel (la traducción se guarda en `mensajes.traduccion`: no se paga dos veces) y la casilla **«Escribo en español, se envía en inglés»** junto a la caja (marcada sola si el cliente habla otro idioma; se recuerda por chat). Antes de enviar muestra la traducción: **Enviar traducción / Editar / Enviar sin traducir**; el texto original queda en `mensajes.original` y se ve en el chat («Escrito en español: …»). Vale también para las respuestas rápidas. **Sugerir respuesta** propone en el idioma del cliente y **Resumir** siempre en el del panel. Sin el extra: se ve el idioma, y en vez de los botones «Con el extra de IA traduces los mensajes con un toque». Código: `src/Traductor.php` (marca `TRADUCTOR_TUKAN_CHAT`, misma IA compartida y tope por cuenta).
- **Kreyòl ayisyen** (21 dic 2026): idioma del cliente `ht` (🇭🇹, +509, palabras en `IdiomaCliente::PALABRAS`). No es idioma del panel ni del menú: el traductor del chat y el agente con IA lo usan (`Traducir::idiomaPara(..., true)`); el menú, los chatbots y las frases fijas le salen en francés. Junto a la casilla del traductor hay un selector «se envía en» (`idioma_envio`): elegir otro idioma traduce a ese y lo guarda fijo en el contacto.

### Idioma del cliente (todos los planes, sin IA)
- Se detecta solo con cada mensaje (`src/IdiomaCliente.php`: es, en, pt, fr, it; por palabras; el código de país solo desempata; sin idioma guardado = español) y se guarda en `contactos.idioma`.
- Bandera e idioma en la cabecera del chat («🇬🇧 Habla inglés»), banderita en la bandeja y en la lista de chats (si no es español), filtro **Idioma** en la Bandeja y en Contactos (solo si hay clientes en más de un idioma).
- Ficha del cliente → **Idioma del cliente**: elegirlo a mano lo deja fijo (`contactos.idioma_fijo`); **Detectar solo** lo vuelve automático.
- Reportes → **Conversaciones por idioma del cliente**. Descarga de contactos con la columna **Idioma** (al final). Los avisos a tu sistema (webhook) traen `contacto.idioma`.

### Configurar lo nuevo (una vez por número)
1. **Más → Cobros y cotizaciones**: RUC, dirección, IVA (15 o 0), datos de transferencia y la tarjeta: **Pago Plux** (los 4 datos que da Plux; pasos en [docs/GUIA_PLUX.md](docs/GUIA_PLUX.md)) o el token y Store ID de **Payphone**.
2. **Más → Catálogo**: agrega productos o sube el CSV.
3. **Más → Equipo y reparto**: elige cómo se reparten los chats y quién está disponible.
4. **Más → Chatbots**: crea el primero (ya trae un ejemplo de 3 pasos) y enciéndelo.
5. **Más → Agente con IA** (si lo contrató): escribe lo que sabe del negocio y enciéndelo.
6. **Más → Tienda en línea** (si tiene Shopify o WooCommerce): copia la dirección y la clave que muestra la pantalla en el webhook de la tienda, y elige las plantillas.
7. Cada persona del equipo: **Más → App en el celular** → instalar y **Activar avisos**.
8. **Llamadas** (si las quiere): en Meta Developers → app **Tukan Mensajes** → WhatsApp → Configuración → Webhook → **Administrar** → suscribir el campo **calls** (una sola vez para todos los números). Después, en el programa: **Más → Llamadas → Encender llamadas en mi número**. Meta pide el número **solo en la API** (si también está en la app WhatsApp Business del celular, hay que pasarlo: guía para el cliente en [docs/GUIA_LLAMADAS.md](docs/GUIA_LLAMADAS.md); el programa conserva sus chats) y límite de 2.000 mensajes al día o más.
9. **Resumen de cada mañana** (con IA): **Más → Pregúntale a la IA** → marcar *Mandarme el resumen al celular cada mañana* y la hora.


## App de Android (Google Play): «Tukán Mensajes»
App `com.tukansoftware.tuwhatsapp` (en qfcorp/tukan-apps) que abre `https://whatsapp.tukanec.com/?r=inicio&app=play` a pantalla completa (versión 1.0.2, código 3).
En la tienda y dentro de la app se llama **Tukán Mensajes** (Google no deja usar la marca WhatsApp como nombre propio; en la web sigue «WhatsApp Tukán»).
**Sin cobro dentro de la app** (1.0.2): no se ven los precios del plan ni «Pedir a Tukán» / «Escribir a Tukán por WhatsApp» para contratar o renovar;
cobro con Google Play preparado y apagado (`TUWA_GOOGLE_PLAY_COBRO`). Cuenta de muestra para el revisor de Google (nunca llama a Meta):
`sudo php /var/www/tuwhatsapp/deploy/demo_google.php crear`. Todo en [docs/GOOGLE_PLAY.md](docs/GOOGLE_PLAY.md).

## La app se queda abierta (recordar el celular y entrar con huella) — 14 nov 2026
Como WhatsApp: se entra una vez y no vuelve a pedir la contraseña.
- **Sesiones en carpeta propia** `/var/lib/tuwhatsapp/sesiones` (o `TUWA_SESIONES`): en Ubuntu el cron `sessionclean` borraba las de
  `/var/lib/php/sessions` a los 24 minutos (usa el php.ini, no el `ini_set` del programa) y por eso pedía entrar a cada rato. Aquí duran 30 días;
  `deploy/instalar.sh` crea la carpeta (www-data, 700) y un cron diario que borra las de más de 30 días. Si la carpeta no existe, se usa la normal.
- **«Recordar este celular»** (marcado por defecto al entrar): cookie `tuwa_recordar` = selector:validador por 400 días (lo máximo de Chrome);
  en la tabla `sesiones_recordadas` solo queda el sha256 del validador. Si la sesión de PHP se pierde, la cookie la abre sola. Salir la borra;
  cambiar mi contraseña cierra los demás celulares; contraseña nueva puesta por el administrador o usuario desactivado cierran todos.
  **Mi cuenta → Dispositivos con sesión abierta**: cerrar uno o «Cerrar en todos los demás». Máximo 20 por persona. `src/Sesiones.php`.
- **Entrar con huella** (WebAuthn / llaves de acceso, sin librerías): `src/Huella.php` (CBOR, llaves COSE ES256 y RS256, firma y contador).
  Tabla `huellas`. Ruta JSON `/?r=huella` (`opciones_entrar`, `entrar`, `opciones_registro`, `registrar`; desafío en la sesión, un solo uso, 5 min).
  Botón **👆 Entrar con huella** en la pantalla de entrar (solo si el celular puede), oferta «¿Entrar con tu huella la próxima vez?» después
  de entrar con contraseña y **Mi cuenta → Activar huella en este celular / Quitar**. `public/assets/huella.js`. El dominio de la huella es
  el de la página (whatsapp.tukanec.com); la huella nunca sale del celular.
- El personal de Tukán con `TUKAN_SOLO_CENTRAL=1` no entra por cookie ni por huella (solo desde el Panel Tukán Central).
- El personal de Tukán también entra por el login normal (y en la app de iPhone) con su correo, su clave y su código de 2 pasos del Panel Tukán: el programa los manda firmados a `/super_api.php` del Panel (Anexo C del protocolo v2) y no los guarda.

## Avisos nativos en la app de Android (Firebase) — 14 nov 2026
La app **Tukán Mensajes** de Google Play recibe los avisos ella misma con Firebase Cloud Messaging, aunque esté cerrada (como WhatsApp). Ver `src/Fcm.php`.
- **Activarlo en el servidor (una vez):** en console.firebase.google.com → proyecto de Tukán Mensajes → ⚙️ Configuración del proyecto → Cuentas de servicio →
  **Generar nueva clave privada** (baja un .json). En WhatsApp Tukán, con el usuario de Tukán: menú Tukán → **Avisos de la app (Firebase)** → subir el archivo → **Guardar clave**.
  Por consola: `bash /var/www/tuwhatsapp/deploy/configurar_firebase.sh /ruta/clave.json`. Después borrar el .json.
- **Cada persona:** instala/actualiza la app, entra y toca **Permitir** las notificaciones. En App en el celular dice «Este celular recibe los avisos con la app ✅».
- Registro del celular: `POST /fcm.php` (accion=registrar|quitar, dispositivo, secreto, token, modelo, version, avisos 0/1). Máximo 20 celulares nuevos por IP real por hora.
- Vínculo: la app abre `…&disp=D&ts=T&prueba=P` con P = HMAC-SHA256(sha256(secreto) crudo, "vincular:D:T"), válida 10 minutos y una sola vez; el servidor pone la cookie firmada y redirige sin esos datos.

## Avisos por Telegram (bot propio de Tukán Mensajes) — 14 nov 2026
Cada persona del equipo conecta su Telegram y le llegan los mensajes de sus clientes con el botón **Abrir el chat** (`src/Telegram.php`, webhook `public/telegram.php`).
- **Activarlo en el servidor (una vez):** en Telegram, `@BotFather` → `/newbot` → nombre "Tukán Mensajes" → usuario que termine en `bot` → copiar el token. Luego:
  `bash /var/www/tuwhatsapp/deploy/configurar_telegram.sh` (pide el token; o `TELEGRAM_TOKEN_NUEVO=... bash ...`). Revisa el token con Telegram, crea el
  secreto, registra el webhook `https://<dominio>/telegram.php` y guarda `TUWA_TELEGRAM_TOKEN`, `TUWA_TELEGRAM_SECRETO` y `TUWA_TELEGRAM_BOT` en `config/.env`
  (el instalador los conserva). Es otro bot distinto del de las alertas internas (`TELEGRAM_BOT_TOKEN`). Estado: `php bin/telegram.php estado`.
- **Cada persona:** Menú → App en el celular → **4. Avisos por Telegram** → **Conectar mi Telegram** (código de un solo uso, 15 min) → **Iniciar** en el bot.
  Elige: cada mensaje nuevo al momento (por defecto; máximo 1 aviso por chat cada 2 min) · solo si nadie contesta en 5/15/30/60 min (un resumen, mismas reglas
  que el respaldo por correo) · apagado. `/parar` en el bot o **Desconectar** lo quita; si bloquea el bot (403) se desconecta solo.
- Con Telegram conectado no sale la cinta amarilla de "no te van a llegar avisos".
- Seguridad: cambiar/resetear la contraseña o desactivar a la persona desconecta su Telegram; si `configurar_telegram.sh` conecta OTRO bot, desconecta a
  todos (lo avisa en pantalla) y quita el webhook del bot viejo. Solo se desconecta a alguien si Telegram lo dice en su respuesta (403, o 400 "chat not found").
  Aviso de prueba: máximo 3 por hora (no en la cuenta de muestra de Google). Las llamadas a Telegram duran como máximo 2 s y van después de la respuesta automática.

## Avisos de Tukán (4 dic 2026)

Los mensajes que Tukán Software escribe en el **Panel Tukán Central → Más → Avisos** (novedad, promoción, recordatorio, urgente) les llegan a los **administradores de cada cuenta**: una **ventana al entrar** (máximo una por día; la urgente no se cierra hasta tocar «Entendido») y la **campanita 🔔** arriba, junto al nombre. Es el módulo **`avisos_tukan`**: sin precio, incluido en los dos planes y se apaga por cliente (Clientes de Tukán → ficha, o el Panel). El cliente no lo ve en «Qué incluye».
- **Quién NO lo ve:** agentes, el personal de Tukán (ni en su cuenta ni mirando la de un cliente), las cuentas demo y la de muestra de Google, y la app de iPhone (regla 3.1.1 de Apple; la app de Android sí). La API, el MCP y los webhooks no se tocan: la pieza solo corre en la parte web (`public/index.php`), no donde se define `TUWA_SIN_SESION`.
- **Código:** `src/tukan_avisos.php` (copia sin cambios de `tukan-central/compartido/`); bloque «Avisos de Tukán» en `app/bootstrap.php` (antes del idioma y de la revisión CSRF de `index.php`); campanita en `app/vistas/_diseno.php`; módulo en `src/Modulos.php` (`schema.sql` lo enciende una vez a las cuentas que ya existían). Usa las variables `TUKAN_CENTRAL_ID/SECRET/URL` que deja `deploy/conectar_central.sh`.
- **Datos:** carpeta `datos/avisos` (o `TUWA_DATOS`), que `deploy/instalar.sh` crea y deja escribible por `www-data`.
- **Probar en el servidor:** `sudo -u www-data php src/tukan_avisos.php probar config/.env <id de la cuenta>` debe decir «AVISOS: FUNCIONAN».
- **Pruebas:** `DB_USER=postgres PGPASSWORD=… bash tests/prueba_web_avisos.sh` (49 comprobaciones con Chromium y un Panel de prueba; necesita `../tukan-central` y Playwright).
- Manual: capítulo «Avisos de Tukán» (`docs/nuevo/avisos_tukan.md` → `docs/Manual_WhatsApp_Tukan.pdf`) y una diapositiva en la presentación.

## Asistente del dueño: Dímelo por voz, Reseñas de Google y Contenido para redes (6 dic 2026)
Tres extras nuevos (copiados de la idea de Empacer), cada uno se enciende o apaga por cliente en `src/Modulos.php`:

| Extra | Clave | Plan | Qué hace | Dónde |
|---|---|---|---|---|
| **Dímelo por voz** | `voz` | Todo incluido + IA (necesita `ia`) | El dueño manda una nota de voz o texto desde su celular autorizado (hasta 4) al número del negocio, o usa el 🎤 del panel; recibe el borrador (pregunta, mensaje a un cliente, cotización PDF, recordatorio a los que deben, seguimiento) con Aprobar / Cancelar. Caduca a las 24 h | Más → Dímelo por voz · `src/Voz.php` |
| **Reseñas de Google** | `resenas` | Los dos planes | Pide la reseña por WhatsApp al entregar un pedido o ganar una venta (espera y sin repetir en N días) o con ⭐ Pedir reseña del chat; enlace propio `r.php` que cuenta toques; la IA sugiere cómo contestar una reseña pegada | Más → Reseñas de Google · `src/Resenas.php` |
| **Contenido para redes** | `redes` | Todo incluido + IA (necesita `ia`) | Plan semanal de publicaciones con IA (texto, hashtags, imagen 1080×1080 hecha con GD), aprobar y publicar solo en Facebook e Instagram (Graph API) o descargar y copiar | Más → Redes · `src/Redes.php`, `src/RedesImagen.php` |
| **Equipo de marketing** | `marketing` | Todo incluido + IA (necesita `redes`) | Arma solo cada sábado la semana de publicaciones de varias páginas, con temas que se turnan y que se suman solos desde una lista en internet; se aprueba con un botón o por voz | Más → Redes → Equipo de marketing · `src/RedesEquipo.php`, `src/Modulos.php` |
| **Recarga de IA** | `recarga_ia` | Todo incluido + IA (necesita `ia`) | Si la IA del mes se acaba, el administrador toca «Recargar IA» (Mi cuenta / Agente con IA → tarjeta «IA de este mes») y paga con tarjeta (Plux, por el Panel Tukán Central, plan `ia_recarga`); al aprobarse el pago la IA sigue ese mes. $5 + IVA por recarga, suma $5 de IA; hasta 10 al mes; historial con estado. Tukán puede anotar recargas por transferencia o cortesía (operación «Recarga de IA»). En Android/iPhone solo se ve el % usado | Mi cuenta · `src/RecargaIa.php` |

- `schema.sql` enciende una sola vez `resenas` en todas las cuentas y `voz` y `redes` en las que ya tenían `ia` (marcas `migr_modulos_*`).
- Redes necesita `TUWA_URL` pública (Instagram baja la imagen de `redes_imagen.php`) y la fuente `src/fuentes/DejaVuSans-Bold.ttf` en el servidor. Permisos de Meta: `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `instagram_basic`, `instagram_content_publish` (App Review para clientes).
- Redes, **carrusel** (19 dic 2026): una publicación puede llevar de 2 a 10 imágenes (columna `imagenes_extra` en `redes_publicaciones`; la 1 sigue en `imagen_ruta`). Facebook: fotos sin publicar + `POST /{página}/feed` con `attached_media`; Instagram: hijos `is_carousel_item` + contenedor `CAROUSEL`. Por ahora se crea desde la consola: `php bin/redes_carrusel.php --linea=ID --cuando="AAAA-MM-DD HH:MM" --texto=archivo.txt --imagenes=a.jpg,b.jpg,...` (`--ver=ID` para ver cómo va). Prueba: `tests/prueba_redes_carrusel.php`.
- Reseñas: la API de Google Business Profile (leer y contestar reseñas desde el programa) queda para después: pide verificación de Google.
- Recarga de IA: precio, paquete y tope editables en `ajustes`: `ia_recarga_precio` ($5), `ia_paquete_usd` ($5), `ia_recargas_max_mes` (10). La confirmación llega del Panel con la operación `confirmar_pago_ia`.
- Manual: capítulos 31 a 35 (`docs/nuevo/voz.md`, `resenas.md`, `redes.md`, `recarga_ia.md`) y 4 diapositivas nuevas (el manual y la presentación no publican precios).

**Equipo de marketing (módulo `marketing`, 6 dic 2026).** Es un módulo propio que se enciende o apaga por cliente, **incluido en «Todo incluido + IA»** (sin costo aparte) y que necesita `redes`; sin él, en Redes sale la tarjeta «Equipo de marketing · Extra» con **Pedir a Tukán**. Dentro de Redes («Equipo de marketing», `src/RedesEquipo.php`; tablas `redes_paginas` y `redes_temas` en `db/schema.sql`). Varias páginas por número (p. ej. Tukán Software con Facebook e Instagram, TuVocalía solo Facebook), cada una con temas que se turnan (programas o productos con ficha, frases, hashtags y enlace), calendario semanal (día y hora; un espacio puede tener tema fijo, como sábado 11:00 Tienda Tukán) y cierre fijo (WhatsApp, web, «Pide tu demo»). Cada sábado desde las 9:00 el cron (`bin/campanias.php`) arma solo la semana siguiente (la IA escribe con la ficha; si falla o rompe una regla, usa una plantilla) y avisa por Telegram. Siempre se revisa que no haya precios, «$», descuentos, ofertas, promociones, porcentajes ni «gratis», y teléfonos y enlaces solo van en el cierre. Se aprueba toda la semana con **✅ Aprobar toda la semana**, o por WhatsApp o voz desde el celular del dueño («arma la semana», «arma la semana de TuVocalía», «aprueba la semana», «cómo va la semana», «arma la semana otra vez»; armar y ver se hacen al momento, aprobar pide el botón Aprobar). El modo «se publica sola» solo funciona después de aprobar a mano una semana. Cada página puede tener su propio token de Meta (si no, usa el de la conexión principal). Carga de datos de Tukán: `sudo -u www-data php deploy/equipo_marketing.php <id de la línea>` (lee `deploy/equipo_marketing/temas.json`: 20 temas de Tukán, con Tienda Tukán, de los que 19 están activos porque «ERP para productoras» va apagado mientras no se venda; y 12 de TuVocalía). **Programas nuevos solos:** cada página puede tener una «Lista de temas en internet» (p. ej. `https://tukansoftware.com/programas.json`); cada sábado, antes de armar la semana, `RedesEquipo::sincronizar()` suma los temas nuevos de esa lista (lee con `leerFuente()`; nunca cambia ni borra los que ya están y salta los que rompen las reglas de ventas) y avisa por Telegram «Se sumaron al equipo de marketing: …»; botón «Buscar programas nuevos ahora». Para Tukán la lista sale de tukansoftware.com/programas.json, generada por la web con todos sus programas. Manual: capítulo 34 (`docs/nuevo/equipo_marketing.md`) y una diapositiva.

## Achicar enlaces con el acortador propio (11 dic 2026)
Enlaces cortos con **ec.qfproducciones.com**, **ir.tukansoftware.com** o **ir.qfcorp.pro** (el acortador YOURLS del VPS de correos).
- Extra `acortador` (src/Acortador.php): **solo a pedido**, oculto al cliente; la cuenta de Tukán (empresa 1) lo tiene siempre.
- **Más → Achicar enlaces**: pegar un enlace, elegir la dirección, palabra opcional (vacío = 7 letras al azar), copiar y QR; últimos enlaces.
- **Botón «🔗 Achicar enlaces»** debajo de las cajas de mensajes (public/assets/acortador.js → `/?r=acortador_texto`): aparece con un enlace largo.
- **Automático** (Ajustes de la pantalla, apagado al empezar): lo que el programa envía por WhatsApp (chat, pie de fotos, respuestas con botones,
  chatbots) sale con los enlaces largos achicados. Las plantillas de Meta no se cambian. Si el acortador falla, sale el enlace largo.
- **Conectar** (una vez, en el servidor): `bash /var/www/tuwhatsapp/deploy/conectar_acortador.sh` — pide el token del acortador
  (Herramientas → «Su token de firma secreto»), lo guarda en config/.env (`TUWA_ACORTADOR_URL`, `TUWA_ACORTADOR_TOKEN`) sin mostrarlo y prueba.
- Pruebas: `tests/prueba_acortador.php` (**46 bien**) y `tests/prueba_web_acortador.sh` (**15 bien**), con el YOURLS falso (`tests/yourls_falso.php`).

## Idiomas (botón 🌐)

Arriba a la derecha está el botón **🌐**: el programa se usa en **español, inglés, francés, portugués o italiano**.
También aparece en la pantalla de entrar y en las páginas públicas.

- Cada persona elige su idioma. Queda guardado en su cuenta y en ese navegador.
- **Lo que escriben los clientes no se traduce**: mensajes, nombres, notas y plantillas se ven tal como se escribieron.
- El botón **✨ Sugerir respuesta** de la IA contesta **en el idioma en que escribe el cliente**. El **Resumen** sale en el idioma del panel.
- Funciona con la pieza compartida **Tukán Idiomas** (`src/tukan_idiomas.php`, copia de `tukan-central/compartido/tukan_idiomas.php`).
  Los diccionarios están en `idiomas/en.php`, `fr.php`, `pt.php` e `it.php`. Lo que no tenga traducción se queda en español.
- Las páginas legales (términos, privacidad, tratamiento de datos) siguen en español: falta una traducción revisada por un abogado.

## Contestar en el idioma del cliente (23 nov 2026)

Todo lo que contesta solo le habla al cliente **en su idioma** (español, inglés, portugués, francés o italiano).

- El idioma se detecta **sin IA** (`src/IdiomaCliente.php`) solo con texto escrito por el cliente (no botones, archivos ni datos que pide un chatbot).
  El texto en español manda; el código de país solo desempata (Caribe hispano = español); cambiar un idioma guardado pide 2 palabras propias.
  Queda en `contactos.idioma` (vacío = español). Pruebas: `php tests/prueba_idioma_cliente.php` (≈170 mensajes reales).
- **Menú** (Automático) y **chatbots**: el texto en español es el de siempre; la traducción por idioma va en `lineas.traducciones` / `flujos.traducciones` (JSON).
  Al contestar: texto del idioma → si falta, español (`src/Traducir.php`). Opciones, botones y palabras clave se reconocen en todos los idiomas.
- **Traducir automáticamente** (botón 🌐, solo con el extra `ia`): una llamada a la IA compartida traduce todo y lo deja editable. Al contestar **no se gasta IA**.
  Sin el extra, las traducciones se escriben a mano.
- Por número: **Contestar en el idioma del cliente** (`lineas.idioma_auto`, encendido) e **Idiomas que contestas** (`lineas.idiomas`); un idioma sin marcar recibe español.
- **Agente con IA**: se le dice el idioma detectado y contesta siempre en él (también en «Pruébalo aquí», con selector de idioma).
- **Textos fijos** en los 5 idiomas (`src/FrasesCliente.php`): resumen del pedido, pago recibido (Plux), carrito, catálogo, llamada fuera de horario
  (con el horario en su idioma), cotización en PDF; palabras *catalog/buy/stop/unsubscribe…* en todos los idiomas.
- El probador de reglas y el del chatbot tienen **Idioma del cliente**.

## Costos (Ecuador, editables en Gasto → Precios de Meta)
| Tipo | Precio por mensaje |
|---|---|
| Respuesta normal dentro de las 24 h (servicio) | **Gratis** (Meta no la cobra desde 2025) |
| Plantilla de utilidad | $0,0113 (gratis con la ventana de 24 h abierta) |
| Plantilla de autenticación | $0,0113 |
| Plantilla de marketing | $0,074 |
Recibir mensajes, contestar dentro de las 24 horas y enviar desde la app del celular **no se paga**. Con $12: unas 1.060 plantillas de utilidad o 160 de marketing.
El gasto que muestra el programa es **aproximado** (para el tope y los avisos). El gasto real y la factura están en Meta: business.facebook.com → Facturación y pagos.

---

## Instalación paso a paso

### Paso 1. Instalar en el servidor qfcorp
Entra por SSH al servidor qfcorp (el mismo de TuSalón) y pega **una sola línea**:
```
curl -fsSL https://raw.githubusercontent.com/qfcorp/tuwhatsapp/main/deploy/instalar.sh -o /tmp/instalar_tuwhatsapp.sh && bash /tmp/instalar_tuwhatsapp.sh
```
Al final debe decir: tablas 9, extensiones 4, página de entrar 200, webhook 403.

Crea tu usuario (pide correo, nombre y contraseña):
```
php /var/www/tuwhatsapp/bin/crear_usuario.php
```

### Paso 2. Publicarlo en internet (Cloudflare)
1. Entra a https://dash.cloudflare.com
2. **Networking → Tunnels** → toca el túnel de qfcorp → **Routes** → **Add route** → **Published application**.
   (Panel viejo one.dash.cloudflare.com: **Networks → Tunnels** → túnel → **Public Hostname** → **Add a public hostname**.)
3. Subdomain: `whatsapp` · Domain: `tukanec.com` · Service URL: `http://localhost:80` → **Add route**.
4. Abre https://whatsapp.tukanec.com y entra con tu usuario.

### Paso 3. Meta (una sola vez) — ya hecho en la app "Tukan Mensajes"
App de Meta: **Tukan Mensajes** (App ID `2592670637899782`), portafolio **Qfproducciones** (negocio verificado), marcada como **Tech Provider**.
Configuración del botón QR ("Inicio de sesión con Facebook para empresas" → Configuraciones): **ES Config** (creada desde Casos de uso → Conectar en WhatsApp → Administrador de registro insertado; la de "Inicio de sesión → Configuraciones" con variación General NO sirve), ID `1865337081309109`
(token de usuario del sistema que **nunca vence**, permisos `whatsapp_business_messaging` y `whatsapp_business_management`).
En "Inicio de sesión con Facebook para empresas → Configurar" están `https://whatsapp.tukanec.com/` como URI de redirección y como dominio permitido del SDK de JavaScript.

1. **Guardar los datos de Meta en el servidor** (pega la línea; te pedirá pegar la **Clave secreta de la app**, que está en Meta → **Configuración de la app → Básica → Clave secreta de la app → Mostrar**):
   ```
   bash /var/www/tuwhatsapp/deploy/clave_meta.sh 2592670637899782 1865337081309109
   ```
1b. **Correo para el respaldo de los avisos** (chats que nadie contesta): pega la línea y responde las preguntas (servidor SMTP, puerto 587 o 465, buzón y clave; al final manda un correo de prueba). Sin esto el programa funciona igual, pero no manda los correos de respaldo:
   ```
   bash /var/www/tuwhatsapp/deploy/configurar_correo.sh
   ```
   Variables que guarda en `config/.env`: `SMTP_HOST`, `SMTP_PORT`, `SMTP_USUARIO`, `SMTP_CLAVE`, `SMTP_DE` y opcional `SMTP_DE_NOMBRE` (por defecto "Tukán Mensajes"). Extras: `SMTP_SEGURIDAD=ninguna` (sin cifrar, solo para un servidor en la misma máquina) y `SMTP_SIN_VERIFICAR=1` (certificado propio). Sin `SMTP_HOST` usa el `sendmail` del servidor si existe.
2. **Webhook**: en Meta → **Casos de uso → Conectar en WhatsApp → Configuración** → **URL de devolución de llamada** y **Token de verificación**: pega los que muestra el panel en **Conectar número** (botón Copiar) → **Verificar y guardar**. Luego en **Campos del webhook** suscríbete a `messages`, `smb_message_echoes`, `history`, `smb_app_state_sync` y `account_update`.
3. **Política de privacidad** (la pide Meta para publicar): `https://whatsapp.tukanec.com/privacidad.php` · **Eliminación de datos**: `https://whatsapp.tukanec.com/eliminar-datos.php`. Van en Meta → **Configuración de la app → Básica**.
4. **Conectar el número**: en el panel → **Conectar número** → botón **Conectar con WhatsApp Business** → entra con tu Facebook, elige **Qfproducciones**, escribe el número, escanea el **código QR** desde WhatsApp Business en el celular y acepta compartir el historial → **Finalizar**. El programa guarda todo solo y pide a Meta los contactos y el historial (hasta 6 meses).
   - Con esto el número **sigue funcionando en la app del celular** (coexistencia) y lo que mandas desde el celular aparece en el chat, gratis.
   - Meta deja traer contactos e historial **una sola vez y dentro de 24 horas**. Deja la app abierta en el celular mientras llegan.
   - Si el número NO está en la app del celular (chip nuevo), el mismo botón lo registra con un PIN de 6 números que el panel te muestra una vez.
5. **Método de pago**: https://business.facebook.com → **WhatsApp Manager → Configuración de pago** → agrega la tarjeta (de preferencia una virtual con límite de $15).
6. Escribe al número desde otro celular: el mensaje debe aparecer en la Bandeja.

**Conectar a mano** (sigue disponible, abajo en Conectar número): Phone number ID, WABA ID y token permanente de un usuario del sistema.

**Mientras Meta no publique la app**: solo llegan webhooks de prueba; los mensajes reales llegan cuando la app está **Publicada**. Para clientes de otros negocios (Tech Provider) Meta pide además la **verificación de acceso** y la **revisión de la app**.

### Paso 4. Reglas
En **Automático**: revisa horario, palabras clave y el menú, prueba con el **probador**, enciende **Contestar automáticamente** y guarda. En **Contactos → Traer contactos del celular** trae a tu familia y amigos como **Personales**.

---

## Cuentas por cliente (para vender el servicio)
- Cada **empresa** (cliente) tiene sus usuarios y sus números; solo ve lo suyo (contactos, mensajes, pendientes, reglas, plantillas y gasto).
- **Personal de Tukán** (usuarios creados en el servidor con `bin/crear_usuario.php`): ícono del **edificio** arriba → **Clientes de Tukán**: crear cliente (demo con fecha o activa), su primer usuario (la contraseña se muestra una sola vez), números y usuarios permitidos, suspender con motivo, notas internas y **Entrar a su cuenta (soporte)**.
- **Administrador** del cliente: configura todo y en **Mi cuenta** (ícono de la persona) agrega a su equipo (administradores o agentes) y crea su token de API.
- **Agente**: atiende Bandeja, Pendientes, Contactos, Embudo y Seguimientos (no ve Reportes, Integraciones, IA ni configuración).
- Cuenta **suspendida o vencida**: no entra al panel, no contesta sola y no envía; los mensajes que llegan se siguen guardando.
- Un número no se puede conectar en dos cuentas, y se respeta el máximo de números del plan (también con el botón QR).

## Campañas masivas
- Menú **Campañas** (solo administradores): eliges una plantilla aprobada, qué va en cada `{{n}}` (nombre del contacto o un texto fijo), a quién (clientes, o clientes y desconocidos; con una etiqueta) y cuántos por minuto. Antes de enviar muestra cuántos contactos, el costo y cuánto queda del tope.
- Nunca llega a Personales ni a quien pidió la baja. Por defecto solo a quien **aceptó promociones** (se marca en el chat, al importar contactos o por la API con `"promociones": true`).
- Si alguien responde **BAJA**, **STOP** o **No más**, sale solo de las campañas.
- Se envía poco a poco desde `bin/campanias.php` (cron de cada minuto que pone el instalador). Si llega al tope del mes, la campaña se **pausa sola**; subes el tope y la reanudas.
- Muestra enviados, leídos, quién respondió, fallidos (con el motivo) y costo.

## Varios agentes
- En cada chat: **Atiende** (elegir a la persona del equipo) o **Atender yo**. Al responder desde el panel, una conversación sin dueño pasa a quien respondió.
- Bandeja: filtros **Míos** y **Sin asignar**; cada conversación muestra quién la atiende.
- **Respuestas rápidas** (Automático → Respuestas rápidas, o "Editar" en el chat): textos guardados que se pegan con un toque. Los agentes las usan; los administradores las crean.

## Conectar con el Panel Tukán Central (protocolo v2: demos desde el panel)
1. En panel.tukanec.com → **Programas** → **Agregar programa** → elige **WhatsApp Tukán**, ID `tuwhatsapp`, dirección `https://whatsapp.tukanec.com`.
2. Copia el comando que te da y pégalo en el servidor (PuTTY de qfcorp). Es así:
   `sudo bash /var/www/tuwhatsapp/deploy/conectar_central.sh tuwhatsapp <SECRETO> https://panel.tukanec.com` → debe terminar en `OK: protocolo v2`.
3. En el panel toca **Probar conexión**. Con eso el panel lee las **capacidades** y WhatsApp Tukán aparece en **Crear demo**, **Clientes** y **Vencimientos**.
   Si ya estaba conectado y solo actualizaste el programa, basta con tocar **Probar conexión**.
- Opcional: `TUKAN_SOLO_CENTRAL=1` en `config/.env` hace que el personal de Tukán solo entre desde el panel central (los clientes entran igual).

Qué se puede hacer desde el panel (cada cliente es una **empresa**; Tukán no cuenta como cliente):

| Desde el panel | Qué hace en WhatsApp Tukán |
|---|---|
| **Crear demo** | Crea la empresa en **demo** hasta hoy + los días elegidos (7 por defecto, máximo 90), con su administrador y una contraseña que se ve **una sola vez** (botón *Enviar por WhatsApp*). Plan Pro con **todos los módulos**, o los que se marquen. Usa las mismas funciones que *Crear cliente nuevo* de Clientes de Tukán. No manda correo (el programa no envía correos). |
| **Alargar demo** | Suma días desde el fin de la demo (o desde hoy si ya terminó). No se puede con cuentas de pago ni suspendidas. |
| **Suspender / Reactivar** | Suspende con motivo (el cliente lo ve al entrar; los mensajes que llegan se guardan). Reactivar la deja como estaba (demo o activa). |
| **Nueva clave del dueño** | Contraseña nueva para el administrador principal (la anterior deja de servir). |
| **Cambiar plan**, **Módulos**, **Tope de IA**, **Nota interna** | Lo mismo que la ficha del cliente: plan Básico/Negocio/Pro, encender o apagar módulos (el precio del mes se recalcula), tope de IA y notas que el cliente no ve. |
| Clientes, ficha, Vencimientos | Estado con la regla única del panel (demo, al día, vence en 7 días, vencida, suspendida), plan, módulos y su precio del mes, contacto, uso (números, usuarios, mensajes, contactos) y lo que hizo el panel. |
| **Entrar** | Abre WhatsApp Tukán ya dentro, directo en la ficha de ese cliente. |
| **IA** | Gasto de IA de cada cliente en el mes. |

- Cada operación lleva una clave (`operacion_id`): si el panel reintenta, no se crea una demo dos veces. Se guarda en `tukan_central_operaciones` **sin contraseñas**.
- Lo que hace el panel queda en la ficha del cliente → *Desde el Panel Tukán Central* (quién, qué y cuándo).
- Los precios de los módulos sueltos (encender uno fuera del plan) están en `src/Modulos.php` (`PRECIOS`) y son **provisionales**.
- No hay cobros dentro del programa (los pagos se anotan en el panel), ni pedidos de demo, ni tickets: por eso no tiene *Registrar pago*, *Finanzas* ni *Solicitudes*.

## Términos y condiciones
- Páginas públicas: `/terminos.php` (qué paga el cliente a Tukán y a Meta, reglas de uso, suspensión, ley de Ecuador) y `/tratamiento-datos.php` (acuerdo de encargado de tratamiento según la LOPDP).
- El administrador de cada cliente los acepta al entrar la primera vez (se guarda quién, cuándo y desde qué IP). Si se cambian, se sube `Terminos::VERSION` y se vuelven a pedir. Tukán ve en la ficha del cliente si ya aceptó.
- Son un borrador hecho con cuidado, pero conviene que los revise un abogado antes de vender en serio.

## API para otros programas
Cabecera `Authorization: Bearer <token>`: el token de cada cliente (Mi cuenta → Crear token) o, para Tukán, `TUWA_API_TOKEN` de `/var/www/tuwhatsapp/config/.env`. Cuerpo JSON.
```
POST https://whatsapp.tukanec.com/api.php?accion=pendiente
{"telefono":"0991234567","nombre":"Salón Bella","texto":"Tu demo vence mañana","origen":"tusalon","linea":1}

POST https://whatsapp.tukanec.com/api.php?accion=contacto
{"telefono":"0991234567","nombre":"Salón Bella","tipo":"cliente","idioma":"en"}
```
`linea` es opcional (por defecto el primer número). `idioma` es opcional: `es`, `en`, `pt`, `fr` o `it` (queda fijo) o `""` para que se detecte solo; la respuesta de `contacto` trae `"idioma"`. Respuestas: 200 `{"ok":true,...}`, 401 token malo, 422 dato malo.

## Agente y asistente con IA (usa la IA compartida de Tukán)
WhatsApp Tukán **no tiene clave propia**: usa la misma clave de Anthropic que todos los programas Tukán, guardada una sola vez en `/etc/tukan-ia.env` (la librería `src/tukan_ia.php` es copia exacta de `tukan-central/compartido/tukan_ia.php`).
- Si ya se configuró en el Panel Tukán Central, no hay que hacer nada: el instalador dice `9) Asistente con IA: usa la clave compartida de Tukan`.
- Si dice `apagado`, en el PuTTY de qfcorp (usuario qf) pega esta línea; toma la clave que ya está en TuHospedaje, sin pedirla ni mostrarla:
  `cd /var/www/tukan-central && git pull && bash deploy/configurar_ia.sh --usar-clave-tuhospedaje` → debe decir `IA: FUNCIONA`.
- Pausar toda la IA de todos los programas: `bash /var/www/tukan-central/deploy/configurar_ia.sh --pausar`. Tope para todo WhatsApp: `--tope tuwhatsapp 20`.
- Tope por cuenta: `empresas.ia_tope` (por defecto $3 al mes). El cliente nunca ve "límite" ni "cupo": si no se puede, sale el mensaje neutro de la librería. Tukán ve el gasto de cada cuenta en Más → Asistente con IA (entrando como soporte).
- Cada sugerencia cuesta unos $0,0002 (Haiku 5.5): $3 alcanzan para miles.

## Agregar QF Producciones después
En el panel → ícono del celular arriba → **Conectar otro número** → botón **Conectar con WhatsApp Business** con el número de QF (la misma app de Meta). Arriba aparece un selector para cambiar de número.

## Actualizar
La misma línea del Paso 1 (no borra nada).

## Respaldo
Cada día a las 3:40 en `/var/backups/tuwhatsapp` (14 días). Restaurar: `sudo -u postgres pg_restore -d tuwhatsapp --clean archivo.dump`.

## Pruebas (para programar)

Idiomas: `php tests/prueba_idiomas.php` (motor + diccionarios). Para encontrar textos sin traducir: correr las pruebas con
`TUWA_IDIOMA_PRUEBA=en TUWA_IDIOMA_FALTANTES=/tmp/faltan.txt` y revisar ese archivo.

```
PGPORT=5432 PGUSER=postgres bash tests/correr.sh
```
En paralelo con otras pruebas: `TUWA_DB_PRUEBA=otra_base SIM_PUERTO=… WEB_PUERTO=… PLUX_PUERTO=… bash tests/correr.sh`.
Al final corre `tests/prueba_app_android.sh` (assetlinks, privacidad, modo app y la cuenta de muestra del revisor de Google).
Meta, Telegram, la IA y el programa que recibe avisos están simulados (`tests/meta_simulado.php`); el correo va a un servidor SMTP falso (`tests/smtp_falso.php`, puerto `SMTP_PUERTO`, 8099 por defecto) y Telegram a una API simulada (`tests/telegram_simulado.php`, puerto `TG_PUERTO`, 8094 por defecto). Idiomas 43, lógica 1000, Panel Tukán Central v2 230 y pantallas 521 (14 nov 2026): deben terminar en `TODO BIEN`.

## Archivos
- `public/index.php` panel · `public/webhook.php` lo que avisa Meta · `public/api.php` API
- `src/Registro.php` botón QR (Embedded Signup: código → token, webhook, PIN, contactos e historial)
- `public/privacidad.php` y `public/eliminar-datos.php` páginas públicas para Meta y Google Play
- `public/.well-known/assetlinks.json`, `deploy/app_android.sh`, `deploy/demo_google.php` y `src/DemoGoogle.php`: app de Android (docs/GOOGLE_PLAY.md)
- `src/Reglas.php` decisión de responder · `src/Mensajeria.php` envíos con tope · `src/Gasto.php` precios y gasto · `src/Webhook.php` mensajes, estados y ecos · `src/Meta.php` conexión con Meta
- `src/Modulos.php` módulos y planes · `src/Archivos.php` fotos, audios y documentos · `src/Embudo.php` · `src/Seguimientos.php` · `src/Reportes.php` · `src/Asistente.php` (IA) · `src/Enlaces.php` · `src/Integraciones.php`
- `public/w.php` enlace corto · `public/boton.js` botón para páginas web · `public/assets/qrcode.js` códigos QR (MIT, Kazuhiko Arase)
- `src/TukanCentral.php` (v1: entrar y cifras) y `src/TukanCentralV2.php` (v2: demos, clientes, módulos) · `public/tukan_central.php` conector · `tests/prueba_central_v2.php`
- `src/Push.php` avisos al celular (Web Push) · `src/AvisoCorreo.php` respaldo por correo de los chats sin contestar (lo corre `bin/campanias.php` cada minuto) · `src/Correo.php` cliente SMTP propio · `deploy/configurar_correo.sh`
- `db/schema.sql` base (se puede correr muchas veces) · `deploy/instalar.sh` instalador · `deploy/clave_meta.sh` clave de Meta · `src/tukan_ia.php` IA compartida (no editar: se copia del Panel Tukán Central)

## Factura electrónica con TuFactura (módulo aparte, viene apagado)
*Próximamente*

TuFactura (facturación electrónica del SRI): **Próximamente**. El módulo existe en el programa pero está apagado, no tiene precio y no viene en ningún plan ni en la demo. La pantalla **🧾 Factura electrónica** solo dice «Próximamente».

Cuando se active, cada pedido pagado saldrá como factura electrónica autorizada por el SRI y le llegará al cliente por correo. Los detalles técnicos (clave `tf_`, facturar a mano o sola, reintentos) están en `src/TukanFactura.php` y `tests/prueba_tufactura.php`.

Clientes del exterior (país, ciudad o dirección que no es Ecuador): la factura sale sin IVA.
