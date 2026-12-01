# ACERCA Asistencia — Wireframes de obras, placas y notificaciones V01

**Corte:** 28-11-2026. **Estado:** baja fidelidad, borradores para revisión. Decisiones de producto D-041–044 aprobadas. No son mockups visuales aprobados ni interfaz implementada. Datos, nombres y valores de ejemplo son ficticios; no registrar CPQ ni trabajadores reales.

## Archivos y trazabilidad

| ID | Archivo | Tamaño | Actor / requisito / flujo |
|---|---|---|---|
| UI-CEN-001 | `UI-CEN-001_v01.svg` | 1280×800 | Admin autorizado; RF-CEN-001/002, RF-GEO-004; FL-19 |
| UI-CEN-002 | `UI-CEN-002_v01.svg` | 1280×800 | Admin autorizado; residente sólo vista/delegación; RF-CEN-003/004; FL-23/30 |
| UI-CEN-003 | `UI-CEN-003_v01.svg` | 390×844 | Residente autorizado; RF-GEO-003/004, RF-CEN-003; FL-23 |
| UI-CEN-005 | `UI-CEN-005_v01.svg` | 1280×800 | Admin autorizado (propuesta inicial); RF-CEN-004; FL-30 |
| UI-NOT-001 | `UI-NOT-001_v01.svg` | 390×844 | Titular autenticado; RF-NOT-004; FL-24 |

## Interacciones, estados y permisos

### UI-CEN-001 — Obras y configuración administrativa
- Lista con búsqueda/estado, responsables, vigencia y puntos. Crear obra sólo administración con permiso específico. Formulario: nombre, entidad patronal, fechas, responsables y límites mínimo/máximo de radio conforme a política (rango de ejemplo, no default).
- Vista residente: sólo obras delegadas, sin crear/cerrar ni editar límites; CTA Configurar punto. Una obra puede no tener punto válido aún. Cierre con impacto y resolución de pendientes, no borrar historial.
- Variantes: vacío, pendiente de configuración, activa, cerrada, sin permiso, error concurrente, delegación revocada. Revalidar en servidor.

### UI-CEN-002 — Inventario de placas
- Placa y URL estables; identificar estado y asignación efectiva. Acciones según permisos: ver historial, configurar punto, reasignar (propuesta admin) y retirar. Identificador visual CPQ-001 es ficticio; nunca incluir secretos o coordenadas autoritativas en URL.
- Variantes: sin asignar, asignada pendiente, activa, retirada, revocada, asignación vencida. No interpretar escaneo público como autorización de aprovisionar.

### UI-CEN-003 — Configurar punto (móvil)
- El residente accede autenticado desde obra delegada o escanea una placa ya autorizada. Usar mi ubicación actual solicita permiso puntual. Mostrar latitud/longitud, precisión y política actual; el esquema de ubicación es ilustrativo, no un mapa real. Campo de radio editable dentro de límites no editables en esta vista. POST intencional; revalidar delegación, asignación, política, precisión, rango y versiones. Guardar versión antes de mostrar éxito; prueba de escaneo no crea marcaje.
- Variantes: ubicación no solicitada, obtenida, indeterminada, permiso denegado, fuera de límites, sin red, política cambiada, placa reasignada, sin autorización. No guardar cambios offline ni ampliar rango silenciosamente. Si el GPS no es utilizable, ofrecer reintento o alternativa supervisada. Valores 30–100 m y 50 m son exclusivamente ficticios; se validarán en diseño técnico y piloto.

### UI-CEN-005 — Reasignar placa
- Muestra origen, destino y consecuencia: conservar código y cerrar asignación anterior; nueva asignación pendiente hasta configuración por residente autorizado. Administrador confirma explícitamente. Confirmar exige permiso sobre origen/destino y revalidar versión dentro de transacción; si conflicto, informar y recargar. Una placa no queda activa en dos obras simultáneamente. Historial y marcajes originales intactos. Si existía un checado en curso, nunca asociarlo silenciosamente a la obra nueva.
- Variantes: placa retirada/sin asignar, destino inactivo/no autorizado, cambio de versión concurrente, reasignación confirmada, pendiente de ubicación, fallo y reintento. Delegación de reasignación a residentes pendiente.

### UI-NOT-001 — Avisos personales
- Muestra compatibilidad y permiso del dispositivo, botón Activar tras gesto y alternativa sin push. En iOS/iPadOS compatible indicar instalación opcional en pantalla de inicio cuando sea necesaria; no bloquear acceso ni checado. Preferencias por contexto y tipos de aviso permitidos, estado de prueba (si autorizada), revocación y cambio de titular. Sin cookie de checado para alta de suscripción privada. El texto de pantalla bloqueada debe ser mínimo; abrir aviso no registra asistencia. La prueba no garantiza futuras entregas.
- Variantes: compatible/no solicitado, activado, denegado, incompatible, sin conexión, suscripción caducada, dispositivo compartido o cuenta cambiada. Push incluido en MVP; emisión y permisos concretos sujetos a AT-NOT-01.

## Uso y revisión

Guardar los SVG en `docs/asistencia/ux/wireframes/obras_notificaciones/`. Importar cada SVG a Figma, crear un frame por ID, preservar el original y anotar variantes. Los SVG son vectores editables/importables, no componentes Figma nativos ni prototipo interactivo. Los layouts de baja fidelidad se revisarán con capturas/componentes reales de Acerca antes del mockup. Evitar logos inventados, estilo final, y valores reales de CPQ hasta recibir insumos autorizados. Mantener separación de roles, navegación y estados en la revisión. La autorización de wireframes no autoriza programación, y D-045–047 aprobadas en producto siguen requiriendo diseño técnico de implementación.
