<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Service;

use BrainAppeal\FormPlus\Mapping\ElementMapper;
use BrainAppeal\FormPlus\Mapping\FinisherMapper;
use BrainAppeal\FormPlus\Repository\StructureRepository;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Synchronises a form definition array into the structured storage tables via DataHandler.
 *
 * Existing records are matched by identifier (elements), value (options), code (messages) and
 * finisher identifier/position, so that translations of unchanged records survive a save
 * in the form editor. Records no longer present in the definition are deleted (DataHandler
 * removes their translations as well).
 */
final readonly class StructureWriter
{
    public function __construct(
        private StructureRepository $repository,
        private ElementMapper $elementMapper,
        private FinisherMapper $finisherMapper,
    ) {}

    /**
     * @param array<string, mixed> $definition Complete form definition (type Form)
     */
    public function write(int $formUid, array $definition, int $storagePid): void
    {
        $existingElements = [];
        foreach ($this->repository->findElements($formUid) as $row) {
            $existingElements[(string)$row['identifier']] = $row;
        }
        $existingElementUids = array_map(static fn(array $row): int => (int)$row['uid'], array_values($existingElements));
        $existingOptions = [];
        foreach ($this->repository->findOptions($existingElementUids) as $row) {
            $existingOptions[(int)$row['element']][(string)$row['value']] = $row;
        }
        $existingMessages = [];
        foreach ($this->repository->findMessages($existingElementUids) as $row) {
            $existingMessages[(int)$row['element']][(int)$row['code']] = $row;
        }
        $existingFinishers = [];
        foreach ($this->repository->findFinishers($formUid) as $row) {
            $existingFinishers[(string)$row['identifier']][] = $row;
        }

        $datamap = [ElementMapper::TABLE => [], ElementMapper::TABLE_OPTION => [], ElementMapper::TABLE_MESSAGE => [], FinisherMapper::TABLE => []];
        $keep = [ElementMapper::TABLE => [], ElementMapper::TABLE_OPTION => [], ElementMapper::TABLE_MESSAGE => [], FinisherMapper::TABLE => []];
        $usedIdentifiers = [];

        $finisherDefinitions = is_array($definition['finishers'] ?? null) ? $definition['finishers'] : [];
        unset($definition['finishers']);
        $definition['type'] = 'Form';
        $this->collectElement($definition, 0, 1, $formUid, $storagePid, $existingElements, $existingOptions, $existingMessages, $datamap, $keep, $usedIdentifiers);

        $sorting = 0;
        $finisherCounters = [];
        foreach ($finisherDefinitions as $finisher) {
            if (!is_array($finisher) || !isset($finisher['identifier'])) {
                continue;
            }
            $sorting++;
            $row = $this->finisherMapper->toRow($finisher);
            $identifier = $row['identifier'];
            $index = $finisherCounters[$identifier] ?? 0;
            $finisherCounters[$identifier] = $index + 1;
            $existing = $existingFinishers[$identifier][$index] ?? null;
            $id = $existing !== null ? (int)$existing['uid'] : StringUtility::getUniqueId('NEW');
            $fields = $row + ['form_definition' => $formUid, 'sorting' => $sorting];
            if ($existing === null) {
                $fields['pid'] = $storagePid;
            }
            $datamap[FinisherMapper::TABLE][$id] = $fields;
            if ($existing !== null) {
                $keep[FinisherMapper::TABLE][] = (int)$existing['uid'];
            }
        }

        $cmdmap = [];
        foreach ($existingElements as $row) {
            if (!in_array((int)$row['uid'], $keep[ElementMapper::TABLE], true)) {
                $cmdmap[ElementMapper::TABLE][(int)$row['uid']]['delete'] = 1;
            }
        }
        foreach ($existingOptions as $rows) {
            foreach ($rows as $row) {
                if (!in_array((int)$row['uid'], $keep[ElementMapper::TABLE_OPTION], true)) {
                    $cmdmap[ElementMapper::TABLE_OPTION][(int)$row['uid']]['delete'] = 1;
                }
            }
        }
        foreach ($existingMessages as $rows) {
            foreach ($rows as $row) {
                if (!in_array((int)$row['uid'], $keep[ElementMapper::TABLE_MESSAGE], true)) {
                    $cmdmap[ElementMapper::TABLE_MESSAGE][(int)$row['uid']]['delete'] = 1;
                }
            }
        }
        foreach ($existingFinishers as $rows) {
            foreach ($rows as $row) {
                if (!in_array((int)$row['uid'], $keep[FinisherMapper::TABLE], true)) {
                    $cmdmap[FinisherMapper::TABLE][(int)$row['uid']]['delete'] = 1;
                }
            }
        }

        $this->process(array_filter($datamap), $cmdmap);
    }

    /**
     * Deletes all structured rows of a form (translations are removed by DataHandler).
     */
    public function deleteForm(int $formUid): void
    {
        $cmdmap = [];
        foreach ($this->repository->findAllUidsOfForm($formUid) as $table => $uids) {
            foreach ($uids as $uid) {
                $cmdmap[$table][$uid]['delete'] = 1;
            }
        }
        if ($cmdmap !== []) {
            $this->process([], $cmdmap);
        }
    }

    /**
     * @param array<string, mixed> $element
     * @param array<string, array<string, mixed>> $existingElements identifier => row
     * @param array<int, array<string, array<string, mixed>>> $existingOptions element uid => value => row
     * @param array<int, array<int, array<string, mixed>>> $existingMessages element uid => code => row
     * @param array<string, array<int|string, array<string, mixed>>> $datamap
     * @param array<string, list<int>> $keep
     * @param array<string, true> $usedIdentifiers
     */
    private function collectElement(
        array $element,
        int|string $parentId,
        int $sorting,
        int $formUid,
        int $storagePid,
        array $existingElements,
        array $existingOptions,
        array $existingMessages,
        array &$datamap,
        array &$keep,
        array &$usedIdentifiers,
    ): void {
        $mapped = $this->elementMapper->toRow($element);
        $identifier = $mapped['row']['identifier'];
        if ($identifier === '') {
            return;
        }
        if (isset($usedIdentifiers[$identifier])) {
            throw new \RuntimeException(sprintf('Duplicate element identifier "%s" in form definition.', $identifier), 1764100001);
        }
        $usedIdentifiers[$identifier] = true;

        $existing = $existingElements[$identifier] ?? null;
        $elementId = $existing !== null ? (int)$existing['uid'] : StringUtility::getUniqueId('NEW');
        $fields = $mapped['row'] + ['form_definition' => $formUid, 'parent' => $parentId, 'sorting' => $sorting];
        if ($existing === null) {
            $fields['pid'] = $storagePid;
        } else {
            $keep[ElementMapper::TABLE][] = (int)$existing['uid'];
        }
        $datamap[ElementMapper::TABLE][$elementId] = $fields;

        $optionSorting = 0;
        foreach ($mapped['options'] as $option) {
            $optionSorting++;
            $existingOption = $existing !== null ? ($existingOptions[(int)$existing['uid']][$option['value']] ?? null) : null;
            $optionId = $existingOption !== null ? (int)$existingOption['uid'] : StringUtility::getUniqueId('NEW');
            $optionFields = ['element' => $elementId, 'value' => $option['value'], 'label' => $option['label'], 'sorting' => $optionSorting];
            if ($existingOption === null) {
                $optionFields['pid'] = $storagePid;
            } else {
                $keep[ElementMapper::TABLE_OPTION][] = (int)$existingOption['uid'];
            }
            $datamap[ElementMapper::TABLE_OPTION][$optionId] = $optionFields;
        }

        $messageSorting = 0;
        foreach ($mapped['messages'] as $message) {
            $messageSorting++;
            $existingMessage = $existing !== null ? ($existingMessages[(int)$existing['uid']][$message['code']] ?? null) : null;
            $messageId = $existingMessage !== null ? (int)$existingMessage['uid'] : StringUtility::getUniqueId('NEW');
            $messageFields = ['element' => $elementId, 'code' => $message['code'], 'message' => $message['message'], 'sorting' => $messageSorting];
            if ($existingMessage === null) {
                $messageFields['pid'] = $storagePid;
            } else {
                $keep[ElementMapper::TABLE_MESSAGE][] = (int)$existingMessage['uid'];
            }
            $datamap[ElementMapper::TABLE_MESSAGE][$messageId] = $messageFields;
        }

        $childSorting = 0;
        foreach ($mapped['children'] as $child) {
            $childSorting++;
            $this->collectElement($child, $elementId, $childSorting, $formUid, $storagePid, $existingElements, $existingOptions, $existingMessages, $datamap, $keep, $usedIdentifiers);
        }
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $datamap
     * @param array<string, array<int, array<string, mixed>>> $cmdmap
     */
    private function process(array $datamap, array $cmdmap): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($datamap, $cmdmap);
        if ($datamap !== []) {
            $dataHandler->process_datamap();
        }
        if ($cmdmap !== []) {
            $dataHandler->process_cmdmap();
        }
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException('Writing the form structure failed: ' . implode('; ', $dataHandler->errorLog), 1764100002);
        }
    }
}
