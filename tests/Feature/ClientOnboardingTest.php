<?php

namespace Tests\Feature;

use App\Models\AccountActivation;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AccountActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientOnboardingTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function fields(): array
    {
        $this->configurePlan();

        return [
            'onboarding_mode' => 'administrative',
            'organization' => ['name' => 'Nuevo negocio', 'business_type' => 'Barbería', 'contact_name' => 'Ana', 'phone' => '5500000000', 'email' => 'negocio@example.test', 'address' => 'Calle demo', 'is_active' => 1],
            'branch' => ['enabled' => 1, 'name' => 'Centro', 'slug' => 'centro'],
            'user' => ['name' => 'Ana', 'email' => 'ana@example.test', 'is_active' => 1],
            'subscription' => ['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => '2026-10-05', 'renews_at' => '2026-11-05'],
            'charge' => ['enabled' => 1, 'amount' => '100.00', 'due_date' => '2026-10-06', 'concept' => 'Primer mes'],
        ];
    }

    public function test_super_admin_creates_entire_client_and_delivers_an_encrypted_one_time_notice(): void
    {
        config(['app.url' => 'https://acerca.example/base']);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('admin.clients.create'))->assertOk()->assertSee('Alta guiada')->assertDontSee('name="password"', false);
        $response = $this->post(route('admin.clients.store'), $this->fields())->assertSessionHasNoErrors();
        $org = Organization::where('slug', 'nuevo-negocio')->firstOrFail();
        $user = User::where('email', 'ana@example.test')->firstOrFail();
        $this->assertTrue($user->activation_pending);
        $this->assertFalse($user->is_super_admin);
        $this->assertSame([$org->id], $user->organizations->modelKeys());
        $this->assertSame('organization_admin', $org->users->first()->pivot->role);
        $this->assertSame(1, $org->branches()->count());
        $this->assertSame('100.00', $org->currentSubscription->amount);
        $this->assertSame(10000, $org->charges->first()->balanceCents());
        $encrypted = session('client_activation_delivery.url');
        $url = Crypt::decryptString($encrypted);
        $this->assertStringStartsWith('https://acerca.example/base/activate-account/', $url);
        $token = basename($url);
        $this->assertStringNotContainsString($token, $encrypted);
        $this->assertSame(hash('sha256', $token), AccountActivation::firstOrFail()->token_hash);
        $this->get(route('admin.organizations.show', $org))->assertOk()->assertSee('Mostrar QR de activación')->assertDontSee($url)->assertSee('Módulos configurados');
        $this->get(route('admin.organizations.show', $org))->assertOk()->assertDontSee($token);
    }

    public function test_optional_branch_charge_and_disabled_access_do_not_create_unwanted_records(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = $this->fields();
        $data['branch'] = ['enabled' => 0];
        $data['charge'] = ['enabled' => 0];
        $data['user']['is_active'] = 0;
        $this->post(route('admin.clients.store'), $data)->assertSessionHasNoErrors();
        $org = Organization::where('slug', 'nuevo-negocio')->firstOrFail();
        $this->assertSame(0, $org->branches()->count());
        $this->assertSame(0, $org->charges()->count());
        $this->assertDatabaseCount('account_activations', 0);
        $this->assertFalse((bool) $org->users->first()->pivot->is_active);
    }

    public function test_creation_rolls_back_all_records_if_activation_fails(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->mock(AccountActivationService::class, fn ($mock) => $mock->shouldReceive('createMember')->once()->andThrow(new \RuntimeException('Simulated activation failure')));
        $before = [Organization::count(), Branch::count(), Subscription::count(), Charge::count(), User::count()];
        $this->withoutExceptionHandling();
        try {
            $this->post(route('admin.clients.store'), $this->fields());
            $this->fail('Transaction should fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated activation failure', $error->getMessage());
        }
        $this->assertSame($before, [Organization::count(), Branch::count(), Subscription::count(), Charge::count(), User::count()]);
    }

    public function test_onboarding_rejects_existing_email_in_any_case_invalid_plan_and_nested_privilege_fields(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = $this->fields();
        $data['user']['email'] = strtoupper($this->client->email);
        $this->post(route('admin.clients.store'), $data)->assertSessionHasErrors('user.email');
        $data = $this->fields();
        $data['user']['is_super_admin'] = 1;
        $this->post(route('admin.clients.store'), $data)->assertSessionHasErrors('user');
        $data = $this->fields();
        $data['organization']['id'] = $this->b->id;
        $this->post(route('admin.clients.store'), $data)->assertSessionHasErrors('organization');
        $this->plan->update(['is_active' => false]);
        $this->post(route('admin.clients.store'), $this->fields())->assertSessionHasErrors('subscription.plan_id');
        $this->assertDatabaseMissing('organizations', ['slug' => 'nuevo-negocio']);
    }

    public function test_business_email_is_used_instead_of_submitted_access_email(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = $this->fields();
        $data['use_business_email'] = 1;
        $this->post(route('admin.clients.store'), $data)->assertSessionHasNoErrors();
        $org = Organization::where('slug', 'nuevo-negocio')->firstOrFail();
        $this->assertSame('negocio@example.test', $org->users->first()->email);
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.test']);
    }

    public function test_shared_email_requires_valid_unused_business_email(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = $this->fields();
        $data['use_business_email'] = 1;
        foreach (['', 'invalid-email'] as $email) {
            $data['organization']['email'] = $email;
            $this->post(route('admin.clients.store'), $data)->assertSessionHasErrors('organization.email');
        }
        $data['organization']['email'] = strtoupper($this->client->email);
        $this->post(route('admin.clients.store'), $data)->assertSessionHasErrors('user.email');
        $this->assertDatabaseMissing('organizations', ['slug' => 'nuevo-negocio']);
    }

    public function test_separate_email_is_required_and_business_email_is_optional(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = $this->fields();
        $data['use_business_email'] = 0;
        $data['organization']['email'] = '';
        $data['user']['email'] = '';
        $this->post(route('admin.clients.store'), $data)->assertSessionHasErrors('user.email');
        $this->get(route('admin.clients.create'))->assertOk()->assertSee('Correo de acceso');
        $data['user']['email'] = 'alternative@example.test';
        $this->post(route('admin.clients.store'), $data)->assertSessionHasNoErrors();
        $org = Organization::where('slug', 'nuevo-negocio')->firstOrFail();
        $this->assertSame('alternative@example.test', $org->users->first()->email);
        $this->assertNull($org->email);
    }

    public function test_only_internal_users_can_access_or_submit_client_onboarding(): void
    {
        $this->get(route('admin.clients.create'))->assertRedirect('/login');
        $this->actingAs($this->client);
        $this->get(route('admin.clients.create'))->assertForbidden();
        $this->post(route('admin.clients.store'), $this->fields())->assertForbidden();
        $this->assertDatabaseMissing('organizations', ['slug' => 'nuevo-negocio']);
    }
}
