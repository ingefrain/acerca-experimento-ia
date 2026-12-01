<?php

namespace Tests\Postgres;

use App\Attendance\EmployeeAccess;
use App\Models\EmployeeAccessGrant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesEmployeeAccess;
use Tests\Support\Da01aPostgresEnvironment;
use Tests\TestCase;

class EmployeeAccessPostgresTest extends TestCase
{
    use CreatesEmployeeAccess, DatabaseMigrations;

    private array $workers = [];

    protected function setUp(): void
    {
        if (! getenv('DA01A_PG_MANIFEST') && ! getenv('DA01B_PG_MANIFEST') && ! getenv('LABOR502_PG_MANIFEST')) $this->markTestSkipped('Requires the dedicated disposable PostgreSQL runner.');
        parent::setUp();
        $this->employeeFixtures();
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) if ($worker->isRunning()) $worker->stop(0);
        parent::tearDown();
    }

    private function worker(string $operation, int $actor, int $organization, array $extra = []): Process
    {
        $name = 'da01a_'.bin2hex(random_bytes(5));
        $input = $extra + ['name' => $name, 'operation' => $operation, 'actor' => $actor,
            'organization' => $organization, 'organizations' => [$this->employerA->id, $this->employerB->id]];
        $worker = new Process([PHP_BINARY, base_path('tests/Support/employee-access-pg-worker.php'), json_encode($input)], base_path(), null, null, 25);
        $this->workers[] = $worker;
        $worker->start();
        $deadline = microtime(true) + 10;
        do {
            // PostgreSQL caches activity statistics within this holding transaction.
            DB::select('SELECT pg_stat_clear_snapshot()');
            $waiting = DB::selectOne('SELECT count(*) n FROM pg_stat_activity WHERE application_name = ? AND wait_event_type = ?', [$name, 'Lock'])->n;
            if ($waiting > 0) { $this->assertTrue($worker->isRunning(), 'Independent worker is waiting for a database lock.'); return $worker; }
            if (! $worker->isRunning()) $this->fail('Worker ended before taking a lock: '.$worker->getOutput().$worker->getErrorOutput());
            usleep(20000);
        } while (microtime(true) < $deadline);
        $this->fail('Worker did not reach the expected PostgreSQL lock.');
    }

    private function workerStatus(Process $worker): int
    {
        $worker->wait();
        $this->assertSame(0, $worker->getExitCode(), $worker->getOutput().$worker->getErrorOutput());
        return json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR)['status'];
    }

    private function holdOrganization(): void
    {
        DB::beginTransaction();
        DB::table('organizations')->where('id', $this->employerA->id)->lockForUpdate()->first();
    }

    public function test_schema_constraints_indexes_and_migration_round_trip(): void
    {
        $tables = ['employee_access_managers', 'employee_access_grants', 'employee_access_events'];
        $constraints = DB::select("SELECT c.contype, c.convalidated FROM pg_constraint c JOIN pg_class t ON t.oid=c.conrelid
            JOIN pg_namespace n ON n.oid=t.relnamespace WHERE n.nspname='public' AND t.relname IN (?,?,?)", $tables);
        $this->assertCount(10, array_filter($constraints, fn ($c) => $c->contype === 'f'));
        $this->assertCount(6, array_filter($constraints, fn ($c) => $c->contype === 'c'));
        foreach ($constraints as $constraint) $this->assertTrue($constraint->convalidated);
        $indexes = DB::select("SELECT indexname, indexdef FROM pg_indexes WHERE schemaname='public' AND tablename IN (?,?,?)", $tables);
        $this->assertCount(12, $indexes);
        $this->assertContains('l502_grant_identity', array_column($indexes, 'indexname'));
        foreach (['eam_org_user_unique', 'eag_org_user_unique', 'eag_org_id_unique', 'eae_grant_revision_unique', 'eam_user_access', 'eag_user_access', 'eag_org_status', 'eae_org_time'] as $name) {
            $this->assertContains($name, array_column($indexes, 'indexname'));
        }
        $grant = $this->accessGrant($this->employee, $this->employerA);
        $event = (array) DB::table('employee_access_events')->where('grant_id', $grant->id)->first(); unset($event['id']);
        $manager = (array) DB::table('employee_access_managers')->first(); unset($manager['id']);
        $cases = [
            [fn () => DB::table('employee_access_events')->insert($event), '23505'],
            [fn () => DB::table('employee_access_managers')->insert($manager), '23505'],
            [fn () => DB::table('employee_access_events')->insert(array_replace($event, ['revision' => 2, 'actor_user_id' => 999999])), '23503'],
            [fn () => DB::table('employee_access_grants')->where('id', $grant->id)->update(['user_id' => 999999]), '23503'],
            [fn () => DB::table('employee_access_events')->where('grant_id', $grant->id)->update(['revision' => 0]), '23514'],
            [fn () => DB::table('employee_access_grants')->where('id', $grant->id)->update(['accepted_revision' => 2]), '23514'],
            [fn () => DB::table('employee_access_grants')->where('id', $grant->id)->update(['accepted_at' => null]), '23514'],
        ];
        foreach ($cases as [$operation, $sqlstate]) {
            try { DB::transaction($operation); $this->fail('Expected PostgreSQL integrity failure.'); }
            catch (\Illuminate\Database\QueryException $e) { $this->assertSame($sqlstate, $e->errorInfo[0]); }
        }
        $this->assertSame('read committed', DB::selectOne('SHOW transaction_isolation')->transaction_isolation);
        foreach (array_reverse(glob(database_path('migrations/2026_11_29_0000{15,16,17,18}_*.php'), GLOB_BRACE)) as $file) (require $file)->down();
        // Remove the empty additive dependents first; preserve the original A round-trip assertions.
        foreach (array_reverse(glob(database_path('migrations/2026_11_28_0000{09,10,11,12,13,14}_*.php'), GLOB_BRACE)) as $file) (require $file)->down();
        $migration = require database_path('migrations/2026_11_28_000001_create_employee_access_tables.php');
        $migration->down();
        foreach ($tables as $table) $this->assertFalse(Schema::hasTable($table));
        $migration->up();
        foreach ($tables as $table) $this->assertTrue(Schema::hasTable($table));
        // Restore dependents so DatabaseMigrations can roll back its complete recorded batch.
        foreach (glob(database_path('migrations/2026_11_28_0000{09,10,11,12,13,14}_*.php'), GLOB_BRACE) as $file) (require $file)->up();
        foreach (glob(database_path('migrations/2026_11_29_0000{15,16,17,18}_*.php'), GLOB_BRACE) as $file) (require $file)->up();
    }

    public function test_runner_rejects_wrong_database_host_role_and_overrides(): void
    {
        $valid = DB::connection()->getConfig();
        foreach (['acerca_dev', 'acerca_sandbox', 'acerca_prod', 'acerca_test', 'other_development'] as $database) $cases[] = ['database' => $database];
        $cases = [...$cases, ['host' => 'localhost'], ['port' => '5432'], ['username' => 'postgres'], ['search_path' => 'other'], ['url' => 'pgsql://wrong'], ['read' => ['host' => '127.0.0.1']]];
        foreach ($cases as $case) {
            try { Da01aPostgresEnvironment::assertConnection(array_replace($valid, $case)); $this->fail('Unsafe connection accepted.'); }
            catch (\RuntimeException) { $this->addToAssertionCount(1); }
        }
        $identity = Da01aPostgresEnvironment::verify(DB::connection()->getPdo());
        $this->assertFalse($identity['rolsuper']);
        $this->assertFalse((bool) DB::selectOne("SELECT has_database_privilege(current_user, 'postgres', 'CONNECT') allowed")->allowed);
        $this->assertFalse((bool) DB::selectOne("SELECT has_schema_privilege(current_user, 'da01a_guard', 'CREATE') allowed")->allowed);
    }

    public function test_concurrent_proposals_create_exactly_one_grant_and_event(): void
    {
        $this->holdOrganization();
        try {
            $a = $this->worker('propose', $this->responsible->id, $this->employerA->id, ['target' => $this->dual->id]);
            $b = $this->worker('propose', $this->responsible->id, $this->employerA->id, ['target' => $this->dual->id]);
        } finally { DB::commit(); }
        $this->assertSame([200, 422], [$this->workerStatus($a), $this->workerStatus($b)]);
        $this->assertDatabaseCount('employee_access_grants', 1);
        $this->assertDatabaseCount('employee_access_events', 1);
    }

    public function test_revocation_wins_before_waiting_acceptance_without_resurrection(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA, 'pending_acceptance');
        $args = ['grant' => $grant->id, 'revision' => 1];
        $this->holdOrganization();
        try {
            $revoke = $this->worker('revoke', $this->responsible->id, $this->employerA->id, $args);
            $accept = $this->worker('accept', $this->employee->id, $this->employerA->id, $args);
        } finally { DB::commit(); }
        $this->assertSame([200, 409], [$this->workerStatus($revoke), $this->workerStatus($accept)]);
        $this->assertSame('security_revoked', $grant->fresh()->status);
        $this->assertNull($grant->fresh()->accepted_at);
        $this->assertDatabaseCount('employee_access_events', 2);
    }

    public function test_acceptance_wins_and_stale_revocation_requires_explicit_retry(): void
    {
        $grant = $this->accessGrant($this->employee, $this->employerA, 'pending_acceptance');
        $args = ['grant' => $grant->id, 'revision' => 1];
        $this->holdOrganization();
        try {
            $accept = $this->worker('accept', $this->employee->id, $this->employerA->id, $args);
            $revoke = $this->worker('revoke', $this->responsible->id, $this->employerA->id, $args);
        } finally { DB::commit(); }
        $this->assertSame([200, 409], [$this->workerStatus($accept), $this->workerStatus($revoke)]);
        $this->assertSame('active', $grant->fresh()->status);
        app(EmployeeAccess::class)->change($this->responsible, $this->employerA->id, $grant->id, 2, 'security_revoked');
        $this->assertSame('security_revoked', $grant->fresh()->status);
        $this->assertDatabaseCount('employee_access_events', 3);
        $this->assertSame([1, 2, 3], DB::table('employee_access_events')->where('grant_id', $grant->id)->orderBy('revision')->pluck('revision')->all());
    }

    public function test_manager_revocation_is_rechecked_after_waiting_for_lock(): void
    {
        $this->holdOrganization();
        try {
            $worker = $this->worker('propose', $this->responsible->id, $this->employerA->id, ['target' => $this->dual->id]);
            DB::table('employee_access_managers')->update(['revoked_at' => now()]);
        } finally { DB::commit(); }
        $this->assertSame(403, $this->workerStatus($worker));
        $this->assertDatabaseCount('employee_access_grants', 0);
        $this->assertDatabaseCount('employee_access_events', 0);
    }

    public function test_membership_removal_is_rechecked_after_waiting_for_lock(): void
    {
        $this->holdOrganization();
        try {
            $worker = $this->worker('propose', $this->responsible->id, $this->employerA->id, ['target' => $this->dual->id]);
            DB::table('organization_user')->where('user_id', $this->responsible->id)->delete();
        } finally { DB::commit(); }
        $this->assertSame(403, $this->workerStatus($worker));
        $this->assertDatabaseCount('employee_access_events', 0);
    }

    public function test_global_password_lock_serializes_changes_from_two_organizations(): void
    {
        $this->accessGrant($this->employee, $this->employerA);
        $this->accessGrant($this->employee, $this->employerB);
        DB::beginTransaction();
        DB::table('users')->where('id', $this->employee->id)->lockForUpdate()->first();
        try {
            $a = $this->worker('password', $this->employee->id, $this->employerA->id);
            $b = $this->worker('password', $this->employee->id, $this->employerB->id);
        } finally { DB::commit(); }
        $this->assertSame([200, 422], [$this->workerStatus($a), $this->workerStatus($b)]);
        $this->assertTrue(Hash::check('ConcurrentPassword2026', $this->employee->fresh()->password));
        $this->assertDatabaseCount('employee_access_events', 2);
    }
}
