<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peer_learning_matches', function (Blueprint $table): void {
            $table->foreignId('mentor_post_id')
                ->nullable()
                ->after('mentor_profile_id');
            $table->index('mentor_post_id', 'idx_peer_learning_matches_post');
            $table->foreign('mentor_post_id', 'fk_peer_learning_matches_post')
                ->references('id')
                ->on('mentor_posts')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        if (DB::table('peer_learning_matches')->whereNotNull('mentor_post_id')->exists()) {
            throw new LogicException(
                'Cannot remove mentor_post_id while matches are linked to mentor posts.'
            );
        }

        Schema::table('peer_learning_matches', function (Blueprint $table): void {
            $table->dropForeign('fk_peer_learning_matches_post');
            $table->dropIndex('idx_peer_learning_matches_post');
            $table->dropColumn('mentor_post_id');
        });
    }
};
