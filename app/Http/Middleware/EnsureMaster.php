<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMaster
{
    /**
     * Batasi akses route hanya untuk akun dengan hak akses Master.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return redirect('/login');
        }

        if (! $request->user()->isMaster()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Fitur ini hanya dapat diakses oleh akun Master.',
                ], 403);
            }

            abort(403, 'Akses ditolak. Fitur ini hanya dapat diakses oleh akun Master.');
        }

        return $next($request);
    }
}
