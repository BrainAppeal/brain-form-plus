<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Controller;

use BrainAppeal\FormPlus\Mapping\ElementMapper;
use BrainAppeal\FormPlus\Mapping\FinisherMapper;
use BrainAppeal\FormPlus\Service\FormStructureCache;
use BrainAppeal\FormPlus\Translation\TranslationAccess;
use BrainAppeal\FormPlus\Translation\TranslationEditorData;
use BrainAppeal\FormPlus\Translation\TranslationWriter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Dto\Breadcrumb\BreadcrumbNode;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Translation editor of a stored form (route "form_plus_translate", opened via the "Translate"
 * drop down of the form editor): lists all translatable texts of the form (elements in tree order,
 * options, validation messages, finishers) next to their translation in the chosen language.
 * Saving ("form_plus_translate_save", AJAX) localizes the records that have no translation
 * yet and stores the submitted values in one go.
 */
final readonly class TranslateController
{
    private const LL = 'LLL:EXT:brain_form_plus/Resources/Private/Language/';

    private const COLUMNS = [
        ElementMapper::TABLE => ElementMapper::TRANSLATABLE_COLUMNS,
        ElementMapper::TABLE_OPTION => ['label'],
        ElementMapper::TABLE_MESSAGE => ['message'],
        FinisherMapper::TABLE => FinisherMapper::TRANSLATABLE_COLUMNS,
    ];

    /** Keys of locallang_editor.xlf that are passed to the JavaScript module */
    private const JS_LABELS = [
        'editor.sourceLanguage', 'editor.targetLanguage', 'editor.structure', 'editor.form', 'editor.finishers',
        'editor.page', 'editor.options', 'editor.option', 'editor.messages', 'editor.message', 'editor.errorCode',
        'editor.copySource', 'editor.clear', 'editor.filter.all', 'editor.filter.untranslated', 'editor.search',
        'editor.progress', 'editor.nothingToTranslate', 'editor.noMatches', 'editor.unsavedChanges',
        'editor.save.success.title', 'editor.save.success.message', 'editor.save.error.title', 'editor.save.error.message',
        'editor.save.nothingChanged', 'editor.jumpTo', 'editor.collapseAll', 'editor.expandAll', 'editor.fallbackHint',
        'editor.translatedCount', 'editor.loading', 'editor.title',
    ];

    public function __construct(
        private TranslationAccess $access,
        private TranslationEditorData $editorData,
        private TranslationWriter $writer,
        private FormStructureCache $cache,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
        private FlashMessageService $flashMessageService,
    ) {}

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $formUid = (int)($params['form'] ?? 0);
        $languageUid = (int)($params['language'] ?? 0);
        $returnUrl = GeneralUtility::sanitizeLocalUrl((string)($params['returnUrl'] ?? ''), $request);
        if ($returnUrl === '') {
            $returnUrl = $formUid > 0
                ? (string)$this->uriBuilder->buildUriFromRoute('form_editor', ['formPersistenceIdentifier' => (string)$formUid])
                : (string)$this->uriBuilder->buildUriFromRoute('form_manager');
        }

        $error = $this->access->checkForm($formUid);
        if ($error !== null) {
            $this->addFlashMessage($this->translate($error), ContextualFeedbackSeverity::ERROR);
            return new RedirectResponse($returnUrl);
        }
        $languages = $this->access->getTargetLanguages($formUid);
        if ($languages === []) {
            $this->addFlashMessage($this->translate('translate.error.noLanguageAccess'), ContextualFeedbackSeverity::ERROR);
            return new RedirectResponse($returnUrl);
        }
        if (!isset($languages[$languageUid])) {
            // no (valid) language requested: open the first language that already has a translation, else the first one
            $translated = array_filter($languages, static fn(array $language): bool => $language['translated']);
            $languageUid = (int)array_key_first($translated !== [] ? $translated : $languages);
        }

        $form = $this->access->findForm($formUid) ?? [];
        $formLabel = (string)($form['label'] ?? $formUid);
        $data = $this->editorData->build($formUid, $languageUid);
        $data['form'] = ['uid' => $formUid, 'identifier' => (string)($form['identifier'] ?? ''), 'label' => $formLabel];
        $data['language'] = $languages[$languageUid];
        $data['sourceLanguage'] = $this->access->getDefaultLanguage($formUid);
        $data['languages'] = array_values(array_map(fn(array $language): array => $language + [
            'url' => (string)$this->uriBuilder->buildUriFromRoute('form_plus_translate', [
                'form' => $formUid,
                'language' => $language['uid'],
                'returnUrl' => $returnUrl,
            ]),
        ], $languages));
        $data['labels'] = [];
        foreach (self::JS_LABELS as $key) {
            $data['labels'][$key] = $this->translate($key, 'locallang_editor.xlf');
        }

        $moduleTemplate = $this->moduleTemplateFactory->create($request);
        $moduleTemplate->setTitle($this->translate('editor.title', 'locallang_editor.xlf'), $formLabel);
        $moduleTemplate->setModuleClass('module-form-plus-translate');
        $moduleTemplate->setFlashMessageQueue($this->flashMessageService->getMessageQueueByIdentifier());
        $moduleTemplate->getDocHeaderComponent()->addBreadcrumbSuffixNode(new BreadcrumbNode(
            identifier: 'form-plus-translate-' . $formUid,
            label: $formLabel . ' – ' . $languages[$languageUid]['title'],
            icon: 'actions-translate',
        ));
        $this->addButtons($moduleTemplate->getDocHeaderComponent()->getButtonBar(), $returnUrl, $data['languages'], $languageUid);

        $this->pageRenderer->addCssFile('EXT:brain_form_plus/Resources/Public/Css/translation-editor.css');
        if ($data['rteOptions'] !== null) {
            // CKEditor UI styles (toolbar, balloons, "powered by" badge), as loaded by the form editor
            $this->pageRenderer->addCssFile('EXT:rte_ckeditor/Resources/Public/Css/editor.css');
        }
        $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction(
            JavaScriptModuleInstruction::create('@brainappeal/form-plus/backend/translation-editor.js')->instance($data)
        );

        return $moduleTemplate->renderResponse('Translate/Index');
    }

    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $payload = json_decode((string)$request->getBody(), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $payload = null;
        }
        if (!is_array($payload)) {
            return new JsonResponse(['success' => false, 'message' => 'Invalid request body.'], 400);
        }
        $formUid = (int)($payload['form'] ?? 0);
        $languageUid = (int)($payload['language'] ?? 0);

        $error = $this->access->checkForm($formUid);
        if ($error !== null) {
            return new JsonResponse(['success' => false, 'message' => $this->translate($error)], 403);
        }
        if (!isset($this->access->getTargetLanguages($formUid)[$languageUid])) {
            return new JsonResponse(['success' => false, 'message' => $this->translate('translate.error.noLanguageAccess')], 403);
        }

        $defaultUids = $this->editorData->collectDefaultUids($formUid);
        $values = [];
        foreach (self::COLUMNS as $table => $columns) {
            $allowedUids = array_flip($defaultUids[$table]);
            foreach ((array)($payload['records'][$table] ?? []) as $uid => $fields) {
                if (!is_array($fields) || !isset($allowedUids[(int)$uid])) {
                    continue;
                }
                foreach ($fields as $column => $value) {
                    if (in_array($column, $columns, true) && is_string($value)) {
                        $values[$table][(int)$uid][$column] = $value;
                    }
                }
            }
        }

        try {
            $this->writer->storeAll($languageUid, $defaultUids, $values);
        } catch (\RuntimeException $exception) {
            return new JsonResponse([
                'success' => false,
                'message' => sprintf($this->translate('translate.error.localizeFailed'), $exception->getMessage()),
            ], 500);
        }
        $this->cache->flushForm($formUid);

        $records = 0;
        foreach ($values as $tableValues) {
            $records += count($tableValues);
        }
        return new JsonResponse(['success' => true, 'records' => $records]);
    }

    /**
     * @param list<array{uid: int, title: string, flagIcon: string, translated: bool, url: string}> $languages
     */
    private function addButtons(ButtonBar $buttonBar, string $returnUrl, array $languages, int $currentLanguageUid): void
    {
        $closeButton = $this->componentFactory->createCloseButton($returnUrl)
            ->setDataAttributes(['identifier' => 'closeButton']);
        $buttonBar->addButton($closeButton, ButtonBar::BUTTON_POSITION_LEFT, 2);

        $saveButton = $this->componentFactory->createInputButton()
            ->setDataAttributes(['identifier' => 'saveButton'])
            ->setName('formplus-save-translation')
            ->setValue('save')
            ->setTitle($this->translate('editor.save', 'locallang_editor.xlf'))
            ->setIcon($this->iconFactory->getIcon('actions-document-save', IconSize::SMALL))
            ->setShowLabelText(true);
        $buttonBar->addButton($saveButton, ButtonBar::BUTTON_POSITION_LEFT, 3);

        if (count($languages) > 1) {
            $dropDown = $this->componentFactory->createDropDownButton()
                ->setLabel($this->translate('editor.language', 'locallang_editor.xlf'))
                ->setTitle($this->translate('editor.language.title', 'locallang_editor.xlf'))
                ->setIcon($this->iconFactory->getIcon('actions-translate', IconSize::SMALL))
                ->setShowLabelText(true);
            foreach ($languages as $language) {
                $dropDown->addItem(
                    $this->componentFactory->createDropDownRadio()
                        ->setActive($language['uid'] === $currentLanguageUid)
                        ->setLabel($language['title'])
                        ->setIcon($this->iconFactory->getIcon($language['flagIcon'], IconSize::SMALL))
                        ->setHref($language['url'])
                        ->setAttributes(['data-identifier' => 'languageSwitch'])
                );
            }
            $buttonBar->addButton($dropDown, ButtonBar::BUTTON_POSITION_RIGHT, 5);
        }
    }

    private function addFlashMessage(string $message, ContextualFeedbackSeverity $severity): void
    {
        $flashMessage = GeneralUtility::makeInstance(FlashMessage::class, $message, $this->translate('translate.title'), $severity, true);
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue($flashMessage);
    }

    private function translate(string $key, string $file = 'locallang_db.xlf'): string
    {
        return $this->getLanguageService()->sL(self::LL . $file . ':' . $key);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
