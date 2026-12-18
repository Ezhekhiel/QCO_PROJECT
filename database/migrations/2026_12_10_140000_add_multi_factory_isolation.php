<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('factories')) {
            Schema::create('factories', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 120);
                $table->string('short_name', 50);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $now = now();
        $defaultFactories = [
            ['code' => 'PWI2', 'name' => 'PT. Parkland World Indonesia 2', 'short_name' => 'PT. PWI 2'],
            ['code' => 'PWI3', 'name' => 'PT. Parkland World Indonesia 3', 'short_name' => 'PT. PWI 3'],
            ['code' => 'PWI5', 'name' => 'PT. Parkland World Indonesia 5', 'short_name' => 'PT. PWI 5'],
        ];

        foreach ($defaultFactories as $factory) {
            DB::table('factories')->updateOrInsert(
                ['code' => $factory['code']],
                [
                    'name' => $factory['name'],
                    'short_name' => $factory['short_name'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        $this->addFactoryColumn('departments', 'nama');
        $this->addFactoryColumn('roles', 'department_id');
        $this->addFactoryColumn('users', 'role_id');
        $this->addFactoryColumn('cell_info', 'mp');
        $this->addFactoryColumn('qco', 'parent_id');
        $this->addFactoryColumn('preparation_list', 'list');
        $this->addFactoryColumn('plan_masters', 'po');
        $this->addFactoryColumn('holidays', 'description');
        $this->addFactoryColumn('whatsapp_groups', 'is_default');
        $this->addFactoryColumn('whatsapp_routes', 'is_active');
        $this->addFactoryColumn('whatsapp_settings', 'test_group_id');
        $this->addFactoryColumn('whatsapp_logs', 'mode');
        $this->addFactoryColumn('app_notifications', 'event_key');

        // Convert single-column unique constraints into composite (factory_code, ...) unique constraints
        $this->replaceUniqueIndex('holidays', ['holiday_date'], ['factory_code', 'holiday_date'], 'holidays_factory_date_unique');
        $this->replaceUniqueIndex('whatsapp_groups', ['code_group'], ['factory_code', 'code_group'], 'wa_groups_factory_code_unique');
        $this->replaceUniqueIndex('whatsapp_routes', ['event_key'], ['factory_code', 'event_key'], 'wa_routes_factory_event_unique');

        if (! $this->uniqueIndexExistsOnColumns('whatsapp_settings', ['factory_code'])
            && ! $this->indexExists('whatsapp_settings', 'wa_settings_factory_unique')) {
            Schema::table('whatsapp_settings', function (Blueprint $table) {
                $table->unique('factory_code', 'wa_settings_factory_unique');
            });
        }
    }

    public function down(): void
    {
        $this->dropIndexIfExists('whatsapp_settings', 'wa_settings_factory_unique');

        $this->replaceUniqueIndex('whatsapp_routes', ['factory_code', 'event_key'], ['event_key'], 'whatsapp_routes_event_key_unique');
        $this->replaceUniqueIndex('whatsapp_groups', ['factory_code', 'code_group'], ['code_group'], 'whatsapp_groups_code_group_unique');
        $this->replaceUniqueIndex('holidays', ['factory_code', 'holiday_date'], ['holiday_date'], 'holidays_holiday_date_unique');

        $tables = [
            'app_notifications',
            'whatsapp_logs',
            'whatsapp_settings',
            'whatsapp_routes',
            'whatsapp_groups',
            'holidays',
            'plan_masters',
            'preparation_list',
            'qco',
            'cell_info',
            'users',
            'roles',
            'departments',
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'factory_code')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('factory_code');
                });
            }
        }

        Schema::dropIfExists('factories');
    }

    private function addFactoryColumn(string $tableName, string $afterColumn): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'factory_code')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($afterColumn) {
            $table->string('factory_code', 20)
                ->default('PWI2')
                ->index()
                ->after($afterColumn);
        });
    }

    private function replaceUniqueIndex(string $tableName, array $oldColumns, array $newColumns, string $newIndex): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        if ($this->uniqueIndexExistsOnColumns($tableName, $oldColumns)) {
            Schema::table($tableName, function (Blueprint $table) use ($oldColumns) {
                $table->dropUnique($oldColumns);
            });
        }

        if (! $this->uniqueIndexExistsOnColumns($tableName, $newColumns) && ! $this->indexExists($tableName, $newIndex)) {
            Schema::table($tableName, function (Blueprint $table) use ($newColumns, $newIndex) {
                $table->unique($newColumns, $newIndex);
            });
        }
    }

    private function dropIndexIfExists(string $tableName, string $indexName): void
    {
        $actualName = $this->findIndexName($tableName, $indexName);
        if (Schema::hasTable($tableName) && $actualName !== null) {
            Schema::table($tableName, function (Blueprint $table) use ($actualName) {
                $table->dropUnique($actualName);
            });
        }
    }

    private function indexExists(string $tableName, string $indexName): bool
    {
        return $this->findIndexName($tableName, $indexName) !== null;
    }

    private function findIndexName(string $tableName, string $indexName): ?string
    {
        $indexes = $this->fetchTableIndexes($tableName);
        $prefix = DB::getTablePrefix();
        $candidates = array_unique([$indexName, $prefix . $indexName]);

        foreach ($candidates as $candidate) {
            if (isset($indexes[$candidate])) {
                return $candidate;
            }
        }

        return null;
    }

    private function uniqueIndexExistsOnColumns(string $tableName, array $columns): bool
    {
        $target = array_values(array_map('strtolower', $columns));
        foreach ($this->fetchTableIndexes($tableName) as $meta) {
            if ($meta['unique'] && $meta['columns'] === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ambil daftar index kompatibel MySQL & SQL Server 2012+ (tanpa string_agg).
     *
     * @return array<string, array{unique: bool, columns: array<int, string>}>
     */
    private function fetchTableIndexes(string $tableName): array
    {
        $prefixedTable = DB::getTablePrefix() . $tableName;
        $driver = Schema::getConnection()->getDriverName();
        $result = [];

        if ($driver === 'sqlsrv') {
            $rows = DB::select(
                'SELECT i.name AS index_name, i.is_unique, c.name AS col_name
                 FROM sys.indexes i
                 INNER JOIN sys.tables t ON i.object_id = t.object_id
                 INNER JOIN sys.schemas s ON t.schema_id = s.schema_id
                 INNER JOIN sys.index_columns ic ON i.object_id = ic.object_id AND i.index_id = ic.index_id
                 INNER JOIN sys.columns c ON ic.object_id = c.object_id AND ic.column_id = c.column_id
                 WHERE t.name = ? AND s.name = SCHEMA_NAME() AND i.name IS NOT NULL
                 ORDER BY i.name, ic.key_ordinal',
                [$prefixedTable]
            );

            foreach ($rows as $row) {
                $name = (string) $row->index_name;
                if (! isset($result[$name])) {
                    $result[$name] = ['unique' => (bool) $row->is_unique, 'columns' => []];
                }
                $result[$name]['columns'][] = strtolower((string) $row->col_name);
            }

            return $result;
        }

        $rows = DB::select(
            'SELECT INDEX_NAME AS index_name, NON_UNIQUE AS non_unique, COLUMN_NAME AS col_name
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
             ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$prefixedTable]
        );

        foreach ($rows as $row) {
            $name = (string) $row->index_name;
            if (! isset($result[$name])) {
                $result[$name] = ['unique' => ((int) $row->non_unique) === 0, 'columns' => []];
            }
            $result[$name]['columns'][] = strtolower((string) $row->col_name);
        }

        return $result;
    }
};
