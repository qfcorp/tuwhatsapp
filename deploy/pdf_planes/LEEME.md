# PDF de planes y precios (uno por programa)

Estos 15 PDF (una hoja cada uno) los manda el chatbot de Tukán al elegir un programa (`src/ChatbotsTukan.php`).
Son los que hizo Dimitry (23 nov 2026). Para cambiar uno: reemplaza el archivo con el MISMO nombre y corre en el servidor
`sudo php /var/www/tuwhatsapp/deploy/chatbots_tukan.php` (pone el nuevo sin duplicar los chatbots).

La carpeta `generador/` tiene el generador de la versión larga (varias hojas, con todos los módulos y ejemplos), por si se necesita.

## Fichas de venta (30 nov 2026)
Las 20 `Ficha_<Programa>.pdf` tienen 3 hojas:
1. y 2. la ficha que hizo Dimitry; en la hoja 2 (recuadro «Escríbenos») va el QR y el enlace de ese programa
   → `python3 docs/publicidad/qr_en_fichas.py` (no duplica; `--revisar` dice cuáles faltan).
3. «Lo que ganas con <programa>»: estudio de horas y dinero que ahorra un negocio típico, con fuentes
   → `python3 docs/publicidad/ahorro_en_fichas.py` (reemplaza la hoja 3 si ya está; los números y supuestos están al inicio del archivo).
Si cambias una ficha por una nueva de 2 hojas: corre los dos scripts (primero el del QR) y luego `php deploy/chatbots_tukan.php` en el servidor.
