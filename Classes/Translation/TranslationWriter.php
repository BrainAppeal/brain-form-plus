<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Translation;

use BrainAppeal\FormPlus\Repository\StructureRepository;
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

    /**
     * Batch variant used by the translation editor: localizes all given default language records
     * that have no translation yet (one DataHandler run) and then stores the submitted values
     * (second run). Non-empty values get the "custom" state, empty values switch the field back
     * to the "parent" state so that it follows the default language again.
     *
     * Both runs are executed with the permissions of the current backend user.
     *
     * @param array<string, list<int>> $defaultUids table => default language uids to localize
     * @param array<string, array<int, array<string, string>>> $values table => default uid => column => value
     * @return array<string, array<int, int>> table => default uid => translation uid
     */
    public function storeAll(int $languageUid, array $defaultUids, array $values): array
    {
        if ($languageUid <= 0) {
            throw new \InvalidArgumentException('A target language is required.', 1764300001);
        }

        $translationUids = [];
        $cmdmap = [];
        foreach ($defaultUids as $table => $uids) {
            $existing = $this->repository->findTranslations($table, $uids, [$languageUid]);
            foreach ($uids as $uid) {
                if (isset($existing[$uid][$languageUid])) {
                    $translationUids[$table][$uid] = (int)$existing[$uid][$languageUid]['uid'];
                } else {
                    $cmdmap[$table][$uid]['localize'] = $languageUid;
                }
            }
        }
        if ($cmdmap !== []) {
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start([], $cmdmap);
            $dataHandler->process_cmdmap();
            if ($dataHandler->errorLog !== []) {
                throw new \RuntimeException(implode('; ', $dataHandler->errorLog), 1764300002);
            }
            foreach ($cmdmap as $table => $commands) {
                foreach (array_keys($commands) as $uid) {
                    $newUid = $dataHandler->copyMappingArray_merged[$table][$uid] ?? null;
                    if ($newUid !== null) {
                        $translationUids[$table][$uid] = (int)$newUid;
                    }
                }
            }
        }

        $datamap = [];
        foreach ($values as $table => $records) {
            foreach ($records as $uid => $fields) {
                $translationUid = $translationUids[$table][$uid] ?? null;
                if ($translationUid === null || $fields === []) {
                    continue;
                }
                $state = [];
                foreach ($fields as $column => $value) {
                    $state[$column] = trim($value) === '' ? 'parent' : 'custom';
                }
                $datamap[$table][$translationUid] = $fields + ['l10n_state' => $state];
            }
        }
        if ($datamap !== []) {
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start($datamap, []);
            $dataHandler->process_datamap();
            if ($dataHandler->errorLog !== []) {
                throw new \RuntimeException(implode('; ', $dataHandler->errorLog), 1764300003);
            }
        }

        return $translationUids;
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
