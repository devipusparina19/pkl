<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom bentuk pelatihan dan instansi
     * ke tabel trainings.
     */
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            if (!Schema::hasColumn('trainings', 'training_form')) {
                $table->string('training_form')
                    ->nullable()
                    ->after('name');
            }

            if (!Schema::hasColumn('trainings', 'institution')) {
                $table->string('institution')
                    ->nullable()
                    ->after('training_form');
            }
        });
    }

    /**
     * Menghapus kolom tambahan jika migration di-rollback.
     */
    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            if (Schema::hasColumn('trainings', 'institution')) {
                $table->dropColumn('institution');
            }

            if (Schema::hasColumn('trainings', 'training_form')) {
                $table->dropColumn('training_form');
            }
        });
    }
};