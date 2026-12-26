<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Şifre belirleme bağlantısı; şifrenin kendisi hiçbir zaman e-postayla gitmez. Bağlantı kuyruk tablosuna
 * yazılmasın diye bilerek ShouldQueue değildir.
 */
abstract class PasswordLink extends Notification
{
    public function __construct(private readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->panelAccess()->allowsLogin() ? ['mail'] : [];
    }

    abstract protected function subject(): string;

    abstract protected function intro(): string;

    abstract protected function validHours(): int;

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject())
            ->view('mail.password-link', [
                'heading' => $this->subject(),
                'intro' => $this->intro(),
                'name' => $notifiable->name,
                'email' => $notifiable->email,
                'url' => $this->url($notifiable),
                'panelUrl' => $this->root(),
                'hours' => $this->validHours(),
            ]);
    }

    /**
     * Adres isteğin Host başlığından değil APP_URL'den kurulur; aksi halde bağlantı başka bir siteye
     * yönlendirilebilir. İmza yalnızca yolu kapsar, vekil sunucunun http/https farkından etkilenmez.
     */
    public function url(User $user): string
    {
        return $this->root().URL::temporarySignedRoute(
            'filament.dashboard.password.choose',
            now()->addHours($this->validHours()),
            ['email' => $user->getEmailForPasswordReset(), 'token' => $this->token],
            absolute: false,
        );
    }

    private function root(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}
