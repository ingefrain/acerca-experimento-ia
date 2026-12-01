<?php

namespace Tests\Postgres;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesLaborDomain;
use Tests\Support\Da01aPostgresEnvironment;
use Tests\TestCase;

class LaborPostgresTest extends TestCase
{
    use CreatesLaborDomain;
    private array $workers=[];
    protected function setUp(): void
    {
        if(!getenv('LABOR502_PG_MANIFEST'))$this->markTestSkipped('Requires isolated P502 PostgreSQL laboratory.');
        parent::setUp();Da01aPostgresEnvironment::verify(DB::connection()->getPdo());
        $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);$this->laborFixtures();
    }
    protected function tearDown(): void
    {
        foreach($this->workers as $p)if($p->isRunning())$p->stop(0);parent::tearDown();
    }
    private function hold(): void {DB::beginTransaction();DB::table('organizations')->where('id',$this->employerA->id)->lockForUpdate()->first();}
    private function worker(string $op,array $data,?int $target=null,?int $actor=null): Process
    {
        $name='labor502_'.bin2hex(random_bytes(5));
        $input=['operation'=>$op,'data'=>$data+['command_id'=>(string)Str::uuid()],'target'=>$target,'name'=>$name,
            'actor'=>$actor??$this->responsible->id,'organization'=>$this->employerA->id,'organizations'=>[$this->employerA->id,$this->employerB->id]];
        $p=new Process([PHP_BINARY,base_path('tests/Support/labor-pg-worker.php'),json_encode($input)],base_path(),null,null,45);
        $this->workers[]=$p;$p->start();$end=microtime(true)+20;
        do {
            DB::select('SELECT pg_stat_clear_snapshot()');
            if(DB::selectOne("SELECT count(*) n FROM pg_stat_activity WHERE application_name=? AND wait_event_type='Lock'",[$name])->n>0){$this->assertTrue($p->isRunning());return $p;}
            if(!$p->isRunning())$this->fail($p->getOutput().$p->getErrorOutput());
            usleep(20000);
        }while(microtime(true)<$end);
        $this->fail('Worker did not reach the expected PostgreSQL lock.');
    }
    private function statuses(Process ...$processes): array
    {
        $out=[];foreach($processes as $p){$p->wait();$this->assertSame(0,$p->getExitCode(),$p->getErrorOutput().$p->getOutput());$out[]=json_decode($p->getOutput(),true,flags:JSON_THROW_ON_ERROR)['status'];}sort($out);return $out;
    }
    public function test_t502_12_two_employees_cannot_claim_one_reservation(): void
    {
        $id=app(\App\Identity\EmployeeNumbers::class)->reserve($this->responsible,$this->employerA->id,'024');
        $this->hold();try{$a=$this->worker('employee.create',['display_name'=>'Concurrente A','number_mode'=>'reservation','identifier_id'=>$id->id]);$b=$this->worker('employee.create',['display_name'=>'Concurrente B','number_mode'=>'reservation','identifier_id'=>$id->id]);}finally{DB::commit();}
        $this->assertSame([200,409],$this->statuses($a,$b));$this->assertDatabaseCount('employees',1);
    }
    public function test_t502_12_overlapping_periods_are_serialized_without_exclusion_extension(): void
    {
        $e=$this->person();$employer=$this->patron();$d=['revision'=>1,'employer_entity_id'=>$employer->id,'starts_on'=>'2025-01-01','calendar_timezone'=>'UTC'];
        $this->hold();try{$a=$this->worker('employment.create',$d,$e->id);$b=$this->worker('employment.create',$d,$e->id);}finally{DB::commit();}
        $this->assertSame([200,422],$this->statuses($a,$b));$this->assertDatabaseCount('employments',1);
    }
    public function test_t502_12_parallel_acceptance_has_one_event_and_current_revision(): void
    {
        [$e,$u,$link]=$this->linkPerson();$d=['revision'=>1,'current_password'=>'IdentityPassword2026'];
        $this->hold();try{$a=$this->worker('own.accept',$d,$link->id,$u->id);$b=$this->worker('own.accept',$d,$link->id,$u->id);}finally{DB::commit();}
        $this->assertSame([200,409],$this->statuses($a,$b));$this->assertSame(1,DB::table('labor_domain_events')->where('action','account_link_accepted')->count());
    }
    public function test_t502_11_revocation_wins_over_waiting_command(): void
    {
        $this->hold();try{$p=$this->worker('employee.create',['display_name'=>'No debe crearse','number_mode'=>'automatic']);
            DB::table('labor_management_permissions')->where('organization_id',$this->employerA->id)->where('capability','employee.create')->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);
        }finally{DB::commit();}
        $this->assertSame([403],$this->statuses($p));$this->assertDatabaseCount('employees',0);
    }
    public function test_t502_15_identical_concurrent_retries_return_one_mutation(): void
    {
        $d=['command_id'=>(string)Str::uuid(),'display_name'=>'Misma solicitud','number_mode'=>'automatic'];
        $this->hold();try{$a=$this->worker('employee.create',$d);$b=$this->worker('employee.create',$d);}finally{DB::commit();}
        $this->assertSame([200,200],$this->statuses($a,$b));$this->assertDatabaseCount('employees',1);$this->assertSame(1,DB::table('labor_domain_events')->where('action','employee_created')->count());
    }
    public function test_t502_12_parallel_proposals_have_one_pending_link(): void
    {
        $user=$this->newIdentity(username:'propuestas.concurrentes');
        $number=DB::table('employee_access_identifiers')->where('user_id',$user->id)->first();$e=$this->person($number->id);
        $grant=DB::table('employee_access_grants')->where('user_id',$user->id)->where('organization_id',$e->organization_id)->first();
        $d=['revision'=>1,'identifier_revision'=>$number->revision,'grant_revision'=>$grant->revision,'verification_method'=>'in_person'];
        $this->hold();try{$a=$this->worker('account.propose',$d,$e->id);$b=$this->worker('account.propose',$d,$e->id);}finally{DB::commit();}
        $this->assertSame([200,409],$this->statuses($a,$b));$this->assertDatabaseCount('employee_account_links',1);
    }
    public function test_t502_11_revocation_is_rechecked_during_waiting_acceptance(): void
    {
        [$e,$u,$link]=$this->linkPerson();
        $this->hold();try{$p=$this->worker('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,$u->id);
            DB::table('labor_management_permissions')->where('organization_id',$e->organization_id)->where('capability','account.link')->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);
        }finally{DB::commit();}
        $this->assertSame([403],$this->statuses($p));$this->assertDatabaseHas('employee_account_links',['id'=>$link->id,'status'=>'pending']);
        $this->assertSame(0,DB::table('labor_domain_events')->where('action','account_link_accepted')->count());
    }
    public function test_all_six_additive_lots_round_trip_only_when_empty(): void
    {
        $this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);
        $files=glob(database_path('migrations/2026_11_28_0000{09,10,11,12,13,14}_*.php'),GLOB_BRACE);
        $this->assertCount(6,$files);
        $tables=['employer_entities','employer_identity_versions','employees','employments','employee_account_links','labor_management_permissions','labor_domain_events'];
        foreach($tables as $table){$this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable($table));
            $constraints=DB::select('SELECT convalidated FROM pg_constraint WHERE conrelid=?::regclass',[$table]);
            $this->assertNotEmpty($constraints);foreach($constraints as $c)$this->assertTrue($c->convalidated);}
        foreach(array_reverse(glob(database_path('migrations/2026_11_29_0000{15,16,17,18}_*.php'),GLOB_BRACE)) as $file)(require $file)->down();
        foreach(array_reverse($files) as $file)(require $file)->down();
        foreach($tables as $table)$this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable($table));
        foreach($files as $file)(require $file)->up();
        foreach(glob(database_path('migrations/2026_11_29_0000{15,16,17,18}_*.php'),GLOB_BRACE) as $file)(require $file)->up();
        foreach($tables as $table)$this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable($table));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('employee_access_grants'));
    }
}
