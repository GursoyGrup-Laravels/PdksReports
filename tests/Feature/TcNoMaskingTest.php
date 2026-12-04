<?php

namespace Tests\Feature;

use App\Filament\Resources\ManagerResource\Pages\ViewManager;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TcNoMaskingTest extends TestCase
{
    use RefreshDatabase;

    private Manager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));

        foreach (['view_any_manager', 'view_manager', 'view_all_managers', 'view_tc_no'] as $name) {
            Permission::findOrCreate($name);
        }

        Role::create(['name' => 'tc_goren'])->givePermissionTo(['view_any_manager', 'view_manager', 'view_all_managers', 'view_tc_no']);
        Role::create(['name' => 'tc_gormeyen'])->givePermissionTo(['view_any_manager', 'view_manager', 'view_all_managers']);

        $employee = Employee::create(['emp_code' => 'e1', 'tc_no' => '99910817464', 'first_name' => 'Ali', 'last_name' => 'Veli', 'status' => 0]);
        $this->manager = Manager::create(['employee_id' => $employee->id, 'status' => 0, 'created_by' => 1]);
    }

    public function test_mask_keeps_first_and_last_three_digits(): void
    {
        $this->assertSame('999*****464', Employee::maskTcNo('99910817464'));
        $this->assertSame('999*****464', Employee::maskTcNo(' 99910817464 '));
        $this->assertSame('******', Employee::maskTcNo('123456'));
        $this->assertNull(Employee::maskTcNo(null));
        $this->assertNull(Employee::maskTcNo(''));
        $this->assertNull(Employee::revealableTcNo(null));
    }

    public function test_permitted_user_sees_masked_tc_with_reveal_button(): void
    {
        $this->actingAs($this->user('tc_goren'));

        Livewire::test(ViewManager::class, ['record' => $this->manager->getRouteKey()])
            ->assertSee('999*****464')
            ->assertSeeHtml('x-on:click.prevent.stop="shown = ! shown"')
            ->assertSee(__('ui.show_tc_no'));
    }

    public function test_user_without_permission_sees_no_tc_at_all(): void
    {
        $this->actingAs($this->user('tc_gormeyen'));

        Livewire::test(ViewManager::class, ['record' => $this->manager->getRouteKey()])
            ->assertDontSee('999*****464')
            ->assertDontSee('99910817464');
    }

    private function user(string $role): User
    {
        $user = User::create(['employee_id' => 0, 'name' => $role, 'email' => "{$role}@example.com", 'password' => 'x', 'status' => 0, 'created_by' => 1]);
        $user->assignRole($role);

        return $user;
    }
}
