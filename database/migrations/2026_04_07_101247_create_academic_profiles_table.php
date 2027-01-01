<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_profiles', function (Blueprint $table) {
            $table->id('profile_id');
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->string('program');
            $table->integer('year_level');
            $table->string('section');
            $table->timestamps();

            $table->unique(['program', 'year_level', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_profiles');
    }
};
