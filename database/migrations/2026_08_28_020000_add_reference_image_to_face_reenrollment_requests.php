<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('face_reenrollment_requests', function (Blueprint $table): void {
            $table->longText('encrypted_reference_image')->nullable()->after('encrypted_descriptors');
        });
    }

    public function down(): void
    {
        Schema::table('face_reenrollment_requests', function (Blueprint $table): void {
            $table->dropColumn('encrypted_reference_image');
        });
    }
};
