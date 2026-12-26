<?php

namespace Tests\Feature;

use App\Enums\AnnouncementStatusEnum;
use App\Filament\Resources\AnnouncementResource;
use App\Filament\Resources\AnnouncementResource\Pages\ManageAnnouncements;
use App\Livewire\PanelAnnouncement;
use App\Models\Announcement;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PanelAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private Announcement $first;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        $this->first = Announcement::query()->sole();
    }

    private function user(string $email, array $permissions = []): User
    {
        $user = User::create(['employee_id' => 0, 'name' => 'K', 'email' => $email, 'password' => 'x', 'status' => 0, 'created_by' => 1]);

        return $permissions === [] ? $user : $user->assignRole(Role::findOrCreate('Duyuru '.$email)->givePermissionTo($permissions));
    }

    private function announcement(array $attributes = []): Announcement
    {
        return Announcement::create(['title' => 'Bayram mesaisi', 'body' => '<p>Metin</p>', 'is_active' => true, 'starts_at' => '2026-12-25', ...$attributes]);
    }

    public function test_each_user_sees_it_until_they_dismiss_it(): void
    {
        $this->actingAs($this->user('a@example.com'))->get('/')->assertOk()->assertSee('Paneliniz yenilendi');

        Livewire::test(PanelAnnouncement::class)
            ->call('dismiss', $this->first->id)
            ->assertDontSee('Paneliniz yenilendi')
            ->call('dismiss', $this->first->id);

        $this->assertSame(1, DB::table('announcement_reads')->count());
        $this->get('/')->assertOk()->assertDontSee('Paneliniz yenilendi');

        $this->flushSession();
        $this->actingAs($this->user('b@example.com'))->get('/')->assertOk()->assertSee('Paneliniz yenilendi');
    }

    public function test_unread_announcements_open_one_after_another(): void
    {
        $second = $this->announcement();

        $this->actingAs($this->user('a@example.com'));
        Livewire::test(PanelAnnouncement::class)
            ->assertSee('Bayram mesaisi')->assertDontSee('Paneliniz yenilendi')
            ->call('dismiss', $second->id)
            ->assertSee('Paneliniz yenilendi')->assertDontSee('Bayram mesaisi');
    }

    public function test_only_published_announcements_are_shown(): void
    {
        $this->first->delete();
        $this->actingAs($this->user('a@example.com'));

        $cases = [
            [['is_active' => false], AnnouncementStatusEnum::Off, false],
            [['starts_at' => '2026-12-26'], AnnouncementStatusEnum::Scheduled, false],
            [['starts_at' => '2026-12-01', 'ends_at' => '2026-12-24'], AnnouncementStatusEnum::Ended, false],
            [['starts_at' => '2026-12-01', 'ends_at' => '2026-12-25'], AnnouncementStatusEnum::Published, true],
        ];

        foreach ($cases as [$attributes, $status, $isShown]) {
            $announcement = $this->announcement($attributes);
            $this->assertSame($status, $announcement->status);
            $page = Livewire::test(PanelAnnouncement::class);
            $isShown ? $page->assertSee('Bayram mesaisi') : $page->assertDontSee('Bayram mesaisi');
            $announcement->delete();
        }
    }

    public function test_unsafe_html_is_removed_from_the_popup(): void
    {
        $this->announcement(['body' => '<p>Merhaba <strong>dostlar</strong><img src=x onerror="alert(1)"></p><script>alert(2)</script>']);

        $this->actingAs($this->user('a@example.com'));
        Livewire::test(PanelAnnouncement::class)
            ->assertSee('<strong>dostlar</strong>', false)
            ->assertDontSee('onerror', false)
            ->assertDontSee('alert(2)', false);
    }

    public function test_guests_see_nothing_and_cannot_dismiss(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Paneliniz yenilendi');
        Livewire::test(PanelAnnouncement::class)->call('dismiss', $this->first->id)->assertForbidden();
    }

    public function test_panel_still_opens_when_the_tables_are_missing(): void
    {
        $user = $this->user('a@example.com');
        Schema::drop('announcement_reads');
        Schema::drop('announcements');

        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('Paneliniz yenilendi');
    }

    public function test_menu_is_hidden_and_blocked_without_the_permission(): void
    {
        $url = AnnouncementResource::getUrl();

        $this->actingAs($this->user('a@example.com'))->get('/')->assertOk()->assertDontSee($url);
        $this->get($url)->assertForbidden();
    }

    public function test_a_user_who_may_only_view_cannot_change_anything(): void
    {
        $url = AnnouncementResource::getUrl();

        $this->actingAs($this->user('b@example.com', ['view_any_announcement']))->get('/')->assertOk()->assertSee($url);
        $this->get($url)->assertOk();
        Livewire::test(ManageAnnouncements::class)
            ->assertActionHidden('create')
            ->assertTableActionHidden('edit', $this->first)
            ->assertTableActionHidden('delete', $this->first);
    }

    public function test_an_authorized_user_can_create_edit_and_delete(): void
    {
        $user = $this->user('a@example.com', ['view_any_announcement', 'create_announcement', 'update_announcement', 'delete_announcement']);
        $this->actingAs($user);

        Livewire::test(ManageAnnouncements::class)
            ->callAction('create', ['title' => '', 'body' => '<p>x</p>', 'starts_at' => '2026-12-25', 'ends_at' => '2026-12-20'])
            ->assertHasActionErrors(['title', 'ends_at']);

        $page = Livewire::test(ManageAnnouncements::class)
            ->callAction('create', ['title' => 'Yeni', 'body' => '<p>Metin</p>', 'starts_at' => '2026-12-25', 'is_active' => true])
            ->assertHasNoActionErrors();

        $announcement = Announcement::query()->where('title', 'Yeni')->sole();
        $this->assertSame($user->id, $announcement->created_by);

        $page->callTableAction('edit', $announcement, ['title' => 'Düzeltildi'])->assertHasNoTableActionErrors();
        $this->assertSame('Düzeltildi', $announcement->refresh()->title);
        $this->assertSame($user->id, $announcement->updated_by);

        $announcement->readers()->attach($user, ['read_at' => now()]);
        $page->callTableAction('delete', $announcement);
        $this->assertModelMissing($announcement);
        $this->assertSame(0, DB::table('announcement_reads')->count());
    }

    public function test_a_symbol_at_the_start_of_the_title_is_shown_separately(): void
    {
        $cases = [
            '🔐 Şifre Yenileme' => ['🔐', 'Şifre Yenileme'],
            '⚠️ Dikkat' => ['⚠️', 'Dikkat'],
            'Paneliniz yenilendi' => [null, 'Paneliniz yenilendi'],
            'Şifre 🔐' => [null, 'Şifre 🔐'],
            '2027 takvimi' => [null, '2027 takvimi'],
            '🔐' => [null, '🔐'],
        ];

        foreach ($cases as $title => [$symbol, $text]) {
            $announcement = new Announcement(['title' => (string) $title]);

            $this->assertSame($symbol, $announcement->symbol());
            $this->assertSame($text, $announcement->titleWithoutSymbol());
        }
    }
}
