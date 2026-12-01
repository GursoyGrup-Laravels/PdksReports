<?php

namespace App\Services;

use App\Filament\Actions\ExportGuard;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * Export dosyaları DAYS gün saklanır. Süresi dolanların dosyaları silinir, kullanıcının
 * bildirimlerindeki indirme linkleri kaldırılıp yerine dosyanın silindiği yazılır.
 */
class ExportRetention
{
    public const DAYS = 7;

    public static function expiresAt(Export $export): Carbon
    {
        $finishedAt = $export->completed_at === null
            ? $export->created_at
            : Carbon::createFromTimestamp($export->completed_at, config('app.timezone'));

        return Carbon::instance($finishedAt)->addDays(static::DAYS);
    }

    public static function isExpired(Export $export): bool
    {
        return static::expiresAt($export)->isPast();
    }

    /**
     * @return array{exports: int, notifications: int}
     */
    public function prune(bool $dryRun = false): array
    {
        $prunedExports = 0;

        Export::query()
            ->where('created_at', '<', now()->subDays(static::DAYS))
            ->orderBy('id')
            ->each(function (Export $export) use ($dryRun, &$prunedExports): void {
                if (! static::isExpired($export) || ExportGuard::isQueued($export->getKey())) {
                    return;
                }

                $disk = $export->getFileDisk();
                $directory = $export->getFileDirectory();

                if (! $disk->exists($directory)) {
                    return;
                }

                $prunedExports++;

                if (! $dryRun) {
                    $disk->deleteDirectory($directory);
                }
            });

        return [
            'exports' => $prunedExports,
            'notifications' => $this->expireNotifications($dryRun),
        ];
    }

    /**
     * İndirme linki süresi dolmuş (veya kaydı olmayan) bir export'u gösteren bildirimleri günceller.
     */
    protected function expireNotifications(bool $dryRun): int
    {
        $updated = 0;

        DatabaseNotification::query()
            ->where('data', 'like', '%exports%download%')
            ->orderBy('id')
            ->each(function (DatabaseNotification $notification) use ($dryRun, &$updated): void {
                $exportId = static::exportIdFromNotification($notification->data);

                if ($exportId === null) {
                    return;
                }

                $export = Export::query()->find($exportId);

                if ($export !== null && ! static::isExpired($export)) {
                    return;
                }

                $updated++;

                if (! $dryRun) {
                    $notification->forceFill(['data' => [
                        ...$notification->data,
                        'actions' => [],
                        'title' => __('ui.export_expired_title'),
                        'body' => __('ui.export_expired_body', ['days' => static::DAYS]),
                        'icon' => 'heroicon-o-archive-box-x-mark',
                        'iconColor' => 'gray',
                        'status' => null,
                    ]])->save();
                }
            });

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function exportIdFromNotification(array $data): ?int
    {
        foreach ($data['actions'] ?? [] as $action) {
            if (preg_match('#/filament/exports/(\d+)/download#', (string) ($action['url'] ?? ''), $matches)) {
                return (int) $matches[1];
            }
        }

        return null;
    }
}
