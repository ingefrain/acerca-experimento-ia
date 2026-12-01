# UI Polish V2

Fecha: 19 de septiembre de 2026. Rama: `feature/astra-operations`.

## Alcance y estado inicial

Refinamiento de Blade, CSS y JavaScript sencillo del panel interno y portal cliente.
El repositorio ya contenía cambios de Operations V1 sin commit; se conservaron.
El inventario de este documento corresponde exclusivamente a UI Polish V2.

Se compararon hashes antes y después: no hubo cambios de esta fase en `app/`,
`config/`, `routes/`, `database/` ni `tests/`. No se instalaron dependencias,
ejecutaron migraciones ni cambiaron credenciales. No se hizo commit.

## Auditoría inicial, en orden de prioridad

| Prioridad | Hallazgo | Resolución |
| --- | --- | --- |
| 1 | Selects de activo/inactivo repetidos en formularios | Checkbox switch compartido, con valor falso explícito |
| 1 | Tabla de Smart Links con diez columnas y muchas acciones | Cinco columnas, métricas agrupadas, estado directo y menú de acciones |
| 1 | Botones sin `type=submit` fuera del estilo general | Base visual común para botones del contenido, conservando tipos y acciones |
| 1 | Filtros altos y acciones dispersas | Panel plegable, grid compacto y acciones alineadas |
| 2 | Inputs, selects y controles de archivos con bordes y radios distintos | Altura y foco comunes; flecha SVG para selects |
| 2 | Cobranza sin suficiente jerarquía entre importe y saldo | KPIs compactos, saldo destacado y badges de cargo consistentes |
| 2 | Estados comerciales, agenda y pagos con estilos dispersos | Colores semánticos suaves con texto explícito |
| 2 | Estados activos incompletos en navegación móvil | Clientes, cobranza, seguimientos y Más reflejan la sección actual |
| 2 | Copiar cambiaba el texto y eliminaba potencialmente iconos | Mensaje anunciado mediante una región de estado, sin reemplazar el botón |
| 3 | Cards, vacíos y márgenes inconsistentes entre módulos | Tokens, superficies y empty states compartidos |
| 3 | Foco del drawer móvil sin retorno ni contención | Escape, retorno al disparador y ciclo de Tab dentro del drawer |

Se inspeccionaron los layouts, dashboard interno y cliente, clientes y su detalle,
cobranza y cargos, activaciones, seguimientos, búsqueda, Smart Links, organizaciones,
micrositios, menús, leads, planes, usuarios, onboarding y agenda (citas, calendario,
servicios, profesionales y horarios).

## Tokens y CSS

`public/assets/admin/polish.css` se carga después de los estilos existentes.
Centraliza las decisiones visuales sin reescribir los estilos específicos de cada módulo.

| Token | Valor / uso |
| --- | --- |
| `--acerca-primary` | `#7A3CFF`: acción principal y foco |
| `--acerca-secondary` | `#00B4FF`: acento secundario disponible |
| `--surface` | `#FFFFFF`: cards y controles |
| `--canvas` | `#F6F7FB`: fondo |
| `--text` | `#111111`: texto principal |
| `--text-muted` | `#626B7A`: texto secundario |
| `--border` | `#E5E7EB` |
| `--radius` | `16px`: cards; controles `12px`; botones pill |
| `--shadow` | Sombra leve compartida |
| `--success-*`, `--warning-*`, `--danger-*`, `--info-*` | Fondos y texto por intención |

Los alias antiguos (`--violet`, `--blue`, `--line`, `--card`, `--muted`) apuntan a
los tokens para mantener compatibles los módulos. Las transiciones son cortas;
`prefers-reduced-motion` las desactiva. No se añadieron fuentes ni recursos remotos.

## Componentes y patrones

### Botones

Se reutiliza `x-admin.button`, conservando intactas sus comprobaciones de permiso.
Variantes: `primary`, `secondary`, `ghost`, `danger`, `success`.

```blade
<x-admin.button type="submit">Guardar</x-admin.button>
<x-admin.button variant="secondary" :href="route('admin.smart-links.index')">Volver</x-admin.button>
```

Los botones HTML existentes reciben también el estilo base. No se cambian sus
endpoints, métodos, CSRF, confirmaciones ni autorización. Hover sin desplazamiento,
foco visible, tamaño táctil y estado disabled distinguible. Registrar pago usa el
estilo success; cancelar conserva danger.

### Switch

`x-admin.switch` recibe `name`, `label`, `checked`, `id` opcional, `on`, `off` y
`disabled`. Usa checkbox real con `role=switch`, label asociado y un input oculto
del mismo nombre con valor `0`; el checkbox envía `1` cuando está marcado.
Si está deshabilitado, ambos inputs quedan deshabilitados. Los identificadores
omitidos son únicos para formularios repetidos o versiones desktop/móvil.

```blade
<x-admin.switch name="is_active" label="Estado"
    :checked="old('is_active', $record->is_active ?? true)" />
```

Se aplica a organizaciones, Smart Links, micrositios y links, menús/categorías/
productos, servicios/profesionales/horarios, planes, accesos y opciones binarias
de onboarding. Eliminar imágenes también usa switch y aclara que ocurre al guardar.

Los estados multivalor y filtros Todos/Activo/Inactivo siguen siendo selects.
Las asignaciones de servicios/profesionales siguen siendo checkboxes de selección
múltiple: envían una colección de identificadores, no un booleano.

En formularios el switch se guarda junto con el resto de campos. Sólo el de estado
en el listado de Smart Links envía automáticamente el formulario de toggle
existente, mediante `requestSubmit()`. Se conserva la confirmación al desactivar.
Al cancelar se restablece la posición anterior. Sin JavaScript aparece un botón
explícito para ejecutar la acción.

### Filtros

`x-admin.filter-panel` envuelve un formulario GET en `details/summary` nativo.
Admite `action` opcional y los campos existentes como slot. En escritorio presenta
cuatro columnas y en tablet dos. A 600px o menos, una columna.

En móvil se pliega inicialmente cuando no hay parámetros de filtro activos. Si
hay filtros, permanece abierto y muestra «Aplicados». Sin JavaScript comienza
abierto y se puede plegar usando el control nativo. No cambian filtros ni paginación.

### Menú de acciones

`x-admin.action-menu` usa un disclosure nativo con enlaces y botones normales,
sin simular un menú de aplicación que exigiría otras interacciones de teclado.
Admite un label contextual, por ejemplo «Más acciones para A0001».
JavaScript sitúa el panel dentro del viewport, evitando el recorte de la tabla;
cierra al hacer clic fuera o con Escape y devuelve el foco al disparador.

Smart Links mantiene Ver y Editar accesibles. Copiar NFC/QR, Abrir NFC/QR, Duplicar
y Activar/Desactivar permanecen en el menú; las acciones de escritura conservan
`@can('operate')`. La URL larga sigue disponible en el detalle.

### Alertas, badges y vacíos

`x-admin.alert` tiene variantes success/error/warning/info, icono y `role=status`
o `role=alert` según corresponda. Usa los mensajes de sesión y errores existentes.
El guardado mantiene el feedback que ya envía cada controlador.

Los componentes de estado existentes comparten ahora la paleta: verde para activo,
confirmado y pagado; violeta para trial; ámbar para pendiente/parcial/past due;
rojo suave para vencido/suspendido/no asistió; azul para completado; gris para
inactivo/cancelado. Siempre incluyen texto. El detalle de cargo usa el mismo
`displayStatus()` que ya utiliza cobranza, haciendo visible el estado parcial.

`x-admin.empty-state` admite `icon` opcional. Se reutiliza en búsqueda, pagos y
seguimientos además de los listados existentes. SVG inline del mismo estilo;
se añadieron wallet, edit, check, info y warning.

## Responsive y accesibilidad

- Sidebar de escritorio de 236px y drawer móvil de 260px, con scroll interno.
- Smart Links usa tabla a más de 1200px, dos columnas de tarjetas en tablet y
  una a 600px o menos. Las otras listas conservan sus tarjetas móviles.
- Formularios de dos columnas en escritorio y una hasta 800px.
- Bottom nav con cinco accesos, estado activo, áreas táctiles y espacio reservado
  en el contenido, incluyendo `safe-area-inset-bottom`.
- Switches operables con Tab/Espacio; el estado no depende sólo del color.
- Controles de 44px en móvil, foco visible y enlace «Saltar al contenido».
- Drawer: foco inicial en navegación, ciclo con Tab/Shift+Tab, cierre con Escape
  y retorno al botón de apertura.
- Feedback de copia mediante `aria-live=polite`, conservando el nombre e icono del botón.
- Adaptación a `prefers-reduced-motion` y colores forzados en switches.

## Validación

| Comprobación | Resultado |
| --- | --- |
| `php artisan test --compact` | **173 tests, 1,473 aserciones; todos aprobados** |
| `php vendor/bin/phpunit -c phpunit.agenda-postgres.xml` | **1 test, 10 aserciones; aprobado** |
| Total de ambas ejecuciones | **174 tests, 1,483 aserciones** |
| `php vendor/bin/pint --dirty` | Aprobado |
| `php vendor/bin/pint --dirty --test` | Aprobado |
| `node --check public/assets/admin/admin.js` | Aprobado |
| `git diff --check` | Sin errores |

No fue necesario modificar tests existentes ni añadir pruebas que sólo comprueben CSS.
La prueba PostgreSQL de concurrencia conserva su aislamiento y su implementación.

### Revisión de navegador

Se renderizaron respuestas reales del kernel de Laravel con datos locales y se
revisaron temporalmente como HTML en un servidor de loopback. No se añadieron
rutas para saltar autenticación. Se revisaron capturas de desktop, 390px y 768px,
y se midieron 18 pantallas en 390/768/1440px: **54 comprobaciones sin overflow
horizontal de página al finalizar**.

Pantallas medidas: dashboard interno y cliente, cobranza, clientes, Smart Links,
citas, calendario, servicios, profesionales y su detalle, formulario Smart Link,
alta de cliente, edición de micrositio, menú, detalle de cliente, usuarios, planes
y formulario de servicio.

La medición detectó y permitió corregir un desbordamiento en las acciones del
detalle de profesional. También se comprobaron copiar y su feedback, apertura y
cierre del menú de acciones, Escape, foco del drawer y el cambio de switch con Espacio.
La confirmación de desactivar se visualizó; el envío con sesión real no se validó
desde estas copias HTML. Los endpoints y permisos se cubren con la suite existente.

Limitaciones: revisión en Chromium del navegador integrado, sin dispositivos físicos
ni Safari/Firefox. Los datos demo tienen poco volumen; los importes o textos muy
largos pueden ocupar varias líneas. Los desplegables y calendarios nativos del
sistema mantienen su apariencia propia al abrirse.

## Cómo revisar manualmente

1. Iniciar sesión y abrir `/admin/dashboard`, `/admin/clients` y `/admin/billing`.
   Revisar estados, saldo destacado, filtros y cards en desktop y móvil.
2. Abrir `/admin/smart-links`. Probar Ver, Editar y el menú de tres puntos.
   Copiar NFC/QR debe anunciar la copia; los enlaces mantienen sus URLs anteriores.
3. En un enlace de prueba, desactivar y cancelar la confirmación: debe continuar
   activo. Aceptar luego la confirmación y reactivar para comprobar ambos estados.
4. Crear/editar un registro: cambiar el switch con Tab y Espacio, guardar y comprobar
   el estado persistido. En onboarding, verificar sucursal y cargo opcionales.
5. Abrir citas, calendario y un profesional con horarios; revisar botones y filtros.
6. A 390px abrir Más, recorrer con Tab/Shift+Tab, cerrar con Escape y comprobar que
   el foco regresa al disparador. Expandir los filtros y probar Limpiar.

## Archivos de esta fase

### Creados (8)

- `docs/UI_POLISH_V2.md`
- `public/assets/admin/admin.js`
- `public/assets/admin/polish.css`
- `resources/views/components/admin/switch.blade.php`
- `resources/views/components/admin/filter-panel.blade.php`
- `resources/views/components/admin/action-menu.blade.php`
- `resources/views/components/admin/alert.blade.php`
- `resources/views/admin/smart-links/state.blade.php`

### Modificados (27)

- `resources/views/layouts/admin.blade.php`
- `resources/views/components/admin/icon.blade.php`
- `resources/views/components/admin/empty-state.blade.php`
- `resources/views/admin/smart-links/index.blade.php`
- `resources/views/admin/smart-links/actions.blade.php`
- `resources/views/admin/smart-links/form.blade.php`
- `resources/views/admin/saas/billing.blade.php`
- `resources/views/admin/saas/charge.blade.php`
- `resources/views/admin/saas/clients.blade.php`
- `resources/views/admin/saas/members.blade.php`
- `resources/views/admin/saas/plans.blade.php`
- `resources/views/admin/operations/dashboard.blade.php`
- `resources/views/admin/operations/activations.blade.php`
- `resources/views/admin/operations/followups.blade.php`
- `resources/views/admin/operations/search.blade.php`
- `resources/views/admin/agenda/errors.blade.php`
- `resources/views/admin/agenda/staff-schedule.blade.php`
- `resources/views/admin/agenda/appointments/filters.blade.php`
- `resources/views/admin/agenda/resources/form.blade.php`
- `resources/views/admin/leads/index.blade.php`
- `resources/views/admin/organizations/form.blade.php`
- `resources/views/admin/onboarding/create.blade.php`
- `resources/views/admin/microsites/form.blade.php`
- `resources/views/admin/microsites/show.blade.php`
- `resources/views/admin/menus/form.blade.php`
- `resources/views/admin/menus/item-form.blade.php`
- `resources/views/admin/menus/show.blade.php`
