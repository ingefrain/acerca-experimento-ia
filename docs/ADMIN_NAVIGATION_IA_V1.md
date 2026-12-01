# Admin Navigation & IA Polish V1

## Alcance y diagnóstico

Trabajo realizado sobre `feature/mercadopago`, conservando los cambios previos de Legal & Privacy Foundation y Client Setup Wizard. Sin commit ni despliegue.

El sidebar presentaba una lista plana de recursos, búsqueda, seguimiento y configuración. El rótulo Configuración no delimitaba sus elementos. En la ficha de cliente, la información comercial y la siguiente acción requerían recorrer varias secciones. Los formularios legales compartían estilos de acciones genéricas sin separación suficiente entre guardar, publicar y archivar.

Esta fase modifica navegación y presentación. La única ruta nueva es `GET /admin/settings`: una página de orientación de sólo lectura, bajo autenticación, contexto de organización y autorización `internal`. No se modifican modelos, migraciones, servicios de negocio, cálculos del wizard, pagos, colas ni configuración de entorno.

## Arquitectura de información

| Grupo | Equipo interno | Portal cliente |
| --- | --- | --- |
| Principal | Dashboard, Clientes, Cobranza, Planes | Dashboard, Mi negocio, Mi plan |
| Operación | Smart Links, Micrositios, Menús, Leads, Agenda, Servicios, Profesionales | Recursos del negocio activo, bajo los permisos existentes |
| Configuración | Empresa, Usuarios y acceso, Legal, Privacidad, Notificaciones, Privacidad y datos, Mi cuenta | Usuarios y acceso cuando puede gestionar miembros; Legal y privacidad del negocio sólo para organization_admin; Privacidad y datos; Mi cuenta |

- Principal permanece visible. Operación y Configuración usan `details/summary` nativos, con indicador de expansión y apertura automática del grupo correspondiente a la ruta actual.
- Los grupos se pueden usar con teclado y sin JavaScript. El drawer móvil conserva su comportamiento con JavaScript, Escape, devolución de foco y ciclo de Tab; incorpora los `summary` y excluye enlaces de grupos cerrados.
- Clientes conserva los accesos contextuales a Seguimientos y Activaciones. Seguimientos continúa disponible en la barra móvil del equipo interno.
- La búsqueda global pasa al header, sólo para el equipo interno, y usa el controlador y validación existentes. El filtro de búsqueda de Clientes se conserva.
- Mi cuenta está disponible en Configuración y en el perfil del header de escritorio. La pantalla de cuenta ahora incluye accesos a privacidad y cierre de sesión.
- En un negocio suspendido se ocultan del sidebar Operación, edición del negocio y gestión de usuarios; los accesos permitidos a cuenta, plan y privacidad permanecen. Las restricciones reales siguen siendo responsabilidad del middleware y las policies existentes.

## Configuración y progresividad

`/admin/settings` organiza seis tarjetas:

1. **Empresa:** acceso al directorio de clientes para datos y contacto; acceso a Micrositios para logo, portada y colores.
2. **Usuarios y acceso:** elección de cliente para su pestaña Acceso y acceso al listado existente de activaciones.
3. **Legal:** documentos globales y sus versiones en `/admin/legal`.
4. **Privacidad:** solicitudes ARCO y acceso a los datos personales del usuario. Los documentos y solicitudes propios de cada negocio continúan en su ficha.
5. **Notificaciones:** consulta de los indicadores de habilitación de Email, avisos internos y Telegram. No muestra tokens, credenciales ni destinatarios. Un canal habilitado no garantiza entrega.
6. **Mi cuenta:** perfil actual, privacidad y cierre de sesión.

La distinción entre Privacidad (gestión interna de solicitudes) y Privacidad y datos (derechos del usuario actual) es intencional. No se introduce un editor global de empresa, usuarios o canales: se reutilizan las pantallas existentes y se explica dónde realizar cada tarea.

## Detalle del cliente y wizard

- Un resumen permanente, visible desde las siete pestañas, presenta nombre, contacto, salud, plan, estado de suscripción, saldo y soluciones seleccionadas.
- La recomendación de siguiente acción se deriva exclusivamente de los datos ya cargados: revisar estado/suscripción, revisar saldo, completar el primer paso pendiente, finalizar configuración o programar/revisar seguimiento. Es orientación de presentación; no ejecuta cambios ni recalcula reglas de negocio.
- La barra muestra porcentaje y cantidad de pasos completos. El paso pendiente tiene un ancla para que Continuar lo abra directamente.
- Se conservan Resumen, Acceso, Suscripción, Cobranza, Seguimiento, Historial y Privacidad como navegación por URL `?section=...`, con `aria-current`. Sólo se muestra el panel seleccionado.
- Las métricas de actividad pasan a un bloque desplegable dentro de Resumen. Las soluciones se presentan en el resumen superior sin repetir una tarjeta al pie.
- El enlace Editar datos generales sólo se muestra si la policy permite actualizar la organización.

## Corrección de Legal

- Contenedor `.legal-admin` y clases específicas para versiones, formularios de edición y acciones.
- Guardar pertenece a su propio formulario. Publicar y Archivar mantienen sus formularios y confirmaciones independientes.
- Separación vertical entre edición y acciones; filas con `flex-wrap` y `gap` en pantallas amplias.
- En móvil las acciones se apilan, con ancho disponible completo y texto que puede ocupar varias líneas.
- No cambian las reglas de publicación, inmutabilidad, archivado, CSRF ni manejo de errores.

## Responsive y accesibilidad

Validación en el navegador Chromium integrado, con HTML generado por Laravel, autenticación y datos sintéticos en SQLite en memoria. No se utilizaron ni modificaron los datos de la base habitual o de producción.

| Pantallas verificadas | 390 px | 768 px | 1440 px |
| --- | --- | --- | --- |
| Las siete pestañas del cliente | Sin desbordamiento | Sin desbordamiento | Sin desbordamiento |
| Configuración, Clientes, cuenta y búsqueda | Sin desbordamiento | Sin desbordamiento | Sin desbordamiento |
| Legal, incluyendo una versión abierta | Acciones apiladas y separadas | Acciones separadas | Acciones separadas |

Se comprobaron 36 combinaciones de página/ancho mediante medición del ancho del documento, además de capturas visuales del cliente, Configuración y acciones legales. Se verificaron expansión del grupo Configuración en móvil, Escape, retorno del foco desde Salir al primer enlace y navegación de Continuar al paso pendiente. No se publicaron documentos ni se enviaron formularios durante la inspección visual.

Las pestañas se distribuyen en filas y, en móvil, dos columnas; no requieren desplazamiento horizontal. Los grupos y enlaces principales tienen objetivos de al menos 44 px. La búsqueda pasa a una fila propia hasta 800 px. Las tarjetas de Configuración pasan a una columna hasta 600 px.

## Validación automatizada

| Comando | Resultado |
| --- | --- |
| `php artisan test --compact` | 287 tests, 2,490 aserciones |
| `php vendor/bin/phpunit -c phpunit.agenda-postgres.xml` | 1 test, 10 aserciones |
| `php vendor/bin/phpunit -c phpunit.billing-postgres.xml` | 1 test, 23 aserciones |
| `php vendor/bin/pint --test` | Aprobado |
| `git diff --check` | Aprobado |
| `php artisan view:cache` | Aprobado |

Total de las tres suites: **289 tests y 2,523 aserciones**. Los siete tests nuevos de navegación aportan 142 aserciones y cubren grupos, búsqueda, apertura de sección activa, roles, aislamiento de accesos, suspensión, protección de Configuración, enlaces de destino, pestañas y separación de formularios legales.

## Archivos de esta fase

El repositorio ya contenía modificaciones de la fase anterior. Este inventario corresponde únicamente a Navigation & IA Polish.

### Creados (8)

1. `resources/views/components/admin/nav-link.blade.php`
2. `resources/views/components/admin/nav-group.blade.php`
3. `resources/views/admin/partials/navigation.blade.php`
4. `resources/views/admin/settings.blade.php`
5. `resources/views/admin/operations/client-overview.blade.php`
6. `public/assets/admin/navigation.css`
7. `tests/Feature/AdminNavigationTest.php`
8. `docs/ADMIN_NAVIGATION_IA_V1.md`

### Modificados respecto al inicio de esta fase (12)

1. `resources/views/layouts/admin.blade.php`
2. `public/assets/admin/admin.js`
3. `routes/web.php`
4. `app/Http/Middleware/AuthorizeAdmin.php`
5. `resources/views/admin/organizations/show.blade.php`
6. `resources/views/admin/operations/client-summary.blade.php`
7. `resources/views/admin/onboarding/wizard.blade.php`
8. `resources/views/components/admin/setup-step.blade.php`
9. `resources/views/components/admin/setup-progress.blade.php`
10. `resources/views/admin/legal/index.blade.php`
11. `resources/views/admin/saas/clients.blade.php`
12. `resources/views/admin/saas/account.blade.php`

## Cómo probar manualmente

1. Entrar como administrador interno a `/admin/clients`. Confirmar cuatro opciones principales, Operación y Configuración plegadas, búsqueda en el header y accesos a Seguimientos/Activaciones.
2. Abrir Smart Links desde Operación: comprobar que el grupo permanece abierto por la ruta activa. Abrir Configuración y navegar a Empresa o Notificaciones para ver la página de orientación.
3. Abrir un cliente. Revisar resumen, plan, saldo, soluciones, avance y Continuar. Recorrer las siete pestañas; la URL debe mantener la sección elegida al recargar.
4. En `/admin/legal`, abrir un borrador y revisar Guardar, Publicar y Archivar sin enviar los formularios. Repetir a 390, 768 y 1440 px.
5. En móvil abrir Más, desplegar grupos y usar Tab/Mayús+Tab/Escape. Confirmar que los enlaces de grupos cerrados no reciben foco.
6. Entrar con los roles existentes del portal: no deben aparecer búsqueda global, Clientes, Cobranza, Planes ni configuración global. Usuarios y acceso debe aparecer únicamente para el administrador del negocio con permiso vigente; la privacidad personal continúa accesible.

## Limitaciones

- Notificaciones es una consulta de habilitación; la configuración técnica y la comprobación de entrega siguen fuera de esta pantalla.
- Los datos de empresa y usuarios se administran por cliente. No se crea un directorio global adicional de cuentas ni un editor de branding corporativo.
- La apertura manual de grupos no se persiste entre páginas; la sección correspondiente a la ruta actual se abre automáticamente.
- La validación visual se realizó en Chromium con fixtures locales. No equivale a una certificación en Safari, dispositivos físicos o datos arbitrariamente extensos de producción.
- Las pruebas existentes cubren los flujos de negocio; esta fase no introduce funciones comerciales, dependencias, migraciones ni tareas de despliegue.
