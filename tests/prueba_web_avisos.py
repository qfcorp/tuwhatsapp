"""Avisos de Tukán en WhatsApp Tukán con un navegador de verdad (Playwright/Chromium). Lo llama tests/prueba_web_avisos.sh, que deja corriendo
el Panel Tukán Central de prueba y WhatsApp Tukán. Variables: BASE, PC (origen del Panel de prueba), DB, DBU, DBP, AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID.
Sale con código 1 si algo falla o si el navegador ve errores de JavaScript."""
import hashlib, json, os, signal, sqlite3, subprocess, sys, time
from playwright.sync_api import sync_playwright

BASE, DB, DBU, DBP, PANEL = os.environ['BASE'], os.environ['DB'], os.environ['DBU'], os.environ['DBP'], os.environ['PC']
AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID = os.environ['AVISOS_DIR'], os.environ['SALIDA'], os.environ['CENTRAL_DB'], int(os.environ['CENTRAL_PID'])
ENV = dict(os.environ, PGPASSWORD=os.environ.get('PGPASSWORD', 'prueba'))
URGENTE, PROMO, NOVEDAD, RECORDATORIO = 'Urgente: mantenimiento esta noche', 'Promo solo para el cliente ' + os.environ['EMP_ANA'], 'Nuevo: **facturas** al exterior', 'Recuerda renovar tu plan'
EMP = os.environ['EMP_ANA']
ok, fallas = 0, []


def check(nombre, esperado, real):
    global ok
    if esperado == real:
        ok += 1
        print(f'  OK    {nombre}')
    else:
        fallas.append(nombre)
        print(f'  FALLA {nombre} — esperado {esperado!r}, salió {real!r}')


def sql(q):
    return subprocess.run(['psql', '-h', '127.0.0.1', '-p', DBP, '-U', DBU, '-d', DB, '-tAc', q], env=ENV, capture_output=True, text=True).stdout.strip()


def estado_admin(negocio, usuario):
    uid = sql(f"SELECT id FROM usuarios WHERE correo = '{usuario}'")
    return os.path.join(AVISOS_DIR, 'admin_' + hashlib.sha256(f'{negocio}|{uid}'.encode()).hexdigest()[:24] + '.json')


def otro_dia(negocio, usuario):
    """Simula que pasó un día: la ventana de hoy ya no cuenta (el programa guarda el día en el archivo de ese administrador)."""
    f = estado_admin(negocio, usuario)
    d = json.load(open(f))
    d['dia'] = '2000-01-01'
    json.dump(d, open(f, 'w'))


errores = []


def nueva(nav, ancho=1100, **kw):
    ctx = nav.new_context(viewport={'width': ancho, 'height': 800}, locale='es-EC', **kw)
    ctx.route('https://tukansoftware.com/**', lambda r: r.fulfill(status=200, content_type='text/html', body='<p>destino de prueba</p>'))
    pg = ctx.new_page()
    pg.on('console', lambda m: errores.append(f'{pg.url}: {m.text}') if m.type == 'error' else None)
    pg.on('pageerror', lambda e: errores.append(f'{pg.url}: {e}'))
    return ctx, pg


def entrar(pg, correo, clave):
    pg.goto(f'{BASE}/')
    pg.fill('input[name=correo]', correo)
    pg.fill('input[name=clave]', clave)
    pg.click('form button.tk-boton:not([type=button])')
    pg.wait_for_load_state('networkidle')


def sin_avisos(pg):
    pg.wait_for_timeout(900)
    return [pg.locator('#tkav-raiz').count(), pg.locator('.tkav-campana').count(), pg.locator('.tkav-modal').count()]


os.makedirs(SALIDA, exist_ok=True)
CLAVE = 'ClavePrueba2026'
with sync_playwright() as p:
    nav = p.chromium.launch()

    print('== La dueña (administradora de «Peluquería Ana»)')
    ctx, pg = nueva(nav)
    entrar(pg, 'dueno@prueba.ec', CLAVE)
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Al entrar sale UNA ventana: la urgente', URGENTE, pg.inner_text('.tkav-modal h2'))
    check('La urgente no tiene ✕ ni «No mostrar más», solo «Entendido»', [0, 0, 'Entendido'], [pg.locator('.tkav-x').count(), pg.locator('.tkav-sec').count(), pg.locator('.tkav-pie button').first.inner_text()])
    check('El texto con **negrita** se dibuja con <b>', 'no habrá servicio', pg.locator('.tkav-modal .tkav-texto b').inner_text())
    check('La campanita está en la barra de arriba, junto al nombre', True, pg.locator('.tk-usuario .tkav-campana').count() == 1)
    pg.keyboard.press('Escape')
    pg.mouse.click(5, 5)
    pg.wait_for_timeout(300)
    check('Escape y clic afuera NO cierran la urgente', 1, pg.locator('.tkav-modal').count())
    pg.screenshot(path=os.path.join(SALIDA, 'tuwhatsapp_ventana_urgente.png'))
    pg.reload()
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Si recarga sin leerla, la urgente vuelve a salir', URGENTE, pg.inner_text('.tkav-modal h2'))
    pg.click('.tkav-pie button')
    pg.wait_for_timeout(300)
    check('«Entendido» la cierra', 0, pg.locator('.tkav-modal').count())
    pg.goto(f'{BASE}/?r=contactos')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    pg.wait_for_timeout(500)
    check('Cambiar de pantalla el mismo día: ninguna otra ventana (una por día)', 0, pg.locator('.tkav-modal').count())
    check('El recordatorio sale como franja arriba, sin molestar', True, RECORDATORIO in pg.inner_text('.tkav-franja'))
    check('La franja trae su botón con el enlace del programa', '/?r=mi_plan', pg.locator('.tkav-franja a').get_attribute('href'))
    check('La campanita cuenta los avisos sin leer (3: la urgente ya se leyó)', '3', pg.inner_text('.tkav-n'))
    pg.screenshot(path=os.path.join(SALIDA, 'tuwhatsapp_franja_y_campana.png'))
    pg.click('.tkav-campana')
    titulos = pg.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La lista de la campanita trae los 4 avisos que le tocan', sorted([URGENTE, PROMO, NOVEDAD, RECORDATORIO]), sorted(titulos))
    check('El aviso de OTRO cliente no sale', False, 'Aviso de otro cliente' in titulos)
    pg.screenshot(path=os.path.join(SALIDA, 'tuwhatsapp_campana_abierta.png'))
    pg.keyboard.press('Escape')
    check('Los textos de la pantalla están en español', 'Avisos', pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0])
    pg.goto(f'{BASE}/?r=inicio&lang=en')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    en = pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0]
    check('En inglés la campanita se traduce (tukan_tr con el diccionario de WhatsApp Tukán)', True, en != 'Avisos' and en != '')
    pg.click('.tkav-campana')
    check('…y «Marcar todo como leído» sale «Mark all as read»', True, pg.locator('.tkav-link', has_text='Mark all as read').count() == 1)
    pg.goto(f'{BASE}/?r=inicio&lang=es')

    print('-- Otros días (una ventana por día)')
    visto = []
    for dia in range(1, 5):
        otro_dia(EMP, 'dueno@prueba.ec')
        pg.reload()
        pg.wait_for_timeout(1200)
        if pg.locator('.tkav-modal').count():
            visto.append(pg.inner_text('.tkav-modal h2'))
            if visto[-1] == PROMO:
                check('Ventana normal: trae «Entendido» y «No mostrar más»', True, pg.locator('.tkav-sec').count() == 1)
                pg.click('.tkav-sec')
            else:
                with ctx.expect_page() as nueva_pag:
                    pg.click('.tkav-modal a.tkav-boton')
                nueva_pag.value.close()
                pg.click('.tkav-pie button')
            pg.wait_for_timeout(300)
        check(f'Día {dia + 1}: como máximo una ventana', True, pg.locator('.tkav-modal').count() <= 1)
    check('Salieron una por día, de la más nueva a la más vieja: la promo del cliente y la novedad (la del otro cliente nunca)', [PROMO, NOVEDAD], visto)

    print('== Otro administrador de la misma cuenta')
    ctx2, pa = nueva(nav)
    entrar(pa, 'otro@prueba.ec', CLAVE)
    pa.wait_for_selector('.tkav-modal', timeout=8000)
    check('Cada administrador lleva su propia cuenta: a él también le sale la urgente', URGENTE, pa.inner_text('.tkav-modal h2'))
    pa.click('.tkav-pie button')

    print('== Quién NO los ve')
    ctx3, po = nueva(nav)
    entrar(po, 'agente@prueba.ec', CLAVE)
    check('El agente (no administrador) no ve campanita ni ventana ni nada', [0, 0, 0], sin_avisos(po))
    r = po.request.get(f'{BASE}/?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'}).json()
    check('…y si pide la lista a mano le contestan vacío', [True, False, [], None], [r['ok'], r['activo'], r['items'], r['ventana']])
    ctx4, ps = nueva(nav)
    ps.goto(f'{BASE}/?r=login')
    check('Sin sesión (pantalla de entrar) no hay nada de avisos', [0, 0, 0], sin_avisos(ps))
    r = ps.request.get(f'{BASE}/?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'}).json()
    check('…ni por la consulta', [False, []], [r['activo'], r['items']])
    for nombre, correo in (('La cuenta DEMO', 'demo@prueba.ec'), ('La cuenta de MUESTRA de Google', 'google@prueba.ec')):
        c, pd = nueva(nav)
        entrar(pd, correo, CLAVE)
        check(f'{nombre}: no ve avisos', [0, 0, 0], sin_avisos(pd))
        c.close()
    c, pd = nueva(nav)
    entrar(pd, 'apagado@prueba.ec', CLAVE)
    check('Módulo «avisos_tukan» APAGADO en ese cliente: no ve avisos', [0, 0, 0], sin_avisos(pd))
    c.close()
    # El módulo se apaga y se prende por cliente (no se borra nada)
    sql(f"UPDATE empresas SET modulos = replace(modulos, 'avisos_tukan', '') WHERE id = {EMP}")
    pg.goto(f'{BASE}/?r=inicio')
    check('Apagar el módulo a «Peluquería Ana» hace desaparecer la campanita', [0, 0, 0], sin_avisos(pg))
    sql(f"UPDATE empresas SET modulos = modulos || ',avisos_tukan' WHERE id = {EMP}")
    pg.goto(f'{BASE}/?r=inicio')
    pg.wait_for_selector('.tkav-campana', timeout=8000)
    check('Volver a prenderlo la trae de vuelta', 1, pg.locator('.tkav-campana').count())

    print('== App de iPhone (regla de Apple): nada')
    ci, pi = nueva(nav, user_agent='Mozilla/5.0 (iPhone) TukanIOS/1.0')
    entrar(pi, 'otro@prueba.ec', CLAVE)
    check('Dentro de la app de iPhone no se ve ninguna campanita ni ventana', [0, 0, 0], sin_avisos(pi))
    ci.close()
    print('== App de Android: sí')
    cam, pam = nueva(nav)
    pam.goto(f'{BASE}/?r=login&app=play')
    entrar(pam, 'otro@prueba.ec', CLAVE)
    pam.goto(f'{BASE}/?r=inicio&app=play')
    pam.wait_for_selector('.tkav-campana', timeout=8000)
    check('Dentro de la app de Android el administrador sí la ve', 1, pam.locator('.tkav-campana').count())
    cam.close()

    print('== Personal de Tukán (súper), también mirando la cuenta de un cliente')
    ct, pt = nueva(nav)
    entrar(pt, 'tukan@prueba.ec', CLAVE)
    check('El personal de Tukán en su propia cuenta no ve avisos', [0, 0, 0], sin_avisos(pt))
    pt.goto(f'{BASE}/?r=clientes')
    pt.evaluate("""(id) => { const f = document.createElement('form'); f.method = 'post'; f.action = '/?r=ver_cuenta';
        for (const [k, v] of [['csrf', document.querySelector('input[name=csrf]').value], ['empresa_id', id]]) { const i = document.createElement('input'); i.name = k; i.value = v; f.appendChild(i); }
        document.body.appendChild(f); f.submit(); }""", EMP)
    pt.wait_for_load_state('networkidle')
    check('Entró de verdad a la cuenta de «Peluquería Ana» (barra de soporte)', True, pt.locator('.tk-tira.soporte').count() == 1)
    check('…y mirando una cuenta ajena NO ve avisos (ni campanita ni ventana)', [0, 0, 0], sin_avisos(pt))
    r = pt.request.get(f'{BASE}/?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'}).json()
    check('…ni por la consulta', [False, []], [r['activo'], r['items']])

    print('== La API, el MCP y los webhooks no cambian')
    for ruta, cod in (('/api.php', (401, 403, 404, 405, 400)), ('/api_v2.php', (401, 403, 404, 405, 400)), ('/mcp.php', (401, 403, 404, 405, 400)), ('/webhook.php', (400, 403, 405, 200))):
        resp = ps.request.get(f'{BASE}{ruta}?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'})
        txt = resp.text()
        check(f'{ruta}?tukan_avisos=lista no devuelve avisos ni se rompe', [True, True], [resp.status in cod, 'tkav' not in txt and '"items"' not in txt and 'Fatal' not in txt])

    print('== Celular (390 px)')
    ctx9, pm = nueva(nav, 390, is_mobile=True, has_touch=True)
    entrar(pm, 'otro@prueba.ec', CLAVE)
    otro_dia(EMP, 'otro@prueba.ec')
    pm.reload()
    pm.wait_for_selector('.tkav-modal', timeout=8000)
    caja = pm.locator('.tkav-modal').bounding_box()
    check('La ventana cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390 and pm.evaluate('document.documentElement.scrollWidth') <= 390)
    pm.screenshot(path=os.path.join(SALIDA, 'tuwhatsapp_ventana_390.png'))
    pm.click('.tkav-pie button, .tkav-sec')
    pm.wait_for_timeout(300)
    pm.click('.tkav-campana')
    caja = pm.locator('.tkav-panel').bounding_box()
    check('La lista de la campanita cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390)
    pm.screenshot(path=os.path.join(SALIDA, 'tuwhatsapp_campana_390.png'))

    print('== Lo que llega al Panel Tukán Central (estadística)')
    pg.goto(f'{BASE}/?r=contactos')
    pg.wait_for_timeout(800)
    con = sqlite3.connect(CENTRAL_DB)
    filas = con.execute('SELECT count(*) FROM avisos_entregas').fetchone()[0]
    check('El Panel recibió las entregas de los administradores (hay filas en avisos_entregas)', True, filas >= 3)

    print('== El Panel Tukán Central caído: WhatsApp Tukán sigue normal')
    os.kill(CENTRAL_PID, signal.SIGTERM)
    time.sleep(0.5)
    for f in os.listdir(AVISOS_DIR):
        if f.startswith('copia_') or f == 'panel.json':
            os.remove(os.path.join(AVISOS_DIR, f))   # sin copia guardada: peor caso
    ctx10, pk = nueva(nav)
    entrar(pk, 'otro@prueba.ec', CLAVE)
    check('La página abre normal (Inicio) aunque el Panel no conteste', True, pk.locator('.tk-contenido').count() == 1)
    pk.wait_for_timeout(1500)
    check('No sale ninguna ventana ni error en pantalla', 0, pk.locator('.tkav-modal').count())
    pk.goto(f'{BASE}/?r=contactos')
    check('Y las demás pantallas siguen funcionando', True, pk.locator('.tk-contenido').count() == 1)

    nav.close()

check('Sin errores de JavaScript ni de la política de seguridad en el navegador', [], [e for e in errores if 'Failed to load resource' not in e])
print(f'\n{"FALLARON " + str(len(fallas)) + ": " + " | ".join(fallas) if fallas else "TODO BIEN: " + str(ok) + " pruebas"}')
sys.exit(1 if fallas else 0)
