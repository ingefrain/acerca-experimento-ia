# Avance local 5.07–5.08 y propuestas posteriores

29-11-2026. **Desarrollo local completado; sin publicación.** Repositorio original: `C:\xampp\htdocs\acerca\site`. El propietario autorizó completar secuencialmente geolocalización y terminales online, diseñar offline y preparar 5.10. No se prepararon paquetes, manifiestos Git, ejecutores ni operaciones de despliegue.

## Resultado

| Incremento | Estado y evidencia |
|---|---|
| 5.07 | Política organizacional, círculos versionados por obra/punto, facultades acotadas, ubicación puntual, evaluación servidor, evidencia inmutable y discrepancia pendiente de revisión. [Informe](507_IMPLEMENTACION_GEOLOCALIZACION.md). |
| 5.08 online | Terminal portátil, QR colectivo temporal, número/PIN en kiosco y captura asistida con autor real. Un único motor de marcajes. [Informe](508_IMPLEMENTACION_TERMINALES.md). |
| Offline | [Propuesta de modelos, contrato, IndexedDB, revocación, conciliación y matriz de pruebas](AT_OFF_01_PROPUESTA_TECNICA.md). No implementado. 24 horas sigue siendo hipótesis para aprobación. |
| 5.10 | [Propuesta del motor de jornadas](510_PROPUESTA_TECNICA_MOTOR_JORNADAS.md), separando hechos, cálculo y tiempo reconocido. No implementado. |

Dos migraciones nuevas, `000022` y `000023`, ocho tablas: 3 geográficas + 5 de terminal. Estado del esquema local: **82→84**; DEMO conserva esquema 80. No se modificaron migraciones anteriores. Los originales personales conservan identidad y campos anteriores; la nueva modalidad permite representar PIN/asistida sin fabricar vínculo ni credencial personal. Los triggers preservan evidencia, contexto geográfico e identidad de terminal. No se implementó rollback destructivo.

Flags nuevos `ATTENDANCE_GEOLOCATION_ENABLED=false` y `ATTENDANCE_TERMINALS_ENABLED=false`; no se editó ningún .env real. Marcador **local**: **#0891B2 🧭**. El publicado en DEMO no cambió.

## Comprobaciones ejecutadas

| Comprobación | Resultado | Evidencia |
|---|---|---|
| Regresión SQLite en memoria: identidad, aislamiento, navegación, 5.03–5.06, descansos, horarios y nuevos flujos | **206 pruebas, 2303 aserciones**, correctas | [Log — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Pruebas focalizadas finales SQLite, después de las últimas restricciones y salida de kiosco | **32 pruebas, 239 aserciones**, correctas | [Log — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| PostgreSQL local **18.6**: 5.07, 5.08, integración nocturna 5.09 y actualización 82→84 | **32 pruebas, 175 aserciones**, correctas | [Log final — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |
| Concurrencia real PostgreSQL, procesos independientes | **4 pruebas, 31 aserciones**, correctas | Mismo log; mismo UUID, revocación de terminal, cambio de PIN y entrada personal/terminal concurrentes |
| JavaScript de ubicación | Política apagada, muestra puntual, denegación, timeout nativo y permiso sin respuesta: correctos | `scripts/geo-terminal-review/geolocation-check.cjs` |
| Navegador real local | **64 capturas únicas**, 320/390/768/1440 px, sin desbordamiento; dos botones de igual ancho/altura en una fila | [Galería](GALERIA_LOCAL_507_508.html), [recorrido — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md) |

Los grupos se solapan; no sumarlos como pruebas distintas. La regresión amplia no se repitió tras cada edición: los últimos cambios se cubrieron con la batería focalizada y PostgreSQL final. Las aserciones difieren por verificaciones específicas de SQLite/FK.

PostgreSQL se inició en un directorio temporal nuevo, sólo loopback y puerto dedicado 55443; rol de pruebas sin superusuario/createdb/createrole/replication/bypassrls, base privada, identidad efectiva validada antes de migrar. Al terminar se eliminó esa base, se detuvo exclusivamente ese clúster y se eliminó su directorio. No se usó PostgreSQL remoto ni ninguna instancia persistente. **18.7 exacto permanece pendiente** para una futura publicación agrupada; no se instaló ningún motor.

## Casos funcionales relevantes

- Interior, exterior, precisión insuficiente/frontera, antigüedad, permiso denegado, muestra faltante y contexto alterado/cambiado. Una discrepancia conserva original y recibo sin cambiar estado válido.
- Política geográfica apagada: comprobación real de cero llamadas al API GPS al registrar salida. Sin seguimiento ni permisos innecesarios.
- Políticas/círculos/evidencias inmutables, alcance de residente, límites/versiones de formulario, aislamiento por tenant y preferencia del punto sobre la obra.
- PIN independiente de contraseña y vinculación personal, intentos limitados, revocación/rotación, contexto de un solo comando, cancelación y caducidad entre trabajadores.
- Kiosco: logout/invalida sesión del residente al activar; navegación administrativa rechazada; salida con contraseña y cookie eliminada con los mismos atributos de emisión. Se comprobó el formulario de login posterior, no sólo su URL.
- QR colectivo para dos trabajadores con credenciales independientes; vencimiento, revocación y repetición indebida; recibo del UUID anterior recuperable sin generar otra marca.
- Asistida con autor real, motivo, sujeto correcto y ninguna aceptación personal alterada.
- Ciclo completo, múltiples descansos, noche, cambio de obra y misma bolsa 5.09 entre entrada personal/captura de terminal.
- Respuesta de kiosco interrumpida en navegador **después del commit**: intento conservado, mismo UUID recuperado y estado correcto. GPS denegado: declaración pendiente; cancelación limpia PIN, nombre y contexto.
- Actualización 82→84 con entrada y descanso abiertos: columnas previas/recibos intactos, referencias de horario intactas, triggers restaurados y reintento histórico válido. Las pruebas antiguas 80→82/descansos conservaron explícitamente sus límites de migraciones para seguir comprobando su alcance original.

El servidor visual es un harness HTTP real del kernel Laravel con SQLite en memoria y datos ficticios; usa entorno `testing`. No equivale a una prueba física ni a HTTPS de DEMO. Los escenarios del recorrido se ejecutaron por bloques, incluyendo la comprobación específica de eliminación de cookie; no se ocultaron los fallos intermedios de fixtures/esperas, corregidos antes del cierre.

## Manuales y herramientas

- [Ocho procedimientos ilustrados](manual/GEOLOCALIZACION_TERMINALES_507_508.md).
- [Ocho guiones de tutoriales](manual/TUTORIALES_507_508.md).
- [Galería responsive](GALERIA_LOCAL_507_508.html).
- Harness de desarrollo: `scripts/geo-terminal-review/`; `kiosk-exit-check.cjs` comprueba de extremo a extremo activación, PIN, cancelación, cookie eliminada y formulario de login; pruebas `LaborGeolocation507Test`, `LaborTerminals508Test`, `LaborTerminalsSchedulesIntegrationTest`, `LaborGeoTerminalMigrationTest` y `LaborTerminals508PostgresTest`.
- Ejecutor de laboratorio local: `tests/Support/run-507508-postgres.php`, reutiliza las guardas existentes. No es un ejecutor de publicación.

## Preservación y límites

HEAD continúa `0f19259e386c0b4a9955e9b6404926fa4e98f8e4`; índice vacío. No hubo add, commit, push ni cambios en el worktree auxiliar. Comprobación de hashes contra el estado inicial: **186 archivos previos** de Telegram, herramientas operativas y núcleo de horarios sin modificaciones. Las integraciones compartidas y pruebas de migración afectadas se ajustaron de forma puntual, conservando la funcionalidad 5.09. No se enviaron mensajes ni se modificó Proyecto Base.

No se realizaron conexiones operativas a DEMO/producción, migraciones persistentes, pagos, resets, cambios de precios, respaldos, instalaciones ni despliegues. Esto acredita ausencia de intervención durante esta tarea, no una auditoría remota de disponibilidad. DEMO conserva la versión previamente publicada; no se intentó actualizarlo.

## Pendientes y siguiente paso

1. Revisión del propietario sobre los flujos locales y las propuestas offline/5.10; las 24 horas offline y las reglas de cálculo no son decisiones definitivas.
2. PostgreSQL **18.7** exacto antes de una futura publicación; revisar las nuevas migraciones/privacidad/aislamiento dentro de la autorización de publicación que entonces corresponda. No hay paquete candidato nuevo preparado.
3. Ensayo físico Android/iOS, GPS y radios reales, QR/NFC, permiso denegado/suspensión y condiciones de obra. Ajustar parámetros con evidencia, no por conveniencia.
4. Proximidad móvil–terminal con dos muestras independientes y QR/NFC personal en el kiosco como ampliaciones separadas; el QR actual no acredita presencia. Resolución/regularización de incidencias y política de conservación geográfica pendientes.
5. Offline permanece diseño: no IndexedDB, service worker, credenciales locales ni sincronización definitiva. 5.10 permanece diseño: sin descuentos, sanciones, nómina ni clasificación remunerada.

Cierre del laboratorio visual: procesos propios detenidos, puertos 8801/9251/55443 sin listeners de revisión, perfil temporal de Edge y archivo privado de fixtures eliminados. [Comprobación de cierre e integridad — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

La siguiente actividad recomendada es revisar estos resultados locales y decidir el alcance posterior. **Se detiene antes de preparar o publicar una versión agrupada.**
