<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\BillingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BillingVisualAuditTest extends TestCase
{
    use RefreshDatabase;

    private array $charges = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedDatabase();
        $this->travelTo(CarbonImmutable::parse('2026-09-26 12:00', config('acerca.timezone')));
        $admin = User::factory()->superAdmin()->create(['name' => 'Administrador de prueba', 'email' => 'audit@example.test']);
        $this->actingAs($admin);
        $plan = Plan::create(['name' => 'Plan de prueba', 'slug' => 'audit-plan', 'price' => '649.00', 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $orgs = [];
        foreach (['Café Acerca', 'Barber Shop', 'Barbería Acerca', 'Emiliano'] as $i => $name) {
            $org = Organization::create(['name' => $name, 'slug' => 'audit-'.$i]);
            $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subMonth(), 'renews_at' => now()->addMonth(), 'amount' => '649.00', 'billing_interval' => 'monthly']);
            $orgs[] = $org;
        }
        $billing = app(BillingService::class);
        foreach ([['A', 0, '649.00', '2026-10-05', 'Mensualidad pendiente'], ['B', 1, '349.00', '2026-10-02', 'Mensualidad con abono'], ['C', 2, '349.00', '2026-09-20', 'Mensualidad vencida'], ['D', 3, '229.00', '2026-09-24', 'Mensualidad liquidada'], ['F', 0, '500.00', '2026-10-10', 'Servicio con dos abonos'], ['X', 2, '99.00', '2026-09-22', 'Cargo cancelado'], ['G', 3, '80.00', '2026-08-20', 'Servicio del mes anterior']] as [$key,$index,$amount,$due,$concept]) {
            $this->charges[$key] = $billing->charge($orgs[$index], ['amount' => $amount, 'due_date' => $due, 'concept' => $concept, 'subscription_id' => $orgs[$index]->currentSubscription->id]);
        }
        $this->charges['G']->forceFill(['created_at' => CarbonImmutable::parse('2026-08-15', config('acerca.timezone'))->utc()])->save();
        foreach ([['B', '150.00', '2026-09-26', 'transfer'], ['D', '229.00', '2026-09-24', 'card'], ['F', '100.00', '2026-09-10', 'cash'], ['F', '125.00', '2026-09-25', 'transfer'], ['G', '80.00', '2026-08-19', 'other']] as $i => [$key,$amount,$date,$method]) {
            $billing->pay($this->charges[$key], ['amount' => $amount, 'paid_at' => $date, 'payment_method' => $method, 'reference' => 'DEMO-'.($i + 1), 'concept' => $this->charges[$key]->concept, 'idempotency_key' => (string) Str::uuid()], $admin->id);
        }
        $billing->cancelCharge($this->charges['X']);
    }

    public function test_fixture_metrics_states_and_real_view(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->get('/admin/billing')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $metrics = $response->viewData('metrics');
        foreach (['income' => 60400, 'previous_income' => 8000, 'issued' => 207600, 'balance' => 147200, 'overdue' => 34900, 'pending_count' => 4] as $key => $expected) {
            $this->assertSame($expected, $metrics[$key], $key);
        }
        foreach (['A' => ['pending', 64900], 'B' => ['partial', 19900], 'C' => ['overdue', 34900], 'D' => ['paid', 0], 'F' => ['partial', 27500], 'X' => ['cancelled', 0]] as $key => [$state,$balance]) {
            $charge = $response->viewData('charges')->firstWhere('id', $this->charges[$key]->id);
            $this->assertSame($state, $charge->displayStatus());
            $this->assertSame($balance, $charge->balanceCents());
        }
        $this->assertSame(2, $this->charges['F']->payments()->count());
        $response->assertSee('Cargos · 7')->assertSee('Pagos recibidos · 5')->assertSee('$1,472.00')->assertSee('Vencido hace 6 días');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        // Charges now include the separate Condonado column; income remains independent.
        $response->assertSee('Condonado');
        foreach (['billing-charges' => [8, 7, 'client-charges'], 'billing-payments' => [6, 5, 'client-payments']] as $class => [$columns, $rows, $anchor]) {
            $table = '//table[contains(@class,"'.$class.'")]';
            $this->assertSame($columns, $xpath->query($table.'/thead/tr/th[@scope="col"]')->length);
            $this->assertSame($rows, $xpath->query($table.'/tbody/tr')->length);
            $this->assertSame($rows, $xpath->query($table.'//a[contains(@href,"section=billing#'.$anchor.'")][@class="billing-row-link"]')->length);
            $this->assertSame(0, $xpath->query($table.'//button')->length);
        }
        $this->assertSame(0, $xpath->query('//div[contains(@class,"ops-clients")]')->length);
        $this->assertDoesNotMatchRegularExpression('/<details[^>]*\bopen\b/', $response->getContent());
        fwrite(STDERR, "\nBILLING_AUDIT_QUERIES fixture=$queries\n");
        if ($directory = getenv('BILLING_VISUAL_EXPORT')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0700, true);
            }
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath = new \DOMXPath($dom);
            foreach (iterator_to_array($xpath->query('//script')) as $node) {
                $node->parentNode->removeChild($node);
            }
            foreach ($xpath->query('//a') as $node) {
                $node->removeAttribute('href');
                $node->setAttribute('aria-disabled', 'true');
            }
            foreach ($xpath->query('//form') as $node) {
                $node->removeAttribute('action');
                $node->setAttribute('onsubmit', 'return false');
            }
            foreach ($xpath->query('//button') as $node) {
                $node->setAttribute('disabled', 'disabled');
            }
            foreach ($xpath->query('//input[@type="hidden"]') as $node) {
                $node->removeAttribute('value');
            }
            $banner = $dom->createElement('div', 'FIXTURE VISUAL AISLADO · 26/09/2026 · Datos ficticios. Filtros y navegación sólo visuales; sin conexión a acerca_dev.');
            $banner->setAttribute('style', 'padding:14px;background:#fff2d9;color:#643b00;font-weight:bold;margin-bottom:18px');
            $main = $dom->getElementById('main-content');
            $main->insertBefore($banner, $main->firstChild);
            file_put_contents($directory.'/billing.html', str_replace('http://localhost/assets/', '/assets/', $dom->saveHTML()));
            file_put_contents($directory.'/metrics.json', json_encode(['metrics' => $metrics, 'queries' => $queries], JSON_PRETTY_PRINT));
        }
    }

    public function test_filters_have_distinct_date_sources_and_metrics_stay_global(): void
    {
        $this->get('/admin/billing?status=partial')->assertOk()->assertViewHas('charges', fn ($rows) => $rows->total() === 2)->assertViewHas('payments', fn ($rows) => $rows->total() === 5);
        $response = $this->get('/admin/billing?from=2026-09-26&to=2026-09-26')->assertOk();
        $this->assertSame(0, $response->viewData('charges')->total());
        $this->assertSame(1, $response->viewData('payments')->total());
        $this->assertSame(60400, $response->viewData('metrics')['income']);
        $this->charges['B']->update(['due_date' => '2026-09-20']);
        $response = $this->get('/admin/billing?status=partial')->assertOk();
        $this->assertSame('overdue', $response->viewData('charges')->firstWhere('id', $this->charges['B']->id)->displayStatus());
    }

    public function test_tabs_show_applicable_filters_and_keep_currency_context(): void
    {
        foreach (['charges', 'payments'] as $tab) {
            $response = $this->get('/admin/billing?tab='.$tab.'&status=partial&balance=outstanding')->assertOk();
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath = new \DOMXPath($dom);
            $this->assertSame(6, $xpath->query('//div[contains(@class,"billing-stats")]/div[contains(@class,"stat-card")]')->length);
            $this->assertSame(1, $xpath->query('//section[@aria-labelledby="billing-'.$tab.'-title"][not(@hidden)]')->length);
            $this->assertSame($tab === 'charges' ? 1 : 0, $xpath->query('//select[@name="status"]')->length);
            $this->assertSame(1, $xpath->query('//select[@name="organization_id"]')->length);
            $this->assertSame(2, $xpath->query('//input[@type="date"]')->length);
            foreach ($xpath->query('//div[contains(@class,"billing-stats")]//strong') as $value) {
                $this->assertStringNotContainsString('MXN', $value->textContent);
            }
            $response->assertSee('Importes en MXN')->assertSee('Resumen global de cobranza.')->assertSee('$199.00 MXN')->assertDontSee('meses en Ciudad de México');
        }
        $default = $this->get('/admin/billing')->assertOk();
        @$dom->loadHTML($default->getContent());
        $this->assertSame(1, (new \DOMXPath($dom))->query('//section[@aria-labelledby="billing-payments-title"][@hidden]')->length);
        $this->get('/admin/billing?tab=payments&status=partial')->assertOk()->assertSee('data-filter-active="false"', false);
        $this->get('/admin/billing?tab=payments&from=2026-09-01')->assertOk()->assertSee('data-filter-active="true"', false);
    }

    public function test_query_count_and_independent_server_pagination(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/admin/billing')->assertOk();
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        foreach (range(1, 25) as $i) {
            $charge = Charge::create(['organization_id' => $this->charges['A']->organization_id, 'amount' => '10.00', 'due_date' => '2026-10-01', 'concept' => 'Volumen '.$i]);
            $charge->payments()->create(['organization_id' => $charge->organization_id, 'amount' => '5.00', 'paid_at' => now(), 'concept' => 'Abono '.$i, 'idempotency_key' => (string) Str::uuid()]);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->get('/admin/billing?balance=outstanding');
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertOk()->assertViewHas('charges', fn ($rows) => $rows->count() === 20 && str_contains($rows->nextPageUrl(), 'balance=outstanding'))
            ->assertViewHas('payments', fn ($rows) => $rows->count() === 20 && str_contains($rows->nextPageUrl(), 'payments_page=2'));
        $this->assertSame($small, $large);
        $this->get('/admin/billing?balance=outstanding&charges_page=2&payments_page=2')->assertOk()
            ->assertViewHas('charges', fn ($rows) => $rows->currentPage() === 2 && $rows->count() === 9 && str_contains($rows->previousPageUrl(), 'payments_page=2'))
            ->assertViewHas('payments', fn ($rows) => $rows->currentPage() === 2 && $rows->count() === 10 && str_contains($rows->previousPageUrl(), 'page=2'));
        fwrite(STDERR, "\nBILLING_AUDIT_QUERIES small=$small paginated=$large\n");
    }

    public function test_compact_empty_results_and_internal_permissions(): void
    {
        $this->get('/admin/billing?from=2028-01-01&to=2028-01-31')->assertOk()
            ->assertSee('Cargos · 0')->assertSee('Pagos recibidos · 0')->assertSee('Sin cargos con estos filtros.')
            ->assertSee('Sin pagos en este periodo.')->assertDontSee('<table', false);
        $this->get(route('admin.organizations.show', [$this->charges['A']->organization_id, 'section' => 'billing']))->assertOk()->assertViewHas('section', 'billing');
        $this->actingAs(User::factory()->create());
        $this->get('/admin/billing')->assertForbidden();
    }
}
