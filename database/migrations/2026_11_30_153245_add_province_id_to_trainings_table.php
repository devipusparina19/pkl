<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('trainings', 'province_id')) {
            Schema::table('trainings', function (Blueprint $table) {
                $table->foreignId('province_id')
                    ->nullable()
                    ->constrained('provinces')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('trainings', 'province_id')) {
            Schema::table('trainings', function (Blueprint $table) {
                // Hapus foreign key hanya jika memang ada.
                $table->dropForeign(['province_id']);
                $table->dropColumn('province_id');
            });
        }
    }
};