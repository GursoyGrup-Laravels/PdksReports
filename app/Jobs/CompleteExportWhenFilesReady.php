<?php

namespace App\Jobs;

use Filament\Actions\Exports\Enums\Contracts\ExportFormat as ExportFormatContract;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Jobs\ExportCompletion;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Filament, csv ve xlsx birlikte seçiliyken "tamamlandı" bildirimini xlsx hazırlanmadan gönderir;
 * kullanıcı o arada indirmeye basarsa indirme yarıda kopar. Burada önce xlsx dosyası yazılır,
 * export ancak tüm dosyalar hazır olunca tamamlanmış sayılır ve bildirim gider.
 */
class CompleteExportWhenFilesReady extends ExportCompletion
{
    public function handle(): void
    {
        if (in_array(ExportFormat::Xlsx, $this->formats, true)) {
            app(CreateXlsxFile::class, [
                'export' => $this->export,
                'columnMap' => $this->columnMap,
                'options' => $this->options,
            ])->handle();
        }

        $this->export->touch('completed_at');

        if (! $this->export->user instanceof Authenticatable) {
            return;
        }

        $hasRows = $this->export->successful_rows > 0;

        $notification = Notification::make()
            ->title($this->exporter::getCompletedNotificationTitle($this->export))
            ->body($this->exporter::getCompletedNotificationBody($this->export))
            ->icon($hasRows ? 'heroicon-o-document-check' : 'heroicon-o-document-minus')
            ->iconColor($hasRows ? 'success' : 'danger')
            ->actions($hasRows ? array_map(
                fn (ExportFormatContract $format): NotificationAction => $this->downloadAction($format),
                $this->formats,
            ) : []);

        if (($this->connection === 'sync') || (blank($this->connection) && (config('queue.default') === 'sync'))) {
            $notification->persistent()->send();

            return;
        }

        $notification->sendToDatabase($this->export->user, isEventDispatched: true);
    }

    protected function downloadAction(ExportFormatContract $format): NotificationAction
    {
        return NotificationAction::make("download_{$format->value}")
            ->label(__("ui.export_download_{$format->value}"))
            ->button()
            ->size('sm')
            ->icon('heroicon-m-arrow-down-tray')
            ->url(route('filament.exports.download', ['export' => $this->export, 'format' => $format], absolute: false), shouldOpenInNewTab: true)
            ->markAsRead();
    }
}
