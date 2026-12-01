# Primera publicación funcional de Checador Acerca en DEMO
29-11-2026 · **PUBLICADO Y VALIDADO en https://acerca.efra.biz.**

## Versión y alcance
SHA publicado: `0f19259e386c0b4a9955e9b6404926fa4e98f8e4`, padre `7b56174e408ad35674aebcf99b9152cc01290067`. Marcador efectivo y visual: **#0369A1 ⏱️**. Los 137 archivos coinciden con el manifiesto aprobado y sus blobs Git; la única normalización aceptada fue CRLF→LF. El propietario realizó commit/push y Pull/Deploy a source-inbox. Codex realizó las dos activaciones autorizadas. No se publicó el checkout combinado, Telegram ni archivos ajenos.

Release final: `20261129t175458z-0f19259e386c-5931c2`. PostgreSQL 18.7/5434, base y rol `acerca_sandbox`, **80 migraciones**. Identidad personal conservada y las siete funciones laborales habilitadas exclusivamente para **Constructora Horizonte · Ficticia, organización 44**. No se habilitó CPQ Concreto ni otra organización. No se cambió APP_KEY, .env, credenciales, dependencias, configuración comercial o persistencia.

[Cotejo del commit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [cierre estructurado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [estado efectivo final — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Activaciones y mediciones
| Operación | Mantenimiento medido | Operación completa desde Windows |
|---|---:|---:|
| 1. Esquema 61→80 y código; funciones laborales apagadas | 7,170171 s | 13,750 s |
| 2. Habilitación exclusiva de Horizonte; mismo código/esquema | 4,771 s | 9,547 s |
| Acumulado de mantenimiento | **11,941171 s** | Dos ventanas independientes |

Las 19 migraciones tardaron **0,320076 s** dentro de la primera ventana. No se confundió ese tiempo con el mantenimiento ni con los ensayos de laboratorio. La primera medición usa los eventos remotos MAINTENANCE_START→COMPLETED; la segunda usa el reloj monotónico del ejecutor. El cron se restauró byte por byte: SHA-256 `05defe243fbd6153ca4c84504605c28e3c795ed83d6a2d4cc3dc9b0b7e22b2c6`. Ambos workers operan desde la release final; sin mantenimiento ni jobs pendientes al cierre técnico.

[Primera activación, migraciones y eventos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [segunda activación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

El monitor externo independiente cubrió aproximadamente 11:40–12:05, Ciudad de México: 1971 muestras por dominio. DEMO: 1957 HTTP 200, 12 HTTP 503 durante los dos cortes y 2 tiempos de espera. Producción: 1969 HTTP 200 y 2 tiempos de espera, sin muestras HTTP 503. Los dos tiempos de espera ocurrieron simultáneamente en ambos dominios, a 11:49:39 y 12:00:32; el monitor no determina su causa. Máximo intervalo entre muestras: 5,80 s. **No se afirma continuidad absoluta ni se atribuyen esos errores a un servicio concreto.**

[Monitor completo y resumen — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Producción no recibió comandos, cambios de archivos, servicios, base, hosting, cron o configuración; únicamente se hicieron sondas HTTP externas. No se comprobó ni modificó su respaldo diario en esta intervención exclusiva de DEMO.

## Migraciones aplicadas
Contrato vigente **61→80**, exactamente las 19 siguientes; ninguna ejecución de rollback ni restauración de base:
- `2026_11_28_000001_create_employee_access_tables`.
- `2026_11_28_000002_extend_account_identity`.
- `2026_11_28_000003_add_employee_company_code`.
- `2026_11_28_000004_create_employee_access_identifiers`.
- `2026_11_28_000005_create_employee_access_invitations`.
- `2026_11_28_000006_create_identity_challenges_and_cases`.
- `2026_11_28_000007_create_account_recovery_codes`.
- `2026_11_28_000008_create_account_security_and_contacts`.
- `2026_11_28_000009_add_labor_identity_keys`.
- `2026_11_28_000010_create_employer_entities`.
- `2026_11_28_000011_create_employees`.
- `2026_11_28_000012_create_employments`.
- `2026_11_28_000013_create_labor_links_and_permissions`.
- `2026_11_28_000014_create_labor_domain_events`.
- `2026_11_29_000015_create_labor_privacy_and_authority`.
- `2026_11_29_000016_create_labor_browser_credentials`.
- `2026_11_29_000017_create_labor_centers`.
- `2026_11_29_000018_create_labor_attendance`.
- `2026_11_29_000019_extend_labor_attendance_breaks`.

Inventario final público: 103 tablas, 90 secuencias y 11 triggers propios. El permiso de lectura de pg_control_system() ya existía; no fue necesario ejecutar GRANT.

## Validación funcional real
- Incorporación por invitación HTTPS, cuenta personal, propuesta de asociación del administrador y aceptación del titular. La invitación consumida no admite otra cuenta.
- Aviso ficticio: guardar borrador, publicar versión y registrar recepción personal mediante POST reales.
- Solicitud de vinculación simple, aprobación del residente de Obra Norte y finalización en el navegador original. Cookie Secure/HttpOnly/SameSite=Strict.
- Dos obras, cuatro puntos y cuatro placas creados por los servicios de dominio reales durante el aprovisionamiento; consulta administrativa, placa pública e imagen QR HTTP verificadas. No se afirma haber creado nuevamente esos elementos desde cada formulario del navegador.
- Entrada, dos descansos, regreso y salida; selección automática de relación única; botones válidos por estado. Los dos botones comparten fila/ancho/altura a 320 y 390 px.
- Pérdida de respuesta después del POST: reintento del mismo UUID recuperó el comprobante. Rechazo CSRF previo no habilitó otro comando cuando el resultado posterior era desconocido.
- Logout personal protege el expediente; la credencial laboral permitió la salida. Historial muestra cuatro tipos y originales conservados. Declaración incompatible produjo incidencia pendiente sin cambiar el estado válido.
- Accesos a una organización existente ajena rechazados; trabajador sin facultad para centros; residente sin facultad general para administrar centros.
- Revocación de la credencial de automatización: su cookie original recibió HTTP 403, conservando cuenta, sesión y expediente. No quedan credenciales de automatización activas ni jornada/descanso abierto.
- Sesión administrativa previa a ambas activaciones conservada sin nuevo login; GET de dashboard/Billing y hashes de recursos previos verificados. Se cerró la sesión al terminar; no se hicieron pagos ni operaciones comerciales.

Evidencias: [incorporación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [recorrido completo — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [aislamiento — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [revocación efectiva — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [sesión previa — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). El recorrido principal tiene 24 comprobaciones y 54 capturas; incorporación 6 comprobaciones/9 capturas; aislamiento 8/6; revocación 2 comprobaciones. Son operaciones reales con datos ficticios sobre DEMO, no respuestas HTTP simuladas.

Datos finales: tres empleados y relaciones; dos asociaciones personales; diez declaraciones inmutables (ocho aplicadas y dos pendientes), incluidos dos descansos. Se conservan originales, comprobantes, auditoría y el escenario para la revisión del propietario.

## Capturas actualizadas
[Sin jornada: sólo entrada — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)
[Jornada: descanso y salida horizontales — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)
[Descanso: sólo finalizar — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)

[Menú cerrado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [menú abierto — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [marcador publicado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Inspección visual realizada de los tres estados, menú abierto y marcador. El navegador validó también 320/768/1440 px, teclado, accesibilidad, controles táctiles y ausencia de desbordamiento.

## Incidencias operativas resueltas y límites
1. El primer sellado rechazó cuatro .gitignore bajo enlaces de almacenamiento persistente. Se corrigió únicamente labor_prepare.py: excepción exacta para esos placeholders en releases canónicas, destino compartido verificado y comparación del blob Git aún obligatoria. Código de la aplicación intacto. Siete pruebas Linux (contenido alterado, destino incorrecto, escape, symlink, archivo de código, inbox y caso válido) pasaron. En Windows pasaron las 28 pruebas operativas existentes; esos siete casos de symlinks se omitieron allí y se ejecutaron realmente en Linux. [Corrección y pruebas — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
2. El primer intento de la segunda activación terminó con error antes de mantenimiento y permaneció PREPARED. El controlador antiguo no conservó stderr: **la causa exacta no quedó determinada**. El diagnóstico posterior comprobó configuración, guardas, master FPM, manifiestos y cron íntegros. El reintento verificó explícitamente PREPARED/origen/sin mantenimiento, conservó todas las guardas y el monitor y concluyó normalmente. No hubo reversión ni corte adicional. [Estado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [diagnóstico — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
3. El observador acerca-demo-prepare.path quedó nuevamente activo; su servicio está inactivo. La aprobación ordinaria antigua conserva el contrato anterior y no puede aprobar esquema 80: una publicación futura requiere un nuevo preflight y autorización, nunca reutilizarla. [Restablecimiento — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Recuperación y conservación
La recuperación compatible es el **mismo SHA** con identidad personal habilitada y funciones laborales apagadas: `20261129t174136z-0f19259e386c-e77284`, sellada como origen de la segunda activación. Existe además la recuperación inicial preparada `20261129t174141z-0f19259e386c-33859b`. Los planes completados son evidencia; una futura operación requiere comprobar artefactos y sellar un plan vigente. **No usar 7b56174 como rollback general, migrate:rollback ni restauraciones automáticas** después de esta publicación.

Se conservaron originales, releases, shared, scripts, cron y recibos. El monitor y los navegadores propios quedaron cerrados. No se hicieron resets, borrado de evidencia, cambios de notificaciones, respaldos por release, reinicios compartidos, retirada de PostgreSQL 14, commits ni push por Codex. Los cambios locales ajenos y el worktree auxiliar se conservaron.

## Acceso privado, manual y pendientes
Accesos e instrucciones: `C:\Users\ing_e\Seguridad\ACERCA\checador-demo\fb6623a4eb80\REVISION_TELEFONO.html` y `LEEME.txt`, fuera del repositorio, con permisos privados. Incluyen usuarios ficticios, contraseña, enlaces de revisión y QR de placa. La invitación automatizada ya está consumida; no se presenta como vigente. Se explican las facultades temporales y su vencimiento.

[Manual del trabajador](manual/TRABAJADOR.md), [responsable](manual/RESPONSABLE.md), [procedimiento QR/NFC y guion de videos](manual/PRUEBAS_Y_VIDEOS.md).

Pendientes antes de considerar un piloto real: revisión física del propietario en teléfono/cámara/NFC y navegadores concretos; aviso jurídico definitivo y controles humanos de identidad; revisión de textos menores del portal que aún dicen que asistencia no está disponible y de vinculación que menciona sólo entrada/salida. La publicación funcional está validada; esos textos no alteran el motor y se dejan para un cambio de código expresamente revisado. Mejorar en una intervención posterior la captura sanitizada de rechazos previos a mantenimiento del controlador ordinario.

No implementados: 5.07 presencia/geocercas verificadas, 5.08 terminales, cálculos de horas, nómina, descuentos/tolerancias, clasificación remunerada del descanso ni resolución de incidencias. QR/NFC sólo abre una URL; no acredita presencia. No se autoriza producción por haber validado DEMO.
