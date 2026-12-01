# Convenciones administrativas y accesos V02 — resultado local

30/11/2026. Implementado en la copia refinada y aplicado a **localhost:8830** después de comprobarlo en 8831. Marcador **#0369A1 📋**, esquema **91**, sin migraciones.

## Resultado

- Crear empresa ficticia y habilitar evaluación en una operación confirmada, transaccional, auditada e idempotente. Habilitación separada conservada para pendientes anteriores; ningún GET modifica el estado.
- CTA principal en cabecera derecha, acciones próximas al elemento, filtros alineados, tablas amplias y filas con enlace semántico y navegación de teclado/clic central.
- Accesos laborales por usuario, búsqueda y paginación de diez personas. Ficha individual agrupada por ámbito, perfil exacto/personalizado y concesiones progresivas. Fechas efectivas limitadas por ascendientes.
- Asignación revisa efecto real antes de confirmar; sello ligado a actor/organización/datos, caducidad de diez minutos y revalidación concurrente. Omite facultades cubiertas sin duplicar ni renovar. La revocación identifica concesión y descendencia, preservando otros accesos. Se conservan `LaborAuthorities`, independencia, auditoría, aislamiento y prohibición de autoasignación.
- Las páginas antiguas fuera de rango se redirigen a la última página válida del listado de personas, conservando búsqueda.

## Causa raíz de la paginación

Laravel utilizaba `pagination::tailwind` / `simple-tailwind` cuando se llamaba `links()` sin vista. Sus SVG dependían de clases `w-5 h-5` no disponibles en las pantallas de Acerca; coexistían con la vista explícita propia. No era un SVG particular del módulo laboral.

Los dos overrides ahora delegan en `admin.partials.pagination`, con CSS acotado, controles de 44 × 44 px, foco/página actual/estados deshabilitados y signos proporcionados sin SVG. Conserva filtros, paginadores simples y parámetros explícitos de pestañas. No se añadieron restricciones globales a SVG.

## Pruebas y evidencia

**51 pruebas, 496 aserciones, cero errores/fallos/omitidas.** [Resumen y casos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Suites: AccessAdministrationV02Test, AuthorityProfilesV02Test, LocalAcceptanceProfilesV02Test, LocalAcceptanceNavigationTest, CompanyCodeValidationTest, LaborPrivacy503Test y LaborNavigationCompatibilityTest. PHPUnit con SQLite de pruebas; no migraciones sobre aceptación persistente.

Cobertura: creación/habilitación y reintento, consultas sin escrituras, usuario frente a concesiones, ámbitos, perfiles parciales, facultades cubiertas sin extensión, actor/tenant/sello alterado/obsoleto/caducado, revocación precisa, delegaciones y filtros/paginadores completos y simples.

Navegador real 8831: empresas en varias páginas; 23 usuarios nuevos en tres páginas; dos ámbitos de una persona; revisión de cinco facultades nuevas y dos cubiertas; confirmación y revocación individual. Enter conserva búsqueda; clic central abre otra pestaña. Capturas y comprobación sin desbordamiento de página a **320, 390, 768, 1440 y 1920 px**.

Inventario: **49 llamadas en 43 vistas**. Matriz del componente Blade real con las hojas compartidas, primera/intermedia/última página, estados y filtros a cinco anchos. Usa datos sintéticos: **no equivale a una prueba funcional integral de todos los módulos comerciales**.

La galería regenerada conserva 454 interfaces y 41 comparaciones históricas. Verificación de 2.580 enlaces e imágenes locales, búsqueda, teclado y cinco anchos sin desbordamiento.

**85 capturas / 17 estados**, incluyendo antes/después y matriz identificada. [Referencia visual](ux/accesos-v02-20261130/REFERENCIA.html), [galería permanente](GALERIA_UX.html), [navegador — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [inventario — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Preservación y aplicación

Comprobación final: 1.473 archivos originales coinciden con su referencia y los 25 archivos aplicados conservan sus hashes validados ([integridad — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)). El inventario acumulado de la copia refinada contiene 124 archivos de aplicación/pruebas distintos del original; no es un paquete de publicación.

25 archivos de aplicación/pruebas sellados en [validated-files.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Comparación inmediatamente antes/después: **136 tablas de negocio idénticas**, manifiesto/identidad preservados; el propietario tenía **3 organizaciones, 3 cuentas y 66 concesiones**. Sesiones/cachés excluidas de comparación de negocio, sin borrarlas. HTTP 200 antes/después y mismo proceso PHP, sin reinicio. [Aplicación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [HTTP — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Los datos del propietario evolucionan durante su aceptación: las cantidades son evidencia del instante de aplicación, no un límite ni una instrucción de restauración. Ninguna vigencia fue extendida. Laboratorio 8831 conserva sus fixtures; 8830 no se usó para conceder/revocar accesos durante las pruebas.

## Límites y próximos pasos

**Vigencia indefinida pendiente:** el esquema exige `expires_at NOT NULL`; [propuesta técnica](PROPUESTA_VIGENCIA_INDEFINIDA_ACCESOS.md) detalla migración, delegación, consumidores y ensayos necesarios. Hoy siguen vigentes las fechas, con instante preciso avanzado. No simular permanencia ni extender registros existentes.

Original y worktree auxiliar sin modificaciones; sin acerca_dev, accesos remotos, DEMO/producción, 5.15, cambios comerciales, commits/push ni preparación de publicación. PostgreSQL sólo evaluado en su DDL, no ejecutado. La incorporación futura al original requiere conciliación expresa; [inventario comprobable — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) no es autorización de copiar.

Continuar la aceptación del propietario en 8830; guardar antes de recargar. [Manual](manual/ACEPTACION_DESDE_CERO_V02.md) y [convenciones permanentes](CONVENCIONES_UX_ADMINISTRATIVA.md). Detener aquí el incremento.
