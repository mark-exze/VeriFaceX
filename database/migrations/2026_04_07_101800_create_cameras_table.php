<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cameras', function (Blueprint $table) {
            $table->id('camera_id');
            $table->unsignedBigInteger('room_id');
            $table->foreign('room_id')->references('room_id')->on('rooms')->onDelete('cascade');
            $table->string('camera_name');
            $table->enum('camera_type', ['line_crossing', 'face_barcode']);
            $table->string('ip_address')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->string('building_name')->default('ABCB')->change();
            $table->string('floor')->default('Ground Floor')->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cameras');
    }
};
