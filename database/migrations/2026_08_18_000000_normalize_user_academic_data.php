<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['address_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['address_id', 'birthdate', 'contact_number']);
        });

        Schema::dropIfExists('academic_profiles');
        Schema::dropIfExists('addresses');
    }

    /**
     * Restores structure only; values removed by the forward migration cannot be reconstructed.
     */
    public function down(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id('address_id');
            $table->string('street')->nullable();
            $table->string('barangay')->nullable();
            $table->string('city');
            $table->string('province');
            $table->string('zip_code')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->date('birthdate')->nullable();
            $table->string('contact_number')->nullable();
            $table->foreignId('address_id')->nullable()->constrained('addresses', 'address_id')->nullOnDelete();
        });

        Schema::create('academic_profiles', function (Blueprint $table) {
            $table->id('profile_id');
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->string('program');
            $table->integer('year_level');
            $table->string('section');
            $table->timestamps();
            $table->unique(['program', 'year_level', 'section']);
        });
    }
};
