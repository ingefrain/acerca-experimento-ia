# Correcciones de componentes y formularios V02

30/11/2026 · sólo local · **#0E7490 🧰** · esquema 91 sin nuevas migraciones.

## Resultado y conservación

Disponible en la **misma instancia http://localhost:8830/evaluacion-local**. Recarga la página para usar los recursos corregidos. No se reinició 8830, ni se cambió su APP_KEY, configuración privada, almacenamiento o IndexedDB. **136 tablas conservan sus conteos y hashes**, con una organización y dos cuentas ya existentes; no se presume una instancia vacía. El manifiesto privado permanece idéntico. Sesiones y datos de navegador no fueron borrados ni sustituidos. [Comprobación sin datos personales — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Se prepararon fuentes candidatas y se sirvieron primero en **8831 usando su base y sesiones existentes**, sin crear otra instancia de datos. Tras validar, se aplicaron **21 archivos con hashes idénticos** y 8831 regresó a su lanzador habitual. Se comprobó que su sesión autenticada continuó. La copia temporal se conserva como evidencia; no debe utilizarse como una nueva instancia. [Lista sellada — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [aplicación — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

No se modificaron checkout original, worktree auxiliar, acerca_dev, DEMO ni producción. No se ejecutaron migraciones persistentes, commits, push, publicaciones, pagos ni habilitaciones comerciales. 5.15 continúa pendiente.

## Causas y correcciones

| Problema | Causa | Corrección compartida |
|---|---|---|
| Buscador en dos filas | `.labor-management form` imponía grid también sobre el formulario de cabecera | Estilos de formularios y botones laborales acotados a su contenido. El buscador recupera su componente flex existente, sin excepciones ni `!important` nuevos |
| Asterisco aislado | `forms.js` insertaba un span separado dentro de etiquetas grid | Un solo bloque de texto por etiqueta; asterisco rojo al inicio, en línea con el texto. Checkbox/radio antes del asterisco y texto, incluso cuando el HTML antiguo tenía otro orden |
| Marcas antiguas/duplicadas | Convivían estrellas literales, spans y formularios actualizados por AJAX | Normalización central, inicialización repetible, seguimiento de required dinámico y conservación de controles, etiquetas y aria-hidden. Se ajusta también el componente switch compartido sin cambiar su contrato booleano |
| Formulario desproporcionado | La sección se extendía al ancho del panel | Contenedor máximo de 520 px y botón ajustado al contenido; responsive conservado |
| Código poco comprensible | Sólo pattern HTML, sin ayuda ni normalización en el alta local | Componente reutilizable con ejemplo, reglas dinámicas, mensajes españoles, conversión ASCII del valor real a mayúsculas, cursor conservado y comprobación diferida |

Se versionaron los enlaces de CSS por fecha de archivo, siguiendo el mecanismo existente; no se añadieron dependencias. Los campos vacíos comienzan con orientación neutral, sin mostrar una disponibilidad inventada. Los controles conservan required y validación del servidor; las marcas visuales no sustituyen esas reglas.

## Código y seguridad

`CompanyCode::normalized` reúne formato/normalización existentes. El laboratorio conserva **3–8** caracteres y `EmployeeNumbers::companyCode` conserva **3–12**. No se amplió el esquema ni se modificaron códigos asignados. Sólo letras ASCII a–z se convierten inequívocamente a A–Z; espacios interiores, acentos y símbolos se rechazan, sin eliminarlos silenciosamente. El backend conserva su normalización de extremos y mayúsculas.

GET `evaluacion-local/codigo-disponible`, nombre `labor.acceptance.code`: sesión autenticada, guardas del laboratorio, incorporador explícito activo y control **30 consultas/minuto por usuario**, separado del límite de creación. Respuesta correcta mínima `{"available": true|false}`, con `private, no-store`; sin nombres, IDs ni datos de otras empresas. Otros usuarios, incluso otro superadministrador no designado, no pueden consultar. Fuera del entorno autorizado queda cerrado.

El cliente espera 400 ms tras escribir, cancela consultas anteriores, descarta respuestas tardías, conserva caracteres inválidos y distingue pendiente/comprobando/disponible/no disponible/fallo. El fallo no produce un estado disponible; permite reconsultar o someterse a validación definitiva. Elegir un código disponible **no lo reserva**.

Al guardar se repiten autorización, normalización y comprobación. El índice UNIQUE existente es la autoridad frente a concurrencia; la transacción reintenta conflictos admitidos y captura la violación de unicidad con un mensaje del campo, sin exponer datos internos. Se conserva la recuperación por command_id. CSRF y Origin siguen efectivos.

## Laboratorio y producto definitivo

| Elemento | Naturaleza y procedimiento |
|---|---|
| `/evaluacion-local`: crear, habilitar y designar responsable | Exclusivo del laboratorio privado. Guarda organización ficticia, habilita evaluación mediante eventos y concede facultades temporales explícitas. No suscribe planes ni efectúa cobros |
| `/admin/organizations/create` | Formulario real de organización; `SaveOrganizationRequest`, `OrganizationController` y `OrganizationSlugService`. Genera/valida un slug público, **no el código laboral** |
| Incorporación comercial guiada | `ClientOnboardingController` y `ClientOnboardingService`: creación de organización/sucursal opcional, captación comercial, modalidad de prueba o suscripción administrativa autorizada, cargos sólo cuando proceden y activación de miembro. No se ejecutó ni alteró este flujo |
| Código laboral de organización | Formulario real de accesos del empleado; `EmployeeNumbers`, permiso de gestión de identidad y código inmutable una vez asignado. Reutiliza el nuevo componente de formato con límite 12, sin habilitar allí la consulta exclusiva del laboratorio |
| Cabecera, marcas obligatorias y estilos | Componentes compartidos de la aplicación, corregidos centralmente y comprobados también en el formulario comercial real |

No se añadió un formulario comercial artificial ni integración 5.15. Username y slug siguen sus contratos propios; no se les aplica conversión a mayúsculas. Otros códigos podrán reutilizar el componente sólo si sus contratos son compatibles.

## Pruebas realizadas

- **101 casos de regresión, 1.024 aserciones, cero fallos, errores u omitidos**: formularios, cobertura de envío, incorporación local, login unificado, identidad, vistas, recuperación de contraseña, administración y asistente. [XML — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- Última ejecución focalizada: **10 casos, 112 aserciones**, todos correctos, incluyendo dos casos adicionales de CSRF/Origin y consultas inválidas. Total: **103 casos distintos**; no se suman repeticiones como pruebas nuevas. [XML — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- Carrera de unicidad: intercalación determinista de una inserción competidora entre la consulta y el guardado; índice real rechaza duplicado y se comprueba la respuesta controlada/rollback. No se presenta como ensayo concurrente de PostgreSQL. No cambió el índice ni se repitieron laboratorios generales.
- Navegador real en 8831: buscador horizontal y alturas compatibles a **1440 y 1920 px**; formularios a **320/390/768/1440/1920 px**, sin desbordamiento horizontal. Asteriscos en input/select/textarea/checkbox, orden de checkbox, formularios dinámicos, eliminación de marca al retirar required y ausencia de duplicados.
- Código en minúsculas, pegado real, selección/cursor conservados, demasiado corto, caracteres inválidos conservados, disponible, duplicado, consulta fallida simulada, debounce y descarte de respuesta anterior tardía. Los estados pendiente/comprobando/disponible se observaron contra la consulta real.
- Login/logout real con cuenta ficticia de 8831, comparación de contraseñas e indicadores existentes, sin crear cuentas ni organizaciones de prueba adicionales. [Registro — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

La primera ejecución falló por traducciones omitidas en la copia candidata y fixtures nuevos mal preparados (token CSRF, campo no mass-assignable y ejemplo de 13 caracteres). Se corrigió la preparación, manteniendo middleware y reglas, y se repitieron las pruebas afectadas. La aplicación habitual no sufrió esos fallos de la copia temporal.

## Evidencias y siguiente paso

**55 capturas**, once estados a cinco anchos, con antes/después de incorporación y formulario comercial. [Comparación directa](ux/componentes-v02-20261130/REFERENCIA.html), [galería permanente](GALERIA_UX.html), [manual actualizado](manual/ACEPTACION_DESDE_CERO_V02.md). Las capturas muestran datos ficticios de 8831, no información de la aceptación del propietario.

Puedes continuar la aceptación en 8830 conservando tus avances. No hay otra fase ni publicación preparada. La revisión humana de lectura de pantalla y dispositivo físico complementa las comprobaciones automatizadas.
