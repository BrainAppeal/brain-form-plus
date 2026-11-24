<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Mapping;

/**
 * Maps one EXT:form element array (as used in form definitions) to a tx_formstorage_element
 * row plus option and message rows, and back. Everything that has no dedicated column is kept
 * in the "configuration" JSON column so that the round trip is lossless.
 */
final class ElementMapper
{
    public const TABLE = 'tx_formstorage_element';
    public const TABLE_OPTION = 'tx_formstorage_option';
    public const TABLE_MESSAGE = 'tx_formstorage_message';

    /** Columns that may be translated (overlaid in the frontend when not empty) */
    public const TRANSLATABLE_COLUMNS = [
        'label',
        'group_label',
        'default_value',
        'placeholder',
        'element_description',
        'text',
        'submit_button_label',
        'next_button_label',
        'previous_button_label',
    ];

    /** Element types that always carry a "renderables" key (even when empty) */
    private const COMPOSITE_TYPES = ['Form', 'Page', 'Fieldset', 'GridRow', 'GridColumn'];

    /**
     * @param array<string, mixed> $element
     * @return array{row: array<string, string>, options: list<array{value: string, label: string}>, messages: list<array{code: int, message: string}>, children: list<array<string, mixed>>}
     */
    public function toRow(array $element): array
    {
        $row = [
            'identifier' => (string)($element['identifier'] ?? ''),
            'type' => (string)($element['type'] ?? ''),
            'label' => '',
            'group_label' => '',
            'default_value' => '',
            'placeholder' => '',
            'element_description' => '',
            'text' => '',
            'submit_button_label' => '',
            'next_button_label' => '',
            'previous_button_label' => '',
            'validators' => '[]',
            'variants' => '[]',
            'configuration' => '{}',
        ];
        $children = is_array($element['renderables'] ?? null) ? array_values($element['renderables']) : [];

        $rest = $element;
        unset($rest['identifier'], $rest['type'], $rest['renderables']);

        if (is_string($rest['label'] ?? null)) {
            $row['label'] = $rest['label'];
            unset($rest['label']);
        }
        if (is_string($rest['defaultValue'] ?? null)) {
            $row['default_value'] = $rest['defaultValue'];
            unset($rest['defaultValue']);
        }

        $properties = is_array($rest['properties'] ?? null) ? $rest['properties'] : [];
        unset($rest['properties']);
        if (is_string($properties['fluidAdditionalAttributes']['placeholder'] ?? null)) {
            $row['placeholder'] = $properties['fluidAdditionalAttributes']['placeholder'];
            unset($properties['fluidAdditionalAttributes']['placeholder']);
            if ($properties['fluidAdditionalAttributes'] === []) {
                unset($properties['fluidAdditionalAttributes']);
            }
        }
        if (is_string($properties['elementDescription'] ?? null)) {
            $row['element_description'] = $properties['elementDescription'];
            unset($properties['elementDescription']);
        }
        if (is_string($properties['text'] ?? null)) {
            $row['text'] = $properties['text'];
            unset($properties['text']);
        }
        // group label of single checkboxes (title above the box, see sitepackage Checkbox partial)
        if (is_string($properties['groupLabel'] ?? null)) {
            $row['group_label'] = $properties['groupLabel'];
            unset($properties['groupLabel']);
        }
        $options = [];
        if (is_array($properties['options'] ?? null)) {
            foreach ($properties['options'] as $value => $label) {
                $options[] = ['value' => (string)$value, 'label' => is_scalar($label) ? (string)$label : ''];
            }
            unset($properties['options']);
        }
        $messages = [];
        if (is_array($properties['validationErrorMessages'] ?? null)) {
            foreach ($properties['validationErrorMessages'] as $message) {
                if (!is_array($message)) {
                    continue;
                }
                $messages[] = ['code' => (int)($message['code'] ?? 0), 'message' => (string)($message['message'] ?? '')];
            }
            unset($properties['validationErrorMessages']);
        }
        if ($properties !== []) {
            $rest['properties'] = $properties;
        }

        $renderingOptions = is_array($rest['renderingOptions'] ?? null) ? $rest['renderingOptions'] : [];
        unset($rest['renderingOptions']);
        foreach (['submitButtonLabel' => 'submit_button_label', 'nextButtonLabel' => 'next_button_label', 'previousButtonLabel' => 'previous_button_label'] as $key => $column) {
            if (is_string($renderingOptions[$key] ?? null)) {
                $row[$column] = $renderingOptions[$key];
                unset($renderingOptions[$key]);
            }
        }
        if ($renderingOptions !== []) {
            $rest['renderingOptions'] = $renderingOptions;
        }

        if (is_array($rest['validators'] ?? null)) {
            $row['validators'] = $this->encode(array_values($rest['validators']));
            unset($rest['validators']);
        }
        if (is_array($rest['variants'] ?? null)) {
            $row['variants'] = $this->encode(array_values($rest['variants']));
            unset($rest['variants']);
        }
        $row['configuration'] = $this->encode($rest === [] ? new \stdClass() : $rest);

        return ['row' => $row, 'options' => $options, 'messages' => $messages, 'children' => $children];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array{value: string, label: string}> $options
     * @param list<array{code: int, message: string}> $messages
     * @param list<array<string, mixed>> $children
     * @return array<string, mixed>
     */
    public function toArray(array $row, array $options, array $messages, array $children): array
    {
        $type = (string)$row['type'];
        $element = ['identifier' => (string)$row['identifier'], 'type' => $type];

        $rest = $this->decode((string)($row['configuration'] ?? ''), []);
        $properties = is_array($rest['properties'] ?? null) ? $rest['properties'] : [];
        $renderingOptions = is_array($rest['renderingOptions'] ?? null) ? $rest['renderingOptions'] : [];
        unset($rest['properties'], $rest['renderingOptions']);

        if ((string)($row['label'] ?? '') !== '') {
            $element['label'] = (string)$row['label'];
        }
        if ((string)($row['default_value'] ?? '') !== '') {
            $element['defaultValue'] = (string)$row['default_value'];
        }
        foreach ($rest as $key => $value) {
            $element[$key] = $value;
        }

        if ((string)($row['placeholder'] ?? '') !== '') {
            $properties['fluidAdditionalAttributes']['placeholder'] = (string)$row['placeholder'];
        }
        if ((string)($row['element_description'] ?? '') !== '') {
            $properties['elementDescription'] = (string)$row['element_description'];
        }
        if ((string)($row['text'] ?? '') !== '') {
            $properties['text'] = (string)$row['text'];
        }
        if ((string)($row['group_label'] ?? '') !== '') {
            $properties['groupLabel'] = (string)$row['group_label'];
        }
        if ($options !== []) {
            $map = [];
            foreach ($options as $option) {
                $map[$option['value']] = $option['label'];
            }
            $properties['options'] = $map;
        }
        if ($messages !== []) {
            $properties['validationErrorMessages'] = array_map(
                static fn(array $message): array => ['code' => $message['code'], 'message' => $message['message']],
                $messages
            );
        }
        if ($properties !== []) {
            $element['properties'] = $properties;
        }

        foreach (['submitButtonLabel' => 'submit_button_label', 'nextButtonLabel' => 'next_button_label', 'previousButtonLabel' => 'previous_button_label'] as $key => $column) {
            if ((string)($row[$column] ?? '') !== '') {
                $renderingOptions[$key] = (string)$row[$column];
            }
        }
        if ($renderingOptions !== []) {
            $element['renderingOptions'] = $renderingOptions;
        }

        $validators = $this->decode((string)($row['validators'] ?? ''), []);
        if ($validators !== []) {
            $element['validators'] = $validators;
        }
        $variants = $this->decode((string)($row['variants'] ?? ''), []);
        if ($variants !== []) {
            $element['variants'] = $variants;
        }
        if ($children !== [] || in_array($type, self::COMPOSITE_TYPES, true)) {
            $element['renderables'] = $children;
        }

        return $element;
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<mixed> $default
     * @return array<mixed>
     */
    private function decode(string $json, array $default): array
    {
        if (trim($json) === '') {
            return $default;
        }
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $default;
        }
        return is_array($decoded) ? $decoded : $default;
    }
}
