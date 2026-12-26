<?php

namespace Tests\Feature;

use App\Filament\Actions\ExportGuard;
use App\Filament\Exports\ReportExporter;
use App\Filament\Resources\ReportResource\Pages\ListReports;
use App\Jobs\PrepareSortedCsvExport;
use App\Models\Employee;
use App\Models\User;
use Filament\Actions\Exports\Jobs\CreateXlsxFile;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Storage::fake('local');

        foreach (['view_any_report', 'export_reports', 'view_all_reports'] as $name) {
            Permission::findOrCreate($name);
        }

        Role::create(['name' => 'rapor'])->givePermissionTo(Permission::all());
        $user = User::create(['employee_id' => 0, 'name' => 'E', 'email' => 'e@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);
        $user->assignRole('rapor');
        $this->actingAs($user);
    }

    public function test_large_sorted_export_is_complete_ordered_and_uses_the_fast_preparation(): void
    {
        $rows = [];
        foreach (range(1, 30) as $person) {
            $employee = Employee::create(['emp_code' => (string) $person, 'first_name' => 'P'.str_pad((string) (31 - $person), 2, '0', STR_PAD_LEFT), 'last_name' => 'X', 'status' => 0]);

            foreach (range(1, 80) as $day) {
                $date = now()->subDays($day)->toDateString();
                $rows[] = ['employee_id' => $employee->id, 'external_id' => "{$person}_".str_replace('-', '', $date), 'full_name' => $employee->full_name, 'department_name' => $person % 2 ? 'B' : 'A', 'date' => $date, 'status' => 0];
            }
        }
        DB::table('reports')->insert($rows);

        Livewire::test(ListReports::class)
            ->set('tableFilters.today.isActive', false)
            ->callTableAction('export', data: ['columnMap' => ['emp_code' => ['isEnabled' => true, 'label' => 'Sicil'], 'full_name' => ['isEnabled' => true, 'label' => 'Ad'], 'department_name' => ['isEnabled' => true, 'label' => 'Dep'], 'date' => ['isEnabled' => true, 'label' => 'Tarih']]]);

        $export = Export::firstOrFail();
        $this->assertSame([2400, 2400], [$export->total_rows, $export->successful_rows]);

        $files = collect(Storage::disk('local')->files($export->getFileDirectory()))->filter(fn (string $file): bool => preg_match('/\/\d{16}\.csv$/', $file))->sort()->values();
        $this->assertCount(3, $files);

        $lines = $files->flatMap(fn (string $file): array => array_filter(explode("\n", trim(Storage::disk('local')->get($file)))))->values();
        $keys = $lines->map(fn (string $line): array => str_getcsv($line))->map(fn (array $row): string => "{$row[2]}|{$row[1]}|".implode('-', array_reverse(explode('.', $row[4]))));

        $this->assertCount(2400, $keys);
        $this->assertSame(2400, $keys->unique()->count());
        $this->assertSame($keys->sort()->values()->all(), $keys->all());
    }

    public function test_export_action_uses_the_fast_preparation_job(): void
    {
        Queue::fake();
        DB::table('reports')->insert(['employee_id' => Employee::create(['emp_code' => '1', 'first_name' => 'A', 'last_name' => 'B', 'status' => 0])->id, 'external_id' => '1_20261130', 'date' => '2026-11-30', 'status' => 0]);

        Livewire::test(ListReports::class)->callTableAction('export', data: ['columnMap' => ['full_name' => ['isEnabled' => true, 'label' => 'Ad']]]);

        Queue::assertPushed(\Illuminate\Bus\ChainedBatch::class, fn ($job): bool => collect($job->jobs)->contains(fn ($inner): bool => $inner instanceof PrepareSortedCsvExport));
    }

    public function test_second_export_is_blocked_while_the_first_is_still_in_the_queue(): void
    {
        config(['queue.default' => 'database']);
        DB::table('reports')->insert(['employee_id' => Employee::create(['emp_code' => '1', 'first_name' => 'A', 'last_name' => 'B', 'status' => 0])->id, 'external_id' => '1_20261130', 'date' => '2026-11-30', 'status' => 0]);
        $data = ['columnMap' => ['full_name' => ['isEnabled' => true, 'label' => 'Ad']]];

        Livewire::test(ListReports::class)->assertTableActionEnabled('export')->callTableAction('export', data: $data);
        $this->assertSame(1, Export::count());
        $this->assertGreaterThan(0, DB::table('jobs')->count());

        Livewire::test(ListReports::class)->assertTableActionDisabled('export')->callTableAction('export', data: $data);
        $this->assertSame(1, Export::count());

        $other = User::create(['employee_id' => 0, 'name' => 'O', 'email' => 'o@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);
        $other->assignRole('rapor');
        $this->actingAs($other);
        Livewire::test(ListReports::class)->assertTableActionEnabled('export');

        $this->actingAs(User::firstWhere('email', 'e@example.com'));
        DB::table('jobs')->delete();
        Livewire::test(ListReports::class)->assertTableActionEnabled('export');
        $this->assertNull(Export::first()->completed_at);
    }

    public function test_two_tabs_cannot_start_the_same_export_twice(): void
    {
        DB::table('reports')->insert(['employee_id' => Employee::create(['emp_code' => '1', 'first_name' => 'A', 'last_name' => 'B', 'status' => 0])->id, 'external_id' => '1_20261130', 'date' => '2026-11-30', 'status' => 0]);
        $data = ['columnMap' => ['full_name' => ['isEnabled' => true, 'label' => 'Ad']]];
        $tabs = [Livewire::test(ListReports::class)->mountTableAction('export'), Livewire::test(ListReports::class)->mountTableAction('export')];

        $lock = Cache::lock('export_start:'.auth()->id(), 30);
        $lock->get();
        $tabs[0]->setTableActionData($data)->callMountedTableAction()
            ->assertNotified(__('ui.export_already_running'))->assertSet('mountedTableActions', []);
        $this->assertSame(0, Export::count());
        $lock->release();

        $tabs[0]->mountTableAction('export')->setTableActionData($data)->callMountedTableAction();
        $tabs[1]->setTableActionData($data)->callMountedTableAction()
            ->assertNotified(__('ui.export_just_ready_hint'))->assertSet('mountedTableActions', []);
        $this->assertSame(1, Export::count());

        $this->travel(ExportGuard::READY_SECONDS + 1)->seconds();
        Livewire::test(ListReports::class)->callTableAction('export', data: $data);
        $this->assertSame(2, Export::count());
    }

    public function test_finished_export_releases_the_button(): void
    {
        config(['queue.default' => 'database']);
        DB::table('reports')->insert(['employee_id' => Employee::create(['emp_code' => '1', 'first_name' => 'A', 'last_name' => 'B', 'status' => 0])->id, 'external_id' => '1_20261130', 'date' => '2026-11-30', 'status' => 0]);

        Livewire::test(ListReports::class)->callTableAction('export', data: ['columnMap' => ['full_name' => ['isEnabled' => true, 'label' => 'Ad']]]);
        $this->artisan('queue:work', ['--stop-when-empty' => true]);

        $this->assertNotNull(Export::first()->completed_at);
        Livewire::test(ListReports::class)->assertTableActionDisabled('export')->assertSee(__('ui.export_just_ready'));
        $this->assertSame(ExportGuard::POLLING_INTERVAL, ExportGuard::pollingInterval());

        $this->travel(ExportGuard::READY_SECONDS + 1)->seconds();
        Livewire::test(ListReports::class)->assertTableActionEnabled('export');
        $this->assertNull(ExportGuard::pollingInterval());
    }

    public function test_export_is_completed_and_notified_only_after_the_xlsx_file_is_ready(): void
    {
        config(['queue.default' => 'database']);
        DB::table('reports')->insert(['employee_id' => Employee::create(['emp_code' => '1', 'first_name' => 'A', 'last_name' => 'B', 'status' => 0])->id, 'external_id' => '1_20261130', 'date' => '2026-11-30', 'status' => 0]);

        Livewire::test(ListReports::class)->callTableAction('export', data: ['columnMap' => ['full_name' => ['isEnabled' => true, 'label' => 'Ad']]]);
        $export = Export::firstOrFail();
        $xlsxPath = $export->getFileDirectory().'/'.$export->file_name.'.xlsx';

        while ($export->refresh()->completed_at === null) {
            $this->assertSame(0, auth()->user()->notifications()->count());
            $this->assertSame(ExportGuard::POLLING_INTERVAL, ExportGuard::pollingInterval());
            Livewire::test(ListReports::class)->assertTableActionDisabled('export');
            $this->artisan('queue:work', ['--once' => true]);
        }

        $this->assertTrue(Storage::disk('local')->exists($xlsxPath));

        $this->artisan('queue:work', ['--stop-when-empty' => true]);
        $this->assertSame(0, DB::table('jobs')->count());
        $notification = auth()->user()->notifications()->sole();
        $this->assertSame('Excel dosyanız hazır', $notification->data['title']);
        $this->assertStringContainsString('<strong>1 kayıt</strong>', $notification->data['body']);
        $this->assertSame(['download_xlsx'], array_column($notification->data['actions'], 'name'));
        $this->assertSame("Excel'i indir", $notification->data['actions'][0]['label']);

        ob_start();
        $this->get(route('filament.exports.download', ['export' => $export, 'format' => 'xlsx']))
            ->assertOk()->assertDownload($export->file_name.'.xlsx');
    }

    public function test_xlsx_missing_without_a_queued_job_is_queued_once(): void
    {
        Storage::disk('local')->put('filament_exports/1/0000000000000001.csv', "A\n");
        $export = new Export(['file_name' => 'export-1-reports', 'file_disk' => 'local', 'exporter' => ReportExporter::class, 'processed_rows' => 1, 'total_rows' => 1, 'successful_rows' => 1]);
        $export->user()->associate(auth()->user());
        $export->id = 1;
        $export->completed_at = now();
        $export->save();
        Queue::fake();

        $url = route('filament.exports.download', ['export' => $export, 'format' => 'xlsx']);
        $this->assertStringContainsString(__('ui.xlsx_preparing_title'), $this->get($url)->assertOk()->streamedContent());
        $this->get($url)->assertOk();

        Queue::assertPushed(CreateXlsxFile::class, 1);
    }

    public function test_running_export_shows_live_progress_and_remaining_time(): void
    {
        $export = new Export(['file_name' => 'export-1-reports', 'file_disk' => 'local', 'exporter' => ReportExporter::class, 'processed_rows' => 0, 'total_rows' => 1000, 'successful_rows' => 0]);
        $export->user()->associate(auth()->user());
        $export->save();
        $export->forceFill(['created_at' => now()->subMinutes(2)])->save();

        $this->assertSame(__('ui.export_running'), ExportGuard::progressLabel($export));

        $export->processed_rows = 250;
        $this->assertSame('Hazırlanıyor %25 · ~6 dk kaldı', ExportGuard::progressLabel($export));

        $export->processed_rows = 990;
        $this->assertSame('Hazırlanıyor %99 · 1 dakikadan az kaldı', ExportGuard::progressLabel($export));

        $export->processed_rows = 1000;
        $this->assertSame(__('ui.export_running_xlsx'), ExportGuard::progressLabel($export));
        $this->assertNull(ExportGuard::progressLabel(null));
        $this->assertNull(ExportGuard::pollingInterval());
    }
}
