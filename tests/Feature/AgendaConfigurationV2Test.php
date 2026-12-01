<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use App\Models\WorkingHour;
use App\Services\AgendaSetupService;
use App\Services\AppointmentAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AgendaConfigurationV2Test extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->contractSolutions(['appointments']);
        $this->a->currentSubscription()->first()->solutions()->first()->update(['limits' => ['staff_count' => 3]]);
    }

    public function test_week_editor_is_in_modal_below_summary_with_unselected_days(): void
    {
        $response = $this->actingAs($this->client)->get(route('admin.appointments.setup'))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $form = '//dialog[@id="agenda-week-dialog"]//form[@id="agenda-week-form"]';
        $this->assertSame(1, $xpath->query($form)->length);
        $this->assertSame(7, $xpath->query($form.'//input[@name="days[]"]')->length);
        $this->assertSame(0, $xpath->query($form.'//input[@name="days[]"][@checked]')->length);
        $this->assertSame(2, $xpath->query('//div[@class="agenda-week-actions"]/button')->length);
        $this->assertSame(1, $xpath->query('//div[@class="agenda-week-summary"]/following-sibling::div[@class="agenda-week-actions"]')->length);
        $this->assertSame(0, $xpath->query('//dialog[@open]')->length);
    }

    public function test_confirmation_settings_are_scoped_authorized_and_require_email_infrastructure(): void
    {
        $url = route('admin.appointments.confirmation-settings');
        $data = ['organization_id' => $this->a->id, 'requires_customer_confirmation' => 1];
        $this->actingAs($this->client)->put($url, $data)->assertSessionHasErrors('requires_customer_confirmation');
        $this->assertFalse($this->a->fresh()->requires_customer_confirmation);
        config(['notifications.email_enabled' => true]);
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->assertTrue($this->a->fresh()->requires_customer_confirmation);
        $this->assertFalse($this->b->fresh()->requires_customer_confirmation);
        $this->put($url, array_replace($data, ['organization_id' => $this->b->id]))->assertForbidden();
        $this->role('organization_viewer');
        $this->put($url, array_replace($data, ['requires_customer_confirmation' => 0]))->assertForbidden();
        $this->assertTrue($this->a->fresh()->requires_customer_confirmation);
        $this->role('organization_admin');
        config(['notifications.email_enabled' => false]);
        $this->put($url, array_replace($data, ['requires_customer_confirmation' => 0]))->assertSessionHasNoErrors();
        $this->assertFalse($this->a->fresh()->requires_customer_confirmation);
    }

    private function week(array $overrides = []): array
    {
        return array_replace(['organization_id' => $this->a->id, 'days' => [1, 2, 3, 4, 5],
            'ranges' => [['start_time' => '09:00', 'end_time' => '18:00']]], $overrides);
    }

    private function context(string $section = 'hours'): array
    {
        return ['agenda_setup' => 1, 'organization_id' => $this->a->id, 'selected_staff_id' => $this->ra['staff']->id,
            'setup_branch_id' => null, 'setup_section' => $section];
    }

    private function save(array $data)
    {
        return $this->actingAs($this->client)->put(route('admin.staff.week.update', $this->ra['staff']), $data);
    }

    public function test_weekdays_are_saved_in_one_request_and_weekend_is_closed(): void
    {
        $this->save($this->week())->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 3, 4, 5], $this->ra['staff']->workingHours()->orderBy('day_of_week')->pluck('day_of_week')->all());
        $this->assertSame(5, $this->ra['staff']->workingHours()->where('start_time', '09:00:00')->where('end_time', '18:00:00')->count());
        $this->get(route('admin.appointments.setup'))->assertOk()->assertSee('Sábado')->assertSee('Domingo')->assertSee('Cerrado');
    }

    public function test_replacement_requires_confirmation_and_preserves_unselected_days(): void
    {
        $this->save($this->week())->assertSessionHasNoErrors();
        $friday = $this->ra['staff']->workingHours()->where('day_of_week', 5)->firstOrFail();
        $change = $this->week(['days' => [2], 'ranges' => [['start_time' => '10:00', 'end_time' => '14:00']]]);
        $this->save($change)->assertSessionHasErrors('replace_existing');
        $this->assertDatabaseHas('working_hours', ['staff_member_id' => $this->ra['staff']->id, 'day_of_week' => 2, 'start_time' => '09:00:00']);
        $this->save($change + ['replace_existing' => 1])->assertSessionHasNoErrors();
        $this->assertSame(5, $this->ra['staff']->workingHours()->count());
        $this->assertDatabaseHas('working_hours', ['id' => $friday->id]);
        $this->assertDatabaseHas('working_hours', ['staff_member_id' => $this->ra['staff']->id, 'day_of_week' => 2, 'start_time' => '10:00:00']);
    }

    public function test_failure_on_second_day_rolls_back_first_day_and_deleted_rows(): void
    {
        $this->save($this->week(['days' => [1]]))->assertSessionHasNoErrors();
        $branch = $this->a->branches()->create(['name' => 'Centro', 'slug' => 'centro']);
        $this->ra['staff']->workingHours()->create(['organization_id' => $this->a->id, 'branch_id' => $branch->id,
            'day_of_week' => 2, 'start_time' => '12:00:00', 'end_time' => '14:00:00', 'is_active' => true]);
        $before = WorkingHour::orderBy('id')->get()->toArray();
        $this->save($this->week(['days' => [1, 2], 'replace_existing' => 1]))->assertSessionHasErrors('ranges');
        $this->assertSame($before, WorkingHour::orderBy('id')->get()->toArray());
    }

    public function test_invalid_day_rejects_entire_set(): void
    {
        $this->save($this->week(['days' => [1, 2, 8]]))->assertSessionHasErrors('days.2');
        $this->assertDatabaseCount('working_hours', 0);
    }

    public function test_break_splits_each_day_into_two_ranges(): void
    {
        $this->save($this->week(['ranges' => [['start_time' => '09:00', 'end_time' => '18:00', 'break_start' => '14:00', 'break_end' => '15:00']]]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('working_hours', 10);
        foreach (range(1, 5) as $day) {
            $this->assertDatabaseHas('working_hours', ['day_of_week' => $day, 'start_time' => '09:00:00', 'end_time' => '14:00:00']);
            $this->assertDatabaseHas('working_hours', ['day_of_week' => $day, 'start_time' => '15:00:00', 'end_time' => '18:00:00']);
        }
    }

    public function test_break_outside_or_consuming_the_range_is_rejected(): void
    {
        foreach ([['08:00', '10:00'], ['09:00', '18:00'], ['14:00', '19:00'], ['15:00', '14:00']] as [$start, $end]) {
            $this->save($this->week(['ranges' => [['start_time' => '09:00', 'end_time' => '18:00', 'break_start' => $start, 'break_end' => $end]]]))->assertSessionHasErrors('ranges.0.break_start');
            $this->assertDatabaseCount('working_hours', 0);
        }
    }

    public function test_additional_ranges_and_closed_days(): void
    {
        $this->save($this->week(['ranges' => [['start_time' => '09:00', 'end_time' => '13:00'], ['start_time' => '16:00', 'end_time' => '20:00']]]))->assertSessionHasNoErrors();
        $this->save($this->week(['days' => [5], 'closed' => 1, 'replace_existing' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(8, $this->ra['staff']->workingHours()->count());
        $this->assertFalse($this->ra['staff']->workingHours()->where('day_of_week', 5)->exists());
    }

    public function test_overlapping_or_reversed_ranges_are_rejected(): void
    {
        $this->save($this->week(['ranges' => [['start_time' => '09:00', 'end_time' => '13:00'], ['start_time' => '12:00', 'end_time' => '20:00']]]))->assertSessionHasErrors('ranges');
        $this->save($this->week(['ranges' => [['start_time' => '18:00', 'end_time' => '09:00']]]))->assertSessionHasErrors('ranges.0.end_time');
        $this->assertDatabaseCount('working_hours', 0);
    }

    public function test_future_appointment_blocks_invalid_change_and_valid_change_preserves_it(): void
    {
        $this->save($this->week())->assertSessionHasNoErrors();
        $hours = WorkingHour::orderBy('id')->get()->toArray();
        $appointment = $this->ra['appointments']->fresh()->toArray();
        $this->save($this->week(['replace_existing' => 1, 'ranges' => [['start_time' => '11:00', 'end_time' => '18:00']]]))
            ->assertSessionHasErrors(['start_time' => 'Este horario no puede aplicarse porque existen citas futuras fuera del nuevo rango.']);
        $this->assertSame($hours, WorkingHour::orderBy('id')->get()->toArray());
        $this->save($this->week(['replace_existing' => 1, 'ranges' => [['start_time' => '10:00', 'end_time' => '17:00']]]))->assertSessionHasNoErrors();
        $this->assertSame($appointment, $this->ra['appointments']->fresh()->toArray());
    }

    public function test_break_cannot_cut_through_confirmed_appointment(): void
    {
        $this->ra['appointments']->update(['status' => 'confirmed']);
        $this->save($this->week(['ranges' => [['start_time' => '09:00', 'end_time' => '18:00', 'break_start' => '10:00', 'break_end' => '11:00']]]))->assertSessionHasErrors('start_time');
        $this->assertDatabaseCount('working_hours', 0);
    }

    public function test_structural_duration_and_public_slots_share_alignment(): void
    {
        $staff = $this->ra['staff'];
        $service = $this->ra['services'];
        $hour = $staff->workingHours()->create(['organization_id' => $this->a->id, 'day_of_week' => 2,
            'start_time' => '09:10:00', 'end_time' => '09:40:00', 'is_active' => true]);
        $availability = app(AppointmentAvailabilityService::class);
        $setup = app(AgendaSetupService::class);
        $this->assertFalse($setup->status($this->a)['ready']);
        $this->assertSame([], $availability->slots($this->a->id, $service->id, $staff->id, null, '2026-10-06'));
        $hour->update(['end_time' => '09:45:00']);
        $this->assertTrue($setup->status($this->a)['ready']);
        $this->assertSame(['09:15'], $availability->slots($this->a->id, $service->id, $staff->id, null, '2026-10-06'));
        $service->update(['duration_minutes' => 90]);
        $this->assertFalse($setup->status($this->a)['ready']);
        $this->assertSame([], $availability->slots($this->a->id, $service->id, $staff->id, null, '2026-10-06'));
    }

    public function test_tenant_manipulation_and_foreign_staff_and_branch_are_rejected(): void
    {
        $this->save($this->week(['organization_id' => $this->b->id]))->assertForbidden();
        $this->put(route('admin.staff.week.update', $this->rb['staff']), $this->week())->assertNotFound();
        $branch = $this->b->branches()->create(['name' => 'Otra', 'slug' => 'otra']);
        $this->save($this->week(['branch_id' => $branch->id]))->assertSessionHasErrors('branch_id');
        $this->assertDatabaseCount('working_hours', 0);
        $this->get(route('admin.appointments.setup', ['staff_member_id' => $this->rb['staff']->id]))->assertNotFound();
        $this->get(route('admin.appointments.setup', ['branch_id' => $branch->id]))->assertNotFound();
    }

    public function test_context_is_preserved_for_client_and_super_admin(): void
    {
        foreach ([$this->client, User::factory()->superAdmin()->create()] as $user) {
            $this->actingAs($user)->put(route('admin.staff.week.update', $this->ra['staff']), $this->week(['replace_existing' => 1]) + $this->context())
                ->assertSessionHasNoErrors()->assertRedirect(route('admin.appointments.setup', ['organization_id' => $this->a->id,
                    'staff_member_id' => $this->ra['staff']->id, 'section' => 'hours']).'#hours');
        }
    }

    public function test_context_cannot_point_at_foreign_staff_even_for_super_admin(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())->put(route('admin.staff.week.update', $this->ra['staff']),
            $this->week() + array_replace($this->context(), ['selected_staff_id' => $this->rb['staff']->id]))->assertSessionHasErrors('selected_staff_id');
        $this->assertDatabaseCount('working_hours', 0);
    }

    public function test_resource_creation_and_edit_stay_in_configuration_with_assignments(): void
    {
        $this->actingAs($this->client);
        $this->post(route('admin.services.store'), ['name' => 'Tinte', 'duration_minutes' => 90, 'is_active' => 1] + $this->context('services'))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.appointments.setup', ['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id, 'section' => 'services']).'#services');
        $service = $this->a->services()->where('name', 'Tinte')->firstOrFail();
        $this->post(route('admin.staff.store'), ['name' => 'María', 'is_active' => 1, 'assigned_ids' => [$service->id]] + $this->context('professionals'))->assertSessionHasNoErrors();
        $staff = $this->a->staffMembers()->where('name', 'María')->firstOrFail();
        $this->assertSame([$service->id], $staff->services->modelKeys());
        $this->get(route('admin.appointments.setup', ['staff_member_id' => $staff->id]))->assertOk()->assertSee('Tinte')->assertSee('María')->assertSee('Guardar profesional y servicios');
        $this->put(route('admin.staff.update', $staff), ['name' => 'María', 'is_active' => 1] + $this->context('professionals'))->assertSessionHasNoErrors();
        $this->assertCount(0, $staff->fresh()->services);
    }

    public function test_preview_equals_public_slots_and_writes_nothing(): void
    {
        $this->save($this->week())->assertSessionHasNoErrors();
        $before = Appointment::orderBy('id')->get()->toArray();
        $data = ['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id,
            'preview_service_id' => $this->ra['services']->id, 'preview_date' => '2026-10-05'];
        $expected = app(AppointmentAvailabilityService::class)->slots($this->a->id, $data['preview_service_id'], $data['staff_member_id'], null, $data['preview_date']);
        $this->get(route('admin.appointments.setup', $data))->assertOk()->assertViewHas('previewSlots', $expected)->assertDontSee('5500000000');
        $public = $this->get(route('booking.show', ['organizationSlug' => $this->a->slug, 'staff_member_id' => $data['staff_member_id'], 'service_id' => $data['preview_service_id'], 'date' => $data['preview_date']]))->assertOk();
        $public->assertViewHas('slots', $expected);
        $this->assertSame($before, Appointment::orderBy('id')->get()->toArray());
        $this->assertNull(data_get($this->a->fresh()->setup_verifications, 'appointments.verified_at'));
    }

    public function test_validation_returns_to_context_and_retains_input(): void
    {
        $url = route('admin.appointments.setup', ['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id, 'section' => 'hours']);
        $this->actingAs($this->client)->from($url)->put(route('admin.staff.week.update', $this->ra['staff']), $this->week(['days' => [8]]) + $this->context())
            ->assertRedirect($url)->assertSessionHasInput('selected_staff_id', $this->ra['staff']->id)->assertSessionHasInput('setup_section', 'hours')->assertSessionHasErrors('days.0');
    }

    public function test_toggle_and_absences_return_to_the_selected_section(): void
    {
        $this->actingAs($this->client)->post(route('admin.services.toggle', $this->ra['services']), $this->context('services'))->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.appointments.setup', ['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id, 'section' => 'services']).'#services');
        $this->assertFalse($this->ra['services']->fresh()->is_active);
        $this->post(route('admin.staff.blocks.store', $this->ra['staff']), ['starts_at' => '2026-10-06T09:00', 'ends_at' => '2026-10-06T18:00', 'reason' => 'Vacaciones'] + $this->context('options'))->assertSessionHasNoErrors();
        $block = $this->ra['staff']->scheduleBlocks()->firstOrFail();
        $this->delete(route('admin.staff.blocks.destroy', [$this->ra['staff'], $block]), $this->context('options'))->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.appointments.setup', ['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id, 'section' => 'options']).'#options');
        $this->assertDatabaseMissing('schedule_blocks', ['id' => $block->id]);
    }

    public function test_branch_specific_week_preserves_other_branches_and_context(): void
    {
        $center = $this->a->branches()->create(['name' => 'Centro', 'slug' => 'centro']);
        $north = $this->a->branches()->create(['name' => 'Norte', 'slug' => 'norte']);
        $this->ra['appointments']->update(['branch_id' => $center->id]);
        $other = $this->ra['staff']->workingHours()->create(['organization_id' => $this->a->id, 'branch_id' => $north->id,
            'day_of_week' => 6, 'start_time' => '09:00:00', 'end_time' => '12:00:00', 'is_active' => true]);
        $this->save($this->week(['branch_id' => $center->id]) + array_replace($this->context(), ['setup_branch_id' => $center->id]))->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.appointments.setup', ['organization_id' => $this->a->id, 'staff_member_id' => $this->ra['staff']->id, 'branch_id' => $center->id, 'section' => 'hours']).'#hours');
        $this->assertDatabaseHas('working_hours', ['id' => $other->id, 'branch_id' => $north->id]);
        $this->assertSame(5, $this->ra['staff']->workingHours()->where('branch_id', $center->id)->count());
    }

    public function test_read_only_role_cannot_save_week(): void
    {
        $this->role('organization_viewer');
        $this->save($this->week())->assertForbidden();
        $this->get(route('admin.appointments.setup'))->assertOk()->assertDontSee('Aplicar horario');
        $this->assertDatabaseCount('working_hours', 0);
    }

    public function test_contextual_switches_render_and_submit_both_boolean_values(): void
    {
        $this->actingAs($this->client);
        foreach ([true, false] as $active) {
            foreach (['services', 'staff'] as $kind) {
                $resource = $this->ra[$kind];
                $resource->update(['is_active' => $active]);
                $response = $this->get(route('admin.appointments.setup'))->assertOk();
                $dom = new \DOMDocument;
                @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
                $xpath = new \DOMXPath($dom);
                $form = $xpath->query('//form[@action="'.route('admin.'.$kind.'.update', $resource).'"]')->item(0);
                $this->assertNotNull($form);
                $this->assertSame(0, $xpath->query('.//select[@name="is_active"]', $form)->length);
                $hidden = $xpath->query('.//input[@name="is_active"][@type="hidden"]', $form)->item(0);
                $checkbox = $xpath->query('.//input[@name="is_active"][@type="checkbox"][@role="switch"]', $form)->item(0);
                $this->assertSame('0', $hidden->getAttribute('value'));
                $this->assertSame('1', $checkbox->getAttribute('value'));
                $this->assertSame($active, $checkbox->hasAttribute('checked'));
                $this->assertSame(1, $xpath->query('.//label[@for="'.$checkbox->getAttribute('id').'"]', $form)->length);
                // Browser successful controls: the checked checkbox follows the hidden fallback.
                $value = $checkbox->hasAttribute('checked') ? $checkbox->getAttribute('value') : $hidden->getAttribute('value');
                $this->put(route('admin.'.$kind.'.update', $resource), ['organization_id' => $this->a->id,
                    'name' => $resource->name, 'is_active' => $value, 'duration_minutes' => 30])->assertSessionHasNoErrors();
                $this->assertSame($active, $resource->fresh()->is_active);
            }
        }
    }

    public function test_branch_controls_keep_general_and_real_branch_values_distinct(): void
    {
        $this->actingAs($this->client);
        $html = $this->get(route('admin.appointments.setup'))->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $formPath = '//form[@action="'.route('admin.staff.update', $this->ra['staff']).'"]';
        $this->assertSame(0, $xpath->query($formPath.'//select[@name="branch_id"]')->length);
        $this->assertSame('', $xpath->query($formPath.'//input[@name="branch_id"]')->item(0)->getAttribute('value'));

        $branch = $this->a->branches()->create(['name' => 'Centro', 'slug' => 'centro']);
        $foreign = $this->b->branches()->create(['name' => 'Ajena', 'slug' => 'ajena']);
        $html = $this->get(route('admin.appointments.setup'))->assertOk()->getContent();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(2, $xpath->query($formPath.'//select[@name="branch_id"]/option')->length);
        $this->assertSame(1, $xpath->query($formPath.'//option[@value="'.$branch->id.'"]')->length);
        $this->assertSame(0, $xpath->query($formPath.'//option[@value="'.$foreign->id.'"]')->length);

        $this->ra['staff']->update(['branch_id' => $branch->id]);
        $html = $this->get(route('admin.appointments.setup'))->assertOk()->getContent();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//section[@id="hours"]//form[@method="GET"]//select[@name="branch_id"]')->length);
        $this->assertSame((string) $branch->id, $xpath->query('//section[@id="hours"]//form[@method="GET"]//input[@name="branch_id"]')->item(0)->getAttribute('value'));
        $this->put(route('admin.staff.update', $this->ra['staff']), ['organization_id' => $this->a->id,
            'name' => 'Zaid', 'is_active' => 1, 'branch_id' => $foreign->id])->assertSessionHasErrors('branch_id');
        $this->assertSame($branch->id, $this->ra['staff']->fresh()->branch_id);
    }
}
