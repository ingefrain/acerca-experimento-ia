# Consolidación UX/UI y aceptación desde cero V02

## Resultado y acceso

Implementación concluida exclusivamente en `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\site`. Nueva evaluación persistente: **http://localhost:8830/evaluacion-local**. Credenciales únicamente en `C:\Users\ing_e\AppData\Local\Acerca\aceptacion-v02-20261129\owner\ACCESOS_PRIVADOS.txt`.

El [manual consolidado V02](manual/ACEPTACION_DESDE_CERO_V02.md) permite comenzar sin consultar informes anteriores. [Referencia de ocho interfaces principales](ux/aceptacion-v02-20261129/REFERENCIA.html) y [galería permanente](GALERIA_UX.html): administración a 1440 px por defecto y operación a 390 px, con selector de las cuatro resoluciones.

Marcador local **#166534 🌿** en fuente. Esquema existente **91**; ninguna migración nueva. Se inicializaron exclusivamente las dos bases nuevas autorizadas, owner y verificación, sin reutilizar bases anteriores. No hay paquete candidato ni publicación preparada.

## Conservación e identidades

| Entorno | Estado al cierre |
|---|---|
| 8830, propietario V02 | Un administrador; cero organizaciones, empleados, relaciones, obras, puntos, placas, marcajes, declaraciones offline y decisiones de ajuste |
| 8831, verificación V02 | Una organización ficticia, cuatro cuentas, dos empleados, una relación, una obra, dos puntos y una placa; seis marcajes online, ocho declaraciones offline y tres decisiones de ajuste |
| 8810 | Evaluación histórica sustituida; archivos, base, clave, sesiones y datos del navegador conservados; login HTTP 200 |
| 8820 | Datos e identidad anteriores conservados; usa la copia de código que recibió el refinamiento expresamente autorizado; login HTTP 200 |
| Checkout original | 1.473 archivos de fuente comparados con su baseline, ninguno modificado |
| Worktree auxiliar / acerca_dev | Sin operaciones de escritura ni conexión a la base |
| DEMO / producción | Sin conexiones, cambios, despliegues ni validaciones remotas durante esta intervención |

Owner y verificación tienen bases, claves, identidades, cookies y almacenamiento separados. Ambas guardas bloquean otras conexiones antes de PDO. Los cuatro servidores escuchan sólo en 127.0.0.1. Se ejercitaron Stop/Start de **owner V02** y se repitieron los conteos: sin pérdida de estado ni datos de prueba. No se reiniciaron las instancias anteriores.

Evidencias: [owner antes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [owner después — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [verificación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [aislamiento y HTTP — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [conservación de fuentes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

## Cambios implementados

- Principio permanente en AGENTS, decisiones y Plan Maestro: Desktop First para administración; Mobile First para trabajador/residente; responsive en ambos.
- Componentes `x-labor.dialog` y `x-labor.notifications`, coherentes con Agenda y los tokens existentes. Confirmación verde accesible, cierre manual y aproximadamente cinco segundos; errores y resultados desconocidos persistentes. Comprobantes e incidencias siguen visibles.
- Patrón progresivo `admin-ux.js`: fetch sobre rutas Laravel, confirmación explícita del servidor, cierre de modal y refresco de región; sin SPA ni dependencias. Conserva CSRF, Origin, permisos y contratos del dominio. Las páginas y formularios normales siguen disponibles donde corresponde; Horarios conserva la revisión JavaScript ya existente.
- Empleados: orden alfabético, búsqueda por nombre/número, filtros de padrón/patronal, veinte filas por página, información de relaciones/horario, alta en modal y edición desde ficha. Número automático, preselecciones autorizadas y fecha real sin inventarla. Selección opcional de relación/horario.
- Obras: listado de quince filas con búsqueda/estado, ficha, indicadores reales, tablas en escritorio y presentación compacta móvil. Alta, corrección de nombre, punto, generación/reasignación de placa y asignaciones en modales AJAX.
- Corrección Sorana→Soriana mediante servicio autorizado: bloqueo transaccional, revisión concurrente, auditoría del nombre anterior/nuevo y motivo. Conserva identificadores, asignaciones y comprobantes originales. Sin ampliación de esquema ni ciclo de vida nuevo.
- QR/NFC centrado en modal, identificación de obra/punto, copiar enlace y apertura explícita en otra pestaña. Su consulta no crea marcajes. No se programa NFC ni se expone localhost.
- Preparación general compacta con siguiente acción y detalle progresivo. La ficha separa preparación por obra/persona, contempla política geográfica y no exige todos los métodos opcionales.
- Horarios conserva editor general, diferencias por día, nocturnidad, zonas mexicanas, opciones avanzadas, sello y revisión previa; guardar actualiza listado por AJAX. Privacidad conserva generador reutilizado y versiones/constancias.
- Autorización de navegadores usa la confirmación asíncrona compartida. Conciliación mantiene las APIs y sus permisos, ahora dentro del panel administrativo mediante la ruta existente `labor.offline.review`. La página estática anterior sigue como compatibilidad; el service worker conserva su ámbito `/laboral-offline/`.
- El perfil del panel identifica facultades laborales expresas dentro del contexto laboral; no modifica roles ni permisos comerciales.

El inventario acumulado de **81 diferencias de fuentes** frente al original es documental y de sólo lectura: [incorporacion.json — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Incluye refinamientos anteriores; no es un paquete listo para publicar. El comprobador devuelve MATCH y no copia, prepara índice ni realiza Git.

## Pruebas y recorrido real

**221 casos distintos aprobados**, contando sin duplicar las ejecuciones de esta intervención:

| Ejecución | Casos | Aserciones | Resultado |
|---|---:|---:|---|
| Navegación y configuración inicial | 33 | 454 | Correcto |
| Contratos AJAX/horarios y configuración | 67 | 457 | Correcto |
| Regresión afectada: acceso, navegación, privacidad, centros, vinculación, checado, descansos, terminales, jornadas, incidencias y offline | 172 | 1.701 | Correcto |
| Suite V02 final, incluyendo paginación y Origin ajeno | 11 | 94 | Correcto |

SQLite en memoria y APP_KEY efímera para PHPUnit. No se probaron nuevas migraciones ni PostgreSQL porque este incremento es UX sobre esquema existente. Los XML y [resumen deduplicado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) conservan la evidencia. No se repitió la suite integral tras cada ajuste.

Recorrido ejecutado en Edge headless, DOM real, sólo **8831**, sin insertar el negocio por SQL:

| Paso | Evidencia obtenida |
|---|---|
| 1–3 Organización, evaluación y responsable | Creación desde formulario y facultades explícitas; confirmación de contraseña |
| 4–6 Patronal, aviso ficticio y horario | Versiones y vigencia; guardar horario con revisión/sello y actualización sin recarga |
| 7 Empleado | Preselecciones, fecha vacía, error contextual conservado y alta confirmada |
| 8–11 Obra, nombre, punto/placa y asignación | Modales reales, Sorana→Soriana, historial conservado y consulta administrativa QR |
| 12 Cuenta personal | Invitación, comprobación y aceptación del titular |
| 13 Navegador | Solicitud del titular y aprobación desde otro perfil; emisión en el navegador original |
| 14 Checado | Entrada, descanso, regreso y salida; pérdida de respuesta recuperada con el mismo comando; dos botones horizontales 320/390 |
| 15–16 Jornadas e incidencias | Cálculo, declaración explícita del titular y admisión por otra persona |
| 17 Colectiva/offline | Dos marcajes colectivos online; cuatro declaraciones durables sin conexión, sincronización, conciliación independiente y cuatro recibos incorporados recuperados en el dispositivo |

Además: búsqueda AJAX sin nueva navegación, edición de empleado con revisión actualizada, Escape/cancelación y conservación de datos, foco de retorno, cierre manual/automático del toast, ausencia de duplicados, exposición de errores del servidor, permisos y rechazo de Origin ajeno. La credencial laboral siguió funcionando después del logout; abrir el checador no creó eventos adicionales.

Ante respuesta perdida del alta de empleado, se reintentó exactamente el mismo comando y quedó un solo registro. Ante respuesta perdida de creación de punto, se bloqueó el reenvío y la consulta comprobó el punto ya guardado. No hubo reenvío automático con identificador nuevo. Una simulación exclusivamente cliente verificó además que un reintento con respuesta 422 vuelve a habilitar los campos originales conservados, sin crear registros.

## Evidencia visual

**216 PNG en 54 estados**, cada uno a 320, 390, 768 y 1440 px; incluyen veinte imágenes de referencia anterior. Sin desbordamiento horizontal del viewport. Las tablas extensas pueden desplazarse dentro de su región a anchos intermedios. En móvil las modales ocupan la pantalla y mantienen sus acciones accesibles, con un solo desplazamiento del diálogo.

La galería conserva históricos: **389 interfaces, 33 comparaciones antes/después**. Se comprobaron **2.047 enlaces/imágenes locales**, filtros, teclado y ancho contextual. Las ocho referencias principales son capturas reales, no un nuevo lote de mockups. [Registro del navegador — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

[Listado administrativo refinado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)
[Conciliación dentro del panel — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md)

## Incidencias del ensayo y correcciones

- La primera ejecución de regresiones arrancó sin APP_KEY por ser una copia sin `.env`; fallaron 131 casos por el mismo requisito de arranque. Se repitió con clave aleatoria efímera, sin tocar claves persistentes: 172/172 correctos.
- Se corrigió la limpieza del diálogo de revisión de Horarios al coexistir con el formulario de parámetros; el guardado sellado e idempotente pasó.
- La tabla de obras desbordó a 768 px: quedó dentro de su región desplazable. El filtro administrativo pasó a una fila flexible de escritorio.
- La modal móvil heredaba el límite de altura anterior: se corrigió su especificidad y bloqueo del scroll de fondo. La etiqueta de conciliación desbordaba a 320 px: ahora envuelve el texto.
- El arnés intentó conservar una solicitud de vinculación después de cerrar su sesión: el comportamiento seguro del producto la dejó inaccesible. Se validó correctamente con dos perfiles separados y se incorporó esta instrucción al manual.
- En captura colectiva, una espera del arnés se adelantó a la liberación de la operación previa. Se reanudó desde los hechos ya confirmados; no se repitieron lotes. Primer recorrido: seis marcajes online y cuatro declaraciones offline. La revisión visual final detectó acentos mal codificados en review.js; se corrigió la codificación y se repitió únicamente un segundo ciclo offline/conciliación para regenerar sus capturas. Resultado total: seis marcajes online, ocho declaraciones offline y tres decisiones de ajuste, conservando ambos ciclos.

## Límites y pendientes

La aceptación humana comienza en **8830 vacío**, con el manual V02 y accesos privados. No se verificaron teléfonos físicos, lectores de pantalla reales ni QR/NFC externo; las pruebas de accesibilidad automatizadas no constituyen certificación.

No toda configuración se convirtió a AJAX: se aplicó el patrón en operaciones compatibles del alcance; identidad, avisos jurídicos, revisión de jornadas y operaciones complejas conservan sus pasos explícitos. Las confirmaciones laborales y advertencias offline no desaparecen como toast.

Se mantienen pendientes y sin botones simulados: ciclo de vida ampliado de obras, confirmación bilateral/5.12, 5.11B, nómina, pagos y Web Push real. Horarios sigue siendo 5.09. No hay autenticación nueva, permiso nuevo, cambio comercial ni nueva migración.

DEMO y producción conservan su situación previamente documentada, **sin verificación remota en esta intervención**. No hubo commits, push, despliegues, resets de instancias previas, incorporación automática al original ni preparación de publicación.
