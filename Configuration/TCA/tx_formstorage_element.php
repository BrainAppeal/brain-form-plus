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
// element types rendering form controls that may carry an "autocomplete" attribute (same types as the form editor)
$autocompleteTypes = 'Text,Textarea,Email,Telephone,Url,Number,Password,AdvancedPassword,Date,DatePicker,SingleSelect,MultiSelect,CountrySelect,Hidden,Honeypot,Checkbox,MultiCheckbox,RadioButton,FileUpload,ImageUpload';
$autocompleteSelect = static fn(string $label, array $items): array => [
    'label' => $ll . $label,
    'l10n_mode' => 'exclude',
    'config' => [
        'type' => 'select',
        'renderType' => 'selectSingle',
        'items' => $items,
        'default' => '',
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
                --div--;' . $ll . 'element.tab.settings, mandatory, css_class, --palette--;;autocomplete,
                --div--;' . $ll . 'element.tab.technical, form_definition, parent, type, identifier, sorting, configuration, validators, variants,
                --div--;core.form.tabs:language, sys_language_uid, l10n_parent, l10n_source, l10n_diffsource',
        ],
    ],
    'palettes' => [
        'autocomplete' => [
            'label' => $ll . 'element.palette.autocomplete',
            'description' => $ll . 'element.palette.autocomplete.description',
            'showitem' => 'autocomplete_token, autocomplete_purpose, --linebreak--, autocomplete_section, autocomplete_type',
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
        'mandatory' => [
            'label' => $ll . 'element.mandatory',
            'description' => $ll . 'element.mandatory.description',
            'l10n_mode' => 'exclude',
            'displayCond' => 'FIELD:type:!IN:Form,Page,SummaryPage,Fieldset,GridRow,GridColumn,StaticText,ContentElement,Honeypot,Hidden',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
        'css_class' => [
            'label' => $ll . 'element.css_class',
            'description' => $ll . 'element.css_class.description',
            'l10n_mode' => 'exclude',
            'config' => [
                'type' => 'input',
                'size' => 50,
                'max' => 255,
                'eval' => 'trim',
                'searchable' => false,
            ],
        ],
        'autocomplete_token' => [
            'label' => $ll . 'element.autocomplete_token',
            'l10n_mode' => 'exclude',
            'displayCond' => 'FIELD:type:IN:Form,' . $autocompleteTypes,
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [['label' => $ll . 'autocomplete.token.none', 'value' => '']],
                'itemsProcFunc' => \BrainAppeal\FormStorage\Tca\AutocompleteTokenItems::class . '->items',
                'itemGroups' => [
                    'general' => $ll . 'autocomplete.group.general',
                    'name' => $ll . 'autocomplete.group.name',
                    'contact' => $ll . 'autocomplete.group.contact',
                    'address' => $ll . 'autocomplete.group.address',
                    'tel' => $ll . 'autocomplete.group.tel',
                    'user' => $ll . 'autocomplete.group.user',
                    'bday' => $ll . 'autocomplete.group.bday',
                    'cc' => $ll . 'autocomplete.group.cc',
                    'other' => $ll . 'autocomplete.group.other',
                ],
                'default' => '',
            ],
        ],
        'autocomplete_purpose' => $autocompleteSelect('element.autocomplete_purpose', [
            ['label' => '', 'value' => ''],
            ['label' => $ll . 'autocomplete.purpose.home', 'value' => 'home'],
            ['label' => $ll . 'autocomplete.purpose.work', 'value' => 'work'],
            ['label' => $ll . 'autocomplete.purpose.mobile', 'value' => 'mobile'],
            ['label' => $ll . 'autocomplete.purpose.fax', 'value' => 'fax'],
            ['label' => $ll . 'autocomplete.purpose.pager', 'value' => 'pager'],
        ]) + ['displayCond' => [
            'AND' => [
                'FIELD:type:IN:' . $autocompleteTypes,
                'FIELD:autocomplete_token:IN:' . implode(',', \BrainAppeal\FormStorage\Mapping\AutocompleteAttribute::TOKENS_WITH_PURPOSE),
            ],
        ]],
        'autocomplete_section' => [
            'label' => $ll . 'element.autocomplete_section',
            'description' => $ll . 'element.autocomplete_section.description',
            'l10n_mode' => 'exclude',
            'displayCond' => [
                'AND' => [
                    'FIELD:type:IN:' . $autocompleteTypes,
                    'FIELD:autocomplete_token:REQ:true',
                    'FIELD:autocomplete_token:!IN:on,off,' . implode(',', \BrainAppeal\FormStorage\Mapping\AutocompleteAttribute::TOKENS_WITHOUT_SECTION),
                ],
            ],
            'config' => [
                'type' => 'input',
                'size' => 30,
                'max' => 100,
                'eval' => 'trim,alphanum_x',
                'searchable' => false,
            ],
        ],
        'autocomplete_type' => $autocompleteSelect('element.autocomplete_type', [
            ['label' => '', 'value' => ''],
            ['label' => $ll . 'autocomplete.type.billing', 'value' => 'billing'],
            ['label' => $ll . 'autocomplete.type.shipping', 'value' => 'shipping'],
        ]) + ['displayCond' => [
            'AND' => [
                'FIELD:type:IN:' . $autocompleteTypes,
                'FIELD:autocomplete_token:REQ:true',
                'FIELD:autocomplete_token:!IN:on,off,' . implode(',', \BrainAppeal\FormStorage\Mapping\AutocompleteAttribute::TOKENS_WITHOUT_TYPE),
            ],
        ]],
        'configuration' => $json($ll . 'element.configuration'),
        'validators' => $json($ll . 'element.validators'),
        'variants' => $json($ll . 'element.variants'),
    ],
];
