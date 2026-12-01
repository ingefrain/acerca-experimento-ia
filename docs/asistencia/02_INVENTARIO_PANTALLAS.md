# ACERCA Asistencia — Inventario preliminar de pantallas

**Versión:** 0.4 · **Corte:** 28-11-2026 · **Estado:** inventario de diseño candidato, no aprobación de mockups ni implementación. **Destino:** `docs/asistencia/02_INVENTARIO_PANTALLAS.md`.

## Convenciones

Conservar IDs de `DA01_WIREFRAMES.md`; los nuevos IDs son provisionales hasta validar procesos. Agrupar estados y modales como variantes de una misma pantalla cuando sea posible. La operación autorizada debe revalidarse en servidor. Los actores y alcances se interpretan según `01_MATRIZ_PERMISOS.md`, no como roles definitivos. No repetir diseño de componentes ya existentes sin justificarlo. No representar datos ficticios como datos reales del piloto. Móvil primero para empleado y residente; escritorio responsive para administración; tableta para terminal.

| ID | Pantalla o superficie | Actor principal | Requisitos / flujos | Variantes esenciales |
|---|---|---|---|---|
| UI-EMP-001 | Mi espacio laboral | Empleado | RF-AUT-001/005, FL-04/15 | Activo, histórico, doble función; sólo DA-01A básico inicialmente |
| UI-EMP-002 | Selección de contexto | Empleado multiempresa | RF-AUT-001, FL-04 | Una o varias organizaciones, acceso retirado |
| UI-EMP-003 | Administración de accesos personales | Responsable autorizado | RF-AUT-001/003, FL-03 | Pendiente, titular acepta, revocación |
| UI-AUT-001 | Acceso | Titular | RF-AUT-002, FL-04 | Usuario/correo personal verificado, errores, legado |
| UI-AUT-002 | Invitar empleado | Responsable | RF-AUT-003, FL-03/22 | Correo, QR temporal, reemisión |
| UI-AUT-003 | Activación de cuenta | Titular | RF-AUT-003, FL-04 | Cuenta nueva, cuenta existente, vencida |
| UI-AUT-004 | Acceso por número laboral | Titular | RF-AUT-002, FL-04 | Código corto empresa, ceros iniciales, inválido |
| UI-AUT-005 | Recuperación supervisada | Titular/responsable | RF-AUT-004, FL-10 | QR temporal, códigos personales, verificación independiente, soporte |
| UI-ORG-001 | Contratación y habilitación | Admin organización/plataforma | RF-ORG-001, RF-COM-001, FL-01/17 | Trial, activo, suspendido, salida |
| UI-ORG-002 | Configuración patronal y laboral | Admin/RH | RF-ORG-002, RF-PRI-001, FL-02 | Entidad, políticas, aviso versionado |
| UI-ORG-003 | Responsables y delegación | Admin autorizado | RF-EMP-002/003, FL-02/22 | Alcance obra, revocación |
| UI-ADM-001 | Dashboard asistencia | Admin/RH | RF-REP-002, FL-15 | Filtros, incompletas, vacío |
| UI-ADM-002 | Empleados y ficha laboral | RH/residente delegado | RF-EMP-001/002/003, FL-03/16/22 | Alta, asignación, baja, historial |
| UI-CEN-001 | Centros de trabajo y obras | Admin autorizado/residente delegado (vista restringida) | RF-CEN-001/002, RF-GEO-004, FL-19 | Alta sólo admin, permanente, temporal, límites y delegación, cierre |
| UI-CEN-002 | Puntos y placas | Responsable autorizado | RF-CEN-002/003/004, FL-19/23/30 | Sin asignar, pendiente de configurar, activa, retirada, revocada; historial |
| UI-CEN-003 | Configurar ubicación del punto | Residente autorizado | RF-GEO-001/003/004, RF-CEN-003, FL-23 | Ubicación actual, precisión, radio dentro de límites, política cambiada, confirmación, auditoría |
| UI-VIN-001 | Vincular navegador | Empleado | RF-VIN-001/002, FL-05 | Automática/supervisada, pendiente, vencida |
| UI-VIN-002 | Autorizar vinculación | Responsable | RF-VIN-001, FL-05 | Coincidencia numérica, denegación, expiración |
| UI-VIN-003 | Dispositivos vinculados | Empleado/responsable autorizado | RF-VIN-003, FL-10/16 | Renovar, revocar, pérdida |
| UI-TER-001 | Configurar terminal | Responsable autorizado | RF-TER-001/002, FL-07/08 | Alta, modo, revocación |
| UI-TER-002 | QR dinámico de terminal | Terminal | RF-TER-001, FL-07 | Vigente, vencido, sin conexión |
| UI-TER-003 | Captura compartida | Terminal/empleado | RF-TER-002, FL-08 | Identificar, confirmar, limpiar estado |
| UI-CH-001 | Checador personal | Empleado | RF-MAR-001/002, FL-06/07 | Entrada, descanso, salida, QR vencido, duplicado |
| UI-CH-002 | Validación de ubicación | Empleado | RF-GEO-001/002, FL-09 | Compatible, fuera, indeterminada, permiso denegado |
| UI-CH-003 | Recibo y contingencia | Empleado/responsable | RF-MAR-001/003, RF-INC-001, FL-11/18 | Confirmado, pendiente, sin recibo |
| UI-HOR-001 | Horarios y asignaciones | RH | RF-HOR-001/003, FL-02/20 | Fijo, nocturno, vigencias, descansos |
| UI-DES-001 | Descanso abierto | Empleado | RF-DES-001/002, FL-20 | Atenuado accesible, saldo, agotado, regreso |
| UI-NOT-001 | Preferencias de avisos | Empleado | RF-NOT-001/002/004, FL-24 | Push compatible/no compatible, opt-in, revocar, iOS instalación opcional; D-044 |
| UI-JOR-001 | Jornadas e incidencias de equipo | RH/residente delegado | RF-JOR-001/002/003, RF-INC-001, FL-11/20 | Incompleta, descanso abierto, revisión |
| UI-JOR-002 | Mi historial y detalle de jornada | Empleado | RF-REP-001, FL-15/16 | Originales, ajustes, histórico |
| UI-ACL-001 | Solicitar aclaración | Empleado | RF-ACL-001, FL-12 | Omisión, discrepancia, seguimiento |
| UI-ACL-002 | Resolver aclaración | Responsable | RF-ACL-001, FL-13 | Motivo, evidencia, ajuste independiente |
| UI-CON-001 | Preparar y publicar versión | Empleador autorizado | RF-CON-001, FL-14 | Periodo, revisión, confirmación patronal explícita, corrección, nueva versión |
| UI-CON-002 | Confirmar o discrepar | Empleado | RF-CON-001, FL-14 | Acuerdo propio, desacuerdo, estado bilateral, versión, autenticación reciente según política |
| UI-REP-001 | Reportes y exportación | RH/empleado según alcance | RF-REP-001/002, FL-15 | Diario/semanal, filtros, exportación privada |
| UI-PRI-001 | Aviso laboral y acceso histórico | Empleado/RH | RF-PRI-001/002, FL-03/16/17 | Recepción, versión, salida, privacidad |
| UI-AUD-001 | Auditoría laboral | Responsable con permiso específico | RF-AUD-001/002, FL-13/15/23 | Eventos, delegación, configuraciones, exportación |
| UI-TER-004 | Modo residente / kiosco portátil | Residente | RF-TER-003, FL-25 | Obra seleccionada, terminal autorizada, salida con reautenticación, online/offline |
| UI-TER-005 | Captura asistida | Residente | RF-TER-002/003, FL-25/27 | Empleado, motivo, actor, evento, confirmación pendiente, sin impersonación |
| UI-OFF-001 | Preparar dispositivo | Residente; titular en modo individual posterior D-055 | RF-OFF-001, FL-26 | Última descarga, vigencia, alcance, falta de espacio, no preparado; instalación no autoriza |
| UI-OFF-002 | Recibo local | Residente/trabajador | RF-OFF-002, FL-27 | Pendiente de envío, guardado fallido, folio local distinto del servidor |
| UI-OFF-003 | Cola y sincronización | Residente; titular sólo cola propia D-055 | RF-OFF-003, FL-28 | Pendientes, enviando, recibidos, conflictos, retry, sin conexión y aislamiento al cambiar cuenta |
| UI-OFF-004 | Conciliar conflictos offline | RH/residente delegado | RF-OFF-004, FL-28 | Hora declarada/recepción, duplicado, autorización cambiada, resolución y evidencia |
| UI-CEN-004 | Seleccionar contexto de obra | Empleado/residente según alcance | RF-CEN-002, RF-JOR-002, FL-29 | Obra A/B, asignación válida, fuera de alcance, jornada abierta |

| UI-CEN-005 | Reasignar placa y revisar historial | Admin autorizado (propuesta inicial) | RF-CEN-004, FL-30 | Origen/destino, impacto, confirmación, nueva asignación pendiente; conflicto de versión |

## Orden de diseño propuesto

1. Mantener los wireframes DA-01 existentes; revisar capturas de Codex al cerrar DA-01A. No confundir capturas con wireframes aprobados.
2. Priorizar UI-ORG-003, UI-ADM-002 y UI-CEN-001–003 para el residente y el piloto de CPQ. UI-CEN-003 se ha ilustrado conceptualmente en la conversación; valores 50 m y precisión ±8 m son ficticios, no configuración aprobada.
3. Vinculación, checador, terminal, ubicación y contingencia; después horarios/descansos, reportes, aclaraciones y confirmaciones. UI-NOT-001 se incluye en MVP (D-044); su comportamiento técnico queda sujeto al estudio AT-NOT-01.
4. Diseñar variantes y pruebas por proceso; actualizar inventario conforme se concreten los protocolos técnicos de D-045–047 ya aprobadas en producto. Priorizar kiosco, captura asistida, cola y conciliación junto al checador; D-046/047 aprobadas en producto: residente primero y vigencia empresarial configurable, inicialmente 24 horas a probar. No bloquear DA-01A.

## Almacenamiento

Guardar este inventario en `docs/asistencia/`. No es necesario exportar todavía las ilustraciones de conversación. Cuando se apruebe cada wireframe, almacenar el SVG o PNG exportado en `docs/asistencia/ux/wireframes/<grupo>/<ID>_v01.svg` (o `.png`); mockups en `docs/asistencia/ux/mockups/<grupo>/`. Mantener enlace/referencia a Figma y anotaciones de estados y permisos. Las capturas reales de Codex son evidencia de implementación, no sustituyen la aprobación visual.

## Primer lote de wireframes V05

Borradores importables a Figma: UI-CEN-001, UI-CEN-002, UI-CEN-003, UI-CEN-005 y UI-NOT-001. Ver `02_WIREFRAMES_OBRAS_NOTIFICACIONES.md` y `ux/wireframes/obras_notificaciones/`. No representan interfaz actual ni mockup aprobado. Guardar archivos como candidatos de diseño V01 y conservar futuras revisiones por versión.

## Estado de implementación al cierre local de DA-01B

UI-EMP-001/002/003 y UI-AUT-001–005 cuentan con implementación local en los límites de A/B: perfil, contacto propio, login, invitación/aceptación, número con empresa y recuperación. Ver rutas, 28 capturas y pruebas en `DA01B_IMPLEMENTACION.md`; los estados conceptuales futuros no se dan por implementados. UI-ADM-002 no está implementada: reservar un número/invitar no crea expediente ni relación laboral. UI-VIN, UI-TER, UI-CEN, UI-HOR y UI-JOR permanecen en diseño. D-051–054 añaden plantillas/excepciones, tolerancias sin alterar hora real, revisión de posibles horas extra y traslado opcional sin cerrar jornada; no cambian IDs ni autorizan código en este incremento.

## Consolidación de variantes D-055–058 y diseño 5.02

A/B aceptados localmente; sin publicación. D-055/056 aprobadas en producto; D-057/058 propuestas futuras. Se conservan archivos anteriores y IDs, incluidos los SVG aportados por el propietario; las hojas PNG de revisión son diseños estáticos, no capturas de interfaces implementadas.

| ID existente | Variantes fuente | Estado / aplicación |
|---|---|---|
| UI-ORG-002 | `politicas_offline/UI-ORG-002_v01_politica_offline.svg`, `UI-ORG-002_v01_politica_avanzada.svg` | D-055: tres políticas y avanzada; diseño futuro, individual inicialmente deshabilitado. |
| UI-OFF-001/002 | `politicas_offline/UI-OFF-001_v01_individual.svg`, `UI-OFF-002_v01_individual.svg` | Preparación personal y recibo pendiente; sin autorización por instalar PWA. |
| UI-ORG-002 | `dominio_laboral/UI-ORG-002_v01_patronal.svg` | Diseño mínimo 5.02: varias entidades/nombres versionados; RFC, avisos y políticas operativas no se implementan en este corte. |
| UI-ADM-002 | `dominio_laboral/UI-ADM-002_v02_ficha_laboral.svg` | Diseño 5.02: persona/número, periodos, asociación/cuenta y concesión separados; sin centros, horarios, dispositivos o captura asistida operativos. |
| UI-ORG-003 | `dominio_laboral/UI-ORG-003_v01_delegacion.svg` | Delegación por centros futura; no permiso organizacional amplio para residentes. |
| UI-PRI-001 | `dominio_laboral/UI-PRI-001_v01_editor.svg`, `UI-PRI-001_v01_recepcion.svg` | Futuro aviso versionado; texto exacto y recepción separados de consentimiento/conformidad. No aviso jurídico publicable. |
| UI-VIN-003 | `dominio_laboral/UI-VIN-003_v01_dispositivos.svg` | Futuro listado/revocación propios; D-057 es propuesta de ventana, no tercer modo autorizado. |
| UI-CH-003 | `dominio_laboral/UI-CH-003_v02_temprano.svg`, `UI-CH-003_v02_tolerancia.svg`, `UI-CH-003_v02_tardanza.svg` | D-058 propuesta: mensajes contextuales respetuosos; diferenciar persistencia y clasificación, conservar hora real. |
| UI-CH-001 | `dominio_laboral/UI-CH-001_v02_salida_anticipada.svg` | D-058 propuesta: confirmar/cancelar sin bloquear salida ni inventar un marcaje al cancelar. |

Rutas relativas de variantes dentro de `ux/wireframes/`, conservando el directorio de la primera variante en cada fila. Fuentes: [dominio y respuestas](02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md), [offline y UX](DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md) y [propuesta 5.02, sección 10](502_PROPUESTA_TECNICA_DOMINIO_LABORAL.md).

**Regla UX transversal D-056:** operación habitual visible; engrane Configuración avanzada con texto/nombre accesible, teclado, foco/retorno y cancelación. Política efectiva, errores, incidencias, derechos, límites, pendientes y contingencias fuera del panel oculto. Probar 320/390 px y escritorio; reutilizar componentes/marca real Acerca y conservar variantes al revisar.

**Revisión posterior de B:** unificar identificación visual duplicada de organización; mejorar selector de las tres modalidades de login; consolidar recuperación detrás de un único acceso. Sólo backlog documental: no se modifica B ni sus capturas en 5.02 por estas observaciones.


## Corte implementado 5.02 y navegación D-059

Pantallas mínimas locales de UI-ORG-002, UI-ADM-002 y expediente personal implementadas con autorización P502-01–08; capturas reales de siete superficies a 1440/390/320 px en [502_IMPLEMENTACION.md](502_IMPLEMENTACION.md). Esto no aprueba ni implementa las variantes completas futuras, dashboard, delegación, avisos, dispositivos o checado.

Sidebar Operación: Agenda → **Control de asistencia** → Fidelización → Leads → Menús → Micrositios → Smart Links → Tarjetas. Sólo se muestra el enlace laboral a contexto habilitado y gestor con facultad; no herencia comercial. Navegación interna: Empleados, Entidades patronales, Accesos personales. D-056 conserva visibles tareas frecuentes/estados críticos y agrupa ajustes especializados en Configuración avanzada accesible. Integración comercial definitiva pendiente.
