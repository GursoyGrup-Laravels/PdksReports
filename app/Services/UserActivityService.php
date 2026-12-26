<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcının paneldeki son hareketini yazar. Yan bilgidir: yazılamazsa hata kaydedilir, panel çalışmaya devam eder.
 */
class UserActivityService
{
    public const WRITE_EVERY_SECONDS = 20;

    private const SESSION_KEY = 'panel_last_seen';

    /**
     * Aynı oturumdan en fazla WRITE_EVERY_SECONDS saniyede bir yazar.
     */
    public function seen(User $user): void
    {
        [$userId, $time] = session(self::SESSION_KEY, [null, 0]);

        if ($userId === $user->id && now()->getTimestamp() - $time < self::WRITE_EVERY_SECONDS) {
            return;
        }

        session()->put(self::SESSION_KEY, [$user->id, now()->getTimestamp()]);
        $this->write($user, false);
        SystemHealth::runIfSchedulerStopped();
    }

    public function signedOut(User $user): void
    {
        $this->write($user, true);
    }

    private function write(User $user, bool $signedOut): void
    {
        rescue(fn () => DB::table('user_activities')->upsert(
            [['user_id' => $user->id, 'last_seen_at' => now(), 'signed_out' => $signedOut]],
            ['user_id'],
            ['last_seen_at', 'signed_out'],
        ));
    }
}
