<?php

namespace App\Filament\Exports;

use App\Filament\Exports\Concerns\HasExcelStyle;
use App\Filament\Exports\Concerns\HasReadyNotification;
use App\Models\Staff;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;

class StaffExporter extends Exporter
{
    use HasExcelStyle;
    use HasReadyNotification;

    protected static ?string $model = Staff::class;

    public static function getColumns(): array
    {
        $isSuperAdmin = auth()->user()->hasRole('super_admin');
        $canViewTcNo = auth()->user()->can('view_tc_no');
        $canViewAllStaff = auth()->user()->can('view_all_staff');

        $columns = [];

        if ($isSuperAdmin || $canViewTcNo) {
            $columns[] = ExportColumn::make('employee.tc_no')
                ->label(__('ui.tc_no'));
        }

        $columns = array_merge($columns, [
            ExportColumn::make('employee.emp_code')
                ->label(__('ui.emp_code')),
            ExportColumn::make('employee.full_name')
                ->label(__('ui.full_name')),
            ExportColumn::make('employee.latestReport.department_name')
                ->label(__('ui.department')),
            ExportColumn::make('employee.latestReport.position_name')
                ->label(__('ui.position')),
        ]);

        if ($isSuperAdmin || $canViewAllStaff) {
            $columns[] = ExportColumn::make('manager.user.name')
                ->label(__('ui.manager'));
        }

        return $columns;
    }
}
