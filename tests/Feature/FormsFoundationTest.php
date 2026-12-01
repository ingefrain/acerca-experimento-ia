<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FormsFoundationTest extends TestCase
{
    use RefreshDatabase;

    public static function phones(): array
    {
        return [
            ['3531732687', '3531732687', true], ['(353) 173-2687', '3531732687', true],
            ['+52 (353) 173-2687', '+523531732687', true], ['353ABC2687', null, false],
            ['353173268', null, false], ['35317326870', null, false], [3531732687, null, false],
        ];
    }

    #[DataProvider('phones')]
    public function test_phone_validation_and_normalization(mixed $phone, ?string $stored, bool $valid): void
    {
        $response = $this->post('/contact', ['name' => '  Ana  ', 'phone' => $phone, 'email' => '  ANA@EXAMPLE.TEST ', 'consent' => 1]);
        if ($valid) {
            $response->assertSessionHasNoErrors();
            $this->assertDatabaseHas('leads', ['name' => 'Ana', 'phone' => $stored, 'email' => 'ana@example.test']);
        } else {
            $response->assertSessionHasErrors('phone');
            $this->assertDatabaseCount('leads', 0);
        }
    }

    public function test_optional_contact_and_legacy_phone_can_be_saved_without_inventing_required_fields(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = ['name' => 'Negocio', 'slug' => 'negocio', 'is_active' => 1, 'phone' => '', 'email' => ''];
        $this->post('/admin/organizations', $data)->assertSessionHasNoErrors();
        $organization = Organization::firstOrFail();
        $this->assertNull($organization->phone);
        $this->assertNull($organization->email);
        $organization->update(['phone' => '+1 (212) 555-0123']);
        $this->put('/admin/organizations/'.$organization->id, array_replace(collect($data)->except('slug')->all(), ['phone' => '+1 (212) 555-0123']))->assertSessionHasNoErrors();
        $this->assertSame('+12125550123', $organization->fresh()->phone);
    }

    public function test_required_email_validation_and_old_values_are_preserved_with_inline_accessibility(): void
    {
        $this->post('/contact', ['name' => '', 'phone' => '3531732687', 'email' => 'invalid@', 'business_name' => 'Mi negocio', 'consent' => 1])
            ->assertSessionHasErrors(['name', 'email'])->assertSessionHasInput('business_name', 'Mi negocio');
        $this->get('/')->assertOk()->assertSee('Mi negocio')->assertSee('El correo electrónico no tiene un formato válido.')
            ->assertSee('aria-describedby="lead-email-error"', false)->assertSee('aria-invalid="true"', false)
            ->assertSee('* Campos obligatorios.');
    }

    public function test_repeated_plan_forms_restore_only_the_submitted_form_including_select_and_switch(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $first = Plan::create(['name' => 'Primero', 'slug' => 'primero', 'price' => 100, 'billing_interval' => 'monthly', 'currency' => 'MXN']);
        $second = Plan::create(['name' => 'Segundo', 'slug' => 'segundo', 'price' => 200, 'billing_interval' => 'monthly', 'currency' => 'MXN']);
        $form = $this->planForm($this->get('/admin/plans')->getContent(), $second->id);
        $identity = (new \DOMXPath($form->ownerDocument))->query('.//input[@name="_form"]', $form)->item(0)->getAttribute('value');
        $this->from('/admin/plans')->put('/admin/plans/'.$second->id, ['_form' => $identity, 'name' => 'Cambio pendiente', 'slug' => $first->slug, 'price' => 300, 'billing_interval' => 'yearly', 'currency' => 'MXN', 'is_active' => 0])->assertSessionHasErrors('slug');
        $html = $this->get('/admin/plans')->assertOk()->getContent();
        $form = $this->planForm($html, $second->id);
        $xpath = new \DOMXPath($form->ownerDocument);
        $this->assertSame('Cambio pendiente', $xpath->query('.//input[@name="name"]', $form)->item(0)->getAttribute('value'));
        $this->assertSame('yearly', $xpath->query('.//select[@name="billing_interval"]/option[@selected]', $form)->item(0)->getAttribute('value'));
        $this->assertSame(0, $xpath->query('.//input[@name="is_active"][@checked]', $form)->length);
        $other = $this->planForm($html, $first->id);
        $this->assertSame('Primero', (new \DOMXPath($other->ownerDocument))->query('.//input[@name="name"]', $other)->item(0)->getAttribute('value'));
    }

    private function planForm(string $html, int $id): \DOMElement
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);

        return (new \DOMXPath($dom))->query('//form[@action="'.url('/admin/plans/'.$id).'"]')->item(0);
    }

    public function test_login_accepts_existing_mixed_case_email_without_rewriting_it(): void
    {
        $user = User::factory()->superAdmin()->create(['email' => 'Admin@Example.Test', 'password' => 'Example!Password123']);
        $this->post('/login', ['email' => '  ADMIN@EXAMPLE.TEST ', 'password' => 'Example!Password123'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Admin@Example.Test', $user->fresh()->email);
    }
}
