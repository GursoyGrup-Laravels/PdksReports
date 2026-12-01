<?php

namespace App\Filament\Exports\Downloaders;

use Filament\Actions\Exports\Downloaders\CsvDownloader;
use Filament\Actions\Exports\Models\Export;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Saklama süresi dolup dosyaları silinen export için 404 yerine açıklama gösterir.
 */
class RetainedCsvDownloader extends CsvDownloader
{
    public function __invoke(Export $export): StreamedResponse
    {
        if (! $export->getFileDisk()->exists($export->getFileDirectory())) {
            return DownloadPage::expired();
        }

        return parent::__invoke($export);
    }
}
