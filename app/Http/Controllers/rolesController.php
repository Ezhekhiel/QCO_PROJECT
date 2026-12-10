<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\department;
use App\Models\Role;
use App\Support\FactoryContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class rolesController extends Controller
{
    private function authorizeRoleOwner(Request $request): void
    {
        if ((string) $request->user()?->nik !== '187225') {
            if ($request->expectsJson()) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya NIK 187225 yang dapat mengelola role.',
                ], 403));
            }
            abort(403, 'Akses ditolak. Hanya NIK 187225 yang dapat mengelola role.');
        }
    }

    public function index(Request $request) {
        $this->authorizeRoleOwner($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        $department = department::where('factory_code', $factoryCode)->get();
        return view('auth.roles',['department'=>$department]);
    }
    public function main(Request $request) {
        $this->authorizeRoleOwner($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        $role = Role::with('department')->where('factory_code', $factoryCode)->get();
         return response()->json([
                'success' => true,
                'data' => $role
            ]);
    }
    public function store(Request $request) {
        $this->authorizeRoleOwner($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        // 1. Validasi input dari form
        $request->validate([
            'role'          => 'required|string|max:255',
            'department_id' => ['required', Rule::exists('departments', 'id')->where('factory_code', $factoryCode)],
        ], [
            'role.required'          => 'Pilihan hak akses (role) wajib diisi.',
            'department_id.required' => 'Pilihan departemen wajib diisi.',
            'department_id.exists'   => 'Departemen yang dipilih tidak valid untuk factory ini.',
        ]);

        try {
            $defaults = [];
            if (Schema::hasColumn('roles', 'is_master')) {
                $defaults['is_master'] = strtolower(trim((string) $request->role)) === 'master';
            }

            $role = Role::firstOrCreate(
                [
                    'factory_code' => $factoryCode,
                    'name' => $request->role,
                    'department_id' => $request->department_id,
                ],
                $defaults
            );

            if (!$role->wasRecentlyCreated) {
                return response()->json([
                    'success' => false,
                    'message' =>  'Role tersebut sudah ada!'
                ], 500);
            }

            // 3. Kembalikan response sukses (JSON atau Redirect sesuai kebutuhan Anda)
            return response()->json([
                'success' => true,
                'message' => 'Role berhasil ditambahkan!',
                'data'    => $role
            ]);

            // Atau jika form Anda menggunakan metode submit biasa (bukan AJAX):
            // return redirect()->back()->with('success', 'Role berhasil ditambahkan!');

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan role: ' . $e->getMessage()
            ], 500);
        }
    }
    public function destroy(Request $request, $id)
    {
        $this->authorizeRoleOwner($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        try {
            $role = Role::where('factory_code', $factoryCode)->findOrFail($id);
            if ($role->is_master) {
                return response()->json([
                    'success' => false,
                    'message' => 'Role Master utama tidak dapat dihapus!'
                ], 403);
            }
            $role->delete();

            return response()->json([
                'success' => true,
                'message' => 'Role berhasil dihapus!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus role: ' . $e->getMessage()
            ], 500);
        }
    }
    public function edit(Request $request, $id)
    {
        $this->authorizeRoleOwner($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        $role = Role::where('factory_code', $factoryCode)->findOrFail($id);
        return response()->json([
            'success' => true,
            'data' => $role
        ]);
    }

    // 2. Memproses update data ke database
    public function update(Request $request, $id)
    {
        $this->authorizeRoleOwner($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        $request->validate([
            'role'          => 'required|string|max:255',
            'department_id' => ['required', Rule::exists('departments', 'id')->where('factory_code', $factoryCode)],
        ]);

        try {
            $role = Role::where('factory_code', $factoryCode)->findOrFail($id);
            $updateData = [
                'name'          => $request->role,
                'department_id' => $request->department_id,
            ];
            if (Schema::hasColumn('roles', 'is_master')) {
                $updateData['is_master'] = strtolower(trim((string) $request->role)) === 'master';
            }
            $role->update($updateData);

            return response()->json([
                'success' => true,
                'message' => 'Role berhasil diperbarui!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui role: ' . $e->getMessage()
            ], 500);
        }
    }
}
