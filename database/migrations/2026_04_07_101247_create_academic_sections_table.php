<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sections', function (Blueprint $table) {
            $table->id('section_id');
            $table->string('program');
            $table->integer('year_level');
            $table->string('section');
            $table->timestamps();

            $table->unique(['program', 'year_level', 'section']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_section_id')->nullable()->after('role_id');
            $table->foreign('academic_section_id')->references('section_id')->on('academic_sections')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['academic_section_id']);
            $table->dropColumn('academic_section_id');
        });
        Schema::dropIfExists('academic_sections');
    }
};
