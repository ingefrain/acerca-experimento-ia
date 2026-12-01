# Micrositios UX V2

## A. Auditoría

Los colores sólo admitían texto hex. Logo/portada usaban inputs básicos, aunque el servicio ya permitía reemplazar y quitar imágenes guardadas. Los enlaces mostraban un campo icon libre y dos acciones para el mismo is_active: switch y toggle. El botón Desactivar no tenía otra semántica. MicrositeLink no usa SoftDeletes ni tiene deleted_at; no hay ruta de eliminación suave.

SaveMicrositeLinkRequest acepta icon como string nullable hasta 255, pero la vista pública lo ignora. Los ocho tipos válidos son url, whatsapp, instagram, facebook, maps, reviews, menu y appointment. La vista pública ya dibuja SVG por tipo; url usa su icono de enlace. No se añadieron tipos ni se modificó esa vista.

## B. Archivos

- resources/views/admin/microsites/form.blade.php
- resources/views/admin/microsites/show.blade.php
- resources/views/admin/microsites/editor-assets.blade.php (nuevo)
- resources/views/admin/microsites/color-field.blade.php (nuevo)
- resources/views/admin/microsites/image-field.blade.php (nuevo)
- resources/views/admin/microsites/link-icon.blade.php (nuevo)
- public/assets/admin/microsite-editor.css (nuevo)
- public/assets/admin/microsite-editor.js (nuevo)
- tests/Feature/MicrositeBrandingTest.php
- tests/Feature/IntegralVisualScenarioTest.php
- tests/Fixtures/IntegralVisualScenario.php
- tests/microsite-editor.test.cjs (nuevo)
- scripts/billing_visual_preview.py
- docs/MICROSITES_UX_V2.md (nuevo)

Se conservó el trabajo anterior del checkout. No se modificaron controllers, requests, modelos, rutas, políticas ni la vista pública. El fixture corrige un tipo custom no válido a menu y añade dos pantallas de Micrositios, total 50.

## C. Colores

Input color + hexadecimal sincronizados en ambos sentidos. La validación acepta vacío (valor predeterminado) o # y seis dígitos hex, con error visible y validación nativa. Una muestra por color permite verlos juntos. Se conservan nombres de campos, valores previos del formulario y almacenamiento actual. Principal identifica el encabezado; secundario lo complementa.

## D. Uploads

Zona clicable, accesible mediante teclado y arrastrar/soltar; un archivo por zona. Formatos y tamaño visibles. Preview local con URL de objeto, que se libera al reemplazar/quitar. Se puede volver a elegir para reemplazar y descartar el archivo nuevo antes de guardar. Las imágenes guardadas siguen visibles con opción conservar/quitar al guardar. Elegir un reemplazo desmarca quitar; marcar quitar descarta un reemplazo pendiente. Errores de tipo, peso o lectura aparecen junto al control. El servidor mantiene la validación definitiva.

Los parciales y controladores JS por data-atributos permiten extraer este patrón para Menú después; Menú no fue modificado.

## E. Imágenes: política real y futura

Activo: JPG/JPEG, PNG y WebP, máximo 2 MB por archivo, preview y operaciones existentes de almacenamiento/reemplazo/eliminación de imágenes.

NO implementado: conversión a WebP, redimensionado, compresión ni eliminación de metadatos. Actualmente se guarda el archivo original. La UI comunica que optimización automática y 2000 px en el lado largo pertenecen a una próxima fase. No se impone ese límite de dimensiones todavía.

Siguiente fase propuesta: decodificación segura, orientación, límite de píxeles de entrada, escalado sin ampliar a máximo 2000 px, tratamiento de transparencia, codificación WebP y persistencia mediante MicrositeImageService con su gestión de errores. Definir política de metadatos y animaciones y probar archivos corruptos antes de habilitarla.

## F. Iconos

Se eliminó el input técnico de icon. Tipo muestra etiquetas legibles e icono automático usando el mismo parcial SVG público. Al cambiar tipo se sugiere etiqueta sólo si está vacía, nunca sobrescribiendo un nombre elegido. Iconos históricos guardados se conservan; el formulario no los envía ni borra. No se añadió un dropdown de iconos personalizados porque la vista pública no usa overrides y cambiarla está fuera del alcance.

## G. Activo, inactivo y eliminado

Activo: el enlace aparece dentro del micrositio público si éste está disponible. Inactivo: se conserva y no se muestra. El switch del formulario, aplicado al guardar, es el único mecanismo visible. Se quitó el botón redundante; su ruta existente se conserva por compatibilidad.

Posición sustituye la etiqueta Orden; números menores aparecen primero. No se cambió el desempate ni el rango permitido. La gestión de enlaces conserva su pantalla de detalle; la edición general enlaza hacia ella.

Eliminado: no disponible en esta entrega. No se presenta una acción que pudiera ejecutar un borrado duro.

## H. Soft delete

No existe actualmente. Propuesta futura: migración nullable deleted_at en microsite_links, trait SoftDeletes, acción DELETE autorizada y limitada al micrositio/tenant, confirmación explícita y pruebas de exclusión tanto en listado administrativo como público. Definir después restauración autorizada y comportamiento de orden. Requiere evaluar relaciones y consultas directas; no se creó ni ejecutó la migración.

## I. Validación

- PHPUnit: 38 tests exitosos, 0 fallidos, 644 aserciones. Microsite, MicrositeBranding, IntegralVisualScenario, SaasIsolation y FormSubmitCoverage.
- Node: 5 tests exitosos, 0 fallidos. Ejecutan el JS real con un adaptador DOM/eventos: sincronización, errores, default, selección/preview/descarte, drag/drop válido e inválido, estado de imagen actual y etiquetas/iconos.
- Navegador localhost: hex → selector, selector → hex, error de color, archivo JPG → preview → descarte y tipo WhatsApp → icono/etiqueta. Drag/drop se cubrió en el adaptador; no se hizo un arrastre nativo del sistema operativo.
- Pint en tests PHP modificados; node --check y git diff --check sin errores.

Pruebas con SQLite :memory:, APP_ENV=testing y vistas compiladas en temporal. Archivos de tests con Storage::fake. Ninguna conexión a acerca_dev ni bases remotas.

Vista revisable: http://127.0.0.1:18772/preview/microsite-edit.html

Es un render de las vistas reales con controles JS locales habilitados, sin guardado ni envíos. El servidor loopback acepta sólo GET y la CSP bloquea form-action/connect-src. Únicamente el script local de Micrositios está permitido con --editor-controls; el visor original conserva scripts bloqueados por defecto. La persistencia real se verifica mediante PHPUnit.

## J. Base de datos y entrega

Sin migraciones. Sin cambios de esquema ni datos reales. Sin optimización de imágenes implementada: sólo interfaz preparada y fase siguiente documentada. Sin commit, push ni deploy. No se accedió a acerca.mx ni al VPS.
