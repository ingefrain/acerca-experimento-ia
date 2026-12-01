# AT-OFF-02 — Conciliación comprensible y recuperación local

29/11/2026 · **Implementación local, sin publicación preparada.** Repositorio original; HEAD permanece `31dc175023d6ce4b535638fba525810ae59e524c`. Marcador local **#0D9488 🔔**. DEMO conserva su último estado documentado (esquema 84 / #0891B2 🧭); no se consultó ni intervino remotamente.

## Qué cambió

La revisión presenta trabajador, fecha operativa, entrada/salida, intervalos de descanso, duración declarada y estado pendiente. Agrupa hechos hasta una salida real, por relación; las secuencias incompletas o con incertidumbre se separan para atención individual. Las horas se formatean en español con la zona histórica de la declaración. Una entrada nueva resuelve su propio contexto previsto; una jornada abierta conserva el anterior.

No se inventan extremos. La duración entre entrada y salida se rotula **declarada**; no es tiempo reconocido. Los intervalos cerrados de descanso son declarados/registrados, y el antes/después muestra el **resultado calculado** existente. Los conjuntos incompletos muestran «No definitiva». No se añade una estimación si no hay base confiable. UUID, hashes, ISO y JSON sólo se consultan al abrir evidencia avanzada.

La selección explica cuántos conjuntos se revisarán y cuántos hechos se incorporarán. Vista previa y confirmación expresa siguen separadas. Se comprueba otra vez el token vigente en backend; las facultades de captura, propuesta, resolución y corrección operativa siguen independientes. La admisión reutiliza 5.11 y no cambia automáticamente el estado del checador. Un residente ordinario no resuelve por capturar. La corrección individual se abre en la incidencia existente. Originales y algoritmos históricos no se editan.

Se conserva el límite del backend: hasta diez relaciones por revisión y ocho declaraciones por relación. Las propuestas se preparan por relación aunque se hayan seleccionado varios conjuntos coherentes de esa misma relación; la confirmación muestra el número efectivo de propuestas/hechos. Si exceden los límites, se divide la revisión; no se oculta evidencia ni se amplía el límite silenciosamente. La bandeja conserva el máximo existente de 200 declaraciones: la paginación de grandes históricos queda pendiente antes de operación masiva.

## Sincronización y avisos locales

La aplicación intenta recuperar al abrir, volver a primer plano o recuperar red, con control de concurrencia y espera mínima entre intentos. Comprueba sesión, autorización, preparación y respuestas reales; red disponible no significa servidor disponible. Mantiene acción manual, contador visible y acuses individuales. Diferencia sincronizando, pendientes locales, recibido pendiente de revisión, completado, error y necesidad de autenticación.

Un servidor que responde 503 no se presenta como disponible. La preparación informa proximidad de vencimiento (30 minutos) y vencimiento/incertidumbre según el reloj verificado. Estos mensajes locales no son Push y no necesitan permiso de notificaciones. Logout, denegación de avisos, caducidad y error de red no borran IndexedDB. Una respuesta desconocida conserva los comandos y lotes originales para reintentar.

El shell `acerca-labor-offline-shell-4` permanece limitado a `/laboral-offline/`. Sólo cachea sus recursos públicos enumerados; no API, login, administración, pagos o expedientes. La actualización espera confirmación y una operación terminada, conserva IndexedDB y exige revalidar al recargar. No limpia cachés ajenas ni históricos por rutina. Manifest mínimo añadido; instalación completa e iconos de aplicación quedan por certificar.

## Validación

- SQLite memoria: regresión inicial **237 pruebas / 1.772 aserciones**. Complementos finales en el registro de pruebas adjunto.
- PostgreSQL **18.6 local desechable**: **237 pruebas / 1.390 aserciones**, más **5 carreras / 44 aserciones** del motor offline; no es certificación de 18.7 exacto.
- Migración 90→91 preserva originales, autorizaciones, comandos y streams, en ambos motores. La nueva migración pertenece a los fundamentos de avisos; no cambia el protocolo ni las tablas offline.
- Navegador Edge real contra Laravel y SQLite memoria: 52 capturas a 320/390/768/1440 px; sin desbordamiento horizontal. Selección y cancelación por teclado, dos conjuntos/seis hechos admitidos expresamente, discrepancia incompleta separada, rechazo de permiso de notificaciones, captura real offline, recarga desde SW, reconexión, recuperación al reabrir, 503, logout y revocación de suscripción.
- Se compararon UUID y digest antes/después de recarga, reconexión, error y logout. El caché contiene sólo el shell permitido. La activación explícita del SW nuevo y su recarga conservaron tres acuses/UUID/digests en el navegador del laboratorio; esto no acredita una jornada física en un teléfono.

Evidencia: [resultados y capturas — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), `sqlite-regression.txt`, `postgres-focused.txt`, `postgres-notify.txt`, `sqlite-final-focused.txt` y [galería](GALERIA_UX.html). Los arneses están en `scripts/notify-review/` y `tests/Support/run-notify-postgres.php`. Sólo generan datos ficticios y laboratorios nuevos; no leen credenciales productivas.

## Aceptación física pendiente

| Caso en Android e iOS | Observación que debe registrar el propietario |
|---|---|
| Jornada preparada, teléfono abierto sin red durante varias horas | Captura, batería, contador, expiración y recuperación real |
| Bloquear y volver sin matar navegador | Si conserva reloj/estado o exige revalidar; no asumir continuidad |
| Cerrar pestaña, reiniciar teléfono o matar navegador sin red | Nuevas capturas bloqueadas por vigencia incierta; cola previa conservada y contingencia manual viable |
| Batería agotada a mitad de jornada | ¿La necesidad de reconectar resulta demasiado restrictiva? Medir interrupción y disponibilidad de contingencia |
| Avance/retroceso de reloj o cambio de zona | Guardas rechazan incertidumbre; originales previos permanecen |
| Recarga/actualización con pendientes | No pierde declaraciones; requiere conexión para revalidar |
| Vencimiento, revocación y cambio de titular | No reactivar por inferencia; recuperación con facultad actual separada |
| Servidor inaccesible con Wi-Fi activo | No anunciar éxito; conservar el mismo lote y reintentar |
| Almacenamiento lleno/desalojado o teléfono perdido | No prometer recuperación de una única copia local borrada |

**Límite vigente:** tras recarga/reinicio sin conexión se bloquean nuevas declaraciones hasta revalidar online. Esta restricción está preservada deliberadamente; una prueba física debe decidir si necesita otro diseño aprobado de vigencia/reloj. No se amplió autorización offline.

## Documentación y siguiente incremento

[Manual actualizado](manual/CONCILIACION_AVISOS.md), [guiones](manual/TUTORIALES_CONCILIACION_AVISOS.md), [fundamentos Web Push](AT_NOT_01_WEB_PUSH.md). 5.12 sigue sin implementación; su único prompt posterior está en [PROMPT_512_POSTERIOR.md](PROMPT_512_POSTERIOR.md). Sin paquetes, commits, push, despliegues, nuevas dependencias ni cambios en notificaciones productivas/Telegram/respaldos.

## Registro final de validación

[Tabla de ejecuciones, hallazgos corregidos y reproducción — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). SQLite focalizada final: 92 pruebas / 1.145 aserciones; PG de avisos: 26 / 123 y cuatro carreras / 32, además de la regresión inicial. Las ejecuciones se solapan. Se verificó una activación real del shell 4 con tres acuses conservados; la aceptación física sigue pendiente. Índice Git vacío y SHA original conservado.
