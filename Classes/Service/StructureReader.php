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

/**
 * Builds a form definition array from the structured storage tables, optionally with language overlay.
 */
final readonly class StructureReader
{
    public function __construct(
        private StructureRepository $repository,
        private ElementMapper $elementMapper,
        private FinisherMapper $finisherMapper,
    ) {}

    /**
     * @param list<int> $languageChain Language uids to overlay, most specific first; empty = default language
     * @return array<string, mixed>|null null when the form has no structured rows (legacy JSON storage)
     */
    public function build(int $formUid, array $languageChain = []): ?array
    {
        $elements = $this->repository->findElements($formUid);
        $root = null;
        foreach ($elements as $element) {
            if ((int)$element['parent'] === 0 && $element['type'] === 'Form') {
                $root = $element;
                break;
            }
        }
        if ($root === null) {
            return null;
        }

        $elementUids = array_map(static fn(array $row): int => (int)$row['uid'], $elements);
        $options = $this->repository->findOptions($elementUids);
        $messages = $this->repository->findMessages($elementUids);
        $finishers = $this->repository->findFinishers($formUid);

        if ($languageChain !== []) {
            $elements = $this->overlay(ElementMapper::TABLE, $elements, ElementMapper::TRANSLATABLE_COLUMNS, $languageChain);
            $options = $this->overlay(ElementMapper::TABLE_OPTION, $options, ['label'], $languageChain);
            $messages = $this->overlay(ElementMapper::TABLE_MESSAGE, $messages, ['message'], $languageChain);
            $finishers = $this->overlay(FinisherMapper::TABLE, $finishers, FinisherMapper::TRANSLATABLE_COLUMNS, $languageChain);
        }

        $childrenByParent = [];
        foreach ($elements as $element) {
            $childrenByParent[(int)$element['parent']][] = $element;
        }
        $optionsByElement = [];
        foreach ($options as $option) {
            $optionsByElement[(int)$option['element']][] = ['value' => (string)$option['value'], 'label' => (string)$option['label']];
        }
        $messagesByElement = [];
        foreach ($messages as $message) {
            $messagesByElement[(int)$message['element']][] = ['code' => (int)$message['code'], 'message' => (string)$message['message']];
        }

        $buildElement = function (array $row) use (&$buildElement, $childrenByParent, $optionsByElement, $messagesByElement): array {
            $uid = (int)$row['uid'];
            $children = [];
            foreach ($childrenByParent[$uid] ?? [] as $childRow) {
                $children[] = $buildElement($childRow);
            }
            return $this->elementMapper->toArray($row, $optionsByElement[$uid] ?? [], $messagesByElement[$uid] ?? [], $children);
        };

        $form = $buildElement($root);
        $form['finishers'] = array_map(fn(array $row): array => $this->finisherMapper->toArray($row), $finishers);

        return $this->orderFormKeys($form);
    }

    /**
     * Replaces translatable columns with the first non-empty value found along the language chain.
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string> $columns
     * @param list<int> $languageChain
     * @return list<array<string, mixed>>
     */
    private function overlay(string $table, array $rows, array $columns, array $languageChain): array
    {
        $uids = array_map(static fn(array $row): int => (int)$row['uid'], $rows);
        $translations = $this->repository->findTranslations($table, $uids, $languageChain);
        if ($translations === []) {
            return $rows;
        }
        foreach ($rows as $index => $row) {
            $candidates = $translations[(int)$row['uid']] ?? [];
            if ($candidates === []) {
                continue;
            }
            foreach ($languageChain as $languageUid) {
                if (!isset($candidates[$languageUid])) {
                    continue;
                }
                foreach ($columns as $column) {
                    $value = (string)($candidates[$languageUid][$column] ?? '');
                    if ($value !== '') {
                        $rows[$index][$column] = $value;
                    }
                }
                break;
            }
        }
        return $rows;
    }

    /**
     * Stable key order (as produced by EXT:form itself) so that the form editor and HMAC checks are deterministic.
     *
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    private function orderFormKeys(array $form): array
    {
        $ordered = [];
        foreach (['type', 'identifier', 'label', 'prototypeName', 'renderingOptions', 'finishers', 'renderables', 'variants'] as $key) {
            if (array_key_exists($key, $form)) {
                $ordered[$key] = $form[$key];
                unset($form[$key]);
            }
        }
        foreach ($form as $key => $value) {
            $ordered[$key] = $value;
        }
        $ordered['prototypeName'] ??= 'standard';
        $ordered['finishers'] ??= [];
        $ordered['renderables'] ??= [];
        return $ordered;
    }
}
