<?php

namespace App\Filament\Resources\DepartmentStaffResource\Pages;

use App\Filament\Actions\AssignManagersAction;
use App\Filament\Resources\DepartmentStaffResource;
use App\Models\Employee;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewDepartmentStaff extends ViewRecord
{
    protected static string $resource = DepartmentStaffResource::class;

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
                ->after(fn () => $this->record = $this->resolveRecord($this->record->getKey())),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make(__('ui.staff_information'))
                    ->columns(4)
                    ->schema([
                        Infolists\Components\TextEntry::make('emp_code')
                            ->label(__('ui.emp_code'))
                            ->icon('heroicon-o-identification'),
                        Infolists\Components\TextEntry::make('tc_no')
                            ->visible(fn (): bool => auth()->user()->can('view_tc_no'))
                            ->label(__('ui.tc_no'))
                            ->formatStateUsing(fn (?string $state) => Employee::revealableTcNo($state))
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
                    ]),
            ]);
    }
}
