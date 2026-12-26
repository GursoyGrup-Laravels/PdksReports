<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Livewire istekleri (giriş, bildirim yoklaması) bu gruptan geçer; panel sayfaları DashboardPanelProvider'dan
        // Şifre değişince eski oturumların açık ekranları ve Excel indirme adresleri de çalışmaz
        $middleware->web(append: [\Filament\Http\Middleware\AuthenticateSession::class, \App\Http\Middleware\RecordUserActivity::class]);
    })
    ->withSchedule(callback: function (\Illuminate\Console\Scheduling\Schedule $schedule): void {
        $schedule->command('report:daily')
            ->everyFiveMinutes()
            ->timezone(timezone: config('app.timezone', 'UTC'))
            ->onSuccess(callback: function (): void {
                info(message: 'Rapor senkronizasyonu başarıyla tamamlandı.');
            })
            ->onFailure(callback: function (): void {
                info(message: 'Rapor senkronizasyonu başarısız oldu.');
            });

        $schedule->command('reports:sync-recent')
            ->dailyAt('03:30')
            ->withoutOverlapping()
            ->timezone(config('app.timezone', 'UTC'))
            ->onSuccess(function () {
                info('Son 9 gün tamamlama başarıyla tamamlandı.');
            })
            ->onFailure(function () {
                info('Son 9 gün tamamlama başarısız oldu.');
            });

        $schedule->command('exports:prune')
            ->dailyAt('04:00')
            ->timezone(config('app.timezone', 'UTC'))
            ->withoutOverlapping();

        $schedule->command('system:check')
            ->cron('3-59/5 * * * *')
            ->timezone(config('app.timezone', 'UTC'))
            ->withoutOverlapping(10);

        // İşten ayrılanın panel erişimi buna bağlı; rapor senkronuyla aynı dakikaya denk gelmez
        $schedule->command('employee:daily')
            ->cron('7,22,37,52 * * * *')
            ->timezone(config('app.timezone', 'UTC'))
            ->onSuccess(function () {
                info('Personel veri senkronizasyonu başarıyla tamamlandı.');
            })
            ->onFailure(function () {
                info('Personel veri senkronizasyonu başarısız oldu.');
            });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
