<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mentor_post_topics')) {
            Schema::create('mentor_post_topics', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('mentor_post_id')
                    ->constrained('mentor_posts')
                    ->cascadeOnDelete();
                $table->foreignId('custom_topic_id')
                    ->constrained('custom_topics')
                    ->restrictOnDelete();
                $table->unique(
                    ['mentor_post_id', 'custom_topic_id'],
                    'mentor_post_topics_post_topic_unique'
                );
            });
        }

        DB::table('mentor_posts')
            ->whereNotNull('custom_topic_id')
            ->select(['id', 'custom_topic_id'])
            ->orderBy('id')
            ->chunkById(200, function ($posts): void {
                $rows = $posts
                    ->map(fn ($post): array => [
                        'mentor_post_id' => $post->id,
                        'custom_topic_id' => $post->custom_topic_id,
                    ])
                    ->all();

                if ($rows !== []) {
                    DB::table('mentor_post_topics')->insertOrIgnore($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_post_topics');
    }
};
