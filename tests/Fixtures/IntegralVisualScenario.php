<?php

namespace Tests\Fixtures;

use App\Models\AccountActivation;
use App\Models\AnalyticsEvent;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\OrganizationFollowup;
use App\Models\Plan;
use App\Models\ScheduleBlock;
use App\Models\User;
use App\Services\AccountActivationService;
use App\Services\BillingService;
use App\Services\CommercialCatalogInitializer;
use App\Services\OnboardingProgressService;
use App\Services\PrelaunchPlanCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** Test-only coherent graph. Never registered as a seeder, route or command. */
class IntegralVisualScenario
{
    public array $organizations = [];

    public array $agenda = [];

    public function build(User $admin): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('Integral fixtures require testing and SQLite :memory:.');
        }
        app(CommercialCatalogInitializer::class)->initialize();
        app(PrelaunchPlanCatalog::class)->create();
        foreach ([['cafe', 'Café Acerca', 'pro', 'trial'], ['barber', 'Barber Shop', 'agenda', 'active'], ['incomplete', 'Barbería Acerca', 'agenda', 'expired'], ['presence', 'Emiliano', 'presencia', 'active'], ['restaurant', 'Restaurante Demo', 'conversion', 'active'], ['empty', 'Negocio sin completar', 'menu-esencial', 'trial']] as [$key,$name,$plan,$status]) {
            $this->organizations[$key] = $this->organization($name, $key, $plan, $status);
        }
        foreach (['cafe', 'restaurant'] as $key) {
            $org = $this->organizations[$key];
            $org->update(['contact_name' => 'Contacto ficticio '.$key, 'email' => $key.'@example.test', 'phone' => '5500000000', 'address' => 'Dirección ficticia de pruebas']);
        }
        $this->organizations['presence']->update(['contact_name' => 'Contacto de prueba', 'email' => 'presence@example.test']);
        $this->organizations['barber']->update(['contact_name' => 'Contacto ficticio Barber Shop', 'email' => 'barber@example.test']);
        $this->organizations['barber']->currentSubscription->update(['renews_at' => CarbonImmutable::parse('2026-10-02', config('acerca.timezone'))->utc()]);
        foreach (['cafe', 'barber', 'presence', 'restaurant'] as $key) {
            $this->member($this->organizations[$key], $key, false);
        }
        foreach (['cafe', 'presence'] as $key) {
            $org = $this->organizations[$key];
            $link = $org->smartLinks()->create(['name' => 'Reseñas '.$org->name, 'code' => 'FIX-'.$key, 'destination_type' => 'redirect', 'destination_url' => 'https://example.test/reviews/'.$key, 'is_active' => true]);
            $micro = $org->microsites()->create(['title' => $org->name, 'slug' => 'fixture-'.$key, 'primary_color' => '#7c3aed', 'is_active' => true]);
            if ($key === 'cafe') {
                $micro->links()->create(['type' => 'menu', 'label' => 'Nuestro menú', 'url' => 'https://example.test/menu', 'is_active' => true]);
                foreach (range(1, 12) as $i) {
                    AnalyticsEvent::create(['organization_id' => $org->id, 'smart_link_id' => $link->id, 'source' => $i % 2 ? 'qr' : 'nfc']);
                }
            } else {
                foreach ([$link, $micro] as $resource) {
                    $resource->forceFill(['created_at' => now()->subDays(45), 'updated_at' => now()->subDays(45)])->save();
                }
            }
        }
        foreach (['cafe', 'restaurant'] as $key) {
            $org = $this->organizations[$key];
            $menu = $org->menus()->create(['name' => 'Menú '.$org->name, 'slug' => 'fixture-'.$key, 'is_active' => true]);
            $category = $menu->categories()->create(['name' => 'Especialidades', 'is_active' => true]);
            foreach (['Especial de la casa', 'Opción vegetariana', 'Bebida del día'] as $i => $name) {
                $category->items()->create(['name' => $name, 'price' => 45 + $i * 20, 'is_active' => true]);
            }
            foreach (['new', 'new', 'contacted', 'closed'] as $i => $status) {
                $org->leads()->create(['name' => 'Prospecto ficticio '.$key.' '.($i + 1), 'business_name' => 'Solicitud '.$org->name, 'phone' => '5500000000', 'email' => $key.$i.'@example.test', 'interested_service' => 'menu', 'source' => 'fixture', 'status' => $status, 'message' => 'Consulta de prueba sobre una reserva y el menú.']);
            }
        }
        foreach (['cafe', 'barber', 'restaurant'] as $key) {
            $this->createAgenda($key);
        }
        $this->organizations['incomplete']->services()->create(['name' => 'Servicio sin profesional', 'duration_minutes' => 30, 'is_active' => true]);
        $progress = app(OnboardingProgressService::class);
        foreach (['cafe', 'restaurant'] as $key) {
            $org = $this->organizations[$key]->fresh();
            $checks = [];
            foreach ($progress->verificationLabels($org) as $check => $label) {
                if ($key === 'cafe' && in_array($check, ['reviews_nfc', 'leads'])) {
                    continue;
                }
                $checks[$check] = ['subscription_id' => $org->currentSubscription->id, 'verified_at' => now()->toIso8601String(), 'verified_by' => $admin->id];
            }
            $org->forceFill(['setup_verifications' => $checks, 'setup_completed_at' => $key === 'restaurant' ? now() : null])->save();
        }
        foreach (['cafe' => 3, 'barber' => 0, 'incomplete' => -3, 'restaurant' => 2] as $key => $offset) {
            OrganizationFollowup::forceCreate(['organization_id' => $this->organizations[$key]->id, 'user_id' => $admin->id, 'created_at' => now()->subDays(7), 'due_date' => now()->addDays($offset)->toDateString(), 'note' => match ($key) {
                'cafe' => 'Verificar NFC y acceso a prospectos.', 'barber' => 'Contactar para completar datos del negocio.', 'incomplete' => 'Revisar renovación y reenviar invitación expirada.', default => 'Revisar primeras reservas y consultas.'
            }]);
        }
        OrganizationFollowup::forceCreate(['organization_id' => $this->organizations['restaurant']->id, 'user_id' => $admin->id, 'created_at' => now()->subDays(3), 'due_date' => now()->subDay()->toDateString(), 'note' => 'Prueba de configuración terminada.', 'completed_at' => now()->subHour(), 'completed_by' => $admin->id]);
        $activation = app(AccountActivationService::class);
        $expiredUser = $this->member($this->organizations['incomplete'], 'expired', true);
        $activation->issue($this->organizations['incomplete'], $expiredUser, $admin->id);
        AccountActivation::where('user_id', $expiredUser->id)->update(['created_at' => now()->subDays(5), 'expires_at' => now()->subDays(3)]);
        $newUser = $this->member($this->organizations['empty'], 'new', true);
        $activation->issue($this->organizations['empty'], $newUser, $admin->id);
        $regenerated = $this->member($this->organizations['barber'], 'regenerated', true);
        $activation->issue($this->organizations['barber'], $regenerated, $admin->id);
        $activation->issue($this->organizations['barber'], $regenerated, $admin->id);
        AccountActivation::forceCreate(['organization_id' => $this->organizations['cafe']->id, 'user_id' => $this->organizations['cafe']->users()->first()->id, 'created_by' => $admin->id, 'token_hash' => hash('sha256', Str::random(64)), 'created_at' => now()->subDays(2), 'expires_at' => now()->subDay(), 'used_at' => now()->subDays(2)]);
        $billing = app(BillingService::class);
        foreach ([['cafe', '649.00', '2026-09-25', ['300.00', '349.00']], ['barber', '349.00', '2026-10-03', ['150.00']], ['incomplete', '349.00', '2026-09-20', []], ['presence', '229.00', '2026-09-23', ['229.00']], ['restaurant', '449.00', '2026-10-05', []]] as [$key,$amount,$due,$payments]) {
            $org = $this->organizations[$key];
            $charge = $billing->charge($org, ['subscription_id' => $org->currentSubscription->id, 'amount' => $amount, 'due_date' => $due, 'concept' => 'Mensualidad de septiembre · '.$org->name]);
            $charge->forceFill(['created_at' => now()->subDays(9)])->save();
            foreach ($payments as $i => $payment) {
                $billing->pay($charge, ['amount' => $payment, 'paid_at' => now()->subDays(2 - $i)->toDateString(), 'payment_method' => 'transfer', 'reference' => 'FIX-'.$key.'-'.$i, 'concept' => $charge->concept, 'idempotency_key' => (string) Str::uuid()], $admin->id);
            }
        }
        $cancelled = $billing->charge($this->organizations['restaurant'], ['amount' => '99.00', 'due_date' => now()->toDateString(), 'concept' => 'Cargo de prueba cancelado']);
        $billing->cancelCharge($cancelled);
        foreach (range(1, 24) as $i) {
            if ($i === 24) {
                Organization::create(['name' => 'ZZ Borrador sin contrato', 'slug' => 'fixture-draft']);

                continue;
            }
            $this->organization(sprintf('ZZ Cliente sintético %02d', $i), 'extra-'.$i, array_keys(PrelaunchPlanCatalog::OFFERS)[$i % 6], ['active', 'past_due', 'expired', 'cancelled', 'trial'][$i % 5]);
        }
    }

    private function organization(string $name, string $key, string $plan, string $state): Organization
    {
        $org = Organization::create(['name' => $name, 'slug' => 'fixture-'.$key]);
        $org->forceFill(['created_at' => now()->subDays(45)])->save();
        app(BillingService::class)->subscribe($org, ['plan_id' => Plan::where('slug', $plan)->firstOrFail()->id, 'status' => $state, 'starts_at' => '2026-09-20', 'renews_at' => match ($state) {
            'expired' => '2026-09-23', 'past_due' => '2026-09-25', default => '2026-10-20',
        }]);

        return $org;
    }

    private function member(Organization $org, string $key, bool $pending): User
    {
        $user = User::factory()->create(['name' => 'Usuario ficticio '.$key, 'email' => $key.'-user@example.test', 'activation_pending' => $pending]);
        $org->users()->attach($user, ['role' => 'organization_admin', 'is_active' => true]);

        return $user;
    }

    private function createAgenda(string $key): void
    {
        $org = $this->organizations[$key];
        $service = $org->services()->create(['name' => $key === 'barber' ? 'Corte de cabello' : 'Reserva de mesa', 'duration_minutes' => 30, 'price' => '150.00', 'is_active' => true]);
        $staff = $org->staffMembers()->create(['name' => 'Profesional de prueba '.$key, 'is_active' => true]);
        $staff->services()->attach($service);
        foreach ([1, 2, 3, 4, 5] as $day) {
            $staff->workingHours()->create(['organization_id' => $org->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => $day === 1 ? '11:00' : '12:00', 'is_active' => true]);
        }
        foreach ([['2026-09-28 09:00', 'pending'], ['2026-09-28 09:30', 'confirmed'], ['2026-09-28 10:00', 'confirmed'], ['2026-09-28 10:30', 'confirmed'], ['2026-09-29 09:00', 'confirmed'], ['2026-09-29 10:00', 'cancelled']] as $i => [$date,$state]) {
            $start = CarbonImmutable::parse($date, config('acerca.timezone'));
            Appointment::create(['organization_id' => $org->id, 'service_id' => $service->id, 'staff_member_id' => $staff->id, 'customer_name' => 'Visitante ficticio '.($i + 1), 'customer_phone' => '5500000000', 'customer_email' => $key.'-visitor'.$i.'@example.test', 'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes(30)->utc(), 'duration_minutes' => 30, 'status' => $state, 'source' => 'admin', 'public_reference' => 'FIX-'.$key.'-'.$i]);
        }
        ScheduleBlock::create(['organization_id' => $org->id, 'staff_member_id' => $staff->id, 'starts_at' => CarbonImmutable::parse('2026-09-29 11:00', config('acerca.timezone'))->utc(), 'ends_at' => CarbonImmutable::parse('2026-09-29 12:00', config('acerca.timezone'))->utc(), 'reason' => 'Pausa de prueba']);
        $this->agenda[$key] = compact('staff', 'service');
    }
}
