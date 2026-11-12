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

        $addStartDate = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_start_date'
        );
        $addEndDate = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_end_date'
        );
        $addStartTime = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_start_time'
        );
        $addEndTime = ! Schema::hasColumn(
            'peer_learning_requests',
            'preferred_end_time'
        );

        Schema::table('peer_learning_requests', function (Blueprint $table) use (
            $addStartDate,
            $addEndDate,
            $addStartTime,
            $addEndTime
        ): void {
            if ($addStartDate) {
                $table->date('preferred_start_date')->nullable();
            }

            if ($addEndDate) {
                $table->date('preferred_end_date')->nullable();
            }

            if ($addStartTime) {
                $table->time('preferred_start_time')->nullable();
            }

            if ($addEndTime) {
                $table->time('preferred_end_time')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Preserve any schedule preferences submitted before a rollback.
    }
};
