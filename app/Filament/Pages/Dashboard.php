<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function getHeading(): string
    {
        return __('ui.dashboard_greeting', ['name' => auth()->user()->name]);
    }

    public function getSubheading(): ?string
    {
        return now()->translatedFormat('j F Y, l');
    }
}
