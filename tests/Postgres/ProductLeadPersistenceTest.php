<?php
namespace Tests\Postgres;
use App\Models\{Organization, Microsite};
use Illuminate\Support\Facades\{Artisan, DB};
use Tests\TestCase;
class ProductLeadPersistenceTest extends TestCase
{
    public function test_postgres_migration_preserves_existing_leads_and_enforces_context_and_idempotency(): void
    {
        $this->assertSame('pgsql',DB::getDriverName());
        $identity=DB::selectOne('SELECT current_database() AS name,current_user AS username');
        $this->assertSame('acerca_test',$identity->name);$this->assertSame('acerca_test_runner',$identity->username);
        $schema='billing_test_'.bin2hex(random_bytes(6));$original=config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path'=>$schema]);DB::purge('pgsql');
            $this->assertSame($schema,DB::selectOne('SELECT current_schema() AS name')->name);
            $migration='database/migrations/2026_10_10_000011_add_product_microsites_and_contextual_leads.php';
            $paths=array_values(array_filter(glob(base_path('database/migrations/*.php')),fn($p)=>basename($p)!==basename($migration)));
            $this->assertSame(0,Artisan::call('migrate',['--database'=>'pgsql','--path'=>$paths,'--realpath'=>true,'--force'=>true]));
            $a=Organization::create(['name'=>'Galería ficticia','slug'=>'gallery-test']);$b=Organization::create(['name'=>'Otra ficticia','slug'=>'other-test']);
            $legacy=DB::table('leads')->insertGetId(['organization_id'=>$a->id,'name'=>'Anterior','phone'=>'3312345678']);
            $p=Microsite::create(['organization_id'=>$a->id,'slug'=>'legacy-page','title'=>'Página anterior']);
            $this->assertSame(0,Artisan::call('migrate',['--database'=>'pgsql','--path'=>$migration,'--force'=>true]));
            $this->assertSame('3312345678',DB::table('leads')->where('id',$legacy)->value('phone'));
            $this->assertSame('standard',$p->fresh()->kind);
            $row=['organization_id'=>$a->id,'microsite_id'=>$p->id,'resource_name'=>'Página anterior','name'=>'Interesado','email'=>'test@example.test','submission_key'=>str_repeat('a',64)];
            DB::table('leads')->insert($row);$this->assertSame(2,DB::table('leads')->count());
            foreach([array_replace($row,['organization_id'=>$b->id,'submission_key'=>str_repeat('b',64)]),array_replace($row,['organization_id'=>null]),$row] as $bad){
                try {DB::table('leads')->insert($bad);$this->fail('Constraint did not reject invalid inquiry');}
                catch(\Illuminate\Database\QueryException $error){$this->assertNotEmpty($error->getMessage());}
            }
            $this->assertSame(2,DB::table('leads')->count());
        } finally {
            while(DB::transactionLevel()>0)DB::rollBack();
            if(preg_match('/\Abilling_test_[a-f0-9]{12}\z/',$schema))DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql'=>$original]);DB::purge('pgsql');
        }
    }
}
