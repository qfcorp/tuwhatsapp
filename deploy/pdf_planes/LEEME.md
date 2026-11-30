# PDF de planes y precios (uno por programa)

Estos 15 PDF (una hoja cada uno) los manda el chatbot de Tukán al elegir un programa (`src/ChatbotsTukan.php`).
Son los que hizo Dimitry (23 nov 2026). Para cambiar uno: reemplaza el archivo con el MISMO nombre y corre en el servidor
`sudo php /var/www/tuwhatsapp/deploy/chatbots_tukan.php` (pone el nuevo sin duplicar los chatbots).

La carpeta `generador/` tiene el generador de la versión larga (varias hojas, con todos los módulos y ejemplos), por si se necesita.

## Un PDF por programa (30 nov 2026)
El chatbot manda `Ficha_<Programa>.pdf` de esta carpeta. Cada uno se ARMA (no se edita a mano) con:
1. `fuentes/presentaciones/<Programa>_Planes_y_Precios.pdf` (la hoja de planes; abajo se le pone el QR y su «toque aquí» abre el enlace del programa)
2. `fuentes/fichas/Ficha_<Programa>.pdf` (la ficha de 2 hojas con el QR en «Escríbenos» + la hoja 3 «Lo que ganas»)
TuPass, ERP Productoras, TuRemolque y TuRenta solo tienen presentación (se cotizan); TuGym, TuConsultorio y TuCondominio solo ficha.
TuFactura no va aquí (todavía no se vende).

Para cambiar algo: reemplaza la fuente (mismo nombre) y corre, en este orden:
    python3 docs/publicidad/qr_en_fichas.py        # QR en la hoja 2 de las fichas (no duplica)
    python3 docs/publicidad/ahorro_en_fichas.py    # hoja 3 «Lo que ganas» (la reemplaza si ya está)
    python3 docs/publicidad/armar_pdf_completo.py  # arma los Ficha_<Programa>.pdf de esta carpeta (--todos DIR: copia todos para mandarlos a mano)
y en el servidor `php deploy/chatbots_tukan.php`.
