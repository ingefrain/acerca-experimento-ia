<?php

namespace Tests\Concerns;

use App\Models\EmployeeAccessGrant;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait CreatesEmployeeAccess
{
    protected Organization $employerA;
    protected Organization $employerB;
    protected User $responsible;
    protected User $employee;
    protected User $dual;

    protected function employeeFixtures(): void
    {
        $this->assertIsolatedDatabase();
        if (getenv('DA01A_PG_MANIFEST') || getenv('DA01B_PG_MANIFEST') || getenv('LABOR502_PG_MANIFEST')) {
            \Tests\Support\Da01aPostgresEnvironment::verify(DB::connection()->getPdo());
        } else {
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }
        $this->employerA = Organization::create(['name' => 'Constructora Horizonte · Ficticia', 'slug' => 'da01-horizonte']);
        $this->employerB = Organization::create(['name' => 'Ingeniería del Valle · Ficticia', 'slug' => 'da01-valle']);
        config(['attendance.enabled' => true, 'attendance.organization_ids' => [$this->employerA->id, $this->employerB->id]]);
        $this->responsible = User::factory()->create(['name' => 'Responsable de prueba', 'email' => 'responsable@example.test', 'welcome_seen_at' => now()]);
        $this->employee = User::factory()->create(['name' => 'Ana Torres', 'email' => 'ana@example.test']);
        $this->dual = User::factory()->create(['name' => 'Luis Ramírez', 'email' => 'luis@example.test', 'welcome_seen_at' => now()]);
        $this->employerA->users()->attach($this->responsible, ['role' => 'organization_admin', 'is_active' => true]);
        $this->employerA->users()->attach($this->dual, ['role' => 'organization_admin', 'is_active' => true]);
        DB::table('employee_access_managers')->insert(['organization_id' => $this->employerA->id,
            'user_id' => $this->responsible->id, 'authorized_by' => $this->responsible->id,
            'authorized_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    // Verified fictitious association, only used in an explicitly isolated test database.
    protected function accessGrant(User $user, Organization $organization, string $status = 'active'): EmployeeAccessGrant
    {
        $accepted = $status !== 'pending_acceptance';
        $grant = new EmployeeAccessGrant;
        $grant->forceFill(['organization_id' => $organization->id, 'user_id' => $user->id,
            'created_by' => $this->responsible->id, 'updated_by' => $this->responsible->id,
            'status' => $status, 'revision' => 1, 'accepted_revision' => $accepted ? 1 : null,
            'accepted_at' => $accepted ? now() : null, 'state_changed_at' => now()])->save();
        DB::table('employee_access_events')->insert(['organization_id' => $organization->id,
            'grant_id' => $grant->id, 'actor_user_id' => $accepted ? $user->id : $this->responsible->id,
            'revision' => 1, 'from_status' => null, 'to_status' => $status,
            'reason_code' => $accepted ? 'holder_accepted' : 'fixture_verified', 'created_at' => now()]);
        return $grant;
    }

    protected function personal(User $user, Organization $organization): static
    {
        return $this->actingAs($user)->withSession(['employee_organization_id' => $organization->id]);
    }
}
