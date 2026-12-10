<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Support\FactoryContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthApiController extends Controller
{
    /**
     * Login Flutter menggunakan NIK dan password, mengembalikan Sanctum Bearer Token.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'nik' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'nik.required' => 'NIK wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $user = User::with(['department', 'role'])
            ->where('nik', $credentials['nik'])
            ->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'NIK atau password tidak sesuai.',
            ], 401);
        }

        $tokenName = $credentials['device_name'] ?? 'flutter-app';
        $token = $user->createToken($tokenName)->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUser($user),
        ]);
    }

    /**
     * Ambil profil & hak akses user yang sedang login.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['department', 'role']);

        return response()->json([
            'success' => true,
            'user' => $this->formatUser($user),
        ]);
    }

    /**
     * Logout & hapus token aktif saat ini.
     */
    public function logout(Request $request): JsonResponse
    {
        if ($fcmToken = $request->input('fcm_token')) {
            UserDeviceToken::where('token_hash', hash('sha256', trim((string) $fcmToken)))
                ->where('user_id', $request->user()->id)
                ->delete();
        }

        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * Format data user & flag permission untuk kebutuhan UI Flutter.
     *
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        $user->loadMissing(['department', 'role']);
        $deptName = $user->department?->nama;
        $isMaster = $user->isMaster();
        $factoryCode = FactoryContext::normalize($user->factory_code) ?? FactoryContext::DEFAULT_CODE;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'nik' => $user->nik,
            'email' => $user->email,
            'factory_code' => $factoryCode,
            'factory_name' => FactoryContext::labelFor($factoryCode),
            'available_factories' => $isMaster
                ? FactoryContext::available()->map(fn ($f) => [
                    'code' => $f->code,
                    'name' => $f->name,
                    'short_name' => $f->short_name,
                ])->values()->all()
                : [],
            'department_id' => $user->department_id,
            'department_name' => $deptName,
            'role_id' => $user->role_id,
            'role_name' => $user->role?->name,
            'is_master' => $isMaster,
            'permissions' => [
                'is_master' => $isMaster,
                'is_planner' => $isMaster || $deptName === 'PLANNER',
                'is_production' => $isMaster || $deptName === 'PRODUCTION',
                'is_lean' => $isMaster || $deptName === 'LEAN',
                'is_development' => $deptName === 'DEVELOPMENT',
                'is_pe' => $deptName === 'PE',
            ],
        ];
    }
}
