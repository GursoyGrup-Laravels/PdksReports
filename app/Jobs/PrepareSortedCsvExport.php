<?php

namespace App\Jobs;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use Filament\Actions\Exports\Jobs\PrepareCsvExport;

/**
 * Filament, birden fazla kolona göre sıralanan export'ları her 100 kayıtta tüm sonucu yeniden
 * sıralayarak hazırlar; büyük aralıklarda bu saatler sürer ve kuyruğu tıkar. Burada sıralı
 * kayıt numaraları tek sorguda alınır, dosya aynı sırayla yazılır.
 */
class PrepareSortedCsvExport extends PrepareCsvExport
{
    public function handle(): void
    {
        if ($this->records === null) {
            $query = EloquentSerializeFacade::unserialize($this->query);
            $model = $query->getModel();

            $this->records = $query->toBase()
                ->select($model->getQualifiedKeyName())
                ->orderBy($model->getQualifiedKeyName())
                ->limit($this->export->total_rows)
                ->pluck($model->getKeyName())
                ->all();
        }

        parent::handle();
    }
}
