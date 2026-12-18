<?php

namespace App\Console\Commands;

use App\Models\WhatsappRoute;
use App\Support\FactoryContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class TransferMysqlToSqlsrv extends Command
{
    protected $signature = 'db:transfer-mysql-to-sqlsrv
        {--mysql-host=127.0.0.1 : Host server MySQL sumber}
        {--mysql-port=3306 : Port MySQL sumber}
        {--mysql-database=qco : Nama database MySQL sumber}
        {--mysql-username=root : Username MySQL sumber}
        {--mysql-password= : Password MySQL sumber}
        {--rename-only : Hanya rapikan nama tabel QCO_migration & QCO_preparation*/QCO_status tanpa menyalin data}
        {--fresh : Kosongkan isi tabel QCO_* tujuan terlebih dahulu (aman untuk tabel lain di SQL Server)}';

    protected $description = 'Salin seluruh data dari MySQL (tanpa prefix) ke tabel QCO_* pada SQL Server dengan mempertahankan ID asli';

    /**
     * Urutan tabel berdasarkan dependensi Foreign Key (parent ke child).
     * key = nama tabel sumber di MySQL (tanpa prefix), value = nama tabel tujuan di SQL Server (sebelum prefix QCO_).
     *
     * @var array<string, string>
     */
    private array $tableMap = [
        'factories' => 'factories',
        'departments' => 'departments',
        'roles' => 'roles',
        'users' => 'users',
        'password_reset_tokens' => 'password_reset_tokens',
        'cell_info' => 'cell_info',
        'qco' => 'qco',
        'qco___preparation_list' => 'preparation_list',
        'qco___preparation' => 'preparation',
        'qco___preparation_files' => 'preparation_files',
        'qco___status' => 'status',
        'plan_masters' => 'plan_masters',
        'holidays' => 'holidays',
        'whatsapp_groups' => 'whatsapp_groups',
        'whatsapp_routes' => 'whatsapp_routes',
        'whatsapp_route_group' => 'whatsapp_route_group',
        'whatsapp_settings' => 'whatsapp_settings',
        'whatsapp_logs' => 'whatsapp_logs',
        'user_device_tokens' => 'user_device_tokens',
        'app_notifications' => 'app_notifications',
        'personal_access_tokens' => 'personal_access_tokens',
    ];

    public function handle(): int
    {
        if (config('database.default') !== 'sqlsrv') {
            $this->error('Default DB_CONNECTION harus sqlsrv terlebih dahulu.');

            return self::FAILURE;
        }

        Config::set('database.connections.mysql_transfer_src', [
            'driver' => 'mysql',
            'host' => (string) $this->option('mysql-host'),
            'port' => (string) $this->option('mysql-port'),
            'database' => (string) $this->option('mysql-database'),
            'username' => (string) $this->option('mysql-username'),
            'password' => (string) $this->option('mysql-password'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ]);

        $dst = DB::connection('sqlsrv');
        $prefix = (string) config('database.connections.sqlsrv.prefix', 'QCO_');

        try {
            $dst->getPdo();
        } catch (\Throwable $e) {
            $this->error('Gagal terhubung ke SQL Server: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->normalizeLegacyTableNames($dst);

        if ($this->option('rename-only')) {
            $this->info('Penyesuaian nama tabel QCO_* selesai.');

            return self::SUCCESS;
        }

        try {
            $src = DB::connection('mysql_transfer_src');
            $src->getPdo();
        } catch (\Throwable $e) {
            $this->error('Gagal terhubung ke MySQL sumber: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Sumber : MySQL {$this->option('mysql-host')}/{$this->option('mysql-database')}");
        $this->info("Tujuan : SQL Server {$dst->getDatabaseName()} (prefix: {$prefix})");

        if ($this->option('fresh')) {
            $this->warn('Mengosongkan isi tabel QCO_* tujuan (urutan child ke parent)...');
            foreach (array_reverse(array_values($this->tableMap)) as $dstTable) {
                $dst->table($dstTable)->delete();
            }
        }

        foreach ($this->tableMap as $srcTable => $dstTable) {
            $prefixedTable = $prefix . $dstTable;
            $metaRows = $dst->select(
                'SELECT c.name AS col_name, c.is_identity, t2.name AS type_name
                 FROM sys.columns c
                 INNER JOIN sys.tables tbl ON c.object_id = tbl.object_id
                 INNER JOIN sys.schemas s ON tbl.schema_id = s.schema_id
                 INNER JOIN sys.types t2 ON c.user_type_id = t2.user_type_id
                 WHERE tbl.name = ? AND s.name = SCHEMA_NAME()
                 ORDER BY c.column_id',
                [$prefixedTable]
            );

            if (empty($metaRows)) {
                $this->warn("Melewati {$prefixedTable}: tabel tidak ditemukan di SQL Server.");
                continue;
            }

            $dstColumns = [];
            $hasIdentity = false;
            foreach ($metaRows as $m) {
                $dstColumns[] = (string) $m->col_name;
                if ((bool) $m->is_identity) {
                    $hasIdentity = true;
                }
            }

            if (! $this->option('fresh') && $dst->table($dstTable)->count() > 0) {
                $this->line("  [SKIP] {$prefixedTable} sudah berisi data (gunakan --fresh untuk menimpa).");
                continue;
            }

            $srcRows = $src->table($srcTable)->get();
            if ($srcRows->isEmpty()) {
                $this->line("  [0]    {$prefixedTable} (kosong di MySQL)");
                continue;
            }

            $srcColumns = array_keys((array) $srcRows->first());
            $commonColumns = array_values(array_intersect($dstColumns, $srcColumns));

            // Batas SQL Server maksimal 2100 parameter per query
            $chunkSize = max(1, intdiv(1800, max(1, count($commonColumns))));

            $payloads = [];
            foreach ($srcRows as $row) {
                $arr = (array) $row;
                $item = [];
                foreach ($commonColumns as $col) {
                    $val = $arr[$col] ?? null;
                    if (is_string($val) && ($val === '0000-00-00' || $val === '0000-00-00 00:00:00')) {
                        $val = null;
                    }
                    $item[$col] = $val;
                }
                $payloads[] = $item;
            }

            $inserted = 0;
            if ($hasIdentity) {
                $dst->unprepared("SET IDENTITY_INSERT [{$prefixedTable}] ON");
            }

            try {
                foreach (array_chunk($payloads, $chunkSize) as $chunk) {
                    $dst->table($dstTable)->insert($chunk);
                    $inserted += count($chunk);
                }
            } finally {
                if ($hasIdentity) {
                    $dst->unprepared("SET IDENTITY_INSERT [{$prefixedTable}] OFF");
                }
            }

            $this->info("  [OK]   {$srcTable} -> {$prefixedTable}: {$inserted} baris disalin.");
        }

        // Pastikan route default (termasuk password_reset) lengkap di semua factory
        foreach (FactoryContext::codes() as $fc) {
            WhatsappRoute::ensureDefaultsForFactory($fc);
        }

        $this->info('Transfer data dari MySQL ke SQL Server selesai!');

        return self::SUCCESS;
    }

    private function normalizeLegacyTableNames($dst): void
    {
        $renames = [
            'QCO_QCO_migrations' => 'QCO_migration',
            'QCO_qco___preparation_list' => 'QCO_preparation_list',
            'QCO_qco___preparation' => 'QCO_preparation',
            'QCO_qco___preparation_files' => 'QCO_preparation_files',
            'QCO_qco___status' => 'QCO_status',
        ];

        foreach ($renames as $old => $new) {
            $oldObj = $dst->selectOne("SELECT OBJECT_ID(?, 'U') AS id", [$old]);
            $newObj = $dst->selectOne("SELECT OBJECT_ID(?, 'U') AS id", [$new]);

            if (! empty($oldObj?->id) && empty($newObj?->id)) {
                $dst->statement('EXEC sp_rename ?, ?', [$old, $new]);
                $this->info("  [RENAME] {$old} -> {$new}");
            }
        }
    }
}
