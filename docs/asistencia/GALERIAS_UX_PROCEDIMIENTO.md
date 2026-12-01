# Galerías UX permanentes — procedimiento local

Consultar GALERIA_UX.html y GALERIA_UX_MANIFIESTO.json antes de modificar una pantalla. El índice distingue Mockup, Prototipo, Implementación local y Publicación DEMO. Un diseño o captura local nunca acredita disponibilidad remota.

1. Leer AGENTS.md y alcance del usuario; identificar SHA base, módulo, rol, procedimiento, estado y disponibilidad efectiva. No inferir publicación por existencia de código.
2. Reutilizar evidencia histórica y crear una carpeta nueva por incremento/fecha. No sobrescribir imágenes publicadas. Para iteraciones de la misma revisión local puede corregirse la captura antes de cerrar el informe; conservar el informe de fallos y resolución.
3. Usar un servidor de prueba aislado con datos ficticios. El arnés actual scripts/ux-review/browser-server.php mantiene SQLite en memoria y escucha sólo 127.0.0.1; no usar artisan serve conectado a .env habitual. Credenciales/manifest de navegador en temporal privado, fuera de galería.
4. Capturar 320/390/768/1440 px; comprobar viewport real, scroll horizontal, botones, navegación/teclado, foco, estados y QR. Captura = evidencia del DOM real; los mockups se etiquetan por separado. GPS simulado debe declararse. Ocultar secretos; QR local efímero no se reutiliza fuera del laboratorio.
5. Nombrar estado-ancho.png. Registrar pasos/asserts en JSON y versión/entorno/incremento/disponibilidad por colección en scripts/ux-review/gallery.py. Corregir clasificación de módulo/rol si la heurística no describe el procedimiento; no dejar metadatos ambiguos.
6. Ejecutar python scripts/ux-review/gallery.py. Produce índice/manifiesto documental, **no paquete candidato ni autorización de despliegue**. Las resoluciones ausentes se muestran como ausentes; no inventarlas escalando imágenes. Recurso SVG/prototipo sin captura lleva enlace al original.
7. Añadir pares antes/después comparables. Si los datos o entorno cambian, indicarlo. No asumir equivalencia exacta de contenido. Revisión de enlaces e imágenes, filtros, cuatro anchos y navegación por teclado del índice; inspeccionar visualmente muestras.
8. Actualizar manual, informe del incremento y estado local/DEMO. Los scripts inventory.py y palettes.py regeneran inventario/contrastes, no temas de producción. Conservar resultados fallidos y explicar resolución.
9. Cerrar sólo navegador/perfil/procesos propios; verificar ruta absoluta bajo temporal antes de limpiar. No commits, publicación, cambios remotos ni regeneración masiva de evidencias sin autorización.

La incorporación de una pantalla nueva exige colección con versión y disponibilidad explícitas. La revisión humana con teléfono y lector de pantalla complementa las pruebas automatizadas; no sustituirla por una afirmación de conformidad total.

V02: la opción predeterminada «Según contexto» usa 1440 px para administración y 390 px para operación. El manifiesto registra preferred_width por interfaz. Capturar en 8831; nunca sembrar datos de pruebas en owner 8830. La referencia principal es ux/aceptacion-v02-20261129/REFERENCIA.html.
