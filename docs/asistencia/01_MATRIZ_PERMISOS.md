# ACERCA Asistencia — Matriz preliminar de permisos

**Versión:** 0.5 · **Fecha:** 28-11-2026 · **Estado:** propuesta para revisión; no describe permisos implementados.  
**Destino:** `docs/asistencia/01_MATRIZ_PERMISOS.md`


**Corte de implementación:** DA-01A está implementado y aceptado localmente: 113 pruebas/1.771 aserciones iniciales en SQLite y validación posterior PostgreSQL 18.6 desechable de 98 pruebas/1.394 aserciones aprobadas. PostgreSQL 14 exacto y operación persistente/remota siguen pendientes; no hay despliegue. Ver `DA01A_IMPLEMENTACION.md`. Los permisos/flujos/infraestructura futuros de este documento no se implementan por esa validación. DA-01B también está implementado y aceptado localmente; ver DA01B_IMPLEMENTACION.md y sus pendientes operativos. El último ajuste B sólo se reensayó en SQLite. La propuesta 5.02 no está implementada.


## 1. Actores y alcance

El perfil laboral coexiste con otros roles de una misma cuenta. Los actores siguientes son capacidades conceptuales, no nombres definitivos de roles Laravel. Cada permiso se concede expresamente y se evalúa por organización, entidad patronal, centro, relación, sujeto y vigencia según operación. Administrar la organización no implica leer expedientes. Supervisor y residente sólo personal/obras asignadas; trabajador sólo sus propias relaciones; plataforma sólo comercial/técnico agregado por defecto. Terminal es principal técnico revocable, no usuario administrativo. La cookie laboral es un principal de captura, no sesión. No heredar bypass general ni permisos de editor/lector/comercial. Toda operación denegada por defecto salvo concesión y contexto válidos.

**Leyenda:** P = sólo con permiso explícito y alcance; S = sólo propio con sesión; H = sólo propio histórico según política; C = captura limitada por credencial válida; T = función técnica restringida; — = no por ese actor. El administrador o supervisor que también sea empleado puede ejercer S/C mediante su identidad laboral propia, nunca por su cargo administrativo. Un operador no puede concederse a sí mismo permisos que no posee.

| Operación / permiso conceptual | Acerca plataforma | Admin organización | RH autorizado | Supervisor / residente delegado | Empleado sesión | Acceso histórico | Cookie laboral | Terminal |
|---|---|---|---|---|---|---|---|---|
| Habilitar piloto/contratación | P | P (solicitar) | — | — | — | — | — | — |
| Delegar permisos laborales en ámbito propio | — | P | — | — | — | — | — | — |
| Gestionar entidad patronal/centro/política | — | P | P | — | — | — | — | — |
| Crear obra (D-041) | — | P | — salvo facultad administrativa explícita | — | — | — | — | — |
| Asignar responsables de obra | — | P | — salvo facultad administrativa explícita | — | — | — | — | — |
| Fijar límites de radio (D-043) | — | P | — salvo facultad administrativa explícita | — | — | — | — | — |
| Configurar radio dentro de límites | — | P | P si delegado | P (centro autorizado) | — | — | — | — |
| Reasignar placa entre obras (D-042) | — | P (propuesta inicial) | — salvo facultad administrativa explícita | — (delegación por decidir) | — | — | — | — |
| Cerrar obra (propuesta inicial) | — | P | — salvo facultad administrativa explícita | — | — | — | — | — |
| Habilitar/cerrar punto de checado | — | P | P | P si delegado | — | — | — | — |
| Configurar coordenadas de punto en obra autorizada | — | P | P | P (residente, alcance) | — | — | — | — |
| Aprovisionar/activar placa QR en obra autorizada | — | P | P | P si delegado | — | — | — | — |
| Asignar trabajadores a obras/horarios | — | P | P | P (alcance) | — | — | — | — |
| Alta/invitación y corrección de invitación pendiente | — | P | P | P (residente, obra autorizada) | — | — | — | — |
| Aceptar invitación y gestionar credenciales propias | — | S si titular | S si titular | S si titular | S | H | — | — |
| Autorizar vinculación o recuperación laboral | — | P | P | P (alcance) | S (solicitar) | H (recuperación histórica) | — | — |
| Recuperar cuenta global multiempresa | P excepcional, verificación independiente | — | — | — | S (solicitar) | H (solicitar) | — | — |
| Emitir/renovar desafío QR de terminal | — | P (aprovisionar) | P (aprovisionar) | P (aprovisionar) | — | — | — | T |
| Registrar marcaje propio | — | — | — | — | S + política | — | C | T (presenta captura, autenticar trabajador) |
| Recibo inmediato de operación propia | — | — | — | — | S | H (historia) | C | T (mínimo) |
| Consultar estado de jornada propio | — | — | — | — | S | H | C (mínimo necesario al checar) | — |
| Consultar estado/asistencia de equipo | — | P | P | P (equipo/obra) | — | — | — | — |
| Captura asistida/contingencia identificada | — | P | P | P (alcance) | S (declarar) | — | — | — |
| Solicitar aclaración | — | P (gestión) | P (gestión) | P (equipo) | S | H según política | — | — |
| Resolver ajuste/omisión | — | P | P | P si delegado | — | — | — | — |
| Publicar versión de jornada por empleador | — | P | P | P si delegado | — | — | — | — |
| Confirmar explícitamente como empleador (D-034) | — | P | P | P sólo si delegado | — | — | — | — |
| Manifestar acuerdo/desacuerdo propio | — | — | — | — | S | H según política | — | — |
| Ver/exportar reporte personal | — | — | — | — | S | H | — | — |
| Ver reporte laboral general | — | P | P | P (alcance mínimo) | — | — | — | — |
| Exportar reporte empresarial | — | P | P | P si explícito | — | — | — | — |
| Ver coordenadas precisas/evidencias | — | P específico | P específico | P específico mínimo | S si corresponde a sus datos | H según conservación | — | — |
| Revocar dispositivo/terminal | — | P | P | P si delegado | S (propios) | H (propios) | — | — |
| Cambiar datos de contacto/contraseña ajenos | — | — | — | — | — | — | — | — |
| Administrar preferencias y suscripción push propias | — | S si titular | S si titular | S si titular | S | H (revocar) | — | — |
| Ver información técnica agregada/soporte | P | P (propia) | — | — | — | — | — | T (propia) |
| Modificar/borrar evento original | — | — | — | — | — | — | — | — |
| Gestionar recuperación de datos al cancelar | P (procedimiento autorizado) | P | P | — | S (propios) | H | — | — |

## 2. Restricciones críticas y pruebas

- El rol plataforma/comercial no tiene acceso nominativo por defecto. Si se aprueba soporte excepcional: autorización específica, temporal, motivo, alcance y auditoría; nunca bypass automático. D-030 aprueba verificación independiente por Acerca y códigos personales; falta procedimiento de recuperación de cuenta, sin exponer otros tenants al empleador.
- Configurar horarios o bolsas de descanso no permite editar originales. No convertir excedente, error GPS, falta de correo o permiso denegado en ausencia automática. Resolución de aclaración registra propuesta y actor; separar solicitante/resolutor cuando política lo requiera; decisión pendiente de detalle. Manifestación del trabajador no la sustituye administrador ni cookie de captura. No tratar silencio como acuerdo.
- Autorización de terminal sólo para punto/centro y modo vigentes; no listas completas, contactos, reportes o sesión de empleado. Revalidar revocación en servidor. Captura compartida requiere identificación del empleado y limpieza del estado entre personas.
- Después de baja laboral: bloquear captura y vinculación nueva de esa relación, conservar historia y recuperación autorizadas; no bloquear cuenta global por revocación local. Tras suspensión comercial, separar captura de conservación/exportación y mecanismo de salida.
- Pruebas negativas: dos tenants, números iguales, modificación de IDs, rol comercial/plataforma, administrador-empleado, supervisor de obra A contra B, trabajador trasladado, terminal robada/revocada, cookie de asistencia en ruta privada, cuenta multiempresa, exportación directa, baja/histórico, cambios de estado concurrentes y trabajos de fondo sin contexto HTTP. Cada permiso requiere prueba de acceso permitido y denegado.

## 3. Relación con diseño

RF-AUT, VIN, EMP, CEN, MAR, ACL, CON, REP, PRI, AUD del SRS. Flujos FL-02–30. Nombres de permisos, mecanismos de delegación y modelo exacto se aprueban en fase 04; los de DA-01 se resuelven mediante su puerta técnica sin imponer este diseño completo a A/B. D-031/033/034/030 aprobadas; implementar según protocolos técnicos por validar y procedimiento de conservación antes del piloto.

## 4. Delegación al residente de obra (D-037)

El residente debe poder incorporar empleados y configurar las coordenadas de puntos dentro de su obra sin depender de oficinas centrales en cada alta. El permiso debe concederse expresamente por organización, entidad patronal y centro; no por nombre del cargo o por conocer el QR. D-041 y D-043: el administrador autorizado crea la obra, asigna responsables, fija límites de geocerca y revoca delegación; el residente configura sólo su ámbito dentro de límites vigentes, sin editar la política administrativa. La creación de una relación laboral o invitación para una cuenta existente no permite resetear contraseña global, ver correo/empleos de otras empresas, reasignar al trabajador sin autorización ni otorgar nuevos roles. Si existe una cuenta, el titular acepta el vínculo tras autenticarse. Si no hay correo, usar activación QR supervisada. Para configuraciones de ubicación: POST autenticado, coordenadas, precisión, confirmación y versión auditada; prohibir cambios a punto ajeno y mantener evidencia histórica. La creación de obras queda reservada a administración autorizada (D-041). D-042 permite reasignar placas; se propone reservar reasignación y cierre al administrador en el primer corte. Delegación adicional entre obras pendiente, nunca concederla por escanear una placa. Un supervisor genérico sin facultad expresa no hereda estas altas. Las pruebas deben cubrir residente A contra B, transferencia de obra, pérdida de delegación y carrera con cambio de autorización.

Web Push (D-044 aprobado en MVP): el destinatario administra su suscripción propia; administración puede configurar tipos de avisos según permisos, nunca suscribir en nombre del empleado ni forzar permisos del navegador. No exponer endpoints/secretos de suscripción en UI de supervisión. El servicio de envío revalida destino, identidad, ámbito, vigencia y política antes de cada envío.

## 5. Captura portátil y offline (D-045–047/055 aprobadas; permisos técnicos propuestos)

El teléfono del residente será el primer dispositivo offline, con autor de captura distinto del trabajador. D-055 aprueba añadir posteriormente modo individual configurable y deshabilitado inicialmente; no autoriza implementarlo en 5.02. La empresa configura sólo online, offline supervisado o individual y supervisado mediante responsable con permiso explícito; el residente no cambia la política global. Vigencia acotada; 24 horas es hipótesis de pruebas separadas por modalidad. PWA instalada, permiso de notificaciones, sesión personal y credencial laboral no equivalen a autorización offline.

| Operación | Residente con delegación | Trabajador | Terminal técnica | Condición |
|---|---|---|---|---|
| Aprovisionar/renovar paquete offline | P | S sólo modo individual habilitado y autorizado | T | Online, permiso vigente, centro, versión, alcance y expiración. Paquete personal sólo identidad/relaciones propias; no padrón, contactos, contraseñas o expedientes. |
| Ingresar modo kiosco | P | — | T | Separar del panel; para salir, reautenticar al operador; no heredar su sesión en UI compartida. |
| Captura propia compartida | — salvo propia identidad | C | T | PIN/credencial verificados según protocolo disponible; modalidad offline requiere diseño y pruebas de verificador local, no asumir que está autorizada. |
| Captura asistida local | P según paquete | Puede manifestar presencia, no se inventa aceptación | T de alcance mínimo | Identidad del operador, trabajador, motivo y tiempo declarado; recibo local pendiente; no impersonar. |
| Captura personal local D-055 | Sólo si actúa como titular | S con autorización limitada propia | — | No captura por otros ni acceso offline a reportes privados. Es distinta de la captura asistida. |
| Sincronizar y reintentar | P en ámbito | S cola propia en modo individual posterior | T | Online, autorización histórica/vigente y acuse por ID; pérdida de permiso va por conciliación autorizada. Cambio de cuenta/logout no expone ni borra cola ajena. |
| Revisar conflicto/regularizar | P sólo si delegado | S aclaración propia | — | RH u operador autorizado; conservar originales/declaraciones y evidencia; sin borrar ni editar cola recibida. |
| Alta de trabajador, cambios de coordenadas, PIN, recuperación, emisión QR dinámico | P según permisos online | — | T sólo renovación QR online | No permitidos offline en diseño inicial. |

Las concesiones almacenadas offline no prueban autorización actual. Limitar paquete a tenant, operador, terminal, centros y ventana; no prolongar por reloj manipulado ni otorgar sesión global. En sincronización revalidar servidor, recuperar conflictos por procedimiento independiente si terminal/operador revocados. D-031 no convierte permiso de checar del trabajador en permiso de supervisar todas las obras. D-034: confirmación del representante patronal y del empleado sobre mismo ID de versión, ambas explícitas; el residente no confirma en nombre del trabajador. Si tiene doble rol, preservar separación de lados y evaluar revisión independiente de su propia jornada. Pruebas negativas: paquete ajeno, dispositivo perdido, contexto cambiado, autorización expirada/revocada, reloj alterado, intento de abrir panel desde kiosco, cola sin acuse, reporte tardío tras cierre.

## 6. Pruebas negativas adicionales D-041–044

- Residente A intenta crear obra, fijar límites, reasignar a B, usar una placa de otro tenant o editar punto fuera de delegación: negar, sin mutación. Admin sin permiso laboral tampoco puede operar.
- Configurar radio válido bajo política vigente: permitir. Radio fuera del rango, manipulación directa de POST, límites cambiados entre apertura y confirmación: denegar cambio y explicar reintento. Registrar cambios válidos con actor y versión.
- Reasignación concurrente y checado con versión previa: no producir dos asignaciones vigentes ni registrar un evento de A en B. Revocación del residente durante configuración: revalidación antes de guardar.
- Suscripción push: titular únicamente, nunca residente por empleado; un navegador con titular cambiado no conserva autorización anterior. Permiso del navegador no concede acceso laboral y no modifica marcajes. Configuración de eventos/notificaciones empresariales requiere permiso específico, no acceso a endpoints ni claves.

## 7. Diseño de permisos 5.02 y límites de UX

La [propuesta 5.02](502_PROPUESTA_TECNICA_DOMINIO_LABORAL.md), sección 8, concreta capacidades aprobadas para el incremento local `employee.view/create/edit`, `employer.view/manage`, `employment.create/edit/end/rehire`, `history.view` y `account.link`. Todas requieren frontera explícita A y tenant; no se asignan automáticamente a managers ni a roles de otros módulos. Implementadas bajo autorización P502-01–08, con aprovisionamiento sólo en fixtures locales; ver 502_IMPLEMENTACION.md. La futura delegación por centro/trabajador tendrá otro alcance y puerta técnica; no se entrega al residente la autoridad organizacional de A.

Titular: sólo propia asociación/ficha, con concesión A aceptada y link laboral comprobado/aceptado. Sin link no hay historia por conocer el número o consumir invitación. Baja de periodo, revocación de link, concesión, navegador y suspensión comercial son operaciones distintas. Consulta histórica autorizada persiste sin relación vigente; organización inactiva mantiene la denegación A y requiere un futuro procedimiento documental, no bypass implícito.

D-056 no modifica permisos: ocultar controles no autoriza ni sustituye comprobación backend. Denegaciones, estado efectivo, derechos e incidentes visibles; parámetros especializados tras Configuración avanzada accesible. D-057 (ventana de navegador) y D-058 (mensajes/salida anticipada) sólo son propuestas futuras, sin nuevas facultades por este documento.
