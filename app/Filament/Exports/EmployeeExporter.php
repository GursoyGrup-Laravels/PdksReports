<?php

namespace App\Filament\Exports;

use App\Enums\ManagerStatusEnum;
use App\Filament\Exports\Concerns\HasExcelStyle;
use App\Filament\Exports\Concerns\HasReadyNotification;
use App\Models\Employee;
use App\Services\TcNoCheck;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;

class EmployeeExporter extends Exporter
{
    use HasExcelStyle;
    use HasReadyNotification;

    protected static ?string $model = Employee::class;

    public static function getColumns(): array
    {
        $columns = [
            ExportColumn::make('emp_code')
                ->label(__('ui.emp_code')),
            ExportColumn::make('full_name')
                ->label(__('ui.full_name')),
            ExportColumn::make('department.display_name')
                ->label(__('ui.department')),
            ExportColumn::make('latestReport.position_name')
                ->label(__('ui.position')),
            ExportColumn::make('status')
                ->label(__('ui.status'))
                ->formatStateUsing(fn (?ManagerStatusEnum $state): ?string => $state?->getLabel()),
            ExportColumn::make('tc_note')
                ->label(__('ui.tc_note'))
                ->state(fn (Employee $record): ?string => app(TcNoCheck::class)->describe($record, auth()->user())),
        ];

        return auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no')
            ? [ExportColumn::make('tc_no')->label(__('ui.tc_no')), ...$columns]
            : $columns;
    }
}
