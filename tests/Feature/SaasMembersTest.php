<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SaasMembersTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    private function fields(array $overrides = []): array
    {
        return $overrides + ['name' => 'Nuevo cliente', 'email' => 'nuevo@example.test', 'role' => 'organization_editor'];
    }

    public function test_organization_admin_creates_hashed_user_and_manages_membership_only(): void
    {
        $this->actingAs($this->client);
        $this->post(route('admin.members.store', $this->a), $this->fields(['is_super_admin' => true]))->assertSessionHasErrors('is_super_admin');
        $this->assertDatabaseMissing('users', ['email' => 'nuevo@example.test']);
        $this->post(route('admin.members.store', $this->a), $this->fields())->assertSessionHasNoErrors();
        $user = User::where('email', 'nuevo@example.test')->firstOrFail();
        $this->assertFalse(Hash::check('Clave!Temporal123', $user->password));
        $this->assertTrue($user->activation_pending);
        $this->assertFalse($user->is_super_admin);
        $this->b->users()->attach($user, ['role' => 'organization_editor', 'is_active' => true]);
        $this->patch(route('admin.members.update', [$this->a, $user->id]), ['role' => 'organization_viewer', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->a->users()->find($user->id)->pivot->is_active);
        $this->assertTrue((bool) $this->b->users()->find($user->id)->pivot->is_active);
        $this->assertTrue($user->fresh()->is_active);
        $this->delete(route('admin.members.destroy', [$this->a, $user->id]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertFalse($this->a->users()->whereKey($user)->exists());
    }

    public function test_members_cannot_escalate_roles_claim_existing_accounts_or_modify_other_tenants(): void
    {
        $other = User::factory()->create();
        $this->b->users()->attach($other, ['role' => 'organization_admin']);
        $this->actingAs($this->client);
        $this->post(route('admin.members.store', $this->a), $this->fields(['role' => 'super_admin']))->assertSessionHasErrors('role');
        $this->post(route('admin.members.store', $this->a), $this->fields(['password' => 'weak', 'password_confirmation' => 'weak']))->assertSessionHasErrors('password');
        $this->post(route('admin.members.store', $this->a), $this->fields(['email' => $other->email]))->assertSessionHasErrors('email');
        $this->post(route('admin.members.store', $this->a), ['user_id' => $other->id, 'role' => 'organization_admin'])->assertForbidden();
        $this->patch(route('admin.members.update', [$this->b, $other->id]), ['role' => 'organization_viewer', 'is_active' => 0])->assertNotFound();
        $this->delete(route('admin.members.destroy', [$this->a, $other->id]))->assertNotFound();
        $this->role('organization_editor');
        $this->post(route('admin.members.store', $this->a), $this->fields())->assertForbidden();
    }

    public function test_super_admin_can_assign_existing_user_but_last_admin_and_self_are_protected(): void
    {
        $this->actingAs($this->client);
        $this->delete(route('admin.members.destroy', [$this->a, $this->client->id]))->assertStatus(422);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post(route('admin.members.store', $this->b), ['user_id' => $this->client->id, 'role' => 'organization_admin'])->assertSessionHasNoErrors();
        $this->patch(route('admin.members.update', [$this->a, $this->client->id]), ['role' => 'organization_viewer', 'is_active' => 1])->assertSessionHasErrors('role');
        $this->delete(route('admin.members.destroy', [$this->a, $this->client->id]))->assertSessionHasErrors('role');
    }

    public function test_business_admin_cannot_change_internal_notes_or_operating_status(): void
    {
        $this->a->update(['notes' => 'PRIVADO']);
        $this->actingAs($this->client);
        $this->get(route('admin.organizations.show', $this->a))->assertOk()->assertDontSee('PRIVADO');
        $this->get(route('admin.organizations.edit', $this->a))->assertOk()->assertDontSee('PRIVADO');
        $this->put(route('admin.organizations.update', $this->a), ['name' => 'Mi negocio actualizado', 'is_active' => 0, 'notes' => 'Manipulado'])->assertSessionHasNoErrors();
        $this->put(route('admin.organizations.update', $this->a), ['name' => 'Otro nombre', 'slug' => 'slug-manipulado', 'is_active' => 0])->assertSessionHasErrors('slug');
        $this->assertTrue($this->a->fresh()->is_active);
        $this->assertSame('PRIVADO', $this->a->fresh()->notes);
        $this->assertSame('Mi negocio actualizado', $this->a->fresh()->name);
        $this->assertSame('negocio-a', $this->a->fresh()->slug);
    }
}
