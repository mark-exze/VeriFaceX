<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('camera_evaluation_submissions', function (Blueprint $table) {
            $table->unsignedInteger('tab_exits')->default(0);
            $table->unsignedTinyInteger('raw_score')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('camera_evaluation_submissions', function (Blueprint $table) {
            $table->dropColumn(['tab_exits', 'raw_score']);
        });
    }
};
