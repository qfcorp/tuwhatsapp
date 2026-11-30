# Genera el PDF con un QR y un enlace por programa (WhatsApp Tukán). Uso: python3 hacer_pdf_qr.py salida.pdf
import io, sys
import qrcode
from reportlab.lib.pagesizes import A4
from reportlab.lib.units import mm
from reportlab.lib.colors import HexColor, white
from reportlab.pdfgen import canvas
from reportlab.lib.utils import ImageReader

BASE = "https://whatsapp.tukanec.com/w.php?c="
NARANJA, OSCURO, GRIS = HexColor("#F28C0F"), HexColor("#1F2937"), HexColor("#6B7280")
PROGRAMAS = [  # (nombre, para quién, código)
    ("TuSalón", "Peluquerías y barberías", "jw3qcz"), ("TuSpa", "Spas y centros de belleza", "a3vseq"),
    ("TuGroomer", "Peluquería y spa de mascotas", "rxh9wr"), ("TuGuardería Canina", "Guarderías y hoteles de perros", "z83xgs"),
    ("TuEvento", "Salones de eventos, quintas y haciendas", "rtjs8r"), ("TuPlanner", "Wedding planners y organizadores", "uezxat"),
    ("TuLavadora", "Lavadoras y lubricadoras de autos", "dtx5hs"), ("TuMecánica", "Mecánicas y talleres", "ghpw76"),
    ("Flota Tukán", "Combustible, gastos y mantenimiento de vehículos", "c2yrhy"), ("TuHospedaje", "Hoteles, hostales y hosterías", "zen8uu"),
    ("TuAcademia", "Academias de baile, música y natación", "cmy3px"), ("TuVocalía Ligas", "Ligas, campeonatos y torneos", "p6zaua"),
    ("TuVocalía Escuelas", "Escuelas deportivas", "acv2dj"), ("TuVocalía Federaciones", "Federaciones y redes de ligas", "b3sk9v"),
    ("TuGym", "Gimnasios, crossfit, yoga y pilates", "u95z74"), ("TuConsultorio", "Consultorios y clínicas", "gzk825"),
    ("TuCondominio", "Conjuntos, condominios y edificios", "uy6495"), ("TuDron", "Operadores de drones", "3zvbse"),
    ("TuBroadcast", "Transmite en vivo desde tu celular", "k3g9ts"), ("WhatsApp Tukán", "WhatsApp oficial para tu negocio", "ya5jqt"),
]

def qr_img(url):
    q = qrcode.QRCode(border=1, box_size=10, error_correction=qrcode.constants.ERROR_CORRECT_M)
    q.add_data(url); q.make(fit=True)
    b = io.BytesIO(); q.make_image(fill_color="black", back_color="white").save(b, format="PNG"); b.seek(0)
    return ImageReader(b)

def pie(c, n, W):
    c.setFillColor(GRIS); c.setFont("Helvetica", 8)
    c.drawCentredString(W / 2, 10 * mm, "Tukán Software · WhatsApp 593 98 366 2181 · tukansoftware.com   |   página %d" % n)

def main(salida):
    W, H = A4
    c = canvas.Canvas(salida, pagesize=A4)
    c.setTitle("Tukán Software - Enlaces y QR por programa"); c.setAuthor("Tukán Software")
    # Portada + cómo usarlo
    c.setFillColor(NARANJA); c.rect(0, H - 70 * mm, W, 70 * mm, stroke=0, fill=1)
    c.setFillColor(white); c.setFont("Helvetica-Bold", 30); c.drawString(20 * mm, H - 35 * mm, "Tukán Software")
    c.setFont("Helvetica", 16); c.drawString(20 * mm, H - 48 * mm, "Un QR y un enlace por cada programa")
    c.setFont("Helvetica", 11); c.drawString(20 * mm, H - 58 * mm, "Para publicidad: afiches, tarjetas, historias, anuncios y mensajes")
    y = H - 90 * mm
    c.setFillColor(OSCURO); c.setFont("Helvetica-Bold", 14); c.drawString(20 * mm, y, "Cómo se usa"); y -= 9 * mm
    pasos = [
        "1. Elige el programa de la lista (cada uno tiene su propio QR y su propio enlace).",
        "2. Pon el QR en tu afiche, tarjeta o video, o pega el enlace en Instagram, Facebook o WhatsApp.",
        "3. La persona lo toca, se abre WhatsApp con un mensaje ya escrito y le contesta el chatbot.",
        "4. El chatbot le manda la ficha de venta con los precios y la anota en tu embudo.",
        "5. En el panel, en «Enlaces y QR», ves cuántas personas tocaron cada enlace. Así sabes",
        "    qué programa y qué publicidad funcionan mejor.",
    ]
    c.setFont("Helvetica", 11)
    for p in pasos:
        c.drawString(22 * mm, y, p); y -= 7 * mm
    y -= 6 * mm
    c.setFont("Helvetica-Bold", 14); c.drawString(20 * mm, y, "Consejos"); y -= 9 * mm
    c.setFont("Helvetica", 11)
    for p in ["• En un afiche, el QR debe medir al menos 3 cm y tener espacio blanco alrededor.",
              "• Usa un enlace distinto por cada lugar de publicidad si quieres medir cuál da más clientes.",
              "• El enlace directo (sin contar clics) es https://wa.me/593983662181.",
              "• Los QR no vencen. Si borras un enlace en el panel, su QR deja de funcionar."]:
        c.drawString(22 * mm, y, p); y -= 7 * mm
    pie(c, 1, W); c.showPage()
    # Tarjetas: 2 columnas x 3 filas por página
    por_pag, n = 6, 2
    cw, ch, mx, my = 85 * mm, 80 * mm, 15 * mm, 18 * mm
    for i, (nombre, para, cod) in enumerate(PROGRAMAS):
        k = i % por_pag
        if k == 0:
            if i:
                pie(c, n, W); c.showPage(); n += 1
            c.setFillColor(NARANJA); c.rect(0, H - 14 * mm, W, 14 * mm, stroke=0, fill=1)
            c.setFillColor(white); c.setFont("Helvetica-Bold", 13); c.drawString(15 * mm, H - 9 * mm, "Enlaces y QR por programa")
        col, fila = k % 2, k // 2
        x = mx + col * (cw + 10 * mm); top = H - 22 * mm - fila * (ch + 6 * mm)
        c.setStrokeColor(HexColor("#E5E7EB")); c.setFillColor(white); c.roundRect(x, top - ch, cw, ch, 4 * mm, stroke=1, fill=1)
        c.setFillColor(OSCURO); c.setFont("Helvetica-Bold", 14); c.drawString(x + 5 * mm, top - 9 * mm, nombre)
        c.setFillColor(GRIS); c.setFont("Helvetica", 8.5); c.drawString(x + 5 * mm, top - 15 * mm, para[:58])
        url = BASE + cod
        c.drawImage(qr_img(url), x + 5 * mm, top - ch + 6 * mm, 46 * mm, 46 * mm)
        c.setFillColor(OSCURO); c.setFont("Helvetica-Bold", 8); c.drawString(x + 54 * mm, top - 32 * mm, "Escanea o toca:")
        c.setFont("Helvetica", 7.5); c.setFillColor(NARANJA)
        c.drawString(x + 54 * mm, top - 38 * mm, "whatsapp.tukanec.com")
        c.drawString(x + 54 * mm, top - 43 * mm, "/w.php?c=" + cod)
        c.linkURL(url, (x + 54 * mm, top - 45 * mm, x + cw - 2 * mm, top - 36 * mm))
    pie(c, n, W); c.save()

if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "Enlaces_y_QR_Tukan.pdf")
