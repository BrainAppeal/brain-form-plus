<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Tca;

use BrainAppeal\FormStorage\Mapping\AutocompleteAttribute;

/**
 * Select items of tx_formstorage_element.autocomplete_token: all autofill field tokens grouped
 * as in powermail; the form root (type Form) only accepts "on"/"off".
 */
final class AutocompleteTokenItems
{
    private const LL = 'LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:autocomplete.token.';

    /**
     * @param array{items: list<array{label: string, value: string|int, icon?: string, group?: string}>, row: array<string, mixed>} $parameters
     */
    public function items(array &$parameters): void
    {
        $type = (string)($parameters['row']['type'] ?? '');
        $rootOnly = $type === 'Form';
        foreach (AutocompleteAttribute::TOKEN_GROUPS as $group => $tokens) {
            if ($rootOnly && $group !== 'general') {
                continue;
            }
            foreach ($tokens as $token) {
                $parameters['items'][] = ['label' => self::LL . $token, 'value' => $token, 'icon' => '', 'group' => $group];
            }
        }
    }
}
