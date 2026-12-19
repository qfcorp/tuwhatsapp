# Equipo de marketing

## Qué es
Es un ayudante que **arma solo tus publicaciones de la semana** para Facebook e Instagram. Tú no escribes nada: solo revisas y tocas un botón. Está dentro de **Redes** (arriba, «Equipo de marketing») y es un **módulo propio** («Equipo de marketing») que se enciende o se apaga por cliente.

Puedes tener **varias páginas en el mismo número**. Por ejemplo: **Tukán Software** (Facebook e Instagram) y **TuVocalía** (solo Facebook). Cada página tiene lo suyo: sus temas, su calendario y su cierre.

## Viene en el plan con IA
El Equipo de marketing **viene incluido en el plan «Todo incluido + IA»**, sin costo aparte. Necesita tener encendido **Contenido para redes**.

Si tu cuenta todavía no lo tiene, en **Redes** aparece una tarjeta **«Equipo de marketing · Extra»** con el botón **Pedir a Tukán**. Tócalo y lo activamos.

## Qué hace solo
- **Cada sábado, desde las 9:00**, arma la semana que viene de cada página.
- La IA escribe cada texto usando la **ficha** del programa (lo que es verdad de él). Si la IA falla o rompe una regla, usa una **plantilla** y la publicación sale igual.
- Los **temas se turnan**: una semana toca un programa, la siguiente otro, sin repetir.
- Al final de cada texto pone tu **cierre fijo**: WhatsApp, página web y «Pide tu demo».
- Cuando termina, **te avisa por Telegram** para que la apruebes.

## Qué haces tú
1. Espera el aviso de Telegram del sábado (o pide la semana tú, ver más abajo).
2. Entra a **Redes → Equipo de marketing** y mira las publicaciones de cada página.
3. Cambia lo que no te guste: texto, hashtags, frase de la imagen o la hora.
4. Toca **✅ Aprobar toda la semana**.
5. Listo. Cada publicación sale sola el día y la hora del calendario.

> Nada se publica sin tu aprobación, salvo que actives «se publica sola» (ver más abajo).

## El calendario de la semana
Es la lista de días y horas en que sale cada publicación. Un espacio puede tener un **tema fijo**.

| Página | Cuándo sale | Nota |
|---|---|---|
| Tukán Software | Lunes 10:00, martes 18:30, miércoles 10:00, jueves 18:30, viernes 10:00 | Cada espacio usa el siguiente programa de la lista |
| Tukán Software | Sábado 11:00 | Siempre **Tienda Tukán** (tema fijo) |
| TuVocalía | Lunes, miércoles y viernes 19:00 | Solo Facebook |

Puedes cambiar días, horas y temas en la ficha de cada página.

## Los temas
Un tema es un programa o producto. Cada tema tiene:
- **Ficha**: lo que es verdad del programa. La IA solo puede decir esto.
- **Frases**: las que van escritas sobre la imagen.
- **Hashtags** y **enlace**.

Para Tukán hay 20 temas (incluida Tienda Tukán); «ERP para productoras» está apagado mientras no se venda, así que se turnan 19. Para TuVocalía hay 12. Para sacar un tema, ábrelo en Redes → Equipo de marketing, quita «Activo» y guarda: ya no entra en las semanas que se armen.

## Programas nuevos que se suman solos
Cuando sale un programa o producto nuevo, no tienes que cargarlo a mano. Cada página puede tener una **«Lista de temas en internet»**: un enlace (por ejemplo `https://tukansoftware.com/programas.json`) donde tu web publica sus programas o productos.

- **Cada sábado, antes de armar la semana**, el equipo mira esa lista y **suma solo los temas nuevos**.
- **Nunca cambia ni borra** los temas que ya están.
- **Salta** los temas que rompen las reglas de ventas (precios, descuentos, porcentajes, «gratis»).
- Te **avisa por Telegram**: «Se sumaron al equipo de marketing: …».
- Si quieres verlo ya, toca el botón **«Buscar programas nuevos ahora»**.

Para Tukán, la lista sale de **tukansoftware.com/programas.json**, que la web genera sola con todos sus programas. Cuando se publique un programa nuevo en la web (como TuVeterinaria o TuGuardería Infantil), entra solo al turno de publicaciones.

## Cómo pedirlo en una frase
Desde el **celular del dueño** (el que está en Dímelo por voz) puedes escribir o mandar una **nota de voz** al número de WhatsApp de tu negocio.

| Dices | Qué pasa |
|---|---|
| «arma la semana» | Arma la semana de todas las páginas, **al momento** |
| «arma la semana de TuVocalía» | Arma solo la semana de esa página, al momento |
| «cómo va la semana» | Te cuenta cuántas publicaciones hay y en qué estado, al momento |
| «arma la semana otra vez» | Borra los borradores y los arma de nuevo, al momento |
| «aprueba la semana» | Te muestra un resumen y un botón **Aprobar**. Hasta que lo toques, no se aprueba nada |

## Primera vez: conectar la página de TuVocalía
Tukán Software usa la conexión principal. TuVocalía es otra página de Facebook, y necesita **su propio token**. Si no le pones token, usará el de la conexión principal y publicará en la página equivocada o fallará.

**Sacar el ID de la página**
1. Abre la página de TuVocalía en Facebook desde la computadora.
2. Entra a **Información** o **Transparencia de la página**.
3. Busca **ID de la página** y cópialo (son números).

**Sacar el token de la página**
1. Entra a **developers.facebook.com** con tu usuario de administrador.
2. Abre **Herramientas → Explorador de la API Graph**.
3. Elige la app **Tukan Mensajes**.
4. Toca **Obtener token → Obtener token de acceso de página** y elige la página de TuVocalía.
5. Marca los permisos `pages_show_list`, `pages_read_engagement` y `pages_manage_posts`.
6. Copia el token. Para que no venza pronto, conviértelo en token largo con la herramienta **Depurador de token de acceso → Ampliar token**.

**Pegarlos en el programa**
1. Entra a **Redes → Equipo de marketing** y abre **TuVocalía**.
2. Pega el **ID de la página** y el **token**.
3. Guarda. El token se guarda cifrado y no se vuelve a mostrar.
4. Toca **Probar conexión**: debe decir el nombre de la página.

## Aprobar sola o a mano
- **Yo reviso y apruebo cada semana** (lo normal).
- **Se publica sola**: el programa aprueba y programa la semana sin preguntarte. **Solo funciona después de que aprobaste a mano una semana.** Si todavía no lo hiciste, sigue pidiendo tu aprobación.

## Reglas que se revisan siempre
Cada texto se revisa antes de guardarlo, también el que escribe la IA. Si no cumple, se cambia por la plantilla.

| Regla | Qué significa |
|---|---|
| Sin precios | No sale ningún precio ni el signo de dólar |
| Sin descuentos ni ofertas | No se habla de descuentos, ofertas ni promociones |
| Sin porcentajes | No sale ningún número con % |
| Nada «gratis» | No sale «gratis» ni «sin costo» |
| Teléfonos y enlaces solo en el cierre | La IA no los escribe. Se ponen solos al final, con el cierre fijo |

## Preguntas frecuentes
- **¿Qué pasa si la IA falla?** La publicación sale con una plantilla hecha con la ficha. La semana siempre queda completa.
- **¿Puedo pedir la semana otra vez si no me gustó?** Sí: «arma la semana otra vez».
- **¿Y si no apruebo?** No se publica nada de esa semana.
- **¿Una página puede no tener Instagram?** Sí. TuVocalía publica solo en Facebook.
- **¿Se cobra aparte?** No: viene en el plan «Todo incluido + IA». La IA cuenta dentro del tope de IA de tu cuenta.
- **¿Y si sale un programa nuevo?** Se suma solo el sábado, si tu página tiene su lista de temas en internet (ver «Programas nuevos que se suman solos»).
