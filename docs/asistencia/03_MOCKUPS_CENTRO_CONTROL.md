# CHECADOR ACERCA — Mockups 03: centro de control, obras, placas y terminales

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta de alta fidelidad para revisión del propietario. No es implementación, prototipo interactivo ni autorización de programación.  
**Destino:** `docs/asistencia/03_MOCKUPS_CENTRO_CONTROL.md` y `docs/asistencia/ux/mockups/centro_control/`.

## 1. Objetivo y referencias

Continuar los lotes `03_MOCKUPS_CHECADO_MOVIL.md` y `03_MOCKUPS_RESIDENTE_TERMINAL.md` con la experiencia del administrador/RH autorizado. Reutilizar `ux/mockups/checado_movil/tokens_propuesta.json` y la navegación del portal de cliente de Acerca; respetar D-056 (revelación progresiva). Se consultaron el Plan Maestro, `02_INVENTARIO_PANTALLAS.md`, `02_WIREFRAMES_OBRAS_NOTIFICACIONES.md`, `01_ESPECIFICACION_REQUISITOS.md`, `REGISTRO_DECISIONES.md`, `AT_OFF_01_CAPTURA_OFFLINE.md` y el cierre 5.02. Las funciones de centros, marcajes, geocercas, terminales y reportes pertenecen a incrementos posteriores, no a 5.02. No crear rutas, tablas ni permisos en esta entrega.

La propuesta de navegación interna es Resumen, Jornadas, Empleados, Obras y centros, Placas y Terminales, más Configuración avanzada identificada con texto y engrane. Conservar el orden exterior de Operación aprobado: Agenda, Control de asistencia, Fidelización, Leads, Menús, Micrositios, Smart Links, Tarjetas. El sidebar representa un contexto de ejemplo con acceso a todas esas soluciones; la implementación debe conservar filtros efectivos de contratación y autorización. No mostrar pantallas futuras como accesibles en una organización no habilitada. El logo raster de referencia y la inicial ficticia H se reutilizan de los lotes anteriores, sin alterar la marca; sustituir por recurso oficial en implementación.

Todos los datos son ficticios: Constructora Horizonte, personas, patronal Alfa Uno, códigos PL/TR/OB, fechas, cifras y coordenadas. Las variantes representan estados de ejemplo independientes, no una única transacción o cronología real. Los 30–100, 50, 60–120 m y ±8 m son ilustrativos; no son configuración aprobada ni recomendaciones de GPS. No se recopila ubicación real ni se representa un mapa real. CPQ Concreto no se utiliza como fixture.

## 2. Inventario de pantallas

11 SVG de escritorio (1440 × 920) y 2 móviles (390 × 844). Todos se guardan bajo `ux/mockups/centro_control/`. Los IDs mantienen el inventario existente; las variantes nuevas no crean IDs funcionales ni nuevos permisos. `manifest_mockups_03.json` conserva dimensiones y SHA-256 de cada SVG. Las cuatro láminas PNG están en la raíz del paquete.

| Archivo | Propósito / requisito | Criterio de comportamiento |
|---|---|---|
| `UI-ADM-001_v01_mockup_resumen.svg` | Dashboard, RF-REP-002 / FL-15 | Fecha, entidad patronal y centros autorizados, estado al corte del servidor, indicadores y asuntos por revisar. |
| `UI-JOR-001_v01_mockup_equipo.svg` | Jornadas de equipo, RF-JOR-001/002/003, RF-INC-001 / FL-11/20 | Filtros, tiempos registrados, estado de jornada y revisión separados; exportación privada según permiso. |
| `UI-CEN-001_v01_mockup_listado.svg` | Centros, RF-CEN-001/002 / FL-19 | Permanentes/temporales, vigencia, responsable, puntos y estado. Alta sólo administración autorizada. |
| `UI-CEN-001_v01_mockup_alta.svg` | Alta de obra, RF-CEN-001 / FL-19 | Nombre, patronal, tipo, fechas y zona; configuración avanzada y delegación acotada. Una obra no es una sucursal. |
| `UI-CEN-001_v01_mockup_detalle.svg` | Detalle de obra, RF-CEN-001/002, RF-GEO-004 / FL-19 | Puntos activos y pendientes, facultades explícitas, personal, política y revisión de cierre. |
| `UI-CEN-001_v01_mockup_cierre.svg` | Revisión previa al cierre, RF-CEN-001 / FL-19 | Mostrar jornadas y conflictos conocidos, advertir que una cola local desconectada es desconocida. No baja empleados ni borra evidencia. |
| `UI-CEN-002_v01_mockup_inventario.svg` | Placas, RF-CEN-003/004 / FL-23/30 | Inventario, identificador estable, estado y punto. La URL pública no concede permisos. |
| `UI-CEN-005_v01_mockup_reasignar.svg` | Reasignación, RF-CEN-004 / FL-30 | Origen/destino, motivo, impacto explícito y confirmación; nuevo destino pendiente. |
| `UI-CEN-005_v01_mockup_historial.svg` | Historia de placa, RF-CEN-004 / FL-30 | Versiones, vigencias, actor, radio registrado y contexto histórico; sin sobrescritura. |
| `UI-TER-001_v01_mockup_configuracion.svg` | Terminales, RF-TER-001/002 / FL-07/08 | Inventario, último contacto, modos autorizados, revocación y separación de acceso general. |
| `UI-CEN-001_v01_mockup_limites.svg` | Límites administrativos, RF-GEO-004 / FL-19/23 | Propuesta de nueva política; detectar puntos incompatibles, revisar impacto antes de confirmar. |
| `UI-CEN-003_v01_mockup_ubicacion.svg` | Configuración puntual por residente, RF-GEO-001/003/004 / FL-23 | Ubicación/precisión de ejemplo, radio limitado por política y guardar intencionalmente con conexión. |
| `UI-CEN-003_v01_mockup_politica_cambiada.svg` | Conflicto de versión, RF-GEO-004 / FL-23 | Cambio de límites; no guardado, no ajuste automático, refrescar y confirmar de nuevo. |

## 3. Dashboard y semántica de datos

Los indicadores del ejemplo corresponden a 24 trabajadores previstos en una sola entidad patronal y un corte, 18 jornadas abiertas (15 en jornada y 3 en descanso), 4 finalizadas, 2 sin inicio confirmado. Los cuatro estados del gráfico son excluyentes dentro de este ejemplo; una alerta de revisión es una dimensión distinta, no se suma a los 24. Ejemplo por centro: Norte 9/2/1/0; Sur 5/1/1/1; Taller 1/0/2/1 (en jornada/descanso/finalizada/sin inicio). Los filtros y exportaciones deben compartir el mismo contexto, fecha laboral, zona horaria, corte y cálculo. No duplicar personas/relaciones por múltiples asignaciones o traslados: antes de implementar debe definirse la unidad de conteo, y cómo se atribuye una relación simultánea o sin centro determinado. No asumir que la suma por centro es una suma de personas únicas cuando hay solapamientos. No presentar jornadas abiertas como presencia física verificada ni como productividad. No inferir falta o sanción por ausencia de evento: revisar capturas diferidas, excepciones y contingencias.

Los registros de servidor y los estados de transporte offline no son intercambiables. Mostrar sólo envíos efectivamente recibidos y pendientes de conciliación; un dispositivo sin contacto puede contener una cantidad desconocida de registros locales. La marca de último contacto no garantiza conexión. El administrador no debe tener localización continua; la ubicación puntual se consulta exclusivamente en el contexto autorizado del evento/punto. Las acciones de detalle, exportación y revisión se someten a permisos específicos; no publicar archivos privados por enlaces predecibles. La exportación y reportes definitivos corresponden a las fases 5.13–5.14 y validación normativa.

## 4. Centros, placas y geolocalización

```mermaid
flowchart TD
 A[Administracion autorizada crea obra] --> B[Delegar configuracion a responsable]
 B --> C[Asignar placa estable a punto]
 C --> D[Asignacion pendiente]
 D --> E[Residente obtiene ubicacion puntual online]
 E --> F{Delegacion, politica y version vigentes}
 F -->|Validas| G[Guardar nueva version]
 F -->|Conflicto| H[Recargar y revisar sin guardar]
 G --> I[Punto activo si cumple todas las reglas]
 I --> J[Reasignar por autorizacion especifica]
 J --> K[Finalizar asignacion anterior y crear pendiente]
 K --> E
```

- D-041: el administrador autorizado crea obras; el residente configura sólo el ámbito delegado. No confundir la capacidad de configurar con administrar empleados, crear centros o reasignar placas. Una obra futura/pendiente no se presume activa; comprobar vigencias, entidad y autorización. La sucursal comercial es una referencia opcional, no una obligación. D-031: asignación a obras concretas o cualquier obra activa según política; siempre revalidar periodo laboral y pertenencia. D-054: traslado no reinicia la jornada.
- Cierre: las jornadas abiertas y posibles registros locales no recibidos son visibles como asuntos que revisar. El botón deshabilitado muestra un caso candidato de riesgo sin resolver, no una política definitiva de bloqueo. Definir en diseño técnico la autoridad, condiciones, excepciones de contingencia, efecto de fecha efectiva y revisión de eventos tardíos. No finalizar jornadas ni relaciones por cerrar una obra, ni impedir que se documente el trabajo realmente realizado por vías autorizadas. Conservar contexto histórico.
- D-042: una placa mantiene identificador/URL opacos y estables, y sólo una asignación activa simultánea. Reasignar entre obras autorizadas de la misma organización, nunca entre tenants. La nueva asignación queda pendiente; un formulario o intento con versión previa no se imputa al nuevo centro. El ejemplo traslada PL-001 de Norte a Sur (vigente) y queda pendiente de ubicación en acceso auxiliar. La confirmación del impacto se muestra marcada en el ejemplo; no debe marcarse por defecto. El actor inicial administrador es propuesta; delegar la reasignación al residente requiere aprobación.
- D-043: administración establece límites; residente fija un radio dentro de ellos. El formulario avanzado muestra una revisión de impacto antes de crear nueva versión; no activa por sí solo una política incompatible. No ajustar radios históricos de manera automática. El caso móvil de cambio de versión exige refrescar y reconfirmar; no se guardan cambios offline. Validar servidor, autorización, versión, asignación, vigencia, límites, precisión y política antes de commit. Los valores técnicos, la vigencia y las excepciones aún requieren definición; la selección por slider debe admitir alternativa accesible de campo numérico. Un escaneo de prueba no genera marcajes. No almacenar secretos en QR ni derivar coordenadas autoritativas de la URL.

## 5. Terminales y permisos

La pantalla UI-TER-001 cubre un hueco del inventario visual. Los interruptores ilustran habilitaciones de QR dinámico, número/PIN, credencial QR/NFC compatible, captura asistida y offline residente. El estado apagado de una capacidad no redefine su aprobación de producto ni indica soporte técnico. Guardar exige autorización explícita por terminal, organización y centro, política/revisión vigente y motivo cuando corresponda. Alta de terminal, rotación de credencial, vinculación, renovación, revocación y conciliación son operaciones independientes. No mostrar secretos o claves en la administración; no confundir PIN con contraseña global. No imponer una restricción general de equipos al acceso de Acerca. D-057 sigue candidato y no se implementa aquí.

Revocar no elimina registros, historial o cola; la revocación remota puede no ser conocida sin red. No habilitar modos offline de credencial/PIN por inferencia. El kiosco mantiene aislamiento del portal privado del residente, con reautenticación al salir. La captura asistida conserva actor real y sujeto por separado. El permiso de operar una terminal no permite leer todo el padrón, otorgar permisos o decidir conciliaciones. D-055 mantiene el offline individual inicialmente deshabilitado y sujeto a prueba. La provisión real y delegación de permisos sigue pendiente después de 5.02.

## 6. Criterios de revisión antes de implementar

- Contrastar tokens, componentes, navegación y textos con CSS/Blade oficiales; no usar el marcador de compilación como color. Probar tabla responsive, 320/390 px, tablet/escritorio, teclado, zoom, reflow, contraste, foco y lector de pantalla. Los SVG no son evidencia de accesibilidad funcional.
- Dashboard: probar vacío, fecha/turno nocturno, filtros por patronal/centro, asignaciones múltiples, pérdida de conexión, conciliación, datos desactualizados y permisos revocados. No filtrar personas sólo por ID ni revelar conteos de otros ámbitos.
- Centros/placas: probar altas sin sucursal, fechas futuras, centro cerrado, límites inválidos, cierre con contingencia, reasignaciones simultáneas y formularios antiguos. Mantener identidad de evento y versión histórica; no asumir autorización por URL conocida.
- Geolocalización: probar denegación de permiso, posición indeterminada, baja precisión, sin red, política modificada y reintento idempotente. Los dos diseños móviles muestran ubicación obtenida y conflicto de política; no sustituyen todos los estados de los wireframes.
- Terminales: probar alta y revocación, permisos limitados, pérdida del dispositivo, duplicados, QR vencido, cambio de centro, cola local desconocida y sesiones separadas. Verificar API/servidor, no sólo representación de botones. Conservar las guardas del piloto y contingencia en libreta.

## 7. Evidencia y límites

Se generaron 13 SVG, cuatro láminas de revisión y un manifiesto. Se comprobó sintaxis XML, renderizado de todos los SVG a sus dimensiones, límites horizontales de textos y revisión visual de las cuatro láminas. Se corrigieron separación de paginación, contraste de etiquetas del gráfico, destino vigente de reasignación y etiqueta del engrane. No se ensayó comportamiento interactivo, navegación, permisos, geolocalización, exportaciones, red, terminales ni PWA. Los diagramas de ubicación son esquemas, no mapas reales. No se modificaron los 68 wireframes ni 28 mockups anteriores, tokens, código, bases, infraestructura o documentación de Codex. Las futuras definiciones de transición de política, cierre de obra, agregaciones, exportación y autoridad de delegación quedan pendientes. El siguiente lote propuesto cubrirá empleados, asignaciones, horarios y reglas de descanso; después reportes, aclaraciones y confirmación bilateral.
