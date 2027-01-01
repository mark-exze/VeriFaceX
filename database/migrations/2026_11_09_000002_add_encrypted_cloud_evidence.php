<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['entry_evidences', 'verification_evidences'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->longText('encrypted_snapshot')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['entry_evidences', 'verification_evidences'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('encrypted_snapshot'));
        }
    }
};
