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
use BrainAppeal\FormPlus\Service\FormStructureCache;

/**
 * High level API to translate a stored form: addresses elements by identifier, options by value,
 * messages by code and finishers by identifier (+ position).
 */
final readonly class FormTranslator
{
    public function __construct(
        private StructureRepository $repository,
        private TranslationWriter $writer,
        private FormStructureCache $cache,
    ) {}

    /**
     * @param array<string, array<string, string>> $elements identifier => translatable column => value
     *        (columns: label, group_label, placeholder, element_description, default_value, text, submit_button_label, next_button_label, previous_button_label)
     * @param array<string, array<string, string>> $options identifier => option value => translated label
     * @param array<string, array<int, string>> $messages identifier => error code => translated message
     * @param array<string, array<string, string>> $finishers "<identifier>" or "<identifier>#<index>" => column (subject, message) => value
     * @return list<string> Identifiers that could not be found
     */
    public function translateForm(int $formUid, int $languageUid, array $elements, array $options = [], array $messages = [], array $finishers = []): array
    {
        $missing = [];
        $elementRows = [];
        foreach ($this->repository->findElements($formUid) as $row) {
            $elementRows[(string)$row['identifier']] = $row;
        }

        foreach ($elements as $identifier => $fields) {
            if (!isset($elementRows[$identifier])) {
                $missing[] = $identifier;
                continue;
            }
            $this->writer->translate(ElementMapper::TABLE, (int)$elementRows[$identifier]['uid'], $languageUid, $fields);
        }

        $optionRows = [];
        $messageRows = [];
        if ($options !== [] || $messages !== []) {
            $uids = array_map(static fn(array $row): int => (int)$row['uid'], array_values($elementRows));
            foreach ($this->repository->findOptions($uids) as $row) {
                $optionRows[(int)$row['element']][(string)$row['value']] = (int)$row['uid'];
            }
            foreach ($this->repository->findMessages($uids) as $row) {
                $messageRows[(int)$row['element']][(int)$row['code']] = (int)$row['uid'];
            }
        }
        foreach ($options as $identifier => $labels) {
            if (!isset($elementRows[$identifier])) {
                $missing[] = $identifier;
                continue;
            }
            $elementUid = (int)$elementRows[$identifier]['uid'];
            foreach ($labels as $value => $label) {
                $optionUid = $optionRows[$elementUid][(string)$value] ?? null;
                if ($optionUid === null) {
                    $missing[] = $identifier . '[' . $value . ']';
                    continue;
                }
                $this->writer->translate(ElementMapper::TABLE_OPTION, $optionUid, $languageUid, ['label' => $label]);
            }
        }
        foreach ($messages as $identifier => $texts) {
            if (!isset($elementRows[$identifier])) {
                $missing[] = $identifier;
                continue;
            }
            $elementUid = (int)$elementRows[$identifier]['uid'];
            foreach ($texts as $code => $text) {
                $messageUid = $messageRows[$elementUid][(int)$code] ?? null;
                if ($messageUid === null) {
                    continue;
                }
                $this->writer->translate(ElementMapper::TABLE_MESSAGE, $messageUid, $languageUid, ['message' => $text]);
            }
        }

        if ($finishers !== []) {
            $finisherRows = [];
            foreach ($this->repository->findFinishers($formUid) as $row) {
                $finisherRows[(string)$row['identifier']][] = (int)$row['uid'];
            }
            foreach ($finishers as $key => $fields) {
                [$identifier, $index] = array_pad(explode('#', (string)$key, 2), 2, '0');
                $finisherUid = $finisherRows[$identifier][(int)$index] ?? null;
                if ($finisherUid === null) {
                    $missing[] = 'finisher:' . $key;
                    continue;
                }
                $this->writer->translate(FinisherMapper::TABLE, $finisherUid, $languageUid, $fields);
            }
        }

        $this->cache->flushForm($formUid);
        return $missing;
    }
}
