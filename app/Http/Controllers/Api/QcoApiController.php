<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\cell_info;
use App\Models\PlanMaster;
use App\Models\qco;
use App\Models\qco___preparation;
use App\Models\qco___preparation_files;
use App\Models\qco___preparation_list;
use App\Models\qco___status;
use App\Models\User;
use App\Services\QcoService;
use App\Support\FactoryContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class QcoApiController extends Controller
{
    /**
     * Query builder bersama untuk mengambil daftar QCO bulanan sesuai filter bulan, cell, dan departemen user.
     *
     * @return array{start: Carbon, end: Carbon, currentMonth: string, qcoList: \Illuminate\Support\Collection}
     */
    private function loadMonthlyQcoData(Request $request, ?User $user): array
    {
        $department = $user?->load('department')?->department?->nama;
        $factoryCode = FactoryContext::current($user, $request);

        $monthParam = $request->input('month');
        $currentMonth = $monthParam
            ? Carbon::createFromFormat('Y-m', $monthParam)->format('Y-m-01')
            : Carbon::now()->format('Y-m-d');

        $selectedCells = $request->input('cell', []);
        if (is_string($selectedCells)) {
            $selectedCells = array_filter(explode(',', $selectedCells), fn ($v) => $v !== '');
        } elseif (!is_array($selectedCells)) {
            $selectedCells = [$selectedCells];
        }
        $selectedCells = array_values(array_filter($selectedCells, fn ($v) => $v !== null && $v !== ''));

        $start = Carbon::parse($currentMonth)->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $end = Carbon::parse($currentMonth)->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $qcoList = qco::with([
            'qco_status',
            'user.department',
            'user.role',
            'preparations.preparation_file',
            'preparations.user',
            'cell_info',
        ])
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
            ->orderBy('change_over_date')
            ->get();

        $isMaster = $user?->isMaster() ?? false;
        if (!$isMaster && $department === 'DEVELOPMENT') {
            $qcoList = $qcoList->reject(fn ($item) => $item->stage === 'Mass Production')->values();
        } elseif (!$isMaster && $department === 'PE') {
            $qcoList = $qcoList->reject(fn ($item) => $item->stage === 'Production Trial')->values();
        }

        return [
            'factoryCode' => $factoryCode,
            'start' => $start,
            'end' => $end,
            'currentMonth' => Carbon::parse($currentMonth)->format('Y-m'),
            'qcoList' => $qcoList,
        ];
    }

    /**
     * Sisipkan URL API view & download pada setiap lampiran file preparation.
     */
    private function attachFileUrls($files)
    {
        return collect($files)->map(function ($file) {
            return [
                'id' => $file->id,
                'preparation_id' => $file->preparation_id,
                'file' => $file->file,
                'user_update' => $file->user_update,
                'view_url' => url("/api/qco/preparation-file/{$file->id}/view"),
                'download_url' => url("/api/qco/preparation-file/{$file->id}/download"),
                'created_at' => $file->created_at,
            ];
        })->values();
    }

    /**
     * GET /api/qco (Setara GET /QCO)
     * Mengirim data dashboard QCO, daftar master cell, checklist master, dan plan master.
     */
    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $data = $this->loadMonthlyQcoData($request, $user);
        $factoryCode = $data['factoryCode'];

        $list = qco___preparation_list::with('department')
            ->where('factory_code', $factoryCode)
            ->orderBy('department_id')
            ->get();
        $cells = cell_info::where('factory_code', $factoryCode)->orderBy('area')->get();
        $planMaster = PlanMaster::where('factory_code', $factoryCode)
            ->whereBetween('stitching_start_date', [$data['start'], $data['end']])
            ->get();

        $formattedQco = $data['qcoList']->map(function ($qco) {
            return [
                'id' => $qco->id,
                'nik' => $qco->nik,
                'change_over_date' => $qco->change_over_date,
                'completion_date' => $qco->completion_date,
                'cell' => $qco->cell,
                'model' => $qco->model,
                'description' => $qco->description,
                'stage' => $qco->stage,
                'completion' => (float) $qco->completion,
                'status' => $qco->status,
                'status_plan' => $qco->status_plan,
                'parent_id' => $qco->parent_id,
                'cell_info' => $qco->cell_info,
                'qco_status' => $qco->qco_status,
                'planner' => $qco->user ? [
                    'name' => $qco->user->name,
                    'nik' => $qco->user->nik,
                    'department' => $qco->user->department?->nama,
                    'role' => $qco->user->role?->name,
                ] : null,
                'preparations_count' => $qco->preparations->count(),
                'prepared_list_ids' => $qco->preparations->pluck('id_list')->unique()->values(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'factory_code' => $factoryCode,
            'current_month' => $data['currentMonth'],
            'date_range' => [
                'start' => $data['start']->toDateString(),
                'end' => $data['end']->toDateString(),
            ],
            'qco_list' => $formattedQco,
            'cells' => $cells,
            'preparation_list' => $list,
            'plan_master' => $planMaster,
        ]);
    }

    /**
     * GET /api/qco/{id} (Setara POST /QCO/dataModal)
     * Detail QCO lengkap dengan progress checklist per departemen & daftar file lampiran.
     */
    public function show(Request $request, $id): JsonResponse
    {
        $user = auth('sanctum')->user();
        $factoryCode = FactoryContext::current($user, $request);

        $qcoRecord = qco::with([
            'qco_status',
            'cell_info',
            'preparations.preparation_list.department',
            'preparations.preparation_file',
            'preparations.user',
        ])->where('factory_code', $factoryCode)->where('id', $id)->first();

        if (!$qcoRecord) {
            return response()->json([
                'success' => false,
                'message' => 'QCO tidak terdaftar atau data tidak ditemukan.',
            ], 404);
        }

        $whereNot = ($qcoRecord->stage === 'Mass Production') ? 'DEVELOPMENT' : 'PE';

        $filteredMasterLists = qco___preparation_list::with('department')
            ->where('factory_code', $qcoRecord->factory_code)
            ->get()
            ->reject(fn ($item) => optional($item->department)->nama === $whereNot)
            ->values();

        $groupedMaster = $filteredMasterLists->groupBy(fn ($item) => $item->department->nama ?? 'Lainnya');

        $mappedPreparations = $qcoRecord->preparations->map(function ($item) {
            return [
                'id' => $item->id,
                'id_list' => $item->id_list,
                'validation' => $item->validation,
                'validation_remarks' => $item->validation_remarks,
                'user_update' => $item->user_update,
                'updated_by_name' => $item->user->first()?->name,
                'list' => $item->preparation_list->list ?? null,
                'department' => $item->preparation_list->department->nama ?? 'Lainnya',
                'preparation_file' => $this->attachFileUrls($item->preparation_file),
            ];
        })->groupBy('department');

        $preparationsChecklist = [];
        foreach ($groupedMaster as $deptName => $masterItems) {
            $totalMaster = $masterItems->count();
            $completed = isset($mappedPreparations[$deptName]) ? $mappedPreparations[$deptName]->count() : 0;
            $percentage = $totalMaster > 0 ? round(($completed / $totalMaster) * 100, 2) : 0;

            $preparationsChecklist[$deptName] = [
                'total_master' => $totalMaster,
                'completed' => $completed,
                'percentage' => $percentage,
                'items' => $mappedPreparations[$deptName] ?? [],
            ];
        }

        return response()->json([
            'success' => true,
            'data_qco' => [
                'id' => $qcoRecord->id,
                'nik' => $qcoRecord->nik,
                'change_over_date' => $qcoRecord->change_over_date,
                'model' => $qcoRecord->model,
                'completion_date' => $qcoRecord->completion_date,
                'cell' => $qcoRecord->cell,
                'description' => $qcoRecord->description,
                'stage' => $qcoRecord->stage,
                'completion' => (float) $qcoRecord->completion,
                'status' => $qcoRecord->status,
                'status_plan' => $qcoRecord->status_plan,
                'parent_id' => $qcoRecord->parent_id,
                'actual_change_over' => $qcoRecord->qco_status?->actual_change_over,
                'cell_info' => $qcoRecord->cell_info,
                'preparations_checklist' => $preparationsChecklist,
            ],
            'preparation_list' => $filteredMasterLists,
        ]);
    }

    /**
     * GET /api/qco-form (Setara GET /QCO/Form)
     * Mengirim data QCO + checklist milik departemen user login untuk halaman form & upload preparation.
     */
    public function form(Request $request): JsonResponse
    {
        $user = $request->user()->load(['department', 'role']);
        $data = $this->loadMonthlyQcoData($request, $user);
        $factoryCode = $data['factoryCode'];
        $isMaster = $user->isMaster();

        $list = $isMaster
            ? qco___preparation_list::with('department')->where('factory_code', $factoryCode)->orderBy('department_id')->get()
            : qco___preparation_list::where('factory_code', $factoryCode)->where('department_id', $user->department_id)->get();

        $formattedQco = $data['qcoList']->map(function ($qco) use ($list, $isMaster) {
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
            $totalChecked = $applicableList->filter(fn ($item) => $selectedIds->contains($item->id))->count();
            $percentage = $totalMasterList > 0 ? round(($totalChecked / $totalMasterList) * 100, 2) : 0;

            $listChecklist = $applicableList->map(function ($item) use ($selectedIds, $qco) {
                $matchedPrep = $qco->preparations->firstWhere('id_list', $item->id);

                return [
                    'id' => $item->id,
                    'list' => $item->list,
                    'department_id' => $item->department_id,
                    'is_checked' => $selectedIds->contains($item->id),
                    'preparation' => $matchedPrep ? [
                        'id' => $matchedPrep->id,
                        'validation' => $matchedPrep->validation,
                        'validation_remarks' => $matchedPrep->validation_remarks,
                        'user_update' => $matchedPrep->user_update,
                        'updated_by_name' => $matchedPrep->user->first()?->name,
                        'files' => $this->attachFileUrls($matchedPrep->preparation_file),
                    ] : null,
                ];
            })->values();

            return [
                'id' => $qco->id,
                'nik' => $qco->nik,
                'change_over_date' => $qco->change_over_date,
                'completion_date' => $qco->completion_date,
                'cell' => $qco->cell,
                'model' => $qco->model,
                'description' => $qco->description,
                'stage' => $qco->stage,
                'completion' => (float) $qco->completion,
                'status' => $qco->status,
                'status_plan' => $qco->status_plan,
                'parent_id' => $qco->parent_id,
                'percent_checklist' => $percentage,
                'cell_info' => $qco->cell_info,
                'qco_status' => $qco->qco_status,
                'list_checklist' => $listChecklist,
            ];
        })->values();

        $cells = cell_info::where('factory_code', $factoryCode)->orderBy('area')->get();

        return response()->json([
            'success' => true,
            'factory_code' => $factoryCode,
            'current_month' => $data['currentMonth'],
            'department' => $user->department?->nama,
            'qco_list' => $formattedQco,
            'cells' => $cells,
            'department_preparation_list' => $list,
        ]);
    }

    /**
     * POST /api/qco (Setara POST /QCO/Form/Store)
     * Simpan jadwal QCO baru (khusus PLANNER / user login).
     */
    public function store(Request $request, QcoService $qcoService): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $validated = $request->validate([
            'change_over_date' => ['required', 'date'],
            'model' => ['required', 'string', 'max:255'],
            'cell' => ['required', 'integer', Rule::exists('cell_info', 'id')->where('factory_code', $factoryCode)],
            'stage' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'no_preparation' => ['nullable', 'boolean'],
            'status_plan' => ['nullable', 'string', 'in:plan,unplan'],
            'nik' => ['nullable', 'string'],
        ]);

        $data = array_merge($validated, [
            'factory_code' => $factoryCode,
            'nik' => $validated['nik'] ?? $request->user()->nik,
            'no_preparation' => $request->boolean('no_preparation'),
            'status_plan' => $validated['status_plan'] ?? 'plan',
        ]);

        try {
            $qcoService->createQco($data);
            $wa = $qcoService->getLastWhatsappResult();
            $waSent = (bool) ($wa['sent'] ?? false);
            $waStatus = (string) ($wa['status'] ?? ($waSent ? 'sent' : 'failed'));

            return response()->json([
                'success' => true,
                'message' => $waSent || $waStatus === 'skipped'
                    ? 'Data QCO berhasil disimpan dan notifikasi terkirim!'
                    : 'Data QCO berhasil disimpan, tetapi notifikasi WhatsApp gagal dikirim.',
                'whatsapp_sent' => $waSent,
                'whatsapp_status' => $waStatus,
                'whatsapp_error' => $wa['error'] ?? null,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * POST /api/qco/{id}/preparations (Setara POST /QCO/Form/Preparation/Store)
     * Upload checklist preparation beserta file lampiran dari Flutter (multipart/form-data).
     */
    public function storePreparation(Request $request, $id): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);

        $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_list' => ['required', 'integer', Rule::exists('preparation_list', 'id')->where('factory_code', $factoryCode)],
            'items.*.files' => ['required', 'array', 'min:1'],
            'items.*.files.*' => ['required', 'mimes:jpg,jpeg,png,pdf,xls,xlsx', 'max:10240'],
        ], [
            'items.required' => 'Minimal pilih 1 item preparation.',
            'items.*.id_list.exists' => 'Item checklist tidak sesuai factory aktif.',
            'items.*.files.required' => 'Setiap item yang dipilih wajib melampirkan file.',
            'items.*.files.min' => 'Setiap item yang dipilih minimal harus memiliki 1 file lampiran.',
            'items.*.files.*.mimes' => 'Format file tidak valid (diizinkan: jpg, jpeg, png, pdf, xls, xlsx).',
            'items.*.files.*.max' => 'Ukuran file maksimal adalah 10MB per file.',
        ]);

        DB::beginTransaction();

        try {
            $qcoRecord = qco::where('factory_code', $factoryCode)->find($id);
            $stage = $qcoRecord?->stage;
            if (!$stage) {
                throw new \Exception('QCO tidak terdaftar pada factory aktif!');
            }

            $processedIdLists = [];
            $skippedIdLists = [];

            foreach ($request->items as $item) {
                $idList = $item['id_list'];

                $alreadyInRequest = in_array($idList, $processedIdLists, true);
                $alreadyInDb = qco___preparation::where('id_qco', $id)
                    ->where('id_list', $idList)
                    ->exists();

                if ($alreadyInRequest || $alreadyInDb) {
                    if (!in_array($idList, $skippedIdLists, true)) {
                        $skippedIdLists[] = $idList;
                    }
                    continue;
                }

                $processedIdLists[] = $idList;

                $preparation = qco___preparation::create([
                    'id_qco' => $id,
                    'id_list' => $idList,
                ]);

                if (!$preparation) {
                    throw new \Exception('Gagal menyimpan data preparation untuk ID list: ' . $idList);
                }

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

                        qco___preparation_files::create([
                            'preparation_id' => $preparation->id,
                            'file' => $filename,
                        ]);
                    }
                }
            }

            $whereNot = ($stage === 'Mass Production') ? 'DEVELOPMENT' : 'PE';
            $countList = qco___preparation_list::where('factory_code', $qcoRecord->factory_code)
                ->whereRelation('department', 'nama', '!=', $whereNot)
                ->count();
            $jumlahPreparation = qco___preparation::where('id_qco', $id)->count();
            $jumlahCompletion = ($countList > 0) ? round(($jumlahPreparation / $countList) * 100, 2) : 0;

            $updateData = ['completion' => $jumlahCompletion];
            if ($jumlahCompletion >= 100) {
                $updateData['status'] = 'DONE';
                $updateData['completion_date'] = date('Y-m-d H:i:s');
            }

            qco::where('id', $id)->update($updateData);
            DB::commit();

            $message = 'Data preparation berhasil disimpan dan status diperbarui!';
            if (!empty($skippedIdLists)) {
                $message .= ' Beberapa item dilewati karena sudah ada (ID list: ' . implode(', ', $skippedIdLists) . ').';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'completion' => $jumlahCompletion,
                'skipped_id_lists' => $skippedIdLists,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('API storePreparation error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * DELETE /api/qco/{id}/preparations/{id_list} (Setara DELETE /QCO/Form/reset/{id_qco}/{id_list})
     */
    public function destroyPreparation(Request $request, $id, $idList): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $qcoRecord = qco::where('factory_code', $factoryCode)->find($id);
        if (!$qcoRecord) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO tidak ditemukan pada factory aktif.',
            ], 404);
        }

        $preparation = qco___preparation::where([
            'id_qco' => $id,
            'id_list' => $idList,
        ])->first();

        if (!$preparation) {
            return response()->json([
                'success' => false,
                'message' => 'Data preparation tidak ditemukan.',
            ], 404);
        }

        $preparationFiles = qco___preparation_files::where('preparation_id', $preparation->id)->get();

        foreach ($preparationFiles as $item) {
            if (!empty($item->file)) {
                $filePath = public_path('data_qco/' . basename($item->file));
                if (File::exists($filePath) && !File::delete($filePath)) {
                    Log::warning('API gagal menghapus file: ' . $filePath);
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal menghapus file fisik dari server.',
                    ], 500);
                }
            }
            $item->delete();
        }

        $preparation->delete();

        $whereNot = ($qcoRecord->stage === 'Mass Production') ? 'DEVELOPMENT' : 'PE';
        $countList = qco___preparation_list::where('factory_code', $qcoRecord->factory_code)
            ->whereRelation('department', 'nama', '!=', $whereNot)
            ->count();
        $jumlahPreparation = qco___preparation::where('id_qco', $id)->count();
        $jumlahCompletion = ($countList > 0) ? round(($jumlahPreparation / $countList) * 100, 2) : 0;

        $updateData = [
            'completion' => $jumlahCompletion,
            'status' => $jumlahCompletion >= 100 ? 'DONE' : 'NOT YET',
            'completion_date' => $jumlahCompletion >= 100 ? date('Y-m-d H:i:s') : null,
        ];

        $affected = qco::where('id', $id)->update($updateData);
        if ($affected === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO utama tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Preparation berhasil dihapus dan persentase diperbarui.',
            'completion' => $jumlahCompletion,
        ]);
    }

    /**
     * POST /api/qco/{id}/actual-co (Setara POST /QCO/update-actual-co)
     */
    public function updateActualCo(Request $request, $id): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $validated = $request->validate([
            'act_co' => ['required', 'string'],
        ]);

        if (!qco::where('factory_code', $factoryCode)->where('id', $id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'QCO tidak terdaftar pada factory aktif!',
            ], 404);
        }

        $qcoStatus = qco___status::where('id_qco', $id)->first();
        if (!$qcoStatus) {
            return response()->json([
                'success' => false,
                'message' => 'QCO tidak terdaftar!',
            ], 404);
        }

        $qcoStatus->update([
            'actual_change_over' => $validated['act_co'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data actual change over berhasil diperbarui!',
            'data' => $qcoStatus,
        ]);
    }

    /**
     * POST /api/qco/{id}/cancel (Setara POST /QCO/cancelQCO)
     */
    public function cancelQco(Request $request, $id, QcoService $qcoService): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $qco = qco::with('cell_info')->where('factory_code', $factoryCode)->where('id', $id)->first();
        if (!$qco) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO tidak ditemukan!',
            ], 404);
        }

        $qco->update(['status' => 'CANCEL']);
        $qcoArray = $qco->fresh(['cell_info'])->toArray();
        $qcoService->messageCancel($qcoArray);
        $wa = $qcoService->getLastWhatsappResult();
        $waSent = (bool) ($wa['sent'] ?? false);
        $waStatus = (string) ($wa['status'] ?? ($waSent ? 'sent' : 'failed'));

        return response()->json([
            'success' => true,
            'message' => $waSent || $waStatus === 'skipped'
                ? 'QCO berhasil dibatalkan!'
                : 'QCO berhasil dibatalkan, tetapi notifikasi WhatsApp gagal dikirim.',
            'whatsapp_sent' => $waSent,
            'whatsapp_status' => $waStatus,
            'whatsapp_error' => $wa['error'] ?? null,
            'data' => $qcoArray,
        ]);
    }

    /**
     * POST /api/qco/{id}/restore-status (Setara POST /QCO/updateStatusCancel)
     */
    public function restoreStatus(Request $request, $id): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $qco = qco::select('id', 'completion')->where('factory_code', $factoryCode)->where('id', $id)->first();
        if (!$qco) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO tidak ditemukan!',
            ], 404);
        }

        $status = ((float) $qco->completion >= 100) ? 'DONE' : 'NOT YET';
        qco::where('factory_code', $factoryCode)->where('id', $id)->update(['status' => $status]);

        return response()->json([
            'success' => true,
            'message' => 'Status QCO berhasil diperbarui!',
            'status' => $status,
        ]);
    }

    /**
     * POST /api/qco/{id}/reschedule (Setara POST /QCO/update)
     */
    public function reschedule(Request $request, $id, QcoService $qcoService): JsonResponse
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $validated = $request->validate([
            'edit_date' => ['required', 'date'],
        ]);

        $qco = qco::where('factory_code', $factoryCode)->where('id', $id)->first();
        if (!$qco) {
            return response()->json([
                'success' => false,
                'message' => 'Data QCO tidak ditemukan!',
            ], 404);
        }

        $qco->update(['status' => 'CANCEL']);

        try {
            $qcoService->createQco([
                'factory_code' => $qco->factory_code,
                'nik' => $request->user()->nik,
                'change_over_date' => $validated['edit_date'],
                'model' => $qco->model,
                'cell' => $qco->cell,
                'stage' => $qco->stage,
                'description' => $qco->description,
                'status_plan' => 'rescheduled',
                'parent_id' => $qco->id,
                'option' => 'Update',
                'model_lama' => $qco->model,
                'tanggal_lama' => $qco->change_over_date,
            ]);

            $wa = $qcoService->getLastWhatsappResult();
            $waSent = (bool) ($wa['sent'] ?? false);
            $waStatus = (string) ($wa['status'] ?? ($waSent ? 'sent' : 'failed'));

            return response()->json([
                'success' => true,
                'message' => $waSent || $waStatus === 'skipped'
                    ? 'Jadwal QCO berhasil di-reschedule!'
                    : 'Jadwal QCO berhasil di-reschedule, tetapi notifikasi WhatsApp gagal dikirim.',
                'whatsapp_sent' => $waSent,
                'whatsapp_status' => $waStatus,
                'whatsapp_error' => $wa['error'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui QCO: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/qco-preparation/{id}/validation (Setara POST /QCO-preparation/{id}/validation)
     */
    public function updateValidation(Request $request, $id): JsonResponse
    {
        $user = $request->user()->load(['department', 'role']);
        if (!$user->isMaster() && (!$user->department || $user->department->nama !== 'PRODUCTION')) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya department PRODUCTION yang bisa update status validation.',
            ], 403);
        }

        $validated = $request->validate([
            'validation' => ['required', 'integer', 'in:0,1,2'],
            'validation_remarks' => ['nullable', 'string', 'required_if:validation,2', 'max:2000'],
        ], [
            'validation.required' => 'Status validation wajib dipilih.',
            'validation.in' => 'Status validation tidak valid.',
            'validation_remarks.required_if' => 'Remarks wajib diisi jika memilih Not Match.',
        ]);

        $factoryCode = FactoryContext::current($user, $request);
        $preparation = qco___preparation::find($id);
        if (!$preparation || !qco::where('factory_code', $factoryCode)->where('id', $preparation->id_qco)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Data preparation tidak ditemukan.',
            ], 404);
        }

        $preparation->validation = (int) $validated['validation'];
        $preparation->validation_remarks = $validated['validation'] == 2
            ? trim((string) $validated['validation_remarks'])
            : null;
        $preparation->save();

        return response()->json([
            'success' => true,
            'message' => 'Status validation berhasil diperbarui!',
            'data' => $preparation,
        ]);
    }

    /**
     * GET /api/qco/preparation-file/{id}/view
     */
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

    /**
     * GET /api/qco/preparation-file/{id}/download
     */
    public function downloadPreparationFile($id)
    {
        $fileRecord = qco___preparation_files::findOrFail($id);
        $filename = basename($fileRecord->file);
        $path = public_path('data_qco/' . $filename);

        abort_unless(is_file($path), 404, 'File tidak ditemukan.');

        return response()->download($path, $filename);
    }
}
