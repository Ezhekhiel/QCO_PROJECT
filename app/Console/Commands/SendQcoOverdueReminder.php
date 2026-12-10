<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\qco;
use App\Models\qco___preparation_list;
use App\Models\Holiday;
use App\Services\WhatsappService;
use App\Support\FactoryContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class SendQcoOverdueReminder extends Command
{
    protected $signature = 'qco:send-overdue-reminder {--factory= : Filter kode factory tertentu (misal PWI2)}';

    protected $description = 'Reminder QCO yang sudah lewat jadwal namun Actual Change Over belum diinput per factory';

    protected $whatsappService;

    public function __construct(WhatsappService $whatsappService)
    {
        parent::__construct();

        $this->whatsappService = $whatsappService;
    }

    public function handle()
    {
        $today = Carbon::today();
        $requestedFactory = FactoryContext::normalize($this->option('factory'));
        $factories = $requestedFactory ? [$requestedFactory] : FactoryContext::codes();

        foreach ($factories as $factoryCode) {
            $this->processFactory($factoryCode, $today);
        }
    }

    protected function processFactory(string $factoryCode, Carbon $today): void
    {
        // Skip jika weekend atau hari libur pada factory ini
        if ($this->isNonWorkingDay($today, $factoryCode)) {
            $msg = "[{$factoryCode}] Hari ini libur. Reminder overdue QCO tidak dikirim.";
            $this->info($msg);
            Log::info($msg);
            return;
        }

        $qcoList = qco::with([
                'cell_info',
                'qco_status',
                'preparations'
            ])
            ->where('factory_code', $factoryCode)
            ->where('status', '!=', 'CANCEL')
            // HANYA YANG SUDAH LEWAT
            ->whereDate('change_over_date', '<', $today)
            // actual belum diisi
            ->where(function ($query) {
                $query->whereDoesntHave('qco_status')
                    ->orWhereHas('qco_status', function ($q) {
                        $q->whereNull('actual_change_over')
                          ->orWhere('actual_change_over', '');
                    });
            })
            ->orderBy('change_over_date', 'asc')
            ->get();

        $masterLists = qco___preparation_list::with('department')
            ->where('factory_code', $factoryCode)
            ->get();

        if ($qcoList->isEmpty()) {
            $msg = "[{$factoryCode}] Tidak ada QCO overdue yang perlu diingatkan.";
            $this->info($msg);
            Log::info($msg);
            return;
        }

        $factoryLabel = FactoryContext::labelFor($factoryCode);
        $messages = [];

        $messages[] = "⚠️ *QCO OVERDUE REMINDER ({$factoryCode})* ⚠️";
        $messages[] = "🏭 Factory : {$factoryLabel}";
        $messages[] = "Tanggal : " . $today->translatedFormat('d F Y');
        $messages[] = "";
        $messages[] = "Terdapat QCO yang telah melewati jadwal namun *Actual Change Over* belum diinput.";
        $messages[] = "";
        $messages[] = "━━━━━━━━━━━━━━━━━━";

        foreach ($qcoList as $qco) {
            $uncompletedDepts = [];
            foreach ($masterLists as $master) {
                $matchedPrep = $qco->preparations
                    ->firstWhere('id_list', $master->id);
                if (!$matchedPrep) {
                    $deptName =
                        $master->department->nama ?? 'DEPT';
                    $uncompletedDepts[] = $deptName;
                }
            }

            $uncompletedDepts = array_unique($uncompletedDepts);

            $coDate = Carbon::parse($qco->change_over_date);

            $lateDays = $coDate->diffInDays($today);

            $cellName = $qco->cell_info->area
                ?? ('Cell ' . $qco->cell);

            $messages[] = "📌 *Model : {$qco->model}*";
            $messages[] = "• 🏭 Cell : {$cellName}";
            $messages[] = "• 📅 Jadwal : " . $coDate->translatedFormat('d M Y');
            $messages[] = "• ⏳ Terlambat : {$lateDays} hari";
            $messages[] = "• 📝 Description : " . ($qco->description ?? '-');
            $messages[] = "• 📊 Status : {$qco->status}";
            if (!empty($uncompletedDepts)) {
                $messages[] =
                    "❌ *Belum Checklist:* "
                    . implode(', ', $uncompletedDepts);
            }
            $messages[] = "━━━━━━━━━━━━━━━━━━";
        }

        $messages[] = "";
        $messages[] = "Mohon kepada Department *PRODUKSI* terkait untuk segera menyelesaikan persiapan dan melakukan update *Actual Change Over*..";
        $messages[] = "Terima kasih 🙏";

        $finalMessage = implode("\n", $messages);
        try {
            $this->whatsappService->sendEventMessage('qco_overdue_reminder', $finalMessage, [
                'factory_code' => $factoryCode,
            ]);

            $this->info("[{$factoryCode}] Reminder overdue berhasil dikirim.");

            Log::info("QCO Overdue Reminder [{$factoryCode}] berhasil dikirim.");
        } catch (\Exception $e) {
            $this->error("[{$factoryCode}] Gagal mengirim WA : " . $e->getMessage());

            Log::error(
                "QCO Overdue Reminder Error [{$factoryCode}] : "
                . $e->getMessage()
            );
        }
    }

    protected function isNonWorkingDay(Carbon $date, ?string $factoryCode = null): bool
    {
        if ($date->isWeekend()) {
            return true;
        }

        $query = Holiday::where('holiday_date', $date->toDateString());
        if ($factoryCode !== null) {
            $query->where('factory_code', $factoryCode);
        }

        return $query->exists();
    }
}
