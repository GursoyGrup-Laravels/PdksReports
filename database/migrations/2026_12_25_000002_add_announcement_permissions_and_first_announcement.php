<?php

use App\Models\Announcement;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $permissions = [
        'view_announcement',
        'view_any_announcement',
        'create_announcement',
        'update_announcement',
        'delete_announcement',
        'delete_any_announcement',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // Bu projede super_admin izinleri role tek tek yazılıdır
        Role::where('name', 'super_admin')->first()?->givePermissionTo($this->permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Announcement::create([
            'title' => 'Paneliniz yenilendi',
            'body' => '<p>Aynı bilgiler, daha rahat okunan bir görünüm.</p>'
                .'<ul>'
                .'<li><strong>Raporlar, yetkiler ve Excel içeriği aynı.</strong> Yalnızca görünüm değişti.</li>'
                .'<li>"Kart Okutma Raporları" menüde artık <strong>Kart Okutma</strong> adıyla duruyor.</li>'
                .'<li>Geçmiş günler için <strong>Filtrele</strong>\'ye basın, <strong>Bugün</strong> işaretini kaldırıp tarih seçin.</li>'
                .'</ul>',
            'is_active' => true,
            'starts_at' => '2026-12-25',
            'ends_at' => '2027-01-31',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Permission::whereIn('name', $this->permissions)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
