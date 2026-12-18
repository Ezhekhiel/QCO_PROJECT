<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plan_masters', function (Blueprint $table) {
            $table->string('gen', 50)->nullable();
            $table->string('po')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plan_masters', function (Blueprint $table) {
            $table->dropColumn('gen');
            $table->dropColumn('po');
        });
    }
};
