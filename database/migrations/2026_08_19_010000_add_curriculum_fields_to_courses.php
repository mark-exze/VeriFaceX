<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->unsignedTinyInteger('units')->nullable()->after('course_title');
            $table->unsignedTinyInteger('lecture_hours')->nullable()->after('units');
            $table->unsignedTinyInteger('laboratory_hours')->nullable()->after('lecture_hours');
            $table->unsignedTinyInteger('year_level')->nullable()->after('laboratory_hours');
            $table->string('term', 30)->nullable()->after('year_level');
        });
    }

    public function down(): void
    {
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn([
            'units', 'lecture_hours', 'laboratory_hours', 'year_level', 'term',
        ]));
    }
};
