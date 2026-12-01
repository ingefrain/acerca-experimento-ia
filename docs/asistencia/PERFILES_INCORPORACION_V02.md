# Perfiles comprensibles e incorporación V02 — 30/11/2026

Implementado exclusivamente en la copia refinada local. Validado primero en la candidata de 8831 y aplicado a las fuentes de 8830 sin reiniciar su proceso. **Esquema 91; marcador #475569 🔑.** No se preparó publicación ni se modificaron original, worktree auxiliar, acerca_dev, DEMO o producción.

## Interfaces y contexto

- Empresas ficticias: listado prioritario, buscador, filtro de habilitación, paginación de 10, CTA Nueva empresa y modal compartido. Cada empresa tiene ficha propia, estado real, responsables y acciones explícitas para habilitar o designar. Las altas/habilitación/designación usan confirmación AJAX, toast y errores persistentes.
- La creación y habilitación ficticias pertenecen exclusivamente al laboratorio: `LocalAcceptance` exige entorno local, SQLite, manifiesto/puerto/base y operador expresos. La administración comercial definitiva continúa en sus controladores habituales de organizaciones/incorporación comercial; no se cambian planes, pagos, suscripciones ni 5.15.
- El aviso «No tienes una suscripción…» procedía del layout administrativo. Las rutas laborales ya se autorizaban por facultades propias. Ahora el contexto habilitado muestra **Evaluación local habilitada** en navegación laboral y panel; las reglas de escritura comercial permanecen intactas. Se probó una creación laboral sin suscripción y el rechazo comercial `canWrite=false`.
- El incorporador sin facultades recibe explicación y acción para cambiar de cuenta, sin asistente 0/0 ni acceso a expedientes. Los formularios compactos se centran; los listados conservan ancho administrativo.

## Perfiles, alcance y vigencia

Los perfiles son agrupaciones de presentación, sin tabla nueva ni herencia persistente. Cada facultad se concede mediante `LaborAuthorities`, dentro de una transacción conjunta. Si una facultad o alcance falla, no quedan concesiones ni auditorías parciales.

| Perfil | Incluye | Límites predeterminados |
| --- | --- | --- |
| Responsable laboral | Equipo, accesos, privacidad, obras, horarios, ubicación, terminales, interpretación y propuesta de aclaraciones | Sin delegar, resolver aclaraciones, corregir estados ni recuperar offline extraordinariamente |
| Residente de obra | Operar/asistir terminal, preparar offline, configurar ubicación, consultar incidencias y proponer aclaraciones | Patronal y obra obligatorias; nunca resolución ni corrección |
| Recursos Humanos | Equipo y relaciones, accesos personales, consulta/asignación de horarios, consulta/propuesta de incidencias | Sin resolución, corrección ni delegación |
| Consulta y auditoría | Consulta de equipo, historial, marcajes, horarios, jornadas e incidencias | Sin mutaciones |

El selector presenta nombre y usuario de cuentas personales activas con membresía activa en esa organización; excluye operador, cuentas internas, superadministradores y activación pendiente. No crea membresías automáticamente. Si una cuenta no aparece, debe completarse su incorporación autorizada; no usar una cuenta de otra empresa para sortear el selector. No se consultan expedientes para ofrecer la lista. La restricción por trabajador usa una referencia comprobada en configuración avanzada.

El catálogo avanzado muestra nombres y explicaciones en español para las 35 facultades existentes. Los valores técnicos sólo permanecen en el protocolo interno. Las facultades de jornadas/horarios requieren alcance de relación completa; las políticas generales/administración de horarios requieren organización. El servidor rechaza combinaciones incompatibles, sin ampliar el alcance silenciosamente. Las revocaciones individuales y dependencias de delegación conservan sus guardas.

**Último día de vigencia** se transforma a las 00:00 del día siguiente en la zona elegida, luego a UTC. Incluye selector de zona y modo de instante exacto en avanzado; se comprueba cambio de horario fronterizo. Los instantes ya guardados y los clientes antiguos `expires_at` conservan su interpretación. Ninguna delegación puede superar la vigencia de origen.

Las cuentas responsables creadas a partir de este ajuste reciben el perfil mínimo durante 30 días. **Las 35 facultades del responsable ya creado por el propietario se conservaron íntegramente**. Las operaciones extraordinarias se seleccionan expresamente en avanzado por el incorporador; no se conceden al residente por conveniencia.

## Componentes reutilizados

`x-labor.dialog`, notificaciones, `admin-ux.js`, selector de código, contraseña y normalización de campos obligatorios. La contraseña admite reinicialización de nuevas regiones AJAX sin duplicar listeners. Los errores no cierran el modal. Las altas de empresa conservan su UUID idempotente; asignar un perfil o crear responsable no se reintenta automáticamente ante resultado desconocido: se consulta el listado antes de actuar nuevamente.

## Evidencias

- **84 pruebas, 987 aserciones; cero fallos, errores u omisiones**, SQLite en memoria. Incluye 13 pruebas nuevas y regresiones de navegación, privacidad/facultades, asistentes, código de empresa, configuración UX y contraseña.
- Rechazos: autoasignación, cuenta ajena/inactiva/interna, ausencia de operador, obra/patronal incompatibles, ampliación de vencimiento delegado y transacción parcial. Manipular capacidades enviadas con un perfil residente no añade facultades resolutivas.
- Recorrido real en 8831: alta de empresa ficticia, habilitación, responsable con perfil mínimo, cierre/inicio de sesión y navegación laboral sin suscripción. Se preservaron los recorridos ficticios anteriores; no hubo reset.
- Navegador: 320/390/768/1440/1920 px, sin desbordamiento del viewport; apertura por Enter, cierre por Escape y retorno de foco, error AJAX persistente, asteriscos asociados mediante etiqueta envolvente y `for`, campos dinámicos de perfil/vigencia y componente de contraseña tras AJAX.
- **65 capturas reales** (15 anteriores y 50 posteriores): [referencia visual](ux/perfiles-v02-20261130/REFERENCIA.html), [galería permanente](GALERIA_UX.html), [registro de navegador — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md).
- Integridad del checkout original: 1.473 fuentes cotejadas sin cambios; inventario acumulado de 112 archivos de revisión, sólo documental y sin incorporación.
- Aplicación controlada: [21 archivos y hashes — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md); [resultado — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). Clases/dependencias primero, controladores compatibles con formularios anteriores, rutas/vistas después; reemplazo atómico de cada archivo. No se afirma una transacción atómica de toda la aplicación.
- Sello inmediatamente anterior/posterior a la aplicación: **136 tablas idénticas**, excluidas únicamente sesiones/cache/cache_locks; manifiesto privado idéntico. Se conservaron 1 organización, 2 cuentas, 35 facultades y 91 migraciones. [HTTP y mismo proceso — evidencia histórica excluida](../EXPERIMENTO_IA_EXCLUSIONES.md). No se inició sesión como propietario ni se reemplazó su navegador.

Las primeras ejecuciones revelaron ajustes del arnés: cuenta del fixture sin membresía, reserva de identidad sin la facultad de accesos, redirección de Inicio, `.env.example` ausente de la candidata y secuencia CDP de teclado. Se corrigieron los fixtures/arnés conservando la autorización; las pruebas finales no debilitan las guardas. La expectativa antigua `acceptance-create` se sustituyó por modal real, manteniendo formato, required, CSRF/Origin, concurrencia y unicidad.

## Límites y continuación

No hubo nuevas migraciones; PostgreSQL no se ejecutó porque esta intervención no modifica esquema ni SQL específico. La revisión manual con lector de pantalla y teléfono sigue siendo complementaria a teclado/DOM/capturas, no se declara conformidad integral. No se creó un catálogo persistente de roles ni un gestor general de membresías. Los módulos comerciales no recibieron un refactor general. No se habilitó 5.15, 5.12, nómina, nuevos canales de notificación ni publicación.

El propietario puede guardar lo que tenga abierto y recargar `http://localhost:8830/evaluacion-local`, abrir la ficha de su empresa y continuar con la cuenta responsable existente. No debe crear otra empresa ni reinicializar el laboratorio. [Manual V02](manual/ACEPTACION_DESDE_CERO_V02.md).
