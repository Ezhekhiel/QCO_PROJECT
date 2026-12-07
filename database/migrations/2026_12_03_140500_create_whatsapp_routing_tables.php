<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_groups', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('name');
        });

        Schema::table('whatsapp_logs', function (Blueprint $table) {
            $table->string('event_key')->nullable()->after('id');
            $table->string('group_name')->nullable()->after('target_group');
            $table->string('mode')->default('running')->after('status');
        });

        Schema::create('whatsapp_routes', function (Blueprint $table) {
            $table->id();
            $table->string('event_key')->unique();
            $table->string('label');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('whatsapp_route_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_route_id')->constrained('whatsapp_routes')->cascadeOnDelete();
            $table->foreignId('whatsapp_group_id')->constrained('whatsapp_groups')->cascadeOnDelete();
            $table->unique(['whatsapp_route_id', 'whatsapp_group_id']);
            $table->timestamps();
        });

        Schema::create('whatsapp_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mode')->default('running'); // running | testing
            $table->foreignId('test_group_id')->nullable()->constrained('whatsapp_groups')->nullOnDelete();
            $table->timestamps();
        });

        // Inisialisasi data awal tanpa mengubah alur existing
        $now = now();
        $defaultGroup = DB::table('whatsapp_groups')
            ->where('code_group', '120363431380455863@g.us')
            ->first() ?? DB::table('whatsapp_groups')->first();

        if ($defaultGroup) {
            DB::table('whatsapp_groups')
                ->where('id', $defaultGroup->id)
                ->update(['is_default' => true, 'updated_at' => $now]);
        }

        DB::table('whatsapp_settings')->insert([
            'mode' => 'running',
            'test_group_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $events = [
            [
                'event_key' => 'qco_created',
                'label' => 'Jadwal QCO Baru',
                'description' => 'Terkirim otomatis saat Planner membuat jadwal QCO baru.',
            ],
            [
                'event_key' => 'qco_rescheduled',
                'label' => 'Reschedule Jadwal QCO',
                'description' => 'Terkirim otomatis saat jadwal QCO diubah / di-reschedule.',
            ],
            [
                'event_key' => 'qco_cancelled',
                'label' => 'Pembatalan QCO (Cancel)',
                'description' => 'Terkirim otomatis saat jadwal QCO dibatalkan.',
            ],
            [
                'event_key' => 'qco_morning_reminder',
                'label' => 'Morning Reminder (H-3 s/d Hari H)',
                'description' => 'Reminder harian jam 07:00 (dan tombol trigger) untuk checklist yang belum lengkap.',
            ],
            [
                'event_key' => 'qco_overdue_reminder',
                'label' => 'Overdue Reminder (Belum Actual CO)',
                'description' => 'Reminder harian jam 07:10 untuk QCO lewat jadwal yang belum diinput Actual CO.',
            ],
        ];

        foreach ($events as $event) {
            $routeId = DB::table('whatsapp_routes')->insertGetId([
                'event_key' => $event['event_key'],
                'label' => $event['label'],
                'description' => $event['description'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($defaultGroup) {
                DB::table('whatsapp_route_group')->insert([
                    'whatsapp_route_id' => $routeId,
                    'whatsapp_group_id' => $defaultGroup->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_settings');
        Schema::dropIfExists('whatsapp_route_group');
        Schema::dropIfExists('whatsapp_routes');

        Schema::table('whatsapp_logs', function (Blueprint $table) {
            $table->dropColumn(['event_key', 'group_name', 'mode']);
        });

        Schema::table('whatsapp_groups', function (Blueprint $table) {
            $table->dropColumn('is_default');
        });
    }
};
