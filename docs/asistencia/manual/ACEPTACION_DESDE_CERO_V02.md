# Aceptación desde cero V02 — Checador Acerca

**Sólo local · esquema 91 · marcador #0369A1 📋.** Esta es la nueva evaluación del propietario. Sustituye el recorrido de 8810, cuya información se conserva. Las imágenes muestran otra empresa ficticia en la instancia de verificación; tu instancia comenzó vacía y ahora conserva los avances de tu aceptación.

## 1. Abrir, detener y continuar otro día

Abre **http://localhost:8830/evaluacion-local**. Selecciona **Nombre de usuario** en el login. Los accesos iniciales están exclusivamente en:

`C:\Users\ing_e\AppData\Local\Acerca\aceptacion-v02-20261129\owner\ACCESOS_PRIVADOS.txt`

No copies contraseñas ni enlaces de invitación a informes o grabaciones. La entrega inicial contenía sólo un administrador ficticio. Conserva las organizaciones, cuentas y demás avances que hayas creado; no reinicialices la evaluación. No uses 8831: contiene el recorrido automatizado.

En PowerShell:

```powershell
Set-Location C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\site
& .\scripts\acceptance-v02\Start-V02.ps1 -Kind owner
# Al terminar, después de guardar y sincronizar:
& .\scripts\acceptance-v02\Stop-V02.ps1 -Kind owner
```

Para continuar, ejecuta Start otra vez y abre la misma URL. No hay reset ni migración al reiniciar. Conserva la carpeta privada completa, el mismo origen localhost:8830 y los datos del navegador. Si el puerto está ocupado, el script no sustituye procesos. No ejecutes init otra vez ni borres bases, APP_KEY, sesiones o IndexedDB.

## 2. Crear empresa y responsable

1. Revisa primero el listado **Empresas ficticias**. Si tu empresa ya existe, abre su nombre o fila y continúa; no la recrees. Para una nueva, pulsa **Nueva empresa**: en su modal escribe una denominación con «Ficticia» y un código nuevo; confirma el uso de datos inventados y la autorización de evaluación; pulsa **Crear y habilitar evaluación**. Se realizan ambas operaciones juntas. El código de esta evaluación admite **3 a 8 caracteres**, debe empezar con una letra A–Z y continuar únicamente con letras o números, sin espacios, acentos ni símbolos. Ejemplos: **FICTICIA**, **OBRA123**, **GUIA**. Al escribir o pegar `ficticia`, el valor real pasa a `FICTICIA` conservando el cursor; los caracteres inválidos se señalan, no se eliminan.

   Los indicadores revisan longitud, primera letra y caracteres. Con formato válido se consulta automáticamente después de una breve pausa: **Comprobando**, **Disponible**, **No disponible** o **Comprobación fallida**. Una consulta fallida no significa disponible: vuelve a comprobar o permite que el servidor valide al guardar. «Disponible» no reserva el código; otra alta puede ocuparlo antes de confirmar. Si ya está usado, elige otro. El backend normaliza y verifica incluso sin JavaScript. Esta consulta sólo funciona para el incorporador autorizado, no es pública.

   El alta comercial habitual usa un slug público distinto; la configuración definitiva del **código laboral** admite **3 a 12 caracteres** y conserva el código ya asignado. No confundir esos contratos ni usar este laboratorio para contratar servicios. [Diferencias y comprobaciones](../CORRECCIONES_COMPONENTES_FORMULARIOS_V02.md).
2. Abre la ficha mediante el enlace de su nombre. Una empresa nueva ya queda habilitada. Sólo si una empresa anterior está pendiente, pulsa **Habilitar evaluación** y confirma. No habilita empresas reales ni modifica productos comerciales.
3. En la ficha habilitada pulsa **Designar responsable**: en el modal introduce nombre, usuario, contraseña y su confirmación. Guarda los accesos privadamente. La persona nueva recibe el perfil Responsable laboral por 30 días, sin facultades extraordinarias de resolver, corregir estados, recuperar offline o delegar. No se deducen del rol comercial. Las cuentas anteriores conservan sus facultades; no necesitas recrear tu responsable.
4. Cierra sesión e ingresa con esa persona responsable. Abre **Operación → Control de asistencia**.

[Empresas existentes en verificación — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

### Qué cuenta usar y cómo cambiar

| Cuenta | Para qué sirve |
| --- | --- |
| Administrador interno / incorporador | Crea y habilita la empresa ficticia, comprueba y concede facultades. No puede consultar expedientes por ser administrador. |
| Responsable laboral | Configura equipo, privacidad, horarios, obras y operación dentro de sus facultades. La evaluación habilitada no requiere contratar suscripción. |
| Residente | Opera la obra expresamente autorizada y propone aclaraciones; no resuelve incidencias ni corrige estados. |
| Trabajador | Consulta su portal y registra hechos con su identidad/credencial autorizada; no administra la empresa. |

Guarda los formularios y sincroniza las operaciones pendientes. Pulsa **Cerrar sesión y cambiar de cuenta** (o **Salir**), vuelve al login y usa el nombre de usuario de la cuenta requerida. No compartas credenciales ni confundas el logout de cuenta con revocar una credencial laboral. Mantén el mismo origen y perfil de navegador para conservar evidencia offline; no borres sus datos.

Al entrar como responsable verás **Evaluación local habilitada**. No necesitas comprar un plan para usar las funciones laborales expresamente autorizadas. Ese aviso no habilita servicios comerciales. El administrador sin facultades recibe una explicación breve, sin 0/0 ni tarjetas «Sin visibilidad».

[Responsable de evaluación — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

### Administrar accesos por usuario

Desde la ficha de empresa pulsa **Administrar accesos**. Busca por nombre o usuario: cada fila es una persona, aunque tenga numerosas facultades. Usa la paginación inferior; conserva la búsqueda. Abre el nombre o la fila (el enlace admite teclado y otra pestaña).

La ficha muestra exclusivamente sus concesiones en esa organización, agrupadas por organización, patronal, obra o relación. **Consultar concesiones individuales** despliega estado y vencimiento exacto. Un perfil es una referencia de presentación: si faltan facultades o hay adicionales, se indica una configuración personalizada; no es un rol nuevo.

[Accesos por usuario — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Ámbitos de una persona — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

Pulsa **Asignar perfil o facultades**. Desde la ficha ya está seleccionada esa persona. Desde el listado, selecciona cuenta personal activa y miembro de la organización; no se crean membresías desde este formulario ni se permite autoasignación indebida. Los perfiles Responsable laboral, Residente de obra, Recursos Humanos y Consulta y auditoría reúnen facultades existentes. Para residente indica patronal/obra coincidentes. Avanzado permite facultades específicas justificadas; resolver aclaraciones y corregir estado son poderes separados, no implícitos del residente.

Selecciona **Último día de vigencia** (termina a las 00:00 del día siguiente en la zona mostrada), o un instante preciso en avanzado. **Hasta que sea revocado aún no está disponible**: requiere ampliar el contrato. No se modificaron tus fechas anteriores ni se simula permanencia con fechas lejanas.

Continúa a la revisión: comprueba persona, ámbito, vigencia, facultades nuevas y ya cubiertas. Las cubiertas **no se duplican ni extienden**, aunque venzan antes de la fecha solicitada. Confirma sólo tras revisar ese efecto. Si cambian las concesiones o caduca la revisión, vuelve a revisar. Ante respuesta perdida consulta la ficha antes de repetir.

[Revisión del efecto — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

Para revocar, despliega las concesiones individuales y elige **Revocar esta concesión** cuando tengas autorización. La confirmación identifica persona, facultad, ámbito y vencimiento: esa concesión y todas sus delegaciones dejan de autorizar. Otros accesos independientes se conservan y pueden seguir cubriendo la misma facultad. No existe una revocación global implícita del perfil.

### Guion breve para tutorial

1. Mostrar listado, filtros y enlace de una empresa existente; no recrearla.
2. Crear una empresa ficticia con las dos confirmaciones; comprobar habilitación inmediata. Mostrar la alternativa manual sólo con una empresa anterior pendiente.
3. Designar responsable, ocultando credenciales; cambiar de cuenta y mostrar evaluación habilitada.
4. Volver como incorporador a Administrar accesos: una persona por fila, búsqueda, páginas y ámbitos.
5. Revisar un perfil parcialmente cubierto; explicar nuevas/cubiertas, fecha y ausencia de renovación automática.
6. En 8831 mostrar una revocación individual y sus consecuencias; no alterar los permisos reales de la aceptación para grabar.

[Capturas en cinco anchos](../ux/accesos-v02-20261130/REFERENCIA.html) · [Informe](../CONVENCIONES_ACCESOS_V02.md) · [Vigencia indefinida pendiente](../PROPUESTA_VIGENCIA_INDEFINIDA_ACCESOS.md).

## 3. Preparación general y asistente de obras

**Preparar Control de asistencia** resume las comprobaciones visibles y propone una siguiente acción. Expande el detalle cuando lo necesites. La preparación general, por obra y por trabajador son contextos distintos; completar configuración no acredita presencia física ni cumplimiento jurídico.

El menú superior agrupa **Equipo**, **Organización**, **Operación**, **Revisión** y **Preferencias**. Sólo muestra lo permitido para la cuenta. En móvil el panel conserva su menú lateral plegable; el portal personal conserva su hamburguesa.

[Asistente compacto — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

### Preparar una obra paso a paso — disponible localmente

En el panel pulsa **Preparar una obra**, o abre **Organización → Preparar una obra**. También puedes entrar desde la lista de obras y usar **Continuar configuración** en su ficha. Este recorrido se mantiene dentro del panel, con una actividad principal a la vez.

1. **Obra:** reutiliza una existente o crea una nueva. Si falta la entidad patronal y tienes permiso, créala en la modal del mismo paso, con fecha explícita.
2. **Lugar y método:** selecciona o crea un punto de asistencia; elige teléfono personal, terminal portátil, kiosco o preparar sólo la obra por ahora. Los métodos actuales en sitio requieren punto y placa; elegir un método no activa un dispositivo.
3. **Placa:** consulta la existente sin duplicarla, genera una o reasigna una autorizada. La reasignación conserva historia y exige facultades en origen y destino. No necesitas imprimir QR para captura asistida.
4. **Ubicación:** si es opcional, continúa. Si la empresa la exige, configura una geocerca válida. **Revisar configuración de ubicación** abre el formulario habitual dentro del asistente; la política es empresarial, aunque aquí configures esta obra. Las coordenadas de las capturas son ficticias.
5. **Trabajadores:** registra una persona en la modal y repite el alta para las demás; la patronal y el horario únicos se sugieren sin obligarlos. Puedes crear o asignar un horario dentro del mismo recorrido. Para una persona existente utiliza la búsqueda por nombre/número, páginas y **Revisar relación**. Una persona sin relación puede incorporarse sin duplicar su ficha. Cuando la política es **Cualquier centro activo**, no hay asignación redundante. En política específica, registra la vigencia de esta obra.
6. **Método:** revisa la elección. La preferencia del recorrido no emite credenciales, vincula navegadores ni activa terminales.
7. **Resumen:** distingue datos guardados, pendientes indispensables, revisión autorizada, recomendaciones, opcionales y **Prueba operativa pendiente**. Puedes consultar la obra o abrir la prueba cuando exista placa; abrirla no registra asistencia por sí solo.

[Alta dentro del asistente — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Resumen real — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

**Pausar:** «Guardar lugar y salir» recuerda sólo la ubicación del recorrido en este navegador; no guarda formularios pendientes. Confirma o descarta los cambios antes de salir. Después abre «Continuar mi última configuración» o la obra existente. Se consulta de nuevo lo realmente persistido; cancelar no elimina objetos ya guardados. Sin almacenamiento local, puedes retomar desde la ficha. La preferencia de método no es configuración empresarial persistida.

**Errores:** corrige los campos sin repetir altas confirmadas. Si el resultado es desconocido, conserva la pantalla y usa **Reintentar el mismo comando** únicamente cuando se ofrezca; para operaciones sin reintento seguro consulta el resultado antes de actuar. Nunca generes un comando nuevo para una respuesta incierta. Si cambiaste de organización en el panel, selecciona explícitamente la correcta para dar de alta personal.

**Grabación sugerida (datos ficticios):** mostrar entrada al asistente; reutilizar/crear obra; crear punto y consultar placa; explicar ubicación opcional/obligatoria; alta o reutilización de una persona; salir y retomar; cerrar con pendientes reales. Grabar escritorio primero y una comprobación móvil; no mostrar accesos, credenciales, enlaces de invitación ni atribuir cumplimiento jurídico. [Capturas a cuatro anchos](../ux/asistente-obras-20261130/REFERENCIA.html).

La configuración integral de empresa, preparación de dispositivos y CSV no se presentan como nuevos asistentes terminados. La incorporación empresarial existente continúa en el paso 2 de este manual. **Importar trabajadores sigue siendo una propuesta**, con [prototipo navegable](../ux/importacion-csv-20261130/index.html), sin carga de archivos ni escritura.

## 4. Entidad patronal y aviso ficticio

En **Equipo → Entidades patronales**, crea la entidad y su identidad con fecha de vigencia explícita. Usa únicamente datos ficticios.

En **Organización → Avisos de privacidad**, abre la patronal. Puedes redactar el borrador o utilizar el generador existente dentro del panel; revisa el contenido antes de publicarlo en esta evaluación. Identifícalo como **AVISO FICTICIO**, sin presentarlo como texto jurídico definitivo. Guarda el borrador, revisa su vigencia y confirma la publicación local. Versiones y constancias anteriores se conservan. El trabajador registrará la recepción posteriormente; no equivale a conformidad con jornadas.

[Aviso ficticio — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 5. Horario general

1. En **Organización → Horarios**, asigna un nombre comprensible y elige la zona mexicana correspondiente.
2. Selecciona días laborales, entrada y salida. Para horario nocturno indica expresamente salida al día siguiente. **Personalizar por día** permite diferencias semanales.
3. Elige el descanso: **Sin descanso programado**, **Fijo: inicio y regreso** o **Flexible: minutos acumulables**. Sólo aparecen los campos pertinentes. Ejemplos ficticios: 14:00–16:00 fijo o 60 minutos flexibles.
4. Sin trabajadores, usa **Guardar horario disponible sin asignar**. Con trabajadores, selecciona **Crear horario y asignar** (o **Guardar cambios y asignar** al editar), elige personas y fecha de vigencia.
5. Pulsa **Revisar y continuar**, verifica el efecto y confirma. La modal se cierra sólo tras confirmación real y el listado se actualiza sin recarga completa.

La configuración corresponde a **5.09**. Las nuevas asignaciones se programan hacia adelante: incorporar un trabajador con horario lo aplica desde mañana o desde un ingreso posterior. Hoy puede aparecer sin horario actual. No cambies el reloj ni inventes una fecha histórica para adelantarlo. Puedes consultar las vigencias en Horarios. Tolerancias y opciones especializadas permanecen en **Configuración avanzada**.

[Horario general — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 6. Registrar y editar empleados

En **Equipo → Empleados**, usa la búsqueda por nombre o número y los filtros de padrón/patronal. El listado es alfabético y paginado.

Pulsa **Nuevo empleado**. El número es automático por defecto; una sola patronal autorizada y un solo horario compatible se preseleccionan. Puedes elegir **Sin relación por ahora** o no asignar horario. **Fecha de ingreso a la empresa** es el comienzo real de la relación ficticia que estás declarando, no la fecha de creación de la cuenta: el campo no se rellena silenciosamente. Guarda con **Guardar empleado**.

**Consultar y editar** abre la ficha; **Editar empleado** permite corregir los datos autorizados. Los errores permanecen junto al formulario y conservan lo escrito. Cancelar o Escape pregunta antes de descartar cambios. El éxito ordinario aparece en verde y desaparece aproximadamente a los cinco segundos; también puedes cerrarlo.

[Listado administrativo — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Alta compartida — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 7. Crear obra, corregir nombre y preparar el punto

En **Organización → Obras, puntos y placas**, pulsa **Nueva obra**. Indica nombre, tipo y patronal; **Guardar obra** abre su ficha.

Para probar la corrección, escribe Sorana Ficticia y luego usa **Editar obra**: cambia a Soriana Ficticia, explica el motivo y pulsa **Guardar nombre**. Conserva el mismo centro, placas y asignaciones. Los comprobantes anteriores mantienen el contexto original y la corrección queda auditada. Si otra persona modificó el centro, consulta de nuevo antes de guardar.

En la ficha:

- **Agregar punto** → nombre → **Guardar punto**.
- **Generar o reasignar placa** → punto de destino → **Guardar placa**. Una reasignación necesita autorización sobre origen y destino.
- **Configurar centros permitidos** → centros específicos o cualquier centro activo de la misma patronal.
- **Asignar trabajador** → relación y fechas explícitas → **Guardar configuración**.

Una asignación de centro no concede cuenta ni horario. El indicador usa política/vigencia reales dentro del alcance. Si la política exige geocerca, **Ubicación de checado** permite revisarla; no se exige cuando está apagada. Configura sólo los medios que vas a usar. No hay botones nuevos de finalización, archivo, desarchivo o reactivación: ese ciclo de vida sigue propuesto.

[Obras — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Ficha y preparación — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 8. Consultar QR/NFC

**Ver QR / NFC** abre una modal con obra y punto. **Copiar enlace** copia la página de la placa; **Abrir checador ↗** abre una pestaña operativa explícita. Consultar el QR o abrir la página no crea marcajes. No se escribe una etiqueta NFC automáticamente.

En localhost el enlace funciona sólo en este equipo. Escanearlo desde otro teléfono no alcanza este servidor. No lo expongas a Internet ni a la red para esta aceptación. Una prueba física externa requiere otro alcance autorizado.

[Consulta administrativa de placa — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 9. Incorporar cuenta y aceptar asociación

Prepara **dos perfiles de navegador distintos**: responsable y trabajador. No basta otra pestaña del mismo perfil, porque comparte sesión.

1. Responsable: **Equipo → Invitaciones y accesos → Incorporación**. Selecciona el registro del empleado, el canal QR y la comprobación requerida. Entrega el enlace temporal privadamente; no grabes su QR ni token.
2. Trabajador: abre el enlace en su perfil, crea su cuenta y completa la incorporación.
3. Responsable: en la ficha del empleado, comprueba al titular y **Proponer asociación comprobada**, con método y nota explícitos.
4. Trabajador: en **Mi expediente**, acepta con su contraseña. Consulta **Mis avisos y recibos** y registra la recepción del aviso ficticio.

[Expediente aceptado — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 10. Vincular el navegador

Trabajador: abre **Mi navegador de checado**, escribe un nombre reconocible, confirma y pulsa **Solicitar vinculación**. Conserva esa sesión abierta.

Responsable, en otro perfil: **Operación → Vinculaciones** → **Autorizar**. La cola se actualiza asíncronamente al confirmar el servidor.

Trabajador, en el navegador original: **Actualizar estado** → **Finalizar vinculación en este navegador**. Si cerraste la sesión mientras la solicitud estaba pendiente, solicita otra desde ese navegador; no copies cookies ni secretos. El cierre de sesión posterior a emitir la credencial no la revoca por sí mismo.

## 11. Checar y consultar comprobantes

Abre el enlace de placa en el navegador vinculado. Usa las acciones que corresponden al estado:

| Estado | Acciones |
|---|---|
| Sin jornada activa | Registrar entrada |
| Jornada activa | Iniciar descanso y Registrar salida |
| Descanso en curso | Finalizar descanso |

Después del regreso puedes iniciar otro descanso o salir. Las dos acciones mantienen igual ancho/altura en una fila a 320 y 390 px. Horario y consumo son información prevista/registrada/estimada; no bloquean declarar hechos reales ni producen eventos automáticos.

Consulta el comprobante confirmado y el historial. Si se pierde la respuesta, utiliza **Consultar o reintentar el mismo checado**; no generes otro comando para reemplazarlo.

[Checador activo — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 12. Jornadas e incidencias

Responsable: **Revisión → Jornadas**, ejecuta el cálculo disponible y consulta la interpretación. Trabajador: **Mis jornadas** y **Mis aclaraciones** permiten consultar o declarar una omisión con horas explícitas.

El responsable revisa la incidencia y el impacto antes de admitir/rechazar. No puede resolver su propia relación. Los originales no se reescriben. La corrección del estado operativo es una operación separada; una admisión no constituye nómina, sanción o aceptación bilateral.

[Jornadas administrativas — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 13. Captura colectiva y offline

1. Responsable/residente autorizado: en **Operación → Terminales**, activa una terminal **portátil** para el punto.
2. En **Operación → Captura colectiva y offline**, consulta trabajadores, selecciona y prepara el dispositivo con conexión. Espera a que termine la operación antes de cambiar de modo.
3. **Marcaje asistido online**: selecciona acción y personas disponibles, continúa, confirma y revisa cada resultado.
4. **Declaración offline**: con preparación vigente, conserva esta pantalla abierta al desconectar. Captura entrada, descanso, regreso y salida. Los registros quedan en este dispositivo, pendientes de sincronización.
5. Reconecta y usa **Sincronizar / recuperar resultados** si es necesario. **Recibido · pendiente de revisión** todavía no es incorporado.
6. Otra persona con facultades independientes abre **Revisión → Conciliación offline** en el panel. Selecciona conjuntos compatibles, pulsa **Revisar efecto de la selección**, revisa Antes/Después y selecciona expresamente los autorizables. **Continuar con la admisión** abre la confirmación **Admitir conjuntos**.
7. Vuelve al dispositivo del residente y sincroniza para recuperar comprobantes incorporados. Los originales se conservan. Para este ensayo puedes designar una segunda responsable ficticia desde el incorporador.

[Captura en dispositivo — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Conciliación en el panel — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 14. Contingencias

- **Error de formulario:** corrige el campo indicado; la modal y los datos permanecen.
- **Resultado administrativo desconocido:** consulta el resultado en otra pestaña. Sólo los formularios con contrato idempotente ofrecen **Reintentar el mismo comando**, conservando su contenido original. Sin ese contrato se bloquea el reenvío; consulta antes de repetir.
- **Revisión concurrente:** vuelve a consultar el registro. No fuerces una revisión anterior.
- **Sesión o permiso vencido:** conserva la evidencia y vuelve a autenticarte o solicita revisión al responsable. Una interfaz visible no concede permisos.
- **Offline:** no borres IndexedDB, datos de sitio ni perfiles. Recargar puede exigir revalidación con conexión para nuevas capturas. La protección de navegación ayuda, pero el navegador móvil no garantiza avisar al cerrar.
- **Incorporación/admisión incierta:** consulta el estado de la incidencia y recibos antes de repetir. No interpretes silencio como éxito.

## 15. Grabar tutoriales

Usa 1440 px para administración y 390 px para operación. Graba segmentos breves: (A) empresa y responsable; (B) asistente, patronal y aviso ficticio; (C) horario y alta en modal; (D) Sorana→Soriana, punto, placa y asignación; (E) dos perfiles para asociación/vinculación; (F) cuatro checados y comprobantes; (G) aclaración y revisión independiente; (H) colectiva, offline, sincronización y conciliación.

Muestra el estado inicial, la acción, la respuesta del servidor y el resultado. Oculta contraseñas, invitaciones, cookies y herramientas de desarrollo. Rotula **Sólo local / datos ficticios**. No presentes 5.12, confirmación bilateral, ciclo de vida ampliado, nómina ni Web Push real como disponibles. La galería permite consultar las cuatro resoluciones sin repetir el recorrido.
