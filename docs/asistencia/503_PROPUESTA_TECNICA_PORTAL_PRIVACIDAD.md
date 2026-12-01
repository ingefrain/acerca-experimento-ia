# 5.03 — Portal personal y privacidad laboral
28/11/2026. Diseño para revisión; implementación parcial local autorizada por la jornada autónoma. No autoriza migraciones ni publicación.

## Fuentes y límites
Plan Maestro, SRS RF-EMP/AUT/PRI/AUD, matriz P/S/H, FL-03/04/05/16/17, DA-01A/B y 5.02; ocho lotes de mockups y su inventario. D-013 conserva historia autorizada; D-015 separa credencial y sesión; D-016/017 siguen en los servicios existentes; D-048/049 conservan número; D-050 no prueba titularidad de expediente; D-056 exige estados críticos visibles. D-057/058 siguen propuestas.
UI-EMP-001/002/003 no tienen mockup específico en el inventario: reutilizar las vistas reales A/B y 5.02; no declarar esos diseños aprobados.

## Incremento ejecutable sin esquema nuevo
Nueva bandera attendance.portal_enabled=false, adicional a las existentes. Consolidar enlaces a expediente y organizaciones desde Mi espacio; estados de asociación y explicación del acceso histórico. Reutilizar layouts.employee, EmployeePortalBranding, LaborPolicy::ownGrant, EmployeeContext y consulta personal de LaborController. No modificar login, selección de organización, aceptación, revocación ni capacidades.

GET /mi-espacio y /mi-espacio/expediente siguen siendo las rutas existentes. El servidor deriva tenant/titular de sesión; el cliente nunca escoge employee_id. Mostrar relaciones sólo de asociación aceptada. Las asociaciones pendientes no revelan display_name ni patronales; las revocadas visibles sólo muestran el número ya autorizado al mismo titular, sin expediente ni acción de reactivación. Mantener filtro de identificador ligado al titular: si el alias deja de ser legítimo, no ampliar la consulta para mostrarlo. Revocar el grant sigue denegando acceso; no crear una pantalla de datos que eluda esa denegación.

Relaciones: Programada/Vigente/Finalizada/Cancelada según fecha civil de calendar_timezone; fin inclusivo; conservar identidad patronal vinculada al periodo. La baja no modifica otros accesos ni la cuenta. Acceso histórico no significa autorización de nuevos marcajes. Mantener contraseña actual, CSRF, revisión y command_id de 5.02 para aceptar/rechazar/revocar.
Lecturas no crean eventos ni escriben auditoría artificial; las mutaciones siguen auditadas por LaborDomain. Sin permisos implícitos de superadmin o comercio.

## Privacidad versionada — diseño pospuesto
Propuesta de tres tablas ADITIVAS, no creadas:
- labor_privacy_notices: id, organization_id, employer_entity_id, version, status(draft/published/retired), content_hash, private_object_key, published_at/by, effective_at, supersedes_id. UNIQUE(organization_id,employer_entity_id,version), FK compuestas tenant y cadena sin ciclos; publicado inmutable.
- labor_privacy_receipts: id, organization_id, notice_id, employee_id, user_id, account_link_id, received_at servidor, document_hash, request_digest, command_id. UNIQUE(organization_id,user_id,notice_id); FK compuestas y referencia a versión exacta.
- labor_privacy_events: tenant, sujeto tipado, actor, acción, instante servidor, versión, command_id; append-only, sin copiar texto/documentos ni secretos en logs.

PrivacyNoticeService publicaría bajo lock de entidad; PrivacyReceiptService revalidaría titular y aviso publicado en transacción. GET propuestos /mi-espacio/privacidad y /avisos/{version}; POST /avisos/{version}/recepcion con CSRF, contraseña/step-up por decidir, versión+hash y UUID. Mismo UUID/payload devuelve misma constancia; payload diferente 409; tenant/titular ajeno 404. Documento privado servido por política, no URL pública enumerable.
Recepción acredita presentación/acuse de versión, no consentimiento a finalidades ni acuerdo con jornada. Consentimientos, si legalmente necesarios, requieren finalidad y revocación separadas; manifestaciones sobre reportes se vinculan al hash de reporte en otro dominio. Ninguna casilla agrupa los tres conceptos.

## Responsables — diseño pospuesto
Conservar employee_access_managers y labor_management_permissions existentes. No implementar endpoints de autoaprovisionamiento. Propuesta: solicitud acotada con actor habilitado externo al beneficiario, revisión independiente, vigencia y época de autorización; alta/revocación transaccional y auditada. Futuras delegaciones por entidad/centro/empleado requieren scopes compuestos, sin elevar residente a permiso organizacional amplio. Plataforma/comercio no obtienen bypass.
Decisiones del propietario: autoridad raíz y prueba de representación; quién revisa; separación de funciones; emergencias; caducidad; scopes y acceso histórico. Alternativa a doble revisión: provisión operativa supervisada con dos evidencias, nunca SQL manual como interfaz normal. Recomendada doble revisión explícita; no se implementa antes de aprobar protocolo.

## Pruebas y puertas
| Caso | Resultado requerido |
|---|---|
| Flags apagadas | UI anterior, sin nuevas consultas ni controles |
| Dos organizaciones / usuario dual | contexto personal separado, permisos administrativos intactos |
| Pendiente / revocada | número legítimo visible; nombres, relaciones y acciones no autorizadas ausentes |
| Aceptada / histórica | expediente propio y estados existentes, sin marcajes |
| Grant retirado / security_revoked | denegación heredada, sin bypass |
| IDs y contexto manipulados | 403/404/409 conforme contrato actual |
| Privacidad futura | versión inmutable, idempotencia, documento ajeno denegado, carrera publicación/acuse |
| Responsable futuro | no autoasignación, revocación concurrente, scopes ajenos denegados |
| UX | 320/390/1440, teclado, errores visibles, estados con texto |

Pendientes jurídicos: contenido/ámbito del aviso, base/finalidades, retención por categoría, canal de derechos, validez de constancias y reglas de acceso histórico. No se inventa texto legal. Pendientes técnicos: aprobar tres tablas, permisos de publicación/acuse, formato documento y custodia/exportación, estrategia de rollback y cobertura del backup. Recomendación: revisar estas decisiones antes de ampliar 5.03; no bloquear las mejoras de consulta ya autorizadas.

## Contrato autorizado para implementación integrada (2026-11-29)
Sustituye las alternativas anteriores: HTML saneado en PostgreSQL, sin recursos externos; borradores editables con revisión optimista, versiones publicadas inmutables con SHA-256, publicación y vigencia separadas. Recibo único por organización, empleado, cuenta, asociación exacta y versión; sesión propia, CSRF y hash presentado. GET no acepta. Una nueva publicación no invalida la aceptación de la versión presentada. No se condiciona el checado al recibo.
Tablas aditivas: labor_onboarding_operators (alcance organizacional explícito, nunca rol comercial), labor_authorities (beneficiario, capacidad, alcance, padre, vigencia y revocación), labor_control_events (auditoría inmutable), labor_privacy_drafts, labor_privacy_versions y labor_privacy_receipts. Las facultades iniciales requieren operador habilitado distinto del beneficiario y referencia de comprobación; el operador no obtiene lectura laboral. Delegación sólo de subconjunto con vigencia acotada, sin autoasignación. Revocación del padre invalida descendientes.
Claves bigint, instantes UTC, fechas de vigencia, UUID de comandos, hashes hexadecimales SHA-256. FK compuestas por organización; recibos enlazan empleado/cuenta/asociación. Índices de alcance y titular. Bloqueos: usuario/autoridad/entidad o vínculo; ninguna recepción escribe marcajes. Publicar bloquea entidad y borrador, verifica revisión y crea versión. Pruebas: contenido peligroso, publicación concurrente, unicidad, asociación cambiada, titular histórico, organizaciones, revocación y escalamiento. Textos legales sólo ficticios.

## Modelo final implementado y validación
La candidatura anterior queda concretada por [MODELO_503_A_506.md](MODELO_503_A_506.md), las migraciones aditivas 000015–000018 y los servicios LaborControl/Authorities/Privacy/Binding/Centers/Attendance. Allí se documentan tipos, claves, FK, índices, invariantes, transacciones y límites efectivos. La recepción incluye la asociación exacta; la vinculación tiene tres modos con simple predeterminado; el punto es independiente de la placa; la idempotencia pertenece a tenant/empleado/comando y los casos incompatibles conservan declaración pendiente.

El orden de bloqueo definitivo está en [informe 506](506_IMPLEMENTACION_MARCAJES.md); sustituye el orden candidato de esta propuesta. La entrega asistida usa labor_control_events con acción separada, nunca labor_privacy_receipts. Geocercas son sólo estructura de versiones. Se permite down únicamente sobre tablas nuevas vacías para validar round-trips del laboratorio, no sobre evidencia existente.

[Implementación, pruebas y continuación única](IMPLEMENTACION_503_A_506_PRIMER_CHECADO.md). Sin autorización implícita de piloto, publicación, migraciones persistentes ni fases posteriores.
