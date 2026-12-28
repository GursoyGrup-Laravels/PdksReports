<?php

namespace App\Services;

use App\Enums\PanelAccessEnum;
use App\Enums\SystemCheckEnum;
use App\Models\User;
use App\Notifications\SystemAlert;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * Otomatik işlerin çalışıp çalışmadığını izler ve durduğunda haber verir. Yan iştir: kendi hatası
 * izlediği işi hiçbir zaman durdurmaz.
 *
 * @phpstan-type Status array{check: SystemCheckEnum, broken: bool, state: string, percent: ?int, last_success_at: ?Carbon, reason: ?string, advice: ?string}
 */
class SystemHealth
{
    public const PERMISSION = 'receive_system_alerts';

    public const REMIND_AFTER_HOURS = 24;

    /**
     * Disk dolduğunda veritabanı ve panel durur; yer açmaya vakit kalsın diye erken haber verilir.
     */
    public const DISK_ALERT_PERCENT = 90;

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
        $checks = array_values(array_filter(SystemCheckEnum::cases(), fn (SystemCheckEnum $check): bool => $check->applies()));

        DB::table('system_checks')->insertOrIgnore(array_map(
            fn (SystemCheckEnum $check): array => ['name' => $check->value, 'created_at' => $now],
            $checks,
        ));
        $rows = DB::table('system_checks')->get()->keyBy('name');

        return collect($checks)->map(fn (SystemCheckEnum $check): array => match ($check) {
            SystemCheckEnum::ExportQueue => static::queueStatus($check),
            SystemCheckEnum::Disk => static::diskStatus((float) @disk_total_space(base_path()), (float) @disk_free_space(base_path())),
            default => static::jobStatus($check, $rows->get($check->value)),
        });
    }

    public static function lastCheckedAt(): ?Carbon
    {
        $time = Cache::get(self::RAN_KEY);

        return is_int($time) ? Carbon::createFromTimestamp($time, config('app.timezone')) : null;
    }

    /**
     * E-posta sunucusuna bağlanıp giriş yapar, mail göndermez. Yanıtı bekleyebildiği için yalnızca zamanlanmış komuttan çağrılır.
     */
    public static function tryMail(): void
    {
        if (! SystemCheckEnum::Mail->applies()) {
            return;
        }

        try {
            $transport = Mail::mailer()->getSymfonyTransport();

            if (! $transport instanceof SmtpTransport) {
                return;
            }

            if (($stream = $transport->getStream()) instanceof SocketStream) {
                $stream->setTimeout(10);
            }

            $transport->start();
            $transport->stop();
            static::succeeded(SystemCheckEnum::Mail);
        } catch (\Throwable $e) {
            // Hata metninde hesap adı geçebilir, yalnızca türü yazılır
            static::failed(SystemCheckEnum::Mail, __(Str::contains($e->getMessage(), 'authenticat', true) ? 'ui.system_reason_mail_login' : 'ui.system_reason_mail'));
        }
    }

    /**
     * Durumu denetler; duran ve düzelen iş için panel bildirimi ve mail gönderir. İkisi ayrı izlenir: gidemeyen mail
     * sonraki turda yeniden denenirken panel bildirimi tekrarlanmaz.
     */
    public static function run(): void
    {
        Cache::put(self::RAN_KEY, now()->getTimestamp(), now()->addMinutes(12));

        Cache::lock('system_check', 240)->get(function (): void {
            $statuses = static::statuses();
            static::tell('belled_at', $statuses, fn (SystemAlert $alert): bool => static::ring($alert));

            if ($statuses->contains(fn (array $status): bool => $status['check'] === SystemCheckEnum::Mail && $status['broken'])) {
                // Mail gidemez; düzeldiği maille bildirilsin diye haber verilmiş sayılır
                DB::table('system_checks')->where('name', SystemCheckEnum::Mail->value)->whereNull('alerted_at')->update(['alerted_at' => now()]);

                return;
            }

            static::tell('alerted_at', $statuses, fn (SystemAlert $alert): bool => static::send($alert));
        });
    }

    /**
     * @param  Collection<int, Status>  $statuses
     * @param  \Closure(SystemAlert): bool  $deliver
     */
    private static function tell(string $column, Collection $statuses, \Closure $deliver): void
    {
        $toldAt = DB::table('system_checks')->pluck($column, 'name');
        $remindBefore = now()->subHours(self::REMIND_AFTER_HOURS);

        $groups = $statuses->groupBy(function (array $status) use ($toldAt, $remindBefore): string {
            $told = $toldAt->get($status['check']->value);

            return match (true) {
                $status['broken'] && $told === null => SystemAlert::BROKEN,
                $status['broken'] && Carbon::parse($told)->lte($remindBefore) => SystemAlert::REMINDER,
                ! $status['broken'] && $told !== null => SystemAlert::FIXED,
                default => '',
            };
        })->forget('');

        foreach ($groups as $kind => $group) {
            if ($deliver(new SystemAlert($kind, $group->values()->all()))) {
                DB::table('system_checks')
                    ->whereIn('name', $group->map(fn (array $status): string => $status['check']->value))
                    ->update([$column => $kind === SystemAlert::FIXED ? null : now()]);
            }
        }
    }

    /**
     * Denetimi zamanlayıcı yapar; zamanlayıcının kendisi durursa panelde gezinen ilk kullanıcının isteği yapar.
     */
    public static function runIfSchedulerStopped(): void
    {
        rescue(function (): void {
            if (Cache::add(self::RAN_KEY, now()->getTimestamp(), now()->addMinutes(12))) {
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

    /**
     * Filament panel bildirimini kuyruğa atar; duran kuyruğun kendisi olabileceği için burada hemen yazılır.
     */
    private static function ring(SystemAlert $alert): bool
    {
        $isFixed = $alert->kind === SystemAlert::FIXED;
        $body = collect($alert->statuses)
            ->map(fn (array $status): string => $isFixed ? $status['check']->fixed() : trim("{$status['reason']} {$status['advice']}"))
            ->map(fn (string $line): string => e($line))
            ->implode('<br>');
        $notification = PanelNotification::make()->title($alert->subject())->body($body)->status($isFixed ? 'success' : 'danger');
        $recipients = static::recipients();

        foreach ($recipients as $user) {
            $user->notifyNow($notification->toDatabase());
        }

        return $recipients->isNotEmpty();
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
            'state' => $success?->diffForHumans() ?? __($broken ? 'ui.system_mail_never' : 'ui.system_status_no_record'),
            'percent' => null,
            'last_success_at' => $success,
            'reason' => $broken ? ($isTrying ? $row->last_error : __('ui.system_reason_not_running')) : null,
            'advice' => match (true) {
                ! $broken => null,
                ! $isTrying => __('ui.system_advice_scheduler'),
                $check === SystemCheckEnum::Mail => __('ui.system_advice_mail'),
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
            'state' => __($waiting ? 'ui.system_status_queue_stuck' : 'ui.system_status_queue_ok'),
            'percent' => null,
            'last_success_at' => null,
            'reason' => $waiting ? __('ui.system_reason_queue', ['count' => $waiting, 'minutes' => $minutes]) : null,
            'advice' => $waiting ? __('ui.system_advice_queue') : null,
        ];
    }

    /**
     * @return Status
     */
    public static function diskStatus(float $total, float $free): array
    {
        $percent = $total > 0 ? (int) round(($total - $free) * 100 / $total) : null;
        $broken = $percent >= self::DISK_ALERT_PERCENT;
        $values = ['percent' => $percent, 'free' => Number::format($free / 1024 ** 3, maxPrecision: 1)];

        return [
            'check' => SystemCheckEnum::Disk,
            'broken' => $broken,
            'state' => $percent === null ? __('ui.system_status_disk_unknown') : __('ui.system_status_disk', $values),
            'percent' => $percent,
            'last_success_at' => null,
            'reason' => $broken ? __('ui.system_reason_disk', $values) : null,
            'advice' => $broken ? __('ui.system_advice_disk') : null,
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
