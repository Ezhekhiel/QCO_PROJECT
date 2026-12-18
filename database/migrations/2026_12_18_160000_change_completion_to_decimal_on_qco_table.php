<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qco') || ! Schema::hasColumn('qco', 'completion')) {
            return;
        }

        Schema::table('qco', function (Blueprint $table) {
            $table->decimal('completion', 5, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('qco') || ! Schema::hasColumn('qco', 'completion')) {
            return;
        }

        Schema::table('qco', function (Blueprint $table) {
            $table->integer('completion')->default(0)->change();
        });
    }
};
