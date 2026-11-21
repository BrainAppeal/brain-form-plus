<?php

$EM_CONF['brain_form_storage'] = [
    'title' => 'Brain Appeal structured form storage',
    'description' => 'Structured database storage for EXT:form definitions with record based translations',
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
        'psr-4' => ['BrainAppeal\\FormStorage\\' => 'Classes'],
    ],
];
