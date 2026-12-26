<?php

namespace Tests\Feature;

use App\Enums\ManagerTypeEnum;
use App\Filament\Widgets\LatestReports;
use App\Filament\Widgets\ReportsOverview;
use App\Filament\Widgets\TodaySummary;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Staff;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Employee> */
    private array $people = [];

    /** @var array<string, Department> */
    private array $departments = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));

        foreach (['Teknik', 'Muhasebe', 'Merkez'] as $i => $name) {
            $this->departments[$name] = Department::create(['source_id' => $i + 1, 'name' => $name]);
        }

        // Yalnızca "Okudu" ile başlayanlar bugün kart okuttu; dün herkes okuttu
        foreach (['OkuduTeknik' => 'Teknik', 'YokTeknik' => 'Teknik', 'OkuduMuhasebe' => 'Muhasebe', 'YokMuhasebe' => 'Muhasebe', 'YokAmir' => 'Merkez', 'YokIk' => 'Merkez', 'YokPersonel' => 'Merkez'] as $key => $department) {
            $this->people[$key] = Employee::create(['emp_code' => $key, 'department_id' => $this->departments[$department]->id, 'first_name' => $key, 'last_name' => 'X', 'status' => 0]);
            $this->report($key, $department, '2026-12-25', str_starts_with($key, 'Okudu'));
            $this->report($key, $department, '2026-12-24', true);
        }

        foreach (['super_admin' => ['view_any_report'], 'rapor' => ['view_any_report', 'view_all_reports'], 'basit' => ['view_any_report']] as $role => $permissions) {
            collect($permissions)->each(fn (string $name) => Permission::findOrCreate($name));
            Role::create(['name' => $role])->givePermissionTo($permissions);
        }

        $amir = Manager::create(['employee_id' => $this->people['YokAmir']->id, 'type' => ManagerTypeEnum::MANAGER, 'status' => 0, 'created_by' => 1]);
        foreach (['OkuduTeknik', 'YokMuhasebe'] as $key) {
            Staff::create(['manager_id' => $amir->id, 'employee_id' => $this->people[$key]->id, 'created_by' => 1]);
        }

        Manager::create(['employee_id' => $this->people['YokIk']->id, 'type' => ManagerTypeEnum::HR, 'status' => 0, 'created_by' => 1])
            ->departments()->sync([$this->departments['Muhasebe']->id]);
    }

    /**
     * @return array<string, array{string, ?string, list<string>, int, array<string, string>}>
     */
    public static function viewers(): array
    {
        $everyone = ['OkuduTeknik', 'YokTeknik', 'OkuduMuhasebe', 'YokMuhasebe', 'YokAmir', 'YokIk', 'YokPersonel'];
        $all = ['Merkez' => '0/3', 'Muhasebe' => '1/2', 'Teknik' => '1/2'];

        return [
            'super admin' => ['super_admin', null, $everyone, 2, $all],
            'tüm raporları gören' => ['rapor', null, $everyone, 2, $all],
            'ik yalnızca kendi bölümleri' => ['basit', 'YokIk', ['OkuduMuhasebe', 'YokMuhasebe', 'YokIk'], 1, ['Muhasebe' => '1/2', 'Merkez' => '0/1']],
            'amir yalnızca atanan personeli' => ['basit', 'YokAmir', ['OkuduTeknik', 'YokMuhasebe', 'YokAmir'], 1, ['Merkez' => '0/1', 'Muhasebe' => '0/1', 'Teknik' => '1/1']],
            'normal kullanıcı yalnızca kendisi' => ['basit', 'YokPersonel', ['YokPersonel'], 0, ['Merkez' => '0/1']],
            'personel kaydı olmayan kullanıcı' => ['basit', null, [], 0, []],
        ];
    }

    #[DataProvider('viewers')]
    public function test_each_role_sees_only_its_own_people(string $role, ?string $employee, array $visible, int $checked, array $departments): void
    {
        $this->signIn($role, $employee);
        $page = Livewire::test(ReportsOverview::class)->assertOk();

        foreach ([$page, Livewire::test(TodaySummary::class)->assertOk()] as $widget) {
            $this->assertSame(['expected' => count($visible), 'checked' => $checked, 'not_checked' => count($visible) - $checked], $widget->viewData('counts'));
        }
        $this->assertSame(count($visible), $page->viewData('trend')->last()['total']);
        $this->assertSame(count($visible), $page->viewData('trend')->sum('total'));
        $this->assertSame($departments, $page->viewData('departments')->mapWithKeys(fn (object $row): array => [$row->name => "{$row->checked}/{$row->expected}"])->all());

        $notRead = array_values(array_filter($visible, fn (string $key): bool => str_starts_with($key, 'Yok')));
        $this->assertEqualsCanonicalizing($notRead, $page->viewData('notRead')->map(fn ($report): string => strtok($report->full_name, ' '))->all());

        $latest = Livewire::test(LatestReports::class)->assertOk();
        foreach (array_diff(array_keys($this->people), $visible) as $hidden) {
            $this->assertHidden($page, $hidden);
            $this->assertHidden($latest, $hidden);
        }

        count($departments) > 1 ? $page->assertSee(__('ui.dashboard_departments')) : $page->assertDontSee(__('ui.dashboard_departments'));
    }

    public function test_an_inactive_manager_sees_only_themselves(): void
    {
        Manager::query()->update(['status' => 100]);

        foreach (['YokAmir', 'YokIk'] as $key) {
            $this->signIn('basit', $key);
            $this->assertSame(1, Livewire::test(TodaySummary::class)->viewData('counts')['expected']);
        }
    }

    public function test_page_greets_the_user_and_links_only_when_the_list_is_allowed(): void
    {
        $this->signIn('basit', 'YokAmir');
        $this->get('/')->assertOk()->assertSee('Merhaba, YokAmir')->assertSee('25 Aralık 2026, Cuma');
        Livewire::test(TodaySummary::class)->assertSee('activeTab=checked', false)->assertSee('activeTab=not_checked', false)->assertSee('Son güncelleme: bugün 11:40');

        $this->actingAs($this->user('yetkisiz', $this->people['YokPersonel']->id));
        Livewire::test(TodaySummary::class)->assertOk()->assertDontSee('activeTab=', false);
        Livewire::test(ReportsOverview::class)->assertOk()->assertDontSee('activeTab=', false);
    }

    public function test_page_opens_on_a_day_without_any_data(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $this->signIn('super_admin', null);

        Livewire::test(TodaySummary::class)->assertOk()->assertSee(__('ui.dashboard_no_data_today'))->assertSee('%0');
        Livewire::test(ReportsOverview::class)->assertOk()->assertSee(__('ui.dashboard_no_data_today'));
    }

    private function assertHidden(Testable $page, string $name): void
    {
        $this->assertStringNotContainsString("{$name} X", $page->html());
    }

    private function signIn(string $role, ?string $employee): void
    {
        $this->actingAs($this->user($employee ?? $role, $employee ? $this->people[$employee]->id : 0)->assignRole($role));
    }

    private function user(string $name, int $employeeId): User
    {
        return User::create(['employee_id' => $employeeId, 'name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);
    }

    private function report(string $key, string $department, string $date, bool $read): void
    {
        DB::table('reports')->insert([
            'employee_id' => $this->people[$key]->id,
            'external_id' => $key.'_'.str_replace('-', '', $date),
            'full_name' => "{$key} X",
            'department_id' => $this->departments[$department]->id,
            'department_name' => $department,
            'date' => $date,
            'status' => 0,
            'first_reading' => $read ? "{$date} 08:00:00" : null,
            'last_reading' => $read ? "{$date} 11:00:00" : null,
            'updated_at' => "{$date} 11:40:00",
        ]);
    }
}
