<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\EventListener;

use BrainAppeal\FormStorage\Translation\TranslationAccess;
use TYPO3\CMS\Backend\Module\ModuleInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Adds a "Translate" drop down (one entry per site language) to the doc header of the form editor.
 * Each entry opens the translation editor of the form (route form_storage_translate).
 */
final readonly class FormEditorButtonBarListener
{
    public function __construct(
        private TranslationAccess $access,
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
        if (!$this->access->hasTableAccess()) {
            return;
        }
        // legacy JSON forms without structured rows have no languages
        $languages = $this->access->getTargetLanguages($formUid);
        if ($languages === []) {
            return;
        }
        $languageService = $this->getLanguageService();

        $dropDown = $this->componentFactory->createDropDownButton()
            ->setLabel($languageService->sL('LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:translate.button'))
            ->setTitle($languageService->sL('LLL:EXT:brain_form_storage/Resources/Private/Language/locallang_db.xlf:translate.button.title'))
            ->setIcon($this->iconFactory->getIcon('actions-translate', IconSize::SMALL))
            ->setShowLabelText(true);

        $groups = [
            'translate.group.existing' => array_filter($languages, static fn(array $language): bool => $language['translated']),
            'translate.group.new' => array_filter($languages, static fn(array $language): bool => !$language['translated']),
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
                    'language' => $language['uid'],
                    'returnUrl' => $request->getAttribute('normalizedParams')?->getRequestUri() ?? '',
                ]);
                $dropDown->addItem(
                    $this->componentFactory->createDropDownItem()
                        ->setLabel($language['title'])
                        ->setIcon($this->iconFactory->getIcon($language['flagIcon'], IconSize::SMALL))
                        ->setHref((string)$url)
                );
            }
        }

        $buttons = $event->getButtons();
        $buttons[ButtonBar::BUTTON_POSITION_RIGHT][5][] = $dropDown;
        $event->setButtons($buttons);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
