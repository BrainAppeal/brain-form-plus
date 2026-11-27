<?php

$ll = 'LLL:EXT:brain_form_plus/Resources/Private/Language/locallang_db.xlf:';

/**
 * Double opt-in submissions (finisher "DoubleOptIn"): written by the frontend only, shown read
 * only to administrators as proof of the confirmation. Records are removed by the command
 * form-plus:optin-cleanup.
 */
return [
    'ctrl' => [
        'title' => $ll . 'optin',
        'label' => 'email',
        'label_alt' => 'form_identifier',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'default_sortby' => 'crdate DESC',
        'adminOnly' => true,
        'readOnly' => true,
        'rootLevel' => -1,
        'security' => ['ignoreRootLevelRestriction' => true],
        'versioningWS' => false,
        'typeicon_classes' => ['default' => 'form-finisher'],
        'searchFields' => 'email,form_identifier',
    ],
    'types' => [
        '0' => [
            'showitem' => 'email, form_identifier, form_persistence_identifier, crdate, valid_until, confirmed, form_values',
        ],
    ],
    'columns' => [
        'crdate' => [
            'label' => $ll . 'optin.crdate',
            'config' => ['type' => 'datetime', 'readOnly' => true],
        ],
        'email' => [
            'label' => $ll . 'optin.email',
            'config' => ['type' => 'input', 'readOnly' => true],
        ],
        'form_identifier' => [
            'label' => $ll . 'optin.form_identifier',
            'config' => ['type' => 'input', 'readOnly' => true],
        ],
        'form_persistence_identifier' => [
            'label' => $ll . 'optin.form_persistence_identifier',
            'config' => ['type' => 'input', 'readOnly' => true],
        ],
        'token_hash' => [
            'label' => 'Token (SHA-256)',
            'config' => ['type' => 'passthrough'],
        ],
        'valid_until' => [
            'label' => $ll . 'optin.valid_until',
            'config' => ['type' => 'datetime', 'readOnly' => true],
        ],
        'confirmed' => [
            'label' => $ll . 'optin.confirmed',
            'config' => ['type' => 'datetime', 'readOnly' => true],
        ],
        'form_values' => [
            'label' => $ll . 'optin.form_values',
            'config' => ['type' => 'text', 'rows' => 8, 'readOnly' => true],
        ],
    ],
];
