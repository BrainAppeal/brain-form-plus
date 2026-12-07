<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Service;

use BrainAppeal\FormPlus\Repository\StructureRepository;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Form\Domain\DTO\FormData;
use TYPO3\CMS\Form\Domain\Repository\FormDefinitionRepository;
use TYPO3\CMS\Form\Storage\JsonObjectKeyOrderPreserver;

/**
 * Keeps form_definition.configuration as a complete copy of the structured records (default
 * language), so that the forms keep working with the core database storage alone, e.g. after
 * uninstalling this extension. The structured records remain the source of truth.
 */
final readonly class JsonMirror
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private StructureRepository $structureRepository,
        private StructureReader $reader,
        private FormDefinitionRepository $formDefinitionRepository,
        private JsonObjectKeyOrderPreserver $jsonObjectKeyOrderPreserver,
    ) {}

    /**
     * Writes the definition built from the structured records into the JSON column unless it is
     * already up to date. Returns false when the form has no structured records or no head record.
     */
    public function mirror(int $formUid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(FormDefinitionRepository::TABLE_NAME);
        $head = $queryBuilder
            ->select('identifier', 'configuration')
            ->from(FormDefinitionRepository::TABLE_NAME)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($formUid, ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchAssociative();
        if ($head === false) {
            return false;
        }
        $definition = $this->reader->build($formUid);
        if ($definition === null) {
            return false;
        }
        $definition['identifier'] = (string)$head['identifier'];

        if ($this->isUpToDate((string)$head['configuration'], $definition)) {
            return true;
        }
        if (!$this->formDefinitionRepository->update($formUid, FormData::fromArray($definition))) {
            throw new \RuntimeException(sprintf('The JSON copy of form #%d could not be written.', $formUid), 1764100005);
        }
        return true;
    }

    /**
     * Form uid of a structured record (default language only; translations never affect the JSON).
     */
    public function resolveFormUid(string $table, int $uid): ?int
    {
        return $this->structureRepository->findFormUidOfDefaultRecord($table, $uid);
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function isUpToDate(string $storedJson, array $definition): bool
    {
        if (trim($storedJson) === '') {
            return false;
        }
        try {
            $stored = json_decode($storedJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        if (!is_array($stored)) {
            return false;
        }
        $stored = $this->jsonObjectKeyOrderPreserver->restore($stored);
        // "==" ignores the key order of associative arrays, which differs between editor and reader output
        return FormData::fromArray($stored)->toArray() == FormData::fromArray($definition)->toArray();
    }
}
