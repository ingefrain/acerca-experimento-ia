<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SmartLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartLinkRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function createSmartLink(array $attributes = []): SmartLink
    {
        $organization = Organization::create([
            'name' => 'Café de prueba',
            'slug' => 'cafe-de-prueba',
        ]);

        return SmartLink::create(array_merge([
            'organization_id' => $organization->id,
            'code' => 'A0001',
            'name' => 'Reseñas',
            'destination_url' => 'https://www.google.com/',
            'is_active' => true,
        ], $attributes));
    }

    public function test_active_link_redirects_and_records_one_visit(): void
    {
        $link = $this->createSmartLink();

        $this->withHeaders([
            'User-Agent' => 'ACERCA Test Agent',
            'Referer' => 'https://example.com/',
        ])->get('/t/A0001')->assertStatus(302)->assertRedirect('https://www.google.com/');

        $this->assertDatabaseCount('analytics_events', 1);
        $this->assertDatabaseHas('analytics_events', [
            'organization_id' => $link->organization_id,
            'smart_link_id' => $link->id,
            'event_type' => 'visit',
            'source' => null,
            'user_agent' => 'ACERCA Test Agent',
            'referrer' => 'https://example.com/',
            'ip_hash' => null,
        ]);
        $this->assertNotNull($link->analyticsEvents()->first()->created_at);
    }

    public function test_nfc_source_is_recorded(): void
    {
        $this->createSmartLink();

        $this->get('/t/A0001?s=nfc')->assertStatus(302);

        $this->assertDatabaseHas('analytics_events', ['source' => 'nfc']);
    }

    public function test_qr_source_is_recorded(): void
    {
        $this->createSmartLink();

        $this->get('/t/A0001?s=qr')->assertStatus(302);

        $this->assertDatabaseHas('analytics_events', ['source' => 'qr']);
    }

    public function test_unknown_source_is_ignored(): void
    {
        $this->createSmartLink();

        $this->get('/t/A0001?s=email')->assertStatus(302);

        $this->assertDatabaseHas('analytics_events', ['source' => null]);
    }

    public function test_unknown_code_returns_404_without_recording_a_visit(): void
    {
        $this->get('/t/MISSING')->assertNotFound();

        $this->assertDatabaseCount('analytics_events', 0);
    }

    public function test_inactive_link_returns_410_without_redirect_or_visit(): void
    {
        $this->createSmartLink(['is_active' => false]);

        $this->get('/t/A0001')
            ->assertStatus(410)
            ->assertSeeText('Este enlace no está disponible actualmente.');

        $this->assertDatabaseCount('analytics_events', 0);
    }
}
