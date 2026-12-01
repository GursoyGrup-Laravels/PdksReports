<?php

namespace App\Filament\Exports\Downloaders;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * İndirme linki dosya yerine bilgi gösterdiğinde (hazırlanıyor, süresi doldu) açılan sade sayfa.
 */
class DownloadPage
{
    public static function make(string $title, string $body, ?int $refreshSeconds = null, int $status = 200): StreamedResponse
    {
        $title = e($title);
        $body = e($body);
        $refresh = $refreshSeconds === null ? '' : '<meta http-equiv="refresh" content="'.$refreshSeconds.'">';

        $html = <<<HTML
            <!doctype html>
            <html lang="tr">
            <head>
                <meta charset="utf-8">
                {$refresh}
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

        return response()->stream(function () use ($html): void {
            echo $html;
        }, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public static function expired(): StreamedResponse
    {
        return static::make(
            __('ui.export_expired_title'),
            __('ui.export_expired_body', ['days' => \App\Services\ExportRetention::DAYS]),
            status: 410,
        );
    }
}
