# DA-01B — Cierre de implementación local

**Fecha:** 28-11-2026. **Estado:** implementado, validado y aceptado localmente por el propietario al solicitar el diseño 5.02; se conservan los pendientes operativos del informe. **Base:** `master`, `c5f141d40f891dc1f6b9778779af9ee3f8372b90`. Sin commits, push, despliegues ni migraciones en bases habituales. Se conservaron los cambios previos de DA-01A y los documentos incorporados por el propietario durante esta actividad.

La autorización expresa del propietario comprende T-B01–T-B06, B1–B3 y siete lotes, ajustados por D-048–050. El Plan Maestro y Proyecto Base no se modificaron. D-051–054 se registran como producto futuro, sin horarios, jornadas o marcajes. D-055/056 se consolidaron documentalmente al diseñar 5.02, con aceptación de producto; no amplían ni cambian esta implementación B. D-057/058 siguen siendo propuestas futuras.

## 1. Resultado implementado

- Una cuenta global `users.id`, con o sin correo, conserva contraseña, roles administrativos y concesiones por organización. Las cuentas nuevas laborales no obtienen membresía administrativa. No se generan direcciones ficticias para cumplir restricciones.
- Login por username, correo personal verificado o empresa + número textual. El POST legacy sigue funcionando; ambigüedades se deniegan sin fusionar ni modificar cuentas. El número `024` es distinto de `24`; dos organizaciones pueden utilizar el mismo texto.
- Numeración automática bajo lock organizacional y UNIQUE, o captura manual conservando ceros. Se consideran todas las reservas, incluidas históricas/deshabilitadas. El consecutivo decimal se incrementa como cadena, con mínimo de tres posiciones y máximo de 32; evita overflow. No se promete ausencia de huecos. No existe Employee/Employment todavía.
- Invitaciones individuales por correo o QR, token aleatorio de 256 bits, hash SHA-256, vigencia de 24 horas/10 minutos, reemisión y revocación. GET no activa. Un POST del titular consume y acepta sin segunda aprobación administrativa (D-050). Una referencia ligada sólo admite su misma cuenta autenticada, con contraseña actual.
- El correo de entrega no se vuelve automáticamente factor personal: la nueva persona debe declararlo expresamente como propio/no compartido; puede incorporar su cuenta sin correo aun desde una invitación por email. QR no verifica correo. Incorporar una cuenta existente no altera su correo, password ni otros accesos.
- Contacto propio cifrado: teléfono y correo de puesto, sin uso para autenticación. Agregar/cambiar correo personal requiere contraseña, username propio y confirmación del enlace dirigido al nuevo correo; el anterior se conserva hasta el commit.
- Recuperación propia por correo verificado o uno de diez códigos personales de un uso. El reset por código y cambio de contraseña suceden en el mismo POST/transacción. Los códigos sólo se muestran al emitirlos; hashes, generación y revocación quedan persistidos.
- QR de recuperación supervisada sólo para perfil personal sin privilegios administrativos/internos ni otros accesos legítimos, incluidos históricos. Se reevalúa al emitir y consumir. Cuentas multiempresa/privilegiadas derivan a caso independiente, sin revelar sus otras organizaciones al responsable.
- Recuperación independiente: código personal previamente vinculado presentado por el titular, dos revisores explícitos distintos y ajenos a sus organizaciones, QR temporal y revalidación. Ni comercial ni superadmin obtienen esta facultad automáticamente. Sin evidencia independiente el caso permanece cerrado al reset. El correo personal conserva su recuperación directa; no requiere pasar por revisores.
- Rotación de contraseña/identidad invalida versiones de sesión, remember, desafíos, códigos y tokens legacy aplicables. Recuperación exige nuevo login; cambio propio conserva sólo la sesión actual regenerada. Una revocación laboral ordinaria no rota credenciales globales ni retira otros accesos.
- Portal y formularios reutilizan componentes de Acerca. Marca de organización tomada en modo lectura del programa de Fidelización del mismo tenant, sin consumidores/tarjetas ni obligación de contratarlo. Logo gestionado, color hexadecimal validado y tinta blanca/negra elegida por contraste; fallback sin marca. Marcador local: **`#7C3AED` + `🔑`**, sin cambiar el sidebar.

`config/attendance.php`: `enabled=false`, organizaciones vacías. `config/identity.php`: `enabled=false`, revisores vacíos. La UI B sólo se habilita explícitamente en local/testing. Los identificadores globales ya instalados conservan su contrato de autenticación; deshabilitar Asistencia no elimina el username de una cuenta legítima. Ningún entorno habitual fue habilitado.

## 2. Migraciones y persistencia

Los siete archivos tienen prefijo `database/migrations/2026_11_28_`; la migración `000001` de A y sus tres tablas conservan su esquema.

| Lote / archivo | Operación y restricciones |
|---|---|
| B-M01 `000002_extend_account_identity.php` | `users.email` nullable; username canónico ASCII único, modo legacy/personal, credential_version positivo. UNIQUE funcional `lower(trim(email))`. Preflight de colisiones antes de modificar esquema; no deduplicación automática. |
| B-M02 `000003_add_employee_company_code.php` | Código empresarial global único, nullable, mayúsculas, de 3–12 caracteres empezando por letra. El servicio conserva el código asignado. |
| B-M03 `000004_create_employee_access_identifiers.php` | Número textual, estados/revisión; UNIQUE org+número y org+usuario, FKs y CHECKs. Una referencia ligada conserva titular; historial no reciclado por los servicios. |
| B-M04 `000005_create_employee_access_invitations.php` | Token hash único, destinatario cifrado, revisión, estados/transporte/fechas; FK compuesta organización+identificador, UNIQUE identificador+revisión, índice único parcial para una pendiente. Consumo coherente con actor/fecha por CHECK. |
| B-M05 `000006_create_identity_challenges_and_cases.php` | `account_recovery_cases` e `identity_challenges`; propósito, versión, revisores, estado/expiración. FK compuesta usuario+caso; recover_qr exige caso. Aprobación y elegibilidad revalidadas bajo lock. |
| B-M06 `000007_create_account_recovery_codes.php` | Selector único, hash del secreto de 128 bits, generación, uso/revocación y FK usuario. |
| B-M07 `000008_create_account_security_and_contacts.php` | `account_security_events`: sujeto/actor/origen/referencias y acción/fecha, sin payload de secretos; `user_contact_points`: valor cifrado y UNIQUE usuario+tipo. La FK de invitación permite rastrear correcciones. |

**Siete tablas nuevas**, más ampliaciones de User/Organization; sin extensiones, roles de aplicación nuevos, RLS, dependencias ni tablas laborales adicionales. Eventos B son de gestión/seguridad de cuenta; eventos A son de concesión; ninguno representa asistencia.

Las FKs impiden borrar referentes de evidencia. El código aplica la inmutabilidad de número/titular a través de servicios; no se afirma que un administrador SQL con escritura directa no pueda alterar esos datos. Una corrección posterior a consumo no reasigna el registro: se retira el acceso erróneo y se reserva otro número para la persona correcta.

Se ensayó ida/vuelta de los siete lotes con fixtures compatibles en PostgreSQL. El rollback de B-M01 rechaza volver a NOT NULL si ya existen cuentas sin correo; no se ofrece rollback automático de una implantación real. Con cuentas incorporadas, retirar tablas/columnas perdería identidad y requiere plan propio.

## 3. Rutas y componentes

`routes/identity.php`, incluido desde `routes/web.php`, define las rutas B; middleware `IdentityBoundary`, `auth.session` en rutas propias y autorización laboral explícita de A en gestión. `IdentityRequest` rechaza campos ajenos; se mantienen CSRF, límites de tasa, no-store/noindex/no-referrer y exclusión de analítica de presencia. `CheckCredentialVersion` actúa en sesiones web globales.

| Rutas | Finalidad |
|---|---|
| `GET/POST /login` | Resolver los tres modos y contrato legacy con el guard web; destino de A, límites por identidad/IP y cuenta/IP para evitar alternar alias. |
| `GET /incorporacion/{token}`; POST `/iniciar-sesion` y `/aceptar`; `GET /incorporacion/continuar` | Invitación, autenticación existente, retorno y aceptación explícita. |
| `GET/POST /admin/employee-access/invitaciones`; POST `/invitaciones/{id}/revocar` y `/codigo-empresa` | Emitir, corregir/reemitir usando referencia existente, revocar, consultar estado y asignar código empresarial. |
| `GET/PUT /mi-espacio/cuenta/contacto`; PUT `/mi-espacio/cuenta/identidad` | Cuenta propia, contacto y elección inicial de username. |
| POST `/mi-espacio/cuenta/verificar-correo` y `/mi-espacio/cuenta/codigos-recuperacion`; PUT `/mi-cuenta/password` | Factores personales, códigos y cambio propio. La ruta de contraseña de A también rota versiones. |
| `GET /recuperar-acceso`; POST `/recuperar-acceso/correo` y `/codigo`; `GET/POST /identidad/confirmar/{token}` | Solicitud genérica, recuperación por factor y confirmación de correo. |
| POST `/admin/employee-access/recuperaciones` y `/recuperaciones/{case}/revocar` | Caso supervisado de su organización y revocación del QR pendiente. |
| `GET/POST /recuperar-acceso/caso/{case}` | Aportación personal de evidencia al caso; sin revelación de expediente. |
| `GET /soporte/identidad/recuperaciones`; POST `/{case}` y `/{case}/revocar` | Lista mínima, revisión independiente y revocación. Revisores explícitos; sin exposición de códigos personales. |

Servicios en `app/Identity/`: `EmployeeNumbers`, `EmployeeInvitations`, `LoginIdentityResolver`, `PersonalIdentity`, `AccountRecovery`, `AccountCredentials`, `IdentitySupport`, `EmployeePortalBranding`. Modelos correspondientes a identificadores, invitaciones, desafíos, casos, códigos y contactos. Controladores `IdentityController` y `Admin/EmployeeInvitationController`.

`SendIdentityMail` es un job cifrado, emitido después del commit por la infraestructura existente; revalida token/estado/vigencia/cuenta antes de enviar. `IdentityMail` presenta una URL de propósito específico. Pruebas interceptan correo/cola; no hubo envíos reales. “Proveedor aceptó” no significa entrega ni activación. Reemisión invalida jobs viejos; un envío ya en vuelo puede llegar con enlace revocado, que el servidor no consume.

Integración transversal acotada: `AuthController`, `LoginRequest`, `PasswordRecoveryController`, `AccountActivationController`, `User`, `bootstrap/app.php`, límites en `AppServiceProvider`, exclusión en `ObserveSitePresence` y lock de User al modificar membresías en `MemberController`. Altas de concesión/membresía y recuperación coordinan el mismo User; no se conceden permisos por una búsqueda global de candidatos.

## 4. Evidencia ejecutada

PHP **8.2.12**, PHPUnit **11.5.56**, PostgreSQL **18.6**. **PostgreSQL 14 no fue ejecutado**; la revisión de sintaxis/estructuras compatibles no sustituye esa prueba.

| Ejecución final | Resultado |
|---|---|
| Regresión completa inicial A + pruebas A/B, SQLite `:memory:` | **144 pruebas / 2.133 aserciones**, todas aprobadas; 42,278 s. |
| Mismo conjunto funcional, PostgreSQL nuevo | **144 / 2.025**, aprobado; 61,616 s. |
| Restricciones/concurrencia previa A, PostgreSQL | **8 / 131**, aprobado; 41,851 s. |
| Restricciones/concurrencia nueva B, PostgreSQL | **10 / 201**, aprobado; 45,777 s. |
| Total de la ejecución PostgreSQL final | **162 pruebas / 2.357 aserciones**, todas aprobadas. |
| Exportación UI posterior: variante email y sustitución de secretos ficticios en evidencia | **3 / 58**, SQLite memoria, aprobado; 2,889 s. Sólo cambió el exportador de pruebas. |
| Ajuste final acotado: exigir username antes de emitir códigos a legacy y foco con contraste | **32 / 364**, SQLite memoria, aprobado; 8,273 s. Incluye toda la suite focalizada B y sus vistas. |

Transcripts: [SQLite — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [PostgreSQL — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [UI — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [focalizadas finales — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Las aserciones difieren entre motores por guardas específicas; no se suman repeticiones como cobertura nueva. La última guarda de emisión de códigos legacy (requiere username para que sean utilizables) y el ajuste CSS de foco son posteriores a la regresión completa; se verificaron con las 32 focalizadas, sin repetir PostgreSQL porque no cambiaron SQL, esquema ni protocolo concurrente. El exportador añadió después dos aserciones de la variante email.

Regresión: AccountActivation, RememberLogin, PasswordRecovery, LoginRateLimit, SaasMembers, SaasIsolation, ClientOnboarding, CommercialExecutive, ProfileMenu, AdminNavigation, WelcomePresentation, EmployeeAccess/Views y EmployeeIdentity/Views. `AdminNavigationTest` conserva comprobaciones de marcador desde fuente y exclusión de superficies públicas/de cliente: no se redujo cobertura de seguridad.

Durante la validación se corrigió la adopción de sesiones legacy para aceptar el HMAC actual y el hash raw de Laravel, manteniendo rechazo del hash obsoleto. Un fixture de color inválido excedía VARCHAR(7) en PostgreSQL; se sustituyó por un hexadecimal inválido de longitud admisible para probar el fallback sin infringir otra restricción. No se debilitó el esquema para acomodar el test. También se separó el limitador de página de los límites de mutación, que inicialmente compartían llave.

Comprobaciones adicionales: lint PHP de 89 archivos modificados/nuevos sin errores, y `git diff --check` sin defectos de whitespace. Se verificó ausencia del último directorio temporal y de un listener en 55442.

Comando SQLite reproducible:

```powershell
php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --colors=never --do-not-cache-result --filter '(AccountActivationTest|RememberLoginTest|PasswordRecoveryTest|LoginRateLimitTest|SaasMembersTest|SaasIsolationTest|ClientOnboardingTest|CommercialExecutiveTest|ProfileMenuTest|AdminNavigationTest|WelcomePresentationTest|EmployeeAccessTest|EmployeeAccessViewsTest|EmployeeIdentityTest|EmployeeIdentityViewsTest)::'
```

Runner autorizado: `php tests/Support/run-da01b-postgres.php`. Reutiliza y adapta las guardas de A: prefijo y manifiesto propios, puerto 55442, host 127.0.0.1, esquema public, rol sin superuser/createdb/createrole/replication/bypassrls, data_directory y system_identifier verificados antes de consultas/migraciones. Rechaza URL/read/write overrides, manifiestos ambiguos y bases/roles/puertos ajenos. No lee `.env` para seleccionar destino.

Última instancia: `acerca_da01b_test_0d43dc15355e`, rol `da01b_runner_0d43dc15355e`, system_identifier `7713298522657664552`. Directorio temporal propio `acerca-da01b-pg-0d43dc15355e`. **Base eliminada, servidor detenido y directorio eliminado tras revalidar identidad**, según transcript. Las instancias anteriores de esta actividad también se limpiaron; no se reutilizó una base de A ni de otro módulo.

### Concurrencia real

Procesos PHP independientes esperan locks observados en `pg_stat_activity` (con limpieza de snapshot estadístico); los fixtures están confirmados y visibles entre conexiones. No se presentan transacciones secuenciales de SQLite como prueba de carreras.

| Carrera / prueba PostgreSQL B | Resultado comprobado |
|---|---|
| Dos números automáticos | Dos éxitos, `001` y `002`. |
| Automático contra manual `001` | Un éxito y un rechazo; siguiente reserva `002` incluso al deshabilitar el registro anterior. |
| Dos reemisiones del mismo identificador | Revisiones 1/2; sólo una pendiente y anterior revocada. |
| Dos consumos del mismo token | Un éxito y 410; una cuenta sin email, una concesión y dos eventos A. |
| Reemisión antes del consumo en espera | Token viejo 410, sin cuenta/concesión nueva. |
| Username igual en dos tenants | Un éxito y validación fallida, sin registros parciales del perdedor. |
| Dos resets con mismo código personal | Un éxito; versión global incrementada una vez, código consumido una vez. |
| Dos correos personales hacia una dirección común | Una confirmación; perdedor conserva versión/estado anterior. |
| Otro acceso legítimo confirmado antes del reset supervisado en espera | Reset rechazado; no cambia versión ni consume desafío. |
| Constraints e ida/vuelta de siete lotes | FK/CHECK/UNIQUE/PK e índice canónico presentes y validados; eliminación/recreación con fixtures compatibles. |

Las pruebas funcionales añaden expiración, pérdida de facultad del emisor, replay, propósito erróneo, IDOR, dos organizaciones ficticias, cuenta dual, recontratación, corrección de destinatario, correo de puesto, errores de envío, dos revisores y evidencia insuficiente, revocación de QR y sesiones. No se afirma una prueba de carga ni cobertura de todos los interleavings posibles.

## 5. Evidencia visual

Respuestas HTML reales de Laravel con fixtures ficticios, servidas por un proceso GET/HEAD de loopback sin Laravel ni base de datos. Los exportadores sustituyen CSRF, enlaces, QR y códigos por demostraciones no utilizables. No se completaron formularios contra una aplicación real desde el navegador.

**28 capturas de 14 pantallas.** Vista de escritorio **1280 × 900** y móvil **390 × 844**, capturas de página completa. [Métricas y foco — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): sin desbordamiento horizontal ni imágenes rotas; salto de teclado al contenido con foco visible. Pruebas verifican logo ajeno rechazado y contraste/fallback con colores extremos. Esto no sustituye una auditoría WCAG, lector de pantalla ni pruebas en teléfonos físicos.

| Pantalla | Escritorio | Móvil |
|---|---|---|
| Login empresa+número | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Perfil con marca | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Cuenta/contacto/seguridad | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Incorporación QR sin correo | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Incorporación por correo | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Gestión | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Entrega QR | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Recuperación | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Códigos propios | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Verificación de correo | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Restablecimiento | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Revisión independiente | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Aportar evidencia | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Invitación no disponible | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) | [JPG — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

## 6. Diferencias y límites frente a la propuesta inicial

1. D-048/049 sustituyen el alta exclusivamente manual por consecutivo protegido y reserva histórica. Se resolvió en el esquema aprobado, sin dominio laboral adicional.
2. D-050 elimina el código separado de ocho dígitos y la segunda aprobación. Se conservan hash, TTL, reautenticación de cuenta ligada, POST, aceptación y límites. El riesgo de destinatario incorrecto permanece expresamente reconocido.
3. B-M07 concreta la referencia de invitación en auditoría para corregir/revocar con trazabilidad; no agrega otra tabla o dominio.
4. Recuperación por código se completa atómicamente en el mismo POST, sin credencial intermedia de diez minutos. En casos independientes se comprueba código propio; correo verificado usa recuperación directa. Sin ningún factor no se emite reset, aunque existan dos revisores.
5. Rutas/nombres de servicios se concretaron según §3. Reemisión comparte POST con emisión; la consulta global de eventos queda diferida. No se inventó un aviso laboral jurídicamente aprobado/versionado: permanece como requisito previo a datos laborales reales.
6. Revocación de sesiones: borrado inmediato si driver database usa la conexión de aplicación; los otros drivers se invalidan al siguiente request mediante credential_version. No se afirma detener una respuesta que ya estaba en ejecución ni revocar futuras cookies aún inexistentes.
7. El límite organizacional de locks se usa para gestión ocasional; no es arquitectura de un futuro motor de marcajes. El responsable actual sigue teniendo ámbito organizacional, no delegación por obra.

## 7. Pendientes que requieren otra autorización o entorno

- PostgreSQL 14 exacto, collation/locale reales, privilegios del rol de migración, respaldo/restauración y revisión de colisiones en datos persistentes. La migración bloquea duplicados canónicos; cualquier saneamiento requerirá un plan y aprobación específicos. El laboratorio no acredita operación remota.
- Publicación/activación en efra.biz y, separadamente, acerca.mx: preflight del procedimiento vigente, secretos/transporte real, HTTPS, redacción de URLs con tokens en logs y cachés/proxies. No hubo correos reales ni prueba de recepción en proveedor.
- Protocolo excepcional sin factores personales, designación de revisores reales, retención/privacidad y aviso laboral versionado. La posesión de un token no certifica identidad física; una organización monoempresa autorizada sigue siendo autoridad de confianza para la recuperación supervisada aprobada.
- Diseño 5.02 de entidades patronales, empleados/relaciones y recontratación; después integración 5.03, delegación de residentes y credencial laboral 5.04. PWA, Web Push, offline, centros, placas, geocercas, horarios y jornadas conservan puertas propias.
- Aceptación visual del propietario y usabilidad en dispositivos reales. Las capturas no certifican NFC, GPS, email real, terminales ni captura offline.

No queda un componente autorizado de B bloqueado por una decisión de esquema adicional. Las precisiones se resolvieron dentro de los siete lotes aprobados. Un bloqueo transitorio de revisión automática del parche de autenticación se resolvió aportando la autorización explícita del propietario; no se eludió ni quedó pendiente.

## 8. Estado final y siguiente paso

Checkout `master` en el mismo commit base, con cambios locales de A/B y documentación del propietario sin commit; [estado del repositorio — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Evidencias, migraciones, pruebas y scripts permanecen revisables. `.env`, dependencias, Proyecto Base y Plan Maestro no fueron modificados. Laboratorio desechable eliminado; vista previa local detenida al cerrar. Los archivos nuevos del propietario (incluidas adendas/UX futuras) se conservaron.

El siguiente paso recomendado es **diseño técnico 5.02**, reutilizando identidad y numeración ya verificadas, sin repetir la auditoría general ni implementar empleo/centros/credenciales antes de aprobar su paquete. El prompt único se entrega en la respuesta de cierre. La actividad se detiene aquí después de presentar los resultados de DA-01B.
