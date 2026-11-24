<?php

$ll = 'LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:';
$relation = static fn(string $label, string $foreignTable): array => [
    'label' => $label,
    'l10n_mode' => 'exclude',
    'config' => [
        'type' => 'select',
        'renderType' => 'selectSingle',
        'foreign_table' => $foreignTable,
        'items' => [['label' => '', 'value' => 0]],
        'default' => 0,
        'readOnly' => true,
    ],
];
$json = static fn(string $label): array => [
    'label' => $label,
    'l10n_mode' => 'exclude',
    'config' => [
        'type' => 'json',
        'readOnly' => true,
        'searchable' => false,
    ],
];
$translatableInput = static fn(string $label): array => [
    'label' => $label,
    'config' => [
        'type' => 'input',
        'size' => 50,
        'behaviour' => ['allowLanguageSynchronization' => true],
    ],
];
$translatableText = static fn(string $label, int $rows = 3): array => [
    'label' => $label,
    'config' => [
        'type' => 'text',
        'rows' => $rows,
        'behaviour' => ['allowLanguageSynchronization' => true],
    ],
];

return [
    'ctrl' => [
        'title' => $ll . 'element',
        'label' => 'label',
        'label_alt' => 'identifier,type',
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
        'hideTable' => false,
        'typeicon_classes' => ['default' => 'content-form'],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;' . $ll . 'element.tab.translation, label, group_label, placeholder, element_description, default_value, text,
                    submit_button_label, next_button_label, previous_button_label,
                --div--;' . $ll . 'element.tab.technical, form_definition, parent, type, identifier, sorting, configuration, validators, variants,
                --div--;core.form.tabs:language, sys_language_uid, l10n_parent, l10n_source, l10n_diffsource',
        ],
    ],
    'columns' => [
        'form_definition' => $relation($ll . 'element.form_definition', 'form_definition'),
        'parent' => $relation($ll . 'element.parent', 'tx_formstorage_element'),
        'sorting' => [
            'label' => $ll . 'sorting',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'number', 'readOnly' => true, 'default' => 0],
        ],
        'type' => [
            'label' => $ll . 'element.type',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'input', 'size' => 30, 'readOnly' => true, 'searchable' => false],
        ],
        'identifier' => [
            'label' => $ll . 'element.identifier',
            'l10n_mode' => 'exclude',
            'config' => ['type' => 'input', 'size' => 30, 'readOnly' => true],
        ],
        'label' => $translatableText($ll . 'element.label', 2),
        'group_label' => $translatableInput($ll . 'element.group_label') + ['displayCond' => 'FIELD:type:=:Checkbox'],
        'default_value' => $translatableText($ll . 'element.default_value', 2),
        'placeholder' => $translatableInput($ll . 'element.placeholder'),
        'element_description' => $translatableText($ll . 'element.element_description', 2),
        'text' => $translatableText($ll . 'element.text', 8) + ['displayCond' => 'FIELD:type:=:StaticText'],
        'submit_button_label' => $translatableInput($ll . 'element.submit_button_label') + ['displayCond' => 'FIELD:type:=:Form'],
        'next_button_label' => $translatableInput($ll . 'element.next_button_label') + ['displayCond' => 'FIELD:type:IN:Page,SummaryPage'],
        'previous_button_label' => $translatableInput($ll . 'element.previous_button_label') + ['displayCond' => 'FIELD:type:IN:Page,SummaryPage'],
        'configuration' => $json($ll . 'element.configuration'),
        'validators' => $json($ll . 'element.validators'),
        'variants' => $json($ll . 'element.variants'),
    ],
];
