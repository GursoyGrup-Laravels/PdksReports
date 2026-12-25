<?php

namespace App\Filament\Resources;

use App\Enums\ActiveStatusEnum;
use App\Enums\ManagerStatusEnum;
use App\Enums\ManagerTypeEnum;
use App\Filament\Resources\ManagerResource\Pages;
use App\Filament\Resources\ManagerResource\RelationManagers;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Report;
use App\Models\Scopes\AuthorizedManagerScope;
use App\Models\Scopes\UserAccess;
use App\Models\User;
use App\Models\Scopes\TurkishSearch;
use Filament\Forms;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ManagerResource extends Resource
{
    protected static ?string $model = Manager::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    public static function getModelLabel(): string
    {
        return __('ui.authorized_person');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ui.authorized_persons');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('ui.panel_management');
    }

    public static function getEloquentQuery(): Builder
    {
        return AuthorizedManagerScope::apply(parent::getEloquentQuery(), auth()->user());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = AuthorizedManagerScope::apply(Manager::query(), auth()->user())
            ->where('status', ManagerStatusEnum::ACTIVE)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('ui.managers_badge_tooltip');
    }

//    public static function getNavigationBadge(): ?string
//    {
//        if (auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_managers')) {
//            return static::getModel()::count();
//        } else {
//            return static::getModel()::where('created_by', auth()->id())->count();
//        }
//    }

    protected static ?int $navigationSort = 200;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                \Filament\Forms\Components\Card::make()
                    ->schema([
                        Fieldset::make(__('ui.manager_information'))
                            ->columns(1)
                            ->schema([
                                Forms\Components\SpatieMediaLibraryFileUpload::make('images')
                                    ->hidden()
                                ->label(__('ui.images'))
                                ->helperText(__('ui.task_photo_helper_text'))
                                ->collection('manager_profile')
                                ->downloadable()
                                ->openable()
                                ->maxFiles(10)
                                ->image()
                                ->required()
                                ->validationMessages([
                                    'required' => __('ui.required'),
                                ])
                                ->columnSpanFull(),
                                Forms\Components\Select::make('employee_id')
                                    ->label(__('ui.manager'))
                                    ->searchable()
                                    ->preload()
//                                    ->options(function (callable $get, ?Manager $record = null) {
//                                        $existingUserIds = Manager::query()
//                                            ->when($record, function ($query) use ($record) {
//                                                return $query->where('id', '!=', $record->id);
//                                            })
//                                            ->pluck('employee_id')
//                                            ->toArray();
//
//                                        $query = \App\Models\User::query()
//                                            ->whereHas('employee', function ($q) {
//                                                $q->where('is_manager', false)
//                                                    ->where('status', ManagerStatusEnum::ACTIVE);
//                                            })
//                                            ->where('id', '!=', Auth::id());
//
//                                        if (!auth()->user()?->hasRole('super_admin') && !auth()->user()?->can('view_all_managers')) {
//                                            $query->where('created_by', auth()->id());
//                                        }
//
//                                        $users = $query->whereNotIn('employee_id', $existingUserIds)
//                                            ->orderBy('name')
//                                            ->get();
//
//                                        return $users->pluck('name', 'id')->toArray();
//                                    })
                                    ->options(function (callable $get, ?Manager $record = null) {

                                        $existingEmployeeIds = Manager::query()
                                            ->when($record, fn($q) => $q->where('id', '!=', $record->id))
                                            ->pluck('employee_id')
                                            ->toArray();

                                        $query = User::query()
                                            ->whereHas('employee', function ($q) {
                                                $q->where('is_manager', false)
                                                    ->where('status', ManagerStatusEnum::ACTIVE);
                                            })
                                            ->where('employee_id', '!=', auth()->user()?->employee_id);

                                        if (!auth()->user()?->hasRole('super_admin')
                                            && !auth()->user()?->can('view_all_managers')) {
                                            $query->where('created_by', auth()->id());
                                        }

                                        if (! UserAccess::hasFullEmployeeAccess(auth()->user())) {
                                            $query->whereIn('employee_id', UserAccess::selectableEmployees(auth()->user())->select('employees.id'));
                                        }

                                        $users = $query
                                            ->whereNotIn('employee_id', $existingEmployeeIds)
                                            ->orderBy('name')
                                            ->get();

                                        // ❗ Edit modunda mevcut employee her durumda listeye eklenmeli
                                        if ($record && $record->user) {
                                            $users->push($record->user);
                                        }

                                        // ❗ options key = employee_id olmalı
                                        return $users->mapWithKeys(fn($user) => [
                                            $user->employee_id => $user->name
                                        ])->toArray();
                                    })

                                    ->required()
                                    ->validationMessages([
                                        'required' => __('ui.required'),
                                        ]),
                                Forms\Components\Select::make('type')
                                    ->label(__('ui.type'))
                                    ->options(ManagerTypeEnum::class)
                                    ->default(ManagerTypeEnum::MANAGER->value)
                                    ->required()
                                    ->selectablePlaceholder(false)
                                    ->live()
                                    ->visible(fn () => auth()->user()->hasRole('super_admin')),
                                Forms\Components\CheckboxList::make('departments')
                                    ->label(__('ui.departments'))
                                    ->helperText(__('ui.hr_departments_hint'))
                                    ->relationship('departments', 'name', fn ($query) => $query->orderByRaw('name is null, name'))
                                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->display_name)
                                    ->searchable()
                                    ->bulkToggleable()
                                    ->columns(3)
                                    ->visible(fn (Forms\Get $get) => auth()->user()->hasRole('super_admin') && in_array($get('type'), [ManagerTypeEnum::HR, ManagerTypeEnum::HR->value, (string) ManagerTypeEnum::HR->value], true)),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->paginated([5, 10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('user.employee.tc_no')
                    ->visible(fn ($record) => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no'))
                    ->label(__('ui.tc_no'))
                    ->formatStateUsing(fn (?string $state) => \App\Models\Employee::revealableTcNo($state))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employee.full_name')
                    ->label(__('ui.full_name'))
                    ->weight(FontWeight::SemiBold)
                    ->sortable(query: fn ($query, $direction) =>
                        $query->orderBy(
                            \App\Models\Employee::selectRaw("CONCAT(first_name, ' ', last_name)")
                                ->whereColumn('employees.id', 'managers.employee_id'),
                            $direction
                        )
                    )
                    ->searchable(query: TurkishSearch::in('employee.first_name', 'employee.last_name')),
                Tables\Columns\TextColumn::make('user.employee.latestReport.department_name')
                    ->label(__('ui.department'))
                    ->searchable(query: TurkishSearch::in('user.employee.latestReport.department_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('user.employee.latestReport.position_name')
                    ->label(__('ui.position'))
                    ->searchable(query: TurkishSearch::in('user.employee.latestReport.position_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('type')
                    ->label(__('ui.type'))
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('departments_count')
                    ->label(__('ui.departments'))
                    ->counts('departments')
                    ->formatStateUsing(fn ($state, $record) => $record->type === ManagerTypeEnum::HR ? $state : '-')
                    ->visible(fn () => auth()->user()->hasRole('super_admin')),
                Tables\Columns\TextColumn::make('staffs_count')
                    ->label(__('ui.staffs_count'))
                    ->counts('staffs')
                    //->alignCenter()
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.status')
                    ->label(__('ui.status'))
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('createdBy.name')
                    ->visible(fn () => auth()->user()->hasRole('super_admin'))
                    ->label(__('ui.created_by'))
                    ->searchable(query: TurkishSearch::in('createdBy.name'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('ui.created_at'))
                    ->dateTime(),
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
                //
            ])
            ->actions([
                Tables\Actions\ActionGroup::make(
                    [
                        Tables\Actions\ViewAction::make(),
                        Tables\Actions\EditAction::make(),
                        Tables\Actions\DeleteAction::make()
                            ->requiresConfirmation()
                            ->action(function ($record) {
                                DB::transaction(function () use ($record) {
                                    try {
                                        //set is_manager to false for the related user
                                        $user = $record->user->employee;

                                        if ($user) {
                                            $user->is_manager = false;
                                            $user->save();
                                        }

                                        // Set is_staff to false for all related employees
                                        foreach ($record->staffs as $staff) {
                                            $employee = $staff->employee;
                                            if ($employee) {
                                                $employee->is_staff = false;
                                                $employee->save();
                                            }
                                        }

                                        // Soft delete related staffs
                                        foreach ($record->staffs as $staff) {
                                            $staff->deleted_by = Auth::id();
                                            $staff->deleted_at = now();
                                            $staff->save();
                                        }

                                        // Soft delete the manager record
                                        $record->deleted_by = Auth::id();
                                        $record->deleted_at = now();
                                        $record->save();

                                        Notification::make()
                                            ->title(__('ui.deletion_successful'))
                                            ->success()
                                            ->send();
                                    } catch (\Exception $e) {
                                        Notification::make()
                                            ->title(__('ui.deletion_failed'))
                                            ->danger()
                                            ->send();
                                    }
                                });
                            })
                    ]
                ),
            ])
            ->bulkActions([
                //
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\StaffsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListManagers::route('/'),
            'create' => Pages\CreateManager::route('/create'),
            'edit' => Pages\EditManager::route('/{record}/edit'),
            'view' => Pages\ViewManager::route('/{record}')
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && ($record->type === ManagerTypeEnum::MANAGER || auth()->user()->hasRole('super_admin'));
    }

    public static function canDelete(Model $record): bool
    {
        return $record->staffs()->count() === 0 && (auth()->user()?->hasRole('super_admin') || $record->created_by === auth()->id());
    }
}
