# Cómo integrar los módulos nuevos al manual y a la presentación

Cada módulo deja su fragmento en `docs/nuevo/<modulo>.md` (markdown simple: `# Título`, `##` subtítulos, listas, tablas, bloques de código, `> nota`).
Nombres esperados: diagnostico, api_mcp, formularios, pasos_avanzados, transcripcion, webhooks_salientes.
Para la presentación, llena `docs/nuevo/diapositivas.json` (un objeto por módulo con `id`, `etiqueta`, `titulo`, `puntos`; ver `_ejemplo_modulo`).

Los 3 comandos (desde la raíz del repo; necesitan `pip install playwright` y `python3 -m playwright install chromium`):

```
python3 docs/integrar_manual.py                      # capítulos nuevos al manual + regenera docs/Manual_WhatsApp_Tukan.pdf
python3 docs/presentacion/agregar_diapositivas.py    # diapositivas nuevas + "Nosotros vs Kapso" + regenera la presentación en PDF
python3 docs/primeros_pasos/hacer_pdf.py             # regenera Primeros pasos (solo si editaste su HTML)
```

Notas:
- Se pueden correr varias veces: no duplican nada (lo agregado va entre comentarios `<!-- nuevo:modulo -->`). Para quitar un capítulo, borra su .md y vuelve a correr.
- `integrar_manual.py --sin-pdf` y `agregar_diapositivas.py --sin-pdf` solo editan el HTML.
- Los capítulos se numeran seguidos desde el último del manual y se agregan al índice con la etiqueta NUEVO.
- Comparación con Kapso: la columna Kapso sale con "—" hasta que la llenes en el JSON (`comparacion.filas`).
- Para solo regenerar el manual sin cambios: `python3 docs/manual/hacer_pdf.py`.
