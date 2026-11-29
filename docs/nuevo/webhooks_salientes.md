# Avisos a otros sistemas (Conexiones salientes)

## Qué es
Cada vez que pasa algo en tu WhatsApp (llega un mensaje, se paga un pedido, entra una llamada…), WhatsApp Tukán le avisa
solo a otro sistema: Make, Zapier, n8n, tu hoja de cálculo o tu propio programa. Así no tienes que estar revisando.
Está en **Más → Conexiones salientes** (solo administradores) y viene incluido en el plan todo incluido.

## Cómo se usa
1. Entra a **Más → Conexiones salientes** y toca **Nuevo destino**.
2. Escribe un nombre y la dirección que te da Make, Zapier o n8n (debe empezar con `https://`).
3. Marca los avisos que quieres: mensaje recibido, mensaje enviado, estado del mensaje (entregado, leído o fallido), contacto nuevo,
   llamada, pedido pagado o formulario respondido.
4. Toca **Crear destino** y **copia la clave secreta** (se muestra una sola vez; si la pierdes, pide una nueva).
5. Toca **Enviar prueba**: tu sistema debe recibir un aviso llamado `prueba`.
6. Abajo de cada destino ves las **últimas entregas** (respuesta, tiempo, intento) y un botón **Reenviar**.

Puedes **pausar** un destino cuando quieras. Si tu sistema falla **20 veces seguidas**, lo pausamos solos y te avisamos por
Telegram y por la app; cuando lo arregles, toca **Activar**.

## Qué recibe tu sistema
Un `POST` con JSON y estas cabeceras:

| Cabecera | Para qué sirve |
|---|---|
| `X-Tukan-Event` | Nombre del aviso (`mensaje_recibido`, `pedido_pagado`, `prueba`…) |
| `X-Tukan-Delivery` | Número único del aviso. Si lo recibes dos veces, es el mismo: ignora el repetido |
| `X-Tukan-Signature` | Firma para comprobar que viene de nosotros: `t=1700000000,v1=…` |

Ejemplo de cuerpo:

```json
{
  "id": "5b2f1d0e-9f0a-4c2e-8f55-0c6f8c1f7a11",
  "evento": "mensaje_recibido",
  "creado": "2026-11-29T15:30:00-05:00",
  "numero": {"id": 3, "telefono": "0991234567", "nombre": "Tienda"},
  "datos": {
    "mensaje": {"id": 812, "tipo": "texto", "texto": "Hola, quiero el precio", "estado": "recibido"},
    "contacto": {"id": 41, "telefono": "593981234567", "nombre": "Ana", "etiquetas": "vip", "idioma": "es"}
  }
}
```

Nunca mandamos claves, contraseñas ni tokens de Meta. Los textos largos se cortan a 4096 letras.

## Make, Zapier y n8n
- **Make:** crea un escenario con el módulo *Webhooks → Custom webhook*, copia la dirección y pégala como destino.
- **Zapier:** *Webhooks by Zapier → Catch Hook*, copia la dirección y pégala como destino.
- **n8n:** nodo *Webhook* (método POST), copia la *Production URL* y pégala como destino.
Estas herramientas reciben el JSON tal cual. La firma es opcional para ellas; si tu sistema es propio, **compruébala siempre**.

## Cómo comprobar la firma
La firma es `HMAC-SHA256` de `marca.cuerpo` (la marca de tiempo, un punto y el cuerpo EXACTO como llegó) con tu clave secreta.
Rechaza avisos con una marca de más de 5 minutos para que nadie repita un aviso viejo.

**PHP**
```php
$cuerpo = file_get_contents('php://input');
preg_match('/t=(\d+),v1=([0-9a-f]{64})/', $_SERVER['HTTP_X_TUKAN_SIGNATURE'] ?? '', $m);
$esperada = hash_hmac('sha256', $m[1] . '.' . $cuerpo, getenv('TUKAN_CLAVE_SECRETA'));
if (!$m || !hash_equals($esperada, $m[2]) || abs(time() - (int) $m[1]) > 300) { http_response_code(401); exit; }
// firma buena: procesa el aviso y contesta 200
```

**Node (Express)**
```js
const crypto = require('crypto');
app.post('/tukan', express.raw({ type: 'application/json' }), (req, res) => {
  const m = /t=(\d+),v1=([0-9a-f]{64})/.exec(req.get('X-Tukan-Signature') || '');
  const esperada = m && crypto.createHmac('sha256', process.env.TUKAN_CLAVE_SECRETA)
    .update(m[1] + '.' + req.body.toString('utf8')).digest('hex');
  if (!m || !crypto.timingSafeEqual(Buffer.from(esperada), Buffer.from(m[2])) || Math.abs(Date.now() / 1000 - m[1]) > 300)
    return res.sendStatus(401);
  const aviso = JSON.parse(req.body); // procesa y contesta 200
  res.sendStatus(200);
});
```

## Reintentos
Tu sistema debe contestar **200 a 299** en menos de **8 segundos**. Si no, lo intentamos otra vez a los 1, 5, 30 y 120 minutos
(5 intentos en total). Las redirecciones no se siguen. Después del 5.º intento queda «Falló» y puedes tocar **Reenviar**.

## Preguntas frecuentes
- **¿Frena esto mis mensajes?** No. Primero se guarda el aviso y otro proceso lo entrega aparte; si tu sistema está caído, WhatsApp sigue normal.
- **¿Puedo usar una dirección de mi red interna o `http://`?** No: solo `https://` a direcciones públicas, por seguridad.
- **Me llegó dos veces el mismo aviso.** Puede pasar si tu sistema tardó en contestar. Usa `X-Tukan-Delivery` para ignorar repetidos.
- **¿En qué orden llegan?** Normalmente en orden, pero con reintentos puede no ser así: usa el campo `creado`.
- **Perdí la clave secreta.** Toca **Clave secreta nueva** (la anterior deja de servir; actualízala en tu sistema).
- **El destino se pausó solo.** Falló 20 veces seguidas. Revisa que tu sistema esté arriba y toca **Activar**.
- **¿Cuántos destinos puedo tener?** Hasta 10 por cuenta.
