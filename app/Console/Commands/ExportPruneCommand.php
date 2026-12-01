<?php

namespace App\Console\Commands;

use App\Services\ExportRetention;
use Illuminate\Console\Command;

class ExportPruneCommand extends Command
{
    protected $signature = 'exports:prune {--dry-run : Silmeden yalnızca neyin silineceğini gösterir}';

    protected $description = 'Saklama süresi dolan export dosyalarını siler ve bildirimlerindeki indirme linklerini kaldırır';

    public function handle(ExportRetention $retention): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $stats = $retention->prune($dryRun);

        $this->info(($dryRun ? 'Deneme (silinmedi): ' : '✅ ').json_encode($stats));

        return Command::SUCCESS;
    }
}
