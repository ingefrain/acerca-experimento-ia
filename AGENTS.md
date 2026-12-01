# ACERCA — entorno experimental independiente

Esta rama es un checkpoint local; no concede autorización operativa sobre sistemas reales.

## Límites obligatorios
- Trabajar exclusivamente en esta clonación y en ramas `experimento/*` o `checkpoint/experimento-ia-20261130`. No modificar master ni fusionar hacia master.
- No acceder ni intervenir acerca.mx, acerca.efra.biz, Plesk, otros checkouts, evaluaciones 8830/8831, bases comerciales, respaldos, pagos o notificaciones reales. No leer credenciales externas ni utilizar las rutas históricas de los informes.
- No hacer despliegues ni prepararlos. Las instrucciones de operación históricas no autorizan ejecutarlas.
- El propietario ejecuta git add, git commit y git push. Usar lista cerrada, hashes e índice verificado; nunca `git add .`, force-push o reset para descartar cambios.
- Sólo datos ficticios. `.experiment/` es privada y no se incorpora a Git. No copiar .env, bases, sesiones, claves, tokens o evidencias privadas.
- Instalar con los locks y los comandos de `docs/EXPERIMENTO_IA_CONTEXTO.md`. No usar `composer setup`, `composer dev`, seeders comerciales ni lanzadores históricos.
- Pruebas ordinarias exclusivamente SQLite `:memory:`; interfaz únicamente SQLite nueva de esta clonación, ligada por identidad al lanzador `scripts/experiment/`. Otro laboratorio requiere preparación y autorización propias.

## Convenciones permanentes
- Administración Desktop First; trabajador y checador Mobile First. CTA de cabecera, listados semánticos y paginación; modales compartidos `x-labor.dialog`, AJAX, avisos flotantes y complejidad progresiva. Conservar navegación móvil accesible.
- Usuarios como recorrido cotidiano; perfiles completos, ámbitos y vigencias. Grupos opcionales. No inferir facultades laborales de roles comerciales.
- Aislamiento por organización, validación del servidor, idempotencia y originales inmutables. Ausencia de botón no reemplaza autorización. Sin automatismos de marcaje, nómina ni ampliación tácita de permisos.
- No modificar migraciones históricas ni destruir evidencia con rollback. Las funciones diseñadas no se presentan como disponibles.
- Al cambiar código o recursos, actualizar `config/acerca.php` → `admin_build_marker` antes de que el propietario cierre el commit: combinación nueva de color y emoji, mismo diseño, sin acoplarla a Git. Checkpoint: `#4338CA 🧬`.
- Leer el contexto experimental y el Plan Maestro; sus entradas fechadas son historial, no autorizaciones nuevas. Mantener pruebas, manual y decisiones con cada incremento.
