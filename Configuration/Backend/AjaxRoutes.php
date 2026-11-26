<?php

use BrainAppeal\FormPlus\Controller\TranslateController;

return [
    'form_plus_translate_save' => [
        'path' => '/form-plus/translate/save',
        'methods' => ['POST'],
        'target' => TranslateController::class . '::saveAction',
    ],
];
