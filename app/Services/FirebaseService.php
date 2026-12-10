<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Models\WhatsappSetting;
use App\Support\FactoryContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FirebaseService
{
    private ?array $serviceAccount = null;

    private ?string $projectId = null;

    /**
     * Load service account JSON secara lazy agar DI Laravel tidak gagal jika fcm.json belum ditaruh.
     */
    private function ensureLoaded(): void
    {
        if ($this->serviceAccount !== null && $this->projectId !== null) {
            return;
        }

        $configuredPath = (string) config('fcm.credentials_path', '');
        if ($configuredPath !== '') {
            $isAbsolute = Str::startsWith($configuredPath, ['/', '\\'])
                || (strlen($configuredPath) > 2 && $configuredPath[1] === ':');
            $path = $isAbsolute ? $configuredPath : base_path($configuredPath);
        } else {
            $path = storage_path('app/firebase/fcm.json');
        }

        if (! file_exists($path)) {
            throw new \Exception('FCM service account not found at: ' . $path);
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || empty($decoded['project_id']) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            throw new \Exception('Format FCM service account JSON tidak valid.');
        }

        $this->serviceAccount = $decoded;
        $this->projectId = config('fcm.project_id') ?: $decoded['project_id'];
    }

    private function base64UrlEncode($data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function getAccessToken(): string
    {
        $this->ensureLoaded();

        $cacheKey = 'fcm_oauth_token_' . md5((string) $this->serviceAccount['client_email']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ]));

        $now = time();
        $claim = $this->base64UrlEncode(json_encode([
            'iss' => $this->serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signatureInput = "$header.$claim";

        openssl_sign(
            $signatureInput,
            $signature,
            $this->serviceAccount['private_key'],
            OPENSSL_ALGO_SHA256
        );

        $jwt = "$signatureInput." . $this->base64UrlEncode($signature);

        $ch = curl_init('https://oauth2.googleapis.com/token');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
        ]);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \Exception('Gagal menghubungi Google OAuth2: ' . $curlErr);
        }

        $json = json_decode($response, true);
        if (empty($json['access_token'])) {
            throw new \Exception('Token OAuth2 FCM tidak tersedia: ' . $response);
        }

        Cache::put($cacheKey, $json['access_token'], now()->addMinutes(50));

        return $json['access_token'];
    }

    public function send(array $payload)
    {
        $token = $this->getAccessToken();

        $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer $token",
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['error' => ['message' => $curlErr]];
        }

        return json_decode($response, true) ?? [];
    }

    /**
     * Kirim notifikasi ke Android Flutter berdasarkan event QCO yang memicu pesan WhatsApp.
     *
     * @param array<string, mixed> $context
     * @return array{saved: int, sent: int, failed: int, skipped: bool}
     */
    public function sendByEvent(string $eventKey, string $rawMessage, array $context = []): array
    {
        $factoryCode = FactoryContext::normalize($context['factory_code'] ?? null) ?? FactoryContext::current();
        $setting = WhatsappSetting::where('factory_code', $factoryCode)->first();
        $isTesting = $setting?->mode === 'testing';

        $users = $this->resolveTargetUsers($eventKey, $context, $isTesting, $factoryCode);
        if ($users->isEmpty()) {
            return ['saved' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        [$title, $body] = $this->formatEventNotification($eventKey, $rawMessage, $context, $isTesting);

        $data = [
            'event_key' => $eventKey,
            'factory_code' => $factoryCode,
            'mode' => $isTesting ? 'testing' : 'running',
        ];
        if (! empty($context['qco_id'])) {
            $data['qco_id'] = (string) $context['qco_id'];
        }
        if (! empty($context['stage'])) {
            $data['stage'] = (string) $context['stage'];
        }

        return $this->sendToUsers($users, $title, $body, $data, $eventKey);
    }

    /**
     * Simpan riwayat ke app_notifications dan kirim FCM ke seluruh perangkat milik user target.
     *
     * @param Collection<int, User> $users
     * @param array<string, mixed> $data
     * @return array{saved: int, sent: int, failed: int, skipped: bool}
     */
    public function sendToUsers(
        Collection $users,
        string $title,
        string $body,
        array $data = [],
        ?string $eventKey = null
    ): array {
        $userIds = $users->pluck('id')->filter()->unique()->values();
        if ($userIds->isEmpty()) {
            return ['saved' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $now = now();
        $qcoId = isset($data['qco_id']) ? (int) $data['qco_id'] : null;
        $factoryCode = FactoryContext::normalize($data['factory_code'] ?? null) ?? FactoryContext::current();
        $encodedData = empty($data) ? null : json_encode($data);

        $rows = $userIds->map(fn ($uid) => [
            'user_id' => $uid,
            'event_key' => $eventKey,
            'factory_code' => $factoryCode,
            'qco_id' => $qcoId,
            'title' => Str::limit($title, 255, ''),
            'body' => $body,
            'data' => $encodedData,
            'is_read' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        AppNotification::insert($rows);
        $savedCount = count($rows);

        if (! config('fcm.enabled')) {
            return ['saved' => $savedCount, 'sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $tokens = UserDeviceToken::whereIn('user_id', $userIds)->get();
        if ($tokens->isEmpty()) {
            return ['saved' => $savedCount, 'sent' => 0, 'failed' => 0, 'skipped' => false];
        }

        $sent = 0;
        $failed = 0;

        foreach ($tokens as $deviceToken) {
            $result = $this->sendToToken($deviceToken->fcm_token, $title, $body, $data);

            if ($result['ok']) {
                $sent++;
                $deviceToken->update(['last_used_at' => $now]);
            } else {
                $failed++;
                if ($result['unregistered']) {
                    $deviceToken->delete();
                }
            }
        }

        return ['saved' => $savedCount, 'sent' => $sent, 'failed' => $failed, 'skipped' => false];
    }

    /**
     * Format payload FCM HTTP v1 dan kirim melalui send(array $payload).
     *
     * @param array<string, mixed> $data
     * @return array{ok: bool, unregistered: bool, message?: string}
     */
    public function sendToToken(string $fcmToken, string $title, string $body, array $data = []): array
    {
        $stringData = [];
        foreach ($data as $k => $v) {
            $stringData[(string) $k] = is_scalar($v) ? (string) $v : json_encode($v);
        }

        $payload = [
            'message' => [
                'token' => $fcmToken,
                'notification' => [
                    'title' => $title,
                    'body' => Str::limit($body, 240),
                ],
                'data' => $stringData,
                'android' => [
                    'priority' => 'high',
                    'notification' => [
                        'channel_id' => config('fcm.android_channel_id', 'qco_notifications'),
                        'sound' => 'default',
                    ],
                ],
            ],
        ];

        try {
            $response = $this->send($payload);

            if (! empty($response['name']) && empty($response['error'])) {
                return ['ok' => true, 'unregistered' => false];
            }

            $errorCode = $response['error']['details'][0]['errorCode'] ?? $response['error']['status'] ?? '';
            $isUnregistered = in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true);

            Log::warning("FCM send failed ({$errorCode}): " . json_encode($response));

            return [
                'ok' => false,
                'unregistered' => $isUnregistered,
                'message' => $response['error']['message'] ?? 'Unknown FCM error',
            ];
        } catch (\Throwable $e) {
            Log::error('FCM send exception: ' . $e->getMessage());

            return ['ok' => false, 'unregistered' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param array<string, mixed> $context
     * @return Collection<int, User>
     */
    private function resolveTargetUsers(string $eventKey, array $context, bool $isTesting, string $factoryCode): Collection
    {
        if ($isTesting) {
            $testerNik = (string) config('fcm.tester_nik', '187225');
            return User::where('nik', $testerNik)->get();
        }

        $query = User::with('department')
            ->where(function ($fq) use ($factoryCode) {
                $fq->where('factory_code', $factoryCode)
                    ->orWhere('is_master', true)
                    ->orWhere('nik', '187225');
            });

        $stage = $context['stage'] ?? null;
        if ($stage === 'Mass Production') {
            $query->where(function ($q) {
                $q->where('is_master', true)
                    ->orWhere('nik', '187225')
                    ->orWhereDoesntHave('department', fn ($dq) => $dq->where('nama', 'DEVELOPMENT'));
            });
        } elseif ($stage === 'Production Trial') {
            $query->where(function ($q) {
                $q->where('is_master', true)
                    ->orWhere('nik', '187225')
                    ->orWhereDoesntHave('department', fn ($dq) => $dq->where('nama', 'PE'));
            });
        }

        if ($eventKey === 'qco_overdue_reminder') {
            $query->where(function ($q) {
                $q->where('is_master', true)
                    ->orWhere('nik', '187225')
                    ->orWhereHas('department', fn ($dq) => $dq->whereIn('nama', ['PRODUCTION', 'PLANNER', 'LEAN']));
            });
        }

        return $query->get();
    }

    /**
     * @param array<string, mixed> $context
     * @return array{0: string, 1: string}
     */
    private function formatEventNotification(string $eventKey, string $rawMessage, array $context, bool $isTesting): array
    {
        $titles = [
            'qco_created' => 'Jadwal QCO Baru',
            'qco_rescheduled' => 'Jadwal QCO Di-Reschedule',
            'qco_cancelled' => 'Jadwal QCO Dibatalkan',
            'qco_morning_reminder' => 'Pengingat Persiapan QCO',
            'qco_overdue_reminder' => 'QCO Overdue Reminder',
        ];

        $title = $titles[$eventKey] ?? 'Notifikasi QCO';
        if (! empty($context['model'])) {
            $title .= ': ' . $context['model'];
        }
        if ($isTesting) {
            $title = '[TEST] ' . $title;
        }

        $cleanBody = str_replace('*', '', $rawMessage);
        $cleanBody = preg_replace("/\n{3,}/", "\n\n", trim($cleanBody)) ?: $title;

        return [$title, $cleanBody];
    }
}
