<?php

namespace App\Filament\Resources;

use App\Enums\ManagerStatusEnum;
use App\Enums\ManagerTypeEnum;
use App\Filament\Actions\AssignManagersAction;
use App\Filament\Actions\ExportGuard;
use App\Filament\Exports\DepartmentStaffExporter;
use App\Filament\Resources\DepartmentStaffResource\Pages;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Scopes\AuthorizedEmployeeScope;
use App\Models\Scopes\AuthorizedManagerScope;
use App\Models\Scopes\TurkishSearch;
use App\Models\Scopes\UserAccess;
use App\Models\Staff;
use App\Models\User;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * İK'nın "Çalışanlarım" ekranı: yetkili olduğu departmanların tüm personeli. Amirlerin ekranı StaffResource'tur.
 */
class DepartmentStaffResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static ?string $slug = 'department-staff';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 1;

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

    public static function getNavigationBadge(): ?string
    {
        $count = UserAccess::selectableEmployees(auth()->user())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('ui.staff_badge_tooltip');
    }

    public static function getEloquentQuery(): Builder
    {
        return static::withManagers(AuthorizedEmployeeScope::apply(parent::getEloquentQuery(), auth()->user()), auth()->user());
    }

    /**
     * Amir atamalarını, kullanıcının o amiri görüp göremeyeceği bilgisiyle birlikte yükler.
     */
    public static function withManagers(Builder $query, User $user): Builder
    {
        return $query->with(['department', 'latestReport', ...static::visibleManagerRelations($user)]);
    }

    /**
     * @return array<string, \Closure>
     */
    private static function visibleManagerRelations(User $user): array
    {
        return [
            'staffs' => fn ($query) => $query
                ->whereHas('manager', fn (Builder $query) => $query->where('type', ManagerTypeEnum::MANAGER))
                ->with('manager.employee')
                ->withExists(['manager as is_manager_visible' => fn (Builder $query) => AuthorizedManagerScope::apply($query, $user)]),
        ];
    }

    /**
     * @return list<string>
     */
    public static function managerNames(Employee $employee): array
    {
        // Livewire kaydı yeniden yüklediğinde görünürlük bilgisi kaybolur; eksikse baştan sorulur
        if (! $employee->relationLoaded('staffs') || $employee->staffs->contains(fn (Staff $staff): bool => ! array_key_exists('is_manager_visible', $staff->getAttributes()))) {
            $employee->load(static::visibleManagerRelations(auth()->user()));
        }

        return $employee->staffs
            ->map(fn (Staff $staff): string => $staff->is_manager_visible
                ? $staff->manager->employee?->full_name ?? '-'
                : __('ui.manager_outside_scope'))
            ->unique()
            ->values()
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll(fn (): ?string => ExportGuard::pollingInterval())
            ->defaultSort('first_name')
            ->paginated([5, 10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('emp_code')
                    ->label(__('ui.emp_code'))
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('tc_no')
                    ->visible(fn (): bool => auth()->user()->can('view_tc_no'))
                    ->label(__('ui.tc_no'))
                    ->formatStateUsing(fn (?string $state) => Employee::revealableTcNo($state))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('full_name')
                    ->label(__('ui.staff'))
                    ->weight(FontWeight::SemiBold)
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('first_name', $direction)->orderBy('last_name', $direction))
                    ->searchable(query: TurkishSearch::in('first_name', 'last_name')),
                Tables\Columns\TextColumn::make('department.display_name')
                    ->label(__('ui.department'))
                    ->searchable(query: TurkishSearch::in('department.name'))
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('latestReport.position_name')
                    ->label(__('ui.position'))
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('managers')
                    ->label(__('ui.managers_of_staff'))
                    ->state(fn (Employee $record): array => static::managerNames($record))
                    ->badge()
                    ->color(fn (string $state): string => $state === __('ui.manager_outside_scope') ? 'gray' : 'primary')
                    ->placeholder(__('ui.no_manager')),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('ui.status'))
                    ->badge()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('ui.status'))
                    ->options(ManagerStatusEnum::class)
                    ->default(ManagerStatusEnum::ACTIVE->value),
                Tables\Filters\SelectFilter::make('department_id')
                    ->label(__('ui.department'))
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => Department::query()
                        ->whereIn('id', AuthorizedEmployeeScope::apply(Employee::query(), auth()->user())->select('employees.department_id'))
                        ->orderBy('name')
                        ->get()
                        ->pluck('display_name', 'id')
                        ->all()),
                Tables\Filters\SelectFilter::make('manager')
                    ->label(__('ui.manager'))
                    ->searchable()
                    ->options(fn (): array => static::visibleManagers()
                        ->with('employee')
                        ->get()
                        ->mapWithKeys(fn (Manager $manager): array => [$manager->id => $manager->employee?->full_name ?? '-'])
                        ->sort()
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $managerId): Builder => $query->whereHas('staffs', fn (Builder $query) => $query
                            ->whereIn('manager_id', static::visibleManagers()->whereKey($managerId)->select('id'))),
                    )),
                Tables\Filters\TernaryFilter::make('has_manager')
                    ->label(__('ui.has_manager'))
                    ->trueLabel(__('ui.with_manager'))
                    ->falseLabel(__('ui.without_manager'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('staffs.manager', fn (Builder $query) => $query->where('type', ManagerTypeEnum::MANAGER)),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave('staffs.manager', fn (Builder $query) => $query->where('type', ManagerTypeEnum::MANAGER)),
                    ),
            ])
            ->headerActions([
                ExportGuard::apply(Tables\Actions\ExportAction::make()
                    ->formats([ExportFormat::Xlsx])
                    ->exporter(DepartmentStaffExporter::class)
                    ->label(__('ui.export'))
                    ->modalHeading(__('ui.export_staff_reports'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (): bool => auth()->user()->can('export_staff'))),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
                    AssignManagersAction::apply(Tables\Actions\Action::make('assignManagers')),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ...EmployeeResource::getRelations(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDepartmentStaff::route('/'),
            'view' => Pages\ViewDepartmentStaff::route('/{record}'),
        ];
    }

    public static function canViewAny(): bool
    {
        return UserAccess::listsStaffByDepartment(auth()->user()) && auth()->user()->can('view_any_staff');
    }

    /**
     * Her satırda birkaç kez çağrıldığı için sorgu yapmaz: kayıtlar getEloquentQuery() ile yetkiden geçmiş gelir,
     * ekranın İK'ya özel olduğunu sayfalar denetler.
     */
    public static function canView(Model $record): bool
    {
        return auth()->user()->can('view_staff');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    private static function visibleManagers(): Builder
    {
        return AuthorizedManagerScope::apply(Manager::query(), auth()->user())->where('type', ManagerTypeEnum::MANAGER);
    }
}
