<?php

namespace App\Filament\Pages\Auth;

use App\Services\PasswordLinkService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;

use function Illuminate\Support\defer;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    /**
     * Hangi e-postanın kayıtlı olduğu anlaşılmasın diye hesap olsun olmasın ekran aynı davranır; bağlantı
     * cevap gönderildikten sonra hazırlanır, böylece süre de ele vermez.
     */
    public function request(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $email = (string) $this->form->getState()['email'];

        defer(fn () => app(PasswordLinkService::class)->sendResetLink($email));

        Notification::make()->title(__('ui.reset_sent'))->body(__('ui.reset_sent_body'))->success()->persistent()->send();
        $this->form->fill();
    }
}
