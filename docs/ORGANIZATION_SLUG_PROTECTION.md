# Protección del slug público de organizaciones

## Alcance real

`organizations.slug` es la identidad pública utilizada por:

- Agenda: `/book/{organizationSlug}`, incluida selección, revisión, creación y confirmación de citas.
- Documentos legales por organización: `/legal/{organizationSlug}/{documentType}`.
- Enlaces a Agenda y documentos legales generados desde vistas públicas y administrativas.

No determina estas URLs:

- Smart Links y sus QR/NFC: `/t/{smart_links.code}`. El QR dinámico añade `?s=qr` y NFC añade `?s=nfc`.
- Micrositios: `/c/{microsites.slug}`.
- Menús: `/m/{menus.slug}`.
- Slugs de sucursales y planes, que tienen su propio campo y contexto.

Un Smart Link puede tener como `destination_url` una URL de Agenda. En ese caso su código `/t/{code}` seguirá resolviendo, pero su destino manual quedará obsoleto si contiene el slug anterior. Lo mismo aplica a cualquier link de micrositio, QR o NFC cuya URL almacenada o impresa apunte directamente a `/book/{slug-anterior}` o `/legal/{slug-anterior}/...`.

## Protección aplicada

- `organization_admin`, `organization_editor` y `organization_viewer` ven la URL de Agenda como dato de sólo lectura. No existe un input `slug` en sus vistas.
- `SaveMyBusinessRequest` rechaza `slug` como campo prohibido.
- La actualización general de organizaciones también rechaza `slug`, incluso si se envía manualmente con DevTools o HTTP.
- `organization_editor` y `organization_viewer` conservan su restricción de escritura completa por policy.
- El nombre puede cambiar sin regenerar el slug.
- En creación interna se genera un slug con `Str::slug`; si ya existe, se añade `-2`, `-3`, etc. La restricción única de PostgreSQL sigue siendo la defensa final ante concurrencia.

## Acción interna avanzada

Sólo `super_admin` puede enviar `intent=slug`. La vista la separa de los datos generales, muestra el impacto, pide una aceptación explícita y presenta una confirmación de navegador. El servidor exige `slug_change_confirmed`, autorización interna y unicidad; la protección no depende de JavaScript.

Cambiarlo deliberadamente hace que las rutas antiguas de Agenda y documentos legales dejen de resolver. Smart Links, micrositios y menús con identificadores propios no cambian automáticamente.

## Alias históricos: recomendación futura

No se implementaron aliases en esta fase. Antes de habilitar cambios frecuentes conviene agregar una tabla `organization_slug_aliases` con slug único, `organization_id`, timestamps y una política de retención. Agenda podría resolver el alias y redirigir con 301/308 al slug vigente; para POST de revisión o reserva es preferible resolver internamente o usar una redirección que preserve el método, evitando perder datos.

También debe definirse qué hacer con documentos legales y cómo impedir que un alias colisione con un slug vigente. La migración del slug, la creación del alias y la actualización de destinos internos deberían ser una transacción auditada. Hasta entonces, cada cambio requiere revisar Smart Links y materiales físicos que apunten directamente a las rutas afectadas.
