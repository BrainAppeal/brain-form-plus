<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Service;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

final readonly class StorageSettings
{
    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
    ) {}

    /**
     * Page uid where element/option/message/finisher records are stored (0 = root level).
     */
    public function getStoragePid(): int
    {
        try {
            return max(0, (int)$this->extensionConfiguration->get('brain_form_storage', 'storagePid'));
        } catch (\Throwable) {
            return 0;
        }
    }
}
