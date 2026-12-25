<?php

namespace Tests\Feature;

use App\Enums\BooleanStatusEnum;
use App\Enums\ManagerTypeEnum;
use App\Filament\Resources\DepartmentStaffResource;
use App\Filament\Resources\DepartmentStaffResource\Pages\ListDepartmentStaff;
use App\Filament\Resources\DepartmentStaffResource\Pages\ViewDepartmentStaff;
use App\Filament\Resources\EmployeeResource\RelationManagers\CardReportsRelationManager;
use App\Filament\Resources\StaffResource;
use App\Filament\Resources\StaffResource\Pages\ListStaff;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Report;
use App\Models\Staff;
use App\Models\User;
use App\Services\StaffAssignmentService;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DepartmentStaffTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Employee> */
    private array $people = [];

    /** @var array<string, Department> */
    private array $departments = [];

    private User $hr;

    private Manager $hrRecord;

    private Manager $bossA;

    private Manager $bossB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Storage::fake('local');

        foreach (['A', 'B', 'MERKEZ'] as $i => $name) {
            $this->departments[$name] = Department::create(['source_id' => $i + 1, 'name' => $name]);
        }

        foreach (['hr' => 'MERKEZ', 'bossA' => 'A', 'a1' => 'A', 'a2' => 'A', 'aPassive' => 'A', 'bossB' => 'B', 'b1' => 'B', 'b2' => 'B'] as $key => $department) {
            $this->people[$key] = Employee::create(['emp_code' => $key, 'department_id' => $this->departments[$department]->id, 'first_name' => $key, 'last_name' => 'X', 'status' => $key === 'aPassive' ? 100 : 0]);
            $this->report($key, '2026-12-25', $department);
        }

        foreach (['view_any_staff', 'view_staff', 'create_staff', 'delete_staff', 'export_staff', 'export_reports', 'view_any_report', 'view_all_staff', 'view_tc_no'] as $name) {
            Permission::findOrCreate($name);
        }

        Role::create(['name' => 'super_admin'])->givePermissionTo(Permission::all());
        Role::create(['name' => 'IK'])->givePermissionTo(Permission::whereNotIn('name', ['view_all_staff', 'view_tc_no'])->get());

        $this->hr = $this->user('hr', 'IK');
        $this->hrRecord = $this->manager('hr', ManagerTypeEnum::HR);
        $this->hrRecord->departments()->sync([$this->departments['A']->id]);
        $this->bossA = $this->manager('bossA');
        $this->bossB = $this->manager('bossB');
        $this->actingAs($this->hr);
    }

    public function test_hr_lists_everyone_in_its_departments_and_nobody_else(): void
    {
        $this->assertSame(['a1', 'a2', 'bossA'], $this->listed());
        $this->assertSame('3', DepartmentStaffResource::getNavigationBadge());
        $this->assertSame(['aPassive'], $this->listed(['tableFilters.status.value' => 100]));

        $this->hrRecord->departments()->sync([$this->departments['B']->id]);
        $this->assertSame(['b1', 'b2', 'bossB'], $this->listed());

        $this->hrRecord->departments()->sync([]);
        $this->assertSame([], $this->listed());
    }

    public function test_query_count_does_not_grow_with_the_list(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(ListDepartmentStaff::class)->assertOk();

            return count(DB::getQueryLog());
        };
        $few = $count();

        foreach (range(1, 7) as $i) {
            $employee = Employee::create(['emp_code' => "yeni{$i}", 'department_id' => $this->departments['A']->id, 'first_name' => 'Yeni', 'last_name' => (string) $i, 'status' => 0]);
            Staff::create(['manager_id' => $this->bossA->id, 'employee_id' => $employee->id, 'created_by' => 1]);
        }

        $this->assertLessThanOrEqual($few + 3, $count());
        $this->assertLessThan(60, $few);
    }

    public function test_individually_assigned_people_are_listed_once(): void
    {
        foreach (['a1', 'b1'] as $key) {
            $this->assign($this->hrRecord, $key);
        }

        $this->assertSame(['a1', 'a2', 'b1', 'bossA'], $this->listed());
    }

    public function test_only_hr_gets_this_screen_and_managers_keep_theirs(): void
    {
        $this->assertTrue(DepartmentStaffResource::canViewAny());
        $this->assertFalse(StaffResource::shouldRegisterNavigation());

        $mine = $this->assign($this->bossA, 'a1');
        $other = $this->assign($this->bossB, 'b1');

        foreach ([$this->user('bossA', 'IK'), $this->user(null, 'super_admin')] as $user) {
            $this->flushSession();
            $this->actingAs($user);
            $this->assertTrue(StaffResource::shouldRegisterNavigation());
            $this->get(DepartmentStaffResource::getUrl())->assertForbidden();
            $this->get(DepartmentStaffResource::getUrl('view', ['record' => $this->people['a1']]))->assertForbidden();
        }

        $this->actingAs($this->user('bossA', 'IK'));
        Livewire::test(ListStaff::class)->assertNoRedirect()->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);

    }

    public function test_the_old_address_takes_hr_to_the_new_screen(): void
    {
        Livewire::test(ListStaff::class)->assertRedirect(DepartmentStaffResource::getUrl());
    }

    public function test_an_inactive_hr_record_closes_the_screen(): void
    {
        $this->get(DepartmentStaffResource::getUrl())->assertOk();

        $this->hrRecord->update(['status' => 100]);
        $this->get(DepartmentStaffResource::getUrl())->assertForbidden();
    }

    public function test_managers_outside_the_departments_are_not_named(): void
    {
        $this->assign($this->bossA, 'a1');
        $this->assign($this->bossB, 'a1');
        $this->assign($this->bossB, 'a2');

        Livewire::test(ListDepartmentStaff::class)
            ->assertTableColumnStateSet('managers', ['bossA X', __('ui.manager_outside_scope')], $this->people['a1']->id)
            ->assertTableColumnStateSet('managers', [__('ui.manager_outside_scope')], $this->people['a2']->id)
            ->assertDontSee('bossB');

        $this->assertSame(['bossA'], $this->listed(['tableFilters.has_manager.value' => false]));
        $this->assertSame(['a1', 'a2'], $this->listed(['tableFilters.has_manager.value' => true]));
        $this->assertSame(['a1'], $this->listed(['tableFilters.manager.value' => $this->bossA->id]));
        $this->assertSame([], $this->listed(['tableFilters.manager.value' => $this->bossB->id]));
    }

    public function test_hr_assigns_changes_and_removes_a_manager(): void
    {
        $second = $this->manager('a2');
        $this->assign($this->bossB, 'a1');
        $save = fn (array $ids) => Livewire::test(ListDepartmentStaff::class)
            ->callTableAction('assignManagers', $this->people['a1'], ['manager_ids' => $ids])
            ->assertHasNoTableActionErrors();

        $save([$this->bossA->id]);
        $this->assertEqualsCanonicalizing([$this->bossA->id, $this->bossB->id], $this->managersOf('a1'));
        $this->assertSame(BooleanStatusEnum::YES, $this->people['a1']->fresh()->is_staff);

        $save([$second->id]);
        $this->assertEqualsCanonicalizing([$second->id, $this->bossB->id], $this->managersOf('a1'));
        $this->assertEquals($this->hr->id, Staff::onlyTrashed()->firstWhere('manager_id', $this->bossA->id)->deleted_by);

        $save([]);
        $this->assertSame([$this->bossB->id], $this->managersOf('a1'));
        $this->assertSame(BooleanStatusEnum::YES, $this->people['a1']->fresh()->is_staff);

        $save([$this->bossA->id]);
        $this->assertContains($this->bossA->id, $this->managersOf('a1'));
    }

    public function test_an_assigned_person_becomes_visible_to_that_manager(): void
    {
        $boss = $this->user('bossA', 'IK');
        $service = app(StaffAssignmentService::class);

        $service->sync($this->people['a1'], [$this->bossA->id], $this->hr);
        $this->actingAs($boss);
        Livewire::test(ListStaff::class)->assertCountTableRecords(1);

        $service->sync($this->people['a1'], [], $this->hr);
        Livewire::test(ListStaff::class)->assertCountTableRecords(0);
        $this->assertSame(BooleanStatusEnum::NO, $this->people['a1']->fresh()->is_staff);
    }

    public function test_forged_assignments_are_refused(): void
    {
        $service = app(StaffAssignmentService::class);
        $selfManager = $this->manager('a2');
        $passive = $this->manager('aPassive');
        $passive->update(['status' => 100]);

        foreach ([
            'başka departmanın personeli' => ['b1', $this->bossA->id],
            'pasif personel' => ['aPassive', $this->bossA->id],
            'başka departmanın amiri' => ['a1', $this->bossB->id],
            'İK kaydı' => ['a1', $this->hrRecord->id],
            'kendisi' => ['a2', $selfManager->id],
            'pasif amir' => ['a1', $passive->id],
        ] as $case => [$person, $managerId]) {
            try {
                $service->sync($this->people[$person], [$managerId], $this->hr);
                $this->fail($case);
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode(), $case);
            }
        }

        $this->assertSame(0, Staff::count());
        $this->assertSame([$selfManager->id => 'a2 X', $this->bossA->id => 'bossA X'], $service->options($this->people['a1'], $this->hr));
    }

    public function test_assignment_follows_the_role_permissions(): void
    {
        $this->assign($this->bossA, 'a1');
        $role = Role::findByName('IK');

        $role->revokePermissionTo('delete_staff');
        $this->actingAs($this->hr->fresh());
        Livewire::test(ListDepartmentStaff::class)
            ->callTableAction('assignManagers', $this->people['a1'], ['manager_ids' => []])
            ->assertHasTableActionErrors(['manager_ids']);
        $this->assertSame([$this->bossA->id], $this->managersOf('a1'));

        $role->revokePermissionTo('create_staff');
        $this->actingAs($this->hr->fresh());
        Livewire::test(ListDepartmentStaff::class)->assertTableActionHidden('assignManagers', $this->people['a1']);
    }

    public function test_person_page_shows_only_the_days_hr_may_see(): void
    {
        $this->report('a1', '2026-12-24', 'B');

        $this->get(DepartmentStaffResource::getUrl('view', ['record' => $this->people['a1']]))->assertOk()->assertSee('a1 X');
        $this->get(DepartmentStaffResource::getUrl('view', ['record' => $this->people['b1']]))->assertNotFound();

        Livewire::test(CardReportsRelationManager::class, ['ownerRecord' => $this->people['a1'], 'pageClass' => ViewDepartmentStaff::class])
            ->set('tableFilters.today.isActive', false)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords(Report::where('employee_id', $this->people['a1']->id)->where('department_id', $this->departments['A']->id)->get());
    }

    public function test_excel_holds_the_listed_people_only(): void
    {
        $this->assign($this->bossA, 'a1');
        $this->assign($this->bossB, 'a2');
        $columns = collect(['emp_code', 'full_name', 'department.display_name', 'latestReport.position_name', 'managers'])
            ->mapWithKeys(fn (string $name): array => [$name => ['isEnabled' => true, 'label' => $name]])->all();

        Livewire::test(ListDepartmentStaff::class)->callTableAction('export', data: ['columnMap' => $columns])->assertHasNoTableActionErrors();

        $export = Export::firstOrFail();
        $this->assertSame([3, 3], [$export->total_rows, $export->successful_rows]);
        $csv = collect(Storage::disk('local')->files($export->getFileDirectory()))->filter(fn (string $file): bool => preg_match('/\/\d{16}\.csv$/', $file) === 1)->map(fn (string $file): string => Storage::disk('local')->get($file))->implode('');
        $rows = collect(array_filter(explode("\n", trim($csv))))->map(fn (string $line): array => str_getcsv($line))->sortBy(0)->values()->all();
        $this->assertSame([
            ['a1', 'a1 X', 'A', 'Uzman', 'bossA X'],
            ['a2', 'a2 X', 'A', 'Uzman', __('ui.manager_outside_scope')],
            ['bossA', 'bossA X', 'A', 'Uzman', ''],
        ], $rows);
    }

    public function test_role_form_has_no_second_permission_row(): void
    {
        $this->assertNotContains(DepartmentStaffResource::class, collect(FilamentShield::getResources())->pluck('fqcn')->all());
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private function listed(array $state = []): array
    {
        $page = Livewire::test(ListDepartmentStaff::class);

        foreach ($state as $key => $value) {
            $page->set($key, $value);
        }

        return collect($page->instance()->getTableRecords()->items())->pluck('emp_code')->sort()->values()->all();
    }

    /**
     * @return list<int>
     */
    private function managersOf(string $key): array
    {
        return Staff::where('employee_id', $this->people[$key]->id)->pluck('manager_id')->all();
    }

    private function assign(Manager $manager, string $key): Staff
    {
        return Staff::create(['manager_id' => $manager->id, 'employee_id' => $this->people[$key]->id, 'created_by' => 1]);
    }

    private function manager(string $key, ManagerTypeEnum $type = ManagerTypeEnum::MANAGER): Manager
    {
        return Manager::create(['employee_id' => $this->people[$key]->id, 'type' => $type, 'status' => 0, 'created_by' => 1]);
    }

    private function report(string $key, string $date, string $department): void
    {
        DB::table('reports')->insert(['employee_id' => $this->people[$key]->id, 'external_id' => $key.'_'.str_replace('-', '', $date), 'full_name' => "{$key} X", 'department_id' => $this->departments[$department]->id, 'department_name' => $department, 'position_name' => 'Uzman', 'date' => $date, 'status' => 0]);
    }

    private function user(?string $key, string $role): User
    {
        return User::create(['employee_id' => $key ? $this->people[$key]->id : 0, 'name' => $key ?? 'admin', 'email' => uniqid().'@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1])->assignRole($role);
    }
}
