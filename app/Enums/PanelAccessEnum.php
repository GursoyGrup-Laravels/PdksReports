<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum PanelAccessEnum: string implements HasColor, HasIcon, HasLabel
{
    case Open = 'open';
    case Pending = 'pending';
    case Closed = 'closed';

    public function getLabel(): string
    {
        return __('ui.panel_access_'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'success',
            self::Pending => 'warning',
            self::Closed => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Open => 'heroicon-o-lock-open',
            self::Pending => 'heroicon-o-exclamation-triangle',
            self::Closed => 'heroicon-o-lock-closed',
        };
    }

    public function allowsLogin(): bool
    {
        return $this !== self::Closed;
    }
}
