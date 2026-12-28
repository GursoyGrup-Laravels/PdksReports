<?php

namespace App\Filament\Widgets;

use App\Services\SystemHealth;
use Filament\Widgets\Widget;

/**
 * Otomatik işlerin durumu; mail ulaşmasa da sorun buradan görülür.
 */
class SystemStatus extends Widget
{
    protected static string $view = 'filament.widgets.system-status';

    protected static ?int $sort = 40;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return auth()->user()->hasRole('super_admin') || auth()->user()->can(SystemHealth::PERMISSION);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $statuses = rescue(fn () => SystemHealth::statuses(), collect());

        return ['statuses' => $statuses, 'broken' => $statuses->where('broken', true),
            'checkedAt' => rescue(fn () => SystemHealth::lastCheckedAt()),
            'recipients' => rescue(fn () => SystemHealth::recipients()->sortBy('name')->values(), collect()),
        ];
    }
}
