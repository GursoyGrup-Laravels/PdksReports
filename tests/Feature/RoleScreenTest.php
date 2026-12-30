<?php

namespace Tests\Feature;

use App\Filament\Resources\RoleResource;
use App\Filament\Resources\RoleResource\Pages\EditRole;
use App\Filament\Resources\RoleResource\Pages\ListRoles;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleScreenTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOM = ['export_employees', 'export_reports', 'export_staff', 'import_reports', 'sync_employees', 'sync_reports', 'view_all_employees', 'view_all_managers', 'view_all_reports', 'view_all_staff', 'view_all_users', 'view_online_users', 'view_tc_no'];

    private Role $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        foreach ([...self::CUSTOM, 'view_role', 'view_any_role', 'create_role', 'update_role', 'delete_role', 'view_any_report', 'view_report', 'view_any_staff', 'view_any_employee', 'widget_ReportsOverview', 'widget_LatestReports'] as $name) {
            Permission::findOrCreate($name);
        }
        $this->superAdmin = Role::findOrCreate('super_admin')->givePermissionTo(Permission::all());
        $this->actingAs(User::create(['employee_id' => 0, 'name' => 'Y', 'email' => 'y@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1])->assignRole('super_admin'));
    }

    public function test_every_label_is_turkish(): void
    {
        $page = Livewire::test(EditRole::class, ['record' => $this->superAdmin->id])->assertOk()->assertSee('Süper Admin');

        foreach (self::CUSTOM as $name) {
            $page->assertSee(__("ui.permission_{$name}"))->assertDontSee(str($name)->headline()->toString());
        }
        $page->assertSee(__('ui.widget_reports_overview'))->assertDontSee('Online Users')->assertDontSee('Reports Overview');
        Livewire::test(ListRoles::class)->assertSee('Süper Admin')->assertDontSee('super_admin');
    }

    public function test_saving_without_a_change_keeps_every_permission_and_the_real_role_name(): void
    {
        $limited = Role::create(['name' => 'İK'])->givePermissionTo(['export_reports', 'view_any_report', 'view_report', 'view_any_staff', 'widget_ReportsOverview']);

        foreach ([$this->superAdmin, $limited] as $role) {
            $before = $role->permissions->pluck('name')->sort()->values()->all();
            $name = $role->name;

            Livewire::test(EditRole::class, ['record' => $role->id])->call('save')->assertHasNoFormErrors();

            $this->assertSame($name, $role->refresh()->name);
            $this->assertSame('web', $role->guard_name);
            $this->assertSame($before, $role->permissions->pluck('name')->sort()->values()->all());
        }
    }

    public function test_an_added_permission_is_stored_under_its_real_name(): void
    {
        $role = Role::create(['name' => 'TC Görme']);

        Livewire::test(EditRole::class, ['record' => $role->id])->fillForm(['custom_permissions' => ['view_tc_no']])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['view_tc_no'], $role->refresh()->permissions->pluck('name')->all());
    }

    public function test_the_main_role_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'Deneme']);

        Livewire::test(ListRoles::class)
            ->assertTableActionHidden('delete', $this->superAdmin)
            ->assertTableActionVisible('delete', $role);
    }

    public function test_the_address_of_the_screen_is_unchanged(): void
    {
        $this->assertStringEndsWith('/shield/roles', RoleResource::getUrl());
        $this->get(RoleResource::getUrl())->assertOk();
        $this->assertCount(1, array_filter(Filament::getResources(), fn (string $class): bool => str_ends_with($class, 'RoleResource')));
    }
}
