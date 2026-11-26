<?php

use BrainAppeal\FormStorage\Controller\TranslateController;

return [
    'form_storage_translate_save' => [
        'path' => '/form-storage/translate/save',
        'methods' => ['POST'],
        'target' => TranslateController::class . '::saveAction',
    ],
];
