<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tca;

use BrainAppeal\FormPlus\Mapping\AutocompleteAttribute;

/**
 * Select items of tx_formplus_element.autocomplete_token: all autofill field tokens grouped
 * as in powermail; the form root (type Form) only accepts "on"/"off".
 */
final class AutocompleteTokenItems
{
    private const LL = 'LLL:EXT:brain_form_plus/Resources/Private/Language/locallang_db.xlf:autocomplete.token.';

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
