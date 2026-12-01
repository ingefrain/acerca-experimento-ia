# ACERCA Asistencia — Recorrido de incorporación de trabajadores

**Versión:** 0.1 · **Fecha:** 28-11-2026 · **Estado:** candidato de diseño de baja fidelidad, pendiente de revisión. **Destino:** `docs/asistencia/02_WIREFRAMES_INCORPORACION.md`.

Este documento complementa el inventario V05 y DA01_WIREFRAMES.md. No reemplaza el Plan Maestro, el registro de decisiones ni la propuesta técnica de DA-01B. Los SVG se guardan en `docs/asistencia/ux/wireframes/incorporacion/`. Importar en Figma y conservar los IDs; los archivos son gráficos vectoriales estáticos, no componentes interactivos de Figma. Todos los datos, obras, marcas de texto y números de desafío son ficticios. No se emiten invitaciones ni QR válidos.

## 1. Base comprobada y límites

Según el informe DA01A_IMPLEMENTACION.md compartido por el propietario: 113 pruebas y 1.771 aserciones aprobadas en SQLite en memoria; 11 comprobaciones posteriores, 319 aserciones. DA-01A utiliza `employee_access_managers`, `employee_access_grants`, `employee_access_events`, `users.id` y contexto personal separado. Permiso de gestión actual de ámbito organizacional, no apto por sí solo para residentes. Asociación sólo con cuentas activas previamente comprobadas, aceptación por titular con contraseña actual y POST; no permite crear cuentas nuevas. PostgreSQL 18.6 y concurrencia fueron validados después en laboratorio desechable (98 pruebas/1.394 aserciones); operación persistente/remota y PostgreSQL 14 exacto siguen pendientes. DA-01B recibió autorización posterior y está implementado localmente; ver `DA01B_IMPLEMENTACION.md`. Este recorrido conserva componentes futuros no implementados (residentes, empleo, cookie y desafío). No confundir concesión de acceso con relación laboral. Ningún cambio de código se autoriza aquí.

D-016, D-017, D-029, D-030, D-036: identidad global y acceso por username, correo personal verificado o empresa + número laboral; correo opcional; recuperación independiente en multiempresa. D-037: residente delegado da de alta trabajadores y configura puntos. D-041–044: obras creadas por administrador, placas reutilizables, límites de geocerca, Web Push en MVP. D-045–047: terminal portátil del residente, offline inicialmente sólo en ella, autorización configurable de 24 h como hipótesis de prueba. Estas decisiones ya fueron comunicadas a Codex para consolidación documental. No reabrirlas ni sustituir su documentación en ejecución.

## 2. Secuencia de incorporación

```mermaid
flowchart TD
 A[Residente autenticado y autorizado] --> B[Alta laboral en centro autorizado]
 B --> C{Canal de incorporación}
 C -->|Más adelante| D[Sin cuenta: kiosco o captura asistida]
 C -->|QR| E[Invitación temporal supervisada]
 C -->|Correo| F[Invitación por correo con entrega revisada]
 E --> G[GET presenta invitación sin consumirla]
 F --> G
 G --> H{Identidad existente?}
 H -->|Sí| I[Autenticación de cuenta existente]
 H -->|No| J[Crear cuenta con credenciales propias]
 I --> K[Validar token y asociación sin segunda aprobación]
 J --> K
 K --> L[POST de aceptación del titular]
 L --> M[Portal personal]
 M --> N{Vincular este navegador?}
 N -->|No| O[Continuar sin cookie laboral]
 N -->|Sí| P{Política de empresa}
 P -->|Automática| Q[Revalidar y emitir mediante POST]
 P -->|Supervisada| R[Desafío numérico]
 R --> S[Operador verifica identidad y selección]
 S --> Q
 Q --> T[Credencial exclusiva de marcajes]
```

El alta laboral, la cuenta, la concesión y la credencial tienen estados independientes. El responsable no crea contraseñas definitivas ni controla la cuenta global. La invitación por correo verifica posesión del correo sólo tras acción válida, no identidad del trabajador por sí sola. Un error de destinatario debe poder cancelarse y corregirse. Si existe cuenta previa, autenticar y comprobar asociación antes de aceptar, sin revelar la existencia de otras cuentas/organizaciones al residente. El aviso laboral se presenta y registra por versión; recepción no equivale a consentimiento general o acuerdo de jornada.

## 3. Inventario de variantes y trazabilidad

| Archivo SVG (390 × 844) | Pantalla / variante | Actor | Requisitos y flujos | Incremento dependiente |
|---|---|---|---|---|
| UI-ADM-002_v01_lista.svg | Personal autorizado | Residente | RF-EMP-001/002/003, FL-03/22 | Dominio laboral y delegación |
| UI-ADM-002_v01_alta.svg | Alta laboral | Residente | RF-EMP-001/002/003, FL-03/22 | Dominio laboral y delegación |
| UI-AUT-002_v01_canal.svg | Canal de invitación | Responsable | RF-AUT-003, FL-03/22 | DA-01B + alta laboral/delegación para residente |
| UI-AUT-002_v01_qr.svg | Presentación de QR | Responsable | RF-AUT-003, FL-03/22 | DA-01B |
| UI-AUT-002_v01_correo.svg | Invitación por correo | Responsable | RF-AUT-003, DA01-11/21, FL-03/04 | DA-01B |
| UI-AUT-003_v01_activacion.svg | Activación/elección de cuenta | Titular | RF-AUT-001/002/003, RF-PRI-001, FL-04 | DA-01B |
| UI-VIN-001_v01_desafio.svg | Desafío numérico | Titular | RF-VIN-001/002, FL-05 | 5.04 |
| UI-VIN-002_v01_autorizacion.svg | Autorización numérica | Responsable | RF-VIN-001, FL-05 | 5.04 + alcance delegado |

Se conserva UI-EMP-001/002/003 y la pantalla de aceptación ya implementada como referencias de DA-01A. No se añade un ID para cada variante. La aceptación existente debe revisarse al integrar una cuenta nueva; no duplicar una operación ni saltarse las comprobaciones del titular. Los diseños de residente no habilitan la implementación de alta de expedientes dentro de DA-01B; si necesita una referencia laboral mínima para login, Codex debe proponerla sin sustituir el futuro modelo Employee/Employment.

## 4. Anotaciones y estados

- Lista y alta: sólo centros y entidad patronal autorizados. Búsqueda limitada al ámbito laboral. No buscar cuentas globales por nombre, correo o teléfono. Número de empleado como texto; ejemplo 003 no fija longitud ni generación. Si ya existe un expediente, resolver sin duplicarlo. El residente no crea obras. Alta laboral/invitación/reasignación de permisos requieren conexión inicialmente. Offline sólo consulta mínima y captura preparada, no nuevas altas.
- Canal: QR, correo personal accesible o incorporación posterior. Un trabajador sin cuenta puede registrar por kiosco/captura asistida una vez exista ese dominio; no se promete que DA-01A/B permita marcajes.
- Invitación: estado sin enviar, enviada sin confirmar, activación completada, vencida, cancelada, fallo. Confirmar correo con el trabajador; comprobar recepción mediante acción explícita. No activar por GET ni por escáner de enlaces. Reemitir invalida anterior. QR personal temporal, distinto del QR permanente de obra y del desafío colectivo de terminal. Vigencias a fijar en diseño técnico. Evitar PII y secretos en URLs y logs.
- Activación: cuenta nueva o existente; credenciales propias, sin correo obligatorio. Resolver conflictos de cuenta sin revelar datos ajenos. Mostrar aviso laboral y aceptación del titular según versión aprobada. El formulario de nueva cuenta no aplica si se elige cuenta existente; ese camino abre login convencional y aceptación. No forzar la vinculación. No ofrecer reportes ficticios.
- Vinculación: la automática requiere sesión y decisión explícita, no simples GET. La supervisada muestra un número al trabajador y tres alternativas al aprobador. Sólo autorizar una solicitud concreta, vigente, asociada al navegador y relación correctos. Limitar intentos y regenerar tras error según protocolo aprobado; evitar reutilización y carreras; completar por POST del navegador titular tras aprobación. Un desafío acertado no prueba por sí solo identidad ni presencia. Revocar credencial no desactiva cuenta global. La cookie no abre `/mi-espacio`. No reactivar desafío en Fidelización; recuperar sólo patrones/código histórico apropiado.
- Marca: espacio para logo y nombre comercial, contraste/fallback de Acerca; en mockups reutilizar CSS, tipografía e identidad realmente implementados. No interpretar gris como paleta definitiva. Móvil primero; añadir estados desktop, teclado, zoom, lector de pantalla, foco, errores y carga en revisión UI. Las pantallas estáticas no implementan navegación o validaciones.

## 5. Criterios de revisión del recorrido

1. Un residente de A no puede listar ni incorporar a personal de B si carece de delegación, ni cruzar tenants por manipulación de IDs. No necesita membresía administrativa amplia.
2. Un empleado sin correo puede continuar por QR; sin teléfono, conservar expediente y alternativa asistida. Una cuenta existente no se duplica por una nueva relación.
3. Correo mal capturado y QR vencido no permiten toma de identidad; D-050 permite al titular completar por POST la activación con token válido sin segunda aprobación administrativa; el empleador no obtiene la contraseña.
4. Tras aceptar acceso, la vinculación es opcional. Si exige desafío, selección inválida o solicitud revocada no emiten credencial. Si el navegador actual pertenece a otra identidad, no operar silenciosamente.
5. El portal y la cookie tienen permisos independientes; baja y revocación aplican a la relación correspondiente, preservando acceso histórico autorizado y otras empresas.
6. Probar escenarios CPQ con dos obras, trabajadores sin correo o teléfono y conectividad intermitente, sin usar datos reales. Para DA-01B no adelantar motor de marcajes ni offline.

## 6. Próximos pasos

DA-01A ya cuenta con validación PostgreSQL 18.6 local aislada; la propuesta DA-01B está disponible para revisión y autorización técnica. Este lote mantiene su condición de wireframes candidatos. Coordinar los wireframes con la propuesta DA-01B, el futuro modelo laboral y el mecanismo histórico de coincidencia numérica. No modificar código, no desplegar y no ejecutar migraciones por este documento. Después del recorrido de incorporación, diseñar terminal portátil y checado (incluida preparación offline, recibo local, sincronización y conflictos), conforme a D-045–047. El detalle de número laboral (ámbito exacto, generación, longitud), protocolo de comprobación de identidad, expiración de invitación y políticas de dispositivo tiene propuesta en DA01B_PROPUESTA_TECNICA.md para el alcance de identidad; las políticas de dispositivo siguen fuera de B. No se fija obligación normativa ni se certifica cumplimiento.

## Reconciliación del cierre DA-01B

D-048/049: numeración automática o manual, textual e históricamente reservada; el formulario implementado es gestión de referencia de acceso, no UI-ADM-002 ni alta de empleo. D-050: el responsable verifica destinatario antes de emitir; la activación posterior depende del token válido y aceptación explícita, sin aprobación humana adicional. Una referencia ligada requiere autenticación del titular y no se reasigna. La entrega equivocada puede permitir reclamar una referencia no ligada; revocar/reemitir, o retirar la concesión errónea y usar otro número si ya se consumió. El correo de entrega sólo se registra como personal si el nuevo titular lo confirma expresamente. QR no verifica email. Los SVG anteriores se conservan como antecedente; la evidencia de implementación local está en el informe de B. FL-05 y sus políticas no se implementaron.
