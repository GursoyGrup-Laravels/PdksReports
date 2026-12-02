<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MaintenancePageTest extends TestCase
{
    public function test_maintenance_view_renders_branded_turkish_page(): void
    {
        $this->app->setLocale('tr');

        $this->view('errors.503')
            ->assertSee(__('ui.maintenance_title'))
            ->assertSee(__('ui.maintenance_body'))
            ->assertSee(__('ui.maintenance_tagline'))
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('http-equiv="refresh"', false);
    }

    public function test_service_unavailable_responses_use_the_maintenance_page(): void
    {
        Route::get('/_test-503', fn () => abort(503));

        $this->get('/_test-503')
            ->assertStatus(503)
            ->assertSee(__('ui.maintenance_title'));
    }

    public function test_maintenance_mode_prerenders_the_page(): void
    {
        $this->artisan('down', ['--render' => 'errors::503', '--secret' => 'test-secret'])->assertSuccessful();

        try {
            $payload = json_decode(file_get_contents(storage_path('framework/down')), true);

            $this->assertStringContainsString(__('ui.maintenance_title'), $payload['template']);
            $this->assertSame('test-secret', $payload['secret']);
        } finally {
            $this->artisan('up');
        }
    }
}
