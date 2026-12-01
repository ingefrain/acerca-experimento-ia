# Geolocalización y terminales — manual 5.07/5.08

29/11/2026: **publicado en DEMO para Horizonte ficticia**, junto con 5.09. Capturas históricas locales; nuevas capturas HTTPS al final. GPS simulado en punto separado; política apagada al cierre hasta configurar ubicación física. No hay offline. [Informe y límites](../PUBLICACION_DEMO_507_508_509.md).

## 1. Configurar una geocerca

El administrador entra a Gestión laboral → organización → Ubicación de checado. Abre Política y límites, elige Solicitar al checar y guarda los rangos acordados. Ejemplo ficticio: mínimo 20 m, máximo 500 m, precisión 50 m, antigüedad 60 s, espera 10 s. Selecciona obra y, si corresponde, punto. Escribe coordenadas verificadas o usa el botón de ubicación; propone radio 100 m y guarda. Un punto configurado tiene preferencia sobre la ubicación general de obra. Los cambios conservan historial; no corrigen marcajes anteriores.

[Configuración local a 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 2. Configurar desde el teléfono del residente

Usa una cuenta con facultad de configuración limitada a esa obra. Acude al punto, pulsa Usar mi ubicación y concede permiso si procede. Revisa precisión y radio antes de Guardar ubicación. El residente no puede cambiar los límites del administrador. Si éstos cambiaron mientras llenaba el formulario, actualiza la pantalla. Si el GPS no ayuda, usa coordenadas verificadas o solicita apoyo; no amplíes el radio para simular compatibilidad.

[Usar mi ubicación: muestra ficticia — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 3. Checar con ubicación puntual

Abre la placa o QR autorizado desde tu navegador laboral. Confirma lugar y estado. Pulsa la acción disponible; la ubicación se solicita una sola vez para ese intento. Sin jornada: entrada; jornada activa: descanso o salida; descanso: regreso. Comprueba el recibo. La información de horario es orientativa y no sustituye el registro real.

[Jornada activa: botones horizontales — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 4. Activar una terminal portátil

Responsable: Gestión laboral → Terminales. Selecciona lugar autorizado, nombra el dispositivo, elige Portátil y Activa. Comprueba obra/punto en la cabecera. La terminal vence en ocho horas; revócala al perder el dispositivo o terminar su uso. Cambiar de obra requiere activar otra terminal, sin reiniciar la jornada del trabajador.

[Activación local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 5. Generar un QR dinámico

Pulsa Generar QR dinámico y permite que los trabajadores lo escaneen con sus teléfonos vinculados. El mismo QR sirve a varias personas durante su vigencia; cada una confirma una acción propia. Predeterminado ficticio: 30 segundos. Al vencer, genera otro. Una foto del QR no prueba presencia. No compartas capturas de QR vigentes fuera del ensayo autorizado.

[QR ficticio de laboratorio, ya inválido — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 6. Utilizar terminal compartida

Un responsable con facultad de PIN comprueba la identidad y establece un PIN laboral de seis dígitos, separado de la contraseña global. Entrégalo privadamente al trabajador. Activa Compartida en el dispositivo destinado al kiosco: se cerrará tu sesión administrativa.

El trabajador escribe número y PIN, confirma su nombre/lugar y pulsa una acción disponible. El PIN se borra al identificar. Si hay varias relaciones autorizadas, selecciona la correspondiente y vuelve a escribir el PIN. Después del recibo, deja la pantalla limpia para la siguiente persona. Cancelar y limpiar invalida el contexto sin crear un checado. No hay acceso al expediente ni historial de otra persona.

[Identificación local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Dos acciones a 320 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

Para finalizar, el responsable pulsa Finalizar terminal e introduce su contraseña. La terminal se revoca y se elimina su cookie; para administrar debe iniciar sesión nuevamente. No entregar la contraseña del responsable al trabajador.

## 7. Registrar de manera asistida

En una terminal portátil, el residente elige un trabajador dentro de sus facultades y escribe el motivo, por ejemplo “sin teléfono disponible”. Consulta acciones, confirma con la persona presente y registra el hecho real. El comprobante conserva al residente como autor y al trabajador como sujeto; no equivale a aceptación del trabajador ni recibo personal de privacidad. No usarlo para inventar o retrofechar hechos.

[Captura asistida local — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## 8. Resolver contingencias

- Permiso denegado, muestra imprecisa, GPS no disponible o ubicación exterior: una declaración autenticada/autorizada se conserva pendiente de revisión; no cambia la jornada válida ni crea una ausencia. Solicita asistencia y guarda el folio. No pulses otra acción como si el estado hubiera cambiado.
- Respuesta desconocida: usa Recuperar el mismo checado. No cambies trabajador ni generes otra intención hasta confirmar el resultado. En el kiosco esto bloquea la siguiente identificación para evitar mezclar personas.
- Rechazo técnico por revocación, cambio de placa o permiso: solicita revisión al responsable. No es comprobante de asistencia.
- Sin Internet: no se confirma recepción. La operación offline aún no existe; usa la contingencia manual acordada y conserva el intento pendiente si pudo enviarse. No anuncies un registro como confirmado sólo porque el teléfono mostró una pantalla.

[Discrepancia: original pendiente — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)
[Respuesta perdida: recuperación del mismo comando — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

La resolución/regularización definitiva de incidencias, proximidad móvil–terminal, offline y motor 5.10 siguen pendientes. Las pruebas físicas de GPS, QR/NFC y Android/iOS están preparadas para el propietario y pendientes; estas capturas no las sustituyen. Ver [revisión física](REVISION_DEMO_507_508_509.md).

**Incidencia conocida:** tras muchas operaciones rápidas, Finalizar terminal puede responder 429 por contador compartido. Espera al menos un minuto sin solicitudes y reintenta con contraseña del responsable. Separar los limitadores queda pendiente; no compartas esa contraseña.

## Capturas reales de DEMO — 29/11/2026

Datos ficticios; cuatro anchos en la [galería](../GALERIA_DEMO_507_508_509.html).

[Residente acotado — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[GPS simulado: no prueba física — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Dos acciones horizontales — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

[Regreso disponible — DEMO 390 px — evidencia histórica excluida](../../EXPERIMENTO_IA_EXCLUSIONES.md)

## Mejora local UX — aún no publicada

La rama local incorpora un esquema SVG de punto/radio/dispositivo/precisión, no un mapa real. Coordenadas manuales quedan en Configuración avanzada. Residente: Usar mi ubicación → revisar radio y precisión → Guardar. Trabajador: después de acciones de checado, abrir Ubicación aproximada → Consultar mi ubicación ahora. No se consulta al abrir ni continuamente; sin política activa no hay consulta laboral. Verde/✓, rojo/× y ámbar/◇ indican estimación interior/exterior/indeterminada, siempre acompañadas de texto. Muestra envejecida pasa a indeterminada; el servidor decide al marcar.

Mientras un comando tenga respuesta desconocida, recuperar el mismo checado; no renovar su ubicación ni generar otro UUID. La evaluación recibida del servidor aparece separada de la consulta estimada. Confirmaciones conservan significado y Ver comprobante queda debajo. En terminal es un detalle del comprobante, sin acceso al expediente de terceros.

El 429 por contador compartido quedó corregido **localmente** mediante límites por operación y terminal/usuario; siguen activos los límites de contraseña/PIN. DEMO mantiene la versión anterior y su contingencia hasta una publicación autorizada. Ver [mejoras](../MEJORAS_UX_507_508_509.md) y [galería permanente](../GALERIA_UX.html).
