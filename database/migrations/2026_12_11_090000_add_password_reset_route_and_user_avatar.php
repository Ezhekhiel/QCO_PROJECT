<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'profile_photo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('profile_photo')->nullable()->after('email');
            });
        }

        if (Schema::hasTable('factories') && Schema::hasTable('whatsapp_routes')) {
            $now = now();
            $factoryCodes = DB::table('factories')->pluck('code');

            foreach ($factoryCodes as $code) {
                $exists = DB::table('whatsapp_routes')
                    ->where('factory_code', $code)
                    ->where('event_key', 'password_reset')
                    ->exists();

                if (! $exists) {
                    DB::table('whatsapp_routes')->insert([
                        'factory_code' => $code,
                        'event_key' => 'password_reset',
                        'label' => 'Verifikasi Lupa Password (OTP)',
                        'description' => 'Mengirim kode verifikasi OTP reset password ke grup WhatsApp yang dipilih.',
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('whatsapp_routes')) {
            DB::table('whatsapp_routes')->where('event_key', 'password_reset')->delete();
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'profile_photo')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('profile_photo');
            });
        }
    }
};
