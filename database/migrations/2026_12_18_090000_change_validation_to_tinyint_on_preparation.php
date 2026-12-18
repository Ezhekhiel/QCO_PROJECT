<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('preparation') || ! Schema::hasColumn('preparation', 'validation')) {
            return;
        }

        Schema::table('preparation', function (Blueprint $table) {
            $table->tinyInteger('validation')->default(0)->change();
        });

        // Pulihkan row Not Match (memiliki validation_remarks) yang sempat terkonversi jadi 1 oleh kolom bit
        DB::table('preparation')
            ->whereNotNull('validation_remarks')
            ->where('validation_remarks', '!=', '')
            ->update(['validation' => 2]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('preparation') || ! Schema::hasColumn('preparation', 'validation')) {
            return;
        }

        Schema::table('preparation', function (Blueprint $table) {
            $table->boolean('validation')->default(false)->change();
        });
    }
};
