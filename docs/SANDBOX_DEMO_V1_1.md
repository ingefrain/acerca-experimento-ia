# Sandbox Demo V1.1 — restauración del baseline

Implementación y pruebas locales. Sin commit, push, deploy, migración remota, conexión al VPS ni reset remoto en esta fase. No se modificó acerca.mx ni se utilizó Mercado Pago remoto. El informe de ejecución V1 permanece como antecedente; no describe una ejecución de V1.1.

## A–B. Diferencia y semántica

V1 exigía que todas las filas originales existieran y mantuvieran su fingerprint, y rechazaba hijos nuevos. V1.1 protege la frontera demo/no-demo: las ediciones, altas secundarias y bajas dentro de esa frontera son cambios descartables que el reset puede restaurar.

El comando conserva el identificador `efra-demo-v1`, versión de dataset 1 y el contenido lógico de 30 organizaciones/323 filas. El plan informa `reset_semantics: "1.1"`. Las claves primarias y credenciales aleatorias se regeneran; no se promete igualdad física. La fecha base sigue siendo el día actual de la zona configurada, con fechas relativas y disponibilidad real.

## C–E. Modificadas, nuevas y eliminadas

`DemoBoundary` verifica primero el HMAC del manifiesto, la identidad de cada entrada y el run activo. El fingerprint del registro conserva el estado inicial, pero una diferencia en la fila actual se cuenta como `modified`. Una fila original ausente se cuenta como `deleted_by_user`. El dry-run no reescribe los fingerprints ni el registro.

Las organizaciones baseline están enumeradas explícitamente por sus entradas `organizations` firmadas. Las filas tenant-scoped se derivan sólo mediante la lista `TENANT`; los hijos sin organization_id se derivan mediante `CHILDREN`: enlaces de micrositio, categorías/productos, soluciones contractuales y pivots de servicios/profesionales. No se descubren tablas para borrarlas. Todas las FK se inspeccionan para rechazar cruces peligrosos, incluso entre tablas conocidas.

Una fila original que ahora pertenece a una organización protegida aborta: no se adopta desde su nueva organización ni se borra por mantener una PK histórica. Una fila demo nueva se cuenta como `new_demo`, aunque nunca se haya insertado en el registro de filas baseline.

Se consulta con Query Builder, sin scopes de soft delete. La comparación de esquema admite exclusivamente `deleted_at` adicional en tablas demo ya conocidas; no tolera tablas ni FK nuevas. Una fila soft-deleted sigue en el conjunto descartable. Las futuras migraciones de aplicación deben seguir aplicadas y reconocidas; esto no autoriza migraciones remotas.

## F. Raíces nuevas creadas desde la UI

Sin nueva columna ni tabla. Las entradas nuevas de raíz usan `logical_key = sandbox-root:organizations:ID` o `sandbox-root:users:ID`, con la misma identidad firmada y el mismo manifiesto del run. Son procedencia explícita, nunca un prefijo de nombre/slug/email.

`TrackSandboxDemoRoots` se aplica exclusivamente a las rutas existentes `admin.clients.store`, `admin.organizations.store` y `admin.members.store`, después de autenticación/contexto/autorización habitual. `DemoTracking` abre una transacción, toma el mismo advisory lock del reset y bloquea el run. Captura sólo eventos Eloquent **created** de Organization/User durante esa operación. Al finalizar guarda las raíces y actualiza la firma del manifiesto en la misma transacción. Un fallo revierte tanto altas como registro. No captura actualizaciones ni adopta filas previas.

Activación explícita futura: agregar `"track_new_roots": true` al archivo externo `/etc/acerca/efra-demo-authorized.json`, con los mismos valores reales, root como propietario y sin escritura del usuario web. La opción está deshabilitada si falta. El modo de tracking valida ruta, usuario Unix, archivo confiable, URL, base, host local y conexión efectiva igual que reset; permite PHP web y no exige workers detenidos porque no borra datos. **El comando de reset sigue exigiendo CLI y quiescencia.** No hay bypass por APP_ENV.

Hace falta un run baseline vigente antes de habilitar tracking. En la aplicación ordinaria sin autorización externa, los flujos se comportan como antes. Creaciones por SQL/CLI, otras rutas o antes de habilitar el modo no se adoptan automáticamente. Si se añaden futuros flujos de altas raíz, deben integrarse explícitamente.

## G. Protección de datos ajenos

- Usuarios: sólo son candidatos los originales registrados o los creados dentro del flujo autorizado. Para registrar uno nuevo debe tener membresías exclusivamente demo y no ser super_admin. Un usuario anterior, aun con una única membresía demo, no se adopta. Una membresía hacia un usuario protegido o desde una organización protegida hacia un usuario demo bloquea reset.
- Un usuario de procedencia demo al que se retiraron sus membresías puede limpiarse si no tiene ninguna referencia protegida: su procedencia no se pierde al eliminar la membresía. Nunca se elimina un super_admin. Las referencias de autor/auditor son excepciones explícitas salientes, no propiedad; el administrador emisor se conserva.
- Se revisan FK en ambas direcciones. Una fila protegida referenciando cualquier fila demo aborta, incluso si la FK haría SET NULL o CASCADE. Las únicas referencias salientes protegidas admitidas están enumeradas por tabla/columna: autores, plan y solución comercial.
- Catálogo, seis planes y plan_solutions se preservan. La compatibilidad de definición continúa estricta; una modificación incompatible aborta sin restaurarla automáticamente.
- Campos de proveedor, suscripciones no manuales, pagos no manuales, billing_operations/events y uploads `_path` asociados a demo abortan. No se eliminan archivos.
- Datos legales, consentimientos y solicitudes de privacidad no están en la lista de borrado. Si referencian demo, aborta; los demás se preservan.
- Las sesiones y tokens de recuperación actuales de usuarios inequívocamente demo se descartan mediante listas explícitas, sin inspeccionar ni imprimir payloads. No se borran sesiones del administrador o usuarios protegidos. Los tokens de un email antiguo que ya no identifica a un usuario demo no se adoptan.
- Notifications y colas opacas existentes siguen bloqueando reset. No se borran para desbloquearlo; requieren revisión aparte. Las barreras actuales de efectos externos se mantienen **durante la generación/reset**; no se presenta esto como un firewall global de la UI.

## H–I. Esquema y compatibilidad con run 1

**Sin migraciones.** Se reutilizan `sandbox_demo_runs`, `sandbox_demo_records` y `logical_key`. No cambia el esquema ni el algoritmo HMAC canónico de V1.

El run remoto conocido (ID 1, versión 1, 323 registros, 30 organizaciones, 29 usuarios) es compatible por formato. Sus entradas sin `sandbox-root:` siguen siendo baseline. Las entradas raíz originales proveen las listas explícitas incluso si una fila fue editada o eliminada. No se exige su borrado ni conversión manual. La auditoría de compatibilidad es de código/formato y del resultado remoto V1 ya documentado; no se volvió a consultar el VPS en esta fase.

La firma del registro sigue siendo obligatoria: eliminar o alterar una entrada de registro no equivale a eliminar/editar una fila de aplicación. Un manifiesto alterado aborta. Las huellas confirm-plan emitidas por V1 quedan obsoletas al cambiar la semántica/código; se requiere un dry-run nuevo después de un futuro deploy autorizado.

## J. Dry-run después de experimentar

Ejemplo conceptual: editar un cliente, crear un servicio y una cita, y borrar un lead baseline:

```text
baseline.total: 323
changes.modified: 1
changes.new_demo: 2
changes.deleted_by_user: 1
changes.new_organizations: 0
totals.delete: 324
totals.recreate: 323
risks: []
```

El JSON incluye desglose por tabla, filas a preservar, organizaciones previstas, filas temporales de usuarios y huella vigente. Los conteos `preserve` excluyen las dos tablas del registro; `registry_rotation` informa por separado las entradas que se retiran/recrean y los runs históricos que permanecen. El resumen del run retirado conserva las diferencias y la lista de IDs de sus organizaciones baseline. `risks: []` sólo se devuelve después de pasar las comprobaciones; una relación peligrosa produce ABORT antes de borrar. No se publican datos personales ni fingerprints de filas.

La transacción PostgreSQL conserva READ ONLY/REPEATABLE READ en dry-run, advisory lock para ejecutar, locks de tablas, comprobación de huella bajo locks, eliminación por PK ordenada, reconstrucción por servicios, comprobación de todas las filas protegidas, validación del nuevo registro y rollback completo. Se valida ahora el conteo esperado de **todas** las tablas baseline, no sólo organizaciones.

## K. Pruebas

Suite completa: **466 tests, 4,323 aserciones, cero fallos**, incluyendo PostgreSQL aislado. Después de los ajustes finales de auditoría/conteos y los casos explícitos de compatibilidad web/run 1/concurrencia: **11 tests, 56 aserciones, cero fallos**, en SQLite y PostgreSQL. Esta ejecución incluye repeticiones de casos de la suite y cinco casos nuevos; no se suman como si fueran todos casos únicos. El clúster PostgreSQL temporal se detuvo al finalizar. Las pruebas SQLite usan :memory:; PostgreSQL usa exclusivamente el clúster temporal verificado, puerto 55439 y data_directory bajo TEMP. Ninguna prueba usa la base local de desarrollo ni el VPS.

Cobertura: cambios/bajas baseline, nuevas filas tenant, servicio y booking reales, UI de alta guiada con raíces firmadas, usuarios exclusivos/compartidos/no registrados, sesión y recuperación demo, administración protegida, salida de una fila baseline hacia organización ajena, referencia inversa desde tabla protegida, catálogo incompatible, proveedor, legal/privacidad, esquema/FK desconocida, registro manipulado, soft deletes, segundo reset equivalente y rollback incluyendo modificaciones previas. Se conservan pruebas de HTTP/mail/MP/jobs/afterCommit bloqueados y de concurrencia PostgreSQL.

## L. Procedimiento posterior — NO realizado

1. Revisar estos cambios locales y sus pruebas. Autorizar por separado commit/push/deploy.
2. Desplegar por el flujo Git/Plesk exclusivamente en efra.biz; verificar SHA y configuración efectiva. Sin nueva migración de V1.1.
3. Con sudo autenticado de forma segura, revisar run/registro y añadir `track_new_roots: true` al archivo externo verificado. Mantener `external_workers_quiesced: false` durante operación normal. Conservar permisos root:root 0644, sin symlink.
4. Actualizar cachés sólo por el cambio de código/rutas desplegado. Verificar el alta UI y la firma del registro con datos autorizados de prueba.
5. Para reset manual, detener sólo workers/scheduler del sandbox, declarar temporalmente quiescencia real y ejecutar dry-run. Revisar cambios/protegidos/huella. Cualquier ABORT se investiga sin adoptar ni limpiar datos manualmente.
6. Ejecutar con actor y confirm-plan aprobados, bajo la misma ventana. Si cambia la huella, detenerse.
7. Validar baseline y protección, desactivar quiescencia y restaurar workers. Mantener tracking habilitado para nuevas pruebas si sigue autorizado.

No se configura cron ni timer diario.

## Archivos de esta fase

- app/Sandbox/DemoBoundary.php (nuevo): procedencia, frontera, diferencias y riesgos.
- app/Sandbox/DemoTracking.php (nuevo): registro transaccional de raíces UI.
- app/Http/Middleware/TrackSandboxDemoRoots.php (nuevo): integración limitada a altas raíz autorizadas.
- app/Providers/AppServiceProvider.php: instancia scoped y captura de eventos created.
- routes/web.php: middleware después de la autorización existente.
- app/Sandbox/DemoGuard.php: modo web de tracking con autorización separada; reset sigue CLI/quiescente.
- app/Sandbox/DemoInventory.php: delegación a la frontera, soft deletes explícitos y limpieza de sesiones demo.
- app/Sandbox/DemoReset.php: nuevo plan, conteos, auditoría histórica y validación de baseline completo.
- app/Sandbox/DemoBuilder.php: conteos contractuales del baseline, sin cambiar su contenido.
- tests/Feature/SandboxDemoTest.php y SandboxDemoPostgresTest.php: casos funcionales y de seguridad/concurrencia.
- docs/SANDBOX_DEMO_V1_1.md: diseño, compatibilidad, pruebas y procedimiento futuro.

Se conservan los cambios previos del checkout. No se ejecutó git add, commit ni push.
