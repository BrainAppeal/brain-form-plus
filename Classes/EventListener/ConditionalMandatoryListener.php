<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\EventListener;

use BrainAppeal\FormPlus\ConditionalMandatory\ConditionalMandatoryRule;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Extbase\Validation\Validator\NotEmptyValidator;
use TYPO3\CMS\Extbase\Validation\Validator\ValidatorInterface;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;
use TYPO3\CMS\Form\Event\BeforeRenderableIsValidatedEvent;
use TYPO3\CMS\Form\Mvc\ProcessingRule;

/**
 * Conditional mandatory fields (former EXT:brain_powermail feature, see ConditionalMandatoryRule
 * for the configuration).
 *
 * - Validation: before a step is validated, the NotEmpty validators of the affected elements
 *   that are not mandatory for the submitted value of the choice element are removed.
 * - Rendering: the removed validators are added again, because the elements are always rendered
 *   as mandatory fields (required attribute, required mark) and switched in the browser. The
 *   rules of the current step are passed to the JavaScript in the form attribute
 *   "data-conditional-mandatory".
 */
final class ConditionalMandatoryListener
{
    public const RENDERING_OPTION = 'conditionalMandatoryFields';
    public const WRAPPER_SELECTOR_RENDERING_OPTION = 'conditionalMandatoryWrapperSelector';
    private const DATA_ATTRIBUTE = 'data-conditional-mandatory';
    private const JAVASCRIPT = 'EXT:brain_form_plus/Resources/Public/JavaScript/frontend/conditional-mandatory.js';

    /**
     * @var \WeakMap<FormRuntime, list<array{ProcessingRule, ValidatorInterface}>>
     */
    private \WeakMap $removedValidators;

    public function __construct(
        private readonly AssetCollector $assetCollector,
    ) {
        $this->removedValidators = new \WeakMap();
    }

    #[AsEventListener('brain-form-plus/conditional-mandatory-validation')]
    public function beforeValidation(BeforeRenderableIsValidatedEvent $event): void
    {
        // dispatched once for the step itself before its elements are validated
        if (!$event->renderable instanceof Page) {
            return;
        }
        $formRuntime = $event->formRuntime;
        $formDefinition = $formRuntime->getFormDefinition();
        $rules = $this->getRules($formDefinition);
        if ($rules === []) {
            return;
        }
        $submittedValues = $event->request->getArguments();
        $processingRules = $formDefinition->getProcessingRules();
        $removed = $this->removedValidators[$formRuntime] ?? [];
        foreach ($rules as $rule) {
            if (!$formDefinition->getElementByIdentifier($rule->field) instanceof FormElementInterface) {
                continue;
            }
            // the choice element may belong to a previous step
            $value = array_key_exists($rule->field, $submittedValues)
                ? $submittedValues[$rule->field]
                : $formRuntime->getFormState()?->getFormValue($rule->field);
            foreach ($rule->optionalFields($value) as $identifier) {
                $processingRule = $processingRules[$identifier] ?? null;
                if (!$processingRule instanceof ProcessingRule) {
                    continue;
                }
                foreach (iterator_to_array($processingRule->getValidators(), false) as $validator) {
                    if ($validator instanceof NotEmptyValidator) {
                        $processingRule->removeValidator($validator);
                        $removed[] = [$processingRule, $validator];
                    }
                }
            }
        }
        $this->removedValidators[$formRuntime] = $removed;
    }

    #[AsEventListener('brain-form-plus/conditional-mandatory-rendering')]
    public function beforeRendering(BeforeRenderableIsRenderedEvent $event): void
    {
        // dispatched once for the form definition before the form template is rendered
        $formDefinition = $event->renderable;
        if (!$formDefinition instanceof FormDefinition) {
            return;
        }
        $formRuntime = $event->formRuntime;
        foreach ($this->removedValidators[$formRuntime] ?? [] as [$processingRule, $validator]) {
            $processingRule->addValidator($validator);
        }
        unset($this->removedValidators[$formRuntime]);

        $rules = $this->getRulesOfCurrentPage($formDefinition, $formRuntime->getCurrentPage());
        if ($rules === []) {
            return;
        }
        $renderingOptions = $formDefinition->getRenderingOptions();
        $configuration = ['rules' => $rules];
        $requiredMarkClasses = preg_split('/\s+/', (string)($renderingOptions['fieldProperties']['requiredMarkClassAttribute'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($requiredMarkClasses !== []) {
            $configuration['requiredMarkSelector'] = '.' . $requiredMarkClasses[0];
        }
        $wrapperSelector = trim((string)($renderingOptions[self::WRAPPER_SELECTOR_RENDERING_OPTION] ?? ''));
        if ($wrapperSelector !== '') {
            $configuration['wrapperSelector'] = $wrapperSelector;
        }
        $attributes = $renderingOptions['fluidAdditionalAttributes'] ?? [];
        $attributes = is_array($attributes) ? $attributes : [];
        $attributes[self::DATA_ATTRIBUTE] = json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $formDefinition->setRenderingOption('fluidAdditionalAttributes', $attributes);
        $this->assetCollector->addJavaScript('brain-form-plus/conditional-mandatory', self::JAVASCRIPT, ['defer' => 'defer']);
    }

    /**
     * @return list<ConditionalMandatoryRule>
     */
    private function getRules(FormDefinition $formDefinition): array
    {
        return ConditionalMandatoryRule::listFromConfiguration(
            $formDefinition->getRenderingOptions()[self::RENDERING_OPTION] ?? null
        );
    }

    /**
     * Rules that can be applied in the browser: the choice element and at least one affected
     * mandatory element are part of the current step.
     *
     * @return list<array{field: string, affectedFields: list<string>, map: array<string, list<string>>}>
     */
    private function getRulesOfCurrentPage(FormDefinition $formDefinition, ?Page $page): array
    {
        $rules = $this->getRules($formDefinition);
        if ($rules === [] || $page === null) {
            return [];
        }
        $mandatoryByIdentifier = [];
        foreach ($page->getElementsRecursively() as $element) {
            $mandatoryByIdentifier[$element->getIdentifier()] = $element->isRequired();
        }
        $result = [];
        foreach ($rules as $rule) {
            $affectedFields = array_values(array_filter(
                $rule->affectedFields,
                static fn(string $identifier): bool => $mandatoryByIdentifier[$identifier] ?? false,
            ));
            if ($affectedFields === [] || !isset($mandatoryByIdentifier[$rule->field])) {
                continue;
            }
            $result[] = ['field' => $rule->field, 'affectedFields' => $affectedFields, 'map' => $rule->map];
        }
        return $result;
    }
}
