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
 * Maps one EXT:form element array (as used in form definitions) to a tx_formplus_element
 * row plus option and message rows, and back. Everything that has no dedicated column is kept
 * in the "configuration" JSON column so that the round trip is lossless.
 *
 * Dedicated non-text columns (the former powermail field settings):
 * - css_class: additional CSS classes of the element wrapper ("properties.cssClass",
 *   "renderingOptions.cssClass" for the form itself and pages; rendered by the sitepackage templates)
 * - mandatory: NotEmpty validator + "required" attribute (removed from the JSON columns)
 * - autocomplete_*: parts of "fluidAdditionalAttributes.autocomplete" (see AutocompleteAttribute)
 */
final class ElementMapper
{
    public const TABLE = 'tx_formplus_element';
    public const TABLE_OPTION = 'tx_formplus_option';
    public const TABLE_MESSAGE = 'tx_formplus_message';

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

    public const NOT_EMPTY_VALIDATOR = 'NotEmpty';

    /** Element types that always carry a "renderables" key (even when empty) */
    private const COMPOSITE_TYPES = ['Form', 'Page', 'Fieldset', 'GridRow', 'GridColumn'];

    /**
     * Types without "properties": the form root (FormDefinition) and pages (Page/SummaryPage extend
     * AbstractSection, not Section) only know "renderingOptions"; "properties" would be dropped silently.
     */
    private const RENDERING_OPTION_TYPES = ['Form', 'Page', 'SummaryPage'];

    /**
     * @param array<string, mixed> $element
     * @return array{row: array{identifier: string, type: string, label: string, group_label: string, default_value: string, placeholder: string, element_description: string, text: string, submit_button_label: string, next_button_label: string, previous_button_label: string, css_class: string, mandatory: int, autocomplete_token: string, autocomplete_section: string, autocomplete_type: string, autocomplete_purpose: string, validators: string, variants: string, configuration: string}, options: list<array{value: string, label: string}>, messages: list<array{code: int, message: string}>, children: list<array<string, mixed>>}
     */
    public function toRow(array $element): array
    {
        $type = (string)($element['type'] ?? '');
        $row = [
            'identifier' => (string)($element['identifier'] ?? ''),
            'type' => $type,
            'label' => '',
            'group_label' => '',
            'default_value' => '',
            'placeholder' => '',
            'element_description' => '',
            'text' => '',
            'submit_button_label' => '',
            'next_button_label' => '',
            'previous_button_label' => '',
            'css_class' => '',
            'mandatory' => 0,
            'autocomplete_token' => '',
            'autocomplete_section' => '',
            'autocomplete_type' => '',
            'autocomplete_purpose' => '',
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
        $renderingOptions = is_array($rest['renderingOptions'] ?? null) ? $rest['renderingOptions'] : [];
        unset($rest['properties'], $rest['renderingOptions']);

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

        foreach (['submitButtonLabel' => 'submit_button_label', 'nextButtonLabel' => 'next_button_label', 'previousButtonLabel' => 'previous_button_label'] as $key => $column) {
            if (is_string($renderingOptions[$key] ?? null)) {
                $row[$column] = $renderingOptions[$key];
                unset($renderingOptions[$key]);
            }
        }

        // the form root and pages have no "properties"; their attributes live in "renderingOptions"
        $bag = $this->usesRenderingOptions($type) ? $renderingOptions : $properties;
        if (is_string($bag['fluidAdditionalAttributes']['placeholder'] ?? null)) {
            $row['placeholder'] = $bag['fluidAdditionalAttributes']['placeholder'];
            unset($bag['fluidAdditionalAttributes']['placeholder']);
        }
        if (is_string($bag['cssClass'] ?? null)) {
            $row['css_class'] = trim($bag['cssClass']);
            unset($bag['cssClass']);
        }
        if (($bag['fluidAdditionalAttributes']['required'] ?? null) === 'required') {
            $row['mandatory'] = 1;
            unset($bag['fluidAdditionalAttributes']['required']);
        }
        if (is_string($bag['fluidAdditionalAttributes']['autocomplete'] ?? null)) {
            $autocomplete = AutocompleteAttribute::parse($bag['fluidAdditionalAttributes']['autocomplete']);
            if ($autocomplete !== null) {
                $row['autocomplete_token'] = $autocomplete['token'];
                $row['autocomplete_section'] = $autocomplete['section'];
                $row['autocomplete_type'] = $autocomplete['type'];
                $row['autocomplete_purpose'] = $autocomplete['purpose'];
                unset($bag['fluidAdditionalAttributes']['autocomplete']);
            }
        }
        if (($bag['fluidAdditionalAttributes'] ?? null) === []) {
            unset($bag['fluidAdditionalAttributes']);
        }
        if ($this->usesRenderingOptions($type)) {
            $renderingOptions = $bag;
        } else {
            $properties = $bag;
        }

        if ($properties !== []) {
            $rest['properties'] = $properties;
        }
        if ($renderingOptions !== []) {
            $rest['renderingOptions'] = $renderingOptions;
        }

        if (is_array($rest['validators'] ?? null)) {
            $validators = array_values($rest['validators']);
            $withoutNotEmpty = array_values(array_filter(
                $validators,
                static fn(mixed $validator): bool => !(is_array($validator) && ($validator['identifier'] ?? null) === self::NOT_EMPTY_VALIDATOR)
            ));
            if (count($withoutNotEmpty) !== count($validators)) {
                $row['mandatory'] = 1;
            }
            $row['validators'] = $this->encode($withoutNotEmpty);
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

        foreach (['submitButtonLabel' => 'submit_button_label', 'nextButtonLabel' => 'next_button_label', 'previousButtonLabel' => 'previous_button_label'] as $key => $column) {
            if ((string)($row[$column] ?? '') !== '') {
                $renderingOptions[$key] = (string)$row[$column];
            }
        }

        $mandatory = (int)($row['mandatory'] ?? 0) === 1;
        $bag = $this->usesRenderingOptions($type) ? $renderingOptions : $properties;
        if ((string)($row['placeholder'] ?? '') !== '') {
            $bag['fluidAdditionalAttributes']['placeholder'] = (string)$row['placeholder'];
        }
        if ($mandatory) {
            $bag['fluidAdditionalAttributes']['required'] = 'required';
        }
        $autocomplete = AutocompleteAttribute::compose(
            (string)($row['autocomplete_token'] ?? ''),
            (string)($row['autocomplete_section'] ?? ''),
            (string)($row['autocomplete_type'] ?? ''),
            (string)($row['autocomplete_purpose'] ?? '')
        );
        if ($autocomplete !== '') {
            $bag['fluidAdditionalAttributes']['autocomplete'] = $autocomplete;
        }
        if (trim((string)($row['css_class'] ?? '')) !== '') {
            $bag['cssClass'] = trim((string)$row['css_class']);
        }
        if ($this->usesRenderingOptions($type)) {
            $renderingOptions = $bag;
        } else {
            $properties = $bag;
        }

        if ($properties !== []) {
            $element['properties'] = $properties;
        }
        if ($renderingOptions !== []) {
            $element['renderingOptions'] = $renderingOptions;
        }

        $validators = $this->decode((string)($row['validators'] ?? ''), []);
        if ($mandatory) {
            array_unshift($validators, ['identifier' => self::NOT_EMPTY_VALIDATOR]);
        }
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

    /**
     * Form root and pages are no form elements: they have no "properties", their attributes
     * (fluidAdditionalAttributes, cssClass) are rendering options.
     */
    private function usesRenderingOptions(string $type): bool
    {
        return in_array($type, self::RENDERING_OPTION_TYPES, true);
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
