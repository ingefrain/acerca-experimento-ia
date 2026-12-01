<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class ProfileMenuTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function profile(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($document);
    }

    public function test_single_company_profile_is_in_header_and_has_authorized_actions(): void
    {
        $this->actingAs($this->client);
        $response = $this->get('/admin/dashboard')->assertOk()->assertDontSee('class="tenant-context"', false);
        $dom = $this->profile($response->getContent());
        $this->assertSame(1, $dom->query('//header//details[@class="profile-menu"]')->length);
        $this->assertStringContainsString($this->a->name, $dom->query('//header//summary')->item(0)->textContent);
        $this->assertSame(1, $dom->query('//header//a[@href="'.route('admin.account').'"]')->length);
        $this->assertSame(1, $dom->query('//header//a[@href="'.route('admin.members.index', $this->a).'"]')->length);
        $this->assertSame(1, $dom->query('//header//form[@method="POST"][@action="'.route('logout').'"]//input[@name="_token"]')->length);
        $response->assertDontSee('Cambiar empresa');
        $this->get('/admin/account')->assertOk()->assertDontSee('id="context-org"', false);
    }

    public function test_only_active_memberships_enable_company_switch_and_existing_switch_still_works(): void
    {
        $this->actingAs($this->client);
        $this->b->users()->attach($this->client, ['role' => 'organization_viewer', 'is_active' => false]);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('Cambiar empresa');
        $this->b->users()->updateExistingPivot($this->client->id, ['is_active' => true]);
        $this->get('/admin/dashboard')->assertOk()->assertSee(route('admin.account').'#change-company');
        $this->get('/admin/account')->assertOk()->assertSee('id="change-company"', false)->assertSee('id="context-org"', false);
        $this->post('/admin/context', ['organization_id' => $this->b->id])->assertRedirect();
        $dom = $this->profile($this->get('/admin/dashboard')->assertOk()->getContent());
        $this->assertStringContainsString($this->b->name, $dom->query('//header//summary')->item(0)->textContent);
        $this->assertSame(0, $dom->query('//header//a[contains(@href,"/users")]')->length);
    }

    public function test_editor_cannot_see_users_action_and_logout_remains_post(): void
    {
        $this->role('organization_editor');
        $this->actingAs($this->client);
        $dom = $this->profile($this->get('/admin/account')->assertOk()->getContent());
        $this->assertSame(0, $dom->query('//header//a[@href="'.route('admin.members.index', $this->a).'"]')->length);
        $this->get(route('admin.members.index', $this->a))->assertForbidden();
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }
}
