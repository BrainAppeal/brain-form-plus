<?php

declare(strict_types=1);

namespace BrainAppeal\FormPlus\DoubleOptIn;

use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Converts the values of a submitted form to JSON compatible data and back, so a submission
 * can be stored until the double opt-in is confirmed.
 *
 * Scalars and arrays are kept as they are. Uploaded files (already stored in the file storage
 * by EXT:form) are referenced by their combined identifier, dates by their ISO 8601 notation.
 * Other objects cannot be restored and are dropped.
 */
final readonly class FormValueSerializer
{
    private const TYPE_KEY = '__formPlusType';

    public function __construct(
        private ResourceFactory $resourceFactory,
    ) {}

    /**
     * @param array<string, mixed> $formValues
     * @return array<string, mixed>
     */
    public function serialize(array $formValues): array
    {
        $result = [];
        foreach ($formValues as $identifier => $value) {
            $serialized = $this->serializeValue($value);
            if ($serialized !== null) {
                $result[(string)$identifier] = $serialized;
            }
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $serializedValues
     * @return array<string, mixed>
     */
    public function unserialize(array $serializedValues): array
    {
        $result = [];
        foreach ($serializedValues as $identifier => $value) {
            $result[(string)$identifier] = $this->unserializeValue($value);
        }
        return $result;
    }

    private function serializeValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }
        if ($value instanceof ObjectStorage) {
            $files = [];
            foreach ($value as $item) {
                $file = $this->serializeValue($item);
                if (is_array($file) && ($file[self::TYPE_KEY] ?? '') === 'file') {
                    $files[] = $file['identifier'];
                }
            }
            return [self::TYPE_KEY => 'files', 'identifiers' => $files];
        }
        if ($value instanceof FileReference) {
            $value = $value->getOriginalResource();
        }
        if ($value instanceof \TYPO3\CMS\Core\Resource\FileReference) {
            $value = $value->getOriginalFile();
        }
        if ($value instanceof FileInterface) {
            return [self::TYPE_KEY => 'file', 'identifier' => $value->getStorage()->getUid() . ':' . $value->getIdentifier()];
        }
        if ($value instanceof \DateTimeInterface) {
            return [self::TYPE_KEY => 'date', 'value' => $value->format(\DateTimeInterface::ATOM)];
        }
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                $result[$key] = $this->serializeValue($item);
            }
            return $result;
        }
        return null;
    }

    private function unserializeValue(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        switch ($value[self::TYPE_KEY] ?? null) {
            case 'file':
                return $this->getFile((string)($value['identifier'] ?? ''));
            case 'files':
                $storage = new ObjectStorage();
                foreach ((array)($value['identifiers'] ?? []) as $identifier) {
                    $file = $this->getFile((string)$identifier);
                    if ($file !== null) {
                        $storage->attach($file);
                    }
                }
                return $storage;
            case 'date':
                try {
                    return new \DateTime((string)($value['value'] ?? ''));
                } catch (\Exception) {
                    return null;
                }
        }
        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = $this->unserializeValue($item);
        }
        return $result;
    }

    private function getFile(string $combinedIdentifier): ?FileInterface
    {
        if ($combinedIdentifier === '') {
            return null;
        }
        try {
            return $this->resourceFactory->getFileObjectFromCombinedIdentifier($combinedIdentifier);
        } catch (\Exception) {
            // the file was removed in the meantime
            return null;
        }
    }
}
