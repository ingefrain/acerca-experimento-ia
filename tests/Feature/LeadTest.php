<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana López',
            'business_name' => 'Café Azul',
            'phone' => '+525512345678',
            'email' => 'ana@example.test',
            'city' => 'Guadalajara',
            'interested_service' => 'menu',
            'message' => 'Quiero conocer los menús.',
            'consent' => '1',
            'company_website' => '',
        ], $overrides);
    }

    public function test_landing_shows_contact_form(): void
    {
        $this->get('/')->assertOk()->assertSee('action="'.route('contact.store').'"', false)
            ->assertSee('name="consent"', false)->assertSee('name="company_website"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_valid_form_creates_website_lead_and_confirms_on_landing(): void
    {
        $this->post('/contact', $this->payload(), ['Referer' => route('landing')])
            ->assertRedirect(route('landing').'#contacto');

        $lead = Lead::sole();
        $this->assertSame('website', $lead->source);
        $this->assertSame('new', $lead->status);
        $this->assertSame('menu', $lead->interested_service);
        $this->assertNotEmpty($lead->metadata['consented_at']);
        $this->assertSame(route('landing'), $lead->metadata['landing_url']);
        $this->assertArrayNotHasKey('ip', $lead->metadata);
        $this->get('/')->assertSee('Gracias. Recibimos tu información');
    }

    public function test_required_name_and_phone_are_validated_and_old_input_is_preserved(): void
    {
        $this->post('/contact', $this->payload(['name' => '', 'phone' => '']))
            ->assertRedirect(route('landing').'#contacto')->assertSessionHasErrors(['name', 'phone']);
        $this->assertDatabaseCount('leads', 0);
        $this->get('/')->assertSee('value="Café Azul"', false)->assertSee('lead-name-error');
    }

    public function test_invalid_email_and_service_are_rejected(): void
    {
        $this->post('/contact', $this->payload(['email' => 'invalid', 'interested_service' => 'secret']))
            ->assertSessionHasErrors(['email', 'interested_service']);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_consent_is_required(): void
    {
        $this->post('/contact', $this->payload(['consent' => null]))->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_honeypot_blocks_submission(): void
    {
        $this->post('/contact', $this->payload(['company_website' => 'https://spam.example']))
            ->assertSessionHasErrors('company_website');
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_sixth_submission_per_minute_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/contact', $this->payload(['phone' => "+52551234567{$attempt}"]))
                ->assertRedirect(route('landing').'#contacto');
        }

        $this->post('/contact', $this->payload())->assertStatus(429);
        $this->assertDatabaseCount('leads', 5);
    }

    public function test_admin_leads_require_authentication(): void
    {
        $lead = Lead::create(['name' => 'Ana', 'phone' => '+525512345678']);
        $this->get('/admin/leads')->assertRedirect(route('login'));
        $this->get("/admin/leads/{$lead->id}")->assertRedirect(route('login'));
        $this->patch("/admin/leads/{$lead->id}/status", ['status' => 'closed'])->assertRedirect(route('login'));
    }

    public function test_admin_listing_detail_and_status_change_work(): void
    {
        $lead = Lead::create(['name' => 'Ana', 'phone' => '+525512345678', 'email' => 'ana@example.test', 'interested_service' => 'menu']);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get('/admin/leads')->assertOk()->assertSee('Ana')->assertSee('Menú digital');
        $this->get("/admin/leads/{$lead->id}")->assertOk()->assertSee('https://wa.me/525512345678')->assertSee('mailto:ana@example.test');
        $this->patch("/admin/leads/{$lead->id}/status", ['status' => 'contacted'])->assertRedirect(route('admin.leads.show', $lead));
        $this->assertSame('contacted', $lead->fresh()->status);
        $this->patch("/admin/leads/{$lead->id}/status", ['status' => 'invalid'])->assertSessionHasErrors('status');
    }

    public function test_filters_search_service_status_and_keep_query_on_pagination(): void
    {
        Lead::create(['name' => 'Ana', 'business_name' => 'Café Azul', 'phone' => '111', 'email' => 'ana@example.test', 'interested_service' => 'menu', 'status' => 'new']);
        Lead::create(['name' => 'Luis', 'business_name' => 'Tienda Roja', 'phone' => '222', 'email' => 'luis@example.test', 'interested_service' => 'reviews', 'status' => 'closed']);
        $this->actingAs(User::factory()->superAdmin()->create());

        foreach (['Ana', 'Café Azul', '111', 'ana@example.test'] as $term) {
            $this->get('/admin/leads?q='.urlencode($term))->assertOk()->assertSee('Ana')->assertDontSee('Tienda Roja');
        }
        $this->get('/admin/leads?service=menu&status=new')->assertOk()->assertSee('Café Azul')->assertDontSee('Tienda Roja');
        $this->get('/admin/leads?service=reviews&status=closed')->assertOk()->assertSee('Tienda Roja')->assertDontSee('Café Azul');
    }

    public function test_dashboard_shows_new_leads_count(): void
    {
        Lead::create(['name' => 'Ana', 'phone' => '111']);
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/dashboard')->assertOk()->assertSee('Leads nuevos');
    }

    public function test_filtered_leads_are_paginated_twenty_per_page(): void
    {
        for ($number = 1; $number <= 21; $number++) {
            Lead::forceCreate(['name' => "Persona {$number}", 'phone' => (string) $number, 'interested_service' => 'menu', 'created_at' => now()->subMinutes($number)]);
        }
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->get('/admin/leads?service=menu')->assertOk()
            ->assertSee('service=menu&amp;page=2', false);
        $this->get('/admin/leads?service=menu&page=2')->assertOk()
            ->assertSee('Persona 21')->assertDontSee('Persona 1</span>', false);
    }
}
