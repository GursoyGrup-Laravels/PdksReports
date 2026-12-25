<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Personel durumu "Tanımsız" olan kullanıcı için verilen karar: 1 açık kalsın, 0 kapat, null karar bekliyor.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('access_decision')->nullable();
            $table->unsignedBigInteger('access_decided_by')->nullable();
            $table->timestamp('access_decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['access_decision', 'access_decided_by', 'access_decided_at']);
        });
    }
};
