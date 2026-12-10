<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\department;
use App\Models\qco___preparation_list;
use App\Support\FactoryContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QcoListController extends Controller
{
    public function index(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        // Urutkan dropdown department berdasarkan ID database
        $department = department::where('factory_code', $factoryCode)->orderBy('id', 'asc')->get();

        return view('qco.qco_list', ['department' => $department]);
    }
    public function main(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        // Urutkan berdasarkan ID department,
        // kemudian ID preparation list
        $list = qco___preparation_list::with('department')
            ->where('factory_code', $factoryCode)
            ->orderBy('department_id', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $list
        ]);
}
    public function store(Request $request) {
        $factoryCode = FactoryContext::current($request->user(), $request);

        // 1. Validasi input dari form
        $request->validate([
            'department_id' => ['required', Rule::exists('departments', 'id')->where('factory_code', $factoryCode)],
            'list'          => 'required|string|max:255',
        ], [
            'list.required'          => 'Pilihan hak akses (list) wajib diisi.',
            'department_id.required' => 'Pilihan departemen wajib diisi.',
            'department_id.exists'   => 'Departemen yang dipilih tidak valid untuk factory ini.',
        ]);

        try {
            // 2. Simpan ke database
            $role = qco___preparation_list::create([
                'factory_code'  => $factoryCode,
                'list'          => $request->list,
                'department_id' => $request->department_id,
            ]);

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
        try {
            $factoryCode = FactoryContext::current($request->user(), $request);
            $role = qco___preparation_list::where('factory_code', $factoryCode)->findOrFail($id);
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
        $factoryCode = FactoryContext::current($request->user(), $request);
        $list = qco___preparation_list::where('factory_code', $factoryCode)->findOrFail($id);
        return response()->json([
            'success' => true,
            'data' => $list
        ]);
    }

    // 2. Memproses update data ke database
    public function update(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $request->validate([
            'list'          => 'required|string|max:255',
            'department_id' => ['required', Rule::exists('departments', 'id')->where('factory_code', $factoryCode)],
        ], [
            'list.required'          => 'Pilihan hak akses (list) wajib diisi.',
            'department_id.required' => 'Pilihan departemen wajib diisi.',
            'department_id.exists'   => 'Departemen yang dipilih tidak valid untuk factory ini.',
        ]);

        try {
            $list = qco___preparation_list::where('factory_code', $factoryCode)->findOrFail($id);
            $list->update([
                'list'          => $request->list,
                'department_id' => $request->department_id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'List berhasil diperbarui!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui list: ' . $e->getMessage()
            ], 500);
        }
    }
}
