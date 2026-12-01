<?php

namespace Tests\Postgres;

use App\Identity\{AccountRecovery,EmployeeInvitations,EmployeeNumbers};
use App\Models\{EmployeeAccessIdentifier,EmployeeAccessInvitation,User};
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesEmployeeIdentity;
use Tests\Support\Da01aPostgresEnvironment;
use Tests\TestCase;

class EmployeeIdentityPostgresTest extends TestCase
{
    use CreatesEmployeeIdentity;
    private array $workers=[];

    protected function setUp(): void
    {
        if (! getenv('DA01B_PG_MANIFEST') && ! getenv('LABOR502_PG_MANIFEST')) $this->markTestSkipped('Requires a new disposable B cluster.');
        parent::setUp();
        Da01aPostgresEnvironment::verify(DB::connection()->getPdo());
        // Committed fixtures are necessary for independent processes; never use a habitual database.
        $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);
        $this->identityFixtures();
    }
    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) if ($worker->isRunning()) $worker->stop(0);
        parent::tearDown();
    }
    private function hold(string $table, array $ids): void
    {
        DB::beginTransaction(); DB::table($table)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
    }
    private function worker(string $op, array $extra=[]): Process
    {
        $name='da01b_'.bin2hex(random_bytes(5));
        $input=$extra+['operation'=>$op,'name'=>$name,'actor'=>$this->responsible->id,'organization'=>$this->employerA->id,
            'organizations'=>[$this->employerA->id,$this->employerB->id]];
        $process=new Process([PHP_BINARY,base_path('tests/Support/employee-identity-pg-worker.php'),json_encode($input)],base_path(),null,null,25);
        $this->workers[]=$process; $process->start(); $deadline=microtime(true)+10;
        do {
            DB::select('SELECT pg_stat_clear_snapshot()');
            if (DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0) {
                $this->assertTrue($process->isRunning()); return $process;
            }
            if (! $process->isRunning()) $this->fail('Worker failed before lock: '.$process->getOutput().$process->getErrorOutput());
            usleep(20000);
        } while (microtime(true)<$deadline);
        $this->fail('Independent worker did not wait for PostgreSQL lock.');
    }
    private function statuses(Process ...$workers): array
    {
        $statuses=[];
        foreach ($workers as $worker) {
            $worker->wait(); $this->assertSame(0,$worker->getExitCode(),$worker->getOutput().$worker->getErrorOutput());
            $statuses[]=json_decode($worker->getOutput(),true,flags:JSON_THROW_ON_ERROR)['status'];
        }
        return $statuses;
    }
    public function test_two_automatic_numbers_are_consecutive_and_unique(): void
    {
        $this->hold('organizations',[$this->employerA->id]);
        try { $a=$this->worker('number'); $b=$this->worker('number'); } finally { DB::commit(); }
        $this->assertSame([200,200],$this->statuses($a,$b));
        $this->assertSame(['001','002'],EmployeeAccessIdentifier::orderBy('id')->pluck('employee_number')->all());
    }
    public function test_automatic_and_manual_number_cannot_claim_same_text(): void
    {
        $this->hold('organizations',[$this->employerA->id]);
        try { $a=$this->worker('number'); $b=$this->worker('number',['number'=>'001']); } finally { DB::commit(); }
        $this->assertSame([200,422],$this->statuses($a,$b));
        $this->assertDatabaseCount('employee_access_identifiers',1);
        EmployeeAccessIdentifier::first()->forceFill(['status'=>'disabled'])->save();
        $this->assertSame('002',app(EmployeeNumbers::class)->reserve($this->responsible,$this->employerA->id)->employee_number);
    }
    public function test_parallel_reissue_keeps_one_pending_invitation(): void
    {
        $id=app(EmployeeNumbers::class)->reserve($this->responsible,$this->employerA->id);
        $this->hold('organizations',[$this->employerA->id]);
        try { $a=$this->worker('issue',['identifier'=>$id->id]); $b=$this->worker('issue',['identifier'=>$id->id]); } finally { DB::commit(); }
        $this->assertSame([200,200],$this->statuses($a,$b));
        $this->assertSame(['revoked','pending'],EmployeeAccessInvitation::orderBy('revision')->pluck('status')->all());
        $this->assertSame([1,2],EmployeeAccessInvitation::orderBy('revision')->pluck('revision')->all());
    }
    public function test_parallel_consumption_creates_one_no_email_account_and_one_grant(): void
    {
        [$inv,$token]=$this->invitation(); $this->hold('organizations',[$this->employerA->id]);
        try { $a=$this->worker('consume',['token'=>$token]); $b=$this->worker('consume',['token'=>$token]); } finally { DB::commit(); }
        $this->assertSame([200,410],$this->statuses($a,$b));
        $this->assertSame(1,User::where('username','concurrente')->whereNull('email')->count());
        $this->assertDatabaseCount('employee_access_grants',1); $this->assertDatabaseCount('employee_access_events',2);
        $this->assertSame('consumed',$inv->fresh()->status);
    }
    public function test_reissue_committed_before_consumption_invalidates_waiting_old_token(): void
    {
        [$inv,$token,$id]=$this->invitation(); $this->hold('organizations',[$this->employerA->id]);
        try { $a=$this->worker('issue',['identifier'=>$id->id]); $b=$this->worker('consume',['token'=>$token]); } finally { DB::commit(); }
        $this->assertSame([200,410],$this->statuses($a,$b));
        $this->assertDatabaseCount('employee_access_grants',0); $this->assertSame('revoked',$inv->fresh()->status);
    }
    public function test_global_username_unique_across_concurrent_tenants(): void
    {
        [, $ta]=$this->invitation(); [, $tb]=$this->invitation($this->employerB);
        $this->hold('organizations',[$this->employerA->id,$this->employerB->id]);
        try { $a=$this->worker('consume',['token'=>$ta]); $b=$this->worker('consume',['token'=>$tb,'organization'=>$this->employerB->id]); } finally { DB::commit(); }
        $statuses=$this->statuses($a,$b); sort($statuses); $this->assertSame([200,422],$statuses);
        $this->assertSame(1,User::where('username','concurrente')->count()); $this->assertDatabaseCount('employee_access_grants',1);
        $this->assertSame(1,EmployeeAccessInvitation::where('status','consumed')->count());
        $this->assertSame(1,EmployeeAccessIdentifier::whereNotNull('user_id')->count());
    }
    public function test_recovery_code_can_rotate_global_credentials_only_once(): void
    {
        $user=$this->newIdentity(); $code=app(AccountRecovery::class)->codes($user,'IdentityPassword2026')[0];
        $this->hold('users',[$user->id]);
        try { $a=$this->worker('reset_code',['username'=>$user->username,'code'=>$code]); $b=$this->worker('reset_code',['username'=>$user->username,'code'=>$code]); } finally { DB::commit(); }
        $this->assertSame([200,422],$this->statuses($a,$b));
        $this->assertSame(2,$user->fresh()->credential_version); $this->assertDatabaseCount('employee_access_grants',1);
        $this->assertSame(1,DB::table('account_recovery_codes')->whereNotNull('used_at')->count());
    }
    public function test_email_collision_during_two_verifications_rolls_back_loser(): void
    {
        $a=$this->newIdentity(username:'primera'); $b=$this->newIdentity($this->employerB,'segunda');
        [, $ta]=app(AccountRecovery::class)->challenge($a,'verify_email','compartido@example.test');
        [, $tb]=app(AccountRecovery::class)->challenge($b,'verify_email','compartido@example.test');
        $this->hold('users',[$a->id,$b->id]);
        try { $wa=$this->worker('verify',['actor'=>$a->id,'token'=>$ta]); $wb=$this->worker('verify',['actor'=>$b->id,'token'=>$tb]); } finally { DB::commit(); }
        $statuses=$this->statuses($wa,$wb); sort($statuses); $this->assertSame([200,422],$statuses);
        $this->assertSame(1,User::where('email','compartido@example.test')->count());
        $versions=[$a->fresh()->credential_version,$b->fresh()->credential_version]; sort($versions); $this->assertSame([1,2],$versions);
    }
    public function test_new_other_company_grant_blocks_waiting_supervised_recovery(): void
    {
        $user=$this->newIdentity(); $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [$case,$row,$token]=app(AccountRecovery::class)->supervised($this->responsible,$this->employerA->id,$id->id);
        // A prior accepted relation permits proposing B without adding administrative privileges.
        $old=$this->accessGrant($user,$this->employerB,'historical');
        $old->forceFill(['status'=>'withdrawn'])->save();
        $this->hold('users',[$user->id]);
        try {
            $worker=$this->worker('reset',['token'=>$token]);
            // Same User lock used by EmployeeAccess::change; privilege change commits first.
            $old->forceFill(['status'=>'historical'])->save();
        } finally { DB::commit(); }
        $this->assertSame([403],$this->statuses($worker));
        $this->assertSame(1,$user->fresh()->credential_version); $this->assertNull($row->fresh()->used_at);
    }
    public function test_constraints_and_all_seven_migration_lots_round_trip(): void
    {
        $tables=['employee_access_identifiers','employee_access_invitations','identity_challenges','account_recovery_cases','account_recovery_codes','account_security_events','user_contact_points'];
        $constraints=DB::table('pg_constraint')->whereIn('conrelid',array_map(fn($t)=>DB::selectOne('SELECT ?::regclass::oid id',[$t])->id,$tables))->get();
        foreach (['f','c','u','p'] as $type) $this->assertGreaterThan(0,$constraints->where('contype',$type)->count());
        foreach ($constraints as $constraint) $this->assertTrue($constraint->convalidated);
        $this->assertNotNull(DB::selectOne("SELECT indexname FROM pg_indexes WHERE indexname='users_email_canonical_unique'"));
        $files=glob(database_path('migrations/2026_11_28_00000[2-8]_*.php'));
        $this->assertCount(7,$files);
        // P502 references B keys. Its empty dependent schema must be removed before the B round-trip.
        foreach (array_reverse(glob(database_path('migrations/2026_11_29_0000{15,16,17,18}_*.php'), GLOB_BRACE)) as $file) (require $file)->down();
        foreach (array_reverse(glob(database_path('migrations/2026_11_28_0000{09,10,11,12,13,14}_*.php'), GLOB_BRACE)) as $file) (require $file)->down();
        foreach (array_reverse($files) as $file) (require $file)->down();
        foreach ($tables as $table) $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable($table));
        foreach ($files as $file) (require $file)->up();
        foreach ($tables as $table) $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable($table));
        foreach (glob(database_path('migrations/2026_11_28_0000{09,10,11,12,13,14}_*.php'), GLOB_BRACE) as $file) (require $file)->up();
        foreach (glob(database_path('migrations/2026_11_29_0000{15,16,17,18}_*.php'), GLOB_BRACE) as $file) (require $file)->up();
    }
}
