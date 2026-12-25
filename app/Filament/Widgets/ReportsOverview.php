<?php

namespace App\Filament\Widgets;

use App\Enums\ManagerStatusEnum;
use App\Filament\Resources\ReportResource;
use App\Models\Report;
use App\Models\Scopes\AuthorizedReportScope;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Genel Bakış özeti. Kişi verisi içeren her sorgu visibleReports() üzerinden geçmelidir.
 */
class ReportsOverview extends Widget
{
    private const TREND_DAYS = 14;

    private const NOT_READ_LIMIT = 5;

    public const DEPARTMENT_LIMIT = 8;

    protected static string $view = 'filament.widgets.reports-overview';

    protected static ?int $sort = 100;

    protected int|string|array $columnSpan = 'full';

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
            'trend' => $this->trend(),
            'notRead' => $this->today()->whereNull('first_reading')->orderBy('full_name')->limit(self::NOT_READ_LIMIT)->get(['id', 'full_name', 'department_name', 'position_name']),
            'departments' => $this->departments(),
            'checkedUrl' => $this->listUrl('checked'),
            'notCheckedUrl' => $this->listUrl('not_checked'),
        ];
    }

    private function visibleReports(): Builder
    {
        return AuthorizedReportScope::apply(Report::query(), auth()->user())->where('status', ManagerStatusEnum::ACTIVE);
    }

    private function today(): Builder
    {
        return $this->visibleReports()->where('date', '>=', today())->where('date', '<', today()->addDay());
    }

    /**
     * Bugünden önceki günlerde kart okutan kişi sayısı; kayıt olmayan gün sıfırdır.
     *
     * @return Collection<int, array{date: CarbonImmutable, total: int, height: float}>
     */
    private function trend(): Collection
    {
        $start = CarbonImmutable::today()->subDays(self::TREND_DAYS);

        $totals = $this->visibleReports()
            ->where('date', '>=', $start)
            ->where('date', '<', today())
            ->whereNotNull('first_reading')
            ->toBase()
            ->selectRaw('DATE(date) as day, COUNT(*) as total')
            ->groupByRaw('DATE(date)')
            ->pluck('total', 'day');

        $highest = max(1, (int) $totals->max());

        return collect(range(0, self::TREND_DAYS - 1))->map(function (int $offset) use ($start, $totals, $highest): array {
            $date = $start->addDays($offset);
            $total = (int) ($totals[$date->toDateString()] ?? 0);

            return ['date' => $date, 'total' => $total, 'height' => round($total * 100 / $highest, 1)];
        });
    }

    /**
     * Yalnızca kullanıcının görebildiği kişiler sayılır, bölümün tamamı değil.
     *
     * @return Collection<int, object{name: ?string, expected: int, checked: int}>
     */
    private function departments(): Collection
    {
        return $this->today()
            ->toBase()
            ->selectRaw('department_name as name, COUNT(*) as expected, COUNT(first_reading) as checked')
            ->groupBy('department_name')
            ->orderByDesc('expected')
            ->orderBy('department_name')
            ->get();
    }

    /**
     * Verinin ne kadar güncel olduğunu gösterir; kişi bilgisi içermediği için herkese aynıdır.
     */
    private function lastUpdate(): ?CarbonImmutable
    {
        $time = Report::query()->where('date', '>=', today())->where('date', '<', today()->addDay())->max('updated_at');

        return $time ? CarbonImmutable::parse($time) : null;
    }

    private function listUrl(string $tab): ?string
    {
        return ReportResource::canViewAny() ? ReportResource::getUrl('index', ['activeTab' => $tab]) : null;
    }
}
