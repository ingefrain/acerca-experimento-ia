<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Payment;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientBillingPresentationTest extends TestCase
{
    use CreatesSaas {
        setUp as private setUpSaas;
    }
    use RefreshDatabase;

    private User $admin;

    private Charge $pendingCharge;

    private Charge $paidCharge;

    protected function setUp(): void
    {
        $this->setUpSaas();

        config(['mercadopago.environment' => 'production']);
        $this->admin = User::factory()->superAdmin()->create(['name' => 'Emiliano']);
        $this->actingAs($this->admin);

        $this->pendingCharge = Charge::create([
            'organization_id' => $this->a->id,
            'kind' => 'manual',
            'amount' => '100.00',
            'currency' => 'MXN',
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => 'pending',
            'concept' => 'Puesta en operación',
        ]);
        $this->paidCharge = Charge::create([
            'organization_id' => $this->a->id,
            'kind' => 'manual',
            'amount' => '10.00',
            'currency' => 'MXN',
            'due_date' => now()->subDay()->toDateString(),
            'status' => 'paid',
            'concept' => 'Canary producción Checkout Pro',
        ]);
        Payment::create([
            'organization_id' => $this->a->id,
            'charge_id' => $this->paidCharge->id,
            'amount' => '10.00',
            'currency' => 'MXN',
            'paid_at' => now(),
            'payment_method' => 'card',
            'reference' => 'PAY-PRESENTATION-01',
            'concept' => $this->paidCharge->concept,
            'created_by' => $this->admin->id,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_billing_section_renders_the_visual_hierarchy_and_stable_hooks(): void
    {
        $response = $this->get(route('admin.organizations.show', [$this->a, 'section' => 'billing']))
            ->assertOk()
            ->assertSee('assets/admin/client-billing.css', false)
            ->assertSee('Configuración del cliente')
            ->assertSee('Mercado Pago')
            ->assertSee('Puesta en operación')
            ->assertSee('Canary producción Checkout Pro')
            ->assertSee('Crear cargo')
            ->assertSee('Pagos recibidos');

        $xpath = $this->dom($response->getContent());
        $marker = config('acerca.admin_build_marker');

        $this->assertSame(1, $xpath->query('//body[contains(concat(" ", normalize-space(@class), " "), " organization-detail-body ")]')->length);
        $this->assertSame(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " organization-detail--billing ")]')->length);
        $this->assertSame(1, $xpath->query('//nav[@aria-label="Ruta del cliente"]')->length);
        $this->assertSame(1, $xpath->query('//main//h1[normalize-space()="'.$this->a->name.'"]')->length);
        $this->assertSame(1, $xpath->query('//nav[@aria-label="Secciones del cliente"]/a[@aria-current="page"][normalize-space()="Cobranza"]')->length);
        $this->assertSame(1, $xpath->query('//section[@class="client-panel"][not(@hidden)][@aria-label="Cobranza"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="mercadopago-checkout-access"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="client-charges"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="client-payments"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="charge-'.$this->pendingCharge->id.'"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="charge-'.$this->paidCharge->id.'"]')->length);
        $this->assertSame(1, $xpath->query('//aside//*[contains(concat(" ", normalize-space(@class), " "), " admin-build-marker ")][contains(normalize-space(), "'.$marker['color'].'")][contains(normalize-space(), "'.$marker['emoji'].'")]')->length);

        $access = $xpath->query('//*[@id="mercadopago-checkout-access"]')->item(0);
        $charges = $xpath->query('//*[@id="client-charges"]')->item(0);
        $payments = $xpath->query('//*[@id="client-payments"]')->item(0);
        $this->assertNotNull($access);
        $this->assertNotNull($charges);
        $this->assertNotNull($payments);
        $this->assertSame(1, $xpath->query('following::*[@id="client-charges"]', $access)->length);
        $this->assertSame(1, $xpath->query('following::*[@id="client-payments"]', $charges)->length);
    }

    public function test_billing_actions_remain_independent_valid_forms_without_nesting(): void
    {
        $xpath = $this->dom($this->get(route('admin.organizations.show', [$this->a, 'section' => 'billing']))
            ->assertOk()
            ->getContent());

        $access = $this->form($xpath, route('admin.organizations.mercadopago-checkout.update', $this->a));
        $create = $this->form($xpath, route('admin.charges.store', $this->a));
        $update = $this->form($xpath, route('admin.charges.update', [$this->a, $this->pendingCharge]));
        $payment = $this->form($xpath, route('admin.payments.store', $this->pendingCharge));
        $cancel = $this->form($xpath, route('admin.charges.cancel', $this->pendingCharge));

        $this->assertSame(0, $xpath->query('//form//form')->length);
        $this->assertSame(0, $xpath->query('//summary//form')->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $access)->length);
        $this->assertSame('PATCH', $xpath->query('.//input[@name="_method"]', $access)->item(0)->getAttribute('value'));
        $this->assertSame(1, $xpath->query('.//input[@id="mercadopago_checkout_blocked"]', $access)->length);

        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $create)->length);
        $this->assertSame(1, $xpath->query('.//select[@name="kind" and @required]', $create)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="amount" and @type="number" and @required]', $create)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="due_date" and @type="date" and @required]', $create)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="concept" and @required]', $create)->length);

        $this->assertSame('PUT', $xpath->query('.//input[@name="_method"]', $update)->item(0)->getAttribute('value'));
        $this->assertSame(1, $xpath->query('.//input[@name="idempotency_key" and string-length(@value) > 0]', $payment)->length);
        $this->assertSame('PATCH', $xpath->query('.//input[@name="_method"]', $cancel)->item(0)->getAttribute('value'));

        $this->assertSame(0, $xpath->query('//form[@action="'.route('admin.charges.update', [$this->a, $this->paidCharge]).'"]')->length);
        $this->assertSame(0, $xpath->query('//form[@action="'.route('admin.payments.store', $this->paidCharge).'"]')->length);
        $this->assertSame(0, $xpath->query('//form[@action="'.route('admin.charges.cancel', $this->paidCharge).'"]')->length);

        foreach ([$access, $create, $update, $payment, $cancel] as $form) {
            $this->assertSame('POST', strtoupper($form->getAttribute('method')));
            $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $form)->length);
        }
    }

    public function test_billing_presentation_is_scoped_to_the_billing_section(): void
    {
        $response = $this->get(route('admin.organizations.show', [$this->a, 'section' => 'summary']))
            ->assertOk()
            ->assertDontSee('assets/admin/client-billing.css', false);

        $xpath = $this->dom($response->getContent());

        $this->assertSame(0, $xpath->query('//body[contains(concat(" ", normalize-space(@class), " "), " organization-detail-body ")]')->length);
        $this->assertSame(0, $xpath->query('//nav[@aria-label="Ruta del cliente"]')->length);
        $this->assertSame(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " client-overview-heading ")]')->length);
        $this->assertSame(4, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " client-overview-facts ")]/div')->length);
    }

    private function dom(string $html): DOMXPath
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    private function form(DOMXPath $xpath, string $action): \DOMElement
    {
        $forms = $xpath->query('//form[@action="'.$action.'"]');
        $this->assertSame(1, $forms->length, 'Debe existir exactamente un formulario para '.$action);
        $form = $forms->item(0);
        $this->assertInstanceOf(\DOMElement::class, $form);

        return $form;
    }
}
