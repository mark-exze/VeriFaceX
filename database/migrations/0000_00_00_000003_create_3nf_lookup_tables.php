<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Devices Management
        Schema::create('devices', function (Blueprint $table) {
            $table->id('device_id');
            $table->string('device_name');
            $table->unsignedBigInteger('room_id');
            $table->foreign('room_id')->references('room_id')->on('rooms')->onDelete('cascade');
            $table->string('ip_address')->nullable();
            $table->enum('status', ['Active', 'Inactive'])->default('Active');
            $table->timestamp('installed_at')->useCurrent();
            $table->timestamps();
        });

        // 2. Verification Types (Face, Mask, Hat)
        Schema::create('verification_types', function (Blueprint $table) {
            $table->id('verification_type_id');
            $table->string('type_name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_types');
        Schema::dropIfExists('devices');
    }
};
