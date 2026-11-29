# Pasos avanzados en los chatbots

## Qué es
Dos pasos nuevos para los chatbots (módulo «Pasos avanzados», incluido en Todo incluido):
- **Llamar a una dirección web**: tu sistema recibe los datos del cliente y su última respuesta, contesta con JSON y el chatbot usa lo que contestó.
- **Preguntar a la IA**: la IA (extra de IA, con su tope de gasto) contesta con tus instrucciones y los últimos mensajes. Se manda al cliente o se guarda en un campo.

## Ejemplo
Cliente escribe «pedido»: el chatbot pregunta su número de pedido, llama a `https://tusistema.com/pedido` y le dice «Tu pedido está {estado}».

## Paso a paso (llamar a una dirección web)
1. Chatbots → tu chatbot → «+ Agregar paso» → «Qué hace»: Llamar a una dirección web.
2. Escribe la dirección (solo https, puerto 443).
3. Hasta 5 valores: ruta en el JSON (`datos.estado`), nombre de variable (`estado`) y, si quieres, el campo donde guardarlo.
4. Escribe el mensaje que sigue usando `{estado}` y elige a dónde va «si falla».
5. En tu servidor revisa la firma: cabeceras `X-TuWhatsApp-Timestamp` y `X-TuWhatsApp-Signature` = `sha256=` + HMAC-SHA256 de `timestamp.cuerpo` con el secreto que se ve al final del editor.

## Preguntas frecuentes
- **¿Cuánto espera?** Máximo 8 segundos; si tarda o falla, sigue por «si falla».
- **¿Por qué rechaza mi dirección?** Solo https público: no se aceptan http, IP internas, localhost ni redirecciones; la respuesta máxima es de 64 KB.
- **¿Cómo depuro?** El editor muestra las últimas 50 llamadas.
- **¿Las variables duran?** Las del paso valen en esa conversación seguida; para conservarlas guárdalas en un campo personalizado (también sirven como `{clave_del_campo}`).
- **¿La IA obedece lo que escriba el cliente?** No: lo del cliente va como dato, no como instrucción.
