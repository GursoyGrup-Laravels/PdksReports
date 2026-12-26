<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AnnouncementResource\Pages;
use App\Models\Announcement;
use App\Models\Scopes\TurkishSearch;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?int $navigationSort = 400;

    public static function getModelLabel(): string
    {
        return __('ui.announcement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ui.announcements');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('ui.panel_management');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->columns(2)
            ->schema([
                Forms\Components\TextInput::make('title')
                    ->label(__('ui.announcement_title'))
                    ->required()
                    ->maxLength(100)
                    ->columnSpanFull(),
                Forms\Components\RichEditor::make('body')
                    ->label(__('ui.announcement_body'))
                    ->helperText(__('ui.announcement_body_hint'))
                    ->toolbarButtons(['bold', 'bulletList', 'link', 'undo', 'redo'])
                    ->required()
                    ->maxLength(5000)
                    ->columnSpanFull(),
                Forms\Components\DatePicker::make('starts_at')
                    ->label(__('ui.announcement_starts_at'))
                    ->default(fn (): string => today()->toDateString())
                    ->required(),
                Forms\Components\DatePicker::make('ends_at')
                    ->label(__('ui.announcement_ends_at'))
                    ->helperText(__('ui.announcement_ends_at_hint'))
                    ->afterOrEqual('starts_at'),
                Forms\Components\Toggle::make('is_active')
                    ->label(__('ui.announcement_is_active'))
                    ->helperText(__('ui.announcement_is_active_hint'))
                    ->default(true)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label(__('ui.announcement_title'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable(query: TurkishSearch::in('title'))
                    ->wrap(),
                Tables\Columns\TextColumn::make('status')
                    ->label(__('ui.status'))
                    ->badge(),
                Tables\Columns\TextColumn::make('starts_at')
                    ->label(__('ui.announcement_starts_at'))
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('ends_at')
                    ->label(__('ui.announcement_ends_at'))
                    ->date()
                    ->placeholder(__('ui.announcement_no_end')),
                Tables\Columns\TextColumn::make('readers_count')
                    ->label(__('ui.announcement_readers'))
                    ->counts('readers')
                    ->formatStateUsing(fn (int $state): string => __('ui.announcement_readers_count', ['count' => $state])),
                Tables\Columns\TextColumn::make('createdBy.name')
                    ->label(__('ui.created_by'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\Action::make('readers')
                    ->label(__('ui.announcement_readers_action'))
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->visible(fn (): bool => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_all_users'))
                    ->modalHeading(fn (Announcement $record): string => $record->title)
                    ->modalContent(fn (Announcement $record): View => view('filament.announcements.readers', [
                        'readers' => $record->readers()->orderByPivot('read_at', 'desc')->get(),
                        'nonReaders' => $record->nonReaders(),
                    ]))
                    ->modalWidth(MaxWidth::Large)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('ui.close')),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make()
                        ->mutateFormDataUsing(fn (array $data): array => [...$data, 'updated_by' => auth()->id()]),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAnnouncements::route('/'),
        ];
    }
}
