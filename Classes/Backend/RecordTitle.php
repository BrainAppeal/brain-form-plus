<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Backend;

use BrainAppeal\FormPlus\Mapping\ElementMapper;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * TCA label_userFunc for option and message records: prefixes the title with the label of the
 * form element they belong to, so that the records are recognisable when several of them are
 * edited in one FormEngine document (translation view).
 */
final class RecordTitle
{
    /**
     * @param array{table: string, row: array<string, mixed>, title: string|null, options?: array<string, mixed>} $parameters
     */
    public function optionTitle(array &$parameters): void
    {
        $row = $parameters['row'];
        $label = trim((string)($row['label'] ?? ''));
        $value = trim((string)($row['value'] ?? ''));
        $title = $label !== '' ? $label : $value;
        if ($label !== '' && $value !== '' && $label !== $value) {
            $title .= ' [' . $value . ']';
        }
        $parameters['title'] = $this->prefixWithElement($row, $title);
    }

    /**
     * @param array{table: string, row: array<string, mixed>, title: string|null, options?: array<string, mixed>} $parameters
     */
    public function messageTitle(array &$parameters): void
    {
        $row = $parameters['row'];
        $title = trim((string)($row['message'] ?? ''));
        $code = (int)($row['code'] ?? 0);
        if ($code > 0) {
            $title = ($title !== '' ? $title . ' ' : '') . '[' . $code . ']';
        }
        $parameters['title'] = $this->prefixWithElement($row, $title);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function prefixWithElement(array $row, string $title): string
    {
        $elementUid = $row['element'] ?? 0;
        if (is_array($elementUid)) {
            $elementUid = reset($elementUid);
        }
        $elementUid = (int)$elementUid;
        if ($elementUid <= 0) {
            return $title;
        }
        $element = BackendUtility::getRecord(ElementMapper::TABLE, $elementUid, 'label,identifier');
        if ($element === null) {
            return $title;
        }
        $elementTitle = trim((string)($element['label'] ?? ''));
        if ($elementTitle === '') {
            $elementTitle = (string)($element['identifier'] ?? '');
        }
        return $elementTitle !== '' ? $elementTitle . ' › ' . $title : $title;
    }
}
