<?php

namespace Tests\Concerns;

use App\Models\Appointment;
use App\Models\CommercialSolution;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Service;
use App\Models\SmartLink;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\CommercialCapabilities;
use Carbon\CarbonImmutable;

trait CreatesSaas
{
    protected Organization $a;

    protected Organization $b;

    protected User $client;

    protected Plan $plan;

    protected array $ra;

    protected array $rb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-05 08:00', config('acerca.timezone')));
        $this->plan = Plan::create(['name' => 'Plan privado', 'slug' => 'plan', 'price' => '100.00', 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $this->a = Organization::create(['name' => 'Negocio A', 'slug' => 'negocio-a']);
        $this->b = Organization::create(['name' => 'Negocio B', 'slug' => 'negocio-b']);
        foreach ([$this->a, $this->b] as $organization) {
            $organization->subscriptions()->create(['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => now()->subDay(), 'renews_at' => now()->addDays(20), 'amount' => '100.00', 'currency' => 'MXN', 'billing_interval' => 'monthly', 'notes' => 'SECRETO INTERNO']);
        }
        $this->client = User::factory()->create();
        $this->a->users()->attach($this->client, ['role' => 'organization_admin', 'is_active' => true]);
        $this->ra = $this->resources($this->a, 'AAA');
        $this->rb = $this->resources($this->b, 'BBB');
    }

    private function resources(Organization $org, string $tag): array
    {
        $data = ['organization_id' => $org->id];
        $smart = SmartLink::create($data + ['name' => $tag, 'code' => $tag, 'destination_url' => 'https://example.com']);
        $micro = Microsite::create($data + ['title' => $tag, 'slug' => strtolower($tag)]);
        $menu = Menu::create($data + ['name' => $tag, 'slug' => strtolower($tag)]);
        $lead = Lead::create($data + ['name' => $tag, 'phone' => '5512345678', 'interested_service' => 'menu', 'source' => 'demo', 'status' => 'new', 'message' => 'Mensaje '.$tag]);
        $service = Service::create($data + ['name' => $tag, 'duration_minutes' => 30]);
        $staff = StaffMember::create($data + ['name' => $tag]);
        $staff->services()->attach($service);
        $appointment = Appointment::create($data + ['service_id' => $service->id, 'staff_member_id' => $staff->id, 'customer_name' => $tag, 'customer_phone' => '5500000000', 'starts_at' => now()->addHours(2), 'ends_at' => now()->addHours(2)->addMinutes(30), 'duration_minutes' => 30, 'status' => 'pending']);

        return ['smart-links' => $smart, 'microsites' => $micro, 'menus' => $menu, 'leads' => $lead, 'services' => $service, 'staff' => $staff, 'appointments' => $appointment];
    }

    protected function role(string $role): void
    {
        $this->a->users()->updateExistingPivot($this->client->id, ['role' => $role]);
    }

    protected function contractSolutions(array $slugs, ?Organization $organization = null): void
    {
        $organization ??= $this->a;
        $contract = $organization->currentSubscription()->firstOrFail();
        $contract->solutions()->delete();
        foreach ($slugs as $slug) {
            $fields = CommercialCapabilities::CATALOG[$slug] ?? ['name' => $slug, 'commercial_layer' => 'conversion'];
            $solution = CommercialSolution::firstOrCreate(['slug' => $slug], $fields);
            $contract->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => $slug === 'product-sheets' ? ['active_product_sheets' => 100] : []]);
        }
        $contract->forceFill(['commercial_terms_confirmed_at' => now(), 'usage_timezone' => config('acerca.timezone')])->save();
        $organization->unsetRelation('currentSubscription');
    }

    protected function configurePlan(?Plan $plan = null): void
    {
        $solution = CommercialSolution::firstOrCreate(['slug' => 'menu'], CommercialCapabilities::CATALOG['menu']);
        ($plan ?? $this->plan)->solutions()->firstOrCreate(['commercial_solution_id' => $solution->id], ['limits' => []]);
    }

    protected function linkFields(array $overrides = []): array
    {
        return array_merge(['organization_id' => $this->a->id, 'code' => 'AAA', 'name' => 'Editado A', 'destination_type' => 'redirect', 'destination_url' => 'https://example.com', 'is_active' => 1], $overrides);
    }
}
