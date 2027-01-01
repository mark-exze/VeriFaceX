<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $legacy = ['functional_suitability', 'performance_efficiency', 'compatibility', 'usability', 'reliability', 'security', 'maintainability', 'portability'];

    public function up(): void
    {
        Schema::table('software_evaluations', function (Blueprint $table): void {
            $table->json('instrument_response')->nullable();
            foreach ($this->legacy as $column) {
                $table->unsignedTinyInteger($column)->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        if (DB::table('software_evaluations')->whereNotNull('instrument_response')->exists()) {
            throw new RuntimeException('Rollback requires a reviewed preservation plan for versioned evaluation responses.');
        }
        Schema::table('software_evaluations', function (Blueprint $table): void {
            $table->dropColumn('instrument_response');
            foreach ($this->legacy as $column) {
                $table->unsignedTinyInteger($column)->nullable(false)->change();
            }
        });
    }
};
