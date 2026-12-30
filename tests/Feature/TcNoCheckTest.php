<?php

namespace Tests\Feature;

use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Models\Employee;
use App\Models\User;
use App\Services\TcNoCheck;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TcNoCheckTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = '10000000146';

    /** @var array<string, Employee> */
    private array $people = [];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Storage::fake('local');

        foreach (['view_any_employee', 'view_all_employees', 'export_employees', 'view_tc_no'] as $name) {
            Permission::findOrCreate($name);
        }

        $people = [
            'saglam' => ['12345678950'],
            'bos' => [null],
            'bosluk' => [''],
            'kisa' => ['1234567'],
            'sifir' => ['01234567890'],
            'harf' => ['1234567895A'],
            'onuncu' => ['12345678940'],
            'onbirinci' => ['12345678951'],
            'ikiz1' => [self::VALID],
            'ikiz2' => [self::VALID],
            'ayrilan' => [self::VALID, 100],
            'donen' => ['11111111110'],
            'eski' => ['11111111110', 100],
        ];

        foreach ($people as $code => $person) {
            $this->people[$code] = Employee::create(['emp_code' => $code, 'tc_no' => $person[0], 'first_name' => $code, 'last_name' => 'X', 'status' => $person[1] ?? 0]);
        }

        $this->user = User::create(['employee_id' => 0, 'name' => 'IK', 'email' => 'ik@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);
        $this->user->givePermissionTo('view_any_employee', 'view_all_employees', 'export_employees');
        $this->actingAs($this->user);
    }

    public function test_each_choice_lists_the_right_people(): void
    {
        $this->assertSame(['bos', 'bosluk'], $this->codes(TcNoCheck::MISSING));
        $this->assertSame(['harf', 'kisa', 'onbirinci', 'onuncu', 'sifir'], $this->codes(TcNoCheck::INVALID));
        $this->assertSame(['ikiz1', 'ikiz2'], $this->codes(TcNoCheck::DUPLICATE));
        $this->assertSame(['bos', 'bosluk', 'harf', 'ikiz1', 'ikiz2', 'kisa', 'onbirinci', 'onuncu', 'sifir'], $this->codes(TcNoCheck::ANY));
        $this->assertCount(13, $this->codes(null));
    }

    public function test_the_list_and_the_explanation_always_agree(): void
    {
        foreach (range(1, 300) as $number) {
            Employee::create(['emp_code' => "r{$number}", 'tc_no' => (string) random_int(10000000000, 99999999999), 'first_name' => 'R', 'last_name' => 'X', 'status' => 0]);
        }

        $explained = Employee::all()->filter(fn (Employee $employee): bool => app(TcNoCheck::class)->describe($employee, $this->user) !== null);

        $this->assertSame($this->codes(TcNoCheck::ANY), $explained->pluck('emp_code')->sort()->values()->all());
    }

    public function test_the_explanation_says_what_is_wrong_without_the_number(): void
    {
        $describe = fn (string $code): ?string => app(TcNoCheck::class)->describe($this->people[$code], $this->user);

        $this->assertNull($describe('saglam'));
        $this->assertNull($describe('donen'));
        $this->assertSame(__('ui.tc_note_missing'), $describe('bos'));
        $this->assertSame('TC 7 haneli, 11 hane olmalı.', $describe('kisa'));
        $this->assertSame(__('ui.tc_note_zero'), $describe('sifir'));
        $this->assertSame(__('ui.tc_note_characters'), $describe('harf'));
        $this->assertSame(__('ui.tc_note_checksum'), $describe('onbirinci'));
        $this->assertSame('Aynı TC başka aktif personelde de kayıtlı (sicil: ikiz2).', $describe('ikiz1'));
    }

    public function test_a_number_shared_by_many_names_only_a_few(): void
    {
        foreach (range(1, 8) as $number) {
            $this->people["s{$number}"] = Employee::create(['emp_code' => "s{$number}", 'tc_no' => '11111111111', 'first_name' => 'S', 'last_name' => 'X', 'status' => 0]);
        }

        $this->assertStringEndsWith('(sicil: s2, s3, s4, s5, s6 ve 2 kişi daha).', app(TcNoCheck::class)->describe($this->people['s1'], $this->user));
    }

    public function test_a_colleague_outside_the_scope_is_not_named(): void
    {
        $this->user->revokePermissionTo('view_all_employees');

        $this->assertSame(__('ui.tc_note_duplicate'), app(TcNoCheck::class)->describe($this->people['ikiz1'], $this->user->fresh()));
    }

    public function test_the_filtered_list_shows_the_reason_and_is_exported_as_seen(): void
    {
        Livewire::test(ListEmployees::class)
            ->assertTableColumnHidden('tc_note')
            ->filterTable('tc_issue', TcNoCheck::MISSING)
            ->assertCanSeeTableRecords([$this->people['bos'], $this->people['bosluk']])
            ->assertCanNotSeeTableRecords([$this->people['saglam'], $this->people['kisa']])
            ->assertTableColumnVisible('tc_note')
            ->assertSee('TC yok');

        $lines = $this->export(TcNoCheck::ANY, ['emp_code', 'tc_note']);
        $this->assertCount(9, $lines);
        $this->assertStringContainsString('TC 7 haneli', $lines->first(fn (string $line): bool => str_starts_with($line, 'kisa')));
        $this->assertStringContainsString('sicil: ikiz1', $lines->first(fn (string $line): bool => str_starts_with($line, 'ikiz2')));
    }

    public function test_the_number_itself_needs_its_own_permission(): void
    {
        $names = fn () => collect(\App\Filament\Exports\EmployeeExporter::getColumns())->map->getName();
        $this->assertNotContains('tc_no', $names());

        $this->user->givePermissionTo('view_tc_no');
        $this->assertContains('tc_no', $names());
    }

    public function test_without_the_permission_there_is_no_check_and_no_export(): void
    {
        $this->user->revokePermissionTo('export_employees');
        $this->actingAs($this->user->fresh());

        Livewire::withQueryParams(['tableFilters' => ['tc_issue' => ['value' => TcNoCheck::MISSING]]])
            ->test(ListEmployees::class)
            ->assertTableActionHidden('export')
            ->assertTableFilterHidden('tc_issue')
            ->assertTableColumnHidden('tc_note')
            ->assertCountTableRecords(13)
            ->call('mountTableAction', 'export');

        $this->assertSame(0, Export::count());
    }

    public function test_the_export_stays_within_the_users_scope(): void
    {
        $this->user->revokePermissionTo('view_all_employees');
        $this->actingAs($this->user->fresh());

        $this->assertCount(0, Livewire::test(ListEmployees::class)->filterTable('tc_issue', TcNoCheck::ANY)->instance()->getTableRecords());
    }

    public function test_the_migration_gives_the_permission_to_the_main_role_only(): void
    {
        Permission::where('name', 'export_employees')->delete();
        $main = Role::create(['name' => 'super_admin']);
        $other = Role::create(['name' => 'IK']);

        (require database_path('migrations/2026_12_30_000001_add_export_employees_permission.php'))->up();

        $this->assertTrue($main->fresh()->hasPermissionTo('export_employees'));
        $this->assertFalse($other->fresh()->hasPermissionTo('export_employees'));
    }

    /**
     * @return list<string>
     */
    private function codes(?string $issue): array
    {
        return TcNoCheck::filter(Employee::query(), $issue)->pluck('emp_code')->sort()->values()->all();
    }

    /**
     * @param  list<string>  $columns
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function export(string $issue, array $columns): \Illuminate\Support\Collection
    {
        Livewire::test(ListEmployees::class)
            ->filterTable('tc_issue', $issue)
            ->callTableAction('export', data: ['columnMap' => array_fill_keys($columns, ['isEnabled' => true, 'label' => 'x'])]);
        $export = Export::sole();

        return collect(Storage::disk('local')->files($export->getFileDirectory()))
            ->filter(fn (string $file): bool => preg_match('/\/\d{16}\.csv$/', $file) === 1)
            ->flatMap(fn (string $file): array => array_filter(explode("\n", trim(Storage::disk('local')->get($file)))))
            ->values();
    }
}
