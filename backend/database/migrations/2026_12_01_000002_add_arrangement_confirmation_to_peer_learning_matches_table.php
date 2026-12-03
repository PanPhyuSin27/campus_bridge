<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records, per learner match, which arrangement version the learner has
 * acknowledged, plus a snapshot of what they acknowledged.
 *
 * Backfill contract: existing live matches are seeded with the post's CURRENT
 * arrangement version so an upgrade does not suddenly mark current commitments
 * as requiring reconfirmation. The snapshot is deliberately NOT backfilled:
 * those learners agreed to an arrangement that is no longer recoverable, and
 * inventing a snapshot would present a reconstruction as consent that was never
 * given. Existing matches therefore keep a null snapshot until the learner
 * confirms a real change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('peer_learning_matches')) {
            return;
        }

        if (! Schema::hasColumn('peer_learning_matches', 'confirmed_arrangement_version')) {
            Schema::table('peer_learning_matches', function (Blueprint $table): void {
                $table->unsignedInteger('confirmed_arrangement_version')
                    ->default(1)
                    ->after('status');
            });
        }

        if (! Schema::hasColumn('peer_learning_matches', 'confirmed_arrangement_snapshot')) {
            Schema::table('peer_learning_matches', function (Blueprint $table): void {
                $table->json('confirmed_arrangement_snapshot')
                    ->nullable()
                    ->after('confirmed_arrangement_version');
            });
        }

        if (! Schema::hasColumn('peer_learning_matches', 'arrangement_confirmed_at')) {
            Schema::table('peer_learning_matches', function (Blueprint $table): void {
                $table->timestamp('arrangement_confirmed_at')
                    ->nullable()
                    ->after('confirmed_arrangement_snapshot');
            });
        }

        $this->backfillExistingMatches();
    }

    public function down(): void
    {
        // Destructive by nature: the version and acknowledgement columns hold
        // data that cannot be reconstructed, so rollback is only for disposable
        // development schemas. Back up first elsewhere.
        foreach (
            [
                'arrangement_confirmed_at',
                'confirmed_arrangement_snapshot',
                'confirmed_arrangement_version',
            ] as $column
        ) {
            if (Schema::hasColumn('peer_learning_matches', $column)) {
                Schema::table('peer_learning_matches', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }

    /**
     * Seeds live matches with the post's current version so the migration itself
     * never introduces a reconfirmation requirement. Historical rows keep their
     * default and are left alone.
     */
    private function backfillExistingMatches(): void
    {
        if (! Schema::hasColumn('mentor_posts', 'arrangement_version')) {
            return;
        }

        DB::table('peer_learning_matches')
            ->whereIn('status', ['pending', 'accepted'])
            ->whereNotNull('mentor_post_id')
            ->update([
                'confirmed_arrangement_version' => DB::raw(
                    '(SELECT arrangement_version FROM mentor_posts WHERE mentor_posts.id = peer_learning_matches.mentor_post_id)'
                ),
            ]);
    }
};
