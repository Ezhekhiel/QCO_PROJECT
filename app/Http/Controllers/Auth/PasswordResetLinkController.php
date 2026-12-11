<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsappRoute;
use App\Models\WhatsappSetting;
use App\Services\WhatsappService;
use App\Support\FactoryContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Tampilkan halaman form Lupa Password berbasis NIK (verifikasi via WhatsApp Group).
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Generate OTP 6 digit dan kirim langsung ke WhatsApp Group pilihan pada factory user.
     */
    public function store(Request $request, WhatsappService $whatsappService): RedirectResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:50'],
        ], [
            'nik.required' => 'NIK wajib diisi.',
        ]);

        $nik = trim($validated['nik']);
        $throttleKey = 'wa-password-reset:' . $request->ip() . ':' . $nik;

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['nik' => "Terlalu banyak permintaan kode OTP. Silakan coba lagi dalam {$seconds} detik."]);
        }

        $user = User::with('department')->where('nik', $nik)->first();

        if (! $user) {
            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['nik' => 'NIK tidak terdaftar di sistem.']);
        }

        $factoryCode = FactoryContext::normalize($user->factory_code) ?? FactoryContext::DEFAULT_CODE;
        WhatsappRoute::ensureDefaultsForFactory($factoryCode);

        $route = WhatsappRoute::with('groups')
            ->where('factory_code', $factoryCode)
            ->where('event_key', 'password_reset')
            ->first();

        if ($route && ! $route->is_active) {
            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['nik' => 'Fitur lupa password via WhatsApp sedang dinonaktifkan oleh Master.']);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(15);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'nik:' . $user->nik],
            [
                'token' => json_encode([
                    'otp_hash' => Hash::make($otp),
                    'expires_at' => $expiresAt->timestamp,
                    'attempts' => 0,
                ]),
                'created_at' => now(),
            ]
        );

        $deptName = $user->department?->nama ?? '-';
        $message = "🔐 *VERIFIKASI LUPA PASSWORD ({$factoryCode})* 🔐\n\n"
            . "*Nama:* {$user->name}\n"
            . "*NIK:* {$user->nik}\n"
            . "*Departemen:* {$deptName}\n\n"
            . "*Kode Verifikasi (OTP):* *{$otp}*\n"
            . "Berlaku selama 15 menit (s/d {$expiresAt->format('H:i')} WIB).\n"
            . 'Masukkan kode OTP ini pada halaman Reset Password untuk membuat password baru.';

        $sent = $whatsappService->sendEventMessage('password_reset', $message, [
            'factory_code' => $factoryCode,
            'skip_fcm' => true,
        ]);

        if (! $sent) {
            DB::table('password_reset_tokens')->where('email', 'nik:' . $user->nik)->delete();

            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['nik' => 'Gagal mengirim kode OTP ke WhatsApp Group. Pastikan WA Gateway aktif dan grup tujuan sudah diatur di WhatsApp Management.']);
        }

        RateLimiter::hit($throttleKey, 120);

        $setting = WhatsappSetting::with('testGroup')->where('factory_code', $factoryCode)->first();
        if ($setting?->mode === 'testing' && $setting->testGroup) {
            $targetGroupLabel = $setting->testGroup->name;
        } elseif ($route && $route->groups->isNotEmpty()) {
            $targetGroupLabel = $route->groups->pluck('name')->implode(', ');
        } else {
            $targetGroupLabel = $whatsappService->getDefaultGroup($factoryCode)?->name ?? 'WhatsApp Group';
        }

        return redirect()
            ->route('password.reset.otp', ['nik' => $user->nik])
            ->with('status', "Kode verifikasi OTP 6 digit sudah dikirim ke WhatsApp Group ({$targetGroupLabel}). Silakan cek grup tersebut dan masukkan kodenya di bawah.");
    }
}
