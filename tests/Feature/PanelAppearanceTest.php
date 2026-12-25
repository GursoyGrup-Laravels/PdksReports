<?php

namespace Tests\Feature;

use App\Filament\Resources\ReportResource\Pages\ListReports;
use App\Filament\Resources\StaffResource\Pages\ViewStaff;
use App\Models\Employee;
use App\Models\Manager;
use App\Models\Staff;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PanelAppearanceTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Storage::fake('local');

        $user = User::create(['employee_id' => 0, 'name' => 'Y', 'email' => 'y@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);

        foreach (['view_any_report', 'view_all_reports', 'export_reports', 'view_any_staff', 'view_staff', 'view_all_staff'] as $name) {
            Permission::findOrCreate($name);
        }

        $user->assignRole(Role::findOrCreate('super_admin')->givePermissionTo(Permission::all()));
        $this->actingAs($user);

        $this->employee = Employee::create(['emp_code' => '7', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'status' => 0]);
        DB::table('reports')->insert([
            ['employee_id' => $this->employee->id, 'external_id' => '7_20261224', 'full_name' => 'Ayşe Yılmaz', 'department_name' => 'İK', 'position_name' => 'Uzman', 'date' => '2026-12-24', 'first_reading' => '2026-12-24 08:01:30', 'last_reading' => '2026-12-24 18:05:59', 'working_time' => '10:04:29', 'status' => 0],
            ['employee_id' => $this->employee->id, 'external_id' => '7_20261225', 'full_name' => 'Ayşe Yılmaz', 'department_name' => 'İK', 'position_name' => 'Uzman', 'date' => '2026-12-25', 'first_reading' => null, 'last_reading' => null, 'working_time' => null, 'status' => 0],
        ]);
    }

    public function test_login_and_panel_use_the_brand_and_stylesheet(): void
    {
        $this->get('/reports')->assertOk()->assertSee('pdks-logo-white.svg')->assertSee('css/pdks-panel.css?v=', false);
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('pdks-logo.svg');

        foreach (['pdks-logo.svg', 'pdks-logo-white.svg', 'favicon.png', 'css/pdks-panel.css'] as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_list_shows_missing_readings_and_the_selected_date_range(): void
    {
        Livewire::test(ListReports::class)
            ->assertSee(__('ui.not_read'))
            ->assertSee('İK · Uzman')
            ->set('tableFilters.today.isActive', false)
            ->set('tableFilters.date_range', ['from' => '2026-12-01', 'to' => '2026-12-24'])
            ->assertSee(__('ui.from_date').': 01.12.2026')
            ->assertSee(__('ui.to_date').': 24.12.2026')
            ->assertSee('10:04');
    }

    public function test_detail_page_is_titled_with_the_person(): void
    {
        $manager = Manager::create(['employee_id' => $this->employee->id, 'type' => 0, 'status' => 0, 'created_by' => 1]);
        $staff = Staff::create(['manager_id' => $manager->id, 'employee_id' => $this->employee->id, 'created_by' => 1]);

        $page = Livewire::test(ViewStaff::class, ['record' => $staff->id])->assertOk()->instance();

        $this->assertSame('Ayşe Yılmaz', $page->getHeading());
        $this->assertSame('İK · Uzman', $page->getSubheading());
    }

    public function test_excel_styling_does_not_change_the_exported_content(): void
    {
        $columns = ['emp_code' => 'Sicil', 'full_name' => 'Ad', 'date' => 'Tarih', 'day' => 'Gün', 'first_reading' => 'İlk', 'last_reading' => 'Son', 'working_time' => 'Süre'];

        Livewire::test(ListReports::class)
            ->set('tableFilters.today.isActive', false)
            ->mountTableAction('export')
            ->assertSee('2 kayıt aktarılacak')
            ->unmountTableAction()
            ->callTableAction('export', data: ['columnMap' => collect($columns)->map(fn (string $label): array => ['isEnabled' => true, 'label' => $label])->all()]);

        $export = Export::query()->latest('id')->firstOrFail();
        $reader = new Reader;
        $reader->open(Storage::disk('local')->path($export->getFileDirectory()."/{$export->file_name}.xlsx"));
        $sheet = collect($reader->getSheetIterator())->first();
        $rows = collect($sheet->getRowIterator())->map(fn ($row): array => array_map(fn (Cell $cell): mixed => $cell->getValue(), $row->getCells()))->values();
        $reader->close();

        $this->assertCount(3, $rows);
        $this->assertContains('Sicil', $rows[0]);
        $this->assertContains('Ayşe Yılmaz', $rows[1]);
        $this->assertContains('24.12.2026', $rows[1]);
        $this->assertContains('08:01', $rows[1]);
        $this->assertContains('18:05', $rows[1]);
        $this->assertContains('10:04', $rows[1]);
        $this->assertFalse(app()->bound(Writer::class));
    }
}
