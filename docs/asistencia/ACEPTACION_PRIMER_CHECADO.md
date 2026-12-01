# Aceptación técnica del primer checado funcional

> Actualización posterior del 29-11-2026: [ampliación de descansos 5.06](AJUSTE_CHECADOR_DESCANSOS_506.md), migración 000019 y esquema 61→80. Las cifras, capturas, marcador y sellos de este informe son históricos; no validan el candidato ampliado. Usar el informe nuevo y el plan de publicación vigente.

29-11-2026 · Repositorio original: C:\xampp\htdocs\acerca\site. Preparación local y laboratorios sintéticos; **sin publicación en DEMO ni producción**. La aceptación comercial/jurídica y el piloto con personas reales siguen separados.

## Resultado funcional

Se preparó una instancia real de Laravel con SQLite privada, sesiones persistidas y CSRF activo. Constructora Horizonte tiene administrador laboral, residente limitado a Obra Norte, tres trabajadores ficticios, dos obras, cuatro puntos/placas, borrador de aviso, asociación comprobada, vinculaciones supervisadas, marcas y una incidencia pendiente.

El comando attendance:demo exige manifiesto explícito, rechaza acerca.mx/acerca_prod y no acepta acerca_dev. Su repetición conserva los registros y la evidencia. La renovación explícita de la invitación sólo sirve mientras el trabajador ficticio siga sin cuenta; no reemplaza una identidad ya activada. No genera pagos, correos ni notificaciones externas. Contraseña/APP_KEY de revisión y tokens están en el directorio temporal privado, fuera del repositorio y de las capturas.

Se corrigió un bloqueo demostrado por Edge: Referrer-Policy y la etiqueta HTML no-referrer producían Origin null en los POST nativos. Las páginas laboral.flow/labor.plate ahora usan same-origin; se conserva la comprobación exacta de Origin, CSRF, no-store y el rechazo cross-site. Identidad y perfil conservan su política no-referrer.

La guarda LaborRuntime permite local/testing y, mediante un interruptor adicional deshabilitado, sólo DEMO con URL HTTPS, modo demo y conexión acerca_sandbox/acerca_sandbox/5434 explícitas. acerca.mx y acerca_prod se rechazan incluso con entorno local. Ningún .env existente fue modificado.

Marcador local candidato: **#7C3AED 🧪**. No es el marcador publicado.

## Evidencias de navegador real

[Recorrido principal — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): 14 comprobaciones, con POST reales, tres contextos de navegador independientes y 39 capturas a 1440/390/320 px. Aviso guardado/publicado, recepción del titular, solicitud simple, autorización por residente, cookie Secure/HttpOnly/SameSite Strict y path organizacional, entrada, cierre personal, salida sin sesión personal, incidencia y consulta autenticada.

[Invitación y asociación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): cuenta ficticia activada; la invitación no abre automáticamente el expediente; administrador propone asociación comprobada; el titular acepta con su contraseña; invitación consumida no se reutiliza. Nueve capturas adicionales.

Las 48 capturas se encuentran en evidencias/aceptacion-live/. Ejemplos:

- [Checador móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Residente — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Salida sin sesión personal — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Expediente aceptado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

No hubo desbordamiento horizontal ni imágenes faltantes en los recorridos capturados. Acciones habituales tienen texto y objetivos táctiles visibles; estado de envío usa aria-live. No se declara una auditoría WCAG completa. La revisión visual muestra la relación laboral y el lugar antes de marcar; no hay confirmación por GET. Las colas pueden contener solicitudes anteriores todavía vigentes: el residente debe revisar persona/navegador y no aprobar por posición.

El servicio de control de navegador no respondió; se utilizó Edge headless con CDP local y perfiles exclusivos, contra Laravel en localhost. No se sustituyó fetch ni se fabricaron respuestas. Las pruebas anteriores de HTML exportado no se cuentan como estas interacciones.

## Pruebas

Los resultados definitivos y sus cifras están en evidencias/ACEPTACION_RESUMEN.json y ACEPTACION_REGRESION_GENERAL_FINAL.txt.

- Regresión general: **1393 pruebas, 13292 aserciones, dos omitidas**, en SQLite :memory:, sin transportes externos. Incluye autenticación, navegación, permisos, organizaciones, Billing y módulos existentes.
- Dos omisiones explícitas: enlace simbólico externo de MenuFileCleanupCommandTest (Windows no permitió crear el enlace); cuatro PDF autorizados de MenuPdfConversionTest no proporcionados. No se presentan como aprobadas.
- PostgreSQL **18.7** del VPS: 191 pruebas integradas/2475 aserciones; concurrencia A 8/132, B 10/201, 5.02 8/279 y primer checado 10/68. Total de esos grupos: **227 pruebas/3155 aserciones**. Rol mínimo, Unix socket privado, puerto 55447 en directorio propio, sin listener TCP; las pruebas se ejecutaron dentro de un namespace de red aislado.
- attendance:demo: idempotencia, alcance del residente, preservación de originales, rechazo de producción y renovación de invitación. LaborRuntime prueba habilitación exacta y rechazos.
- Ejecutor v2/extensión: **28 pruebas** de contratos, adaptador con efectos simulados, cachés PHP, monitor y estados. Primitiva DDL probada además en otro laboratorio PostgreSQL: **61→79 en 0,301 s**, rechazos por hash alterado/concurrencia/repetición y restauración de timeouts. No se ejecutó la orquestación contra servicios comerciales; sus artefactos reales se sellarán tras el SHA del propietario.

El primer pase general encontró el presupuesto visual anterior a DA-01B: la consulta adicional refresca la versión de credenciales. IntegralVisualScenarioTest ahora contabiliza explícitamente las dos lecturas de usuario (autenticación y refresco), y ajusta en una consulta los límites correspondientes. Conserva el resto de aserciones; no se desactivó el control de revocación. AdminNavigationTest mantiene comprobaciones de marcador interno y ausencia en páginas públicas/de cliente.

Durante la preparación del laboratorio se corrigieron omisiones de lang y .env.example en el paquete de pruebas, y permisos del socket del laboratorio nuevo. Esos intentos no son resultados aprobados. El candidato final se coteja por hashes y excluye los cambios pendientes de Telegram; no publica el checkout combinado.

## Ensayo de actualización y recuperación

[Ensayo 61→79 — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): esquema creado por 7b56174, datos ficticios, login/sesión de esa versión, 18 migraciones y nueva versión. DDL incremental: **0,686 s** en el laboratorio pequeño. No es una predicción de indisponibilidad de DEMO. Se conservaron payload de sesión y hash de contraseña durante las migraciones. Código anterior y candidato respondieron 200 sobre el esquema ampliado; también se abrió el listado anterior de miembros con una cuenta personal sin email.

[Prueba de revocación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): 7b56174 admite una sesión cuya credential_version ya fue revocada; el candidato la rechaza. Por ello **no se sella 7b56174 como rollback general después de habilitar DA-01B**. Propuesta: recuperación de la misma versión candidata probada con rutas laborales deshabilitadas y controles de identidad conservados. Antes de aceptar esa recuperación en un plan real deberá verificarse su artefacto/caché específico.

[Restauración sintética — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): dump de sólo public bajo rol SELECT mínimo, restaurado en otra base privada. Coinciden 103 tablas, 90 secuencias, 1347 restricciones, 11 triggers, 11 funciones y recuentos por tabla. Las tablas laborales estaban vacías en ese ensayo de upgrade; esta evidencia es de cobertura estructural/restauración, no de historia laboral real. No se usó Drive, age ni el servicio comercial; no era una prueba de cifrado ni de envío.

## Revisión local reproducible

Desde PowerShell, en C:\xampp\htdocs\acerca\site:

~~~powershell
python scripts/labor-review/review.py init
python scripts/labor-review/review.py inspect --manifest <ruta-absoluta-devuelta>
python scripts/labor-review/review.py serve --manifest <ruta-absoluta-devuelta>
~~~

Abrir http://localhost:8797/login?mode=username. inspect muestra sólo las credenciales ficticias privadas y los IDs/rutas del escenario. No pegarlas en chats ni documentos. Administrador: administrador.<id>; residente: residente.<id>; trabajador asociado: trabajador.<id>. El mismo password ficticio de ese manifiesto facilita la revisión; no es una credencial para DEMO real.

Rutas útiles, sustituyendo IDs del escenario: /laboral; /laboral/{org}/patronales/{employer}/privacidad; /laboral/{org}/solicitudes; /laboral/{org}/centros; /mi-espacio/expediente; /laboral/{org}/navegador; /a/{public_id}; /laboral/{org}/checar/{public_id}; /laboral/{org}/historial.

Abrir administrador/residente en perfiles o ventanas privadas independientes; el empleado permanece en su navegador al solicitar y finalizar vinculación. Cambiar de usuario cerrando su sesión entre ambos pasos pierde el estado de la solicitud de esa sesión; no es el recorrido recomendado.

~~~powershell
python scripts/labor-review/review.py provision --manifest <ruta>
python scripts/labor-review/review.py invite --manifest <ruta>
~~~

provision es idempotente. invite reemite sólo la invitación ficticia no consumida, de diez minutos; inspect permite consultar el nuevo enlace /incorporacion/{token}. Después de activarla, el administrador propone asociación en /admin/labor/employees/{employee}; el titular la acepta en su expediente. No confundir aceptación de invitación con aceptación de asociación.

Detener con Ctrl+C en la consola serve. Conserva SQLite, manifiesto y evidencias privadas para volver a iniciar; no borra datos. init crea otro laboratorio independiente, sin resetear el anterior. No usar artisan migrate sobre la base habitual. El router sólo escucha loopback y rechaza Host distinto de localhost:8797. Localhost permite probar cookies Secure en Edge; no acredita HTTPS, iOS o Android físicos.

## Antes de un piloto con personas reales

El propietario debe resolver: entidad responsable y finalidades del tratamiento; texto y versiones del aviso laboral; fundamento y alternativas para ubicación/teléfono personal; conservación diferenciada de marcas, coordenadas, accesos y respaldos; derechos de acceso/corrección/salida y bloqueos por controversia; responsables y facultades de revisión; valor y procedimiento de las manifestaciones de trabajador/empleador; horarios, pausas y reglas laborales aplicables; protocolo sin red/GPS/teléfono; custodia de equipos y respuesta a pérdidas; destinatarios y contenido de notificaciones; criterios de aceptación y soporte del piloto. No se fijan aquí plazos jurídicos ni reglas de cálculo.

Los avisos siguen ficticios. No se habilitó CPQ Concreto. Propuestas siguientes: 507_PROPUESTA_TECNICA_GEOCERCAS.md y 508_PROPUESTA_TECNICA_TERMINALES.md, sin implementación.

## Estado y siguiente paso

La revisión local es funcional y el código candidato está preparado por archivos/hashes. El procedimiento y el único texto posterior de autorización están en ../operacion/PUBLICACION_DEMO_CHECADOR.md. No hay SHA nuevo ni autorización de publicar. Se preservaron los cambios ajenos y el worktree auxiliar. El cierre operativo de los procesos temporales se registra en evidencias/ACEPTACION_CIERRE.json.
