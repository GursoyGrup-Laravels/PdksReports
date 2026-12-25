<?php

namespace App\Jobs;

use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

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

        app()->bind(Writer::class, fn (): Writer => new Writer($this->writerOptions()));

        try {
            parent::handle();
        } finally {
            app()->offsetUnset(Writer::class);
        }
    }

    /**
     * Sütunlar açılınca okunur genişlikte gelsin; içerik ve sıra değişmez.
     */
    private function writerOptions(): Options
    {
        $options = new Options;

        foreach (array_keys($this->columnMap) as $index => $name) {
            $options->setColumnWidth(match (true) {
                str_ends_with($name, 'full_name'), str_ends_with($name, 'user.name') => 32,
                str_ends_with($name, 'department_name'), str_ends_with($name, 'position_name') => 34,
                default => 16,
            }, $index + 1);
        }

        return $options;
    }
}
