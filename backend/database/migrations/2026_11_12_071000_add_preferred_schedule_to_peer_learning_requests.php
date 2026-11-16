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

        $addPreferredStartDate = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_start_date'
        );
        $addPreferredEndDate = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_end_date'
        );
        $addPreferredStartTime = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_start_time'
        );
        $addPreferredEndTime = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_end_time'
        );

        Schema::table('peer_learning_requests', function (Blueprint $table) use (
            $addPreferredStartDate,
            $addPreferredEndDate,
            $addPreferredStartTime,
            $addPreferredEndTime
        ): void {
            if ($addPreferredStartDate) {
                $table->date('preferred_start_date')->nullable();
            }

            if ($addPreferredEndDate) {
                $table->date('preferred_end_date')->nullable();
            }

            if ($addPreferredStartTime) {
                $table->time('preferred_start_time')->nullable();
            }

            if ($addPreferredEndTime) {
                $table->time('preferred_end_time')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Preserve submitted schedule preferences when rolling back application code.
    }
};
