<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Repository;

use BrainAppeal\FormPlus\Mapping\ElementMapper;
use BrainAppeal\FormPlus\Mapping\FinisherMapper;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Low level access to the structured storage tables (default language rows and translations).
 */
final readonly class StructureRepository
{
    public const TABLES = [ElementMapper::TABLE, ElementMapper::TABLE_OPTION, ElementMapper::TABLE_MESSAGE, FinisherMapper::TABLE];

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @return list<array<string, mixed>> Default language element rows of a form ordered by parent and sorting
     */
    public function findElements(int $formUid): array
    {
        $queryBuilder = $this->createQueryBuilder(ElementMapper::TABLE);
        return $queryBuilder
            ->select('*')
            ->from(ElementMapper::TABLE)
            ->where(
                $queryBuilder->expr()->eq('form_definition', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', 0)
            )
            ->orderBy('parent')
            ->addOrderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param list<int> $elementUids
     * @return list<array<string, mixed>>
     */
    public function findOptions(array $elementUids): array
    {
        return $this->findByElements(ElementMapper::TABLE_OPTION, $elementUids);
    }

    /**
     * @param list<int> $elementUids
     * @return list<array<string, mixed>>
     */
    public function findMessages(array $elementUids): array
    {
        return $this->findByElements(ElementMapper::TABLE_MESSAGE, $elementUids);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findFinishers(int $formUid): array
    {
        $queryBuilder = $this->createQueryBuilder(FinisherMapper::TABLE);
        return $queryBuilder
            ->select('*')
            ->from(FinisherMapper::TABLE)
            ->where(
                $queryBuilder->expr()->eq('form_definition', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('sys_language_uid', 0)
            )
            ->orderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * Page uid the structured rows of a form live on (pid of the root element), null when the form has no structure yet.
     */
    public function findStoragePid(int $formUid): ?int
    {
        $queryBuilder = $this->createQueryBuilder(ElementMapper::TABLE);
        $pid = $queryBuilder
            ->select('pid')
            ->from(ElementMapper::TABLE)
            ->where(
                $queryBuilder->expr()->eq('form_definition', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('parent', 0),
                $queryBuilder->expr()->eq('sys_language_uid', 0)
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        return $pid === false ? null : (int)$pid;
    }

    /**
     * Languages for which at least one element of the form has been localized.
     *
     * @return list<int>
     */
    public function findTranslatedLanguages(int $formUid): array
    {
        $queryBuilder = $this->createQueryBuilder(ElementMapper::TABLE);
        $rows = $queryBuilder
            ->select('sys_language_uid')
            ->from(ElementMapper::TABLE)
            ->where(
                $queryBuilder->expr()->eq('form_definition', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)),
                $queryBuilder->expr()->gt('sys_language_uid', 0)
            )
            ->groupBy('sys_language_uid')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('intval', $rows);
    }

    /**
     * Moves all structured rows of a form (all languages) to another page.
     */
    public function updatePid(int $formUid, int $pid): void
    {
        $queryBuilder = $this->createQueryBuilder(ElementMapper::TABLE);
        $elementUids = array_map('intval', $queryBuilder
            ->select('uid')
            ->from(ElementMapper::TABLE)
            ->where($queryBuilder->expr()->eq('form_definition', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchFirstColumn());

        foreach ([ElementMapper::TABLE, FinisherMapper::TABLE] as $table) {
            $this->connectionPool->getConnectionForTable($table)->update($table, ['pid' => $pid], ['form_definition' => $formUid]);
        }
        if ($elementUids === []) {
            return;
        }
        foreach ([ElementMapper::TABLE_OPTION, ElementMapper::TABLE_MESSAGE] as $table) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder
                ->update($table)
                ->set('pid', $pid)
                ->where($queryBuilder->expr()->in('element', $queryBuilder->createNamedParameter($elementUids, Connection::PARAM_INT_ARRAY)))
                ->executeStatement();
        }
    }

    public function hasStructure(int $formUid): bool
    {
        $queryBuilder = $this->createQueryBuilder(ElementMapper::TABLE);
        $count = $queryBuilder
            ->count('uid')
            ->from(ElementMapper::TABLE)
            ->where(
                $queryBuilder->expr()->eq('form_definition', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('parent', 0),
                $queryBuilder->expr()->eq('sys_language_uid', 0)
            )
            ->executeQuery()
            ->fetchOne();
        return (int)$count > 0;
    }

    /**
     * Translations of the given default language records, keyed by l10n_parent, then language uid.
     *
     * @param list<int> $parentUids
     * @param list<int> $languageUids
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function findTranslations(string $table, array $parentUids, array $languageUids): array
    {
        if ($parentUids === [] || $languageUids === []) {
            return [];
        }
        $queryBuilder = $this->createQueryBuilder($table);
        $rows = $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter($parentUids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter($languageUids, Connection::PARAM_INT_ARRAY))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $translations = [];
        foreach ($rows as $row) {
            $translations[(int)$row['l10n_parent']][(int)$row['sys_language_uid']] = $row;
        }
        return $translations;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findTranslation(string $table, int $parentUid, int $languageUid): ?array
    {
        $translations = $this->findTranslations($table, [$parentUid], [$languageUid]);
        return $translations[$parentUid][$languageUid] ?? null;
    }

    /**
     * form_definition uid of a structured record; null for translations, unknown records and
     * records of unknown tables. Deleted records are resolved as well (needed after cmdmap deletes).
     */
    public function findFormUidOfDefaultRecord(string $table, int $uid): ?int
    {
        if (!in_array($table, self::TABLES, true)) {
            return null;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        if ($table === ElementMapper::TABLE_OPTION || $table === ElementMapper::TABLE_MESSAGE) {
            $row = $queryBuilder
                ->select('e.form_definition', 'r.sys_language_uid')
                ->from($table, 'r')
                ->join('r', ElementMapper::TABLE, 'e', $queryBuilder->expr()->eq('e.uid', $queryBuilder->quoteIdentifier('r.element')))
                ->where($queryBuilder->expr()->eq('r.uid', $queryBuilder->createNamedParameter($uid, ParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAssociative();
        } else {
            $row = $queryBuilder
                ->select('form_definition', 'sys_language_uid')
                ->from($table)
                ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, ParameterType::INTEGER)))
                ->executeQuery()
                ->fetchAssociative();
        }
        if ($row === false || (int)$row['sys_language_uid'] !== 0 || (int)$row['form_definition'] === 0) {
            return null;
        }
        return (int)$row['form_definition'];
    }

    /**
     * All uids (default language only, translations are removed by DataHandler) belonging to a form, per table.
     *
     * @return array<string, list<int>>
     */
    public function findAllUidsOfForm(int $formUid): array
    {
        $elementUids = array_map(static fn(array $row): int => (int)$row['uid'], $this->findElements($formUid));
        return [
            ElementMapper::TABLE => $elementUids,
            ElementMapper::TABLE_OPTION => array_map(static fn(array $row): int => (int)$row['uid'], $this->findOptions($elementUids)),
            ElementMapper::TABLE_MESSAGE => array_map(static fn(array $row): int => (int)$row['uid'], $this->findMessages($elementUids)),
            FinisherMapper::TABLE => array_map(static fn(array $row): int => (int)$row['uid'], $this->findFinishers($formUid)),
        ];
    }

    /**
     * @param list<int> $elementUids
     * @return list<array<string, mixed>>
     */
    private function findByElements(string $table, array $elementUids): array
    {
        if ($elementUids === []) {
            return [];
        }
        $queryBuilder = $this->createQueryBuilder($table);
        return $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->in('element', $queryBuilder->createNamedParameter($elementUids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('sys_language_uid', 0)
            )
            ->orderBy('element')
            ->addOrderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    private function createQueryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->where($queryBuilder->expr()->eq('deleted', 0));
        return $queryBuilder;
    }
}
