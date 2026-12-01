# 5.05 — Centros, obras, puntos y placas
Fecha: 29-11-2026. Local; datos ficticios.

Migración 000017 añade labor_centers, labor_points, labor_plates, labor_plate_assignments, labor_center_policies, labor_center_assignments y labor_geofence_versions. Centro permanente y obra temporal son distintos de sucursal comercial. Cada centro pertenece a una patronal; puede tener varios puntos físicos. Cada placa pública opaca tiene un destino actual. Reasignar cierra la asignación anterior y crea otra; nunca cambia organización. Identidades históricas protegidas con triggers; no se reescriben puntos, periodos ni destinatarios de asignaciones históricas.

D-031: política specific exige asignación vigente; any_active permite cualquier centro activo de la misma patronal sin fila individual redundante. Varias asignaciones simultáneas permitidas. Cada checado conserva la política y asignación exactas que lo autorizaron. No se autoriza por dato proporcionado por el cliente.

Administración mediante capacidades explícitas. Cierre de centro, cambio de política, revocación de asignación y reasignación usan las mismas filas que el checado para revalidar el estado en la transacción. Las placas exigen autoridad sobre origen y destino.

Rutas /laboral/{org}/centros; POST crear/cerrar/punto/placa/política/asignación. /a/{plate} y /a/{plate}/qr sólo muestran contexto del lugar y QR, sin empleados ni facultades. GET no registra asistencia. Se reutiliza Endroid ya instalado, sin dependencias nuevas.

Geocercas: sólo estructura de versiones inmutables; no captura, cálculo ni validación geográfica.

Pruebas LaborCenters505Test y FirstAttendancePostgresTest: FK compuestas, dos modos, cierre, reasignación, ámbito de residente y carreras contra marcajes. Los recibos mantienen nombres y referencias históricas aunque una placa se mueva.

El alta real de obras, facultades de residentes y políticas organizacionales queda deshabilitada por defecto. No se crearon centros en bases persistentes.

Validación final conjunta: SQLite memoria 191 pruebas/2677 aserciones; PostgreSQL 18.6 desechable 227 pruebas/3155 aserciones, incluidas diez pruebas concurrentes. Sin fallos ni omitidas. [Cierre verificable — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
