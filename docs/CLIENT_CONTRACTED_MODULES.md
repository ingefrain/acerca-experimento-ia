# Portal cliente: módulos contratados

Implementado localmente el 29 de septiembre de 2026.

La fuente es el snapshot confirmado de soluciones de la suscripción vigente de la organización activa (`OnboardingProgressService::contractedSolutions`). No se infieren permisos del nombre del plan ni del catálogo mutable. Sin contrato o sin términos confirmados no se habilitan módulos comerciales. Mi cuenta, Mi plan y datos generales mantienen sus permisos existentes.

`ContractedModules` centraliza la correspondencia y el Gate `contracted-module` la usa tanto en vistas como en `AuthorizeAdmin`. El control contractual se suma a los roles, aislamiento tenant y restricciones de escritura por estado de suscripción; no los sustituye. Superadministrador activo conserva su acceso interno.

| Solución contratada | Módulos del portal |
|---|---|
| smart-links o reviews | Smart Links (Reseñas usa este mismo recurso) |
| microsite | Micrositios |
| menu | Menús, categorías y productos |
| leads | Leads y seguimiento |
| appointments | Agenda, calendario, configuración, servicios, profesionales, horarios y bloqueos |

Se filtraron sidebar, barra móvil, métricas/secciones/acciones del dashboard y dirección pública de agenda en Mi negocio. Los grupos vacíos no muestran enlaces; la barra móvil reparte el espacio entre los elementos presentes. La ruta directa de un módulo excluido responde 403, tanto consulta como modificación, incluidas rutas anidadas bajo su prefijo.

No se cambian contratos, catálogo, cobros, recursos históricos ni rutas públicas. Esta entrega controla acceso del portal cliente; no implementa nuevas cuotas cuantitativas.

## Archivos

- app/Services/ContractedModules.php (nuevo)
- app/Providers/AppServiceProvider.php
- app/Http/Middleware/AuthorizeAdmin.php
- resources/views/admin/partials/navigation.blade.php
- resources/views/layouts/admin.blade.php
- resources/views/admin/saas/client-dashboard.blade.php
- resources/views/admin/onboarding/my-business.blade.php
- public/assets/admin/polish.css
- tests/Feature/ContractedModulesTest.php (nuevo)
- tests/Feature/SaasIsolationTest.php
- tests/Feature/SaasBillingTest.php

Las pruebas previas de aislamiento/escritura ahora asignan explícitamente soluciones a los contratos de sus fixtures; no se debilitó el control para contratos sin confirmar.

## Validación

60 tests, 920 aserciones: ContractedModulesTest, SaasIsolationTest, SaasBillingTest, AdminNavigationTest, ClientSetupWizardTest y CommercialNormalizationTest. Incluyen los seis planes, GET/POST no autorizados, configuración/calendario, cambio de organización, intento de forjar organization_id, catálogo modificado sin alterar snapshot, falta de contrato, términos sin confirmar, viewer, contrato vencido y superadmin.

Pruebas HTTP/vistas renderizadas con SQLite en memoria; no se realizó inspección visual manual en navegador. Pint aplicado a PHP modificado y git diff --check sin errores.

Sin migraciones ni cambios de datos reales. Sin commit, push o deploy. Las vistas compiladas preexistentes no se eliminan.
