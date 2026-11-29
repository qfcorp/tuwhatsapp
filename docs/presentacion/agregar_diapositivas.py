"""Agrega a presentacion.html una diapositiva por modulo nuevo y una de comparacion "Nosotros vs Kapso", y regenera el PDF.
Datos: docs/nuevo/diapositivas.json (ver docs/nuevo/LEEME.md). Idempotente: lo agregado va entre <!-- nuevo-diapos --> y <!-- /nuevo-diapos -->.
Uso: python3 agregar_diapositivas.py [--json otro.json] [--sin-pdf]"""
import os, re, sys, json, html, subprocess
D = os.path.dirname(os.path.abspath(__file__))
HTML = os.path.join(D, 'presentacion.html')
JSON = os.path.join(os.path.dirname(os.path.dirname(D)), 'docs', 'nuevo', 'diapositivas.json')
if '--json' in sys.argv: JSON = sys.argv[sys.argv.index('--json') + 1]
E_ = lambda t: html.escape(str(t), quote=False)
CSS = """/* nuevo-css */
.comp { width: 100%; border-collapse: collapse; margin-top: 30px; font-size: 25px; }
.comp th { background: var(--marino); color: #fff; text-align: left; padding: 12px 20px; font-family: "Space Grotesk"; font-size: 26px; }
.comp th.nos { background: var(--naranja); }
.comp td { padding: 9px 20px; border-bottom: 1px solid #DDE1EA; }
.comp td.si { color: #1B8A4B; font-weight: 700; text-align: center; }
.comp td.kap { text-align: center; color: var(--suave); }
.comp th.c { text-align: center; }
ul.puntos.cortos { font-size: 34px; }
/* /nuevo-css */
"""
FILAS = ['WhatsApp Flows', 'API y MCP para Claude', 'Diagnóstico de entregas', 'Webhooks salientes', 'Transcripción de audios',
         'Pasos de chatbot con web e IA', 'Llamadas', 'Sandbox', 'Cobro con Plux', 'Cotización PDF', 'Apps en tiendas', 'Plan todo incluido $20']
PIE = '<div class="pie"><span>WhatsApp Tukán · Tukán Software</span><span>whatsapp.tukanec.com</span></div><div class="franja"></div>'

def diapo_modulo(m, k):
    oscura = ' oscura' if k % 2 == 0 else ''
    pts = ''.join('<li>%s</li>' % E_(p) for p in m.get('puntos', [])[:4])
    return ('<!-- nuevo:%s -->\n<section class="diapo%s">\n<div class="etiqueta">%s</div><h2>%s</h2>\n<ul class="puntos cortos">%s</ul>\n%s\n</section>\n<!-- /nuevo:%s -->\n'
            % (m['id'], oscura, E_(m.get('etiqueta', 'Novedad')), E_(m['titulo']), pts, PIE, m['id']))

def diapo_comparacion(cfg):
    filas = cfg.get('filas') or [{'funcion': f} for f in FILAS]
    tr = ''
    for f in filas:
        nos = f.get('nosotros', 'Sí'); kap = f.get('kapso', '—')
        tr += '<tr><td>%s</td><td class="si">%s</td><td class="kap">%s</td></tr>' % (E_(f['funcion']), ('✓' if nos in ('Sí', 'si', True) else E_(nos)), E_(kap))
    return ('<!-- nuevo:comparacion -->\n<section class="diapo">\n<div class="etiqueta">Comparación</div><h2>Nosotros <em>vs</em> Kapso</h2>\n'
            '<table class="comp"><tr><th>Función</th><th class="nos c">Tukán</th><th class="c">Kapso</th></tr>%s</table>\n%s\n</section>\n<!-- /nuevo:comparacion -->\n' % (tr, PIE))

def main():
    h = open(HTML, encoding='utf-8').read()
    h = re.sub(r'<!-- nuevo:([\w-]+) -->.*?<!-- /nuevo:\1 -->\n?', '', h, flags=re.S)
    h = re.sub(r'<!-- nuevo-diapos -->\n?|<!-- /nuevo-diapos -->\n?', '', h)
    if '/* nuevo-css */' not in h: h = h.replace('</style>', CSS + '\n</style>', 1)
    datos = json.load(open(JSON, encoding='utf-8')) if os.path.exists(JSON) else {}
    mods = datos.get('modulos', []); bloque = '<!-- nuevo-diapos -->\n'
    for k, m in enumerate(mods): bloque += diapo_modulo(m, k)
    if datos.get('comparacion', True) is not False: bloque += diapo_comparacion(datos.get('comparacion') if isinstance(datos.get('comparacion'), dict) else {})
    bloque += '<!-- /nuevo-diapos -->\n'
    marca = '<section class="diapo oscura cierre">'
    assert marca in h, 'no encuentro la diapositiva de cierre'
    h = h.replace(marca, bloque + marca, 1)
    open(HTML, 'w', encoding='utf-8').write(h)
    print('diapositivas nuevas:', len(mods) + 1)
    if '--sin-pdf' not in sys.argv: subprocess.check_call([sys.executable, os.path.join(D, 'hacer_pdf.py')])
main()
