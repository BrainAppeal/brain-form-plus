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
 * Composes the HTML "autocomplete" attribute from the four parts stored in tx_formplus_element
 * (token, section, type, purpose; the same split powermail uses) and parses it back.
 *
 * Rules follow https://html.spec.whatwg.org/multipage/form-control-infrastructure.html#autofill:
 * "[section-*] [shipping|billing] [home|work|mobile|fax|pager] token"
 */
final class AutocompleteAttribute
{
    public const SECTION_PREFIX = 'section-';
    public const TYPES = ['billing', 'shipping'];
    public const PURPOSES = ['home', 'work', 'mobile', 'fax', 'pager'];

    /** Tokens that stand alone ("on"/"off"); no section, type or purpose allowed */
    public const STANDALONE_TOKENS = ['on', 'off'];

    /** Tokens accepting a purpose (home, work, ...) */
    public const TOKENS_WITH_PURPOSE = ['email', 'impp', 'tel'];

    /** Tokens that do not accept a section prefix */
    public const TOKENS_WITHOUT_SECTION = [
        'nickname', 'sex', 'impp', 'url', 'organization-title',
        'username', 'new-password', 'current-password', 'one-time-code',
        'bday', 'bday-day', 'bday-month', 'bday-year', 'language', 'photo',
    ];

    /** Tokens that do not accept a billing/shipping type */
    public const TOKENS_WITHOUT_TYPE = [
        'nickname', 'sex', 'impp', 'url', 'organization-title',
        'tel-country-code', 'tel-area-code', 'tel-national', 'tel-local',
        'tel-local-prefix', 'tel-local-suffix', 'tel-extension',
        'username', 'new-password', 'current-password', 'one-time-code',
        'bday', 'bday-day', 'bday-month', 'bday-year', 'language', 'photo',
    ];

    /** Autofill field tokens, grouped (group => tokens) */
    public const TOKEN_GROUPS = [
        'general' => ['on', 'off'],
        'name' => ['name', 'honorific-prefix', 'given-name', 'additional-name', 'family-name', 'honorific-suffix', 'nickname', 'sex'],
        'contact' => ['email', 'impp', 'url', 'organization-title', 'organization', 'street-address', 'country', 'country-name', 'postal-code'],
        'address' => ['address-line1', 'address-line2', 'address-line3', 'address-level1', 'address-level2', 'address-level3', 'address-level4'],
        'tel' => ['tel', 'tel-country-code', 'tel-area-code', 'tel-national', 'tel-local', 'tel-local-prefix', 'tel-local-suffix', 'tel-extension'],
        'user' => ['username', 'new-password', 'current-password', 'one-time-code'],
        'bday' => ['bday', 'bday-day', 'bday-month', 'bday-year'],
        'cc' => ['cc-name', 'cc-given-name', 'cc-additional-name', 'cc-family-name', 'cc-number', 'cc-exp', 'cc-exp-month', 'cc-exp-year', 'cc-csc', 'cc-type', 'transaction-currency', 'transaction-amount'],
        'other' => ['language', 'photo'],
    ];

    /**
     * Builds the attribute value; parts not allowed for the token are dropped (as powermail does).
     * Returns an empty string when no token is set.
     */
    public static function compose(string $token, string $section = '', string $type = '', string $purpose = ''): string
    {
        $token = trim($token);
        if ($token === '') {
            return '';
        }
        if (in_array($token, self::STANDALONE_TOKENS, true)) {
            return $token;
        }
        $parts = [];
        $section = trim($section);
        if ($section !== '' && !in_array($token, self::TOKENS_WITHOUT_SECTION, true)) {
            $parts[] = self::SECTION_PREFIX . $section;
        }
        if (in_array($type, self::TYPES, true) && !in_array($token, self::TOKENS_WITHOUT_TYPE, true)) {
            $parts[] = $type;
        }
        if (in_array($purpose, self::PURPOSES, true) && in_array($token, self::TOKENS_WITH_PURPOSE, true)) {
            $parts[] = $purpose;
        }
        $parts[] = $token;
        return implode(' ', $parts);
    }

    /**
     * Splits an attribute value into its parts. Returns null when the value is not in the
     * canonical form produced by compose() (so that the caller can keep it verbatim).
     *
     * @return array{token: string, section: string, type: string, purpose: string}|null
     */
    public static function parse(string $value): ?array
    {
        $parts = ['token' => '', 'section' => '', 'type' => '', 'purpose' => ''];
        $words = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            if ($parts['section'] === '' && str_starts_with($word, self::SECTION_PREFIX) && strlen($word) > strlen(self::SECTION_PREFIX)) {
                $parts['section'] = substr($word, strlen(self::SECTION_PREFIX));
            } elseif ($parts['type'] === '' && in_array($word, self::TYPES, true)) {
                $parts['type'] = $word;
            } elseif ($parts['purpose'] === '' && in_array($word, self::PURPOSES, true)) {
                $parts['purpose'] = $word;
            } elseif ($parts['token'] === '') {
                $parts['token'] = $word;
            } else {
                return null;
            }
        }
        if ($parts['token'] === '' || self::compose(...$parts) !== $value) {
            return null;
        }
        return $parts;
    }
}
