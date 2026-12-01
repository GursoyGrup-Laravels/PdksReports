<?php

namespace App\Filament\Actions;

use Filament\Actions\Exports\Models\Export;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\ExportAction;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcının hazırlanmakta olan bir export'u varken yenisini başlatmasını engeller.
 * Yalnızca işi kuyrukta duran export kilitler; en fazla PENDING_MINUTES geriye bakılır.
 */
class ExportGuard
{
    public const PENDING_MINUTES = 360;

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
        $exportIds = Export::query()
            ->where('user_id', auth()->id())
            ->whereNull('completed_at')
            ->where('created_at', '>=', now()->subMinutes(static::PENDING_MINUTES))
            ->pluck('id');

        // İşi kuyrukta kalmamış (silinmiş veya düşmüş) export kilitlemez
        return $exportIds->contains(fn (int $id): bool => static::isQueued($id));
    }

    /**
     * Export'a ait (zincirdeki sonraki işler dahil) kuyrukta bekleyen bir iş var mı.
     */
    public static function isQueued(int $exportId): bool
    {
        $patterns = collect([1, 3])->map(fn (int $slashes): string => '%Exports%Models%Export%'
            .str_replace('\\', '\\\\', '"id'.str_repeat('\\', $slashes).'";i:'.$exportId.';').'%');

        return DB::table('jobs')
            ->where(fn ($query) => $patterns->each(fn (string $pattern) => $query->orWhere('payload', 'like', $pattern)))
            ->exists();
    }
}
