# Avisos de Tukán

## Qué es
Las novedades, promociones y recordatorios que Tukán Software escribe para sus clientes llegan **a los administradores de tu cuenta** dentro de WhatsApp Tukán:
- Una **ventana al entrar**, **una sola por día** (la urgente primero, luego la más nueva).
- La **campanita 🔔** arriba, junto a tu nombre, con todos los avisos y cuántos no has leído.
- Los **recordatorios** salen como una franja discreta arriba de la pantalla, sin molestar.
- Los **urgentes** no se cierran hasta tocar «Entendido» (si recargas sin leerlos, vuelven a salir).
El módulo viene incluido en todos los planes, sin costo, y Tukán lo puede apagar por cliente.

## Ejemplo
Tukán avisa «Mañana de 23:00 a 23:30 no habrá servicio». Al entrar, el administrador ve la ventana, toca «Entendido» y el aviso queda en la campanita como leído.

## Paso a paso
1. Entra como **administrador** de tu cuenta: la ventana sale sola (máximo una por día).
2. Toca «Entendido» para cerrarla, o «No mostrar más» para que ese aviso no vuelva a salir.
3. Para releer todo, toca la campanita 🔔 y elige un aviso. «Marcar todo como leído» limpia el contador.
4. Si el aviso trae un botón («Ver cómo», «Renovar»), tócalo: abre la página indicada.

## Quién lo ve y quién no
- **Sí:** los administradores de cada cuenta (cada uno lleva su propia cuenta de leídos).
- **No:** los agentes, el personal de Tukán, las cuentas demo y la cuenta de muestra de Google, ni la app de iPhone (regla de Apple). La app de Android sí.
- No cambia nada de la API, el MCP ni los webhooks: es solo para quien entra al panel.

## Preguntas frecuentes
- **¿Por qué no me sale la ventana?** Ya salió la de hoy (queda en la campanita), no eres administrador, tu cuenta es una demo, o Tukán apagó el módulo para tu cuenta.
- **¿Me cobran por esto?** No: es parte de tu plan.
- **¿Qué pasa si Tukán no responde?** Nada: el programa sigue normal y se muestra la última copia guardada.
- **Para Tukán:** Clientes → el cliente → módulo «Avisos de Tukán» (o en el Panel Tukán Central, por programa o por cliente). Instalar: `deploy/instalar.sh` crea `datos/avisos`; probar con `sudo -u www-data php src/tukan_avisos.php probar config/.env <id de la cuenta>`.
