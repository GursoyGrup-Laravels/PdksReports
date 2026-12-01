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
 * hazır dosya verilir; hazır değilse kendini yenileyen bir "hazırlanıyor" sayfası gösterilir.
 */
class PreparedXlsxDownloader extends XlsxDownloader
{
    public const REFRESH_SECONDS = 10;

    public function __invoke(Export $export): StreamedResponse
    {
        $disk = $export->getFileDisk();
        $directory = $export->getFileDirectory();

        if (! $disk->exists($directory)) {
            abort(404);
        }

        if ($disk->exists($directory.DIRECTORY_SEPARATOR.$export->file_name.'.xlsx')) {
            return parent::__invoke($export);
        }

        $this->queueFileCreation($export);

        return response()->stream(function (): void {
            echo $this->preparingPage();
        }, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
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

    protected function preparingPage(): string
    {
        $title = e(__('ui.xlsx_preparing_title'));
        $body = e(__('ui.xlsx_preparing_body'));
        $seconds = static::REFRESH_SECONDS;

        return <<<HTML
            <!doctype html>
            <html lang="tr">
            <head>
                <meta charset="utf-8">
                <meta http-equiv="refresh" content="{$seconds}">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>{$title}</title>
            </head>
            <body style="font-family: system-ui, sans-serif; display: flex; min-height: 90vh; align-items: center; justify-content: center; color: #1f2937;">
                <div style="max-width: 32rem; text-align: center;">
                    <h1 style="font-size: 1.25rem;">{$title}</h1>
                    <p>{$body}</p>
                </div>
            </body>
            </html>
            HTML;
    }
}
