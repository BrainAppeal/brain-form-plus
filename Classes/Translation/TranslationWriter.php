<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Translation;

use BrainAppeal\FormStorage\Repository\StructureRepository;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Creates or updates localized rows of the structured storage tables.
 */
final readonly class TranslationWriter
{
    public function __construct(
        private StructureRepository $repository,
    ) {}

    /**
     * Localizes the default language record (if not yet localized) and stores the given field values.
     * The written fields are switched to "custom" language state so that they are no longer
     * synchronized with the default language record.
     *
     * @param array<string, string> $fields Only non-empty values are written
     * @return int|null uid of the localized record, null when nothing was written
     */
    public function translate(string $table, int $parentUid, int $languageUid, array $fields): ?int
    {
        $fields = array_filter($fields, static fn(string $value): bool => trim($value) !== '');
        if ($fields === [] || $languageUid <= 0) {
            return null;
        }

        $translation = $this->repository->findTranslation($table, $parentUid, $languageUid);
        if ($translation === null) {
            $translationUid = $this->localize($table, $parentUid, $languageUid);
            if ($translationUid === null) {
                return null;
            }
        } else {
            $translationUid = (int)$translation['uid'];
        }

        // DataMapProcessor merges the submitted (array) state into the persisted state and strips
        // every field that is not marked "custom", so the state has to accompany the values
        $fields['l10n_state'] = array_fill_keys(array_keys($fields), 'custom');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([$table => [$translationUid => $fields]], []);
        $dataHandler->process_datamap();
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException(sprintf('Translating %s:%d failed: %s', $table, $parentUid, implode('; ', $dataHandler->errorLog)), 1764100005);
        }
        return $translationUid;
    }

    private function localize(string $table, int $parentUid, int $languageUid): ?int
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [$table => [$parentUid => ['localize' => $languageUid]]]);
        $dataHandler->process_cmdmap();
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException(sprintf('Localizing %s:%d failed: %s', $table, $parentUid, implode('; ', $dataHandler->errorLog)), 1764100006);
        }
        $newUid = $dataHandler->copyMappingArray_merged[$table][$parentUid] ?? null;
        return $newUid !== null ? (int)$newUid : null;
    }
}
