# Publicación agrupada DEMO — 5.07, 5.08 y 5.09

## Resultado — 29/11/2026

**Publicada y validada por HTTPS exclusivamente en acerca.efra.biz**, para Constructora Horizonte ficticia (44). SHA **31dc175023d6ce4b535638fba525810ae59e524c**, marcador efectivo y visual **#0891B2 🧭**, esquema **84**. Una activación, con **6,642109 segundos de mantenimiento**. Quedan un pendiente funcional de limitación de solicitudes al salir del kiosco y pruebas físicas; no se declara aceptación sin observaciones.

El propietario realizó add/commit/push y Pull/Deploy en Plesk. Cotejados los 53 archivos exactos, padre 0f19259e386c0b4a9955e9b6404926fa4e98f8e4 y hashes normalizados CRLF→LF. Se preservaron cambios ajenos, Telegram y worktree auxiliar. .env.example quedó excluido por mezclar cambios pendientes de Telegram. No se modificó código publicado durante la validación.

## Activación y mediciones

| Concepto | Resultado |
|---|---|
| Inicio mantenimiento | 29/11/2026 15:19:36,854203, Ciudad de México (21:19:36 UTC) |
| Fin | 15:19:43,496312 (21:19:43 UTC) |
| Duración | 6,642109 s; una activación de esquema/código/configuración |
| Primitiva de migración | 0,100386 s; 80→84 |
| Release publicada | 20261129t211639z-31dc175023d6-34664a |
| Recuperación sellada | 20261129t211644z-31dc175023d6-29dd58, mismo SHA |
| Origen conservado | 20261129t175458z-0f19259e386c-5931c2 |
| Plan | /var/lib/acerca-deploy/demo/operations/grouped-31dc175-80-84 |
| Base efectiva | acerca_sandbox / rol acerca_sandbox, PG 18.7, puerto 5434, UID 10006 |
| Consumidores | Dos workers activos en release nueva; crontab exacto conservado |

Aplicadas únicamente:

- 2026_11_29_000020_create_labor_schedules
- 2026_11_29_000021_create_labor_schedule_contexts
- 2026_11_29_000022_create_labor_geolocation
- 2026_11_29_000023_create_labor_terminals

Candidata, recuperación, cachés, permisos, migraciones y plan preparados/sellados antes del corte. Se reutilizó v2 mediante grouped_*. No hubo instalación inicial, cambios de raíz Plesk, reinicios compartidos, migrate:rollback ni restauraciones. No se creó respaldo por release DEMO. El aprovisionamiento ficticio se realizó después de reabrir mediante servicios existentes.

Monitor independiente: 1665 muestras por dominio; DEMO 1659 HTTP 200 y seis HTTP 503 durante el corte; **producción 1665 HTTP 200**. Última muestra 21:39:19 UTC. Producción sólo recibió GET /login del monitor: no se intervinieron archivos, procesos, base, respaldos ni notificaciones. Esto acredita las muestras observadas, no continuidad absoluta.

## Escenario y recorridos HTTPS

Conservados tres trabajadores/relaciones y diez originales anteriores. Horarios preparados: Glop fijo (14–16, vigente 30/11), Grupo Talento flexible (60 min, vigente 29/11) y nocturno (22–06, vigente 29/11); tres PIN privados y facultades acotadas. La vigencia futura evita reinterpretar registros anteriores. No se adelantó el reloj.

Comprobado mediante operaciones reales:

- Sesión iniciada antes del corte vigente después, marcador visible, módulos comerciales y recursos previos accesibles; sin pagos.
- Plantillas y formularios fijo/flexible/nocturno; resumen de consumo registrado/estimado.
- Configuración geográfica y residente limitado a su obra, sin política global.
- Vinculación supervisada nueva; cookie laboral Secure, HttpOnly, SameSite=Strict; continuidad tras logout.
- Entrada asistida; kiosco con PIN, dos descansos, regreso y salida. Activarlo cerró sesión administrativa y protegió menús ajenos.
- GPS denegado, exterior e impreciso conservaron tres declaraciones pendientes sin alterar el estado válido.
- QR dinámico mediante POST, entrada personal, vencimiento real y recuperación del mismo UUID después del vencimiento.
- Ciclo personal, comprobantes/historial y pérdida deliberada de respuesta después del envío: recuperación del mismo comando sin duplicar el hecho.
- CSRF ausente: 419. Origin extraño: 403, contrastado con 422 de petición vacía desde origen válido mediante cookies sólo en memoria. No se atribuye al navegador una lectura bloqueada por CORS.
- Trabajador sin acceso administrativo y administrador sin alcance a otra organización: 403/404. Revocación de credenciales de automatización sin perder acceso personal legítimo.
- Interfaces a 320, 390, 768 y 1440 px sin desbordamiento; dos acciones en una fila con iguales ancho/alto. 72 capturas únicas del recorrido, más evidencia de sesión y marcador.

**GPS simulado en navegador (0,0) en un punto dedicado «Prueba HTTPS - GPS simulado».** Es integración HTTPS, no certificación física. Al cierre la política geográfica quedó apagada hasta que el propietario configure el punto físico desde su teléfono. Las funcionalidades permanecen habilitadas sólo para Horizonte, sin organizaciones reales ni CPQ Concreto.

Final: 25 originales (10 previos + 15 ficticios nuevos), 20 aplicados y cinco pendientes (dos previos + tres geográficos nuevos), tres contextos de horario, **cero jornadas abiertas**, ninguna terminal de ensayo ni credencial de automatización activa. Se conserva evidencia. La preservación de registros anteriores también se ensayó en laboratorio 80→84; no se afirma una comparación byte a byte del historial DEMO a través del corte.

## Pruebas previas

| Grupo | Resultado |
|---|---|
| SQLite en memoria, actualización/recuperación | 3 pruebas, 38 aserciones |
| Integral focalizada PG18.7 | 256 pruebas, 2732 aserciones; 110,584 s |
| Primitiva exacta 80→84, bytes Git finales | 1 prueba, 15 aserciones; 3,249 s |
| Recuperación compatible | 2 pruebas, 17 aserciones; 2,498 s |
| Concurrencia terminales | 4 pruebas, 31 aserciones; 8,428 s |
| Concurrencia horarios | 7 pruebas, 58 aserciones; 14,969 s |
| Adaptador operativo | 9 pruebas correctas |

Grupos solapados: no sumarlos como casos distintos. Laboratorio PG18.7 privado, sin TCP, separado de aplicaciones, detenido y retirado después de conservar resultados. Los 53 archivos Git coinciden con los bytes ensayados.

**La suite heredada completa adicional no pasó:** 1464 pruebas, 9827 aserciones, 392 errores, 59 fallos, un omitido. Incluye teardown con migrate:rollback rechazado por 000023 forward-only, contaminación posterior de fixtures y expectativas de otro entorno. No se alteraron guardas ni se ocultaron resultados. La regresión del incremento pasó en limpio. Pendiente adaptar aislamiento/teardown antes de presentar la suite completa como válida.

## Incidencia: salida rápida del kiosco HTTP 429

Tras identificación/marcajes rápidos, la primera salida con contraseña recibió 429. Los throttle numéricos comparten firma por usuario o dominio/IP sin prefijo; el límite 5/min de salida puede consumir el contador de otras rutas. No fue rechazo de contraseña. Tras vencer la ventana, la salida autenticada funcionó y eliminó cookie.

Pendiente separar claves por operación con limitadores nombrados/prefijos, conservando protección de contraseña; probar que marcajes no consumen presupuesto de salida y cubrir varias terminales bajo una IP. Requiere cambio revisado y otra publicación: **sin hotfix fuera de los 53 archivos aprobados**. Contingencia: esperar al menos un minuto sin solicitudes, reabrir Finalizar terminal y usar la contraseña del responsable; no borrar datos ni reiniciar servidor.

## Recuperación y operación posterior

Recuperación sellada: mismo SHA/esquema 84, horarios/geolocalización/terminales apagados; identidad, checador previo, evidencia y autoría conservados. Permite salir de kioscos previos. Recuperación/estados parciales ensayados en laboratorio; no se inyectó fallo durante esta activación.

Ni 7b56174 ni 0f19259 son rollback general válido para esquema 84. Ante esquema parcial o recuperación fallida: mantener mantenimiento y evidencia, diagnóstico manual; nunca rollback/restauración automática. Observador ordinario activo, preparador inactivo; la aprobación antigua no sirve para esquema 84 ni autoriza una futura publicación.

## Evidencias y entrega

- [Manifiesto Git — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), SHA256 72ab20816e88cfa278824744f46535140c2cc55399a81ecf1bf38cc4c854e1e7.
- [Cotejo commit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Mediciones — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [monitor — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [estado final — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Pruebas finales — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [suite heredada íntegra — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Recorrido HTTPS — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): conserva fallo inicial terminals y posterior kiosk-close; no se borró la incidencia.
- [Galería DEMO](GALERIA_DEMO_507_508_509.html), [manual](manual/README.md), [prueba física](manual/REVISION_DEMO_507_508_509.md).

Accesos/PIN/enlaces de placa entregados únicamente mediante REVISION_AGRUPADA_TELEFONO.html y LEEME_AGRUPADO.txt en carpeta protegida Windows checador-demo. Ninguna credencial en repositorio ni evidencia pública.

Pendientes: Android/iOS físicos, GPS/permisos reales, QR con dos dispositivos, NFC y tecnología asistiva; corregir 429 y saneamiento de suite heredada. No implementados proximidad móvil–terminal, offline, resolución definitiva, 5.10 ni nómina. Producción fuera de alcance. Publicación terminada; detener sin avanzar otra fase.

## Comprobación final de cierre

Lectura DEMO a las 21:52:40 UTC: una captura asistida con autor consistente entre comando, captura y responsable de terminal; las tres banderas nuevas activas y alcance exclusivo [44]. [Evidencia — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Cotejo final del commit: 53 archivos conformes e índice vacío. Navegador aislado cerrado, perfil temporal propio retirado y monitor concluido; accesos privados conservados.
