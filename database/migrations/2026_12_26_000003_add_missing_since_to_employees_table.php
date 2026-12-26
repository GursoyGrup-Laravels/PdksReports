<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Personelin PDKS listesinde ilk kez bulunamadığı an; listede yeniden görünürse boşalır.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->timestamp('missing_since')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn('missing_since');
        });
    }
};
