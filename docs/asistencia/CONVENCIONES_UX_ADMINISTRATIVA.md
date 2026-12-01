# Convenciones permanentes de UX administrativa

30/11/2026. Administración Desktop First con responsive; operación del trabajador Mobile First. Implementación actual: copia refinada local, esquema 91. No autoriza refactor general ni publicación.

## Cabecera y proximidad

- Registros existentes primero. CTA principal arriba a la derecha; acciones de toda la vista en su cabecera.
- Acciones de un elemento junto a él. Botones consecutivos con separación consistente (12 px en el componente actual); filtros, buscador y envío alineados por su base, con salto de línea en anchos reducidos.
- Formularios compactos centrados; tablas y paneles aprovechan el ancho administrativo. No centrar estrechando listados.
- Altas y ediciones breves en `x-labor.dialog`; detalles extensos en ficha. Mantener etiquetas, campos requeridos, foco, Escape, retorno al disparador y errores accesibles.

## Filas navegables

Si la única acción es consultar el detalle, conservar un enlace semántico en el nombre y ampliar su superficie a la fila. El enlace sigue funcionando con teclado, lector de pantalla y menú contextual; la mejora permite clic central y modificadores. Excluir controles, enlaces, etiquetas y selección de texto del manejador de fila. No anidar controles ni reemplazar enlaces por divs con onclick.

Con varias acciones independientes, usar enlaces explícitos o menú accesible sin interferir con el enlace principal. Aplicable a empresas, empleados, obras y demás entidades cuando se intervengan; este incremento sólo modifica los listados afectados.

## Paginación compartida

`admin.partials.pagination` es el único renderizador: los overrides `vendor/pagination/tailwind` y `simple-tailwind` delegan en él. CSS acotado a `.admin-pagination`; no limitar todos los SVG. Controles de 44 × 44 px, signos proporcionados, foco visible, página actual `aria-current`, estados deshabilitados sin enlace y nombres comprensibles de anterior/siguiente.

Conservar búsqueda/filtros y el nombre del paginador; los parámetros explícitos del paginador prevalecen sobre los de la petición, para no romper pestañas. Probar paginadores completos y simples, primera/intermedia/última página, búsquedas y varias páginas reales. A 320/390/768/1440/1920 px no debe desbordarse la página; las tablas anchas pueden tener desplazamiento local accesible.

## Confirmación, AJAX y notificaciones

Reutilizar `admin-ux.js`, diálogos y notificaciones existentes. Confirmaciones ordinarias mediante toast accesible; errores, resultados desconocidos y evidencia laboral permanecen visibles. AJAX no sustituye autorización del servidor, CSRF, Origin, aislamiento ni auditoría.

Reintentar sólo el mismo comando cuando exista contrato idempotente. Si falta ese contrato y se desconoce el resultado, bloquear el reenvío y consultar el resultado. Revisiones de accesos selladas caducan y deben repetirse si cambian permisos o concesiones; una revisión antigua no autoriza una nueva operación.

## Eliminar pasos redundantes

Cuando una operación posterior sea indispensable, esté autorizada y no requiera nuevos datos o decisiones, el sistema deberá realizarla automáticamente. Integrar la confirmación explícita al formulario inicial, componer los servicios autorizados dentro de una transacción y conservar auditoría e idempotencia. Nunca habilitar desde GET.

Aplicación comprobada: crear y habilitar empresa ficticia en un único envío confirmado. Empresas pendientes anteriores conservan habilitación manual. Futuro comercial: sólo combinar alta/habilitación cuando estén acreditados contrato, solución autorizada, identidad, condiciones comerciales y evidencia de pago cuando corresponda, sin una decisión pendiente. Revalidar al ejecutar y prever estados parciales idempotentes. Esto es criterio de diseño: no implementa 5.15, suscripciones, cobros ni servicios no contratados.

## Accesos por persona

Listado de usuarios con búsqueda/paginación; ficha con concesiones de esa persona agrupadas por organización, patronal, obra o relación. Resumen de facultades efectivas y detalle individual progresivo. Perfil = referencia de presentación, no rol persistido. Mostrar configuración personalizada/adicionales cuando corresponda; no mezclar ámbitos para aparentar un perfil completo.

Antes de asignar mostrar facultades nuevas y cubiertas, ámbito y vigencia. No duplicar ni extender concesiones cubiertas. Revocar muestra concesión concreta y efecto en todas sus delegaciones, conservando concesiones independientes y accesos personales/comerciales.

Criterio preferente aprobado: accesos administrativos ordinarios hasta revocación; fecha alternativa e instante preciso avanzado. **Pendiente de ampliación del contrato**, no disponible aún: [propuesta](PROPUESTA_VIGENCIA_INDEFINIDA_ACCESOS.md). No simular con fechas lejanas ni extender accesos actuales.
