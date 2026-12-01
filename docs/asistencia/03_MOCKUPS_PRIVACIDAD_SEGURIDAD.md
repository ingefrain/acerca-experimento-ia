# CHECADOR ACERCA — Mockups 07: privacidad, auditoría y seguridad

**Fase 03 · Versión 0.1 · 28-11-2026**  
**Estado:** propuesta visual estática, no autorización de implementación ni texto jurídico publicable.  
**Destino:** `docs/asistencia/03_MOCKUPS_PRIVACIDAD_SEGURIDAD.md` y `docs/asistencia/ux/mockups/privacidad_seguridad/`.

## 1. Objetivo y trazabilidad

Continuación de los lotes 01–06. Se conserva la navegación del módulo y el acceso a funciones infrecuentes desde Configuración avanzada. Los estados críticos, errores y alternativas no se ocultan en ella. Se reutilizan los tokens del lote 01, los marcos de escritorio y móvil y los identificadores originales del inventario. Las variantes no crean rutas. Fuentes consultadas: `00_PLAN_MAESTRO.md`, `01_ESPECIFICACION_REQUISITOS.md` del paquete de actualización V05, `01_MATRIZ_PERMISOS.md`, `02_INVENTARIO_PANTALLAS.md`, `02_WIREFRAMES_DOMINIO_LABORAL_Y_RESPUESTAS.md`, `DA01B_IMPLEMENTACION.md`, `502_PROPUESTA_TECNICA_DOMINIO_LABORAL.md`, `502_IMPLEMENTACION.md` y las especificaciones de mockups 05/06. D-015: vinculación automática o supervisada por coincidencia numérica; D-030: recuperación independiente y códigos personales; D-037/041/043: delegación y límites del residente; D-044: Web Push; D-055: offline individual configurable inicialmente apagado; D-056: complejidad progresiva. D-057 (ventana breve de autorización) sigue como alternativa de estudio, no se implementa ni sustituye D-015.

DA-01A/B y 5.02 están validados localmente; no se confunden con funcionalidades publicadas. El acceso histórico de 5.02 requiere organización activa/autorizada, asociación aceptada, alias compatible, cuenta activa y concesión aceptada active/historical. El permiso de gestión de accesos no otorga permiso de expediente. El aprovisionamiento de facultades laborales de 5.02 es sólo de fixtures; la delegación operativa por obra, dispositivos, aviso laboral, salida documental y auditoría integral siguen pendientes. Estas pantallas orientan 5.03–5.04, 5.05, 5.13–5.15 y las actividades transversales AT-NOT/AT-OFF, sin alterar su orden ni autorizarlas.

22 SVG (12 escritorio 1440 × 920 y 10 móviles 390 × 844), seis láminas PNG, manifiesto. Todos los nombres, números, folios, códigos y fechas son ficticios; no se usaron datos de CPQ. Las escenas representan distintos momentos y variantes de prueba, no una única secuencia de hechos reales. Los periodos futuros de delegación son ilustrativos.

| Archivo SVG | Propósito | Trazabilidad |
|---|---|---|
| UI-ORG-003_v01_mockup_responsables.svg | Responsables, facultades y alcance | RF-EMP-002/003; FL-02/22 |
| UI-ORG-003_v01_mockup_delegacion.svg | Delegación explícita por obra y vigencia | RF-EMP-002/003; D-037/041/043; FL-22 |
| UI-ORG-003_v01_mockup_revocacion.svg | Revocación de una delegación sin borrar evidencia | RF-AUD-002; FL-22/28 |
| UI-VIN-003_v01_mockup_administracion.svg | Gestión de credenciales laborales por empleado | RF-VIN-003; FL-10/16 |
| UI-PRI-001_v01_mockup_editor.svg | Edición de aviso laboral independiente | RF-PRI-001; FL-03/05 |
| UI-PRI-001_v01_mockup_publicacion.svg | Revisión y bloqueo de aviso no validado | RF-PRI-001; FL-03/05 |
| UI-PRI-001_v01_mockup_conservacion.svg | Conservación y acceso de salida por categoría | RF-PRI-002; FL-16/17 |
| UI-PRI-001_v01_mockup_solicitudes.svg | Bandeja de solicitudes de derechos | RF-PRI-002; FL-16/17 |
| UI-PRI-001_v01_mockup_solicitud_detalle.svg | Revisión de solicitud y entrega privada condicionada | RF-PRI-002; FL-16/17 |
| UI-AUD-001_v01_mockup_trazabilidad.svg | Bandeja de actuaciones con filtros y alcance | RF-AUD-001/002; FL-13/15/23 |
| UI-AUD-001_v01_mockup_detalle.svg | Trazabilidad de original, solicitud, ajuste y cálculo | RF-AUD-001/002; FL-13 |
| UI-VIN-002_v01_mockup_autorizacion.svg | Autorización supervisada mediante coincidencia | RF-VIN-001; FL-05; D-015 |
| UI-PRI-001_v01_mockup_recepcion.svg | Recepción del aviso: texto y finalidad separados | RF-PRI-001; FL-03/05 |
| UI-PRI-001_v01_mockup_constancia.svg | Constancia de recepción versionada, ejemplo futuro | RF-PRI-001; FL-03/05 |
| UI-VIN-001_v01_mockup_desafio.svg | Solicitud de vinculación supervisada, lado trabajador | RF-VIN-001/002; FL-05; D-015 |
| UI-VIN-003_v01_mockup_dispositivos.svg | Dispositivos laborales propios y estado | RF-VIN-003; FL-10/16 |
| UI-VIN-003_v01_mockup_revocar.svg | Revocación propia de una credencial laboral | RF-VIN-003; RF-OFF-003/004; FL-10/28 |
| UI-NOT-001_v01_mockup_preferencias.svg | Web Push voluntario y canales alternativos | RF-NOT-004; FL-24; D-044 |
| UI-PRI-001_v01_mockup_historico.svg | Acceso histórico con organización activa y concesión vigente | RF-PRI-002; RF-REP-001; FL-16 |
| UI-PRI-001_v01_mockup_salida.svg | Organización inactiva: sin bypass, canal de salida previsto | RF-PRI-002; RF-COM-001; FL-17 |
| UI-PRI-001_v01_mockup_ejercicio_derechos.svg | Solicitud de derechos, sin entrega automática | RF-PRI-002; FL-16/17 |
| UI-AUT-005_v01_mockup_recuperacion.svg | Recuperación global separada de la vinculación laboral | RF-AUT-004; FL-10; D-017/030; DA-01B |

## 2. Separación de identidades y autorizaciones

| Concepto | Efecto | No implica |
|---|---|---|
| Cuenta global y sesión | Identifica al titular para funciones privadas autorizadas | Ser empleado vigente de todas las organizaciones |
| Asociación laboral y concesión | Permiten consulta propia en el contexto autorizado | Relación vigente ni credencial de checado |
| Relación laboral | Define vínculo y vigencia con entidad patronal | Cancelar cuenta global al finalizar |
| Credencial de navegador | Autoriza únicamente operaciones laborales acotadas | Acceso a expedientes, cambio de contraseña o bloqueo general de Acerca |
| Delegación | Faculta a un actor para acciones y ámbitos concretos | Autoridad sobre otras obras o tenants; facultad de delegar por defecto |
| Recepción de aviso | Constancia del acto sobre texto/versionado | Consentimiento opcional, renuncia o conformidad de jornada |
| Manifestación de reporte | Posición explícita del actor/lado sobre una versión | Acuerdo tácito, firma avanzada o cumplimiento certificado |

No equiparar los estados de DA-01A/B con las futuras credenciales. El trabajador puede tener varias organizaciones y ser también administrador; una actuación laboral no modifica el resto de sus vínculos. Las vistas deben revalidar el tenant y la autorización en servidor, no confiar en botones ocultos. Toda mutación requiere petición autenticada cuando proceda, CSRF, control de revisión y un resultado explícito. GET no cambia derechos. Los roles internos, comerciales y de plataforma no obtienen bypass.

## 3. Delegación y revocación

El administrador con autoridad explícita define actor, entidad, centros, facultades y vigencia. Ejemplo: Carla Vega, Obra Norte; incorporar empleados dentro de ámbito, configurar puntos dentro de límites y captura asistida. La pantalla de alta muestra una delegación futura como variante, no una segunda concesión solapada ya emitida. La autoridad de delegación, el catálogo detallado de capacidades, el modelo de alcance y las fechas deben cerrarse en diseño técnico; no reutilizar el nombre de rol como permiso ni conceder facultades mayores a las que legal y operativamente puede otorgar el actor. No dar por concedida la facultad de revisar ajustes por tener captura asistida. La actuación AJ-028 del ejemplo de auditoría presupone facultad específica de revisión, separada de la delegación ilustrada.

La revocación DEL-014 identifica la concesión, motivo, versión, actor y hora servidor. No equivale a una baja laboral ni revoca otras relaciones/cuentas. Revalidar permisos, alcance y versión al confirmar. Una terminal sin conexión no puede saber instantáneamente que una delegación se revocó; se conserva la cola local, se detienen nuevas operaciones según vigencia/política y se revalida en sincronización, con conciliación de conflictos. No borrar evidencias no sincronizadas ni prometer conocer su cantidad desde el servidor. Proteger también las credenciales y facultades propias cuando el responsable es trabajador.

## 4. Navegadores y recuperación

D-015 mantiene dos modos (automático y supervisado). La variante supervisada VIN-052 representa el número mostrado en el móvil del trabajador (42) y tres opciones separadas en la pantalla del responsable, sin marcar la correcta. El número es ficticio. La política de duración, intentos, protección del desafío y método de vinculación requiere cierre técnico de 5.04; no utilizar una ventana global de autorización. Revalidar identidad, relación, navegador candidato, organización, alcance, vigencia, desafío, consumo único e idempotencia al emitir. El navegador no constituye identificación física infalible. Los dispositivos DV-001/DV-002 ilustran credenciales y estado histórico, no telemetría ni rastreo. Último contacto no equivale a ubicación. No mostrar tokens, secretos o huellas que permitan reconstruir credenciales.

Revocar credencial laboral no elimina el historial, cambia contraseña ni cancela la cuenta global. En línea, denegar nuevas operaciones bajo autoridad revocada; offline, reconocer retraso de revocación, vigencia y conciliación. Distinguir credencial laboral, permiso offline, sesión global y autorización Web Push. Proporcionar acceso a seguridad de cuenta ante robo. Evitar el borrado automático de la cola local. D-055 mantiene el offline individual apagado inicialmente; no convertir una preferencia visual en habilitación automática.

La pantalla de recuperación es una propuesta de reorganización de DA-01B: entrada neutral sin organización ni datos del titular, correo personal verificado o código personal de un uso, y alternativas. El mecanismo supervisado por QR procede exclusivamente en casos elegibles conforme a DA-01B; cuentas privilegiadas, multiempresa o con otros accesos legítimos se derivan a verificación independiente sin revelar sus organizaciones. No introducir reset por dos revisores sin factor personal ni prometer recuperación sin evidencia. Usar respuestas genéricas para evitar enumeración. No modificar las reglas ni la implementación de DA-01B por esta propuesta de UI.

## 5. Aviso laboral, derechos y conservación

RF-PRI-001: conservar texto exacto, identidad de entidad responsable, versión, fecha de vigencia, constancia y referencia de integridad; no confiar sólo en hash de URL externa. Distinguir aviso comercial, de Fidelización y laboral. El editor y la vista previa son marcadores de contenido no publicables; se bloquea el botón de publicación al faltar validación. La constancia v2 muestra un caso futuro con texto definitivo previamente aprobado, no el registro de la pantalla ilustrativa. Acceso a versión íntegra y canal de derechos. No obligar al trabajador a consentir finalidades opcionales ni equiparar constancia con acuerdo laboral. La base de tratamiento, contenido, destinatarios, plazos, retención y procedimiento deberán revisarse jurídicamente antes de datos reales. No se realizó nueva investigación normativa ni se fijan plazos en esta entrega.

Las solicitudes de privacidad ilustran acceso, rectificación, cancelación y oposición, con identidad y alcance revisados, asignación a responsable, resolución fundada y entrega privada autorizada. PRI-014 solicita registros disponibles del 23 al 27 de noviembre, no un reporte final de un periodo aún abierto. El flujo es candidato: integrar con las herramientas de privacidad existentes tras auditarlas, sin duplicar automáticamente tablas. Una solicitud no concede por sí sola acceso ni elimina marcajes; rectificar hechos laborales requiere conservar originales y resolver mediante procedimiento autorizado. Minimizar datos de solicitud y de verificación; no pedir secretos o documentos por formularios públicos. No revelar existencia de expediente o pertenencia a otro tenant a personas no autorizadas.

Política de conservación diferenciada: registros/ajustes/reportes y sus versiones, constancias, logs de seguridad, credenciales revocadas y exportaciones temporales requieren finalidades y plazos distintos. Preservar evidencias sujetas a obligación o controversia conforme a resolución aprobada; no automatizar borrados ante solicitudes o baja. La rotación de respaldos 24/30 es independiente de la conservación laboral. Proteger exportaciones y recuperación, revisar derechos al solicitar, procesar y entregar. La suspensión comercial no borra expedientes. Con organización inactiva la frontera actual de 5.02 deniega el portal; no prometer bypass. El mockup propone un canal separado y entrega verificada cuando se defina el procedimiento de salida de 5.15. Con organización activa y acceso histórico válido, conservar consulta propia (Pablo Mora 006, periodo finalizado 31 oct, como en lote 04) y denegar checado de la relación terminada. No inferir acceso a otros contratos ni desactivar la cuenta global por ese estado.

## 6. Auditoría y avisos

La bandeja de auditoría filtra dentro del alcance del actor. Se proyectan campos mínimos por familia (eventos de asistencia, ajustes, gestión de facultades y dispositivos, avisos, exportaciones, etc.); no mezclar tablas o semánticas de auditoría existentes, no exponer snapshots completos de identidad o recuperación. Registrar actor real, sujeto, tenant, entidad/centro, fecha, hora servidor y origen cuando proceda, motivo, referencias a versiones, resultado y correlación. Los eventos originales y ajustes permanecen separados. Para AJ-028 (lotes 05/06), entrada 07:04, ausencia de salida original y ajuste de salida 16:55 del día 25, solicitud ACL-028, cálculo diario v2; el momento de revisión es distinto del evento. No fabricar marcaje, no convertir auditoría en certificación jurídica. La protección ante escritura directa requiere privilegios runtime, constraints y validación técnica; no se garantiza por la UI. Exportación privada con autorización específica y revalidación; sin secretos ni datos ajenos. No añadir telemetría invasiva.

Web Push voluntario conforme a D-044/AT-NOT-01: solicitud del navegador mediante acción explícita, sin datos sensibles en pantalla bloqueada, posibilidad de revocar preferencias, canales alternativos en portal y correo personal verificado si aplica. Permiso denegado, dispositivo incompatible (incluido iOS sin instalación cuando aplique), error de proveedor, revocación o baja no impiden checar. No equivaler push a marcaje, prueba de lectura ni manifestación. Revalidar identidad, suscripción, alcance y motivo antes de enviar; deduplicar y cancelar avisos obsoletos. No usar Telegram de infraestructura como canal laboral del empleado por defecto. El diseño no activa servicio, PWA ni notificaciones reales.

## 7. Criterios de aceptación candidatos

1. Probar administrador sin facultad, comercial, plataforma, residente A contra B, otra patronal/tenant, autodelegación, vencimiento, conflicto de versión y revocación concurrente. Proteger también tareas de fondo, rutas directas y exportación; no confiar en los filtros del frontend.
2. Probar vinculación automática/supervisada, número erróneo, desafío vencido/consumido/ajeno, reintento, navegador cambiado, pérdida del dispositivo, cuenta multiempresa, revocación y baja. Cookie laboral denegada en rutas privadas. Verificar que el desafío no delata la respuesta al responsable y la autorización no restringe el login general. TTL y límites pendientes de aprobación.
3. Probar cola offline antes/después de revocación, terminal desconectada, reintento con mismo UUID, autorización expirada y conciliación conservando evidencia. No afirmar revocación instantánea sin red; no borrar cola pendiente por cerrar sesión.
4. Publicar aviso sólo cuando se cumpla la política aprobada, conservar texto/versiones, registrar recepción explícita de versión correcta; probar cambio simultáneo de versión, aviso no disponible y alternativas. No preseleccionar consentimiento opcional ni equiparar recepción con conformidad.
5. Solicitud propia y ajena, verificación de identidad pendiente, alcance de respuesta, retención/controversia, acceso histórico y organización inactiva; comprobar que una petición no elimina datos. Validar canal de salida antes de piloto, sin acceso por número/URL ni bypass interno.
6. Auditar actos permitidos y denegados según política de minimización, motivos, estados, actores y versiones. Probar integridad de originales y ajustes, redacción de secretos, revocación previa a descarga y separación por tenant. No afirmar inmutabilidad frente a DBA a partir de la interfaz.
7. Web Push opt-in, denegación, sin soporte, revocación, fallo y cambio de titular; cero bloqueo de asistencia, no contenido laboral sensible fuera de sesión. No duplicar alertas, no registrar un marcaje por enviar aviso.
8. Validar responsive 320/390, tableta y escritorio, teclado/foco, zoom, lectores de pantalla, textos largos, estados con etiquetas además de color y botones táctiles. SVG estáticos no acreditan pruebas funcionales ni accesibilidad certificada.

## 8. Entrega y pendientes

Se generaron y renderizaron los 22 SVG y seis láminas de revisión; se revisó su composición y se corrigió la pantalla de recuperación neutral y el tamaño de algunos controles. Los SVG contienen elementos vectoriales y textos editables, con logo raster temporal reutilizado de los lotes anteriores. Sustituir por recurso original de marca y contrastar tokens reales antes de implementar. No se entregan prototipos navegables, código de la aplicación ni pruebas funcionales. Las nuevas vistas de permisos, solicitudes de derechos, acceso de salida y dispositivos son propuestas sujetas a diseño técnico/jurídico. No se modificó ningún lote anterior, repositorio, datos, VPS ni el trabajo de Codex. El manifiesto `ux/mockups/privacidad_seguridad/manifest_mockups_07.json` registra dimensiones y SHA-256. Próximo lote 08: contratación y configuración comercial, sin aprobar tarifas pendientes de investigación.
