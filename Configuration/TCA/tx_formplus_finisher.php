<?php

$ll = 'LLL:EXT:brain_form_plus/Resources/Private/Language/locallang_db.xlf:';

return [
    'ctrl' => [
        'title' => $ll . 'finisher',
        'label' => 'identifier',
        'label_alt' => 'subject',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'default_sortby' => 'sorting',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'transOrigDiffSourceField' => 'l10n_diffsource',
        'translationSource' => 'l10n_source',
        'rootLevel' => -1,
        'security' => ['ignoreRootLevelRestriction' => true],
        'versioningWS' => false,
        'typeicon_classes' => ['default' => 'form-finisher'],
    ],
    'types' => [
        '0' => [
            'showitem' => 'identifier, subject, message, pending_message, form_definition, sorting, options, --div--;core.form.tabs:language, sys_language_uid, l10n_parent, l10n_source, l10n_diffsource',
        ],
    ],
    'columns' => [
        'form_definition' => [
            'label' => $ll . 'finisher.form_definition',
            'l10n_mode' => 'exclude',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'form_definition',
                'items' => [['label' => '', 'value' => 0]],
                'default' => 0,
                'readOnly' => true,
            ],
        ],
        'sorting' => [
            'label' => $ll . 'sorting',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'number', 'readOnly' => true, 'default' => 0],
        ],
        'identifier' => [
            'label' => $ll . 'finisher.identifier',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'input', 'size' => 30, 'readOnly' => true],
        ],
        'subject' => [
            'label' => $ll . 'finisher.subject',
            'config' => [
                'type' => 'input',
                'size' => 50,
                'behaviour' => ['allowLanguageSynchronization' => true],
            ],
        ],
        'message' => [
            'label' => $ll . 'finisher.message',
            'config' => [
                'type' => 'text',
                'rows' => 8,
                'enableRichtext' => true,
                'behaviour' => ['allowLanguageSynchronization' => true],
            ],
        ],
        'pending_message' => [
            'label' => $ll . 'finisher.pending_message',
            'config' => [
                'type' => 'text',
                'rows' => 5,
                'enableRichtext' => true,
                'behaviour' => ['allowLanguageSynchronization' => true],
            ],
        ],
        'options' => [
            'label' => $ll . 'finisher.options',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'json', 'readOnly' => true, 'searchable' => false],
        ],
    ],
];
