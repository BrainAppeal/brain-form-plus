<?php

$EM_CONF['brain_form_plus'] = [
    'title' => 'Form Plus: translations and element settings for EXT:form',
    'description' => 'Editorial translations of EXT:form forms (translation editor in the form module) and powermail-like element settings: mandatory, CSS classes, autocomplete. Forms are stored as translatable records.',
    'category' => 'misc',
    'version' => '1.0.0',
    'state' => 'beta',
    'clearcacheonload' => true,
    'author' => 'Brain Appeal',
    'author_email' => 'dev-admin@brain-appeal.com',
    'author_company' => 'Brain Appeal GmbH',
    'constraints' => [
        'depends' => [
            'typo3' => '14.3.0-14.3.99',
            'form' => '14.3.0-14.3.99',
        ],
        'conflicts' => [
        ],
        'suggests' => [
            'brain_powermail2form' => '',
        ],
    ],
    'autoload' => [
        'psr-4' => ['BrainAppeal\\FormPlus\\' => 'Classes'],
    ],
];
