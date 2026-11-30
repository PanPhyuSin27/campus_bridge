<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('mentor_posts')
            || Schema::hasColumn('mentor_posts', 'max_participants')
        ) {
            return;
        }

        Schema::table('mentor_posts', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_participants')
                ->default(1)
                ->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('mentor_posts', 'max_participants')) {
            return;
        }

        Schema::table('mentor_posts', function (Blueprint $table) {
            $table->dropColumn('max_participants');
        });
    }
};
