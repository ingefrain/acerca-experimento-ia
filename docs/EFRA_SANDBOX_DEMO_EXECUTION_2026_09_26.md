# Sandbox Demo V1 — ejecución en efra.biz

Fecha base: 2026-09-26. Dataset: `efra-demo-v1`. Run: **1**, estado `current`. Actor: **1**.

Código verificado: `86990c67c552fd36ac16c71079cc90de92bbcced`.

La huella volvió a coincidir exactamente antes de ejecutar: `e69ee9ba08104d0c49f9d87991a6ad4b7993c421b835c653957bdbfd5e522bf6`.

`--execute` terminó con código 0. Se crearon 30 organizaciones demo y 323 filas administradas. No se eliminaron filas. El registro contiene un run y 323 sandbox_demo_records.

## Conteos

| Tabla | Creadas demo | Total posterior |
| --- | ---: | ---: |
| account_activations | 29 | 30 |
| analytics_events | 13 | 38 |
| appointments | 9 | 12 |
| charges | 25 | 25 |
| leads | 6 | 9 |
| menu_categories | 2 | 2 |
| menu_items | 6 | 6 |
| menus | 2 | 2 |
| microsite_links | 2 | 4 |
| microsites | 2 | 3 |
| organization_followups | 5 | 5 |
| organization_user | 29 | 30 |
| organizations | 30 | 31 |
| payments | 3 | 3 |
| schedule_blocks | 3 | 3 |
| service_staff_member | 3 | 4 |
| services | 4 | 5 |
| smart_links | 2 | 3 |
| staff_members | 3 | 4 |
| subscription_solutions | 72 | 78 |
| subscriptions | 29 | 30 |
| users | 29 | 31 |
| working_hours | 15 | 18 |

## Perfiles y progreso

Los seis perfiles principales y 23 sintéticos con contrato, más un borrador sin contrato, completan 30 organizaciones. OnboardingProgressService calculó los porcentajes reales; las verificaciones humanas permanecen pendientes.

| Perfil | Progreso |
| --- | ---: |
| Café Acerca | 72% |
| Barber Shop | 80% |
| Barbería Acerca | 20% |
| Emiliano | 68% |
| Restaurante Demo | 78% |
| Negocio sin completar | 27% |

## Protección y efectos

El comando validó registro, esquema, catálogo, relaciones y conservación de filas ajenas dentro de la transacción. Permanecen la organización previa, sus datos, los dos usuarios previos y el administrador; seis planes, seis soluciones, 15 plan_solutions y 26 migraciones. Verificación adicional de archivos protegidos, .env y configuración cacheada sin cambios; no se modificaron APP_KEY ni SMTP.

Cero jobs, failed_jobs, job_batches, notifications, billing_operations y billing_events al validar. La barrera del proceso suprimió los eventos esperados: 29 activaciones, 3 pagos, 6 leads y 9 citas. No hubo intentos externos inesperados detectados; sin envíos reales ni llamadas a Mercado Pago, HTTP externo o Telegram durante la generación.

Ambos workers fueron detenidos temporalmente y restaurados a active. No se detectó scheduler asociado. La autorización externa, root:root 0644, quedó con external_workers_quiesced=false. No se regeneraron cachés en esta fase. Formulario cerrado y contraseña no almacenada.

acerca.mx NO tocado. Mercado Pago remoto NO tocado.

## Validación por interfaz

Revisión autenticada en efra.biz, mediante navegación y filtros de lectura, sin guardar formularios ni crear registros:

- Dashboard: 31 negocios habilitados, estados comerciales, alertas y cifras de cobranza.
- Clientes: paginación 1–20 y 21–31; perfiles principales, estados, planes y porcentajes reales.
- Seguimientos: cuatro abiertos (atrasado, hoy y pendientes); cinco registros totales, incluido uno completado.
- Invitaciones: 22 sin consumir en el listado; invitación expirada de Barbería Acerca visible en la segunda página.
- Cobranza: 25 cargos y tres pagos; Café Acerca $649.00, Barber Shop $174.50 y Emiliano $229.00 MXN. Total cobrado $1,052.50 MXN; saldo pendiente $7,083.50 MXN; saldo vencido $1,781.00 MXN.
- Planes: los seis planes pre-MVP visibles y activos.
- Soluciones: seis soluciones activas agrupadas por adquisición/conversión.
- Onboarding: Barber Shop 80%, cuatro de seis pasos completos, configuración real y verificaciones pendientes.
- Leads: nueve totales, seis demo; estados nuevo/contactado/cerrado visibles.
- Agenda: 12 citas totales, nueve demo; pendientes, confirmadas y canceladas. Calendario de la semana del 28/09, filtro por Barber Shop funcional y organization_id=3 conservado hacia Citas/Calendario/Configuración. Servicio, profesional y horarios configurados visibles.

Incidencia visual: la paginación de Invitaciones muestra claves pagination.previous/pagination.next, texto en inglés y una flecha sobredimensionada. No se corrigió durante esta ejecución; los datos y la navegación funcionaron.

Las tablas usan desplazamiento horizontal en el ancho disponible del panel. No se realizó una batería independiente de tamaños responsive. No se enviaron invitaciones ni se modificaron citas, cobros, planes o configuraciones desde el navegador.
