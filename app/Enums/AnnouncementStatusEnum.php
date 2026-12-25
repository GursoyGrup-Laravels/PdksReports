<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AnnouncementStatusEnum: string implements HasColor, HasLabel
{
    case Published = 'published';
    case Scheduled = 'scheduled';
    case Ended = 'ended';
    case Off = 'off';

    public function getLabel(): string
    {
        return __('ui.announcement_status_'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Published => 'success',
            self::Scheduled => 'info',
            self::Ended, self::Off => 'gray',
        };
    }
}
