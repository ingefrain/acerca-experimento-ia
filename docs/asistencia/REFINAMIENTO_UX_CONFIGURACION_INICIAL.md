# Refinamiento UX de incorporación, navegación y configuración inicial

**29/11/2026 · Implementación local aislada en localhost:8820.** Se completaron los ajustes autorizados sin integrar cambios en el checkout original, el worktree auxiliar o la evaluación del propietario en 8810. No hay paquete de publicación, commit, push, despliegue ni migración persistente. El esquema de la copia sigue en 91. Marcador de sus fuentes: **#0E7490 🛠️**; no se modifica el marcador de otros entornos. El marcador conserva su presentación existente, visible únicamente para roles internos; las capturas de responsable muestran el panel cliente.

## Resultado

| Área | Implementación comprobada |
|---|---|
| Layout | `layouts/labor-admin` extiende el panel administrativo compartido; mismo sidebar, cabecera, avisos y tokens. Patronales, empleados, horarios, obras/puntos/placas, privacidad, vinculaciones, facultades, geolocalización, gestión de terminales, jornadas e incidencias permanecen en gestión. Las consultas propias conservan el portal del trabajador y las terminales operativas su pantalla móvil. |
| Navegación | Grupos compactos Equipo, Organización, Operación, Revisión y Preferencias. Un grupo abierto, opciones superpuestas, sección activa, cierre exterior/Escape y foco. Portada sin título ni enlaces repetidos; selector de organización sólo cuando existen varias opciones. No se cambian permisos por elegir layout. |
| Avisos | Mensajes de éxito emitidos una sola vez por el layout compartido. Los detalles de errores conservan su contexto. |
| Privacidad | Acceso directo en Organización y ficha patronal; directorio filtrado por facultad. Generador y vista previa reutilizados de Fidelización, con finalidades laborales y texto provisional explícito. Guardar borrador, revisar y publicar siguen separados; no se alteraron servicios de inmutabilidad, publicaciones o recibos. |
| Horarios | Formulario general, aplicación uniforme, personalización semanal en modal, turno nocturno explícito, campos condicionales de descanso y offsets, tolerancias avanzadas. Reabrir un horario personalizado conserva sus diferencias. |
| Zonas | Selector de ciudades/regiones IANA mexicanas, CDMX predeterminada. Validación del servidor; conserva zonas previas de relaciones, versiones y borradores de la misma organización. Sin GPS ni reasignación silenciosa de contextos. |
| Confirmación | Modal recibe la vista previa real del backend, conserva sello y comando; Guardar revalida permiso, revisión e idempotencia. Detalle de programación, personas, vigencia de asignación y excepciones. Cancelar conserva formulario. Guardar sin asignar genera versión disponible, no borrador. |
| Asistente | `LaborSetup` consulta exclusivamente datos y facultades actuales; no persiste porcentajes ni introduce bloqueos. Requisitos, recomendaciones, condicionantes y opciones distinguidos. Detalle por obra y trabajador, colapso inicial cuando las comprobaciones aplicables están completas. |

## Patrones reutilizados

- Panel `layouts.admin`, navegación y menú de perfil existentes, avisos compartidos y tokens semánticos. Sólo una navegación lateral administrativa.
- Agenda: modal nativa `dialog` y patrón de personalización de semana de `admin/agenda/setup-week`; conserva edición fuera de la confirmación final.
- Fidelización: `admin/legal/privacy-generator` y `public/assets/legal/privacy-editor.js`, con generación guiada y vista previa segura de texto. La variante laboral no añade finalidades comerciales por defecto.
- Agenda/Fidelización: concepto de preparación por pasos y detalle progresivo. Se evita trasladar su afirmación comercial de “100% listo” al cumplimiento laboral o jurídico.
- No se introduce un sistema visual, estructura de datos o ciclo de vida nuevos. Las decisiones estructurales pendientes permanecen en las propuestas existentes.

## Semántica del asistente

La identidad y relaciones se observan en su organización; privacidad se filtra por patronales autorizadas; horarios cuentan versiones selladas disponibles, no borradores. Las obras muestran puntos activos con placa actual; las asignaciones consideran vigencias y políticas de centro. El horario sigue siendo recomendado, no un requisito para declarar hechos.

Los métodos describen la política de vinculación vigente y aclaran que no equivalen a credenciales personales preparadas. La captura asistida no necesita navegador personal. La política geográfica exigida muestra pendiente cuando falta una geocerca o su radio no cumple los límites actuales. Una persona sin facultad no recibe enlaces/datos de ese ámbito ni un falso estado positivo.

Terminales y offline son opcionales. Se cuentan recursos propios autorizados, revocaciones y vigencias; el paquete offline **no pierde su vigencia porque termine antes la sesión online de la terminal**. El asistente no afirma que una descarga exista en IndexedDB, que un dispositivo esté disponible ni que sus pendientes estén sincronizados. Esas comprobaciones se realizan en el flujo operativo. Los contadores no habilitan funciones ni sustituyen la autorización real.

## Pruebas y evidencias

Pruebas PHP ejecutadas con `phpunit.xml`, SQLite **en memoria**, clave efímera de proceso, correo/Telegram desactivados. No se usó la base persistente del propietario ni PostgreSQL remoto.

| Ejecución | Resultado |
|---|---|
| Configuración UX + horarios 5.09 + privacidad laboral/comercial + navegación + vistas personales | 92 pruebas, 962 aserciones; 0 errores/fallos |
| Jornadas 5.10 + incidencias 5.11 + terminales + conciliación offline UX | 73 pruebas, 601 aserciones; 0 errores/fallos |
| Comprobación final del asistente, catálogo, geocercas, paquetes offline y revocaciones | 12 pruebas, 103 aserciones; 0 errores/fallos |
| Portada final sin navegación duplicada | 13 pruebas, 77 aserciones; 0 errores/fallos |

Son **167 casos distintos**; las dos últimas ejecuciones repiten pruebas afectadas por ajustes finales. Informes [tests.xml — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [regressions.xml — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [setup-final.xml — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) y [navigation-final.xml — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Las nuevas pruebas comprueban consulta sin escrituras, revocación, no divulgación entre organizaciones o a cuenta personal, acceso directo autorizado a privacidad, separación de layouts, mensaje único, sello del servidor, guardado sin asignación, catálogo manipulado rechazado, zonas históricas conservadas, noche explícita, revocación de facultad, evolución real del asistente y vigencia/revocación offline. Las regresiones conservan contratos de programación, permisos, idempotencia, concurrencia y contextos históricos.

Navegador Edge real mediante CDP y perfil privado exclusivo, contra 8820: recorrido de revisión/cancelación/guardado y reapertura de personalización semanal; vista previa de noche aceptada; generación y guardado de borrador laboral sin publicación; directorio de privacidad dentro del panel; grupos exclusivos y teclado Enter/Escape; ausencia de desbordamiento horizontal a **320, 390, 768 y 1440 px**; filtros de galería y cambio de anchos de la referencia. Registro [browser.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Se conservan **120 capturas nuevas**, con diez pares antes/después en los cuatro anchos y estados adicionales de las modales, asistente, navegación y privacidad. Los datos ficticios del listado cambian por las operaciones reales del ensayo; no se presenta equivalencia exacta de contenido. Se revisaron visualmente muestras de navegación móvil, editor, confirmación, generador y portada. La verificación automatizada no sustituye pruebas humanas de teléfono o lector de pantalla.

Fallos encontrados y corregidos durante la revisión: una directiva Blade contigua impedía renderizar la confirmación; el generador compartido asumía un selector comercial ausente en el formulario laboral. El chequeo inicial de Enter omitía el texto de la secuencia nativa de teclado: se corrigió el arnés y la navegación nativa pasó sin introducir un manejador artificial. Se conservaron los resultados finales verificables; los registros detallados con HTML permanecen privados.

## Revisión y documentación

- [Referencia navegable de ocho recorridos](ux/configuracion-inicial-20261129/REFERENCIA.html).
- [Galería UX permanente y comparaciones](GALERIA_UX.html): evidencia histórica conservada, separando implementación local, mockups y DEMO.
- [Manual ilustrado y guiones de tutoriales](manual/CONFIGURACION_INICIAL_UX.md).
- [Inventario de fuentes y hashes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): sólo comparación documental; no es un manifiesto de publicación ni autorización de incorporación.

En el navegador de revisión quedaron horarios ficticios disponibles sin asignación y un borrador laboral ficticio guardado **sin publicar**. No se publicaron documentos jurídicos definitivos. No se alteró el entorno de aceptación del propietario para producir estas evidencias.

## Protección de la evaluación original

Se cotejaron **1.473 archivos de fuentes originales** con la referencia previa: ninguno cambió. No se leyeron/copiaron sus bases, sesiones, APP_KEY, almacenamiento o IndexedDB. El servidor 8810 continúa escuchando con PID 13184; no se detuvo ni reinició. 8820 continúa disponible con su identidad privada y SQLite independiente. No hubo acceso ni modificación de DEMO o producción.

Copia revisable: `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\site`. Accesos: `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\private\ACCESOS_REVISION.txt`. No se incluyen credenciales en la galería o informes. El iniciador existente `scripts/ux-refinement/Start-UxReview.ps1` se limita a esa copia/8820 y conserva el proceso si ya está disponible.

## Pendientes y límites

1. Revisión del propietario en 8820, especialmente simplicidad del horario y comprensión del asistente; contraste de los dos accesos en una cuenta dual y accesibilidad con lector de pantalla/teléfono reales.
2. Revisión jurídica del contenido que cada patronal decida publicar. La ayuda del generador y los contadores no certifican cumplimiento.
3. Reconciliar por separado cualquier incorporación futura al original; los cambios quedan exclusivamente en la copia. No hay preparación ni autorización de publicación derivada de este informe.
4. [Ciclo de vida de obras](PROPUESTA_CICLO_VIDA_OBRAS.md) y [5.12 manifestaciones](512_PROPUESTA_TECNICA_MANIFESTACIONES.md) siguen pendientes de implementación. No se añaden tablas, reglas de cierre/reapertura ni funcionalidades de 5.12.
