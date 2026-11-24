<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\EventListener;

use BrainAppeal\FormStorage\Repository\StructureRepository;
use TYPO3\CMS\Backend\Configuration\TranslationConfigurationProvider;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Adds a "Translate" drop down (one entry per site language) to the doc header of the form editor.
 * Each entry opens the translatable records of the form in FormEngine (route form_storage_translate).
 */
final readonly class FormEditorButtonBarListener
{
    public function __construct(
        private StructureRepository $repository,
        private TranslationConfigurationProvider $translationConfigurationProvider,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
        private UriBuilder $uriBuilder,
    ) {}

    #[AsEventListener('brain-form-storage/form-editor-translate-button')]
    public function __invoke(ModifyButtonBarEvent $event): void
    {
        $request = $event->getRequest();
        $module = $request->getAttribute('module');
        if (!$module instanceof ModuleInterface || $module->getIdentifier() !== 'form_editor') {
            return;
        }
        $identifier = (string)($request->getQueryParams()['formPersistenceIdentifier'] ?? '');
        if (!MathUtility::canBeInterpretedAsInteger($identifier)) {
            return;
        }
        $formUid = (int)$identifier;
        $storagePid = $this->repository->findStoragePid($formUid);
        if ($storagePid === null) {
            // legacy JSON form without structured rows
            return;
        }
        $backendUser = $this->getBackendUser();
        foreach (StructureRepository::TABLES as $table) {
            if (!$backendUser->check('tables_modify', $table)) {
                return;
            }
        }
        $languages = array_filter(
            $this->translationConfigurationProvider->getSystemLanguages($storagePid),
            static fn(array $language): bool => (int)$language['uid'] > 0 && $backendUser->checkLanguageAccess((int)$language['uid'])
        );
        if ($languages === []) {
            return;
        }
        $translated = $this->repository->findTranslatedLanguages($formUid);
        $languageService = $this->getLanguageService();

        $dropDown = $this->componentFactory->createDropDownButton()
            ->setLabel($languageService->sL('LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:translate.button'))
            ->setTitle($languageService->sL('LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:translate.button.title'))
            ->setIcon($this->iconFactory->getIcon('actions-translate', IconSize::SMALL))
            ->setShowLabelText(true);

        $groups = [
            'translate.group.existing' => array_filter($languages, static fn(array $language): bool => in_array((int)$language['uid'], $translated, true)),
            'translate.group.new' => array_filter($languages, static fn(array $language): bool => !in_array((int)$language['uid'], $translated, true)),
        ];
        foreach ($groups as $labelKey => $groupLanguages) {
            if ($groupLanguages === []) {
                continue;
            }
            $dropDown->addItem(
                $this->componentFactory->createDropDownHeader()
                    ->setLabel($languageService->sL('LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:' . $labelKey))
            );
            foreach ($groupLanguages as $language) {
                $url = $this->uriBuilder->buildUriFromRoute('form_storage_translate', [
                    'form' => $formUid,
                    'language' => (int)$language['uid'],
                    'returnUrl' => $request->getAttribute('normalizedParams')?->getRequestUri() ?? '',
                ]);
                $dropDown->addItem(
                    $this->componentFactory->createDropDownItem()
                        ->setLabel((string)$language['title'])
                        ->setIcon($this->iconFactory->getIcon($language['flagIcon'] !== '' ? $language['flagIcon'] : 'flags-multiple', IconSize::SMALL))
                        ->setHref((string)$url)
                );
            }
        }

        $buttons = $event->getButtons();
        $buttons[ButtonBar::BUTTON_POSITION_RIGHT][5][] = $dropDown;
        $event->setButtons($buttons);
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
