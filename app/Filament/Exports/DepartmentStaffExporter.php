<?php

namespace App\Filament\Exports;

use App\Filament\Exports\Concerns\HasExcelStyle;
use App\Filament\Exports\Concerns\HasReadyNotification;
use App\Filament\Resources\DepartmentStaffResource;
use App\Models\Employee;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;

class DepartmentStaffExporter extends Exporter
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
            ExportColumn::make('managers')
                ->label(__('ui.managers_of_staff'))
                ->state(fn (Employee $record): string => implode(', ', DepartmentStaffResource::managerNames($record))),
        ];

        return auth()->user()->can('view_tc_no')
            ? [ExportColumn::make('tc_no')->label(__('ui.tc_no')), ...$columns]
            : $columns;
    }
}
