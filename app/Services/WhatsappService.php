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
    /** @var array<string, mixed> */
    private array $lastDeliveryResult = [
        'sent' => false,
        'status' => 'unknown',
        'error' => null,
        'mode' => null,
        'event_key' => null,
    ];

    /**
     * Ambil ringkasan hasil pengiriman WhatsApp terakhir pada instance service ini.
     *
     * @return array<string, mixed>
     */
    public function getLastDeliveryResult(): array
    {
        return $this->lastDeliveryResult;
    }

    /**
     * Cek kesehatan & kesiapan server.js WA Gateway (/status).
     *
     * @return array<string, mixed>
     */
    public function checkGatewayStatus(?string $gatewayUrlOverride = null): array
    {
        $gatewayUrl = rtrim($gatewayUrlOverride ?: (string) config('whatsapp.url', 'http://localhost:50521'), '/');

        try {
            $response = Http::connectTimeout(3)->timeout(4)->withHeaders([
                'x-api-key' => (string) config('whatsapp.api_key', 'my-secret-key'),
            ])->get($gatewayUrl . '/status');

            if ($response->successful()) {
                $data = $response->json();
                $ready = (bool) ($data['ready'] ?? false);

                return [
                    'reachable' => true,
                    'ready' => $ready,
                    'gateway_url' => $gatewayUrl,
                    'status_code' => $response->status(),
                    'message' => $ready
                        ? 'Server WA Gateway terhubung & WhatsApp siap digunakan.'
                        : 'Server WA Gateway aktif, namun WhatsApp belum ready / belum scan QR.',
                ];
            }

            return [
                'reachable' => true,
                'ready' => false,
                'gateway_url' => $gatewayUrl,
                'status_code' => $response->status(),
                'message' => 'Gateway merespon HTTP ' . $response->status() . ' (cek x-api-key).',
            ];
        } catch (\Throwable $e) {
            return [
                'reachable' => false,
                'ready' => false,
                'gateway_url' => $gatewayUrl,
                'status_code' => null,
                'message' => 'Tidak dapat terhubung ke ' . $gatewayUrl . ': ' . $e->getMessage(),
            ];
        }
    }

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
            $this->lastDeliveryResult = [
                'sent' => false,
                'status' => 'skipped',
                'error' => $reason,
                'mode' => $mode,
                'event_key' => $eventKey,
            ];
            return false;
        }

        $allSuccess = false;
        $lastError = null;

        if ($mode === 'testing') {
            $testGroup = $setting?->testGroup;
            if (!$testGroup) {
                $reason = 'Mode Testing aktif, tetapi Group Testing belum dipilih.';
                Log::error("Mode Testing aktif, tetapi Group Testing belum dipilih (factory: {$factoryCode}, event: {$eventKey}).");
                $this->recordLog($factoryCode, $eventKey, '-', 'Group Testing Belum Dipilih', $message, 'failed', 'testing', null, $reason);
                $lastError = $reason;
            } else {
                $testMessage = "🧪 *[MODE TESTING {$factoryCode} - {$eventKey}]*\n\n" . $message;
                $allSuccess = $this->deliverToGroup($testGroup, $testMessage, $eventKey, 'testing', null, $factoryCode);
                $lastError = $this->lastDeliveryResult['error'] ?? null;
            }
        } else {
            $targets = ($route && $route->groups->isNotEmpty())
                ? $route->groups
                : collect([$this->getDefaultGroup($factoryCode)])->filter();

            if ($targets->isEmpty()) {
                $reason = "Belum ada Grup WhatsApp terdaftar untuk factory {$factoryCode}.";
                Log::error("Gagal mengirim WA ({$factoryCode} / {$eventKey}): {$reason}");
                $this->recordLog($factoryCode, $eventKey, '-', 'Belum Ada Grup', $message, 'failed', 'running', null, $reason);
                $lastError = $reason;
            } else {
                $allSuccess = true;
                foreach ($targets as $targetGroup) {
                    if (!$this->deliverToGroup($targetGroup, $message, $eventKey, 'running', null, $factoryCode)) {
                        $allSuccess = false;
                        $lastError = $this->lastDeliveryResult['error'] ?? $lastError;
                    }
                }
            }
        }

        $this->lastDeliveryResult = [
            'sent' => $allSuccess,
            'status' => $allSuccess ? 'sent' : 'failed',
            'error' => $allSuccess ? null : ($lastError ?: 'Gagal mengirim pesan ke WA Gateway.'),
            'mode' => $mode,
            'event_key' => $eventKey,
        ];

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
     * Kirim ulang 1 entri WhatsappLog yang berstatus failed (khusus Master).
     *
     * @return array<string, mixed>
     */
    public function retryLog(WhatsappLog $log, ?string $gatewayUrlOverride = null): array
    {
        if ($log->status !== 'failed') {
            return [
                'success' => false,
                'message' => 'Hanya log berstatus failed yang dapat dikirim ulang.',
            ];
        }

        $factoryCode = FactoryContext::normalize($log->factory_code) ?? FactoryContext::DEFAULT_CODE;
        $targets = $this->resolveRetryTargets($log, $factoryCode);

        if (empty($targets['groups'])) {
            $errorMsg = $targets['error'] ?: 'Target grup WhatsApp untuk log ini belum tersedia.';
            $log->update(['error_message' => $errorMsg]);

            return [
                'success' => false,
                'message' => $errorMsg,
            ];
        }

        $firstGroup = $targets['groups'][0];
        $allSent = true;
        $lastMessageId = null;
        $errors = [];

        foreach ($targets['groups'] as $group) {
            $sendResult = $this->postToGateway($group, $log->message, $gatewayUrlOverride);
            if ($sendResult['success']) {
                $lastMessageId = $sendResult['message_id'];
            } else {
                $allSent = false;
                $errors[] = ($group->name ?: $group->code_group) . ': ' . ($sendResult['error'] ?? 'Gagal kirim');
            }
        }

        if ($allSent) {
            $log->update([
                'target_group' => $firstGroup->code_group,
                'group_name' => $firstGroup->name,
                'message_id' => $lastMessageId,
                'status' => 'sent',
                'error_message' => null,
            ]);

            return [
                'success' => true,
                'message' => "Pesan [{$log->event_key}] berhasil dikirim ulang ke {$firstGroup->name}!",
                'message_id' => $lastMessageId,
            ];
        }

        $errorSummary = implode(' | ', array_filter($errors)) ?: 'Gagal mengirim ulang pesan ke WA Gateway.';
        Log::error("Gagal retry WhatsappLog #{$log->id} ({$factoryCode} / {$log->event_key}): {$errorSummary}");
        $log->update(['error_message' => $errorSummary]);

        return [
            'success' => false,
            'message' => $errorSummary,
        ];
    }

    /**
     * Kirim ulang semua WhatsappLog berstatus failed untuk factory tertentu.
     *
     * @return array<string, mixed>
     */
    public function retryAllFailed(string $factoryCode, ?string $gatewayUrlOverride = null): array
    {
        $factory = FactoryContext::normalize($factoryCode) ?? FactoryContext::DEFAULT_CODE;
        $failedLogs = WhatsappLog::where('factory_code', $factory)
            ->where('status', 'failed')
            ->orderBy('id')
            ->get();

        if ($failedLogs->isEmpty()) {
            return [
                'success' => true,
                'total' => 0,
                'sent_count' => 0,
                'failed_count' => 0,
                'message' => 'Tidak ada log gagal yang perlu dikirim ulang.',
            ];
        }

        $gateway = $this->checkGatewayStatus($gatewayUrlOverride);
        if (!$gateway['reachable'] || !$gateway['ready']) {
            return [
                'success' => false,
                'total' => $failedLogs->count(),
                'sent_count' => 0,
                'failed_count' => $failedLogs->count(),
                'message' => 'WA Gateway belum siap untuk kirim ulang: ' . ($gateway['message'] ?? 'Offline'),
            ];
        }

        $sentCount = 0;
        $failedCount = 0;
        $lastError = null;

        foreach ($failedLogs as $log) {
            $res = $this->retryLog($log, $gatewayUrlOverride);
            if ($res['success']) {
                $sentCount++;
            } else {
                $failedCount++;
                $lastError = $res['message'] ?? $lastError;
            }
        }

        $message = $failedCount === 0
            ? "Berhasil mengirim ulang seluruh {$sentCount} pesan failed!"
            : "Selesai kirim ulang: {$sentCount} berhasil, {$failedCount} masih gagal" . ($lastError ? " ({$lastError})" : '.');

        return [
            'success' => $sentCount > 0,
            'total' => $failedLogs->count(),
            'sent_count' => $sentCount,
            'failed_count' => $failedCount,
            'message' => $message,
        ];
    }

    /**
     * Tentukan target grup untuk retry berdasarkan histori log atau konfigurasi terkini jika target sebelumnya '-'.
     *
     * @return array{groups: array<int, WhatsappGroup>, error: ?string}
     */
    private function resolveRetryTargets(WhatsappLog $log, string $factoryCode): array
    {
        $codeGroup = trim((string) $log->target_group);
        if ($codeGroup !== '' && $codeGroup !== '-') {
            $group = WhatsappGroup::where('factory_code', $factoryCode)
                ->where('code_group', $codeGroup)
                ->first();

            if (!$group) {
                $group = new WhatsappGroup([
                    'factory_code' => $factoryCode,
                    'code_group' => $codeGroup,
                    'name' => $log->group_name ?: $codeGroup,
                ]);
            }

            return ['groups' => [$group], 'error' => null];
        }

        $setting = WhatsappSetting::with('testGroup')->where('factory_code', $factoryCode)->first();
        if (($log->mode === 'testing' || $setting?->mode === 'testing')) {
            if (!$setting?->testGroup) {
                return ['groups' => [], 'error' => 'Mode Testing aktif, tetapi Group Testing belum dipilih.'];
            }

            return ['groups' => [$setting->testGroup], 'error' => null];
        }

        $route = WhatsappRoute::with('groups')
            ->where('factory_code', $factoryCode)
            ->where('event_key', $log->event_key)
            ->first();

        if ($route && $route->groups->isNotEmpty()) {
            return ['groups' => $route->groups->all(), 'error' => null];
        }

        $defaultGroup = $this->getDefaultGroup($factoryCode);
        if ($defaultGroup) {
            return ['groups' => [$defaultGroup], 'error' => null];
        }

        return ['groups' => [], 'error' => "Belum ada Grup WhatsApp terdaftar untuk factory {$factoryCode}."];
    }

    /**
     * Eksekusi HTTP POST /send-text ke server.js tanpa menulis tabel log.
     *
     * @return array{success: bool, message_id: ?string, error: ?string}
     */
    private function postToGateway(
        WhatsappGroup $targetGroup,
        string $message,
        ?string $gatewayUrlOverride = null
    ): array {
        $gatewayUrl = rtrim($gatewayUrlOverride ?: (string) config('whatsapp.url', 'http://localhost:50521'), '/');
        $apiKey = (string) config('whatsapp.api_key', 'my-secret-key');

        try {
            $response = Http::connectTimeout(3)->timeout(10)->withHeaders([
                'x-api-key' => $apiKey,
            ])->post($gatewayUrl . '/send-text', [
                'target' => $targetGroup->code_group,
                'message' => $message,
            ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message_id' => $response->json('message_id'),
                    'error' => null,
                ];
            }

            $respJson = $response->json();
            $detail = is_array($respJson)
                ? ($respJson['message'] ?? $respJson['error'] ?? $response->body())
                : $response->body();

            return [
                'success' => false,
                'message_id' => null,
                'error' => "Gateway HTTP {$response->status()} ({$gatewayUrl}): " . trim((string) $detail),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message_id' => null,
                'error' => "Koneksi WA Gateway gagal ({$gatewayUrl}): " . $e->getMessage(),
            ];
        }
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
        $sendResult = $this->postToGateway($targetGroup, $message, $gatewayUrlOverride);

        if ($sendResult['success']) {
            $this->recordLog(
                $factory,
                $eventKey,
                $targetGroup->code_group,
                $targetGroup->name,
                $message,
                'sent',
                $mode,
                $sendResult['message_id'],
                null
            );

            $this->lastDeliveryResult = [
                'sent' => true,
                'status' => 'sent',
                'error' => null,
                'mode' => $mode,
                'event_key' => $eventKey,
            ];

            return true;
        }

        $errorMessage = $sendResult['error'] ?? 'Gagal mengirim pesan ke WA Gateway.';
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

        $this->lastDeliveryResult = [
            'sent' => false,
            'status' => 'failed',
            'error' => $errorMessage,
            'mode' => $mode,
            'event_key' => $eventKey,
        ];

        return false;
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
