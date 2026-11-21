<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Mapping;

/**
 * Maps one finisher definition to a tx_formstorage_finisher row and back.
 * "subject" and "message" options get own (translatable) columns, all other options stay JSON.
 */
final class FinisherMapper
{
    public const TABLE = 'tx_formstorage_finisher';

    public const TRANSLATABLE_COLUMNS = ['subject', 'message'];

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
            'options' => '{}',
        ];
        foreach (self::TRANSLATABLE_COLUMNS as $column) {
            if (is_string($options[$column] ?? null)) {
                $row[$column] = $options[$column];
                unset($options[$column]);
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
        foreach (self::TRANSLATABLE_COLUMNS as $column) {
            if ((string)($row[$column] ?? '') !== '') {
                $options[$column] = (string)$row[$column];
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
