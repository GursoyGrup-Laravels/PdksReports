<?php

namespace App\Filament\Exports\Concerns;

use App\Services\ExportRetention;
use Filament\Actions\Exports\Models\Export;

/**
 * Export tamamlandığında gönderilen bildirimin başlığı ve metni.
 */
trait HasReadyNotification
{
    public static function getCompletedNotificationTitle(Export $export): string
    {
        return $export->successful_rows > 0
            ? __('ui.export_ready_title')
            : __('ui.export_failed_title');
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $lines = [
            __('ui.export_ready_rows', ['count' => static::formatCount((int) $export->successful_rows)])
                .' · '.__('ui.export_ready_until', [
                    'date' => ExportRetention::expiresAt($export)->locale(app()->getLocale())->translatedFormat('j F Y'),
                ]),
        ];

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $lines[] = __('ui.export_failed_rows', ['count' => static::formatCount($failedRowsCount)]);
        }

        return implode('<br>', $lines);
    }

    protected static function formatCount(int $count): string
    {
        return number_format($count, 0, ',', '.');
    }
}
