<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\OnboardingProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ClientsTableTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_table_has_collapsed_filters_semantic_links_and_compact_progress(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->contractSolutions(['menu', 'appointments']);
        $response = $this->get('/admin/clients');
        $response->assertOk()->assertSee('2 clientes encontrados')->assertDontSee('Clientes y seguimiento')
            ->assertSee('Mostrando 1–2 de 2 clientes')->assertSee('Sin seguimiento')->assertSee('Al corriente');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//table[@class="clients-table"]')->length);
        $this->assertSame(7, $xpath->query('//table[@class="clients-table"]/thead/tr/th[@scope="col"]')->length);
        $this->assertSame(2, $xpath->query('//table[@class="clients-table"]/tbody/tr')->length);
        $this->assertSame(0, $xpath->query('//details[@class="clients-filters"]/@open')->length);
        $this->assertSame(2, $xpath->query('//progress[@max="100"]')->length);
        $this->assertSame(2, $xpath->query('//a[@class="clients-name"][@href]')->length);
        $this->assertSame(0, $xpath->query('//a[@class="clients-view"][@href]')->length);
        $this->assertSame(2, $xpath->query('//nav[@aria-label="Herramientas de clientes"]/a')->length);
        $response->assertSee('Seguimientos')->assertDontSee('> Activaciones', false)->assertDontSee('>Acción</th>', false);
        $this->get('/admin/clients?q=Negocio&status=active&sort=name')->assertOk()->assertSee('Filtros aplicados')->assertSee('value="Negocio"', false);
    }

    public function test_batch_progress_matches_existing_detail_rules_without_queries_per_row(): void
    {
        $this->ra['staff']->workingHours()->create(['organization_id' => $this->a->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
        $this->contractSolutions(['reviews', 'smart-links', 'microsite', 'menu', 'appointments', 'leads']);
        $this->contractSolutions(['appointments'], $this->b);
        $service = app(OnboardingProgressService::class);
        $expected = [];
        foreach ([$this->a, $this->b] as $org) {
            $expected[$org->id] = $service->forOrganization($org->fresh());
        }
        $batch = $service->forOrganizations(Organization::whereKey([$this->a->id, $this->b->id])->get());
        $this->assertSame($expected, $batch);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/clients')->assertViewHas('progress', $batch);
    }

    public function test_empty_result_does_not_render_a_table(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/clients?q=no-coincide')->assertOk()->assertSee('0 clientes encontrados')
            ->assertSee('No hay clientes con estos filtros')->assertDontSee('<table', false);
    }

    public function test_progress_presentation_uses_thresholds_and_effective_status_without_new_states(): void
    {
        foreach ([[20, 'active', 'low'], [30, 'trial', 'low'], [31, 'active', 'medium'], [69, 'past_due', 'medium'], [70, 'active', 'high'], [99, 'trial', 'high'], [20, 'cancelled', 'muted'], [20, 'expired', 'muted'], [20, 'missing', 'muted'], [20, 'suspended', 'muted']] as [$percent, $status, $tone]) {
            $html = view('components.admin.client-progress', ['setup' => ['percent' => $percent], 'status' => $status, 'enabled' => true, 'name' => 'Prueba'])->render();
            $this->assertStringContainsString('clients-setup-'.$tone, $html);
            $this->assertStringContainsString($percent.'%', $html);
            $this->assertSame($tone !== 'muted', str_contains($html, '<progress'));
        }
        $html = view('components.admin.client-progress', ['setup' => ['percent' => 100], 'status' => 'active', 'enabled' => true, 'name' => 'Prueba'])->render();
        $this->assertStringContainsString('Listo', $html);
        $this->assertStringNotContainsString('<progress', $html);
        $this->assertStringNotContainsString('100%', $html);
    }

    public function test_query_count_is_bounded_and_pagination_preserves_querystring(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->contractSolutions(['appointments', 'menu', 'microsite', 'reviews', 'smart-links', 'leads']);
        $this->contractSolutions(['appointments', 'menu', 'microsite', 'reviews', 'smart-links', 'leads'], $this->b);
        DB::enableQueryLog();
        $this->get('/admin/clients')->assertOk();
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        foreach (range(1, 98) as $i) {
            $org = Organization::create(['name' => sprintf('Cliente %03d', $i), 'slug' => 'cliente-'.$i]);
            $org->subscriptions()->create(['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => now()->subDay(), 'amount' => '100.00', 'billing_interval' => 'monthly']);
            $this->resources($org, 'CL'.$i);
            $this->contractSolutions(['appointments', 'menu', 'microsite', 'reviews', 'smart-links', 'leads'], $org);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->get('/admin/clients?status=active&sort=name');
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertOk()->assertViewHas('organizations', fn ($rows) => $rows->total() === 100 && $rows->count() === 20
            && str_contains($rows->nextPageUrl(), 'status=active') && str_contains($rows->nextPageUrl(), 'sort=name'));
        $this->assertLessThanOrEqual($small + 3, $large);
        $response->assertSee('Página siguiente')->assertDontSee('pagination.previous')->assertDontSee('Showing');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//div[@class="admin-pagination"]//svg')->length);
        $this->assertSame(1, $xpath->query('//nav[@aria-label="Paginación de clientes"]//span[@aria-disabled="true"][@aria-label="Página anterior"]')->length);
        fwrite(STDERR, "\nCLIENT_QUERY_COUNTS small=$small page20_total100=$large\n");
        $last = $this->get('/admin/clients?status=active&sort=name&page=5')->assertOk()->assertViewHas('organizations', fn ($rows) => $rows->count() === 20 && $rows->currentPage() === 5);
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$last->getContent());
        $this->assertSame(1, (new \DOMXPath($dom))->query('//nav[@aria-label="Paginación de clientes"]//span[@aria-disabled="true"][@aria-label="Página siguiente"]')->length);
    }
}
