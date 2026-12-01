# Contexto autosuficiente del experimento de Acerca

Fecha: 30 de noviembre de 2026, Ciudad de México. Rama de referencia: `checkpoint/experimento-ia-20261130`. Rama de trabajo de la otra IA: `experimento/otra-ia-20261130`.

## 1. Propósito y reglas de interpretación

Acerca es una plataforma SaaS multiempresa para presencia y operación comercial, con Control de Asistencia Laboral integrado. El experimento compara enfoques de desarrollo desde el mismo código validado, sin modificar el desarrollo habitual ni los sistemas publicados. Este documento y AGENTS.md fijan el alcance local; los informes históricos no son autorizaciones nuevas.

Base Git comprobada: master local y remoto `31dc175023d6ce4b535638fba525810ae59e524c`. El checkpoint agrega trabajo local que no está en ese commit. Su SHA definitivo sólo existirá cuando el propietario haga el commit; verificarlo con el manifiesto antes de compartirlo. Marcador de fuente del checkpoint: **#4338CA 🧬**.

## 2. Arquitectura

Monolito Laravel 12 / PHP >=8.2, Eloquent, Blade, CSS y JavaScript modular sin SPA obligatoria. Vite genera los recursos frontend; Composer y npm tienen archivos lock. PostgreSQL es el motor operativo documentado; SQLite se admite para laboratorios controlados. Este instalador usa exclusivamente una SQLite nueva y propia. No trae bases reales.

`app/`, `routes/`, `resources/views/`, `public/assets/` contienen negocio e interfaces. `app/Attendance/` concentra el dominio laboral, `app/Attendance/Security/` la resolución de fuentes/perfiles, `app/Identity/` identidad personal. Los controladores aplican autenticación, contexto organizacional, facultades y validación del servidor. `database/migrations/` conserva 94 migraciones; `tests/Feature`, `tests/Unit`, `tests/Concerns`, `tests/Support` reúnen pruebas y arneses. `docs/asistencia/` mantiene Plan Maestro, Registro de Decisiones, contratos, propuestas y manuales.

Una cuenta puede participar en varias organizaciones. Identidad personal, pertenencia comercial, relación laboral y facultades son conceptos distintos. Retirar una asignación laboral no retira otros accesos legítimos. Los cambios de autorización registran procedencia, vigencia e historial; nunca se amplían permisos por inferencia de un cargo comercial.

## 3. Estado real de los módulos

| Área | Estado incluido |
|---|---|
| Base SaaS | Autenticación, clientes, organizaciones, membresías, planes, suscripciones, contratación y módulos contratados. Código y pruebas existentes; no se ejecutan transacciones comerciales reales en el experimento. |
| Presencia y operación comercial | Micrositios, enlaces/QR, menús y PDF, Agenda, Fidelización, formularios, panel y asistentes comerciales existentes. La inclusión no acredita todos sus recorridos de extremo a extremo en este checkpoint. |
| Billing/Mercado Pago | Integración, notificaciones y conciliación presentes como fuente y pruebas simuladas. Desactivadas en el lanzador; sin credenciales, cobros, webhooks o cambios comerciales reales. |
| Perfil/identidad laboral | Portal personal, activación/recuperación, asociaciones y acceso personal, compatibilidad con administración y aislamiento por organización. |
| 5.02–5.09 | Patronales/empleados/relaciones, privacidad, vinculación, obras/puntos/placas, cuatro marcajes, geolocalización, terminales y horarios/descansos configurables. Implementados. |
| 5.10 | Motor técnico de jornadas y resultados versionados. No nómina ni sanciones. |
| 5.11 | Incidencias, aclaraciones y regularización con originales conservados. Implementado localmente. |
| Offline | Preparación finita, captura supervisada cifrada, recepción y conciliación explícita. No convierte automáticamente declaraciones offline en hechos admitidos. |
| Notificaciones | Fundamentos y Web Push simulado en pruebas; entrega real excluida. No se incorpora el notificador externo de Codex. |
| Refinamiento UX | Componentes compartidos, formularios, navegación, paginación, accesos por usuario y asistente de siete pasos para preparar una obra. Implementados. |
| Perfiles persistentes | Usuarios / Perfiles / Grupos opcionales, designación inicial, vigencias indefinidas permitidas, asignación/retirada masiva, impacto y procedencia. Implementación cerrada y validada en laboratorio; incluida aquí. |

La referencia documentada de DEMO es 31dc175 y 84 migraciones. No se consultaron ni modificaron DEMO o producción para este checkpoint. Las 94 migraciones y mejoras de esta rama **no están publicadas por esta tarea**. Tampoco se incorporan a las evaluaciones del propietario.

## 4. Decisiones que deben conservarse

Consultar `asistencia/REGISTRO_DECISIONES.md`, `asistencia/00_PLAN_MAESTRO.md`, el contrato de datos y los informes de cada fase. Las adendas posteriores corrigen el estado histórico de apartados anteriores.

- Planes, precios, suscripciones y facultades comerciales existentes no autorizan cambios comerciales automáticos. El entorno ficticio permite evaluar lo laboral sin contratar ni pagar.
- Horarios corresponde a 5.09: plantillas, asignaciones, excepciones y versiones automáticas. Glop usa descanso fijo; Grupo Talento flexible acumulativo. Ambas políticas comparten el modelo multiempresa.
- Jornada abierta conserva contexto hasta salida real, aunque cambie fecha u obra. La bolsa de descanso conserva su día operativo. Ante programación incierta, no inventar disponibilidad ni reasignar por proximidad.
- Los cuatro hechos son entrada, inicio de descanso, fin de descanso y salida. Permitir múltiples descansos; no fabricar retornos/salidas ni impedir hechos por horario previsto o bolsa agotada.
- Originales, recibos, comandos idempotentes, auditoría y declaraciones incompatibles se conservan. Ajustes y resoluciones no sobrescriben el pasado.
- Perfiles se asignan directamente a personas; grupos son opcionales. Responsable inicial recibe sólo las facultades expresamente confirmadas y delegables. Las versiones y fuentes individuales quedan en detalle avanzado.
- La revocación efectiva conserva fuentes independientes y acceso personal. Offline conserva firmas y snapshots de autorización, con vigencia finita propia.
- No se comparten bloqueos administrativos para serializar los checados personales. La corrección focalizada de geolocalización usa lectura compartida compatible; el registro de escalabilidad conserva límites y evaluaciones pendientes.

## 5. Pendientes, no funcionalidades disponibles

5.12/aceptación bilateral, 5.11B/permisos y compensación, 5.15/incorporación empresarial comercial completa, importación CSV masiva, ampliaciones del asistente, ciclo de vida completo de obras, persistencia global de paletas/modo oscuro, cartografía externa y entrega Web Push real requieren sus propuestas/autorizaciones. No hay cálculos definitivos de nómina, descuentos, sanciones ni clasificación remunerada de descansos. No habilitar CPQ Concreto por inferencia de archivos o catálogos presentes.

Las propuestas y mockups pertinentes se conservan para continuidad conceptual. Una pantalla HTML de diseño no acredita un servicio implementado. Ver `asistencia/PROPUESTA_IMPORTACION_TRABAJADORES_CSV.md`, `asistencia/PROMPT_512_POSTERIOR.md` y el Plan Maestro.

## 6. Convenciones de interfaz

Administración Desktop First; checador y portal del trabajador Mobile First. CTA en cabecera, listados semánticos/paginación, modales compartidos, AJAX con estado de envío y reintento idempotente, avisos flotantes y confirmaciones explícitas. Evitar exponer IDs, publicaciones/versiones o arquitectura en el recorrido normal. Mantener teclado, Escape, retorno del foco, etiquetas y navegación táctil.

El checador muestra sólo acciones válidas según estado del servidor. Dos botones en fila horizontal a 320 y 390 px, menú móvil de hamburguesa cerrado por defecto y prioridad del estado/acciones. La incertidumbre de red conserva el comando; no crear otro hasta recuperar/reintentar el mismo.

Referencias: `asistencia/CONVENCIONES_UX_ADMINISTRATIVA.md`, manual, galería de perfiles y nueva galería `experimento/GALERIA.html`.

## 7. Instalación independiente reproducible

Requisitos: Git, PHP 8.2+ con extensiones exigidas por Composer (incluidos PDO SQLite, mbstring, openssl y soporte gráfico del proyecto), Composer 2, Node compatible con el lock de Vite (validado con Node 26.13.1), npm, Python 3.10+ y PowerShell 7 para los wrappers. No instalar servicios compartidos. Para PDFs avanzados pueden requerirse herramientas nativas adicionales; no se certifican esos recorridos con este lanzador.

Desde una clonación nueva en la rama experimental, nunca un worktree o checkout existente:

```powershell
composer install --no-interaction --prefer-dist --no-scripts --no-plugins
npm ci --ignore-scripts
npm run build
php scripts/experiment/init.php
./scripts/experiment/Start.ps1
```

Abrir `http://localhost:8894/evaluacion-local`. Usuario inicial y contraseña aleatoria se guardan sólo en `.experiment/ACCESOS_PRIVADOS.txt`; no pegarlos en chats ni Git. El operador es ficticio y exclusivo de esa instalación. No se carga `.env`; el lanzador rechaza uno existente. No usar `composer setup`, `composer dev`, `artisan serve` sin el router, los scripts históricos de PostgreSQL ni seeders comerciales.

El lanzador verifica clonación independiente y rama, manifiesto/identidad de la base, ruta privada, puerto 8894, loopback, configuración propia y ausencia de overrides externos. Crea 94 migraciones sólo si no existe la base; al repetir conserva datos y verifica estado. Ante inicialización parcial detiene el proceso: no borra ni reinicia silenciosamente. Sin scheduler/workers, mail real, Telegram, Web Push real, pagos ni API externas; solicitudes HTTP no simuladas se rechazan. Estos controles no sustituyen un sandbox del sistema operativo: la otra IA debe respetar AGENTS y no ejecutar herramientas externas contra servicios reales.

Para Linux/macOS, tras instalar e inicializar, iniciar `php -S 127.0.0.1:8894 -t public scripts/experiment/router.php`. Los wrappers PowerShell se validaron en Windows; otros sistemas requieren su comprobación local. Para comenzar otra evaluación usar otra clonación y un procedimiento expresamente adaptado, no borrar una base existente ni compartir el puerto simultáneamente.

## 8. Aprovisionamiento ficticio y recorrido

1. Ingresar como operador inicial a Evaluación local.
2. Crear **Glop Ficticia** (código GLOP), habilitar evaluación y confirmar la designación explícita de un responsable nuevo. Crear por separado **Grupo Talento Ficticio** (TALENTO) con otro responsable.
3. Cerrar sesión e ingresar con cada responsable; revisar Usuarios, Perfiles y Grupos opcionales. No usar el operador interno como sustituto del responsable laboral.
4. Preparar una obra con el asistente: entidad patronal/contexto, obra/centro, puntos/placas, ubicación y horario según pasos y facultades reales. Usar nombres, domicilios y personas ficticias.
5. Crear horario general: Glop con descanso fijo 14:00–16:00; Talento con 60 minutos flexibles diarios. Asignar por relación; no es obligatorio para incorporar al trabajador. Consultar manual de 5.09.
6. Incorporar trabajadores ficticios, aviso de privacidad y vinculación supervisada según el manual; comprobar entrada, descanso, regreso, salida, repetición, comprobante e historial.
7. Probar aislamiento con la cuenta de la otra empresa y retirada de un perfil, manteniendo fuentes legítimas independientes. Probar offline sólo con preparación ficticia y vigencia finita; no confundir recepción con admisión.

En esta clonación de validación se crean dos empresas ficticias mediante HTTP/navegador. Sus datos privados no se incluyen en Git: la clonación del hijo empieza únicamente con su propio operador. Los manuales en `asistencia/manual/` explican los procedimientos y guiones tutoriales. Los pasos posteriores al recorrido de navegador documentado se cubren por pruebas automatizadas según el informe, no se presentan todos como ejecutados manualmente en esta sesión.

## 9. Pruebas y evidencia

```powershell
./scripts/experiment/Test.ps1
python -X utf8 scripts/experiment/scan-secrets.py --output .experiment/tree-scan.json
python -X utf8 scripts/experiment/scan-secrets.py --history --output .experiment/history-scan.json
```

El wrapper usa SQLite `:memory:`, clave efímera y bloqueo de HTTP externo; no toca la SQLite de interfaz. Incluye perfiles/procedencia/límites/offline/actualización, motor laboral, privacidad, horarios, geolocalización, terminales, incidencias, formularios, navegación, aislamiento SaaS y asistentes. El scanner informa ubicaciones y fingerprints, nunca valores candidatos; sus coincidencias requieren clasificación humana, no son todas secretos.

Resultado consolidado: **499 pruebas, 4.870 aserciones**, correctas, 3 min 6,798 s. Se ejecutó instalación limpia, compilación y migración nueva a 94. El informe `EXPERIMENTO_IA_VALIDACION.md` distingue los ensayos anteriores de PostgreSQL 18.7 y la validación actual. No se repitieron pruebas PostgreSQL ni se conectó infraestructura existente. Las garantías de concurrencia PostgreSQL se apoyan en el código idéntico y la evidencia previa, no en SQLite.

## 10. Comparación del experimento

Ambas IAs parten del **mismo SHA final verificado** y locks. Registrar por tarea: objetivo, archivos cambiados, decisiones, migraciones nuevas, tests repetibles y resultados, capturas a 320/390/768/1440, limitaciones y tiempo empleado. Comparar funcionalidad, aislamiento, idempotencia, regresiones, accesibilidad y claridad; no sólo apariencia o cantidad de código.

Cada propuesta se mantiene en su rama. No fusionar automáticamente ni conceder acceso remoto. Un eventual traslado al desarrollo habitual necesita revisión por archivo/ancestro común, pruebas y autorización aparte. No copiar vendor/node_modules, bases, .env o evidencias privadas para comparar.

## 11. Publicación de la rama, no de la aplicación

Sólo el propietario ejecuta `scripts/experiment/owner-publish.ps1 -ManifestSha256 <sello-entregado>`. Comprueba rama, commit raíz sin padres, árbol completo, índice vacío o exactamente aprobado, hashes, privacidad GitHub, repositorio vacío (o el mismo checkpoint), ausencia de webhooks/workflows y destino exacto. Usa lista cerrada y `git --no-pager`; una interrupción reanuda sin repetir add si el índice está completo, sin repetir commit si ya existe y sin repetir push si el remoto coincide. Nunca force-push ni merge.

El propietario proporcionó el repositorio independiente **ingefrain/acerca-experimento-ia**, que debe permanecer privado. Se encontró un identificador personal real en un informe del historial original. Se saneó la documentación y se preparó un repositorio nuevo **sin padres históricos**: ninguna rama o commit de acerca se incluye. La base original es referencia de procedencia, no padre del checkpoint. El historial original queda preservado fuera del paquete y no se modificó master. Publicar una rama huérfana dentro del repositorio original no habría evitado que un colaborador accediera a su master; por eso se separó también el repositorio.

Se verifica privacidad, ausencia de refs, cero webhooks y cero workflows del nuevo repositorio; el script los vuelve a verificar antes del push. No existe configuración Plesk en el paquete ni se preparó despliegue. Las integraciones externas futuras deben revisarse separadamente.

Tras el push, compartir el SHA de 40 caracteres. El hijo necesita permiso de lectura al repositorio privado; no compartir tokens. Comandos:

```powershell
git clone --single-branch --branch checkpoint/experimento-ia-20261130 https://github.com/ingefrain/acerca-experimento-ia.git acerca-experimento
Set-Location acerca-experimento
git rev-parse HEAD
# Comparar exactamente con el SHA entregado por el propietario.
git switch -c experimento/otra-ia-20261130
git config push.default nothing
git config remote.origin.push refs/heads/experimento/otra-ia-20261130:refs/heads/experimento/otra-ia-20261130
```

No ejecutar un push todavía ni escribir en master. La configuración de Git es una guarda local, no una protección de servidor. La rama comienza en un commit raíz limpio. No trae el historial original ni se han reescrito sus commits. La revisión de secretos y sus límites están en el informe de validación.
