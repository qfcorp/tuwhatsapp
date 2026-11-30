# (30 nov 2026, pedido de Dimitry) Pone en cada ficha de venta (deploy/pdf_planes/Ficha_<Programa>.pdf) el QR y el enlace
# de SU programa (los mismos de Enlaces_y_QR_Tukan.pdf). Así, si alguien recibe la ficha reenviada o impresa y escanea el QR
# o toca el enlace, se abre WhatsApp con «Quiero información de <programa>» y el chatbot «Info <programa>» le contesta
# directo con esa ficha (src/ChatbotsTukan.php), y el clic se cuenta en «Enlaces y QR».
#
# El QR va en el recuadro «Escríbenos» de la hoja 2, a la derecha (ese espacio está libre en las 20 fichas).
# Se puede correr varias veces: una ficha que ya tiene el QR no se toca. Si se reemplaza una ficha por una nueva (sin QR),
# basta con correrlo otra vez.
#
#   pip install "qrcode[pil]" reportlab pypdf
#   python3 docs/publicidad/qr_en_fichas.py            (todas las fichas de deploy/pdf_planes)
#   python3 docs/publicidad/qr_en_fichas.py --revisar  (solo dice cuáles tienen o les falta el QR)
import io, os, sys
from pypdf import PdfReader, PdfWriter
from pypdf.generic import NameObject, TextStringObject
from reportlab.pdfgen import canvas
from reportlab.lib.colors import HexColor

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from hacer_pdf_qr import PROGRAMAS, BASE, qr_img  # noqa: E402  (los mismos códigos del PDF de publicidad)

CARPETA = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "..", "deploy", "pdf_planes", "fuentes", "fichas")
MARCA = "/TukanQR"   # dato escondido en el PDF: código del enlace que ya se le puso

# Archivo de la ficha -> nombre del programa en PROGRAMAS
FICHAS = {
    "Ficha_TuSalon.pdf": "TuSalón", "Ficha_TuSpa.pdf": "TuSpa", "Ficha_TuGroomer.pdf": "TuGroomer",
    "Ficha_TuGuarderia_Canina.pdf": "TuGuardería Canina", "Ficha_TuEvento.pdf": "TuEvento", "Ficha_TuPlanner.pdf": "TuPlanner",
    "Ficha_TuLavadora.pdf": "TuLavadora", "Ficha_TuMecanica.pdf": "TuMecánica", "Ficha_Flota_Tukan.pdf": "Flota Tukán",
    "Ficha_TuHospedaje.pdf": "TuHospedaje", "Ficha_TuAcademia.pdf": "TuAcademia", "Ficha_TuVocalia_Ligas.pdf": "TuVocalía Ligas",
    "Ficha_TuVocalia_Escuelas.pdf": "TuVocalía Escuelas", "Ficha_TuVocalia_Federaciones.pdf": "TuVocalía Federaciones",
    "Ficha_TuGym.pdf": "TuGym", "Ficha_TuConsultorio.pdf": "TuConsultorio", "Ficha_TuCondominio.pdf": "TuCondominio",
    "Ficha_TuDron.pdf": "TuDron", "Ficha_TuBroadcast.pdf": "TuBroadcast", "Ficha_WhatsApp_Tukan.pdf": "WhatsApp Tukán",
}
CODIGO = {nombre: cod for nombre, _para, cod in PROGRAMAS}

# Recuadro «Escríbenos» de la hoja 2 (en puntos, origen abajo a la izquierda; hoja A4 de 594,96 x 841,92).
# El recuadro va de x 34 a 560 y de y 26 a 121; el texto «info@tukansoftware.com» termina en x 471.
QR_X, QR_Y, QR_LADO = 489, 41, 64          # QR a la derecha, dentro del recuadro
LINK_X, LINK_Y = 359.2, 36.5                # enlace debajo de «tukansoftware.com»
OSCURO, NARANJA = HexColor("#1F2937"), HexColor("#E8710A")


def capa(url, ancho, alto):
    b = io.BytesIO()
    c = canvas.Canvas(b, pagesize=(ancho, alto))
    c.setFillColor(HexColor("#FFFFFF"))
    c.rect(QR_X - 2, QR_Y - 2, QR_LADO + 4, QR_LADO + 4, stroke=0, fill=1)
    c.drawImage(qr_img(url), QR_X, QR_Y, QR_LADO, QR_LADO)
    c.setFillColor(OSCURO); c.setFont("Helvetica-Bold", 5.5)
    c.drawCentredString(QR_X + QR_LADO / 2, QR_Y - 7.5, "Escanea y pide info")
    corto = url.replace("https://", "")
    c.setFillColor(NARANJA); c.setFont("Helvetica-Bold", 6.3)
    c.drawString(LINK_X, LINK_Y, corto)
    c.linkURL(url, (QR_X, QR_Y, QR_X + QR_LADO, QR_Y + QR_LADO), relative=0)
    c.linkURL(url, (LINK_X, LINK_Y - 2, LINK_X + c.stringWidth(corto, "Helvetica-Bold", 6.3), LINK_Y + 7), relative=0)
    c.save(); b.seek(0)
    return PdfReader(b).pages[0]


def poner(ruta, nombre):
    cod = CODIGO[nombre]
    r = PdfReader(ruta)
    meta = r.metadata or {}
    if meta.get(MARCA) == cod:
        return "ya tenía el QR"
    if len(r.pages) < 2:
        return "AVISO: no tiene hoja 2, no se tocó"
    w = PdfWriter(clone_from=r)
    hoja = w.pages[1]
    hoja.merge_page(capa(BASE + cod, float(hoja.mediabox.width), float(hoja.mediabox.height)))
    w.add_metadata({MARCA: cod})
    tmp = ruta + ".tmp"
    with open(tmp, "wb") as f:
        w.write(f)
    os.replace(tmp, ruta)
    return "QR puesto (" + BASE + cod + ")"


def main():
    revisar = "--revisar" in sys.argv
    faltan = 0
    for archivo, nombre in FICHAS.items():
        ruta = os.path.join(CARPETA, archivo)
        if not os.path.isfile(ruta):
            print(f"  FALTA {archivo}"); faltan += 1; continue
        if revisar:
            tiene = (PdfReader(ruta).metadata or {}).get(MARCA) == CODIGO[nombre]
            print(f"  {'con QR ' if tiene else 'SIN QR '} {archivo}  ->  {BASE}{CODIGO[nombre]}")
            faltan += 0 if tiene else 1
        else:
            print(f"  {archivo}: {poner(ruta, nombre)}")
    otras = sorted(f for f in os.listdir(CARPETA) if f.startswith("Ficha_") and f.endswith(".pdf") and f not in FICHAS)
    for f in otras:
        print(f"  AVISO: {f} no tiene enlace asignado (agrégala a FICHAS y crea su enlace en el panel)")
    sys.exit(1 if (revisar and faltan) else 0)


if __name__ == "__main__":
    main()
