<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Service;

use BrainAppeal\FormPlus\Repository\StructureRepository;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

final readonly class StorageSettings
{
    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
        private StructureRepository $repository,
    ) {}

    /**
     * Configured page uid for the structured rows of new forms (0 = root level).
     */
    public function getStoragePid(): int
    {
        return max(0, (int)$this->get('storagePid', 0));
    }

    /**
     * Whether the rows of a migrated powermail form are stored on the page of the powermail form.
     */
    public function migrateToPowermailPage(): bool
    {
        return (bool)$this->get('migrateToPowermailPage', 1);
    }

    /**
     * Page uid to use when writing the structure of a form: an explicitly requested page wins,
     * otherwise rows stay on the page the form already uses, new forms use the configured page.
     */
    public function resolveStoragePid(int $formUid, ?int $requestedPid = null): int
    {
        if ($requestedPid !== null && $requestedPid > 0) {
            return $requestedPid;
        }
        return $this->repository->findStoragePid($formUid) ?? $this->getStoragePid();
    }

    private function get(string $key, int $default): int|string
    {
        try {
            $value = $this->extensionConfiguration->get('brain_form_plus', $key);
        } catch (\Throwable) {
            return $default;
        }
        return is_scalar($value) ? (string)$value : $default;
    }
}
