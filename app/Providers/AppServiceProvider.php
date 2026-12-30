<?php

namespace App\Providers;

use App\Filament\Exports\Downloaders\PreparedXlsxDownloader;
use App\Filament\Exports\Downloaders\RetainedCsvDownloader;
use App\Jobs\CompleteExportWhenFilesReady;
use App\Jobs\CreateXlsxFileOnce;
use App\Models\User;
use App\Policies\ExportPolicy;
use App\Services\PasswordLinkService;
use App\Services\TcNoCheck;
use App\Services\UserActivityService;
use BezhanSalleh\FilamentLanguageSwitch\LanguageSwitch;
use Filament\Actions\Exports\Downloaders\CsvDownloader;
use Filament\Actions\Exports\Downloaders\XlsxDownloader;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Jobs\ExportCompletion;
use Filament\Actions\Exports\Models\Export;
use Filament\Infolists\Infolist;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(XlsxDownloader::class, PreparedXlsxDownloader::class);
        $this->app->bind(CsvDownloader::class, RetainedCsvDownloader::class);
        $this->app->bind(ExportCompletion::class, CompleteExportWhenFilesReady::class);
        $this->app->bind(CreateXlsxFile::class, CreateXlsxFileOnce::class);
        $this->app->scoped(TcNoCheck::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //        LanguageSwitch::configureUsing(function (LanguageSwitch $switch) {
        //            $switch
        //                ->locales(['fr', 'ar']); // also accepts a closure
        //        });

        Table::$defaultDateTimeDisplayFormat = 'd.m.Y H:i';
        Table::$defaultDateDisplayFormat = 'd.m.Y';
        Table::$defaultCurrency = 'TRY';

        Table::configureUsing(fn (Table $table): Table => $table
            ->searchDebounce('200ms')
            ->filtersTriggerAction(fn (Action $action): Action => $action->button()->label(__('ui.filter_button')))
            ->toggleColumnsTriggerAction(fn (Action $action): Action => $action->button()->label(__('ui.columns_button'))));

        Gate::policy(Export::class, ExportPolicy::class);

        // Davet ertesi gün de açılabilsin; "Şifremi unuttum" bağlantısının imzası daha kısa sürelidir
        config(['auth.passwords.users.expire' => PasswordLinkService::INVITE_HOURS * 60]);
        PasswordRule::defaults(fn (): PasswordRule => PasswordRule::min(10)->mixedCase()->numbers());

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                app(UserActivityService::class)->signedOut($event->user);
            }
        });

        // İK ekranı Çalışanlarım izinlerini kullanır; rol formunda ikinci bir izin satırı açılmasın.
        config()->push('filament-shield.exclude.resources', 'DepartmentStaffResource');
        // Bu kartların izni "Ek izinler"dedir ya da herkese açıktır, rol formunda ikinci bir kutu açılmasın
        config()->push('filament-shield.exclude.widgets', 'OnlineUsers');
        config()->push('filament-shield.exclude.widgets', 'SystemStatus');
        config()->push('filament-shield.exclude.widgets', 'TodaySummary');

        Infolist::$defaultCurrency = 'TRY';
        Infolist::$defaultDateTimeDisplayFormat = 'd.m.Y H:i';

        Number::useLocale('tr');
        Number::useCurrency('TRY');

        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        FilamentView::registerRenderHook(
            'panels::body.end',
            fn (): string => Blade::render('
        <audio id="notification-sound" src="{{ asset(\'sounds/export-notification.wav\') }}" preload="auto"></audio>
        <script>
            // Tarayıcı autoplay kilidini aç
            document.addEventListener("click", function unlockAudio() {
                const audio = document.getElementById("notification-sound");
                audio.play().then(() => {
                    audio.pause();
                    audio.currentTime = 0;
                }).catch(() => {});
                document.removeEventListener("click", unlockAudio);
            }, { once: true });

            document.addEventListener("DOMContentLoaded", () => {
                const observer = new MutationObserver((mutations) => {
                    mutations.forEach((mutation) => {
                        mutation.addedNodes.forEach((node) => {
                            if (node.nodeType === 1 && node.classList && node.classList.contains("fi-no-notification")) {
                                setTimeout(() => {
                                    const title = node.querySelector("[class*=\'title\']");
                                    if (title && title.textContent.trim().includes("Tamamlandı")) {
                                        document.getElementById("notification-sound").play();
                                    }
                                }, 300);
                            }
                        });
                    });
                });

                observer.observe(document.body, {
                    childList: true,
                    subtree: true
                });
            });
        </script>
    '),
        );
    }
}
