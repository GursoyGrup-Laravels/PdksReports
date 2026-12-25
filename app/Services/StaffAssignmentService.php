<?php

namespace App\Services;

use App\Enums\BooleanStatusEnum;
use App\Enums\ManagerStatusEnum;
use App\Enums\ManagerTypeEnum;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Scopes\AuthorizedManagerScope;
use App\Models\Scopes\UserAccess;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class StaffAssignmentService
{
    /**
     * Kullanıcının bu kişi için seçebileceği amirler; pasif amir yalnızca zaten atanmışsa listede kalır.
     *
     * @return array<int, string>
     */
    public function options(Employee $employee, User $user): array
    {
        return $this->visibleManagers($user)
            ->where('employee_id', '!=', $employee->id)
            ->where(fn (Builder $query) => $query
                ->where('status', ManagerStatusEnum::ACTIVE)
                ->orWhereIn('id', $this->assignedIds($employee, $user)))
            ->with('employee')
            ->get()
            ->mapWithKeys(fn (Manager $manager): array => [$manager->id => $manager->employee?->full_name ?? '-'])
            ->sort()
            ->all();
    }

    /**
     * Kişinin, kullanıcının görebildiği amirleri.
     *
     * @return list<int>
     */
    public function assignedIds(Employee $employee, User $user): array
    {
        return $this->visibleManagers($user)
            ->whereIn('id', Staff::where('employee_id', $employee->id)->select('manager_id'))
            ->pluck('id')
            ->all();
    }

    /**
     * Seçimi kaydeder. Kullanıcının göremediği amirlerin ataması hiçbir zaman değişmez.
     *
     * @param  array<int|string>  $managerIds
     */
    public function sync(Employee $employee, array $managerIds, User $user): void
    {
        abort_unless(UserAccess::selectableEmployees($user)->whereKey($employee->id)->exists(), 403);

        DB::transaction(function () use ($employee, $managerIds, $user): void {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            $selected = array_map('intval', $managerIds);
            $current = $this->assignedIds($employee, $user);
            $added = array_diff($selected, $current);
            $removed = array_diff($current, $selected);

            abort_if(array_diff($added, array_keys($this->options($employee, $user))) !== [], 403);
            abort_if($added !== [] && ! $user->can('create_staff'), 403);
            abort_if($removed !== [] && ! $user->can('delete_staff'), 403);

            Staff::where('employee_id', $employee->id)
                ->whereIn('manager_id', $removed)
                ->update(['deleted_by' => $user->id, 'deleted_at' => now()]);

            foreach ($added as $managerId) {
                Staff::create(['manager_id' => $managerId, 'employee_id' => $employee->id, 'created_by' => $user->id]);
            }

            $employee->update(['is_staff' => $employee->staffs()->exists() ? BooleanStatusEnum::YES : BooleanStatusEnum::NO]);
        });
    }

    private function visibleManagers(User $user): Builder
    {
        return AuthorizedManagerScope::apply(Manager::query(), $user)->where('type', ManagerTypeEnum::MANAGER);
    }
}
