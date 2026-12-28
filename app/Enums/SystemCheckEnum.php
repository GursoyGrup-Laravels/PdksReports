<?php

namespace App\Enums;

/**
 * Durduğunda haber verilen otomatik işler.
 */
enum SystemCheckEnum: string
{
    case Reports = 'reports';
    case Employees = 'employees';
    case RecentReports = 'recent_reports';
    case ExportQueue = 'export_queue';
    case ExportPrune = 'export_prune';
    case Mail = 'mail';
    case Disk = 'disk';

    /**
     * Yalnızca bu kurulumda kullanılan şey izlenir.
     */
    public function applies(): bool
    {
        return $this !== self::Mail || config('mail.default') === 'smtp';
    }

    public function label(): string
    {
        return __("ui.system_check_{$this->value}");
    }

    public function schedule(): string
    {
        return __("ui.system_check_{$this->value}_schedule");
    }

    public function icon(): string
    {
        return match ($this) {
            self::Reports => 'heroicon-o-clock',
            self::Employees => 'heroicon-o-users',
            self::RecentReports => 'heroicon-o-calendar-days',
            self::ExportQueue => 'heroicon-o-table-cells',
            self::ExportPrune => 'heroicon-o-archive-box',
            self::Mail => 'heroicon-o-envelope',
            self::Disk => 'heroicon-o-server',
        };
    }

    public function problem(): string
    {
        return __("ui.system_check_{$this->value}_problem");
    }

    public function impact(): string
    {
        return __("ui.system_check_{$this->value}_impact");
    }

    public function fixed(): string
    {
        return __("ui.system_check_{$this->value}_fixed");
    }

    /**
     * Bu süre boyunca hiç başarılı olmazsa durmuş sayılır; tek aksama uyarı sebebi değildir.
     */
    public function allowedMinutes(): int
    {
        return match ($this) {
            self::Reports => 20,
            self::Employees => 45,
            self::Mail => 15,
            self::ExportQueue, self::Disk => 10,
            self::RecentReports, self::ExportPrune => 26 * 60,
        };
    }

    /**
     * Gecede bir çalışan iş aynı gün yeniden denenmez; ilk hatada haber verilir.
     */
    public function runsNightly(): bool
    {
        return in_array($this, [self::RecentReports, self::ExportPrune], true);
    }

    public function readsFromPdks(): bool
    {
        return in_array($this, [self::Reports, self::Employees, self::RecentReports], true);
    }
}
