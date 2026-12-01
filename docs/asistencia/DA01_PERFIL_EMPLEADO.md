# ACERCA Asistencia — DA-01: Perfil, identidad y acceso del empleado

**Versión:** 1.3 · **Fecha:** 28-11-2026 · **Estado:** decisiones de producto D-008–D-022 y D-029/030/036 confirmadas; A implementado y validado localmente; paquete técnico B autorizado e implementado localmente; ver `DA01B_IMPLEMENTACION.md`.  
**Destino:** `docs/asistencia/DA01_PERFIL_EMPLEADO.md`

## 1. Propósito y precedencia

Iniciar el desarrollo anticipado aprobado en `00_PLAN_MAESTRO.md`, sin esperar la totalidad del SRS, wireframes y mockups. Reutilizar la autenticación de ACERCA para que el trabajador tenga acceso a su portal personal, incluso si también administra una organización. No implementar todavía un expediente laboral completo ni captura de asistencia.

Referencias: `docs/AUDITORIA_INTEGRACION_CONTROL_ASISTENCIA.md` (27-11-2026, commit auditado c5f141d40f891dc1f6b9778779af9ee3f8372b90), `00_PLAN_MAESTRO.md` §§3, 4 y 9, `REGISTRO_DECISIONES.md`, `DA01_WIREFRAMES.md`. La auditoría complementaria de identidad fue solicitada, pero su resultado no se ha recibido en esta conversación. Verificar si existe en el repositorio; no inventarlo ni repetir una auditoría general.

Esta especificación amplía la sección 9 del Plan Maestro: ya no se acepta que el producto final exija correo para todo empleado. Se preserva el contrato de login actual durante DA-01A; la nueva identificación y activación sin correo se abordan en DA-01B. No altera las puertas de aprobación de migraciones, Git y publicación del Plan Maestro.

## 2. Decisiones de producto

| ID | Decisión y consecuencia |
|---|---|
| D-008 | Se aceptó admitir correo y número de empleado como alternativas; posteriormente se propuso preferir un nombre de usuario fácil de recordar. D-016 ratifica los tres mecanismos: username, correo y número laboral con empresa. No imponer correo a los nuevos empleados ni retirar el acceso de usuarios actuales. |
| D-009 | El administrador o responsable expresamente autorizado registra e invita al empleado. No autorregistro público. |
| D-010 | Acceso laboral compatible con otros roles; ser empleado no concede administración ni degrada permisos legítimos. |
| D-011 | Portal personal independiente visualmente del panel administrativo; mismo sistema de autenticación. |
| D-012 | Empleado puede gestionar contraseña y datos de contacto; empresa gestiona datos laborales. Cambio de correo requiere verificación y protección de la cuenta. |
| D-013 | Tras la baja, mantener acceso personal restringido a historia según política de conservación; sin nuevos marcajes. No desactivar globalmente la cuenta por terminar una relación. |
| D-014 | Una cuenta por persona, con sus organizaciones autorizadas. No fusionar ni asignar cuentas automáticamente por coincidencia de correo, teléfono o nombre. |
| D-015 | Vinculación automática tras autenticación o supervisada con coincidencia numérica, según política empresarial. Su implementación corresponde al incremento posterior de vinculación. |

Observaciones confirmadas por el propietario: los correos empresariales pueden reasignarse, algunos empleados no tienen correo y hubo errores de captura en Grupo Talento (GT Pedidos Paqueterías; antecedente corregido). Debe enviarse invitación de activación tras capturar el correo y verificarse la interacción del destinatario. Si no hay correo o acceso a él, ofrecer QR de activación. Se desea aprovechar este proceso para vincular el navegador. Las decisiones de seguridad que se detallan abajo son propuesta técnica, no confirmación de una nueva firma electrónica ni obligación legal.

## 3. Incrementos y límites

| Incremento | Alcance | Estado de autorización |
|---|---|---|
| DA-01A | Acceso laboral personal mínimo, autorización por organización, portal básico, administración del acceso, compatibilidad con roles existentes y login actual. | Implementado y aceptado localmente; SQLite y PostgreSQL 18.6 desechable aprobados. Pendiente motor 14/operación remota. |
| DA-01B | Identificador alternativo, correo opcional, invitación por correo o QR, activación y recuperación sin correo, contacto verificado. | Producto aprobado; propuesta `DA01B_PROPUESTA_TECNICA.md` pendiente de aprobación técnica antes de migraciones/cambios globales. |
| 5.04 / vinculación (no DA-01) | Cookie laboral persistente, autoenrolamiento o coincidencia numérica, emisión/rotación/revocación y acceso limitado a marcajes. | Posterior; DA-01 prepara continuidad UX sin emitir una credencial laboral ficticia. |

DA-01A no debe introducir un diseño exclusivo de correo irreversible. Puede reutilizar cuentas existentes o altas compatibles para una demostración controlada, documentando que la incorporación sin correo aún no está disponible. No inventar direcciones. No implementar datos de nómina, salarios, CURP/NSS por defecto, horarios, geocercas, puntos de checado, terminales, marcajes, reportes reales ni cambios comerciales definitivos.

## 4. Identidades y autorización

Separar cuenta `User` (identificador interno inmutable, autenticación, contraseña), concesión personal por organización y futura identidad/relación laboral. No equiparar `User` a expediente laboral ni convertir `organization_user.role` en un rol excluyente sin comprobar el modelo existente. Una concesión personal puede coexistir con membresías administrativas. Un empleado de una organización no hereda acceso a otra. No aceptar IDs enviados por el cliente como identidad autoritativa. El tenant y el sujeto se resuelven a partir de datos persistidos y permisos vigentes en cada petición.

Diseño de identificadores (D-016 aprobada; detalle técnico propuesto): username global único, insensible a mayúsculas, sin espacios ni `@`, normalización consistente y restricción única DB resistente a carreras. El usuario puede elegir uno memorable al activar; disponibilidad y palabras reservadas a definir. Correo personal verificado opcional como identificador alternativo, manteniendo compatibilidad exacta de usuarios legacy sin modificar masivamente su estado. El número de empleado también permite login con identificación explícita de empresa. D-029 confirma código corto único de empresa; resolver ámbito de unicidad y evitar ambigüedad técnica, conservar ceros iniciales. No interpretar números como enteros ni resolver por primera coincidencia. Proponer modo explícito de formulario para distinguir números y username; no confiar en un tenant arbitrario del cliente. El ID interno sigue siendo la identidad permanente aunque cambien alias o correo. No deducir unicidad global de números de empleado.

El correo de un puesto reutilizable no debe transferir cuentas ni habilitar recuperación de otra persona. No asignar una cuenta existente por escribir su correo/username; para agregar otra organización exigir autenticación de la cuenta propietaria, aceptación explícita y autorización laboral. No permitir enumerar cuentas globales. El titular gestiona sus datos de contacto globales; el empleador administra sus propios datos laborales, no la contraseña, correo verificado o acceso de la persona en otros tenants.

### Matriz de permisos mínima

| Operación | Responsable laboral autorizado | Empleado autenticado activo | Empleado con acceso histórico | Usuario sin concesión |
|---|---|---|---|---|
| Crear/invitar y corregir invitación pendiente en su organización | Sí | No | No | No |
| Gestionar concesiones de su organización | Sí | No | No | No |
| Consultar su propio portal (si tiene concesión) | Según perfil personal | Sí | Sí, restringido | No |
| Cambiar contraseña/contacto propio | Por cuenta propia | Sí | Sí | Según reglas actuales de su cuenta |
| Consultar datos de otro empleado | Sólo gestión expresamente autorizada y acotada | No | No | No |
| Otorgar administración/roles por ser empleado | No | No | No | No |
| Registrar asistencia | Fuera de DA-01 | Fuera de DA-01 | No | No |

No heredar bypass global de expedientes para superadministrador ni permisos del ejecutivo comercial. Administrar concesiones personales no equivale a ver todos los expedientes laborales. En DA-01A, distinguir retirar concesión activa, transición a acceso histórico y revocar por incidente de seguridad. El diseño definitivo de baja y conservación depende del dominio laboral futuro; no crear una purga ni un bloqueo global de cuenta. Acceso histórico todavía no contiene reportes reales.

## 5. Flujos

### FL-DA01-01: acceso personal

```mermaid
flowchart TD
 A[Login existente] --> B{Concesión laboral vigente o histórica?}
 B -- No --> C[Destino habitual o acceso denegado]
 B -- Sí --> D{Varias organizaciones autorizadas?}
 D -- Sí --> E[Seleccionar organización propia]
 D -- No --> F[Portal personal]
 E --> F
 F --> G{Tiene permisos administrativos?}
 G -- Sí --> H[Cambio explícito a panel autorizado]
 G -- No --> I[Sólo funciones personales]
```

Empleado exclusivo llega al portal personal; usuario de doble función puede cambiar de espacio sin cerrar sesión; conservar destino administrativo habitual de quienes ya tienen permisos, salvo diseño aprobado. Una selección de contexto no es prueba de autorización. Concesión revocada entre peticiones debe dejar de otorgar acceso; las demás membresías no cambian.

### FL-DA01-02: invitación por correo o QR (DA-01B)

```mermaid
flowchart TD
 A[Responsable crea invitación laboral] --> B{Correo personal disponible?}
 B -- Sí --> C[Enviar enlace temporal]
 B -- No --> D[Mostrar QR temporal supervisado]
 C --> E[GET presenta confirmación sin activar]
 D --> E
 E --> F{Token vigente y contexto autorizado?}
 F -- No --> G[Reemitir tras autorización]
 F -- Sí --> H[Confirmar persona y crear credenciales o autenticar cuenta existente]
 H --> I[POST explícito: activar o aceptar vínculo]
 I --> J[Portal personal]
 J --> K[Vinculación laboral posterior según política]
```

Estados de cuenta, invitación y correo son independientes. Registrar pendiente, enviada (aceptación del proveedor no acredita entrega), fallo, vencida, cancelada y completada. Mostrar fecha de envío y activación al responsable. Confirmar destinatario mediante acción explícita; un clic en GET o previsualizador no confirma recepción. Verificar el correo sólo mediante el flujo dirigido a esa dirección: activación por QR no verifica correo sin prueba de posesión. D-050 permite aceptar por posesión de enlace o QR válido mediante POST, sin segunda aprobación. Un destinatario incorrecto podría reclamar una invitación aún no ligada: documentar riesgo, revisión previa, revocación/corrección auditada; no revelar datos privados previos ni reasignar referencias ya ligadas. Para una cuenta existente exigir su propia autenticación, no volver a establecer su contraseña por invitación de otra organización.

Token aleatorio de alta entropía, secreto almacenado como hash, de un solo uso, expiración, propósito y ámbito específicos; transacción e idempotencia, reemisión invalida anteriores, limitación de intentos por principal y tenant, sin secretos en logs, analytics, QR público permanente o referrers. Evitar enviar datos laborales en el mensaje. GET puede presentar formulario o establecer estado técnico temporal; no consume invitación ni activa cuenta, no emite credencial laboral persistente. POST con CSRF y confirmación realiza la operación. QR de alta entregado presencialmente por operador autorizado, no compartido públicamente. Validar identidad física por procedimiento de la empresa; posesión de enlace/QR no es prueba infalible de identidad.

### FL-DA01-03: recuperación y vínculo de navegador

Recuperación de contraseña con correo personal verificado mantiene el protocolo existente cuando sea seguro. Sin correo, se propone reactivación supervisada: identidad comprobada, token temporal de un solo uso, nueva contraseña por el trabajador y revocación de sesiones según riesgo. Un responsable de empresa no debe poder secuestrar una cuenta que también administra otras organizaciones; D-017 aprueba QR supervisado y verificación reforzada independiente para multiempresa. D-030 confirma verificación independiente por Acerca y códigos personales de recuperación; el protocolo concreto fue aprobado e implementado localmente en B: factor personal previo, dos revisores independientes, hashes, revocación y auditoría. La recuperación sin factores suficientes permanece cerrada; un empleador no recibe bypass global. No usar contraseñas universales ni recuperación mediante número laboral solo.

En el futuro, tras activación exitosa ofrecer «Vincular este navegador para checar». Política automática: usuario autenticado y revalidación de vínculo activo, consentimiento operativo explícito de vincular y emisión por POST. Política supervisada: solicitud, desafío numérico y aprobación; emitir sólo tras completar. Si se eligió otro navegador, permitir continuar después. Cookie de sesión convencional no es cookie laboral; una credencial laboral jamás abre una sesión convencional. Si el correo se abre en dispositivo distinto, no vincularlo por defecto. No generar esta segunda cookie en DA-01A/B; documentar transición, sin simular asistencia. Puede existir estado temporal de activación conforme a diseño aprobado, con ámbito y expiración propios.

## 6. Requisitos verificables

| ID | Requisito / criterio de aceptación | Incremento |
|---|---|---|
| DA01-01 | Cuenta existente con concesión abre portal personal usando login vigente. | A |
| DA01-02 | Sin concesión o por tenant ajeno, acceso denegado en ruta directa y POST. | A |
| DA01-03 | Empleado exclusivo no accede a paneles administrativos, comerciales ni a información ajena. | A |
| DA01-04 | Administrador-empleado conserva funciones legítimas y cambia entre áreas con misma cuenta. | A |
| DA01-05 | Dos organizaciones, una cuenta: sólo contextos autorizados, sin acceso cruzado, sin mezcla de datos. | A |
| DA01-06 | Revocar acceso operativo de un tenant no afecta otros; distinguir histórico y revocación de seguridad; sin eliminar cuenta. | A |
| DA01-07 | Portal móvil/escritorio con perfil y enlaces reales de cuenta; sin métricas inventadas ni operaciones futuras habilitadas. | A |
| DA01-08 | Cambio de contraseña/contacto propio por controles actuales; responsable no edita credenciales globales ajenas. | A/B según compatibilidad |
| DA01-09 | Login legacy, recuperación, sesiones, roles, invitaciones y navegación existentes sin regresión. | A/B |
| DA01-10 | Nuevas cuentas sin correo posible, identificador alternativo confirmado, unicidad concurrente, sin correos ficticios. | B |
| DA01-11 | Envío inicial y estado visible; correo equivocado corregible; reenvío/cambio invalida enlace anterior. | B |
| DA01-12 | QR temporal permite activar sin correo; no verifica correo automáticamente; GET y scanners no activan; POST único y seguro. | B |
| DA01-13 | Invitación a cuenta existente exige su autenticación y aceptación; no permite suplantarla ni resetear credenciales. | B |
| DA01-14 | Recuperación sin correo aprobada, revocación y caso multiempresa seguros, sin enumeración. | B |
| DA01-15 | Activación no emite cookie laboral antes de completar política futura; no puede usar cookie para entrar a portal. | A/B, completar 5.04 |
| DA01-16 | Pruebas focalizadas y regresiones en entorno aislado, informe de resultados reales y cambios. | A/B |

## 7. Diseño visual y datos mínimos

Referencias de baja fidelidad en `DA01_WIREFRAMES.md`: UI-EMP-001 (inicio personal), UI-EMP-002 (organización/contexto), UI-EMP-003 (gestión de concesiones), UI-AUT-001 (login futuro), UI-AUT-002 (invitación), UI-AUT-003 (activación y excepciones). Acerca debe proporcionar layout, colores, componentes y patrones reales para los mockups; no recrear logo de memoria. D-023: mostrar logotipo y colores de organización usando patrón de Fidelización, con fallback Acerca, contraste y sin confundir identidad de empresa en selector. Pantallas sin datos reales. Mostrar nombre de cuenta, organización activa, estado de acceso; datos laborales mínimos cuando exista modelo aprobado. No duplicar formulario de contraseña/perfil si existe una ruta segura reutilizable. No incorporar reportes falsos o placeholders navegables que parezcan operativos.

## 8. Plan de ejecución y puerta de aprobación

1. Leer AGENTS.md, plan, esta especificación, registro, wireframes y auditorías disponibles. Confirmar rama, commit, worktree y destino de pruebas. Revisar autenticación, membresías, roles, activación, recuperación, restricciones de email, middleware, autorización y navegación. Usar evidencia concreta; no repetir auditoría completa.
2. Proponer diseño aditivo mínimo DA-01A: mecanismo de concesión, rutas y políticas, estados, UI, tablas/columnas e índices si corresponden, riesgos y pruebas. Informar cómo la extensión futura soportará username/correo opcional sin duplicar cuentas. D-016/D-017 están aprobadas; no redefinirlas por cuenta propia. Aplicar D-029/D-030/D-036 aprobadas, proponiendo sólo detalles técnicos aún abiertos y su impacto.
3. Si se requiere nueva persistencia/migración, modificación transversal de autenticación o decisión aún pendiente para ejecutar el alcance, presentar el diseño y obtener autorización específica antes de ejecutar migraciones o alterar contratos globales. Se puede avanzar en cambios independientes, comprobables y autorizados que no dependan del punto bloqueado; no introducir código muerto, parches provisionales inseguros ni refactor general. Si no hay puerta técnica pendiente, implementar DA-01A en local conforme al alcance. No crear rama/worktree ni commit sin autorización según reglas vigentes.
4. Validar DA-01A con cuentas ficticias y dos tenants; pruebas de login/roles/membresías, acceso negativo, navegación y CSRF. PostgreSQL para restricciones/carreras cuando proceda, destino aislado validado antes de pruebas. No ejecutar email real, pagos o tests destructivos en `acerca_dev` ni bases remotas.
5. Entregar evidencia de código y pruebas, capturas UI sin PII, decisiones pendientes, cambios mínimos y siguiente incremento. DA-01B sólo después de comprobar cierre de A y aprobar diseño de persistencia/compatibilidad y resolver detalles técnicos y de seguridad de D-029/D-030/D-036; 5.04 posterior. Mantener flag/acceso deshabilitado fuera del entorno y organización autorizados.

No push, commit, despliegue, cambio de configuración remota ni datos reales. No modificar Fidelización, Proyecto Base o el Plan Maestro. Si se requiere ajustar el plan, registrar la propuesta y pedir aprobación. No considerar esta especificación una certificación normativa.

## 9. Ampliación DA-01B: criterios adicionales

| ID | Requisito y aceptación |
|---|---|
| DA01-17 | Usuario único normalizado y correo personal verificado opcional; número + empresa como modalidad explícita. En dos empresas con número 0024, sólo contexto correcto autentica a la cuenta correspondiente. Ceros iniciales se preservan. Ambigüedad o vínculo revocado no autentican. |
| DA01-18 | Mantener login legacy, enlaces de activación y recuperación existentes; cambios aditivos y estrategia de migración sin direcciones ficticias ni imposición de cambio a usuarios anteriores. Auditar login, reset, validación, índices, notificación, invitaciones y cambios de correo. |
| DA01-19 | Invitación QR de recuperación distinta de activación, hash, propósito, expiración, consumo único, revocación al reemitir; prueba de identidad documentada y autorización específica. Empresa A no puede resetear credenciales de usuario de B; multiempresa con verificación independiente. Sin implementación insegura mientras el protocolo técnico de D-030 esté pendiente. |
| DA01-20 | Portal e interfaz de invitación/activación muestran identidad de empresa validada por servidor, sin exponer información privada ni otros tenants antes de autenticación. Logo/colores con fallback y contraste. |
| DA01-21 | Correo capturado con error, reasignado o enviado a otro destinatario no transfiere identidad laboral ni cuenta. Verificar posesión del correo por flujo explícito, comprobar identidad según política, invalidar invitación anterior, no aceptar cuenta existente sin autenticación. QR sin correo no verifica dirección. |

La cookie persistente laboral sigue fuera de DA-01B; el POST de activación puede establecer sesión normal según mecanismo aprobado y ofrecer una transición explícita a 5.04 cuando exista. No simular credencial. El prompt `PROMPT_DA01B_CODEX.md` desarrolla la puerta de revisión y pruebas. Este documento reemplaza v1.0 en cuanto a decisiones; no altera cambios ya hechos ni autoriza nuevas modificaciones de DA-01A por sí mismo.

## Precisión de decisiones para DA-01B (28-11-2026)

D-029: código corto de empresa único en Acerca; D-030: Acerca verifica de forma independiente y ofrece códigos personales de recuperación; D-036: correo personal verificado para login/recuperación, correo de cargo únicamente como contacto cuando proceda. Los detalles de normalización, unicidad del número laboral, protocolo de verificación y transición legacy requieren diseño específico. No incluir la terminal portátil, offline, avisos push ni alta de obras en DA-01. DA-01A cerró su validación local según DA01A_IMPLEMENTACION.md; operación remota pendiente. La puerta específica T-B01–T-B06 fue aprobada; ver propuesta reconciliada y `DA01B_IMPLEMENTACION.md`. D-048/049 agregan numeración automática/manual y reserva histórica sin dominio Employee/Employment. D-050 sustituye la segunda prueba de entrega propuesta inicialmente. D-051–054 permanecen como contexto futuro, sin implementación en B.
