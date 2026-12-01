# ACERCA Asistencia — Adenda de decisiones D-048–D-050

**Estado:** decisiones de producto aprobadas expresamente por el propietario; detalle técnico propuesto, sin autorización de cambios de código. **Fecha de referencia:** 28-11-2026. **Destino:** `docs/asistencia/DECISIONES_D048_D050.md`.

## 1. Decisiones aprobadas

| ID | Texto confirmado | Consecuencia |
|---|---|---|
| D-048 | Número consecutivo automático, permitiendo capturar uno existente al incorporar al trabajador. | Mantener representación textual y ceros iniciales; asignación automática y manual no pueden producir colisiones. |
| D-049 | No reutilizar números asignados a otras personas, incluso después de una baja. | Reservar históricamente el número para su titular laboral; una recontratación conserva identidad e historial. |
| D-050 | Activación automática por posesión del enlace o QR de invitación. | No exigir segunda aprobación humana de la activación válida. No equivale a prueba de identidad física ni modifica D-015 (política de vinculación de navegador). |

D-041–047 permanecen aprobadas, incluyendo operación offline inicialmente sólo en terminal del residente y autorización configurable con hipótesis inicial de 24 h. D-009, D-010, D-014, D-016, D-017, D-029, D-030, D-036 y D-037 se conservan: alta por responsable, cuenta global, tres vías de acceso, recuperación independiente de cuenta multiempresa, contacto personal verificado y delegación acotada de residentes.

## 2. Interpretación técnica propuesta para D-048/049

- Número de empleado como cadena, no como contraseña ni PK. Ámbito de unicidad propuesto: organización, dado que D-016/D-029 permiten login por código empresarial + número. Si existen varias entidades patronales, la combinación de login sigue siendo inequívoca. El formato, ancho de ceros y normalización de equivalencias (024 frente a 24) se fijan en diseño técnico.
- Secuencia de asignación automática con atomicidad y restricción única real en PostgreSQL; concurrencia con números importados o manuales; no buscar sólo activos ni basar la asignación en max+1 sin protección. Huecos de numeración admisibles como propuesta; no se promete consecutividad sin huecos. Conservar reservas históricas independientemente del estado de empleo; no reciclar al borrar, cancelar o dar de baja un expediente. Corrección de error de captura con procedimiento auditado y política de reserva, no sobrescritura silenciosa de identidad. Recontratación de la misma persona mediante nuevo periodo laboral; validar si conserva número anterior, propuesta preferida, sin reutilizarlo para terceros.
- Una cuenta puede existir en varias organizaciones con distintos números. No inferir vínculo por coincidencia de nombre, correo, número o teléfono. El número no es prueba de identidad. Autenticación y captura siguen usando credenciales autorizadas.

## 3. Interpretación técnica propuesta para D-050

La invitación de incorporación es un secreto de alta entropía, temporal, individual y de un solo uso, emitido por un responsable autorizado para un expediente y organización concretos. Una invitación válida permite completar la incorporación mediante POST del titular, sin segunda aprobación administrativa. La apertura GET no consume ni activa por sí misma: permite mostrar el contexto mínimo y continuar. La posesión del token no acredita presencia física ni identidad real; el responsable es responsable de entregar la invitación al trabajador previsto. Si se manda al destinatario equivocado, éste podría reclamar un expediente todavía no asociado a una cuenta. Registrar ese riesgo y ofrecer revocación/corrección auditada; no prometer que el problema desaparece por verificar el correo.

- Invitación no asignada a cuenta: titular crea cuenta con credenciales propias o se autentica en una cuenta existente y acepta la concesión específica. Mostrar identidad laboral y organización mínimas necesarias; presentar aviso laboral versionado; no revelar datos de otras cuentas u organizaciones. No añadir una comprobación humana posterior como requisito general, conforme a D-050.
- Invitación ya ligada a una cuenta comprobada: exigir autenticación de esa cuenta y rechazar discrepancias. No reasignar automáticamente una asociación existente. La aceptación explícita del titular se conserva (DA-01A); el token no permite omitir autenticación de cuenta existente, ni modificar contraseña, ni recuperar una cuenta global. Se puede unificar la experiencia de creación/aceptación en una operación transaccional sin duplicar pantallas.
- Correo de contacto de puesto no se convierte automáticamente en alias de login o recuperación. Confirmación de correo por posesión sólo se registra para dirección personal cuando corresponda. QR no verifica correo. Reemitir/revocar invalida secretos pendientes; consumo y alta/concesión deben ser atómicos, con respuesta idempotente; proteger tokens mediante hash, HTTPS, redacción de logs y no-referrer; limitar intentos y evitar enumeración. Si se pierde la respuesta tras commit, recuperar estado mediante mecanismo autorizado, no crear cuenta/concesión duplicada.
- La activación no emite por sí misma cookie de asistencia. Después, FL-05 aplica D-015: vinculacion automática mediante acción explícita o supervisada con coincidencia numérica. El residente no obtiene contraseña ni sesión del trabajador. Recuperación (D-017/030) queda separada y exige sus verificaciones propias.

## 4. Consolidación en los archivos locales de Codex

Esta adenda es deliberadamente **aditiva**, para no sustituir versiones del repositorio que Codex pueda haber actualizado. Al cerrar el trabajo en ejecución, incorporar D-048–050 en `REGISTRO_DECISIONES.md`; reconciliar textos vigentes y no borrar decisiones previas. Actualizar criterios de RF-EMP-001, RF-AUT-002/003, RF-VIN-001, DA-01B, FL-03/04/22 y las anotaciones de `02_WIREFRAMES_INCORPORACION.md` (especialmente sección 2, paso de verificación, y criterio 3). En FL-03, conservar la responsabilidad del operador al identificar el expediente/destinatario; en FL-04 no exigir una aprobación posterior ni presentar una verificación presencial independiente como obligatoria. Si un wireframe anterior sugiere segunda autorización, sustituir esa etiqueta en la siguiente revisión; la coincidencia numérica de FL-05 no cambia. Revisar número automático/manual en UI-ADM-002; conservar IDs de pantalla. DA-01A existente no debe perder controles de asociación de cuentas ni reautenticación del titular. Distinguir nuevas altas no asociadas (nuevo protocolo) de concesiones existentes (protocolo actual).

### Pruebas candidatas

- Dos altas concurrentes automáticas; alta automática frente a manual/importación; número histórico de otra persona, recontratación, números con ceros, dos entidades y dos tenants.
- Invitación válida, vencida, revocada, reemitida, consumida concurrentemente y respuesta perdida; GET/previsualizador no consume; token para otra cuenta o tenant no toma un vínculo preexistente.
- Cuenta nueva sin correo y cuenta existente autenticada; error de correo, revocación y corrección; no enumeración ni cambio de credenciales globales; no emitir cookie laboral antes de la política de vinculación.

No se autoriza migración, cambio de autenticación, commit, push, despliegue ni envío real. No modificar archivos de una tarea concurrente. El cierre PostgreSQL de DA-01A y la propuesta técnica de DA-01B deben seguir su autorización previa. Si Codex ya concluyó su propuesta, comparar este delta antes de aprobar implementación y actualizar únicamente las partes afectadas.
