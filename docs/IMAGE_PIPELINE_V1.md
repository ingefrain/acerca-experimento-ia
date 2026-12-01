# Image Pipeline V1 — implementación local y auditoría

Fecha: 26 de septiembre de 2026. Sin commit, push, deploy ni migraciones. Sin cambios de datos remotos. La única conexión remota fue una consulta de capacidades PHP CLI de efra.biz como efrabiz. No se accedió a acerca.mx ni a Mercado Pago remoto.

## A. Inventario de uploads previo al cambio

Se buscaron inputs file, UploadedFile, hasFile, file(), store(), putFile y rutas de imágenes en app y vistas.

| Uso | Recorrido previo | Validación previa | Disk / ruta | Conservaba original / procesamiento |
|---|---|---|---|---|
| Logo micrositio | Admin/MicrositeController store/update → SaveMicrositeRequest → MicrositeImageService | nullable, file, mimes jpg/jpeg/png/webp, max 2048 KiB | public: microsites/{id}/logo/{nombre generado} | Sí; store() directo, sin procesamiento |
| Portada micrositio | Mismo recorrido, campo cover | Igual | public: microsites/{id}/cover/{nombre generado} | Sí; sin procesamiento |
| Producto de menú | Admin/MenuItemController store/update → SaveMenuItemRequest → MenuItemImageService | nullable, file, mimes jpg/jpeg/png/webp, max 2048 KiB | public: menu-items/{id}/{nombre generado} | Sí; sin procesamiento |
| Branding de menú | No hay upload propio en SaveMenuRequest ni su formulario | No aplica | No aplica | Encabezado textual/estilos |
| Branding de organización, agenda, profesionales, Smart Links y otros | No se encontró otro endpoint/input de upload de imagen | No aplica | No aplica | No se añadieron nuevos campos |

Los archivos estáticos del sitio y URLs externas no son uploads. El menú sólo carga imágenes de productos.

## B. Procesador elegido y capacidades verificadas

GD nativo, sin Composer adicional. `ImageProcessor` centraliza validación, orientación, escala, codificación y persistencia; `ImageUploadService` centraliza la transacción/compensación. Los dos servicios anteriores quedan como adaptadores que indican campos y carpetas.

| Runtime consultado | JPEG/PNG/WebP GD | EXIF | Imagick | memory_limit | upload / post |
|---|---|---|---|---|---|
| Local C:/xampp/php/php.exe 8.2.12 | Sí | Sí | No requerido | 1024M | 100M / 100M |
| efra.biz /opt/plesk/php/8.2/bin/php 8.2.33, CLI | Sí | Sí | Disponible 3.8.1 | 128M | 2M / 8M |

Las pruebas del pipeline también se ejecutaron localmente con `-d memory_limit=128M`. Estos valores remotos son del CLI, no prueban los overrides de PHP-FPM del dominio. Antes de un futuro deploy debe verificarse GD/EXIF en el SAPI web y configurar, si corresponde, upload_max_filesize >=10M y post_max_size >20M (logo + portada + formulario; por ejemplo 24M), además del límite de cuerpo del servidor web. No se cambiaron esos valores.

## C. Política final

- JPEG, PNG o WebP; máximo 10 MiB (10240 KiB), anunciado como 10 MB.
- Inspección del contenido/MIME detectado y dimensiones; decodificación real obligatoria. No se confía en nombre, extensión ni MIME declarado por el navegador.
- Hasta 8000 px por lado y 16 millones de píxeles de entrada. Antes de decodificar se estima la memoria de buffers, rotación, destino, archivo y margen frente al memory_limit efectivo; puede rechazarse una imagen dentro del límite de píxeles si falta memoria.
- EXIF JPEG: orientaciones 1–8, incluidos espejos. Se elimina metadata del original al re-encodear.
- Lado mayor de salida <=2000 px, proporción conservada, sin ampliar. No hay recorte de archivo.
- Siempre WebP calidad 85, también para entradas WebP. Canal alfa preservado; no se añade un modo especial por fotografía/gráfico.
- UUID aleatorio, extensión .webp, sin nombres del usuario. Directorios permitidos explícitamente; sin segmentos libres ni traversal.
- Devuelve path, ancho, alto, bytes y MIME. La BD continúa guardando sólo el path existente.
- No se conserva el original en storage; el archivo temporal de upload pertenece al ciclo de vida normal de PHP.
- Política orientada a imágenes estáticas; no se promete conservar animación, perfiles ICC ni metadata EXIF.

## D–E. Micrositio: logo y portada

La UI muestra debajo de cada dropzone:

- Logo: **Recomendado: 600 × 600 px · imagen cuadrada**.
- Portada: **Recomendado: 620 × 210 px · imagen horizontal**.
- **Las imágenes se optimizan automáticamente al guardarlas.**

Son recomendaciones, no validaciones de tamaño exacto. Se actualizó la validación del navegador a 10 MB. El logo público usa object-fit:contain en 88×88; portada object-fit:cover en un contenedor máximo 620×210 (170 px de alto en móvil). El recorte visual de portada existente sigue intacto.

## F. Menú

Los productos usan el mismo servicio, sin rediseño. La vista pública muestra fotos cuadradas de 86×86 px y 72×72 en móvil, con object-fit:cover. Para una futura UX recomendar formato cuadrado y al menos 172×172 para cubrir el doble de resolución del máximo actual. Es una recomendación derivada de la vista, no un nuevo límite implementado. No existe upload separado de logo/portada del menú.

## G. Archivos antes/después

| Antes | Nuevas subidas |
|---|---|
| microsites/42/logo/{hash}.png | microsites/42/logo/{uuid}.webp |
| microsites/42/cover/{hash}.jpg | microsites/42/cover/{uuid}.webp |
| menu-items/17/{hash}.png | menu-items/17/{uuid}.webp |

Ejemplos de rutas, no IDs nuevos creados en la base local. Los originales históricos no se convierten masivamente: siguen funcionando hasta sustituirse/quitarse. PNG/JPEG/WebP antiguos dentro de la carpeta propietaria se eliminan al reemplazarlos si no tienen otras referencias.

`public/storage` local ya es una junction hacia `storage/app/public`, concordante con config/filesystems.php. No se recreó. Las vistas siguen usando asset('storage/'.$path); las pruebas de integración verifican path de BD, archivo WebP y URL pública. Las pruebas usan SQLite en memoria y Storage::fake, sin modificar datos reales de localhost. La revisión manual de uploads reales queda al usuario en http://localhost/acerca/site/public/admin/microsites.

## H. Reemplazo, eliminación y fallos

1. Se bloquea la fila existente dentro de una transacción; para altas se crea primero la fila dentro de esa misma transacción para disponer de ID.
2. Se procesan/guardan archivos nuevos y después se guarda la referencia en BD. Si falla almacenamiento/validación/BD, se revierte la transacción y se eliminan los nuevos archivos ya guardados. Un fallo en la segunda imagen también compensa la primera.
3. Después del commit se intenta borrar el anterior sólo si coincide exactamente con la carpeta de ese recurso y no existe referencia en microsites.logo_path, microsites.cover_path o menu_items.image_path, sin filtros de tenant.
4. Nunca se borra una ruta ajena, con traversal o un archivo compartido. Esto puede conservar un archivo histórico sin referencias cuando el último usuario era otro recurso: se prefiere preservarlo a borrar fuera de su carpeta. No hay recolector global en esta entrega.
5. Si falla la limpieza posterior al commit, la BD sigue apuntando a la imagen nueva y se registra una advertencia con path administrado, sin contenido. Si falla una eliminación compensatoria también se registra para revisión. No se simula atomicidad entre filesystem y BD: caída abrupta del proceso puede dejar un huérfano. No hay job automático de limpieza.
6. Los controladores actuales delegan toda su transacción de upload a este servicio. Una futura llamada dentro de una transacción externa que falle después de retornar requerirá compensación adicional de archivos nuevos; no debe asumirse que un rollback SQL elimina archivos.
7. Quitar imagen borra referencia y aplica las mismas reglas. Activar/desactivar productos no borra assets. No se agregaron endpoints de borrado global ni soft delete.
8. Futuro soft delete: conservar assets mientras sea posible restaurar; purge definitivo podría eliminarlos después de comprobar referencias y propiedad.

## I. Pruebas

Fixtures sintéticos generados por GD, sin imágenes de clientes. Cobertura: JPEG/PNG/WebP, 4000×3000→2000×1500 en los tres formatos, sin upscale, EXIF 2–8 con posición del color verificada, alfa, contenido inválido, falso MIME, extensión engañosa con contenido válido, archivo truncado, bytes excesivos, lado >8000, >16 MP, compensación DB, fallo de segundo upload, fallo de escritura, paths, integración de logo/portada/producto, reemplazo y eliminación, conservación de referencias compartidas. Tests JS cubren dropzone y límite.

Comandos de verificación:

```text
C:/xampp/php/php.exe -d memory_limit=128M artisan test --compact --filter="ImageProcessorTest|MicrositeBrandingTest|MenuTest|MercadoPagoTest|PrelaunchPlanCatalogTest|SaasBillingTest"
node --test tests/microsite-editor.test.cjs
```

La auditoría de facturación y sus pruebas utilizan fakes HTTP; no hubo llamadas a Mercado Pago remoto. Resultado final: **106 tests PHP, 955 aserciones, todos pasan**, con memory_limit=128M; **5 tests JavaScript, todos pasan**. Pint y git diff --check sin errores de formato.

## J–L. Billing y recomendación

Ver BILLING_GRACE_DAYS_AUDIT.md. Configuración y lógica comercial sin cambios.

## M. Base de datos y Sandbox V1.1

**Sin migraciones.** Sin modificación de catálogo, planes, trial ni grace. Sin evolución/deploy de Sandbox V1.1.

Archivos introducidos exclusivamente por V1.1 que se preservan:

- app/Sandbox/DemoBoundary.php
- app/Sandbox/DemoTracking.php
- app/Http/Middleware/TrackSandboxDemoRoots.php
- docs/SANDBOX_DEMO_V1_1.md

También contiene cambios V1.1, pero NO son archivos exclusivos que puedan retirarse completos: app/Providers/AppServiceProvider.php, routes/web.php, app/Sandbox/DemoBuilder.php, DemoGuard.php, DemoInventory.php, DemoReset.php y tests/Feature/SandboxDemoTest.php / SandboxDemoPostgresTest.php. No se tocaron en esta tarea. El estado inicial del repositorio estaba limpio, con HEAD `faf73b8 Datos prueba`; se preservó ese trabajo ya incorporado por el usuario.

## Archivos de esta entrega

Nuevos:

- app/Services/ImageProcessor.php
- app/Services/ImageUploadService.php
- tests/Feature/ImageProcessorTest.php
- docs/IMAGE_PIPELINE_V1.md
- docs/BILLING_GRACE_DAYS_AUDIT.md

Modificados:

- app/Http/Controllers/Admin/MicrositeController.php
- app/Http/Controllers/Admin/MenuItemController.php
- app/Http/Requests/SaveMicrositeRequest.php
- app/Http/Requests/SaveMenuItemRequest.php
- app/Services/MicrositeImageService.php
- app/Services/MenuItemImageService.php
- public/assets/admin/microsite-editor.js
- resources/views/admin/microsites/image-field.blade.php
- resources/views/admin/microsites/form.blade.php
- resources/views/admin/menus/item-form.blade.php
- tests/Feature/MicrositeBrandingTest.php
- tests/Feature/MenuTest.php
- tests/microsite-editor.test.cjs

No se incluyen vistas compiladas como cambio de producto.
