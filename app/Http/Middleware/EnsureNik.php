<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNik
{
    /**
     * Batasi akses route hanya untuk user dengan NIK yang diizinkan.
     */
    public function handle(Request $request, Closure $next, string ...$niks): Response
    {
        if (! auth()->check()) {
            return redirect('/login');
        }

        $userNik = (string) auth()->user()->nik;

        if (! in_array($userNik, $niks, true)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Fitur ini hanya dapat diakses oleh user berwenang.',
                ], 403);
            }

            abort(403, 'Akses ditolak. Fitur ini hanya dapat diakses oleh user berwenang.');
        }

        return $next($request);
    }
}
