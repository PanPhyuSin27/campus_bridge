<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Distinguishes a public Learning Needs Feed request from an internal request
 * created by a Direct Mentor Request.
 *
 * Direct requests must never appear in the public feed, so visibility is
 * expressed by an explicit server-controlled source rather than by overloading
 * the request status. Existing rows are backfilled to 'feed' by the column
 * default, which keeps every historical request behaving exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peer_learning_requests', function (Blueprint $table): void {
            $table->enum('source', ['feed', 'direct'])
                ->default('feed')
                ->after('status');
            $table->index(['source', 'status'], 'idx_peer_learning_requests_source_status');
        });
    }

    public function down(): void
    {
        // Reverting would merge private direct requests back into the public
        // feed. Refuse while any direct record exists rather than silently
        // widening visibility.
        if (DB::table('peer_learning_requests')->where('source', 'direct')->exists()) {
            throw new LogicException(
                'Cannot remove the request source while direct mentor requests exist.'
            );
        }

        Schema::table('peer_learning_requests', function (Blueprint $table): void {
            $table->dropIndex('idx_peer_learning_requests_source_status');
            $table->dropColumn('source');
        });
    }
};
