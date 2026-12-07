<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Service;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Extension configuration that is not related to the storage of forms (see ext_conf_template.txt).
 */
final readonly class ExtensionSettings
{
    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
    ) {}

    /**
     * Sender address for all mails; empty string = the forms decide (also for invalid addresses).
     */
    public function getMailSenderAddress(): string
    {
        $address = $this->get('mailSenderAddress');
        return GeneralUtility::validEmail($address) ? $address : '';
    }

    public function getMailSenderName(): string
    {
        return $this->get('mailSenderName');
    }

    /**
     * Maximum size of uploaded files in the notation of the FileSize validator ("20M");
     * empty string = no limit (also for values that are no size).
     */
    public function getUploadMaxFileSize(): string
    {
        $size = strtoupper(str_replace(' ', '', $this->get('uploadMaxFileSize')));
        return preg_match('/^[1-9]\d*[BKMG]?$/', $size) === 1 ? $size : '';
    }

    private function get(string $key): string
    {
        try {
            $value = $this->extensionConfiguration->get('brain_form_plus', $key);
        } catch (\Throwable) {
            return '';
        }
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
