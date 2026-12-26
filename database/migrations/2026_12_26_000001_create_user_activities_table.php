<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kullanıcının paneldeki son hareketi. Oturum ayarından (dosya, veritabanı) bağımsızdır.
     */
    public function up(): void
    {
        Schema::create('user_activities', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->dateTime('last_seen_at')->index();
            $table->boolean('signed_out')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activities');
    }
};
