<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Enums\PanelAccessEnum;
use App\Filament\Actions\AssignManagersAction;
use App\Filament\Resources\DepartmentStaffResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\ReportResource;
use App\Filament\Resources\UserResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeCardSummary;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    public function getHeading(): string
    {
        return $this->getRecord()->full_name;
    }

    public function getSubheading(): ?string
    {
        $record = $this->getRecord();

        return implode(' · ', array_filter([$record->department?->display_name, $record->latestReport?->position_name])) ?: null;
    }

    protected function getHeaderActions(): array
    {
        return [
            AssignManagersAction::apply(Actions\Action::make('assignManagers'))
                ->after(function (): void {
                    $this->getRecord()->unsetRelation('staffs');
                    $this->dispatch('managers-assigned');
                }),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->columns(1)
            ->schema([
                Infolists\Components\Section::make()
                    ->columns(['default' => 2, 'lg' => 5])
                    ->schema([
                        Infolists\Components\TextEntry::make('emp_code')
                            ->label(__('ui.emp_code'))
                            ->copyable()
                            ->copyMessage(__('ui.copied_to_clipboard'))
                            ->placeholder('-'),
                        Infolists\Components\TextEntry::make('status')
                            ->label(__('ui.status'))
                            ->badge(),
                        Infolists\Components\TextEntry::make('managers')
                            ->label(__('ui.managers_of_staff'))
                            ->state(fn (Employee $record): array => DepartmentStaffResource::managerNames($record))
                            ->badge()
                            ->color(fn (string $state): string => $state === __('ui.manager_outside_scope') ? 'gray' : 'primary')
                            ->placeholder(__('ui.no_manager')),
                        Infolists\Components\TextEntry::make('tc_no')
                            ->visible(fn (): bool => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no'))
                            ->label(__('ui.tc_no'))
                            ->formatStateUsing(fn (?string $state) => Employee::revealableTcNo($state))
                            ->placeholder('-'),
                        Infolists\Components\TextEntry::make('panel_user')
                            ->visible(fn (): bool => UserResource::canViewAny())
                            ->label(__('ui.panel_user'))
                            ->state(fn (Employee $record): ?PanelAccessEnum => $this->panelUser($record)?->panelAccess())
                            ->helperText(fn (Employee $record): ?string => $this->panelUser($record)?->panelAccessReason())
                            ->badge()
                            ->url(function (Employee $record): ?string {
                                $user = $this->panelUser($record);

                                return $user && UserResource::canView($user) ? UserResource::getUrl('view', ['record' => $user]) : null;
                            })
                            ->placeholder(__('ui.no_panel_user')),
                    ]),
                Infolists\Components\ViewEntry::make('card_summary')
                    ->hiddenLabel()
                    ->visible(fn (): bool => ReportResource::canViewAny())
                    ->state(fn (Employee $record): array => EmployeeCardSummary::for($record, auth()->user()))
                    ->view('filament.infolists.employee-card-summary'),
            ]);
    }

    /**
     * Yalnızca Kullanıcılar ekranında da görülebilen hesap gösterilir.
     */
    private function panelUser(Employee $employee): ?User
    {
        return once(fn (): ?User => UserResource::getEloquentQuery()->where('employee_id', $employee->id)->first());
    }
}
