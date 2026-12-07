<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\EventListener;

use BrainAppeal\FormPlus\Repository\StructureRepository;
use BrainAppeal\FormPlus\Service\FormStructureCache;
use BrainAppeal\FormPlus\Service\StorageSettings;
use BrainAppeal\FormPlus\Translation\FormTranslator;
use BrainAppeal\Powermail2form\Converter\ConversionContext;
use BrainAppeal\Powermail2form\Converter\Field\CheckFieldConverter;
use BrainAppeal\Powermail2form\Converter\MarkerReplacer;
use BrainAppeal\Powermail2form\Converter\OptionsParser;
use BrainAppeal\Powermail2form\Converter\ValidationConverter;
use BrainAppeal\Powermail2form\Domain\Dto\MigrationOptions;
use BrainAppeal\Powermail2form\Domain\Dto\PluginConfiguration;
use BrainAppeal\Powermail2form\Domain\Dto\PowermailField;
use BrainAppeal\Powermail2form\Event\AfterFormMigratedEvent;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * After brain_powermail2form created a form:
 * - moves the structured rows to the page of the powermail form (so that editors with access to that
 *   page can translate the form in the list module / FormEngine), see extension setting "migrateToPowermailPage"
 * - migrates the localized powermail records (forms, pages, fields, plugin mail texts) into
 *   translations of the structured form storage
 */
final readonly class PowermailTranslationListener
{
    public function __construct(
        private FormTranslator $translator,
        private StructureRepository $repository,
        private StorageSettings $settings,
        private FormStructureCache $cache,
        private LoggerInterface $logger,
    ) {}

    #[AsEventListener('brain-form-plus/powermail-translations')]
    public function __invoke(AfterFormMigratedEvent $event): void
    {
        if ($event->dryRun || $event->persistenceIdentifier === null || !MathUtility::canBeInterpretedAsInteger($event->persistenceIdentifier)) {
            return;
        }
        $form = $event->powermailForm;
        $formUid = (int)$event->persistenceIdentifier;
        $rootIdentifier = (string)($event->definition['identifier'] ?? '');

        if ($form->pid > 0 && $this->settings->migrateToPowermailPage() && $this->repository->findStoragePid($formUid) !== null) {
            $this->repository->updatePid($formUid, $form->pid);
            $this->cache->flushForm($formUid);
        }
        $optionsParser = new OptionsParser();

        /** @var array<int, array{elements: array<string, array<string, string>>, options: array<string, array<string, string>>, messages: array<string, array<int, string>>, finishers: array<string, array<string, string>>}> $perLanguage */
        $perLanguage = [];
        $add = static function (int $languageUid, string $bucket, string $key, string|int $column, string $value) use (&$perLanguage): void {
            if (trim($value) === '') {
                return;
            }
            $perLanguage[$languageUid] ??= ['elements' => [], 'options' => [], 'messages' => [], 'finishers' => []];
            $perLanguage[$languageUid][$bucket][$key][$column] = $value;
        };

        foreach ($form->pages as $page) {
            $pageIdentifier = $event->pageIdentifierMap[$page->uid] ?? null;
            if ($pageIdentifier !== null) {
                foreach ($page->translations as $languageUid => $row) {
                    $add($languageUid, 'elements', $pageIdentifier, 'label', (string)($row['title'] ?? ''));
                }
            }
            foreach ($page->fields as $field) {
                if ($field->translations === []) {
                    continue;
                }
                if ($field->type === 'submit') {
                    foreach ($field->translations as $languageUid => $row) {
                        $add($languageUid, 'elements', $rootIdentifier, 'submit_button_label', (string)($row['title'] ?? ''));
                    }
                    continue;
                }
                $identifier = $event->markerMap[$field->marker] ?? null;
                if ($identifier === null) {
                    continue;
                }
                $defaultOptions = $optionsParser->parse($field->settings);
                $elementType = self::findElementType($event->definition, $identifier);
                foreach ($field->translations as $languageUid => $row) {
                    $this->collectFieldTranslation($field, $identifier, $elementType, $languageUid, $row, $defaultOptions, $optionsParser, $add);
                }
            }
        }

        $plugin = $event->pluginConfiguration;
        if ($plugin !== null && $plugin->translations !== []) {
            $context = new ConversionContext($form, $plugin, new MigrationOptions());
            foreach ($event->markerMap as $marker => $identifier) {
                $context->mapMarker($marker, $identifier);
            }
            $replacer = new MarkerReplacer();
            foreach ($plugin->translations as $translation) {
                $this->collectFinisherTranslations($translation, $context, $replacer, $add);
            }
        }

        foreach ($perLanguage as $languageUid => $data) {
            try {
                $missing = $this->translator->translateForm($formUid, $languageUid, $data['elements'], $data['options'], $data['messages'], $data['finishers']);
                if ($missing !== []) {
                    $this->logger->warning('powermail translations without target element skipped', ['form' => $formUid, 'language' => $languageUid, 'identifiers' => $missing]);
                }
            } catch (\Throwable $exception) {
                $this->logger->error('Migrating powermail translations failed', ['form' => $formUid, 'language' => $languageUid, 'exception' => $exception]);
            }
        }
    }

    /**
     * @param array<string, mixed> $row Localized powermail field row
     * @param list<array{label: string, value: string, selected: bool, explicitValue: bool}> $defaultOptions
     * @param callable(int, string, string, string|int, string): void $add
     */
    private function collectFieldTranslation(PowermailField $field, string $identifier, ?string $elementType, int $languageUid, array $row, array $defaultOptions, OptionsParser $optionsParser, callable $add): void
    {
        $translatedOptions = $optionsParser->parse((string)($row['settings'] ?? ''));

        if ($elementType === 'Checkbox') {
            // single checkbox: the option text is the label, the field title the group label (if shown)
            $label = $translatedOptions[0]['label'] ?? (string)($row['title'] ?? '');
            $add($languageUid, 'elements', $identifier, 'label', $label);
            if (CheckFieldConverter::hasDistinctTitle($field, $defaultOptions[0]['label'] ?? '')) {
                $add($languageUid, 'elements', $identifier, 'group_label', (string)($row['title'] ?? ''));
            }
        } else {
            $add($languageUid, 'elements', $identifier, 'label', (string)($row['title'] ?? ''));
            // options are matched by explicit value first, otherwise by position; options without
            // value use their label as value (same rule as the migration)
            $defaultsByValue = [];
            foreach ($defaultOptions as $default) {
                $defaultsByValue[$default['value'] !== '' ? $default['value'] : $default['label']] = $default;
            }
            foreach ($translatedOptions as $index => $option) {
                $default = ($option['explicitValue'] && isset($defaultsByValue[$option['value']]))
                    ? $defaultsByValue[$option['value']]
                    : ($defaultOptions[$index] ?? null);
                if ($default === null) {
                    continue;
                }
                $value = $default['value'] !== '' ? $default['value'] : $default['label'];
                if ($value === '') {
                    continue;
                }
                $add($languageUid, 'options', $identifier, $value, $option['label']);
            }
        }
        $add($languageUid, 'elements', $identifier, 'placeholder', (string)($row['placeholder'] ?? ''));
        $add($languageUid, 'elements', $identifier, 'element_description', (string)($row['description'] ?? ''));
        if (in_array($field->type, ['text', 'html'], true)) {
            $add($languageUid, 'elements', $identifier, 'text', (string)($row['text'] ?? ''));
        }
        if ($field->type === 'hidden' || $field->type === 'input' || $field->type === 'textarea') {
            $add($languageUid, 'elements', $identifier, 'default_value', (string)($row['prefill_value'] ?? ''));
        }
        $mandatoryText = (string)($row['mandatory_text'] ?? '');
        if ($field->mandatory && $mandatoryText !== '') {
            foreach (ValidationConverter::NOT_EMPTY_ERROR_CODES as $code) {
                $add($languageUid, 'messages', $identifier, $code, $mandatoryText);
            }
        }
    }

    /**
     * Type of the element with the given identifier in the converted definition (renderables are nested).
     *
     * @param array<string, mixed> $definition
     */
    private static function findElementType(array $definition, string $identifier): ?string
    {
        foreach ($definition['renderables'] ?? [] as $renderable) {
            if (!is_array($renderable)) {
                continue;
            }
            if (($renderable['identifier'] ?? null) === $identifier) {
                return (string)($renderable['type'] ?? '');
            }
            $type = self::findElementType($renderable, $identifier);
            if ($type !== null) {
                return $type;
            }
        }
        return null;
    }

    /**
     * @param callable(int, string, string, string|int, string): void $add
     */
    private function collectFinisherTranslations(PluginConfiguration $translation, ConversionContext $context, MarkerReplacer $replacer, callable $add): void
    {
        $languageUid = $translation->sysLanguageUid;
        $add($languageUid, 'finishers', 'EmailToReceiver', 'subject', $replacer->replace($translation->receiverSubject, $context, false));
        $add($languageUid, 'finishers', 'EmailToReceiver', 'message', $this->body($translation->receiverBody, $context, $replacer));
        $add($languageUid, 'finishers', 'EmailToSender', 'subject', $replacer->replace($translation->senderSubject, $context, false));
        $add($languageUid, 'finishers', 'EmailToSender', 'message', $this->body($translation->senderBody, $context, $replacer));
        if ($translation->thxRedirect === '') {
            $add($languageUid, 'finishers', 'Confirmation', 'message', $replacer->replace($translation->thxBody, $context, false));
        }
    }

    private function body(string $body, ConversionContext $context, MarkerReplacer $replacer): string
    {
        $message = $replacer->replace($body, $context, true);
        $stripped = trim(strip_tags($message));
        return ($stripped === '' || $stripped === '{formValues}') ? '' : $message;
    }
}
