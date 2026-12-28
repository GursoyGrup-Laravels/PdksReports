<?php

namespace Tests\Feature;

use App\Enums\SystemCheckEnum;
use App\Filament\Widgets\SystemStatus;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\SystemAlert;
use App\Services\SyncLock;
use App\Services\SystemHealth;
use Filament\Facades\Filament;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $watcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Notification::fake();
        Role::findOrCreate('super_admin');
        $this->watcher = $this->user('uyari@example.com', 'Sistem Uyarıları');
        $this->allWorking();
    }

    private function user(string $email, ?string $role = null, array $attributes = []): User
    {
        $user = User::create(['employee_id' => 0, 'name' => $email, 'email' => $email, 'password' => 'x', 'status' => 0, 'created_by' => 1, ...$attributes]);

        return $role ? $user->assignRole($role) : $user;
    }

    private function allWorking(): void
    {
        foreach (SystemCheckEnum::cases() as $check) {
            SystemHealth::succeeded($check);
        }
    }

    /**
     * @return list<string>
     */
    private function subjects(User $user): array
    {
        return Notification::sent($user, SystemAlert::class)->map(fn (SystemAlert $alert): string => $alert->subject())->all();
    }

    public function test_a_single_failure_sends_nothing_but_a_stopped_job_sends_one_clear_mail(): void
    {
        SystemHealth::failed(SystemCheckEnum::Employees, new ConnectionException('cURL error 28'));
        SystemHealth::run();
        Notification::assertNothingSent();

        $this->travel(46)->minutes();
        SystemHealth::succeeded(SystemCheckEnum::Reports);
        SystemHealth::failed(SystemCheckEnum::Employees, new ConnectionException('cURL error 28'));
        SystemHealth::run();
        SystemHealth::run();

        $this->assertSame(['PDKS UYARI: Personel listesi güncellenmiyor'], $this->subjects($this->watcher));

        $html = (string) Notification::sent($this->watcher, SystemAlert::class)->first()->toMail($this->watcher)->render();
        foreach (['Personel listesi güncellenmiyor', '26 Aralık 2026 12:00', 'panel erişimi kendiliğinden kapanmaz', 'PDKS servisine (10.10.50.6) bağlanılamadı', 'Ne yapılmalı?'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('cURL', $html);
    }

    public function test_it_reminds_once_a_day_and_reports_the_recovery_once(): void
    {
        $this->travel(21)->minutes();
        SystemHealth::run();
        $this->travel(23)->hours();
        SystemHealth::succeeded(SystemCheckEnum::Employees);
        SystemHealth::run();
        $this->assertCount(1, $this->subjects($this->watcher));

        $this->travel(61)->minutes();
        foreach ([SystemCheckEnum::Employees, SystemCheckEnum::RecentReports, SystemCheckEnum::ExportPrune] as $check) {
            SystemHealth::succeeded($check);
        }
        SystemHealth::run();

        SystemHealth::succeeded(SystemCheckEnum::Reports);
        SystemHealth::run();
        SystemHealth::run();

        $this->assertSame([
            'PDKS UYARI: Kart okutmaları güncellenmiyor',
            'PDKS UYARI (devam ediyor): Kart okutmaları güncellenmiyor',
            'PDKS DÜZELDİ: Kart okutmaları yeniden güncelleniyor',
        ], $this->subjects($this->watcher));
    }

    public function test_jobs_that_stop_together_come_in_one_mail_naming_each(): void
    {
        $this->travel(2)->hours();
        SystemHealth::run();

        $this->assertSame(['PDKS UYARI: 2 otomatik iş durdu (Kart okutmaları, Personel listesi)'], $this->subjects($this->watcher));
        $this->assertStringContainsString('laravel-scheduler', (string) Notification::sent($this->watcher, SystemAlert::class)->first()->toMail($this->watcher)->render());
    }

    public function test_a_failed_night_job_is_reported_at_once(): void
    {
        $this->travel(1)->minutes();
        SystemHealth::failed(SystemCheckEnum::RecentReports, new \Exception('HTTP Kod: 500'));
        SystemHealth::run();

        $this->assertSame(['PDKS UYARI: Geçmiş günlerin eksik saatleri tamamlanmadı'], $this->subjects($this->watcher));
    }

    public function test_waiting_exports_are_reported_only_when_nothing_is_working(): void
    {
        config(['queue.default' => 'database']);
        $job = fn (int $minutesAgo, ?int $reserved = null): array => ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => $reserved === null ? null : now()->subMinutes($reserved)->getTimestamp(), 'available_at' => now()->subMinutes($minutesAgo)->getTimestamp(), 'created_at' => now()->subMinutes($minutesAgo)->getTimestamp()];

        DB::table('jobs')->insert([$job(9)]);
        SystemHealth::run();
        DB::table('jobs')->insert([$job(15), $job(16, 12)]);
        SystemHealth::run();
        Notification::assertNothingSent();

        DB::table('jobs')->whereNotNull('reserved_at')->delete();
        SystemHealth::run();
        $this->assertSame(['PDKS UYARI: Excel dosyaları hazırlanmıyor'], $this->subjects($this->watcher));
    }

    public function test_only_active_users_receive_it(): void
    {
        $left = Employee::create(['emp_code' => '9', 'first_name' => 'A', 'last_name' => 'B', 'status' => 100]);
        $undefined = Employee::create(['emp_code' => '10', 'first_name' => 'C', 'last_name' => 'D', 'status' => 99]);
        $others = [
            $this->user('kapali@example.com', 'Sistem Uyarıları', ['status' => 100]),
            $this->user('ayrilan@example.com', 'Sistem Uyarıları', ['employee_id' => $left->id]),
            $this->user('tanimsiz@example.com', 'Sistem Uyarıları', ['employee_id' => $undefined->id]),
            $this->user('rolsuz@example.com'),
            $admin = $this->user('sa@example.com', 'super_admin'),
        ];

        $this->travel(21)->minutes();
        SystemHealth::run();
        Notification::assertSentTo($this->watcher, SystemAlert::class);
        Notification::assertNotSentTo($others, SystemAlert::class);

        $this->watcher->forceFill(['status' => 100])->save();
        $this->assertSame([$admin->id], SystemHealth::recipients()->pluck('id')->all());
    }

    public function test_an_alert_that_could_not_be_sent_is_tried_again(): void
    {
        $this->watcher->forceFill(['status' => 100])->save();
        $this->travel(21)->minutes();
        SystemHealth::run();
        $this->assertNull(DB::table('system_checks')->where('name', 'reports')->value('alerted_at'));

        $this->watcher->forceFill(['status' => 0])->save();
        SystemHealth::run();
        $this->assertCount(1, $this->subjects($this->watcher));
    }

    public function test_the_commands_record_their_result(): void
    {
        $state = fn (string $name): object => DB::table('system_checks')->where('name', $name)->first();
        $this->travel(5)->minutes();

        Http::fake(['*' => Http::response('hata', 500)]);
        $this->artisan('employee:daily')->assertFailed();
        $this->artisan('report:daily')->assertFailed();
        $this->artisan('reports:sync-recent')->assertFailed();
        foreach (['employees', 'reports', 'recent_reports'] as $name) {
            $this->assertSame('2026-12-26 12:05:00', $state($name)->last_failure_at);
            $this->assertSame('2026-12-26 12:00:00', $state($name)->last_success_at);
        }

        $this->artisan('exports:prune')->assertSuccessful();
        $this->assertSame('2026-12-26 12:05:00', $state('export_prune')->last_success_at);
    }

    public function test_a_job_skipped_because_of_a_stuck_lock_is_not_counted_as_working(): void
    {
        SyncLock::acquire(SyncLock::REPORTS);
        $this->travel(5)->minutes();
        $this->artisan('report:daily')->assertSuccessful();

        $this->assertSame('2026-12-26 12:00:00', DB::table('system_checks')->where('name', 'reports')->value('last_success_at'));
    }

    public function test_an_empty_list_counts_as_a_failure_only_during_the_day(): void
    {
        $failure = fn (): ?string => DB::table('system_checks')->where('name', 'reports')->value('last_failure_at');

        $this->travelTo('2026-12-27 00:05:00');
        SystemHealth::reportsReceived(0);
        $this->assertNull($failure());

        $this->travelTo('2026-12-27 10:05:00');
        SystemHealth::reportsReceived(0);
        $this->assertSame('2026-12-27 10:05:00', $failure());
    }

    public function test_database_errors_do_not_leak_values(): void
    {
        SystemHealth::failed(SystemCheckEnum::Employees, new QueryException('mysql', 'insert into employees (tc_no) values (?)', ['12345678901'], new \Exception('Duplicate 12345678901')));

        $this->assertStringNotContainsString('12345678901', DB::table('system_checks')->where('name', 'employees')->value('last_error'));
    }

    public function test_a_visit_runs_the_check_when_the_scheduler_has_stopped(): void
    {
        $this->travel(2)->hours();
        Cache::flush();
        $this->actingAs($this->watcher)->get('/')->assertOk();

        $this->assertCount(1, $this->subjects($this->watcher));
    }

    public function test_the_panel_bell_rings_once_and_without_the_queue(): void
    {
        config(['queue.default' => 'database']);
        $this->travel(21)->minutes();
        SystemHealth::run();
        SystemHealth::run();
        Notification::assertSentToTimes($this->watcher, DatabaseNotification::class, 1);
        $this->assertSame(0, DB::table('jobs')->count());

        SystemHealth::succeeded(SystemCheckEnum::Reports);
        SystemHealth::run();
        $this->assertSame(
            ['PDKS UYARI: Kart okutmaları güncellenmiyor', 'PDKS DÜZELDİ: Kart okutmaları yeniden güncelleniyor'],
            Notification::sent($this->watcher, DatabaseNotification::class)->map(fn (DatabaseNotification $bell): string => $bell->data['title'])->all(),
        );
    }

    public function test_an_unreachable_mail_server_is_told_in_the_panel_and_by_mail_once_it_works(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.username' => 'gizli@example.com']);
        $this->travel(16)->minutes();
        SystemHealth::tryMail();
        SystemHealth::run();
        SystemHealth::run();

        Notification::assertSentToTimes($this->watcher, DatabaseNotification::class, 1);
        Notification::assertSentToTimes($this->watcher, SystemAlert::class, 0);
        $this->assertSame('E-posta sunucusuna bağlanılamadı.', DB::table('system_checks')->where('name', 'mail')->value('last_error'));

        SystemHealth::succeeded(SystemCheckEnum::Mail);
        SystemHealth::run();
        $this->assertSame(['PDKS DÜZELDİ: Panel yeniden e-posta gönderebiliyor'], $this->subjects($this->watcher));
    }

    public function test_mail_is_not_watched_where_it_is_not_used(): void
    {
        $this->assertFalse(SystemHealth::statuses()->contains(fn (array $status): bool => $status['check'] === SystemCheckEnum::Mail));
    }

    public function test_a_disk_that_is_nearly_full_is_a_problem(): void
    {
        $gigabyte = 1024 ** 3;

        $fine = SystemHealth::diskStatus(100 * $gigabyte, 11 * $gigabyte);
        $this->assertSame([false, 89, '%89 dolu, 11 GB boş'], [$fine['broken'], $fine['percent'], $fine['state']]);

        $full = SystemHealth::diskStatus(100 * $gigabyte, 10 * $gigabyte);
        $this->assertTrue($full['broken']);
        $this->assertStringContainsString('10 GB', $full['reason']);

        $this->assertSame([false, null], [SystemHealth::diskStatus(0, 0)['broken'], SystemHealth::diskStatus(0, 0)['percent']]);
    }

    public function test_the_card_names_those_who_will_be_told(): void
    {
        $this->user('kapali@example.com', 'Sistem Uyarıları', ['status' => 100]);
        $this->actingAs($admin = $this->user('sa@example.com', 'super_admin'));

        Livewire::test(SystemStatus::class)
            ->assertSee(__('ui.system_recipients'))
            ->assertSee($this->watcher->name)
            ->assertDontSee('kapali@example.com')
            ->assertDontSee($admin->name);

        $this->watcher->forceFill(['status' => 100])->save();
        Livewire::test(SystemStatus::class)->assertSee($admin->name)->assertDontSee($this->watcher->name);
    }

    public function test_the_card_is_only_for_those_who_receive_alerts_and_shows_the_problem(): void
    {
        $this->actingAs($this->user('biri@example.com'));
        $this->assertFalse(SystemStatus::canView());

        $this->actingAs($this->watcher);
        $this->assertTrue(SystemStatus::canView());
        Livewire::test(SystemStatus::class)->assertSee('Her şey yolunda')->assertSee('26.12.2026 12:00');

        $this->travel(21)->minutes();
        Livewire::test(SystemStatus::class)->assertSee('1 iş durdu')->assertSee('Kart okutmaları güncellenmiyor');
    }
}
