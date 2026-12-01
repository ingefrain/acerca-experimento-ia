<?php

namespace Tests\Feature;

use App\Models\{Organization, User};
use App\Services\{CommercialCatalogInitializer, FreeTrial};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClientTrialOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function fields(): array
    {
        return ['trial_offer_plan_id' => \App\Models\Plan::where('slug', 'agenda')->value('id'), 'organization' => ['name' => 'Nuevo piloto', 'is_active' => true],
            'branch' => ['enabled' => false],
            'user' => ['name' => 'Cliente ficticio', 'email' => 'trial-onboarding@example.test', 'is_active' => true]];
    }

    public function test_server_dates_cross_month_and_year_without_charges_or_payments(): void
    {
        if ($schema = getenv('ACERCA_TRIAL_REGRESSION_SCHEMA')) {
            $this->assertSame('acerca_loyalty_dev', DB::connection()->getDatabaseName());
            $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS name')->name);
        } else {
            $this->assertIsolatedDatabase();
        }
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(false, true);
        $executive = User::factory()->create(['internal_role' => 'commercial_executive']);
        $this->actingAs($executive);
        foreach (['2026-01-31 23:40:12', '2026-12-20 09:15:32'] as $i => $date) {
            $start = CarbonImmutable::parse($date, config('acerca.timezone'));
            $this->travelTo($start);
            $fields = $this->fields();
            $fields['organization']['name'] .= $i;
            $fields['user']['email'] = "trial-$i@example.test";
            // Stale or manipulated browser dates and payment fields must not control the ordinary alta.
            $fields['subscription'] = ['starts_at' => '2035-01-01', 'renews_at' => '2040-01-01', 'plan_id' => 999];
            $fields['charge'] = ['enabled' => true, 'amount' => 999];
            $this->post(route('admin.clients.store'), $fields)->assertRedirect()->assertSessionHasNoErrors()
                ->assertSessionHas('status', fn ($text) => str_contains($text, $start->addDays(30)->format('d/m/Y H:i')));
            $org = Organization::where('name', $fields['organization']['name'])->sole();
            $trial = $org->currentSubscription;
            $this->assertTrue($trial->is_free_trial);
            $this->assertTrue($trial->starts_at->equalTo($start));
            $this->assertTrue($trial->trial_ends_at->equalTo($start->addDays(30)));
            $this->assertSame('0.00', $trial->amount);
            $this->assertSame($executive->id, $org->created_by);
            $this->assertSame($executive->id, $org->acquired_by);
            $this->assertSame(1, $org->subscriptions()->count());
        }
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_executive_has_no_special_alta_and_cannot_request_it(): void
    {
        app(CommercialCatalogInitializer::class)->initialize();
        app(CommercialCatalogInitializer::class)->initializeOffers(false, true);
        $this->actingAs(User::factory()->create(['internal_role' => 'commercial_executive']));
        $response = $this->get(route('admin.clients.create'))->assertOk()->assertSee('No es necesario registrar un pago ahora')
            ->assertDontSee('name="subscription[renews_at]"', false)
            ->assertDontSee('name="charge[enabled]"', false)->assertDontSee('Alta administrativa especial');
        if ($directory = getenv('ACERCA_ONBOARDING_PREVIEW')) {
            if (! is_dir($directory)) mkdir($directory, 0777, true);
            $html = \Tests\Fixtures\VisualPageExporter::render($response->getContent(), []);
            file_put_contents($directory.'/executive.html', str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html));
        }
        $this->post(route('admin.clients.store'), $this->fields() + ['onboarding_mode' => 'administrative'])
            ->assertSessionHasErrors('onboarding_mode');
        $this->assertDatabaseCount('organizations', 0);
    }
}
