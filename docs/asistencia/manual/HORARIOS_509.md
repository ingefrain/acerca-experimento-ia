# Horarios y descansos — manual de 5.09

**Publicado en DEMO el 29/11/2026 para Horizonte ficticia.** Configurar horarios corresponde a 5.09. Las imágenes históricas rotuladas local conservan ese origen; nuevas capturas HTTPS al final y en la [galería](../GALERIA_DEMO_507_508_509.html). [Informe y límites](../PUBLICACION_DEMO_507_508_509.md).

## Crear un horario general

1. Abre **Control de asistencia → Horarios** con una facultad expresa de gestión de horarios.
2. Elige **Crear horario y asignar**, escribe un nombre reconocible, por ejemplo «General de oficina» y confirma la zona horaria.
3. Configura el primer día laboral. Usa **Copiar a los días laborales** para repetirlo. Abre los demás días sólo cuando necesites diferencias. Desmarca los días libres.
4. Selecciona trabajadores mediante nombre/número o filtro de entidad patronal. «Seleccionar los visibles» fija los trabajadores que ves; comprueba el contador. Una persona con dos relaciones se elige por patronal y periodo.
5. Indica **Vigente desde** y, si corresponde, **Último día incluido**. El valor predeterminado es mañana.
6. Pulsa **Revisar y continuar**, comprueba personas, fechas y excepciones conservadas y confirma **Guardar y asignar**. Sin seleccionados, el horario queda disponible para asignarlo después.

No es necesario publicar versiones ni copiar identificadores internos. Un borrador no se asigna. Editar una plantilla sin seleccionar trabajadores no cambia sus asignaciones anteriores. Archivar impide nuevas asignaciones y conserva las existentes.

[Horarios generales — local, 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Revisión y Guardar y asignar — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Configurar descanso fijo — Glop ficticio

Ejemplo exclusivamente ficticio: entrada 08:00, salida 17:00 y descanso **Fijo: inicio y regreso**, de 14:00 a 16:00. Ambos pertenecen al mismo día. La pantalla muestra inicio/regreso y oculta la bolsa flexible. Copia el día a los días laborales deseados, revisa y asigna.

La ventana es prevista: no crea un descanso de dos horas. Si alguien registra pausa 15:50 y regreso 16:10, registra veinte minutos de pausa; regresar diez minutos después de lo previsto es diferente de consumir diez minutos de bolsa extra. No se generan descuentos.

[Descanso fijo — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Configurar descanso flexible acumulativo — Grupo Talento ficticio

Selecciona **Flexible: minutos acumulables** e indica **60 minutos diarios**. Las horas fijas desaparecen. Todos los descansos reales del mismo día operativo se suman: 20 minutos cerrados y 30 minutos en curso muestran aproximadamente diez restantes.

La bolsa pertenece a la relación y al día operativo. No se renueva por cerrar sesión, cambiar de navegador, trasladarse a otra obra o salir/reingresar dentro del mismo día operativo. Una nueva entrada confirma la programación; una jornada abierta conserva la que tenía al iniciar.

[Configuración flexible — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Configurar turno nocturno

Ejemplo: entrada 22:00, salida 06:00 y **Día de salida: Día siguiente**. Si el descanso fijo empieza 02:00 y termina 03:00, ambos se configuran en el día siguiente. La duración prevista debe ser positiva y menor que 24 horas; los turnos consecutivos no se solapan.

Una jornada iniciada el martes conserva su contexto hasta la salida real, aunque termine mucho después del miércoles. Una reentrada 00:10 dentro del turno martes 22:00–miércoles 06:00 conserva la fecha operativa del martes y su bolsa. Una entrada nueva a las 07:00, fuera de ese turno, no se atribuye al martes por proximidad. Si hay programación del miércoles por la noche, se muestra como prevista y fuera de intervalo. Una entrada anticipada no elimina esa programación.

Ante una hora local ambigua o programación inconsistente se conserva el marcaje y se muestra incertidumbre. No interpretes «saldo no disponible» como cero ni como una bolsa completa.

[Turno nocturno — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Asignar o cambiar horarios de varios trabajadores

En Horarios elige **Asignar un horario existente**, selecciona la plantilla y los trabajadores, indica vigencia y revisa el conjunto exacto antes de confirmar. El límite por operación es 200 relaciones. Si una relación no está autorizada o tiene fechas incompatibles, no se aplica una parte del lote.

También puedes elegir un horario al incorporar al trabajador junto con su relación laboral, o al crear una relación desde su ficha. Es opcional: **Sin asignar por ahora** permite completar la incorporación. La selección se aplica desde mañana o desde el inicio de la relación si es posterior. Desde una relación existente, **Asignar o cambiar horario** abre la sección Horarios con esa relación seleccionada.

Para asignar hoy, la relación no debe tener entrada registrada en ese día ni jornada abierta. Los cambios prospectivos no reescriben jornadas en curso. Dos administradores que revisan cambios simultáneos pueden recibir una solicitud de revisar nuevamente: evita confirmar a ciegas.

Una respuesta perdida de confirmación se recupera reenviando el mismo formulario de confirmación; el comando no duplica la asignación. Antes de comenzar otro cambio, comprueba el listado y su historial.

## Establecer una excepción individual

1. En **Asignaciones y excepciones**, abre la relación del trabajador.
2. Pulsa **Preparar excepción desde su horario habitual**. Se carga una copia de la programación correspondiente a la fecha de inicio.
3. Modifica sólo los días o campos distintos, indica vigencia y motivo y revisa antes de guardar.
4. Si la vigencia incluye un cambio futuro del horario habitual, el sistema conserva esos tramos y aplica las diferencias solicitadas en cada uno. No tendrás que gestionar esas versiones.
5. Para retirar una excepción futura, elige **Volver al horario habitual durante un periodo**, una relación y las fechas. El historial permanece.

Debe existir horario habitual para todo el periodo de excepción. La zona debe coincidir con la relación laboral. El horario general y las excepciones de otros trabajadores permanecen intactos.

[Excepción individual — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Consultar consumo de descansos

Escanea la placa autorizada y abre el checador. El estado y los botones de registro aparecen primero. Debajo se presenta el resumen; **Ver horario y descansos** abre el detalle. La consulta privada **Mi expediente → Mi horario y descansos** requiere sesión personal y asociación aceptada.

- **Previsto / Programado:** horario o política configurados, no hechos registrados.
- **Registrado:** duración sumada de pausas cerradas.
- **En curso / Estimado:** duración hasta la última respuesta del servidor y regreso flexible estimado al agotar la bolsa.
- **Exceso:** información de descanso, nunca descuento, sanción o cálculo de nómina.
- **Sin descanso programado:** admite descansos reales; no significa prohibición ni bolsa de cero.

[Jornada activa: acciones horizontales — local, 320 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Consumo 20 + 30 de 60 minutos — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Bolsa agotada: regreso real disponible — local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

El resumen se revalida cada 30 segundos con la pantalla visible y al recuperar foco/conexión. Al perder red o quedar desactualizado, no presenta un saldo actual confirmado. El reloj del teléfono no altera los hechos. Si falta el comprobante de un marcaje, conserva y recupera **el mismo comando**.

Las jornadas anteriores sin contexto de horario muestran información parcial. No se completan retrospectivamente ni se modifican los eventos originales para resolver incertidumbres.

## Configuración avanzada y permisos

Las tolerancias pueden heredarse de la organización o definirse en el horario. Los cambios generales tienen vigencia futura y conservan historial. Los parámetros especializados son informativos; no activan cálculos de jornadas o nómina. La zona horaria es explícita.

Gestionar plantillas, asignar a trabajadores, consultar y definir parámetros requieren facultades separadas. Una facultad por centro o la facultad de autorizar navegadores no concede horarios globales. El acceso propio del trabajador tampoco concede gestión.

## Antes de grabar o publicar

Usa [los guiones de 5.09](TUTORIALES_509.md). Mantén fuera de cámara contraseñas, cookies, tokens y datos reales. Quedan pendientes teléfono físico, tecnología asistiva real y revisión del propietario; DEMO ya está publicado. No se implementan nómina, sanciones, horas extra, rotaciones complejas ni eventos automáticos.

## Capturas reales de DEMO — 29/11/2026

Datos ficticios; cuatro anchos en la [galería](../GALERIA_DEMO_507_508_509.html).

[Descanso fijo — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Bolsa flexible — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Turno nocturno — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Consumo real de pausas cortas — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
