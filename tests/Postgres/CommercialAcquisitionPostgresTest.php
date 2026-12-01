<?php

namespace Tests\Postgres;

use Illuminate\Support\Facades\DB;

class CommercialAcquisitionPostgresTest extends \Tests\Feature\CommercialAcquisitionTest
{
    private ?string $schema = null;
    private array $original = [];

    protected function prepareDatabase(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::connection()->getDatabaseName());
        $this->assertSame('acerca_test_runner', DB::selectOne('SELECT current_user AS name')->name);
        $this->original = config('database.connections.pgsql');
        $this->schema = 'agenda_test_'.bin2hex(random_bytes(6));
        DB::statement('CREATE SCHEMA "'.$this->schema.'"');
        config(['database.connections.pgsql.search_path'=>$this->schema]);
        DB::purge('pgsql');
        $this->assertSame($this->schema,DB::selectOne('SELECT current_schema() AS name')->name);
        $this->artisan('migrate',['--database'=>'pgsql','--force'=>true])->assertExitCode(0);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->schema && preg_match('/\Aagenda_test_[a-f0-9]{12}\z/',$this->schema)) {
                $this->assertSame('acerca_test', DB::connection()->getDatabaseName());
                DB::statement('DROP SCHEMA "'.$this->schema.'" CASCADE');
                config(['database.connections.pgsql'=>$this->original]);
                DB::purge('pgsql');
            }
        } finally {
            parent::tearDown();
        }
    }
}
