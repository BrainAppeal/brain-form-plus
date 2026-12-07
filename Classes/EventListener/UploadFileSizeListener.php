<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\EventListener;

use BrainAppeal\FormPlus\Service\ExtensionSettings;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Domain\Model\FormElements\FileUpload;
use TYPO3\CMS\Form\Event\AfterFormIsBuiltEvent;
use TYPO3\CMS\Form\Mvc\Validation\FileSizeValidator;

/**
 * Extension setting "uploadMaxFileSize": upload elements without a file size validator of
 * their own get one with this maximum (powermail: plugin.tx_powermail.settings.misc.uploadSize).
 */
final readonly class UploadFileSizeListener
{
    public function __construct(
        private ExtensionSettings $settings,
    ) {}

    #[AsEventListener('brain-form-plus/upload-file-size')]
    public function __invoke(AfterFormIsBuiltEvent $event): void
    {
        $maximum = $this->settings->getUploadMaxFileSize();
        if ($maximum === '') {
            return;
        }
        foreach ($event->form->getRenderablesRecursively() as $element) {
            if (!$element instanceof FileUpload) {
                continue;
            }
            foreach ($element->getValidators() as $validator) {
                if ($validator instanceof FileSizeValidator) {
                    continue 2;
                }
            }
            $element->createValidator('FileSize', ['minimum' => '0B', 'maximum' => $maximum]);
        }
    }
}
