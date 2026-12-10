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
        $this->addFactoryColumn('qco___preparation_list', 'list');
        $this->addFactoryColumn('plan_masters', 'po');
        $this->addFactoryColumn('holidays', 'description');
        $this->addFactoryColumn('whatsapp_groups', 'is_default');
        $this->addFactoryColumn('whatsapp_routes', 'is_active');
        $this->addFactoryColumn('whatsapp_settings', 'test_group_id');
        $this->addFactoryColumn('whatsapp_logs', 'mode');
        $this->addFactoryColumn('app_notifications', 'event_key');

        // Convert single-column unique constraints into composite (factory_code, ...) unique constraints
        $this->replaceUniqueIndex('holidays', 'holidays_holiday_date_unique', ['factory_code', 'holiday_date'], 'holidays_factory_date_unique');
        $this->replaceUniqueIndex('whatsapp_groups', 'whatsapp_groups_code_group_unique', ['factory_code', 'code_group'], 'wa_groups_factory_code_unique');
        $this->replaceUniqueIndex('whatsapp_routes', 'whatsapp_routes_event_key_unique', ['factory_code', 'event_key'], 'wa_routes_factory_event_unique');

        if (! $this->indexExists('whatsapp_settings', 'wa_settings_factory_unique')) {
            Schema::table('whatsapp_settings', function (Blueprint $table) {
                $table->unique('factory_code', 'wa_settings_factory_unique');
            });
        }
    }

    public function down(): void
    {
        $this->dropIndexIfExists('whatsapp_settings', 'wa_settings_factory_unique');

        $this->replaceUniqueIndex('whatsapp_routes', 'wa_routes_factory_event_unique', ['event_key'], 'whatsapp_routes_event_key_unique');
        $this->replaceUniqueIndex('whatsapp_groups', 'wa_groups_factory_code_unique', ['code_group'], 'whatsapp_groups_code_group_unique');
        $this->replaceUniqueIndex('holidays', 'holidays_factory_date_unique', ['holiday_date'], 'holidays_holiday_date_unique');

        $tables = [
            'app_notifications',
            'whatsapp_logs',
            'whatsapp_settings',
            'whatsapp_routes',
            'whatsapp_groups',
            'holidays',
            'plan_masters',
            'qco___preparation_list',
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

    private function replaceUniqueIndex(string $tableName, string $oldIndex, array $newColumns, string $newIndex): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        if ($this->indexExists($tableName, $oldIndex)) {
            Schema::table($tableName, function (Blueprint $table) use ($oldIndex) {
                $table->dropUnique($oldIndex);
            });
        }

        if (! $this->indexExists($tableName, $newIndex)) {
            Schema::table($tableName, function (Blueprint $table) use ($newColumns, $newIndex) {
                $table->unique($newColumns, $newIndex);
            });
        }
    }

    private function dropIndexIfExists(string $tableName, string $indexName): void
    {
        if (Schema::hasTable($tableName) && $this->indexExists($tableName, $indexName)) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->dropUnique($indexName);
            });
        }
    }

    private function indexExists(string $tableName, string $indexName): bool
    {
        $rows = DB::select("SHOW INDEX FROM `{$tableName}` WHERE Key_name = ?", [$indexName]);

        return count($rows) > 0;
    }
};
