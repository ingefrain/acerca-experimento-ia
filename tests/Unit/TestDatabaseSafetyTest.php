<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabaseSafety;

class TestDatabaseSafetyTest extends TestCase
{
    public function test_only_explicit_isolated_connections_are_accepted(): void
    {
        if (getenv('LABOR502_PG_MANIFEST') || getenv('DA01A_PG_MANIFEST') || getenv('DA01B_PG_MANIFEST') || getenv('ACERCA_PG18_LINUX_MANIFEST')) {
            $safe = ['driver'=>'pgsql', 'host'=>getenv('DB_HOST'), 'port'=>getenv('DB_PORT'),
                'database'=>getenv('DB_DATABASE'), 'username'=>getenv('DB_USERNAME'), 'search_path'=>'public'];
            TestDatabaseSafety::assertConnection($safe);
            $this->addToAssertionCount(1);
            foreach (['database'=>'acerca_prod', 'username'=>'postgres', 'port'=>5432] as $key=>$value) {
                try { TestDatabaseSafety::assertConnection(array_replace($safe, [$key=>$value])); $this->fail('Wrong laboratory identity accepted'); }
                catch (\RuntimeException $e) { $this->assertNotEmpty($e->getMessage()); }
            }
            $this->expectException(\RuntimeException::class);
            TestDatabaseSafety::assertConnection(['driver'=>'sqlite','database'=>':memory:']);
            return;
        }
        if (getenv('ACERCA_BILLING_LAB') === '1') {
            TestDatabaseSafety::assertConnection(['driver'=>'pgsql', 'database'=>'acerca_billing_lab', 'username'=>'acerca_billing_lab_runner', 'host'=>'127.0.0.1', 'port'=>'5432', 'search_path'=>'billing_test_012345abcdef']);
            $this->addToAssertionCount(1);
            $this->expectException(\RuntimeException::class);
            TestDatabaseSafety::assertConnection(['driver'=>'sqlite', 'database'=>':memory:']);
            return;
        }
        TestDatabaseSafety::assertConnection(['driver'=>'sqlite', 'database'=>':memory:']);
        TestDatabaseSafety::assertConnection(['driver'=>'pgsql', 'database'=>'acerca_test', 'username'=>'acerca_test_runner', 'host'=>'127.0.0.1', 'search_path'=>'agenda_test_012345abcdef']);
        $this->addToAssertionCount(2);
    }

    public function test_development_database_and_connection_overrides_are_rejected_without_connecting(): void
    {
        $safe = ['driver'=>'pgsql', 'database'=>'acerca_test', 'username'=>'acerca_test_runner', 'host'=>'127.0.0.1'];
        foreach ([['database'=>'acerca_dev'], ['database'=>'postgres'], ['username'=>'postgres'], ['host'=>'efra.biz'], ['url'=>'postgres://localhost/acerca_dev'], ['read'=>['database'=>'acerca_dev']], ['write'=>['database'=>'acerca_dev']], ['search_path'=>'public,other'], ['driver'=>'mysql']] as $override) {
            try {
                TestDatabaseSafety::assertConnection(array_replace($safe, $override));
                $this->fail('Unsafe configuration accepted.');
            } catch (\RuntimeException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        $this->expectException(\RuntimeException::class);
        TestDatabaseSafety::assertConnection(['driver'=>'sqlite', 'database'=>'database/database.sqlite']);
    }
}
