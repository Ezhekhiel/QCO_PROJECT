<?php

namespace App\Support;

use App\Models\Factory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class FactoryContext
{
    public const DEFAULT_CODE = 'PWI2';

    public const SESSION_KEY = 'active_factory_code';

    public const GUEST_SESSION_KEY = 'guest_factory_code';

    /**
     * Daftar factory aktif dari tabel factories (dengan fallback aman).
     *
     * @return Collection<int, Factory>
     */
    public static function available(): Collection
    {
        try {
            $rows = Factory::where('is_active', true)->orderBy('id')->get();
            if ($rows->isNotEmpty()) {
                return $rows;
            }
        } catch (\Throwable) {
            // Abaikan jika dipanggil sebelum migrasi selesai
        }

        return collect([
            new Factory(['code' => 'PWI2', 'name' => 'PT. Parkland World Indonesia 2', 'short_name' => 'PT. PWI 2', 'is_active' => true]),
            new Factory(['code' => 'PWI3', 'name' => 'PT. Parkland World Indonesia 3', 'short_name' => 'PT. PWI 3', 'is_active' => true]),
            new Factory(['code' => 'PWI5', 'name' => 'PT. Parkland World Indonesia 5', 'short_name' => 'PT. PWI 5', 'is_active' => true]),
        ]);
    }

    /**
     * Daftar kode factory valid (mis. ['PWI2', 'PWI3', 'PWI5']).
     *
     * @return array<int, string>
     */
    public static function codes(): array
    {
        return self::available()->pluck('code')->map(fn ($c) => strtoupper((string) $c))->values()->all();
    }

    /**
     * Normalisasi dan validasi kode factory; kembalikan null jika tidak valid.
     */
    public static function normalize(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $upper = strtoupper(trim($code));
        if ($upper === '' || $upper === 'ALL') {
            return null;
        }

        return in_array($upper, self::codes(), true) ? $upper : null;
    }

    /**
     * Ambil kode factory aktif untuk user/request saat ini (SELALU tunggal, tidak pernah ALL).
     * - User non-Master terkunci ke users.factory_code.
     * - User Master memakai ?factory / header X-Factory-Code / session active_factory_code.
     * - Guest (/QCO TV) memakai ?factory / session guest_factory_code (default PWI2).
     */
    public static function current(?User $user = null, ?Request $request = null): string
    {
        $request ??= app()->bound('request') ? request() : null;
        $user ??= $request?->user() ?? Auth::user();

        if ($user) {
            $userFactory = self::normalize($user->factory_code) ?? self::DEFAULT_CODE;

            if (! $user->isMaster()) {
                return $userFactory;
            }

            if ($request) {
                $requested = self::normalize(
                    $request->input('factory')
                    ?? $request->query('factory')
                    ?? $request->header('X-Factory-Code')
                );
                if ($requested !== null) {
                    if ($request->hasSession()) {
                        $request->session()->put(self::SESSION_KEY, $requested);
                    }

                    return $requested;
                }

                if ($request->hasSession()) {
                    $sessionFactory = self::normalize($request->session()->get(self::SESSION_KEY));
                    if ($sessionFactory !== null) {
                        return $sessionFactory;
                    }
                }
            }

            return $userFactory;
        }

        if ($request) {
            $requested = self::normalize(
                $request->query('factory')
                ?? $request->input('factory')
                ?? $request->header('X-Factory-Code')
            );
            if ($requested !== null) {
                if ($request->hasSession()) {
                    $request->session()->put(self::GUEST_SESSION_KEY, $requested);
                }

                return $requested;
            }

            if ($request->hasSession()) {
                $guestFactory = self::normalize($request->session()->get(self::GUEST_SESSION_KEY));
                if ($guestFactory !== null) {
                    return $guestFactory;
                }
            }
        }

        return self::DEFAULT_CODE;
    }

    /**
     * Ambil model Factory yang sedang aktif.
     */
    public static function currentFactory(?User $user = null, ?Request $request = null): Factory
    {
        $code = self::current($user, $request);

        return self::available()->firstWhere('code', $code)
            ?? new Factory([
                'code' => $code,
                'name' => 'PT. Parkland World Indonesia ' . ltrim($code, 'PWI'),
                'short_name' => 'PT. ' . $code,
                'is_active' => true,
            ]);
    }

    /**
     * Label lengkap factory berdasarkan kode (mis. PT. Parkland World Indonesia 2).
     */
    public static function labelFor(?string $code): string
    {
        $normalized = self::normalize($code) ?? self::DEFAULT_CODE;

        return self::available()->firstWhere('code', $normalized)?->name
            ?? ('PT. Parkland World Indonesia ' . ltrim($normalized, 'PWI'));
    }

    /**
     * Apakah user saat ini boleh mengganti factory aktif.
     */
    public static function canSwitch(?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user) {
            return true; // Guest di /QCO dapat memilih PWI2/PWI3/PWI5
        }

        return $user->isMaster();
    }
}
