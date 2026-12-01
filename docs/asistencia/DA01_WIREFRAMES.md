# ACERCA Asistencia — Wireframes iniciales DA-01

**Versión:** 0.2 · **Fecha:** 28-11-2026 · **Estado:** baja fidelidad conceptual; revisión de propietario pendiente.  
**Destino:** `docs/asistencia/DA01_WIREFRAMES.md`  
Estos bocetos son referencias de estructura, no capturas del sistema ni mockups aprobados. En DA-01A reutilizar componentes y rutas actuales. No alterar globalmente login en A. D-016/D-017 aprobadas; B necesita puerta técnica y cierre de A. Datos ficticios.

## UI-EMP-001 — Mi espacio laboral (DA-01A)

```text
┌────────────────────────────────┐
│ ACERCA           [Mi cuenta ▾] │
├────────────────────────────────┤
│ Mi espacio laboral             │
│ [Organización autorizada ▾]    │
│                                │
│ ┌────────────────────────────┐ │
│ │ Nombre de la persona       │ │
│ │ [Logo] Empresa · Acceso    │ │
│ │ Estado: activo/histórico   │ │
│ └────────────────────────────┘ │
│ Datos de contacto              │
│ Cambiar contraseña             │
│ Mis organizaciones            │
│                                │
│ Asistencia aún no disponible   │
│                                │
│ [Panel de gestión]*            │
│ [Cerrar sesión]                │
└────────────────────────────────┘
* Sólo si tiene permisos administrativos.
```

Perfil propio, sin indicadores ni reportes ficticios. Estado histórico no concede captura. En móvil una columna; escritorio aprovechar layout existente sin navegación ajena. Si no existe ruta de cuenta segura reutilizable, informar antes de duplicarla. Sin enlaces inertes que parezcan funcionalidades reales.

## UI-EMP-002 — Selección de contexto (DA-01A)

```text
┌────────────────────────────────┐
│ Seleccionar organización       │
│                                │
│ ( ) Empresa A · Personal       │
│ ( ) Empresa B · Personal       │
│                                │
│ [Continuar]                    │
└────────────────────────────────┘
```
Sólo organizaciones autorizadas por servidor; un contexto no concede nuevos permisos. Si una sola, simplificar; si revocada, actualizar lista y explicar. Doble función: cambiar de área de forma explícita y mantener identidad.

## UI-EMP-003 — Administración de accesos personales (DA-01A)

```text
┌───────────────────────────────────────────┐
│ Panel Acerca / Accesos laborales           │
│ [Buscar dentro de organización] [Agregar] │
│ Nombre     Acceso          Acción         │
│ Persona A  Activo          [Gestionar]    │
│ Persona B  Histórico       [Gestionar]    │
│                                           │
│ [Ver detalle / Confirmar retiro]          │
└───────────────────────────────────────────┘
```
Sólo responsables expresamente autorizados. Alta de cuenta nueva según flujos existentes seguros en A; si la asociación a cuenta requiere nueva aprobación, no improvisarla. Sin búsqueda global de usuarios ni edición de credenciales ajenas. Modal de confirmación identifica la organización afectada, no cambia otros roles.

## UI-AUT-001 — Acceso futuro (DA-01B, D-016 aprobada)

```text
┌────────────────────────────────┐
│ ACERCA                         │
│ Iniciar sesión                 │
│ Usuario o correo electrónico   │
│ [____________________________] │
│ Contraseña                     │
│ [________________________][👁] │
│ [ ] Recordar sesión            │
│ [Iniciar sesión]               │
│ [Entrar con número y empresa]  │
│ ¿Olvidaste tu contraseña?      │
└────────────────────────────────┘
```
Agregar modo explícito alternativo: número de empleado + identificación de empresa + contraseña. No adivinar modalidad por aspecto numérico. Identificador de empresa pendiente D-029; mensajes sin enumeración. No cambiar pantalla legacy en A. Mensajes genéricos ante error; sin confirmar existencia de cuentas. Accesible por teclado y lector de pantalla.

## UI-AUT-002 — Invitar empleado (DA-01B)

```text
┌────────────────────────────────┐
│ Invitar empleado               │
│ Nombre [_____________________] │
│ Organización [Empresa A]       │
│ Correo personal (opcional)     │
│ [____________________________] │
│ [Revisar y enviar invitación]  │
│ [Generar QR de activación]     │
│                                │
│ Estado: pendiente / enviada   │
│ / activada / vencida / error   │
│ [Corregir] [Reemitir] [Anular]  │
└────────────────────────────────┘
```
Mostrar resumen de dirección para confirmar captura antes de enviar; no afirmar entrega por aceptación del proveedor. QR temporal individual, visible al responsable autorizado; no mostrar secreto de recuperación a terceros. Cuenta existente sigue flujo de aceptación autenticada. No implementar en A.

## UI-AUT-003 — Activación de cuenta (DA-01B)

```text
┌────────────────────────────────┐
│ Activa tu cuenta de Acerca     │
│ Empresa: [contexto validado]   │
│ Nombre de usuario [_________]  │
│ Contraseña        [_________]  │
│ Confirmar         [_________]  │
│ Aviso aplicable [Consultar]    │
│ [Confirmar activación]         │
│                                │
│ Ya tengo cuenta [Iniciar sesión]│
└────────────────────────────────┘
```
No mostrar PII antes de comprobar token y alcance. POST explícito, token vencido/cancelado: contactar al responsable. Cuenta ya existente: autenticación y aceptación de vínculo, no reset de contraseña. Correo verificado sólo tras completar flujo de correo; QR sin correo aprobado como capacidad; requiere identidad verificada y diseño técnico.

Tras activación puede mostrarse más adelante la opción de vincular navegador. Los wireframes de desafío numérico y checado se definirán en 5.04/Fase 02; no son parte de esta entrega.

## Estados transversales

Sin acceso, organización revocada, sesión expirada, error de validación, envío fallido, enlace vencido, cuenta existente, correo no disponible, sin permiso de gestión. No usar únicamente color; textos explícitos, foco, teclado, responsive y confirmación posterior al servidor.

## Almacenamiento y evolución

Guardar este archivo desde ahora en `docs/asistencia/`. En Figma crear un proyecto/página «ACERCA Asistencia / DA-01», cuando se comience a validar visualmente las pantallas. Usar IDs estables (UI-EMP-001 etc.) para nombrar frames. Exportaciones PNG/SVG aprobadas en `docs/asistencia/ux/wireframes/DA01/` con nombre `UI-EMP-001_v01.svg` o `.png`; mockups en `docs/asistencia/ux/mockups/DA01/`. Registrar enlace Figma, versión y aprobación en este documento; no guardar secretos ni capturas con datos reales. No es necesario guardar por separado los bocetos ilustrativos de cada chat.

## UI-AUT-004 — Acceso mediante número laboral (DA-01B)

```text
[ACERCA]  Iniciar sesión como empleado
Empresa [código público de empresa]
Número de empleado [0024]
Contraseña [________________] [mostrar]
[Iniciar sesión]
[Usar nombre de usuario o correo]
[Recuperar acceso]
```
Código de empresa y unicidad según D-029. No mostrar listado global de empleados ni confirmar cuenta existente. Logo de empresa sólo desde contexto público validado, sin revelar membresía. Errores genéricos, soporte accesible.

## UI-AUT-005 — Recuperación supervisada (DA-01B)

```text
Recuperar acceso a mi cuenta
[Empresa / identificador] [Número laboral]
[Solicitar asistencia al responsable]
Estado: requiere verificación
-- Responsable autorizado --
[Verificar identidad] [Generar QR temporal]*
-- Empleado --
[Escanear / abrir QR] [Nueva contraseña] [Confirmar]
```
* QR sólo después de autorización del alcance correcto. Cuenta multiempresa: derivación a Acerca con verificación reforzada independiente, no exponer otras membresías al empleador. QR de recuperación no equivale al de alta ni al de checado. No implementar hasta cerrar procedimiento D-030.

## Identidad visual D-023

En portal, invitación contextual y pantallas laborales, mostrar logotipo y colores empresariales cuando estén disponibles, reutilizando patrón comprobado de Fidelización. Fallback Acerca y contraste de estados/acciones; no usar colores de marca para ocultar advertencias. Logo no implica autorización. El login global puede permanecer con marca Acerca; selector y portal reflejan empresa seleccionada. Guardar esta revisión en `docs/asistencia/DA01_WIREFRAMES.md`; todavía no exportar imágenes de Figma ni aprobar mockups.
