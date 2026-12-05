
## 5 dic 2026 — Avisos de Tukán conectados (rama idiomas-ingles, PR #21)
- `src/tukan_avisos.php` = copia sin cambios de tukan-central/compartido (rama avisos-tukan, PR #9). `app/bootstrap.php`: `tukan_avisos_config` + `tukan_avisos_iniciar` antes del idioma; campanita en la barra y ventana antes de `</body>` en `app/vistas/_diseno.php`.
- Solo el administrador de la cuenta (rol `admin`, no `es_super`, no app de iPhone). Cliente = id de la empresa (el mismo que ve el Panel). Módulo nuevo `avisos` en `Modulos::LISTA` ($0, en `todo` y `todo_ia`); `db/schema.sql` lo suma una vez a las cuentas existentes.
- Pruebas: `tests/prueba_web_avisos.sh` (nuevo, 28 OK). `correr.sh`: ajustadas 3 comprobaciones que listan los módulos (`prueba_logica.php` línea 999, `prueba_web.sh` líneas 1230 y 1260); el resto igual que antes.
- Pendiente: desplegar y probar con `php src/tukan_avisos.php probar` (con el `.env` cargado).

## 29 nov 2026 — Soporte: tabla/goleadores y postergar partido
- Comandos nuevos del bot: «tabla <campeonato>», «goleadores <campeonato>» (consulta de solo lectura, sin aprobación).
- Acción nueva (automática, con Aprobar): postergar o suspender partido.
- Pruebas: Soporte 107/0.
- Pendiente (inventario de otros programas hecho por ayudantes, nada implementado aún): ninguno de los demás programas tiene operaciones de negocio en su conector; primero lecturas (agenda del día, morosos, cartera, caja) y cambios de riesgo bajo (confirmar/cancelar cita, mover etapa, bloquear horario). Cobros/pagos y datos médicos = no automatizar.

## 29 nov 2026 (tarde) — Soporte: consultas de todos los programas
- Palabras nuevas del bot (solo leen): agenda, citas, caja, morosos/deudores/deudas, clases, cartera, asistencia, recordatorios, ordenes, mantenimientos; «agenda mañana». El Panel (Soporte::CONSULTAS) traduce cada palabra a la operación del programa del cliente.
- Hechas en los programas: TuConsultorio, TuGym, TuCondominio (más Salón, Academia, Guardería, Evento, Flota, Lavadora, Mecánica, Dron según avance de ayudantes). Pruebas Soporte 109/0.

## Idiomas v2 (rama idiomas-ingles)
- Módulo subido de v1 a v2; ~600 frases nuevas en inglés y ~160 en fr/pt/it. Pendiente: completar fr/pt/it y revisar con el recorrido `TUWA_IDIOMA_PRUEBA`. Textos legales siguen en español.
