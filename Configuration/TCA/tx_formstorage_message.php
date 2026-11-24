<?php

$ll = 'LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:';

return [
    'ctrl' => [
        'title' => $ll . 'message',
        'label' => 'message',
        'label_alt' => 'code',
        'label_alt_force' => true,
        'label_userFunc' => \BrainAppeal\FormStorage\Backend\RecordTitle::class . '->messageTitle',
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
        'searchFields' => 'message',
        'typeicon_classes' => ['default' => 'form-validator'],
    ],
    'types' => [
        '0' => [
            'showitem' => 'message, code, element, sorting, --div--;core.form.tabs:language, sys_language_uid, l10n_parent, l10n_source, l10n_diffsource',
        ],
    ],
    'columns' => [
        'element' => [
            'label' => $ll . 'message.element',
            'l10n_mode' => 'exclude',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'tx_formstorage_element',
                'items' => [['label' => '', 'value' => 0]],
                'default' => 0,
                'readOnly' => true,
            ],
        ],
        'sorting' => [
            'label' => 'Sorting',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'number', 'readOnly' => true, 'default' => 0],
        ],
        'code' => [
            'label' => $ll . 'message.code',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'number', 'readOnly' => true, 'default' => 0],
        ],
        'message' => [
            'label' => $ll . 'message.message',
            'config' => [
                'type' => 'text',
                'rows' => 2,
                'behaviour' => ['allowLanguageSynchronization' => true],
            ],
        ],
    ],
];
