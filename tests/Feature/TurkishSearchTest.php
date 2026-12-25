<?php

namespace Tests\Feature;

use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\ReportResource\Pages\ListReports;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Employee;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TurkishSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));

        foreach (['view_any_report', 'view_any_employee', 'view_any_user'] as $name) {
            Permission::findOrCreate($name);
        }

        $admin = $this->user('Yönetici');
        $admin->assignRole(Role::findOrCreate('super_admin')->givePermissionTo(Permission::all()));
        $this->actingAs($admin);

        foreach ([['101', 'AKIN', 'ÇELİK', '10000000146'], ['102', 'Işık', 'Şahin', null], ['203', 'GÜLSÜM', 'ÖZDAĞ', null]] as [$code, $first, $last, $tc]) {
            $employee = Employee::create(['emp_code' => $code, 'first_name' => $first, 'last_name' => $last, 'tc_no' => $tc, 'status' => 0]);
            foreach (['2026-12-25', '2026-12-24'] as $date) {
                DB::table('reports')->insert(['employee_id' => $employee->id, 'external_id' => $code.'_'.str_replace('-', '', $date), 'full_name' => "{$first} {$last}", 'department_name' => 'PARK GİŞE', 'position_name' => 'Uzman', 'date' => $date, 'status' => 0]);
            }
        }
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searches(): array
    {
        $all = ['101', '102', '203'];

        return [
            'noktasız ı' => ['akın', ['101']],
            'i ile' => ['akin', ['101']],
            'büyük harf' => ['AKIN', ['101']],
            'veride küçük ı' => ['ışık', ['102']],
            'veride küçük ı, i ile' => ['isik', ['102']],
            'türkçe harfsiz' => ['celik', ['101']],
            'büyük İ' => ['ÇELİK', ['101']],
            'ş ü ö ğ' => ['gulsum ozdag', ['203']],
            'ad ve soyad ters sırada' => ['çelik akın', ['101']],
            'departman' => ['gişe', $all],
            'sicil' => ['203', ['203']],
            'tc' => ['0000146', ['101']],
            'joker karakter değil' => ['%', []],
            'olmayan ad' => ['mehmet', []],
        ];
    }

    #[DataProvider('searches')]
    public function test_card_readings_are_found_however_turkish_letters_are_typed(string $search, array $expected): void
    {
        $page = Livewire::test(ListReports::class)->set('tableSearch', $search);

        $this->assertEqualsCanonicalizing($expected, collect($page->instance()->getTableRecords()->items())->pluck('emp_code')->all());
    }

    public function test_other_lists_use_the_same_search(): void
    {
        $this->user('IŞIL AKIN');

        foreach (['akın', 'akin', 'ışıl'] as $search) {
            $names = Livewire::test(ListUsers::class)->set('tableSearch', $search)->instance()->getTableRecords()->pluck('name')->all();
            $this->assertSame(['IŞIL AKIN'], $names);
        }

        $this->assertSame(['101'], Livewire::test(ListEmployees::class)->set('tableSearch', 'akın')->instance()->getTableRecords()->pluck('emp_code')->all());
    }

    public function test_date_filters_keep_the_first_and_last_day(): void
    {
        $page = Livewire::test(ListReports::class);
        $this->assertSame(3, $page->instance()->getTableRecords()->total());

        $page->set('tableFilters.today.isActive', false);
        foreach ([['2026-12-24', '2026-12-24', 3], ['2026-12-24', '2026-12-25', 6], [null, '2026-12-24', 3], ['2026-12-25', null, 3], ['2026-12-26', null, 0]] as [$from, $to, $total]) {
            $page->set('tableFilters.date_range', ['from' => $from, 'to' => $to]);
            $this->assertSame($total, $page->instance()->getTableRecords()->total());
        }
    }

    private function user(string $name): User
    {
        return User::create(['employee_id' => 0, 'name' => $name, 'email' => uniqid().'@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);
    }
}
