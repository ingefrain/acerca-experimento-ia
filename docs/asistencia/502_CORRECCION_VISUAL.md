# 5.02 — corrección visual local

28 de noviembre de 2026. Autorización: corrección exclusivamente visual de la solicitud de preparación operativa. El cierre técnico 5.02 fue aceptado por el propietario; no se repitió su desarrollo ni se publicaron cambios.

## Implementación

El panel laboral reutiliza los botones, navegación, formularios, bordes y color violeta existentes en el panel Acerca. `labor.css` conserva sólo composición y ajustes del módulo, sin usar el color del marker como identidad. En el portal personal se mantiene la marca de la organización cuando existe; el fallback sin marca pasa al violeta Acerca. Los colores de aviso, error y estado conservan su función semántica.

El alta inicia con numeración automática. JavaScript muestra/habilita/exige sólo el campo manual o la reserva cuando se selecciona su modalidad. Los campos de la modalidad inactiva no se envían. La selección y el dato anterior se conservan tras validación, y los errores siguen visibles con asociación ARIA. Sin JavaScript, un aviso y los campos disponibles permiten continuar el formulario. Las reglas del servidor, asignación de números, permisos y aislamiento no se modificaron.

No se alteró el orden del menú Operación. La prueba de navegación mantiene cobertura del orden Agenda → Control de asistencia → Fidelización y de visibilidad por acceso. La prueba de branding sólo actualiza el valor esperado del fallback; conserva las comprobaciones de marca configurada y valores inválidos.

Marker local en `config/acerca.php`: **#2563EB 🧭**, nuevo respecto de #0F766E 🌿. No publicado, ni cambiado sólo en un servidor.

Archivos de aplicación: `public/assets/employee/labor.css`, nuevo `labor-form.js`, vistas `resources/views/labor/{shell,index,form}.blade.php`, fallback en `app/Identity/EmployeePortalBranding.php` y marker. Se actualizaron los exportadores de evidencia para escribir en un directorio distinto y conservar las capturas originales.

## Pruebas y capturas

20 pruebas y 442 aserciones: LaborViewsTest, EmployeeIdentityViewsTest, AdminNavigationTest y ProfileMenuTest. SQLite en memoria, sin migraciones persistentes. El nuevo caso comprueba automatic/manual, campos ocultos, conservación de número con ceros, errores visibles y ausencia de empleado creado ante datos inválidos. Se corrigió durante la validación la inclusión del script para usar el stack de scripts real del layout; el conjunto final pasó. [Salida — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Navegador Edge con perfil temporal exclusivo y preview estático local: siete páginas en 1440, 390 y 320 px; 21 combinaciones, cero desbordamientos horizontales detectados. Navegación por teclado de desplegables y transiciones automatic/manual/reservation comprobadas, incluyendo qué campos se envían. Se generaron 27 PNG: 21 vistas y seis capturas de los modos adicionales. [Informe DOM — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Las vistas provienen del render de Blade con dos organizaciones y personas ficticias de tests. El preview sanitiza CSRF y omite el heartbeat; no es una sesión comercial ni una captura de producción. Se inspeccionaron visualmente escritorio y móvil; las capturas largas incluyen la barra inferior fija del layout móvil existente.

- [Empleados escritorio — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Empleados móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Número manual móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Reserva móvil — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- [Manifiesto de código y evidencias — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

Las capturas originales de `502-ui` y su manifiesto siguen siendo evidencia histórica del cierre anterior. Las nuevas corresponden a esta corrección. No se reejecutó la batería PostgreSQL completa por un cambio visual; sus resultados anteriores permanecen identificados como históricos en [502_IMPLEMENTACION](502_IMPLEMENTACION.md). La validación operativa del motor y el piloto CPQ siguen pendientes.

Al cierre se detuvieron el preview y el navegador exclusivos de la prueba; el perfil temporal de Edge se eliminó tras verificar su ruta y ausencia de procesos. Las evidencias solicitadas se conservaron.
