<?php

namespace Tests\Feature;

use App\Enums\ManagerTypeEnum;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\EmployeeResource\RelationManagers\CardReportsRelationManager;
use App\Filament\Resources\EmployeeResource\RelationManagers\ManagersRelationManager;
use App\Filament\Resources\EmployeeResource\RelationManagers\TeamRelationManager;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Staff;
use App\Models\User;
use App\Services\EmployeeCardSummary;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Employee> */
    private array $people = [];

    /** @var array<string, Department> */
    private array $departments = [];

    private Manager $bossA;

    private Manager $bossB;

    private User $hr;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));

        foreach (['A', 'B'] as $i => $name) {
            $this->departments[$name] = Department::create(['source_id' => $i + 1, 'name' => "Bölüm {$name}"]);
        }
        foreach (['hr' => 'B', 'bossA' => 'A', 'a1' => 'A', 'bossB' => 'B', 'b1' => 'B'] as $key => $department) {
            $this->people[$key] = Employee::create(['emp_code' => $key, 'department_id' => $this->departments[$department]->id, 'first_name' => $key, 'last_name' => 'X', 'tc_no' => '10000000146', 'status' => 0]);
        }
        foreach (['view_any_employee', 'view_employee', 'view_any_report', 'view_any_staff', 'create_staff', 'delete_staff', 'view_any_user', 'view_user', 'view_tc_no'] as $name) {
            Permission::findOrCreate($name);
        }
        Role::create(['name' => 'super_admin'])->givePermissionTo(Permission::all());
        Role::create(['name' => 'IK'])->givePermissionTo(Permission::whereNotIn('name', ['view_any_user', 'view_user', 'view_tc_no'])->get());

        $this->hr = $this->user('hr', 'IK');
        $this->admin = $this->user(null, 'super_admin');
        $this->manager('hr', ManagerTypeEnum::HR)->departments()->sync([$this->departments['A']->id]);
        $this->bossA = $this->manager('bossA');
        $this->bossB = $this->manager('bossB');

        $this->report('a1', '2026-12-25', 'A', '08:05', null, null);
        $this->report('a1', '2026-12-24', 'A', '08:00', '18:00', '10:00:00');
        $this->report('a1', '2026-12-23', 'A', '09:00', '17:00', '08:00:00');
        $this->report('a1', '2026-12-22', 'A', null, null, null);
        $this->report('a1', '2026-12-21', 'B', '06:00', '20:00', '14:00:00');
    }

    public function test_admin_opens_a_complete_profile_from_the_list(): void
    {
        $account = $this->user('a1', 'IK');
        $this->assign($this->bossA, 'a1');
        $this->actingAs($this->admin);

        Livewire::test(ListEmployees::class)->assertTableActionVisible('view', $this->people['a1']);
        $this->get(EmployeeResource::getUrl('view', ['record' => $this->people['a1']]))
            ->assertOk()
            ->assertSee(['a1 X', 'Bölüm A', 'bossA X', __('ui.card_history'), __('ui.manager_history'), __('ui.panel_access_open'), 'users/'.$account->id])
            ->assertDontSee(__('ui.team_members'));
        $this->get(EmployeeResource::getUrl('view', ['record' => $this->people['bossA']]))->assertSee(__('ui.team_members'));
    }

    public function test_summary_counts_only_the_visible_days(): void
    {
        $summary = EmployeeCardSummary::for($this->people['a1'], $this->hr);
        $this->assertSame([3, '9 sa 0 dk', '08:05'], [$summary['daysRead'], $summary['average'], $summary['today']]);
        $this->assertSame([14, 0], [$summary['chart']->count(), $summary['chart']->firstWhere(fn (array $day): bool => $day['date']->toDateString() === '2026-12-21')['minutes']]);

        $this->assertSame(4, EmployeeCardSummary::for($this->people['a1'], $this->admin)['daysRead']);

        $empty = EmployeeCardSummary::for($this->people['b1'], $this->admin);
        $this->assertSame([0, null, null, null], [$empty['daysRead'], $empty['average'], $empty['last'], $empty['today']]);
    }

    public function test_hr_sees_only_its_people_days_and_managers(): void
    {
        $this->assign($this->bossA, 'a1');
        $this->assign($this->bossB, 'a1');
        $this->user('a1', 'IK');
        $this->actingAs($this->hr);

        $this->get(EmployeeResource::getUrl('view', ['record' => $this->people['b1']]))->assertNotFound();
        $this->get(EmployeeResource::getUrl('view', ['record' => $this->people['a1']]))
            ->assertOk()
            ->assertSee(['bossA X', __('ui.manager_outside_scope')])
            ->assertDontSee(['bossB', '10000000146', __('ui.panel_user')]);

        $this->relation(CardReportsRelationManager::class, 'a1')->assertCountTableRecords(4);
        $this->relation(ManagersRelationManager::class, 'a1')->assertCountTableRecords(1)->assertSee('bossA X')->assertDontSee('bossB');
    }

    public function test_team_lists_only_visible_people(): void
    {
        $this->assign($this->bossA, 'a1');
        $this->assign($this->bossA, 'b1');

        $this->actingAs($this->hr);
        $this->relation(TeamRelationManager::class, 'bossA')->assertCountTableRecords(1)->assertSee('a1 X')->assertDontSee('b1 X');

        $this->actingAs($this->admin);
        $this->relation(TeamRelationManager::class, 'bossA')->assertCountTableRecords(2);
    }

    public function test_former_managers_stay_in_the_history_after_a_change(): void
    {
        $this->assign($this->bossA, 'a1');
        $this->actingAs($this->admin);

        $page = Livewire::test(ViewEmployee::class, ['record' => $this->people['a1']->id])
            ->callAction('assignManagers', ['manager_ids' => [$this->bossB->id]])
            ->assertHasNoActionErrors()
            ->assertDispatched('managers-assigned')
            ->assertSee('bossB X')
            ->assertDontSee(__('ui.manager_outside_scope'));
        $page->call('$refresh')->assertSee('bossB X')->assertDontSee(__('ui.manager_outside_scope'));

        $this->relation(ManagersRelationManager::class, 'a1')->assertCountTableRecords(2)->assertSee(__('ui.assignment_continues'));
    }

    public function test_page_needs_the_view_permission(): void
    {
        Role::findByName('IK')->revokePermissionTo('view_employee');
        $this->actingAs($this->hr->fresh())->get(EmployeeResource::getUrl('view', ['record' => $this->people['a1']]))->assertForbidden();
    }

    private function relation(string $manager, string $person): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::test($manager, ['ownerRecord' => $this->people[$person], 'pageClass' => ViewEmployee::class]);
    }

    private function assign(Manager $manager, string $key): Staff
    {
        return Staff::create(['manager_id' => $manager->id, 'employee_id' => $this->people[$key]->id, 'created_by' => 1]);
    }

    private function manager(string $key, ManagerTypeEnum $type = ManagerTypeEnum::MANAGER): Manager
    {
        return Manager::create(['employee_id' => $this->people[$key]->id, 'type' => $type, 'status' => 0, 'created_by' => 1]);
    }

    private function report(string $key, string $date, string $department, ?string $first, ?string $last, ?string $working): void
    {
        DB::table('reports')->insert(['employee_id' => $this->people[$key]->id, 'external_id' => $key.'_'.str_replace('-', '', $date), 'full_name' => "{$key} X", 'department_id' => $this->departments[$department]->id, 'department_name' => "Bölüm {$department}", 'position_name' => 'Uzman', 'date' => $date, 'status' => 0, 'first_reading' => $first ? "{$date} {$first}:00" : null, 'last_reading' => $last ? "{$date} {$last}:00" : null, 'working_time' => $working]);
    }

    private function user(?string $key, string $role): User
    {
        return User::create(['employee_id' => $key ? $this->people[$key]->id : 0, 'name' => $key ?? 'admin', 'email' => uniqid().'@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1])->assignRole($role);
    }
}
