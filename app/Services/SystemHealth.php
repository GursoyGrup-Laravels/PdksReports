<?php

namespace App\Services;

use App\Enums\PanelAccessEnum;
use App\Enums\SystemCheckEnum;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Otomatik işlerin çalışıp çalışmadığını izler ve durduğunda haber verir. Yan iştir: kendi hatası
 * izlediği işi hiçbir zaman durdurmaz.
 *
 * @phpstan-type Status array{check: SystemCheckEnum, broken: bool, last_success_at: ?Carbon, reason: ?string, advice: ?string}
 */
class SystemHealth
{
    public const PERMISSION = 'receive_system_alerts';

    public const REMIND_AFTER_HOURS = 24;

    /**
     * Çalışan bir iş bu süre bitmediyse kuyruk servisi yarıda kalmış sayılır; en uzun iş 25 dakikadır.
     */
    private const LONGEST_JOB_MINUTES = 30;

    private const RAN_KEY = 'system_check_ran';

    public static function succeeded(SystemCheckEnum $check): void
    {
        rescue(fn () => static::write($check, ['last_success_at' => now()]));
    }

    public static function failed(SystemCheckEnum $check, \Throwable|string $error): void
    {
        $reason = is_string($error) ? $error : static::describe($error);

        rescue(function () use ($check, $reason): void {
            Log::error('Otomatik iş başarısız', ['is' => $check->value, 'sebep' => $reason]);
            static::write($check, ['last_failure_at' => now(), 'last_error' => Str::limit($reason, 480)]);
        });
    }

    /**
     * Liste boş geldiğinde hata oluşmaz ama günün verisi de gelmemiştir; sabah ilk okutmalardan önce boş olabilir.
     */
    public static function reportsReceived(int $count): void
    {
        $count === 0 && now()->hour >= 9
            ? static::failed(SystemCheckEnum::Reports, __('ui.system_reason_empty'))
            : static::succeeded(SystemCheckEnum::Reports);
    }

    /**
     * @return Collection<int, Status>
     */
    public static function statuses(): Collection
    {
        $now = now();

        DB::table('system_checks')->insertOrIgnore(array_map(
            fn (SystemCheckEnum $check): array => ['name' => $check->value, 'created_at' => $now],
            SystemCheckEnum::cases(),
        ));
        $rows = DB::table('system_checks')->get()->keyBy('name');

        return collect(SystemCheckEnum::cases())->map(fn (SystemCheckEnum $check): array => $check === SystemCheckEnum::ExportQueue
            ? static::queueStatus($check)
            : static::jobStatus($check, $rows->get($check->value)));
    }

    /**
     * Durumu denetler, gereken mailleri gönderir. Mail gönderilemezse uyarı verilmiş sayılmaz, sonraki turda yeniden denenir.
     */
    public static function run(): void
    {
        Cache::put(self::RAN_KEY, true, now()->addMinutes(12));

        Cache::lock('system_check', 240)->get(function (): void {
            $alertedAt = DB::table('system_checks')->pluck('alerted_at', 'name');
            $remindBefore = now()->subHours(self::REMIND_AFTER_HOURS);

            $groups = static::statuses()->groupBy(function (array $status) use ($alertedAt, $remindBefore): string {
                $alerted = $alertedAt->get($status['check']->value);

                return match (true) {
                    $status['broken'] && $alerted === null => SystemAlert::BROKEN,
                    $status['broken'] && Carbon::parse($alerted)->lte($remindBefore) => SystemAlert::REMINDER,
                    ! $status['broken'] && $alerted !== null => SystemAlert::FIXED,
                    default => '',
                };
            })->forget('');

            foreach ($groups as $kind => $statuses) {
                if (static::send(new SystemAlert($kind, $statuses->values()->all()))) {
                    DB::table('system_checks')
                        ->whereIn('name', $statuses->map(fn (array $status): string => $status['check']->value))
                        ->update(['alerted_at' => $kind === SystemAlert::FIXED ? null : now()]);
                }
            }
        });
    }

    /**
     * Denetimi zamanlayıcı yapar; zamanlayıcının kendisi durursa panelde gezinen ilk kullanıcının isteği yapar.
     */
    public static function runIfSchedulerStopped(): void
    {
        rescue(function (): void {
            if (Cache::add(self::RAN_KEY, true, now()->addMinutes(12))) {
                app()->terminating(fn () => rescue(fn () => static::run()));
            }
        });
    }

    /**
     * Uyarı rolündeki aktif kullanıcılar; hiç yoksa uyarı kaybolmasın diye aktif süper adminler.
     *
     * @return Collection<int, User>
     */
    public static function recipients(): Collection
    {
        $active = fn (\Closure $role): Collection => User::query()
            ->with('employee')
            ->whereHas('roles', $role)
            ->get()
            ->filter(fn (User $user): bool => $user->panelAccess() === PanelAccessEnum::Open)
            ->values();

        $chosen = $active(fn (Builder $query): Builder => $query->whereHas('permissions', fn (Builder $query): Builder => $query->where('name', self::PERMISSION)));

        return $chosen->isNotEmpty() ? $chosen : $active(fn (Builder $query): Builder => $query->where('name', 'super_admin'));
    }

    private static function send(SystemAlert $alert): bool
    {
        $sent = false;

        foreach (static::recipients() as $user) {
            try {
                $user->notify($alert);
                $sent = true;
            } catch (\Throwable $e) {
                Log::error('Sistem uyarısı gönderilemedi', ['kullanici' => $user->id, 'hata' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function write(SystemCheckEnum $check, array $values): void
    {
        DB::table('system_checks')->upsert(
            [['name' => $check->value, 'created_at' => now(), ...$values]],
            ['name'],
            array_keys($values),
        );
    }

    /**
     * @return Status
     */
    private static function jobStatus(SystemCheckEnum $check, object $row): array
    {
        $success = $row->last_success_at ? Carbon::parse($row->last_success_at) : null;
        $failure = $row->last_failure_at ? Carbon::parse($row->last_failure_at) : null;
        $deadline = now()->subMinutes($check->allowedMinutes());
        $lastRunFailed = $failure !== null && ($success === null || $failure->gt($success));

        $broken = ($success ?? Carbon::parse($row->created_at))->lt($deadline) || ($check->runsNightly() && $lastRunFailed);
        $isTrying = $lastRunFailed && $failure->gte($deadline);

        return [
            'check' => $check,
            'broken' => $broken,
            'last_success_at' => $success,
            'reason' => $broken ? ($isTrying ? $row->last_error : __('ui.system_reason_not_running')) : null,
            'advice' => match (true) {
                ! $broken => null,
                ! $isTrying => __('ui.system_advice_scheduler'),
                $check->readsFromPdks() => __('ui.system_advice_pdks'),
                default => __('ui.system_advice_developer'),
            },
        ];
    }

    /**
     * @return Status
     */
    private static function queueStatus(SystemCheckEnum $check): array
    {
        $connection = config('queue.connections.'.config('queue.default'));
        $waiting = 0;
        $minutes = 0;

        if ($connection['driver'] === 'database') {
            $jobs = fn () => DB::connection($connection['connection'] ?? null)->table($connection['table']);
            $late = now()->subMinutes($check->allowedMinutes())->getTimestamp();
            $isWorking = $jobs()->where('reserved_at', '>=', now()->subMinutes(self::LONGEST_JOB_MINUTES)->getTimestamp())->exists();

            if (! $isWorking) {
                $waiting = $jobs()->where('available_at', '<=', $late)->count();
                $minutes = $waiting ? intdiv(now()->getTimestamp() - (int) $jobs()->min('available_at'), 60) : 0;
            }
        }

        return [
            'check' => $check,
            'broken' => $waiting > 0,
            'last_success_at' => null,
            'reason' => $waiting ? __('ui.system_reason_queue', ['count' => $waiting, 'minutes' => $minutes]) : null,
            'advice' => $waiting ? __('ui.system_advice_queue') : null,
        ];
    }

    /**
     * Veritabanı hatasının metni kişisel veri taşıyabilir; maile yalnızca kodu yazılır.
     */
    private static function describe(\Throwable $error): string
    {
        return match (true) {
            $error instanceof ConnectionException => __('ui.system_reason_connection'),
            $error instanceof QueryException => __('ui.system_reason_database', ['code' => $error->getCode()]),
            default => Str::limit($error->getMessage(), 300),
        };
    }
}
