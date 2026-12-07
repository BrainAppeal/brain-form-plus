<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Storage;

use BrainAppeal\FormPlus\Service\FormStructureCache;
use BrainAppeal\FormPlus\Service\LanguageResolver;
use BrainAppeal\FormPlus\Service\StorageSettings;
use BrainAppeal\FormPlus\Service\StructureReader;
use BrainAppeal\FormPlus\Service\StructureWriter;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Form\Domain\DTO\FormData;
use TYPO3\CMS\Form\Domain\DTO\SearchCriteria;
use TYPO3\CMS\Form\Domain\DTO\StorageContext;
use TYPO3\CMS\Form\Domain\ValueObject\FormIdentifier;
use TYPO3\CMS\Form\Mvc\Persistence\Exception\PersistenceManagerException;
use TYPO3\CMS\Form\Storage\StorageAdapterInterface;

/**
 * Decorates the EXT:form DatabaseStorageAdapter: the form_definition record stays the head
 * record (identifier, label, permissions, references, form manager listing), while elements,
 * options, validation messages and finishers are stored as structured, translatable records.
 * form_definition.configuration keeps a complete copy of the default language definition
 * (written here and by the DataHandler hook), so the core storage alone can still render the forms.
 *
 * Forms that still carry their complete definition in form_definition.configuration (legacy
 * JSON storage) are read from there until they are saved or converted (form-plus:convert).
 */
final readonly class StructuredDatabaseStorageAdapter implements StorageAdapterInterface
{
    public function __construct(
        private StorageAdapterInterface $inner,
        private StructureReader $reader,
        private StructureWriter $writer,
        private LanguageResolver $languageResolver,
        private FormStructureCache $cache,
        private StorageSettings $settings,
    ) {}

    public function getTypeIdentifier(): string
    {
        return $this->inner->getTypeIdentifier();
    }

    public function supports(string $identifier): bool
    {
        return $this->inner->supports($identifier);
    }

    public function getPriority(): int
    {
        return $this->inner->getPriority();
    }

    public function getLabel(): string
    {
        return $this->inner->getLabel();
    }

    public function getDescription(): string
    {
        // EXT:form resolves adapter labels only against its own translation files, so the text is translated here
        $languageService = $GLOBALS['LANG'] ?? null;
        $description = $languageService instanceof LanguageService
            ? $languageService->sL('LLL:EXT:brain_form_plus/Resources/Private/Language/locallang_db.xlf:storage.description')
            : '';
        return $description !== '' ? $description : 'Structured database storage (element records with translations)';
    }

    public function getIconIdentifier(): string
    {
        return $this->inner->getIconIdentifier();
    }

    public function getUniquePersistenceIdentifier(string $formIdentifier, string $storageLocation): string
    {
        return $this->inner->getUniquePersistenceIdentifier($formIdentifier, $storageLocation);
    }

    public function read(FormIdentifier $identifier, ?ServerRequestInterface $request = null): FormData
    {
        // Permission checks and the head record are handled by the core adapter
        $head = $this->inner->read($identifier, $request);
        $formUid = $this->extractUid($identifier);
        $languageChain = $this->languageResolver->resolveChain($request);

        $definition = $this->cache->get($formUid, $languageChain);
        if ($definition === null) {
            $definition = $this->reader->build($formUid, $languageChain);
            if ($definition === null) {
                // Legacy: complete definition still lives in the JSON column
                return $head;
            }
            $this->cache->set($formUid, $languageChain, $definition);
        }
        $definition['identifier'] = $head->identifier;
        $definition['prototypeName'] = $definition['prototypeName'] ?? $head->prototypeName;

        return FormData::fromArray($definition);
    }

    public function write(FormIdentifier $identifier, FormData $data, ?StorageContext $context = null): FormIdentifier
    {
        // the complete definition goes into the JSON column as well (copy, the structured rows are the source)
        $saved = $this->inner->write($identifier, $data, $context);
        $formUid = $this->extractUid($saved);

        try {
            $this->writer->write($formUid, $data->toArray(), $this->settings->resolveStoragePid($formUid, $context?->pid));
        } catch (\Throwable $exception) {
            throw new PersistenceManagerException(
                sprintf('The structure of form "%s" could not be saved: %s', $data->identifier, $exception->getMessage()),
                1764100003,
                $exception
            );
        }
        $this->cache->flushForm($formUid);

        return $saved;
    }

    public function delete(FormIdentifier $identifier): void
    {
        $formUid = $this->extractUid($identifier);
        // The DataHandler hook removes the structured rows when the head record is deleted
        $this->inner->delete($identifier);
        $this->cache->flushForm($formUid);
    }

    public function exists(FormIdentifier $identifier): bool
    {
        return $this->inner->exists($identifier);
    }

    public function existsByFormIdentifier(string $formIdentifier): bool
    {
        return $this->inner->existsByFormIdentifier($formIdentifier);
    }

    public function findAll(SearchCriteria $criteria): array
    {
        return $this->inner->findAll($criteria);
    }

    /**
     * @return array<string, mixed>
     */
    public function getFormManagerOptions(): array
    {
        return $this->inner->getFormManagerOptions();
    }

    public function isAccessible(): bool
    {
        return $this->inner->isAccessible();
    }

    public function isAllowedStorageLocation(string $storageLocation): bool
    {
        return $this->inner->isAllowedStorageLocation($storageLocation);
    }

    public function isAllowedPersistenceIdentifier(string $persistenceIdentifier): bool
    {
        return $this->inner->isAllowedPersistenceIdentifier($persistenceIdentifier);
    }

    private function extractUid(FormIdentifier $identifier): int
    {
        if (!MathUtility::canBeInterpretedAsInteger($identifier->identifier)) {
            throw new PersistenceManagerException(
                sprintf('Invalid database identifier "%s". Expected numeric UID.', $identifier->identifier),
                1764100004
            );
        }
        return (int)$identifier->identifier;
    }
}
