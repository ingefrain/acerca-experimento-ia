# CHECADOR ACERCA — Mockups 08: contratación y configuración comercial

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta visual estática. No es aprobación de tarifas, activación de servicio, publicación ni implementación.  
**Destino:** `docs/asistencia/03_MOCKUPS_CONTRATACION_COMERCIAL.md`, `docs/asistencia/ux/mockups/contratacion_comercial/`.

## 1. Alcance y fuentes

23 SVG editables (15 escritorio 1440 × 920; 8 móvil 390 × 844), siete láminas PNG y manifiesto SHA-256. Continuidad visual con los lotes 01–07: violeta, azul, fondo neutro, estados semánticos, Lato de referencia, logotipo temporal de las capturas anteriores y navegación del panel real. En las vistas de plataforma se utiliza el menú interno; en las vistas de organización, Mi plan. El canal de salida del trabajador se distingue del portal administrativo. Todos los escenarios y folios son ficticios, no corresponden a CPQ ni a pagos reales.

Fuentes de diseño consultadas: `00_PLAN_MAESTRO.md` (fases 02/03, 5.15); `01_ESPECIFICACION_REQUISITOS.md` (RF-ORG-001/002, RF-COM-001, RF-PRI-002); `01_DIAGRAMAS_FLUJO.md` (FL-01/02/17); `01_MATRIZ_PERMISOS.md`; `02_INVENTARIO_PANTALLAS.md`; `../AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md` (contratos, capacidades, aislamiento); `502_IMPLEMENTACION.md`; `../operacion/PRUEBAS_MERCADO_PAGO.md`; capturas del catálogo y menú de Acerca, `precios.txt` (estudio aportado, no aprobado). Se conservan los IDs originales: este lote son variantes de UI-ORG-001, con vínculos a las superficies de privacidad y operación. No se inventan rutas ni tablas.

La captura de Soluciones muestra siete productos agrupados en adquisición, conversión y retención. El mockup utiliza esas referencias visibles, no afirma que constituyan todo el catálogo. Operación y Control de asistencia se proponen como nueva capa y solución, no como entradas publicadas. La implementación local de 5.02 tiene banderas apagadas y permisos aprovisionados únicamente mediante fixtures. El catálogo comercial y los derechos contractuales definitivos siguen pendientes.

## 2. Inventario del lote

| Archivo SVG | Variante | Actor / traza |
|---|---|---|
| `UI-ORG-001_v01_mockup_catalogo_soluciones.svg` | Catálogo interno y nueva capa Operación | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_solucion_borrador.svg` | Identidad y puertas de activación | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_niveles.svg` | Niveles y capacidades comerciales candidatas | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_nivel_editor.svg` | Edición de métricas y precio pendiente | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_plan_combinado.svg` | Composición de plan multiservicio | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_plan_publicacion.svg` | Revisión de publicación y snapshots | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_habilitacion_piloto.svg` | Habilitación piloto sin bypass comercial | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_mi_plan.svg` | Mi plan y disponibilidad futura | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_comparador.svg` | Comparación de planes sin oferta pública | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_onboarding.svg` | Onboarding laboral y requisitos de captura | Organización y responsable autorizado · RF-ORG-002 / FL-02 |
| `UI-ORG-001_v01_mockup_capacidades_exceso.svg` | Consumo y exceso sin pérdida de registros | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_ampliacion_revision.svg` | Revisión de ampliación y nuevo snapshot | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_cobertura_finalizada.svg` | Vencimiento y salida documental | Organización / titular según alcance · RF-COM-001, RF-PRI-002 / FL-17 |
| `UI-ORG-001_v01_mockup_cobranza_conciliacion.svg` | Cobranza e idempotencia sin acceso laboral | Plataforma con permiso comercial · RF-COM-001 / FL-01 |
| `UI-ORG-001_v01_mockup_reduccion_revision.svg` | Revisión de reducción de capacidad | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_disponibilidad.svg` | Móvil · Mi plan y disponibilidad | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_trial.svg` | Móvil · Prueba de 30 días sin cargo | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_checkout.svg` | Móvil · Cotización y aceptación explícita | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_pago_pendiente.svg` | Móvil · Pago pendiente sin cobertura nueva | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_reactivacion.svg` | Móvil · Pago acreditado y cobertura reactivada | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_salida.svg` | Móvil · Canal de salida documental | Organización / titular según alcance · RF-COM-001, RF-PRI-002 / FL-17 |
| `UI-ORG-001_v01_mockup_movil_pago_rechazado.svg` | Móvil · Pago rechazado | Admin organización · RF-COM-001 / FL-01/17 |
| `UI-ORG-001_v01_mockup_movil_pago_desconocido.svg` | Móvil · Resultado desconocido y conciliación | Admin organización · RF-COM-001 / FL-01/17 |

## 3. Modelo comercial propuesto y límites de implementación

- **Solución:** Control de asistencia, nombre comercial provisional Checador Acerca, capa Operación candidata. Debe poder contratarse sola sin depender de Fidelización.
- **Nivel:** capacidades y condiciones versionadas de una solución. No equivale a otra suscripción. Métricas nuevas deberán incorporarse explícitamente a CommercialCapabilities, CommercialSolutionMetrics y a los servicios correspondientes.
- **Plan:** agrupación de soluciones y sus niveles, con un precio final y periodicidad definidos. El modelo auditado admite varias soluciones en el snapshot de una suscripción vigente por organización; no acredita contratos paralelos por módulo. Restaurantes es un ejemplo de composición, no una aplicación nueva.
- **Contrato:** snapshot efectivo, fecha/vigencia y condiciones aceptadas. Cambiar un catálogo no reescribe condiciones existentes. Todo cambio debe quedar explícitamente aceptado y trazable.
- **Ampliación/reducción:** propuesta con consumo, capacidad anterior/nueva, fecha efectiva y precio final antes de aceptar. No prorrateos, cargos ni upgrades automáticos sin política y autorización. No borrar expedientes, bloquear salidas por cuota ni cerrar obras artificialmente. Las capturas, conciliaciones pendientes y alternativas de contingencia requieren protección; la política contractual de suspensión es un asunto distinto de exceder cuota.
- **Puertas independientes:** disponibilidad técnica de la función, publicación del catálogo, cobertura contractual o piloto autorizado y permisos laborales/contexto. Un administrador interno no gana acceso a expedientes por gestionar el contrato. Un piloto no equivale a publicar la oferta. El onboarding comprueba requisitos en servidor, no sólo casillas visuales.

## 4. Precios y medición: decisiones abiertas

La escalera de `precios.txt` se representa como una hipótesis interna de investigación (no tarifa vigente): Cuadrilla 7 trabajadores/1 centro/1 administrador, $249; Obra 15/3/2, $399; Constructora 50/10/5, $899; Pro 150/sin tope comercial propuesto, $1,790; Corporativo por cotizar (el estudio propone 300+ y desde $3,200). Montos en MXN/mes, tratamiento fiscal todavía por confirmar. No se publican montos en las tarjetas de comparación de cliente; el total $399.00 MXN de los estados de checkout es un dato sintético de interfaz, no una cotización ni una afirmación de IVA incluido. No se incorporan descuentos, precios anuales ni ampliaciones definitivos. El estudio sugiere anual equivalente a diez meses, pero no está aprobado.

Antes de definir los contratos, decidir si la métrica es relaciones activas, trabajadores distintos con marcaje en un periodo, u otra unidad explícita. Definir identidad deduplicada, ventana y zona, retroactividad, registros tardíos/offline, periodos de contratación, recontrataciones y concurrencia. Medir centros simultáneos habilitados, no necesariamente cantidad histórica de obras; diferenciar obra, sucursal y entidad patronal. Considerar terminales, responsables, almacenamiento y soporte. No prometer límites técnicos ilimitados. Ejemplo candidato: 6 trabajadores y 6 obras pueden desbordar niveles por centro a pesar de tener una plantilla pequeña; validar en entrevistas antes de adoptar la escalera. Los contadores de empleados no son contadores de consumidores de Fidelización.

Prever capacidad contratada y consumo con corte/fecha visible, sin sumar ambiguamente eventos pendientes. Un exceso no genera por sí mismo cargo ni cambio de contrato; permitir al gestor revisar centros y solicitar ampliación. Diseñar control transaccional de altas cuando exista métrica aprobada, sin perder registros existentes o pendientes. Para modelos de conteo por periodo, la UI debe distinguir empleados registrados de trabajadores que cuentan para esa cuota y explicar cuándo se consolida el consumo.

## 5. Contratación, pagos y reactivación

Se preserva la política vigente de prueba gratuita de 30 días sin cobros durante el trial; su aplicación exacta a la nueva oferta (elegibilidad, inicio, fecha fin, conversión) deberá aprobarse. No reiniciar pruebas existentes por agregar una solución. Mostrar cotización vigente, importe final, moneda, desglose fiscal y periodo antes de cualquier consentimiento. Los botones del prototipo no crean órdenes. No recolectar PAN, CVV o credenciales del proveedor.

El protocolo de Mercado Pago documenta Checkout Pro mediante Orders API, estados y verificación del proveedor; no demuestra cobro recurrente automático. El flujo futuro debe reutilizarlo, no inventar una integración diferente. Pendiente/rechazado/desconocido no amplían cobertura por sí solos. Ante resultado desconocido se concilia la misma referencia antes de intentar otra compra. El retorno del navegador no acredita pago. Para acreditar una operación, validar importe, moneda, referencia, entorno, cuenta y evidencia del proveedor con controles de idempotencia. No aplicar una segunda cobertura por webhook duplicado. Un importe distinto, revisión obsoleta o conflicto de tenant se rechaza/controla; no se ajustan fechas manualmente para simular éxito. La vigencia reactivada se obtiene de la política contractual, no se calcula como una suma automática a la fecha actual. Las fechas de las láminas son ejemplos de un contrato hipotético.

Pago acreditado y cobertura aplicada se distinguen de permisos operativos: renovar el servicio no equivale a habilitar una credencial, restablecer asociación revocada ni recontratar trabajador. El cierre/vencimiento no elimina historia, no desactiva la cuenta global y no revoca otras organizaciones. El acceso histórico directo sigue sujeto a los controles de 5.02. Si la organización queda inactiva, no se crea bypass: se prevé un canal de entrega documental autorizado, identificación y alcance verificados (lote 07). No se fija aquí un plazo de conservación jurídico ni se publica un aviso real.

## 6. UX, accesibilidad y criterios de aceptación futuros

- Escritorio 1440 como referencia; móvil 390. Comprobar 320 px y tablet real al implementar; no afirmar validación de interacción o accesibilidad de SVG estático. Botones principales móviles de al menos 48 px cuando corresponda, foco, etiquetas y navegación por teclado en el prototipo funcional. Estados críticos en texto además del color; configuración avanzada sólo para opciones infrecuentes, no para impuestos, vigencia, restricciones o discrepancias de pago.
- Separar interfaz comercial interna, cliente administrador y empleado. Verificar tenant, sesión, facultad explícita, revisión, CSRF y autorización en servidor; denegación por defecto. No mostrar expedientes nominativos a un comercial.
- Regresión de las soluciones actuales, contratos legacy, onboarding, flags apagadas, prueba gratuita sin cargos, planes solos/combinados, incremento/decremento de capacidad, concurrencia, cambios no retroactivos, baja/suspensión, evidencia y conciliación de pagos. Reutilizar el protocolo operativo de pruebas sandbox y pago real únicamente cuando se autorice. No acoplar una demo UI a datos persistentes ni pasarela.
- Aceptar la implementación sólo con resultados en los motores/entornos autorizados, pruebas de aislamiento y aprobación UX. No autorizar comercialización por existencia de rutas o capturas.

## 7. Entrega

Láminas `REVISION_MOCKUPS_COMERCIAL_01.png`–`07.png`; SVG y `manifest_mockups_08.json` bajo `ux/mockups/contratacion_comercial/`. Se incluyen además `03_CIERRE_ETAPA_MOCKUPS.md` y `ux/INVENTARIO_DISENOS_ASISTENCIA.json`, aditivos. Ningún archivo previo se reemplaza. El cierre consolida los archivos existentes, identifica lagunas y prepara la siguiente revisión sin cambiar el Plan Maestro original ni declarar aprobaciones inexistentes.
