<?php

namespace App\Console\Commands;

use App\Services\SystemHealth;
use Illuminate\Console\Command;

class SystemCheckCommand extends Command
{
    protected $signature = 'system:check';

    protected $description = 'Otomatik işlerin çalıştığını denetler, duran veya düzelen iş için mail gönderir';

    public function handle(): int
    {
        SystemHealth::tryMail();
        SystemHealth::run();

        foreach (SystemHealth::statuses() as $status) {
            $this->line(($status['broken'] ? '❌ ' : '✅ ').$status['check']->label().($status['reason'] ? ' - '.$status['reason'] : ''));
        }

        $this->line('Uyarı alacaklar: '.(SystemHealth::recipients()->pluck('name')->implode(', ') ?: '-'));

        return Command::SUCCESS;
    }
}
