<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\ConditionalMandatory;

/**
 * One "conditional mandatory fields" rule: the value of a choice element (checkbox, radio,
 * select) decides which of the affected mandatory elements stay mandatory.
 *
 * Configuration (rendering option "conditionalMandatoryFields" of the form, usually set for all
 * forms in the prototype), the same structure as
 * plugin.tx_powermail.settings.setup.conditionalMandatoryFields of EXT:brain_powermail:
 *
 *   myKey:
 *     field: type-of-locality              # identifier of the choice element ("marker" is accepted too)
 *     affectedFields: [address, zip, city] # mandatory elements that can become optional
 *     map:
 *       local: [address, zip]              # value "local": address and zip stay mandatory
 *       online: []                         # value "online": nothing is mandatory
 *       __default: [address, zip, city]    # all other values
 *
 * Lists may be written as arrays or comma separated strings. Without a value (unchecked
 * checkbox, nothing selected) the entry "0" is used, then "__default". The JavaScript
 * (Resources/Public/JavaScript/frontend/conditional-mandatory.js) implements the same rules.
 */
final readonly class ConditionalMandatoryRule
{
    public const DEFAULT_KEY = '__default';
    public const EMPTY_KEY = '0';

    /**
     * @param list<string> $affectedFields
     * @param array<string, list<string>> $map
     */
    public function __construct(
        public string $field,
        public array $affectedFields,
        public array $map,
    ) {}

    /**
     * @param array<mixed> $configuration
     */
    public static function fromArray(array $configuration): ?self
    {
        $field = trim((string)($configuration['field'] ?? $configuration['marker'] ?? ''));
        $affectedFields = self::toList($configuration['affectedFields'] ?? []);
        if ($field === '' || $affectedFields === []) {
            return null;
        }
        $map = [];
        foreach ((array)($configuration['map'] ?? []) as $value => $fields) {
            $map[(string)$value] = self::toList($fields);
        }
        return new self($field, $affectedFields, $map);
    }

    /**
     * @param mixed $configuration value of the rendering option "conditionalMandatoryFields"
     * @return list<self>
     */
    public static function listFromConfiguration(mixed $configuration): array
    {
        $rules = [];
        foreach (is_array($configuration) ? $configuration : [] as $ruleConfiguration) {
            $rule = is_array($ruleConfiguration) ? self::fromArray($ruleConfiguration) : null;
            if ($rule !== null) {
                $rules[] = $rule;
            }
        }
        return $rules;
    }

    /**
     * Affected fields that stay mandatory for the submitted value of the choice element.
     *
     * @param mixed $value string, array of strings (multi checkbox, multi select) or null
     * @return list<string>
     */
    public function mandatoryFields(mixed $value): array
    {
        $values = [];
        foreach (is_array($value) ? $value : [$value] as $singleValue) {
            if (is_scalar($singleValue) && (string)$singleValue !== '') {
                $values[] = (string)$singleValue;
            }
        }
        if ($values === []) {
            $values = [self::EMPTY_KEY];
        }
        $mandatory = [];
        foreach ($values as $singleValue) {
            foreach ($this->map[$singleValue] ?? $this->map[self::DEFAULT_KEY] ?? [] as $field) {
                $mandatory[$field] = true;
            }
        }
        return array_values(array_filter(
            $this->affectedFields,
            static fn(string $field): bool => isset($mandatory[$field]),
        ));
    }

    /**
     * Affected fields that are not mandatory for the submitted value of the choice element.
     *
     * @return list<string>
     */
    public function optionalFields(mixed $value): array
    {
        return array_values(array_diff($this->affectedFields, $this->mandatoryFields($value)));
    }

    /**
     * @return array{field: string, affectedFields: list<string>, map: array<string, list<string>>}
     */
    public function toArray(): array
    {
        return ['field' => $this->field, 'affectedFields' => $this->affectedFields, 'map' => $this->map];
    }

    /**
     * @return list<string>
     */
    private static function toList(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string)$value);
        $list = [];
        foreach ($items as $item) {
            $item = is_scalar($item) ? trim((string)$item) : '';
            if ($item !== '') {
                $list[] = $item;
            }
        }
        return $list;
    }
}
