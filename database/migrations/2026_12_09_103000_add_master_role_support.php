<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('roles', 'is_master')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->boolean('is_master')->default(false)->after('department_id');
            });
        }

        if (!Schema::hasColumn('users', 'is_master')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_master')->default(false)->after('role_id');
            });
        }

        $now = now();
        $leanDeptId = DB::table('departments')->where('nama', 'LEAN')->value('id')
            ?? DB::table('departments')->orderBy('id')->value('id');

        if ($leanDeptId) {
            $masterRoleId = DB::table('roles')
                ->where('name', 'Master')
                ->where('department_id', $leanDeptId)
                ->value('id');

            if (!$masterRoleId) {
                $masterRoleId = DB::table('roles')->insertGetId([
                    'name' => 'Master',
                    'department_id' => $leanDeptId,
                    'is_master' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('roles')->where('id', $masterRoleId)->update([
                    'is_master' => true,
                    'updated_at' => $now,
                ]);
            }

            DB::table('users')->where('nik', '187225')->update([
                'role_id' => $masterRoleId,
                'is_master' => true,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('users')->where('nik', '187225')->update([
                'is_master' => true,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('nik', '187225')->update(['is_master' => false]);

        if (Schema::hasColumn('users', 'is_master')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_master');
            });
        }

        if (Schema::hasColumn('roles', 'is_master')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropColumn('is_master');
            });
        }
    }
};
