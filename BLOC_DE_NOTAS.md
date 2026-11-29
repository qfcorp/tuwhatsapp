
## 29 nov 2026 — Soporte: tabla/goleadores y postergar partido
- Comandos nuevos del bot: «tabla <campeonato>», «goleadores <campeonato>» (consulta de solo lectura, sin aprobación).
- Acción nueva (automática, con Aprobar): postergar o suspender partido.
- Pruebas: Soporte 107/0.
- Pendiente (inventario de otros programas hecho por ayudantes, nada implementado aún): ninguno de los demás programas tiene operaciones de negocio en su conector; primero lecturas (agenda del día, morosos, cartera, caja) y cambios de riesgo bajo (confirmar/cancelar cita, mover etapa, bloquear horario). Cobros/pagos y datos médicos = no automatizar.

## 29 nov 2026 (tarde) — Soporte: consultas de todos los programas
- Palabras nuevas del bot (solo leen): agenda, citas, caja, morosos/deudores/deudas, clases, cartera, asistencia, recordatorios, ordenes, mantenimientos; «agenda mañana». El Panel (Soporte::CONSULTAS) traduce cada palabra a la operación del programa del cliente.
- Hechas en los programas: TuConsultorio, TuGym, TuCondominio (más Salón, Academia, Guardería, Evento, Flota, Lavadora, Mecánica, Dron según avance de ayudantes). Pruebas Soporte 109/0.
