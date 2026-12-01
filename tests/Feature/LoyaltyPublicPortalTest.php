<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyOperations;
use App\Services\LoyaltyProgramConfiguration;
use App\Services\SmartLinkQrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

class LoyaltyPublicPortalTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\CreatesHistoricalPendingReward;

    private Organization $org;
    private Organization $other;
    private LoyaltyCustomer $customer;
    private LoyaltyCustomer $foreign;
    private LoyaltyProgram $program;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $plan = Plan::create(['name' => 'Plan ficticio', 'slug' => 'portal', 'price' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
        $this->org = Organization::create(['name' => 'Café ficticio', 'slug' => 'public-a', 'email' => 'privado@example.test', 'notes' => 'NOTA INTERNA SECRETA']);
        $this->other = Organization::create(['name' => 'Negocio ajeno', 'slug' => 'public-b']);
        foreach ([$this->org, $this->other] as $org) {
            $subscription = $org->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subDay(),
                'renews_at' => now()->addMonth(), 'amount' => 99, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'billing_mode' => 'manual']);
            $subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => ['active_customers' => 500]]);
            $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        }
        $this->admin = User::factory()->create(['name' => 'USUARIO INTERNO SECRETO']);
        $this->org->users()->attach($this->admin, ['role' => 'organization_admin', 'is_active' => true]);
        $this->customer = LoyaltyCustomer::create(['organization_id' => $this->org->id, 'name' => 'Ana ficticia', 'phone_normalized' => '0000000001']);
        $this->foreign = LoyaltyCustomer::create(['organization_id' => $this->other->id, 'name' => 'Persona ajena', 'phone_normalized' => '0000000001']);
        $this->program = app(LoyaltyProgramConfiguration::class)->save($this->org, ['name' => 'Programa original', 'primary_color' => '#7C3AED',
            'visits_required' => 3, 'milestones' => [['position' => 2, 'description' => 'Bebida ficticia'], ['position' => 3, 'description' => 'Premio final ficticio']]]);
    }

    private function enable(): string
    {
        $this->actingAs($this->admin)->post('/admin/loyalty/customers/'.$this->customer->id.'/public-link', ['action' => 'enable'])->assertRedirect()->assertSessionHasNoErrors();

        return $this->customer->fresh()->public_token;
    }

    private function url(string $token): string
    {
        return route('loyalty.public', ['token' => $token]);
    }

    private function visit()
    {
        $last = $this->customer->cards()->with('visits')->get()->flatMap->visits->whereNull('voided_at')->sortByDesc('id')->first();

        return app(LoyaltyOperations::class)->visit($this->org->id, $this->customer->id, $this->admin->id, (string) Str::uuid(), $last?->id);
    }

    public function test_valid_link_is_guest_read_only_private_and_starts_without_visits(): void
    {
        $token = $this->enable();
        Auth::logout();
        $response = $this->get($this->url($token))->assertOk()->assertSee('Café ficticio')->assertSee('Ana ficticia')->assertSee('0 / 3')->assertSee('Tu tarjeta está lista');
        foreach (['0000000001', 'privado@example.test', 'NOTA INTERNA SECRETA', 'USUARIO INTERNO SECRETO', 'admin-sidebar', 'href="http://localhost/admin/', 'Registrar visita', 'recorded_by', 'loyalty_customer_id', 'name="phone"', '<form'] as $private) {
            $response->assertDontSee($private, false);
        }
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertArrayNotHasKey('public_token', $this->customer->fresh()->toArray());
        $this->assertSame(0, $this->customer->cards()->count());
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) file_put_contents($directory.'/public-empty.html', str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $response->getContent()));
    }

    public function test_tokens_are_random_stable_revocable_and_old_links_fail_after_regeneration(): void
    {
        $first = $this->enable();
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first);
        $this->assertSame($first, $this->enable());
        $this->post('/admin/loyalty/customers/'.$this->customer->id.'/public-link', ['action' => 'regenerate'])->assertSessionHasNoErrors();
        $second = $this->customer->fresh()->public_token;
        $this->assertNotSame($first, $second);
        $this->get($this->url($first))->assertNotFound()->assertDontSee('Ana ficticia');
        $this->get($this->url($second))->assertOk();
        $this->post('/admin/loyalty/customers/'.$this->customer->id.'/public-link', ['action' => 'disable'])->assertSessionHasNoErrors();
        $this->assertNull($this->customer->fresh()->public_token);
        $this->get($this->url($second))->assertNotFound()->assertSee('Enlace no disponible')->assertDontSee('Café ficticio');
        $this->assertNotSame($second, $this->enable());
    }

    public function test_invalid_and_unavailable_links_have_the_same_generic_response(): void
    {
        $token = $this->enable();
        $unknown = $this->get($this->url(bin2hex(random_bytes(32))))->assertNotFound()->getContent();
        foreach (['1', '0000000001', str_repeat('z', 64)] as $invalid) $this->assertSame($unknown, $this->get('/fidelizacion/'.$invalid)->assertNotFound()->getContent());
        $this->customer->update(['is_active' => false]);
        $this->assertSame($unknown, $this->get($this->url($token))->assertNotFound()->getContent());
    }

    public static function unavailableServices(): array
    {
        return [['inactive-org'], ['suspended'], ['expired'], ['uncontracted'], ['unconfirmed'], ['missing-program']];
    }

    #[DataProvider('unavailableServices')]
    public function test_unavailable_business_never_exposes_consumer_data(string $state): void
    {
        $token = $this->enable();
        $subscription = $this->org->currentSubscription;
        if ($state === 'missing-program') $this->program->milestones()->delete();
        match ($state) {
            'inactive-org' => $this->org->update(['is_active' => false]),
            'suspended', 'expired' => $subscription->update(['status' => $state]),
            'uncontracted' => $subscription->solutions()->delete(),
            'unconfirmed' => $subscription->forceFill(['commercial_terms_confirmed_at' => null])->save(),
            'missing-program' => $this->program->delete(),
        };
        $this->get($this->url($token))->assertNotFound()->assertSee('Enlace no disponible')->assertDontSee('Ana ficticia')->assertDontSee('Café ficticio')->assertDontSee('0000000001');
    }

    public function test_token_owns_the_scope_and_admin_link_operations_cannot_cross_tenants(): void
    {
        $token = $this->enable();
        $this->get($this->url($token).'?organization_id='.$this->other->id.'&customer_id='.$this->foreign->id)->assertOk()->assertSee('Ana ficticia')->assertDontSee('Persona ajena')->assertDontSee('Negocio ajeno');
        $this->post('/admin/loyalty/customers/'.$this->foreign->id.'/public-link', ['action' => 'enable'])->assertNotFound();
        $this->get('/admin/loyalty/customers/'.$this->foreign->id.'/qr')->assertNotFound();
        $this->post('/admin/loyalty/customers/'.$this->customer->id.'/public-link?organization_id='.$this->other->id, ['action' => 'disable'])->assertForbidden();
        $this->assertSame($token, $this->customer->fresh()->public_token);
        $this->assertNull($this->foreign->fresh()->public_token);
    }

    public function test_only_administrators_can_manage_links_and_guests_cannot_execute_operations(): void
    {
        $token = $this->enable();
        foreach (['organization_editor', 'organization_viewer'] as $role) {
            $this->org->users()->updateExistingPivot($this->admin->id, ['role' => $role]);
            $this->post('/admin/loyalty/customers/'.$this->customer->id.'/public-link', ['action' => 'disable'])->assertForbidden();
            $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertOk()->assertSee('Copiar enlace')->assertDontSee('Regenerar enlace');
        }
        Auth::logout();
        $this->post($this->url($token), ['action' => 'disable'])->assertStatus(405);
        $this->post('/admin/loyalty/customers/'.$this->customer->id.'/visits', ['idempotency_key' => (string) Str::uuid()])->assertRedirect('/login');
        $this->post('/admin/loyalty/customers/'.$this->customer->id.'/public-link', ['action' => 'regenerate'])->assertRedirect('/login');
        $this->assertSame(0, DB::table('loyalty_visits')->count());
        $this->assertSame($token, $this->customer->fresh()->public_token);
    }

    public function test_current_cycle_and_historical_rewards_survive_publication_void_and_transition(): void
    {
        $token = $this->enable();
        $this->visit(); $second = $this->visit();
        $this->historicalPending($second->reward);
        $this->get($this->url($token))->assertOk()->assertSee('2 / 3')->assertSee('Pendiente de canje')->assertSee('Te falta 1 visita');
        app(LoyaltyProgramConfiguration::class)->save($this->org, ['name' => 'Programa nuevo', 'primary_color' => '#0284C7', 'visits_required' => 4,
            'milestones' => [['position' => 4, 'description' => 'Premio nuevo']]]);
        app(LoyaltyOperations::class)->redeem($this->org->id, $this->customer->id, $second->reward->id, $this->admin->id, (string) Str::uuid());
        $third = $this->visit();
        $this->historicalPending($third->reward);
        $completed = $this->get($this->url($token))->assertOk()->assertSee('Programa original')->assertSee('3 / 3')->assertSee('¡Tarjeta completada!')->assertSee('Bebida ficticia')->assertSee('Aplicada')->assertSee('Pendiente de canje');
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) file_put_contents($directory.'/public-completed.html', str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $completed->getContent()));
        $snapshot = $third->card->scheme_snapshot;
        app(LoyaltyOperations::class)->void($this->org->id, $this->customer->id, $third->id, $this->admin->id, 'Corrección ficticia');
        $this->get($this->url($token))->assertSee('2 / 3')->assertSee('Programa original');
        $this->assertSame($snapshot, $third->card->fresh()->scheme_snapshot);
        $this->visit(); $this->visit();
        $response = $this->get($this->url($token))->assertOk()->assertSee('Programa nuevo')->assertSee('Ciclo 2')->assertSee('1 / 4')->assertSee('Premio nuevo')->assertSee('Bebida ficticia')->assertSee('Premio final ficticio')->assertSee('Aplicada');
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) file_put_contents($directory.'/public-history.html', str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $response->getContent()));
    }

    public function test_admin_modal_has_real_qr_for_the_public_url(): void
    {
        $token = $this->enable();
        $url = $this->url($token);
        $response = $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertOk()->assertSee($url)->assertSee('Copiar enlace')->assertSee('Compartir tarjeta y QR')->assertSee('Regenerar enlace');
        $qr = $this->get('/admin/loyalty/customers/'.$this->customer->id.'/qr')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($qr->getContent(), 0, 8));
        $this->assertSame(app(SmartLinkQrService::class)->png($url), $qr->getContent());
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            file_put_contents($directory.'/portal-qr.png', $qr->getContent());
            file_put_contents($directory.'/portal-url.txt', $url);
            $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', VisualPageExporter::render($response->getContent(), []));
            $dom = new \DOMDocument; @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
            $xpath = new \DOMXPath($dom);
            foreach ($xpath->query('//button[@data-loyalty-copy]|//button[@data-loyalty-native-share]|//button[@data-dialog-cancel]') as $button) $button->removeAttribute('disabled');
            foreach ($xpath->query('//img[contains(@class,"loyalty-share-qr")]') as $image) $image->setAttribute('src', '/portal-qr.png');
            $script = $dom->createElement('script'); $script->setAttribute('src', 'http://localhost/acerca/site/public/assets/admin/loyalty.js'); $script->setAttribute('defer', 'defer');
            $dom->getElementsByTagName('body')->item(0)->appendChild($script);
            file_put_contents($directory.'/admin-share.html', $dom->saveHTML());
        }
    }

    public function test_celebration_candidates_are_real_pending_rewards_without_private_identifiers(): void
    {
        $token = $this->enable();
        $empty = $this->get($this->url($token))->assertOk();
        $this->assertSame([], $empty->viewData('page')['celebration']['events']);
        $empty->assertDontSee('data-open-rewards', false);
        $this->exportCelebration('loyalty-before', $empty->getContent());
        $this->visit();
        $earned = $this->visit();
        $this->historicalPending($earned->reward);
        $response = $this->get($this->url($token))->assertOk()->assertDontSee($token, false);
        $event = $response->viewData('page')['celebration']['events'];
        $this->assertCount(1, $event);
        $this->assertSame('Bebida ficticia', $event[0]['description']);
        $response->assertSee('Ver mis recompensas')->assertSee('aria-labelledby="public-reward-title"', false);
        $this->assertSame($event, $this->get($this->url($token))->viewData('page')['celebration']['events']);
        $this->exportCelebration('loyalty-earned', $response->getContent());
        app(LoyaltyOperations::class)->redeem($this->org->id, $this->customer->id, $earned->reward->id, $this->admin->id, (string) Str::uuid());
        $redeemed = $this->get($this->url($token))->assertSee('Aplicada');
        $this->assertSame([], $redeemed->viewData('page')['celebration']['events']);
        $this->exportCelebration('loyalty-redeemed', $redeemed->getContent());
        $last = $this->visit();
        $this->historicalPending($last->reward);
        $this->assertCount(1, $this->get($this->url($token))->viewData('page')['celebration']['events']);
        app(LoyaltyOperations::class)->void($this->org->id, $this->customer->id, $last->id, $this->admin->id, 'Corrección ficticia');
        $this->assertSame([], $this->get($this->url($token))->viewData('page')['celebration']['events']);
        $replacement = $this->visit(); $this->historicalPending($replacement->reward); $this->visit();
        // Available historical rewards continue to celebrate after the next cycle starts.
        $next = $this->get($this->url($token))->assertSee('Pendiente de canje')->assertSee('Ciclo 2');
        $this->assertCount(1, $next->viewData('page')['celebration']['events']);
    }

    private function exportCelebration(string $name, string $html): void
    {
        if ($directory = getenv('PILOT_UX_PREVIEW')) {
            file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $html));
        }
    }

    public function test_duplicate_public_tokens_are_rejected_by_database(): void
    {
        $token = $this->enable();
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $this->foreign->forceFill(['public_token' => $token])->save();
    }

    public function test_disabled_link_has_no_qr_and_new_customers_have_no_public_token(): void
    {
        $this->assertNull($this->customer->public_token);
        $this->actingAs($this->admin)->get('/admin/loyalty/customers/'.$this->customer->id.'/qr')->assertNotFound();
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Generar enlace')->assertDontSee('Copiar enlace');
        Auth::logout();
        $this->get('/admin/loyalty/customers/'.$this->customer->id.'/qr')->assertRedirect('/login');
    }

    public function test_unknown_tokens_are_rate_limited(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.91']);
        for ($i = 0; $i < 60; $i++) $this->get('/fidelizacion/no-existe')->assertNotFound();
        $this->get('/fidelizacion/no-existe')->assertStatus(429);
    }

    public function test_public_token_migration_is_reversible_without_losing_customers(): void
    {
        $migration = require database_path('migrations/2026_10_10_000006_add_loyalty_public_token.php');
        $migration->down(); $migration->up();
        $this->assertSame(2, LoyaltyCustomer::count());
        $this->assertNull($this->customer->fresh()->public_token);
    }
}
