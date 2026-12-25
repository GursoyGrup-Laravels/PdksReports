<?php

namespace App\Filament\Widgets;

use App\Enums\ManagerStatusEnum;
use App\Models\Report;
use App\Models\Scopes\AuthorizedReportScope;
use Carbon\Carbon;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Contracts\Support\Htmlable;

class LatestReports extends BaseWidget
{
    //protected static ?string $heading = 'Son 10 Kart Okumta Listesi';

//    protected function getTableDescription(): string|Htmlable|null
//    {
//        return __('ui.list_of_the_last_10_card_reading_reports');
//    }

    /**
     * @return array|int|string
     */
    public function getColumnSpan(): int|array|string
    {
        return 'full';
    }

    protected static ?int $sort = 200;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => AuthorizedReportScope::apply(Report::query(), auth()->user())
                ->whereNotNull('first_reading')
                ->whereNotNull('last_reading')
                ->where('status', ManagerStatusEnum::ACTIVE)
                ->orderByDesc('last_reading')
                ->limit(10)
            )
            ->heading(__('ui.dashboard_latest_readings'))
            ->description(__('ui.last_10_records'))
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('employee.tc_no')
                    ->visible(fn ($record) => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no'))
                    ->label(__('ui.tc_no'))
                    ->formatStateUsing(fn (?string $state) => \App\Models\Employee::revealableTcNo($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('full_name')
                    ->label(__('ui.full_name'))
                    ->weight(FontWeight::SemiBold)
                    ->description(fn ($record): ?string => implode(' · ', array_filter([$record->department_name, $record->position_name])) ?: null),
                Tables\Columns\TextColumn::make('department_name')
                    ->label(__('ui.department'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('position_name')
                    ->label(__('ui.position'))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('date')
                    ->label(__('ui.date'))
                    ->description(fn ($record): string => Carbon::parse($record->date)->translatedFormat('l'))
                    ->date(),
                Tables\Columns\TextColumn::make('first_reading')
                    ->label(__('ui.first_reading'))
                    ->placeholder(__('ui.not_read'))
                    ->time(),
                Tables\Columns\TextColumn::make('last_reading')
                    ->label(__('ui.last_reading'))
                    ->placeholder('-')
                    ->time(),
                Tables\Columns\TextColumn::make('working_time')
                    ->label(__('ui.working_time'))
                    ->weight(FontWeight::SemiBold)
                    ->color(fn (?string $state): ?string => str_starts_with((string) $state, '00:00') ? 'gray' : null)
                    ->placeholder('-'),
            ]);
    }
}
