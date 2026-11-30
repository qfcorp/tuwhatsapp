# (30 nov 2026, pedido de Dimitry) UN SOLO PDF por programa, el que manda el chatbot (deploy/pdf_planes/Ficha_<Programa>.pdf):
#   hoja 1      la presentación «Planes y precios» (deploy/pdf_planes/fuentes/presentaciones/), con el QR y el enlace del programa
#               abajo (si no hay espacio, la hoja se achica un poco y se vuelve a poner su pie)
#   hojas 2 a 4 la ficha de venta (deploy/pdf_planes/fuentes/fichas/): 2 hojas con el QR en «Escríbenos» + la hoja de ahorro
# Los programas sin ficha (TuPass, ERP Productoras, TuRemolque, TuRenta) llevan solo su presentación con el QR.
# TuFactura todavía no se vende: su PDF se arma aparte (--todos) y no va a la carpeta del chatbot.
#
# Orden para rehacer todo:  qr_en_fichas.py → ahorro_en_fichas.py → armar_pdf_completo.py → (servidor) php deploy/chatbots_tukan.php
#   pip install "qrcode[pil]" weasyprint pypdf pdfplumber
#   python3 docs/publicidad/armar_pdf_completo.py              (arma los de la carpeta del chatbot)
#   python3 docs/publicidad/armar_pdf_completo.py --todos DIR  (además copia todos, con TuFactura, a DIR para mandarlos a mano)
import base64, io, os, shutil, sys, urllib.parse
import pdfplumber
from pypdf import PdfReader, PdfWriter, Transformation
from weasyprint import HTML

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from hacer_pdf_qr import BASE  # noqa: E402

AQUI = os.path.dirname(os.path.abspath(__file__))
PLANES = os.path.join(AQUI, "..", "..", "deploy", "pdf_planes")
PRES = os.path.join(PLANES, "fuentes", "presentaciones")
FICHAS = os.path.join(PLANES, "fuentes", "fichas")
WA = "https://wa.me/593983662181?text="   # enlace directo (sin contar clics) para los programas que no tienen enlace corto

# salida (nombre del PDF que manda el chatbot), presentación, ficha (o None), nombre del programa, código del enlace corto (o None)
PROGRAMAS = [
    ("Ficha_TuSalon.pdf", "TuSalon_Planes_y_Precios.pdf", "Ficha_TuSalon.pdf", "TuSalón", "jw3qcz"),
    ("Ficha_TuSpa.pdf", "TuSpa_Planes_y_Precios.pdf", "Ficha_TuSpa.pdf", "TuSpa", "a3vseq"),
    ("Ficha_TuGroomer.pdf", "TuGroomer_Planes_y_Precios.pdf", "Ficha_TuGroomer.pdf", "TuGroomer", "rxh9wr"),
    ("Ficha_TuGuarderia_Canina.pdf", "TuGuarderia_Canina_Planes_y_Precios.pdf", "Ficha_TuGuarderia_Canina.pdf", "TuGuardería Canina", "z83xgs"),
    ("Ficha_TuEvento.pdf", "TuEvento_Planes_y_Precios.pdf", "Ficha_TuEvento.pdf", "TuEvento", "rtjs8r"),
    ("Ficha_TuPlanner.pdf", "TuPlanner_Planes_y_Precios.pdf", "Ficha_TuPlanner.pdf", "TuPlanner", "uezxat"),
    ("Ficha_TuLavadora.pdf", "TuLavadora_Planes_y_Precios.pdf", "Ficha_TuLavadora.pdf", "TuLavadora", "dtx5hs"),
    ("Ficha_TuMecanica.pdf", "TuMecanica_Planes_y_Precios.pdf", "Ficha_TuMecanica.pdf", "TuMecánica", "ghpw76"),
    ("Ficha_Flota_Tukan.pdf", "FlotaTukan_Planes_y_Precios.pdf", "Ficha_Flota_Tukan.pdf", "Flota Tukán", "c2yrhy"),
    ("Ficha_TuHospedaje.pdf", "TuHospedaje_Planes_y_Precios.pdf", "Ficha_TuHospedaje.pdf", "TuHospedaje", "zen8uu"),
    ("Ficha_TuAcademia.pdf", "TuAcademia_Planes_y_Precios.pdf", "Ficha_TuAcademia.pdf", "TuAcademia", "cmy3px"),
    ("Ficha_TuVocalia_Ligas.pdf", "TuVocalia_Planes_y_Precios.pdf", "Ficha_TuVocalia_Ligas.pdf", "TuVocalía Ligas", "p6zaua"),
    ("Ficha_TuVocalia_Escuelas.pdf", "TuVocalia_Escuelas_Planes_y_Precios.pdf", "Ficha_TuVocalia_Escuelas.pdf", "TuVocalía Escuelas", "acv2dj"),
    ("Ficha_TuVocalia_Federaciones.pdf", "TuVocalia_Federaciones_Planes_y_Precios.pdf", "Ficha_TuVocalia_Federaciones.pdf", "TuVocalía Federaciones", "b3sk9v"),
    ("Ficha_TuGym.pdf", None, "Ficha_TuGym.pdf", "TuGym", "u95z74"),
    ("Ficha_TuConsultorio.pdf", None, "Ficha_TuConsultorio.pdf", "TuConsultorio", "gzk825"),
    ("Ficha_TuCondominio.pdf", None, "Ficha_TuCondominio.pdf", "TuCondominio", "uy6495"),
    ("Ficha_TuDron.pdf", "TuDron_Planes_y_Precios.pdf", "Ficha_TuDron.pdf", "TuDron", "3zvbse"),
    ("Ficha_TuBroadcast.pdf", "TuBroadcast_Planes_y_Precios.pdf", "Ficha_TuBroadcast.pdf", "TuBroadcast", "k3g9ts"),
    ("Ficha_WhatsApp_Tukan.pdf", "WhatsApp_Tukan_Planes_y_Precios.pdf", "Ficha_WhatsApp_Tukan.pdf", "WhatsApp Tukán", "ya5jqt"),
    ("Ficha_TuPass.pdf", "TuPass_Planes_y_Precios.pdf", None, "TuPass", None),
    ("Ficha_ERP_Productoras.pdf", "ERP_Productoras_Planes_y_Precios.pdf", None, "ERP Productoras", None),
    ("Ficha_TuRemolque.pdf", "TuRemolque_Planes_y_Precios.pdf", None, "TuRemolque", None),
    ("Ficha_TuRenta.pdf", "TuRenta_Planes_y_Precios.pdf", None, "TuRenta", None),
]
APARTE = [("Ficha_TuFactura.pdf", "TuFactura_Planes_y_Precios.pdf", None, "TuFactura", None)]   # todavía no se vende

ALTO_TARJETA, MARGEN = 84, 12     # puntos
PIE = "Tukán Software · WhatsApp 098 366 2181 · info@tukansoftware.com · tukansoftware.com"


def enlace(nombre, cod):
    if cod:
        return BASE + cod, "whatsapp.tukanec.com/w.php?c=" + cod
    return WA + urllib.parse.quote(f"Hola Tukán 👋 Quiero información de {nombre}"), "wa.me/593983662181"


def qr_png(url):
    import qrcode
    q = qrcode.QRCode(border=1, box_size=10, error_correction=qrcode.constants.ERROR_CORRECT_M)
    q.add_data(url); q.make(fit=True)
    b = io.BytesIO(); q.make_image(fill_color="black", back_color="white").save(b, format="PNG")
    return "data:image/png;base64," + base64.b64encode(b.getvalue()).decode()


def medir(ruta):
    """Fin del contenido, arriba del pie del pie de página, color del título y caja del enlace «toque aquí» (en puntos desde arriba)."""
    with pdfplumber.open(ruta) as p:
        pg = p.pages[0]
        objs = [o for o in pg.chars + pg.rects + pg.images + pg.curves if o["bottom"] < 800]
        fin = max(o["bottom"] for o in objs)
        pie = min(c["top"] for c in pg.chars if c["top"] > 800)
        tit = [c for c in pg.chars if c["size"] > 14]
        col = tit[0]["non_stroking_color"] if tit else (0.12, 0.16, 0.22)
        return fin, pie, "#%02X%02X%02X" % tuple(round(x * 255) for x in col[:3]), float(pg.width), float(pg.height)


def capa_html(W, H, top, color, nombre, url, corto, pie_y, izq=43.0, ancho=509.0):
    q = qr_png(url)
    pie = f'<div style="position:absolute;left:0;right:0;top:{pie_y}pt;text-align:center;font-size:8pt;color:#5A6378">{PIE}</div>' if pie_y else ""
    return f"""<!doctype html><html><head><meta charset="utf-8"><style>
@page {{ size: {W}pt {H}pt; margin: 0; }} body {{ margin: 0; font-family: 'DM Sans', sans-serif; }}
.t {{ position:absolute; left:{izq}pt; width:{ancho}pt; top:{top}pt; height:{ALTO_TARJETA}pt; border:1.4pt solid {color}; border-radius:10pt;
      background:#fff; display:flex; align-items:center; gap:12pt; padding:0 12pt; box-sizing:border-box; }}
.t img {{ width:68pt; height:68pt; }}
.k {{ font-size:7.5pt; font-weight:700; letter-spacing:1.2pt; color:{color}; }}
.h {{ font-size:12.5pt; font-weight:700; color:#14213D; margin-top:2pt; }}
.s {{ font-size:8.5pt; color:#475569; margin-top:2pt; line-height:1.3; }}
.l {{ font-size:8.5pt; font-weight:700; color:{color}; margin-top:3pt; }}
</style></head><body>
<div class="t"><a href="{url}"><img src="{q}"></a><div>
  <div class="k">ESCANEA O TOCA</div>
  <div class="h">Pide información de {nombre} por WhatsApp</div>
  <div class="s">Te contestamos al instante con la ficha, los precios y cómo probarlo.</div>
  <div class="l"><a href="{url}" style="color:{color};text-decoration:none">{corto}</a></div>
</div></div>{pie}</body></html>"""


def presentacion_con_qr(ruta, nombre, cod):
    fin, pie, color, W, H = medir(ruta)
    url, corto = enlace(nombre, cod)
    libre = pie - fin
    r = PdfReader(ruta)
    w = PdfWriter()
    pag = w.add_page(r.pages[0])
    pie_nuevo = None
    izq, ancho = 43.0, 509.0
    if libre >= ALTO_TARJETA + 2 * MARGEN:
        top = fin + min(26, (libre - ALTO_TARJETA) / 2)
    else:
        # no cabe: se achica la hoja (hacia arriba y al centro) para hacer lugar, se tapa el pie viejo y se vuelve a poner abajo
        s = (pie - ALTO_TARJETA - 2 * MARGEN) / fin
        tapa = PdfWriter()
        tapa.add_blank_page(W, H)
        from reportlab.pdfgen import canvas
        b = io.BytesIO(); c = canvas.Canvas(b, pagesize=(W, H)); c.setFillColorRGB(1, 1, 1)
        c.rect(0, 0, W, H - (pie - 3), stroke=0, fill=1); c.save(); b.seek(0)
        pag.merge_page(PdfReader(b).pages[0])
        cx = W / 2
        pag.add_transformation(Transformation().translate(-cx, -H).scale(s, s).translate(cx, H))
        from pypdf.generic import ArrayObject, FloatObject, NameObject
        for a in pag.get("/Annots", []) or []:   # los enlaces («toque aquí») se mueven con la hoja
            a = a.get_object()
            x0, y0, x1, y1 = [float(v) for v in a["/Rect"]]
            a[NameObject("/Rect")] = ArrayObject([FloatObject(cx + (x0 - cx) * s), FloatObject(H + (y0 - H) * s),
                                                  FloatObject(cx + (x1 - cx) * s), FloatObject(H + (y1 - H) * s)])
        top = fin * s + MARGEN
        pie_nuevo = pie
        izq, ancho = cx + (43.0 - cx) * s, 509.0 * s   # la tarjeta del mismo ancho que la hoja achicada
    # el «toque aquí» de la presentación abría WhatsApp sin mensaje: ahora abre el enlace del programa (lo detecta el chatbot)
    from pypdf.generic import NameObject as _N, TextStringObject as _T
    for a in pag.get("/Annots", []) or []:
        a = a.get_object()
        accion = a.get("/A")
        if accion is not None and str(accion.get_object().get("/URI", "")).startswith("https://wa.me/593983662181"):
            accion.get_object()[_N("/URI")] = _T(url)
    capa = PdfReader(io.BytesIO(HTML(string=capa_html(W, H, top, color, nombre, url, corto, pie_nuevo, izq, ancho)).write_pdf())).pages[0]
    pag.merge_page(capa)
    return pag, url


def armar(salida, pres, ficha, nombre, cod, carpeta):
    w = PdfWriter()
    url = enlace(nombre, cod)[0]
    if pres:
        pag, url = presentacion_con_qr(os.path.join(PRES, pres), nombre, cod)
        w.add_page(pag)
    if ficha:
        fr = PdfReader(os.path.join(FICHAS, ficha))
        meta = fr.metadata or {}
        if not cod or meta.get("/TukanQR") != cod or not meta.get("/TukanAhorro"):
            raise SystemExit(f"{ficha}: falta el QR o la hoja de ahorro (corre qr_en_fichas.py y ahorro_en_fichas.py)")
        for p in fr.pages:
            w.add_page(p)
    w.add_metadata({"/Title": f"{nombre} · Tukán Software", "/Author": "Tukán Software", "/TukanEnlace": url, "/TukanQR": cod or "wa.me"})
    destino = os.path.join(carpeta, salida)
    with open(destino + ".tmp", "wb") as f:
        w.write(f)
    os.replace(destino + ".tmp", destino)
    return destino, len(w.pages)


def main():
    for t in PROGRAMAS:
        d, n = armar(*t, PLANES)
        print(f"  {t[0]}: {n} hojas")
    if "--todos" in sys.argv:
        dest = sys.argv[sys.argv.index("--todos") + 1]
        os.makedirs(dest, exist_ok=True)
        for t in PROGRAMAS:
            shutil.copy(os.path.join(PLANES, t[0]), os.path.join(dest, t[0].replace("Ficha_", "Tukan_")))
        for t in APARTE:
            d, n = armar(*t, dest)
            os.replace(d, os.path.join(dest, t[0].replace("Ficha_", "Tukan_")))
            print(f"  {t[0]} (aparte): {n} hojas")
        print("Copias en", dest)


if __name__ == "__main__":
    main()
