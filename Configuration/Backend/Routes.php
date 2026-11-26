<?php

use BrainAppeal\FormPlus\Controller\TranslateController;

return [
    'form_plus_translate' => [
        'path' => '/form-plus/translate',
        'target' => TranslateController::class . '::indexAction',
    ],
];
