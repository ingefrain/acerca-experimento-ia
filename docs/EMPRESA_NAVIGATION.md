# Configuración / Empresa — navegación administrativa

## A. Sidebar antes/después

Antes, Configuración agrupaba Soluciones, Empresa, Usuarios y acceso, Legal, Privacidad, Notificaciones, Privacidad y datos y Mi cuenta.

Ahora, para el equipo interno:

- Principal: Dashboard, Clientes, Cobranza, Planes.
- Operación: recursos existentes, sin cambios.
- Configuración: Soluciones y Empresa.
- Cuenta: Mi cuenta y Salir.

Empresa abre `/admin/settings`, sin fragmento. Soluciones conserva su catálogo global independiente. No se alteró la navegación condicionada por permisos del portal de clientes.

## B. Estructura final de Empresa

Cabecera «Empresa / Configuración administrativa». Una lista compacta con cinco filas reemplaza las tarjetas grandes. Datos generales y contacto se administran en Clientes; logo, portada y colores en Micrositios. No se copian formularios.

## C. Navegación interna

Datos | Usuarios y acceso | Legal | Privacidad | Notificaciones son enlaces a las cinco secciones visibles de la misma página. No requieren JavaScript. Se conservan las anclas existentes; el destino principal del sidebar no lleva ancla.

Legal, gestión de privacidad, invitaciones y usuarios/privacidad por organización muestran «← Volver a Empresa». La privacidad personal muestra «← Volver a Mi cuenta».

## D. Usuarios y acceso

Empresa → Usuarios y acceso → Elegir cliente → Acceso permite administrar usuarios, roles y recuperación mediante las pantallas existentes. Invitaciones enlaza a `/admin/activations`. No se duplica lógica ni se cambia el cliente seleccionado.

## E. Legal

Empresa → Legal → Administrar documentos → `/admin/legal`. Documentos y versiones globales conservan sus controles y permisos.

## F. Privacidad

Empresa → Privacidad → Solicitudes ARCO → `/admin/privacy-requests`. La explicación distingue la gestión administrativa de la privacidad personal y remite a la ficha del cliente para documentos y solicitudes de cada negocio.

## G. Notificaciones

Empresa → Notificaciones mantiene Email, Avisos internos y Telegram según la configuración existente. «Habilitado indica configuración; no confirma entrega de mensajes». No se añaden controles, envíos ni observabilidad.

## H. Privacidad y datos personales

Cuenta → Mi cuenta → Privacidad y datos personales → `/admin/account/privacy`. Se mantienen perfil, datos, solicitudes personales, cierre de cuenta y cierre de sesión. No hay enlaces personales dentro del hub Empresa.

## I. Estado activo del sidebar

Empresa: settings, legal, privacy-management, organization-privacy, members y activations. Soluciones: commercial-solutions. Mi cuenta: account y privacy personal. Las pruebas verifican una única entrada activa en cada contexto y la ausencia de accesos laterales redundantes.

Revisión visual en desktop 1366 × 900: las cinco secciones caben sin scroll. Se comprobaron enlaces de Legal, ARCO, Mi cuenta y privacidad personal; regreso al hub y Cuenta. El diseño conserva ajuste a una columna para anchos reducidos, sin añadir menús.

Fixture integral: 48 pantallas reales renderizadas con datos ficticios; añadidas Legal, ARCO, Mi cuenta, privacidad personal y Micrositios. Empresa incluye Notificaciones. Legal y ARCO muestran sus estados vacíos en este fixture. Escrituras y envíos están deshabilitados en la vista previa estática.

Vista previa: http://127.0.0.1:18771/preview/settings.html

## J. Tests

| Ejecución | Ejecutados | Exitosos | Fallidos | Aserciones |
| --- | ---: | ---: | ---: | ---: |
| AdminNavigationTest, OperationsTablesTest, IntegralVisualScenarioTest | 15 | 15 | 0 | 458 |
| Suite completa PHPUnit, después de Pint | 392 | 392 | 0 | 3856 |

Ambas ejecuciones usan APP_ENV=testing, SQLite :memory:, DB_URL vacío y vistas compiladas en temporal. La primera exporta el fixture integral al directorio temporal. No se suman ambas ejecuciones como tests únicos.

Cobertura: sidebar de dos enlaces, Mi cuenta, destino canónico, cinco secciones sin formularios, accesos GET, estado activo único, regreso a Empresa, aislamiento de privacidad personal, roles del cliente y cliente suspendido; formularios legales existentes. Pint aplicado a los tres archivos de tests. `git diff --check` sin errores de espacios.

## K. Base de datos

Sin migraciones nuevas ni cambios en bases reales. Las pruebas crean su esquema exclusivamente en SQLite en memoria. No se conectó el fixture a acerca_dev. No se modificaron permisos, rutas, modelos ni backend. No hubo commit, push ni deploy.

## Archivos de esta tarea

- `resources/views/admin/partials/navigation.blade.php`
- `resources/views/layouts/admin.blade.php`
- `resources/views/admin/settings.blade.php`
- `resources/views/admin/operations/activations.blade.php`
- `resources/views/admin/saas/account.blade.php`
- `resources/views/admin/privacy/account.blade.php`
- `public/assets/admin/navigation.css`
- `tests/Feature/AdminNavigationTest.php`
- `tests/Feature/OperationsTablesTest.php`
- `tests/Feature/IntegralVisualScenarioTest.php`
- `docs/EMPRESA_NAVIGATION.md`

El checkout ya contenía trabajo previo sin commit; se conservó.
