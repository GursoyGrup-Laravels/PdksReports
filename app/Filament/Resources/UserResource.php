<?php

namespace App\Filament\Resources;

use App\Enums\ManagerStatusEnum;
use App\Enums\PanelAccessEnum;
use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Models\Employee;
use App\Models\Scopes\AuthorizedUserScope;
use App\Models\Scopes\TurkishSearch;
use App\Models\Scopes\UserAccess;
use App\Models\User;
use App\Services\PasswordLinkService;
use Filament\Actions\MountableAction;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\Rules\Unique;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    public static function getModelLabel(): string
    {
        return __('ui.user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ui.users');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('ui.panel_management');
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return AuthorizedUserScope::apply(parent::getEloquentQuery(), auth()->user())->with(['employee', 'accessDecidedBy', 'managers']);
    }

    /**
     * Personel durumu "Tanımsız" olup erişim kararı bekleyen kullanıcı sayısı.
     */
    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()->hasRole('super_admin')) {
            return null;
        }

        $count = User::query()->awaitingAccessDecision()->count();

        return $count > 0 ? (string) $count : null;
    }

    /**
     * Kimin ne zaman panelde olduğu kişisel bilgidir, yalnızca super_admin görür.
     */
    public static function seesActivity(): bool
    {
        return auth()->user()->hasRole('super_admin');
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return __('ui.panel_access_pending_tooltip');
    }

    /**
     * @template T of MountableAction
     *
     * @param  T  $action
     * @return T
     */
    public static function decisionAction(MountableAction $action, bool $open): MountableAction
    {
        return $action
            ->label($open ? __('ui.panel_access_keep') : __('ui.panel_access_close'))
            ->icon($open ? 'heroicon-o-lock-open' : 'heroicon-o-lock-closed')
            ->color($open ? 'success' : 'danger')
            ->visible(fn (User $record): bool => auth()->user()->hasRole('super_admin')
                && $record->status === ManagerStatusEnum::ACTIVE
                && $record->employee?->status === ManagerStatusEnum::UNDEFINED
                && $record->access_decision !== $open
                && ($open || ! $record->is(auth()->user())))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => $record->name)
            ->modalDescription($open ? __('ui.panel_access_keep_hint') : __('ui.panel_access_close_hint'))
            ->action(function (User $record) use ($open): void {
                $record->decideAccess($open, auth()->user());

                Notification::make()->title(__('ui.panel_access_decision_saved'))->success()->send();
            });
    }

    //    public static function getNavigationBadge(): ?string
    //    {
    //        if (auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_users')) {
    //            return static::getModel()::where('id', '>', 1)->where('id', '!=', auth()->id())->count();
    //        } else {
    //            return static::getModel()::where('created_by', auth()->id())->where('id', '>', 1)->count();
    //        }
    //    }
    //
    //    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    //    {
    //        return parent::getEloquentQuery()->where(function ($query) {
    //
    //            $query
    //                ->where('id', '!=', auth()->id())
    //                ->where('id', '>', 1); // exclude super admin user with ID 1
    //
    //            if (auth()->user()?->hasRole('super_admin') || auth()->user()?->can('view_all_users')
    //            ) {
    //                return $query;
    //            }
    //
    //            return $query->where('created_by', auth()->id());
    //        });
    //    }

    /**
     * @template T of MountableAction
     *
     * @param  T  $action
     * @return T
     */
    public static function passwordLinkAction(MountableAction $action): MountableAction
    {
        return $action
            ->label(fn (User $record): string => $record->invited_at ? __('ui.invite_resend') : __('ui.password_link_send'))
            ->icon('heroicon-o-envelope')
            ->visible(fn (User $record): bool => ! $record->is(auth()->user())
                && static::canEdit($record)
                && $record->panelAccess()->allowsLogin())
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => $record->name)
            ->modalDescription(fn (User $record): string => __('ui.password_link_confirm', ['email' => $record->email]))
            ->action(fn (User $record) => static::notifyPasswordLinkResult($record, app(PasswordLinkService::class)->send($record)));
    }

    public static function notifyPasswordLinkResult(User $record, bool $sent): void
    {
        $sent
            ? Notification::make()->title(__('ui.password_link_sent', ['email' => $record->email]))->success()->send()
            : Notification::make()->title(__('ui.password_link_failed'))->body(__('ui.password_link_failed_body'))->danger()->persistent()->send();
    }

    protected static ?int $navigationSort = 300;

    public static function form(Form $form): Form
    {

        return $form
            ->schema([
                \Filament\Forms\Components\Card::make()
                    ->schema([
                        Fieldset::make(__('ui.user_info'))
                            ->columns(2)
                            ->schema([
                                Forms\Components\Select::make('employee_id')
                                    ->disabledOn('edit')
                                    ->label(__('ui.user'))
                                    ->prefixIcon('heroicon-o-user')
                                    ->searchable()
                                    ->preload()
                                    ->options(function (callable $get, $livewire) {
                                        $query = UserAccess::selectableEmployees(auth()->user())
                                            ->orderBy('first_name');

                                        $currentRecord = $livewire->getRecord();

                                        if ($currentRecord) {
                                            // EDIT MODU
                                            // Mevcut employee’i listeden çıkarmıyoruz
                                            $usedEmployeeIds = \App\Models\User::where('employee_id', '!=', $currentRecord->employee_id)
                                                ->pluck('employee_id');
                                        } else {
                                            // CREATE MODU
                                            // Daha önce user oluşturulmuş employee'ler listede görünmesin
                                            $usedEmployeeIds = \App\Models\User::pluck('employee_id');
                                        }

                                        $query->whereNotIn('id', $usedEmployeeIds);

                                        return $query->get()
                                            ->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name])
                                            ->toArray();
                                    })
                                    ->required()
                                    ->validationMessages([
                                        'required' => __('ui.required'),
                                    ])
                                    ->live()
                                    ->afterStateUpdated(function (callable $get, callable $set, $state) {
                                        if ($state) {
                                            $employee = UserAccess::selectableEmployees(auth()->user())->find($state);
                                            $set('email', $employee?->email);
                                        } else {
                                            $set('email', null);
                                        }
                                    }),
                                Forms\Components\TextInput::make('email')
                                    ->disabledOn('edit')
                                    ->label(__('ui.email'))
                                    ->placeholder(__('ui.email'))
                                    ->helperText(__('ui.email_helper'))
                                    ->prefixIcon('heroicon-o-envelope')
                                    ->email()
                                    ->maxLength(50)
                                    ->rule('email')
                                    // ->readOnly()
                                    ->unique(table: User::class, ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed())
                                    ->dehydrated()
                                    ->validationMessages([
                                        'email' => __('ui.email_invalid'),
                                        'required' => __('ui.required'),
                                        'unique' => __('ui.email_taken'),
                                    ])
                                    ->required(),
                                Forms\Components\TextInput::make('email')
                                    ->hidden()
                                    ->label(__('ui.email'))
                                    ->placeholder(__('ui.email'))
                                    ->email()
                                    ->maxLength(50)
                                    ->rule('email')
                                    ->validationMessages([
                                        'email' => __('ui.email_invalid'),
                                        'required' => __('ui.required'),
                                    ])
                                    ->required(),
                            ]),
                        Forms\Components\Fieldset::make(__('ui.signer_info'))
                            ->hidden()
                            ->schema([
                                Forms\Components\TextInput::make('phone')
                                    ->label(__('ui.phone'))
                                    ->placeholder(__('ui.phone_placeholder'))
                                    ->numeric()
                                    ->minLength(10)
                                    ->maxLength(10)
                                    ->rule('digits:10')
                                    ->mask('99999999999')
                                    ->validationMessages([
                                        'digits' => __('ui.phone_digits'),
                                        'numeric' => __('ui.phone_numeric'),
                                        'required' => __('ui.required'),
                                        'min_digits' => __('ui.phone_min_digits'),
                                        'max_digits' => __('ui.phone_max_digits'),
                                    ]),
                            ])->columns(3),
                        Forms\Components\Fieldset::make(__('ui.role_and_permissions'))
                            ->visible(fn ($record) => $record?->id !== auth()->id())
                            ->schema([
                                Forms\Components\Select::make('roles')
                                    ->label(__('ui.roles'))
                                    ->prefixIcon('heroicon-o-shield-check')
                                    ->relationship('roles', 'name', fn ($query) => $query->whereIn('roles.id', auth()->user()->grantableRoleIds()))
                                    ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                        if (array_diff(array_map('intval', (array) $value), auth()->user()->grantableRoleIds()) !== []) {
                                            $fail(__('ui.role_not_allowed'));
                                        }
                                    })
                                    ->getOptionLabelFromRecordUsing(fn (Role $record): string => RoleResource::roleLabel($record->name))
                                    ->multiple()
                                    ->preload()
                                    ->searchable()
                                    ->validationMessages([
                                        'required' => __('ui.required'),
                                    ])
                                    ->required(),
                                Forms\Components\Select::make('status')
                                    ->hiddenOn('create')
                                    ->label(__('ui.status'))
                                    ->prefixIcon('heroicon-o-adjustments-horizontal')
                                    ->options(ManagerStatusEnum::class)
                                    ->required()
                                    ->default(1),
                            ])->columns(2),
                        Forms\Components\Fieldset::make(__('ui.password'))
                            ->hidden()
                            // ->hiddenOn(['edit', 'view'])
                            ->schema([
                                Forms\Components\TextInput::make('password')
                                    ->label(__('ui.password'))
                                    ->placeholder(__('ui.password'))
                                    ->prefixIcon('heroicon-o-lock-closed')
                                    ->password()
                                    ->minLength(8)
                                    ->maxLength(255)
                                    ->rule('confirmed')
                                    ->dehydrated(fn ($state) => filled($state))
                                    ->validationMessages([
                                        'required' => __('ui.required'),
                                        'confirmed' => __('ui.password_confirmed'),
                                        'min' => __('ui.password_min_length'),
                                        'max' => __('ui.password_max_length'),
                                    ])
                                    ->required(),
                                Forms\Components\TextInput::make('password_confirmation')
                                    ->label(__('ui.password_confirmation'))
                                    ->placeholder(__('ui.password_confirmation'))
                                    ->prefixIcon('heroicon-o-lock-closed')
                                    ->password()
                                    ->maxLength(255)
                                    ->dehydrated(false), // asla DB'ye gitmesin
                            ])->columns(2),

                        Forms\Components\Section::make()
                            ->visible(fn ($record) => $record->is(auth()->user()) || $record->roles->contains('name', 'super_admin'))
                            ->visibleOn(['edit'])
                            ->schema([
                                Forms\Components\Fieldset::make(__('ui.new_password'))
                                    ->schema([
                                        Forms\Components\TextInput::make('new_password')
                                            ->hiddenLabel()
                                            ->placeholder(__('ui.new_password'))
                                            ->prefixIcon('heroicon-o-lock-closed')
                                            ->password()
                                            ->revealable()
                                            ->rule(PasswordRule::default())
                                            ->helperText(__('ui.password_rules'))
                                            ->nullable(),
                                        Forms\Components\TextInput::make('new_password_confirmation')
                                            ->hiddenLabel()
                                            ->placeholder(__('ui.new_password_confirmation'))
                                            ->prefixIcon('heroicon-o-lock-closed')
                                            ->password()
                                            ->revealable()
                                            ->same('new_password')
                                            ->minLength(8)
                                            ->validationMessages([
                                                'new_password_confirmation' => __('ui.password_confirmation'),
                                                'required_with' => __('ui.password_confirmation_required'),
                                                'same' => __('ui.password_same'),
                                            ])
                                            ->requiredWith('new_password'),
                                    ]),
                            ])->columns(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => static::seesActivity() ? $query->withLastActivity() : $query)
            ->paginated([5, 10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('ui.name'))
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (User $record): ?string => $record->invited_at ? __('ui.invite_pending', ['time' => $record->invited_at->diffForHumans()]) : null)
                    ->searchable(query: TurkishSearch::in('name')),
                Tables\Columns\TextColumn::make('last_seen_at')
                    ->visible(fn (): bool => static::seesActivity())
                    ->label(__('ui.online_status'))
                    ->state(fn (User $record): ?string => match (true) {
                        $record->isOnline() => __('ui.online_now'),
                        $record->last_seen_at !== null => $record->last_seen_at->diffForHumans(),
                        default => null,
                    })
                    ->placeholder('-')
                    ->badge()
                    ->icon(fn (User $record): ?string => $record->isOnline() ? 'heroicon-m-signal' : null)
                    ->color(fn (User $record): string => $record->isOnline() ? 'success' : 'gray')
                    ->sortable(),
                Tables\Columns\TextColumn::make('phone')
                    ->label(__('ui.phone'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('email')
                    ->label(__('ui.email'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('roles.name')
                    ->label(__('ui.roles'))
                    ->formatStateUsing(fn (string $state): string => RoleResource::roleLabel($state))
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('is_manager')
                    ->hidden()
                    ->label(__('ui.is_manager'))
                    ->badge()
                    ->sortable(),
                //                Tables\Columns\TextColumn::make('staffs_count')
                //                    ->label(__('ui.staffs_count'))
                //                    ->counts('staffs')
                //                    ->badge()
                //                    ->color('info')
                //                    //->alignCenter()
                //                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('ui.status'))
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('panel_access')
                    ->label(__('ui.panel_access'))
                    ->state(fn (User $record): PanelAccessEnum => $record->panelAccess())
                    ->description(fn (User $record): ?string => $record->panelAccessReason())
                    ->badge(),
                Tables\Columns\TextColumn::make('createdBy.name')
                    ->visible(fn () => auth()->user()->hasRole('super_admin'))
                    ->label(__('ui.created_by'))
                    ->searchable(query: TurkishSearch::in('createdBy.name'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('ui.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
                Tables\Filters\Filter::make('awaiting_decision')
                    ->label(__('ui.panel_access_pending'))
                    ->query(fn (Builder $query): Builder => $query->awaitingAccessDecision()),
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('ui.status'))
                    ->options(ManagerStatusEnum::class),
                Tables\Filters\SelectFilter::make('roles.name')
                    ->label(__('ui.roles'))
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Role $record): string => RoleResource::roleLabel($record->name)),
                Tables\Filters\SelectFilter::make('employee_id')
                    ->hidden()
                    ->label(__('ui.employee'))
                    ->options(function () {
                        return DB::connection('sqlsrv')
                            ->table('dbo.personnel_employee')
                            // ->select('id', DB::raw("first_name + ' ' + last_name as full_name"))
                            ->pluck('first_name', 'id')
                            ->toArray();
                    })
                    ->searchable(),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
                    static::decisionAction(Tables\Actions\Action::make('keepAccessOpen'), true),
                    static::decisionAction(Tables\Actions\Action::make('closeAccess'), false),
                    static::passwordLinkAction(Tables\Actions\Action::make('sendPasswordLink')),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make()
                        ->requiresConfirmation(),
                ]),
            ])
            ->bulkActions([
                //
            ]);
    }

    public static function getRelations(): array
    {
        return [
            // RelationManagers\StaffsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'view' => Pages\ViewUser::route('/{record}'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && auth()->user()->canManageUser($record);
    }

    public static function canDelete(Model $record): bool
    {
        if (! auth()->user()->canManageUser($record)) {
            return false;
        }

        // Check if the user is trying to delete themselves
        if ($record->id === auth()->id()) {
            return false;
        }

        // Check if the user is a super admin
        if (auth()->user()->hasRole('super_admin')) {
            // Super admin cannot delete if the user is associated with managers
            if ($record->managers !== null) {
                return false;
            }

            return true;
        }

        // Check if the user is not the creator of the record
        if ($record->created_by !== auth()->id()) {
            return false;
        }

        // Check if the user is associated with any managers
        if ($record->managers !== null) {
            return false;
        }

        return true;
    }
}
