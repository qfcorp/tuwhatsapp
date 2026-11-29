# Formularios de WhatsApp

## Qué es
Un formulario de WhatsApp (los "Flows" de Meta) se abre **dentro del chat**: el cliente toca un botón, llena las preguntas en una pantalla bonita y toca Enviar, sin salir de WhatsApp. Sus respuestas llegan a tu panel, se guardan en su ficha y pueden mover al cliente en el embudo. Viene incluido en el plan todo incluido, sin costo extra.

## Ejemplos para negocios
- **Clínica o consultorio:** reserva de cita con día y hora; la respuesta queda en el chat y el cliente pasa a "Interesado".
- **Tienda:** formulario de solicitud con nombre, correo y lo que necesita; la ciudad se guarda en el campo "Ciudad".
- **Restaurante o servicio:** encuesta de satisfacción de 1 a 5 estrellas al terminar la atención; el promedio sale en Reportes.
- **Cualquier negocio:** captar datos de quien llega desde un anuncio.

## Paso a paso
1. Entra a **Más → Formularios** (solo administradores).
2. En "Formulario nuevo" elige una plantilla (contacto, cita o encuesta) y toca **Crear**. Queda como *borrador* en Meta.
3. En la pestaña **Preguntas** cambia, agrega o borra preguntas (hay 3 filas vacías para agregar). Toca **Guardar en Meta**. Si Meta encuentra un problema, aparece en rojo en palabras simples.
4. Toca **Vista previa** para ver cómo se ve en un celular.
5. En la pestaña **Respuestas** elige qué hacer con cada respuesta: guardarla como nombre, notas o en un campo personalizado, ponerle una etiqueta al cliente y moverlo a una etapa del embudo.
6. Toca **Publicar** (pide confirmación). Un formulario publicado ya no se puede cambiar: usa **Hacer una copia para editar**.
7. **Enviarlo:** en el chat, abre "📋 Enviar formulario" (solo si el cliente te escribió en las últimas 24 horas). O agrega a un chatbot el paso **Enviar un formulario de WhatsApp**: el chatbot sigue cuando el cliente lo contesta o pasados los minutos que elijas.
8. Las respuestas salen como tarjeta en el chat y en la pestaña **Respuestas**, donde puedes **bajarlas a Excel**.

Los formularios que ya no quieras se dejan **obsoletos**; los borradores se pueden borrar.

## Modo avanzado
Si sabes armar Flows, puedes pegar el JSON (pestaña "Avanzado" o "Modo avanzado" al crear). Por ahora no se aceptan formularios con servidor de datos (`data_exchange`).

## Preguntas frecuentes
**¿Cuánto cuesta?** El formulario es un mensaje de servicio dentro de las 24 horas: no lo cobra Meta, pero cuenta para el tope de gasto como cualquier envío.
**¿Qué pide Meta?** Una cuenta de WhatsApp Business conectada con su identificador (WABA ID) y token con permiso de administrar WhatsApp. Meta revisa los formularios al publicarlos y puede bloquear los que incumplan sus reglas (no pedir contraseñas ni datos de tarjetas, por ejemplo).
**¿Por qué no puedo mandarlo a un cliente?** Pasaron más de 24 horas desde su último mensaje, o el formulario no está publicado.
**¿Por qué me dice que la pregunta es muy larga?** Meta limita las letras: 20 en cajas de texto y listas, 30 en opciones y 40 en fechas. Usa el espacio de ayuda para explicar más.
**¿Puedo editar uno publicado?** No (regla de Meta). Haz una copia, cámbiala y publícala.
**¿Es seguro?** Cada envío lleva una clave propia; si una respuesta llega con una clave que no mandamos nosotros, se guarda aparte sin tocar los datos del cliente.
