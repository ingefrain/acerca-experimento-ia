<?php

namespace Tests\Feature;

use App\Sandbox\DemoFailure;
use App\Sandbox\DemoInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoGeneratorRetirementTest extends TestCase
{
    use RefreshDatabase;

    public function test_obsolete_demo_generation_commands_are_retired(): void
    {
        $commands = Artisan::all();

        $this->assertArrayNotHasKey('sandbox:demo-reset', $commands);
        $this->assertArrayNotHasKey('sandbox:prepare-efra', $commands);
        $this->assertArrayNotHasKey('demo:operational-history', $commands);
    }

    public function test_inventory_still_rejects_schema_drift(): void
    {
        $expected = json_decode(file_get_contents(app_path('Sandbox/schema.json')), true, 512, JSON_THROW_ON_ERROR);
        $inventory = $this->getMockBuilder(DemoInventory::class)->onlyMethods(['shape'])->getMock();
        $inventory->method('shape')->willReturnOnConsecutiveCalls($expected, $expected + ['unexpected_table' => ['columns' => ['id'], 'foreign' => []]]);

        $this->assertSame($expected, $inventory->schema());
        $this->expectException(DemoFailure::class);
        $this->expectExceptionMessage('schema_unrecognized');
        $inventory->schema();
    }

    public function test_inventory_still_rejects_migration_registry_drift(): void
    {
        $expected = json_decode(file_get_contents(app_path('Sandbox/schema.json')), true, 512, JSON_THROW_ON_ERROR);
        $inventory = $this->getMockBuilder(DemoInventory::class)->onlyMethods(['shape'])->getMock();
        $inventory->method('shape')->willReturn($expected);
        $this->assertSame($expected, $inventory->schema());
        DB::table('migrations')->where('id', DB::table('migrations')->min('id'))->delete();

        $this->expectException(DemoFailure::class);
        $this->expectExceptionMessage('migrations_mismatch');
        $inventory->schema();
    }
}
