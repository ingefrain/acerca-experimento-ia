# DA-01B — Identificación, activación y recuperación

**Fecha:** 28-11-2026. **Estado:** T-B01–T-B06 autorizados expresamente e implementados en local; cierre y evidencias en `DA01B_IMPLEMENTACION.md`. DA-01A validado localmente en SQLite y PostgreSQL 18.6; ver `DA01A_IMPLEMENTACION.md`. La autorización posterior del propietario incluye los siete lotes, autenticación y sesiones, exclusivamente en SQLite memoria y PostgreSQL nuevo desechable. D-048–050 sustituyen las restricciones iniciales indicadas abajo; D-051–054 sólo documentan alcance futuro.

## 1. Antecedente de autenticación anterior a B

Inspección focalizada del checkout `master`, base `c5f141d40f891dc1f6b9778779af9ee3f8372b90`, conservando cambios locales. No se consultaron cuentas reales ni bases habituales. La auditoría disponible es `docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md`; no se encontró otra auditoría de identidad independiente en `docs/`.

- `LoginRequest::credentials()` busca `LOWER(email)` y conserva la dirección persistida; `AuthController::store()` usa el guard `web`, `Auth::attempt`, cuenta activa/no pendiente y remember de 30 días para internos o 90 para otros. Regenera sesión y conserva `password_hash_web`. DA-01A decide el destino personal sin quitar el administrativo a cuentas de doble función.
- `users.email` es obligatorio y único; `password` obligatorio con cast `hashed`. `email_verified_at` existe, pero el login actual no lo exige. `User` no implementa actualmente `MustVerifyEmail`. `organization_user` conserva roles administrativos; las concesiones laborales referencian `users.id`, no email.
- `AccountActivationService` crea cuentas administrativas pendientes, usa tokens de 64 caracteres hasheados, revoca anteriores y consume bajo lock. Su elegibilidad exige membresía administrativa o ejecutivo: **no es el servicio de invitaciones laborales**. El consumo actual no acredita `email_verified_at`.
- `PasswordRecoveryController` usa el broker nativo con `password_reset_tokens.email`, respuesta genérica, transacción, hash y rotación de remember. No puede aplicarse sin adaptación a una cuenta sin correo o confundir contacto de cargo con factor personal.
- `LoginAttemptLimiter` tiene ventanas por identidad/IP e IP, con HMAC en claves/logs. Las rutas privadas de A usan `auth.session`; esto se conserva y se prueba en cada integración.

## 2. Componentes reutilizables y separación

| Componente actual | Uso propuesto |
|---|---|
| Guard web, User, Hash, sesión/CSRF, logout y middleware de cuenta | Una única identidad y contraseña; ampliar resolución de identificador antes del mismo guard. |
| `LoginAttemptLimiter` | Conservar límites existentes y agregar llaves por cuenta resuelta para evitar alternar alias como evasión. |
| `EmployeeAccess`, `EmployeeContext`, políticas y eventos de A | Reutilizar aceptación propia, revocación, contexto y auditoría. Una nueva entrada de incorporación deberá comprobar invitación consumida; no relajar `candidates()` para buscar globalmente. |
| Activación/recuperación vigentes | Mantener rutas y contratos legacy; reutilizar patrones de hash, expiración, locks y no-store, sin conceder membresía administrativa temporal. |
| `NotificationDispatcher::afterCommit()` y `canDeliverEmail()` | Reusar transporte/configuración y envío posterior al commit. La API `activation()` no devuelve estado suficiente: agregar adaptador laboral con estados explícitos, sin reinterpretar el envío administrativo. |
| `SmartLinkQrService` y librería QR ya instalada | Evaluar generación de PNG de una URL temporal mediante la librería existente; no crear Smart Links ni acoplar alta laboral a contratación comercial. |
| `LoyaltyCardPresentation`, `LoyaltyProgram::logoUrl()`, `ImageProcessor` | Patrones de color, contraste, URL de recurso gestionado y presentación mínima. Nunca consultar consumidores, tarjetas, visitas o cookies para identificar empleados. |

No se necesita instalar dependencias para este paquete. Los residentes siguen fuera de B: la gestión inicial requiere responsable organizacional autorizado de A, no permiso global derivado de ser administrador.

## 3. Tres modalidades y destino

Se propone ampliar `/login` con modalidad explícita `username`, `personal_email` o `employee_number`. Un POST antiguo que envía `email/password` sin modalidad conserva la vía legacy. No inferir empresa por la primera coincidencia, email de contacto o última sesión administrativa.

| Modalidad | Resolución exacta | Autorización posterior |
|---|---|---|
| A: `juanito` + contraseña | Username canónico global → un `users.id` | Cuenta activa/no pendiente. Destino actual de A según accesos existentes. |
| B: correo personal + contraseña | Email canónico único, modo personal y `email_verified_at` válido | Mismas condiciones. Dirección de cargo o pendiente no sirve en perfiles nuevos. |
| C: `CPQ` + `024` + contraseña | Código de organización → identificador laboral ligado → mismo `users.id` | Organización habilitada/activa, número habilitado y concesión activa o histórica aceptada. Pendientes entran por username/email para aceptar. Retiro/revocación no autentica por este alias. |

`CPQ` es sólo un ejemplo, no se reserva ni crea empresa real. `024` es distinto de `24`; el mismo número en otra empresa puede corresponder a otra cuenta. Una cuenta multiempresa conserva un solo password y username. Revocar el alias o concesión de A no cambia credenciales ni accesos de B. Histórico permite portal histórico, nunca captura.

La modalidad C orienta el contexto personal a la organización comprobada después de autenticar; no modifica el contexto administrativo. Mantener destino administrativo para doble función. Credenciales inválidas, identificador ambiguo, empresa deshabilitada y concesión revocada comparten error genérico; nunca mostrar organizaciones ajenas.

```mermaid
flowchart TD
 A[POST login con modalidad] --> B{Tipo de identificador}
 B -->|Usuario| C[Resolver username canónico]
 B -->|Correo| D[Resolver correo personal verificado o contrato legacy]
 B -->|Empresa y número| E[Resolver código y número textual en su ámbito]
 C --> F[Aplicar límites y comprobar cuenta y contraseña con guard web]
 D --> F
 E --> F
 F --> G{Identidad y accesos válidos?}
 G -->|No| H[Error genérico sin sesión]
 G -->|Sí| I[Regenerar sesión y conservar versión de credenciales]
 I --> J[Destino A y contexto personal comprobado]
```

## 4. Cambios en User, organizaciones y concesiones

**T-B01 autorizado e implementado localmente:** permitir `users.email = NULL`; agregar `username` nullable único, `auth_identity_mode` (`legacy` por defecto o `personal`) y `credential_version` entero positivo por defecto 1. No cambiar `users.id`, contraseñas, roles, membresías ni direcciones actuales. Las cuentas nuevas laborales requieren username propio y modo personal; así conservan una vía global aun si dejan todas las empresas.

`Organization` recibiría `employee_login_code` nullable único. No reemplaza slug, dominio ni identificador fiscal. Sólo responsable con facultad de configuración explícita podrá asignarlo; nunca el trabajador. Su definición inicial puede hacerse en fixtures locales; UI administrativa acotada requiere esa política, sin conceder facultad a residentes.

Las tres tablas de A conservan su esquema. El identificador numérico vive en una tabla separada. La aceptación de nueva incorporación usará el mismo servicio transaccional de concesiones y sus eventos, con una prueba de asociación distinta y explícita: invitación válida, identidad comprobada y aceptación del titular. No se agregan datos de empleo, centros ni permisos administrativos al grant.

## 5. Representación mínima del número laboral

`employee_access_identifiers`: reserva y asociación de login, **no Employee/Employment**. Incluye organización, número como texto, `user_id` nullable mientras está reservado, estado `reserved/linked/disabled`, revisión, actor y fechas. Una fila reservada permite invitar antes de tener cuenta. Tras vincular, `user_id` es inmutable; otra persona requiere otro número, no reasignación silenciosa. Una baja deshabilita el alias sin borrar su historia. Recontratar a la misma persona reutiliza esta referencia de acceso, sin pretender representar la nueva relación laboral.

Unicidad `(organization_id, employee_number)` y `(organization_id, user_id)`; varios NULL permitidos en la segunda. FK de organización/usuario/actor, clave `(organization_id,id)` para invitaciones y CHECK de estado: reservado sin usuario; vinculado/deshabilitado conserva usuario si ya existió. Reserva cancelada conserva número; cambio excepcional requerirá diseño posterior. D-048/049: B asigna automáticamente el siguiente valor decimal bajo lock de la organización, considerando todas las reservas históricas. Incrementa cadenas decimales sin convertirlas a entero, con ancho mínimo de tres dígitos; acepta números manuales y conserva sus ceros. `024` y `24` permanecen distintos. Unicidad en base de datos protege la carrera manual/automática; no se promete ausencia de huecos. No se añade una tabla de secuencias ni Employee/Employment. En 5.02, Employee/Employment podrá referenciar esta identidad sin cambiar el ID global.

## 6. Correo opcional y contacto

No generar direcciones ficticias. Cuenta nueva sin correo: `users.email=NULL`, `email_verified_at=NULL`, username y contraseña del titular. El broker de correo no se invoca para NULL. Omitir notificaciones sin destino válido; adaptar plantillas/listados de User a un estado “Sin correo personal”, nunca interpolar NULL como destinatario.

Para agregar o cambiar correo personal: sesión reciente y contraseña actual → desafío enviado a la nueva dirección → POST de confirmación → sustitución atómica sólo si continúa libre y el desafío pertenece a ese usuario. Mantener la dirección anterior hasta confirmar; un intento o fallo de envío no destruye el acceso. Una invitación email válida puede acreditar posesión sólo de su dirección exacta después de comprobar identidad y completar POST; la activación QR no verifica correo.

`user_contact_points` separa correo de cargo y teléfono de los identificadores de acceso. Sólo el titular los edita desde su cuenta; no se ofrecen como recuperación. Teléfono es contacto declarado, sin afirmar verificación ni introducir SMS. Correos de cargo no se clasifican mediante heurísticas sobre “ventas” o “logística”: el titular declara finalidad y las rutas autorizadas la aplican. Las cuentas legacy no se reclasifican automáticamente.

## 7. Normalización, unicidad y antiabuso

- Username: trim exterior, ASCII a minúsculas, patrón `[a-z][a-z0-9._-]{2,31}`; rechazar espacios interiores/Unicode, no transliterarlos. Lista reservada explícita (`admin`, `root`, `acerca`, `support`, `soporte`, `system`, `login`, `api`). `efra` y `juanito` son válidos si están libres. Unicidad y CHECK canónico en base; responder colisión sin revelar titular. Cambio de username fuera de B inicial; no reciclaje automático.
- Código empresarial: trim y mayúsculas ASCII, `[A-Z][A-Z0-9]{2,11}`; único global, público y no secreto. No reasignar a otra organización ni reciclar después de deshabilitar. Mantenerlo estable en B.
- Número: trim y mayúsculas ASCII, `[A-Z0-9][A-Z0-9-]{0,31}`. Es un identificador textual de hasta 32 caracteres; no conversión numérica ni padding. Se permite alfanumérico para no imponer nómina futura. Ceros conservados y comparación exacta del canónico por organización.
- Email: trim/minúsculas como contrato existente; no quitar puntos ni etiquetas `+`. Validación de sintaxis vigente. Proponer índice único sobre `LOWER(email)` donde no sea NULL, además del índice actual. **Antes de crear ese índice:** detectar ambigüedades sobre una copia autorizada; si existen, detener esa migración y resolver caso por caso con autorización. No fusionar, borrar, reescribir ni elegir arbitrariamente una cuenta. En esta intervención no se consultaron datos reales y no se afirma que no existan colisiones.
- Mantener límite 5 intentos por identidad/IP y 30 por IP/minuto; sumar llave por `user_id` resuelto para que tres modalidades no tripliquen intentos. Hashear una contraseña ficticia cuando no haya candidato para reducir diferencias de tiempo; mensajes equivalentes y HMAC sin identificadores en logs. No usar código empresarial, número ni teléfono como secreto.

## 8. Migraciones autorizadas y creadas (sólo laboratorio)

| Lote | Operación y restricciones mínimas |
|---|---|
| B-M01 | Alterar `users`: email nullable, username único/normalizado, modo legacy/personal con CHECK, credential_version > 0; índice canónico de email sujeto a preflight de colisiones. No backfill de usernames o direcciones. |
| B-M02 | Agregar código empresarial nullable/único/normalizado a `organizations`. |
| B-M03 | Crear `employee_access_identifiers` conforme a §5; índices org/estado y usuario/estado; RESTRICT en FKs. |
| B-M04 | Crear `employee_access_invitations`: org, identifier_id, issuer_user_id, canal, revisión, token_hash único, comprobación de persona, destinatario cifrado, delivery_status, fechas de envío/expiración/revocación/consumo y consumed_by nullable. FK compuesta org/identifier. Estados/fechas coherentes por CHECK; índice por org/identificador/vigencia. Una invitación vigente por identificador mediante índice único parcial; las pendientes anteriores, incluso vencidas por fecha, se revocan bajo lock al reemitir; la UI indica el vencimiento sin requerir un job. |
| B-M05 | Crear primero `account_recovery_cases`: user_id, solicitante/ámbito origen nullable, tipo de prueba, referencia mínima de evidencia, estado, dos revisores independientes cuando proceda, fechas/revisión y UNIQUE(user_id,id). Luego `identity_challenges`: user_id, propósito (`verify_email`, `recover_email`, `recover_qr`), token_hash único, destino nuevo cifrado si aplica, case_id nullable, credential_version esperado, expires_at/used_at/revoked_at y actor. FK compuesta (user_id,case_id) al caso; CHECK de propósito y case_id no nulo para recover_qr. El servicio comprueba aprobación del caso bajo lock, no un CHECK entre tablas. Índices usuario/propósito/vigencia. Sin copias de documentos personales. |
| B-M06 | Crear `account_recovery_codes`: user_id, generación, selector no secreto, hash del secreto, used_at/revoked_at; UNIQUE(selector), índice usuario/generación. Consumo único y revocación de generación bajo lock del User. |
| B-M07 | Crear `account_security_events`: usuario sujeto, actor nullable, organización de origen nullable, acción tipificada, referencias de caso/desafío/invitación y resultado/fecha; sin contraseñas, tokens, códigos ni destinos de correo en payload libre. Índices usuario/fecha y caso. Crear `user_contact_points`: user_id, tipo `role_email/phone`, valor cifrado, fechas; UNIQUE(user_id,tipo), sin uso para login/reset. |

Son **siete lotes autorizados, siete tablas nuevas**, más modificaciones a `users` y `organizations`; no cambios a las tablas de A. Campos comunes: PK, timestamps según naturaleza, FKs RESTRICT; no cascadas que borren evidencia. Índices parciales usan estados persistidos, nunca `NOW()` en predicados. SHA-256 para tokens aleatorios de 256 bits; hash resistente a fuerza bruta para códigos introducidos por personas. Cifrado de destinatarios con mecanismos existentes de Laravel, claves por entorno; no imprimirlos en pruebas/evidencia.

Migraciones aditivas salvo la relajación de nullabilidad, sin extensiones PostgreSQL ni RLS nuevo. Ensayar en SQLite memoria y PostgreSQL desechable, incluido rollback con fixtures. **Rollback operativo no automático:** volver email a NOT NULL o eliminar identificadores con cuentas sin correo perdería acceso; preferir corrección hacia delante y mantener autenticación global una vez haya usuarios que dependan de ella. Deshabilitar Asistencia no puede apagar el username de una cuenta legítima ya incorporada.

## 9. Compatibilidad y transición legacy

Usuarios existentes quedan en `legacy`, sin username obligatorio ni verificación retrospectiva forzada. Login/reset/activaciones actuales conservan pruebas y rutas. El índice canónico tiene la precondición de §7; el preflight no muta datos. Mantener consultas exactas y denegar ambigüedad sin elegir el primer resultado; cualquier conflicto real requiere resolución específica antes de habilitar la nueva vía.

Adhesión voluntaria de legacy a modo personal: autenticar, elegir username y confirmar un correo personal mediante su enlace. Elegir username o generar códigos por sí solos conserva el contrato legacy anterior; no cambia silenciosamente su finalidad. El correo de cargo anterior puede copiarse como contacto sólo con confirmación del titular; no conservarlo como factor personal nuevo. No mover automáticamente todas las cuentas ni deducir personas por nombre/teléfono/email. Una persona con cuenta existente debe autenticarse y aceptar la nueva asociación; la invitación nunca cambia su password ni roles.

Auditar consumidores de `users.email`: LoginRequest, recuperación/broker, activación administrativa, validadores de miembros/onboarding/comercial, vistas de cuenta/perfil, notificaciones y exportaciones. Los flujos administrativos que todavía exijan correo mantienen esa exigencia para sus nuevas altas; no convertir un perfil laboral sin correo en administrador por efecto lateral. Nuevo modo personal no pasa por el reset legacy por ausencia de parámetro de modalidad.

Una identidad global es el contrato de la aplicación, no una deduplicación biométrica: ante sospecha de cuenta previa se deriva a autenticación/recuperación, sin crear otra para sortear el problema. Sin evidencia suficiente no se puede certificar automáticamente que dos nombres pertenecen a una misma persona.

## 10. Invitaciones email y QR, activación y corrección

**T-B03 autorizado, ajustado por D-050:** el responsable revisa persona, organización, número y canal antes de emitir. La posesión del enlace o QR válido permite completar el POST de incorporación con aceptación expresa, sin segunda aprobación ni código separado de ocho dígitos. GET nunca activa. Para una referencia ya ligada se exige la cuenta titular autenticada y su contraseña; la invitación no recupera ni reasigna esa cuenta.

Vigencias locales: correo 24 horas; QR supervisado 10 minutos. Token aleatorio de 256 bits, sólo hash en persistencia; QR con URL opaca. La nueva cuenta puede no tener correo incluso cuando la invitación llegó por email. Sólo si el titular declara expresamente que la dirección es personal se registra como correo verificado; la posesión del enlace acredita esa dirección. Un correo de puesto no se convierte automáticamente en factor. La cuenta existente conserva sus credenciales y correo.

Riesgo residual D-050: un destinatario incorrecto que posee una invitación todavía no asociada podría crear su cuenta y aceptar el acceso. La comprobación previa y el aviso no eliminan ese riesgo. Revocar/reemitir antes del consumo; después, revocar la concesión errónea con el servicio de A y reservar otro número para la persona correcta. Nunca reasignar el identificador ya consumido. La corrección queda trazada por invitación, actor y eventos; no se crea un expediente laboral ni una aceptación jurídica versionada en B.

Estados de invitación: pendiente, consumida, revocada, vencida. Estado de transporte separado: no_enviada, en_cola, proveedor_acepto, fallo. “Proveedor aceptó” no afirma entrega; sólo consumo válido registra activación. Un job de envío debe revalidar revisión, vigencia y destinatario antes de enviar, marcar resultado y proteger contenido sensible con job cifrado existente; no conservar token crudo en logs. Si no llegó a encolarse tras commit, mostrar fallo/reemitir, no éxito ficticio. Corregir correo o reenviar revoca inmediatamente todas las invitaciones anteriores del mismo identificador y crea un token nuevo en la misma transacción. Un job viejo no puede enviar ni cambiar el estado de la nueva revisión.

GET inspecciona y presenta; puede usar sesión/CSRF convencionales, pero no consume, activa, vincula ni marca correo verificado. No almacenar URLs sensibles en analítica, referer o caché; cabeceras de A y ninguna imagen de terceros en estas páginas.

```mermaid
flowchart TD
 A[Responsable autorizado comprueba persona y reserva número] --> B{Canal}
 B -->|Email| C[Revisar destinatario y dirección]
 C --> D[Emitir token y enviar tras commit con estado visible]
 B -->|QR| E[Mostrar QR temporal y entregarlo supervisadamente]
 D --> F[GET presenta sin consumir]
 E --> F
 F --> G{Cuenta existente?}
 G -->|Sí| H[Login propio sin cambiar credenciales]
 G -->|No| I[Titular elige username y contraseña sin email obligatorio]
 H --> J[POST explícito con token válido y aceptación]
 I --> J
 J --> K[Validar y consumir en transacción]
 K --> L[Portal con sesión convencional]
 D --> M[Corregir o reenviar]
 M --> N[Revocar versión anterior y emitir nueva]
```

Activación: orden de locks coherente con A, organización → usuario existente si aplica → identificador → invitación → concesión; para usuario nuevo, creación y comprobación de unicidad dentro de la misma transacción. Toda ruta que emita/revoque debe seguir el mismo orden. Revalidar facultad del emisor, alcance, revisión, expiración, posesión del token, cuenta vigente y aceptación del titular. Una carrera perdedora no deja User, alias o grant huérfanos. No basta `firstOrCreate` sin unicidad y protocolo de locks.

```mermaid
sequenceDiagram
 participant T as Titular
 participant S as Servicio de incorporación
 participant D as PostgreSQL
 T->>S: POST aceptar con CSRF, token y credenciales propias
 S->>D: Transacción y locks en orden común
 S->>D: Revalidar invitación, emisor, identidad y revisión
 alt Cuenta existente
  S->>D: Asociar user autenticado, sin cambiar password ni roles
 else Cuenta nueva
  S->>D: Crear User personal y alias únicos
 end
 S->>D: Aceptar concesión, evento y consumo único
 D-->>S: Commit
 S-->>T: Regenerar sesión y abrir portal
```

Si se declara cuenta existente pero se perdió acceso, recuperar primero. Si hay colisión de username/email, no crear usuario alternativo, no confirmar identidad por la colisión y no fusionar. El empleado puede usar su cuenta legítima desde otra empresa sin revelar esa afiliación al responsable local. Se exige reautenticación reciente al aceptar; la contraseña sólo viaja del titular al servidor.

## 11. Recuperación y política de revocación

**T-B04 autorizado e implementado:** cuatro entradas separadas, todas con error público genérico y límites. El password siempre lo establece el titular; el empleador nunca recibe códigos personales ni contraseña temporal definitiva.

1. Correo personal verificado: desafío `recover_email`, 30 min, hash, versión de credencial y consumo único. Para modo personal, usar servicio por `user_id`, no una entrada NULL al broker de email. Mantener broker legacy para cuentas legacy elegibles.
2. Códigos personales: emitir 10 códigos de 128 bits con selector, mostrar una sola vez tras reautenticación; almacenar sólo hashes y generación. Renovar revoca todos los anteriores. El mismo POST valida el código y establece la contraseña en una transacción, sin sesión intermedia ni ventana adicional de diez minutos. No abre una sesión de lectura. El código no contiene tenant ni número laboral. Nunca se muestra al responsable de empresa.
3. QR supervisado: solicitar caso y comprobar identidad. El responsable puede proponer recuperación únicamente de un perfil personal vinculado a su ámbito, sin privilegios administrativos/internos ni accesos legítimos de otras organizaciones, incluidos históricos. Revalidar elegibilidad al emitir **y** consumir. Token distinto del de alta, propósito recover_qr, TTL 10 min, hash y caso aprobado. Si la elegibilidad cambia, bloquear y derivar a Acerca.
4. Verificación independiente Acerca: caso global para multiempresa, perfiles privilegiados o ausencia de empleador activo. Revisores explícitos en configuración vacía por defecto, sin bypass automático de superadmin/comercial; dos revisores distintos, ninguno titular ni responsable de sus organizaciones. El procedimiento implementado comprueba un código personal previamente ligado; el correo verificado tiene su propia recuperación directa, sin necesidad de caso ni revisores y registrar referencia mínima, método, actores y revisión; nunca revelar empresas al solicitante local. Cuando el titular aún conserva un factor, privilegiar la recuperación propia y no introducir al empleador.

**Límite operativo concreto:** sin factor personal previamente ligado ni otra evidencia independiente previamente aprobada, dos firmas de operadores o un documento remitido por la empresa no prueban por sí solos el control de una cuenta global. El caso queda `needs_independent_evidence`, sin token de reset. El protocolo excepcional sin ningún factor requiere aprobación operativa posterior; B debe implementar la denegación y seguimiento, no un bypass. Pruebas locales usan revisores y evidencias simuladas. No se habilita soporte de recuperación real por este paquete.

```mermaid
flowchart TD
 A[Solicitud genérica de recuperación] --> B{Factor disponible}
 B -->|Correo personal verificado| C[Desafío de correo]
 B -->|Código personal| D[Validar código de un uso]
 B -->|Ninguno| E[Solicitar caso supervisado]
 E --> F{Sólo perfil personal de una empresa sin otros accesos?}
 F -->|Sí| G[Responsable verifica identidad y propone QR]
 F -->|No o incierto| H[Verificación independiente Acerca]
 H --> I{Evidencia independiente suficiente según protocolo?}
 I -->|No| J[Caso pendiente sin reset]
 I -->|Sí| K[Dos revisores autorizados y QR temporal]
 C --> L[POST del titular con contraseña nueva]
 D --> L
 G --> L
 K --> L
 L --> M[Revalidar riesgo y consumir bajo lock de User]
 M --> N[Rotar credenciales y revocar sesiones globales]
 N --> O[Volver a login; no cambiar concesiones]
```

En **recuperación**, cerrar todas las sesiones, rotar remember, aumentar credential_version, invalidar desafíos y códigos previos, borrar tokens legacy del usuario cuando tenga email y exigir nuevo login; emitir códigos nuevos tras reautenticar. Las sesiones sin versión sólo se adoptan durante transición legacy si la versión sigue en 1 y el hash conservado coincide (HMAC actual o formato raw de Laravel); si aún no hay hash, el middleware nativo lo inicializa; versión mayor o discrepancia obliga login. En **cambio propio de password**, conservar sólo la sesión actual regenerada; las demás quedan invalidadas. Aplicar revisión de versión en todas las rutas privadas que acepten sesión, no sólo en Asistencia, con regresión explícita. Revocación laboral ordinaria no cambia versión global. Futuras cookies laborales/terminales tendrán revocación propia y recibirán evento de seguridad cuando se integren; B no puede afirmar que revoca credenciales aún inexistentes.

## 12. Protección multiempresa y aislamiento

Resolver el riesgo global únicamente en el servicio de identidad; el administrador recibe “Requiere recuperación independiente”, sin conteo ni nombres de otras organizaciones. No limitar la detección de riesgo a un tenant global scope: revisar concesiones históricas/activas/pendientes, membresías administrativas e internos de la cuenta bajo autorización de servicio. Una concesión retirada no borra prueba de otros accesos legítimos.

Antes del consumo de recuperación supervisada, bloquear User y volver a evaluar riesgo. Las altas de membresía/concesión que puedan añadir acceso global deberán coordinar el mismo lock de User; al integrar la recuperación, unificar también el orden del reset legacy (actualmente token antes de User) con cambio propio y recuperación nueva (User antes de tokens), para evitar inversiones de locks; este ajuste transversal se incluye en T-B05 y requiere regresiones. Si no puede garantizarse esa coordinación, no habilitar QR unilateral ni siquiera para la supuesta cuenta monoempresa; derivar a la vía independiente. No degradar elegibilidad basándose en una consulta previa al lock.

Cambiar empresa desde portal no cambia persona. No admitir `user_id` del formulario como autoridad; IDs de cuenta/invitación/identificador se resuelven por token, sesión y ámbito. Políticas/listados/jobs validan organización y FK compuestas; el registro global de seguridad queda en persistencia restringida; B no publica una pantalla de consulta global del historial. La UI empresarial expone exclusivamente estados de sus invitaciones/concesiones; los eventos conservan actor y referencias para revisión técnica autorizada.

## 13. Prevención de suplantaciones y límites de seguridad

Separar: persona verificada, cuenta autenticada, correo poseído, concesión aceptada y credencial laboral futura. Ninguna de esas pruebas sustituye las demás. Reemisión, revocación, consumo y modificación de contacto deben ser atómicos e idempotentes ante reintentos; jamás aceptar un GET de scanner. Cambiar email/número recibido por formulario no puede cambiar el sujeto del token.

Sin alta pública abierta, sin recuperación por datos conocidos (nombre, número, empresa), sin cuenta “comodín” ni contraseñas compartidas. El responsable sólo emite una invitación de su alcance; perder ese permiso invalida su uso pendiente. Tokens aleatorios por propósito, validación de longitud, expiración de servidor, CSRF, límites por actor/IP/token y rutas privadas no-store/noindex/no-referrer. Sanitizar URLs de logs de servidor antes de cualquier futura publicación; no incluir secretos en capturas ni colas sin cifrar. Revisión jurídica/retención operativa antes de utilizar evidencias personales reales; no se recaban ahora.

La auditoría de seguridad propuesta no sustituye los eventos de acceso de A y ninguno constituye marcaje. El bloqueo amplio por organización de A es aceptable para gestión ocasional de acceso; no se hereda al motor de marcajes ni a cola offline de alto volumen.

## 14. Rutas, servicios, políticas e interfaces

| Superficie propuesta | Contrato |
|---|---|
| `GET/POST /login` | Tres modalidades explícitas, compatibilidad POST legacy, mismo guard y destino de A. |
| `GET/POST /admin/employee-access/invitaciones` | Listar/emitir sólo en organización propia autorizada; estado de transporte y activación separados. |
| `POST /admin/employee-access/invitaciones/{id}/revocar` | Responsable actual, revisión y tenant; corrección no cambia User. La reemisión usa el POST de invitaciones con identifier_id existente. |
| `GET /incorporacion/{token}` y `POST /incorporacion/{token}/aceptar` | Presentación mínima y consumo explícito; cuenta existente se autentica primero. |
| `GET/PUT /mi-espacio/cuenta/contacto` | Datos propios, contraseña reciente para factor personal; cambios pendientes no sustituyen correo actual. |
| `PUT /mi-espacio/cuenta/identidad` | Titular reautenticado elige username inicial y confirma transición voluntaria; sin cambio de alias ya reservado ni edición de roles. |
| `POST /mi-espacio/cuenta/codigos-recuperacion` | Titular reautenticado; nueva generación visible una vez. |
| `GET /recuperar-acceso`, POST `/correo` o `/codigo`; `GET/POST /identidad/confirmar/{token}` | Solicitud genérica, presentación y reset separados; sin filtración de identidad o tenant. |
| `POST /admin/employee-access/recuperaciones` | Solicitud supervisada acotada; no cambio de password directo. |
| `GET /soporte/identidad/recuperaciones`; POST `/{case}` y `/{case}/revocar` | Revisores explícitos de Acerca, vacío por defecto; sin bypass comercial. UI mínima de caso, decisión y auditoría. |

Servicios implementados: `LoginIdentityResolver`, `EmployeeNumbers`, `EmployeeInvitations`, `PersonalIdentity`, `AccountRecovery`, `AccountCredentials`, `IdentitySupport` y `EmployeePortalBranding`. Rutas adicionales y mapa completo en `DA01B_IMPLEMENTACION.md`. Políticas específicas: invitación organizacional, contacto propio, códigos propios y revisión independiente. FormRequests con listas cerradas; no cambios en la política general de recursos para “hacer pasar” permisos laborales. La configuración del código de empresa usa permiso explícito del responsable de A; los revisores globales no lo adquieren por defecto.

Marca: mantener `resources/views/layouts/employee.blade.php` y CSS de A. Adaptador de sólo presentación consulta `Organization::name` y, si existe en el mismo tenant, logo gestionado/color de su programa de Fidelización; no invocar `LoyaltyCardPresentation::page()` porque carga datos de consumidores. No cambiar UI ni configuración de Fidelización. Sin programa/logo/color válidos: Acerca, nombre de empresa y paleta accesible actual. No exigir contratar Fidelización. Edición de marca independiente se difiere; no crear otra configuración global ahora. Validar contraste real de texto/botón/foco, usar texto oscuro/claro o fallback según resultado, sin asumir que copiar un umbral de luminosidad garantiza toda la pantalla. Antes de autenticar sólo marca pública validada de invitación, sin nombre del empleado o lista de empresas.

Trazabilidad preservada: UI-EMP-001/002/003 y aceptación de A; UI-AUT-001 login, UI-AUT-002 canal/envío/QR, UI-AUT-003 activación, UI-AUT-004 empresa+número, UI-AUT-005 recuperación de `DA01_WIREFRAMES.md`. Incorporar las variantes `UI-AUT-002_v01_canal/qr/correo` y `UI-AUT-003_v01_activacion` de `02_WIREFRAMES_INCORPORACION.md`; no implementar UI-ADM-002 (alta laboral/residentes) ni UI-VIN-001/002 (vinculación). Flujos FL-03/04/10/15/16, FL-DA01-01/02. Requisitos DA01-10–14/17–21, RF-AUT-001–005; conservar DA01-08/09/15/16 y RNF-SEG-01/02, RNF-PRI-01, RNF-UX-01. No crear IDs alternativos para las mismas pantallas.

## 15. Pruebas necesarias

| Grupo | Evidencia exigida antes de cerrar B |
|---|---|
| Identificación | Tres modos, mayúsculas/espacios, reservados, Unicode rechazado, duplicados concurrentes; `024` distinto de `24`; dos organizaciones con `0024`; cuenta multiempresa y dual. |
| Compatibilidad | Login/remember/reset/activación legacy vigentes; correo opcional en vistas/colas/broker; cambio de modo voluntario; colisiones casefold bloquean migración sin modificar datos. |
| Invitación | Envío simulado fallido/reintentado, revisión/corrección, job antiguo, token vencido/revocado, QR supervisado, GET repetido sin consumo, POST CSRF, dos consumos simultáneos y pérdida de permiso del emisor. |
| Identidad | D-050 permite reclamar una invitación no ligada por posesión; verificar revocación/corrección y aceptación expresa; QR no verifica email; cuenta existente sólo con login propio; colisiones no fusionan; ningún password/rol ajeno cambia. |
| Recuperación | Correo personal verificado, rechazo de cargo, códigos únicos/rotación, QR de propósito equivocado, cambios de riesgo concurrentes y miembro añadido durante reset, dos revisores reales distintos en fixtures, evidencia insuficiente sin token. |
| Sesiones | Sesión actual conservada sólo en cambio propio; recuperación cierra todas, recuerda inválido, token legacy invalidado, versiones ausentes/obsoletas y sesiones de otras áreas; retiro laboral conserva otros accesos. |
| Tenant y datos | Dos organizaciones ficticias, IDOR en cada endpoint, sin enumeración global, permisos de revisores/empresa segregados, FK/UNIQUE/CHECK/índices y eventos transaccionales. |
| UI | Móvil/escritorio, teclado/foco/errores, contraste con colores extremos, marca ausente y tenant ajeno; capturas ficticias sin secretos y estados de transporte correctos. |

SQLite exclusivamente en memoria. PostgreSQL mediante runner desechable de identidad verificada como el de A, sin reutilizar su base ni la de otro módulo. Las migraciones B fueron autorizadas; ninguna se ejecutó en una base habitual o persistente. Regresiones: las 90 originales de A cuando se toque autenticación y consumidores globales; suites focalizadas de Fidelización sólo si el adaptador de marca toca sus APIs, y de contratación/onboarding por cambios de correo/usuarios. No lanzar indiscriminadamente todas las suites. No usar email real ni notificaciones externas. PostgreSQL 14 requiere entorno autorizado propio para evidencia de ejecución, no afirmar esa versión por correr 18.6.

## 16. Implementación incremental y dependencias posteriores

1. **B1, identidad mínima:** preflight de compatibilidad sobre fixtures, B-M01/02/03, modalidades de login, conservación de legacy, número textual y pruebas de aislamiento. Preparar completo antes de activar flag de desarrollo; no publicar estados incompletos.
2. **B2, incorporación/contacto:** B-M04 y partes de B-M05/07 necesarias, email/QR, asociación comprobada, aceptación, verificación propia y marca; pruebas de carreras/UI.
3. **B3, recuperación:** completar B-M05/06/07, códigos, casos/revisores, política global de sesiones y coordinación de locks con membresías. Recuperación excepcional sin evidencia independiente permanece cerrada. Pruebas de ataques y regresiones globales antes de cierre.
4. **Cierre local B:** informe, migraciones revisables, evidencias y pendientes de operación; mantener Asistencia deshabilitada por defecto, sin usuarios reales, commits/push/despliegues. No habilitar algo en producción porque se aprobó el paquete local.

Dependencias conservadas para después: AT-NOT-01 Web Push transversal (D-044); AT-OFF-01 residente primero (D-045/046), autorización configurable y 24 h como hipótesis (D-047); cookie laboral y desafío histórico 5.04; centros permanentes/temporales, placas NFC/QR/reasignación y geocercas (D-041–043); terminal compartida y motor de marcajes. Los tokens de B no sustituyen esas credenciales, los usuarios sin correo no bloquean push futuro y los eventos globales permiten conectar revocaciones sin convertirlas en baja de todas las relaciones. B no introduce service worker, caché offline o alta de obra.

## 17. Paquete técnico aprobado y pendientes operativos

| ID técnico local | Alcance autorizado |
|---|---|
| T-B01 | B-M01–07: siete tablas, nullable email, username/modo/versiones de User, código empresarial y unicidades; sin alterar las tres tablas de A; gate ante colisiones legacy. |
| T-B02 | Normalización, longitudes/reservados, numeración automática y manual textual D-048/049, código estable sin reciclaje, modos y login histórico de §3/7. |
| T-B03 | Incorporación email por posesión de enlace y aceptación según D-050, QR supervisado, TTL 24 h/10 min, reemisión/estados y consumo atómico de §10. |
| T-B04 | Códigos propios, recuperación por correo verificado, QR restringido, revisión independiente de §11 y denegación si falta evidencia; configuración de revisores vacía por defecto. |
| T-B05 | Revocación global de sesiones/versiones, compatibilidad legacy y coordinación de locks con altas administrativas/concesiones; regresiones transversales de §9/11/12. |
| T-B06 | Reutilización visual limitada y de sólo lectura, fallback sin Fidelización; adaptación de emisores/consumidores de email nulo, transporte simulado y ningún paquete nuevo. |

El propietario aprobó expresamente T-B01–T-B06 y sus siete lotes para implementación local, con las precisiones D-048–050. No se requiere nueva autorización para ese trabajo. Los cambios posteriores de dominio/esquema, dependencias, recuperación sin factores, operación persistente o publicación mantienen puertas propias. D-051–054 se registran sin desarrollar horarios, jornadas o marcajes.

Pendientes operativos, sin bloquear diseño local: evidencia real de PostgreSQL 14 y rol de despliegue/respaldo; eventual revisión de colisiones en datos persistentes sólo con autorización separada; protocolo extraordinario de identidad sin factores personales; designación real de revisores independientes, conservación/privacidad de evidencias, delivery/HTTPS y sanitización de logs en entorno autorizado. CPQ real, piloto y publicación requieren permisos propios. **DA-01B implementado localmente; no publicado ni habilitado por defecto.** Las adendas D-048–050, D-051–054 y el wireframe de terminal se incorporaron al repositorio durante la actividad y fueron contrastados al cierre. D-055–056 se conserva como adenda posterior para otra consolidación, fuera de la autorización de este incremento.
