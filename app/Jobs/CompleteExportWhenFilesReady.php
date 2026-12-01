<?php

namespace App\Jobs;

use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Jobs\ExportCompletion;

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

        parent::handle();
    }
}
