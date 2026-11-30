<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLE = 'peer_learning_requests';

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new LogicException('This schema reconciliation requires MySQL.');
        }

        $columns = $this->columns(self::TABLE);
        $subjectOffering = $columns['subject_offering_id'] ?? null;

        if ($subjectOffering === null) {
            throw new LogicException(
                'Cannot reconcile peer_learning_requests without subject_offering_id.'
            );
        }

        $this->assertColumnType(
            self::TABLE,
            'subject_offering_id',
            $subjectOffering,
            'bigint unsigned'
        );
        if ($subjectOffering->EXTRA !== '') {
            throw new LogicException(
                'Cannot safely reconcile peer_learning_requests.subject_offering_id: generated or auto-increment columns are unsupported.'
            );
        }
        if (
            $subjectOffering->IS_NULLABLE !== 'YES'
            && $subjectOffering->COLUMN_DEFAULT !== null
        ) {
            throw new LogicException(
                'Cannot safely make subject_offering_id nullable without changing its existing non-null default.'
            );
        }

        $definitions = [
            'custom_topic_id' => 'bigint unsigned',
            'preferred_start_date' => 'date',
            'preferred_end_date' => 'date',
            'preferred_start_time' => 'time',
            'preferred_end_time' => 'time',
        ];

        foreach ($definitions as $name => $type) {
            if (! isset($columns[$name])) {
                continue;
            }

            $this->assertColumnType(self::TABLE, $name, $columns[$name], $type);

            if ($columns[$name]->IS_NULLABLE !== 'YES') {
                throw new LogicException(
                    "Cannot safely reconcile peer_learning_requests.{$name}: expected a nullable {$type} column."
                );
            }
        }

        $subjectForeignKey = $this->foreignKey(
            self::TABLE,
            'subject_offering_id',
            'subject_offerings',
            'id',
            'RESTRICT',
            'CASCADE'
        );
        $customTopicForeignKey = $this->foreignKey(
            self::TABLE,
            'custom_topic_id',
            'custom_topics',
            'id',
            'RESTRICT',
            'RESTRICT'
        );

        $this->assertParentColumn('subject_offerings', 'id', 'bigint unsigned');
        $this->assertParentColumn('custom_topics', 'id', 'bigint unsigned');

        $subjectIndexExists = $this->hasSupportingIndex(
            self::TABLE,
            'subject_offering_id',
            'idx_peer_learning_requests_subject_offering'
        );
        $customTopicIndexExists = $this->hasSupportingIndex(
            self::TABLE,
            'custom_topic_id',
            'idx_peer_learning_requests_custom_topic'
        );

        if ($subjectForeignKey === null) {
            $this->assertConstraintNameAvailable(
                self::TABLE,
                'fk_peer_learning_requests_offering'
            );
            $this->assertNoOrphanReferences('subject_offering_id', 'subject_offerings');
        }

        if ($customTopicForeignKey === null) {
            $this->assertConstraintNameAvailable(
                self::TABLE,
                'fk_peer_learning_requests_custom_topic'
            );
            if (isset($columns['custom_topic_id'])) {
                $this->assertNoOrphanReferences('custom_topic_id', 'custom_topics');
            }
        }

        foreach ($definitions as $name => $type) {
            if (isset($columns[$name])) {
                continue;
            }

            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD COLUMN `%s` %s NULL',
                self::TABLE,
                $name,
                strtoupper($type)
            ));
        }

        if ($subjectOffering->IS_NULLABLE !== 'YES') {
            DB::statement(
                'ALTER TABLE `peer_learning_requests` MODIFY COLUMN `subject_offering_id` BIGINT UNSIGNED NULL'
            );
        }

        if (! $subjectIndexExists) {
            DB::statement(
                'ALTER TABLE `peer_learning_requests` ADD INDEX `idx_peer_learning_requests_subject_offering` (`subject_offering_id`)'
            );
        }

        if (! $customTopicIndexExists) {
            DB::statement(
                'ALTER TABLE `peer_learning_requests` ADD INDEX `idx_peer_learning_requests_custom_topic` (`custom_topic_id`)'
            );
        }

        if ($subjectForeignKey === null) {
            DB::statement(
                'ALTER TABLE `peer_learning_requests` ADD CONSTRAINT `fk_peer_learning_requests_offering` FOREIGN KEY (`subject_offering_id`) REFERENCES `subject_offerings` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE'
            );
        }

        if ($customTopicForeignKey === null) {
            DB::statement(
                'ALTER TABLE `peer_learning_requests` ADD CONSTRAINT `fk_peer_learning_requests_custom_topic` FOREIGN KEY (`custom_topic_id`) REFERENCES `custom_topics` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT'
            );
        }
    }

    public function down(): void
    {
        throw new LogicException(
            'This schema reconciliation is intentionally forward-only. Restore a reviewed database backup to reverse it without risking pre-existing learner data or schema.'
        );
    }

    /**
     * @return array<string, object>
     */
    private function columns(string $table): array
    {
        $rows = DB::select(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );

        $columns = [];
        foreach ($rows as $row) {
            $columns[$row->COLUMN_NAME] = $row;
        }

        return $columns;
    }

    private function assertColumnType(
        string $table,
        string $column,
        object $definition,
        string $expectedType
    ): void {
        if (strtolower($definition->COLUMN_TYPE) !== $expectedType) {
            throw new LogicException(sprintf(
                'Cannot safely reconcile %s.%s: expected %s, found %s.',
                $table,
                $column,
                $expectedType,
                $definition->COLUMN_TYPE
            ));
        }
    }

    private function assertParentColumn(
        string $table,
        string $column,
        string $expectedType
    ): void {
        $definition = $this->columns($table)[$column] ?? null;

        if ($definition === null) {
            throw new LogicException(
                "Cannot add the learner-request foreign key: {$table}.{$column} does not exist."
            );
        }

        $this->assertColumnType($table, $column, $definition, $expectedType);
    }

    /**
     * Returns the existing constraint name when it has the required definition.
     */
    private function foreignKey(
        string $table,
        string $column,
        string $referencedTable,
        string $referencedColumn,
        string $deleteRule,
        string $updateRule
    ): ?string {
        $rows = DB::select(
            'SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME,
                k.REFERENCED_COLUMN_NAME, k.ORDINAL_POSITION,
                r.DELETE_RULE, r.UPDATE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
             AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             AND r.TABLE_NAME = k.TABLE_NAME
            WHERE k.TABLE_SCHEMA = DATABASE()
              AND k.TABLE_NAME = ?
              AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$table]
        );

        $constraints = [];
        foreach ($rows as $row) {
            $constraints[$row->CONSTRAINT_NAME][] = $row;
        }

        $matching = [];
        foreach ($constraints as $name => $parts) {
            $localColumns = array_column($parts, 'COLUMN_NAME');
            if (! in_array($column, $localColumns, true)) {
                continue;
            }

            if (count($parts) !== 1 || count($localColumns) !== 1) {
                throw new LogicException(
                    "Cannot safely reconcile {$table}.{$column}: foreign key {$name} is composite."
                );
            }

            $part = $parts[0];
            $rulesMatch = $part->DELETE_RULE === $deleteRule
                && in_array($part->UPDATE_RULE, [$updateRule, 'NO ACTION'], true);

            if (
                $part->REFERENCED_TABLE_NAME !== $referencedTable
                || $part->REFERENCED_COLUMN_NAME !== $referencedColumn
                || ! $rulesMatch
            ) {
                throw new LogicException(
                    "Cannot safely reconcile {$table}.{$column}: foreign key {$name} has an incompatible target or referential action."
                );
            }

            $matching[] = $name;
        }

        if (count($matching) > 1) {
            throw new LogicException(
                "Cannot safely reconcile {$table}.{$column}: multiple foreign keys already exist."
            );
        }

        return $matching[0] ?? null;
    }

    private function hasSupportingIndex(
        string $table,
        string $column,
        string $indexName
    ): bool {
        $rows = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$table]
        );

        $indexes = [];
        foreach ($rows as $row) {
            $indexes[$row->INDEX_NAME][] = $row;
        }

        if (isset($indexes[$indexName])) {
            $namedIndex = $indexes[$indexName];
            if (
                count($namedIndex) !== 1
                || $namedIndex[0]->COLUMN_NAME !== $column
                || (int) $namedIndex[0]->NON_UNIQUE !== 1
                || $namedIndex[0]->SUB_PART !== null
            ) {
                throw new LogicException(
                    "Cannot safely reconcile {$table}.{$column}: index name {$indexName} is already used by another definition."
                );
            }
        }

        foreach ($indexes as $parts) {
            if (
                ($parts[0]->COLUMN_NAME ?? null) === $column
                && $parts[0]->SUB_PART === null
            ) {
                return true;
            }
        }

        return false;
    }

    private function assertConstraintNameAvailable(
        string $table,
        string $name
    ): void {
        $row = DB::selectOne(
            'SELECT TABLE_NAME
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?
            LIMIT 1',
            [$name]
        );

        if ($row !== null) {
            throw new LogicException(
                "Cannot safely reconcile {$table}: constraint name {$name} is already used on {$row->TABLE_NAME}."
            );
        }
    }

    private function assertNoOrphanReferences(
        string $column,
        string $referencedTable
    ): void {
        $orphan = DB::table(self::TABLE.' as requests')
            ->leftJoin(
                $referencedTable.' as referenced',
                'referenced.id',
                '=',
                'requests.'.$column
            )
            ->whereNotNull('requests.'.$column)
            ->whereNull('referenced.id')
            ->exists();

        if ($orphan) {
            throw new LogicException(
                "Cannot safely add the {$column} foreign key: existing learner requests contain references missing from {$referencedTable}."
            );
        }
    }
};
