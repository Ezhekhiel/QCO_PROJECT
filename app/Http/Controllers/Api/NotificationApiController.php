<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\UserDeviceToken;
use App\Services\FirebaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationApiController extends Controller
{
    /**
     * POST /api/fcm-token
     * Simpan atau perbarui FCM token perangkat Android milik user login.
     */
    public function registerToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string', 'max:4096'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
        ]);

        $token = trim($validated['fcm_token']);
        $hash = hash('sha256', $token);

        $record = UserDeviceToken::updateOrCreate(
            ['token_hash' => $hash],
            [
                'user_id' => $request->user()->id,
                'fcm_token' => $token,
                'device_name' => $validated['device_name'] ?? 'android',
                'platform' => $validated['platform'] ?? 'android',
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'FCM token berhasil disimpan.',
            'data' => [
                'id' => $record->id,
                'device_name' => $record->device_name,
                'platform' => $record->platform,
            ],
        ]);
    }

    /**
     * DELETE /api/fcm-token
     * Hapus FCM token saat logout atau nonaktifkan notifikasi di perangkat.
     */
    public function removeToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => ['required', 'string'],
        ]);

        $hash = hash('sha256', trim($validated['fcm_token']));

        UserDeviceToken::where('token_hash', $hash)
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'FCM token berhasil dihapus.',
        ]);
    }

    /**
     * GET /api/notifications
     * Daftar riwayat notifikasi user + jumlah belum dibaca.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $notifications = AppNotification::where('user_id', $userId)
            ->latest('id')
            ->paginate(20);

        $unreadCount = AppNotification::where('user_id', $userId)
            ->where('is_read', false)
            ->count();

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }

    /**
     * POST /api/notifications/{id}/read
     */
    public function markAsRead(Request $request, $id): JsonResponse
    {
        $notification = AppNotification::where('user_id', $request->user()->id)
            ->findOrFail($id);

        if (!$notification->is_read) {
            $notification->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi ditandai sudah dibaca.',
        ]);
    }

    /**
     * POST /api/notifications/read-all
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        AppNotification::where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
        ]);
    }

    /**
     * POST /api/notifications/test
     * Uji kirim FCM ke perangkat milik user yang sedang login.
     */
    public function sendTest(Request $request, FirebaseService $firebaseService): JsonResponse
    {
        $user = $request->user();
        $result = $firebaseService->sendToUsers(
            collect([$user]),
            'Test Notifikasi QCO',
            'Koneksi notifikasi FCM ke perangkat Anda berhasil!',
            ['event_key' => 'manual_test'],
            'manual_test'
        );

        return response()->json([
            'success' => true,
            'message' => config('fcm.enabled')
                ? "Notifikasi test diproses (tersimpan: {$result['saved']}, terkirim FCM: {$result['sent']}, gagal: {$result['failed']})."
                : 'Notifikasi tersimpan di riwayat, namun FCM_ENABLED masih false di .env.',
            'result' => $result,
        ]);
    }
}
