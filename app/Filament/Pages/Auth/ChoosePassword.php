<?php

namespace App\Filament\Pages\Auth;

use App\Services\PasswordLinkService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Component;
use Filament\Http\Responses\Auth\Contracts\PasswordResetResponse;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\PasswordReset\ResetPassword;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Davetteki ve "Şifremi unuttum" e-postasındaki bağlantının açtığı ekran.
 */
class ChoosePassword extends ResetPassword
{
    public function mount(?string $email = null, ?string $token = null): void
    {
        $email = request()->query('email');
        $token = request()->query('token');

        if (! request()->hasValidRelativeSignature()
            || ! is_string($email)
            || ! is_string($token)
            || ! app(PasswordLinkService::class)->isUsable($email, $token)) {
            $this->refuse();

            return;
        }

        parent::mount($email, $token);
    }

    public function resetPassword(): ?PasswordResetResponse
    {
        if (! app(PasswordLinkService::class)->isUsable((string) $this->email, (string) $this->token)) {
            $this->refuse();

            return null;
        }

        return parent::resetPassword();
    }

    /**
     * Şifre kuralını tutturamayan kişi iki denemede kilitlenmesin; bağlantı zaten tahmin edilemez.
     */
    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null): void
    {
        parent::rateLimit(10, $decaySeconds, $method ?? 'resetPassword', $component);
    }

    private function refuse(): void
    {
        Notification::make()->title(__('ui.password_link_invalid'))->body(__('ui.password_link_invalid_body'))->danger()->persistent()->send();

        $this->redirect(Filament::getRequestPasswordResetUrl());
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->label(__('ui.new_password'))
            ->validationAttribute(__('ui.password'))
            ->helperText(__('ui.password_rules'));
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return parent::getPasswordConfirmationFormComponent()->label(__('ui.new_password_confirmation'));
    }

    public function getTitle(): string|Htmlable
    {
        return __('ui.choose_password');
    }

    public function getHeading(): string|Htmlable
    {
        return __('ui.choose_password');
    }

    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()->label(__('ui.choose_password_submit'));
    }
}
