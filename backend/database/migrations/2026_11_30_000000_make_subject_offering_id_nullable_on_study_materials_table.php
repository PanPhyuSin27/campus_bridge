<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reconcile databases where study_materials.subject_offering_id was created
     * as NOT NULL with the intended schema. The original create migration
     * already declares this column nullable, so freshly migrated and already
     * correct databases are left untouched.
     */
    public function up(): void
    {
        if (! Schema::hasTable('study_materials')) {
            throw new RuntimeException(
                'Cannot reconcile study_materials.subject_offering_id: the study_materials table is missing.'
            );
        }

        if (! Schema::hasColumn('study_materials', 'subject_offering_id')) {
            throw new RuntimeException(
                'Cannot reconcile study_materials.subject_offering_id: the column is missing.'
            );
        }

        $column = DB::selectOne(
            'SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = "study_materials"
               AND COLUMN_NAME = "subject_offering_id"'
        );

        if ($column === null) {
            throw new RuntimeException(
                'Cannot reconcile study_materials.subject_offering_id: the column was not found in the schema.'
            );
        }

        if ($column->COLUMN_TYPE !== 'bigint unsigned') {
            throw new RuntimeException(
                'Unexpected type for study_materials.subject_offering_id: '
                .$column->COLUMN_TYPE.'. Expected bigint unsigned.'
            );
        }

        // Already correct (fresh installs and previously reconciled databases).
        if ($column->IS_NULLABLE === 'YES') {
            return;
        }

        // MODIFY keeps the column type identical, so the existing foreign keys
        // and indexes are preserved. No global foreign key checks are toggled.
        DB::statement(
            'ALTER TABLE `study_materials` MODIFY `subject_offering_id` BIGINT UNSIGNED NULL'
        );
    }

    /**
     * Forward-only reconciliation. The intended schema (declared by the original
     * create migration) is a nullable subject_offering_id, so reverting an
     * already-correct database to NOT NULL would be wrong and would fail on any
     * custom material that legitimately stores NULL. This down() is intentionally
     * a no-op and never deletes or modifies custom materials.
     */
    public function down(): void
    {
        // Intentionally empty: see the method docblock.
    }
};
