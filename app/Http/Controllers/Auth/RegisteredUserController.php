<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\department;
use App\Support\FactoryContext;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Request $request): View
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $department = department::where('factory_code', $factoryCode)->get();
        return view('auth.register',['department'=>$department]);
    }
    public function main(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $users = User::with(['department', 'role'])
            ->where('factory_code', $factoryCode)
            ->latest()
            ->get();
        return response()->json([
            'success' => true,
            'data' => $users
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
   // Menyimpan user baru via AJAX
    public function store(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'nik'           => ['required', 'string', 'max:50', 'unique:users,nik'],
            'email'         => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'password'      => ['required'],
            'department_id' => ['required', Rule::exists('departments', 'id')->where('factory_code', $factoryCode)],
            'role_id'       => ['required', Rule::exists('roles', 'id')->where('factory_code', $factoryCode)],
        ], [
            'name.required'          => 'Nama wajib diisi.',
            'nik.required'           => 'NIK wajib diisi.',
            'nik.unique'             => 'NIK sudah terdaftar.',
            'email.required'         => 'Email wajib diisi.',
            'password.required'      => 'Password wajib diisi.',
            'department_id.required' => 'Departemen wajib dipilih.',
            'department_id.exists'   => 'Departemen tidak sesuai factory aktif.',
            'role_id.required'       => 'Role wajib dipilih.',
            'role_id.exists'         => 'Role tidak sesuai factory aktif.',
        ]);

        try {
            $selectedRole = Role::where('factory_code', $factoryCode)->findOrFail($request->role_id);
            $isAssigningMaster = (bool) ($selectedRole->is_master ?? false)
                || strtolower(trim((string) $selectedRole->name)) === 'master';

            if ($isAssigningMaster && (string) Auth::user()?->nik !== '187225') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Hanya NIK 187225 yang dapat menambahkan akun Master baru!',
                ], 403);
            }

            $userData = [
                'name'          => $request->name,
                'nik'           => $request->nik,
                'email'         => $request->email,
                'password'      => Hash::make($request->password), // Hash password standar Laravel
                'department_id' => $request->department_id,
                'role_id'       => $request->role_id,
                'factory_code'  => $factoryCode,
            ];

            if (Schema::hasColumn('users', 'is_master')) {
                $userData['is_master'] = $isAssigningMaster;
            }

            $user = User::create($userData);

            return response()->json([
                'success' => true,
                'message' => 'User berhasil ditambahkan!',
                'data'    => $user
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan user: ' . $e->getMessage()
            ], 500);
        }
    }
    // Menghapus user
    public function destroy(Request $request, $id)
    {
        try {
            $factoryCode = FactoryContext::current($request->user(), $request);
            $user = User::where('factory_code', $factoryCode)->findOrFail($id);
            if ((string) $user->nik === '187225') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun Master utama (187225) tidak dapat dihapus!',
                ], 403);
            }
            if ($user->isMaster() && (string) Auth::user()?->nik !== '187225') {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya NIK 187225 yang dapat menghapus akun Master!',
                ], 403);
            }
            $user->delete();

            return response()->json([
                'success' => true,
                'message' => 'User berhasil dihapus!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus user: ' . $e->getMessage()
            ], 500);
        }
    }

    // Ubah role/departemen user existing (khusus NIK 187225)
    public function updateRole(Request $request, $id)
    {
        if ((string) Auth::user()?->nik !== '187225') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Hanya NIK 187225 yang dapat merubah role user.',
            ], 403);
        }

        $factoryCode = FactoryContext::current($request->user(), $request);

        $validated = $request->validate([
            'department_id' => ['required', Rule::exists('departments', 'id')->where('factory_code', $factoryCode)],
            'role_id'       => ['required', Rule::exists('roles', 'id')->where('factory_code', $factoryCode)],
        ]);

        $targetUser = User::where('factory_code', $factoryCode)->findOrFail($id);
        $selectedRole = Role::where('factory_code', $factoryCode)->findOrFail($validated['role_id']);

        if ((int) $selectedRole->department_id !== (int) $validated['department_id']) {
            return response()->json([
                'success' => false,
                'message' => 'Role yang dipilih tidak sesuai dengan departemen.',
            ], 422);
        }

        $isMasterRole = (bool) ($selectedRole->is_master ?? false)
            || strtolower(trim((string) $selectedRole->name)) === 'master';

        $updatePayload = [
            'department_id' => $validated['department_id'],
            'role_id'       => $validated['role_id'],
        ];

        if (Schema::hasColumn('users', 'is_master')) {
            // Akun utama 187225 tetap menjaga flag is_master=true
            $updatePayload['is_master'] = ((string) $targetUser->nik === '187225') ? true : $isMasterRole;
        }

        $targetUser->update($updatePayload);

        return response()->json([
            'success' => true,
            'message' => 'Role user berhasil diperbarui!',
            'data'    => $targetUser->fresh(['department', 'role']),
        ]);
    }

    // Opsional: API untuk mengambil role berdasarkan department yang dipilih
    public function getRolesByDepartment(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        // Mengambil data dari query string (?department_id=...)
        $departmentId = $request->input('department_id');

        $query = Role::where('factory_code', $factoryCode)->where('department_id', $departmentId);
        if ((string) Auth::user()?->nik !== '187225') {
            if (Schema::hasColumn('roles', 'is_master')) {
                $query->where('is_master', false);
            }
            $query->whereRaw('LOWER(name) != ?', ['master']);
        }
        $roles = $query->get();

        return response()->json([
            'success' => true,
            'data' => $roles
        ]);
    }
}
