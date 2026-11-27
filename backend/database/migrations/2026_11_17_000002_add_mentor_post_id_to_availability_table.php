<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('availability', function (Blueprint $table) {
            $table->foreignId('mentor_post_id')
                ->nullable()
                ->constrained('mentor_posts')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->index('mentor_post_id', 'idx_availability_mentor_post');
        });
    }

    public function down(): void
    {
        Schema::table('availability', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mentor_post_id');
        });
    }
};
