<?php

namespace App\Filament\Actions;

use Filament\Actions\Exports\Models\Export;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\ExportAction;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcının hazırlanmakta olan bir export'u varken yenisini başlatmasını engeller ve butonda
 * ilerlemeyi (yüzde, kalan süre) gösterir. Yalnızca işi kuyrukta duran export kilitler;
 * en fazla PENDING_MINUTES geriye bakılır.
 */
class ExportGuard
{
    public const PENDING_MINUTES = 360;

    public const POLLING_INTERVAL = '3s';

    public static function apply(ExportAction $action): ExportAction
    {
        $label = $action->getLabel();

        return $action
            ->label(fn (): string => static::progressLabel(static::pendingExport()) ?? $label)
            ->modalDescription(fn (HasTable $livewire): string => __('ui.export_row_count', [
                'count' => number_format($livewire->getTableQueryForExport()->toBase()->getCountForPagination(), 0, ',', '.'),
            ]))
            ->disabled(fn (): bool => static::hasPendingExport())
            ->before(function (ExportAction $action): void {
                if (static::hasPendingExport()) {
                    Notification::make()->title(__('ui.export_already_running'))->warning()->send();
                    $action->halt();
                }
            });
    }

    /**
     * Export sürerken tablonun butonu güncel tutmak için yenilenme aralığı.
     */
    public static function pollingInterval(): ?string
    {
        return static::hasPendingExport() ? static::POLLING_INTERVAL : null;
    }

    public static function hasPendingExport(): bool
    {
        return static::pendingExport() !== null;
    }

    public static function pendingExport(): ?Export
    {
        // İşi kuyrukta kalmamış (silinmiş veya düşmüş) export kilitlemez
        return Export::query()
            ->where('user_id', auth()->id())
            ->whereNull('completed_at')
            ->where('created_at', '>=', now()->subMinutes(static::PENDING_MINUTES))
            ->latest('id')
            ->get()
            ->first(fn (Export $export): bool => static::isQueued($export->getKey()));
    }

    public static function progressLabel(?Export $export): ?string
    {
        if ($export === null) {
            return null;
        }

        $total = (int) $export->total_rows;
        $processed = min((int) $export->processed_rows, $total);

        if ($total === 0 || $processed === 0) {
            return __('ui.export_running');
        }

        if ($processed >= $total) {
            return __('ui.export_running_xlsx');
        }

        $percent = (int) floor($processed / $total * 100);
        $elapsedSeconds = max(1, $export->created_at->diffInSeconds(now()));
        $remainingSeconds = (int) ceil($elapsedSeconds / $processed * ($total - $processed));

        return __('ui.export_running_progress', [
            'percent' => $percent,
            'remaining' => $remainingSeconds < 60
                ? __('ui.export_remaining_seconds')
                : __('ui.export_remaining_minutes', ['minutes' => (int) ceil($remainingSeconds / 60)]),
        ]);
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
