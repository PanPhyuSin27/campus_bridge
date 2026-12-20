<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_materials', function (Blueprint $table): void {
            $table->softDeletes();
            $table->index('deleted_at', 'idx_study_materials_deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table): void {
            $table->dropIndex('idx_study_materials_deleted_at');
            $table->dropSoftDeletes();
        });
    }
};
