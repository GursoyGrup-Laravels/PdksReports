<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('system_checks', function (Blueprint $table) {
            $table->string('name', 50)->primary();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Uyarıyı kimin alacağına rol verilerek karar verilir; super_admin'e bilerek eklenmez
        Permission::findOrCreate('receive_system_alerts', 'web');
        Role::findOrCreate('Sistem Uyarıları', 'web')->givePermissionTo('receive_system_alerts');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Role::where('name', 'Sistem Uyarıları')->delete();
        Permission::where('name', 'receive_system_alerts')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::dropIfExists('system_checks');
    }
};
