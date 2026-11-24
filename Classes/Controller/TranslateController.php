<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Controller;

use BrainAppeal\FormStorage\Mapping\ElementMapper;
use BrainAppeal\FormStorage\Mapping\FinisherMapper;
use BrainAppeal\FormStorage\Repository\StructureRepository;
use BrainAppeal\FormStorage\Service\FormStructureCache;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Configuration\TranslationConfigurationProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Repository\FormDefinitionRepository;
use TYPO3\CMS\Form\Storage\Permission\DatabasePermissionChecker;

/**
 * Backend route "form_storage_translate": localizes all structured rows of a form into the requested
 * language (if not yet done) and opens them in FormEngine, restricted to the translatable columns.
 * The form editor offers this route via its "Translate" doc header button.
 */
final readonly class TranslateController
{
    private const COLUMNS = [
        ElementMapper::TABLE => ElementMapper::TRANSLATABLE_COLUMNS,
        ElementMapper::TABLE_OPTION => ['label'],
        ElementMapper::TABLE_MESSAGE => ['message'],
        FinisherMapper::TABLE => FinisherMapper::TRANSLATABLE_COLUMNS,
    ];

    public function __construct(
        private StructureRepository $repository,
        private FormDefinitionRepository $formDefinitionRepository,
        private DatabasePermissionChecker $permissionChecker,
        private TranslationConfigurationProvider $translationConfigurationProvider,
        private FormStructureCache $cache,
        private UriBuilder $uriBuilder,
        private FlashMessageService $flashMessageService,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $formUid = (int)($params['form'] ?? 0);
        $languageUid = (int)($params['language'] ?? 0);
        $returnUrl = GeneralUtility::sanitizeLocalUrl((string)($params['returnUrl'] ?? ''));
        if ($returnUrl === '') {
            $returnUrl = $formUid > 0
                ? (string)$this->uriBuilder->buildUriFromRoute('form_editor', ['formPersistenceIdentifier' => (string)$formUid])
                : (string)$this->uriBuilder->buildUriFromRoute('form_manager');
        }

        $error = $this->checkAccess($formUid, $languageUid);
        if ($error !== null) {
            $this->addFlashMessage($error, ContextualFeedbackSeverity::ERROR);
            return new RedirectResponse($returnUrl);
        }

        $defaultRecords = $this->collectDefaultRecords($formUid);
        if ($defaultRecords[ElementMapper::TABLE] === []) {
            $this->addFlashMessage($this->translate('translate.error.noStructure'), ContextualFeedbackSeverity::WARNING);
            return new RedirectResponse($returnUrl);
        }

        try {
            $translationUids = $this->localizeMissing($defaultRecords, $languageUid);
        } catch (\RuntimeException $exception) {
            $this->addFlashMessage($exception->getMessage(), ContextualFeedbackSeverity::ERROR);
            return new RedirectResponse($returnUrl);
        }
        $this->cache->flushForm($formUid);

        $edit = [];
        $columnsOnly = [];
        foreach ($translationUids as $table => $uids) {
            if ($uids === []) {
                continue;
            }
            $edit[$table][implode(',', $uids)] = 'edit';
            $columnsOnly[$table] = implode(',', self::COLUMNS[$table]);
        }
        $editUrl = $this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => $edit,
            'columnsOnly' => $columnsOnly,
            'returnUrl' => $returnUrl,
        ]);
        return new RedirectResponse((string)$editUrl);
    }

    private function checkAccess(int $formUid, int $languageUid): ?string
    {
        $backendUser = $this->getBackendUser();
        $record = $formUid > 0 ? $this->formDefinitionRepository->findByUid($formUid) : null;
        if ($record === null) {
            return $this->translate('translate.error.formNotFound');
        }
        if (!$this->permissionChecker->hasWritePermission((int)($record['pid'] ?? 0))) {
            return $this->translate('translate.error.noFormAccess');
        }
        foreach (StructureRepository::TABLES as $table) {
            if (!$backendUser->check('tables_modify', $table)) {
                return sprintf($this->translate('translate.error.noTableAccess'), $table);
            }
        }
        $storagePid = $this->repository->findStoragePid($formUid);
        $languages = $storagePid === null ? [] : $this->translationConfigurationProvider->getSystemLanguages($storagePid);
        if ($languageUid <= 0 || !isset($languages[$languageUid]) || !$backendUser->checkLanguageAccess($languageUid)) {
            return $this->translate('translate.error.noLanguageAccess');
        }
        return null;
    }

    /**
     * Default language records of the form in editing order (elements in tree order, their options and
     * messages following the element order, finishers by sorting).
     *
     * @return array<string, list<int>> table => uids
     */
    private function collectDefaultRecords(int $formUid): array
    {
        $elements = $this->repository->findElements($formUid);
        $childrenByParent = [];
        foreach ($elements as $element) {
            $childrenByParent[(int)$element['parent']][] = (int)$element['uid'];
        }
        $elementUids = [];
        $walk = static function (int $parent) use (&$walk, &$elementUids, $childrenByParent): void {
            foreach ($childrenByParent[$parent] ?? [] as $uid) {
                $elementUids[] = $uid;
                $walk($uid);
            }
        };
        $walk(0);

        $optionsByElement = [];
        foreach ($this->repository->findOptions($elementUids) as $row) {
            $optionsByElement[(int)$row['element']][] = (int)$row['uid'];
        }
        $messagesByElement = [];
        foreach ($this->repository->findMessages($elementUids) as $row) {
            $messagesByElement[(int)$row['element']][] = (int)$row['uid'];
        }
        $optionUids = [];
        $messageUids = [];
        foreach ($elementUids as $uid) {
            array_push($optionUids, ...($optionsByElement[$uid] ?? []));
            array_push($messageUids, ...($messagesByElement[$uid] ?? []));
        }

        return [
            ElementMapper::TABLE => $elementUids,
            ElementMapper::TABLE_OPTION => $optionUids,
            ElementMapper::TABLE_MESSAGE => $messageUids,
            FinisherMapper::TABLE => array_map(static fn(array $row): int => (int)$row['uid'], $this->repository->findFinishers($formUid)),
        ];
    }

    /**
     * Localizes records without translation via DataHandler (with the permissions of the current user).
     *
     * @param array<string, list<int>> $defaultRecords
     * @return array<string, list<int>> table => uids of the translated records, same order as the default records
     */
    private function localizeMissing(array $defaultRecords, int $languageUid): array
    {
        $existing = [];
        $cmdmap = [];
        foreach ($defaultRecords as $table => $uids) {
            $existing[$table] = $this->repository->findTranslations($table, $uids, [$languageUid]);
            foreach ($uids as $uid) {
                if (!isset($existing[$table][$uid][$languageUid])) {
                    $cmdmap[$table][$uid]['localize'] = $languageUid;
                }
            }
        }

        $mapping = [];
        if ($cmdmap !== []) {
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start([], $cmdmap);
            $dataHandler->process_cmdmap();
            if ($dataHandler->errorLog !== []) {
                throw new \RuntimeException(sprintf($this->translate('translate.error.localizeFailed'), implode('; ', $dataHandler->errorLog)), 1764200001);
            }
            $mapping = $dataHandler->copyMappingArray_merged;
        }

        $result = [];
        foreach ($defaultRecords as $table => $uids) {
            $result[$table] = [];
            foreach ($uids as $uid) {
                $translationUid = $existing[$table][$uid][$languageUid]['uid'] ?? $mapping[$table][$uid] ?? null;
                if ($translationUid !== null) {
                    $result[$table][] = (int)$translationUid;
                }
            }
        }
        return $result;
    }

    private function addFlashMessage(string $message, ContextualFeedbackSeverity $severity): void
    {
        $flashMessage = GeneralUtility::makeInstance(FlashMessage::class, $message, $this->translate('translate.title'), $severity, true);
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue($flashMessage);
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL('LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:' . $key);
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
