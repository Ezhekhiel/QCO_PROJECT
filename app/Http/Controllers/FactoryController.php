<?php

namespace App\Http\Controllers;

use App\Models\Factory;
use App\Support\FactoryContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FactoryController extends Controller
{
    private function authorizeMaster(Request $request): void
    {
        if (! $request->user()?->isMaster()) {
            if ($request->expectsJson()) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya akun Master yang dapat mengelola factory.',
                ], 403));
            }

            abort(403, 'Akses ditolak. Hanya akun Master yang dapat mengelola factory.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeMaster($request);

        return view('factories.index');
    }

    public function main(Request $request)
    {
        $this->authorizeMaster($request);

        $deptCounts = DB::table('departments')->select('factory_code', DB::raw('COUNT(*) as total'))->groupBy('factory_code')->pluck('total', 'factory_code');
        $userCounts = DB::table('users')->select('factory_code', DB::raw('COUNT(*) as total'))->groupBy('factory_code')->pluck('total', 'factory_code');
        $cellCounts = DB::table('cell_info')->select('factory_code', DB::raw('COUNT(*) as total'))->groupBy('factory_code')->pluck('total', 'factory_code');
        $qcoCounts = DB::table('qco')->select('factory_code', DB::raw('COUNT(*) as total'))->groupBy('factory_code')->pluck('total', 'factory_code');

        $factories = Factory::orderBy('id')->get()->map(function ($factory) use ($deptCounts, $userCounts, $cellCounts, $qcoCounts) {
            return [
                'id' => $factory->id,
                'code' => $factory->code,
                'name' => $factory->name,
                'short_name' => $factory->short_name,
                'is_active' => (bool) $factory->is_active,
                'departments_count' => (int) ($deptCounts[$factory->code] ?? 0),
                'users_count' => (int) ($userCounts[$factory->code] ?? 0),
                'cells_count' => (int) ($cellCounts[$factory->code] ?? 0),
                'qcos_count' => (int) ($qcoCounts[$factory->code] ?? 0),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $factories,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeMaster($request);

        $rawCode = strtoupper(trim((string) $request->input('code', '')));
        $request->merge(['code' => $rawCode]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'min:2',
                'max:20',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::notIn(['ALL']),
                Rule::unique('factories', 'code'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['required', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.required' => 'Kode factory wajib diisi.',
            'code.regex' => 'Kode factory hanya boleh huruf kapital, angka, tanda hubung (-), atau garis bawah (_).',
            'code.not_in' => 'Kode ALL tidak diperbolehkan.',
            'code.unique' => 'Kode factory tersebut sudah terdaftar.',
            'name.required' => 'Nama lengkap factory wajib diisi.',
            'short_name.required' => 'Nama singkat factory wajib diisi.',
        ]);

        $factory = Factory::create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'short_name' => trim($validated['short_name']),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Factory {$factory->short_name} ({$factory->code}) berhasil ditambahkan!",
            'data' => $factory,
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeMaster($request);

        $factory = Factory::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['required', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama lengkap factory wajib diisi.',
            'short_name.required' => 'Nama singkat factory wajib diisi.',
        ]);

        $nextActive = $request->has('is_active') ? $request->boolean('is_active') : $factory->is_active;

        if (! $nextActive && $factory->is_active) {
            $otherActiveCount = Factory::where('id', '!=', $factory->id)->where('is_active', true)->count();
            if ($otherActiveCount === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimal harus ada 1 factory yang tetap aktif.',
                ], 422);
            }
        }

        $factory->update([
            'name' => trim($validated['name']),
            'short_name' => trim($validated['short_name']),
            'is_active' => $nextActive,
        ]);

        if (! $factory->is_active && $request->session()->get(FactoryContext::SESSION_KEY) === $factory->code) {
            $fallback = Factory::where('is_active', true)->orderBy('id')->value('code') ?? FactoryContext::DEFAULT_CODE;
            $request->session()->put(FactoryContext::SESSION_KEY, $fallback);
        }

        return response()->json([
            'success' => true,
            'message' => "Data factory {$factory->code} berhasil diperbarui!",
            'data' => $factory,
        ]);
    }

    public function toggleActive(Request $request, $id)
    {
        $this->authorizeMaster($request);

        $factory = Factory::findOrFail($id);

        if ($factory->is_active) {
            $otherActiveCount = Factory::where('id', '!=', $factory->id)->where('is_active', true)->count();
            if ($otherActiveCount === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Minimal harus ada 1 factory yang tetap aktif.',
                ], 422);
            }
        }

        $factory->update([
            'is_active' => ! $factory->is_active,
        ]);

        if (! $factory->is_active && $request->session()->get(FactoryContext::SESSION_KEY) === $factory->code) {
            $fallback = Factory::where('is_active', true)->orderBy('id')->value('code') ?? FactoryContext::DEFAULT_CODE;
            $request->session()->put(FactoryContext::SESSION_KEY, $fallback);
        }

        $statusLabel = $factory->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'success' => true,
            'message' => "Factory {$factory->short_name} ({$factory->code}) berhasil {$statusLabel}!",
            'data' => $factory,
        ]);
    }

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
