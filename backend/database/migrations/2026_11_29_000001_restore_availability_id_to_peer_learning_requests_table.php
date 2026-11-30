<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restore peer_learning_requests.availability_id.
 *
 * The original create migration declared this nullable column with a
 * nullOnDelete foreign key to `availability`, but some databases were rebuilt
 * without it, so the model relation and the request payload expect a column that
 * is not always present. This migration re-establishes the original contract
 * without touching the applied create migration.
 *
 * Every step is guarded so databases that still have the column (or the
 * constraint) are left untouched.
 */
return new class extends Migration
{
    private const TABLE = 'peer_learning_requests';

    private const COLUMN = 'availability_id';

    private const FOREIGN_KEY = 'fk_peer_learning_requests_availability';

    private const INDEX = 'idx_peer_learning_requests_availability';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasTable('availability')) {
            return;
        }

        if (! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->foreignId(self::COLUMN)
                    ->nullable()
                    ->after('status')
                    ->constrained('availability')
                    ->nullOnDelete();
            });

            return;
        }

        // The column already exists (for example on a database that kept the
        // original schema). Only ensure the supporting index and foreign key.
        $this->ensureIndex();
        $this->ensureForeignKey();
    }

    public function down(): void
    {
        if (! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        // Dropping the column would discard learner-chosen availability links.
        $inUse = DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists();

        if ($inUse) {
            throw new LogicException(
                'Cannot remove peer_learning_requests.availability_id while requests reference an availability slot.'
            );
        }

        // Resolve the actual constraint/index names: on a database that kept the
        // original schema, Laravel's conventional names apply instead of ours.
        $foreignKey = $this->foreignKeyName();

        if ($foreignKey !== null) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($foreignKey): void {
                $table->dropForeign($foreignKey);
            });
        }

        $index = $this->indexName();

        if ($index !== null && $index !== $foreignKey) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($index): void {
                $table->dropIndex($index);
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }

    private function ensureIndex(): void
    {
        if ($this->indexExists() || $this->hasSupportingIndex()) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->index(self::COLUMN, self::INDEX);
        });
    }

    private function ensureForeignKey(): void
    {
        if ($this->foreignKeyExists()) {
            return;
        }

        // A foreign key needs a supporting index on the referencing column.
        $this->ensureIndex();

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->foreign(self::COLUMN, self::FOREIGN_KEY)
                ->references('id')
                ->on('availability')
                ->nullOnDelete();
        });
    }

    private function indexExists(): bool
    {
        return Schema::hasTable(self::TABLE)
            && collect(Schema::getIndexes(self::TABLE))
                ->contains(fn (array $index): bool => ($index['name'] ?? null) === self::INDEX);
    }

    /**
     * Any index whose first column is availability_id satisfies the foreign key.
     */
    private function hasSupportingIndex(): bool
    {
        return collect(Schema::getIndexes(self::TABLE))
            ->contains(fn (array $index): bool => ($index['columns'][0] ?? null) === self::COLUMN);
    }

    private function foreignKeyExists(): bool
    {
        return $this->foreignKeyName() !== null;
    }

    /**
     * The name of whichever foreign key covers availability_id, or null.
     */
    private function foreignKeyName(): ?string
    {
        if (! Schema::hasTable(self::TABLE)) {
            return null;
        }

        foreach (Schema::getForeignKeys(self::TABLE) as $key) {
            if (($key['columns'][0] ?? null) === self::COLUMN) {
                return $key['name'] ?? null;
            }
        }

        return null;
    }

    private function indexName(): ?string
    {
        if (! Schema::hasTable(self::TABLE)) {
            return null;
        }

        foreach (Schema::getIndexes(self::TABLE) as $index) {
            if (
                ($index['columns'] ?? []) === [self::COLUMN]
                && ($index['name'] ?? null) !== null
            ) {
                return $index['name'];
            }
        }

        return null;
    }
};
