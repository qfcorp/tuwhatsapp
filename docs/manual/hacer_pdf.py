"""Manual de WhatsApp Tukán (PDF A4), a partir de manual.html (que se edita a mano o con ../integrar_manual.py).
Uso: python3 hacer_pdf.py   ->  ../Manual_WhatsApp_Tukan.pdf"""
import os
from playwright.sync_api import sync_playwright
D = os.path.dirname(os.path.abspath(__file__))
out = os.path.join(os.path.dirname(D), 'Manual_WhatsApp_Tukan.pdf')
with sync_playwright() as pw:
    b = pw.chromium.launch(); pg = b.new_page()
    pg.goto('file://' + D + '/manual.html'); pg.wait_for_load_state('networkidle'); pg.evaluate('document.fonts.ready')
    pg.pdf(path=out, format='A4', print_background=True, prefer_css_page_size=True, display_header_footer=True, header_template='<span></span>',
           footer_template='<div style="font-size:8px;color:#5A6170;width:100%;text-align:center">WhatsApp Tukán · Manual · página <span class="pageNumber"></span> de <span class="totalPages"></span></div>',
           margin={'top': '16mm', 'bottom': '18mm', 'left': '15mm', 'right': '15mm'})
    b.close()
print('listo', out)
