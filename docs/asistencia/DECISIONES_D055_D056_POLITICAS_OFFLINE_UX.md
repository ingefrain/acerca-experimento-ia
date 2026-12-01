# ACERCA Asistencia — Política offline individual y complejidad progresiva

**Fecha:** 28-11-2026 · **Estado:** adenda de producto y diseño, para consolidación tras DA-01B. No constituye autorización de implementación, migración, nuevas dependencias o despliegue.

**Destino:** `docs/asistencia/DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md`. Se entrega como archivo nuevo para no sobrescribir la documentación que Codex mantiene. Prevalece en los aspectos expresamente modificados respecto de versiones anteriores.

## 1. Decisiones de producto

| ID propuesto para el registro | Decisión | Alcance |
|---|---|---|
| D-055 | La gerencia autorizada podrá habilitar el checado offline individual mediante la PWA, como opción configurable por empresa. | Amplía D-046: conservar residente primero para implementar y probar la infraestructura; añadir checado individual como incremento posterior. No activar automáticamente en el piloto ni asumir que debe estar listo en el primer corte de captura. |
| D-056 | Aplicar divulgación progresiva (revelar complejidad progresivamente) en wireframes, mockups y aplicación. | Acciones frecuentes visibles y sencillas; parámetros avanzados agrupados detrás de engrane con etiqueta accesible. No ocultar estados, acciones críticas, derechos ni contingencias. |

D-045 (terminal portátil y captura asistida identificando autor), D-047 (vigencia configurable con 24 h iniciales como hipótesis de pruebas) y D-044 (Web Push transversal) se conservan. La vigencia del paquete individual deberá evaluarse por separado; 24 h en los nuevos wireframes es un ejemplo de prueba, no una política aprobada para todos los dispositivos. Se recomienda mantener el offline individual deshabilitado por defecto y permitir a la empresa habilitarlo una vez superadas las pruebas. La autorización de producto no reemplaza las puertas técnicas del Plan Maestro.

## 2. Política de continuidad por empresa

| Opción visible | Terminal del residente | Teléfono personal |
|---|---|---|
| Sólo online | Captura online y contingencia documentada | Captura online |
| Offline supervisado | Captura asistida local y sincronización | Captura online |
| Offline individual y supervisado | Captura asistida local y sincronización | Captura local personal, únicamente con preparación y autorización vigentes |

La administración autorizada configura la política; la gerencia es un actor de negocio, no un rol Laravel concedido automáticamente. El residente no puede cambiar la política global. Se recomienda permitir restringir el modo individual por trabajador, relación laboral, centro y dispositivo. Mantener todos los canales inclusivos previamente aprobados: kiosco, captura asistida y respaldo manual. No exigir smartphone propio, PWA instalada, correo ni permiso de notificaciones para poder registrar por una modalidad alternativa.

Instalar una PWA y conceder permiso offline son cosas distintas. Una persona puede instalar Acerca para consultar su espacio o recibir avisos sin estar autorizada a checar offline. El acceso personal al portal, la cookie laboral, el permiso offline limitado y la suscripción push son credenciales/capacidades distintas. El acceso offline nunca abre los reportes privados ni autoriza cambiar configuración, altas o recuperar cuentas.

## 3. Requisitos afectados (conservar IDs existentes)

- **RF-OFF-001:** extender la preparación para un navegador personal vinculado con sesión válida en línea. Descargar sólo identidad propia/relaciones autorizadas, centro(s), política, referencias de puntos versionadas y autorización acotada a esa identidad y dispositivo. No descargar padrón empresarial al teléfono del empleado, contraseñas, hashes de contraseña, contactos ni expedientes. Renovación online. Mantener credenciales y paquetes separados por organización y titular. Evitar que cambio de cuenta exponga colas anteriores.
- **RF-OFF-002:** distinguir captura personal offline de captura asistida offline. Guardar transaccionalmente UUID, tipo, sujeto, autor, contexto y versión, hora local declarada y zona/offset, evidencia disponible y estado. Confirmación local únicamente después de escritura exitosa. El instante de recepción del servidor se asigna al sincronizar; no confundirlo con hora declarada.
- **RF-OFF-003/004:** usar el mismo contrato de idempotencia y conciliación del residente, con permisos independientes; revalidar autorización histórica y vigente, versión, baja/revocación, desplazamientos, duplicados semánticos y coherencia temporal. Si política cambió, preservar intentos y resolver en un canal autorizado; no aceptar automáticamente ni borrar datos pendientes. Registrar cambios de política y quién los autorizó. Una actualización, cierre de sesión o cambio de cuenta no debe eliminar silenciosamente marcajes pendientes; asegurar aislamiento y recuperación supervisada. Una revisión tardía puede crear nueva versión de jornada y requerir ambas confirmaciones otra vez.
- **RNF-OFF-01/02:** ensayar almacenamiento IndexedDB, Cache API, app shell, permisos, modo avión, recarga, pérdida de almacenamiento, cambio de cuenta, reloj modificado, cola, fallos de red y actualización del service worker. No confiar exclusivamente en Background Sync. No afirmar que autorización firmada, reloj o ubicación local son infalsificables.
- **RNF-UX-01:** añadir reglas y pruebas de complejidad progresiva de la sección 5. Mantener marca de Acerca y logotipo/colores de empresa si están disponibles y son accesibles.

### Límites de captura personal offline

Una placa NFC o QR fijo identifica un punto, no prueba presencia física. Para operar sin red, deberá existir una referencia local vigente y una ruta/controlador cliente previamente disponible. Abrir un QR desde la cámara del sistema puede abrir otro navegador o contenedor sin la preparación local; evaluar escaneo desde la PWA y las alternativas NFC reales por plataforma. No dar por garantizados GPS sin cobertura, permiso, precisión, almacenamiento persistente ni compatibilidad NFC. No habilitar QR dinámico offline hasta diseñar y probar un protocolo específico. Los intentos fuera de política o con evidencia indeterminada se registrarán como incidencia o pasarán a contingencia según el contrato aprobado; nunca ocultarlos ni confirmarlos automáticamente.

Una baja, revocación o cambio de política del servidor no puede conocerse instantáneamente sin red. Usar expiración acotada, revalidación al sincronizar y revisión de conflictos, sin presentar el reloj del cliente como evidencia certificada. No rastrear continuamente. Notificaciones remotas requieren red y autorización; no son condición del checado.

## 4. Flujo complementario a FL-26–28

```mermaid
flowchart TD
 A[Empleado con cuenta y navegador vinculado] --> B{Empresa habilitó offline individual?}
 B -- No --> C[Checado online o terminal del residente]
 B -- Sí --> D[Preparar con conexión y autorización acotada]
 D --> E{Preparación válida y punto conocido?}
 E -- No --> C
 E -- Sí --> F[Confirmar evento en interfaz local]
 F --> G{Escritura local exitosa?}
 G -- No --> H[Contingencia documentada]
 G -- Sí --> I[Recibo local pendiente]
 I --> J[Recuperar conexión y sincronizar con mismo UUID]
 J --> K{Validaciones del servidor}
 K -- Compatible --> L[Commit y folio servidor]
 K -- Conflicto --> M[Incidencia y revisión autorizada]
 K -- Respuesta perdida --> J
```

Instalar la PWA es una ayuda de acceso, no es un paso de autorización. Si la empresa exige instalación para una modalidad concreta, deberá validarse técnicamente que el mismo contenedor conserva la preparación y que existe una alternativa de checado. No condicionar el flujo al push. No implementar este diagrama en DA-01B.

## 5. Guía de complejidad progresiva (aplica también a mockups)

| Nivel | Qué muestra | Ejemplos |
|---|---|---|
| 1. Operación habitual | Contexto, estado, datos mínimos y acción primaria inequívoca. | Checar, alta de trabajador, elegir obra, consultar reporte. |
| 2. Opciones adicionales | Acciones menos frecuentes relacionadas con el contexto, mediante botón/menú con texto. | Reenviar invitación, gestionar dispositivos, filtros secundarios, ver historial. |
| 3. Avanzado | Parámetros especializados detrás de engrane **Avanzado** / **Configuración avanzada**; panel lateral en escritorio, pantalla o modal accesible en móvil. | Vigencias, límites, tolerancias, políticas geográficas, alcances individuales. |

### Reglas de diseño

1. Un botón primario por tarea cuando sea posible; información operativa y estados críticos siempre visibles. Evitar presentar configuraciones que no pertenecen al actor actual.
2. El engrane debe tener texto visible cuando el espacio lo permita y nombre accesible siempre; no confundir icono sin texto con un control conocido por todos. Soportar teclado, foco, retorno de foco, cierre, lector de pantalla y alternativa de navegación. Evitar hover como único acceso.
3. Mostrar resumen de la política efectiva fuera de Avanzado, incluidas opciones que cambian el resultado. Mostrar errores, estados offline, expiración, pendientes de envío, geolocalización indeterminada, revocación, avisos de privacidad, discrepancias y alternativas sin esconderlos detrás del engrane.
4. Configuración avanzada oculta por defecto; guardado explícito, revisión y advertencia de efectos de cambios sensibles. Mantener valores previos si cancela; comprobar permisos y límites en backend. Ocultar UI no es seguridad. No esconder una denegación necesaria ni presentar como habilitada una función que no existe.
5. Formularios largos por pasos o secciones cuando ayude al usuario. Para filtros, conservar búsqueda y filtros frecuentes visibles; los demás se expanden. No usar una capa adicional si dificulta una tarea frecuente.
6. En el checador personal, el evento sugerido y confirmación, resultado de ubicación y red, último recibo y pendientes son parte del nivel 1. El engrane puede abrir preferencias o detalles técnicos permitidos, nunca ser requisito para una marca ordinaria. En kiosco no mostrar controles privados del residente.
7. Aplicar a wireframes existentes cuando se revisen y a los futuros mockups; no sobrescribir las 54 versiones ya verificadas. Registrar una nueva variante/revisión con su ID estable. Usar componentes reales de Acerca para mockups, no introducir una estética ajena. Pruebas de usabilidad con móvil 320/390 px, escritorio, accesibilidad y tareas de CPQ.

## 6. Archivos nuevos de diseño

| Archivo (en `ux/wireframes/politicas_offline/`) | ID existente | Propósito |
|---|---|---|
| `UI-ORG-002_v01_politica_offline.svg` | UI-ORG-002 | Política habitual, tres opciones y engrane. |
| `UI-ORG-002_v01_politica_avanzada.svg` | UI-ORG-002 | Panel avanzado, resumen de límites y efecto sobre dispositivos desconectados. |
| `UI-OFF-001_v01_individual.svg` | UI-OFF-001 | Variante personal: instalación opcional, autorización y preparación con conexión. |
| `UI-OFF-002_v01_individual.svg` | UI-OFF-002 | Variante personal: recibo local y pendientes visibles. |

`REVISION_POLITICAS_OFFLINE.png` reúne las cuatro vistas. Son SVG de baja fidelidad estáticos, en gris, con datos ficticios. La modalidad individual seleccionable sólo se expondrá cuando esté realmente disponible y autorizada. El panel avanzado contiene opciones ilustrativas, no parámetros definitivamente aprobados. La decisión D-056 se aplicará también a UI-EMP, UI-CEN, UI-HOR, UI-REP, UI-VIN, UI-TER, UI-PRI y otras superficies durante revisión de UX y mockups.

## 7. Plan de integración y validación

1. Cerrar DA-01B sin añadir trabajo de PWA ni alterar su autorización actual.
2. Preflight conjunto AT-NOT-01 / AT-OFF-01: estrategia única o scopes coordinados de service workers, manifest, caché, IndexedDB, seguridad, persistencia, compatibilidad Android/iOS y revocación. Mantener los módulos existentes intactos.
3. Implementar fundaciones PWA/Web Push en incremento autorizado; no cachear respuestas privadas indiscriminadamente.
4. Implementar y probar primero la cola del residente, con datos ficticios y fallos controlados; posteriormente validar en campo con respaldo manual autorizado.
5. Añadir modo personal como incremento independiente, reutilizando el contrato de sincronización y manteniendo scopes separados. Pruebas de política deshabilitada/habilitada, dispositivo no preparado, empleado ajeno, cuenta multiempresa, cambio de centro y baja, permiso vencido, pérdida/reinicio de navegador, duplicado online/offline, revocación desconectada, conflicto y actualización sin pérdida de pendientes. No habilitar en piloto hasta aprobación y pruebas; decisión de calendario del MVP final pendiente de evidencia.
6. Incorporar complejidad progresiva a criterios de aceptación de todas las pantallas pendientes; al convertir wireframes en mockups, comprobar que las opciones avanzadas no contaminan recorridos frecuentes.

## 8. Instrucción de consolidación para Codex (al terminar DA-01B)

**ACERCA — Consolidar política offline individual y complejidad progresiva**

Lee `docs/asistencia/DECISIONES_D055_D056_POLITICAS_OFFLINE_UX.md` y sus cuatro SVG. Registra D-055 y D-056 conservando el significado y el estado de D-045–047; modifica sólo los apartados afectados del registro, SRS, permisos, flujos, inventario de pantallas, AT-OFF-01, AT-NOT-01 y documentación UX. No cambies Plan Maestro ni IDs previos sin razón. D-046 mantiene residente primero; el modo individual es una ampliación configurable y separada, no habilitación automática. No modifiques wireframes previos ni sustituyas los componentes visuales de Acerca. No programes estas capacidades dentro de DA-01B, no autoriza migraciones, dependencias, datos reales ni despliegues. Presenta cambios documentales y pendientes en el cierre o en la próxima intervención autorizada.
