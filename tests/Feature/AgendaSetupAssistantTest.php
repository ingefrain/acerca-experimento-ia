<?php

namespace Tests\Feature;

use App\Models\{Organization, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AgendaSetupAssistantTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function preview(string $name, string $html): void
    {
        if (! $directory = getenv('AGENDA_ASSISTANT_PREVIEW')) return;
        if (! is_dir($directory)) mkdir($directory, 0777, true);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        // Preserve production JavaScript for real modal/navigation tests; disable all server writes.
        foreach ($xpath->query('//form') as $form) {
            $form->removeAttribute('action');
            $form->setAttribute('onsubmit', 'return false');
            foreach ($xpath->query('.//button[not(@type) or @type="submit"]', $form) as $button) $button->setAttribute('disabled', 'disabled');
        }
        foreach (iterator_to_array($xpath->query('//input[@name="_token"]')) as $token) $token->parentNode->removeChild($token);
        file_put_contents($directory.'/'.$name.'.html', str_replace('http://localhost/', 'http://localhost/acerca/site/public/', $dom->saveHTML()));
    }

    public function test_saved_configuration_completes_three_steps_independently_of_live_availability(): void
    {
        $this->assertIsolatedDatabase();
        $this->actingAs(User::factory()->superAdmin()->create());
        $org = Organization::create(['name' => 'Asistente ficticio', 'slug' => 'assistant-fixture']);
        $org->subscriptions()->create(['plan_id' => $this->plan->id, 'is_current' => true, 'status' => 'active',
            'starts_at' => now(), 'renews_at' => now()->addMonth(), 'amount' => 349, 'billing_interval' => 'monthly']);
        $this->contractSolutions(['appointments'], $org);
        $org->currentSubscription()->first()->solutions()->sole()->update(['limits' => ['staff_count' => 1]]);
        $url = route('admin.appointments.setup', ['organization_id' => $org->id]);
        $empty = $this->get($url)->assertOk()->assertSee('Prepara tu Agenda')->assertSee('0 de 3 pasos completados');
        $this->assertLessThan(strpos($empty->getContent(), 'id="services"'), strpos($empty->getContent(), 'agenda-assistant-heading'));
        $this->preview('empty', $empty->getContent());
        $this->post(route('admin.services.store'), ['organization_id' => $org->id, 'name' => 'Consulta',
            'duration_minutes' => 60, 'is_active' => 1])->assertSessionHasNoErrors();
        $service = $org->services()->sole();
        $this->get($url)->assertOk()->assertSee('1 de 3 pasos completados')->assertSee('Añade o activa un profesional');
        $this->post(route('admin.staff.store'), ['organization_id' => $org->id, 'name' => 'Ana ficticia', 'is_active' => 1])->assertSessionHasNoErrors();
        $staff = $org->staffMembers()->sole();
        $this->get($url)->assertSee('1 de 3 pasos completados')->assertSee('El profesional no tiene servicios activos asignados');
        $this->put(route('admin.staff.update', $staff), ['organization_id' => $org->id, 'name' => $staff->name,
            'is_active' => 1, 'assigned_ids' => [$service->id]])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('2 de 3 pasos completados');
        $this->put(route('admin.staff.week.update', $staff), ['organization_id' => $org->id, 'days' => [1],
            'ranges' => [['start_time' => '09:00', 'end_time' => '09:30']]])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('2 de 3 pasos completados')->assertSee('no permiten atender la duración');
        $this->put(route('admin.staff.week.update', $staff), ['organization_id' => $org->id, 'days' => [1], 'replace_existing' => 1,
            'ranges' => [['start_time' => '09:00', 'end_time' => '11:00']]])->assertSessionHasNoErrors();
        $complete = $this->get($url)->assertSee('Tu Agenda está configurada')->assertSee('3 de 3 pasos completados')
            ->assertDontSee('Disponibilidad comprobada para');
        $this->preview('complete', $complete->getContent());
        $checkedUrl = route('admin.appointments.setup', ['organization_id' => $org->id, 'staff_member_id' => $staff->id,
            'preview_service_id' => $service->id, 'preview_date' => '2026-10-05']);
        $available = $this->get($checkedUrl)->assertOk()->assertSee('3 de 3 pasos completados')
            ->assertSee('Disponibilidad comprobada para 2026-10-05')->assertSee('09:00');
        $this->preview('available', $available->getContent());
        $this->post(route('admin.staff.blocks.store', $staff), ['starts_at' => '2026-10-05T09:00',
            'ends_at' => '2026-10-05T11:00', 'reason' => 'Bloqueo ficticio'])->assertSessionHasNoErrors();
        $busy = $this->get($checkedUrl)->assertSee('3 de 3 pasos completados')->assertSee('No hay horarios libres para esta fecha')
            ->assertSee('Tu Agenda está configurada')->assertDontSee('Disponibilidad comprobada para');
        $this->preview('busy', $busy->getContent());
        // Resuming without a checked date reconstructs saved progress, not a persistent "ready" flag.
        $this->get($url)->assertSee('3 de 3 pasos completados')->assertSee('Tu Agenda está configurada')->assertDontSee('Disponibilidad comprobada para');
        $this->assertNull($org->fresh()->setup_verifications);
        $this->assertSame(1, $org->services()->count());
        $this->assertSame(1, $org->staffMembers()->count());
        $this->assertDatabaseCount('charges', 0);
    }

    public function test_guide_and_actions_preserve_role_and_tenant_permissions(): void
    {
        $this->contractSolutions(['appointments']);
        $this->actingAs($this->client)->get(route('admin.appointments.setup'))->assertOk()->assertSee('data-open-agenda-assistant', false);
        $this->get(route('admin.appointments.setup', ['organization_id' => $this->b->id]))->assertForbidden();
        $this->role('organization_editor');
        $this->get(route('admin.appointments.setup'))->assertOk()->assertSee('data-open-agenda-assistant', false);
        $this->role('organization_viewer');
        $this->get(route('admin.appointments.setup'))->assertOk()->assertSee('Prepara tu Agenda')->assertDontSee('data-open-agenda-assistant', false);
        $this->actingAs(User::factory()->create(['internal_role' => 'commercial_executive']))
            ->get(route('admin.appointments.setup'))->assertForbidden();
    }
}
