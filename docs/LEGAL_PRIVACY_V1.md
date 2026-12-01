# Legal & Privacy Foundation V1

Implementado en la rama existente `feature/mercadopago`. Sin despliegue ni cambios de configuración de producción. No incorpora dependencias.

## Instalación local

```bash
php artisan migrate
php artisan db:seed --class=LegalDocumentDraftSeeder
```

Las dos migraciones nuevas se validan en las bases/esquemas aislados de tests. La validación no ejecuta migraciones sobre los datos habituales del desarrollador. El seeder es opcional y repetible: crea cinco borradores globales v1 que faltan; no publica, no sobrescribe contenido revisado y no cambia usuarios ni contraseñas.

## Arquitectura y documentos

`LegalDocumentService` resuelve y versiona documentos. Se usa una sola tabla `legal_documents` para contenido global y del negocio, con `organization_id` nullable. `scope_key` se deriva en el servidor (`global` u `organization:{id}`); índice único de ámbito + tipo + versión. El cliente nunca decide propietario, autor, estado ni fecha de publicación.

| Tipo | Ruta global | Disponible como documento propio |
| --- | --- | --- |
| privacy_notice | /privacy | Sí |
| terms | /terms | Sí |
| payment_policy | /payments | Global ACERCA |
| cancellation_policy | /cancellations | Global ACERCA |
| cookie_policy | /cookies | Global ACERCA |

Documentos del negocio: `/legal/{organizationSlug}/{privacy|terms|payments|cancellations|cookies}`. Los dos primeros pueden tener versión propia. Responsable, correo de privacidad y URL externa opcional son parte de la versión: no cambian silenciosamente cuando se modifica otra configuración del negocio. Un aviso propio exige responsable y correo. La URL externa complementa el texto local; no se descarga ni ejecuta su contenido.

Resolución: documento publicado del negocio y efectivo → documento global publicado y efectivo → página de documento no disponible con HTTP 404. Orden: fecha efectiva descendente y luego número de versión. Una publicación con fecha futura no desplaza prematuramente la vigente. Archivar permite volver a la siguiente versión elegible; la pantalla advierte este comportamiento.

### Versionado

- Borradores editables desde Configuración → Legal o Mi negocio → Privacidad.
- Publicar registra `published_at`, conserva todas las versiones anteriores y vuelve inmutable el contenido, ámbito, autor y fechas de esa versión.
- Una versión publicada sólo admite archivado; nunca vuelve a borrador.
- No hay acciones de eliminación. Las referencias de aceptación impiden eliminar sus documentos y las FK de organización restringen borrados accidentales de registros legales.
- Edición y publicación de borradores usan bloqueo de fila. La unicidad también se garantiza en la base.
- El seeder aporta **plantillas de trabajo**, no políticas jurídicamente completas. No deben publicarse como documentos definitivos.

## Integración pública y SEO

Componentes `legal-links`, `privacy-notice`, `legal-document`; footer común en el layout público, conservando canonical, Open Graph, Twitter y escapado Blade. Landing usa documentos globales; booking, micrositios y menús usan contexto del negocio. Contacto, activación y confirmación de booking muestran aviso sin casillas de consentimiento innecesarias.

Un checkout futuro podrá reutilizar los componentes y el servicio. No se ha creado un checkout ni se ha condicionado Mercado Pago a una aceptación ficticia.

## Aceptaciones y evidencias

`legal_acceptances` conserva documento/versionado, usuario, ámbito, posible lead, origen y marcas de tiempo. El servicio usa una lista cerrada de orígenes y metadatos; no recibe IP, user-agent arbitrario ni JSON del navegador.

| kind | occurred_at | accepted_at | Semántica |
| --- | --- | --- | --- |
| shown | Sí | NULL | Registro explícito de presentación, sin aceptación |
| contractual_acceptance | Sí | Sí | Confirmación de términos exactos |
| specific_consent | Sí | Sí | Finalidad opcional explícita y acotada |

La interfaz V1 permite aceptar voluntariamente la versión vigente de términos en Mi cuenta → Privacidad y datos. El POST exige confirmación y resuelve identidad/ámbito en el servidor. No es una firma avanzada. La visita a páginas públicas no genera registros de aceptación ni se instrumenta como consentimiento. El soporte `specific_consent` queda disponible en el servicio para `optional_contact`, sin añadir usos ni casillas públicas en esta fase. No se fuerza retrospectivamente aceptación a cuentas existentes.

Los reintentos de la misma confirmación no duplican registros: se serializan por usuario y se conserva la marca original. Se rechazan documentos de otra organización, archivados, futuros o sustituidos. Una ruta del centro personal no acepta finalidades o metadatos aportados por el usuario.

## Privacidad, ARCO y permisos

- Mi cuenta → Privacidad y datos (`/admin/account/privacy`): datos básicos, documentos vigentes, aceptación de términos y solicitudes propias.
- El solicitante elige ACERCA (datos de cuenta) o su negocio actual (datos tratados por éste); usuario, nombre y email provienen de la sesión. No se piden identificaciones, tarjetas ni contraseñas en la descripción.
- Tipos: acceso, rectificación, cancelación de datos y oposición.
- Estados: recibida, verificación de identidad, en revisión, aprobada, parcialmente aprobada, rechazada y completada.
- Aprobar/rechazar/completar requiere respuesta. `resolved_at` se registra al completar o rechazar. La respuesta es visible para el solicitante; no es un campo de notas privadas.
- Enviar o cambiar el estado no modifica ni elimina los datos objeto de la solicitud. La identidad, pertinencia y ejecución se revisan manualmente.
- Configuración → Privacidad (`/admin/privacy-requests`) es interna y puede gestionar todos los responsables. Un `organization_admin` sólo gestiona solicitudes dirigidas a su organización. No recibe las solicitudes globales del usuario a ACERCA.
- Editores/lectores pueden usar su centro personal, pero no gestionar los documentos o solicitudes del negocio.
- El centro personal sigue accesible con suscripción suspendida o sin membresías; una cuenta ya cerrada no puede iniciar sesión. El responsable debe mantener un canal externo de atención indicado en los documentos.
- No existe exportación automática de datos, verificación documental, cálculo automático de plazos legales, adjuntos, avisos por email de ARCO ni automatización irreversible.

## Cierre de cuenta y cancelación de suscripción

Son tres acciones distintas: cerrar acceso personal, dejar de renovar una suscripción, solicitar cancelación de datos personales.

Cerrar cuenta exige contraseña actual y confirmación. Desactiva `users.is_active`, elimina el token de recordar sesión y cierra la sesión actual. Las otras sesiones son rechazadas en la siguiente petición administrativa. No toca membresías, cargos, pagos, suscripciones ni eventos. Se impide cerrar al último superadministrador activo. Un administrador de negocio debe coordinar el relevo con ACERCA si es el único usuario.

### Cancelar al finalizar

`SubscriptionCancellationService` expone una sola operación específica a superadmin y administrador de la organización. No permite cambiar `paid_through`, estado, importe, fechas ni registrar pagos desde el portal cliente.

- Confirmación: “Deseo cancelar al finalizar mi suscripción”. Texto: “Tu suscripción seguirá activa hasta el final del periodo ya pagado. Después no se renovará.”
- Manual: bloqueo de organización, `cancel_requested_at`, `cancel_at_period_end`, `ends_at` desde `paid_through`, fin ya registrado o próxima renovación. La renovación manual es la frontera comercial registrada, no prueba de cobro. Si no hay ninguna fecha se pide a ACERCA confirmar el periodo; no se inventa un plazo.
- El estado manual almacenado es cancelado, con acceso efectivo activo hasta el fin; después es cancelado. Una suspensión/expiración previa no se levanta por cancelar. Se registra cambio de estado cuando existe y los reintentos no duplican ese historial.
- Automática: reutiliza `BillingOperations::cancel`, correlación, allowlist, idempotencia y controles de sandbox existentes. Detiene cobros remotos y conserva acceso hasta `paid_through`/periodo aplicable. Sólo se muestra éxito tras confirmación remota; una respuesta fallida/incierta no se presenta como cancelación confirmada.
- Se mantienen intactos el worker, webhooks, cálculo de pagos y `paid_through` de Mercado Pago. No se añade refund.

**Fin** desaparece de alta y asignación normal. `ends_at` se prohíbe en esos POST y se guarda NULL al crear. Inicio y Próxima renovación permanecen. La edición interna avanzada conserva una sección de terminación real, y una edición que omite `ends_at` ya no borra la frontera existente. El cliente ve fecha efectiva cuando existe cancelación programada.

## Retención: estrategia sin purgas

| Categoría | Tratamiento propuesto, sujeto a revisión |
| --- | --- |
| Sesión / acceso | Bloquear acceso y revocar sesión al cerrar cuenta; aplicar expiración de sesiones existente |
| Datos de contacto sin obligación vigente | Candidatos a rectificación, cancelación o minimización después de verificar identidad y finalidad |
| Imágenes y contenido operativo | Candidatos a eliminación acordada, comprobando referencias compartidas y obligaciones del negocio |
| Analytics / datos agregados | Candidatos a anonimización; validar irreversibilidad y utilidad antes de ejecutar |
| Solicitudes ARCO y evidencia legal | Acceso limitado y conservación documentada de resolución y versión, sin adjuntos innecesarios |
| payments, charges, subscriptions, billing_events e historiales | Conservar según obligaciones aplicables, controles de integridad y necesidades de defensa/auditoría; no cascadas ni borrado desde cierre de cuenta |
| Backups y logs | Incluir en inventario, acceso restringido, plazos y procedimiento de recuperación/borrado diferido |

No se fijan plazos fiscales inventados ni se implementa un comando de purga. Deben definirse responsables, base y duración por categoría, bloqueo, excepciones, copias de respaldo y autorización de ejecución.

## Revisión humana antes de producción

Completar identidad legal, domicilio, responsable por tratamiento, finalidades necesarias/opcionales, canales ARCO, proveedores/transferencias, cookies reales, retención, plazos y procedimientos de atención. Revisar condiciones de renovación/cancelación, aceptación aplicable y relación ACERCA–cliente. Un fallback global visible no sustituye por sí solo las obligaciones propias del negocio.

Referencia primaria consultada: [LFPDPPP vigente, Cámara de Diputados](https://www.diputados.gob.mx/LeyesBiblio/pdf/LFPDPPP.pdf). Esta implementación ofrece soporte técnico para documentos y solicitudes; no acredita cumplimiento ni reemplaza revisión legal.

## Prueba manual local

1. Migrar y opcionalmente cargar borradores. Ingresar como superadmin a `/admin/legal`; editar un borrador y publicar sólo contenido de prueba en desarrollo. Crear v2 y comprobar que v1 sigue en historial.
2. Abrir `/privacy` y las otras rutas. Comprobar fallback con `/legal/{slug}/privacy`; publicar un aviso propio y volver a abrirlo.
3. Ingresar como cliente: comprobar que `/admin/legal` devuelve 403 y Mi negocio → Privacidad sólo muestra su ámbito.
4. Desde Privacidad y datos, solicitar acceso a ACERCA y otra solicitud al negocio. Revisarlas con los responsables correctos; completar con respuesta y verificar que el solicitante la ve.
5. En Mi plan, confirmar cancelación de un contrato de prueba con fecha conocida. Ver fecha efectiva y acceso hasta la frontera. No intentar pagos/cancelaciones reales para esta comprobación.
6. En una cuenta descartable, cerrar acceso con contraseña actual. Confirmar que no vuelve a entrar y permanecen registros financieros. No confundir esta acción con dejar de renovar.

## Validación

Los resultados finales y el inventario de archivos están en `CLIENT_SETUP_WIZARD_V1.md`. Los tests cubren documentos/fechas/edición/publicación, fallback, escapado, permisos, ARCO, cierre y cancelación con HTTP de proveedor simulado.
