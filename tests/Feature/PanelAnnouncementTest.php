<?php

namespace Tests\Feature;

use App\Livewire\PanelAnnouncement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class PanelAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
    }

    private function user(string $email): User
    {
        return User::create(['employee_id' => 0, 'name' => 'K', 'email' => $email, 'password' => 'x', 'status' => 0, 'created_by' => 1]);
    }

    public function test_each_user_sees_it_until_they_dismiss_it(): void
    {
        $first = $this->user('a@example.com');
        $second = $this->user('b@example.com');

        $this->actingAs($first)->get('/')->assertOk()->assertSee(__('ui.announcement_title'));

        Livewire::test(PanelAnnouncement::class)
            ->assertSee(__('ui.announcement_button'))
            ->call('dismiss')
            ->assertDontSee(__('ui.announcement_button'))
            ->call('dismiss');

        $this->assertSame(1, DB::table('announcement_reads')->count());
        $this->get('/')->assertOk()->assertDontSee(__('ui.announcement_title'));
        $this->flushSession();
        $this->actingAs($second)->get('/')->assertOk()->assertSee(__('ui.announcement_title'));
    }

    public function test_it_is_hidden_from_guests_and_accounts_created_later(): void
    {
        $this->get('/login')->assertOk()->assertDontSee(__('ui.announcement_title'));
        Livewire::test(PanelAnnouncement::class)->call('dismiss')->assertForbidden();

        $this->travelTo('2027-02-01 09:00:00');
        $this->actingAs($this->user('yeni@example.com'))->get('/')->assertOk()->assertDontSee(__('ui.announcement_title'));
    }

    public function test_panel_still_opens_when_the_table_is_missing(): void
    {
        $user = $this->user('a@example.com');
        Schema::drop('announcement_reads');

        $this->actingAs($user)->get('/')->assertOk()->assertDontSee(__('ui.announcement_title'));
    }
}
