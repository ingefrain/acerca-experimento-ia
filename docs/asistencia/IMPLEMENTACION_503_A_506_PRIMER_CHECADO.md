# Implementación integrada 5.03–5.06: primer checado funcional

> Actualización posterior del 29-11-2026: [ampliación de descansos 5.06](AJUSTE_CHECADOR_DESCANSOS_506.md), migración 000019 y esquema 61→80. Las cifras, capturas, marcador y sellos de este informe son históricos; no validan el candidato ampliado. El prompt anterior de continuación queda sustituido por PUBLICACION_DEMO_CHECADOR.md. Usar el informe nuevo y ese único plan vigente.
29-11-2026 · Repositorio original: C:/xampp/htdocs/acerca/site.

## Resultado
Implementados localmente privacidad versionada y facultades, tres modalidades de vinculación, centros/puntos/placas y entrada/salida online con originales y comprobantes persistidos. El recorrido usa servicios, rutas y base de datos reales de Laravel; no usa el prototipo como backend. No se publicaron cambios ni se habilitó una organización real. Los siete flags de asistencia permanecen false y la lista de organizaciones vacía.

Cuatro migraciones aditivas nuevas (000015–000018), **19 tablas**. Las catorce migraciones anteriores se conservan. No se ejecutaron migraciones en bases persistentes. Se preservó el worktree auxiliar. Marcador local: **#0E7490 🧭**; no es el marcador publicado en DEMO o producción.

Informes: [5.03](503_IMPLEMENTACION_PORTAL_PRIVACIDAD.md), [5.04](504_IMPLEMENTACION_VINCULACION.md), [5.05](505_IMPLEMENTACION_CENTROS_PUNTOS.md), [5.06](506_IMPLEMENTACION_MARCAJES.md), [contrato de datos](MODELO_503_A_506.md).

## Recorrido reproducible
Desde el repositorio original, sin cargar una conexión habitual:
```powershell
C:/xampp/php/php.exe vendor/phpunit/phpunit/phpunit --filter '(FirstAttendanceSecurityTest|FirstAttendanceViewsTest)::' --do-not-cache-result
C:/xampp/php/php.exe tests/Support/run-first-attendance-postgres.php
```

El primer comando utiliza SQLite :memory:. El segundo crea un clúster nuevo en un directorio temporal con nonce, puerto dedicado 55443 y rol sin superusuario/CREATEDB/CREATEROLE/BYPASSRLS. Verifica directorio, system_identifier, base y rol antes de operar y antes de limpiar. Rechaza un puerto ocupado; no reutiliza servidores existentes. Al terminar elimina la base y detiene/retira sólo su clúster comprobado.

Las pruebas complementarias recorren:
1. Dos organizaciones ficticias y comprobación de autoridad independiente. La prueba de incorporación revoca los permisos heredados y acredita que las facultades nuevas permiten crear patronal, empleado, relación y asociación mediante los servicios 5.02.
2. Activación/aceptación de cuenta con el mecanismo B vigente, asociación comprobada y aceptación del titular.
3. Borrador y publicación de aviso ficticio, lectura sin aceptación automática y recibo individual.
4. Solicitud simple de navegador, aprobación por residente dentro de su alcance y consumo en el navegador original.
5. Obra, punto físico, placa QR y política/asignación vigente.
6. Entrada, comprobante, salida y consulta de ambos originales.
7. Repetición del mismo comando, rotación de credencial, salida sin entrada/entrada duplicada y declaración pendiente de revisión.
8. Revocación, expiración, cuenta en dos organizaciones, accesos indebidos y cambio concurrente de relación/lugar.

Es un laboratorio automatizado desechable, no una instancia persistente con datos de demostración. Las capturas provienen de respuestas HTML reales emitidas por Laravel durante ese recorrido. El servidor estático de inspección sirve esas evidencias; no simula operaciones de backend.

## Rutas principales
| Uso | Ruta |
|---|---|
| Selección de gestión laboral | /laboral |
| Incorporación por operador explícito | /laboral/{org}/incorporacion |
| Facultades y delegación | /laboral/{org}/facultades |
| Avisos propios y recibos | /laboral/{org}/avisos |
| Administración de aviso patronal | /laboral/{org}/patronales/{employer}/privacidad |
| Solicitar/reemplazar/revocar navegador | /laboral/{org}/navegador |
| Aprobación de responsable/residente | /laboral/{org}/solicitudes |
| Centros, puntos y placas | /laboral/{org}/centros |
| Contexto público y QR | /a/{plate}, /a/{plate}/qr |
| Checar explícitamente | GET /laboral/{org}/checar/{plate}, POST /laboral/{org}/checar |
| Comprobante limitado / historial propio | /laboral/{org}/comprobantes/{command}, /laboral/{org}/historial |

Las rutas administrativas exigen sesión y facultades, sin bypass comercial. La cookie laboral sólo autoriza checado y comprobante limitado. El historial propio exige sesión. Logout no revoca vinculaciones. Las operaciones mutables usan CSRF, Origin y límites de frecuencia.

## Evidencia de pruebas
**SQLite en memoria: 191 pruebas, 2677 aserciones. PostgreSQL 18.6 desechable: 227 pruebas, 3155 aserciones; sin fallos ni omitidas.** Incluyen regresión inicial A/B/5.02, portal, incrementos nuevos y diez pruebas concurrentes. Sintaxis: 26 archivos sin errores. Incluye el TTL configurable de la cookie nonce y el bloqueo del QR deshabilitado antes de consultar su esquema. El cierre compara 955 archivos con el sello previo; no hubo cambios de código posteriores a la validación. Clúster y base desechables retirados; puertos dedicados y perfil headless cerrados.

- [Regresión SQLite — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Regresión y concurrencia PostgreSQL — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Sintaxis PHP/JavaScript — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Código sellado antes de validación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Comprobación final de hashes y limpieza — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Responsive y reintentos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Galería de interfaces reales](GALERIA_PRIMER_CHECADO.html).

Las diez pruebas PostgreSQL usan procesos independientes y verifican espera real en pg_stat_activity: mismo UUID, dos entradas distintas, revocación de credencial, fin de periodo, reasignación de placa, ausencia de lock organizacional exclusivo, consumo único, recibo único, cierre de centro y revocación de asociación. SQLite no se presenta como evidencia de concurrencia.

La prueba de lock organizacional mantiene FOR NO KEY UPDATE en otra transacción: el checado progresa porque no solicita un lock exclusivo global. Las FK siguen tomando sus bloqueos normales compatibles. Los resultados pending_review conservan el original y no cambian el estado operativo.

AdminNavigationTest conserva la prueba de visibilidad del marcador sólo dentro de administración interna y su ausencia en landing/panel cliente, además de las restricciones por rol. La modificación previa reemplaza una combinación fija obsoleta por comparación con config/acerca.php, validación hexadecimal y emoji no vacío. No se retiraron aserciones de seguridad.

Los round-trips vacíos A/B/5.02 se actualizaron para retirar y reponer primero los dependientes nuevos; sus aserciones se conservaron. Todas las migraciones nuevas rehúsan retirar tablas con evidencia. Esto no autoriza rollback productivo.

## Comprobaciones visuales
39 capturas: 13 pantallas a 1440, 390 y 320 px, sin desbordamiento horizontal ni imágenes rotas. Se inspeccionaron checador, editor y aprobación de residente. Guardar y Publicar están separados y accesibles en una barra persistente; historial plegado, recibos pendientes visibles y mensajes concretos de requisitos. Configuración numérica bajo engrane; aprobación simple con Autorizar/Rechazar en la misma tarjeta.

El ensayo de pérdida de transporte del frontend intercepta únicamente fetch para provocar un error: verifica UUID/payload idénticos y conservación tras recarga. La persistencia, repetición y resultados reales del servidor se verifican por separado en Laravel y PostgreSQL; no se atribuye al ensayo visual una operación de base de datos.

## Operación: sólo lectura
Se comprobó la primera ejecución automática del **29/11/2026 a las 03:00 Ciudad de México (09:00 UTC)**:
- Servicio success/0; duración interna **13,81 s**, terminó 09:00:14 UTC.
- Identidad acerca_prod, PostgreSQL **18.7**, clúster 18/acerca, puerto 5434, rol de respaldo y transacción de lectura.
- Respaldo 20261129T090000734800Z: objeto .tar.age de **840.072 bytes** presente en Drive.
- Cabecera age válida; SHA-256 del cifrado local, copia descargada por el propio trabajo automático y recibo coinciden: 5208ebd2c4fc85227dad789b21ac2a56d61d4efefbe2939656437267792a1dd5.
- Cobertura 67 tablas y 56 secuencias. No se restauró este nuevo objeto en esta jornada: su estado conserva PENDING_RESTORE.
- Timer PG18 enabled/active; próxima ejecución **30/11/2026 03:00 Ciudad de México**. Timer anterior inactive/disabled.
- Aviso heredado devuelve HTTP 302: no confirma aceptación por Telegram ni recepción humana. No se sustituyó Xeions ni se enviaron mensajes.
- Sigue sin evidencia del primer Stop real del notificador autónomo; sólo consta el mensaje de prueba previo 267.

Evidencias: [ejecución — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [Drive — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [cifrado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [Stop — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). No hubo respaldo adicional, nueva descarga, restauración, cambio de servicio, programación, retención/PRESERVE_ALL o notificaciones. La clave privada age no se consultó.

## Límites y pendientes
- La validación local usa PostgreSQL **18.6**, la versión ya instalada. No se instaló PostgreSQL 14 ni se confunde esta evidencia con certificación del incremento en **18.7**, objetivo comercial. Antes de piloto corresponde repetir en laboratorio 18.7 autorizado.
- Textos jurídicos definitivos, conservación y procedimiento de derechos pendientes de revisión. Sólo avisos ficticios; ninguna promesa de cumplimiento.
- No se ensayó cámara móvil física ni lectura de una etiqueta NFC; se verificaron generación de QR, contexto de su URL y flujo HTTP real. Prueba física pendiente en aceptación.
- Provisión real de operador/responsables, adopción de políticas, configuración HTTPS/cookies y aceptación del piloto requieren alcance posterior explícito. No se provisionaron actores reales.
- La delegación inicial ofrece controles avanzados de alcance; el uso diario del residente es aprobación simple. No existe resolución de incidencias, edición de originales ni cálculo de jornadas en esta fase.
- Sin geocercas operativas, descansos, horarios, tolerancias, nómina, offline, terminal compartida, QR dinámico, Web Push ni D-057/D-058.
- No hubo resets de entornos existentes, pagos, cambios comerciales, commits, push, despliegues, migraciones habituales ni modificación de Proyecto Base. El worktree auxiliar se preservó.
- El perfil de despliegue atómico compatible no acepta este conjunto automáticamente: hay esquema, recursos frontend, configuración y destino de sesión que exigirán revisión y autorización separadas.

## Único prompt de continuación
> Revisa IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md y las evidencias finales. Trabaja desde C:/xampp/htdocs/acerca/site; preserva el worktree auxiliar. Realiza aceptación funcional/UX del primer checado y, si está expresamente autorizado, repite el laboratorio en PostgreSQL 18.7 aislado. Resuelve primero textos/procedimientos de privacidad y provisión operativa que correspondan al piloto. Conserva los originales inmutables, tres modalidades D-015, ámbitos de residente, aislamiento y flags apagados. No implementes otra fase, migres bases persistentes ni publiques sin un alcance nuevo y explícito. No repitas la auditoría general.

La jornada termina con la entrega de este incremento.
