<?php

namespace Tests\Feature;

use App\Filament\Exports\ReportExporter;
use App\Models\User;
use App\Services\ExportRetention;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('dashboard'));
        Storage::fake('local');
        config(['queue.default' => 'sync']);

        $this->user = User::create(['employee_id' => 0, 'name' => 'E', 'email' => 'e@example.com', 'password' => 'x', 'status' => 0, 'created_by' => 1]);
        $this->actingAs($this->user);
    }

    protected function makeExport(int $daysAgo): Export
    {
        $export = new Export(['file_disk' => 'local', 'exporter' => ReportExporter::class, 'processed_rows' => 1, 'total_rows' => 1, 'successful_rows' => 1]);
        $export->user()->associate($this->user);
        $export->file_name = 'export';
        $export->save();
        $export->forceFill([
            'file_name' => "export-{$export->id}-reports",
            'created_at' => now()->subDays($daysAgo),
            'completed_at' => now()->subDays($daysAgo),
        ])->save();

        Storage::disk('local')->put($export->getFileDirectory().'/0000000000000001.csv', "A\n");
        Storage::disk('local')->put($export->getFileDirectory().'/headers.csv', "Ad\n");

        Notification::make()
            ->title('Dışa Aktarım Tamamlandı')
            ->body(ReportExporter::getCompletedNotificationBody($export))
            ->success()
            ->actions([ExportFormat::Csv->getDownloadNotificationAction($export), ExportFormat::Xlsx->getDownloadNotificationAction($export)])
            ->sendToDatabase($this->user);

        return $export;
    }

    public function test_expired_files_are_deleted_and_their_notifications_lose_the_download_links(): void
    {
        $old = $this->makeExport(8);
        $recent = $this->makeExport(2);

        $this->artisan('exports:prune')->assertSuccessful();

        Storage::disk('local')->assertMissing($old->getFileDirectory());
        Storage::disk('local')->assertExists($recent->getFileDirectory());

        $notifications = $this->user->notifications()->get()->keyBy(fn ($notification): ?int => ExportRetention::exportIdFromNotification($notification->data) ?? -1);
        $this->assertCount(2, $notifications);

        $expired = $notifications->first(fn ($notification): bool => $notification->data['actions'] === []);
        $this->assertNotNull($expired);
        $this->assertSame(__('ui.export_expired_body', ['days' => ExportRetention::DAYS]), $expired->data['body']);
        $this->assertSame(__('ui.export_expired_title'), $expired->data['title']);

        $this->assertSame($recent->id, $notifications->keys()->first(fn (int $id): bool => $id > 0));
        $this->assertStringContainsString('6 Aralık 2026', $notifications[$recent->id]->data['body']);

        $this->artisan('exports:prune')->expectsOutputToContain('{"exports":0,"notifications":0}');
    }

    public function test_dry_run_changes_nothing(): void
    {
        $old = $this->makeExport(8);

        $this->artisan('exports:prune', ['--dry-run' => true])->expectsOutputToContain('{"exports":1,"notifications":1}');

        Storage::disk('local')->assertExists($old->getFileDirectory());
        $this->assertCount(2, $this->user->notifications()->first()->data['actions']);
    }

    public function test_expired_download_link_explains_instead_of_failing(): void
    {
        $old = $this->makeExport(8);
        $this->artisan('exports:prune');

        foreach (['csv', 'xlsx'] as $format) {
            $response = $this->get(route('filament.exports.download', ['export' => $old, 'format' => $format]));
            $response->assertStatus(410);
            $this->assertStringContainsString(__('ui.export_expired_title'), $response->streamedContent());
        }
    }

    public function test_completed_notification_tells_until_when_the_file_is_kept(): void
    {
        $export = $this->makeExport(0);

        $this->assertSame('<strong>1 kayıt</strong> · 8 Aralık 2026 tarihine kadar indirilebilir', ReportExporter::getCompletedNotificationBody($export));
        $this->assertSame('Excel dosyanız hazır', ReportExporter::getCompletedNotificationTitle($export));
    }
}
