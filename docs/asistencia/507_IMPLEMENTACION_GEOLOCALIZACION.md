# 5.07 — Geolocalización y geocercas: implementación local

29-11-2026. **Implementado y validado localmente; no publicado.** Base: 507_PROPUESTA_TECNICA_GEOCERCAS, D-019/031/037/038/041–043/056 y RF-GEO. Sin cambios en DEMO, producción ni bases persistentes. Nueva función deshabilitada por defecto.

## Modelo y permisos

Migración aditiva `2026_11_29_000022_create_labor_geolocation.php`: tres tablas `labor_geo_policies`, `labor_geo_circles`, `labor_geo_evidence`. Políticas, círculos y evaluaciones son inmutables mediante triggers. El ID creciente identifica cada versión histórica; no hay gestión manual de versiones en la pantalla. Se preserva `labor_geofence_versions` existente y su JSON, sin reinterpretarlo ni rellenarlo silenciosamente.

La política organizacional requiere `geo.policy`, sin alcance parcial. La configuración requiere `geo.configure` con organización/patronal/centro autorizado; no se deriva del rol comercial. El residente no modifica límites organizacionales. FK compuestas y trigger verifican que círculo y original correspondan a la misma organización y centro, y al punto si el círculo es específico. La geocerca de punto prevalece sobre la de obra; cada nueva configuración se audita con autor y fecha.

El formulario conserva la versión de política consultada; un POST con versión anterior recibe conflicto y exige actualizar. Un cambio posterior de límites no reescribe radios: una geocerca fuera de límites produce `fence_requires_review` hasta que un responsable la configure nuevamente.

## Captura y evaluación

`LaborGeolocation` se integra dentro de la transacción única de `LaborAttendance`. El contexto firmado vincula organización, relación, asignación de placa y versiones; ventana de adquisición de cinco minutos. El servidor revalida versiones, permiso y lugar. Un contexto caducado/cambiado conserva la declaración como indeterminada; actualizar la pantalla antes de otro intento.

Se utiliza `getCurrentPosition` sólo al pulsar una acción o “Usar mi ubicación”. Sin `watchPosition`, mapas de pago o seguimiento. Política apagada: el servidor no entrega contexto de adquisición y el navegador no solicita coordenadas. En configuración el botón es una acción explícita del responsable. La espera tiene límite adicional en interfaz para que un permiso sin respuesta no bloquee indefinidamente. [API Geolocation W3C](https://www.w3.org/TR/geolocation/).

Distancia: Haversine, radio terrestre medio 6.371.008,8 m; coordenadas geográficas en grados. Es una aproximación esférica, no una medición pericial. Con distancia d, precisión declarada a y radio R: `d+a≤R` compatible con interior; `d−a>R` compatible con exterior; solapamiento, muestra incompleta, antigua, futura, imprecisa, denegada o no disponible: indeterminada. La precisión declarada y las coordenadas no acreditan por sí solas presencia física.

Los límites técnicos del servidor son radio 5–5000 m, precisión 5–1000 m, antigüedad 5–300 s y adquisición 3–30 s. Valores ficticios de aceptación: radio 100 m, límites 20–500 m, precisión máxima 50 m, antigüedad 60 s y adquisición 10 s. Sirven para probar frontera/contingencia con un acceso de obra; requieren calibración física previa a un piloto.

Una discrepancia autenticada/autorizada queda `pending_review`, con original y comprobante, sin cambiar jornada/descanso válidos. El rechazo técnico de identidad/permisos sigue siendo distinto. El mismo UUID conserva exactamente la muestra y el payload; no se vuelve a obtener GPS al reintentar después de perder respuesta. No hay ausencias automáticas.

## Interfaz, rutas y configuración

- `GET/POST /laboral/{org}/ubicacion`: política, límites, obra/punto, Usar mi ubicación e historial progresivo.
- Checador personal existente: acciones válidas prioritarias, muestra puntual, contingencia y comprobante explicativo. Menú de hamburguesa y botones horizontales conservados.
- Flag `ATTENDANCE_GEOLOCATION_ENABLED=false`, además de gates existentes y allowlist de organizaciones. No se modificó ningún .env real.

## Evidencia y límites

Ver [consolidado](AVANCE_LOCAL_507_508.md), [manual ilustrado](manual/GEOLOCALIZACION_TERMINALES_507_508.md), pruebas `LaborGeolocation507Test` y [galería real](GALERIA_LOCAL_507_508.html). Se comprobó política apagada en navegador interceptando la llamada GPS: cero solicitudes y marcaje real confirmado.

Quedan para revisión física precisión GPS real, Android/iOS, calibración de radios y política de conservación/acceso a coordenadas antes de datos reales. RF-GEO-002, proximidad móvil–terminal con dos muestras independientes, sigue como ampliación pendiente: el QR actual **no implementa ni promete** esa verificación. Tampoco hay editor de resolución de incidencias; se conservan pendientes sin reescribir hechos.
