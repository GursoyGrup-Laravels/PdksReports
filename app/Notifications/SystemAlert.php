<?php

namespace App\Notifications;

use App\Enums\PanelAccessEnum;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Duran veya düzelen otomatik işi bildirir. Kuyruğun kendisi durmuş olabileceği için bilerek ShouldQueue değildir.
 */
class SystemAlert extends Notification
{
    public const BROKEN = 'broken';

    public const REMINDER = 'reminder';

    public const FIXED = 'fixed';

    /**
     * @param  list<array{check: \App\Enums\SystemCheckEnum, broken: bool, last_success_at: ?\Illuminate\Support\Carbon, reason: ?string, advice: ?string}>  $statuses
     */
    public function __construct(public readonly string $kind, public readonly array $statuses) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->panelAccess() === PanelAccessEnum::Open ? ['mail'] : [];
    }

    /**
     * Konu satırı tek başına hangi işin durduğunu söyler.
     */
    public function subject(): string
    {
        return __("ui.system_mail_subject_{$this->kind}", ['text' => $this->summary()]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject())
            ->view('mail.system-alert', [
                'heading' => $this->summary(),
                'kind' => $this->kind,
                'name' => $notifiable->name,
                'statuses' => $this->statuses,
                'panelUrl' => rtrim((string) config('app.url'), '/'),
            ]);
    }

    private function summary(): string
    {
        $isFixed = $this->kind === self::FIXED;

        if (count($this->statuses) === 1) {
            return $isFixed ? $this->statuses[0]['check']->fixed() : $this->statuses[0]['check']->problem();
        }

        return __($isFixed ? 'ui.system_mail_many_fixed' : 'ui.system_mail_many_broken', [
            'count' => count($this->statuses),
            'names' => implode(', ', array_map(fn (array $status): string => $status['check']->label(), $this->statuses)),
        ]);
    }
}
