<?php

namespace Tests\Feature;

use App\Models\AccountActivation;
use App\Models\OrganizationFollowup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class OperationsTablesTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_followups_show_real_notes_date_states_and_client_context(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $this->a->update(['contact_name' => 'Contacto A', 'email' => 'contacto@example.test']);
        foreach ([-1 => 'Llamar ayer', 0 => 'Revisar hoy', 1 => 'Contactar mañana'] as $offset => $note) {
            OrganizationFollowup::forceCreate(['organization_id' => $this->a->id, 'user_id' => $admin->id, 'note' => $note, 'due_date' => now()->addDays($offset)->toDateString()]);
        }
        OrganizationFollowup::forceCreate(['organization_id' => $this->b->id, 'user_id' => $admin->id, 'note' => 'Otro cliente', 'due_date' => now()->toDateString()]);
        $response = $this->get('/admin/followups?organization_id='.$this->a->id)->assertOk()
            ->assertSee('Contacto A')->assertSee('Llamar ayer')->assertSee('Revisar hoy')->assertSee('Contactar mañana')->assertDontSee('Otro cliente')
            ->assertSee('>Atrasado</span>', false)->assertSee('>Hoy</span>', false)->assertSee('>Pendiente</span>', false)
            ->assertSee('Filtros aplicados')->assertDontSee('Responsable')->assertSee('Marcar completado');
        $this->assertTable($response->getContent(), 'followups-table', 5, 3);
        $this->get('/admin/followups?status=due&organization_id='.$this->a->id)->assertOk()->assertDontSee('Contactar mañana')->assertSee('Revisar hoy');
        $record = OrganizationFollowup::where('organization_id', $this->a->id)->firstOrFail();
        $this->patch(route('admin.operations.followups.complete', [$this->a, $record]))->assertSessionHasNoErrors();
        $this->get('/admin/followups?status=completed')->assertOk()->assertSee('>Completado</span>', false)->assertSee('Completó '.$admin->name)->assertDontSee('Marcar completado');
    }

    public function test_empty_followups_explain_client_context_without_creation_form(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $response = $this->get('/admin/followups')->assertOk()->assertSee('0 seguimientos')->assertSee('No hay seguimientos pendientes.')
            ->assertSee('Los seguimientos te ayudan a recordar la próxima acción con cada cliente.')
            ->assertSee('Puedes programarlos desde el detalle del cliente.')->assertDontSee('<table', false);
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $this->assertSame(0, (new \DOMXPath($dom))->query('//div[@class="operations-page"]//form[@method="POST"]')->length);
    }

    public function test_invitations_have_access_navigation_table_and_existing_states(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $user = User::factory()->create(['activation_pending' => true]);
        $this->a->users()->attach($user, ['role' => 'organization_viewer', 'is_active' => true]);
        foreach (['valid', 'expired', 'used', 'revoked'] as $state) {
            AccountActivation::create(['organization_id' => $this->a->id, 'user_id' => $user->id, 'token_hash' => hash('sha256', $state),
                'expires_at' => $state === 'expired' ? now()->subDay() : now()->addDay(),
                'used_at' => $state === 'used' ? now() : null, 'revoked_at' => $state === 'revoked' ? now() : null]);
        }
        $this->get('/admin/settings')->assertOk()->assertSee('Usuarios y acceso')->assertSee('>Invitaciones</a>', false)->assertSee(route('admin.operations.activations'));
        $response = $this->get('/admin/activations?status=all')->assertOk()->assertSee('Volver a Empresa')->assertSee('Invitaciones')
            ->assertSee('>Usada</span>', false)->assertSee('>Revocada</span>', false)->assertSee('>Expirada</span>', false)->assertSee('>Vigente por fecha</span>', false)
            ->assertSee('Generar nuevo enlace')->assertSee('Ver acceso del usuario')->assertDontSee(hash('sha256', 'valid'));
        $this->assertTable($response->getContent(), 'invitations-table', 6, 4);
        $this->get('/admin/activations?status=all&organization_id='.$this->b->id)->assertOk()->assertSee('Sin invitaciones')->assertDontSee($user->email);
        $this->actingAs($this->client);
        $this->get('/admin/activations')->assertForbidden();
        $this->get('/admin/followups')->assertForbidden();
    }

    private function assertTable(string $html, string $class, int $columns, int $rows): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $table = '//table[contains(@class,"'.$class.'")]';
        $this->assertSame($columns, $xpath->query($table.'/thead/tr/th[@scope="col"]')->length);
        $this->assertSame($rows, $xpath->query($table.'/tbody/tr')->length);
        $this->assertSame(0, $xpath->query('//details[@class="operations-filters"]/@open')->length);
    }

    public function test_list_queries_remain_constant_with_twenty_rows(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $counts = [];
        foreach (range(1, 20) as $i) {
            $org = $i % 2 ? $this->a : $this->b;
            OrganizationFollowup::forceCreate(['organization_id' => $org->id, 'user_id' => $admin->id, 'note' => 'Revisar configuración '.$i, 'due_date' => now()->toDateString()]);
            AccountActivation::create(['organization_id' => $org->id, 'user_id' => $this->client->id, 'token_hash' => hash('sha256', 'fixture-'.$i), 'expires_at' => now()->addDay()]);
            if (in_array($i, [2, 20])) {
                foreach (['followups', 'activations'] as $screen) {
                    DB::enableQueryLog();
                    DB::flushQueryLog();
                    $this->get('/admin/'.$screen)->assertOk();
                    $counts[$screen][$i] = count(DB::getQueryLog());
                    DB::disableQueryLog();
                }
            }
        }
        foreach ($counts as $screen => $sizes) {
            $this->assertSame($sizes[2], $sizes[20], $screen);
            fwrite(STDERR, "\nOPERATIONS_QUERIES $screen small={$sizes[2]} page20={$sizes[20]}\n");
        }
    }
}
