# Auditoría focalizada del sistema visual de Acerca

29/11/2026 · repositorio original · base DEMO 31dc175 / esquema 84. Inspección de fuentes propias; sin cambios en DEMO, producción ni persistencia. Esta auditoría no equivale a certificación WCAG de toda la plataforma.

## Recomendación

**Preparar fundamentos ahora; no persistir todavía paletas por organización.** El costo y riesgo principal no es guardar un color, sino resolver contexto, cascada y personalizaciones existentes. Este incremento introduce tokens semánticos únicamente en controles del portal/checador/gestión laboral, más ocho propuestas estáticas con contrastes medidos. No crea selector, tema oscuro operativo, preferencias ni migraciones.

## Inventario reproducible

`python scripts/ux-review/inventory.py` inspecciona CSS/JS/Blade/SVG propios en resources y public/assets. Excluye bundles de terceros y binarios; cuenta ocurrencias léxicas, no estilos computados ni colores únicos. JSON íntegro: [inventario — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

357 archivos; 71 contienen colores literales; 1689 ocurrencias; 35 degradados; 35 atributos style; 486 declaraciones de variables CSS. Las cifras describen la revisión local, incluido controls.css nuevo; no son una medición aislada de la versión publicada.

| Archivo | Colores directos | Degradados | style inline |
|---|---:|---:|---:|
| `resources/views/welcome.blade.php` | 246 | 0 | 7 |
| `public/assets/admin/loyalty.css` | 117 | 3 | 0 |
| `public/assets/admin/menu-editor.css` | 115 | 0 | 0 |
| `public/assets/admin/client-billing.css` | 83 | 7 | 0 |
| `public/assets/admin/polish.css` | 83 | 0 | 0 |
| `public/assets/admin/admin.css` | 82 | 2 | 0 |
| `public/assets/admin/cards.css` | 68 | 1 | 0 |
| `public/assets/landing/landing.css` | 63 | 4 | 0 |
| `public/assets/admin/subscription.css` | 56 | 6 | 0 |
| `public/assets/admin/dashboard.css` | 50 | 5 | 0 |
| `public/assets/employee/portal.css` | 50 | 0 | 0 |
| `public/assets/admin/plans.css` | 45 | 0 | 0 |
| `public/assets/admin/agenda-setup.css` | 32 | 0 | 0 |
| `public/assets/landing/product-demos.css` | 29 | 1 | 0 |
| `public/assets/employee/controls.css` | 28 | 0 | 0 |

## Centralización y duplicidades

- `public/assets/admin/admin.css`: tokens --violet, --blue, --charcoal, --muted, --line, --canvas, --card, --sidebar y --radius; layouts, botones, badges, formularios y menú. La base mistura valores semánticos con nombres de color. Botones globales y submit tienen degradados.
- `resources/views/layouts/admin.blade.php`, layouts públicos y employee: composición compartida; overrides por módulo y hojas sucesivas pueden ganar por especificidad.
- `public/assets/forms/forms.css`: errores, controles y foco; `App/Support/FormState` + directivas Blade: semántica/errores centralizados. Componentes `components/labor/{notice,state,advanced}` ofrecen estructura pero no un contrato completo de variantes de controles.
- `employee/portal.css`, `flow.css`, `labor.css`, `terminals.css`, `schedules.css`: repiten violeta, fondos, bordes y focus; los botones dinámicos de terminal no recibían la misma regla que main del portal. El nuevo controls.css acotado resuelve esta diferencia sin sustituir masivamente estilos comerciales.
- Billing/client-billing, planes, dashboard, suscripciones, tarjetas, fidelidad, agenda y menú tienen estilos propios. Hay tokens parciales (--billing-violet-dark, etc.), colores directos y degradados que no deben reemplazarse por búsqueda global.
- SVG de menús usan currentColor y pueden heredar tokens; logos/ilustraciones contienen identidad gráfica propia. Iconos de estado y series de gráficas requieren significado/color distinto de la marca. Las estadísticas de smart-links usan presentación propia; no basta cambiar --violet para hacer accesibles todas sus series.
- `welcome.blade.php` acumula estilos directos de contenido/presentación; micrositios y menú digital tienen personalizaciones comerciales. Mantenerlas fuera de este ajuste.
- No se encontró un sistema global operativo claro/oscuro en los layouts inspeccionados. Un token llamado dark o un sidebar oscuro no constituye un modo oscuro. El mockup oscuro de paletas no se anuncia como funcionalidad de producto.

## Clasificación de color

| Tipo | Ejemplos | Tratamiento |
|---|---|---|
| Marca Acerca | Violeta #7A3CFF, azul #00B4FF, logos | Identidad pública preservada; no convertir todo en color del cliente |
| Acción/selección | Botones primarios, enlaces, menú activo | Tokens semánticos verificados |
| Superficie/texto | Canvas #F6F7FB, blanco, #243047, gris secundario | Tokens de apariencia, distintos de marca |
| Semántica | Éxito, alerta, peligro, error, pendiente | Independiente de paleta; texto e iconos obligatorios |
| Corporativo existente | LoyaltyProgram.primary_color, Microsite.primary_color/secondary_color | Conservar contratos y datos; no sustituir por futura paleta sin decisión |
| Datos | Series/gráficas, calendarios, categorías | Paleta categórica y leyendas, sin reutilizar ciegamente primario |
| Compilación | admin_build_marker | Identificación de build; **no es marca ni preferencia** |

EmployeePortalBranding deriva actualmente del programa de fidelidad de la organización explícita y calcula tinta negra/blanca por contraste. Es una dependencia comercial existente, no un motor global de tema. Micrositios inyectan sus colores validados en variables de su propia página. No se alteraron esos datos ni comportamientos.

## Arquitectura propuesta

Catálogo cerrado de paletas con variante claro/oscuro: --brand-primary, --on-primary, --primary-hover, --primary-active, --surface-accent, --border, --text, --text-muted, --focus; colores de estados independientes. Un resolver servidor deberá producir un identificador de catálogo permitido, nunca CSS arbitrario ni estilos de otra empresa. Variables sobre el contenedor raíz del contexto; clases de producto fuera del ámbito conservan Acerca.

Separar **apariencia del usuario** (claro/oscuro/sistema) de **paleta corporativa** (organización). Una preferencia de usuario no concede acceso ni identifica organización. Resolver organización después de autorización y de forma explícita en cada respuesta. Nunca usar un último color global en localStorage como fuente de identidad. Cachés con clave de organización + versión del catálogo + apariencia; reset completo al cambiar de organización, logout o ausencia de contexto.

| Superficie | Regla futura |
|---|---|
| Cuenta multiempresa / cambio activo | Paleta sólo del contexto autorizado actual; probar A→B→sin contexto, pestañas simultáneas y vuelta atrás |
| Portal personal agregado | Identidad Acerca; tarjetas pueden identificar su empresa sin teñir globalmente toda la cuenta |
| Panel cliente | Paleta de organización activa comprobada; cambio atómico de tokens y contenido |
| Checador / terminal | Organización fijada por ruta/credencial autorizada; no por sesión administrativa anterior |
| Micrositios / menú digital | Mantener su contrato comercial y paletas existentes; migración/opt-in separada |
| Administración interna Acerca | Marca Acerca; el cliente consultado no cambia identidad del panel |
| Páginas públicas sin empresa | Marca pública Acerca; sin arrastrar preferencias corporativas |

## Paletas y accesibilidad

[Demostración estática](PALETAS_PROPUESTA.html): Acerca, Índigo, Azul, Petróleo, Bosque, Rosa, Terracota y Grafito. Ocho candidatos y 16 combinaciones claro/oscuro, con 144 pares calculados por luminancia sRGB: botón, hover, active, enlace, secundaria, texto, texto secundario, borde y foco. Estados éxito/pendiente/rechazo se verifican aparte y permanecen constantes. [Resultados exactos — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md); regeneración `python scripts/ux-review/palettes.py`.

Se aplicaron umbrales sin redondear de 4.5:1 para texto normal y 3:1 para límites/foco; la evaluación humana debe revisar también tamaño, contexto, zoom, alto contraste y percepción. [WCAG contraste de texto](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html), [contraste no textual](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html). Las tablas no certifican componentes que aún conservan colores directos. #00B4FF no debe usarse automáticamente como texto pequeño sobre blanco; comprobar el par efectivo.

## Alternativas, esfuerzo y estrategia

| Alternativa | Esfuerzo relativo | Riesgo / decisión |
|---|---|---|
| Posponer todo | Bajo ahora, deuda creciente | No resuelve controles inconsistentes; descartada |
| Fundamentos laborales + catálogo estático | Bajo/medio | **Aplicado localmente**; acotado, reversible, sin esquema |
| Tema corporativo para panel y checador | Medio/alto | Requiere resolver contexto, autorizaciones, cachés, elección/vigencia y pruebas A/B |
| Refactor global + oscuro + micrositios | Alto/muy alto | Cascada, gráficos, comerciales, emails/PDF y personalizaciones; no autorizar como sustitución masiva |

Secuencia: consolidar controles laborales → revisar galerías/aceptación → catálogo estable + resolver de contexto probado → persistencia acotada opt-in → incorporar módulos por separado. La persistencia futura puede requerir palette_key de organización y preferencia de apariencia del usuario, auditoría de cambios y política para organizaciones sin paleta; **ninguna migración creada ahora**. Dependencias frontend no son necesarias para tokens CSS; cartografía es una decisión independiente.

## Cartografía real: evaluación y recomendación

No se encontró un componente cartográfico propio reutilizable en el flujo laboral ni dependencia cartográfica declarada para él. El esquema SVG implementado no carga mapas, teselas, SDK ni solicitudes externas. Usa punto/radio y muestra puntual declarada; informa distancia, precisión y compatibilidad aproximada. No muestra calles o relieve y no se describe como mapa real.

| Alternativa | Costo / dependencia | Límites y decisión |
|---|---|---|
| SVG local actual | Sin proveedor ni dependencia nueva | Privacidad máxima, útil para radio/distancia; sin contexto callejero. **Implementado** |
| Mapa estático propio autorizado | Almacenamiento y actualización | Necesita licencia/atribución del archivo y georreferencia; sin solicitudes externas al usarlo |
| Leaflet alojado localmente + teselas contratadas | Biblioteca abierta y proveedor independiente | Adecuado para punto/círculo en móvil; una biblioteca no incluye licencia de datos ni servicio |
| MapLibre GL JS + teselas vectoriales propias/autorizadas | Mayor complejidad de estilos/GPU/hosting | Mejor base para vector/offline futuro, sujeto a dispositivos y licencias; no implementado |
| Teselas públicas OSM | Sin tarifa de acceso, servicio comunitario sin SLA | No usar como infraestructura comercial garantizada ni para descarga offline |

[Leaflet](https://leafletjs.com/) ofrece círculo, capas y gestos móviles; su [licencia BSD](https://github.com/Leaflet/Leaflet/blob/main/LICENSE) exige conservar avisos. [MapLibre BSD-3-Clause](https://github.com/maplibre/maplibre-gl-js/blob/main/LICENSE.txt) separa el motor de los datos/proveedor. Ambos pueden alojarse localmente; su uso no evita que las teselas revelen área consultada e IP al proveedor.

La [política de teselas OSM](https://operations.osmfoundation.org/policies/tiles/) exige atribución visible, caché conforme a cabeceras y Referer válido; prohíbe descarga masiva/offline y no ofrece SLA. Además, la política actual same-origin del checador no debe relajarse globalmente para satisfacer un proveedor. Requiere diseño y aprobación específicos, no copiar un ejemplo CDN.

Como referencia, [MapTiler Cloud](https://www.maptiler.com/cloud/pricing/) ofrece Flex desde USD 30/mes más tráfico adicional; [Free](https://www.maptiler.com/terms/cloud/) está limitado a usos no comerciales e investigación/desarrollo. Tarifas y cuotas deben reconfirmarse al contratar; no se contrató nada. Estimar visitas × teselas visibles × frecuencia, no sólo empleados. Offline exige licencia que permita almacenamiento/distribución, capacidad local, actualización y atribución; no se implementa ahora.

**Recomendación concreta:** conservar SVG en este incremento. Si la prueba física muestra necesidad de calles, aprobar por separado Leaflet autocontenido y un proveedor con cuota/límite de gasto explícitos, evaluación de privacidad, atribución y política de caché; mantener interfaz intercambiable de fondo. Si offline cartográfico se vuelve requisito aprobado, valorar teselas vectoriales propias/permitidas con MapLibre antes de contratar. No enviar posiciones de trabajadores en URLs, geocodificación o analítica por defecto. Incluso sin coordenadas explícitas, índices de tesela revelan área aproximada: solicitar autorización del tratamiento y destino. No se transmitieron coordenadas reales.
