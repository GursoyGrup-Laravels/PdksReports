<?php

namespace App\Notifications;

use App\Services\PasswordLinkService;

class PanelInvitation extends PasswordLink
{
    protected function subject(): string
    {
        return __('ui.mail_invite_subject');
    }

    protected function intro(): string
    {
        return __('ui.mail_invite_intro');
    }

    protected function validHours(): int
    {
        return PasswordLinkService::INVITE_HOURS;
    }
}
