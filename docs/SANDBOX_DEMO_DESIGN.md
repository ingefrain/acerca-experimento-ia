# Sandbox Demo Dataset — diseño previo, sin ejecución

Estado original: propuesta revisada contra el código local. Implementación local posterior documentada en [SANDBOX_DEMO_V1.md](SANDBOX_DEMO_V1.md); allí se detallan guardas, límites V1 y pruebas. No hay despliegue ni reset remoto ejecutados. No se ha inspeccionado ni modificado acerca.mx. La verificación SSH anterior sólo confirmó acceso como efrabiz; no sustituye las guardas de cada ejecución.

## A. Identificación de datos demo

Dataset estable `efra-demo-v1`, con claves lógicas como `cafe`, `barber` y `extra-01`. Slugs reservados `demo-efra-*`, correos `*@example.test` y referencias DEMO visibles ayudan a reconocerlo, pero NO autorizan un borrado por sí solos.

Propuesta: registro persistente transaccional en dos tablas nuevas, `sandbox_demo_runs` y `sandbox_demo_records`. La primera conserva versión, fecha base, actor, estado, resumen y huella del plan de ejecución; la segunda registra tabla permitida, PK (incluidas claves compuestas de pivotes), clave lógica, ejecución y huella de campos relevantes. Sin tokens, contraseñas ni payloads personales. Un registro único identifica cada fila administrada. La lista de tablas está definida en código; nunca se acepta SQL ni nombres de tabla desde argumentos.

Estas tablas requieren una migración aditiva futura, expresamente incluida en la autorización de implementación/despliegue. El comando NO ejecutará migraciones. Si faltan, abortará. Se prefiere este registro frente a un manifiesto JSON externo que podría quedar desincronizado después de un rollback.

Primer uso: registro vacío implica crear un conjunto nuevo. Ningún registro preexistente se adopta automáticamente, aunque su nombre o correo parezcan de prueba. Colisiones de slug, email o referencia hacen abortar. Datos ajenos y desconectados se conservan y se reportan por conteos.

Después de navegar: una fila nueva no registrada, una modificación de una fila administrada o una relación inesperada dentro del conjunto hace abortar el reset. No habrá `--force`, adopción automática ni eliminación por prefijo. Una futura adopción selectiva exigiría revisión separada.

## B. Preservación

Conservar íntegros: administrador activo y sus credenciales, roles y membresías existentes; todos los usuarios no registrados; configuración técnica, .env, APP_KEY, SMTP, archivos existentes y migraciones aplicadas. También commercial_solutions, plans, plan_solutions y billing_plan_versions, incluidos precios e inclusiones vigentes.

Conservar datos no administrados, documentos legales, consentimientos, solicitudes ARCO, sesiones, jobs y failed_jobs. Si cualquiera de ellos refiere al conjunto que se pretende borrar, detenerse cuando no exista una regla explícita y segura de preservación. El actor administrador se referencia como autor; nunca se incorpora al conjunto descartable ni se cambian sus permisos.

## C. Eliminación y reconstrucción

Sólo filas enumeradas en sandbox_demo_records cuya identidad, relaciones y huellas coincidan. Incluye sus organizaciones, usuarios exclusivamente demo, membresías, recursos y detalles, actividad, seguimientos, invitaciones, citas, horarios, bloqueos, pagos manuales, cargos, historial comercial y snapshots de suscripciones creados por servicios.

Antes de cualquier DELETE: comprobar integridad del registro, exclusividad de usuarios demo, referencias entrantes/salientes y dependencias sin FK (notificaciones polimórficas, sesiones, tokens, jobs y archivos). No basta con revisar organization_id. Consultar metadatos PostgreSQL y comparar con el esquema esperado: relaciones nuevas o desconocidas abortan. Referencias de proveedor, cobros automáticos, eventos/operaciones de Mercado Pago o documentos legales vinculados bloquean el reset; no se borran para desbloquearlo.

Una transacción PostgreSQL contiene validación final, borrado explícito en orden de dependencias, creación y registro del nuevo conjunto. Ejemplos: pagos antes de cargos; subscription_solutions e historial antes de subscriptions; citas y pivotes antes de servicios/profesionales; detalles antes de recursos; membresías antes de usuarios; organizaciones al final. Verificar cada cantidad afectada. No desactivar FK ni depender de cascadas que puedan alcanzar filas desconocidas. Un fallo restaura el dataset anterior completo.

Bloqueo asesor por dataset evita dos resets. Bloqueos transaccionales de escritura sobre tablas involucradas y tablas de referencias evitan inserciones desde la web entre inspección y borrado; adquisición en orden fijo, timeout corto y aborto si hay contención. Las lecturas siguen disponibles. Revisar el plan de bloqueo en PostgreSQL real de pruebas. No usar migrate:fresh, TRUNCATE ni borrado global.

V1 no crea ni elimina archivos: branding mediante colores y enlaces locales. Así no hay efectos de filesystem fuera del rollback. Si aparecen archivos subidos asociados a registros demo, abortar para revisión.

## D. Guardas simultáneas

1. CLI real, usuario Unix efectivo efrabiz y realpath exacto `/var/www/vhosts/efra.biz/httpdocs`; rechazar enlaces que resuelvan a otro vhost.
2. Autorización explícita del sandbox mediante archivo no secreto, fuera del webroot, propiedad de root y no modificable por efrabiz: `/etc/acerca/efra-demo-authorized.json`. Debe vincular dataset, ruta, UID, entorno Laravel y destino DB autorizado. Su instalación futura requiere autorización; no se crea ahora. No confiar sólo en APP_ENV, pues el sandbox fue desplegado con production.
3. URL efectiva de aplicación exactamente `https://efra.biz`, sin usuario, puerto, ruta, query o fragmento. Rechazar acerca.mx y cualquier otro host.
4. Conexión por defecto y driver efectivos pgsql; nombre exacto acerca_sandbox. DB_HOST sólo 127.0.0.1, ::1 o localhost verificado como loopback; no listas de hosts, sockets arbitrarios ni conexiones read/write alternativas.
5. DB_URL ausente/vacío tanto en configuración efectiva como en variables presentes. Cualquier URL no vacía aborta sin imprimirla. Rechazar discrepancias entre configuración cacheada y variables disponibles; no regenerar config ni leer/imprimir .env.
6. Validar conexión abierta: current_database(), current_user, inet_server_addr(), esquema public y ausencia de réplicas. Base exacta y dirección loopback; usuario DB contra autorización local. Todas las escrituras usan esa misma conexión, sin conexiones secundarias.
7. Migraciones esperadas aplicadas, tablas de registro presentes, seis planes activos y matriz comercial compatible. Sólo lectura del catálogo; si falta algo, abortar, no repararlo ni reseedearlo.
8. Actor administrador interno activo inequívoco. Si hay varios, exigir ID explícito y validarlo. Nunca elegir por nombre/email aproximado ni imprimir credenciales.
9. Inventario y guardas completas en dry-run y otra vez bajo bloqueo al ejecutar. Ninguna opción omite guardas. Confirmación debe referir a una huella del plan revisado, que incluye dataset anterior, catálogo, fecha base y esquema. Cambios intermedios invalidan la huella.
10. Bloquear efectos externos antes de construir servicios: NotificationDispatcher sustituido sólo en el proceso por un sumidero auditado; mailer en memoria, canales externos deshabilitados y transportes HTTP/MP que rechazan cualquier intento. No usar Http::fake como implementación de producción ni desactivar todos los eventos Eloquent: se necesitan invariantes de dominio. Cola y bus deben rechazar trabajos no previstos. Mantener estas barreras hasta después del commit y callbacks; restaurar bindings/configuración en finally. Una excepción de comunicación capturada por otro servicio también queda registrada como intento y provoca aborto antes del commit.

Los datos serán manuales: billing_mode manual, sin IDs remotos, sin operaciones de proveedor. El comando no toca workers ni borra jobs. Preflight detecta trabajos que puedan afectar al conjunto; si no puede clasificarlos con seguridad, aborta. La política futura del sandbox para correos generados por navegación o scheduler debe revisarse aparte: las barreras locales del generador no afectan otros procesos. No iniciar una ejecución si trabajos concurrentes pueden producir esos efectos sobre el dataset.

## E. Servicios reales

- ClientOnboardingService::create: altas, suscripción y miembro inicial.
- BillingService::subscribe/updateSubscription/charge/pay/cancelCharge: contratos, estados, pagos manuales y saldos. CommercialTerms::freeze/apply crea snapshots e inclusiones; nunca se insertan a mano.
- Commercial Catalog: consultar planes/soluciones actuales y verificar compatibilidad con PrelaunchPlanCatalog::OFFERS. NO llamar PrelaunchPlanCatalog::create ni CommercialCatalogInitializer::initialize durante el reset: se preserva el catálogo.
- AccountActivationService::createMember/issue/consume: invitaciones pendientes, revocadas y utilizadas. Tokens/passwords aleatorios sólo en memoria, sin mostrarlos. Para invitaciones expiradas, emitir bajo un reloj histórico acotado y restaurarlo; no inventar hashes o estados.
- AgendaConfigurationService::saveResource/saveWeek/createBlock y AppointmentBookingService::book/changeStatus: asignación, horarios, disponibilidad real, duración, reservas y transiciones válidas. AppointmentAvailabilityService y AgendaSetupService validan resultados.
- OnboardingProgressService calcula avance real. No persistir porcentajes prefabricados. La escritura de verificaciones manuales hoy está en ClientSetupController: para reutilizarla, extraer un servicio compartido conservando validación/permisos del controller, o dejar verificaciones pendientes en V1. Preferencia V1: Restaurante casi completo, sin fingir verificaciones humanas.
- Menús, micrositios, leads, seguimientos y eventos analíticos: modelos Eloquent y validaciones existentes mediante un builder de demo separado de tests. No existe un servicio de alta para todos ellos; SmartLinkService resuelve enlaces, no los crea. Reutilizar validaciones/códigos correspondientes, sin invocar controllers con requests artificiales ni copiar fixtures SQLite.

## F. Dataset resultante

30 organizaciones: seis perfiles y 24 sintéticos, suficientes para dos páginas con tamaño 20.

| Perfil | Plan / estado | Contenido |
| --- | --- | --- |
| Café Acerca | Pro activo | Smart Links, micrositio con enlaces/branding, menú, agenda, leads y actividad reciente; factura pagada; onboarding avanzado |
| Barber Shop | Agenda activa | Servicio, profesional, semana configurada, citas pendientes/confirmadas/canceladas, bloqueo, cargo con pago parcial y seguimiento para hoy |
| Barbería Acerca | Agenda vencida | Servicio sin asignación, cargo vencido sin pagos, invitación expirada y seguimiento atrasado |
| Emiliano | Presencia activa | Smart Links y micrositio, actividad antigua/escasa y cargo liquidado |
| Restaurante Demo | Conversión activa | Menú completo, agenda, leads en varios estados, acceso activo y configuración casi completa; comprobaciones humanas pendientes |
| Negocio sin completar | Menú Esencial trial | Invitación pendiente, sin menú terminado, baja configuración y trial aún vigente |

23 sintéticos distribuidos entre los seis planes y estados activo, trial, vencido, atrasado, cancelado y suspendido; uno adicional sin contrato. Mezclar renovación próxima, actividad reciente/antigua, configuración baja/media y cargos pendientes/pagados. Todos los importes proceden del plan actual, con pagos que nunca exceden saldo. El vencimiento comercial y la fecha de cargo deben concordar con los filtros reales; validar con SubscriptionStatusService y BillingSummaryService.

Fecha base explícita en zona config(acerca.timezone). Default: hoy. Citas en próximos días hábiles a partir de slots reales; vencidos y seguimientos relativos a la fecha base. Trial creado con starts_at compatible con su duración actual. No congelar el reloj permanentemente ni forzar la fecha del fixture de septiembre. Mismo catálogo, versión y fecha base produce igual contenido y estados; PK y tokens pueden cambiar. Una fecha base incompatible con reservar a futuro debe abortar.

Todos los contactos llevan etiqueta ficticia y dominio example.test. No copiar teléfonos personales; si el formulario exige teléfono, usar un valor sintético validado, sin enlaces de envío. Actividad sintética sin IP ni user-agent de personas reales. No fabricar consentimientos legales. El resumen informará progreso calculado, conteos, saldos y ausencia de efectos externos.

## G. Tests de seguridad previstos

No ejecutados: esta entrega es diseño, no implementación.

- Matriz negativa: cada guarda incorrecta aislada produce salida no cero y cero escrituras; acerca.mx siempre falla, incluso con flags de sandbox.
- Configuración cacheada, DB_URL, host múltiple, conexión alternativa, rol/base efectivos discrepantes, archivo de autorización inválido y ruta symlink.
- Primera ejecución con datos ajenos; colisiones; administrador/membresías protegidos; usuario demo compartido; filas nuevas/modificadas; registro dañado o incompleto; referencias polimórficas y FK nuevas; ninguna eliminación parcial.
- Fallo inyectado durante borrado, construcción y registro: rollback íntegro. Dos procesos y una escritura web concurrente: bloqueo/aborto determinista sin pérdidas. Probar PostgreSQL aislado desechable, nunca acerca_sandbox ni acerca_dev.
- Repetición sin cambios: mismo grafo lógico, sin duplicados; catálogo y datos protegidos idénticos. Repetición tras cambios manuales: aborta. Huella obsoleta: aborta.
- Transportes espía que fallan si se invocan HTTP, SMTP, Telegram, MP, jobs o notificaciones; cubrir callbacks afterCommit. Cero tareas persistidas, cero secretos en salida.
- Invariantes de contratos/snapshots, saldos, invitaciones, disponibilidad y progreso; navegación y filtros HTTP reales sobre base PostgreSQL de pruebas, no visor estático.

## H. Comandos futuros propuestos

La interfaz todavía no existe. Después de implementar, probar y autorizar explícitamente el despliegue y la migración aditiva, se ejecutaría primero el dry-run:

```sh
sudo -n -u efrabiz -H bash -c 'cd /var/www/vhosts/efra.biz/httpdocs && /opt/plesk/php/8.2/bin/php artisan sandbox:demo-reset --dataset=efra-demo-v1 --dry-run'
```

Sin opciones de escritura, el comando también debe comportarse como dry-run. Imprime actor ID, fecha base, conteos preservados/eliminados/creados, guardas y huella, nunca secretos. Si hay varios administradores requerirá --actor=ID verificado.

Ejecución manual posterior, tras revisar ese resultado:

```sh
sudo -n -u efrabiz -H bash -c 'cd /var/www/vhosts/efra.biz/httpdocs && /opt/plesk/php/8.2/bin/php artisan sandbox:demo-reset --dataset=efra-demo-v1 --execute --actor=<ID_VALIDADO> --base-date=<FECHA_REVISADA> --confirm-plan=<HUELLA_DEL_DRY_RUN>'
```

Los marcadores se reemplazan por los valores verificados del dry-run; no se inventan ahora. Sin --confirm-plan correcto, aborta. Salida no cero ante fallo, resumen estructurado sin secretos y exclusión mutua permiten automatizarlo después. No se agrega cron ni systemd timer en esta fase.
