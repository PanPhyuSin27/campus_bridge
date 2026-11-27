<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_posts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->foreignId('mentor_profile_id')
                ->constrained('mentor_profiles')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('subject_offering_id')
                ->nullable()
                ->constrained('subject_offerings')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->foreignId('custom_topic_id')
                ->nullable()
                ->constrained('custom_topics')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->string('title', 200);
            $table->text('description');
            $table->enum('teaching_mode', ['online', 'in_person', 'both']);
            $table->string('meeting_platform')->nullable();
            $table->text('meeting_url')->nullable();
            $table->foreignId('campus_location_id')
                ->nullable()
                ->constrained('campus_locations')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->enum('status', ['draft', 'published', 'paused', 'archived'])
                ->default('draft');
            $table->timestamps();

            $table->index(['mentor_profile_id', 'status'], 'idx_mentor_posts_profile_status');
            $table->index('subject_offering_id', 'idx_mentor_posts_subject_offering');
            $table->index('custom_topic_id', 'idx_mentor_posts_custom_topic');
            $table->index('campus_location_id', 'idx_mentor_posts_campus_location');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_posts');
    }
};
