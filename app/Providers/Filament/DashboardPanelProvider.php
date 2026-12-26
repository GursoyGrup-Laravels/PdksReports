<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\ChoosePassword;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Http\Middleware\RecordUserActivity;
use App\Filament\Widgets\VehicleOverview;
use App\Filament\Widgets\VisitorCardOverview;
use Filament\Http\Middleware\Authenticate;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Filament\SpatieLaravelTranslatablePlugin;

class DashboardPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('dashboard')
            ->path('')
            ->login(Login::class)
            ->passwordReset(RequestPasswordReset::class, ChoosePassword::class)
            ->routes(fn () => Route::get('/sifre-belirle', ChoosePassword::class)->name('password.choose'))
            ->profile(EditProfile::class)
            ->userMenuItems([
                'profile' => \Filament\Navigation\MenuItem::make()
                    ->label(fn (): string => auth()->user()->name),
            ])
            ->colors([
                'primary' => Color::hex('#2456a6'),
                'gray' => Color::Slate,
            ])
            ->brandLogo(fn (): View => view('filament.components.brand'))
            ->brandLogoHeight('3rem')
            ->favicon(fn (): string => asset('favicon.png'))
            ->sidebarWidth('19rem')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(MaxWidth::ScreenTwoExtraLarge)
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): View => view('filament.components.panel-head'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => auth()->check() ? Blade::render('@livewire(\App\Livewire\PanelAnnouncement::class)') : '',
            )
            ->databaseNotifications()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([

            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                RecordUserActivity::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
//                SpatieLaravelTranslatablePlugin::make()
//                ->defaultLocales(['fr', 'ar']),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
