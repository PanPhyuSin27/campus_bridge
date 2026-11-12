<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('peer_learning_requests')) {
            return;
        }

        $addAvailabilityId = Schema::hasTable('availability')
            && ! Schema::hasColumn('peer_learning_requests', 'availability_id');
        $addCampusLocationId = Schema::hasTable('campus_locations')
            && ! Schema::hasColumn('peer_learning_requests', 'campus_location_id');
        $addCustomTopicId = Schema::hasTable('custom_topics')
            && ! Schema::hasColumn('peer_learning_requests', 'custom_topic_id');

        Schema::table('peer_learning_requests', function (Blueprint $table) use (
            $addAvailabilityId,
            $addCampusLocationId,
            $addCustomTopicId
        ): void {
            if (Schema::hasColumn('peer_learning_requests', 'subject_offering_id')) {
                $table->unsignedBigInteger('subject_offering_id')->nullable()->change();
            }

            if ($addAvailabilityId) {
                $table->foreignId('availability_id')
                    ->nullable()
                    ->constrained('availability')
                    ->nullOnDelete();
            }

            if ($addCampusLocationId) {
                $table->foreignId('campus_location_id')
                    ->nullable()
                    ->constrained('campus_locations')
                    ->nullOnDelete();
            }

            if ($addCustomTopicId) {
                $table->foreignId('custom_topic_id')
                    ->nullable()
                    ->constrained('custom_topics')
                    ->restrictOnDelete();
            }
        });

    }

    public function down(): void
    {
        // Keep the reconciled columns on rollback so existing custom-topic requests remain intact.
    }
};
