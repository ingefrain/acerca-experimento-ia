# 5.07 — Propuesta técnica de geocercas

29-11-2026 · Propuesta para revisión; **sin implementación ni migraciones**.

## Contrato y decisiones reutilizadas

Se conservan D-019, D-031, D-037/038, D-041–043 y D-056; RF-GEO-001–004, RF-CEN-003/004 y RF-INC-001; recorridos FL-09/18/23/30. Referencias: REGISTRO_DECISIONES.md, 01_ESPECIFICACION_REQUISITOS.md, 01_MATRIZ_PERMISOS.md, 02_WIREFRAMES_CHECADO_TERMINAL.md y 03_MOCKUPS_CHECADO_MOVIL.md. Una coordenada declarada por un navegador no certifica presencia física ni identidad.

El administrador autorizado crea la obra y fija límites de radio. El residente sólo configura puntos de sus centros y dentro de esos límites. No obtiene facultad para crear obras, ampliar su alcance o reasignar placas por disponer de geolocalización.

## Datos propuestos

Reutilizar labor_geofence_versions como historia inmutable por centro. Su definition_json necesita un esquema estricto versionado: punto, círculo WGS84, radio, precisión de configuración, método, política y referencia al autor. El esquema actual no contiene autor, vigencia ni política normalizados: **se requiere una migración aditiva posterior revisada**, no cambiar silenciosamente el significado del JSON existente.

Proponer políticas geográficas versionadas por organización y evidencia puntual asociada al comando original, con FK compuestas por organización/centro/punto/versión. Datos mínimos: coordenadas, accuracy, instante declarado de adquisición, recepción servidor, resultado, razón, versión del evaluador y política. Sin seguimiento continuo, velocidad, contactos, huella digital o copia de expedientes. Una modificación posterior nunca recalcula el resultado original; una revisión será un registro separado.

## Configuración

1. El residente elige obra/punto autorizado; botón «Usar mi ubicación».
2. Explicar la captura puntual antes del permiso del navegador. Mostrar precisión y mapa/representación accesible, con alternativa numérica supervisada.
3. Mostrar radio permitido; confirmar mediante POST con revisión esperada de punto, placa y política.
4. El servidor bloquea en orden estable los recursos, revalida facultad, límites y asignación. Publica una nueva versión y audita al actor.
5. Cambio de límites que deje una configuración fuera de rango genera «Requiere revisión». No modifica radios ni historia automáticamente.

La geocerca inicial será circular. Polígonos, importaciones masivas y proveedores externos de mapas requieren diseño y aprobación propios. No se necesita añadir PostGIS para el primer círculo.

## Evaluación del checado

El navegador solicita una muestra puntual tras una acción explícita; envía datos y versiones junto al UUID estable de 5.06. El backend valida números finitos, rangos, precisión positiva, antigüedad admisible, versión vigente y permisos. Calcula distancia geodésica en metros; no confía en un booleano «dentro» del cliente.

Para distancia d, radio R y precisión declarada a:

| Condición | Resultado |
|---|---|
| d + a ≤ R y muestra admisible | Compatible con interior |
| d − a > R y muestra admisible | Compatible con exterior |
| Intersección del margen, precisión excesiva, antigüedad, permiso denegado, timeout o falta de muestra | Indeterminado |

El margen no convierte accuracy en una garantía matemática ni en prueba antifraude. GPS simulado, reenvío, dispositivos comprometidos y capturas remotas siguen siendo amenazas. Un desafío servidor acotado y versiones ligadas al comando reducen replay; no certifican ubicación.

Un reintento del mismo UUID conserva el mismo payload y la misma muestra. Si se necesita una muestra nueva, resolver primero el resultado del comando anterior y abrir una nueva intención explícita. Nunca cambiar coordenadas bajo el mismo UUID después de un resultado incierto.

## UX y contingencia

Mostrar «Ubicación compatible», «Parece estar fuera» o «No pudimos determinar tu ubicación», con razón comprensible, reintento y alternativa asistida. No convertir fallo GPS en falta, recortar horas o fabricar una entrada/salida. El intento autenticado recibido tendrá referencia; la política decidirá si se conserva como marca pendiente o incidencia separada. Esa decisión debe aprobarse antes de implementar, para no ocultar hechos reales.

HTTPS y permiso explícito son requisitos de la API; el tiempo de obtención del permiso no está incluido en su timeout. Proponer timeout de adquisición finito y cero reutilización de caché para el primer ensayo, con política de antigüedad servidor independiente; los valores de radio/precisión/antigüedad no quedan aprobados aquí. Fuente técnica: [W3C Geolocation](https://www.w3.org/TR/geolocation/).

## Seguridad y pruebas necesarias

- Dos organizaciones, centros cruzados, residente fuera de alcance, baja y revocación durante captura.
- Círculo, borde y precisión; polos/antimeridiano; números inválidos, infinito/NaN y muestras futuras/antiguas.
- Cambio simultáneo de placa, política y geocerca; original conserva versiones.
- Idempotencia y concurrencia; permisos denegados a nivel sistema/navegador; pérdida de red y respuesta.
- Safari iOS y Chrome Android físicos; GPS reducido, interiores, ahorro de energía y navegador integrado.
- Acceso mínimo a coordenadas, exportación autorizada y eliminación conforme a una política aún pendiente.

## Decisiones a resolver

Aprobar límites de radio por organización, precisión máxima, antigüedad, clasificación de exterior/indeterminado y quién revisa contingencias; finalidad y fundamento del tratamiento, acceso y conservación de coordenadas; aviso y alternativa para quien no pueda o no desee usar teléfono personal. No se propone un plazo jurídico definitivo. El piloto seguirá ficticio hasta resolver estos puntos.

## Implementación local posterior — 29/11/2026
La autorización de desarrollo agrupado permitió completar el incremento online. Ver [507_IMPLEMENTACION_GEOLOCALIZACION.md](507_IMPLEMENTACION_GEOLOCALIZACION.md) para el modelo final, pruebas y limitaciones. Esta propuesta se conserva como antecedente; no autoriza publicación ni implementa offline.
