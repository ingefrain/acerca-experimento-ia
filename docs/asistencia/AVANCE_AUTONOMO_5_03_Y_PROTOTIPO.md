# Avance autónomo — 5.03 y prototipo
28/11/2026, Ciudad de México. Trabajo exclusivamente en C:/xampp/htdocs/acerca/site. Base Git 7b56174; cambios anteriores preservados, sin add/commit/push. No se utilizó ni eliminó el worktree auxiliar.

## Resultado por actividad
| Actividad | Estado real |
|---|---|
| A: diseño 5.03 | Propuesta preparada; privacidad y autoridad pendientes de aprobación |
| B: portal | Mejora parcial implementada localmente, apagada por defecto |
| C: componentes | Tres componentes Blade y primitivas HTML/JS reutilizables del prototipo |
| D: prototipo | 32 pantallas representativas navegables, tres recorridos, galería de 142 referencias; no aceptación completa de fase 03 |
| E: 5.04–5.06 | Tres propuestas concretas, sin backend ni migraciones |
| Operación | Lectura local de Stop; respaldo programado todavía futuro |

## Funcionalidad real
Nueva bandera attendance.portal_enabled=false, adicional a attendance/identity/labor y lista de organizaciones. Mi espacio ofrece entrada al expediente y al selector existente sólo cuando se habilita. La pantalla propia incorpora navegación contextual y explicación de acceso histórico. La consulta permite mostrar asociaciones revocadas del mismo titular/tenant/identificador legítimo sin revelar expediente, patronales o acciones de reactivación. Pendientes y aceptadas conservan servicios/contratos anteriores. Grant retirado o revocado sigue denegando acceso.

No se crearon rutas, capacidades, tablas ni migraciones. No cambió autenticación, aceptación, contraseña, relación laboral, administración o numeración. La nueva lectura conserva el filtro de identificador ligado: una asociación cuyo alias ya no sea legítimo no se revela para completar visualmente una lista. Los eventos de acceso siguen sin ser marcajes.

Componentes Blade: state (texto de estado), notice (panel con título) y advanced (details/summary). Los dos primeros se utilizan en las vistas modificadas; advanced queda disponible sin nueva ruta. No se alteró CSS global. Marcador local: **#0369A1 🪷**, sin publicación.

## Simulación
[Abrir prototipo](ux/prototipo/index.html) y [README](ux/prototipo/README.md). Se abre directamente en navegador, sin instalar dependencias ni arrancar Laravel. Usa assets y tokens reales de public/assets/admin/admin.css: violeta #7A3CFF, variables de superficies y tipografía system-ui; no el color del marcador.

Trabajador: entrada simulada, dos empresas, expediente de ejemplo, vinculación automática/supervisada ilustrativa, entrada/descanso/regreso/salida, comprobante, historial, aclaración y manifestación sobre versión ficticia.
Residente: obras, terminal, QR decorativo no escaneable, asistida, preparación/captura local, sincronización y conciliación de ejemplo.
Administrador: dashboard/jornadas derivan eventos simulados; empleados, patronales, placas, horarios, descansos, incidencias, ajustes y auditoría usan listas/borradores representativos con filtros; obras, reportes, privacidad, permisos y capacidades tienen paneles particulares.

Las pantallas administrativas **no reproducen toda la lógica de sus mockups**: no hay cálculo de jornadas, edición de alcances reales, reasignación transaccional, exportación, firma, resolución legal, tarifas ni historial probatorio. La comparación de versiones y manifestaciones es ilustrativa. La cola está en memoria, no es offline durable; recargar/reiniciar descarta únicamente datos ficticios. La secuencia de jornada es un recorrido guiado, no una política laboral implementada. No se declara equivalencia funcional con los 142 SVG.

Primitivas: tarjetas, navegación, formularios/selecciones, tablas desplazables, filtros, detalles avanzados, diálogo nativo, estados, lista temporal de eventos, comprobante ficticio, comparación de versiones, desacuerdo, alertas y vacíos. Sin framework, GPS, cookie laboral, servicios externos, Mercado Pago o Telegram. CSP connect-src none/form-action none; formularios manejados sólo en memoria. El rótulo SIMULACIÓN permanece en todas las pantallas. Reinicio pide confirmación.

[Galería de 142 referencias](ux/prototipo/galeria.html), generada desde el inventario sin repetir auditoría de 390 archivos. Se consultaron los ocho documentos de lote y SVG representativos de checado, cola offline y recepción. UI-EMP carece de mockups específicos según inventario: las mejoras conservan las interfaces A/B/5.02 como referencia, sin inventar aprobación visual.

## Pruebas ejecutadas
| Verificación | Resultado |
|---|---|
| Nuevas pruebas SQLite :memory: | 3 pruebas / 32 aserciones |
| Regresión focalizada A/B, dominio/vistas 5.02, navegación y perfil, más 5.03 | **92 pruebas / 1.271 aserciones, PASS** |
| Navegación real Edge headless | **108 combinaciones**: 32 pantallas de prototipo + 4 Blade, a 1440/390/320 px, sin overflow de documento |
| Interacciones | **11 comprobaciones**: ciclo jornada, transición inválida, separación empresa, vinculación, preparación offline, sincronización repetida, aclaración, cancelación/confirmación, versión, reinicio y QR sin red |
| Capturas | **21 PNG**, tres superficies prototipo y cuatro Blade en tres anchos |
| Sintaxis | PHP lint controlador/test/configuración; node --check; git diff --check sin errores |

Comando: php vendor/phpunit/phpunit/phpunit --colors=never --do-not-cache-result --filter '(PersonalPortal503Test|EmployeeAccessTest|EmployeeAccessViewsTest|EmployeeIdentityTest|EmployeeIdentityViewsTest|LaborDomainTest|LaborViewsTest|AdminNavigationTest|ProfileMenuTest)::'.
Las suites históricas conservan aserciones de aislamiento, roles, CSRF y estados; no se deshabilitaron controles. Se añadieron negativas para pendiente/revocada sin expediente, bandera apagada y grant revocado. [Regresión — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [focalizadas — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [navegación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Se detectó y corrigió min-width del menú móvil antes del resultado final; no se relajó el límite de ancho. Se verificó visualmente trabajador móvil, expediente histórico móvil y administrador escritorio. Las capturas Blade provienen de respuestas reales de Laravel bajo SQLite, exportadas con CSRF ficticio; el preview sólo sirve archivos permitidos, no PHP. No son pantallas publicadas.

No se ejecutó PostgreSQL: no hay esquema, constraints, transacciones ni escritura de dominio nuevos. La portabilidad de la lectura y validación integral PostgreSQL siguen pendientes antes de publicación. Esta batería focalizada no es la suite total del repositorio ni sustituye pruebas físicas, lector de pantalla, accesibilidad integral o aceptación del propietario.

## Capturas representativas
- [Mi espacio, escritorio — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Asociación revocada, móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Consulta histórica, móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Trabajador simulado, móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Terminal simulada — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Administrador simulado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Archivos
Modificados: config/attendance.php, config/acerca.php, app/Http/Controllers/LaborController.php, resources/views/employee/home.blade.php, resources/views/labor/personal.blade.php y adenda del Plan Maestro. Layout employee inspeccionado y preservado.

Nuevos: resources/views/components/labor/{state,notice,advanced}.blade.php; tests/Feature/PersonalPortal503Test.php; tests/Support/portal503-{preview,visual}.cjs; docs/asistencia/ux/prototipo/{index.html,prototype.css,prototype.js,galeria.html,README.md}; cuatro propuestas, este informe y evidencias 503. [Manifiesto de entrega — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). El baseline contiene hashes previos de los archivos inspeccionados; no es una copia de secretos ni del checkout.

## Propuestas, riesgos y decisiones
- [5.03 portal/privacidad](503_PROPUESTA_TECNICA_PORTAL_PRIVACIDAD.md): tres tablas candidatas, acuse versionado, separación recepción/consentimiento/conformidad, políticas y autoridad. Sin texto legal publicado.
- [5.04 navegador](504_PROPUESTA_TECNICA_VINCULACION.md): credencial independiente, dos modos D-015, revocación y concurrencia; D-057 evaluada como propuesta, TTL pendiente.
- [5.05 centros/puntos](505_PROPUESTA_TECNICA_CENTROS_PUNTOS.md): modelos, asignaciones/placas históricas, scopes y transacciones; política de simultaneidad/geografía pendiente.
- [5.06 marcajes](506_PROPUESTA_TECNICA_MARCAJES.md): originales/recibos/stream, idempotencia y revalidación; máquina de estados y casos excepcionales pendientes.

Decisiones necesarias: autoridad inicial y revisión de responsables; capacidades de publicación y recepción; textos/finalidades/retención/canal de derechos; prueba adicional para acuse; TTL y política de dispositivos; scopes residente y centro; selección de relación simultánea; salida sin entrada y reconciliación. Se recomienda completar el contrato de privacidad 5.03 antes de autorizar 5.04, luego centros y primer checado online. No hay permisos provisionales ni bypass.

## Comprobaciones operativas y conservación
Lectura a las 23:44 del 28/11 (05:44 UTC del 29): respaldo de las 03:00 locales todavía futuro; no se accedió al VPS ni se generó respaldo manual. El notificador sólo conserva aceptación de la prueba 267; no hay evidencia nueva de Stop real. No se envió notificación. [Lectura — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

No se tocaron bases habituales, credenciales, Proyecto Base, infraestructura, respaldos, despliegues ni el worktree auxiliar. Se conservan los cambios previos A/B/5.02/Telegram/operación. El preview y perfil temporal de esta prueba se retiran al cierre; las capturas solicitadas se conservan.

## Único prompt propuesto para continuar
> ACERCA — Revisión y siguiente corte local de 5.03. Revisa AVANCE_AUTONOMO_5_03_Y_PROTOTIPO.md y las cuatro propuestas. Mantén todo apagado por defecto y conserva cambios existentes. Antes de implementar privacidad, presenta una revisión final que concrete autoridad de publicación, prueba de recepción, alcance histórico, formato y conservación del documento y facultades; incorpora únicamente las decisiones que yo apruebe expresamente. Prepara el paquete exacto de migraciones y pruebas para aprobación, sin crearlas ni ejecutarlas todavía. Continúa las mejoras UX del prototipo y del portal que no dependan de esas decisiones, con datos ficticios y SQLite en memoria. D-057 sigue propuesta; no implementar backend 5.04–5.06, permisos provisionales, textos legales ficticios, notificaciones, pagos ni despliegues. Entrega el paquete revisable y sus pendientes en un solo cierre, sin commits/push.
