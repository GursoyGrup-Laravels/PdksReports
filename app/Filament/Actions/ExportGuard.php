<?php

namespace App\Filament\Actions;

use Filament\Actions\Exports\Models\Export;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\ExportAction;

/**
 * Kullanıcının hazırlanmakta olan bir export'u varken yenisini başlatmasını engeller.
 * Yarıda kalmış eski export'lar en fazla PENDING_MINUTES boyunca kilitler.
 */
class ExportGuard
{
    public const PENDING_MINUTES = 30;

    public static function apply(ExportAction $action): ExportAction
    {
        $label = $action->getLabel();

        return $action
            ->label(fn (): string => static::hasPendingExport() ? __('ui.export_running') : $label)
            ->disabled(fn (): bool => static::hasPendingExport())
            ->before(function (ExportAction $action): void {
                if (static::hasPendingExport()) {
                    Notification::make()->title(__('ui.export_already_running'))->warning()->send();
                    $action->halt();
                }
            });
    }

    public static function hasPendingExport(): bool
    {
        return Export::query()
            ->where('user_id', auth()->id())
            ->whereNull('completed_at')
            ->where('created_at', '>=', now()->subMinutes(static::PENDING_MINUTES))
            ->exists();
    }
}
