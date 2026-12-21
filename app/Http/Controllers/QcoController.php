<?php

namespace App\Http\Controllers;

use App\Models\qco;
use App\Models\cell_info;
use App\Models\qco___status;
use App\Models\qco___preparation;
use App\Models\qco___preparation_files;
use App\Models\qco___preparation_list;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\QcoService;
use App\Services\WhatsappService;
use App\Support\FactoryContext;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class QcoController extends Controller
{
    public function form(Request $request)
    {
        // Ambil data user yang sedang login
        $user = Auth::user();
        $user->load(['department', 'role']);
        $department = $user->department?->nama;
        $isMaster = $user->isMaster();
        $factoryCode = FactoryContext::current($user, $request);

        $selectedCells = $request->input('cell', []);

        $currentMonth = $request->input('month') ? $request->input('month') . '-01' : Carbon::now()->format('Y-m-d');
        // Ambil data qco berdasarkan rentang bulan yang sedang aktif di kalender & factory aktif
        $start = Carbon::parse($currentMonth)->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $end = Carbon::parse($currentMonth)->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $qcoList = qco::with(['qco_status', 'user', 'user.department', 'user.role', 'preparations', 'cell_info', 'preparations.preparation_file', 'preparations.user'])
            ->where('factory_code', $factoryCode)
            ->whereBetween('change_over_date', [$start, $end])
            ->whereHas('user', function ($query) {
                $query->where('is_master', true)
                    ->orWhere('nik', '187225')
                    ->orWhereHas('department', function ($dq) {
                        $dq->where('nama', 'PLANNER');
                    });
            })
            ->when(!empty($selectedCells), function ($query) use ($selectedCells) {
                return $query->whereIn('cell', $selectedCells);
            })
            ->get();

        // 2. Filter / buang data berdasarkan department dan stage-nya (Master melihat semua stage)
        if (!$isMaster && $department === 'DEVELOPMENT') {
            $qcoList = $qcoList->reject(function ($item) {
                return $item->stage === 'Mass Production';
            });
        }

        if (!$isMaster && $department === 'PE') {
            $qcoList = $qcoList->reject(function ($item) {
                return $item->stage === 'Production Trial';
            });
        }

        $list = $isMaster
            ? qco___preparation_list::with('department')->where('factory_code', $factoryCode)->orderBy('department_id')->get()
            : qco___preparation_list::where('factory_code', $factoryCode)->where('department_id', $user->department_id)->get();

        // Tambahkan perhitungan persentase ke setiap objek di dalam $qcoList
        $qcoList = $qcoList->map(function ($qco) use ($list, $isMaster) {
            $applicableList = $isMaster
                ? $list->filter(function ($item) use ($qco) {
                    $deptName = $item->department?->nama;
                    if ($qco->stage === 'Mass Production' && $deptName === 'DEVELOPMENT') {
                        return false;
                    }
                    if ($qco->stage !== 'Mass Production' && $deptName === 'PE') {
                        return false;
                    }
                    return true;
                })->values()
                : $list;

            $totalMasterList = $applicableList->count();
            $selectedIds = $qco->preparations->pluck('id_list')->unique();
            $totalChecked = $applicableList->filter(function ($item) use ($selectedIds) {
                return $selectedIds->contains($item->id);
            })->count();
            $percentage = $totalMasterList > 0 ? ($totalChecked / $totalMasterList) * 100 : 0;
            $qco->percent_checklist = round($percentage, 2);
            $qco->list_checklist = $applicableList->map(function ($item) use ($selectedIds) {
                $item->is_checked = $selectedIds->contains($item->id);
                return $item;
            });

            return $qco;
        });
        $cell = cell_info::where('factory_code', $factoryCode)->get();
        return view('qco.form', compact('qcoList', 'currentMonth','cell','list'));
    }

    public function whatsappStatus(WhatsappService $whatsappService)
    {
        $status = $whatsappService->checkGatewayStatus();

        if ($status['reachable'] && $status['ready']) {
            return response()->json([
                'reachable' => true,
                'ready' => true,
                'state' => 'ready',
                'message' => 'WA Gateway aktif & siap mengirim notifikasi.',
            ]);
        }

        if ($status['reachable']) {
            return response()->json([
                'reachable' => true,
                'ready' => false,
                'state' => 'not_ready',
                'message' => 'Server WA Gateway aktif, tetapi WhatsApp belum ready / belum scan QR.',
            ]);
        }

        return response()->json([
            'reachable' => false,
            'ready' => false,
            'state' => 'offline',
            'message' => 'Node.js WA Gateway sedang offline / tidak merespon.',
        ]);
    }

    public function store(Request $request, QcoService $qcoService)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $request->validate([
            'nik' => 'required',
            'change_over_date' => 'required|date',
            'model' => 'required|string',
            'cell' => ['required', 'integer', Rule::exists('cell_info', 'id')->where('factory_code', $factoryCode)],
            'stage' => 'required|string',
            'description' => 'required|string',
            'no_preparation' => 'nullable|boolean',
            'status_plan' => 'nullable|string',
        ]);
        $data = array_merge($request->all(), [
            'factory_code' => $factoryCode,
            'no_preparation' => $request->boolean('no_preparation'),
        ]);

        try {
            // Pakai $data, bukan $request->all()
            $qcoService->createQco($data);
            $wa = $qcoService->getLastWhatsappResult();
            $waSent = (bool) ($wa['sent'] ?? false);
            $waStatus = (string) ($wa['status'] ?? ($waSent ? 'sent' : 'failed'));

            $msg = match (true) {
                $waSent => 'Data QCO berhasil disimpan dan notifikasi WhatsApp terkirim!',
                $waStatus === 'skipped' => 'Data QCO berhasil disimpan (notifikasi WhatsApp dilewati karena event nonaktif).',
                default => 'Data QCO berhasil disimpan, tetapi notifikasi WhatsApp GAGAL dikirim. Pesan masuk daftar Failed agar dapat dikirim ulang oleh Master.',
            };

            return response()->json([
                'success' => true,
                'message' => $msg,
                'whatsapp_sent' => $waSent,
                'whatsapp_status' => $waStatus,
                'whatsapp_error' => $wa['error'] ?? null,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    public function store_preparation(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $request->validate([
            'id_qco' => 'required',
            'items' => 'required|array',
            'items.*.id_list' => ['required', 'integer', Rule::exists('preparation_list', 'id')->where('factory_code', $factoryCode)],
            'items.*.files' => 'required|array|min:1',
            'items.*.files.*' => 'required|mimes:jpg,jpeg,png,pdf,xls,xlsx|max:10240',
        ], [
            // Custom pesan error agar lebih mudah dibaca (opsional)
            'items.*.id_list.exists' => 'Item checklist tidak sesuai factory aktif.',
            'items.*.files.required' => 'Setiap item yang dipilih wajib melampirkan file.',
            'items.*.files.min' => 'Setiap item yang dipilih minimal harus memiliki 1 file lampiran.',
            'items.*.files.*.mimes' => 'Format file tidak valid (diizinkan: jpg, jpeg, png, pdf, xls, xlsx).',
            'items.*.files.*.max' => 'Ukuran file maksimal adalah 10MB per file.',
        ]);

        $idQco = $request->id_qco;

        $qcoRecord = qco::where('factory_code', $factoryCode)->find($idQco);
        if (!$qcoRecord) {
            return response()->json([
                'success' => false,
                'message' => 'QCO tidak ditemukan pada factory aktif.'
            ], 404);
        }

        // Gunakan Database Transaction untuk mengamankan proses
        DB::beginTransaction();

        try {
            $processedIdLists = [];
            $skippedIdLists = [];

            if ($request->has('items')) {
                foreach ($request->items as $item) {
                    if (!isset($item['id_list'])) {
                        continue;
                    }

                    $idList = $item['id_list'];

                    // Lewati jika id_list sudah diproses di request ini atau sudah ada di DB untuk id_qco ini
                    $alreadyInRequest = in_array($idList, $processedIdLists, true);
                    $alreadyInDb = qco___preparation::where('id_qco', $idQco)
                        ->where('id_list', $idList)
                        ->exists();

                    if ($alreadyInRequest || $alreadyInDb) {
                        if (!in_array($idList, $skippedIdLists, true)) {
                            $skippedIdLists[] = $idList;
                        }
                        continue;
                    }

                    $processedIdLists[] = $idList;

                    // 1. Simpan ke tabel qco___preparation
                    $preparation = qco___preparation::create([
                        'id_qco' => $idQco,
                        'id_list' => $idList,
                    ]);

                    if (!$preparation) {
                        throw new \Exception('Gagal menyimpan data preparation untuk ID list: ' . $idList);
                    }

                    // 2. Simpan file hanya untuk item yang baru dibuat
                    if (isset($item['files']) && is_array($item['files'])) {
                        foreach ($item['files'] as $file) {
                            $originalName = basename($file->getClientOriginalName());
                            $nameWithoutExt = pathinfo($originalName, PATHINFO_FILENAME);
                            $extension = $file->getClientOriginalExtension();

                            $filename = $originalName;
                            $counter = 1;

                            while (file_exists(public_path('data_qco/' . $filename))) {
                                $filename = $nameWithoutExt . ' (' . $counter . ').' . $extension;
                                $counter++;
                            }

                            if (!$file->move(public_path('data_qco'), $filename)) {
                                throw new \Exception('Gagal mengunggah file fisik ke server.');
                            }

                            $fileRecord = qco___preparation_files::create([
                                'preparation_id' => $preparation->id,
                                'file' => $filename
                            ]);

                            if (!$fileRecord) {
                                throw new \Exception('Gagal mencatat file ke database.');
                            }
                        }
                    }
                }
            }

            $qcoInfo = qco::where('factory_code', $factoryCode)->find($idQco);
            $stage = $qcoInfo?->stage;
            if (!$stage) {
                throw new \Exception('QCO tidak terdaftar!');
            }

            $whereNot = ($stage === 'Mass Production') ? 'DEVELOPMENT' : 'PE';

            $count_list = qco___preparation_list::where('factory_code', $qcoInfo->factory_code)
                ->whereRelation('department', 'nama', '!=', $whereNot)
                ->count();
            $jumlah_preparation = qco___preparation::where('id_qco', $idQco)->count();
            $jumlah_completion = ($count_list > 0) ? ($jumlah_preparation / $count_list) * 100 : 0;
            $jumlah_completion = round($jumlah_completion, 2);

            $updateData = [
                'completion' => $jumlah_completion,
            ];

            if ($jumlah_completion >= 100) {
                $updateData['status'] = 'DONE';
                $updateData['completion_date'] = date('Y-m-d H:i:s');
            }

            $affectedRows = qco::where('id', $idQco)->update($updateData);

            if ($affectedRows === 0 && $jumlah_preparation > 0) {
                throw new \Exception('Data QCO utama tidak ditemukan atau tidak ada perubahan data.');
            }

            DB::commit();
            $message = 'Data preparation berhasil disimpan dan status diperbarui!';
            if (!empty($skippedIdLists)) {
                $message .= ' Beberapa item/file tidak disimpan karena sudah ada sebelumnya (ID list: ' . implode(', ', $skippedIdLists) . ').';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'skipped_id_lists' => $skippedIdLists,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error store_preparation: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $id_qco, $id_list)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $qcoRecord = qco::where('factory_code', $factoryCode)->find($id_qco);
        if (!$qcoRecord) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO tidak ditemukan pada factory aktif.'
            ], 404);
        }

        // 1. Hapus data preparation

        $preparation = qco___preparation::where([
            'id_qco'  => $id_qco,
            'id_list' => $id_list
        ])->first();

        if (!$preparation) {
            return response()->json([
                'success' => false,
                'message' => 'Data preparation tidak ditemukan.'
            ], 404);
        }

        // 2. hapus file dan preparation files
        $preparation_files = qco___preparation_files::where([
            'preparation_id' => $preparation->id,
        ])->get();

        if ($preparation_files->isNotEmpty()) {
            foreach ($preparation_files as $item) {
                if (!empty($item->file)) {
                    $filePath = public_path('data_qco/' . $item->file);
                    if (File::exists($filePath)) {
                        $deleted = File::delete($filePath);

                        if (!$deleted) {
                            Log::warning('Gagal menghapus file: ' . $filePath);
                            return response()->json([
                                'success' => false,
                                'message' => 'Gagal menghapus file lampiran dari server.'
                            ], 500);
                        }
                    } else {
                        Log::warning('File tidak ditemukan di path saat reset preparation: ' . $filePath);
                    }
                }

                $item->delete();
            }
        }

        // hapus dulu file tadi di table
        $preparation->delete();

        // 3. Hitung ulang persentase (scoped by factory_code & stage)
        $whereNot = ($qcoRecord->stage === 'Mass Production') ? 'DEVELOPMENT' : 'PE';
        $count_list = qco___preparation_list::where('factory_code', $qcoRecord->factory_code)
            ->whereRelation('department', 'nama', '!=', $whereNot)
            ->count();
        $jumlah_preparation = qco___preparation::where('id_qco', $id_qco)->count();
        $jumlah_completion = ($count_list > 0) ? ($jumlah_preparation / $count_list) * 100 : 0;
        $jumlah_completion = round($jumlah_completion, 2);

        $updateData = [
            'completion' => $jumlah_completion,
        ];

        // 4. Logika Status berdasarkan persentase terbaru
        if ($jumlah_completion >= 100) {
            $updateData['status'] = 'DONE';
            $updateData['completion_date'] = date('Y-m-d H:i:s');
        } else {
            // Karena di-delete dan kurang dari 100%, kembalikan ke status belum selesai
            $updateData['status'] = 'NOT YET';
            $updateData['completion_date'] = null;
        }

        // 5. Update ke tabel qco
        $affectedRows = qco::where('id', $id_qco)->update($updateData);

        if ($affectedRows === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO utama tidak ditemukan.'
            ], 404);
        }


        return response()->json([
            'success' => true,
            'message' => 'Preparation berhasil dihapus dan persentase diperbarui',
            'completion' => $jumlah_completion,
        ]);
    }

    public function viewPreparationFile($id)
    {
        $fileRecord = qco___preparation_files::findOrFail($id);

        $filename = basename($fileRecord->file);
        $path = public_path('data_qco/' . $filename);

        abort_unless(is_file($path), 404, 'File tidak ditemukan.');

        $mimeType = File::mimeType($path) ?: 'application/octet-stream';

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadPreparationFile($id)
    {
        $fileRecord = qco___preparation_files::findOrFail($id);

        $filename = basename($fileRecord->file);
        $path = public_path('data_qco/' . $filename);

        abort_unless(is_file($path), 404, 'File tidak ditemukan.');

        return response()->download($path, $filename);
    }

}
