<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PanelInvitation;
use App\Notifications\PanelPasswordReset;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PasswordLinkService
{
    public const INVITE_HOURS = 48;

    public const RESET_HOURS = 1;

    /**
     * Yeni hesaba, şifresini kendisinin belirleyeceği bağlantıyı gönderir.
     */
    public function invite(User $user): bool
    {
        $user->forceFill(['invited_at' => now()])->save();

        // Yeni açılan kayıtta veritabanının verdiği değerler (durum) henüz okunmamıştır
        return $this->send($user->refresh());
    }

    /**
     * Şifresini henüz belirlememiş kişiye daveti, diğerlerine kısa süreli yenileme bağlantısını gönderir.
     */
    public function send(User $user): bool
    {
        if (! $user->panelAccess()->allowsLogin()) {
            return false;
        }

        try {
            $token = Password::broker('users')->createToken($user);
            $user->notify($user->invited_at ? new PanelInvitation($token) : new PanelPasswordReset($token));
        } catch (\Throwable $exception) {
            Log::error('Şifre bağlantısı gönderilemedi.', ['user_id' => $user->id, 'exception' => $exception->getMessage()]);

            return false;
        }

        return true;
    }

    /**
     * "Şifremi unuttum". Hesabın varlığı anlaşılmasın diye sonuç döndürmez; bir adrese e-posta
     * yağdırılamasın diye adres başına saatte en çok 5 istek işlenir.
     */
    public function sendResetLink(string $email): void
    {
        RateLimiter::attempt('sifre-baglantisi:'.sha1(Str::lower($email)), 5, function () use ($email): void {
            $user = User::query()->where('email', $email)->first();

            if ($user && ! Password::broker('users')->getRepository()->recentlyCreatedToken($user)) {
                $this->send($user);
            }
        }, 3600);
    }

    public function isUsable(string $email, string $token): bool
    {
        $user = User::query()->where('email', $email)->first();

        return $user !== null
            && $user->panelAccess()->allowsLogin()
            && Password::broker('users')->tokenExists($user, $token);
    }
}
