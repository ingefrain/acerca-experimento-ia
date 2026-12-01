<?php

namespace App\Sandbox;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DemoInventory
{
    // Child-before-parent order; no database cascade is used to discover ownership.
    public const OWNED = ['leads', 'analytics_events', 'microsite_links', 'menu_items', 'menu_categories', 'appointments', 'schedule_blocks', 'working_hours', 'service_staff_member', 'account_activations', 'organization_followups', 'organization_notes', 'payments', 'charges', 'subscription_state_changes', 'subscription_solutions', 'subscriptions', 'smart_links', 'microsites', 'menus', 'services', 'staff_members', 'branches', 'organization_user', 'organizations', 'users'];

    public function shape(): array
    {
        $shape = [];
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            if (str_starts_with($name, 'sqlite_')) {
                continue;
            }
            $columns = Schema::getColumnListing($name);
            sort($columns);
            $foreign = [];
            foreach (Schema::getForeignKeys($name) as $fk) {
                $foreign[] = ['columns' => $fk['columns'], 'table' => $fk['foreign_table'], 'foreign' => $fk['foreign_columns']];
            }
            usort($foreign, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
            $shape[$name] = ['columns' => $columns, 'foreign' => $foreign];
        }
        ksort($shape);

        return $shape;
    }

    public function schema(): array
    {
        $shape = $this->shape();
        $expected = json_decode(file_get_contents(__DIR__.'/schema.json'), true, 512, JSON_THROW_ON_ERROR);
        $comparable = $shape;
        foreach (self::OWNED as $table) {
            if (isset($comparable[$table]) && ! in_array('deleted_at', $expected[$table]['columns'], true)) {
                $comparable[$table]['columns'] = array_values(array_diff($comparable[$table]['columns'], ['deleted_at']));
            }
        }
        if ($comparable !== $expected) {
            throw new DemoFailure('schema_unrecognized');
        }
        $files = array_map(fn ($p) => pathinfo($p, PATHINFO_FILENAME), glob(database_path('migrations/*.php')));
        sort($files);
        $ran = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();
        if ($files !== $ran) {
            throw new DemoFailure('migrations_mismatch');
        }
        if (DB::connection()->getDriverName() === 'pgsql' && DB::selectOne("SELECT count(*) AS n FROM pg_constraint c JOIN pg_class t ON t.oid=c.conrelid JOIN pg_namespace n ON n.oid=t.relnamespace JOIN pg_class p ON p.oid=c.confrelid JOIN pg_namespace pn ON pn.oid=p.relnamespace WHERE c.contype='f' AND pn.nspname='public' AND n.nspname <> 'public'")->n) {
            throw new DemoFailure('cross_schema_reference');
        }

        return $shape;
    }

    public function key(string $table, array $row): array
    {
        $columns = match ($table) {
            'organization_user' => ['organization_id', 'user_id'],'service_staff_member' => ['service_id', 'staff_member_id'],'cache','cache_locks' => ['key'],'password_reset_tokens' => ['email'],default => ['id']
        };
        $key = [];
        foreach ($columns as $column) {
            if (! array_key_exists($column, $row)) {
                throw new DemoFailure('unknown_row_identity');
            } $key[$column] = $row[$column];
        }

        return $key;
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => $this->canonical($item), $value);
    }

    public function digest(mixed $value): string
    {
        return hash_hmac('sha256', json_encode($this->canonical($value), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), (string) config('app.key'));
    }

    public function snapshot(array $shape): array
    {
        $data = [];
        foreach ($shape as $table => $meta) {
            $data[$table] = [];
            foreach (DB::table($table)->get() as $object) {
                $row = (array) $object;
                ksort($row);
                $data[$table][$this->digest($this->key($table, $row))] = $row;
            }
            ksort($data[$table]);
        }

        return $data;
    }
}
