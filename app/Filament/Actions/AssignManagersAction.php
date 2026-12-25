<?php

namespace App\Filament\Actions;

use App\Enums\ManagerStatusEnum;
use App\Models\Employee;
use App\Services\StaffAssignmentService;
use Closure;
use Filament\Actions\MountableAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;

/**
 * Personelin amirlerini seçme penceresi; hem tablo satırında hem kişi sayfasında kullanılır.
 */
class AssignManagersAction
{
    /**
     * @template T of MountableAction
     *
     * @param  T  $action
     * @return T
     */
    public static function apply(MountableAction $action): MountableAction
    {
        return $action
            ->label(__('ui.assign_manager'))
            ->icon('heroicon-o-user-plus')
            ->modalHeading(fn (Employee $record): string => $record->full_name)
            ->modalDescription(__('ui.assign_manager_hint'))
            ->modalWidth('lg')
            ->visible(fn (Employee $record): bool => $record->status === ManagerStatusEnum::ACTIVE
                && (auth()->user()->can('create_staff') || auth()->user()->can('delete_staff')))
            ->fillForm(fn (Employee $record): array => [
                'manager_ids' => app(StaffAssignmentService::class)->assignedIds($record, auth()->user()),
            ])
            ->form([
                Select::make('manager_ids')
                    ->label(__('ui.managers_of_staff'))
                    ->placeholder(__('ui.no_manager'))
                    ->multiple()
                    ->searchable()
                    ->options(fn (Employee $record): array => app(StaffAssignmentService::class)->options($record, auth()->user()))
                    ->rule(fn (Employee $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $current = app(StaffAssignmentService::class)->assignedIds($record, auth()->user());
                        $selected = array_map('intval', $value ?? []);

                        if (array_diff($current, $selected) !== [] && ! auth()->user()->can('delete_staff')) {
                            $fail(__('ui.manager_removal_not_allowed'));
                        }

                        if (array_diff($selected, $current) !== [] && ! auth()->user()->can('create_staff')) {
                            $fail(__('ui.manager_adding_not_allowed'));
                        }
                    }),
            ])
            ->action(function (Employee $record, array $data): void {
                app(StaffAssignmentService::class)->sync($record, $data['manager_ids'] ?? [], auth()->user());

                Notification::make()->title(__('ui.manager_assignment_saved'))->success()->send();
            });
    }
}
