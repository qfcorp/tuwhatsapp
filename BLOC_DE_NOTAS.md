## 26 dic 2026 · Bot de ayuda del internet de los conciertos (wifi.tukanec.com)
- [x] Pedido de dimi: que la ayuda del portal de internet vaya a WhatsApp Tukán con un bot que responda. `src/ChatbotInternet.php`, chatbot «Internet del concierto»: precio y fecha de cada noche, dónde funciona, cómo conectarse, revisar un código, código perdido, internet lento, pedir una devolución y hablar con alguien. Sin IA.
- [x] Arranca solo con frases de «internet» o «wifi» del concierto o estadio. No cambia los demás chatbots.
- [x] Precio, fecha y códigos los contesta el portal (repo wifi-conciertos, `/bot/...`, con firma): aquí no hay precios escritos. Las devoluciones las decide una persona; el bot solo las anota.
- [x] `public/aviso_internet.php`: el portal avisa que se llenaron los cupos y sale por la app Tukán Mensajes, el navegador y Telegram a los administradores.
- [x] Pruebas: `tests/prueba_chatbot_internet.php` (110), con el portal simulado y con el portal de verdad en local.
- [ ] Encender, con el sí de dimi: publicar antes wifi-conciertos; `git pull`; `php deploy/chatbot_internet.php instalar NUMERO /var/www/wifi-conciertos/config/.env` (queda apagado); `php deploy/chatbot_internet.php encender NUMERO`. Para apagarlo: `apagar NUMERO`.
- [ ] Falta: probar desde un celular real.

## 23 dic 2026 · Bot de los negocios nuevos: experiencias y 3D (agencias BTL, bodas, inflables, lotes…)
- [x] Pedido de dimi: un bot nuevo en el WhatsApp de Tukán para quien viene de las presentaciones y demos nuevas. SIN precios en ningún texto: «cada proyecto se cotiza» y pasa a una persona. Se vende el SERVICIO, no el programa; todo personalizado; se puede unir a la app de renta del cliente; medidas cerca del 90 % (cámara del celular, luz, piso y ángulo), confirmar con cinta.
- [x] `src/ChatbotsExperiencias.php`: chatbot «Experiencias y 3D» (español e inglés), 12 enlaces cortos `w.php?c=` (marcas, novios, evento, fiesta, bounce, autos2, dumpst, lotes2, domos2, juegos, cromos, vitri3), lo que sabe la IA (bloque con marcas, no pisa lo demás) y `preferir()`: a quien ya vino por estos temas no le salen los precios de los programas.
- [x] `Flujos::pasoDirecto`: campo `directo_ultimo` (ese paso solo si ningún otro coincide). `ChatbotsTukan::instalar` acepta otras definiciones. Los 30 chatbots de los programas quedan idénticos.
- [x] Pruebas: `tests/prueba_chatbots_experiencias.php` (313, con más de 5000 mensajes de los programas que siguen llegando a donde llegaban) y el resto de `correr.sh`. Fallan igual en main: `prueba_resenas` (hora), `prueba_logica` (qpdf no instalado) y `prueba_equipo_marketing` (2, temas que faltan).
- [x] Instalado en VPS-1 el 23 dic (PR 37).
- [x] Las demos del bot abren en https://vitrina.tukanec.com (sin «hincha» en la dirección). Instalar: `git pull` y `php deploy/chatbots_experiencias.php`.
- [x] El botón «Me interesa» de la Vitrina 3D manda lo escogido y el enlace de la demostración; el bot reconoce ese enlace (`PAGINAS`: vitrina.tukanec.com o hincha.tukanec.com/vitrina) y abre el tema. Una página que no conoce abre el menú. Si se crea otra página, agregarla ahí. Instalar: `git pull` y `php deploy/chatbots_experiencias.php`.
- [x] Lotes, contenedores, domos y juegos ya mandan a su propia demostración, y fiestas y contenedores a la versión en inglés cuando el cliente escribe en inglés. Instalar: `git pull` y `php deploy/chatbots_experiencias.php`.
- [ ] Falta: probar desde un celular real.

## 22 dic 2026 · Mensajes en otro idioma se traducen solos al abrir el chat (y kreyòl abreviado)
- [x] Problema (dimi): «Mw bzwen kek bgy ki donk mw wèw tap ple de bgy football» no se traducía ni tocando Traducir. Causa: `Traductor::traducir` daba a la IA 200 + 1,5×letras de margen; con kreyòl abreviado el modelo se quedaba sin espacio y respondía vacío. Ahora 1500 + 3×letras (tope 4000), un reintento con 4000 si vuelve vacío, y el pedido explica el kreyòl abreviado de chat.
- [x] `Traductor::traducirSolos`: al abrir el chat (con el extra de IA) los mensajes del cliente en otro idioma de los últimos 3 días se traducen solos (máx. 3 por vez; quedan guardados, no se paga dos veces). «Traducir» sigue para los más viejos.
- [x] Kreyòl abreviado en `IdiomaCliente` (mw, bzwen, kek, bgy, ki, donk, tap, ple, wew).
- [x] Pruebas: `prueba_idioma_cliente` +2, `prueba_web.sh` (se traduce solo al abrir, no se paga dos veces, kreyòl abreviado con la IA simulada que devuelve vacío con poco margen). Verde salvo lo de siempre (resenas por la hora, qpdf).
- [ ] Instalar: `git pull` y luego `chgrp www-data` + `chmod g+r` a los archivos que trajo (el pull como qf los deja 600 y sale «Access denied»).

## 21 dic 2026 · Traductor del chat en kreyòl (Haití) y elegir idioma al enviar
- [x] Problema (dimi): no podía leer ni contestar traducido a un cliente de Haití que escribió en kreyòl. Causa: el kreyòl no era idioma del cliente, el chat quedó como «español» y no salía **Traducir** ni la casilla.
- [x] `IdiomaCliente`: `ht` Kreyòl ayisyen 🇭🇹, palabras propias, +509 → ht. `Traducir::idiomaPara($linea, $c, $conIa)`: con IA (agente) kreyòl; textos guardados → francés (o español si el número no contesta en francés). `Asistente/Copiloto::nombreIdioma('ht')` = criollo haitiano. Reseñas sin campo kreyòl (se manda en francés). API v2: enum con `ht`.
- [x] Chat: selector «se envía en» junto a la casilla del traductor (`idioma_envio`), siempre con el extra de IA; si se elige otro idioma se traduce a ese y queda fijo en el contacto.
- [x] Pruebas: `prueba_idioma_cliente.php` (+20, mensaje real de Haití) y `prueba_web.sh` (+9: kreyòl entra, se traduce, se contesta, francés elegido al enviar). Todo en verde salvo lo de siempre: `prueba_resenas` (2 fallas por la hora, igual en main) y qpdf no instalado en el equipo de pruebas.
- [ ] Instalar: solo `git pull` (sin migraciones).

## 19 dic 2026 · Carrusel en Contenido para redes (2 a 10 imágenes)
- [x] `db/schema.sql`: columna `imagenes_extra jsonb NOT NULL DEFAULT '[]'` en `redes_publicaciones` (idempotente). La imagen 1 sigue en `imagen_ruta`; las extra son la 2, 3… (rutas de `Archivos`).
- [x] `src/Redes.php`: `ponerImagenesExtra()` (cuadradas 1080 JPG, reemplaza y borra las anteriores, vuelve a borrador), `imagenesExtra()`, `cuantasImagenes()`; `urlImagen($id, $n)` / `tokenImagen($id, $vence, $n)` / `tokenValido(..., $n)` (el token de n=0 es el mismo de antes: los enlaces viejos siguen valiendo); `public/redes_imagen.php` acepta `n`. Publicar: Facebook sube cada foto con `published=false` y publica con `POST /{página}/feed` + `attached_media[i]`; Instagram crea un hijo `is_carousel_item` por imagen, espera FINISHED, arma el `CAROUSEL` con `children` y publica. Sin extra, todo sale igual que antes. Borrar (y `RedesEquipo::borrarPagina` / «armar otra vez») borra también las extra.
- [x] `bin/redes_carrusel.php` (administrador): crea una publicación carrusel programada (`--linea --pagina --red --cuando --texto --hashtags --imagenes`) y `--ver=ID`. El cron de siempre la publica.
- [x] Pruebas: `tests/prueba_redes_carrusel.php` (nuevo, en `tests/correr.sh`); `tests/meta_simulado.php` simula `/feed` y el contenedor `CAROUSEL`. `prueba_redes` y `prueba_equipo_marketing` sin cambios y en verde.
- [ ] Instalar: `git pull` + `psql -f db/schema.sql`. Falta (si se quiere): subir el carrusel desde la pantalla de Redes.

## 11 dic 2026 · Bienvenida de Tukán conectada (saludo con WhatsApp a las cuentas nuevas)
- `src/tukan_bienvenida.php` (copia SIN cambios de tukan-central/compartido, v1; `cmp` igual). Bloque en `app/bootstrap.php` junto a Avisos (solo parte web: no corre donde se define `TUWA_SIN_SESION`) y `tukan_bienvenida_html()` antes de `</body>` en `app/vistas/_diseno.php` (no en `aceptar` ni `bloqueada`). Idioma: `tukan_idioma_actual()` (por defecto de la pieza); los textos de la ventana ya vienen traducidos.
- Sale al administrador (`rol = admin`, no super) de una cuenta con `empresas.creado` de hace 30 días o menos. A diferencia de Avisos, SÍ sale en cuentas en estado «demo» (son justo las nuevas) y en la app de iPhone (es soporte, no una compra); NO sale a agentes, al personal de Tukán (super) ni a la cuenta de muestra de Google (`muestra`).
- Módulo **`bienvenida_tukan`**: en `Modulos::LISTA`, dentro de `todo` y `todo_ia`, precio 0, grupo Extras, en `OCULTOS_AL_CLIENTE`. `db/schema.sql` lo agrega UNA vez a las cuentas existentes (marca `migr_modulos_bienvenida_tukan` en `ajustes`); se apaga por cliente. Nombre y descripción en `idiomas/en|fr|pt|it.php`.
- Pruebas: `tests/prueba_bienvenida.sh` (nuevo, 17 OK: módulo, quién la ve y quién no, migración); `prueba_logica` +5 y listas de módulos de `prueba_logica`/`prueba_web.sh` con `bienvenida_tukan`. `prueba_resenas.php` ya fallaba en main (2 fallas por la hora), `qpdf` no está en el equipo de pruebas.
- [ ] Instalar: `git pull` + `psql -f db/schema.sql` (enciende el módulo en las cuentas existentes, una sola vez).

## 9 dic 2026 · Chatbots que van directo (no vuelven a preguntar)
- [x] Problema (captura de dimi): «Hola Tukán, quiero una demo de TuSalón para mi peluquería» recibía igual «¿Qué tipo de negocio tienes?». Ahora cada paso de un chatbot tiene «Ir directo a este paso» (campo `directo`, `Flujos::pasoDirecto`): si el mensaje que lo arranca, o lo que el cliente escribe en vez de tocar un botón, trae una de esas palabras, salta ahí (gana la más larga). Editor: `app/vistas/flujo.php`.
- [x] Chatbots de Tukán: sinónimos por programa y tipo de negocio en 5 idiomas en `ChatbotsTukan::DIRECTO`; `DEMO_DIRECTO` y `PRECIOS_DIRECTO` dicen a qué paso va cada programa. «Pedir demo» suma TuGym, TuConsultorio, TuCondominio, Flota Tukán, TuVeterinaria, TuConsultorio Dental, TuÓptica, TuAbogado, TuGuardería Infantil, TuTour e TuInmobiliaria (dice qué es, pide nombre del negocio y ciudad y pasa a una persona), TuBroadcast (se compra) y los que se cotizan. «Pedir demo» también arranca con «<programa> demo» en inglés (antes lo tomaba «Precios y planes»). «Info <programa>» arranca también con «saber más de <programa>».
- [x] `Reglas::listaPalabras` hasta 200 palabras; palabras clave del editor hasta 6000 letras.
- [x] Pruebas: `tests/prueba_chatbots_tukan.php` con todos los mensajes de los botones «Pedir demo» de tukansoftware.com (es/en) y mensajes escritos a mano. Manual (capítulo 10) y presentación regenerados.
- [ ] Instalar: `git pull` + `php deploy/chatbots_tukan.php` (vuelve a poner los chatbots de Tukán con lo nuevo).
- [ ] Idea: los enlaces de demo propios de los programas nuevos (hoy su demo la prepara una persona).

## 9 dic 2026 · Bot de soporte: robot automático del Panel
- [x] Si el Panel trabaja en modo «Aplicar solo», el cliente recibe la respuesta del robot (listo / pregunta / se lo paso a una persona) en vez de «Recibido, lo revisamos». Cuando el robot pregunta, la conversación queda en `aclarar:N` y lo próximo que escribe el cliente va al Panel como aclaración (`accion: aclarar`); con *3* lo atiende una persona. Si no puede, pasa a una persona (el bot calla 4 h).
- [x] `db/schema.sql`: `soporte_estado` acepta `aclarar:N`. Pruebas: `tests/prueba_soporte.php` 127/127.
- [ ] Instalar (`git pull` + `psql -f db/schema.sql`).

## 6 dic 2026 · Recarga de IA
- [x] Módulo `recarga_ia` (`src/RecargaIa.php`, entrada en `src/Modulos.php`, dentro del plan «Todo incluido + IA», necesita `ia`). Si se acaba la IA del mes, el administrador recarga con tarjeta (Plux vía Panel Tukán Central) y la IA sigue ese mes. $5 + IVA por recarga, suma $5 de IA; máximo 10 al mes. Ajustes: `ia_recarga_precio`, `ia_paquete_usd`, `ia_recargas_max_mes`. Android/iPhone: solo % usado.
- [x] Manual: capítulo 34 «Recarga de IA» (`docs/nuevo/recarga_ia.md`); presentación: diapositiva nueva; PDF regenerados. README con la fila nueva. Sin precios en manual ni presentación.
- [ ] Pendiente: el Panel Tukán Central debe aceptar cobros con plan `ia_recarga` y avisar con la operación `confirmar_pago_ia`; instalar en el servidor (`git pull` + `psql -f db/schema.sql`).
## 6 dic 2026 — Equipo de marketing (redes de Tukán, TuVocalía y Tienda)
- [x] Función «Equipo de marketing» en Contenido para redes: `src/RedesEquipo.php`, tablas `redes_paginas` y `redes_temas` (+ columnas `pagina_id`, `tema_id`, `semana` en `redes_publicaciones`, origen `equipo`) en `db/schema.sql`, cron del sábado 9:00 en `bin/campanias.php`, órdenes cortas por WhatsApp/voz (`ordenCorta()`, las usa `Voz`), pantalla Redes → «Equipo de marketing». Datos de Tukán: `deploy/equipo_marketing.php` + `deploy/equipo_marketing/temas.json` (20 temas de Tukán incl. Tienda Tukán con tema fijo el sábado 11:00; 12 de TuVocalía).
- [x] Manual: capítulo 34 `docs/nuevo/equipo_marketing.md` (incluye «Cómo pedirlo en una frase» y «Primera vez: conectar la página de TuVocalía»); `integrar_manual.py` (ORDEN) lo conoce. Manual 53 a 56 páginas. Presentación: 1 diapositiva «Equipo de marketing automático» en `docs/nuevo/diapositivas.json` (21 a 22 páginas). PDF regenerados con venv `/tmp/pwenv` (playwright 1.63.0 y Chromium de `PLAYWRIGHT_BROWSERS_PATH`).
- [x] README (párrafo en la parte de Contenido para redes) y guía del dueño `/mnt/project-files/marketing/COMO_PEDIR_PUBLICACIONES.md`.
- [x] (6 dic) Es módulo propio `marketing` (se enciende por cliente), incluido en `todo_ia` sin costo aparte (decisión del dueño); necesita `redes`; sin él, tarjeta «Equipo de marketing · Extra» + «Pedir a Tukán». Cuesta ~1 centavo de IA al mes por página (no va en material para clientes).
- [x] (6 dic) Lista de temas en internet por página (`RedesEquipo::sincronizar()` / `leerFuente()`): cada sábado, antes de armar la semana, suma los temas nuevos (no cambia ni borra, salta los que rompen reglas) y avisa por Telegram; botón «Buscar programas nuevos ahora». Tukán: tukansoftware.com/programas.json (la web la genera sola; TuVeterinaria y TuGuardería Infantil entran al publicarse). Manual, diapositiva, README y guía del dueño actualizados. Fichas de planes de `deploy/pdf_planes/` no listan módulos: sin cambio.
- [ ] Pendiente: desplegar (`git pull` + `psql -f db/schema.sql` + `sudo -u www-data php deploy/equipo_marketing.php <id de la línea>`).
- [ ] Pendiente: conectar el token de la página de TuVocalía (ID de la página + token de página en Redes → Equipo de marketing → TuVocalía).
- [ ] Pendiente: aprobar a mano la primera semana (hasta entonces «se publica sola» no funciona).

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

- 7 dic 2026: dimi conectó Facebook/Instagram de Tukán y Facebook de TuVocalía y aprobó la semana 7–13. Pidió sacar «ERP para productoras» de las publicaciones (todavía no se vende): tema apagado en el servidor y `"activo": false` en deploy/equipo_marketing/temas.json (prueba: 176 bien).
