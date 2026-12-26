<?php

namespace Tests\Feature;

use App\Enums\ManagerStatusEnum;
use App\Enums\PanelAccessEnum;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Widgets\OnlineUsers;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeService;
use App\Services\UserActivityService;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Permission::findOrCreate('view_any_user');
        Role::create(['name' => 'super_admin'])->givePermissionTo(Permission::all());

        $this->employee = Employee::create(['emp_code' => '1', 'first_name' => 'Ali', 'last_name' => 'Can', 'status' => 0]);
        $this->user = $this->makeUser($this->employee->id, 'ali@example.com');
        $this->admin = $this->makeUser(0, 'admin@example.com');
        $this->admin->assignRole('super_admin');
    }

    /**
     * @return array<string, array{int, int, ?bool, PanelAccessEnum}>
     */
    public static function states(): array
    {
        return [
            'aktif' => [0, 0, null, PanelAccessEnum::Open],
            'pasif' => [0, 100, null, PanelAccessEnum::Closed],
            'pasif, eski karar açık' => [0, 100, true, PanelAccessEnum::Closed],
            'tanımsız, karar yok' => [0, 99, null, PanelAccessEnum::Pending],
            'tanımsız, açık kalsın' => [0, 99, true, PanelAccessEnum::Open],
            'tanımsız, kapat' => [0, 99, false, PanelAccessEnum::Closed],
            'elle kapatılmış, personel aktif' => [100, 0, null, PanelAccessEnum::Closed],
            'elle kapatılmış, karar açık' => [100, 99, true, PanelAccessEnum::Closed],
        ];
    }

    #[DataProvider('states')]
    public function test_access_follows_the_employee_record(int $user, int $employee, ?bool $decision, PanelAccessEnum $expected): void
    {
        $this->employee->update(['status' => $employee]);
        $this->user->forceFill(['status' => $user, 'access_decision' => $decision])->save();

        $this->assertSame($expected, $this->user->fresh()->panelAccess());
        $this->actingAs($this->user->fresh())->get('/')->assertStatus($expected->allowsLogin() ? 200 : 403);
    }

    public function test_an_account_without_an_employee_is_not_affected(): void
    {
        $this->assertSame(PanelAccessEnum::Open, $this->admin->panelAccess());
    }

    public function test_leaving_ends_an_open_session_and_returning_restores_it(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk();

        $this->syncStatus(100);
        $this->user->unsetRelation('employee');
        $this->get('/')->assertForbidden();
        $this->assertFalse(Gate::forUser($this->user)->allows('view', $this->export()));

        $this->syncStatus(0);
        $this->user->unsetRelation('employee');
        $this->get('/')->assertOk();
        $this->assertTrue(Gate::forUser($this->user)->allows('view', $this->export()));
        $this->assertFalse(Gate::forUser($this->admin)->allows('view', $this->export()));
    }

    public function test_login_tells_the_reason_only_to_the_owner_of_the_password(): void
    {
        $this->employee->update(['status' => 100]);
        $login = fn (string $password) => Livewire::test(Login::class)
            ->fillForm(['email' => 'ali@example.com', 'password' => $password])
            ->call('authenticate')
            ->errors()
            ->first('data.email');

        $this->assertSame(__('ui.panel_access_closed_login'), $login('dogru-sifre'));
        $this->assertGuest();
        $this->assertSame(__('filament-panels::pages/auth/login.messages.failed'), $login('yanlis'));

        $this->employee->update(['status' => 0]);
        Livewire::test(Login::class)->fillForm(['email' => 'ali@example.com', 'password' => 'dogru-sifre'])->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_super_admin_decides_for_undefined_people_and_the_decision_expires(): void
    {
        $this->employee->update(['status' => 99]);
        $this->actingAs($this->admin);
        $this->assertSame('1', UserResource::getNavigationBadge());

        Livewire::test(ListUsers::class)
            ->assertSee(__('ui.panel_access_pending'))
            ->callTableAction('closeAccess', $this->user);
        $this->assertSame(PanelAccessEnum::Closed, $this->user->fresh()->panelAccess());
        $this->assertStringContainsString('admin@example.com', $this->user->fresh()->panelAccessReason());
        $this->assertNull(UserResource::getNavigationBadge());

        Livewire::test(ListUsers::class)->assertTableActionHidden('closeAccess', $this->user->fresh())->callTableAction('keepAccessOpen', $this->user->fresh());
        $this->assertSame(PanelAccessEnum::Open, $this->user->fresh()->panelAccess());

        $this->syncStatus(0);
        $this->syncStatus(99);
        $this->assertSame(PanelAccessEnum::Pending, $this->user->fresh()->panelAccess());
    }

    public function test_nobody_else_can_decide(): void
    {
        $this->employee->update(['status' => 99]);
        $other = $this->makeUser(0, 'diger@example.com');
        $other->givePermissionTo('view_any_user');

        $this->actingAs($other);
        $this->assertNull(UserResource::getNavigationBadge());

        $this->expectException(HttpException::class);
        $this->user->fresh()->decideAccess(true, $other);
    }

    public function test_a_suspicious_list_changes_nobody(): void
    {
        foreach (range(2, 30) as $code) {
            Employee::create(['emp_code' => (string) $code, 'first_name' => 'P', 'last_name' => (string) $code, 'status' => 0]);
        }
        $rows = fn (int $active): array => collect(range(1, 30))->map(fn (int $code): array => $this->row((string) $code, $code <= $active ? 0 : null))->all();

        try {
            $this->sync($rows(10));
            $this->fail('Şüpheli liste uygulandı.');
        } catch (\Exception $exception) {
            $this->assertStringContainsString('beklenmedik', $exception->getMessage());
        }
        $this->assertSame(30, Employee::where('status', ManagerStatusEnum::ACTIVE)->count());

        $this->sync($rows(25));
        $this->assertSame(25, Employee::where('status', ManagerStatusEnum::ACTIVE)->count());
    }

    public function test_employee_list_is_refreshed_every_fifteen_minutes(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('7,22,37,52')->assertSuccessful();
    }

    private function syncStatus(int $status): void
    {
        $this->sync([$this->row('1', $status)]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function sync(array $rows): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*personnel_employee' => Http::response($rows), '*' => Http::response([])]);
        app(EmployeeService::class)->employeeService();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $code, ?int $status): array
    {
        return ['emp_code' => $code, 'nickname' => null, 'first_name' => 'Ali', 'last_name' => 'Can', 'status' => $status];
    }

    private function export(): Export
    {
        return Export::unguarded(fn (): Export => Export::firstOrCreate(['user_id' => $this->user->id], ['file_disk' => 'local', 'file_name' => 'x', 'exporter' => 'x', 'total_rows' => 1]));
    }

    private function makeUser(int $employeeId, string $email): User
    {
        return User::create(['employee_id' => $employeeId, 'name' => $email, 'email' => $email, 'password' => 'dogru-sifre', 'status' => 0, 'created_by' => 1]);
    }

    #[DataProvider('states')]
    public function test_online_users_follow_the_open_session_and_the_access(int $userStatus, int $employeeStatus, ?bool $decision, PanelAccessEnum $access): void
    {
        $this->employee->forceFill(['status' => $employeeStatus])->save();
        $this->user->forceFill(['status' => $userStatus, 'access_decision' => $decision])->save();
        $this->recordActivity($this->user, 20);
        $online = $access->allowsLogin();

        $this->assertSame($online, User::query()->online()->whereKey($this->user->id)->exists());
        $this->assertSame($online, User::query()->select('users.*')->withLastActivity()->find($this->user->id)->isOnline());
    }

    public function test_only_super_admin_sees_who_is_in_the_panel(): void
    {
        $away = $this->makeUser(0, 'uzak@example.com');
        $loggedOut = $this->makeUser(0, 'cikti@example.com');
        $this->recordActivity($this->user, 20);
        $this->recordActivity($away, 600);

        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('last_seen_at', __('ui.online_now'), $this->user->id)
            ->assertTableColumnStateSet('last_seen_at', '10 dakika önce', $away->id)
            ->assertTableColumnStateSet('last_seen_at', null, $loggedOut->id)
            ->assertSeeHtml('wire:poll.5s')
            ->sortTable('last_seen_at', 'desc')
            ->assertCanSeeTableRecords([$this->user, $away, $loggedOut], inOrder: true)
            ->set('activeTab', 'online')
            ->assertCanSeeTableRecords([$this->user])
            ->assertCanNotSeeTableRecords([$away, $loggedOut]);

        $viewer = $this->makeUser(0, 'bakan@example.com');
        $viewer->givePermissionTo('view_any_user', Permission::findOrCreate('view_all_users'));
        $this->actingAs($viewer);
        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$this->user])
            ->assertTableColumnHidden('last_seen_at')
            ->assertDontSee(__('ui.online_now'))
            ->assertDontSeeHtml('wire:poll.5s');
    }

    public function test_the_list_is_redrawn_only_when_someone_enters_or_leaves(): void
    {
        $this->travelTo(now()->startOfMinute());
        $this->actingAs($this->admin);
        $page = Livewire::test(ListUsers::class);
        $redrawn = fn (): bool => isset($page->call('refreshActivity')->effects['html']);

        $this->assertFalse($redrawn());

        $this->recordActivity($this->user, 0);
        $this->assertTrue($redrawn());
        $page->assertTableColumnStateSet('last_seen_at', __('ui.online_now'), $this->user->id);
        $this->assertFalse($redrawn());

        DB::table('user_activities')->delete();
        $this->assertTrue($redrawn());
        $this->assertFalse($redrawn());

        $this->travel(61)->seconds();
        $this->assertTrue($redrawn());
    }

    public function test_dashboard_shows_super_admin_who_is_online(): void
    {
        $this->actingAs($this->admin);
        $card = Livewire::test(OnlineUsers::class)->assertSee(__('ui.online_nobody'));
        $this->assertArrayNotHasKey('html', $card->call('refreshOnline')->effects);

        $this->recordActivity($this->user, 5);
        $card->call('refreshOnline')->assertSee($this->user->name)->assertSee(__('ui.online_count', ['count' => 1]));

        $this->employee->forceFill(['status' => 100])->save();
        $card->call('refreshOnline')->assertDontSee($this->user->name);
    }

    public function test_a_crowded_panel_lists_a_few_and_counts_the_rest(): void
    {
        foreach (range(1, 14) as $number) {
            $this->recordActivity($this->makeUser(0, "kalabalik{$number}@example.com"), 5);
        }

        $this->actingAs($this->admin);
        $card = Livewire::test(OnlineUsers::class)->assertSee(__('ui.online_count', ['count' => 14]))->assertSee('+3 kişi daha');

        $this->assertCount(OnlineUsers::LIMIT, $card->viewData('users'));
    }

    public function test_others_neither_see_nor_can_call_the_online_card(): void
    {
        $this->actingAs($this->admin);
        $card = Livewire::test(OnlineUsers::class);

        $viewer = $this->makeUser(0, 'bakan@example.com');
        $viewer->givePermissionTo('view_any_user', Permission::findOrCreate('view_all_users'));
        $this->actingAs($viewer);

        $this->assertFalse(OnlineUsers::canView());
        $this->get('/')->assertOk()->assertDontSeeLivewire(OnlineUsers::class);
        $card->call('refreshOnline')->assertForbidden();
    }

    public function test_the_permission_opens_the_online_card_but_nothing_else(): void
    {
        foreach (range(1, 14) as $number) {
            $this->recordActivity($this->makeUser(0, "kalabalik{$number}@example.com"), 5);
        }

        $viewer = $this->makeUser(0, 'izinli@example.com');
        $viewer->assignRole(Role::create(['name' => 'Panel takibi'])->givePermissionTo(OnlineUsers::PERMISSION, 'view_any_user'));
        $this->recordActivity($viewer, 5);
        $this->actingAs($viewer);

        $this->get('/')->assertOk()->assertSeeLivewire(OnlineUsers::class);
        $card = Livewire::test(OnlineUsers::class)->assertSee(__('ui.online_count', ['count' => 14]))->assertDontSee('activeTab=online', false);
        $this->assertCount(14, $card->viewData('users'));
        $this->assertFalse($card->viewData('users')->contains($viewer));

        Livewire::test(ListUsers::class)->assertTableColumnHidden('last_seen_at')->assertCountTableRecords(0);

        $viewer->roles->first()->revokePermissionTo(OnlineUsers::PERMISSION);
        $this->actingAs($viewer->fresh());
        $card->call('refreshOnline')->assertForbidden();
    }

    public function test_login_page_visits_and_logout_are_recorded(): void
    {
        $row = fn (): ?object => DB::table('user_activities')->where('user_id', $this->user->id)->first();
        $online = fn (): bool => User::query()->online()->whereKey($this->user->id)->exists();

        $this->get('/login')->assertOk();
        $this->assertSame(0, DB::table('user_activities')->count());

        $this->actingAs($this->user)->get('/')->assertOk();
        $this->assertTrue($online());
        $first = $row()->last_seen_at;

        $this->travel(UserActivityService::WRITE_EVERY_SECONDS - 5)->seconds();
        $this->get('/')->assertOk();
        $this->assertSame($first, $row()->last_seen_at);

        $this->travel(10)->seconds();
        $this->get('/')->assertOk();
        $this->assertNotSame($first, $row()->last_seen_at);
        $this->assertSame(1, DB::table('user_activities')->count());

        $this->post(route('filament.dashboard.auth.logout'))->assertRedirect();
        $this->assertFalse($online());
        $this->assertNotNull($row()->last_seen_at);

        $this->actingAs($this->user)->get('/')->assertOk();
        $this->assertTrue($online());

        $this->travel(User::ONLINE_SECONDS + 1)->seconds();
        $this->assertFalse($online());
    }

    public function test_panel_keeps_working_when_the_activity_cannot_be_written(): void
    {
        $attempts = 0;
        DB::connection()->beforeExecuting(function (string $query) use (&$attempts): void {
            if (str_contains($query, 'user_activities')) {
                $attempts++;

                throw new \RuntimeException('yazılamadı');
            }
        });

        $this->actingAs($this->user)->get('/')->assertOk();
        $this->post(route('filament.dashboard.auth.logout'))->assertRedirect();
        $this->assertSame(2, $attempts);
    }

    private function recordActivity(User $user, int $secondsAgo): void
    {
        DB::table('user_activities')->updateOrInsert(['user_id' => $user->id], ['last_seen_at' => now()->subSeconds($secondsAgo), 'signed_out' => false]);
    }
}
