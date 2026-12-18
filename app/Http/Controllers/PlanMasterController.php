<?php

namespace App\Http\Controllers;

use App\Imports\PlanMasterImport;
use App\Models\PlanMaster;
use App\Models\cell_info;
use App\Support\FactoryContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PlanMasterController extends Controller
{
    private function authorizeLeanOrMaster(Request $request): void
    {
        $user = $request->user()?->loadMissing(['department', 'role']);
        $allowed = $user && ($user->isMaster() || $user->department?->nama === 'LEAN');

        if (!$allowed) {
            if ($request->expectsJson()) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Fitur Plan Master hanya dapat diakses oleh department LEAN atau Master.',
                ], 403));
            }
            abort(403, 'Akses ditolak. Fitur Plan Master hanya dapat diakses oleh department LEAN atau Master.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeLeanOrMaster($request);
        $factoryCode = FactoryContext::current($request->user(), $request);
        $plans = PlanMaster::where('factory_code', $factoryCode)->orderBy('id', 'desc')->paginate(50);

        return view('plan_master.index', compact('plans'));
    }

    public function downloadTemplate(Request $request)
    {
        $this->authorizeLeanOrMaster($request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Plan Master');

        // Header sesuai template Source System QCO
        $sheet->fromArray(['', '', '', '', '', '', 'ASSEMBLY-LOAD PLAN', 'ASSEMBLY-LOAD PLAN'], null, 'A1');
        $sheet->fromArray(['NEW', 'MODEL', 'STYLE', 'GEN', 'PO NO.', 'QTY', 'START', 'START'], null, 'A2');
        $sheet->fromArray(['CELL', '', 'NO', '', '', '', '', ''], null, 'A3');
        $sheet->fromArray(['', '', '', '', '', '', '', ''], null, 'A4');

        // Contoh baris data agar format langsung terlihat
        $sheet->fromArray(['B1-01', 'RAL', 'MRAL8RL', 'M', 'U157384', 192, '2026-11-13', '2026-11-11'], null, 'A5');
        $sheet->fromArray(['B1-02', '796', 'W7967H3', 'W', 'U157380', 78, '2026-11-12', '2026-11-10'], null, 'A6');

        // Styling header
        $sheet->getStyle('A1:H3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('A2:H3')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E2E8F0');
        $sheet->getStyle('G1:H1')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('BAE6FD');

        $widths = [
            'A' => 14,
            'B' => 16,
            'C' => 18,
            'D' => 10,
            'E' => 16,
            'F' => 12,
            'G' => 22,
            'H' => 22,
        ];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $filename = 'Template_Plan_Master_QCO.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function preview(Request $request)
    {
        $this->authorizeLeanOrMaster($request);

        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:10240',
        ], [
            'file.required' => 'Silakan pilih file Excel/CSV terlebih dahulu.',
            'file.mimes' => 'Format file harus .xlsx, .xls, atau .csv.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ]);

        try {
            $file = $request->file('file');
            $spreadsheet = IOFactory::load($file->getRealPath());
            $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca file Excel: ' . $e->getMessage(),
            ], 422);
        }

        if (empty($rawRows)) {
            return response()->json([
                'success' => false,
                'message' => 'File Excel kosong.',
            ], 422);
        }

        // Cek apakah struktur header sesuai template (cari baris header NEW / MODEL / STYLE / PO NO. / QTY / START)
        $headerRowIndex = null;
        $headerErrors = [];
        $scanLimit = min(10, count($rawRows));

        for ($i = 0; $i < $scanLimit; $i++) {
            $row = $rawRows[$i];
            $colA = strtoupper(trim((string) ($row[0] ?? '')));
            $colB = strtoupper(trim((string) ($row[1] ?? '')));
            $colC = strtoupper(trim((string) ($row[2] ?? '')));
            $colF = strtoupper(trim((string) ($row[5] ?? '')));

            if (($colA === 'NEW' || $colA === 'CELL') && $colB === 'MODEL' && str_contains($colC, 'STYLE')) {
                $headerRowIndex = $i;
                if ($colF !== 'QTY') {
                    $headerErrors[] = 'Kolom F harus bernama QTY.';
                }
                break;
            }
        }

        if ($headerRowIndex === null) {
            $headerErrors[] = 'Header kolom tidak sesuai template (wajib urutan: NEW CELL | MODEL | STYLE NO | GEN | PO NO. | QTY | START Assembly | START Stitching).';
        }

        $factoryCode = FactoryContext::current($request->user(), $request);
        $knownCells = cell_info::where('factory_code', $factoryCode)
            ->pluck('area')
            ->mapWithKeys(fn ($area) => [strtoupper(trim((string) $area)) => true]);

        // Preload existing plan_masters keyed by PO|MODEL|CELL untuk mendeteksi Insert vs Update Date
        $existingGroups = [];
        PlanMaster::where('factory_code', $factoryCode)
            ->whereNotNull('po')
            ->where('po', '!=', '')
            ->orderBy('id')
            ->get(['id', 'po', 'model', 'cell', 'qty', 'assembly_start_date', 'stitching_start_date'])
            ->each(function ($row) use (&$existingGroups) {
                $key = strtoupper(trim((string) $row->po)) . '|' . strtoupper(trim((string) $row->model)) . '|' . strtoupper(trim((string) $row->cell));
                $existingGroups[$key][] = $row;
            });
        $claimedExistingIds = [];

        $previewRows = [];
        $validPayload = [];
        $validCount = 0;
        $warningCount = 0;
        $errorCount = 0;
        $newCount = 0;
        $updateCount = 0;

        $startDataIdx = $headerRowIndex !== null ? $headerRowIndex + 1 : 0;

        for ($idx = $startDataIdx; $idx < count($rawRows); $idx++) {
            $row = $rawRows[$idx];
            $excelRowNum = $idx + 1;

            $cell = isset($row[0]) ? trim((string) $row[0]) : '';
            $model = isset($row[1]) ? trim((string) $row[1]) : '';
            $style = isset($row[2]) ? trim((string) $row[2]) : '';
            $gen = isset($row[3]) ? trim((string) $row[3]) : '';
            $po = isset($row[4]) ? trim((string) $row[4]) : '';
            $rawQty = $row[5] ?? '';
            $rawAssy = $row[6] ?? null;
            $rawStit = $row[7] ?? null;

            // Lewati baris kosong sepenuhnya
            $allEmpty = ($cell === '' && $model === '' && $style === '' && $gen === '' && $po === '' && trim((string) $rawQty) === '' && empty($rawAssy) && empty($rawStit));
            if ($allEmpty) {
                continue;
            }

            // Lewati baris sub-header lanjutan (mis. CELL | | NO) atau pemisah CELL B
            $cellUpper = strtoupper($cell);
            $styleUpper = strtoupper($style);
            if (
                ($cellUpper === 'CELL' && ($styleUpper === 'NO' || $styleUpper === '') && $model === '')
                || ($styleUpper !== '' && stripos($style, 'CELL B') !== false)
                || ($cellUpper === 'NEW' && strtoupper($model) === 'MODEL')
            ) {
                continue;
            }

            $errors = [];
            $warnings = [];

            if ($cell === '') {
                $errors[] = 'Cell wajib diisi';
            } elseif (!$knownCells->has($cellUpper)) {
                $warnings[] = 'Cell belum terdaftar di Cell Info';
            }

            if ($model === '') {
                $errors[] = 'Model wajib diisi';
            }

            if ($style === '') {
                $errors[] = 'Style No wajib diisi';
            }

            $cleanQtyStr = is_numeric($rawQty) ? $rawQty : str_replace([',', ' '], '', trim((string) $rawQty));
            if ($cleanQtyStr === '' || !is_numeric($cleanQtyStr) || (int) $cleanQtyStr < 0) {
                $errors[] = 'Qty harus berupa angka >= 0';
                $qty = null;
            } else {
                $qty = (int) $cleanQtyStr;
                if ($qty === 0) {
                    $warnings[] = 'Qty bernilai 0';
                }
            }

            $assemblyDate = $this->parseExcelDate($rawAssy);
            if ($assemblyDate === null) {
                $errors[] = empty($rawAssy) ? 'Assembly Start wajib diisi' : 'Format Assembly Start tidak valid';
            }

            $autoStitching = false;
            $stitchingDate = null;
            if (!empty($rawStit)) {
                $stitchingDate = $this->parseExcelDate($rawStit);
                if ($stitchingDate === null) {
                    $errors[] = 'Format Stitching Start tidak valid';
                }
            } elseif ($assemblyDate !== null) {
                $stitchingDate = Carbon::parse($assemblyDate)->subWeekdays(2)->format('Y-m-d');
                $autoStitching = true;
                $warnings[] = 'Stitching otomatis H-2 hari kerja';
            }

            if ($gen === '') {
                $warnings[] = 'GEN kosong';
            }
            if ($po === '') {
                $warnings[] = 'PO No. kosong';
            }

            $status = 'valid';
            if (!empty($errors)) {
                $status = 'error';
                $errorCount++;
            } elseif (!empty($warnings)) {
                $status = 'warning';
                $warningCount++;
                $validCount++;
            } else {
                $validCount++;
            }

            $action = 'insert';
            $targetId = null;

            if (empty($errors) && empty($headerErrors)) {
                if ($po !== '' && $model !== '' && $cell !== '') {
                    $lookupKey = strtoupper($po) . '|' . strtoupper($model) . '|' . strtoupper($cell);
                    $candidates = collect($existingGroups[$lookupKey] ?? [])
                        ->reject(fn ($item) => isset($claimedExistingIds[$item->id]));

                    $matchedExisting = $candidates->firstWhere('qty', $qty ?? 0) ?? $candidates->first();
                    if ($matchedExisting) {
                        $claimedExistingIds[$matchedExisting->id] = true;
                        $action = 'update';
                        $targetId = $matchedExisting->id;
                        $updateCount++;
                    } else {
                        $newCount++;
                    }
                } else {
                    $newCount++;
                }

                $validPayload[] = [
                    'action' => $action,
                    'target_id' => $targetId,
                    'cell' => $cell,
                    'model' => $model,
                    'style_no' => $style,
                    'gen' => $gen !== '' ? $gen : null,
                    'po' => $po !== '' ? $po : null,
                    'qty' => $qty ?? 0,
                    'assembly_start_date' => $assemblyDate,
                    'stitching_start_date' => $stitchingDate,
                ];
            }

            $previewRows[] = [
                'row_num' => $excelRowNum,
                'action' => $action,
                'cell' => $cell !== '' ? $cell : '-',
                'model' => $model !== '' ? $model : '-',
                'style_no' => $style !== '' ? $style : '-',
                'gen' => $gen !== '' ? $gen : '-',
                'po' => $po !== '' ? $po : '-',
                'qty' => $qty !== null ? $qty : (string) $rawQty,
                'assembly_start_date' => $assemblyDate ?? (string) ($rawAssy ?? '-'),
                'stitching_start_date' => $stitchingDate ?? (string) ($rawStit ?? '-'),
                'auto_stitching' => $autoStitching,
                'status' => $status,
                'errors' => $errors,
                'warnings' => $warnings,
            ];
        }

        if (empty($previewRows) && empty($headerErrors)) {
            $headerErrors[] = 'Tidak ada baris data yang ditemukan di dalam file.';
        }

        $importToken = (string) Str::uuid();
        $cacheKey = 'plan_master_import_' . Auth::id() . '_' . $factoryCode . '_' . $importToken;
        Cache::put($cacheKey, $validPayload, now()->addMinutes(30));

        return response()->json([
            'success' => true,
            'header_ok' => empty($headerErrors),
            'header_errors' => $headerErrors,
            'import_token' => $importToken,
            'summary' => [
                'total_rows' => count($previewRows),
                'valid_rows' => count($validPayload),
                'new_rows' => $newCount,
                'update_rows' => $updateCount,
                'warning_rows' => $warningCount,
                'error_rows' => $errorCount,
            ],
            'rows' => $previewRows,
        ]);
    }

    public function importChunk(Request $request)
    {
        $this->authorizeLeanOrMaster($request);
        $factoryCode = FactoryContext::current($request->user(), $request);

        $validated = $request->validate([
            'import_token' => 'required|string',
            'offset' => 'required|integer|min:0',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $cacheKey = 'plan_master_import_' . Auth::id() . '_' . $factoryCode . '_' . $validated['import_token'];
        $rows = Cache::get($cacheKey);

        if (!is_array($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi preview import sudah kedaluwarsa. Silakan lakukan cek/review ulang.',
            ], 404);
        }

        $total = count($rows);
        if ($total === 0) {
            Cache::forget($cacheKey);
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada baris valid untuk diimport.',
            ], 422);
        }

        $offset = (int) $validated['offset'];
        $limit = (int) ($validated['limit'] ?? 100);
        $slice = array_slice($rows, $offset, $limit);
        $now = now();
        $insertedCount = 0;
        $updatedCount = 0;

        if (!empty($slice)) {
            $toInsert = [];
            $toUpdate = [];

            foreach ($slice as $item) {
                if (($item['action'] ?? 'insert') === 'update' && !empty($item['target_id'])) {
                    $toUpdate[] = $item;
                } else {
                    $toInsert[] = [
                        'factory_code' => $factoryCode,
                        'cell' => $item['cell'],
                        'model' => $item['model'],
                        'style_no' => $item['style_no'],
                        'gen' => $item['gen'],
                        'po' => $item['po'],
                        'qty' => $item['qty'],
                        'assembly_start_date' => $item['assembly_start_date'],
                        'stitching_start_date' => $item['stitching_start_date'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            DB::transaction(function () use ($factoryCode, $toInsert, $toUpdate, $now, &$insertedCount, &$updatedCount) {
                if (!empty($toInsert)) {
                    foreach (array_chunk($toInsert, 100) as $batch) {
                        PlanMaster::insert($batch);
                    }
                    $insertedCount = count($toInsert);
                }

                foreach ($toUpdate as $u) {
                    PlanMaster::where('factory_code', $factoryCode)->where('id', $u['target_id'])->update([
                        'style_no' => $u['style_no'],
                        'gen' => $u['gen'],
                        'qty' => $u['qty'],
                        'assembly_start_date' => $u['assembly_start_date'],
                        'stitching_start_date' => $u['stitching_start_date'],
                        'updated_at' => $now,
                    ]);
                    $updatedCount++;
                }
            });
        }

        $processed = min($total, $offset + count($slice));
        $percentage = (int) round(($processed / $total) * 100);
        $done = $processed >= $total;

        if ($done) {
            Cache::forget($cacheKey);
        }

        return response()->json([
            'success' => true,
            'processed' => $processed,
            'total' => $total,
            'inserted' => $insertedCount,
            'updated' => $updatedCount,
            'percentage' => $percentage,
            'done' => $done,
        ]);
    }

    public function import(Request $request)
    {
        $this->authorizeLeanOrMaster($request);

        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $factoryCode = FactoryContext::current($request->user(), $request);
            Excel::import(new PlanMasterImport($factoryCode), $request->file('file'));
            return redirect()->back()->with('success', 'Data Plan Master berhasil diimport!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal mengimport data: ' . $e->getMessage());
        }
    }

    private function parseExcelDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
            }

            return Carbon::parse(trim((string) $value))->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
