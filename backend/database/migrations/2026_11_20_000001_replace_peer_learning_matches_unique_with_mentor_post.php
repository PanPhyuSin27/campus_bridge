<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLE = 'peer_learning_matches';

    private const LEGACY_UNIQUE = 'uq_peer_learning_matches_request_mentor';

    private const POST_UNIQUE = 'uq_peer_learning_matches_request_post';

    private const LEGACY_COLUMNS = [
        'peer_learning_request_id',
        'mentor_profile_id',
    ];

    private const POST_COLUMNS = [
        'peer_learning_request_id',
        'mentor_post_id',
    ];

    public function up(): void
    {
        $this->assertMysql();

        $columns = $this->columns();

        $this->assertColumn($columns, 'peer_learning_request_id', 'bigint unsigned');
        $this->assertColumn($columns, 'mentor_profile_id', 'bigint unsigned');
        $this->assertColumn($columns, 'mentor_post_id', 'bigint unsigned');

        $this->assertNoMismatchedPostOwnership();
        $this->assertNoDuplicatePostMatches();

        $indexes = $this->indexes();

        $legacyIndex = $this->resolveIndex(
            $indexes,
            self::LEGACY_UNIQUE,
            self::LEGACY_COLUMNS,
            'legacy request/mentor'
        );
        $postIndex = $this->resolveIndex(
            $indexes,
            self::POST_UNIQUE,
            self::POST_COLUMNS,
            'request/mentor-post'
        );

        // Add the replacement first. The new index can support the existing
        // peer_learning_request_id foreign key, so the legacy index can then be
        // dropped without MySQL rejecting the operation.
        if ($postIndex === null) {
            $this->addUniqueIndex(self::POST_UNIQUE, self::POST_COLUMNS);
        }

        if ($legacyIndex !== null) {
            $this->dropIndex($legacyIndex);
        }
    }

    public function down(): void
    {
        $this->assertMysql();

        $columns = $this->columns();

        $this->assertColumn($columns, 'peer_learning_request_id', 'bigint unsigned');
        $this->assertColumn($columns, 'mentor_profile_id', 'bigint unsigned');
        $this->assertColumn($columns, 'mentor_post_id', 'bigint unsigned');

        $this->assertNoDuplicateLegacyMatches();

        $indexes = $this->indexes();

        $legacyIndex = $this->resolveIndex(
            $indexes,
            self::LEGACY_UNIQUE,
            self::LEGACY_COLUMNS,
            'legacy request/mentor'
        );
        $postIndex = $this->resolveIndex(
            $indexes,
            self::POST_UNIQUE,
            self::POST_COLUMNS,
            'request/mentor-post'
        );

        // Restore the legacy index before removing the replacement so the
        // peer_learning_request_id foreign key always has a supporting index.
        if ($legacyIndex === null) {
            $this->addUniqueIndex(self::LEGACY_UNIQUE, self::LEGACY_COLUMNS);
        }

        if ($postIndex !== null) {
            $this->dropIndex($postIndex);
        }
    }

    private function assertMysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new LogicException(
                'This migration requires MySQL because it inspects information_schema index metadata.'
            );
        }
    }

    /**
     * @return array<string, object>
     */
    private function columns(): array
    {
        $rows = DB::select(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ORDER BY ORDINAL_POSITION',
            [self::TABLE]
        );

        $columns = [];
        foreach ($rows as $row) {
            $columns[$row->COLUMN_NAME] = $row;
        }

        if ($columns === []) {
            throw new LogicException(
                'Cannot change the match uniqueness contract: peer_learning_matches does not exist.'
            );
        }

        return $columns;
    }

    /**
     * @param  array<string, object>  $columns
     */
    private function assertColumn(
        array $columns,
        string $column,
        string $expectedType
    ): void {
        $definition = $columns[$column] ?? null;

        if ($definition === null) {
            throw new LogicException(
                "Cannot change the match uniqueness contract: peer_learning_matches.{$column} is missing. Run the earlier mentor_post_id migration first."
            );
        }

        if (strtolower($definition->COLUMN_TYPE) !== $expectedType) {
            throw new LogicException(sprintf(
                'Cannot change the match uniqueness contract: expected peer_learning_matches.%s to be %s, found %s.',
                $column,
                $expectedType,
                $definition->COLUMN_TYPE
            ));
        }
    }

    /**
     * Existing post-linked matches must point at a post owned by the same
     * mentor profile. Legacy rows with a NULL mentor_post_id are left intact.
     */
    private function assertNoMismatchedPostOwnership(): void
    {
        $mismatched = DB::table(self::TABLE.' as matches')
            ->leftJoin('mentor_posts as posts', 'posts.id', '=', 'matches.mentor_post_id')
            ->whereNotNull('matches.mentor_post_id')
            ->where(function ($query): void {
                $query
                    ->whereNull('posts.id')
                    ->orWhereColumn(
                        'posts.mentor_profile_id',
                        '!=',
                        'matches.mentor_profile_id'
                    );
            })
            ->count();

        if ($mismatched > 0) {
            throw new LogicException(
                "Cannot add request/mentor-post uniqueness: {$mismatched} existing match row(s) reference a mentor_post_id that is missing or owned by a different mentor_profile_id."
            );
        }
    }

    private function assertNoDuplicatePostMatches(): void
    {
        $duplicates = $this->duplicateGroupCount(
            'mentor_post_id',
            'mentor_post_id IS NOT NULL'
        );

        if ($duplicates > 0) {
            throw new LogicException(
                "Cannot add request/mentor-post uniqueness: {$duplicates} existing request/post combination(s) are duplicated. Resolve them before retrying; this migration will not delete match data."
            );
        }
    }

    private function assertNoDuplicateLegacyMatches(): void
    {
        $duplicates = $this->duplicateGroupCount('mentor_profile_id');

        if ($duplicates > 0) {
            throw new LogicException(
                "Cannot restore request/mentor uniqueness: {$duplicates} request/mentor combination(s) now have multiple matches (for example, different posts belonging to the same mentor). Roll back is blocked to avoid destroying valid match data."
            );
        }
    }

    private function duplicateGroupCount(
        string $secondColumn,
        ?string $filter = null
    ): int {
        $where = $filter === null ? '' : "WHERE {$filter}";

        $rows = DB::select(
            "SELECT COUNT(*) AS aggregate
            FROM (
                SELECT 1
                FROM `peer_learning_matches`
                {$where}
                GROUP BY `peer_learning_request_id`, `{$secondColumn}`
                HAVING COUNT(*) > 1
            ) AS duplicate_groups"
        );

        return (int) ($rows[0]->aggregate ?? 0);
    }

    /**
     * @return array<string, array<int, object>>
     */
    private function indexes(): array
    {
        $rows = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
            ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [self::TABLE]
        );

        $indexes = [];
        foreach ($rows as $row) {
            $indexes[$row->INDEX_NAME][] = $row;
        }

        return $indexes;
    }

    /**
     * Resolve the expected index by name, or accept an equivalent unique index
     * that already exists under another name. A same-named but incompatible
     * index is always rejected.
     *
     * @param  array<string, array<int, object>>  $indexes
     * @param  array<int, string>  $columns
     */
    private function resolveIndex(
        array $indexes,
        string $expectedName,
        array $columns,
        string $label
    ): ?string {
        if (
            isset($indexes[$expectedName])
            && ! $this->indexMatches($indexes[$expectedName], $columns)
        ) {
            throw new LogicException(
                "Cannot change the match uniqueness contract: index {$expectedName} already exists but is not the expected unique {$label} index."
            );
        }

        $matches = [];
        foreach ($indexes as $name => $parts) {
            if ($this->indexMatches($parts, $columns)) {
                $matches[] = $name;
            }
        }

        if (count($matches) > 1) {
            throw new LogicException(
                "Cannot change the match uniqueness contract: multiple unique {$label} indexes already exist (".implode(', ', $matches).'). Resolve the duplicate indexes before retrying.'
            );
        }

        return $matches[0] ?? null;
    }

    /**
     * @param  array<int, object>  $parts
     * @param  array<int, string>  $columns
     */
    private function indexMatches(array $parts, array $columns): bool
    {
        if (count($parts) !== count($columns)) {
            return false;
        }

        usort(
            $parts,
            fn (object $left, object $right): int => (int) $left->SEQ_IN_INDEX
                <=> (int) $right->SEQ_IN_INDEX
        );

        foreach ($columns as $position => $column) {
            $part = $parts[$position];

            if (
                (int) $part->NON_UNIQUE !== 0
                || $part->COLUMN_NAME !== $column
                || $part->SUB_PART !== null
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function addUniqueIndex(string $name, array $columns): void
    {
        $quotedColumns = implode(', ', array_map(
            fn (string $column): string => $this->quoteIdentifier($column),
            $columns
        ));

        DB::statement(sprintf(
            'ALTER TABLE %s ADD UNIQUE INDEX %s (%s)',
            $this->quoteIdentifier(self::TABLE),
            $this->quoteIdentifier($name),
            $quotedColumns
        ));
    }

    private function dropIndex(string $name): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s DROP INDEX %s',
            $this->quoteIdentifier(self::TABLE),
            $this->quoteIdentifier($name)
        ));
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }
};
