# (30 nov 2026, pedido de Dimitry) Agrega a cada ficha de venta (deploy/pdf_planes/Ficha_<Programa>.pdf) una hoja 3:
# «Lo que ganas con <programa>», un estudio numérico de cuánto tiempo (y, donde hay estudios, cuánto dinero) se ahorra
# un negocio típico con ese programa, para mejorar la venta.
#
# Cómo se calcula (igual en todas las fichas, y se explica en la misma hoja):
#   horas ahorradas al mes = cantidad al mes x (minutos antes - minutos con el programa) / 60
#   valor de ese tiempo    = horas x $4,10 (costo real de una hora con sueldo básico 2026: $656 al mes / 160 horas)
#   dinero recuperado      = solo en negocios con citas: inasistencias evitadas con recordatorios automáticos
#                            (bajan 29 % según una revisión de 29 estudios) x valor promedio de la cita
#   veces lo que pagas     = (valor del tiempo + dinero recuperado) / precio del plan de referencia
# Los números son una ESTIMACIÓN para un negocio típico (se dice cuál en la hoja); cada negocio puede variar.
#
# Se puede correr varias veces: si la ficha ya tiene la hoja 3, la reemplaza (no agrega otra). Respeta el QR de la hoja 2.
#   pip install weasyprint pypdf
#   python3 docs/publicidad/ahorro_en_fichas.py           (todas)
#   python3 docs/publicidad/ahorro_en_fichas.py TuSalon   (solo las que contienen ese texto en el nombre del archivo)
#   python3 docs/publicidad/ahorro_en_fichas.py --hoja salida.pdf   (solo arma las hojas 3 juntas para revisarlas)
import io, os, sys, html
from pypdf import PdfReader, PdfWriter
from weasyprint import HTML

CARPETA = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "..", "deploy", "pdf_planes", "fuentes", "fichas")
MARCA = "/TukanAhorro"
VERSION = "1"
HORA = 4.10            # $656 al mes (sueldo básico $482 + décimos, IESS y fondo de reserva) / 160 horas
BAJA_INASISTENCIA = 0.29

# Estudios que se citan en las hojas (números cortos; la fuente va al pie)
E_CITAS = ("29 %", "menos inasistencias con recordatorios automáticos", "Revisión de 29 estudios (Hasvold y Wootton, J Telemed Telecare 2011)")
E_HORARIO = ("46 %", "de las reservas de salones y spas se hacen con el local cerrado", "Phorest, análisis de 5.000 salones y spas (2019)")
E_ADMIN = ("36 %", "de la semana de un emprendedor se va en tareas administrativas", "Encuesta Time etc a 251 emprendedores (2023)")
E_SUELDO = ("$656", "cuesta al mes un empleado con sueldo básico (con décimos e IESS)", "SBU 2026 de $482 (Ministerio del Trabajo); cálculo de El Universo")

# Cada programa: archivo, color, ejemplo de negocio, plan de referencia (nombre, precio), tareas, citas (o None), estudios
#   tarea = (qué, cantidad al mes, unidad, minutos antes, minutos con el programa)
#   citas = (citas al mes, % de inasistencia sin recordatorio, valor promedio de la cita)
P = [
    dict(f="Ficha_TuSalon.pdf", n="TuSalón", c="#E0457B", ej="una peluquería o barbería con 3 personas atendiendo y 25 citas al día",
         plan=("Completo", 25.00), citas=(650, 0.08, 10), est=[E_CITAS, E_HORARIO, E_SUELDO],
         t=[("Agendar citas por llamada o WhatsApp", 650, "citas", 3, 1), ("Confirmar y recordar citas a mano", 650, "citas", 1.5, 0),
            ("Cierre de caja y comisiones del día", 26, "días", 30, 5), ("Revisar inventario de productos", 4, "semanas", 45, 15)]),
    dict(f="Ficha_TuSpa.pdf", n="TuSpa", c="#2A9D8F", ej="un spa con 4 terapeutas y 12 citas al día",
         plan=("Completo", 25.00), citas=(312, 0.08, 30), est=[E_CITAS, E_HORARIO, E_SUELDO],
         t=[("Agendar citas por llamada o WhatsApp", 312, "citas", 4, 1), ("Confirmar y recordar citas a mano", 312, "citas", 1.5, 0),
            ("Cierre de caja y comisiones del día", 26, "días", 30, 5), ("Controlar paquetes y bonos de clientes", 4, "semanas", 45, 10)]),
    dict(f="Ficha_TuGroomer.pdf", n="TuGroomer", c="#F2994A", ej="una peluquería de mascotas con 10 baños al día",
         plan=("Completo", 25.00), citas=(260, 0.08, 18), est=[E_CITAS, E_ADMIN, E_SUELDO],
         t=[("Agendar turnos por llamada o WhatsApp", 260, "turnos", 3, 1), ("Recordar el turno y avisar «lista para recoger»", 260, "turnos", 2, 0),
            ("Buscar la ficha e historial de la mascota", 260, "turnos", 2, 0.5), ("Cierre de caja del día", 26, "días", 20, 5)]),
    dict(f="Ficha_TuGuarderia_Canina.pdf", n="TuGuardería Canina", c="#2E9E5B", ej="una guardería con 20 perros al día",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Registrar entrada y salida de cada perro", 520, "estadías", 2, 0.5), ("Mandar fotos y reportes a los dueños", 520, "estadías", 3, 1),
            ("Controlar paquetes, pagos y saldos", 4, "semanas", 60, 15), ("Revisar vacunas y fechas de vencimiento", 4, "semanas", 30, 3)]),
    dict(f="Ficha_TuEvento.pdf", n="TuEvento", c="#D9822B", ej="un salón de eventos o quinta con 8 eventos al mes",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Armar y enviar cotizaciones", 30, "cotizaciones", 45, 15), ("Contrato, abonos y saldos de cada evento", 8, "eventos", 120, 30),
            ("Responder si hay fecha disponible", 60, "consultas", 5, 1), ("Proveedores y lista de tareas del evento", 8, "eventos", 120, 30)]),
    dict(f="Ficha_TuPlanner.pdf", n="TuPlanner", c="#3B82C4", ej="una wedding planner con 6 bodas o eventos en marcha",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Cronograma y tareas de cada evento", 6, "eventos", 240, 90), ("Presupuesto y pagos a proveedores", 6, "eventos", 180, 60),
            ("Mantener informados a los novios", 6, "eventos", 180, 60), ("Lista de invitados y confirmaciones", 6, "eventos", 240, 60)]),
    dict(f="Ficha_TuLavadora.pdf", n="TuLavadora", c="#086DBD", ej="una lavadora y lubricadora con 40 autos al día",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Registrar el auto, el servicio y cobrar", 1040, "autos", 3, 1), ("Avisar al cliente que su auto está listo", 1040, "autos", 1, 0),
            ("Cierre de caja y pagos a lavadores", 26, "días", 30, 5)]),
    dict(f="Ficha_TuMecanica.pdf", n="TuMecánica", c="#234485", ej="un taller con 5 órdenes de trabajo al día",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Hacer la orden y el presupuesto", 130, "órdenes", 15, 5), ("Buscar el historial del vehículo", 130, "órdenes", 5, 1),
            ("Pedir aprobación y avisar que está listo", 130, "órdenes", 6, 1), ("Controlar repuestos e inventario", 4, "semanas", 60, 15)]),
    dict(f="Ficha_Flota_Tukan.pdf", n="Flota Tukán", c="#6B7A1F", ej="una empresa con 5 vehículos y 5 conductores",
         plan=("mensual", 5.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Pasar facturas de combustible y gastos", 50, "facturas", 5, 1), ("Controlar mantenimientos, matrículas y seguros", 1, "mes", 120, 10),
            ("Armar el informe del mes por vehículo", 1, "mes", 180, 10)]),
    dict(f="Ficha_TuHospedaje.pdf", n="TuHospedaje", c="#1D5FA8", ej="un hotel u hostería de 20 habitaciones con 150 reservas al mes",
         plan=("Hotel / Hostería", 33.99), citas=None, est=[E_HORARIO, E_ADMIN, E_SUELDO],
         t=[("Registrar reservas y datos del huésped", 150, "reservas", 8, 2), ("Check-in y check-out", 150, "reservas", 5, 2),
            ("Responder si hay disponibilidad", 300, "consultas", 3, 0.5), ("Cuadre de caja y cuentas del día", 26, "días", 30, 5)]),
    dict(f="Ficha_TuAcademia.pdf", n="TuAcademia", c="#E1292F", ej="una academia de baile, música o natación con 120 alumnos",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Cobrar y recordar mensualidades", 120, "alumnos", 5, 1), ("Tomar asistencia de cada clase", 60, "clases", 10, 2),
            ("Comunicados a alumnos y padres", 1, "mes", 240, 30), ("Matrículas de alumnos nuevos", 20, "matrículas", 20, 5)]),
    dict(f="Ficha_TuVocalia_Ligas.pdf", n="TuVocalía Ligas", c="#0E9AA7", ej="una liga barrial con 16 equipos y 32 partidos al mes",
         plan=("Profesional", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Pasar actas de papel y resultados", 32, "partidos", 20, 3), ("Tabla, goleadores y sanciones a mano", 4, "fechas", 180, 0),
            ("Contestar por WhatsApp tabla y programación", 80, "consultas", 3, 0.5), ("Cobros de arbitrajes, multas e inscripciones", 1, "mes", 180, 30)]),
    dict(f="Ficha_TuVocalia_Escuelas.pdf", n="TuVocalía Escuelas", c="#1F8A4C", ej="una escuela deportiva con 150 alumnos en 30 grupos",
         plan=("Escuela Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Cobrar y recordar pensiones", 150, "alumnos", 5, 1), ("Tomar asistencia de cada entrenamiento", 129, "entrenamientos", 8, 2),
            ("Comunicados a los padres", 1, "mes", 240, 30), ("Evaluaciones y reportes de alumnos", 1, "mes", 180, 60)]),
    dict(f="Ficha_TuVocalia_Federaciones.pdf", n="TuVocalía Federaciones", c="#6A2C91", ej="una federación o red con 10 ligas afiliadas",
         plan=None, citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Juntar resultados y tablas de cada liga", 10, "ligas", 120, 12), ("Credenciales y pases de jugadores", 50, "trámites", 15, 3),
            ("Informes para dirigentes y asambleas", 1, "mes", 360, 60)]),
    dict(f="Ficha_TuGym.pdf", n="TuGym", c="#E4572E", ej="un gimnasio con 200 socios y 150 entradas al día",
         plan=("Completo", 25.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Registrar la entrada de cada socio", 3900, "entradas", 0.33, 0), ("Controlar membresías vencidas y cobros", 200, "socios", 3, 0.5),
            ("Recordar renovaciones", 40, "renovaciones", 3, 0), ("Cierre de caja del día", 26, "días", 20, 5)]),
    dict(f="Ficha_TuConsultorio.pdf", n="TuConsultorio", c="#1B998B", ej="un consultorio con 15 pacientes al día",
         plan=("Completo", 25.00), citas=(390, 0.10, 25), est=[E_CITAS, E_ADMIN, E_SUELDO],
         t=[("Agendar citas por llamada o WhatsApp", 390, "citas", 3, 1), ("Confirmar y recordar citas a mano", 390, "citas", 1.5, 0),
            ("Buscar y llenar la historia clínica", 390, "citas", 4, 2), ("Cobros y cierre de caja", 26, "días", 20, 5)]),
    dict(f="Ficha_TuCondominio.pdf", n="TuCondominio", c="#5C6BC0", ej="un conjunto de 80 casas o departamentos",
         plan=("31 a 80 unidades", 35.00), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Cobrar y recordar alícuotas", 80, "unidades", 5, 1), ("Registrar pagos y estados de cuenta", 80, "unidades", 3, 0.5),
            ("Reservas de áreas comunes", 20, "reservas", 5, 1), ("Registro de visitas en portería", 300, "visitas", 1, 0.3),
            ("Comunicados y actas de asamblea", 1, "mes", 420, 90)]),
    dict(f="Ficha_TuDron.pdf", n="TuDron", c="#E97555", ej="un operador con 3 drones y 30 vuelos al mes",
         plan=("TuDron", 12.99), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Llenar la bitácora de cada vuelo", 30, "vuelos", 10, 2), ("Control de baterías y mantenimiento", 1, "mes", 120, 20),
            ("Informes de vuelo para clientes", 6, "informes", 45, 10)]),
    dict(f="Ficha_TuBroadcast.pdf", n="TuBroadcast", c="#B3261E", ej="un equipo que transmite 8 partidos o eventos al mes",
         plan=("Completo", 9.99), citas=None, est=[E_ADMIN, E_SUELDO],
         t=[("Armar y probar la transmisión", 8, "eventos", 45, 10), ("Configurar destino y calidad en cada equipo", 8, "eventos", 15, 2),
            ("Bajar y entregar la grabación", 8, "eventos", 20, 5)]),
    dict(f="Ficha_WhatsApp_Tukan.pdf", n="WhatsApp Tukán", c="#F28C28", ej="un negocio que recibe 40 chats al día",
         plan=("Todo incluido", 15.00), citas=None, est=[E_HORARIO, E_ADMIN, E_SUELDO],
         t=[("Contestar lo mismo de siempre (precios, horario, ubicación)", 624, "chats", 3, 0), ("Pasar cada chat a la persona correcta", 1040, "chats", 1, 0),
            ("Seguimiento a clientes que no respondieron", 26, "días", 40, 10)]),
]


def calcular(p):
    filas = []
    for que, cant, uni, antes, con in p["t"]:
        ha, hc = cant * antes / 60, cant * con / 60
        filas.append(dict(que=que, cant=cant, uni=uni, antes=antes, con=con, ha=ha, hc=hc, h=ha - hc))
    horas = sum(x["h"] for x in filas)
    valor = horas * HORA
    plata = 0.0
    if p["citas"]:
        n, falta, ticket = p["citas"]
        plata = n * falta * BAJA_INASISTENCIA * ticket
    veces = (valor + plata) / p["plan"][1] if p["plan"] else None
    return filas, horas, valor, plata, veces


def num(x, d=0):
    s = f"{x:,.{d}f}"
    return s.replace(",", "X").replace(".", ",").replace("X", ".")


def mins(m):
    return num(m, 0 if float(m).is_integer() else 1) + " min"


def barras(filas, color):
    # gráfico de barras horizontal: horas al mes antes (gris) y con el programa (color), por tarea
    mx = max(x["ha"] for x in filas) or 1
    W, lab, alto, gap = 527, 232, 18, 16
    H = len(filas) * (alto * 2 + gap) + 22
    s = [f'<svg viewBox="0 0 {W} {H}" width="{W}" height="{H}" xmlns="http://www.w3.org/2000/svg" font-family="DM Sans">']
    largo = W - lab - 60
    y = 4
    for x in filas:
        nombre = html.escape(x["que"] if len(x["que"]) <= 46 else x["que"][:44] + "…")
        s.append(f'<text x="0" y="{y + alto + 4}" font-size="9" fill="#1F2937">{nombre}</text>')
        wa = max(2, largo * x["ha"] / mx); wc = max(2, largo * x["hc"] / mx) if x["hc"] > 0 else 2
        s.append(f'<rect x="{lab}" y="{y}" width="{wa:.1f}" height="{alto}" rx="3" fill="#CBD5E1"/>')
        s.append(f'<text x="{lab + wa + 5:.1f}" y="{y + 11}" font-size="8" fill="#475569">{num(x["ha"], 1)} h</text>')
        s.append(f'<rect x="{lab}" y="{y + alto + 1}" width="{wc:.1f}" height="{alto}" rx="3" fill="{color}"/>')
        s.append(f'<text x="{lab + wc + 5:.1f}" y="{y + alto + 12}" font-size="8" font-weight="700" fill="{color}">{num(x["hc"], 1)} h</text>')
        y += alto * 2 + gap
    s.append(f'<rect x="{lab}" y="{y + 2}" width="9" height="9" rx="2" fill="#CBD5E1"/><text x="{lab + 13}" y="{y + 10}" font-size="8" fill="#475569">Antes (a mano)</text>')
    s.append(f'<rect x="{lab + 95}" y="{y + 2}" width="9" height="9" rx="2" fill="{color}"/><text x="{lab + 108}" y="{y + 10}" font-size="8" fill="#475569">Con el programa</text>')
    s.append("</svg>")
    return "".join(s)


def hoja(p):
    filas, horas, valor, plata, veces = calcular(p)
    c = p["c"]
    n = html.escape(p["n"])
    dias = horas / 8
    tiles = [(num(horas), "horas al mes", f"que dejas de gastar en tareas repetidas (≈ {num(dias)} días de 8 horas)"),
             ("$" + num(valor), "al mes en tiempo", f"lo que valen esas horas a ${num(HORA, 2)} la hora (sueldo básico 2026)")]
    if plata:
        tiles.append(("+$" + num(plata), "al mes en citas", "que ya no se pierden: los recordatorios bajan las inasistencias"))
    if veces:
        tiles.append((num(veces) + " veces", "lo que pagas", f"frente al plan {html.escape(p['plan'][0])} de ${num(p['plan'][1], 2)} + IVA al mes"))
    else:
        tiles.append(("A medida", "según tu red", "el plan de federaciones se cotiza; el ahorro crece con cada liga"))
    t_html = "".join(f'<div class="tile"><div class="big">{a}</div><div class="lbl">{b}</div><div class="sub">{d}</div></div>' for a, b, d in tiles)
    tabla = "".join(
        f'<tr><td>{html.escape(x["que"])}</td><td class="r">{num(x["cant"])} {html.escape(x["uni"])}</td><td class="r">{mins(x["antes"])}</td>'
        f'<td class="r">{mins(x["con"])}</td><td class="r b">{num(x["h"], 1)} h</td></tr>' for x in filas)
    tabla += f'<tr class="tot"><td colspan="4">Total de horas que ahorras al mes</td><td class="r">{num(horas, 1)} h</td></tr>'
    est = "".join(f'<div class="est"><div class="eb">{html.escape(a)}</div><div class="et">{html.escape(b)}</div></div>' for a, b, _ in p["est"])
    fuentes = " · ".join(html.escape(f) for _, _, f in p["est"])
    extra_citas = ""
    if p["citas"]:
        nn, falta, ticket = p["citas"]
        extra_citas = (f" Dinero recuperado: {num(nn)} citas al mes × {num(falta * 100)} % que no llegan sin recordatorio × 29 % menos con recordatorios automáticos"
                       f" × ${num(ticket)} por cita.")
    return f"""
<section class="pag">
  <div class="banda" style="background:{c}"><span>{n}</span><span class="d">Lo que ganas</span></div>
  <div class="cuerpo">
    <div class="kicker" style="color:{c}">ESTUDIO DE AHORRO</div>
    <h1>Cuánto tiempo y dinero te ahorra {n}</h1>
    <p class="ej">Ejemplo calculado para {html.escape(p['ej'])}.</p>
    <div class="tiles">{t_html}</div>
    <h2>Horas al mes en cada tarea: antes y con {n}</h2>
    <div class="graf">{barras(filas, c)}</div>
    <table>
      <tr><th>Tarea</th><th class="r">Cuántas al mes</th><th class="r">Antes</th><th class="r">Con {n}</th><th class="r">Ahorras</th></tr>
      {tabla}
    </table>
    <div class="anio" style="background:{c}">
      <div><div class="ab">{num(horas * 12)} horas</div><div class="al">al año que vuelves a tener para atender, vender o descansar</div></div>
      <div><div class="ab">${num((valor + plata) * 12)}</div><div class="al">al año entre tiempo{' y citas recuperadas' if plata else ''}</div></div>
      <div><div class="ab">{num(horas * 12 / 8)} días</div><div class="al">de trabajo de 8 horas que te ahorras en el año</div></div>
    </div>
    <h2>Lo que dicen los estudios</h2>
    <div class="ests" style="--c:{c}">{est}</div>
    <div class="nota"><b>Cómo lo calculamos.</b> Horas = cuántas veces al mes × (minutos antes − minutos con el programa) ÷ 60.
      El tiempo se valora a ${num(HORA, 2)} la hora: un empleado con sueldo básico de $482 cuesta $656 al mes con décimos, IESS y fondo
      de reserva, ÷ 160 horas.{extra_citas} Es una estimación para un negocio típico; tus números pueden ser mayores o menores.
      En la demo de 3 días lo puedes medir con tus propios datos.<br><span class="fu">Fuentes: {fuentes}.</span></div>
  </div>
  <div class="pie" style="background:{c}">Tukán Software · WhatsApp 098 366 2181 · tukansoftware.com</div>
</section>"""


CSS = """
@page { size: 594.96pt 841.92pt; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; font-family: 'DM Sans', sans-serif; color: #1F2937; }
.pag { width: 594.96pt; height: 841.92pt; position: relative; page-break-after: always; overflow: hidden; }
.banda { height: 44pt; color: #fff; display: flex; justify-content: space-between; align-items: center; padding: 0 34pt;
  font-weight: 700; font-size: 15pt; }
.banda .d { font-weight: 500; font-size: 10pt; opacity: .9; }
.cuerpo { padding: 16pt 34pt 0 34pt; }
.kicker { font-size: 8pt; font-weight: 700; letter-spacing: 1.4pt; }
h1 { font-size: 20pt; margin: 3pt 0 2pt 0; line-height: 1.15; }
.ej { margin: 0 0 10pt 0; font-size: 9.5pt; color: #475569; }
.tiles { display: flex; gap: 8pt; margin-bottom: 12pt; }
.tile { flex: 1; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 9pt; padding: 9pt 9pt 8pt 9pt; }
.tile .big { font-size: 19pt; font-weight: 700; line-height: 1.05; }
.tile .lbl { font-size: 9pt; font-weight: 700; margin-top: 2pt; }
.tile .sub { font-size: 7.4pt; color: #64748B; margin-top: 3pt; line-height: 1.3; }
h2 { font-size: 11pt; margin: 4pt 0 6pt 0; }
.graf { margin-bottom: 8pt; }
table { width: 100%; border-collapse: collapse; font-size: 8.4pt; margin-bottom: 12pt; }
th { text-align: left; font-size: 7.6pt; color: #64748B; font-weight: 700; border-bottom: 1px solid #E2E8F0; padding: 3pt 4pt; }
td { padding: 3.4pt 4pt; border-bottom: 1px solid #F1F5F9; }
.r { text-align: right; white-space: nowrap; } .b { font-weight: 700; }
tr.tot td { font-weight: 700; border-bottom: none; background: #F8FAFC; }
.anio { display: flex; gap: 10pt; color: #fff; border-radius: 10pt; padding: 11pt 14pt; margin-bottom: 12pt; }
.anio > div { flex: 1; }
.ab { font-size: 18pt; font-weight: 700; line-height: 1.05; }
.al { font-size: 8pt; opacity: .92; line-height: 1.3; margin-top: 2pt; }
.ests { display: flex; gap: 8pt; margin-bottom: 10pt; }
.est { flex: 1; border-left: 3pt solid var(--c); padding: 2pt 0 2pt 8pt; }
.eb { font-size: 17pt; font-weight: 700; color: var(--c); line-height: 1.05; }
.et { font-size: 8pt; color: #334155; line-height: 1.3; margin-top: 2pt; }
.nota { font-size: 7.3pt; color: #475569; line-height: 1.4; background: #F8FAFC; border-radius: 7pt; padding: 7pt 9pt; }
.nota .fu { color: #94A3B8; }
.pie { position: absolute; bottom: 0; left: 0; right: 0; height: 24pt; color: #fff; font-size: 8pt; display: flex;
  align-items: center; justify-content: center; }
"""
def pdf_de(paginas):
    doc = "<!doctype html><html><head><meta charset='utf-8'><style>" + CSS + "</style></head><body>" + "".join(paginas) + "</body></html>"
    return HTML(string=doc).write_pdf()


def poner(p):
    ruta = os.path.join(CARPETA, p["f"])
    nueva = PdfReader(io.BytesIO(pdf_de([hoja(p)])))
    if len(nueva.pages) != 1:
        raise SystemExit(f"{p['f']}: la hoja de ahorro salió de {len(nueva.pages)} páginas (debe ser 1)")
    r = PdfReader(ruta)
    meta = dict(r.metadata or {})
    w = PdfWriter(clone_from=r)
    if meta.get(MARCA) and len(w.pages) > 2:
        while len(w.pages) > 2:   # quita la hoja de ahorro anterior
            w.remove_page(len(w.pages) - 1)
    w.add_page(nueva.pages[0])
    w.add_metadata({MARCA: VERSION})
    tmp = ruta + ".tmp"
    with open(tmp, "wb") as f:
        w.write(f)
    os.replace(tmp, ruta)
    _, horas, valor, plata, veces = calcular(p)
    return f"{num(horas)} h/mes, ${num(valor)} en tiempo" + (f" + ${num(plata)} en citas" if plata else "") + (f", {num(veces)} veces el plan" if veces else "")


def main():
    if "--hoja" in sys.argv:
        salida = sys.argv[sys.argv.index("--hoja") + 1]
        with open(salida, "wb") as f:
            f.write(pdf_de([hoja(p) for p in P]))
        print("Hojas de ahorro juntas en", salida)
        return
    filtro = [a for a in sys.argv[1:] if not a.startswith("--")]
    for p in P:
        if filtro and not any(x.lower() in p["f"].lower() for x in filtro):
            continue
        print(f"  {p['f']}: {poner(p)}")


if __name__ == "__main__":
    main()
