# ACERCA — Plan de reinicio controlado de tres entornos

**Fecha:** 28-11-2026, America/Mexico_City. **Estado:** auditoría y propuesta; ningún reset ejecutado. La autorización de implementación 5.02 no autoriza este plan destructivo. Primer alcance recomendado: 36 filas de fixtures comerciales de `acerca_dev`, sujeto a respaldo, restauración aislada y revalidación. DEMO y producción quedan fuera de esa primera ejecución.

**Actualización posterior de evidencia, sin ampliar el reset:** el acceso SSH quedó comprobado mediante la clave existente y `known_hosts`, sin aceptar hosts desconocidos. [INFRAESTRUCTURA](operacion/INFRAESTRUCTURA.md) verifica dominios, conexiones, clúster y respaldos; [AUDITORIA_CATALOGO_COMERCIAL](AUDITORIA_CATALOGO_COMERCIAL.md) compara los tres catálogos. Las menciones de «acceso bloqueado», «no inventariado en vivo» y ausencia de confianza SSH que siguen describen el momento del inventario inicial y quedan superadas por esa evidencia. No hubo inventario exhaustivo de procedencia para reset remoto: siguen existiendo cero candidatos remotos autorizados. Las 36 filas locales tampoco fueron eliminadas. El cliente real anterior continúa sin identificación y autorización de cierre.

**Precisión del propietario y ensayo posterior:** actualmente no hay clientes activos dependientes del servicio. Esto permite evaluar una reconstrucción limpia, pero no autoriza borrar todavía usuarios internos, catálogo, documentos legales, credenciales, archivos ni evidencias financieras/Mercado Pago. El [ensayo PostgreSQL 18](operacion/PG18_ENSAYO_2026-11-28.md) ya verificó restauraciones completas y el respaldo diario desde Drive. Se recomienda separar conmutación del motor y limpieza; una reconstrucción selectiva necesita un manifiesto y prueba de recuperación propios. Ningún reset se ejecutó. Las advertencias históricas sobre un cliente activo no sustituyen esta declaración actual ni prueban que sus registros puedan eliminarse.

**Estado posterior a las conmutaciones autorizadas:** DEMO y producción operan en PostgreSQL 18.7 / 18/acerca / 5434, con todos sus datos conservados y respaldos recuperados desde Drive. Producción tiene un único timer diario 18 activo; el de 14 está deshabilitado y el rol productivo antiguo quedó NOLOGIN por autorización específica. PostgreSQL 14, clinic y el laboratorio detenido se conservan. [Cierre productivo](operacion/PG18_CONMUTACION_PRODUCCION.md). Estos cambios no autorizan ni ejecutan ningún reset; el inventario inicial que sigue conserva su contexto histórico.

## 1. Inventario de los tres entornos

### 1.1 Identidad y calidad de la evidencia

| Entorno | Identidad | Evidencia / límite |
|---|---|---|
| Local | `C:\xampp\htdocs\acerca\site`; PostgreSQL **18.6**, `127.0.0.1:5432`, base **acerca_dev**, esquema public, conexión configurada como postgres | Verificada antes de consultar tablas. Sin configuración compilada ni URL/read/write alternativos. `default_transaction_read_only=on` desde las opciones de conexión; transacción `REPEATABLE READ READ ONLY`, `transaction_read_only=on`; cierre con `ROLLBACK`. No se arrancó Laravel. |
| DEMO | Guía vigente: `https://acerca.efra.biz`, usuario `efrabiz`, `/var/www/vhosts/efra.biz/acerca.efra.biz`, base esperada `acerca_sandbox` | Identidad **documental**, no verificada en vivo. No se estableció una sesión remota. No hay configuración/known_hosts SSH disponible del usuario ni entrada de confianza PuTTY encontrada; no se aceptó una clave nueva, instaló transporte ni modificó acceso. La existencia de un archivo de acceso no acredita la identidad del servidor. |
| Producción | Guía vigente: `https://acerca.mx`, usuario `acercamx`, `/var/www/vhosts/acerca.mx/httpdocs`, base esperada `acerca_prod` | Mismo impedimento de acceso verificable. Commit, motor, esquema, conteos, cliente y respaldo actuales **pendientes de lectura remota segura**. No se usaron HTTP, Artisan, sesiones de aplicación ni copias de producción como sustituto. |

Local: HEAD `c5f141d40f891dc1f6b9778779af9ee3f8372b90`, rama master, con trabajo A/B/5.02 sin commit. HEAD por sí solo no identifica los cambios locales. Se conservaron las modificaciones previas. [Informe 5.02](asistencia/502_IMPLEMENTACION.md) y su manifiesto identifican el incremento.

Fuentes operativas: `C:\xampp\htdocs\acerca\xtras\Despliegue.md` y `Desarrollo 2026-10-29.md`. La auditoría Efra del 26-09-2026 describía **otra ruta** (`efra.biz/httpdocs`), 23 migraciones y commit 54516f6; es antecedente histórico, no inventario remoto actual. Tampoco se adopta su clasificación demo histórica como autorización actual.

Evidencia local minimizada: [inventario DB — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md), [archivos — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md), [manifestación de candidatos — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md). Incluyen IDs, conteos, columnas, 132 FK, secuencias, migraciones y estados; no contraseñas, tokens, contactos, contenidos legales, payloads de jobs ni referencias privadas del proveedor. La cuenta local dispone de privilegios amplios: se limitaron **estas conexiones**, no se cambió su rol ni sus permisos.

### 1.2 Esquema y recursos locales

Hay **67 tablas, 132 FK y 61 migraciones aplicadas**; no hay FK entrantes desde otro esquema en el inventario. Los 14 archivos de migración locales A/B/5.02 aún no están aplicados a `acerca_dev`. No hay tablas de acceso laboral ni las siete de 5.02 en esa base. Se verificaron en los laboratorios independientes, nunca se incorporaron a esta base para auditarla. La lista de migraciones y definiciones FK está en el JSON; diferencias actuales con los dos remotos: desconocidas, no presumir igualdad ni ejecutar `migrate` para uniformarlas.

Organizaciones: IDs **3, 4, 5–16, 18, 19, 20**. Usuarios: **3–13**; 3 es superadministrador, 9/10 tienen rol interno commercial_executive; 4–8 y 11–13 son cuentas organizacionales. Esto describe funciones, no certifica legitimidad ni autoriza borrar usuarios. Se conservan los once y sus once membresías; la cuenta 8 pertenece a varias organizaciones.

Catálogo: 12 planes (IDs **2–12 y 14**), 8 soluciones, 22 inclusiones/capacidades y 9 niveles de servicio. Conservar precios manuales y definiciones existentes. No incorporar comercialmente Asistencia por este reset. El inventario registra límites y precios sin normalizarlos.

Contratación: 19 suscripciones; pruebas gratuitas 17/18/19 de organizaciones 18/19/20, con fechas de fin 05/12, 05/12 y 07/12/2026. La organización 20 tiene además contratos 20 cancelado y 21 suspendido; revisar `is_current` antes de interpretar acceso. Dos cargos pagados y dos pagos manuales (IDs 1/2) de organizaciones 3/4. Cero versiones, operaciones o eventos de Billing/Mercado Pago; las suscripciones inventariadas no tienen identificador de suscripción remota. Esto sólo describe local, no actividad del proveedor ni producción.

Smart Links: 1; tarjetas de venta: 5, un lote y un cambio; tarjetas de Fidelización: 113. El inventario lógico **no acredita** qué QR/NFC se imprimieron o siguen circulando. Conservar códigos y destinos. Micrositios: 1 con 5 enlaces. Menús: 2; Agenda: 461 citas, 6 servicios, 5 profesionales; Fidelización: 3 programas, 91 consumidores y 702 visitas. No confundir consumidores de Fidelización con empleados.

Legal: 11 versiones, 7 publicadas y 4 archivadas; conservar todas, incluidas evidencias históricas y avisos organizacionales 10/11. Cero solicitudes de privacidad y cero aceptaciones legales en esta captura. Jobs: **6** en notifications, sin reservas ni intentos, clase `SendQueuedNotifications`; cero failed_jobs, notificaciones y batches. No se ejecutaron ni cancelaron. Payloads no exportados: su eventual relación indirecta debe comprobarse en el preflight de ejecución, sin enviar mensajes.

Conteos por tabla; “después” es la **proyección** de la primera limpieza local, no un resultado ejecutado:

| Tabla | Antes | Después propuesto |
|---|---:|---:|
| account_activations | 4 | 4 |
| analytics_events | 2 | 2 |
| appointments | 461 | 461 |
| billing_events | 0 | 0 |
| billing_operations | 0 | 0 |
| billing_plan_versions | 0 | 0 |
| branches | 2 | 2 |
| cache | 30 | 30 |
| cache_locks | 0 | 0 |
| charge_adjustments | 0 | 0 |
| charges | 2 | 2 |
| commercial_service_levels | 9 | 9 |
| commercial_solutions | 8 | 8 |
| failed_jobs | 0 | 0 |
| job_batches | 0 | 0 |
| jobs | 6 | 6 |
| leads | 0 | 0 |
| legal_acceptances | 0 | 0 |
| legal_documents | 11 | 11 |
| loyalty_bindings | 4 | 4 |
| loyalty_cards | 113 | 113 |
| loyalty_consumer_devices | 1 | 1 |
| loyalty_customers | 91 | 91 |
| loyalty_milestones | 6 | 6 |
| loyalty_programs | 3 | 3 |
| loyalty_rewards | 112 | 112 |
| loyalty_self_service_portals | 2 | 2 |
| loyalty_visit_requests | 1 | 1 |
| loyalty_visits | 702 | 702 |
| menu_categories | 3 | 3 |
| menu_deletion_audits | 2 | 2 |
| menu_items | 5 | 5 |
| menu_media_pages | 7 | 7 |
| menu_media_versions | 4 | 4 |
| menu_pdf_admission | 1 | 1 |
| menu_pdf_jobs | 2 | 2 |
| menus | 2 | 2 |
| microsite_links | 5 | 5 |
| microsites | 1 | 1 |
| migrations | 61 | 61 |
| notifications | 0 | 0 |
| organization_followups | 0 | 0 |
| organization_notes | 5 | 5 |
| organization_user | 11 | 11 |
| organizations | 17 | 6 |
| password_reset_tokens | 1 | 1 |
| payments | 2 | 2 |
| plan_solutions | 22 | 22 |
| plans | 12 | 12 |
| privacy_requests | 0 | 0 |
| sandbox_demo_records | 0 | 0 |
| sandbox_demo_runs | 0 | 0 |
| schedule_blocks | 0 | 0 |
| seller_card_batches | 1 | 1 |
| seller_card_changes | 1 | 1 |
| seller_cards | 5 | 5 |
| service_staff_member | 15 | 15 |
| services | 6 | 6 |
| sessions | 4 | 4 |
| smart_links | 1 | 1 |
| staff_members | 5 | 5 |
| subscription_solutions | 33 | 19 |
| subscription_state_changes | 2 | 2 |
| subscriptions | 19 | 8 |
| support_requests | 0 | 0 |
| users | 11 | 11 |
| working_hours | 42 | 42 |

### 1.3 Archivos y automatizaciones

Disco efectivo configurado: `local`. Inventario por cantidad/tamaño bajo `storage/app`, sin leer contenidos ni seguir reparse points: ver JSON. Hay medios de menús, cargas públicas, respaldos históricos y kits de integración; estos últimos no son basura por estar en storage. La base referencia 7 imágenes de páginas y 2 miniaturas PDF; hay 4 archivos en private/menu-pages, 7 en private/menu-pdf-jobs y 2 en public/microsites. Cantidades no equivalen a correspondencia uno a uno: originales, derivados, archivos privados y rutas necesitan reconciliación por recurso. **No se declara huérfano ningún archivo ni se propone eliminar archivos.**

La guía documenta workers separados systemd para Efra y cron/flock para Acerca, además del respaldo diario. No se consultó su estado vivo ni se modificaron servicios/cron. En local no se inició ningún proceso de aplicación para inventariar. Los procesos temporales de pruebas 5.02 son independientes.

## 2. Clasificación de datos

| Conjunto | Clasificación y fundamento | Tratamiento |
|---|---|---|
| Organizaciones 5–15, contratos 5–15 y snapshots 5–18 | Fixtures comerciales corroborados: marcadores exactos en notas de contrato, relación organización/plan esperada por `SaasDemoSeeder::commercialOffers`, documentación de creación local y dependencias acotadas. No se decide sólo por slug, nombre, correo o fecha. | Candidatos del primer paquete; revalidar antes de borrar. |
| Organización 16 | Origen ficticio documentado con `DEMO_LOCAL_OPERATIONAL_6M_V1`, pero hoy incluye incorporaciones posteriores: 31 consumidores, vínculos/dispositivo, portal y aviso legal, además del escenario original. | Conjunto mixto/evolucionado: conservar íntegro; no extender automáticamente la clasificación del seeder a nuevas filas. |
| Organizaciones 3/4 | Origen de demostración documentado; también cuentas compartidas, pagos, material público y cambios posteriores. Pago 1 conserva marcas demo; pago 2 no tiene prueba equivalente. | Conservar íntegro, incluso pago 1 en esta primera etapa. |
| Organizaciones 18/19/20 | Alta por flujos comerciales y pruebas/contratos; procedencia sintética no acreditada. | Inciertos, conservar. No son automáticamente el cliente real remoto. |
| Usuarios 3,9,10 y catálogo/configuración/legales | Función interna o configuración de plataforma comprobada, legitimidad operativa a confirmar por propietario donde proceda. | Conservar. |
| Otros usuarios, citas, consumidores, enlaces, archivos y auditorías | No existe manifiesto integral de pertenencia/versionado; registros sandbox_demo_runs/records vacíos. | Conservar salvo otro paquete con evidencia por ID. |
| Cliente real que abandonó la prueba | Real por declaración expresa del propietario; identidad/estado remoto todavía no comprobados. | Fuera del reset sintético; §5. |
| Datos remotos | No inventariados en vivo. | Inciertos y protegidos, cero candidatos remotos. |

No se usan CPQ Concreto ni personas reales como fixtures. No se copiaron datos de producción.

## 3. Información que debe conservarse

En el primer alcance local se conservan organizaciones **3,4,16,18,19,20**; usuarios **3–13** y todas sus membresías; contratos **3,4,16,17,18,19,20,21**; todos los cargos, pagos, planes, soluciones, niveles, precios y capacidades. También todos los datos operativos, material QR/NFC, documentos/aceptaciones, solicitudes, auditorías, archivos, jobs, cachés y sesiones existentes. La lista de tablas protegidas equivale a todas menos las tres de §4, y en éstas se conserva toda fila que no esté en la lista explícita.

Conservar `.env`, APP_KEY, integraciones, SMTP, seguridad y permisos, Git completo y todos los archivos sin commit; migraciones, trabajo 5.02, bases experimentales de otros módulos, respaldos, cron, workers y automatizaciones. El estado laboral por defecto sigue apagado. Cualquier futuro saneamiento de sesiones/colas requiere su propio criterio e identificación; no usar `cache:clear`, `optimize:clear` ni purgas generales para este reset.

## 4. Información propuesta para eliminación

**Sólo local, propuesta no ejecutada:**

| Orden | Tabla | IDs exactos | Filas totales antes | A eliminar | Totales después |
|---|---|---|---:|---:|---:|
| 1 | subscription_solutions | 5,6,7,8,9,10,11,12,13,14,15,16,17,18 | 33 | 14 | 19 |
| 2 | subscriptions | 5,6,7,8,9,10,11,12,13,14,15 | 19 | 11 | 8 |
| 3 | organizations | 5,6,7,8,9,10,11,12,13,14,15 | 17 | 11 | 6 |

Total: **36 filas**. Ningún usuario, pago, cargo, plan, tabla, archivo o secuencia. El [manifiesto — evidencia histórica excluida](EXPERIMENTO_IA_EXCLUSIONES.md) contiene exactamente esas claves y la huella de la captura sanitizada. El conjunto 5–15 sólo tiene contratos como dependientes directos, y éstos sólo los 14 snapshots indicados; no hay membresías, referencias comerciales/operativas adicionales ni FK entrantes ajenas en el corte. Una referencia nueva, un job indirecto incompatible o un cambio de procedencia invalida este paquete: detener, no ampliar la lista.

DEMO/producción: **cero filas propuestas** por falta de inventario actual. No se extrapolan IDs locales.

## 5. Tratamiento separado del cliente real

No es posible atribuir con seguridad el cliente declarado a un ID de producción con la evidencia disponible. Su estado actual comercial, fechas, deuda/pagos y referencias MP quedan pendientes; los trials locales no resuelven esa identidad. No presentar “abandonó” como cancelación ya registrada ni borrar su cuenta.

Procedimiento posterior independiente: identificar organización/contrato y titular autorizado por registro de contratación; consultar estado vigente e histórico, trial, cobros, pagos, suscripción/proveedor, privacidad, contenido público y archivos. Proponer cierre de acceso o no renovación mediante el flujo vigente, manteniendo cuenta/membresías de otras organizaciones. Separar preservación financiera/auditoría, bloqueo por controversia y eventual eliminación de datos operativos según política aprobada y análisis de conservación aplicable. **No se fijan aquí plazos legales ni se considera certificado su cumplimiento.** Obtener autorización expresa por IDs y efecto. No cancelar ni alterar operaciones en Mercado Pago dentro del reset.

## 6. Estrategia de reset por entorno

| Alternativa | Ventaja | Riesgo |
|---|---|---|
| Selectiva por manifiesto | Conserva catálogo, usuarios, historial e identidades públicas; impacto medible | Exige procedencia, grafo FK y dependencias indirectas completas; no elimina todo lo visualmente parecido a demo |
| Base nueva desde migraciones/seeders | Escenario limpio y reproducible | Seeders pueden cambiar catálogo/credenciales; pérdida de IDs, QR, historial y archivos asociados. Migraciones locales no equivalen al esquema remoto; no sustituye respaldo ni autoriza importación de producción |
| Híbrida por entorno | Permite laboratorios nuevos mientras se conserva la base legítima y se limpian conjuntos acotados | Mantener entornos claramente identificados y no confundir una reconstrucción con el corte autorizado |

**Local:** selectiva para las 36 filas; conservar la base habitual y usar laboratorios nuevos para 5.02. Una reconstrucción integral sólo tendría sentido después de clasificar 3/4/16/18/19/20 y diseñar preservación, no como siguiente paso.

**DEMO:** híbrida recomendada: mantener infraestructura/catálogo/material público; inventariar después por acceso seguro y retirar exclusivamente datasets con manifiesto. Generar nuevas demostraciones mediante el diseño de §8, previa autorización y despliegue/migraciones necesarios por separado. No sustituir automáticamente precios experimentales legítimos.

**Producción:** conservar; eventual limpieza selectiva mínima tras identificar registros sintéticos probados y resolver al cliente real aparte. No recomendar reemplazo de base ni reinicio masivo de identidades/URLs. El estado no inventariado impide todavía fijar cantidades remotas.

## 7. Respaldos y recuperación

La documentación del 29-10 describe PostgreSQL 14.24 en VPS, rol `acerca-backup` de sólo lectura, `pg_dump -Fc`, cobertura dinámica de objetos/TOC, cifrado age, `rclone copyto --immutable` a Drive y lectura/hash del objeto publicado. Respaldo diario de **acerca_prod** a las 03:00 CDMX; retención automática no habilitada entonces. Primer paquete del 28-10 restaurado lógicamente en PostgreSQL 18.6 aislado; no prueba restauración de cada copia posterior ni vigencia del timer hoy. No se comprobó el estado actual de Drive, no se generó respaldo remoto ni se enviaron notificaciones.

Ese respaldo cubre **la base**, no cargas, `.env`, APP_KEY, roles globales ni cambios locales. La ampliación BDBackup para PostgreSQL de Windows estaba preparada, no instalada, según el mismo documento; no asumir que protege hoy `acerca_dev`. La referencia local de 10-10 y respaldos comerciales parciales de septiembre son históricos, no respaldo del estado actual.

| Entorno | Paquete requerido antes de su eventual limpieza |
|---|---|
| Local | Nuevo dump completo de acerca_dev; inventario de roles/ACL necesarios; copia de todos los persistentes y configuraciones necesarias cifrada; identidad HEAD, manifiesto de archivos y copia del trabajo sin commit/untracked. Mantener Git y archivos fuente intactos. Guardar fuera del árbol que se copia para evitar autorrecursión; nunca publicar secretos. |
| DEMO | Paquete puntual DB completa + archivos + configuración/permisos/código del vhost correcto antes de una operación destructiva futura. Es un requisito de **reset**, no un respaldo rutinario por release; no crear ahora ni modificar la guía de despliegue. |
| Producción | Verificar último respaldo cifrado existente, cobertura y antigüedad; para reset exigir punto de recuperación coherente inmediatamente anterior con persistentes/configuración/roles y código. Si el diario no lo cubre o no es suficientemente reciente, proponer copia adicional específica. No ejecutar respaldos/restauraciones ahora. |

Restauración de prueba: nuevo clúster/base de recuperación, puerto/ruta/nombre únicos y manifiesto; rol limitado; sin SMTP, HTTP público, workers, scheduler ni llamadas a proveedores. Verificar hashes y descifrado, TOC completo, restauración sin errores, 67 tablas/61 migraciones y conteos correspondientes al nuevo corte local, FK validadas, secuencias/ACL/extensiones y muestras de archivos referenciados. Comparar huellas de filas y archivos protegidos **antes** de autorizar la limpieza. No instalar PostgreSQL 14 sólo para esta actividad; la validación 14 remota sigue separada.

Recuperación: error dentro de la transacción → rollback y comprobación de filas protegidas; no tocar archivos. Después de commit, ante anomalía → detener nuevas mutaciones del entorno afectado, preservar evidencia y solicitar intervención; usar primero restauración **en otra base**, comparar y proponer recuperación específica. Nunca restaurar encima de una base viva ni ejecutar compensaciones masivas automáticamente. Criterios de recuperación: código/configuración correctos, todos los conteos y hashes previos, archivos verificables, permisos conservados y servicios reactivados en su estado anterior cuando se autorice.

## 8. Propuesta de seeders DEMO

**Diseño, no implementado ni ejecutado.** No reutilizar automáticamente DatabaseSeeder/SaasDemoSeeder: pueden aprovisionar usuarios o modificar catálogo. El comando histórico `demo:operational-history` fue retirado; la documentación no autoriza reactivarlo. Revisar el registro `sandbox_demo_runs/records` como base de un manifiesto versionado, sin asumir que las guardas antiguas apuntan al subdominio vigente.

| Escenario | Datos generables con funcionalidad existente | Fases futuras, sin estados simulados |
|---|---|---|
| Constructora Horizonte — Ficticia | En laboratorio 5.02: 1 entidad patronal, 6 empleados con número estable (3 con cuenta ficticia y 3 sin cuenta), periodos actuales y finalizados, una recontratación; comprobador/titular distintos. No requiere centros. | En DEMO habitual: primero publicación, migraciones y aprovisionamiento autorizados. Obras temporales, residentes, puntos de checado, jornadas, marcajes y reportes definitivos aún no se generan. |
| Restaurante Acerca — DEMO | 1 menú, 3 categorías/9 artículos ficticios, 1 micrositio, 2 Smart Links, 1 programa y 8 consumidores ficticios. Reseñas: enlaces demostrativos sin publicar reseñas ni visitar el proveedor. | Asistencia cuando esté habilitada; sin contratación artificial del producto ni marcajes. |
| Barbería Acerca — DEMO | Agenda con 2 profesionales/4 servicios, 8 citas ficticias, Fidelización con 8 consumidores y ejemplos de visitas/canjes; enlace de reseñas sin envío externo. | Sin motor laboral ni biometría. No sobrescribir la barbería preexistente por coincidencia de nombre. |
| Consultorio Acerca — DEMO | Agenda con 2 profesionales/3 servicios, 6 citas ficticias y 1 micrositio; sin datos clínicos ni personas reales. | Sin expediente médico, facturación clínica o funciones no disponibles. |

Controles del diseño: namespace y versión únicos por escenario, fecha base explícita, claves lógicas y manifiesto de PK/huellas; no buscar para sobrescribir por correo/nombre. Comprobar CLI, dominio/ruta/usuario efectivos, instancia/base y catálogo, rechazo incondicional de acerca.mx/acerca_prod, opt-in local/DEMO revisado. Secretos aleatorios sólo en flujo privado de entrega; no cuentas predeterminadas reutilizables ni envío de notificaciones. Ninguna transacción MP real; usar servicios de dominio y barreras de efectos probadas, no fabricar pagos o visitas de asistencia.

Reejecución de misma versión/fecha sin cambios → no-op; colisión/datos editados/relaciones ajenas → detener. Reinicio futuro sólo del manifiesto aprobado, con transacción y comparación de huellas; crear una nueva versión del run conservando evidencia histórica. Los cuatro escenarios se provisionan por separado y no modifican catálogo existente. La estructura exacta de seeders, sus guardas y efectos necesita implementación/pruebas/autorización posterior; esta entrega no los incorpora.

## 9. Secuencia de ejecución propuesta

1. Autorizar sólo el paquete local de §4. Confirmar de nuevo ruta/base/servidor/rol; identificar procesos capaces de escribir y acordar ventana local. No tocar servicios remotos.
2. Repetir inventario en modo read-only, revisar jobs indirectos, relaciones sin FK (destinos de tarjetas/URLs) y marcadores. Comparar esquema/migraciones y las 36 claves; generar hashes de filas completas conservados en evidencia privada, no publicar PII. Si hay cualquier desviación relevante, detener antes de escribir.
3. Obtener respaldo completo cifrado y verificar restauración aislada de §7; conservar evidencia de éxito y de código/archivos sin commit. Sin restauración satisfactoria no hay reset.
4. Preparar ejecutor transaccional específico **todavía no creado**: allowlist cerrada acerca_dev/loopback, identidad repetida, manifiesto/hash, bloqueo que impida nuevas dependencias y concurrencia; sin hooks de aplicación/envíos, sin credenciales en salida. Probar primero contra la copia aislada. Bloquear todas las tablas involucradas/referenciantes o garantizar ventana sin escritores; bloquear sólo tres padres no basta frente a hijos nuevos.
5. En una transacción, comprobar otra vez permisos, relaciones y conteos; borrar por PK exacta en orden **snapshots → contratos → organizaciones**, comprobando 14/11/11 filas afectadas. No deshabilitar FK, no CASCADE/TRUNCATE, no DROP, no reseed ni migraciones. Mantener secuencias y números históricos: los huecos son correctos; no bajar last_value ni reutilizar IDs.
6. Antes de commit: totales 19/8/6 en las tres tablas, cero candidatos restantes, resto de filas/valores protegidos iguales, todas las FK satisfechas, precios y legales idénticos. Cualquier diferencia → rollback. Después, repetir comprobaciones read-only, registrar huella/resultado y estado operativo local sin generar tráfico de proveedores.
7. No eliminar archivos ni supuestos huérfanos. No ejecutar los nuevos escenarios DEMO en este primer paquete. Detener y entregar resultados. Inventarios remotos y cliente real constituyen otra etapa.

## 10. Riesgos y condiciones de seguridad

- El origen ficticio puede mezclarse con cambios reales: la organización 16 lo ilustra. No ampliar por apariencia, fecha o dirección de correo.
- La fotografía no inmoviliza la base. Jobs, scheduler, sesiones o usuarios pueden crear dependencias después; se requiere revalidación y exclusión de escritores en la ejecución autorizada. Los seis jobs siguen intactos.
- FK RESTRICT, CASCADE y SET NULL conviven. Revisar el grafo completo, también referencias entrantes de otros esquemas; no depender de cascadas para cumplir la lista de 36 filas.
- Tablas privadas de A/B/5.02 no existen en la base habitual; no usar una limpieza para introducirlas. Las guardas de pruebas no autorizan otra base persistente.
- “Sin operaciones Billing locales” no implica “sin actividad real en Mercado Pago”. No consultar ni mutar proveedor para completar una clasificación por inferencia.
- Un archivo no referenciado en una columna inspeccionada puede seguir siendo respaldo/evidencia/derivado o pertenecer a otra función. Cero eliminaciones de archivos en el primer alcance.
- Conservar identidades QR/NFC y material físico hasta conocer distribución/uso; no regenerar códigos por conveniencia.
- La retención del cliente real y obligaciones legales necesitan decisión propia. No prometer eliminación irreversible ni cumplimiento basándose en este documento técnico.
- No hay validación remota ni PostgreSQL 14 exacto en esta entrega. Las faltas de acceso se documentan; no se cambian credenciales/configuración para sortearlas.

## 11. Operaciones pendientes de autorización

**Siguiente etapa concreta recomendada:** respaldo/ensayo y limpieza selectiva únicamente de `acerca_dev`, 36 filas y ninguna otra, según §4/§7/§9. La autorización deberá incluir copia cifrada de DB/persistentes/configuración/trabajo sin commit, recuperación aislada, preparación/prueba de ejecutor acotado, ventana local y transacción por esos IDs; no habilita otra base ni nuevas migraciones. El prompt único de cierre de esta entrega expresa ese alcance.

Separadamente pendientes: establecer acceso remoto verificable mediante el mecanismo que disponga el propietario (sin cambiarlo en esta actividad), inventariar los dos vhosts, identificar al cliente real, aprobar su tratamiento, clasificar conjuntos mixtos, diseñar/probar seeders y autorizar su aprovisionamiento. Cualquier limpieza DEMO o producción necesitará un nuevo manifiesto e instrucción específica. Git, despliegues, integración comercial/activación de Asistencia y datos reales permanecen excluidos.
