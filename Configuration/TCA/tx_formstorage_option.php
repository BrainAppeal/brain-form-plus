<?php

$ll = 'LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:';

return [
    'ctrl' => [
        'title' => $ll . 'option',
        'label' => 'label',
        'label_alt' => 'value',
        'label_alt_force' => true,
        'label_userFunc' => \BrainAppeal\FormStorage\Backend\RecordTitle::class . '->optionTitle',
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
        'searchFields' => 'value,label',
        'typeicon_classes' => ['default' => 'form-single-select'],
    ],
    'types' => [
        '0' => [
            'showitem' => 'label, value, element, sorting, --div--;core.form.tabs:language, sys_language_uid, l10n_parent, l10n_source, l10n_diffsource',
        ],
    ],
    'columns' => [
        'element' => [
            'label' => $ll . 'option.element',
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
        'value' => [
            'label' => $ll . 'option.value',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'text', 'rows' => 1, 'readOnly' => true],
        ],
        'label' => [
            'label' => $ll . 'option.label',
            'config' => [
                'type' => 'text',
                'rows' => 2,
                'behaviour' => ['allowLanguageSynchronization' => true],
            ],
        ],
    ],
];
