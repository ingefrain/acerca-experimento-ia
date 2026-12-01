# Fichas: fotografía y capacidad pendiente

Se mantiene la implementación de Micrositios y Leads contextual de 2567fd0.
Una foto por ficha: JPEG/PNG/WebP hasta 10 MB, WebP a calidad 85 y lado mayor
máximo 1000 px, sin ampliar originales pequeños. Si supera 150 KiB, se vuelve
a generar desde la fuente orientada a máximo 800 px, calidad 82. El peso es un
objetivo, no un límite obligatorio. Se conserva orientación EXIF y proporción.
Sólo se guarda el WebP final; reemplazo y retirada limpian archivos administrados
tras commit y los errores eliminan archivos nuevos. No se reprocesan imágenes
existentes automáticamente. Las fichas antiguas con varias fotos requieren
retirar las excedentes o subir su reemplazo al editar; no se borran datos masivamente.
La imagen pública permite ampliación abriendo el WebP en el navegador.

Métrica preparada: microsite.active_product_sheets, capacidad simultánea de
fichas publicadas (kind=product, is_active=true), no de Leads ni micrositios
tradicionales. Valores definidos: 100 Esencial, 500 Negocio, 2000 Premium.
Una métrica ausente significa sin definir, no ilimitada. No se crean niveles
comercializables sin precios, ni se cambian planes, contratos o snapshots.
No hay restricciones operativas activas en esta etapa. Falta definir precios e
inclusiones de Básico, Pro y ofertas individuales antes de activar cuotas.
La aplicación futura deberá serializar publicaciones por organización, contar
sólo fichas activas y permitir editar o retirar sin borrar sus Leads históricos.

Para efra.biz: preparar paquete desde commit aprobado, incluir la migración
existente de fichas/Leads contextual y comprobar pendientes contra la versión
selectiva remota 3099d0a; no publicar HEAD sin revisar sus diferencias.
Esta intervención no migra bases ni publica código remoto.
