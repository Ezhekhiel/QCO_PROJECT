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
        Schema::table('preparation', function (Blueprint $table) {
            // Menambahkan kolom validation (0=Pending, 1=Match, 2=Not Match)
            $table->tinyInteger('validation')->default(0)->after('id_list');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('preparation', function (Blueprint $table) {
            $table->dropColumn('validation');
        });
    }
};
