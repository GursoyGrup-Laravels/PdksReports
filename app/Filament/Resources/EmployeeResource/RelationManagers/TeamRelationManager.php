<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Filament\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\Scopes\AuthorizedEmployeeScope;
use App\Models\Scopes\TurkishSearch;
use App\Models\Staff;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Kişi amirse bağlı çalışanları; yalnızca kullanıcının görebildiği personel listelenir.
 */
class TeamRelationManager extends RelationManager
{
    protected static string $relationship = 'team';

    protected static ?string $icon = 'heroicon-o-user-group';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('ui.team_members');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return parent::canViewForRecord($ownerRecord, $pageClass) && $ownerRecord->manager()->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('ui.team_members'))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->whereIn('staff.employee_id', AuthorizedEmployeeScope::apply(Employee::query(), auth()->user())->select('employees.id'))
                ->with('employee.department'))
            ->defaultSort('staff.created_at', 'desc')
            ->paginated([10, 25, 50])
            ->recordUrl(fn (Staff $record): ?string => EmployeeResource::canView($record->employee)
                ? EmployeeResource::getUrl('view', ['record' => $record->employee])
                : null)
            ->columns([
                Tables\Columns\TextColumn::make('employee.emp_code')
                    ->label(__('ui.emp_code'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('employee.full_name')
                    ->label(__('ui.staff'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable(query: TurkishSearch::in('employee.first_name', 'employee.last_name')),
                Tables\Columns\TextColumn::make('employee.department.display_name')
                    ->label(__('ui.department'))
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('employee.status')
                    ->label(__('ui.status'))
                    ->badge(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('ui.assigned_at'))
                    ->dateTime(),
            ]);
    }
}
