<?php

namespace App\Imports;

use App\Models\PlanMaster;
use App\Support\FactoryContext;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithStartRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class PlanMasterImport implements ToModel, WithStartRow
{
    /**
     * Track IDs already matched in this import run so split-qty POs update distinct rows.
     *
     * @var array<int, bool>
     */
    private array $claimedIds = [];

    private string $factoryCode;

    public function __construct(?string $factoryCode = null)
    {
        $this->factoryCode = FactoryContext::normalize($factoryCode) ?? FactoryContext::current();
    }

    public function startRow(): int
    {
        return 1;
    }

    public function model(array $row)
    {
        $cell = isset($row[0]) ? trim((string) $row[0]) : null;
        $model = isset($row[1]) ? trim((string) $row[1]) : null;
        $style = isset($row[2]) ? trim((string) $row[2]) : null;
        $gen = isset($row[3]) ? trim((string) $row[3]) : null;
        $po = isset($row[4]) ? trim((string) $row[4]) : null;
        $qty = $row[5] ?? 0;
        $startAssy = $row[6] ?? null;
        $startStit = $row[7] ?? null;

        // 1. Skip baris pemisah header cell
        if (!empty($style) && stripos($style, 'CELL B') !== false) {
            return null;
        }

        // 2. Skip baris kosong atau baris header judul
        $cellLower = strtolower((string) $cell);
        $styleLower = strtolower((string) $style);
        if (
            empty($cell)
            || empty($style)
            || in_array($cellLower, ['new', 'cell'], true)
            || in_array($styleLower, ['style', 'no'], true)
        ) {
            return null;
        }

        $assemblyDate = $this->transformDate($startAssy);
        $stitchingDate = $this->transformDate($startStit);
        if (!$stitchingDate && $assemblyDate) {
            $stitchingDate = Carbon::parse($assemblyDate)->subWeekdays(2)->format('Y-m-d');
        }

        $cleanQty = is_numeric($qty) ? (int) $qty : 0;
        $cleanGen = ($gen !== null && $gen !== '') ? $gen : null;
        $cleanPo = ($po !== null && $po !== '') ? $po : null;

        // Jika PO + Model + Cell cocok dengan data lama di factory aktif, update tanggalnya tanpa menghapus data lama
        if ($cleanPo !== null && $model !== null && $model !== '') {
            $candidates = PlanMaster::where('factory_code', $this->factoryCode)
                ->where('po', $cleanPo)
                ->where('model', $model)
                ->where('cell', $cell)
                ->orderBy('id')
                ->get()
                ->reject(fn ($item) => isset($this->claimedIds[$item->id]));

            $existing = $candidates->firstWhere('qty', $cleanQty) ?? $candidates->first();
            if ($existing) {
                $this->claimedIds[$existing->id] = true;
                $existing->update([
                    'style_no' => $style,
                    'gen' => $cleanGen,
                    'qty' => $cleanQty,
                    'assembly_start_date' => $assemblyDate,
                    'stitching_start_date' => $stitchingDate,
                ]);

                return null;
            }
        }

        return new PlanMaster([
            'factory_code' => $this->factoryCode,
            'cell' => $cell,
            'model' => $model,
            'style_no' => $style,
            'gen' => $cleanGen,
            'po' => $cleanPo,
            'qty' => $cleanQty,
            'assembly_start_date' => $assemblyDate,
            'stitching_start_date' => $stitchingDate,
        ]);
    }

    private function transformDate($value)
    {
        if (empty($value)) {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Date::excelToDateTimeObject($value)->format('Y-m-d');
            }

            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Exception $e) {
            return null;
        }
    }
}
