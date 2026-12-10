<?php

namespace App\Http\Controllers;

use App\Support\FactoryContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FactoryController extends Controller
{
    /**
     * Ganti factory aktif untuk user Master (atau tampilan TV /QCO saat guest).
     * User non-Master tetap terkunci pada factory masing-masing.
     */
    public function switch(Request $request)
    {
        $user = $request->user();

        if ($user && ! $user->isMaster()) {
            abort(403, 'Hanya akun Master yang dapat berpindah antar factory.');
        }

        $validated = $request->validate([
            'factory_code' => ['required', 'string', Rule::in(FactoryContext::codes())],
        ], [
            'factory_code.required' => 'Kode factory wajib dipilih.',
            'factory_code.in' => 'Kode factory tidak valid.',
        ]);

        $code = FactoryContext::normalize($validated['factory_code']) ?? FactoryContext::DEFAULT_CODE;

        $sessionKey = $user ? FactoryContext::SESSION_KEY : FactoryContext::GUEST_SESSION_KEY;
        $request->session()->put($sessionKey, $code);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'factory_code' => $code,
                'factory_name' => FactoryContext::labelFor($code),
            ]);
        }

        return redirect()->back()->with('success', 'Factory aktif diubah ke ' . FactoryContext::labelFor($code));
    }
}
