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
use TYPO3\CMS\Backend\Configuration\TranslationConfigurationProvider;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Form\Domain\Repository\FormDefinitionRepository;
use TYPO3\CMS\Form\Storage\Permission\DatabasePermissionChecker;

/**
 * Permission checks shared by the "Translate" button of the form editor and the translation editor:
 * the current backend user needs write access to the form, modify access to the four storage
 * tables and access to the target language, which must be a site language of the storage page.
 */
final readonly class TranslationAccess
{
    public function __construct(
        private StructureRepository $repository,
        private FormDefinitionRepository $formDefinitionRepository,
        private DatabasePermissionChecker $permissionChecker,
        private TranslationConfigurationProvider $translationConfigurationProvider,
    ) {}

    /**
     * @return array<string, mixed>|null The form_definition row, null when it does not exist
     */
    public function findForm(int $formUid): ?array
    {
        return $formUid > 0 ? $this->formDefinitionRepository->findByUid($formUid) : null;
    }

    /**
     * @return string|null Translation key of the error, null when the form may be translated
     */
    public function checkForm(int $formUid): ?string
    {
        $record = $this->findForm($formUid);
        if ($record === null) {
            return 'translate.error.formNotFound';
        }
        if (!$this->permissionChecker->hasWritePermission((int)($record['pid'] ?? 0))) {
            return 'translate.error.noFormAccess';
        }
        if (!$this->hasTableAccess()) {
            return 'translate.error.noTableAccess';
        }
        if ($this->repository->findStoragePid($formUid) === null) {
            return 'translate.error.noStructure';
        }
        return null;
    }

    public function hasTableAccess(): bool
    {
        $backendUser = $this->getBackendUser();
        foreach (StructureRepository::TABLES as $table) {
            if (!$backendUser->check('tables_modify', $table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Target languages the current user may translate the form into (site languages of the storage
     * page without the default language), with a flag whether the form already has records in it.
     *
     * @return array<int, array{uid: int, title: string, flagIcon: string, translated: bool}> keyed by language uid
     */
    public function getTargetLanguages(int $formUid): array
    {
        $storagePid = $this->repository->findStoragePid($formUid);
        if ($storagePid === null) {
            return [];
        }
        $backendUser = $this->getBackendUser();
        $translated = $this->repository->findTranslatedLanguages($formUid);
        $languages = [];
        foreach ($this->translationConfigurationProvider->getSystemLanguages($storagePid) as $language) {
            $uid = (int)$language['uid'];
            if ($uid <= 0 || !$backendUser->checkLanguageAccess($uid)) {
                continue;
            }
            $languages[$uid] = [
                'uid' => $uid,
                'title' => (string)$language['title'],
                'flagIcon' => (string)$language['flagIcon'] !== '' ? (string)$language['flagIcon'] : 'flags-multiple',
                'translated' => in_array($uid, $translated, true),
            ];
        }
        return $languages;
    }

    /**
     * @return array{uid: int, title: string, flagIcon: string}
     */
    public function getDefaultLanguage(int $formUid): array
    {
        $storagePid = $this->repository->findStoragePid($formUid) ?? 0;
        $language = $this->translationConfigurationProvider->getSystemLanguages($storagePid)[0] ?? null;
        return [
            'uid' => 0,
            'title' => (string)($language['title'] ?? 'Default'),
            'flagIcon' => (string)($language['flagIcon'] ?? '') !== '' ? (string)$language['flagIcon'] : 'flags-multiple',
        ];
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
