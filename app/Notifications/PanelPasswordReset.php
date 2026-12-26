<?php

namespace App\Notifications;

use App\Services\PasswordLinkService;

class PanelPasswordReset extends PasswordLink
{
    protected function subject(): string
    {
        return __('ui.mail_reset_subject');
    }

    protected function intro(): string
    {
        return __('ui.mail_reset_intro');
    }

    protected function validHours(): int
    {
        return PasswordLinkService::RESET_HOURS;
    }
}
