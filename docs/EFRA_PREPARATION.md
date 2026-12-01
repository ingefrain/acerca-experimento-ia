# Preparación aditiva de efra.biz

> ARCHIVO HISTÓRICO — procedimiento retirado del código el 10 de noviembre de 2026.
> `sandbox:prepare-efra` ya no está disponible. No ejecutar los comandos de este
> documento ni utilizarlo como guía de despliegue. Se conserva el contenido siguiente
> únicamente como evidencia de la preparación original. La retirada no modifica
> planes, contratos, datos existentes ni las tablas de registro histórico.

## Ajuste comercial posterior: Agenda y Básico (10 de octubre de 2026)

La definición actual de `CommercialCatalogInitializer` es Agenda Esencial 1/$249,
Negocio 3/$349 y Superior 10/$599 MXN mensuales. Básico cuesta $399 e incluye
exactamente appointments (staff_count=1), loyalty (active_customers=500),
smart-links, microsite y leads. No incluye menu. Pro conserva $799 y todas sus
inclusiones, con diez profesionales; el inicializador sólo lo verifica.

Para actualizar efra.biz en una autorización posterior: preflight de usuario,
ruta, dominio, base y archivo externo; detener sus workers; respaldo restaurable;
publicar el commit aprobado y después, como efrabiz desde httpdocs:

```sh
/opt/plesk/php/8.2/bin/php artisan commercial:initialize-offers --confirm --packages
```

No hay migraciones nuevas. El comando actualiza sólo las definiciones anteriores
conocidas de Agenda y la composición de Básico, en una transacción. No modifica
suscripciones, snapshots, cargos, pagos ni sincroniza Mercado Pago. No ejecutar
seeders, enrich ni reutilizar la ejecución catalog ya registrada como mecanismo
de actualización: dicha ejecución se conserva como historial y no vuelve a aplicar
cambios. Los apartados siguientes describen la preparación inicial anterior.
Después verificar catálogo, históricos, cachés y marcador #047857 🌿; no desplegar
ni ejecutar este comando remoto sin autorización. Los fixtures locales de
SaasDemoSeeder utilizan las nuevas definiciones; no actualizan contratos demo ya
existentes. No hay oferta Agenda Ilimitada ni upgrades nuevos.
## Controles previos

El ejecutor exige CLI, usuario `efrabiz`, ruta real
`/var/www/vhosts/efra.biz/httpdocs`, URL `https://efra.biz`, conexión PostgreSQL
efectiva a `acerca_sandbox` en localhost y esquema `public`. Rechaza conexiones
alternativas y discrepancias entre configuración cacheada y variables presentes.
Reutiliza la autorización externa `/etc/acerca/efra-demo-authorized.json`, propiedad
de root y no modificable por el vhost. Conservar sus valores verificados y agregar
`allow_preparation: true` mediante administración autorizada. Para ejecutar exige
también `external_workers_quiesced: true`, únicamente después de detener realmente
los workers de este vhost. No basta con `APP_ENV`.

Antes de la publicación autorizada: respaldar PostgreSQL y archivos que cambiarán,
validar restaurabilidad, revisar migraciones pendientes y poner la aplicación en
mantenimiento. Conservar `.env`, `storage`, cargas públicas y permisos actuales.

## Paquete de archivos

Desde Windows, con el SHA aprobado y una ruta de artefactos fuera del repositorio:

```powershell
python tools/prepare_efra_package.py --commit SHA_APROBADO --output RUTA_ABSOLUTA.zip
php tools/verify_efra_package.php DIRECTORIO_EXTRAIDO SHA_APROBADO
```

El paquete contiene código comprometido, recursos y migraciones; excluye `.env`,
storage, bootstrap/cache, public/storage, vendor, respaldos y documentación local.
Incluye manifiesto de hashes por archivo y checksum del ZIP. No instala dependencias:
comparar composer.lock con el servidor y, si cambió, preparar vendor por separado
mediante el procedimiento aprobado antes de publicar.

Transferir posteriormente por SFTP/Plesk a una carpeta de staging independiente;
verificar checksum y manifiesto antes de copiar. Publicar únicamente los archivos
del manifiesto. No extraer encima de cargas de usuarios, no borrar archivos ausentes,
no utilizar `--delete` ni copiar permisos locales. Repetir la verificación del
manifiesto contra httpdocs después de copiar. Los archivos sobrantes de una versión
anterior requieren revisión explícita; no hay eliminación automática.

## Migraciones y catálogo

Después de publicar y confirmar otra vez la identidad del entorno:

```sh
php artisan migrate:status
php artisan migrate --force
php artisan sandbox:prepare-efra catalog --dry-run --actor=ID --base-date=YYYY-MM-DD
php artisan sandbox:prepare-efra catalog --execute --actor=ID --base-date=YYYY-MM-DD --confirm-plan=HASH_DEL_DRY_RUN
php artisan sandbox:prepare-efra enrich --dry-run --actor=ID --base-date=YYYY-MM-DD
php artisan sandbox:prepare-efra enrich --execute --actor=ID --base-date=YYYY-MM-DD --confirm-plan=HASH_DEL_DRY_RUN
```

Estos comandos son exclusivamente para una fase posterior autorizada. La inspección
previa identificó ocho migraciones: siete de Fidelización/catálogo y la cancelación
de Agenda. Laravel mantiene su orden por nombre; la lista efectiva deberá confirmarse
con migrate:status antes de ejecutar. Esta intervención no agrega migraciones.

Dry-run es lectura real; PostgreSQL usa una transacción READ ONLY. No simula escrituras
para revertirlas. Execute exige el hash del preview actual y bloqueos transaccionales;
un cambio concurrente, manual o un conflicto aborta. Repetir enrich con la misma
fecha inicial. Las ejecuciones se registran en las tablas sandbox existentes.

Catálogo: Pro pasa de $649 a $799 conservando sus seis servicios y Agenda con diez
profesionales. Básico se crea a $399 con Agenda tres y Fidelización 500, según la
definición local confirmada. El inicializador comercial existente completa niveles
y ofertas individuales. No se actualizan precios ni snapshots de contratos, cargos
o pagos históricos.

Enriquecimiento: conserva las 32 organizaciones; selecciona únicamente
demo-efra-cafe y demo-efra-restaurant registradas en el dataset original. Crea dos
contrataciones ficticias mediante BillingService y dos planes demo no comercializables
con los seis servicios de Pro y Fidelización 500. Por autorización expresa, marca
los contratos anteriores seleccionados como no vigentes, conservando sus condiciones
e importes. No genera cargos ni pagos. Añade ocho consumidores, 46 visitas, catorce
recompensas y cuatro reservas futuras (dos canceladas), con ciclos/esquemas históricos
y tokens públicos. Los teléfonos son deliberadamente inválidos y los correos usan
example.test. Reutiliza servicios operativos y EffectBarrier: no envía comunicaciones
ni crea jobs. Cualquier modificación no permitida provoca rollback.

El comando `sandbox:demo-reset` y su seguimiento de nuevas raíces fueron retirados
del código. Se conservan los datos existentes, los registros históricos y los
controles de preparación. No ejecutar los comandos de reconstrucción descritos
en documentos históricos. Esta retirada no elimina tablas ni modifica datos.

## Cierre y recuperación

Regenerar cachés de configuración, rutas y vistas; reanudar únicamente los workers
de efra.biz y quitar mantenimiento tras verificar salud y recorridos autorizados.
Comprobar el marcador efectivo en config y visualmente en el panel: `#0284C7 🐬`.
No modificarlo únicamente en el servidor.

Si catálogo/enrich falla, su transacción revierte la operación. Si falla una migración
o publicación, mantener mantenimiento, preservar evidencia y restaurar únicamente
el respaldo validado del entorno efra.biz conforme a autorización; no hacer rollback
general automático ni operaciones contra acerca.mx. SMTP, worker, Mercado Pago
sandbox y aceptación desde teléfono requieren verificación posterior. Las pruebas
locales cubren SQLite aislado; bloqueos y READ ONLY de PostgreSQL deben confirmarse
en la fase remota autorizada.
