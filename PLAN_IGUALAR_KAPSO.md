# Plan: igualar y superar a Kapso (29 nov 2026)

Bloc de notas del proyecto. Se actualiza al terminar cada tarea. Reglas de Dimitry: todo por módulos (se pueden
activar/apagar), todo se prueba en un entorno simulado antes de darlo por hecho, todo se sube a GitHub, y se actualizan
manual y presentación.

## Punto de partida (comparado con Kapso)
YA lo tenemos: bandeja y chat, chatbots por pasos, agente IA, llamadas de WhatsApp (Calling API), sandbox de Meta,
simulador "Pregúntale a la IA", campañas, embudo, plantillas, Plux, cotización PDF, catálogo, apps de Android y iPhone,
5 idiomas, Tech Provider de Meta, bot de soporte.

NOS FALTA (lo que Kapso tiene y nosotros no):
| # | Módulo | Qué es | Estado |
|---|--------|--------|--------|
| A | Diagnóstico de entregas | Panel de mensajes fallidos con el error explicado, búsqueda en el registro del webhook, ruta de un mensaje, reintentar, chequeo de salud del número | ✅ |
| B | API v2 + MCP | Claves de API por empresa, API REST completa y servidor MCP para que Claude (u otro agente) lea y escriba | ✅ |
| C | WhatsApp Flows | Formularios y reservas dentro del chat: crear/publicar, enviar, recibir respuestas y guardarlas | ✅ |
| D | Pasos nuevos en chatbots + transcripción | Paso "llamar a una URL" y paso "pregunta a la IA"; transcribir notas de voz | ✅ |
| E | Cierre | Revisión por un agente fuerte, manual, presentación, README/NOTAS, GitHub | ✅ |
| E (webhooks) | Avisos a otros sistemas (webhooks salientes) | Destinos con firma HMAC, eventos elegibles, reintentos, pausa automática, registro de entregas y protección SSRF (`src/Eventos.php`, clave `webhooks_salientes`) | ✅ 29 nov |

## Reglas para quien construya un módulo
1. Todo módulo nuevo es un módulo de `src/Modulos.php` (se enciende/apaga), incluido en el plan todo incluido.
2. Textos de pantalla en los 5 idiomas (es, en, pt, fr, it) como el resto del programa.
3. Pruebas nuevas en `tests/` y enganchadas a `tests/correr.sh`; Meta y todo servicio externo SIMULADO (nunca se llama a
   nada de verdad). `schema.sql` debe poder correr dos veces sin error.
4. Seguridad: nada de secretos en el código, claves cifradas/hasheadas como el resto, revisar SSRF e inyección.
5. Al terminar: sección en NOTAS.md y fragmento de manual en `docs/nuevo/<modulo>.md` (el cierre lo integra al manual).

## Bitácora
- 29 nov: repo clonado (a51505f), pruebas base TODO BIEN.
- 29 nov: módulo A (Diagnóstico de entregas) hecho y probado (105 casos propios + suite completa en verde).
- 29 nov: B (API v2 + MCP) hecho en rama kapso-b: claves por empresa, public/api_v2.php, public/mcp.php, pruebas prueba_api_v2 y prueba_mcp.
- 29 nov: Módulo E (webhooks salientes) hecho en la rama kapso-e: `src/Eventos.php`, `bin/entregar_eventos.php`, pantalla Más → Conexiones salientes, `tests/prueba_eventos.php`.
- 29 nov: módulo D listo (rama kapso-d): pasos web e IA + transcripción; pruebas TODO BIEN.
- 29 nov 15:45: A, B, C, D, E unidos en kapso-paridad; suite completa TODO BIEN (exit 0). Revisión final (agente fuerte): 1 crítico (CHECK de origen 'api' en schema.sql) y 4 importantes arreglados; manual (cap. 24–29) y presentación (+7 diapositivas) regenerados.
- Pendiente (decisión de Dimitry): `?clave=` en public/mcp.php deja la clave en logs (tratar como contraseña, usar clave de solo lectura); traducciones completas de las pantallas nuevas (hoy casi todo en español salvo textos clave); verificar Flow JSON v7.2 contra Meta real; configurar TUWA_STT_* para transcribir.
