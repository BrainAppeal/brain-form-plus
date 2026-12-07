<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Mapping;

/**
 * Maps one finisher definition to a tx_formplus_finisher row and back.
 * The text options (see OPTION_BY_COLUMN) get own (translatable) columns, all other options stay JSON.
 */
final class FinisherMapper
{
    public const TABLE = 'tx_formplus_finisher';

    /** column => finisher option; "pendingMessage" is an option of the DoubleOptIn finisher */
    public const OPTION_BY_COLUMN = ['subject' => 'subject', 'message' => 'message', 'pending_message' => 'pendingMessage'];

    public const TRANSLATABLE_COLUMNS = ['subject', 'message', 'pending_message'];

    /**
     * @param array<string, mixed> $finisher
     * @return array<string, string>
     */
    public function toRow(array $finisher): array
    {
        $options = is_array($finisher['options'] ?? null) ? $finisher['options'] : [];
        $row = [
            'identifier' => (string)($finisher['identifier'] ?? ''),
            'subject' => '',
            'message' => '',
            'pending_message' => '',
            'options' => '{}',
        ];
        foreach (self::OPTION_BY_COLUMN as $column => $option) {
            if (is_string($options[$option] ?? null)) {
                $row[$column] = $options[$option];
                unset($options[$option]);
            }
        }
        $rest = $finisher;
        unset($rest['identifier'], $rest['options']);
        if ($options !== []) {
            $rest['options'] = $options;
        }
        $row['options'] = json_encode($rest === [] ? new \stdClass() : $rest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function toArray(array $row): array
    {
        $rest = [];
        if (trim((string)($row['options'] ?? '')) !== '') {
            try {
                $decoded = json_decode((string)$row['options'], true, 512, JSON_THROW_ON_ERROR);
                $rest = is_array($decoded) ? $decoded : [];
            } catch (\JsonException) {
                $rest = [];
            }
        }
        $options = is_array($rest['options'] ?? null) ? $rest['options'] : [];
        unset($rest['options']);
        foreach (self::OPTION_BY_COLUMN as $column => $option) {
            if ((string)($row[$column] ?? '') !== '') {
                $options[$option] = (string)$row[$column];
            }
        }
        $finisher = ['identifier' => (string)$row['identifier']];
        foreach ($rest as $key => $value) {
            $finisher[$key] = $value;
        }
        $finisher['options'] = $options;
        return $finisher;
    }
}
