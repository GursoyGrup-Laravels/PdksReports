<?php

namespace App\Console\Commands;

use App\Enums\SystemCheckEnum;
use App\Services\ReportService;
use App\Services\SystemHealth;
use Illuminate\Console\Command;

class ReportRecentCommand extends Command
{
    protected $signature = 'reports:sync-recent';

    protected $description = 'Son 9 günün kart okutmalarını birleştirip eksik saatleri tamamlar';

    public function handle(ReportService $reportService): int
    {
        try {
            $stats = \App\Services\SyncLock::run(\App\Services\SyncLock::REPORTS, fn () => $reportService->syncRecent());

            if ($stats !== null) {
                SystemHealth::succeeded(SystemCheckEnum::RecentReports);
            }

            $this->info($stats === null ? 'Başka bir senkron çalışıyor, atlandı.' : '✅ '.json_encode($stats));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            SystemHealth::failed(SystemCheckEnum::RecentReports, $e);
            $this->error('❌ Hata: '.$e->getMessage());

            return Command::FAILURE;
        }
    }
}
