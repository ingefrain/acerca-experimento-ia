# Guiones de tutoriales — 5.07/5.08

29-11-2026. Grabar sólo datos ficticios. Rótulo inicial y final: “DEMO de Acerca — datos ficticios”. No grabar contraseñas, PIN, cookies ni QR reutilizables; para QR usar la terminal de ensayo y revocarla al terminar. Capturas base: [manual ilustrado](GEOLOCALIZACION_TERMINALES_507_508.md).

| Video | Preparación | Secuencia de pantalla / narración | Verificación final |
|---|---|---|---|
| 1. Configurar geocerca | Administrador ficticio, obra y punto autorizados | Gestión laboral → Ubicación → límites → obra/punto → radio → Guardar. “Los cambios conservan versiones.” | Historial y límites visibles; no se modificaron hechos anteriores. |
| 2. Ubicación desde teléfono | Residente limitado a una obra, permiso GPS | Usar mi ubicación → revisar precisión → elegir radio autorizado → Guardar. Mostrar rechazo por radio fuera de rango. | El residente no accede a límites ni otra obra. |
| 3. Checar con geolocalización | Navegador laboral ficticio, jornada cerrada | Confirmar lugar → entrada → recibo → mostrar dos acciones → descanso → regreso → salida. | Estado y botones cambian con el servidor; ubicación puntual, no seguimiento. |
| 4. Activar terminal | Responsable con facultad, punto con placa | Terminales → lugar → nombre → Portátil → Activar. Explicar vigencia y revocación. | Cabecera del lugar correcto. |
| 5. QR dinámico | Dos trabajadores ficticios con navegadores propios | Generar QR → contar vigencia → escanear con cada teléfono → confirmar acción → mostrar vencimiento. | Cada persona recibe su comprobante; QR no acredita presencia por sí solo. |
| 6. Terminal compartida | PIN preparado por responsable autorizado; omitir su grabación | Activar Compartida → sesión del responsable cerrada → número/PIN fuera de toma → acciones → comprobante → pantalla limpia → Finalizar con responsable. | Menús administrativos inaccesibles, cookie eliminada, login nuevo requerido. |
| 7. Asistencia por residente | Trabajador ficticio sin teléfono | Seleccionar persona → motivo → consultar acciones → registrar → mostrar autoría en comprobante/historial. | Responsable autor, trabajador sujeto; ninguna aceptación personal inventada. |
| 8. Contingencias | Ensayo local controlado | Denegar GPS → declaración pendiente; simular pérdida de respuesta → recuperar mismo UUID; cancelar contexto y revisar limpieza. | Sin ausencia automática, sin doble evento, no ofrecer offline inexistente. |

Tomas a 390 px y una inserción a 320 px con los dos botones horizontales. Mantener legibles estado, lugar y resultado; plegar opciones avanzadas durante la tarea principal. Comprobar compatibilidad física en DEMO con Horizonte ficticia. Identificar GPS simulados. Si Finalizar kiosco responde 429, esperar un minuto sin solicitudes; no ocultar la limitación en la aceptación.

## Tomas de la mejora UX local (no disponibles aún en DEMO)

Grabar ubicación avanzada cerrada → Usar mi ubicación → radio y precisión en el esquema. Indicar explícitamente “esquema local, no mapa”. En trabajador, mantener acciones arriba y desplegar ubicación sólo para consultar. Mostrar interior/exterior/indeterminado con textos y consulta puntual; si se usa GPS emulado, rotularlo. Confirmación: mensaje y Ver comprobante debajo; terminal: expandir detalle y ocultar PIN/identificador. Grabar rechazo técnico y resultado desconocido como estados diferentes. No presentar el limitador corregido como ya publicado. Usar la galería antes/después para planear las tomas.
