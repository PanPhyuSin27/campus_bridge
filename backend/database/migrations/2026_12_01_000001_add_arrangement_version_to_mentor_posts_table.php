<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the monotonically increasing arrangement version to mentor posts.
 *
 * The version only changes when a learner-visible arrangement actually changes
 * (availability, mode, meeting arrangements, campus location). Cosmetic edits
 * leave it untouched, so learner acknowledgements are never needlessly reset.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('mentor_posts')
            || Schema::hasColumn('mentor_posts', 'arrangement_version')
        ) {
            return;
        }

        Schema::table('mentor_posts', function (Blueprint $table): void {
            $table->unsignedInteger('arrangement_version')
                ->default(1)
                ->after('max_participants');
        });
    }

    public function down(): void
    {
        // Destructive by nature: dropping the column discards every known
        // arrangement version. Only roll back disposable development schemas.
        if (! Schema::hasColumn('mentor_posts', 'arrangement_version')) {
            return;
        }

        Schema::table('mentor_posts', function (Blueprint $table): void {
            $table->dropColumn('arrangement_version');
        });
    }
};
