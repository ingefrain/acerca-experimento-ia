# ACERCA Asistencia — Visión del producto

**Versión:** 0.5 · **Fecha:** 28-11-2026 · **Estado:** visión consolidada con D-041–D-047 aprobadas en producto; implementación sujeta a puerta técnica.  
**Destino:** `docs/asistencia/00_VISION_PRODUCTO.md`

## 1. Qué es

Solución SaaS modular dentro de Acerca que permite a organizaciones mexicanas registrar y consultar electrónicamente la jornada laboral, administrar excepciones, generar evidencia y facilitar reportes. No es nómina, ERP ni sistema integral de recursos humanos. Se podrá contratar sola o junto con otros módulos, conforme al diseño comercial futuro. La arquitectura propuesta es un subsistema laboral delimitado en Laravel/PostgreSQL, con infraestructura transversal compartida y datos laborales separados de Fidelización.

## 2. Problema y valor

Empresas que dependen de papel, hojas de cálculo, sistemas propietarios o información dispersa necesitan registrar horarios de forma consistente, recuperar evidencia, resolver omisiones y reducir tareas manuales. El trabajador necesita conocer sus propios registros, conservar comprobantes y manifestar discrepancias. La reforma laboral de 2026 ofrece una oportunidad de mercado vinculada al registro electrónico, pero el producto no debe presentarse como certificado hasta validar disposiciones aplicables, operación y evidencia.

## 3. Usuarios y experiencia

Propietario/administrador de organización: configuración y asignación de responsables autorizados. RH: altas, horarios, incidencias, reportes y revisión. Supervisor y residente de obra: operación limitada al personal y centros expresamente autorizados. El administrador autorizado crea obras, asigna responsables y fija límites de geocerca. El residente podrá dar altas laborales, emitir invitaciones autorizadas y configurar puntos y radios dentro de límites de sus obras, sin crear obras, administrar cuentas globales ni acceder a otras obras por defecto. Empleado: marcaje, comprobante, portal autenticado, historial, aclaraciones y conformidad. ACERCA: contratación y soporte con acceso laboral excepcional y controlado. Terminal: principal técnico de captura, sin permiso para consultar expedientes.

Un trabajador no necesita app nativa ni correo obligatorio. Una cuenta puede tener varias organizaciones y funciones administrativas. El portal personal utiliza login existente extendido a nombre de usuario, correo o número laboral + empresa. Activación por invitación de correo o QR; recuperación supervisada y reforzada independiente para cuentas multiempresa. Identidad visual con logo y colores de empresa. La vinculación por navegador y segunda cookie se limita a marcajes, con política automática o supervisada. Alternativa sin teléfono personal desde el piloto.

## 4. Alcance candidato del MVP

Organizaciones, entidad patronal, centros/departamentos, empleados y relaciones laborales, identidad y recuperación, avisos laborales, puntos NFC/QR, credencial revocable, geocerca opcional, terminal compartida/asistida y QR dinámico desde el MVP. Captura de inicio/fin de jornada y descansos, horarios fijos/nocturnos versionados, descansos fijos o flexibles acumulativos con avisos (Web Push voluntario como canal compartido del MVP, D-044), cálculo básico diario/semanal con omisiones, aclaraciones y ajustes separados, confirmación explícita bilateral sobre la misma versión, desacuerdo y reportes y exportación privada. Contratación/activación del módulo, conservación y acceso histórico, respaldo/contingencia y pruebas de aislamiento.

Arquitectura preparada para varias entidades patronales; piloto una. Confirmación configurable semanal por defecto. Centros permanentes y obras temporales con asignaciones históricas. No cerrados: horarios rotativos complejos, detalle de trabajo en campo/traslados, formatos técnicos STPS y plazos de conservación. Decidir con requisitos y piloto. No incluir nómina, biometría centralizada, seguimiento GPS continuo, aplicaciones nativas ni nuevas dependencias por defecto. No eliminar tiempo trabajado por reglas de horario ni interpretar error de GPS como falta.

## 5. Experiencia principal

```mermaid
flowchart TD
 A[Empresa habilita Asistencia] --> B[Registra centros, empleados y políticas]
 B --> C[Invita y activa cuenta]
 C --> D[Vincula navegador o usa terminal alternativa]
 D --> E[Registra inicio, descanso y salida]
 E --> F[Consulta jornada y recibe comprobante]
 F --> G{Hay discrepancia?}
 G -- Sí --> H[Aclaración y ajuste trazable]
 H --> I[Manifestación sobre versión exacta]
 G -- No --> I
 I --> J[Reporte y recuperación autorizada]
```

Flujo candidato; ni un clic, ni la cookie ni un hash garantizan por sí solos pleno valor probatorio. Conservar originales, ajustes, versiones y medios de autenticación; sin aprobación tácita.

## 6. Directrices de calidad y comercialización

Sencillez de onboarding (incluye empleados sin correo), privacidad por finalidad, permisos por tenant y sujeto, seguridad de invitaciones, idempotencia, hora servidor, respuesta tras commit, disponibilidad y contingencias. No depender de equipos propietarios. Ofrecer placas físicas NFC/QR y terminales opcionales, no imponer venta de hardware. No fijar precios o capacidad del VPS sin estudio y pruebas. Recuperación de registros independiente de suspensión comercial según política aprobada.

## 7. Indicadores de éxito del piloto

Tasa de marcajes confirmados, tiempos de respuesta en pico, incidencias por ubicación/conectividad, recuperación de cuentas/dispositivos, tiempo de preparación de reportes, facilidad de uso, pruebas de aislamiento, restauración y consistencia de cálculos. Definir objetivos cuantitativos con cliente y evidencia. Probar primero en local/DEMO con datos ficticios; piloto real requiere autorización de datos y revisión jurídica, en paralelo al mecanismo existente.

## 8. Próximas decisiones

D-016–D-022 aprobadas. D-023–D-027 incorporan marca empresarial, descansos acumulativos, avisos, obras y corrección del antecedente de email. D-029–D-036 confirmadas según registro; D-037 incorpora al residente, D-038/D-039 se concretan con D-041–D-044: alta administrativa de obras, reutilización de placas, límites administrados de radio y Web Push en MVP. Consultar `REGISTRO_DECISIONES.md`. Visión no autoriza implementar funcionalidades no aprobadas.

## 9. Referencia operativa del piloto

CPQ Concreto es una constructora, aún no registrada en Acerca. Se propone un centro laboral por obra, independiente de la obligación de crear una sucursal comercial. Centros con vigencia, responsables, puntos y políticas de captura; conservar historial al cierre. Datos D-035 aportados por propietario: ~6 trabajadores, hasta 30; 2 obras actuales, hasta 6 variables en la semana; un residente; 07:00–17:00, comida habitual 13:00–14:00, a veces variable u omitida; conectividad insuficiente o inexistente; lista en libreta y traslados frecuentes. Razón social, RFC, días de trabajo, condiciones legales de descanso y equipos por verificar. Piloto real condicionado a autorización, normativa, privacidad y pruebas; nunca activar en producción por este documento.

Grupo Talento aporta un caso de descansos acumulativos: históricamente varios, actualmente dos flexibles y bolsa de una hora. El ERP muestra estado de descanso abierto. Acerca mostrará estado y tiempo, y podrá notificar por correo al agotarse si existe contacto verificado; Web Push incluido en MVP como canal adicional sujeto a compatibilidad y aceptación; futuro WhatsApp. No restar automáticamente todo descanso ni cerrar por reloj. El cómputo laboral requiere reglas jurídicas. El caso no se atribuye a CPQ ni constituye límite universal.

## 10. Operación en obra y avisos sin correo

El residente autorizado podrá incorporar trabajadores y configurar un punto fijo mediante su móvil. Una placa QR impresa, enmicada o acrílica puede portar una URL opaca estable: las coordenadas y políticas residen en el servidor. La placa no es una credencial personal; su lectura no modifica su configuración ni demuestra presencia por sí sola. Un traslado de placa o cambio de coordenadas debe ser una operación autenticada, auditada y versionada. D-042 permite reutilización: código/URL estables, asignaciones con vigencia, nueva configuración antes de activar, referencia histórica en cada evento. El responsable de reasignar se propone inicialmente administrador; delegación adicional por decidir.

D-044 aprueba Web Push como canal transversal de Acerca en el MVP, con primer caso de uso laboral (recordatorios de descanso y pendientes). No exigir correo ni notificaciones para checar. No se presupone que todos los teléfonos soporten push o que su propietario tenga un correo personal accesible. En iOS/iPadOS el uso de Web Push requiere una web app añadida a la pantalla de inicio en versiones compatibles; el portal seguirá operando sin instalación ni push. Ver `AT_NOT_01_WEB_PUSH.md`. No se promete entrega inmediata ni se usa la notificación como evidencia de asistencia.

## 11. Continuidad operativa en CPQ

D-033 admite número/PIN y credencial QR/NFC en terminal compartida, más captura asistida. D-031 permite seleccionar por empresa entre obras asignadas con vigencia y cualquier obra activa autorizada del tenant. Una jornada pertenece a la relación laboral: los traslados no la dividen automáticamente. D-034 requiere confirmaciones expresas de empleador y trabajador de la misma versión, no una publicación unilateral. D-032 permite descansos fijos y flexibles, con aviso de agotamiento y previo opcional. D-029/030/036: código corto de empresa, recuperación independiente con códigos personales, correo personal verificado para acceso/recuperación y correo de cargo sólo contacto.

Decisiones aprobadas D-045–047: terminal portátil aprovisionada en el móvil del residente, captura asistida con actor real y trabajador distintos; sin impersonación. Estudiar cola digital offline de alcance limitado, preferentemente IndexedDB, con sincronización posterior y conciliación, sin exigir Internet a cada trabajador para operar mediante esa terminal. PostgreSQL conserva evidencia definitiva. No prometer que el reloj local, GPS o permiso descargado equivale a comprobación online. No depender exclusivamente del almacenamiento del navegador: libreta de contingencia y regularización documentada si terminal no disponible o almacenamiento perdido. D-041–044 están aprobadas en producto. Offline comienza en el residente; la captura individual queda para después. La vigencia será configurable por empresa, con 24 horas como hipótesis inicial sujeta a pruebas. El protocolo técnico sigue pendiente; no confundir incorporación de Web Push con autorización de captura offline. Ver AT_OFF_01_CAPTURA_OFFLINE.md y 07_ESCENARIOS_PILOTO_CPQ.md. No ampliar DA-01A/B con offline ni push.
