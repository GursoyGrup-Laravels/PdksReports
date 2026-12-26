<?php

namespace Tests\Feature;

use App\Filament\Exports\ReportExporter;
use App\Filament\Pages\Auth\ChoosePassword;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\PanelInvitation;
use App\Notifications\PanelPasswordReset;
use App\Notifications\PasswordLink;
use App\Services\PasswordLinkService;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordLinkTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'YeniSifre2026';

    private Employee $employee;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
        $this->withoutDefer();
        config(['app.url' => 'https://panel.example.com']);
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        foreach (['view_any_user', 'view_user', 'create_user', 'update_user'] as $permission) {
            Permission::findOrCreate($permission);
        }
        Role::create(['name' => 'super_admin'])->givePermissionTo(Permission::all());
        Role::create(['name' => 'basit']);

        $this->employee = Employee::create(['emp_code' => '1', 'first_name' => 'Ali', 'last_name' => 'Can', 'status' => 0]);
        $this->user = $this->makeUser($this->employee->id, 'ali@example.com');
        $this->admin = $this->makeUser(0, 'admin@example.com');
        $this->admin->assignRole('super_admin');
    }

    public function test_new_user_gets_an_invitation_and_the_password_is_never_sent(): void
    {
        $employee = Employee::create(['emp_code' => '2', 'first_name' => 'Ece', 'last_name' => 'Kaya', 'status' => 0]);
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['employee_id' => $employee->id, 'email' => 'ece@example.com', 'roles' => [Role::findByName('basit')->id]])
            ->call('create')->assertHasNoFormErrors()
            ->assertNotified(__('ui.password_link_sent', ['email' => 'ece@example.com']));

        $created = User::firstWhere('email', 'ece@example.com');
        $this->assertNotNull($created->invited_at);
        Notification::assertSentToTimes($created, PanelInvitation::class, 1);
        $mail = $this->lastLink($created);
        $html = (string) $mail->toMail($created)->render();
        $this->assertStringContainsString('https://panel.example.com/sifre-belirle?', $html);
        $this->assertStringContainsString('48 saat', $html);
        $this->assertStringNotContainsString($created->password, $html);

        Livewire::test(CreateUser::class)
            ->fillForm(['employee_id' => $this->employee->id, 'email' => 'ece@example.com', 'roles' => [Role::findByName('basit')->id]])
            ->call('create')->assertHasFormErrors(['email']);

        auth()->logout();
        $this->choose($mail->url($created))->assertRedirect(Filament::getLoginUrl());
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $created->refresh()->password));
        $this->assertNull($created->invited_at);
    }

    public function test_a_link_works_once(): void
    {
        $url = $this->requestLink();
        $this->choose($url)->assertRedirect(Filament::getLoginUrl());
        $changed = $this->user->refresh()->password;

        $this->assertRefused($url);
        $this->assertSame($changed, $this->user->refresh()->password);
    }

    public function test_a_page_left_open_cannot_reuse_a_used_link(): void
    {
        $url = $this->requestLink();
        $open = $this->open($url);
        $this->choose($url);
        $changed = $this->user->refresh()->password;

        $open->set('password', 'BaskaSifre2026')->set('passwordConfirmation', 'BaskaSifre2026')->call('resetPassword')
            ->assertRedirect(Filament::getRequestPasswordResetUrl());
        $this->assertSame($changed, $this->user->refresh()->password);
    }

    public function test_links_expire(): void
    {
        $url = $this->requestLink();
        $this->travel(PasswordLinkService::RESET_HOURS * 60 + 1)->minutes();
        $this->assertRefused($url);

        app(PasswordLinkService::class)->invite($this->user);
        $invite = Notification::sent($this->user, PanelInvitation::class)->last()->url($this->user);
        $this->travel(PasswordLinkService::INVITE_HOURS - 1)->hours();
        $this->get($invite)->assertOk();
        $this->travel(2)->hours();
        $this->assertRefused($invite);
    }

    public function test_a_newer_link_cancels_the_older_one(): void
    {
        $old = $this->requestLink();
        $this->travel(2)->minutes();
        $new = $this->requestLink();

        $this->assertRefused($old);
        $this->get($new)->assertOk();
    }

    public function test_tampered_links_are_refused(): void
    {
        $url = $this->requestLink();
        $other = rawurlencode($this->admin->email);

        $this->assertRefused(str_replace(rawurlencode($this->user->email), $other, $url));
        $this->assertRefused(preg_replace('/expires=\d+/', 'expires='.now()->addYear()->getTimestamp(), $url));
        $this->assertRefused(preg_replace('/token=[^&]+/', 'token=abc', $url));
        $this->assertRefused(preg_replace('/&signature=.*/', '', $url));
        $this->assertRefused('/sifre-belirle');
        $this->assertRefused('/sifre-belirle?email[]=a&token[]=b');
        $this->get('/password-reset/reset?email='.$other.'&token=abc')->assertForbidden();
        $this->get($url)->assertOk();
    }

    public function test_the_email_cannot_be_swapped_in_the_browser(): void
    {
        $this->expectExceptionMessage('Cannot update locked property');
        $this->open($this->requestLink())->set('email', $this->admin->email);
    }

    public function test_link_address_ignores_the_host_header(): void
    {
        $this->app['url']->forceRootUrl('https://kotu.example.net');
        $this->app['request']->headers->set('X-Forwarded-Host', 'kotu.example.net');

        $this->assertStringStartsWith('https://panel.example.com/sifre-belirle?', $this->requestLink());
    }

    public function test_the_screen_does_not_reveal_who_has_an_account(): void
    {
        $closed = $this->makeUser(Employee::create(['emp_code' => '9', 'first_name' => 'E', 'last_name' => 'S', 'status' => 100])->id, 'ayrilan@example.com');

        foreach ([$this->user->email, 'yok@example.com', $closed->email] as $email) {
            Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $email])->call('request')
                ->assertHasNoFormErrors()->assertNotified(__('ui.reset_sent'));
        }

        Notification::assertSentToTimes($this->user, PanelPasswordReset::class, 1);
        Notification::assertNothingSentTo($closed);
        $this->assertSame(1, DB::table('password_reset_tokens')->count());
    }

    public function test_an_address_cannot_be_flooded(): void
    {
        foreach (range(1, 12) as $i) {
            app(PasswordLinkService::class)->sendResetLink($i % 2 ? $this->user->email : strtoupper($this->user->email));
            $this->travel(2)->minutes();
        }

        Notification::assertSentToTimes($this->user, PanelPasswordReset::class, 5);
    }

    public function test_closed_access_makes_a_sent_link_useless(): void
    {
        $url = $this->requestLink();
        $this->employee->forceFill(['status' => 100])->save();

        $this->assertRefused($url);
    }

    public function test_weak_passwords_are_refused(): void
    {
        $page = $this->open($this->requestLink());

        foreach (['Kisa1', 'hepsikucukharf1', 'RakamsizSifre'] as $weak) {
            $page->set('password', $weak)->set('passwordConfirmation', $weak)->call('resetPassword')->assertHasErrors(['password']);
        }
        $page->set('password', self::NEW_PASSWORD)->set('passwordConfirmation', 'Farkli2026xx')->call('resetPassword')->assertHasErrors(['password']);
        $this->assertTrue(Hash::check('EskiSifre1', $this->user->refresh()->password));
    }

    public function test_changing_the_profile_password_needs_the_current_one(): void
    {
        $this->actingAs($this->user);
        $change = fn (?string $current): Testable => Livewire::test(EditProfile::class)
            ->fillForm(['current_password' => $current, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])->call('save');

        $change(null)->assertHasFormErrors(['current_password']);
        $change('yanlis')->assertHasFormErrors(['current_password']);
        $this->assertTrue(Hash::check('EskiSifre1', $this->user->refresh()->password));

        $change('EskiSifre1')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $this->user->refresh()->password));
        Livewire::test(EditProfile::class)->call('save')->assertHasNoFormErrors();
    }

    public function test_only_those_who_manage_the_user_can_send_a_link(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)->callTableAction('sendPasswordLink', $this->user)
            ->assertNotified(__('ui.password_link_sent', ['email' => $this->user->email]));
        Notification::assertSentToTimes($this->user, PanelPasswordReset::class, 1);

        $viewer = $this->makeUser(0, 'bakan@example.com');
        $viewer->givePermissionTo('view_any_user', Permission::findOrCreate('view_all_users'));
        $this->actingAs($viewer);
        Livewire::test(ListUsers::class)->assertTableActionHidden('sendPasswordLink', $this->user);

        $viewer->givePermissionTo('update_user');
        $boss = $this->makeUser(0, 'patron@example.com')->assignRole('super_admin');
        Livewire::test(ListUsers::class)
            ->assertTableActionVisible('sendPasswordLink', $this->user)
            ->assertTableActionHidden('sendPasswordLink', $boss);
    }

    public function test_login_page_offers_the_reset(): void
    {
        $this->get('/login')->assertOk()->assertSee(Filament::getRequestPasswordResetUrl());
        $this->get(Filament::getRequestPasswordResetUrl())->assertOk();
        Livewire::test(Login::class)->fillForm(['email' => $this->user->email, 'password' => 'EskiSifre1'])->call('authenticate')->assertHasNoFormErrors();
    }

    /**
     * @return array<string, array{\Closure(Employee, User): mixed}>
     */
    public static function departures(): array
    {
        return [
            'pasif' => [fn (Employee $employee): bool => $employee->forceFill(['status' => 100])->save()],
            'pdks listesinden silinmiş' => [fn (Employee $employee): bool => $employee->forceFill(['missing_since' => now()->subHour()])->save()],
            'personel kaydı silinmiş' => [fn (Employee $employee): ?bool => $employee->delete()],
            'tanımsız, kapatılmış' => [function (Employee $employee, User $user): void {
                $employee->forceFill(['status' => 99])->save();
                $user->forceFill(['access_decision' => false])->save();
            }],
            'kullanıcı elle kapatılmış' => [fn (Employee $employee, User $user): bool => $user->forceFill(['status' => 100])->save()],
            'kullanıcı silinmiş' => [fn (Employee $employee, User $user): ?bool => $user->delete()],
        ];
    }

    #[DataProvider('departures')]
    public function test_someone_who_left_has_no_way_in(\Closure $leave): void
    {
        $sent = $this->requestLink();
        $openForm = $this->open($sent);
        $this->actingAs($this->user)->get('/')->assertOk();
        $this->travel(5)->minutes();

        $leave($this->employee, $this->user);
        $this->app['auth']->forgetGuards();

        $this->assertNotSame(200, $this->get('/')->getStatusCode());
        $this->app['auth']->guard()->logout();
        $this->flushSession();

        app(PasswordLinkService::class)->sendResetLink($this->user->email);
        Notification::assertSentToTimes($this->user, PanelPasswordReset::class, 1);

        $openForm->set('password', self::NEW_PASSWORD)->set('passwordConfirmation', self::NEW_PASSWORD)->call('resetPassword');
        $this->assertTrue(Hash::check('EskiSifre1', User::withTrashed()->find($this->user->id)->password));
        $this->assertRefused($sent);

        Livewire::test(Login::class)->fillForm(['email' => $this->user->email, 'password' => 'EskiSifre1'])->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest();
    }

    public function test_an_old_session_dies_when_the_password_changes(): void
    {
        $export = new Export(['file_name' => 'x', 'file_disk' => 'local', 'exporter' => ReportExporter::class, 'total_rows' => 1]);
        $export->user()->associate($this->user);
        $export->save();
        $download = route('filament.exports.download', ['export' => $export, 'format' => 'csv']);

        $this->actingAs($this->user)->get('/')->assertOk();
        $this->assertNotSame(302, $this->get($download)->getStatusCode());

        User::query()->whereKey($this->user->id)->update(['password' => Hash::make(self::NEW_PASSWORD)]);
        $this->app['auth']->guard()->setUser($this->user->fresh());

        $this->get($download)->assertRedirect(Filament::getLoginUrl());
        $this->assertGuest();
    }

    private function requestLink(): string
    {
        app(PasswordLinkService::class)->sendResetLink($this->user->email);

        return $this->lastLink($this->user)->url($this->user);
    }

    private function lastLink(User $user): PasswordLink
    {
        return collect([PanelInvitation::class, PanelPasswordReset::class])
            ->flatMap(fn (string $class) => Notification::sent($user, $class))
            ->last();
    }

    private function open(string $url): Testable
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return Livewire::test(OpenedLink::class, ['link' => $query]);
    }

    private function choose(string $url): Testable
    {
        $this->get($url)->assertOk();

        return $this->open($url)
            ->set('password', self::NEW_PASSWORD)->set('passwordConfirmation', self::NEW_PASSWORD)->call('resetPassword')->assertHasNoErrors();
    }

    private function assertRefused(string $url): void
    {
        $this->get($url)->assertRedirect(Filament::getRequestPasswordResetUrl());
    }

    private function makeUser(int $employeeId, string $email): User
    {
        return User::create(['employee_id' => $employeeId, 'name' => $email, 'email' => $email, 'password' => 'EskiSifre1', 'status' => 0, 'created_by' => 1]);
    }
}

/**
 * Livewire testinin sahte isteğinde adres yolu bulunmadığından imza sayfa isteğiyle (get) sınanır; form buradan doldurulur.
 */
class OpenedLink extends ChoosePassword
{
    /**
     * @param  array{email?: string, token?: string}  $link
     */
    public function mount(?string $email = null, ?string $token = null, array $link = []): void
    {
        $this->token = $link['token'];
        $this->form->fill(['email' => $link['email']]);
    }
}
