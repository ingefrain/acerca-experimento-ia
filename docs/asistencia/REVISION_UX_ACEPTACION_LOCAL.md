# Revisión UX de aceptación — copia aislada

29/11/2026 · Implementación local para revisión. No incorporada al checkout original, no publicada. Marcador exclusivo de esta copia: **#4338CA 🧩**. Esquema conservado: 91, sin nuevas migraciones.

## Protección de la evaluación en curso

Fuentes originales: `C:\xampp\htdocs\acerca\site`, servidor del propietario `http://localhost:8810/evaluacion-local`. No se detuvo ni reinició ese proceso. No se abrió ni copió su base, sesiones, APP_KEY, almacenamiento o IndexedDB. La organización que el propietario creó sigue siendo de su evaluación; no se presupone una base vacía.

Copia física independiente: `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\site`, servidor `http://localhost:8820/login`. Sin .git, .env original, symlinks de fuentes ni uso del worktree auxiliar. Se reutilizaron únicamente fixtures de la base **verification**, con respaldo SQLite consistente de sólo lectura hacia una base nueva, identidad/clave/cookie distintas y almacenamiento privado propio. No se ejecutó ninguna migración sobre la base de revisión ni sobre la del propietario. Las migraciones de pruebas sólo corrieron en SQLite en memoria.

El runtime fija la base privada por manifiesto e identidad, permite sólo loopback, no carga .env habitual y rechaza conexiones ajenas. Correo, Telegram y avisos externos están deshabilitados; Push permanece simulado. El perfil de navegador usado también es independiente. No se intervino DEMO, producción, PostgreSQL, respaldos ni notificaciones remotas.

Cotejo de protección: 1.473 archivos fuente originales con SHA-256 al iniciar; ningún cambio detectado en el cotejo final. No se inspeccionaron datos del propietario para demostrar esa protección. El inventario excluye cachés y el enlace público de storage.

## Qué cambió

| Área | Implementación en esta copia |
|---|---|
| Login | Contenedor máximo 440 px; control segmentado Correo o usuario / Número de empleado; identificación combinada en un campo |
| Compatibilidad | URLs anteriores siguen llegando al formulario correspondiente; los POST anteriores se conservan. `unified` normaliza sintácticamente antes de reutilizar el resolvedor, fingerprint, autenticación, revocación y limitadores existentes |
| Ambigüedad | Un identificador sólo numérico no se interpreta como número de empleado ni se consulta como alias válido. Número de empleado usa su modalidad explícita, código de empresa y string que conserva ceros |
| Recuperación | Una entrada visual desplegable conserva ambos mecanismos y rutas; no cambia sus tokens ni validaciones |
| Contraseña | `AccountPasswordRules` reúne la regla pública existente: 8–72 caracteres, mayúscula, minúscula, número y confirmación. Componente compartido en activación pública, invitaciones/recuperación personal, reset por correo, cambio propio y responsable ficticio |
| Coherencia | La designación de responsables antes exigía 12–128 sin confirmación: ahora usa exactamente la regla pública y confirmación. Ninguna contraseña existente se cambia |
| Administración | Panel con tarjetas de tareas ya autorizadas, contador de áreas, botones uniformes, búsqueda y tabla responsive de empleados, formularios en columnas |
| Pantallas de gestión | Horarios, centros, jornadas e incidencias administrativas usan navegación lateral a 1100 px o más, desplegable compacto en anchos menores. Secciones personales conservan su modalidad |
| Móvil laboral | Conservados hamburguesa, autenticación, permisos, acciones de checado y motor laboral; no se modifican terminales ni lógica de jornadas |

No hay consultas de disponibilidad ni endpoints para enumerar usuarios. El resolvedor de usuario/correo sigue dando errores genéricos y comprobando cuentas activas. La validación sintáctica de una entrada no revela que exista una cuenta. La interfaz de contraseña nunca usa `old(password)` ni almacena el secreto en borradores; el indicador sólo procesa el valor presente en el formulario. La prueba de creación genera un secreto efímero que no se conserva en el arnés o evidencias.

## Qué interfaz está evaluando cada persona

| Contexto | Interfaz real existente | Alcance |
|---|---|---|
| Laboratorio | `/evaluacion-local`, manifiesto y operador explícitos | Crear/habilitar empresa ficticia y designar responsable; no es alta comercial |
| Responsable laboral | `/asistencia`, empleados/patronales, horarios, centros, privacidad, facultades, jornadas/incidencias | Sólo tareas que devuelve `LaborNavigation` y autorizan las políticas; el rediseño no concede accesos |
| Trabajador | Perfil, organizaciones, expediente, cuenta, checador e historial | Cuenta y concesión propias; no se convierte en administrador |
| Residente | Terminal portable, captura colectiva/offline y ámbitos expresamente delegados | No suplanta identidad o conformidad del trabajador; no se rediseñó su motor en esta intervención |
| Integración comercial pendiente | Incorporación productiva de empresas y habilitación comercial de estos incrementos | El flujo ficticio no implementa contratación, cobro ni habilitación de clientes reales |
| Diseño pendiente | Ciclo de vida ampliado de obras y 5.12 | Sólo propuestas/bocetos, sin servicios, migraciones o rutas operativas |

## Evidencia y validación

[Galería completa](GALERIA_UX.html), [manifiesto visual](GALERIA_UX_MANIFIESTO.json), [resultado de pruebas — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [JUnit — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md), [verificación de navegador — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).

80 capturas nuevas de Laravel real: antes y después de diez vistas/estados en 320, 390, 768 y 1440 px. Incluyen ambas modalidades de login, componente de contraseña, incorporación ficticia, panel del responsable, empleados, horarios, obras, jornadas e incidencias. Mismo fixture base; sólo las pruebas posteriores de creación añaden responsables ficticios, sin alterar hechos laborales. La galería conserva 285 entradas históricas y agrega 20, total 305, con 18 comparaciones (10 de esta revisión).

Pruebas focalizadas: 89 tests / 917 assertions, SQLite memoria. Suites `UnifiedLoginUxTest`, `AccountActivationTest`, `PasswordRecoveryTest`, `LoginRateLimitTest`, `RememberLoginTest`, `EmployeeIdentityTest`, `EmployeeIdentityViewsTest`, `EmployeeAccessViewsTest`, `LocalAcceptanceNavigationTest`, `LaborNavigationCompatibilityTest`. Se valida acceso unificado real, revocación, contratos antiguos, ceros iniciales, flag apagado, regla pública y confirmación, ámbitos y límite compartido entre formularios.

Navegador real: login/logout, enlaces del control segmentado con teclado, reglas inválidas/válidas y confirmación, mostrar/ocultar contraseña y creación ficticia efectiva; ausencia de scroll horizontal de página en las 80 capturas; sidebar en escritorio y contenido apilado en móvil. Tablas extensas pueden desplazarse dentro de su región accesible, sin ensanchar toda la página. Se inspeccionaron visualmente muestras de login móvil, contraseña, panel, empleados y horarios/obras. La galería comprueba rutas de recursos, anchos, filtros y foco de teclado.

Incidencias durante verificación: faltó inicialmente APP_KEY de pruebas al no copiar .env; se resolvió con clave aleatoria del proceso. La extracción del componente perdió el atributo del botón de activación; la regresión lo detectó y se restauró. Se corrigieron codificación y posición del botón de mostrar contraseña. Una doble navegación del arnés CDP interrumpió una prueba; se separó navegar de recargar y pasó al repetir. Ninguna incidencia exigió tocar el entorno del propietario. Los fallos de respuesta de pruebas no se conservan como HTML público con tokens efímeros.

No se afirma conformidad completa con lectores de pantalla: falta revisión humana con lector y teléfono. PostgreSQL no se probó ni necesita migraciones para estos cambios; su validación futura, si se solicita, debe ser desechable. No se repitieron auditorías generales o ensayos remotos.

## Propuestas y manual

- [Ciclo de vida de obras](PROPUESTA_CICLO_VIDA_OBRAS.md): finalizar, archivar, desarchivar, reapertura, periodos y offline tardío; migraciones sólo propuestas.
- [5.12](512_PROPUESTA_TECNICA_MANIFESTACIONES.md): dos manifestaciones independientes sobre versión/digest, permisos, carreras, revocación, nueva evidencia y pendientes de decisión.
- [Diseños visuales, sin backend](ux/refinamiento-20261129/disenos.html).
- [Manual de revisión aislada](manual/REVISION_UX_AISLADA.md).

## Incorporación posterior sin sobrescribir trabajo

**No ejecutar mientras el propietario continúe revisando 8810.** Esta entrega no incluye incorporación automática ni paquete de publicación.

1. Esperar confirmación de que terminó la evaluación. Conservar su base, APP_KEY, sesiones, IndexedDB, storage, cron y lanzador. No sustituir su directorio por esta copia.
2. Revisar [inventario por archivo — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md): hash original esperado y hash revisado. El verificador `scripts/ux-refinement/check-incorporation.py` sólo lee y no incorpora archivos. Las bases anteriores de los archivos modificados se conservan en `private/baseline-sources` para conciliación de tres versiones. Para cada archivo existente comparar el original actual; si difiere, hacer conciliación de tres versiones, nunca sobreescribir. Para archivos nuevos exigir que no existan en destino.
3. Revisar diffs y trasladar sólo cambios de aplicación/pruebas aprobados. Llevar documentación/galería por separado preservando capturas históricas. Las nuevas imágenes de esta revisión se agregan sin sustituir carpetas anteriores. Comparar también el generador de galería con su original actual antes de integrar.
4. **Excluir** `scripts/acceptance-review` de esta copia (adaptados sólo para aislamiento), runtime/manifest privados, bases, claves, accesos, perfiles de navegador, vendor, storage, bootstrap/cache y .env. `scripts/ux-refinement` es arnés de revisión, no reemplazo del lanzador owner. No incorporar todo el árbol con una copia masiva.
5. Repetir pruebas focalizadas con SQLite memoria y revisar login con flags encendidos/apagados. Acordar cualquier reinicio futuro del servidor owner por separado; no migrar ni resetear datos. El marcador requiere revisar el valor actual antes de una futura integración aprobada.
6. Obra recurrente y 5.12 requieren aprobación posterior de sus propuestas; sus documentos no autorizan escribir tablas. Publicación, Git y despliegue quedan fuera de este procedimiento.

## Acceso para el propietario

Abrir `http://localhost:8820/login` con las cuentas ficticias del archivo privado `C:\Users\ing_e\AppData\Local\Acerca\ux-refinamiento-20261129\private\ACCESOS_REVISION.txt`. No se incluyen claves en este informe o en la galería. Para arrancar más adelante, si fuera necesario, usar exclusivamente `scripts/ux-refinement/Start-UxReview.ps1` dentro de esta copia; no inicia ni detiene 8810. No ejecutar los lanzadores antiguos copiados.

La revisión original puede continuar en paralelo. Pendientes: valoración del propietario, revisión con lector/teléfono, decisiones de ciclo de vida y 5.12, e incorporación controlada sólo después de finalizar su evaluación. Nada de esta entrega cambia la disponibilidad documentada de DEMO.
