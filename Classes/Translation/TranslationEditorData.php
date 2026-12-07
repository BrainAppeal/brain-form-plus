<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Translation;

use BrainAppeal\FormPlus\Mapping\ElementMapper;
use BrainAppeal\FormPlus\Mapping\FinisherMapper;
use BrainAppeal\FormPlus\Repository\StructureRepository;
use TYPO3\CMS\Core\DataHandling\Localization\State;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Form\Domain\Configuration\ConfigurationService;
use TYPO3\CMS\Form\Service\RichTextConfigurationService;
use TYPO3\CMS\Form\Service\TranslationService;

/**
 * Collects everything the translation editor (JavaScript) needs for one form and one target
 * language: the default language records in editing order (elements in tree order with their
 * options and messages, then finishers), the translatable columns with their source text and
 * the current translation, and the labels/icons of the element types as used in the form editor.
 */
final readonly class TranslationEditorData
{
    /** Columns whose content is HTML edited with the rich text editor (as in the form editor) */
    private const RICHTEXT_COLUMNS = [
        ElementMapper::TABLE => ['text'],
        FinisherMapper::TABLE => ['message', 'pending_message'],
    ];

    private const PAGE_TYPES = ['Page', 'SummaryPage'];

    public function __construct(
        private StructureRepository $repository,
        private ConfigurationService $configurationService,
        private TranslationService $translationService,
        private RichTextConfigurationService $richTextConfigurationService,
    ) {}

    /**
     * Default language records of the form in editing order.
     *
     * @return array<string, list<int>> table => uids
     */
    public function collectDefaultUids(int $formUid): array
    {
        $elements = $this->findElementsInTreeOrder($formUid);
        $elementUids = array_map(static fn(array $row): int => (int)$row['uid'], $elements);
        $optionUids = [];
        foreach ($this->groupByElement($this->repository->findOptions($elementUids), $elementUids) as $rows) {
            foreach ($rows as $row) {
                $optionUids[] = (int)$row['uid'];
            }
        }
        $messageUids = [];
        foreach ($this->groupByElement($this->repository->findMessages($elementUids), $elementUids) as $rows) {
            foreach ($rows as $row) {
                $messageUids[] = (int)$row['uid'];
            }
        }
        return [
            ElementMapper::TABLE => $elementUids,
            ElementMapper::TABLE_OPTION => $optionUids,
            ElementMapper::TABLE_MESSAGE => $messageUids,
            FinisherMapper::TABLE => array_map(static fn(array $row): int => (int)$row['uid'], $this->repository->findFinishers($formUid)),
        ];
    }

    /**
     * @return array{elements: list<array<string, mixed>>, finishers: list<array<string, mixed>>, rteOptions: array<string, mixed>|null, fieldLabels: array<string, string>}
     */
    public function build(int $formUid, int $languageUid): array
    {
        $elements = $this->findElementsInTreeOrder($formUid);
        $elementUids = array_map(static fn(array $row): int => (int)$row['uid'], $elements);
        $options = $this->groupByElement($this->repository->findOptions($elementUids), $elementUids);
        $messages = $this->groupByElement($this->repository->findMessages($elementUids), $elementUids);
        $finishers = $this->repository->findFinishers($formUid);

        $translations = [
            ElementMapper::TABLE => $this->repository->findTranslations(ElementMapper::TABLE, $elementUids, [$languageUid]),
            ElementMapper::TABLE_OPTION => $this->repository->findTranslations(ElementMapper::TABLE_OPTION, $this->uids($options), [$languageUid]),
            ElementMapper::TABLE_MESSAGE => $this->repository->findTranslations(ElementMapper::TABLE_MESSAGE, $this->uids($messages), [$languageUid]),
            FinisherMapper::TABLE => $this->repository->findTranslations(FinisherMapper::TABLE, array_map(static fn(array $row): int => (int)$row['uid'], $finishers), [$languageUid]),
        ];

        $prototypeName = $this->resolvePrototypeName($elements);
        $prototypeConfiguration = $this->configurationService->getPrototypeConfiguration($prototypeName);
        $translationFiles = $prototypeConfiguration['formEditor']['translationFiles'] ?? [];

        $result = ['elements' => [], 'finishers' => [], 'rteOptions' => null, 'fieldLabels' => []];
        $depthByUid = [0 => -1];
        foreach ($elements as $row) {
            $uid = (int)$row['uid'];
            $type = (string)$row['type'];
            $depth = ($depthByUid[(int)$row['parent']] ?? 0) + 1;
            $depthByUid[$uid] = $depth;
            $typeConfiguration = $prototypeConfiguration['formElementsDefinition'][$type]['formEditor'] ?? [];
            $translation = $translations[ElementMapper::TABLE][$uid][$languageUid] ?? null;

            $result['elements'][] = [
                'uid' => $uid,
                'identifier' => (string)$row['identifier'],
                'type' => $type,
                'typeLabel' => $this->translateFormEditorLabel((string)($typeConfiguration['label'] ?? $type), $translationFiles),
                'icon' => (string)($typeConfiguration['iconIdentifier'] ?? 'form-text'),
                'depth' => $depth,
                'parent' => (int)$row['parent'],
                'isRoot' => (int)$row['parent'] === 0,
                'isPage' => in_array($type, self::PAGE_TYPES, true),
                'title' => $this->plainTitle((string)$row['label'], (string)$row['identifier']),
                'fields' => $this->buildFields(ElementMapper::TABLE, ElementMapper::TRANSLATABLE_COLUMNS, $row, $translation),
                'options' => array_map(fn(array $option): array => [
                    'uid' => (int)$option['uid'],
                    'value' => (string)$option['value'],
                    'fields' => $this->buildFields(ElementMapper::TABLE_OPTION, ['label'], $option, $translations[ElementMapper::TABLE_OPTION][(int)$option['uid']][$languageUid] ?? null, true),
                ], $options[$uid] ?? []),
                'messages' => array_map(fn(array $message): array => [
                    'uid' => (int)$message['uid'],
                    'code' => (int)$message['code'],
                    'fields' => $this->buildFields(ElementMapper::TABLE_MESSAGE, ['message'], $message, $translations[ElementMapper::TABLE_MESSAGE][(int)$message['uid']][$languageUid] ?? null, true),
                ], $messages[$uid] ?? []),
            ];
        }

        foreach ($finishers as $row) {
            $uid = (int)$row['uid'];
            $identifier = (string)$row['identifier'];
            $finisherConfiguration = $prototypeConfiguration['finishersDefinition'][$identifier]['formEditor'] ?? [];
            $result['finishers'][] = [
                'uid' => $uid,
                'identifier' => $identifier,
                'label' => $this->translateFormEditorLabel((string)($finisherConfiguration['label'] ?? $identifier), $translationFiles),
                'icon' => (string)($finisherConfiguration['iconIdentifier'] ?? 'form-finisher'),
                'fields' => $this->buildFields(FinisherMapper::TABLE, FinisherMapper::TRANSLATABLE_COLUMNS, $row, $translations[FinisherMapper::TABLE][$uid][$languageUid] ?? null),
            ];
        }

        if (ExtensionManagementUtility::isLoaded('rte_ckeditor')) {
            $result['rteOptions'] = $this->richTextConfigurationService->resolveCkEditorConfiguration('form-content');
        }

        foreach ([ElementMapper::TABLE => ElementMapper::TRANSLATABLE_COLUMNS, ElementMapper::TABLE_OPTION => ['label'], ElementMapper::TABLE_MESSAGE => ['message'], FinisherMapper::TABLE => FinisherMapper::TRANSLATABLE_COLUMNS] as $table => $columns) {
            foreach ($columns as $column) {
                $result['fieldLabels'][$table . '.' . $column] = $this->getLanguageService()->sL((string)($GLOBALS['TCA'][$table]['columns'][$column]['label'] ?? $column));
            }
        }

        return $result;
    }

    /**
     * Translatable columns of one record that have a source text. The target is the value of the
     * translation record unless the field still follows the default language ("parent" state).
     *
     * @param list<string> $columns
     * @param array<string, mixed> $row
     * @param array<string, mixed>|null $translation
     * @return list<array{name: string, source: string, target: string, kind: string}>
     */
    private function buildFields(string $table, array $columns, array $row, ?array $translation, bool $keepEmptySource = false): array
    {
        $state = $translation !== null ? State::fromJSON($table, is_string($translation['l10n_state'] ?? null) ? $translation['l10n_state'] : null) : null;
        $fields = [];
        foreach ($columns as $column) {
            $source = (string)($row[$column] ?? '');
            if ($source === '' && !$keepEmptySource) {
                continue;
            }
            $target = '';
            if ($translation !== null && !($state?->isParentState($column) ?? false)) {
                $target = (string)($translation[$column] ?? '');
            }
            $fields[] = [
                'name' => $column,
                'source' => $source,
                'target' => $target,
                'kind' => $this->kindOf($table, $column, $source),
            ];
        }
        return $fields;
    }

    private function kindOf(string $table, string $column, string $source): string
    {
        if (in_array($column, self::RICHTEXT_COLUMNS[$table] ?? [], true)) {
            return 'richtext';
        }
        if (str_contains($source, "\n") || str_contains($source, '<') || mb_strlen($source) > 120) {
            return 'textarea';
        }
        return 'input';
    }

    /**
     * @return list<array<string, mixed>> Element rows, parents before children, siblings by sorting
     */
    private function findElementsInTreeOrder(int $formUid): array
    {
        $childrenByParent = [];
        foreach ($this->repository->findElements($formUid) as $row) {
            $childrenByParent[(int)$row['parent']][] = $row;
        }
        $ordered = [];
        $walk = static function (int $parent) use (&$walk, &$ordered, $childrenByParent): void {
            foreach ($childrenByParent[$parent] ?? [] as $row) {
                $ordered[] = $row;
                $walk((int)$row['uid']);
            }
        };
        $walk(0);
        return $ordered;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<int> $elementUids
     * @return array<int, list<array<string, mixed>>> element uid => rows (in element order)
     */
    private function groupByElement(array $rows, array $elementUids): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int)$row['element']][] = $row;
        }
        $ordered = [];
        foreach ($elementUids as $uid) {
            if (isset($grouped[$uid])) {
                $ordered[$uid] = $grouped[$uid];
            }
        }
        return $ordered;
    }

    /**
     * @param array<int, list<array<string, mixed>>> $grouped
     * @return list<int>
     */
    private function uids(array $grouped): array
    {
        $uids = [];
        foreach ($grouped as $rows) {
            foreach ($rows as $row) {
                $uids[] = (int)$row['uid'];
            }
        }
        return $uids;
    }

    /**
     * @param list<array<string, mixed>> $elements
     */
    private function resolvePrototypeName(array $elements): string
    {
        foreach ($elements as $row) {
            if ((int)$row['parent'] !== 0) {
                continue;
            }
            try {
                $configuration = json_decode((string)($row['configuration'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $configuration = [];
            }
            $prototypeName = is_array($configuration) ? (string)($configuration['prototypeName'] ?? '') : '';
            return $prototypeName !== '' ? $prototypeName : 'standard';
        }
        return 'standard';
    }

    /**
     * @param array<int|string, string> $translationFiles
     */
    private function translateFormEditorLabel(string $key, array $translationFiles): string
    {
        $translated = $this->translationService->translateSingleValue($key, $translationFiles);
        return is_string($translated) && $translated !== '' ? $translated : $key;
    }

    private function plainTitle(string $label, string $identifier): string
    {
        $title = trim(strip_tags($label));
        return $title !== '' ? $title : $identifier;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
