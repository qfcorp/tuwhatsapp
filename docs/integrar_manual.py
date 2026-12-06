"""Agrega docs/nuevo/<modulo>.md como capitulos nuevos al final de manual/manual.html y regenera el PDF.
Idempotente: cada capitulo va entre <!-- nuevo:modulo --> y <!-- /nuevo:modulo -->; al repetir se reemplaza, no se duplica.
Uso: python3 integrar_manual.py [--sin-pdf]"""
import os, re, sys, html, glob, subprocess
D = os.path.dirname(os.path.abspath(__file__))
MAN = os.path.join(D, 'manual', 'manual.html')
ORDEN = ['diagnostico', 'api_mcp', 'formularios', 'pasos_avanzados', 'transcripcion', 'webhooks_salientes', 'avisos_tukan', 'voz', 'resenas', 'redes', 'equipo_marketing', 'recarga_ia']
CSS = """  /* nuevo-css */
  pre { background: #14213D; color: #F7F7F4; padding: 9px 12px; border-radius: 6px; font-size: 8.8pt; line-height: 1.4; white-space: pre-wrap; word-break: break-word; page-break-inside: avoid; margin: 6px 0 12px; }
  code { background: #F1EFE8; border-radius: 3px; padding: 0 4px; font-size: 9.4pt; }
  pre code { background: none; padding: 0; }
  /* /nuevo-css */
"""

def inline(t):
    t = html.escape(t, quote=False)
    t = re.sub(r'`([^`]+)`', r'<code>\1</code>', t)
    t = re.sub(r'\*\*([^*]+)\*\*', r'<b>\1</b>', t)
    t = re.sub(r'(?<![\w*])\*([^*\s][^*]*)\*(?!\w)', r'<i>\1</i>', t)
    t = re.sub(r'\[([^\]]+)\]\(([^)]+)\)', r'<a href="\2">\1</a>', t)
    return t

def md_a_html(md):
    L = md.replace('\r', '').split('\n'); out = []; i = 0; titulo = None
    while i < len(L):
        l = L[i]; s = l.strip()
        if not s: i += 1; continue
        if s.startswith('```'):
            i += 1; cod = []
            while i < len(L) and not L[i].strip().startswith('```'): cod.append(L[i]); i += 1
            i += 1; out.append('<pre><code>' + html.escape('\n'.join(cod)) + '</code></pre>'); continue
        m = re.match(r'(#{1,4})\s+(.*)', s)
        if m:
            n = len(m.group(1))
            if n == 1 and titulo is None: titulo = m.group(2).strip()
            else: out.append('<h3>%s</h3>' % inline(m.group(2)) if n <= 3 else '<p><b>%s</b></p>' % inline(m.group(2)))
            i += 1; continue
        if s.startswith('|'):
            filas = []
            while i < len(L) and L[i].strip().startswith('|'):
                filas.append([c.strip() for c in L[i].strip().strip('|').split('|')]); i += 1
            filas = [f for f in filas if not all(re.fullmatch(r':?-{2,}:?', c) for c in f)]
            if filas:
                h = '<table><tr>' + ''.join('<th>%s</th>' % inline(c) for c in filas[0]) + '</tr>'
                for f in filas[1:]: h += '<tr>' + ''.join('<td>%s</td>' % inline(c) for c in f) + '</tr>'
                out.append(h + '</table>')
            continue
        if re.match(r'([-*+]|\d+[.)])\s+', s):
            orden = bool(re.match(r'\d', s)); items = []
            while i < len(L) and re.match(r'\s*([-*+]|\d+[.)])\s+', L[i]):
                items.append(re.sub(r'^\s*([-*+]|\d+[.)])\s+', '', L[i])); i += 1
                while i < len(L) and L[i].strip() and L[i].startswith('  ') and not re.match(r'\s*([-*+]|\d+[.)])\s+', L[i]):
                    items[-1] += ' ' + L[i].strip(); i += 1
            tag = 'ol' if orden else 'ul'
            out.append('<%s>%s</%s>' % (tag, ''.join('<li>%s</li>' % inline(x) for x in items), tag)); continue
        if s.startswith('>'):
            q = []
            while i < len(L) and L[i].strip().startswith('>'): q.append(L[i].strip().lstrip('>').strip()); i += 1
            out.append('<div class="caja">%s</div>' % inline(' '.join(q))); continue
        p = []
        while i < len(L) and L[i].strip() and not re.match(r'(#{1,4}\s|```|\||>|([-*+]|\d+[.)])\s)', L[i].strip()):
            p.append(L[i].strip()); i += 1
        out.append('<p>%s</p>' % inline(' '.join(p)))
    return titulo, '\n  '.join(out)

def main():
    h = open(MAN, encoding='utf-8').read()
    # 1) quitar lo agregado antes (capitulos e indice)
    h = re.sub(r'\n?<!-- nuevo:([\w-]+) -->.*?<!-- /nuevo:\1 -->\n?', '', h, flags=re.S)
    h = re.sub(r'\s*</body>', '\n\n</body>', h)
    h = re.sub(r'[ \t]*<li><!-- nuevo-ind -->.*?</li>\n?', '', h)
    # 2) CSS una sola vez
    if '/* nuevo-css */' not in h: h = h.replace('</style>', CSS + '</style>', 1)
    # 3) numero siguiente
    nums = [int(n) for n in re.findall(r'<h2>\s*(\d+)\.', h)]; n = max(nums) if nums else 0
    arch = [f for f in glob.glob(os.path.join(D, 'nuevo', '*.md')) if os.path.basename(f).upper() not in ('LEEME.MD', 'README.MD')]
    clave = lambda f: (ORDEN.index(os.path.basename(f)[:-3]) if os.path.basename(f)[:-3] in ORDEN else 99, f)
    caps = []; idx = []
    for f in sorted(arch, key=clave):
        mod = os.path.basename(f)[:-3]; md = open(f, encoding='utf-8').read()
        if not md.strip(): print('vacio, se salta:', mod); continue
        tit, cuerpo = md_a_html(md)
        tit = tit or mod.replace('_', ' ').capitalize(); n += 1
        caps.append('<!-- nuevo:%s -->\n<section class="capitulo" id="c%s">\n  <h2>%d. %s <span class="nuevo">NUEVO</span></h2>\n  %s\n</section>\n<!-- /nuevo:%s -->\n'
                    % (mod, mod, n, inline(tit), cuerpo, mod))
        idx.append('    <li><!-- nuevo-ind -->%s <span class="nuevo">NUEVO</span></li>\n' % inline(tit))
        print('capitulo %d: %s' % (n, tit))
    if idx: h = h.replace('  </ol>\n  <div class="caja azul">\n    <b>Lo de siempre', ''.join(idx) + '  </ol>\n  <div class="caja azul">\n    <b>Lo de siempre', 1) if '<li><!-- nuevo-ind' not in h else h
    if idx and '<!-- nuevo-ind -->' not in h:  # por si el texto del cuadro cambio: poner al final del indice
        h = re.sub(r'(<ol class="indice">.*?)(</ol>)', lambda m: m.group(1) + ''.join(idx) + m.group(2), h, count=1, flags=re.S)
    h = h.replace('</body>', ''.join(caps) + '\n</body>', 1) if caps else h
    open(MAN, 'w', encoding='utf-8').write(h)
    if '--sin-pdf' not in sys.argv:
        subprocess.check_call([sys.executable, os.path.join(D, 'manual', 'hacer_pdf.py')])

main()
