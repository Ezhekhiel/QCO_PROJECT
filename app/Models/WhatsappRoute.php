<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class WhatsappRoute extends Model
{
    protected $fillable = ['event_key', 'label', 'description', 'is_active', 'factory_code'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(WhatsappGroup::class, 'whatsapp_route_group')
            ->withTimestamps();
    }

    /**
     * Pastikan event routing standar tersedia untuk factory tertentu saat membuka WA Management.
     */
    public static function ensureDefaultsForFactory(string $factoryCode): void
    {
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
            [
                'event_key' => 'password_reset',
                'label' => 'Verifikasi Lupa Password (OTP)',
                'description' => 'Mengirim kode verifikasi OTP reset password ke grup WhatsApp yang dipilih.',
            ],
        ];

        foreach ($events as $event) {
            self::firstOrCreate(
                [
                    'factory_code' => $factoryCode,
                    'event_key' => $event['event_key'],
                ],
                [
                    'label' => $event['label'],
                    'description' => $event['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
