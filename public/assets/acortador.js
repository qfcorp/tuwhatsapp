/* (11 dic 2026) «🔗 Achicar enlaces»: barrita debajo de cada caja de mensaje (textarea) con un enlace largo.
 * Elige la dirección (ec.qfproducciones.com, ir.tukansoftware.com, ir.qfcorp.pro), llama a /?r=acortador_texto y cambia el texto.
 * Una caja con data-no-achicar (o dentro de algo con data-no-achicar), de solo lectura o desactivada no lleva la barrita. */
(function () {
    var s = document.currentScript;
    if (!s) { return; }
    var CSRF = s.dataset.csrf, DEF = s.dataset.dominio, DOMS = (s.dataset.dominios || '').split(','), MIN = parseInt(s.dataset.minimo || '30', 10), TXT = s.dataset.boton || '🔗 Achicar enlaces';
    var RX = /https?:\/\/[^\s<>"']+/gi;
    var estilo = document.createElement('style');
    estilo.textContent = '.tk-acortar{display:none;gap:6px;align-items:center;flex-wrap:wrap;margin:4px 0 8px;font-size:12px}.tk-acortar.ver{display:flex}' +
        '.tk-acortar select{padding:4px 6px;font-size:12px;border-radius:6px;max-width:190px}.tk-acortar button{padding:5px 10px;font-size:12px;font-weight:700;border:none;border-radius:6px;background:#173E6B;color:#fff;cursor:pointer}' +
        '.tk-acortar button:disabled{opacity:.6;cursor:wait}.tk-acortar .aviso{color:#15803d;font-weight:700}.tk-acortar .aviso.error{color:#b91c1c}';
    document.head.appendChild(estilo);
    function corto(u) { for (var i = 0; i < DOMS.length; i++) { if (u.toLowerCase().indexOf('://' + DOMS[i] + '/') > 0) { return true; } } return false; }
    function tieneLargo(t) { var m = (t || '').match(RX) || []; for (var i = 0; i < m.length; i++) { if (m[i].length >= MIN && !corto(m[i])) { return true; } } return false; }
    function opciones() { return DOMS.map(function (d) { var o = document.createElement('option'); o.value = d; o.textContent = d; if (d === DEF) { o.selected = true; } return o; }); }
    function poner(ta) {
        if (ta.dataset.tkAcortar || ta.readOnly || ta.disabled || ta.hasAttribute('data-no-achicar') || ta.closest('[data-no-achicar]')) { return; }
        ta.dataset.tkAcortar = '1';
        var b = document.createElement('div'); b.className = 'tk-acortar';
        var btn = document.createElement('button'); btn.type = 'button'; btn.textContent = TXT;
        var sel = document.createElement('select'); sel.title = 'Dirección corta'; opciones().forEach(function (o) { sel.appendChild(o); });
        var av = document.createElement('span'); av.className = 'aviso';
        b.appendChild(btn); b.appendChild(sel); b.appendChild(av);
        ta.insertAdjacentElement('afterend', b);
        var revisar = function () { b.classList.toggle('ver', tieneLargo(ta.value) || !!b.dataset.aviso); };
        ta.addEventListener('input', function (e) { if (e.isTrusted) { delete b.dataset.aviso; av.textContent = ''; } revisar(); });
        ta.addEventListener('change', revisar); revisar();
        btn.addEventListener('click', function () {
            btn.disabled = true; av.className = 'aviso'; av.textContent = '…';
            var f = new FormData(); f.append('csrf', CSRF); f.append('texto', ta.value); f.append('dominio', sel.value);
            fetch('/?r=acortador_texto', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
                btn.disabled = false;
                if (!j.ok) { av.className = 'aviso error'; av.textContent = j.error || 'No se pudo.'; return; }
                if (j.texto !== ta.value) { ta.value = j.texto; ta.dispatchEvent(new Event('input', { bubbles: true })); ta.dispatchEvent(new Event('change', { bubbles: true })); }
                av.textContent = j.cuantos ? ('✓ ' + j.cuantos) : '0';
                b.dataset.aviso = '1'; revisar();
                setTimeout(function () { delete b.dataset.aviso; av.textContent = ''; revisar(); }, 6000);
            }).catch(function () { btn.disabled = false; av.className = 'aviso error'; av.textContent = '⚠'; });
        });
    }
    function todos(r) { (r || document).querySelectorAll('textarea').forEach(poner); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { todos(); }); } else { todos(); }
    new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType !== 1) { return; } if (n.tagName === 'TEXTAREA') { poner(n); } else if (n.querySelectorAll) { todos(n); } }); }); })
        .observe(document.documentElement, { childList: true, subtree: true });
    setInterval(function () { document.querySelectorAll('textarea[data-tk-acortar]').forEach(function (ta) { var b = ta.nextElementSibling; if (b && b.classList.contains('tk-acortar')) { b.classList.toggle('ver', tieneLargo(ta.value) || !!b.dataset.aviso); } }); }, 1500);
})();
