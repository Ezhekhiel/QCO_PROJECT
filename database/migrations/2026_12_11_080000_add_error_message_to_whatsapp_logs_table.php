<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_logs') && ! Schema::hasColumn('whatsapp_logs', 'error_message')) {
            Schema::table('whatsapp_logs', function (Blueprint $table) {
                $table->text('error_message')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('whatsapp_logs') && Schema::hasColumn('whatsapp_logs', 'error_message')) {
            Schema::table('whatsapp_logs', function (Blueprint $table) {
                $table->dropColumn('error_message');
            });
        }
    }
};
