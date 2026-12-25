<?php

namespace App\Models\Scopes;

use App\Enums\ManagerStatusEnum;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class AuthorizedReportScope
{
    public static function apply(Builder $query, User $user): Builder
    {
        if (static::seesEveryone($user)) {
            return $query;
        }

        [$employeeIds, $departmentIds] = once(fn () => [static::resolveEmployeeIds($user), UserAccess::departmentIds($user)]);

        return $query->where(fn (Builder $query) => $query
            ->whereIn('reports.employee_id', $employeeIds)
            ->orWhereIn('reports.department_id', $departmentIds));
    }

    public static function seesEveryone(User $user): bool
    {
        return $user->hasRole('super_admin') || $user->can('view_all_reports');
    }

    /**
     * Filtredeki departman adları. Tüm tabloyu tarayan sorgu yalnızca herkesi görenler için ve ortak
     * olarak saklanır; kısıtlı kullanıcının listesi her zaman kendi yetkisinden hesaplanır.
     *
     * @return array<string, string>
     */
    public static function departmentNames(User $user): array
    {
        $names = fn (): array => static::apply(Report::query(), $user)
            ->whereNotNull('department_name')
            ->distinct()
            ->orderBy('department_name')
            ->pluck('department_name', 'department_name')
            ->toArray();

        return static::seesEveryone($user)
            ? Cache::remember('report_department_names', now()->addMinutes(10), $names)
            : $names();
    }

    /**
     * Kullanıcının görebildiği aktif personelin bugünkü sayıları.
     *
     * @return array{expected: int, checked: int, not_checked: int}
     */
    public static function todayCounts(User $user): array
    {
        return once(function () use ($user): array {
            $counts = static::apply(Report::query(), $user)
                ->where('date', '>=', today())
                ->where('date', '<', today()->addDay())
                ->where('status', ManagerStatusEnum::ACTIVE)
                ->toBase()
                ->selectRaw('COUNT(*) as expected, COUNT(first_reading) as checked')
                ->first();

            return [
                'expected' => (int) $counts->expected,
                'checked' => (int) $counts->checked,
                'not_checked' => $counts->expected - $counts->checked,
            ];
        });
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    private static function resolveEmployeeIds(User $user): \Illuminate\Support\Collection
    {
        $employeeIds = collect();

        if ($user->employee) {
            $employeeIds->push($user->employee->id);
        }

        $employeeIds = $employeeIds->merge(UserAccess::staffIds($user))->unique()->values();

        return $employeeIds;
    }
}
