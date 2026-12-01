# PHP-FPM de efra.biz y diseño de documentos PDF

Auditoría: 26 de septiembre de 2026. Diseño, no implementación. No commit, push, deploy, migraciones, cambios de configuración ni registros de negocio. No se accedió a acerca.mx ni a Mercado Pago remoto.

## A. Valores efectivos de PHP-FPM

Medidos mediante HTTPS a **https://efra.biz**, ejecutando PHP bajo el SAPI web del dominio. No se extrapolaron los valores del CLI.

| Dato | Resultado |
|---|---|
| PHP | 8.2.33 |
| SAPI | fpm-fcgi |
| upload_max_filesize | 10M |
| post_max_size | 16M |
| memory_limit | 128M |
| max_file_uploads | 20 |
| max_execution_time | 30 segundos |
| max_input_time | 60 segundos |
| GD | Disponible |
| JPEG / PNG / WebP | Los tres disponibles en GD |
| EXIF | Disponible |
| upload_tmp_dir | Vacío: usa el directorio temporal predeterminado |
| sys_temp_dir | Vacío |
| sys_get_temp_dir() | /tmp |
| Imagick | 3.8.1 |
| Biblioteca ImageMagick | 6.9.11-60 Q16 |

### Método y limpieza

No existía un diagnóstico FPM dedicado que evitara modificar Laravel. Se crearon dos archivos PHP de diagnóstico, sucesivamente, bajo public/ con nombre aleatorio, permisos 0600, caducidad de 3–5 minutos, restricción de IP al propio servidor/loopback y token aleatorio en header. Cada uno devolvía exclusivamente los valores permitidos y metadatos de uploads sintéticos; no phpinfo, entorno, credenciales, contenidos ni datos de la aplicación. No se inicializó Laravel ni se abrió la base.

- Sin token: **HTTP 404**, verificado antes de las pruebas.
- Acceso autorizado por HTTPS desde el propio VPS al hostname efra.biz, con validación TLS.
- Payloads sintéticos de ceros generados en memoria. No eran documentos ni fotografías reales.
- PHP creó sus temporales normales de upload; el endpoint los eliminó tras contar/hashar los bytes. No se llamó a move_uploaded_file ni se persistieron en storage.
- Los dos archivos de diagnóstico se eliminaron inmediatamente en bloques finally.
- Después de cada eliminación: inexistencia en filesystem y **HTTP 404**.
- Comprobación final: **0 archivos acerca_fpm_probe_*.php**.

### Pruebas de capacidad reales

| Solicitud multipart | Bytes por archivo | Bytes totales del POST | Resultado |
|---|---:|---:|---|
| Un archivo casi 10 MiB | 10,484,736 | 10,484,938 | HTTP 200; UPLOAD_ERR_OK, tamaño y SHA-256 correctos; temporal eliminado |
| Dos archivos de 6 MiB | 6,291,456 cada uno | 12,583,266 | HTTP 200; ambos UPLOAD_ERR_OK, tamaños/hashes correctos; temporales eliminados |
| Dos archivos casi 10 MiB | 10,484,736 cada uno | 20,969,832 | HTTP 200 del diagnóstico, pero $_FILES vacío: excede post_max_size=16M; **no es upload exitoso** |

La prueba verifica transporte y recepción multipart en FPM. No prueba optimización de imágenes en el despliegue actual: Image Pipeline V1 no se desplegó durante esta tarea.

## B. Preparación para Image Pipeline V1

**Todavía no satisface el máximo completo del formulario.** Un archivo de hasta 10 MiB cabe; logo y portada de 10 MiB simultáneos no caben en post_max_size=16M.

Cambio recomendado para cuando el usuario lo decida en Plesk:

```ini
upload_max_filesize = 10M
post_max_size = 24M
```

No se modificaron esos valores. max_file_uploads=20 permite las dos imágenes. GD/EXIF y formatos requeridos están presentes. Las pruebas locales del pipeline previamente pasaron con memory_limit=128M; el pipeline tiene además rechazo preventivo por memoria estimada, por lo que imágenes muy grandes/rotadas pueden requerir reducir dimensiones. La recepción multipart no demuestra consumo/tiempo del procesamiento bajo carga en FPM. Los 30/60 segundos se dejan intactos hasta medir esa carga.

Tras cambiar post_max_size, repetir el POST de dos archivos de 10 MiB incluyendo overhead. No declarar despliegue listo sólo por modificar Plesk sin medir nuevamente.

## C. nginx/Apache/Plesk

Las solicitudes recorrieron el HTTPS real del hostname y llegaron a FPM, incluyendo el POST de 20,969,832 bytes. **No apareció un límite de body del frontal inferior a ese tamaño en la ruta probada.** El bloqueo observado corresponde a PHP post_max_size.

No se pudo determinar el valor estático exacto de client_max_body_size o LimitRequestBody: los archivos específicos de efra.biz en /var/www/vhosts/system/efra.biz/conf requieren permisos adicionales. admin/efrabiz no podían leerlos; sudo no interactivo para esa lectura pidió contraseña. No se solicitaron credenciales ni se cambió configuración. Esto no afecta la evidencia de las pruebas HTTP, pero no permite asegurar un límite de 24M del frontal ni generalizar otras rutas/WAF. Después del ajuste de PHP, confirmar el POST máximo real; si devuelve 413, revisar esas directivas con acceso autorizado.

## D. Inventario de documentos actual

Auditoría de modelos, migraciones, controladores, requests, vistas, servicios de storage y paquetes Composer locales; el catálogo Composer remoto se consultó sin datos de negocio.

| Caso / tabla y modelo | Recorrido actual | Archivo / MIME / tamaño / disk |
|---|---|---|
| payments / Payment | Admin/BillingController::storePayment → StorePaymentRequest → BillingService::pay | Sólo amount, paid_at, método, reference, concept, notes e idempotencia. **No archivo ni path**, sin MIME/tamaño/disk |
| charges / Charge | Cobranza y MercadoPagoEventProcessor | provider_invoice_id/status son referencias financieras, **no PDFs**; no upload de factura |
| legal_documents / LegalDocument | Admin/LegalDocumentController, StoreLegalDocumentRequest, LegalDocumentService y LegalController público | content textual + external_url opcional. No almacenamiento/validación PDF; URL externa no implica descargar ni inspeccionar archivos |
| legal_acceptances | Registros de aceptación de versión | Referencias y metadatos, no adjunto |
| microsites / Microsite | SaveMicrositeRequest, MicrositeImageService | logo_path/cover_path, public: microsites/{id}/logo o cover. Pipeline local JPEG/PNG/WebP <=10 MiB, salida WebP; no PDF |
| menu_items / MenuItem | SaveMenuItemRequest, MenuItemImageService | image_path, public: menu-items/{id}, misma política de imágenes; no PDF |
| staff_members / StaffMember | Modelo tiene avatar_path nullable | Campo de esquema existente; no flujo actual de upload en formulario/request. Sin política MIME/tamaño implementada |
| Smart Links | SmartLinkController genera descarga QR | PNG generado, no documento subido; no comprobante |
| Adjuntos / documentos de pago | No tabla, relación, input file ni request dedicado | **Futuro** |

La palabra “comprobante” en un mensaje de idempotencia de BillingService describe el registro de pago, no un archivo. No hay un flujo PDF real al que integrar un procesador ahora.

## E. Herramientas disponibles

| Herramienta | Local Windows | efra.biz |
|---|---|---|
| Ghostscript | No encontrado en PATH ni ubicación estándar revisada | /usr/bin/gs, 9.55.0; paquete 9.55.0~dfsg1-0ubuntu5.14 |
| qpdf | No encontrado | No instalado; apt-cache ofrece 10.6.3-1ubuntu0.1 |
| Poppler pdfinfo / pdftoppm | Incluidos en runtime de Codex; pdfinfo 26.07.0 | No instalados |
| Poppler pdftotext / pdfimages | No encontrados en PATH ni bundle revisado | No instalados; poppler-utils candidato 22.02.0-2ubuntu0.13 |
| PHP Imagick | No cargado en PHP local | Extensión disponible en FPM, pero policy.xml **deniega coder PDF** |
| Librerías Composer de PDF | Ninguna instalada | Ninguna instalada |

endroid/qr-code menciona setasign/fpdf como sugerencia/dependencia de desarrollo de ese paquete; no significa que esté instalado en ACERCA.

Que Imagick anuncie el formato PDF no significa que tenga permiso de leerlo. No se levantó su restricción. El runtime de Codex no debe convertirse en dependencia implícita de XAMPP o Plesk.

La disponibilidad de paquetes en apt demuestra una vía compatible con el SO, no que estén instalados ni que el diseño esté probado. Un futuro worker puede invocar binarios como procesos separados de PHP; antes de adoptarlos hay que fijar versiones soportadas, comprobar opciones contra esas versiones (no asumir las de qpdf 12) y revisar actualizaciones de seguridad del distribuidor. El paquete Ghostscript tiene revisiones Ubuntu; no se deduce su estado de parches sólo del número 9.55.0.

## F. Arquitectura propuesta, sin implementación

- `PdfProcessor`: inspección estructural, clasificación, creación opcional de derivado y comparación.
- `ImageProcessor`: sigue separado. Su política de marketing (WebP85, 2000 px, sin original) **no se aplica directamente a evidencia de pago**.
- Futuro `DocumentUploadService`: cuarentena privada, UUID, MIME/hash, asociación autorizada, commit/compensación, versiones y eliminación. Compartir utilidades de ciclo de vida cuando sea útil, sin convertir ambas clases en una clase monolítica ni reutilizar paths públicos.
- Proceso: upload privado → inspección aislada → aceptado/rechazado/revisión → original inmutable → derivado opcional validado → publicación de metadatos mediante transacción.
- Optimización en worker dedicado, no dentro del request PHP-FPM de 30 segundos. Binarios por argv estructurado, rutas absolutas administradas, sin concatenar nombres del usuario en shell.
- No crear un Payment ni marcar un Charge pagado por recibir un documento. Un comprobante requiere revisión/conciliación independiente.

## G. Digital frente a escaneado

### PDF digital/nativo

Propuesta: qpdf para inspección y optimización estructural de streams/objetos, sin rasterizar páginas ni convertir imágenes a JPEG automáticamente. Conservar el candidato sólo si reduce el tamaño y supera verificaciones. Si ya está optimizado, conservar únicamente el original, sin duplicar bytes. No usar linearización como sinónimo de compresión. qpdf puede reorganizar objetos; su comprobación estructural no certifica ausencia de problemas ni malware. [Documentación oficial de qpdf](https://qpdf.readthedocs.io/en/stable/cli.html).

### PDF escaneado o mixto

Propuesta: inspeccionar por página texto, imágenes, matrices de colocación y DPI efectivo; no basta contar imágenes o detectar una sola portada. Poppler/pdfimages y pdftotext serían auxiliares, hoy pendientes de instalación. La clasificación es heurística: un OCR invisible puede coexistir con una página escaneada.

Para MVP recomiendo **no hacer downsampling destructivo automático** de comprobantes. Primero medir ahorro y legibilidad sobre un corpus sintético. Una fase posterior puede generar derivados a **200 DPI**, sólo desde imágenes claramente sobredimensionadas (por ejemplo >300 DPI), calidad JPEG alta inicial 92 para material fotográfico, color conservado y sin recomprimir imágenes menores. Mantener compresión sin pérdida para texto lineal/gráficos cuando convenga. No usar 150 DPI como default para referencias pequeñas o QR.

En PDFs mixtos, conservar texto/vector/capa OCR y actuar sólo sobre imágenes seleccionadas. No convertir todas las páginas a bitmap. Si no puede hacerse preservando invariantes, omitir optimización. Ghostscript pdfwrite reconstruye un PDF y los presets pueden modificar varios aspectos; no usar /screen o /ebook como receta general. Evaluarlo sólo como motor opcional de derivados, con parámetros explícitos y comparación, nunca sobrescribiendo evidencia. [Documentación oficial de Ghostscript](https://ghostscript.readthedocs.io/en/master/VectorDevices.html).

## H. Límites propuestos para MVP

Propuestas para validar con corpus y recursos reales, no configuradas hoy:

| Recurso | Propuesta | Motivo |
|---|---|---|
| Archivo PDF de entrada | 15 MiB, un documento por request | Suficiente para comprobantes y pequeños paquetes; menor exposición que 20 MiB sin datos que lo justifiquen |
| Páginas | 1–20 | Un recibo suele ser corto; permite lotes moderados sin abrir importación documental masiva |
| Imágenes adjuntas como comprobante | <=10 MiB; conservar original y no aplicar reducción destructiva por defecto | Compartir recepción, no la política de marketing |
| Geometría de página | Hasta A3 como propuesta inicial, respetando UserUnit y cajas | Excluir lienzos absurdos; excepciones por revisión, sin recortar |
| Raster embebido | <=40 MP por imagen, <=200 MP acumulados por documento | Controlar trabajo decodificado, incluyendo máscaras y usos; no sólo bytes comprimidos |
| Streams descomprimidos | Presupuesto inicial 256 MiB acumulados | Frenar expansión excesiva; contar incrementalmente y abortar antes de excederlo |
| Worker | 1 concurrente; 512 MiB RSS, 60 s por documento, temporales <=512 MiB | Aislar del FPM; confirmar memoria libre del VPS antes de habilitar |
| Render QA | Página a página, sin guardar todas las páginas en RAM | Controlar memoria de PDFs de 20 páginas |

Presupuestos deben imponerse desde el inicio de la inspección, no después de descomprimir el PDF completo. El límite del SO/proceso es la última defensa si el parser no expone conteo incremental. No habilitar procesamiento si no puede aislarse. Sin cambiar la configuración global del VPS ni asumir que dispone de 512 MiB libres.

El futuro upload PDF de 15 MiB requeriría aumentar upload_max_filesize: el FPM actual de 10M no lo admite. No confundir esta decisión futura con post_max_size=24M necesario hoy para imágenes.

## I. Seguridad e invariantes

### Admisión e inspección

- MIME por contenido + cabecera PDF + parser estructural; ninguna comprobación aislada basta.
- Rechazar corrupción/advertencias de reconstrucción automática para la vía normal; no reparar silenciosamente evidencia.
- Rechazar PDFs cifrados en MVP, incluso si permiten abrir sin password pero mantienen restricciones: no almacenar ni pedir claves.
- Inspeccionar el grafo de objetos con parser, límites de profundidad/ciclos/objetos; no buscar strings con grep como defensa.
- Detectar JavaScript, OpenAction/AA, Launch, adjuntos EmbeddedFiles/FileAttachment, XFA/formularios, acciones remotas, referencias externas y recursos multimedia. En MVP, rechazar o derivar a revisión privada, no “limpiar” y aceptar silenciosamente.
- URLs visibles se conservan como contenido. Acciones URI/clickables innecesarias requieren política explícita; no descargarlas ni resolverlas. Desactivar una acción de un derivado puede ser viable, pero no equivale a sanitización completa.
- Firma digital detectada: ruta de original únicamente, sin reescritura. La mera presencia de una firma no demuestra validez criptográfica; la validación de firma sería otra capacidad.
- Ejecutar herramientas parcheadas en proceso aislado, sin red, usuario dedicado, sin acceso a .env/APP_KEY/otros tenants, con CPU/RAM/temporales limitados. No aflojar policy.xml de Imagick globalmente.
- Almacenar fuera de public/storage, descarga autorizada y auditada, Content-Disposition: attachment, nosniff, nunca URL pública estable. Preview sólo derivado aceptado y aislado; no incrustar originales no inspeccionados.
- Antivirus puede añadirse como señal, no reemplaza aislamiento y estructura. Ni qpdf, ni Ghostscript, ni quitar JavaScript garantizan seguridad total.

### Verificar que el significado no cambie

Antes/después: mismo número y orden de páginas; MediaBox/CropBox/Rotate/UserUnit equivalentes; misma geometría visible; sin recortes ni reorientación heurística; extracción de texto por página y coordenadas para importes/fechas/folios; comparación de renders a igual resolución/color. Para cambios sólo estructurales, exigir identidad visual bajo el mismo renderer.

Para escaneados: renders comparados, OCR auxiliar (no autoridad), mismos valores decodificados de QR/códigos antes/después y revisión visual de letra pequeña/sellos. Una diferencia baja global de píxeles no basta: puede ocultar un dígito alterado. Si un código no se puede comprobar o hay ambigüedad, no publicar el derivado automáticamente. Ninguna métrica demuestra por sí sola invariancia semántica; de ahí conservar el original y optar por no optimizar en casos dudosos.

Pruebas futuras: PDF nativo, escaneado y mixto; 1/20/21 páginas; 15 MiB y excedente; rotaciones/cajas/UserUnit; QR y referencias pequeñas; firmas, cifrado, adjuntos, JS/XFA/acciones; truncado y objetos cíclicos; expansión extrema; timeout/OOM; cero ahorro; fallos de filesystem/BD; autorización cruzada; duplicados y retención. No se implementaron esos tests ni se procesaron documentos reales en esta auditoría.

## J. Original frente a optimizado

**Recomendación: B, original + derivado opcional.** Original inmutable es la fuente documental. Si no existe ahorro o el documento está firmado/ya optimizado, el resultado práctico es C: original únicamente. No duplicar bytes idénticos.

SHA-256 del original, tamaño, MIME detectado, actor/tenant/fecha y versión de procesamiento deben registrarse junto al archivo. Hashar también el derivado. El hash permite comparar un archivo que se tenga después, pero **no reconstruye el original ni permite examinarlo si se borró**. No demuestra por sí mismo quién lo emitió, su fecha real o autenticidad bancaria. Por eso no recomiendo “guardar sólo optimizado y hash” para evidencia susceptible de disputa.

El costo extra puede acotarse: evitar derivados con ahorro insignificante (umbral propuesto: al menos 10% y 100 KiB), mantenerlos sólo cuando aporten uso real, deduplicar dentro del mismo tenant y regenerarlos si es necesario. Original nunca se reemplaza al subir otra versión; corrección crea un nuevo registro/versionado. No borrar por simple fallo de optimización.

La misma regla se aplica a recibos JPG/PNG/WebP: preservar sus bytes originales. Una vista previa puede reutilizar capacidades de ImageProcessor con política documental separada en el futuro, sin cambiar ahora la clase ni convertir WebP85/2000px en la única evidencia.

## K. Integración futura con comprobantes

Modelo propuesto `PaymentDocument` (tabla futura, no creada), relación **Payment hasMany documentos**: un pago puede tener comprobante, complemento o versión corregida. Charge se alcanza a través de Payment y su organization_id; validar coherencia de tenant y cargo. No mantener dos asociaciones ambiguas independientes.

MVP: subir a pagos ya registrados por personal interno con permiso de cobranza. Lectura: ese personal y, si se decide exponerla, administrador autorizado de la organización propietaria; no cualquier usuario/editor ni acceso por conocer un ID. Varios comprobantes, máximo inicial tres por pago, sujeto a uso real. Registrar quién subió, consultó, reemplazó lógicamente o solicitó eliminación.

Si luego el cliente necesita enviar un comprobante **antes** de existir un pago confirmado, usar una solicitud separada ligada al Charge, pendiente de revisión. No crear un Payment ficticio para alojar el archivo ni marcar el cargo como liquidado por adjuntar evidencia.

Paths privados propuestos: payment-documents/{organization_id}/{payment_id}/{uuid}/original.pdf y derived.pdf (extensión real para imágenes). No nombres del usuario ni rutas arbitrarias; no enlace storage:link. Metadatos futuros: disk/path, bytes/MIME/hash original/derivado, página/clasificación, estado de inspección, versión de procesador, autor y conservación.

Retención propuesta: temporales y rechazados eliminados al cerrar el intento (recolector de contingencia <=24 h); derivados regenerables purgables a los 90 días sin uso; originales durante la vida de conservación del registro financiero, con bloqueo de purga por disputa/auditoría. Antes de habilitarlo debe definirse un plazo concreto de conservación documental de negocio y su tratamiento en respaldos; no inventar años como si fueran una obligación legal. Soft delete conserva evidencia restaurable; purga definitiva sólo con plazo cumplido, sin bloqueo y con registro de auditoría. Sin borrado global ni cascada ciega.

## L. Decisiones y riesgos pendientes

1. **Actual:** post_max_size=16M impide el peor caso de logo+portada; recomendar 24M y repetir prueba. No cambiarlo en esta tarea.
2. Valor exacto nginx/Apache no leído por permisos; se verificó empíricamente hasta 20,969,832 bytes en la ruta temporal.
3. **PDF aún no listo:** qpdf/Poppler no instalados; compatibilidad de opciones, aislamiento y recursos deben comprobarse antes de añadir dependencias. No instalar ni desbloquear Imagick ahora.
4. Confirmar 15 MiB/20 páginas y cuotas con muestras sintéticas representativas; confirmar retención y roles antes de migración futura.
5. Priorizar original inmutable y optimización estructural; dejar reducción destructiva de scans fuera del MVP hasta demostrar invariantes y ahorro.
6. Preservación visual no es equivalencia documental absoluta ni certificación de seguridad. Firmas y evidencia justifican conservar originales.

Único archivo de trabajo creado en esta tarea: docs/FPM_AND_PDF_PIPELINE_DESIGN.md. Código y base de datos sin cambios. Las vistas compiladas no rastreadas que ya existían al iniciar se conservaron.
