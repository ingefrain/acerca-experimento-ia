<?php
namespace Tests\Concerns;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
trait RebuildsDisposableDatabase
{
    use DatabaseMigrations;
    public function runDatabaseMigrations(): void
    {
        $this->assertIsolatedDatabase();
        $this->beforeRefreshingDatabase();
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();
        $this->beforeApplicationDestroyed(function () {
            // No down(): evidence-preserving migrations are forward-only. The next fixture
            // rebuilds its guarded disposable database rather than inheriting committed rows.
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }
}
