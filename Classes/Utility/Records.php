<?php

declare(strict_types=1);

namespace ThieleUndKlose\Autotranslate\Utility;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Utility class for database record operations
 */
final class Records
{
    /**
     * Get a record or a single column value from a record
     *
     * Uses getQueryBuilder(), so hidden/start/end restrictions are removed but the
     * DeletedRestriction stays active: soft-deleted rows are never returned.
     *
     * @return mixed|array|null Record array, single column value, or null if not found
     */
    public static function getRecord(string $table, int $uid, ?string $column = null): mixed
    {
        $queryBuilder = self::getQueryBuilder($table);

        $result = $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq(
                    'uid',
                    $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)
                )
            )
            ->executeQuery()
            ->fetchAssociative();

        if ($result === false) {
            return null;
        }

        return $column !== null ? ($result[$column] ?? null) : $result;
    }

    /**
     * Get QueryBuilder for given table with relaxed restrictions.
     *
     * Hidden, start-time and end-time restrictions are removed so disabled or
     * time-restricted source records can still be translated. The
     * DeletedRestriction is intentionally kept, so soft-deleted rows remain
     * excluded from every query built through this helper.
     */
    public static function getQueryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable($table);

        $queryBuilder->getRestrictions()
            ->removeByType(HiddenRestriction::class)
            ->removeByType(StartTimeRestriction::class)
            ->removeByType(EndTimeRestriction::class);

        return $queryBuilder;
    }

    /**
     * Get a translated record for a specified language
     *
     * @return mixed|array|null Record array, single column value, or null if not found
     */
    public static function getRecordTranslation(string $table, int $uid, int $langUid, ?string $column = null): mixed
    {
        $parentField = $GLOBALS['TCA'][$table]['ctrl']['transOrigPointerField'] ?? null;

        if ($parentField === null) {
            return null;
        }

        $queryBuilder = self::getQueryBuilder($table);

        $result = $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($langUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq($parentField, $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();

        if ($result === false) {
            return null;
        }

        return $column !== null ? ($result[$column] ?? null) : $result;
    }

    /**
     * Update record fields.
     *
     * By default `null` values are skipped (a sparse property map never clears a
     * column). Pass $writeNullValues = true to write `null` explicitly
     * (SET column = NULL), e.g. to reset a field such as autotranslate_languages.
     *
     * @param array<string, mixed>|null $properties
     */
    public static function updateRecord(string $table, int $uid, ?array $properties = null, bool $writeNullValues = false): void
    {
        if ($properties === null || empty($properties)) {
            return;
        }

        $queryBuilder = self::getQueryBuilder($table);
        $update = $queryBuilder
            ->update($table)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
            );

        $hasSet = false;
        foreach ($properties as $property => $value) {
            if ($value === null && !$writeNullValues) {
                continue;
            }
            $update->set($property, self::clipToMaxLength($table, (string)$property, $value));
            $hasSet = true;
        }

        if (!$hasSet) {
            return;
        }

        $update->executeStatement();
    }

    /**
     * Translations are often longer than their source; clip strings to the
     * column's TCA "max" so length-limited columns (e.g. pages.subtitle) do not
     * make the UPDATE fail.
     */
    private static function clipToMaxLength(string $table, string $column, mixed $value): mixed
    {
        $max = (int)($GLOBALS['TCA'][$table]['columns'][$column]['config']['max'] ?? 0);
        if (!is_string($value) || $max <= 0 || mb_strlen($value) <= $max) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $max - 1)) . '…';
    }

    /**
     * Get record field values by table and optional query constraints
     *
     * @param string $table Table name
     * @param string $fields Comma-separated field names
     * @param callable|null $constraintsBuilder Optional callback receiving the QueryBuilder
     * @return list<mixed> First column values of matching records
     */
    public static function getRecords(string $table, string $fields, ?callable $constraintsBuilder = null): array
    {
        $queryBuilder = self::getQueryBuilder($table);
        $fieldList = GeneralUtility::trimExplode(',', $fields, true);

        $query = $queryBuilder
            ->select(...$fieldList)
            ->from($table);

        if ($constraintsBuilder !== null) {
            $constraintsBuilder($queryBuilder);
        }

        return $query->executeQuery()->fetchFirstColumn();
    }
}
