<?php

namespace App\Filament\Actions;

use Filament\Actions\Exports\Models\Export;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\ExportAction;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcının hazırlanmakta olan bir export'u varken yenisini başlatmasını engeller ve butonda
 * ilerlemeyi (yüzde, kalan süre) gösterir. Yalnızca işi kuyrukta duran export kilitler;
 * en fazla PENDING_MINUTES geriye bakılır. Birkaç saniyede biten raporun peş peşe alınmaması için buton
 * hazır olduktan sonra READY_SECONDS daha kapalı kalır.
 */
class ExportGuard
{
    public const PENDING_MINUTES = 360;

    public const READY_SECONDS = 10;

    public const POLLING_INTERVAL = '3s';

    public static function apply(ExportAction $action): ExportAction
    {
        $label = $action->getLabel();

        return $action
            ->label(fn (): string => static::progressLabel(static::pendingExport()) ?? (static::isJustReady() ? __('ui.export_just_ready') : $label))
            ->modalDescription(fn (HasTable $livewire): string => __('ui.export_row_count', [
                'count' => number_format($livewire->getTableQueryForExport()->toBase()->getCountForPagination(), 0, ',', '.'),
            ]))
            // Penceresi zaten açık olan sekme kapatılmaz: basınca nedeni söylenir ve pencere kapanır
            ->disabled(fn (HasTable $livewire): bool => static::isLocked() && ! in_array('export', $livewire->mountedTableActions ?? [], true))
            ->before(function (ExportAction $action): void {
                // İki sekmeden aynı anda basılırsa yalnızca biri başlar; süre, hata olursa kilit kalmasın diyedir
                if (! static::startLock()->get()) {
                    static::refuse($action, __('ui.export_already_running'));
                }

                if (static::isLocked()) {
                    static::startLock()->forceRelease();
                    static::refuse($action, static::isJustReady() ? __('ui.export_just_ready_hint') : __('ui.export_already_running'));
                }
            })
            ->after(fn () => static::startLock()->forceRelease());
    }

    /**
     * Export sürerken tablonun butonu güncel tutmak için yenilenme aralığı.
     */
    public static function pollingInterval(): ?string
    {
        return static::isLocked() ? static::POLLING_INTERVAL : null;
    }

    public static function isLocked(): bool
    {
        return static::hasPendingExport() || static::isJustReady();
    }

    public static function isJustReady(): bool
    {
        return Export::query()
            ->where('user_id', auth()->id())
            ->where('completed_at', '>', now()->subSeconds(static::READY_SECONDS))
            ->exists();
    }

    private static function startLock(): Lock
    {
        return Cache::lock('export_start:'.auth()->id(), 30);
    }

    private static function refuse(ExportAction $action, string $message): never
    {
        Notification::make()->title($message)->warning()->send();
        $action->cancel();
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
