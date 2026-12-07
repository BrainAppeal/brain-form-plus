<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\DoubleOptIn;

use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Submissions waiting for their double opt-in confirmation (table tx_formplus_optin).
 * Only the SHA-256 hash of the token of the confirmation link is stored.
 */
final readonly class OptInRepository
{
    public const TABLE = 'tx_formplus_optin';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param array<string, mixed> $formValues serialized form values (FormValueSerializer)
     */
    public function add(
        int $pid,
        string $formIdentifier,
        string $formPersistenceIdentifier,
        string $token,
        string $email,
        array $formValues,
        int $validUntil,
    ): int {
        $now = time();
        $connection = $this->getConnection();
        $connection->insert(self::TABLE, [
            'pid' => $pid,
            'crdate' => $now,
            'tstamp' => $now,
            'form_identifier' => $formIdentifier,
            'form_persistence_identifier' => $formPersistenceIdentifier,
            'token_hash' => self::hashToken($token),
            'email' => $email,
            'form_values' => json_encode($formValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'valid_until' => $validUntil,
            'confirmed' => 0,
        ]);
        return (int)$connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByToken(string $token, string $formIdentifier): ?array
    {
        if ($token === '') {
            return null;
        }
        $queryBuilder = $this->getConnection()->createQueryBuilder();
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('token_hash', $queryBuilder->createNamedParameter(self::hashToken($token))),
                $queryBuilder->expr()->eq('form_identifier', $queryBuilder->createNamedParameter($formIdentifier)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $row;
    }

    /**
     * Marks a submission as confirmed and removes the stored form values.
     *
     * @return bool false if the submission has been confirmed before (e.g. by a parallel request)
     */
    public function confirm(int $uid): bool
    {
        $now = time();
        $queryBuilder = $this->getConnection()->createQueryBuilder();
        $queryBuilder->getRestrictions()->removeAll();
        $affectedRows = $queryBuilder
            ->update(self::TABLE)
            ->set('confirmed', (string)$now, true, ParameterType::INTEGER)
            ->set('tstamp', (string)$now, true, ParameterType::INTEGER)
            ->set('form_values', '')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, ParameterType::INTEGER)),
                $queryBuilder->expr()->eq('confirmed', 0),
            )
            ->executeStatement();
        return $affectedRows > 0;
    }

    /**
     * Deletes submissions that were not confirmed in time and, if a retention period is given,
     * confirmed submissions older than this period.
     *
     * @return array{unconfirmed: int, confirmed: int} number of deleted (or matching) records
     */
    public function cleanup(int $now, ?int $confirmedBefore = null, bool $dryRun = false): array
    {
        $result = ['unconfirmed' => 0, 'confirmed' => 0];
        $conditions = [
            'unconfirmed' => static fn($expr, $queryBuilder) => [
                $expr->eq('confirmed', 0),
                $expr->lt('valid_until', $queryBuilder->createNamedParameter($now, ParameterType::INTEGER)),
            ],
        ];
        if ($confirmedBefore !== null) {
            $conditions['confirmed'] = static fn($expr, $queryBuilder) => [
                $expr->gt('confirmed', 0),
                $expr->lt('confirmed', $queryBuilder->createNamedParameter($confirmedBefore, ParameterType::INTEGER)),
            ];
        }
        foreach ($conditions as $key => $condition) {
            $queryBuilder = $this->getConnection()->createQueryBuilder();
            $queryBuilder->getRestrictions()->removeAll();
            if ($dryRun) {
                $queryBuilder->count('uid')->from(self::TABLE)->where(...$condition($queryBuilder->expr(), $queryBuilder));
                $result[$key] = (int)$queryBuilder->executeQuery()->fetchOne();
            } else {
                $queryBuilder->delete(self::TABLE)->where(...$condition($queryBuilder->expr(), $queryBuilder));
                $result[$key] = (int)$queryBuilder->executeStatement();
            }
        }
        return $result;
    }

    private function getConnection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
