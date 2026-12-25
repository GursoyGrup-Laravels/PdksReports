<?php

namespace App\Filament\Exports;

use App\Filament\Exports\Concerns\HasExcelStyle;
use App\Filament\Exports\Concerns\HasReadyNotification;
use App\Models\Report;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;

class ReportExporter extends Exporter
{
    use HasExcelStyle;
    use HasReadyNotification;

    protected static ?string $model = Report::class;

    public static function modifyQuery(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->with('employee');
    }

    public static function getColumns(): array
    {
        $isSuperAdmin = auth()->user()->hasRole('super_admin');
        $canViewTcNo = auth()->user()->can('view_tc_no');

        $columns = [];

        // TC No sütunu sadece süper admin veya ilgili izne sahip kullanıcılar için gösterilir
        // ve dizinin başına eklenir
        if ($isSuperAdmin || $canViewTcNo) {
            $columns[] = ExportColumn::make('employee.tc_no')
                ->label(__('ui.tc_no'));
        }

        // Diğer sütunlar
        $columns = array_merge($columns, [
            ExportColumn::make('emp_code')
                ->label(__('ui.emp_code')),
            ExportColumn::make('full_name')
                ->label(__('ui.full_name')),
            ExportColumn::make('department_name')
                ->label(__('ui.department')),
            ExportColumn::make('position_name')
                ->label(__('ui.position')),
            ExportColumn::make('date')
                ->label(__('ui.date'))
                ->formatStateUsing(fn ($state) => date('d.m.Y', strtotime($state))),
            ExportColumn::make('day')
                ->label(__('ui.day'))
                ->formatStateUsing(fn ($state, $record) => \Carbon\Carbon::parse($record->date)->translatedFormat('l')),
            ExportColumn::make('first_reading')
                ->label(__('ui.first_reading'))
                ->formatStateUsing(fn ($state) => $state ? date('H:i', strtotime($state)) : ''),
            ExportColumn::make('last_reading')
                ->label(__('ui.last_reading'))
                ->formatStateUsing(fn ($state) => $state ? date('H:i', strtotime($state)) : ''),
            ExportColumn::make('working_time')
                ->label(__('ui.working_time'))
                ->formatStateUsing(fn ($state) => $state ? date('H:i', strtotime($state)) : ''),
            ExportColumn::make('status')
                ->label(__('ui.status'))
                ->formatStateUsing(fn ($state): ?string => $state instanceof \App\Enums\ManagerStatusEnum
                    ? $state->getLabel()
                    : (string) $state
                ),
        ]);

        return $columns;
    }
}
