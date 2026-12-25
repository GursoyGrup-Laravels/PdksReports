<?php

namespace App\Filament\Resources;

use App\Enums\ManagerStatusEnum;
use App\Filament\Resources\ManagerResource\RelationManagers\StaffsRelationManager;
use App\Filament\Resources\StaffResource\Pages;
use App\Filament\Resources\StaffResource\RelationManagers;
use App\Models\Manager;
use App\Models\Scopes\AuthorizedStaffScope;
use App\Models\Staff;
use App\Models\Scopes\TurkishSearch;
use App\Models\Scopes\UserAccess;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class StaffResource extends Resource
{
    protected static ?string $model = Staff::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    //protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('ui.my_staff');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ui.my_staffs');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('ui.report_management');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! UserAccess::listsStaffByDepartment(auth()->user());
    }

    public static function getEloquentQuery(): Builder
    {
        return AuthorizedStaffScope::apply(parent::getEloquentQuery(), auth()->user());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = AuthorizedStaffScope::apply(Staff::query(), auth()->user())
            ->whereHas('employee', fn (Builder $query) => $query->where('status', ManagerStatusEnum::ACTIVE))
            ->distinct()
            ->count('employee_id');

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('ui.staff_badge_tooltip');
    }

//    public static function getNavigationBadge(): ?string
//    {
//        $hasPermission = auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_staff');
//
//        if ($hasPermission) {
//            $count = Staff::count();
//            return $count > 0 ? (string)$count : null;
//        } else {
//            $manager = \App\Models\Manager::where('employee_id', auth()->user()->employee_id)->first();
//            if (! $manager) {
//                return null;
//            } else {
//                $employeeIds = Staff::where('manager_id', $manager->id)->pluck('employee_id');
//                $count = \App\Models\Employee::whereIn('id', $employeeIds)
//                    ->where('status', \App\Enums\ManagerStatusEnum::ACTIVE)
//                    ->count();
//                return $count > 0 ? (string)$count : null;
//            }
//        }
//    }

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                //
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll(fn (): ?string => \App\Filament\Actions\ExportGuard::pollingInterval())
            ->defaultSort('updated_at', 'desc')
            ->paginated([5, 10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('manager.user.name')
                    ->visible(fn () => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_managers'))
                    ->label(__('ui.manager'))
                    ->searchable(query: TurkishSearch::in('manager.user.name'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('employee.full_name')
                    ->label(__('ui.staff'))
                    ->weight(FontWeight::SemiBold)
                    ->sortable(query: fn ($query, $direction) =>
                        $query->orderBy(
                            \App\Models\Employee::selectRaw("CONCAT(first_name, ' ', last_name)")
                                ->whereColumn('employees.id', 'staff.employee_id'),
                            $direction
                        )
                    )
                    ->searchable(query: TurkishSearch::in('employee.first_name', 'employee.last_name')),
                Tables\Columns\TextColumn::make('employee.status')
                    ->label(__('ui.status'))
                    ->badge(),
                Tables\Columns\TextColumn::make('employee.emp_code')
                    ->label(__('ui.emp_code'))
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('employee.tc_no')
                    ->visible(fn () => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no'))
                    ->label(__('ui.tc_no'))
                    ->formatStateUsing(fn (?string $state) => \App\Models\Employee::revealableTcNo($state))
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employee.latestReport.department_name')
                    ->label(__('ui.department'))
                    ->searchable(query: TurkishSearch::in('employee.latestReport.department_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employee.latestReport.position_name')
                    ->label(__('ui.position'))
                    ->searchable(query: TurkishSearch::in('employee.latestReport.position_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('createdBy.name')
                    ->visible(fn () => auth()->user()->hasRole('super_admin'))
                    ->label(__('ui.created_by'))
                    ->searchable(query: TurkishSearch::in('createdBy.name'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('ui.created_at'))
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('updatedBy.name')
                    ->label(__('ui.updated_by'))
                    ->searchable(query: TurkishSearch::in('updatedBy.name'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('ui.updated_at'))
                    ->getStateUsing(fn ($record) => $record->updated_by ? $record->updated_at : null)
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('manager_id')
                    ->visible(fn () => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_managers'))
                    ->label(__('ui.manager'))
                    ->preload()
                    ->searchable()
                    ->options(function () {
                        $managers = \App\Models\Manager::with('user')
                            ->whereHas('staffs')
                            ->get();
                        return $managers->pluck('user.name', 'id')->filter()->toArray();
                    }),
                Tables\Filters\SelectFilter::make('employee.status')
                    ->label(__('ui.status'))
                    ->options(ManagerStatusEnum::class)
                    ->default(\App\Enums\ManagerStatusEnum::ACTIVE->value)
                    ->query(fn (Builder $query, $state) =>
                        $state ? $query->whereHas('employee', fn ($q) => $q->where('status', $state)) : $query
                    ),
            ])
            ->headerActions([
                \App\Filament\Actions\ExportGuard::apply(Tables\Actions\ExportAction::make()
                    ->formats([\Filament\Actions\Exports\Enums\ExportFormat::Xlsx])
                    ->exporter(\App\Filament\Exports\StaffExporter::class)
                    ->label(__('ui.export'))
                    ->modalHeading(__('ui.export_staff_reports'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn () => auth()->user()->hasRole('super_admin') || auth()->user()->can('export_staff'))),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
//                    Tables\Actions\EditAction::make(),
//                    Tables\Actions\DeleteAction::make(),
                ])
            ])
            ->bulkActions([
                //
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ReportsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaff::route('/'),
            'create' => Pages\CreateStaff::route('/create'),
            'edit' => Pages\EditStaff::route('/{record}/edit'),
            'view' => Pages\ViewStaff::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }
}
