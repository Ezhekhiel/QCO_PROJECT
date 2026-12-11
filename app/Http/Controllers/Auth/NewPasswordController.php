<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Tampilkan halaman verifikasi OTP WhatsApp & buat password baru.
     */
    public function createOtp(Request $request): View
    {
        return view('auth.reset-password-otp', [
            'nik' => (string) $request->query('nik', old('nik', '')),
        ]);
    }

    /**
     * Verifikasi kode OTP WhatsApp dan simpan password baru user.
     */
    public function storeOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:50'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'nik.required' => 'NIK wajib diisi.',
            'otp.required' => 'Kode verifikasi OTP wajib diisi.',
            'otp.digits' => 'Kode verifikasi OTP harus berupa 6 digit angka.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $nik = trim($validated['nik']);
        $user = User::where('nik', $nik)->first();
        if (! $user) {
            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['nik' => 'NIK tidak terdaftar di sistem.']);
        }

        $tokenKey = 'nik:' . $user->nik;
        $record = DB::table('password_reset_tokens')->where('email', $tokenKey)->first();

        if (! $record) {
            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['otp' => 'Kode OTP tidak ditemukan atau sudah digunakan. Silakan minta kode baru.']);
        }

        $payload = json_decode((string) $record->token, true);
        if (! is_array($payload) || empty($payload['otp_hash']) || empty($payload['expires_at'])) {
            DB::table('password_reset_tokens')->where('email', $tokenKey)->delete();

            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['otp' => 'Data verifikasi OTP tidak valid. Silakan minta kode baru.']);
        }

        if (now()->timestamp > (int) $payload['expires_at']) {
            DB::table('password_reset_tokens')->where('email', $tokenKey)->delete();

            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['otp' => 'Kode OTP sudah kedaluwarsa (lebih dari 15 menit). Silakan minta kode baru.']);
        }

        $attempts = (int) ($payload['attempts'] ?? 0);
        if ($attempts >= 5) {
            DB::table('password_reset_tokens')->where('email', $tokenKey)->delete();

            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['otp' => 'Terlalu banyak percobaan OTP salah. Silakan minta kode OTP baru.']);
        }

        if (! Hash::check($validated['otp'], (string) $payload['otp_hash'])) {
            $payload['attempts'] = $attempts + 1;
            DB::table('password_reset_tokens')
                ->where('email', $tokenKey)
                ->update(['token' => json_encode($payload)]);

            $remaining = max(0, 5 - $payload['attempts']);

            return back()
                ->withInput($request->only('nik'))
                ->withErrors(['otp' => "Kode OTP tidak sesuai. Sisa percobaan: {$remaining} kali."]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('password_reset_tokens')->where('email', $tokenKey)->delete();

        event(new PasswordReset($user));

        return redirect()
            ->route('login')
            ->with('status', 'Password berhasil direset! Silakan login dengan password baru Anda.');
    }

    /**
     * Display the password reset view (token-based fallback).
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        return $status == Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withInput($request->only('email'))
                ->withErrors(['email' => __($status)]);
    }
}
