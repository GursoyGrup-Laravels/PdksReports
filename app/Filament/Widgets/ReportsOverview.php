<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ReportResource;
use App\Models\Scopes\AuthorizedReportScope;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ReportsOverview extends BaseWidget
{
    protected function getHeading(): ?string
    {
        return __('ui.cart_reading_reports');
    }

    protected function getStats(): array
    {
        $counts = AuthorizedReportScope::todayCounts(auth()->user());
        $percent = $counts['expected'] > 0 ? round($counts['checked'] * 100 / $counts['expected']) : 0;

        $url = fn (?string $tab = null): ?string => ReportResource::canViewAny()
            ? ReportResource::getUrl('index', array_filter(['activeTab' => $tab]))
            : null;

        return [
            Stat::make(__('ui.expected_today'), $counts['expected'])
                ->icon('heroicon-o-user-group')
                ->url($url())
                ->description(__('ui.active_employees'))
                ->descriptionColor('primary'),

            Stat::make(__('ui.checked'), $counts['checked'])
                ->icon('heroicon-o-finger-print')
                ->url($url('checked'))
                ->description(__('ui.checked_percent', ['percent' => $percent]))
                ->descriptionColor('success'),

            Stat::make(__('ui.not_checked'), $counts['not_checked'])
                ->icon('heroicon-o-no-symbol')
                ->url($url('not_checked'))
                ->description(__('ui.not_checked_hint'))
                ->descriptionColor('warning'),
        ];
    }
}
