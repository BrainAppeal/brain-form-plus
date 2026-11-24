<?php

use BrainAppeal\FormStorage\Controller\TranslateController;

return [
    'form_storage_translate' => [
        'path' => '/form-storage/translate',
        'target' => TranslateController::class . '::handleRequest',
    ],
];
