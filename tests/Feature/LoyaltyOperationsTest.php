<?php

namespace Tests\Feature;

use App\Models\CommercialSolution;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\CommercialCapabilities;
use App\Services\LoyaltyOperations;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

class LoyaltyOperationsTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\CreatesHistoricalPendingReward;

    private Organization $organization;

    private LoyaltyCustomer $customer;

    private LoyaltyProgram $program;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::create(['name' => 'Negocio', 'slug' => 'negocio']);
        $plan = Plan::create(['name' => 'Fidelización', 'slug' => 'loyalty', 'price' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly', 'is_active' => true]);
        $solution = CommercialSolution::create(['slug' => 'loyalty'] + CommercialCapabilities::CATALOG['loyalty']);
        $subscription = $this->organization->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'starts_at' => now()->subDay(), 'renews_at' => now()->addMonth(), 'amount' => 100, 'currency' => 'MXN', 'billing_interval' => 'monthly']);
        $subscription->solutions()->create(['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name, 'limits' => []]);
        $subscription->forceFill(['commercial_terms_confirmed_at' => now()])->save();
        $this->user = User::factory()->create();
        $this->organization->users()->attach($this->user, ['role' => 'organization_admin', 'is_active' => true]);
        $this->actingAs($this->user);
        $this->customer = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Ana', 'phone_normalized' => '3312345678']);
        $this->program = LoyaltyProgram::create(['organization_id' => $this->organization->id, 'name' => 'Clientes frecuentes', 'primary_color' => '#7C3AED', 'visits_required' => 2]);
        $this->program->milestones()->create(['organization_id' => $this->organization->id, 'position' => 2, 'description' => 'Servicio gratuito']);
    }

    private function visit(?string $key = null, ?int $customerId = null)
    {
        // Existing workflow scenarios explicitly confirm successive visits; separate tests cover the warning.
        $recent = LoyaltyVisit::whereHas('card', fn ($query) => $query->where('loyalty_customer_id', $customerId ?? $this->customer->id))
            ->whereNull('voided_at')->orderByDesc('id')->first();

        return $this->post('/admin/loyalty/customers/'.($customerId ?? $this->customer->id).'/visits', ['idempotency_key' => $key ?? (string) Str::uuid(), 'confirmed_visit_id' => $recent?->id]);
    }

    private function redeem(LoyaltyReward $reward, ?string $key = null)
    {
        return $this->post('/admin/loyalty/customers/'.$this->customer->id.'/rewards/'.$reward->id.'/redeem', ['idempotency_key' => $key ?? (string) Str::uuid()]);
    }

    private function voidVisit(LoyaltyVisit $visit, string $reason = 'Registro por error')
    {
        return $this->post('/admin/loyalty/customers/'.$this->customer->id.'/visits/'.$visit->id.'/void', ['void_reason' => $reason]);
    }

    public function test_scheme_publication_freezes_started_cycles_and_applies_to_new_cycles(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $firstCard = LoyaltyCard::firstOrFail();
        $fields = ['name' => 'Nueva promoción', 'visits_required' => 3, 'milestones' => [['position' => 3, 'description' => 'Premio nuevo']]];
        $this->put('/admin/loyalty/configuration', $fields)->assertSessionHasNoErrors();
        $this->assertSame(2, $this->program->fresh()->scheme_version);
        $this->put('/admin/loyalty/configuration', $fields)->assertSessionHasNoErrors();
        $this->assertSame(2, $this->program->fresh()->scheme_version, 'Un guardado sin cambios no publica otra versión.');
        $this->visit()->assertSessionHasNoErrors();
        $oldReward = $this->historicalPending(LoyaltyReward::firstOrFail());
        $this->assertSame('Servicio gratuito', $oldReward->description_snapshot);
        $completedVisit = LoyaltyVisit::latest('id')->firstOrFail();
        $this->voidVisit($completedVisit)->assertSessionHasNoErrors();
        $this->assertSame(1, $firstCard->fresh()->visits_count);
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame(2, $firstCard->fresh()->visits_required);
        $this->assertSame(1, $firstCard->fresh()->scheme_version);
        $this->visit()->assertSessionHasNoErrors();
        $newCard = LoyaltyCard::latest('cycle')->firstOrFail();
        $this->assertSame(3, $newCard->visits_required);
        $this->assertSame(2, $newCard->scheme_version);
        $this->visit()->assertSessionHasNoErrors();
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame('Premio nuevo', $newCard->rewards()->firstOrFail()->description_snapshot);
        $newCustomer = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Nueva', 'phone_normalized' => '3312345679']);
        $this->visit(customerId: $newCustomer->id)->assertSessionHasNoErrors();
        $this->assertSame(2, $newCustomer->cards()->firstOrFail()->scheme_version);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertOk()->assertSee('Nueva promoción')->assertSee('Servicio gratuito');
    }

    public function test_registered_customer_without_visits_starts_with_current_scheme(): void
    {
        $waiting = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Ficticio en espera', 'phone_normalized' => '0000000091']);
        $this->get('/admin/loyalty/customers/'.$waiting->id)->assertOk();
        $this->assertSame(0, $waiting->cards()->count());
        $this->visit()->assertSessionHasNoErrors();
        $this->put('/admin/loyalty/configuration', ['name' => 'Vigente', 'visits_required' => 3,
            'milestones' => [['position' => 3, 'description' => 'Premio vigente']]])->assertSessionHasNoErrors();
        $this->visit(customerId: $waiting->id)->assertSessionHasNoErrors();
        $card = $waiting->cards()->firstOrFail();
        $this->assertSame(2, $card->scheme_version);
        $this->assertSame(3, $card->visits_required);
        $this->assertSame('Premio vigente', $card->scheme_snapshot['milestones'][0]['description']);
    }

    public function test_pending_historical_reward_can_be_redeemed_after_scheme_publication(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $this->visit()->assertSessionHasNoErrors();
        $reward = $this->historicalPending(LoyaltyReward::firstOrFail());
        $snapshot = $reward->card->scheme_snapshot;
        $this->put('/admin/loyalty/configuration', ['name' => 'Nueva oferta', 'visits_required' => 3,
            'milestones' => [['position' => 3, 'description' => 'Otro premio']]])->assertSessionHasNoErrors();
        $this->redeem($reward)->assertSessionHasNoErrors();
        $this->assertNotNull($reward->fresh()->redeemed_at);
        $this->assertSame('Servicio gratuito', $reward->fresh()->description_snapshot);
        $this->assertSame($snapshot, $reward->card->fresh()->scheme_snapshot);
        $this->assertSame(1, $reward->card->fresh()->scheme_version);
    }

    public function test_reused_milestone_position_does_not_change_reward_for_started_card(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $id = $this->program->milestones()->firstOrFail()->id;
        $this->put('/admin/loyalty/configuration', ['name' => 'Otra promoción', 'visits_required' => 2, 'milestones' => [['position' => 2, 'description' => 'Otro premio']]])->assertSessionHasNoErrors();
        $this->assertSame($id, $this->program->milestones()->firstOrFail()->id);
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame('Servicio gratuito', LoyaltyReward::firstOrFail()->description_snapshot);
        $this->assertSame('Otro premio', $this->program->milestones()->firstOrFail()->description);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Servicio gratuito')->assertSee('Otro premio');
    }

    public function test_started_scheme_snapshot_cannot_be_changed(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $card = LoyaltyCard::firstOrFail();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $card->forceFill(['scheme_snapshot' => ['milestones' => []]])->save();
    }

    public function test_recent_visit_requires_server_confirmation_and_confirmed_retry_is_idempotent(): void
    {
        $this->visit()->assertSessionHasNoErrors();
        $key = (string) Str::uuid();
        $url = '/admin/loyalty/customers/'.$this->customer->id.'/visits';
        $this->post($url, ['idempotency_key' => $key])->assertSessionHas('loyalty_recent_visit', fn ($value) => $value['idempotency_key'] === $key && $value['confirmed_visit_id'] === LoyaltyVisit::first()->id);
        $this->assertSame(1, LoyaltyVisit::count());
        $response = $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Este cliente ya tiene una visita registrada recientemente. ¿Deseas registrar otra?')->assertSee('Registrar otra visita')->assertSee('Cancelar');
        $this->exportCorrectionPreview($response->getContent(), 'recent-visit');
        $data = ['idempotency_key' => $key, 'confirmed_visit_id' => LoyaltyVisit::first()->id];
        $this->post($url, $data)->assertSessionHasNoErrors()->assertSessionHas('loyalty_visit');
        $this->assertSame(2, LoyaltyVisit::count());
        $this->post($url, $data)->assertSessionMissing('loyalty_visit');
        $this->assertSame(2, LoyaltyVisit::count());
        $this->assertSame(1, LoyaltyReward::count());
        // Confirmation is tied to the latest visit, not a permanent bypass.
        $this->post($url, array_replace($data, ['idempotency_key' => (string) Str::uuid()]))->assertSessionHas('loyalty_recent_visit');
        $this->assertSame(2, LoyaltyVisit::count());
    }

    public function test_visit_after_five_minutes_and_another_customer_do_not_require_confirmation(): void
    {
        $this->visit();
        $this->travel(6)->minutes();
        $this->post('/admin/loyalty/customers/'.$this->customer->id.'/visits', ['idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertSessionMissing('loyalty_recent_visit');
        $other = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Otro', 'phone_normalized' => '3312345679']);
        $this->post('/admin/loyalty/customers/'.$other->id.'/visits', ['idempotency_key' => (string) Str::uuid()])->assertSessionMissing('loyalty_recent_visit');
        $this->assertSame(3, LoyaltyVisit::count());
    }

    public function test_undo_is_real_preserves_audit_and_does_not_reactivate_on_original_retry(): void
    {
        $key = (string) Str::uuid();
        $this->visit($key);
        $response = $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Deshacer')->assertSee('Anular')->assertSee('Motivo de anulación');
        $this->exportCorrectionPreview($response->getContent(), 'undo-visit');
        $visit = LoyaltyVisit::firstOrFail();
        $date = $visit->visited_at;
        $this->voidVisit($visit)->assertSessionHasNoErrors();
        $visit->refresh();
        $this->assertNotNull($visit->voided_at);
        $this->assertEquals($date, $visit->visited_at);
        $this->assertSame($this->user->id, $visit->voided_by);
        $this->assertSame('Registro por error', $visit->void_reason);
        $this->assertSame(0, $visit->card->visits_count);
        $this->visit($key)->assertSessionHas('warning')->assertSessionMissing('loyalty_visit');
        $this->assertSame(1, LoyaltyVisit::count());
        $this->visit()->assertSessionHasNoErrors()->assertSessionMissing('loyalty_recent_visit');
        $this->assertSame(2, LoyaltyVisit::count());
        $this->assertSame(1, LoyaltyCard::first()->visits_count);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Anulada el')->assertSee('Registro por error');
    }

    public function test_void_requires_admin_and_reason_even_when_editor_can_register_visits(): void
    {
        $this->visit();
        $visit = LoyaltyVisit::firstOrFail();
        $this->voidVisit($visit, ' ')->assertSessionHasErrors('void_reason');
        $this->voidVisit($visit, str_repeat('a', 501))->assertSessionHasErrors('void_reason');
        foreach (['organization_editor', 'organization_viewer'] as $role) {
            $this->organization->users()->updateExistingPivot($this->user->id, ['role' => $role]);
            $this->voidVisit($visit)->assertForbidden();
            $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertDontSee('data-void-open', false);
        }
        $this->assertNull($visit->fresh()->voided_at);
        $this->organization->users()->updateExistingPivot($this->user->id, ['role' => 'organization_admin']);
        $this->voidVisit($visit)->assertSessionHasNoErrors();
    }

    public function test_completed_card_void_invalidates_pending_reward_and_replacement_preserves_both_histories(): void
    {
        $this->visit();
        $this->visit();
        $visit = LoyaltyVisit::orderByDesc('id')->firstOrFail();
        $this->historicalPending($visit->reward);
        $reward = $visit->reward;
        $this->voidVisit($visit)->assertSessionHasNoErrors();
        $card = $visit->card->fresh();
        $this->assertSame(1, $card->visits_count);
        $this->assertNull($card->completed_at);
        $this->assertNotNull($reward->fresh()->invalidated_at);
        $this->assertNull($reward->fresh()->redeemed_at);
        $this->assertSame('Servicio gratuito', $reward->fresh()->description_snapshot);
        $this->redeem($reward)->assertSessionHasErrors('reward');
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('No hay recompensas pendientes.')->assertSee('Invalidada por anulación');
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame(1, LoyaltyCard::count());
        $this->assertSame(3, LoyaltyVisit::count());
        $this->assertSame(2, LoyaltyReward::count());
        $this->assertSame(1, LoyaltyReward::whereNull('invalidated_at')->count());
        $this->assertNotNull($card->fresh()->completed_at);
    }

    public function test_redeemed_reward_rejects_void_without_partial_changes(): void
    {
        $this->visit();
        $this->visit();
        $visit = LoyaltyVisit::orderByDesc('id')->firstOrFail();
        $this->assertNotNull($visit->reward->redeemed_at);
        $this->voidVisit($visit)->assertSessionHasErrors('visit');
        $this->assertNull($visit->fresh()->voided_at);
        $this->assertNull($visit->reward->fresh()->invalidated_at);
        $this->assertSame(2, $visit->card->fresh()->visits_count);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertDontSee('data-void-open', false);
    }

    public function test_intermediate_and_previous_cycle_visits_cannot_be_voided_and_empty_current_cycle_is_preserved(): void
    {
        $this->visit();
        $first = LoyaltyVisit::firstOrFail();
        $this->visit();
        $lastCycleOne = LoyaltyVisit::orderByDesc('id')->firstOrFail();
        $this->voidVisit($first)->assertSessionHasErrors('visit');
        $this->visit();
        $current = LoyaltyVisit::orderByDesc('id')->firstOrFail();
        $this->voidVisit($lastCycleOne)->assertSessionHasErrors('visit');
        $this->voidVisit($current)->assertSessionHasNoErrors();
        $this->assertSame([2, 0], LoyaltyCard::orderBy('cycle')->pluck('visits_count')->all());
        $this->voidVisit($lastCycleOne)->assertSessionHasErrors('visit');
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame([2, 1], LoyaltyCard::orderBy('cycle')->pluck('visits_count')->all());
        $this->assertSame(2, LoyaltyCard::count());
    }

    public function test_double_void_preserves_original_author_time_reason_and_never_decrements_twice(): void
    {
        $this->visit();
        $visit = LoyaltyVisit::firstOrFail();
        $this->voidVisit($visit)->assertSessionHasNoErrors();
        $original = $visit->fresh()->only(['voided_at', 'voided_by', 'void_reason']);
        $this->visit();
        $this->voidVisit($visit, 'Segundo intento')->assertSessionHasNoErrors();
        $this->assertEquals($original, $visit->fresh()->only(['voided_at', 'voided_by', 'void_reason']));
        $this->assertSame(1, LoyaltyCard::first()->visits_count);
    }

    public function test_void_failure_rolls_back_audit_reward_and_progress_together(): void
    {
        $this->visit();
        $this->visit();
        $visit = LoyaltyVisit::orderByDesc('id')->firstOrFail();
        $this->historicalPending($visit->reward);
        LoyaltyCard::updating(fn () => throw new \RuntimeException('Simulated correction failure'));
        try {
            app(LoyaltyOperations::class)->void($this->organization->id, $this->customer->id, $visit->id, $this->user->id, 'Error ficticio');
            $this->fail('Expected correction failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated correction failure', $error->getMessage());
            $this->assertNull($visit->fresh()->voided_at);
            $this->assertNull($visit->reward->fresh()->invalidated_at);
            $this->assertSame(2, $visit->card->fresh()->visits_count);
            $this->assertNotNull($visit->card->fresh()->completed_at);
        } finally {
            LoyaltyCard::flushEventListeners();
            LoyaltyCard::clearBootedModels();
        }
    }

    public function test_database_rejects_invalid_audit_and_redeemed_invalidated_reward(): void
    {
        $this->visit();
        $this->visit();
        $visit = LoyaltyVisit::orderByDesc('id')->firstOrFail();
        try {
            DB::transaction(fn () => DB::table('loyalty_visits')->where('id', $visit->id)->update(['voided_at' => now()]));
            $this->fail('Audit reason must be enforced by the database');
        } catch (QueryException) {
            $this->assertNull($visit->fresh()->voided_at);
        }
        $this->redeem($visit->reward);
        try {
            DB::transaction(fn () => DB::table('loyalty_rewards')->where('id', $visit->reward->id)->update(['invalidated_at' => now()]));
            $this->fail('A redeemed reward cannot also be invalidated');
        } catch (QueryException) {
            $this->assertNull($visit->reward->fresh()->invalidated_at);
        }
    }

    public function test_void_migration_is_reversible_before_corrections_and_protects_existing_audit(): void
    {
        $migration = require database_path('migrations/2026_10_10_000003_add_loyalty_visit_voids.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('loyalty_visits', 'voided_at'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('loyalty_visits', 'voided_at'));
        $this->visit();
        $visit = LoyaltyVisit::firstOrFail();
        $this->voidVisit($visit)->assertSessionHasNoErrors();
        try {
            $migration->down();
            $this->fail('Rolling back must not remove an audit trail');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('historial', $error->getMessage());
            $this->assertNotNull($visit->fresh()->voided_at);
        }
    }

    public function test_foreign_visit_and_wrong_customer_cannot_be_voided(): void
    {
        $otherOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra']);
        $other = LoyaltyCustomer::create(['organization_id' => $otherOrg->id, 'name' => 'Privado', 'phone_normalized' => '3312345678']);
        LoyaltyProgram::create(['organization_id' => $otherOrg->id, 'visits_required' => 2]);
        $foreign = app(LoyaltyOperations::class)->visit($otherOrg->id, $other->id, $this->user->id, (string) Str::uuid());
        $this->voidVisit($foreign)->assertNotFound();
        $this->post('/admin/loyalty/customers/'.$other->id.'/visits/'.$foreign->id.'/void', ['void_reason' => 'Error'])->assertNotFound();
        $this->visit();
        $own = LoyaltyVisit::where('organization_id', $this->organization->id)->firstOrFail();
        $second = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Segundo', 'phone_normalized' => '3312345679']);
        $this->post('/admin/loyalty/customers/'.$second->id.'/visits/'.$own->id.'/void', ['void_reason' => 'Error'])->assertNotFound();
        $this->assertNull($foreign->fresh()->voided_at);
        $this->assertNull($own->fresh()->voided_at);
    }

    private function exportCorrectionPreview(string $html, string $name): void
    {
        if (! ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY'))) {
            return;
        }
        $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', VisualPageExporter::render($html, []));
        $html = str_replace('</body>', '<script src="http://localhost/acerca/site/public/assets/admin/loyalty.js" defer></script></body>', $html);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        foreach ((new \DOMXPath($dom))->query('//a[@data-dialog-cancel]') as $cancel) {
            $cancel->setAttribute('href', '#cancel');
            $cancel->removeAttribute('aria-disabled');
        }
        // Preview navigation opens dialogs only; mutation submits stay disabled.
        file_put_contents($directory.'/'.$name.'.html', $dom->saveHTML());
    }

    public function test_cycles_rewards_and_history_are_operational(): void
    {
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertOk()->assertSee('0 / 2');
        $this->assertSame(0, LoyaltyCard::count());
        $this->visit()->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('1 / 2')->assertSee('is-visited');
        $this->assertSame($this->user->id, LoyaltyVisit::first()->recorded_by);
        $lastKey = (string) Str::uuid();
        $this->visit($lastKey)->assertSessionHasNoErrors();
        $this->assertSame(1, LoyaltyReward::count());
        $this->assertNotNull(LoyaltyCard::first()->completed_at);
        $this->assertNotNull(LoyaltyReward::first()->redeemed_at);
        $response = $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Ciclo completado.')->assertSee('Servicio gratuito');
        if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
            $html = VisualPageExporter::render($response->getContent(), []);
            $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html);
            $html = str_replace('</body>', '<script src="http://localhost/acerca/site/public/assets/admin/loyalty.js" defer></script></body>', $html);
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
            foreach ((new \DOMXPath($dom))->query('//dialog//button') as $button) {
                $button->removeAttribute('disabled');
            }
            file_put_contents($directory.'/card.html', $dom->saveHTML());
        }
        $this->visit($lastKey)->assertSessionHasNoErrors();
        $this->assertSame(1, LoyaltyCard::count());
        $this->assertSame(2, LoyaltyVisit::count());
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame(2, LoyaltyCard::count());
        $this->assertSame(1, LoyaltyCard::orderByDesc('cycle')->first()->visits_count);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Ciclo 2')->assertSee('Ciclo 1')->assertSee('Recompensas pendientes');
        $this->visit()->assertSessionHasNoErrors();
        $this->assertSame(2, LoyaltyReward::count());
    }

    public function test_redemption_is_independent_idempotent_and_preserves_snapshot(): void
    {
        $this->visit();
        $this->visit();
        $reward = $this->historicalPending(LoyaltyReward::firstOrFail());
        $this->program->milestones()->first()->update(['description' => 'Texto nuevo']);
        $key = (string) Str::uuid();
        $this->redeem($reward, $key)->assertSessionHasNoErrors();
        $date = $reward->fresh()->redeemed_at;
        $this->redeem($reward, $key)->assertSessionHasNoErrors();
        $this->redeem($reward)->assertSessionHasErrors('reward');
        $this->assertEquals($date, $reward->fresh()->redeemed_at);
        $this->assertSame($this->user->id, $reward->fresh()->redeemed_by);
        $this->assertSame('Servicio gratuito', $reward->fresh()->description_snapshot);
        $this->assertSame(2, LoyaltyVisit::count());
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Canjeada el')->assertSee('No hay recompensas pendientes.');
    }

    public function test_reused_visit_key_cannot_target_another_customer(): void
    {
        $key = (string) Str::uuid();
        $this->visit($key);
        $other = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Otro', 'phone_normalized' => '3312345679']);
        $this->visit($key, $other->id)->assertSessionHasErrors('idempotency_key');
        $this->assertSame(1, LoyaltyVisit::count());
    }

    public function test_reused_redemption_key_cannot_redeem_another_reward(): void
    {
        foreach (range(1, 4) as $_) {
            $this->visit();
        }
        $rewards = LoyaltyReward::orderBy('id')->get();
        $rewards->each(fn ($reward) => $this->historicalPending($reward));
        $key = (string) Str::uuid();
        $this->redeem($rewards[0], $key)->assertSessionHasNoErrors();
        $this->redeem($rewards[1], $key)->assertSessionHasErrors('idempotency_key');
        $this->assertNull($rewards[1]->fresh()->redeemed_at);
    }

    public function test_foreign_customer_and_reward_and_wrong_customer_reward_are_hidden(): void
    {
        $otherOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra']);
        $other = LoyaltyCustomer::create(['organization_id' => $otherOrg->id, 'name' => 'Privado', 'phone_normalized' => '3312345678']);
        $this->visit(null, $other->id)->assertNotFound();
        $otherProgram = LoyaltyProgram::create(['organization_id' => $otherOrg->id, 'visits_required' => 1]);
        $otherProgram->milestones()->create(['organization_id' => $otherOrg->id, 'position' => 1, 'description' => 'Privada']);
        app(LoyaltyOperations::class)->visit($otherOrg->id, $other->id, $this->user->id, (string) Str::uuid());
        $foreignReward = LoyaltyReward::where('organization_id', $otherOrg->id)->firstOrFail();
        $this->redeem($foreignReward)->assertNotFound();
        $this->visit();
        $this->visit();
        $reward = LoyaltyReward::where('organization_id', $this->organization->id)->firstOrFail();
        $second = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Segundo', 'phone_normalized' => '3312345680']);
        $this->post('/admin/loyalty/customers/'.$second->id.'/rewards/'.$reward->id.'/redeem', ['idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->assertNotNull($reward->fresh()->redeemed_at);
    }

    public function test_viewer_cannot_operate_and_editor_can(): void
    {
        $this->organization->users()->updateExistingPivot($this->user->id, ['role' => 'organization_viewer']);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertOk()->assertDontSee('Registrar nueva visita');
        $this->visit()->assertForbidden();
        $this->organization->users()->updateExistingPivot($this->user->id, ['role' => 'organization_editor']);
        $this->visit()->assertSessionHasNoErrors();
        $this->visit()->assertSessionHasNoErrors();
        $reward = $this->historicalPending(LoyaltyReward::firstOrFail());
        $this->organization->users()->updateExistingPivot($this->user->id, ['role' => 'organization_viewer']);
        $this->redeem($reward)->assertForbidden();
        $this->organization->users()->updateExistingPivot($this->user->id, ['role' => 'organization_editor']);
        $this->redeem($reward)->assertSessionHasNoErrors();
    }

    public function test_invalid_keys_and_missing_program_do_not_create_records(): void
    {
        $this->visit('invalid')->assertSessionHasErrors('idempotency_key');
        $this->program->milestones()->delete();
        $this->program->delete();
        $this->visit()->assertSessionHasErrors('program');
        $this->assertSame(0, LoyaltyCard::count());
        $this->assertSame(0, LoyaltyVisit::count());
    }

    public function test_failure_after_visit_creation_rolls_back_card_visit_and_reward(): void
    {
        // Force failure at reward persistence, after the visit and card updates.
        LoyaltyReward::creating(function () {
            throw new \RuntimeException('Simulated persistence failure');
        });
        try {
            $this->visit();
            app(LoyaltyOperations::class)->visit($this->organization->id, $this->customer->id, $this->user->id, (string) Str::uuid(), LoyaltyVisit::firstOrFail()->id);
            $this->fail('Expected reward failure');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated persistence failure', $error->getMessage());
            $this->assertSame(1, LoyaltyVisit::count());
            $this->assertSame(1, LoyaltyCard::firstOrFail()->visits_count);
            $this->assertSame(0, LoyaltyReward::count());
        } finally {
            LoyaltyReward::flushEventListeners();
            LoyaltyReward::clearBootedModels();
        }
    }

    public function test_server_feedback_is_one_time_scoped_and_never_replayed_on_retry(): void
    {
        $key = (string) Str::uuid();
        $this->visit($key)->assertSessionHas('loyalty_visit', fn ($value) => $value['position'] === 1 && ! $value['completed'] && $value['reward'] === null);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('data-new-visit', false)->assertDontSee('id="loyalty-celebration"', false);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertDontSee('data-new-visit', false);
        $this->visit($key)->assertSessionMissing('loyalty_visit');
        $this->visit()->assertSessionHas('loyalty_visit', fn ($value) => $value['completed'] && $value['reward'] === 'Servicio gratuito');
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('<dialog', false)->assertSee('¡Felicidades!')->assertSee('data-completed="true"', false);
        $this->assertNotNull(LoyaltyReward::firstOrFail()->redeemed_at);
    }

    public function test_reward_before_completion_and_completion_without_reward_have_correct_feedback(): void
    {
        $milestone = $this->program->milestones()->firstOrFail();
        $milestone->update(['position' => 1]);
        $this->visit()->assertSessionHas('loyalty_visit', fn ($value) => ! $value['completed'] && $value['reward'] === 'Servicio gratuito');
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('data-completed="false"', false)->assertSee('La recompensa ya está disponible para canje.');
        $this->visit()->assertSessionHas('loyalty_visit', fn ($value) => $value['completed'] && $value['reward'] === null);
        $this->get('/admin/loyalty/customers/'.$this->customer->id)->assertSee('Completaste tu tarjeta.')->assertDontSee('Has obtenido:');
    }

    public function test_visual_sizes_and_customer_feedback_isolation(): void
    {
        $other = LoyaltyCustomer::create(['organization_id' => $this->organization->id, 'name' => 'Otro cliente', 'phone_normalized' => '3312345679']);
        $this->visit();
        $this->get('/admin/loyalty/customers/'.$other->id)->assertDontSee('data-new-visit', false)->assertDontSee('id="loyalty-celebration"', false);
        $this->program->milestones()->delete();
        foreach ([4, 8, 10, 12, 20, 100] as $total) {
            $this->program->update(['visits_required' => $total]);
            $this->program->milestones()->create(['organization_id' => $this->organization->id, 'position' => $total, 'description' => 'Recompensa final']);
            $response = $this->get('/admin/loyalty/customers/'.$other->id)->assertOk()->assertSee('0 / '.$total);
            $this->assertSame($total, substr_count($response->getContent(), 'class="loyalty-circle '));
            if ($directory = getenv('LOYALTY_PREVIEW_DIRECTORY')) {
                $html = VisualPageExporter::render($response->getContent(), []);
                $html = str_replace('/assets/', 'http://localhost/acerca/site/public/assets/', $html);
                file_put_contents($directory.'/card-'.$total.'.html', $html);
            }
            $this->program->milestones()->delete();
        }
    }
}
