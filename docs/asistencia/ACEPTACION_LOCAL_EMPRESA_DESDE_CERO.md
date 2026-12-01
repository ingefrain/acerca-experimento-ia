# Aceptación local: empresa desde cero, menú y protección de navegación

29/11/2026 · implementación **local**, sin publicación preparada. Base Git conservada `31dc175023d6ce4b535638fba525810ae59e524c`; índice vacío. Marcador local **#2563EB 🧪**. Esquema de aplicación **91**, sin migraciones nuevas en este incremento.

## Resultado y acceso

Entorno del propietario disponible en **http://localhost:8810/evaluacion-local**. Usa la modalidad Nombre de usuario del login. Credenciales ficticias en el archivo privado `C:\Users\ing_e\AppData\Local\Acerca\aceptacion-checador\owner\ACCESOS_PRIVADOS.txt`; no se incluyen en este informe ni en Git.

Se entrega **1 administrador ficticio, 0 organizaciones, 0 empleados y 0 relaciones laborales**. El propietario crea su empresa desde las interfaces reales. El recorrido de verificación utilizó otra SQLite y otra URL (`localhost:8811`), con Constructora Aurora Ficticia. No se traslada su aprovisionamiento al entorno del propietario.

[Manual completo, comandos y guiones](manual/ACEPTACION_DESDE_CERO.md) · [Galería permanente](GALERIA_UX.html).

```powershell
Set-Location C:\xampp\htdocs\acerca\site
& .\scripts\acceptance-review\Start-Acceptance.ps1
# Abre http://localhost:8810/evaluacion-local
# Para detener conservando los datos:
& .\scripts\acceptance-review\Stop-Acceptance.ps1
```

Al entregar está iniciado: no repitas Start si ya abre la URL. Reabrir conserva la base, usuarios, sesiones y APP_KEY; no repite migraciones/seed. Si detecta puerto ocupado, identidad distinta o inicialización incompleta se detiene y conserva los archivos.

## Diagnóstico focalizado del localhost habitual

La lectura de la configuración encontró APP_ENV local, URL `http://localhost/acerca/site/public`, PostgreSQL local 127.0.0.1:5432 y base **acerca_dev**. No había caché compilada de configuración. Las variables ATTENDANCE_* e IDENTITY_ENABLED no estaban declaradas: sus valores predeterminados permanecen apagados.

Se abrió únicamente una transacción PostgreSQL de lectura, se verificaron nombre/puerto y `transaction_read_only=on`, se consultaron conteos/metadatos y se cerró mediante rollback. Resultado: **61 migraciones**, sin tablas `employee_access_managers`, `labor_management_permissions`, `labor_onboarding_operators` ni `labor_authorities`. La consulta contó 17 organizaciones sin recuperar sus nombres ni datos personales. No se migró ni cambió `.env`, configuración o datos de acerca_dev.

La navegación previa exigía una organización activa y facultades laborales; no ofrecía un punto explícito de incorporación interna. Ser superadministrador/comercial no basta, correctamente. No se inspeccionó la sesión particular abierta por el propietario: no se atribuye una organización activa a partir de conteos. Las banderas apagadas y el esquema 61 ya explican la ausencia del módulo en ese entorno. El nuevo entorno tiene otra URL y otra base; no se ha habilitado silenciosamente el localhost habitual.

## Navegación y facultades

**Operación → Control de asistencia**, entre Agenda y Fidelización cuando esas opciones estén autorizadas. El hub `/asistencia` agrupa Equipo, Organización, Operación, Revisión y Preferencias. Incluye únicamente destinos implementados, según permisos vigentes, organización activa y banderas; mantiene facultades acotadas y permisos explícitos de fases anteriores.

La selección de organización y el enlace hacia empleados/patronales/accesos verifican membresía activa; el controlador de destino conserva su autorización. Se evita que una ficha administrativa use accidentalmente la organización previamente seleccionada al entrar desde otra organización laboral. El portal personal mantiene la hamburguesa, el acceso a su expediente y las tareas de gestión sólo para cuentas expresamente facultadas.

La incorporación de evaluación usa `/evaluacion-local`: crear ficticia → habilitar sólo esa organización → designar responsable distinto. Registra actuaciones en `labor_control_events`, autoriza mediante `labor_onboarding_operators` y reutiliza `LaborAuthorities::grant`; no crea una vía comercial paralela. La nueva cuenta recibe membresía comercial de lectura para el contexto de panel y facultades laborales **expresas**, visibles en el formulario, durante 30 días. El incorporador no recibe acceso general a expedientes. La configuración `acceptance.enabled` es false fuera del lanzador privado y no se habilita desde `.env` habitual.

## Aislamiento del entorno persistente

- Directorios privados separados `...\aceptacion-checador\owner` y `...\verification`, con ACL del propietario Windows y SYSTEM. APP_KEY, SQLite, manifiesto, sesiones, almacenamiento, caché y logs quedan fuera del repositorio.
- El lanzador no carga el `.env` habitual ni su caché compilada. Configura una única conexión SQLite con ruta canónica y compara la identidad de `acceptance_lab_identity` con el manifiesto privado antes de arrancar Laravel.
- La tabla de identidad es metadato exclusivo de estas nuevas bases; no es una migración añadida a la aplicación. Las **91 migraciones existentes** sólo se ejecutaron al inicializar cada base nueva autorizada.
- Un listener rechaza otra conexión antes de abrir PDO. Prueba negativa: configurar una conexión destinada a acerca_dev fue rechazado al resolverla, sin conectar. No se relajó TestDatabaseSafety.
- PHP escucha en **127.0.0.1**; el router exige loopback y Host localhost/127.0.0.1 con su puerto exacto. Host acerca.mx devuelve 403; acceso HTTP a scripts privados devuelve 404. No se expone a Internet o LAN.
- Correo en transporte array, Telegram deshabilitado y Laravel HTTP bloqueado para llamadas externas. Avisos Push sólo simulados, sin suscripción real ni envíos. No se instalan dependencias ni workers compartidos.

SQLite persistente resulta suficiente para esta aceptación de UX. No acredita bloqueos concurrentes, planes SQL, rendimiento, group commit o WAL de PostgreSQL. No se ejecutaron pruebas nuevas contra PostgreSQL 18.7 ni migraciones en las bases habituales. Su certificación exacta permanece separada de este alcance.

## Recorrido comprobado en navegador real

| Paso | Evidencia observada en la instancia de verificación |
|---|---|
| Organización y habilitación | Creación desde formulario, habilitación explícita, responsable distinto; sin expedientes preaprovisionados |
| Patronal y privacidad | Identidad patronal, borrador, publicación y recepción personal del aviso |
| Horario y relación | Horario flexible, borrador, empleado/relación, revisión de vigencia y Guardar y asignar |
| Centros y placas | Obra, punto, placa y política de centros por relación |
| Identidad | Invitación QR, creación personal, propuesta comprobada y aceptación del expediente |
| Vinculación | Solicitud del trabajador, autorización asíncrona desde otra sesión y finalización en el navegador original |
| Marcajes | Entrada, descanso, regreso y salida, estado actualizado sin recargar y dos botones iguales a 320/390 px |
| Respuesta desconocida | Respuesta de break_start perdida después de procesarla; mismo comando recuperó el comprobante, sin duplicar el evento |
| Historial y jornadas | Historial propio, cálculo por responsable y consulta de resultados técnicos |
| Incidencia | Titular declaró horas omitidas de un día anterior; otro responsable revisó y admitió expresamente |
| Colectiva online | Entrada y salida asistidas con comprobantes individuales, sin recargar |
| Offline | Preparación con conexión, cuatro declaraciones con red del navegador desconectada, almacenamiento durable y sincronización |
| Conciliación | Revisora distinta del capturista, selección, Antes/Después, admisión expresa y recuperación de acuses incorporados |
| Reinicio offline | Permanecen cuatro registros; nueva captura bloqueada por vigencia incierta hasta revalidar con conexión |

Resultado de la base de verificación: 4 cuentas ficticias, 1 organización, 1 empleado/relación, **6 marcajes originales** (4 personales + 2 colectivos), **4 declaraciones offline** y **2 resoluciones**. La admisión offline no fabrica originales online ni corrige automáticamente el estado operativo. La base del propietario conserva cero empresas tras detenerla y reabrirla.

## Correcciones de integración

Además del nuevo hub y el incorporador mínimo, se corrigieron dos problemas encontrados por el recorrido/regresión: la plantilla del acceso laboral antiguo tenía directivas contiguas que producían un error de compilación; y `GET /laboral/{org}/avisos/{notice}` estaba definido tanto para privacidad como para notificaciones simuladas. Estas últimas abren ahora `/laboral/{org}/avisos/notificacion/{uuid}`, con sus enlaces y permisos conservados; privacidad mantiene su ruta numérica. También se sustituyó el texto obsoleto «Asistencia aún no disponible» del perfil cuando la función está efectivamente habilitada.

Checado y autorización de vinculaciones ahora actualizan resultado/estado en la misma pantalla. Captura colectiva, terminales, sincronización y contadores conservan fetch, CSRF, Origin y comandos existentes. No se introdujo una SPA ni otro motor laboral.

## Protección de navegación

`AcercaNavigation` centraliza riesgos de formulario, operación en curso, respuesta desconocida y continuidad offline. Incluye controles de horario sin atributo name, selección de cuadrilla/revisión y formularios de cierre de sesión. El diálogo interno permite permanecer o salir; controles táctiles de al menos 44 px. beforeunload se registra sólo mientras hay riesgo; guardar, confirmar o restablecer el formulario elimina su riesgo correspondiente.

Distingue los registros guardados durablemente de una captura todavía no confirmada. No borra IndexedDB, acuses ni comandos al navegar. No persiste contraseñas, PIN, cookies o secretos como borradores. Las copias del guard en aplicación y shell son iguales; el SW permanece limitado a `/laboral-offline/`, versión de shell 7. No amplía caché a login, panel o Billing.

El navegador decide el mensaje nativo de cierre y puede omitir beforeunload en móviles. El evento cancelable y la confirmación interna se comprobaron automáticamente; **la presentación del cuadro nativo no quedó acreditada mediante la recarga del protocolo headless** y debe comprobarse manualmente. No se afirma garantía de cierre seguro ni continuidad tras reinicio offline.

## Pruebas y evidencias

- **215 pruebas / 2055 assertions**, SQLite en memoria: 13 nuevas de incorporación/navegación/aislamiento/rutas y 202 regresiones de panel, identidad, permisos, avisos, vinculación, marcajes, descansos, horarios, terminales, jornadas, incidencias y offline. [Resultado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- Revisión focalizada adicional tras el último ajuste de navegación: [resultado UI — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Las pruebas utilizan los aisladores existentes.
- [Recorrido y comprobaciones de navegador — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), **168 capturas reales únicas / 42 estados**, 320/390/768/1440 px, sin desbordamiento horizontal. Galería: 285 entradas y 8 comparaciones históricas, filtros/teclado/resolución comprobados. No son capturas de DEMO.
- [Estado vacío antes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) y [después de reabrir — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [base de verificación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [límites HTTP — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [sintaxis — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Integridad — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): 3.751 archivos previos conservados; 91 migraciones idénticas al inicio; motores históricos/regularización/offline, store.js, dependencias, guardas de pruebas y cambios previos de Telegram intactos. HEAD no cambió; índice vacío. Los archivos modificados expresamente por este incremento están enumerados.

Durante la validación se corrigieron fixtures de pruebas (revocación con autor y membresía B previamente legítima), la ruta de privacidad y la plantilla antigua. Los primeros resultados fallidos permanecen en la carpeta de evidencia. Los fallos de navegación al mismo hash y desconexión de pestaña del arnés se corrigieron sin repetir hechos laborales. No se reutilizan pruebas antiguas como evidencia del código nuevo.

## Pendientes y límites

1. Aceptación manual del propietario desde cero en 8810, teclado/lector de pantalla y cuadro nativo de cierre; teléfonos Android/iOS físicos para suspensión, reinicio y almacenamiento. Loopback no permite QR/NFC desde otro dispositivo.
2. Conservar la carpeta privada y el origen del navegador. IndexedDB no es respaldo ni protección contra borrar el perfil, desalojo o pérdida del dispositivo; no se garantiza conservación por beforeunload.
3. Vigencia local de facultades de 30 días. No hay alta comercial, planes/precios nuevos ni contratación; una ampliación requiere revisar explícitamente la autorización de evaluación.
4. Sin PostgreSQL 18.7 nuevo, publicación, migración de acerca_dev, Web Push real, Telegram, infraestructura, backups, 5.12/5.11B/5.15 o nómina. DEMO y producción no se consultaron ni intervinieron en esta tarea; se conserva su estado documentado, no se afirma una nueva verificación remota.
5. [Evaluaciones futuras](../operacion/PENDIENTES_ESCALABILIDAD_Y_RECUPERACION.md): alternativas de continuidad offline y recepción durable; lotes de **20** y ventanas de **5 segundos** son hipótesis, no cambios implementados. Incluye group commit/WAL, backpressure, colas y métricas p50/p95/p99.

**Siguiente paso:** realizar el recorrido manual del manual con una empresa propia ficticia. Detenerse aquí; no preparar publicación ni avanzar de fase por inferencia.
