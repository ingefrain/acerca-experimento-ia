# ACERCA Asistencia — Diagramas de flujo y procesos

**Versión:** 0.5 · **Corte:** 28-11-2026 · **Estado:** propuesta para revisión, no comportamiento implementado.  
**Destino:** `docs/asistencia/01_DIAGRAMAS_FLUJO.md`


**Corte de implementación:** DA-01A está implementado y aceptado localmente: 113 pruebas/1.771 aserciones iniciales en SQLite y validación posterior PostgreSQL 18.6 desechable de 98 pruebas/1.394 aserciones aprobadas. PostgreSQL 14 exacto y operación persistente/remota siguen pendientes; no hay despliegue. Ver `DA01A_IMPLEMENTACION.md`. Los permisos/flujos/infraestructura futuros de este documento no se implementan por esa validación. DA-01B también está implementado y aceptado localmente; ver DA01B_IMPLEMENTACION.md y sus pendientes operativos. El último ajuste B sólo se reensayó en SQLite. La propuesta 5.02 no está implementada.


Los 18 IDs del Plan Maestro se conservan; FL-19–24 amplían obras, descansos, residentes, puntos físicos y notificaciones; FL-25–29 detallan contingencia portátil, preparación, captura, sincronización y traslados. Referencias a familias o IDs del SRS. Cada diagrama simplifica la interacción; en cualquier POST revalidar identidad, tenant, relación, permisos, vigencia, CSRF/idempotencia según operación. La UI no decide autorización. Los casos de error deben tener estado explícito y alternativa, sin inventar eventos. Ver `01_MATRIZ_PERMISOS.md` y `REGISTRO_DECISIONES.md`. No define rutas ni esquema definitivos.

## FL-01 — Contratación y activación

**Requisitos:** RF-ORG-001, RF-COM-001.  
Comercial/admin organización; flag técnico independiente del contrato; no afecta otros módulos.

```mermaid
flowchart TD
 A[Organización solicita módulo] --> B{Elegibilidad y autorización?}
 B -- No --> C[Informar requisitos]
 B -- Sí --> D[Revisar oferta y capacidades]
 D --> E[Contratación o piloto autorizado]
 E --> F[Habilitar sólo organización autorizada]
 F --> G[Onboarding laboral]
```

## FL-02 — Configuración inicial

**Requisitos:** RF-ORG-002, RF-EMP-002, RF-HOR-001, RF-PRI-001.  
Responsable con permiso; no imponer datos fiscales o laborales no necesarios.

```mermaid
flowchart TD
 A[Seleccionar organización autorizada] --> B[Entidad patronal]
 B --> C[Centros y responsables]
 C --> D[Horarios y políticas con vigencia]
 D --> E[Aviso laboral versionado]
 E --> F{Requisitos completos?}
 F -- No --> G[Pendientes de configuración]
 F -- Sí --> H[Preparar alta de empleados]
```

## FL-03 — Alta e invitación

**Requisitos:** RF-EMP-001, RF-AUT-003, RF-PRI-001.  
Responsable autorizado en su organización; no buscar globalmente personas por correo, no crear correos ficticios. Diseño 5.02: el expediente y el periodo opcional existen sin cuenta. La invitación B activa acceso; la asociación con ficha requiere comprobación específica y aceptación propia. Ver propuesta técnica, sección 7, para conflicto de alias ya ligado; no se reasigna silenciosamente.

```mermaid
flowchart TD
 A[Comprobar persona y reservar o reutilizar su numero B] --> B[Crear empleado y periodo opcional]
 B --> X{Necesita acceso personal ahora?}
 X -- No --> Y[Empleado sin cuenta ni invitacion]
 X -- Si --> C{Correo personal disponible?}
 C -- Sí --> D[Revisar captura y emitir invitación]
 C -- No --> E[QR temporal supervisado]
 D --> F[Estado de envío y activación]
 F --> G{Error o direccion incorrecta antes de consumo?}
 G -- Sí --> H[Revocar y corregir o emitir QR]
 G -- No --> I[Esperar activación]
 H --> I
 E --> I
 I --> J[Activacion B conforme D-050]
 J --> K[Responsable comprueba y propone asociacion laboral]
 K --> L[Titular autentica y acepta su ficha]
 L --> M[Lectura propia autorizada]
```

## FL-04 — Activación y acceso

**Requisitos:** RF-AUT-001/002/003, RF-UI-001.  
Cuenta existente autentica y acepta; nueva crea credencial conforme a B/D-050. Login por username/email o número + empresa; sesión no es cookie laboral. Este flujo activa la concesión A, no prueba automáticamente identidad del expediente: FL-03/5.02 añade asociación comprobada para su lectura. No introduce segunda aprobación administrativa de activación.

```mermaid
flowchart TD
 A[GET de invitación o pantalla de login] --> B{Invitación?}
 B -- Sí --> C{Token vigente y de activacion B?}
 C -- No --> D[Solicitar nueva o asistencia]
 C -- Sí --> E{Cuenta existente?}
 E -- Sí --> F[Autenticarse y aceptar vínculo]
 E -- No --> G[Elegir usuario y contraseña]
 F --> H[POST único de aceptación]
 G --> H
 B -- No --> I[Login con modo elegido]
 I --> J{Credencial válida?}
 J -- No --> K[Error genérico o recuperación]
 H --> L[Sesión y contextos autorizados]
 J -- Sí --> L
 L --> M[Portal personal con marca de empresa]
```

## FL-05 — Vinculación de navegador

**Requisitos:** RF-VIN-001/002, RF-PRI-001.  
D-015: automática o supervisada; recuperar mecanismo histórico sin tocar Fidelización. Sesión y aviso laboral; nunca por GET.

```mermaid
flowchart TD
 A[Empleado autenticado solicita vincular] --> B{Relación activa y aviso aplicable?}
 B -- No --> C[No emitir credencial]
 B -- Sí --> D{Política de vinculación}
 D -- Automática --> E[Confirmación explícita]
 D -- Supervisada --> F[Generar desafío numérico]
 F --> G[Responsable comprueba persona y selecciona]
 G --> H{Selección correcta y vigente?}
 H -- No --> C
 H -- Sí --> E
 E --> I[POST de emisión ligado al navegador]
 I --> J[Cookie laboral de alcance limitado]
```

## FL-06 — Checado NFC o QR fijo

**Requisitos:** RF-MAR-001, RF-VIN-002, RF-CEN-002, RF-GEO-001.  
Cookie laboral o identidad según política, conflicto de sesión no se resuelve silenciosamente; GET sólo presenta.

```mermaid
flowchart TD
 A[Escanear NFC o QR] --> B{Punto y credencial autorizados?}
 B -- No --> C[Vinculación o alternativa]
 B -- Sí --> D[Mostrar tipo de evento y centro]
 D --> E[Solicitar ubicación si aplica]
 E --> F[Empleado confirma POST]
 F --> G{Validar política, relación y secuencia}
 G -- Compatible --> H[Transacción idempotente y original]
 G -- No o incierto --> I[Incidencia o alternativa]
 H --> J[Recibo sólo tras commit]
```

## FL-07 — QR dinámico

**Requisitos:** RF-TER-001, RF-GEO-002, RF-MAR-001.  
Terminal propia autenticada; token colectivo y TTL; cada empleado usa su propio navegador. Muestras independientes.

```mermaid
flowchart TD
 A[Terminal autorizada comunica estado y ubicación] --> B[Servidor emite desafío temporal]
 B --> C[Presentar QR y renovar HTTP]
 C --> D[Empleado escanea y confirma POST con ubicación propia]
 D --> E{Token vigente, terminal activa y relación válida?}
 E -- No --> F[Renovar o alternativa]
 E -- Sí --> G[Validar tres distancias si política exige]
 G --> H{Compatible?}
 H -- No o incierto --> I[Incidencia]
 H -- Sí --> J[Captura idempotente por relación]
 J --> K[Folio tras commit]
```

## FL-08 — Terminal compartida

**Requisitos:** RF-TER-002, RF-MAR-001.  
Alternativa sin smartphone; número/PIN propuesto D-033. No conservar cookie de último empleado, limpiar vista/estado.

```mermaid
flowchart TD
 A[Terminal autorizada] --> B[Identificar trabajador por medio aprobado]
 B --> C{Identidad y relación válidas?}
 C -- No --> D[Asistencia supervisada o error]
 C -- Sí --> E[Confirmar evento]
 E --> F[Validar y registrar en servidor]
 F --> G{Commit?}
 G -- Sí --> H[Recibo mínimo]
 G -- No --> I[Sin confirmación, contingencia]
 H --> J[Limpiar estado personal]
 I --> J
```

## FL-09 — Validación geográfica

**Requisitos:** RF-GEO-001/002.  
Ubicación puntual; coordenadas reportadas no infalibles. Haversine candidato; sin seguimiento continuo.

```mermaid
flowchart TD
 A[Resolver versión de política] --> B{Requiere ubicación?}
 B -- No --> C[Continuar captura]
 B -- Sí --> D[Validar muestra, precisión y frescura]
 D --> E{Datos suficientes?}
 E -- No --> F[Indeterminado]
 E -- Sí --> G[Calcular distancia e incertidumbre]
 G --> H{Compatible con política?}
 H -- Sí --> C
 H -- No --> I[Incompatible]
 H -- Incierto --> F
 F --> J[Reintento limitado o alternativa]
 I --> J
```

## FL-10 — Recuperación de cuenta o navegador

**Requisitos:** RF-AUT-004, RF-VIN-003.  
Dos procesos distintos. D-030 confirma verificación independiente por Acerca y códigos personales de recuperación; el protocolo exacto está pendiente. No puede resolver unilateralmente la empresa.

```mermaid
flowchart TD
 A[Solicita recuperación] --> B{Cuenta o navegador?}
 B -- Navegador --> C[Autenticar cuenta y comprobar relación]
 C --> D[Revocar credencial anterior y solicitar nueva vinculación]
 B -- Cuenta --> E{Correo personal verificado disponible?}
 E -- Sí --> F[Recuperación segura existente]
 E -- No --> G{Verificación supervisada suficiente?}
 G -- No o multiempresa --> H[Verificación independiente de Acerca]
 G -- Sí --> I[QR temporal de recuperación autorizado]
 H --> J{Identidad comprobada de forma independiente con código personal u otro control aprobado?}
 J -- No --> K[No emitir recuperación]
 J -- Sí --> I
 I --> L[POST único y nueva contraseña]
 F --> L
 L --> M[Revocar sesiones según política y auditar]
```

## FL-11 — Incidencia de marcaje

**Requisitos:** RF-INC-001, RF-MAR-002.  
Intento autenticado y recibido: conservar referencia mínima; error no implica falta. Si no autenticado no atribuir evento laboral.

```mermaid
flowchart TD
 A[Detectar anomalía u omisión] --> B{Identidad conocida y autorizada?}
 B -- No --> C[Error técnico sin atribuir jornada]
 B -- Sí --> D[Registrar incidencia y evidencia mínima]
 D --> E[Notificar estado pendiente]
 E --> F[Revisión laboral autorizada]
 F --> G[Resolver o solicitar aclaración]
```

## FL-12 — Solicitud de aclaración

**Requisitos:** RF-ACL-001.  
Sesión personal, no cookie laboral; no revelar datos ajenos.

```mermaid
flowchart TD
 A[Empleado consulta jornada propia] --> B[Selecciona evento u omisión]
 B --> C[Describe discrepancia y evidencia]
 C --> D[POST con sesión y alcance]
 D --> E[Solicitud pendiente con folio]
 E --> F[Responsable revisa]
```

## FL-13 — Resolución y ajuste

**Requisitos:** RF-ACL-001, RF-AUD-001.  
Responsable con permiso y motivo; original intacto; separación de funciones según política.

```mermaid
flowchart TD
 A[Responsable revisa solicitud] --> B{Procede ajuste?}
 B -- No --> C[Registrar rechazo motivado]
 B -- Sí --> D[Crear ajuste independiente]
 D --> E[Recalcular versión de jornada]
 E --> F[Notificar trabajador]
 C --> F
 F --> G[Permitir acuerdo o desacuerdo]
```

## FL-14 — Conformidad bilateral de jornada

**Requisitos:** RF-CON-001, RF-NOT-002. D-034 aprobada, periodicidad configurable semanal inicial. Publicar no confirma; ambas partes manifiestan sobre la misma versión. Sin aceptación tácita; autenticación adecuada y revisión jurídica.

```mermaid
flowchart TD
 A[Consolidar periodo y anomalías] --> B[Publicar versión identificada]
 B --> C[Empleador manifiesta explícitamente]
 B --> D[Trabajador consulta con sesión y manifiesta]
 C --> E{Ambos de acuerdo sobre esta versión?}
 D --> E
 E -- Sí --> F[Conservar ambas manifestaciones]
 E -- Pendiente --> G[Mostrar pendiente y aviso opcional]
 E -- Desacuerdo --> H[Conservar discrepancia y aclaración]
 H --> I{Ajuste reconocido?}
 I -- Sí --> J[Nueva versión sin borrar anteriores]
 J --> B
 I -- No --> K[Conservar desacuerdo]
```

## FL-15 — Consulta y exportación

**Requisitos:** RF-REP-001/002, RF-AUD-001.  
Sesión, sujeto/tenant y permiso específicos; entrega a autoridad a través de proceso aprobado; sin enlace bearer público.

```mermaid
flowchart TD
 A[Solicita reporte] --> B{Autorización y alcance?}
 B -- No --> C[Denegar]
 B -- Sí --> D[Seleccionar periodo y versión]
 D --> E[Recuperar originales, ajustes y manifestaciones]
 E --> F[Generar reporte privado y manifiesto]
 F --> G[Descargar con autorización revalidada]
 G --> H[Auditar acceso]
```

## FL-16 — Baja y recontratación

**Requisitos:** RF-EMP-001, RF-AUT-005, RF-PRI-002.  
No desactivar cuenta global ni borrar historia por baja de una relación. Diseño 5.02: último día incluido por zona del periodo, baja futura visible; las concesiones A no cambian automáticamente. Rehire conserva persona/número y crea periodo nuevo. Cookie, asignaciones y captura del diagrama son dependencias futuras; no se implementan en 5.02.

```mermaid
flowchart TD
 A[Responsable registra baja de un periodo y vigencia] --> B[Conservar fin e identidad patronal historica]
 B --> C[Al surtir efecto negar futura captura de ese periodo]
 C --> D[Conservar acceso histórico autorizado]
 D --> E{Recontratación?}
 E -- Sí --> F[Mismo empleado y numero, nuevo periodo]
 F --> G[Reautorizar captura según política]
 E -- No --> H[Conservación y salida según política]
```

## FL-17 — Suspensión o cancelación

**Requisitos:** RF-COM-001, RF-PRI-002.  
Derecho documental separado de cobertura comercial; no purga automática.

```mermaid
flowchart TD
 A[Fin de cobertura] --> B[Aplicar política contractual de captura]
 B --> C[Preservar registros y evidencia]
 C --> D[Consulta/exportación de salida autorizada]
 D --> E[Conservación y bloqueo según obligación]
 E --> F[Eliminación sólo si autorizada y procedente]
```

## FL-18 — Contingencia por indisponibilidad

**Requisitos:** RF-MAR-003, RF-TER-002, RF-INC-001.  
No inventar hora servidor ni confirmar sin commit; captura asistida aprobada D-033; captura local digital propuesta en FL-26–28, libreta si no se puede persistir.

```mermaid
flowchart TD
 A[Red, terminal o servidor no disponible] --> B{Existe folio de commit?}
 B -- Sí --> C[Consultar/reintentar misma operación]
 B -- No o desconocido --> D[Informar sin confirmación]
 D --> E[Contingencia con hora declarada y evidencia]
 E --> F[Restablecer conectividad]
 F --> G[Reconciliar duplicados y recepción real]
 G --> H[Revisión y regularización trazable]
```

## FL-19 — Alta, traslado y cierre de obra

**Requisitos:** RF-CEN-001/002/004, RF-GEO-004, RF-EMP-002, RF-JOR-002. D-031/041/042/043 aprobadas. CPQ; centro no obliga a sucursal comercial.

```mermaid
flowchart TD
 A[Administrador autorizado] --> B[Crear obra y vigencia]
 B --> C[Definir entidad, responsables y límites de radio]
 C --> D[Delegar configuración al residente]
 D --> E[Residente configura puntos según FL-23]
 E --> F[Asignar personal según política]
 F --> G[Habilitar captura]
 G --> H{Cambio o cierre?}
 H -- Traslado de personal --> I[FL-29: cambiar contexto sin reiniciar jornada]
 I --> G
 H -- Retirar placa --> J[FL-30: reasignación controlada]
 J --> G
 H -- Cierre --> K[Administrador desactiva obra y sus puntos]
 K --> L[Conservar historial y resolver jornadas abiertas]
 H -- Sigue activa --> G
```

La creación corresponde al administrador; cierre y reasignación se proponen inicialmente a administración autorizada. Residente no se autodelega. Una obra cerrada no acepta nuevas marcas normales; incidencias y sincronización tardía conservan referencia histórica. El cambio de centro no inventa fin de jornada.

## FL-20 — Descanso acumulativo y jornada

**Requisitos:** RF-HOR-001/003, RF-DES-001/002, RF-JOR-001/003.  
Ejemplo Grupo Talento, no regla universal. Calcular por relación y jornada; alerta no genera regreso. Exceso no borra hechos.

```mermaid
flowchart TD
 A[Entrada confirmada] --> B[Trabajando]
 B --> C{Evento confirmado}
 C -- Inicio descanso --> D[Descanso abierto]
 D --> E[Calcular acumulado cerrado y tiempo abierto]
 E --> F{Bolsa agotada?}
 F -- Sí --> G[Mostrar exceso y solicitar aviso]
 F -- No --> H[Mostrar saldo]
 G --> I{Siguiente evento}
 H --> I
 I -- Regreso --> J[Cerrar intervalo real y recalcular]
 J --> B
 I -- Salida u omisión --> K[Incidencia sin inventar regreso]
 C -- Salida --> L[Finalizar jornada]
 K --> M[Revisión y versión reconocida]
 L --> N[Calcular con reglas versionadas]
 M --> N
```

## FL-21 — Aviso de descanso agotado

**Requisitos:** RF-NOT-001/002/003, RF-DES-001.  
Servidor/cola existente; aviso idempotente por descanso y umbral; correo verificado o push autorizado (propuesta D-039), alternativas de portal/terminal; futuro WhatsApp. No altera registro.

```mermaid
flowchart TD
 A[Inicio descanso confirmado] --> B[Calcular umbral según saldo]
 B --> C[Programar comprobación servidor]
 C --> D{Descanso sigue abierto y umbral alcanzado?}
 D -- No --> E[Cancelar o recalcular]
 D -- Sí --> F{Aviso ya procesado?}
 F -- Sí --> G[No duplicar]
 F -- No --> H[Registrar aviso lógico y revalidar]
 H --> I{Canal permitido y disponible?}
 I -- Sí --> J[Enviar por canal según política]
 I -- No --> K[Mostrar en portal o terminal autorizada]
 J --> L[Registrar resultado sin afirmar entrega]
 K --> L
 L --> M[Esperar marcaje real de regreso]
```

## FL-22 — Alta de empleado por residente

**Requisitos:** RF-EMP-003, RF-AUT-003/004, RF-AUD-002. D-037 aprobado, implementación posterior a DA-01A/B.

```mermaid
flowchart TD
 A[Residente inicia sesión] --> B{Tiene facultad vigente en obra?}
 B -- No --> X[Denegar sin exponer personal ajeno]
 B -- Sí --> C[Capturar datos mínimos y asignación]
 C --> D{Cuenta existente comprobada?}
 D -- Sí --> E[Invitar a titular a autenticar y aceptar vínculo]
 D -- No --> F[Crear invitación sin asumir cuenta por email]
 F --> G{Correo personal accesible?}
 G -- Sí --> H[Invitación por correo]
 G -- No --> I[QR temporal supervisado]
 E --> J[Verificar aceptación y autorización]
 H --> J
 I --> J
 J --> K{Identidad y alcance válidos?}
 K -- No --> L[Revisión o reemisión]
 K -- Sí --> M[Activar vínculo y conservar auditoría]
```

No resetear una cuenta existente desde la obra; evitar enumeración de identidades. Si la persona tiene un acceso en otra organización, el titular acepta la nueva relación con su cuenta; no crear otra cuenta por defecto.

## FL-23 — Configurar punto físico de checado

**Requisitos:** RF-CEN-003/004, RF-GEO-001/003/004, RF-AUD-002. D-037/041/042/043.

```mermaid
flowchart TD
 A[Residente autenticado] --> B[Seleccionar obra y placa asignada]
 B --> C{Delegación vigente y versión actual?}
 C -- No --> X[Denegar sin cambios]
 C -- Sí --> D[Capturar ubicación puntual del móvil]
 D --> E{Precisión compatible con política?}
 E -- No --> F[Reintentar o usar alternativa autorizada]
 F --> D
 E -- Sí --> G[Elegir radio dentro de límites de administrador]
 G --> H[Revisar coordenadas, precisión, radio y versión]
 H --> I[Confirmar mediante POST]
 I --> J{Permiso, asignación y límites vigentes?}
 J -- No --> K[Rechazar cambio; recargar configuración]
 K --> B
 J -- Sí --> L[Guardar nueva versión y auditoría]
 L --> M[Habilitar punto conforme a política]
 M --> N[Escaneo de prueba sin marcaje]
```

Código público no permite apropiarse de placa ni alterar ubicación. Residente no modifica límites administrativos. Coordenadas, precisión y radio se validan por servidor; GET no configura ni marca. Las versiones históricas no se recalculan. Si falta Internet, la configuración queda pendiente; captura contingente según política. Radio y precisión de bocetos son ilustrativos.

## FL-24 — Activar y gestionar notificaciones Web Push

**Requisitos:** RF-NOT-004, RF-AUT-001, RNF-OPS-01. D-044: alcance MVP aprobado; implementación requiere diseño y autorización técnica.

```mermaid
flowchart TD
 A[Empleado autenticado en portal] --> B{Entorno compatible con Web Push?}
 B -- No --> C[Explicar alternativa o instalación opcional]
 B -- Sí --> D[Empleado pulsa Activar notificaciones]
 D --> E{Permiso concedido?}
 E -- No --> F[Continuar sin push]
 E -- Sí --> G[Crear suscripción del navegador]
 G --> H[Registrar suscripción autenticada y preferencias]
 H --> I[Confirmar estado; prueba controlada opcional]
 I --> J{Revoca permiso, cambia titular o causa baja?}
 J -- Sí --> K[Revocar ámbito de envío y limpiar suscripción cuando corresponda]
 J -- No --> L[Enviar sólo avisos vigentes según FL-21]
 C --> F
```

La suscripción identifica un destino de notificación, no identidad física ni cookie laboral. No autoriza marcar ni consultar jornadas. El clic en el aviso abre el portal seguro, con nueva validación de sesión/credencial y contexto; nunca realiza un marcaje automático.

## FL-25 — Terminal portátil y captura asistida

**Requisitos:** RF-TER-002/003, RF-MAR-003, RF-AUD-002. D-033/D-045/D-046 aprobadas en producto; protocolo técnico pendiente. Sin impersonación. Kiosco nunca expone la sesión del residente.

```mermaid
flowchart TD
 A[Residente autoriza modo terminal y obra] --> B{Método del trabajador}
 B -- PIN o QR NFC personal --> C[Verificar identidad con método habilitado]
 B -- Olvidó teléfono o credencial --> D[Residente elige trabajador autorizado y motivo]
 D --> E[Registrar actor asistente y sujeto laboral]
 C --> F[Confirmar evento explícito]
 E --> F
 F --> G{Servidor disponible?}
 G -- Sí --> H[Validar y guardar tras commit]
 G -- No --> I[Captura local FL-27 o libreta]
 H --> J[Recibo y limpiar estado del kiosco]
 I --> J
 J --> K[Historial y manifestación del trabajador posterior]
```

## FL-26 — Preparar dispositivo para operación offline

**Requisitos:** RF-OFF-001, RNF-OFF-01. D-046/047/055 aprobadas en producto: residente primero; después modo individual configurable y deshabilitado inicialmente. Vigencia acotada, 24 horas sólo hipótesis de prueba. Instalar PWA no autoriza offline; no implementación por este documento.

```mermaid
flowchart TD
 A[Con conexion, autenticar y elegir modalidad] --> P{Residente o personal?}
 P -- Residente --> B[Validar delegacion, terminal y centros]
 P -- Personal --> Q[Validar politica individual, titular, relacion y navegador]
 Q --> C
 B --> C{Autorizado y almacenamiento utilizable?}
 C -- No --> D[No habilitar offline; contingencia en libreta]
 C -- Sí --> E[Preparar app shell y paquete minimo aislado con vigencia]
 E --> F[Comprobar persistencia y alcance]
 F --> G[Mostrar listo y fecha de última actualización]
 G --> H[Captura asistida o personal FL-27]
```

## FL-27 — Captura local sin Internet

**Requisitos:** RF-OFF-002, RF-TER-003, RNF-OFF-01, D-055/056. No prometer hora del servidor. No altas, recuperación, cambios de políticas o QR dinámico offline sin protocolo adicional. Personal sólo sujeto propio; asistida identifica al autor distinto. Paquete personal nunca contiene padrón empresarial. Recibo, expiración, error y pendientes siempre visibles.

```mermaid
flowchart TD
 A[Modo offline] --> B{Paquete local vigente y centro permitido?}
 B -- No o incierto --> C[Libreta y regularización FL-18]
 B -- Sí --> D[Derivar propio sujeto o elegir empleado autorizado en asistida]
 D --> E[Confirmar evento, actor, hora declarada y zona]
 E --> F[Generar UUID y guardar en IndexedDB candidato]
 F --> G{Escritura local completada?}
 G -- No --> C
 G -- Sí --> H[Recibo local pendiente de sincronizar]
 H --> I[Limpiar estado de captura; conservar cola]
 I --> J[FL-28 cuando exista conexión]
```

## FL-28 — Sincronizar y conciliar registros

**Requisitos:** RF-OFF-003/004, RNF-OFF-02, D-055. Mismo protocolo de idempotencia/conciliación para ambos modos, permisos independientes. Servidor conserva recepción real y tiempo declarado; no confundir recibo con conformidad. Revalidar autorización histórica/vigente, versión, baja y revocación. Logout, cambio de cuenta o actualización no borra silenciosamente cola ni permite leer la de otro titular. No depender de Background Sync.

```mermaid
flowchart TD
 A[Conectar o pulsar Sincronizar] --> B[Autenticar sujeto y dispositivo, comprobar alcance y politica]
 B --> C[Enviar lote con mismos IDs y payloads]
 C --> D{Resultado por evento}
 D -- Ya recibido idéntico --> E[Devolver acuse existente]
 D -- Válido --> F[Guardar original y recepción transaccional]
 D -- Conflicto o autorización dudosa --> G[Preservar intento y revisar por vía autorizada]
 D -- Error de red --> H[Conservar cola y reintentar]
 F --> I[Acuse tras commit]
 E --> I
 G --> J[Incidencia con resolución independiente]
 J --> I
 I --> K[Marcar recibido localmente sólo con acuse duradero]
 K --> L[Recalcular jornada versionada; nueva conformidad si aplica]
```

## FL-29 — Traslado entre obras durante jornada

**Requisitos:** RF-CEN-002, RF-JOR-002, RF-EMP-002. D-031 confirmada; no asumir que traslado equivale a descanso.

```mermaid
flowchart TD
 A[Empleado en jornada en obra A] --> B[Llega a obra B o cambia contexto]
 B --> C{Política vigente permite obra B?}
 C -- No --> D[Incidencia o autorización de asignación]
 C -- Sí --> E[Registrar contexto si procede, conservar jornada abierta]
 E --> F[Próximo marcaje en B, sin entrada o salida artificial]
 D --> G[Conservar hechos y resolver]
 F --> H[Reporte único por relación con centros por evento]
 G --> H
```

## FL-30 — Retirar y reasignar placa QR

**Requisitos:** RF-CEN-003/004, RF-GEO-003/004, RF-AUD-002. D-042. Actor inicialmente administrador autorizado; delegación adicional por aprobar.

```mermaid
flowchart TD
 A[Administrador selecciona placa] --> B[Ver asignación vigente e historial]
 B --> C[Seleccionar nueva obra de la misma organización]
 C --> D{Permiso sobre origen y destino?}
 D -- No --> X[Denegar sin cambios]
 D -- Sí --> E[Mostrar impacto y confirmar reasignación]
 E --> F[POST: cerrar A y crear asignación B pendiente]
 F --> G[Conservar URL e historial; placa temporalmente no habilitada]
 G --> H[Residente de B configura punto por FL-23]
 H --> I{Configuración válida?}
 I -- No --> G
 I -- Sí --> J[Activar asignación B]
 J --> K[Checado con versión B vigente]
```

La transición debe ser atómica para el cierre y creación de asignaciones, sin dos activas concurrentes. Revalidar permisos y estado bajo transacción. Si cambia la asignación durante un marcaje, conservar la versión presentada: no convertir una petición de A en evento de B. Reintento idempotente de marca ya confirmada devuelve su resultado original si autorizado. Captura local o incidente tardío se concilia con el contexto original; nunca se modifica el centro histórico de eventos confirmados.

## Condición de cierre

Revisar flujos con responsable de CPQ y casos de Grupo Talento. D-045–D-047/055 aprobadas en producto y D-056 aplicable a UX; pendientes los protocolos técnicos de terminal/offline y detalles de D-038/039/042/043/044 según registro, lineamientos STPS y revisión jurídica. Después asociar cada flujo a pantallas UI y pruebas T; conservar IDs y no usar nombres de empresas reales en DEMO sin autorización. Diagramas conceptuales, no renderizados ni ejecutados en esta entrega.

D-057 sólo propone una variante de FL-05 para estudiar en 5.04, sin sustituir los modos D-015. D-058 propone mensajes/confirmación de salida en FL-06/07/08/20, sin bloquear captura real ni generar evento al cancelar. Los diagramas candidatos adicionales están en 02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md; no se renumeran FL ni se implementan por esta consolidación. Las operaciones frecuentes, denegaciones, derechos y estados pendientes permanecen visibles conforme D-056.
