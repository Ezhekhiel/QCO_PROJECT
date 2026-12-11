<?php

namespace App\Services;

use App\Models\WhatsappGroup;
use App\Models\WhatsappLog;
use App\Models\WhatsappRoute;
use App\Models\WhatsappSetting;
use App\Support\FactoryContext;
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
        $factoryCode = FactoryContext::normalize($context['factory_code'] ?? null) ?? FactoryContext::current();
        $context['factory_code'] = $factoryCode;

        $setting = WhatsappSetting::with('testGroup')->where('factory_code', $factoryCode)->first();
        $mode = $setting?->mode === 'testing' ? 'testing' : 'running';

        $route = WhatsappRoute::with('groups')
            ->where('factory_code', $factoryCode)
            ->where('event_key', $eventKey)
            ->first();

        if ($route && !$route->is_active) {
            $reason = "Event [{$eventKey}] dinonaktifkan pada mapping whatsapp_routes.";
            Log::info("WhatsApp event [{$eventKey}] factory [{$factoryCode}] nonaktif, pengiriman dilewati.");
            $this->recordLog($factoryCode, $eventKey, '-', 'Event Nonaktif', $message, 'skipped', $mode, null, $reason);
            return false;
        }

        $allSuccess = false;

        if ($mode === 'testing') {
            $testGroup = $setting?->testGroup;
            if (!$testGroup) {
                $reason = 'Mode Testing aktif, tetapi Group Testing belum dipilih.';
                Log::error("Mode Testing aktif, tetapi Group Testing belum dipilih (factory: {$factoryCode}, event: {$eventKey}).");
                $this->recordLog($factoryCode, $eventKey, '-', 'Group Testing Belum Dipilih', $message, 'failed', 'testing', null, $reason);
            } else {
                $testMessage = "🧪 *[MODE TESTING {$factoryCode} - {$eventKey}]*\n\n" . $message;
                $allSuccess = $this->deliverToGroup($testGroup, $testMessage, $eventKey, 'testing', null, $factoryCode);
            }
        } else {
            $targets = ($route && $route->groups->isNotEmpty())
                ? $route->groups
                : collect([$this->getDefaultGroup($factoryCode)])->filter();

            if ($targets->isEmpty()) {
                $reason = "Belum ada Grup WhatsApp terdaftar untuk factory {$factoryCode}.";
                Log::error("Gagal mengirim WA ({$factoryCode} / {$eventKey}): {$reason}");
                $this->recordLog($factoryCode, $eventKey, '-', 'Belum Ada Grup', $message, 'failed', 'running', null, $reason);
            } else {
                $allSuccess = true;
                foreach ($targets as $targetGroup) {
                    if (!$this->deliverToGroup($targetGroup, $message, $eventKey, 'running', null, $factoryCode)) {
                        $allSuccess = false;
                    }
                }
            }
        }

        // Kirim juga notifikasi ke aplikasi Android Flutter (riwayat DB + FCM), kecuali jika ditandai skip_fcm (mis. OTP sensitif)
        if (empty($context['skip_fcm'])) {
            try {
                app(FirebaseService::class)->sendByEvent($eventKey, $message, $context);
            } catch (\Throwable $e) {
                Log::error("Error mengirim FCM ({$factoryCode} / {$eventKey}): " . $e->getMessage());
            }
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
        ?string $gatewayUrlOverride = null,
        ?string $factoryCode = null
    ): bool {
        $factory = FactoryContext::normalize($factoryCode) ?? FactoryContext::current();
        $setting = WhatsappSetting::with('testGroup')->where('factory_code', $factory)->first();
        $mode = $setting?->mode === 'testing' ? 'testing' : 'running';

        if ($groupCode) {
            $targetGroup = WhatsappGroup::where('factory_code', $factory)
                ->where('code_group', $groupCode)
                ->first();
            if (!$targetGroup) {
                $targetGroup = new WhatsappGroup([
                    'factory_code' => $factory,
                    'code_group' => $groupCode,
                    'name' => $groupCode,
                ]);
            }
        } elseif ($mode === 'testing') {
            $targetGroup = $setting?->testGroup;
            if (!$targetGroup) {
                $reason = 'Mode Testing aktif, tetapi Group Testing belum dipilih.';
                Log::error("Mode Testing aktif, tetapi Group Testing belum dipilih (factory: {$factory}).");
                $this->recordLog($factory, $eventKey, '-', 'Group Testing Belum Dipilih', $message, 'failed', 'testing', null, $reason);
                return false;
            }
            $message = "🧪 *[MODE TESTING {$factory}]*\n\n" . $message;
        } else {
            $targetGroup = $this->getDefaultGroup($factory);
        }

        if (!$targetGroup) {
            $reason = "Belum ada data Grup WhatsApp yang tersimpan untuk factory {$factory}.";
            Log::error("Gagal mengirim WA ({$factory}): {$reason}");
            $this->recordLog($factory, $eventKey, '-', 'Belum Ada Grup', $message, 'failed', $mode, null, $reason);
            return false;
        }

        return $this->deliverToGroup($targetGroup, $message, $eventKey, $groupCode ? 'direct' : $mode, $gatewayUrlOverride, $factory);
    }

    /**
     * Ambil grup default (is_default = true), atau fallback ke grup pertama pada factory terkait.
     */
    public function getDefaultGroup(?string $factoryCode = null): ?WhatsappGroup
    {
        $factory = FactoryContext::normalize($factoryCode) ?? FactoryContext::current();

        return WhatsappGroup::where('factory_code', $factory)->where('is_default', true)->first()
            ?? WhatsappGroup::where('factory_code', $factory)->first();
    }

    /**
     * Eksekusi pengiriman HTTP ke server.js dan catat hasilnya ke tabel whatsapp_logs.
     */
    private function deliverToGroup(
        WhatsappGroup $targetGroup,
        string $message,
        string $eventKey,
        string $mode,
        ?string $gatewayUrlOverride = null,
        ?string $factoryCode = null
    ): bool {
        $factory = FactoryContext::normalize($factoryCode) ?? FactoryContext::current();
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
                $this->recordLog(
                    $factory,
                    $eventKey,
                    $targetGroup->code_group,
                    $targetGroup->name,
                    $message,
                    'sent',
                    $mode,
                    $response->json('message_id'),
                    null
                );

                return true;
            }

            $respJson = $response->json();
            $detail = is_array($respJson)
                ? ($respJson['message'] ?? $respJson['error'] ?? $response->body())
                : $response->body();
            $errorMessage = "Gateway HTTP {$response->status()} ({$gatewayUrl}): " . trim((string) $detail);

            Log::error("Gagal mengirim WA Gateway ({$factory} / {$eventKey}): {$errorMessage}");
            $this->recordLog(
                $factory,
                $eventKey,
                $targetGroup->code_group,
                $targetGroup->name,
                $message,
                'failed',
                $mode,
                null,
                $errorMessage
            );

            return false;
        } catch (\Throwable $e) {
            $errorMessage = "Koneksi WA Gateway gagal ({$gatewayUrl}): " . $e->getMessage();
            Log::error("Error Koneksi ke WA Gateway ({$factory} / {$eventKey}): " . $e->getMessage());
            $this->recordLog(
                $factory,
                $eventKey,
                $targetGroup->code_group,
                $targetGroup->name,
                $message,
                'failed',
                $mode,
                null,
                $errorMessage
            );

            return false;
        }
    }

    /**
     * Catat log pengiriman/error WhatsApp ke tabel whatsapp_logs secara aman.
     */
    private function recordLog(
        string $factoryCode,
        string $eventKey,
        string $targetGroup,
        ?string $groupName,
        string $message,
        string $status,
        string $mode,
        ?string $messageId = null,
        ?string $errorMessage = null
    ): void {
        try {
            WhatsappLog::create([
                'factory_code' => $factoryCode,
                'event_key' => $eventKey,
                'target_group' => $targetGroup,
                'group_name' => $groupName,
                'message' => $message,
                'message_id' => $messageId,
                'status' => $status,
                'error_message' => $errorMessage,
                'mode' => $mode,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat WhatsappLog ({$factoryCode} / {$eventKey}): " . $e->getMessage());
        }
    }
}
