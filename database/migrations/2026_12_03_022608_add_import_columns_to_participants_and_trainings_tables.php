<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            if (!Schema::hasColumn('participants', 'nik')) {
                $table->string('nik', 16)->nullable()->unique()->after('id');
            }

            if (!Schema::hasColumn('participants', 'gender')) {
                $table->string('gender', 30)->nullable()->after('name');
            }
        });

        if (Schema::hasColumn('participants', 'nip')) {
            Schema::table('participants', function (Blueprint $table) {
                $table->string('nip', 30)->nullable()->change();
            });
        }

        Schema::table('trainings', function (Blueprint $table) {
            if (!Schema::hasColumn('trainings', 'province')) {
                $table->string('province')->nullable();
            }

            if (!Schema::hasColumn('trainings', 'batch_number')) {
                $table->string('batch_number')->nullable();
            }

            if (!Schema::hasColumn('trainings', 'funding_source')) {
                $table->string('funding_source')->nullable();
            }

            if (!Schema::hasColumn('trainings', 'jpl')) {
                $table->unsignedInteger('jpl')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            foreach ([
                'province',
                'batch_number',
                'funding_source',
                'jpl',
            ] as $column) {
                if (Schema::hasColumn('trainings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('participants', function (Blueprint $table) {
            if (Schema::hasColumn('participants', 'gender')) {
                $table->dropColumn('gender');
            }

            if (Schema::hasColumn('participants', 'nik')) {
                $table->dropUnique(['nik']);
                $table->dropColumn('nik');
            }
        });
    }
};