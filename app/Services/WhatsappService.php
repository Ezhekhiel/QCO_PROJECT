<?php

namespace App\Services;

use App\Models\WhatsappGroup;
use App\Models\WhatsappLog;
use App\Models\WhatsappRoute;
use App\Models\WhatsappSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsappService
{
    /**
     * Kirim pesan berdasarkan event_key pada tabel whatsapp_routes,
     * menghormati mode Running vs Testing (Sandbox) di whatsapp_settings,
     * serta otomatis memicu notifikasi ke Android Flutter (FCM & app_notifications).
     *
     * @param array<string, mixed> $context
     */
    public function sendEventMessage(string $eventKey, string $message, array $context = []): bool
    {
        $setting = WhatsappSetting::with('testGroup')->first();
        $mode = $setting?->mode === 'testing' ? 'testing' : 'running';

        $route = WhatsappRoute::with('groups')->where('event_key', $eventKey)->first();

        if ($route && !$route->is_active) {
            Log::info("WhatsApp event [{$eventKey}] nonaktif, pengiriman dilewati.");
            return false;
        }

        $allSuccess = false;

        if ($mode === 'testing') {
            $testGroup = $setting?->testGroup;
            if (!$testGroup) {
                Log::error("Mode Testing aktif, tetapi Group Testing belum dipilih (event: {$eventKey}).");
            } else {
                $testMessage = "🧪 *[MODE TESTING - {$eventKey}]*\n\n" . $message;
                $allSuccess = $this->deliverToGroup($testGroup, $testMessage, $eventKey, 'testing');
            }
        } else {
            $targets = ($route && $route->groups->isNotEmpty())
                ? $route->groups
                : collect([$this->getDefaultGroup()])->filter();

            if ($targets->isEmpty()) {
                Log::error("Gagal mengirim WA ({$eventKey}): Belum ada Grup WhatsApp terdaftar.");
            } else {
                $allSuccess = true;
                foreach ($targets as $targetGroup) {
                    if (!$this->deliverToGroup($targetGroup, $message, $eventKey, 'running')) {
                        $allSuccess = false;
                    }
                }
            }
        }

        // Kirim juga notifikasi ke aplikasi Android Flutter (riwayat DB + FCM)
        try {
            app(FirebaseService::class)->sendByEvent($eventKey, $message, $context);
        } catch (\Throwable $e) {
            Log::error("Error mengirim FCM ({$eventKey}): " . $e->getMessage());
        }

        return $allSuccess;
    }

    /**
     * Kirim pesan teks langsung ke WhatsApp Group tertentu (atau default group).
     */
    public function sendGroupMessage(
        string $message,
        ?string $groupCode = null,
        string $eventKey = 'manual',
        ?string $gatewayUrlOverride = null
    ): bool {
        $setting = WhatsappSetting::with('testGroup')->first();
        $mode = $setting?->mode === 'testing' ? 'testing' : 'running';

        if ($groupCode) {
            $targetGroup = WhatsappGroup::where('code_group', $groupCode)->first();
            if (!$targetGroup) {
                $targetGroup = new WhatsappGroup([
                    'code_group' => $groupCode,
                    'name' => $groupCode,
                ]);
            }
        } elseif ($mode === 'testing') {
            $targetGroup = $setting?->testGroup;
            if (!$targetGroup) {
                Log::error('Mode Testing aktif, tetapi Group Testing belum dipilih.');
                return false;
            }
            $message = "🧪 *[MODE TESTING]*\n\n" . $message;
        } else {
            $targetGroup = $this->getDefaultGroup();
        }

        if (!$targetGroup) {
            Log::error('Gagal mengirim WA: Belum ada data Grup WhatsApp yang tersimpan di database.');
            return false;
        }

        return $this->deliverToGroup($targetGroup, $message, $eventKey, $groupCode ? 'direct' : $mode, $gatewayUrlOverride);
    }

    /**
     * Ambil grup default (is_default = true), atau fallback ke grup pertama.
     */
    public function getDefaultGroup(): ?WhatsappGroup
    {
        return WhatsappGroup::where('is_default', true)->first()
            ?? WhatsappGroup::where('code_group', '120363431380455863@g.us')->first()
            ?? WhatsappGroup::first();
    }

    /**
     * Eksekusi pengiriman HTTP ke server.js dan catat hasilnya ke tabel whatsapp_logs.
     */
    private function deliverToGroup(
        WhatsappGroup $targetGroup,
        string $message,
        string $eventKey,
        string $mode,
        ?string $gatewayUrlOverride = null
    ): bool {
        $gatewayUrl = rtrim($gatewayUrlOverride ?: (string) config('whatsapp.url', 'http://localhost:50521'), '/');
        $apiKey = (string) config('whatsapp.api_key', 'my-secret-key');

        try {
            $response = Http::timeout(10)->withHeaders([
                'x-api-key' => $apiKey,
            ])->post($gatewayUrl . '/send-text', [
                'target' => $targetGroup->code_group,
                'message' => $message,
            ]);

            if ($response->successful()) {
                WhatsappLog::create([
                    'event_key' => $eventKey,
                    'target_group' => $targetGroup->code_group,
                    'group_name' => $targetGroup->name,
                    'message' => $message,
                    'message_id' => $response->json('message_id'),
                    'status' => 'sent',
                    'mode' => $mode,
                ]);

                return true;
            }

            Log::error("Gagal mengirim WA Gateway ({$eventKey}): " . $response->body());
            WhatsappLog::create([
                'event_key' => $eventKey,
                'target_group' => $targetGroup->code_group,
                'group_name' => $targetGroup->name,
                'message' => $message,
                'message_id' => null,
                'status' => 'failed',
                'mode' => $mode,
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error("Error Koneksi ke WA Gateway ({$eventKey}): " . $e->getMessage());
            WhatsappLog::create([
                'event_key' => $eventKey,
                'target_group' => $targetGroup->code_group,
                'group_name' => $targetGroup->name,
                'message' => $message,
                'message_id' => null,
                'status' => 'failed',
                'mode' => $mode,
            ]);

            return false;
        }
    }
}
