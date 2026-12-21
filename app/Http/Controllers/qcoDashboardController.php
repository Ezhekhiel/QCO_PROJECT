<?php

namespace App\Http\Controllers;

use App\Models\qco;
use App\Models\cell_info;
use App\Models\qco___status;
use App\Models\qco___preparation;
use App\Models\qco___preparation_files;
use App\Models\qco___preparation_list;
use App\Models\Holiday;
use App\Models\User;
use App\Models\PlanMaster;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use App\Services\QcoService;
use App\Support\FactoryContext;

class qcoDashboardController extends Controller
{

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // Aman untuk guest maupun user yang sudah login
        $user = Auth::user()?->load(['department', 'role']);
        $department = $user?->department?->nama; // bernilai null jika guest atau belum punya department
        $isMaster = $user?->isMaster() ?? false;
        $factoryCode = FactoryContext::current($user, $request);

        $currentMonth = $request->input('month')
            ? $request->input('month') . '-01'
            : Carbon::now()->format('Y-m-d');

        $selectedCells = $request->input('cell', []);
        if (!is_array($selectedCells)) {
            $selectedCells = [$selectedCells];
        }

        $start = Carbon::parse($currentMonth)->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $end = Carbon::parse($currentMonth)->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $qcoList = qco::with([
                'qco_status',
                'user',
                'user.department',
                'user.role',
                'preparations',
                'cell_info',
                'preparations.preparation_file',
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
            ->get();

        // Hanya jalan jika $department sesuai (master & guest melihat semua stage)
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

        $list = qco___preparation_list::with('department')
            ->where('factory_code', $factoryCode)
            ->orderBy('department_id')
            ->get();

        $cell = cell_info::where('factory_code', $factoryCode)->get();
        $selectedCellAreas = !empty($selectedCells)
            ? $cell->whereIn('id', $selectedCells)->pluck('area')->values()->all()
            : [];
        $monthStart = Carbon::parse($currentMonth)->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($currentMonth)->endOfMonth()->toDateString();
        $planMaster = PlanMaster::where('factory_code', $factoryCode)
            ->whereBetween('stitching_start_date', [$monthStart, $monthEnd])
            ->when(!empty($selectedCellAreas), fn ($q) => $q->whereIn('cell', $selectedCellAreas))
            ->get();
        $reporting = $this->buildReportingData($qcoList, $list, $currentMonth);

        return view('qco.index', compact('qcoList', 'currentMonth', 'cell', 'list', 'planMaster', 'reporting'));
    }

    /**
     * Build 4 QCO Reporting KPIs based on filtered QCO data and actual timestamps.
     */
    private function buildReportingData($qcoList, $list, string $currentMonth): array
    {
        $today = Carbon::today();
        $activeQcos = $qcoList->filter(fn ($q) => $q->status !== 'CANCEL')->values();

        // ------------------------------------------------------------------
        // KPI 1 & KPI 2: Department Preparation Completion & Timeliness (<= H-3)
        // ------------------------------------------------------------------
        $deptReports = [];
        $totalAllReqItems = 0;
        $totalAllCompItems = 0;
        $totalAllEvaluated = 0;
        $totalAllOnTime = 0;

        foreach ($list->groupBy('department_id') as $deptId => $deptItems) {
            $deptName = $deptItems->first()?->department?->nama ?? ('DEPT ' . $deptId);
            $deptListIds = $deptItems->pluck('id')->values();
            $requiredPerQco = $deptListIds->count();

            $totalReqItems = 0;
            $totalCompItems = 0;
            $assignedQcos = 0;
            $completedQcos = 0;

            $onTime = 0;
            $lateSubmitted = 0;
            $overdueIncomplete = 0;
            $pendingOnTrack = 0;
            $leadDaysList = [];

            foreach ($activeQcos as $qco) {
                if ($qco->stage === 'Mass Production' && $deptName === 'DEVELOPMENT') {
                    continue;
                }
                if ($qco->stage !== 'Mass Production' && $deptName === 'PE') {
                    continue;
                }
                if ($requiredPerQco === 0) {
                    continue;
                }

                $assignedQcos++;
                $totalReqItems += $requiredPerQco;

                $matchedPreps = $qco->preparations->filter(fn ($p) => $deptListIds->contains($p->id_list));
                $compItems = $matchedPreps->unique('id_list')->count();
                $totalCompItems += $compItems;

                $coDay = Carbon::parse($qco->change_over_date)->startOfDay();
                $deadlineH3 = $coDay->copy()->subDays(3);

                if ($compItems >= $requiredPerQco) {
                    $completedQcos++;

                    // Use file updated_at when files exist (immune to Production validation overwriting preparation.updated_at)
                    $timestamps = $matchedPreps->map(function ($prep) {
                        $fileMax = $prep->preparation_file->max('updated_at');
                        return $fileMax ?: ($prep->created_at ?: $prep->updated_at);
                    })->filter();

                    $deptSubmittedAt = $timestamps->max();
                    if ($deptSubmittedAt) {
                        $submittedDay = Carbon::parse($deptSubmittedAt)->startOfDay();
                        $leadDays = $submittedDay->diffInDays($coDay, false);
                        $leadDaysList[] = $leadDays;

                        if ($leadDays >= 3) {
                            $onTime++;
                        } else {
                            $lateSubmitted++;
                        }
                    } else {
                        $pendingOnTrack++;
                    }
                } else {
                    if ($today->gt($deadlineH3)) {
                        $overdueIncomplete++;
                    } else {
                        $pendingOnTrack++;
                    }
                }
            }

            if ($assignedQcos === 0) {
                continue;
            }

            $evaluated = $onTime + $lateSubmitted + $overdueIncomplete;
            $completionPct = $totalReqItems > 0 ? round(($totalCompItems / $totalReqItems) * 100, 1) : 0;
            $ontimePct = $evaluated > 0 ? round(($onTime / $evaluated) * 100, 1) : 0;
            $avgLead = count($leadDaysList) > 0 ? round(array_sum($leadDaysList) / count($leadDaysList), 1) : null;

            $totalAllReqItems += $totalReqItems;
            $totalAllCompItems += $totalCompItems;
            $totalAllEvaluated += $evaluated;
            $totalAllOnTime += $onTime;

            $deptReports[] = [
                'name' => $deptName,
                'total_items' => $totalReqItems,
                'completed_items' => $totalCompItems,
                'completion_pct' => $completionPct,
                'assigned_qcos' => $assignedQcos,
                'completed_qcos' => $completedQcos,
                'on_time' => $onTime,
                'late_submitted' => $lateSubmitted,
                'overdue_incomplete' => $overdueIncomplete,
                'total_late' => $lateSubmitted + $overdueIncomplete,
                'pending' => $pendingOnTrack,
                'evaluated' => $evaluated,
                'ontime_pct' => $ontimePct,
                'avg_lead_days' => $avgLead,
            ];
        }

        // ------------------------------------------------------------------
        // KPI 3: Planner Initiation (Target >= H-7, Late <= H-3, Alert <= H-2)
        // ------------------------------------------------------------------
        $idealCount = 0;
        $acceptableCount = 0;
        $alertCount = 0;
        $plannerLeadList = [];
        $plannerAlerts = [];

        foreach ($activeQcos as $qco) {
            $createdAt = Carbon::parse($qco->created_at);
            $createdDay = $createdAt->copy()->startOfDay();
            $coDay = Carbon::parse($qco->change_over_date)->startOfDay();
            $leadDays = $createdDay->diffInDays($coDay, false);
            $plannerLeadList[] = $leadDays;

            if ($leadDays >= 7) {
                $idealCount++;
            } elseif ($leadDays >= 3) {
                $acceptableCount++;
            } else {
                $alertCount++;
                $plannerAlerts[] = [
                    'id' => $qco->id,
                    'model' => $qco->model ?? '-',
                    'cell' => $qco->cell_info->area ?? ('Cell ' . $qco->cell),
                    'stage' => $qco->stage ?? '-',
                    'status_plan' => strtoupper((string) ($qco->status_plan ?? 'plan')),
                    'change_over_date' => $coDay->format('Y-m-d'),
                    'created_at' => $createdAt->format('Y-m-d H:i'),
                    'lead_days' => $leadDays,
                    'lead_label' => $leadDays >= 0 ? 'H-' . $leadDays : 'H+' . abs($leadDays),
                    'planner' => $qco->user->name ?? $qco->nik,
                ];
            }
        }

        usort($plannerAlerts, fn ($a, $b) => $a['lead_days'] <=> $b['lead_days']);
        $plannerTotal = $activeQcos->count();

        // ------------------------------------------------------------------
        // KPI 4: Production Actual Change Over Input (qco___status.updated_at)
        // ------------------------------------------------------------------
        $onTimeH0 = 0;
        $withinH1 = 0;
        $lateInput = 0;
        $missingDue = 0;
        $upcoming = 0;
        $matchPlan = 0;
        $shiftedPlan = 0;
        $prodDelays = [];
        $pendingActualList = [];

        foreach ($activeQcos as $qco) {
            $coDay = Carbon::parse($qco->change_over_date)->startOfDay();
            $actCo = $qco->qco_status?->actual_change_over;
            $actUpdatedAt = $qco->qco_status?->updated_at;

            if (!empty($actCo)) {
                $actDay = Carbon::parse($actCo)->startOfDay();
                $updatedDay = $actUpdatedAt ? Carbon::parse($actUpdatedAt)->startOfDay() : $actDay;
                $delayDays = $actDay->diffInDays($updatedDay, false);
                $prodDelays[] = $delayDays;

                if ($delayDays <= 0) {
                    $onTimeH0++;
                } elseif ($delayDays === 1) {
                    $withinH1++;
                } else {
                    $lateInput++;
                }

                if ($actDay->equalTo($coDay)) {
                    $matchPlan++;
                } else {
                    $shiftedPlan++;
                }
            } else {
                if ($coDay->lte($today)) {
                    $missingDue++;
                    $pendingActualList[] = [
                        'id' => $qco->id,
                        'model' => $qco->model ?? '-',
                        'cell' => $qco->cell_info->area ?? ('Cell ' . $qco->cell),
                        'change_over_date' => $coDay->format('Y-m-d'),
                        'days_overdue' => $coDay->diffInDays($today),
                        'status' => $qco->status ?? 'NOT YET',
                    ];
                } else {
                    $upcoming++;
                }
            }
        }

        usort($pendingActualList, fn ($a, $b) => $b['days_overdue'] <=> $a['days_overdue']);
        $prodInputted = $onTimeH0 + $withinH1 + $lateInput;
        $prodDueTotal = $prodInputted + $missingDue;

        return [
            'summary' => [
                'period_label' => Carbon::parse($currentMonth)->translatedFormat('F Y'),
                'total_qco' => $qcoList->count(),
                'active_qco' => $activeQcos->count(),
                'cancelled_qco' => $qcoList->where('status', 'CANCEL')->count(),
                'overall_completion_pct' => $totalAllReqItems > 0 ? round(($totalAllCompItems / $totalAllReqItems) * 100, 1) : 0,
                'overall_ontime_pct' => $totalAllEvaluated > 0 ? round(($totalAllOnTime / $totalAllEvaluated) * 100, 1) : 0,
            ],
            'departments' => $deptReports,
            'kpi3_planner_initiation' => [
                'total' => $plannerTotal,
                'ideal' => $idealCount,
                'acceptable' => $acceptableCount,
                'alert' => $alertCount,
                'compliant_pct' => $plannerTotal > 0 ? round((($idealCount + $acceptableCount) / $plannerTotal) * 100, 1) : 0,
                'ideal_pct' => $plannerTotal > 0 ? round(($idealCount / $plannerTotal) * 100, 1) : 0,
                'avg_lead_days' => count($plannerLeadList) > 0 ? round(array_sum($plannerLeadList) / count($plannerLeadList), 1) : null,
                'alerts' => $plannerAlerts,
            ],
            'kpi4_production_actual' => [
                'on_time_h0' => $onTimeH0,
                'within_h1' => $withinH1,
                'late_input' => $lateInput,
                'missing_due' => $missingDue,
                'upcoming' => $upcoming,
                'inputted' => $prodInputted,
                'due_total' => $prodDueTotal,
                'compliance_pct' => $prodDueTotal > 0 ? round(($prodInputted / $prodDueTotal) * 100, 1) : 0,
                'ontime_pct' => $prodInputted > 0 ? round((($onTimeH0 + $withinH1) / $prodInputted) * 100, 1) : 0,
                'match_plan' => $matchPlan,
                'shifted_plan' => $shiftedPlan,
                'avg_delay_days' => count($prodDelays) > 0 ? round(array_sum($prodDelays) / count($prodDelays), 1) : null,
                'pending_list' => $pendingActualList,
            ],
        ];
    }
    public function dataModal(Request $request)
    {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $id_qco = $request->input('id_qco');

        // 1. Ambil data QCO sekaligus relasinya (scoped by factory_code)
        $qcoRecord = qco::with([
            'qco_status',
            'cell_info',
            'preparations.preparation_list.department',
            'preparations.preparation_file'
        ])->where('factory_code', $factoryCode)->where('id', $id_qco)->first();

        if (!$qcoRecord) {
            return response()->json([
                'status'  => 'error',
                'message' => 'QCO tidak terdaftar atau Data tidak ditemukan',
                'data'    => null
            ], 404);
        }

        // 2. Tentukan kondisi pengecualian berdasarkan stage
        $whereNot = ($qcoRecord->stage === 'Mass Production') ? 'DEVELOPMENT' : 'PE';

        // 3. Ambil SEMUA master list pada factory QCO tersebut
        $allMasterListsQuery = qco___preparation_list::with('department')
            ->where('factory_code', $qcoRecord->factory_code)
            ->get()
            ->reject(function ($item) use ($whereNot) {
                return optional($item->department)->nama === $whereNot;
            })->values();

        // Untuk dropdown/list biasa yang sudah difilter
        $preparation_list = $allMasterListsQuery;

        // Untuk perhitungan persentase, group data yang sudah bersih dari $whereNot
        $allMasterLists = $allMasterListsQuery->groupBy(function ($item) {
            return $item->department->nama ?? 'Lainnya';
        });

        // 4. Map data preparations yang sudah dipilih
        $mappedPreparations = $qcoRecord->preparations->map(function ($item) {
        return [
            'id'                  => $item->id,
            'id_list'             => $item->id_list,
            'validation'          => $item->validation,
            'validation_remarks'  => $item->validation_remarks,
            'list'                => $item->preparation_list->list ?? null,
            'department'          => $item->preparation_list->department->nama ?? 'Lainnya',
            'preparation_file'    => $item->preparation_file
        ];
        })->groupBy('department');

        // 5. Gabungkan dan hitung persentase per departemen (hanya untuk departemen yang lolos filter)
        $preparationsChecklistFormatted = [];

        foreach ($allMasterLists as $deptName => $masterItems) {
            $totalMasterInDept = $masterItems->count();
            $completedItemsInDept = isset($mappedPreparations[$deptName])
                ? count($mappedPreparations[$deptName])
                : 0;

            $percentage = $totalMasterInDept > 0
                ? round(($completedItemsInDept / $totalMasterInDept) * 100, 2)
                : 0;

            $preparationsChecklistFormatted[$deptName] = [
                'total_master' => $totalMasterInDept,
                'completed'    => $completedItemsInDept,
                'percentage'   => $percentage,
                'items'        => $mappedPreparations[$deptName] ?? []
            ];
        }

        // 6. Susun data utama
        $simplifiedData = [
            'id'                     => $qcoRecord->id,
            'nik'                    => $qcoRecord->nik,
            'change_over_date'       => $qcoRecord->change_over_date,
            'model'                  => $qcoRecord->model,
            'completion_date'        => $qcoRecord->completion_date,
            'cell'                   => $qcoRecord->cell,
            'description'            => $qcoRecord->description,
            'stage'                  => $qcoRecord->stage,
            'completion'             => $qcoRecord->completion,
            'status'                 => $qcoRecord->status,
            'actual_change_over'     => $qcoRecord->qco_status?->actual_change_over,
            'cell_info'              => $qcoRecord->cell_info,
            'preparations_checklist' => $preparationsChecklistFormatted
        ];
        return response()->json([
            'status'             => 'success',
            'dataQCO'            => $simplifiedData,
            'preparation_list'   => $preparation_list
        ]);
    }
    public function updateValidation(Request $request, $id)
    {
        // Hanya department PRODUCTION atau Master yang boleh update validation.
        $user = Auth::user();
        $user->load(['department', 'role']);

        if (!$user->isMaster() && (!$user->department || $user->department->nama !== 'PRODUCTION')) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya department PRODUCTION yang bisa update status validation.'
            ], 403);
        }
        $validated = $request->validate([
            'validation' => 'required|integer|in:0,1,2',
            'validation_remarks' => 'nullable|string|required_if:validation,2|max:2000',
        ], [
            'validation.required' => 'Status validation wajib dipilih.',
            'validation.in' => 'Status validation tidak valid.',
            'validation_remarks.required_if' => 'Remarks wajib diisi jika memilih Not Match.',
            'validation_remarks.max' => 'Remarks maksimal 2000 karakter.',
        ]);

        $factoryCode = FactoryContext::current($user, $request);
        $preparation = qco___preparation::find($id);

        if (!$preparation || !qco::where('factory_code', $factoryCode)->where('id', $preparation->id_qco)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak ditemukan.'
            ], 404);
        }

        $preparation->validation = (int) $validated['validation'];

        // Remarks hanya disimpan jika status Not Match.
        $preparation->validation_remarks =
            $validated['validation'] == 2
                ? trim($validated['validation_remarks'])
                : null;

        $preparation->save();

        return response()->json([
            'success' => true,
            'message' => 'Status validation berhasil diperbarui!',
            'data' => $preparation
        ]);
    }
    public function update_act_co(Request $request) {
        // 1. Tambahkan validasi sederhana (opsional tapi disarankan)
        $request->validate([
            'id_qco' => 'required',
            'act_co' => 'required', // sesuaikan tipenya jika perlu (misal: numeric)
        ]);

        $factoryCode = FactoryContext::current($request->user(), $request);
        $act_co = $request->act_co;
        $id_qco = $request->id_qco;

        try {
            if (!qco::where('factory_code', $factoryCode)->where('id', $id_qco)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'QCO TIDAK TERDAFTAR!'
                ], 404);
            }

            $qco_status = qco___status::where('id_qco', $id_qco)->first();

            if (!$qco_status) {
                // Jika data tidak ditemukan, rollback atau langsung return 404/500.
                // Karena belum ada perubahan database, commit/rollback belum wajib, tapi return response sudah tepat.
                return response()->json([
                    'success' => false,
                    'message' => 'QCO TIDAK TERDAFTAR!'
                ], 404); // Sebaiknya gunakan 404 (Not Found) daripada 500 (Server Error) untuk data tidak ditemukan
            }

            $qco_status->update([
                'actual_change_over' => $act_co
            ]);

            // Simpan permanen ke database
            return response()->json([
                'success' => true,
                'message' => 'Data actual change over sudah di perbaharui!'
            ]);

        } catch (\Exception $e) {
            // Batalkan semua perubahan jika terjadi error
            // Perbaiki nama method pada log agar sesuai
            Log::error('Error update_act_co: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }
    public function sendReminder(Request $request)
    {
        try {
            $factoryCode = FactoryContext::current($request->user(), $request);
            // Menjalankan Artisan command khusus factory aktif
            Artisan::call('qco:send-morning-reminder', ['--factory' => $factoryCode]);

            return response()->json([
                'status' => 'success',
                'message' => 'Reminder berhasil dikirim!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengirim reminder: ' . $e->getMessage()
            ], 500);
        }
    }
    public function cancelQCO(Request $request, QcoService $qcoService) {
        $factoryCode = FactoryContext::current($request->user(), $request);
        $id_qco = $request->id_qco;

        try {
            // 1. Ambil data beserta relasinya
            $qco = qco::with('cell_info')->where('factory_code', $factoryCode)->where('id', $id_qco)->first();

            if (!$qco) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Data QCO tidak ditemukan!'
                ], 404);
            }

            // 2. Lakukan update status
            $qco->update(['status' => 'CANCEL']);

            // 3. Refresh dan ubah ke array (gunakan variabel $qco yang sudah ada)
            $qcoArray = $qco->fresh(['cell_info'])->toArray();

            // 4. Panggil service untuk kirim pesan/notifikasi pembatalan
            $qcoService->messageCancel($qcoArray);
            $wa = $qcoService->getLastWhatsappResult();
            $waSent = (bool) ($wa['sent'] ?? false);
            $waStatus = (string) ($wa['status'] ?? ($waSent ? 'sent' : 'failed'));

            // 5. Kembalikan response JSON di bagian paling akhir
            return response()->json([
                'status' => 'success',
                'message' => $waSent || $waStatus === 'skipped'
                    ? 'QCO sudah dibatalkan!'
                    : 'QCO sudah dibatalkan, tetapi notifikasi WhatsApp GAGAL dikirim (masuk antrean Failed untuk dikirim ulang oleh Master).',
                'whatsapp_sent' => $waSent,
                'whatsapp_status' => $waStatus,
                'whatsapp_error' => $wa['error'] ?? null,
                'data' => $qcoArray // Opsional: jika ingin mengirimkan datanya ke frontend
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membatalkan QCO: ' . $e->getMessage()
            ], 500);
        }
    }
    public function updateStatusCancel(Request $request) {
        try {
            $factoryCode = FactoryContext::current($request->user(), $request);
            // Ambil nilai completion saja dari database untuk efisiensi memory
            $qco = qco::select('completion')->where('factory_code', $factoryCode)->where('id', $request->id_qco)->first();

            if (!$qco) {
                return response()->json(['status' => 'error', 'message' => 'Data tidak ditemukan'], 404);
            }

            $status = ((float) $qco->completion >= 100) ? 'DONE' : 'NOT YET';

            qco::where('factory_code', $factoryCode)->where('id', $request->id_qco)->update(['status' => $status]);

            return response()->json([
                'status' => 'success',
                'message' => 'Status QCO berhasil diperbarui!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membatalkan QCO: ' . $e->getMessage()
            ], 500);
        }
    }
    public function update(Request $request, QcoService $qcoService) {
        $user = Auth::user();
        $factoryCode = FactoryContext::current($user, $request);
        $edit_date = $request->edit_date;
        $id_qco_update = $request->id_qco_update;

        $qco = qco::where('factory_code', $factoryCode)->where('id', $id_qco_update)->first();

        if (!$qco) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data tidak ditemukan'
            ], 404);
        }

        // Ubah status record lama menjadi CANCEL
        $qco->update(['status' => 'CANCEL']);

        try {
            $qcoService->createQco([
                'factory_code' => $qco->factory_code,
                'nik' => $user->nik,
                'change_over_date' => $edit_date,
                'model' => $qco->model,
                'cell' => $qco->cell,
                'stage' => $qco->stage,
                'description' => $qco->description ?? '-',
                'status_plan' => 'rescheduled', // <-- SET STATUS PLAN
                'parent_id'   => $qco->id,      // <-- ISI PARENT ID DARI ID LAMA
                'option'      => 'Update',
                'model_lama'  => $qco->model,
                'tanggal_lama' => $qco->change_over_date
            ]);

            $wa = $qcoService->getLastWhatsappResult();
            $waSent = (bool) ($wa['sent'] ?? false);
            $waStatus = (string) ($wa['status'] ?? ($waSent ? 'sent' : 'failed'));

            return response()->json([
                'status' => 'success',
                'message' => $waSent || $waStatus === 'skipped'
                    ? 'Data QCO berhasil diperbarui!'
                    : 'Data QCO berhasil diperbarui, tetapi notifikasi WhatsApp GAGAL dikirim (masuk antrean Failed untuk dikirim ulang oleh Master).',
                'whatsapp_sent' => $waSent,
                'whatsapp_status' => $waStatus,
                'whatsapp_error' => $wa['error'] ?? null,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui QCO: ' . $e->getMessage()
            ], 500);
        }
    }
}
