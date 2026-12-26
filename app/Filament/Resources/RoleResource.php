<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Filament\Widgets\LatestReports;
use App\Filament\Widgets\ReportsOverview;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Resources\RoleResource as ShieldRoleResource;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Paketin rol ekranı, Türkçe etiketlerle. İzinlerin ve super_admin rolünün gerçek adları kodda kullanıldığı için
 * değişmez, yalnızca görünen yazı değişir.
 */
class RoleResource extends ShieldRoleResource
{
    public static function roleLabel(string $name): string
    {
        return $name === 'super_admin' ? __('ui.super_admin') : $name;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record ? static::roleLabel($record->name) : null;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Grid::make()->schema([
                Section::make()->schema([
                    TextInput::make('name')
                        ->label(__('ui.role_name'))
                        ->formatStateUsing(fn (?string $state): ?string => $state === null ? null : static::roleLabel($state))
                        ->disabled(fn (?Model $record): bool => $record?->name === 'super_admin')
                        ->helperText(fn (?Model $record): ?string => $record?->name === 'super_admin' ? __('ui.role_name_locked') : null)
                        ->unique(ignoreRecord: true)
                        ->required()
                        ->maxLength(255),
                    Hidden::make('guard_name')->default('web'),
                ]),
            ]),
            static::getShieldFormComponents(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('ui.role_name'))
                    ->weight('font-medium')
                    ->formatStateUsing(fn (string $state): string => static::roleLabel($state))
                    ->searchable(),
                Tables\Columns\TextColumn::make('users_count')
                    ->label(__('ui.role_users'))
                    ->counts('users')
                    ->badge()
                    ->color('gray'),
                Tables\Columns\TextColumn::make('permissions_count')
                    ->label(__('filament-shield::filament-shield.column.permissions'))
                    ->counts('permissions')
                    ->badge(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('filament-shield::filament-shield.column.updated_at'))
                    ->dateTime(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function getCustomPermissionOptions(): ?array
    {
        return FilamentShield::getCustomPermissions()
            ->mapWithKeys(fn (string $name): array => [$name => Lang::has("ui.permission_{$name}") ? __("ui.permission_{$name}") : Str::headline($name)])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function getWidgetOptions(): array
    {
        $labels = [
            ReportsOverview::class => __('ui.widget_reports_overview'),
            LatestReports::class => __('ui.dashboard_latest_readings'),
        ];

        return collect(FilamentShield::getWidgets())
            ->mapWithKeys(fn (array $widget): array => [$widget['permission'] => $labels[$widget['class']] ?? Str::headline(class_basename($widget['class']))])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'view' => Pages\ViewRole::route('/{record}'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
