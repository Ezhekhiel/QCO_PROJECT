<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\department;
use App\Support\FactoryContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class departmentController extends Controller
{
    public function index() {
        return view('auth.department');
    }
    public function main(Request $request) {
        if ($request->ajax()) {
            $factoryCode = FactoryContext::current($request->user(), $request);
            $departments = department::where('factory_code', $factoryCode)->get();

            return response()->json([
                'success' => true,
                'data' => $departments
            ]);
        }
    }
    public function import_department(Request $request) {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $request->validate([
            'department' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'nama')->where('factory_code', $factoryCode),
            ],
        ], [
            'department.required' => 'Nama departemen wajib diisi.',
            'department.unique' => 'Nama departemen sudah ada di factory ini.'
        ]);

        try {
            // Simpan data ke database
            $department = department::firstOrCreate([
                'factory_code' => $factoryCode,
                'nama' => $request->department
            ]);

            if (!$department->wasRecentlyCreated) {
                return response()->json([
                    'success' => false,
                    'message' =>  'Department tersebut sudah ada!'
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Departemen berhasil ditambahkan!',
                'data' => $department
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan data: ' . $e->getMessage()
            ], 500);
        }
    }
    // 1. Mengambil data departemen untuk modal edit
    public function edit(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $department = department::where('factory_code', $factoryCode)->findOrFail($id);
        return response()->json([
            'success' => true,
            'data' => $department
        ]);
    }

    // 2. Memproses update data departemen
    public function update(Request $request, $id)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $department = department::where('factory_code', $factoryCode)->findOrFail($id);

        $request->validate([
            'nama' => [
                'required',
                'string',
                'max:255',
                Rule::unique('departments', 'nama')
                    ->where('factory_code', $factoryCode)
                    ->ignore($department->id),
            ],
        ], [
            'nama.required' => 'Nama departemen wajib diisi.',
            'nama.unique'   => 'Nama departemen sudah ada di factory ini.',
        ]);

        try {
            $department->update([
                'nama' => $request->nama
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Departemen berhasil diperbarui!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui departemen: ' . $e->getMessage()
            ], 500);
        }
    }

    // 3. Menghapus data departemen
    public function destroy(Request $request, $id)
    {
        try {
            $factoryCode = FactoryContext::current($request->user(), $request);
            $department = department::where('factory_code', $factoryCode)->findOrFail($id);
            $department->delete();

            return response()->json([
                'success' => true,
                'message' => 'Departemen berhasil dihapus!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus departemen: ' . $e->getMessage()
            ], 500);
        }
    }
}
