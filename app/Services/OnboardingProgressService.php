<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;

class OnboardingProgressService
{
    /** Batch only the current page; use the same progress rules as the client detail. */
    public function forOrganizations(Collection $organizations): array
    {
        if ($organizations->isEmpty()) {
            return [];
        }
        $organizations->loadMissing('currentSubscription.solutions.commercialSolution');
        $active = fn ($q) => $q->where('is_active', true);
        $facts = Organization::whereKey($organizations->modelKeys())->select('organizations.id')->withExists([
            'users as access' => fn ($q) => $q->where('users.is_active', true)->where('activation_pending', false)->where('organization_user.role', 'organization_admin')->where('organization_user.is_active', true),
            'smartLinks as link' => fn ($q) => $active($q)->where('destination_type', 'redirect')->whereNotNull('destination_url'),
            'microsites as microsite_active' => $active,
            'microsites as microsite_complete' => fn ($q) => $active($q)->where(fn ($q) => $q->whereNotNull('logo_path')->orWhereNotNull('primary_color')->orWhereNotNull('secondary_color'))->whereHas('links', $active),
            'menus as menu_active' => $active,
            'menus as menu_complete' => fn ($q) => $active($q)->whereHas('categories', fn ($q) => $active($q)->whereHas('items', $active)),
        ])->get()->keyBy('id');
        $agendaOrganizations = $organizations->filter(fn ($org) => array_key_exists('appointments', $this->contractedSolutions($org)));
        $agendaOrganizations->load([
            'services' => fn ($q) => $active($q)->orderBy('name'),
            'staffMembers' => fn ($q) => $active($q)->orderBy('name'),
            'staffMembers.services' => $active,
            'staffMembers.workingHours' => fn ($q) => $active($q)->orderBy('day_of_week')->orderBy('start_time'),
            'branches' => $active,
        ]);
        $result = [];
        foreach ($organizations as $org) {
            $prepared = $facts[$org->id]->getAttributes();
            if ($agendaOrganizations->contains('id', $org->id)) {
                $prepared['agenda'] = app(AgendaSetupService::class)->status($org, ['services' => $org->services, 'staffMembers' => $org->staffMembers,
                    'branches' => $org->branches->pluck('id')->map(fn ($id) => (int) $id)->all()]);
            }
            $result[$org->id] = $this->forOrganization($org, $prepared);
        }

        return $result;
    }

    public function contractedSolutions(Organization $organization): array
    {
        $organization->loadMissing('currentSubscription.solutions.commercialSolution');
        $contract = $organization->currentSubscription;
        if (! $contract?->commercial_terms_confirmed_at) {
            return [];
        }

        return $contract->solutions->mapWithKeys(fn ($row) => [$row->commercialSolution->slug => $row->solution_name_snapshot])->all();
    }

    public function verifications(Organization $organization): array
    {
        $subscriptionId = $organization->currentSubscription?->id;

        return collect($organization->setup_verifications ?? [])
            ->filter(fn ($check) => ($check['subscription_id'] ?? null) === $subscriptionId)->all();
    }

    public function verificationLabels(Organization $organization): array
    {
        $checks = ['login' => 'Probé el inicio de sesión del cliente'];
        foreach (array_keys($this->contractedSolutions($organization)) as $module) {
            $checks += match ($module) {
                'reviews' => ['reviews_link' => 'Probé el destino del Smart Link', 'reviews_qr' => 'Escaneé el QR y comprobé el destino', 'reviews_nfc' => 'Probé la tarjeta NFC con un celular'],
                'appointments' => ['appointments' => 'Probé la agenda pública y sus horarios disponibles'],
                'smart-links' => ['smart_links' => 'Probé el destino del Smart Link y su QR'],
                'leads' => ['leads' => 'Comprobé el acceso del cliente al listado y al seguimiento de prospectos'],
                default => [],
            };
        }

        return $checks;
    }

    public function forOrganization(Organization $organization, ?array $prepared = null): array
    {
        $solutionNames = $this->contractedSolutions($organization);
        $modules = array_keys($solutionNames);
        $business = collect(['name' => 'Nombre', 'contact_name' => 'Contacto', 'phone' => 'Teléfono', 'email' => 'Correo', 'address' => 'Dirección'])
            ->map(fn ($label, $field) => ['label' => $label, 'done' => filled($organization->$field)])->all();
        $plan = app(SubscriptionStatusService::class)->status($organization);
        $access = (bool) ($prepared['access'] ?? $organization->users()->wherePivot('role', 'organization_admin')->wherePivot('is_active', true)->where('users.is_active', true)->where('activation_pending', false)->exists());
        $configuration = [];
        foreach ($modules as $module) {
            $configuration[$module] = $this->moduleChecks($organization, $module, $prepared);
        }
        $manual = collect($this->verificationLabels($organization))->map(fn ($label, $key) => ['label' => $label, 'done' => filled(data_get($this->verifications($organization), $key.'.verified_at'))])->all();
        $steps = [
            'business' => ['label' => 'Datos del negocio', 'items' => $business, 'route' => 'admin.my-business.show', 'hint' => 'Identidad y contacto del negocio.'],
            'plan' => ['label' => 'Plan', 'items' => [['label' => 'Suscripción vigente y negocio activo', 'done' => $organization->is_active && in_array($plan, ['active', 'trial'], true)]], 'route' => 'admin.subscription', 'hint' => 'Plan, periodo y próxima renovación.'],
            'access' => ['label' => 'Acceso del cliente', 'items' => [['label' => 'Administrador activo con cuenta activada', 'done' => $access]], 'route' => 'admin.account', 'hint' => 'Una invitación generada no confirma su entrega ni el inicio de sesión.'],
            'solutions' => ['label' => 'Soluciones contratadas', 'items' => [['label' => 'Soluciones registradas en la suscripción vigente', 'done' => count($modules) > 0]], 'route' => 'admin.my-business.show', 'hint' => 'Los requisitos proceden del snapshot contractual.'],
            'configuration' => ['label' => 'Configuración', 'items' => collect($configuration)->flatten(1)->all(), 'route' => 'admin.my-business.show', 'hint' => 'Módulos configurados según lo contratado.'],
            'verification' => ['label' => 'Verificación', 'items' => $manual, 'route' => 'admin.my-business.show', 'hint' => 'Comprobaciones manuales realizadas por el equipo ACERCA.'],
        ];
        $current = null;
        foreach ($steps as $key => &$step) {
            $step['done'] = count($step['items']) > 0 && collect($step['items'])->every('done');
            $step['warning'] = $key === 'plan' && (! $organization->is_active || in_array($plan, ['expired', 'suspended', 'cancelled', 'past_due'], true));
            if (! $step['done'] && $current === null) {
                $current = $key;
            }
        }
        unset($step);
        $items = collect($steps)->pluck('items')->flatten(1);
        // An empty configuration still contributes one pending requirement until modules are chosen.
        $total = $items->count() + (empty($configuration) ? 1 : 0);
        $percent = (int) floor($items->where('done', true)->count() / $total * 100);

        return ['steps' => $steps, 'percent' => $percent, 'current' => $current, 'modules' => $modules, 'solution_names' => $solutionNames,
            'configuration' => $configuration, 'ready' => $percent === 100, 'completed' => $organization->setup_completed_at !== null && $percent === 100];
    }

    /** Customer-safe presentation of the same contracted module checks used internally. */
    public function clientReadiness(Organization $organization, array $progress, bool $canConfigure, bool $canContactSupport, bool $canManagePrivacy): array
    {
        $subscription = app(SubscriptionStatusService::class);
        $services = [];
        $completedRequirements = 0;
        $totalRequirements = 0;
        $hasAttention = false;

        foreach ($progress['solution_names'] ?? [] as $module => $snapshotName) {
            $name = CommercialCapabilities::CATALOG[$module]['name'] ?? $snapshotName;
            $checks = $progress['configuration'][$module] ?? [];
            $available = $organization->is_active && $subscription->canUseSolution($organization, $module);
            $unknown = collect($checks)->isEmpty() || collect($checks)->contains(fn ($check) => ! array_key_exists('done', $check));
            $pending = collect($checks)->where('done', false)->values();
            $missingAction = $pending->contains(function ($check) use ($organization, $module, $canConfigure, $canManagePrivacy) {
                $key = $check['key'] ?? '';
                if (! $canConfigure || ($module === 'loyalty' && $key === 'privacy' && ! $canManagePrivacy)
                    || ! $this->clientCanResolve($module, $check)) {
                    return false;
                }

                return $this->clientRequirementRoute($organization, $module, $key) === null;
            });
            $supportRequired = ! $available || $unknown || $missingAction
                || $pending->contains(fn ($check) => ! $this->clientCanResolve($module, $check));
            $state = $supportRequired ? 'attention' : ($pending->isEmpty() ? 'ready' : 'pending');

            $requirements = collect($checks)->map(function (array $check) use ($organization, $module, $canConfigure, $canManagePrivacy) {
                $key = $check['key'] ?? '';
                $privacyNeedsAdmin = $module === 'loyalty' && $key === 'privacy' && ! $canManagePrivacy;
                $actionUrl = ! $check['done'] && $canConfigure && ! $privacyNeedsAdmin
                    ? $this->clientRequirementRoute($organization, $module, $key) : null;

                return ['key' => $key, 'label' => $this->clientRequirementLabel($module, $key, $check),
                    'message' => $privacyNeedsAdmin ? 'Solo la persona administradora del negocio puede publicar el aviso.'
                        : $this->clientRequirementMessage($module, $key, $check),
                    'done' => (bool) $check['done'], 'action_url' => $actionUrl,
                    'action_label' => $actionUrl ? $this->clientRequirementAction($module, $key) : null];
            })->values()->all();
            $customerRequirements = collect($requirements)->reject(fn ($item) => in_array($item['key'],
                ['qr_nfc', 'lead_requests', 'leads_platform', 'organization_active', 'contract'], true));
            $totalRequirements += $customerRequirements->count();
            $completedRequirements += $customerRequirements->where('done', true)->count();

            $actionRequirement = collect($requirements)->first(fn ($item) => ! $item['done'] && filled($item['action_url']));
            $actionUrl = $state === 'pending' ? ($actionRequirement['action_url'] ?? null) : null;
            $actionLabel = $state === 'pending' ? ($actionRequirement['action_label'] ?? null) : null;
            if ($state === 'attention' && $canContactSupport && Route::has('admin.support.index')) {
                $actionUrl = route('admin.support.index', ['origin' => 'welcome']);
                $actionLabel = 'Solicitar ayuda a ACERCA';
            }

            $services[] = ['slug' => $module, 'name' => $name, 'state' => $state,
                'state_label' => match ($state) { 'ready' => 'Listo', 'attention' => 'Requiere atención de ACERCA', default => 'Pendiente' },
                'summary' => match ($state) {
                    'ready' => 'La configuración está completa y este servicio está listo para usarse.',
                    'attention' => 'El equipo ACERCA debe revisar un requisito para que este servicio esté disponible.',
                    default => $canConfigure ? 'Completa estos pasos para comenzar a utilizar este servicio.'
                        : 'Pide a la persona administradora del negocio que complete estos pasos.',
                },
                'requirements' => $requirements, 'action_url' => $actionUrl, 'action_label' => $actionLabel];
            $hasAttention = $hasAttention || $state === 'attention';
        }

        $hasServices = count($services) > 0;
        $readyCount = collect($services)->where('state', 'ready')->count();

        return ['services' => $services, 'has_services' => $hasServices,
            'all_ready' => $hasServices && $readyCount === count($services), 'ready_count' => $readyCount,
            'pending_count' => collect($services)->where('state', 'pending')->count(),
            'attention_count' => collect($services)->where('state', 'attention')->count(),
            'completed_requirements' => $completedRequirements, 'total_requirements' => $totalRequirements,
            'percent' => $hasServices && $totalRequirements > 0 && ! $hasAttention ? (int) floor($completedRequirements / $totalRequirements * 100) : null,
            'account_attention' => ! $organization->is_active || ! $subscription->canUsePublicServices($organization),
            'contact_url' => $canContactSupport && Route::has('admin.support.index')
                ? route('admin.support.index', ['origin' => 'welcome']) : null];
    }

    private function moduleChecks(Organization $organization, string $module, ?array $prepared = null): array
    {
        $active = fn ($query) => $query->where('is_active', true);
        if (in_array($module, ['reviews', 'smart-links'], true)) {
            $link = (bool) ($prepared['link'] ?? $organization->smartLinks()->where('is_active', true)->where('destination_type', 'redirect')->whereNotNull('destination_url')->exists());

            return [['key' => 'smart_link', 'label' => CommercialCapabilities::CATALOG[$module]['name'].': Smart Link activo con URL de destino', 'done' => $link],
                ['key' => 'qr_nfc', 'label' => 'URLs NFC y QR disponibles en el detalle del Smart Link', 'done' => Route::has('admin.smart-links.qr.download')]];
        }
        if ($module === 'product-sheets') {
            return [['key' => 'product', 'label' => 'Ficha de producto publicada', 'done' => $organization->microsites()->where('kind', 'product')->where('is_active', true)->exists()],
                ['key' => 'lead_requests', 'label' => 'Solicitudes de información disponibles', 'done' => Route::has('admin.leads.index')]];
        }
        if ($module === 'microsite') {
            $microsites = $organization->microsites()->where('is_active', true);
            $complete = (bool) ($prepared['microsite_complete'] ?? (clone $microsites)->where(fn ($q) => $q->whereNotNull('logo_path')->orWhereNotNull('primary_color')->orWhereNotNull('secondary_color'))
                ->whereHas('links', $active)->exists());

            return [['key' => 'microsite_active', 'label' => 'Micrositio activo', 'done' => (bool) ($prepared['microsite_active'] ?? $microsites->exists())], ['key' => 'microsite_content', 'label' => 'Micrositio con branding y enlaces activos', 'done' => $complete]];
        }
        if ($module === 'menu') {
            $menus = $organization->menus()->where('is_active', true);

            return [['key' => 'menu_active', 'label' => 'Menú activo', 'done' => (bool) ($prepared['menu_active'] ?? $menus->exists())],
                ['key' => 'menu_content', 'label' => 'Menú con categorías y productos activos', 'done' => (bool) ($prepared['menu_complete'] ?? (clone $menus)->whereHas('categories', fn ($q) => $active($q)->whereHas('items', $active))->exists())]];
        }
        if ($module === 'leads') {
            return [['key' => 'leads_platform', 'label' => 'Listado y seguimiento de prospectos disponibles', 'done' => Route::has('admin.leads.index') && Route::has('admin.leads.status')]];
        }
        if ($module === 'loyalty') {
            return array_merge(app(LoyaltySelfServiceAccess::class)->requirements($organization), [
                ['key' => 'portal', 'label' => 'Ingresar a Configuración de Fidelización para preparar el portal automáticamente', 'done' => \App\Models\LoyaltySelfServicePortal::where('organization_id', $organization->id)->where('is_enabled', true)->exists()],
            ]);
        }
        if ($module !== 'appointments') {
            return [['label' => 'Esta solución requiere una comprobación de configuración específica', 'done' => false]];
        }
        $agenda = $prepared['agenda'] ?? app(AgendaSetupService::class)->status($organization);

        return collect($agenda['steps'])->only(['service', 'staff', 'assignment', 'hours', 'verification'])
            ->map(fn ($step, $key) => ['key' => $key, 'label' => $step['label'], 'message' => $step['message'], 'done' => $step['done']])->values()->all();
    }

    private function clientCanResolve(string $module, array $check): bool
    {
        return in_array($module, ['appointments', 'reviews', 'smart-links', 'microsite', 'product-sheets', 'menu', 'loyalty'], true)
            && ! in_array($check['key'] ?? '', ['organization_active', 'contract', 'leads_platform', 'lead_requests', 'qr_nfc'], true);
    }

    private function clientRequirementRoute(Organization $organization, string $module, string $key): ?string
    {
        $route = match ([$module, $key]) {
            ['appointments', 'service'], ['appointments', 'staff'], ['appointments', 'assignment'], ['appointments', 'hours'], ['appointments', 'verification'] => 'admin.appointments.setup',
            ['reviews', 'smart_link'], ['smart-links', 'smart_link'] => 'admin.smart-links.create',
            ['microsite', 'microsite_active'], ['microsite', 'microsite_content'] => 'admin.microsites.create',
            ['product-sheets', 'product'] => 'admin.microsites.create',
            ['menu', 'menu_active'], ['menu', 'menu_content'] => 'admin.menus.create',
            ['loyalty', 'program'], ['loyalty', 'portal'] => 'admin.loyalty.configuration',
            ['loyalty', 'privacy'] => 'admin.organization-privacy.index',
            default => null,
        };
        if (! $route || ! Route::has($route)) {
            return null;
        }
        if ($route === 'admin.organization-privacy.index') {
            return route($route, $organization);
        }
        if ($module === 'product-sheets') {
            return route($route, ['kind' => 'product']);
        }

        return route($route);
    }

    private function clientRequirementAction(string $module, string $key): string
    {
        return match ([$module, $key]) {
            ['appointments', 'service'] => 'Añadir servicio',
            ['appointments', 'staff'] => 'Añadir profesional',
            ['appointments', 'assignment'] => 'Asignar servicio',
            ['appointments', 'hours'] => 'Configurar horarios',
            ['appointments', 'verification'] => 'Revisar disponibilidad',
            ['reviews', 'smart_link'], ['smart-links', 'smart_link'] => 'Crear Smart Link',
            ['microsite', 'microsite_active'] => 'Crear micrositio',
            ['microsite', 'microsite_content'] => 'Completar micrositio',
            ['product-sheets', 'product'] => 'Crear ficha de producto',
            ['menu', 'menu_active'] => 'Crear menú',
            ['menu', 'menu_content'] => 'Completar menú',
            ['loyalty', 'program'] => 'Configurar Fidelización',
            ['loyalty', 'portal'] => 'Preparar portal',
            ['loyalty', 'privacy'] => 'Publicar aviso de privacidad',
            default => 'Resolver requisito',
        };
    }

    private function clientRequirementLabel(string $module, string $key, array $check): string
    {
        return match ([$module, $key]) {
            ['appointments', 'service'] => 'Servicios para ofrecer',
            ['appointments', 'staff'] => 'Profesionales activos',
            ['appointments', 'assignment'] => 'Servicios asignados al personal',
            ['appointments', 'hours'] => 'Horarios de atención',
            ['appointments', 'verification'] => 'Disponibilidad para recibir reservaciones',
            ['reviews', 'smart_link'], ['smart-links', 'smart_link'] => 'Smart Link con destino activo',
            ['reviews', 'qr_nfc'], ['smart-links', 'qr_nfc'] => 'Enlaces QR y NFC disponibles',
            ['product-sheets', 'product'] => 'Ficha de producto publicada',
            ['product-sheets', 'lead_requests'] => 'Recepción de solicitudes disponible',
            ['microsite', 'microsite_active'] => 'Micrositio activo',
            ['microsite', 'microsite_content'] => 'Identidad y enlaces del micrositio',
            ['menu', 'menu_active'] => 'Menú digital activo',
            ['menu', 'menu_content'] => 'Categorías y productos publicados',
            ['leads', 'leads_platform'] => 'Recepción y seguimiento de Leads disponible',
            ['loyalty', 'portal'] => 'Portal de Fidelización preparado',
            ['loyalty', 'organization_active'] => 'Negocio activo',
            ['loyalty', 'contract'] => 'Servicio y capacidad de Fidelización confirmados',
            ['loyalty', 'program'] => 'Programa de Fidelización guardado',
            ['loyalty', 'privacy'] => 'Aviso de privacidad publicado',
            default => $check['label'],
        };
    }

    private function clientRequirementMessage(string $module, string $key, array $check): string
    {
        if ($module === 'appointments') {
            return $check['message'] ?? 'Revisa la configuración de Agenda.';
        }

        return match ([$module, $key]) {
            ['reviews', 'smart_link'], ['smart-links', 'smart_link'] => 'Activa un Smart Link y agrega el destino al que quieres dirigir a tus clientes.',
            ['product-sheets', 'product'] => 'Publica al menos una ficha de producto para mostrar tu catálogo.',
            ['microsite', 'microsite_active'] => 'Crea y activa la página de presentación de tu negocio.',
            ['microsite', 'microsite_content'] => 'Agrega un logotipo o ajusta un color y publica al menos un enlace activo.',
            ['menu', 'menu_active'] => 'Crea y activa un menú digital para tu negocio.',
            ['menu', 'menu_content'] => 'Agrega una categoría y al menos un producto activo.',
            ['loyalty', 'organization_active'] => 'El equipo ACERCA debe habilitar el negocio.',
            ['loyalty', 'contract'] => 'El equipo ACERCA debe confirmar las condiciones del servicio.',
            ['loyalty', 'program'] => 'Define y guarda el programa de visitas y recompensas.',
            ['loyalty', 'privacy'] => 'Publica el aviso de privacidad vigente de tu negocio.',
            ['loyalty', 'portal'] => 'Abre Configuración de Fidelización para preparar automáticamente el portal.',
            ['product-sheets', 'lead_requests'], ['leads', 'leads_platform'] => 'El equipo ACERCA debe revisar la disponibilidad de esta función.',
            ['reviews', 'qr_nfc'], ['smart-links', 'qr_nfc'] => 'La función para compartir los enlaces QR y NFC requiere atención de ACERCA.',
            default => $check['label'],
        };
    }
}
