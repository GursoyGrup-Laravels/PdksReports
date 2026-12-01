<?php

namespace App\Filament\Exports\Downloaders;

use App\Filament\Actions\ExportGuard;
use Filament\Actions\Exports\Downloaders\XlsxDownloader;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Filament, xlsx dosyası kuyrukta henüz hazırlanmamışken indirmeye basılırsa dosyayı istek içinde
 * üretmeye çalışır; büyük export'larda PHP süre sınırına takılıp indirme yarıda kopar. Burada yalnızca
 * hazır dosya verilir; hazır değilse kendini yenileyen bir "hazırlanıyor" sayfası, dosyaları
 * saklama süresi dolup silinmişse açıklama gösterilir.
 */
class PreparedXlsxDownloader extends XlsxDownloader
{
    public const REFRESH_SECONDS = 10;

    public function __invoke(Export $export): StreamedResponse
    {
        $disk = $export->getFileDisk();
        $directory = $export->getFileDirectory();

        if (! $disk->exists($directory)) {
            return DownloadPage::expired();
        }

        if ($disk->exists($directory.DIRECTORY_SEPARATOR.$export->file_name.'.xlsx')) {
            return parent::__invoke($export);
        }

        $this->queueFileCreation($export);

        return DownloadPage::make(
            __('ui.xlsx_preparing_title'),
            __('ui.xlsx_preparing_body'),
            static::REFRESH_SECONDS,
        );
    }

    /**
     * Dosyayı hazırlayacak iş kuyrukta yoksa (eski veya düşmüş export) bir kez kuyruğa ekler.
     */
    protected function queueFileCreation(Export $export): void
    {
        if ($export->completed_at === null || ExportGuard::isQueued($export->getKey())) {
            return;
        }

        if (Cache::add("export-xlsx:{$export->getKey()}", true, now()->addMinutes(10))) {
            CreateXlsxFile::dispatch($export, []);
        }
    }
}
