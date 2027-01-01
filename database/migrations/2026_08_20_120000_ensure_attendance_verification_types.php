<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['Barcode', 'Face'] as $typeName) {
            DB::table('verification_types')->insertOrIgnore([
                'type_name' => $typeName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // These canonical lookup values may be referenced by audit history.
    }
};
