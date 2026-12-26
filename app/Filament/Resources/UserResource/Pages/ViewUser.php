<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Enums\PanelAccessEnum;
use App\Filament\Resources\RoleResource;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UserResource::decisionAction(Actions\Action::make('keepAccessOpen'), true),
            UserResource::decisionAction(Actions\Action::make('closeAccess'), false),
            UserResource::passwordLinkAction(Actions\Action::make('sendPasswordLink')),
            Actions\EditAction::make(),
            Actions\DeleteAction::make()
                ->requiresConfirmation(),
        ];
    }

    public function getHeading(): string
    {
        return $this->getRecord()->name ?: parent::getHeading();
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Card::make()
                    ->schema([
                        Infolists\Components\Fieldset::make(__('ui.user_info'))
                            ->schema([
                                Infolists\Components\TextEntry::make('employee.tc_no')
                                    ->visible(fn () => auth()->user()->hasRole('super_admin') || auth()->user()->can('view_tc_no'))
                                    ->label(__('ui.tc_no'))
                                    ->formatStateUsing(fn (?string $state) => \App\Models\Employee::revealableTcNo($state))
                                    ->icon('heroicon-o-identification')
                                    ->copyable()
                                    ->copyMessage(__('ui.copied_to_clipboard'))
                                    ->placeholder('-'),
                                Infolists\Components\TextEntry::make('name')
                                    ->label(__('ui.full_name'))
                                    ->icon('heroicon-o-user')
                                    ->placeholder('-'),
                                Infolists\Components\TextEntry::make('email')
                                    ->label(__('ui.email'))
                                    ->icon('heroicon-o-envelope')
                                    ->copyable()
                                    ->copyMessage(__('ui.copied_to_clipboard'))
                                    ->placeholder('-'),
                                //                                Infolists\Components\TextEntry::make('user.employee.latestReport.department_name')
                                //                                    ->label(__('ui.department'))
                                //                                    ->icon('heroicon-o-building-office')
                                //                                    ->placeholder('-'),
                                //                                Infolists\Components\TextEntry::make('user.employee.latestReport.position_name')
                                //                                    ->label(__('ui.position'))
                                //                                    ->icon('heroicon-o-briefcase')
                                //                                    ->placeholder('-'),
                                Infolists\Components\TextEntry::make('status')
                                    ->label(__('ui.status'))
                                    ->badge()
                                    ->placeholder('-'),
                                Infolists\Components\TextEntry::make('panel_access')
                                    ->label(__('ui.panel_access'))
                                    ->state(fn (User $record): PanelAccessEnum => $record->panelAccess())
                                    ->helperText(fn (User $record): ?string => $record->panelAccessReason())
                                    ->badge(),
                                Infolists\Components\TextEntry::make('roles.name')
                                    ->label(__('ui.roles'))
                                    ->formatStateUsing(fn (string $state): string => RoleResource::roleLabel($state))
                                    ->icon('heroicon-o-shield-check')
                                    ->iconColor('success')
                                    ->listWithLineBreaks()
                                    ->placeholder('-'),
                            ])->columns(3),
                        Infolists\Components\Fieldset::make(__('ui.record_info'))
                            ->schema([
                                Infolists\Components\TextEntry::make('createdBy.name')
                                    ->label(__('ui.created_by'))
                                    ->icon('heroicon-o-user')
                                    ->placeholder('-'),
                                Infolists\Components\TextEntry::make('created_at')
                                    ->label(__('ui.created_at'))
                                    ->icon('heroicon-o-calendar-days')
                                    ->placeholder('-')
                                    ->dateTime(),
                                Infolists\Components\TextEntry::make('updatedBy.name')
                                    ->visible(fn ($record) => filled($record->updated_by)) // Sadece güncelleyen varsa göster
                                    ->label(__('ui.last_updated_by'))
                                    ->icon('heroicon-o-user')
                                    ->placeholder('-'),
                                Infolists\Components\TextEntry::make('updated_at')
                                    ->visible(fn ($record) => filled($record->updated_by))
                                    ->label(__('ui.last_updated_at'))
                                    ->icon('heroicon-o-calendar-days')
                                    ->placeholder('-')
                                    ->dateTime(),
                            ])->columns(4),
                    ]),
            ]);
    }
}
