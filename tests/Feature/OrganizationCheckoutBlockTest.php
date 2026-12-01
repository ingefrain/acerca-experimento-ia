<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class OrganizationCheckoutBlockTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_new_organization_is_not_blocked_by_default(): void
    {
        $organization = Organization::create(['name' => 'Nueva empresa', 'slug' => 'nueva-empresa']);

        $this->assertFalse($organization->mercadopago_checkout_blocked);
        $this->assertNull($organization->mercadopago_checkout_blocked_at);
        $this->assertNull($organization->mercadopago_checkout_blocked_by);
        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'mercadopago_checkout_blocked' => false,
        ]);
    }

    public function test_internal_admin_can_block_and_unblock_with_audit_fields(): void
    {
        $admin = User::factory()->superAdmin()->create(['name' => 'Administradora interna']);
        $forgedActor = User::factory()->create();
        $route = route('admin.organizations.mercadopago-checkout.update', $this->a);

        $this->actingAs($admin)->patch($route, [
            'mercadopago_checkout_blocked' => 1,
            'mercadopago_checkout_blocked_at' => now()->subYear()->toIso8601String(),
            'mercadopago_checkout_blocked_by' => $forgedActor->id,
        ])
            ->assertRedirect(route('admin.organizations.show', [$this->a, 'section' => 'billing']))
            ->assertSessionHas('status', 'Los nuevos pagos con Mercado Pago quedaron bloqueados para esta empresa.');

        $blocked = $this->a->fresh();
        $this->assertTrue($blocked->mercadopago_checkout_blocked);
        $this->assertTrue($blocked->mercadopago_checkout_blocked_at->equalTo(now()));
        $this->assertSame($admin->id, $blocked->mercadopago_checkout_blocked_by);
        $this->assertTrue($blocked->mercadoPagoCheckoutBlocker->is($admin));

        $this->actingAs($admin)->patch($route, ['mercadopago_checkout_blocked' => 0])
            ->assertRedirect(route('admin.organizations.show', [$this->a, 'section' => 'billing']))
            ->assertSessionHas('status', 'Los nuevos pagos con Mercado Pago quedaron habilitados para esta empresa.');

        $enabled = $this->a->fresh();
        $this->assertFalse($enabled->mercadopago_checkout_blocked);
        $this->assertNull($enabled->mercadopago_checkout_blocked_at);
        $this->assertNull($enabled->mercadopago_checkout_blocked_by);
    }

    public function test_organization_admin_cannot_change_checkout_block(): void
    {
        $this->actingAs($this->client)
            ->patch(route('admin.organizations.mercadopago-checkout.update', $this->a), ['mercadopago_checkout_blocked' => 1])
            ->assertForbidden();

        $this->assertFalse($this->a->fresh()->mercadopago_checkout_blocked);

        $this->a->forceFill(['mercadopago_checkout_blocked' => true])->save();
        $this->actingAs($this->client)
            ->patch(route('admin.organizations.mercadopago-checkout.update', $this->a), ['mercadopago_checkout_blocked' => 0])
            ->assertForbidden();

        $this->assertTrue($this->a->fresh()->mercadopago_checkout_blocked);
        $this->get(route('admin.organizations.show', [$this->a, 'section' => 'billing']))->assertForbidden();
        $this->get(route('admin.organizations.show', $this->a))
            ->assertOk()
            ->assertDontSee('Bloquear pagos con Mercado Pago');
    }

    public function test_internal_billing_view_shows_state_scope_audit_and_protected_form(): void
    {
        config(['mercadopago.environment' => 'production']);
        $admin = User::factory()->superAdmin()->create(['name' => 'Administradora interna']);
        $this->a->forceFill([
            'mercadopago_checkout_blocked' => true,
            'mercadopago_checkout_blocked_at' => now(),
            'mercadopago_checkout_blocked_by' => $admin->id,
        ])->save();

        $html = $this->actingAs($admin)
            ->get(route('admin.organizations.show', [$this->a, 'section' => 'billing']))
            ->assertOk()
            ->assertSee('Mercado Pago')
            ->assertSee('Bloqueado')
            ->assertSee('Esta empresa no puede iniciar nuevos pagos con Mercado Pago.')
            ->assertSee('No suspende la empresa, no cancela suscripciones y no elimina cargos ni pagos existentes.')
            ->assertSee('Las solicitudes ya iniciadas y las Orders existentes pueden procesarse y liquidarse normalmente.')
            ->assertSee('Administradora interna')
            ->getContent();

        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $action = route('admin.organizations.mercadopago-checkout.update', $this->a);
        $forms = $xpath->query('//form[@method="POST" and @action="'.$action.'"]');
        $accessCard = $xpath->query('//*[@id="mercadopago-checkout-access"]')->item(0);

        $this->assertCount(1, $forms);
        $this->assertNotNull($accessCard);
        $this->assertStringContainsString(
            'Bloqueado el 05/10/2026 08:00 por Administradora interna.',
            preg_replace('/\s+/', ' ', trim($accessCard->textContent)),
        );
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $forms->item(0))->length);
        $this->assertSame('PATCH', $xpath->query('.//input[@name="_method"]', $forms->item(0))->item(0)->getAttribute('value'));
        $this->assertSame(1, $xpath->query('.//input[@id="mercadopago_checkout_blocked" and @type="checkbox" and @checked]', $forms->item(0))->length);
    }

    public function test_production_block_control_is_not_presented_as_effective_in_sandbox(): void
    {
        config(['mercadopago.environment' => 'sandbox']);
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)
            ->get(route('admin.organizations.show', [$this->a, 'section' => 'billing']))
            ->assertOk()
            ->assertDontSee('Bloquear pagos con Mercado Pago');
    }
}
