<?php

namespace App\Filament\Resources;

use App\Enums\ManagerStatusEnum;
use App\Filament\Resources\ReportResource\Pages;
use App\Filament\Resources\ReportResource\RelationManagers;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Report;
use App\Models\Scopes\AuthorizedReportScope;
use App\Models\Staff;
use Carbon\Carbon;
use App\Models\Scopes\TurkishSearch;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Util\Filter;

class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    public static function getModelLabel(): string
    {
        return __('ui.card_reading_report');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ui.card_reading_reports');
    }

    public static function getNavigationLabel(): string
    {
        return __('ui.card_reading_nav');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('ui.report_management');
    }

//    public static function getNavigationBadge(): ?string
//    {
//        $hasPermission = auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_reports');
//
//        if ($hasPermission) {
//            $count = Report::count();
//            return $count > 0 ? (string)$count : null;
//        } else {
//            $manager = Manager::where('employee_id', auth()->user()->employee_id)->first();
//            if (! $manager) {
//                return null;
//            } else {
//                $employeeIds = Staff::where('manager_id', $manager->id)->pluck('employee_id');
//                $tcNos = Employee::whereIn('id', $employeeIds)
//                    ->where('status', ManagerStatusEnum::ACTIVE)
//                    ->pluck('tc_no');
//                $count = Report::whereIn('tc_no', $tcNos)->count();
//                return $count > 0 ? (string)$count : null;
//            }
//        }
//    }

    public static function getEloquentQuery(): Builder
    {
        return AuthorizedReportScope::apply(parent::getEloquentQuery(), auth()->user());
    }

    public static function getNavigationBadge(): ?string
    {
        $counts = AuthorizedReportScope::todayCounts(auth()->user());

        return $counts['expected'] > 0 ? "{$counts['checked']} / {$counts['expected']}" : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('ui.reports_badge_tooltip');
    }

    protected static ?int $navigationSort = 2;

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
            ->defaultSort('full_name')
            ->modifyQueryUsing(fn (Builder $query) => $query->orderBy('full_name')->orderBy('date', 'desc'))
            ->paginated([5, 10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('emp_code')
                    ->label(__('ui.emp_code'))
                    ->searchable(query: TurkishSearch::whenNumeric(fn (Builder $query, string $search): Builder => $query->where('external_id', 'like', addcslashes($search, '\\%_') . '%')))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('employee.tc_no')
                    ->visible(fn ($record) => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no'))
                    ->label(__('ui.tc_no'))
                    ->formatStateUsing(fn (?string $state) => \App\Models\Employee::revealableTcNo($state))
                    ->searchable(query: TurkishSearch::whenNumeric(fn (Builder $query, string $search): Builder => $query->whereRelation('employee', 'tc_no', 'like', '%' . addcslashes($search, '\\%_') . '%')))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('full_name')
                    ->label(__('ui.full_name'))
                    ->weight(FontWeight::SemiBold)
                    ->description(fn ($record): ?string => implode(' · ', array_filter([$record->department_name, $record->position_name])) ?: null)
                    ->searchable(query: TurkishSearch::in('full_name')),
                Tables\Columns\TextColumn::make('department_name')
                    ->label(__('ui.department'))
                    ->searchable(query: TurkishSearch::in('department_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('position_name')
                    ->label(__('ui.position'))
                    ->searchable(query: TurkishSearch::in('position_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('date')
                    ->label(__('ui.date'))
                    ->description(fn ($record): string => Carbon::parse($record->date)->translatedFormat('l'))
                    ->date(),
                Tables\Columns\TextColumn::make('first_reading')
                    ->label(__('ui.first_reading'))
                    ->placeholder(__('ui.not_read'))
                    ->time('H:i'),
                Tables\Columns\TextColumn::make('last_reading')
                    ->label(__('ui.last_reading'))
                    ->placeholder('-')
                    ->time('H:i'),
                Tables\Columns\TextColumn::make('working_time')
                    ->label(__('ui.working_time'))
                    ->weight(FontWeight::SemiBold)
                    ->color(fn (?string $state): ?string => str_starts_with((string) $state, '00:00') ? 'gray' : null)
                    ->placeholder('-')
                    ->time('H:i'),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('ui.status'))
                    ->badge(),
            ])
            ->filters([
                Tables\Filters\Filter::make('today')
                    ->label(__('ui.today'))
                    ->query(fn (Builder $query): Builder => $query->where('date', '>=', today())->where('date', '<', today()->addDay()))
                    ->default(),
                Tables\Filters\SelectFilter::make('department_name')
                    ->label(__('ui.department'))
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->options(fn (): array => AuthorizedReportScope::departmentNames(auth()->user())),
//                Tables\Filters\SelectFilter::make('department_name')
//                    ->label(__('ui.department'))
//                    ->preload()
//                    ->searchable()
//                    ->options(fn () => Report::query()
//                        ->distinct()
//                        ->pluck('department_name', 'department_name')
//                        ->toArray()
//                    ),
                Tables\Filters\SelectFilter::make('status')
                    ->label(__('ui.status'))
                    ->preload()
                    ->searchable()
                    ->options(ManagerStatusEnum::class)
                    ->default(ManagerStatusEnum::ACTIVE->value),
                Tables\Filters\Filter::make('date_range')
                    ->label(__('ui.date_range'))
                    ->form([
                        Forms\Components\DatePicker::make('from')
                            ->label(__('ui.from_date'))
                            ->helperText(__('ui.date_range_hint'))
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('to', null))
                            ->maxDate(today()),
                        Forms\Components\DatePicker::make('to')
                            ->label(__('ui.to_date'))
                            ->maxDate(today()),
                    ])
                    ->indicateUsing(fn (array $data): array => array_filter([
                        filled($data['from'] ?? null) ? __('ui.from_date').': '.Carbon::parse($data['from'])->format('d.m.Y') : null,
                        filled($data['to'] ?? null) ? __('ui.to_date').': '.Carbon::parse($data['to'])->format('d.m.Y') : null,
                    ]))
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->where('date', '>=', Carbon::parse($date)->startOfDay()),
                            )
                            ->when(
                                $data['to'],
                                fn (Builder $query, $date): Builder => $query->where('date', '<', Carbon::parse($date)->startOfDay()->addDay()),
                            );
                    }),
            ])
            ->headerActions([
                \App\Filament\Actions\ExportGuard::apply(Tables\Actions\ExportAction::make()
                    ->formats([\Filament\Actions\Exports\Enums\ExportFormat::Xlsx])
                    ->exporter(\App\Filament\Exports\ReportExporter::class)
                    ->job(\App\Jobs\PrepareSortedCsvExport::class)
                    ->chunkSize(1000)
                    ->modifyQueryUsing(fn (Builder $query) =>
                    $query->reorder()
                        ->orderBy('department_name')
                        ->orderBy('full_name')
                        ->orderBy('date')
                        ->orderBy('reports.id')
                    )
//                    ->modifyQueryUsing(fn (Builder $query) =>
//                    $query->reorder()
//                        ->orderBy('full_name')
//                        ->orderBy('date')
//                    )
                    ->label(__('ui.export'))
                    ->modalHeading(__('ui.export_reports'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn () => auth()->user()->hasRole('super_admin') || auth()->user()->can('export_reports'))),
            ])
            ->actions([
                //
            ])
            ->bulkActions([
                //
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReports::route('/'),
            'create' => Pages\CreateReport::route('/create'),
            'edit' => Pages\EditReport::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }
}
