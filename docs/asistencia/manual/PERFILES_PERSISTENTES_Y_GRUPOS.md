# Usuarios, perfiles y grupos de seguridad

30/11/2026 · **Implementación exclusivamente de laboratorio. No incorporada a 8830 ni disponible en DEMO.** [Galería real, cinco anchos](../GALERIA_PERFILES_PERSISTENTES_Y_GRUPOS.html).

## Administrar una empresa pequeña

En Control de asistencia → Gestión de accesos abre **Usuarios**. Busca a la persona y pulsa **Asignar perfil**. Elige usuario, perfil y ámbito; la vigencia habitual es **Hasta que se retire**. Indica brevemente el motivo y pulsa **Revisar y guardar**. Revisa las personas y el alcance antes de confirmar. No necesitas crear grupos ni seleccionar facultades individuales.

![Usuarios](../evidencias/perfiles-persistentes-20261130/screens/usuarios-1440.png)
![Asignar perfil](../evidencias/perfiles-persistentes-20261130/screens/asignar-perfil-390.png)

La asignación sólo se acepta si el administrador puede conceder **todas** las facultades del perfil en ese ámbito y durante la vigencia pedida. Si su autorización termina, selecciona una vigencia compatible; el sistema no inventa una fecha ni completa facultades faltantes. Los perfiles extraordinarios requieren autorización expresa y no forman parte de la designación ordinaria.

## Varios usuarios y retirada

Selecciona usuarios en el listado y pulsa **Asignar a seleccionados** para aplicar un perfil completo con una sola revisión. **Retirar perfiles directos** revisa los perfiles directos de esas personas. Mantiene los accesos provenientes de grupos, excepciones individuales, credenciales laborales, sesiones y roles comerciales.

![Revisión masiva](../evidencias/perfiles-persistentes-20261130/screens/asignacion-masiva-impacto-1440.png)
![Retirada masiva](../evidencias/perfiles-persistentes-20261130/screens/retirada-masiva-impacto-390.png)

Para retirar sólo una asignación abre la ficha, selecciona el perfil y revisa su retirada. Para cambiar su ámbito o vigencia selecciona exactamente una asignación y **Cambiar ámbito o vigencia**: la anterior queda en el historial. Revisa siempre la vigencia resultante. **Retirar una asignación no significa retirar todos los accesos de una persona.** Esta pantalla no ofrece una revocación total de cuenta.

## Mantener perfiles

En **Perfiles**, consulta los conjuntos adoptados o personalizados. Los predefinidos están disponibles directamente al asignar. **Crear perfil** permite partir de una base; abre el detalle de facultades sólo cuando sea necesario. **Modificar y revisar impacto** aplica el cambio centralmente a sus asignaciones vigentes. La versión y las procedencias quedan guardadas automáticamente; no hay publicación manual ni números de versión que administrar.

![Perfiles](../evidencias/perfiles-persistentes-20261130/screens/perfiles-1440.png)
![Editar](../evidencias/perfiles-persistentes-20261130/screens/editar-perfil-1440.png)

Una facultad retirada deja de autorizar a los dependientes de esa fuente. Otra fuente legítima independiente puede seguir autorizando. Volver a añadir una facultad crea una fuente nueva y no resucita delegaciones antiguas. El detalle avanzado de la revisión muestra las dependencias y fuentes conservadas.

## Grupos opcionales

En **Grupos** crea un equipo, añade integrantes y asigna uno o varios perfiles. No hay grupos dentro de grupos. Cada incorporación vuelve a revisar todos los perfiles del grupo. Retirar a un integrante conserva sus perfiles directos y los que provengan de otros grupos.

![Grupo](../evidencias/perfiles-persistentes-20261130/screens/grupo-detalle-1440.png)

## Designación inicial e históricos

La designación ocurre **una vez**, dentro de la incorporación empresarial autorizada, con confirmación expresa de Responsable laboral + Administración de accesos laborales. No amplía responsables existentes. Después, el administrador empresarial puede gestionar los perfiles dentro de sus propias facultades sin intervención interna ordinaria.

Las concesiones anteriores siguen siendo individuales, con sus fechas originales. Una coincidencia con un perfil no convierte a la persona en integrante. Consulta las excepciones desde el detalle avanzado. La conversión técnica requiere revisión explícita, equivalencia exacta y ausencia de dependencias; no existe conversión masiva automática.

## Reintentos, teclado y offline

Si no se conoce el resultado de guardar, usa **Reintentar el mismo cambio**. No generes otra asignación para sustituir una respuesta perdida. Si cambió la revisión o su vigencia, vuelve a revisar el efecto.

Tab recorre los controles del modal; Escape cierra y devuelve el foco cuando no hay un resultado desconocido. Los cambios pendientes usan las confirmaciones compartidas. En móvil las tablas tienen desplazamiento interno, sin desbordar la página.

Las vigencias de sesiones, PIN, invitaciones, terminales y paquetes offline siguen siendo independientes. Una facultad indefinida **no** hace indefinido un paquete offline. La evidencia v1 se conserva; los paquetes v2 añaden procedencia. Revocar una fuente mientras el dispositivo está desconectado exige recuperación/revisión al volver, sin borrar lo capturado.

## Guiones de tutoriales

1. **Empresa pequeña (2 minutos):** entrar como administradora ficticia → Usuarios → seleccionar persona, Consulta y auditoría, toda la empresa → revisión → guardar → abrir ficha.
2. **Asignación y retirada masiva (2 minutos):** seleccionar dos integrantes → asignar perfil → comprobar ambos → retirar perfiles directos → explicar que grupos y acceso personal se conservan.
3. **Cambio central de perfil (3 minutos):** abrir Perfiles → consultar facultades → modificar → revisar personas y dependencias → confirmar → comprobar fuente conservada y nuevo historial.
4. **Grupo opcional (2 minutos):** crear Supervisión Norte → añadir integrantes → asignar Residente de obra con ámbito Norte → demostrar que no permite asistencia fuera de Norte.
5. **Incorporación segura (2 minutos):** operador autorizado → nueva organización ficticia → designación explícita → cerrar sesión → responsable administra usuarios ordinariamente. No mostrar contraseñas.
6. **Contingencia (2 minutos):** explicar revisión vencida y reintento del mismo comando; mostrar procedimiento de recuperación offline sin borrar evidencia.

Grabar sólo después de autorización para incorporar a la evaluación. Utilizar cuentas ficticias y ocultar credenciales, cookies, tokens, rutas privadas y consola de red. Probar lector de pantalla y teléfono físico en esa aceptación posterior; las capturas presentes no acreditan esa prueba humana.
