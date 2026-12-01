# Validación del checkpoint experimental

30/11/2026 · Sólo clonación independiente. Destino confirmado por el propietario: **ingefrain/acerca-experimento-ia**, privado y vacío. Rama `checkpoint/experimento-ia-20261130`, sin commit todavía. Marcador local **#4338CA 🧬**.

## Comprobaciones ejecutadas en esta consolidación

| Comprobación | Resultado |
|---|---|
| Referencia original | HEAD local y master remoto: 31dc175023d6ce4b535638fba525810ae59e524c. |
| Conciliación | Por archivo y hashes de ancestros; refinamiento sobre base documentada y delta cerrado del laboratorio de perfiles. Cero conflictos pendientes. |
| Dependencias | Instalación nueva de 115 paquetes Composer desde lock, sin scripts/plugins; npm ci con 92 paquetes añadidos, 99 auditados, cero vulnerabilidades informadas por npm. No se realizó una auditoría general de vulnerabilidades de Composer. |
| Frontend | npm run build correcto: 61 módulos, 44,47 s; recursos de PDF/Sortable reconstruidos. Dependencias y compilados excluidos del paquete. |
| Instalación | SQLite nueva en .experiment, 94 migraciones, operador ficticio nuevo. Repetición del init conserva datos y no migra ni siembra nuevamente. |
| Regresión funcional | **499 pruebas / 4.870 aserciones**, todas correctas, 3:06,798, PHP 8.2.12 / PHPUnit 11.5.56. |
| Integridad del publicador | **12 pruebas unitarias**, correctas: sello, rutas, modos, índice vacío/completo/ajeno, cambios de bytes, normalización CRLF, extras, destino erróneo y ramas preexistentes. Sin ejecutar add, commit o push. |
| Guardas del lanzador | Cuatro casos: rama experimental aceptada; master, .env preexistente y override PostgreSQL rechazados. |
| Navegador real | Edge headless en perfil propio: login, dos empresas ficticias, designación inicial explícita, login de responsable, asistencia, Usuarios/Perfiles/Grupos, logout y denegación cruzada. Siete capturas a 320, 390 y 1440 px; cero excepciones JS y sin overflow horizontal en esas pantallas. |
| Fuentes preservadas | SHA-256 de 1.139 archivos operativos del original, 1.179 del refinado y 1.194 del laboratorio: cero cambios. Original conserva HEAD y estado 54 modificados / 155 entradas untracked. |
| Nuevo repositorio | Privado, sin refs, cero webhooks de repositorio y cero workflows. Sólo consultas API/Git; no creación de commits, pushes ni cambios de configuración remota. |

La primera regresión encontró tres fallos de paginación por dos plantillas propias omitidas al filtrar vendor, y una prueba histórica 90→91 que aplicaba también migraciones posteriores. Se recuperaron las plantillas idénticas entre refinamiento y laboratorio y se acotó esa prueba a su migración. No se redujeron las aserciones de seguridad. La segunda ejecución completa pasó.

El primer recorrido de navegador agotó su espera de carga y dejó únicamente la primera empresa ficticia. Se conservó esa fila, se reanudó su incorporación y se repitió el recorrido con mayor espera y solicitudes HTTPS externas bloqueadas. No se reseteó la base. La prueba final terminó correctamente; no acredita entrega externa ni funcionamiento sin conexión de toda la aplicación.

## Privacidad e historial

El análisis inicial examinó 3.826 blobs históricos (189 detectados como binarios) y el árbol conciliado. Patrones: claves privadas, tokens GitHub/AWS/Telegram, secretos en asignaciones/env, contraseñas literales y URLs con usuario/contraseña. Las coincidencias se clasificaron: casts `hashed`, traducciones, variables de JavaScript/Python y fixtures sintéticos. No se identificaron credenciales reales con esos patrones.

La revisión adicional de identificadores de correo detectó **un destinatario personal real en un informe histórico**. No se reproduce aquí. Se sanearon cinco documentos y se separó también el repositorio: el checkpoint tendrá un **commit raíz, sin padres**, en acerca-experimento-ia. No se publicará el historial de acerca; la copia de inspección permanece privada fuera de site. Los commits, ramas y datos originales se preservaron. No se afirma que retirar un archivo del árbol retire sus versiones históricas.

El scanner es heurístico; no demuestra ausencia matemática de toda información sensible. Los binarios heredados relevantes eran recursos de marca, no bases ni respaldos. Las capturas distribuidas son ficticias. Los archivos de aceptación, contraseñas aleatorias, manifiestos privados, sesiones, SQLite, perfil del navegador, inventarios de máquina y resultados crudos permanecen fuera del árbol publicable o en directorios ignorados. Los permisos al repositorio nuevo se conceden por el propietario; no compartir tokens. Los metadatos del futuro autor Git se determinan cuando el propietario hace el commit.

## Evidencia anterior que no se repitió

El laboratorio cerrado de perfiles documenta: SQLite 325/3.147; focalizada SQLite 55/507; PostgreSQL 18.7 39/229 de aceptación, 279/2.292 de regresión y 7/924 de concurrencia. Se conservan informe, matriz P01–P60, manual y 75 capturas ficticias. Son resultados **anteriores**, no ejecuciones de esta consolidación. El código de seguridad/concurrencia se incorporó por hashes de ese laboratorio.

SQLite no demuestra locks ni rendimiento de PostgreSQL. En este checkpoint no se repitió PostgreSQL ni se abrieron bases actuales. El límite de propagación ensayado anteriormente fue 200 usuarios y 10.000 fuentes afectadas, con 9.800 dependencias históricas; no equivale a 10.000 nuevas proyecciones. Consultar el registro de escalabilidad.

## Pendientes y límites

- El propietario debe ejecutar el script cerrado de publicación y entregar el SHA final. Commit, push y verificación del SHA remoto definitivo permanecen pendientes hasta esa acción.
- Conceder al hijo acceso al nuevo repositorio privado; clonar la rama y contrastar el SHA antes de crear su rama experimental.
- Repetir instalación en el equipo del hijo. Se validó Windows; los comandos PHP portables no equivalen a una prueba en Linux/macOS.
- PostgreSQL nuevo propio, carreras y matriz completa de otros módulos fuera del filtro no se ejecutaron en este checkpoint. No se conecta un laboratorio histórico por inferencia.
- PDF con herramientas nativas, teléfonos físicos QR/NFC, lector de pantalla humano, Web Push real, correos/pagos y entregas externas no se certifican con estas comprobaciones.
- No se ejecutaron resets, despliegues, publicaciones de aplicación, cambios de infraestructura, migraciones comerciales ni notificaciones reales. Evaluaciones 8830/8831, acerca_dev, worktree auxiliar, DEMO y producción no se intervinieron.

[Contexto e instalación](EXPERIMENTO_IA_CONTEXTO.md) · [Conciliación](EXPERIMENTO_IA_CONCILIACION.md) · [Exclusiones](EXPERIMENTO_IA_EXCLUSIONES.md) · [Galería nueva](experimento/GALERIA.html).
