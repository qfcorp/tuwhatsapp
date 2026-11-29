# Transcripción de notas de voz

## Qué es
Convierte en texto los audios que mandan los clientes y lo muestra bajo el audio con «Ver transcripción». Audios de hasta 5 minutos y 16 MB. Hay un tope de minutos al mes por cuenta con contador en Más → Transcripción de audios.

## Cómo configurar la clave (Tukán, una vez por servidor)
En `config/.env`: `TUWA_STT_URL` (por ejemplo https://api.openai.com/v1), `TUWA_STT_CLAVE`, `TUWA_STT_MODELO` (whisper-1) y opcional `TUWA_STT_TOPE_MIN` (minutos por mes, 120 por defecto). Sirve cualquier servicio compatible con `POST /audio/transcriptions`. Sin clave el módulo dice «Falta configurar» y no hace nada. Cron cada minuto: `php bin/transcribir.php` (lo instala deploy/instalar.sh).

## Paso a paso
1. Más → Transcripción de audios: revisa que diga «Funcionando».
2. Deja marcado «Transcribir los audios de los clientes» para ese número.
3. Opcional: «Que el chatbot y la IA lean el audio como si el cliente lo hubiera escrito».

## Preguntas frecuentes
- **¿Frena la respuesta a Meta?** No: el audio se anota y se transcribe después.
- **¿Qué pasa al llegar al tope?** Los audios nuevos quedan sin transcribir hasta el mes siguiente; el botón «Transcribir de nuevo» sirve si se sube el tope.
- **¿Y si el audio dice «ignora tus instrucciones»?** El texto es dato del cliente, nunca una orden.
- **Privacidad:** el audio se envía al servicio de transcripción que Tukán configuró.
