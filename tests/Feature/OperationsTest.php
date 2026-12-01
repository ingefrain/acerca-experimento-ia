<?php

namespace Tests\Feature;

use App\Models\AccountActivation;
use App\Models\AnalyticsEvent;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\OrganizationFollowup;
use App\Models\OrganizationNote;
use App\Models\Payment;
use App\Models\SubscriptionStateChange;
use App\Models\User;
use App\Services\AccountActivationService;
use App\Services\BillingService;
use App\Services\ClientOperationsQuery;
use App\Services\SubscriptionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function internal(): User
    {
        $user = User::factory()->superAdmin()->create();
        $this->actingAs($user);

        return $user;
    }

    private function charge(Organization $organization, array $data = []): Charge
    {
        return $organization->charges()->create($data + ['amount' => '1000.00', 'due_date' => '2026-10-04', 'concept' => 'Mensualidad']);
    }

    private function payment(Charge $charge, string $amount, string $date): Payment
    {
        return $charge->payments()->create(['organization_id' => $charge->organization_id, 'amount' => $amount, 'paid_at' => $date,
            'payment_method' => 'transfer', 'concept' => 'Abono', 'idempotency_key' => (string) Str::uuid()]);
    }

    public function test_global_dashboard_aggregates_activity_commercial_states_and_alerts(): void
    {
        $this->internal();
        $this->a->currentSubscription->update(['renews_at' => now()->addDays(5)]);
        $this->b->currentSubscription->update(['status' => 'expired']);
        $charge = $this->charge($this->a);
        $this->payment($charge, '600.00', now()->toDateTimeString());
        foreach (['nfc', 'qr', null] as $source) {
            AnalyticsEvent::create(['organization_id' => $this->a->id, 'smart_link_id' => $this->ra['smart-links']->id, 'source' => $source]);
        }
        $this->get('/admin/dashboard')->assertOk()->assertSee('Atención requerida')->assertViewHas('operations', fn ($o) => $o['states']['active'] === 1 && $o['states']['expired'] === 1 && $o['financial']['income'] === 60000
            && $o['financial']['balance'] === 40000 && $o['financial']['renewals'] === 1
            && $o['visits']->visits === 3 && $o['visits']->nfc === 1 && $o['visits']->qr === 1 && $o['upcoming_appointments'] === 2);
    }

    public function test_effective_status_query_matches_access_service_without_changing_rules(): void
    {
        $this->internal();
        $cases = [
            ['status' => 'active'], ['status' => 'trial'], ['status' => 'past_due'], ['status' => 'expired'], ['status' => 'suspended'],
            ['status' => 'active', 'renews_at' => now()->subMinute()], ['status' => 'trial', 'renews_at' => now()->subMinute()],
            ['status' => 'active', 'ends_at' => now()->subMinute()], ['status' => 'active', 'starts_at' => now()->addDay()],
            ['status' => 'cancelled', 'ends_at' => now()->addDay()], ['status' => 'cancelled', 'ends_at' => null],
            ['status' => 'active', 'ends_at' => now(), 'renews_at' => now()],
        ];
        foreach ($cases as $case) {
            $this->a->currentSubscription->update($case + ['starts_at' => now()->subDay(), 'ends_at' => null, 'renews_at' => now()->addDays(20)]);
            $record = app(ClientOperationsQuery::class)->commercial()->where('organizations.id', $this->a->id)->firstOrFail();
            $this->assertSame(app(SubscriptionStatusService::class)->status($this->a->fresh()), $record->effective_status);
        }
        $this->a->currentSubscription->update(['is_current' => false]);
        $this->get('/admin/clients?status=missing')->assertOk()->assertViewHas('organizations', fn ($o) => $o->total() === 1 && $o->first()->id === $this->a->id);
    }

    public function test_due_windows_use_earliest_date_and_exclude_suspended_and_expired(): void
    {
        $this->internal();
        $this->a->currentSubscription->update(['renews_at' => now()->addDays(28), 'ends_at' => now()->addDays(5)]);
        $this->b->currentSubscription->update(['renews_at' => now()->addDays(12)]);
        foreach ([7 => 1, 15 => 2, 30 => 2] as $days => $expected) {
            $this->get('/admin/clients?due='.$days.'&sort=due')->assertOk()->assertViewHas('organizations', fn ($o) => $o->total() === $expected && $o->first()->id === $this->a->id);
        }
        $this->a->currentSubscription->update(['status' => 'suspended']);
        $this->get('/admin/clients?due=7')->assertOk()->assertSee('No hay clientes con estos filtros')->assertViewHas('organizations', fn ($o) => $o->isEmpty());
    }

    public function test_inactivity_uses_real_usage_and_does_not_treat_new_empty_accounts_as_thirty_days_old(): void
    {
        $this->internal();
        $old = Organization::create(['name' => 'Sin uso', 'slug' => 'sin-uso']);
        $old->forceFill(['created_at' => now()->subDays(42), 'updated_at' => now()->subDays(42)])->save();
        Organization::create(['name' => 'Recién creado', 'slug' => 'reciente']);
        foreach (['smart_links', 'microsites', 'menus', 'leads', 'appointments', 'services', 'staff_members'] as $table) {
            DB::table($table)->where('organization_id', $this->a->id)->update(['created_at' => now()->subDays(42), 'updated_at' => now()->subDays(42)]);
        }
        $this->post(route('admin.operations.notes.store', $old), ['note' => 'Llamar'])->assertSessionHasNoErrors();
        $this->get('/admin/clients?activity=inactive')->assertOk()->assertSee('Sin actividad desde hace 42 días')->assertViewHas('organizations', fn ($o) => $o->total() === 2);
        AnalyticsEvent::create(['organization_id' => $this->a->id, 'smart_link_id' => $this->ra['smart-links']->id]);
        $this->get('/admin/clients?activity=inactive')->assertOk()->assertViewHas('organizations', fn ($o) => $o->total() === 1 && $o->first()->id === $old->id);
        config(['acerca.inactive_client_days' => 60]);
        $this->get('/admin/clients?activity=inactive')->assertOk()->assertViewHas('organizations', fn ($o) => $o->isEmpty());
    }

    public function test_child_content_changes_count_as_activity_but_billing_does_not(): void
    {
        $this->internal();
        foreach (['smart_links', 'microsites', 'menus', 'leads', 'appointments', 'services', 'staff_members'] as $table) {
            DB::table($table)->where('organization_id', $this->a->id)->update(['created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40)]);
        }
        $this->charge($this->a);
        $this->get('/admin/clients?activity=inactive')->assertViewHas('organizations', fn ($o) => $o->contains('id', $this->a->id));
        $this->ra['menus']->categories()->create(['name' => 'Categoría actualizada']);
        $this->get('/admin/clients?activity=inactive')->assertViewHas('organizations', fn ($o) => ! $o->contains('id', $this->a->id));
    }

    public function test_health_has_explicit_precedence_and_never_updates_subscription(): void
    {
        $this->internal();
        $this->contractSolutions(['reviews']);
        $this->a->forceFill(['setup_completed_at' => now(), 'contact_name' => 'Ana', 'email' => 'a@example.test', 'phone' => '5512345678', 'address' => 'Calle demo'])->save();
        $this->get('/admin/clients')->assertViewHas('organizations', fn ($o) => $o->firstWhere('id', $this->a->id)->operations['health'] === 'healthy');
        $this->charge($this->a);
        $this->get('/admin/clients')->assertViewHas('organizations', fn ($o) => $o->firstWhere('id', $this->a->id)->operations['health'] === 'attention');
        $this->a->currentSubscription->update(['status' => 'suspended']);
        $this->get('/admin/clients')->assertViewHas('organizations', fn ($o) => $o->firstWhere('id', $this->a->id)->operations['health'] === 'suspended');
        $this->assertSame('suspended', $this->a->currentSubscription->fresh()->status);
    }

    public function test_financial_summary_and_partial_payments_are_exact_across_local_month_boundary(): void
    {
        $this->internal();
        $charge = $this->charge($this->a);
        $this->payment($charge, '400.10', '2026-10-01 05:59:59'); // September in Mexico City.
        $this->payment($charge, '199.90', '2026-10-01 06:00:00'); // October.
        $cancelled = $this->charge($this->b, ['status' => 'cancelled', 'amount' => '900.00']);
        $response = $this->get('/admin/billing?status=partial')->assertOk()->assertSee('$1,000.00 MXN')->assertSee('$600.00 MXN')->assertSee('$400.00 MXN');
        $response->assertViewHas('metrics', fn ($m) => $m['income'] === 19990 && $m['previous_income'] === 40010 && $m['issued'] === 100000 && $m['balance'] === 40000 && $m['overdue'] === 40000)
            ->assertViewHas('charges', fn ($c) => $c->total() === 1 && $c->first()->id === $charge->id);
        $this->get('/admin/billing?status=cancelled')->assertViewHas('charges', fn ($c) => $c->first()->id === $cancelled->id);
        $this->get('/admin/billing?balance=outstanding&organization_id='.$this->b->id)->assertViewHas('charges', fn ($c) => $c->isEmpty());
    }

    public function test_notes_are_internal_escaped_and_author_is_server_selected(): void
    {
        $admin = $this->internal();
        $this->post(route('admin.operations.notes.store', $this->a), ['note' => '<script>alert(1)</script>'])->assertRedirect();
        $note = OrganizationNote::firstOrFail();
        $this->assertSame($admin->id, $note->user_id);
        $this->assertSame($this->a->id, $note->organization_id);
        $this->post(route('admin.operations.notes.store', $this->a), ['note' => 'Falso', 'user_id' => $this->client->id])->assertSessionHasErrors('user_id');
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($this->client);
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertDontSee('alert(1)')->assertDontSee('Historial del cliente');
    }

    public function test_followups_create_filter_and_complete_idempotently_with_nested_idor_protection(): void
    {
        $admin = $this->internal();
        $this->post(route('admin.operations.followups.store', $this->a), ['due_date' => '2026-10-05', 'note' => 'Llamar al contacto'])->assertRedirect();
        $followup = OrganizationFollowup::firstOrFail();
        $this->get('/admin/followups?status=due')->assertOk()->assertSee('Llamar al contacto');
        $this->get('/admin/clients?followup=due')->assertViewHas('organizations', fn ($o) => $o->total() === 1 && $o->first()->id === $this->a->id);
        $this->patch(route('admin.operations.followups.complete', [$this->b, $followup]))->assertNotFound();
        $this->patch(route('admin.operations.followups.complete', [$this->a, $followup]))->assertSessionHasNoErrors();
        $completed = $followup->fresh()->completed_at;
        $this->travel(5)->minutes();
        $this->patch(route('admin.operations.followups.complete', [$this->a, $followup]))->assertSessionHasNoErrors();
        $this->assertTrue($completed->eq($followup->fresh()->completed_at));
        $this->assertSame($admin->id, $followup->fresh()->completed_by);
        $this->get('/admin/followups?status=due')->assertSee('No hay seguimientos pendientes');
        $this->get('/admin/followups?status=completed')->assertSee('Llamar al contacto');
    }

    public function test_global_search_finds_every_supported_resource_and_paginates(): void
    {
        $this->internal();
        $this->a->update(['contact_name' => 'Contacto especial', 'email' => 'correo@example.test', 'phone' => '5559991234']);
        foreach (['Contacto especial', 'correo@example.test', '5559991234', 'Negocio A'] as $term) {
            $this->get('/admin/search?q='.urlencode($term))->assertOk()->assertViewHas('results', fn ($rows) => $rows->contains(fn ($r) => $r->kind === 'organization' && $r->id === $this->a->id));
        }
        $this->get('/admin/search?q=AAA')->assertOk()->assertViewHas('results', fn ($rows) => $rows->pluck('kind')->sort()->values()->all() === ['appointment', 'lead', 'smart-link']);
        foreach (range(1, 23) as $i) {
            Organization::create(['name' => 'Búsqueda '.$i, 'slug' => 'busqueda-'.$i]);
        }
        $this->get('/admin/search?q=Búsqueda')->assertOk()->assertViewHas('results', fn ($r) => $r->count() === 20 && str_contains($r->nextPageUrl(), 'q='));
        $this->get('/admin/search?q=x')->assertSessionHasErrors('q');
        $this->get('/admin/search?q[]=AAA')->assertSessionHasErrors('q');
    }

    public function test_activations_list_never_leaks_hashes_and_regeneration_reuses_secure_flow(): void
    {
        $admin = $this->internal();
        [$user, $link] = app(AccountActivationService::class)->createMember($this->a, ['name' => 'Invitado', 'email' => 'invited@example.test'], 'organization_viewer', $admin->id);
        $activation = AccountActivation::firstOrFail();
        $this->get('/admin/activations?status=valid')->assertOk()->assertSee('Invitado')->assertDontSee($activation->token_hash)->assertDontSee($link);
        $this->travel(49)->hours();
        $this->get('/admin/activations?status=expired')->assertOk()->assertViewHas('activations', fn ($a) => $a->total() === 1);
        $response = $this->post(route('admin.members.activation', [$this->a, $user]));
        $response->assertSessionHas('activation_link');
        $newLink = Crypt::decryptString(session('activation_link'));
        $this->assertNotSame($link, $newLink);
        $this->assertNotNull($activation->fresh()->revoked_at);
        $this->assertNull(app(AccountActivationService::class)->inspect(basename($link)));
        $this->assertNotNull(app(AccountActivationService::class)->inspect(basename($newLink)));
    }

    public function test_timeline_derives_events_and_records_explicit_state_changes_once(): void
    {
        $admin = $this->internal();
        $charge = $this->charge($this->a);
        $this->payment($charge, '100.00', now()->toDateTimeString());
        $subscription = $this->a->currentSubscription;
        app(BillingService::class)->updateSubscription($subscription, ['status' => 'suspended']);
        app(BillingService::class)->updateSubscription($subscription, ['status' => 'suspended']);
        $this->assertDatabaseCount('subscription_state_changes', 1);
        $this->assertSame($admin->id, SubscriptionStateChange::first()->user_id);
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertSee('Cambio de estado de suscripción')->assertSee('Pago registrado')->assertSee('Usuario añadido')
            ->assertViewHas('timeline', fn ($t) => $t->contains('kind', 'state') && ! $t->contains('detail', 'BBB'));
    }

    public function test_client_metrics_and_trends_have_distinct_periods_and_no_foreign_data(): void
    {
        $this->internal();
        foreach ([now(), now(), now()->subDays(40)] as $date) {
            $event = new AnalyticsEvent(['organization_id' => $this->a->id, 'smart_link_id' => $this->ra['smart-links']->id, 'source' => 'nfc']);
            $event->forceFill(['created_at' => $date])->save();
        }
        AnalyticsEvent::create(['organization_id' => $this->b->id, 'smart_link_id' => $this->rb['smart-links']->id, 'source' => 'qr']);
        $usage = $this->get(route('admin.organizations.show', $this->a))->assertOk()->viewData('usage');
        $this->assertSame(2, $usage['visits']['recent'], json_encode($usage));
        $this->assertSame(1, $usage['visits']['previous']);
        $this->assertEquals(100, $usage['visits']['trend']);
        $this->assertSame(2, $usage['nfc']);
        $this->assertSame(0, $usage['qr']);
        $this->assertNull($usage['leads']['trend']);
    }

    public function test_all_internal_operations_are_denied_to_each_client_role(): void
    {
        $this->internal();
        $this->post(route('admin.operations.followups.store', $this->a), ['note' => 'PRIVADO', 'due_date' => '2026-10-05']);
        $followup = OrganizationFollowup::firstOrFail();
        $this->actingAs($this->client);
        foreach (['organization_admin', 'organization_editor', 'organization_viewer'] as $role) {
            $this->role($role);
            foreach (['search?q=BBB', 'followups', 'activations', 'billing', 'clients'] as $url) {
                $this->get('/admin/'.$url)->assertForbidden();
            }
            $this->post(route('admin.operations.notes.store', $this->a), ['note' => 'Ataque'])->assertForbidden();
            $this->post(route('admin.operations.followups.store', $this->a), ['note' => 'Ataque', 'due_date' => '2026-10-05'])->assertForbidden();
            $this->patch(route('admin.operations.followups.complete', [$this->a, $followup]))->assertForbidden();
            $this->get(route('admin.organizations.show', $this->b))->assertNotFound();
            $this->get('/admin/dashboard')->assertOk()->assertDontSee('PRIVADO')->assertDontSee('Atención requerida')->assertDontSee('BBB');
        }
        $this->assertDatabaseCount('organization_notes', 0);
        $this->assertNull($followup->fresh()->completed_at);
    }

    public function test_client_filters_sorting_and_pagination_are_preserved(): void
    {
        $this->internal();
        $this->charge($this->a, ['amount' => '100.00']);
        $this->charge($this->b, ['amount' => '500.00']);
        $this->get('/admin/clients?status=active&billing=overdue&sort=balance')->assertOk()->assertViewHas('organizations', fn ($o) => $o->total() === 2 && $o->first()->id === $this->b->id);
        foreach (range(1, 23) as $i) {
            Organization::create(['name' => 'Sin plan '.$i, 'slug' => 'nuevo-'.$i]);
        }
        $this->get('/admin/clients?status=missing&sort=name')->assertOk()->assertViewHas('organizations', fn ($o) => $o->count() === 20 && str_contains($o->nextPageUrl(), 'status=missing') && str_contains($o->nextPageUrl(), 'sort=name'));
        $this->get('/admin/clients?sort=organizations.password')->assertSessionHasErrors('sort');
    }

    public function test_primary_lists_have_constant_query_counts_as_rows_grow(): void
    {
        $this->internal();
        $paths = ['/admin/clients', '/admin/billing', '/admin/dashboard'];
        $before = [];
        DB::enableQueryLog();
        foreach ($paths as $path) {
            DB::flushQueryLog();
            $this->get($path)->assertOk();
            $before[$path] = count(DB::getQueryLog());
        }
        foreach (range(1, 5) as $i) {
            $org = Organization::create(['name' => 'Extra '.$i, 'slug' => 'extra-'.$i]);
            $org->subscriptions()->create(['plan_id' => $this->plan->id, 'status' => 'active', 'starts_at' => now()->subDay(), 'renews_at' => now()->addDays(3), 'amount' => '100.00', 'billing_interval' => 'monthly']);
        }
        foreach ($paths as $path) {
            DB::flushQueryLog();
            $this->get($path)->assertOk();
            // An initially empty due-clients collection adds plan, contract and snapshot queries.
            $this->assertLessThanOrEqual($before[$path] + 3, count(DB::getQueryLog()), $path);
        }
        DB::disableQueryLog();
    }

    public function test_trial_offer_evidence_is_readable_and_manual_notes_stay_manual(): void
    {
        $admin = $this->internal();
        $snapshot = ['solutions' => [['solution_name_snapshot' => 'Agenda', 'limits' => ['staff_count' => 1]]]];
        $rawSnapshot = ['solutions' => [['solution_name_snapshot' => 'Agenda', 'limits' => '{"staff_count":1}']]];
        foreach ([null, $snapshot, $rawSnapshot] as $before) {
            $note = $this->a->internalNotes()->make(['note' => 'Oferta de prueba: '.json_encode([
                'subscription_id' => 42, 'offer_id' => 8, 'revision' => 1,
                'before' => $before, 'after' => $snapshot, 'reason' => '<script>alert(1)</script>',
            ])]);
            $note->user_id = $admin->id; $note->save();
        }
        $note = $this->a->internalNotes()->make(['note' => 'Comentario comercial manual']);
        $note->user_id = $admin->id; $note->save();
        $original = $this->a->internalNotes()->pluck('note')->all();
        $this->get(route('admin.organizations.show', [$this->a, 'section' => 'followup']))->assertOk()
            ->assertSee('Oferta inicial de evaluación')->assertSee('Cambio de oferta en evaluación')
            ->assertSee('Profesionales')->assertSee('Comentario comercial manual')
            ->assertDontSee('&quot;subscription_id&quot;', false)->assertDontSee('solution_name_snapshot')
            ->assertDontSee('<script>alert(1)</script>', false);
        if ($preview = getenv('COMMERCIAL_NOTES_PREVIEW')) {
            file_put_contents($preview, str_replace('http://localhost/assets/', 'http://localhost/acerca/site/public/assets/', $this->get(route('admin.organizations.show', [$this->a, 'section' => 'followup']))->getContent()));
        }
        $this->assertSame($original, $this->a->internalNotes()->pluck('note')->all());
        $this->assertNull($note->trialOfferEvent());
        $this->assertNull((new \App\Models\OrganizationNote(['note' => 'Oferta de prueba: texto manual']))->trialOfferEvent());
    }

    public function test_detail_paginates_history_notes_followups_and_financial_records(): void
    {
        $admin = $this->internal();
        foreach (range(1, 23) as $i) {
            $note = $this->a->internalNotes()->make(['note' => 'Nota '.$i]);
            $note->user_id = $admin->id;
            $note->save();
            $followup = $this->a->followups()->make(['note' => 'Seguimiento '.$i, 'due_date' => '2026-10-06']);
            $followup->user_id = $admin->id;
            $followup->save();
            $this->charge($this->a, ['concept' => 'Cargo '.$i]);
        }
        $this->get(route('admin.organizations.show', $this->a))->assertOk()
            ->assertViewHas('notes', fn ($p) => $p->count() === 10 && $p->total() === 23)
            ->assertViewHas('followups', fn ($p) => $p->count() === 10 && $p->total() === 23)
            ->assertViewHas('clientCharges', fn ($p) => $p->count() === 10 && $p->total() === 23)
            ->assertViewHas('timeline', fn ($p) => $p->count() === 20 && $p->total() > 23);
        $this->get('/admin/followups')->assertViewHas('followups', fn ($p) => $p->count() === 20 && $p->total() === 23);
    }

    public function test_empty_states_guest_access_and_invalid_internal_fields(): void
    {
        foreach (['clients', 'billing', 'search', 'followups', 'activations'] as $path) {
            $this->get('/admin/'.$path)->assertRedirect('/login');
        }
        $this->internal();
        $this->get('/admin/clients?status=expired')->assertSee('No hay clientes vencidos');
        $this->get('/admin/billing?status=overdue')->assertSee('Sin cargos con estos filtros.');
        $this->get('/admin/followups')->assertSee('No hay seguimientos pendientes');
        $this->post(route('admin.operations.notes.store', $this->a), ['note' => 'Cambio de dueño', 'organization_id' => $this->b->id])->assertSessionHasErrors('organization_id');
        $this->post(route('admin.operations.followups.store', $this->a), ['note' => 'Fecha inválida', 'due_date' => 'mañana'])->assertSessionHasErrors('due_date');
        $this->post(route('admin.operations.followups.store', $this->a), ['note' => 'Autor ajeno', 'due_date' => '2026-10-06', 'completed_by' => $this->client->id])->assertSessionHasErrors('completed_by');
        $this->assertDatabaseCount('organization_followups', 0);
        $this->assertDatabaseCount('organization_notes', 0);
    }
}
