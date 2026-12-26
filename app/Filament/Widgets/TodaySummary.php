<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ReportResource;
use App\Models\Report;
use App\Models\Scopes\AuthorizedReportScope;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * Panelin asıl konusu olduğu için Genel Bakış'ta her zaman en üsttedir; yalnızca kullanıcının görebildiği kişiler sayılır.
 */
class TodaySummary extends Widget
{
    protected static string $view = 'filament.widgets.today-summary';

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $counts = AuthorizedReportScope::todayCounts(auth()->user());

        return [
            'counts' => $counts,
            'percent' => $counts['expected'] > 0 ? (int) round($counts['checked'] * 100 / $counts['expected']) : 0,
            'updatedAt' => $this->lastUpdate(),
            'checkedUrl' => ReportResource::todayUrl('checked'),
            'notCheckedUrl' => ReportResource::todayUrl('not_checked'),
        ];
    }

    /**
     * Verinin ne kadar güncel olduğunu gösterir; kişi bilgisi içermediği için herkese aynıdır.
     */
    private function lastUpdate(): ?CarbonImmutable
    {
        $time = Report::query()->where('date', '>=', today())->where('date', '<', today()->addDay())->max('updated_at');

        return $time ? CarbonImmutable::parse($time) : null;
    }
}
