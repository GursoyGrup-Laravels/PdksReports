<?php

namespace App\Jobs;

use Filament\Actions\Exports\Jobs\CreateXlsxFile;

/**
 * Xlsx dosyası zaten yazılmışsa (tamamlama işinde hazırlandıysa) yeniden üretmez.
 */
class CreateXlsxFileOnce extends CreateXlsxFile
{
    public function handle(): void
    {
        $path = $this->export->getFileDirectory().DIRECTORY_SEPARATOR.$this->export->file_name.'.xlsx';

        if ($this->export->getFileDisk()->exists($path)) {
            return;
        }

        parent::handle();
    }
}
