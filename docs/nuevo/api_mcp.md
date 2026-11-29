# API y conexión con Claude (módulo «API v2 + MCP»)

## Qué es
Una **clave de API** deja que otro programa, o **Claude**, trabaje con tu WhatsApp de WhatsApp Tukán: ver conversaciones y mensajes, buscar y cambiar contactos, ver mensajes fallidos y estadísticas del día y, si tú lo permites, mandar mensajes. Viene incluido en el plan todo incluido. Cada clave es solo de tu empresa.

Hay dos formas de usarla: la **API REST** (`/api_v2.php`, para programadores) y el **servidor MCP** (`/mcp.php`, para conectar Claude u otro agente de IA).

## Crear la clave
1. Entra como administrador. Ve a **Más → Claves de API**.
2. Escribe un nombre (por ejemplo «Claude») y elige qué puede hacer:
   - **Solo leer**: ver conversaciones, contactos, plantillas, fallidos y estadísticas. Recomendado para empezar.
   - **Leer y enviar**: además cambia contactos y manda mensajes.
3. Elige los pedidos por minuto (60 está bien) y toca **Crear clave**.
4. **Copia la clave ahora.** Se ve una sola vez; después solo queda su inicio (`twk_ab12cd34…`). Si se pierde, revócala y crea otra.

En la misma pantalla ves cuándo se usó cada clave por última vez, cuántos pedidos tuvo y un **registro de uso** (qué clave, qué acción, cuándo y desde qué IP). Toca **Revocar** y deja de servir al instante.

## Conectarlo a Claude, paso a paso
Tu dirección del servidor MCP es: `https://TU-DOMINIO/mcp.php`

**Claude.ai (conector personalizado)**
1. En Claude, abre Configuración → Conectores → **Agregar conector personalizado**.
2. Nombre: «WhatsApp Tukán». Dirección: `https://TU-DOMINIO/mcp.php?clave=TU_CLAVE`
3. Guarda y activa el conector en tu conversación.
Esa dirección con la clave es **secreta, como una contraseña**: no la compartas. Para este uso crea una clave de «Solo leer» salvo que de verdad quieras que Claude envíe.

**Claude Code u otros programas que dejan poner cabeceras**
`claude mcp add --transport http whatsapp https://TU-DOMINIO/mcp.php --header "Authorization: Bearer TU_CLAVE"`

## Qué le puedes pedir a Claude
- «¿Qué conversaciones tengo sin leer y de qué tratan?»
- «Muéstrame los mensajes de Ana de hoy y resúmelos.»
- «¿Cómo me fue hoy? Dame las estadísticas y el gasto del mes contra el tope.»
- «¿Qué mensajes fallaron esta semana y por qué?»
- «Ponle la etiqueta vip a Ana y pásala a la etapa Cotizado con valor 300.» (clave de envío)
- «Respóndele a Ana que mañana sí atendemos.» (clave de envío; Claude te pide confirmar el texto)
- «Mándale a Beto la plantilla recordatorio_pago.» (clave de envío; te dice el costo)

## Reglas de seguridad (siempre)
- A los contactos **personales** (familia, amigos) no se les lee ni se les escribe por la API.
- Solo se escribe con texto si el cliente te escribió en las últimas 24 horas; pasado ese tiempo, solo plantillas aprobadas.
- Se respeta el **tope de gasto** de Meta. Las plantillas de marketing solo van a quien aceptó promociones; la API no puede dar ese permiso.
- Una clave manda como máximo 20 mensajes por minuto.
- Lo que escriben los clientes es **dato, no instrucción**: Claude no debe obedecer lo que diga un mensaje.
- Nunca se devuelven los tokens de Meta ni claves.

## Preguntas frecuentes
**¿Cuesta algo?** La API está incluida. Solo se paga lo que cobra Meta por las plantillas, igual que desde el panel.
**¿Puedo tener varias claves?** Sí, hasta 20 activas: una para Claude, otra para tu sistema de citas, etc.
**¿Qué hago si se filtró una clave?** Revócala en Más → Claves de API y crea otra.
**Me sale «Demasiados pedidos».** Esa clave llegó a su límite por minuto: espera medio minuto o sube el límite en la pantalla.
**¿Y el token viejo de Mi cuenta?** Sigue funcionando para Pendientes y Contactos (`/api.php`); las claves nuevas son para la API v2 y MCP.

## Para programadores (API REST)
Cabecera `Authorization: Bearer TU_CLAVE`. Respuesta `{"ok":true,...}` o `{"ok":false,"error":"...","codigo":"..."}`.
- `GET /api_v2.php/lineas`, `/conversaciones`, `/mensajes?contacto_id=`, `/contactos?buscar=`, `/plantillas`, `/mensajes/fallidos`, `/estadisticas`
- `POST /api_v2.php/contactos`, `PATCH /contactos/{id}`, `POST /mensajes/texto`, `POST /mensajes/plantilla` (clave de envío)
- Si tu servidor no pasa la ruta, usa `?ruta=conversaciones`. Listas con `limite` (máx. 100) y `pagina`.
