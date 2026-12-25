<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Report;
use App\Models\Scopes\AuthorizedReportScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Personel sayfasının kart özeti; yalnızca kullanıcının görebildiği günler hesaba katılır.
 */
class EmployeeCardSummary
{
    public const DAYS = 30;

    private const CHART_DAYS = 14;

    /**
     * @return array{daysRead: int, average: ?string, last: ?CarbonImmutable, today: ?string, chart: Collection<int, array{date: CarbonImmutable, minutes: int, label: string, height: float}>}
     */
    public static function for(Employee $employee, User $user): array
    {
        $visible = AuthorizedReportScope::apply(Report::query(), $user)->where('reports.employee_id', $employee->id);
        $start = CarbonImmutable::today()->subDays(self::DAYS - 1);

        $rows = (clone $visible)
            ->where('date', '>=', $start)
            ->where('date', '<', today()->addDay())
            ->toBase()
            ->get(['date', 'first_reading', 'last_reading', 'working_time'])
            ->keyBy(fn (object $row): string => CarbonImmutable::parse($row->date)->toDateString());

        $minutes = $rows->map(fn (object $row): int => static::toMinutes($row->working_time));
        $worked = $minutes->except(today()->toDateString())->filter();
        $last = (clone $visible)->whereNotNull('first_reading')->orderByDesc('date')->toBase()->first(['first_reading', 'last_reading']);
        $highest = max(1, (int) $minutes->max());
        $today = $rows->get(today()->toDateString());

        return [
            'daysRead' => $rows->whereNotNull('first_reading')->count(),
            'average' => $worked->isEmpty() ? null : static::label((int) round($worked->avg())),
            'last' => $last ? CarbonImmutable::parse($last->last_reading ?? $last->first_reading) : null,
            'today' => $today?->first_reading ? CarbonImmutable::parse($today->first_reading)->format('H:i') : null,
            'chart' => collect(range(self::CHART_DAYS - 1, 0))->map(function (int $daysAgo) use ($minutes, $highest): array {
                $date = CarbonImmutable::today()->subDays($daysAgo);
                $value = $minutes->get($date->toDateString(), 0);

                return ['date' => $date, 'minutes' => $value, 'label' => static::label($value), 'height' => round($value * 100 / $highest, 1)];
            }),
        ];
    }

    private static function toMinutes(?string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', (string) $time), 2, 0);

        return (int) $hours * 60 + (int) $minutes;
    }

    private static function label(int $minutes): string
    {
        return __('ui.hours_short', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    }
}
