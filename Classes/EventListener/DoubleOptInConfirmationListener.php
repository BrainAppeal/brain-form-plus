<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\EventListener;

use BrainAppeal\FormPlus\Domain\Finishers\DoubleOptInFinisher;
use BrainAppeal\FormPlus\DoubleOptIn\FormValueSerializer;
use BrainAppeal\FormPlus\DoubleOptIn\OptInConfirmation;
use BrainAppeal\FormPlus\DoubleOptIn\OptInConfirmationRegistry;
use BrainAppeal\FormPlus\DoubleOptIn\OptInRepository;
use BrainAppeal\FormPlus\DoubleOptIn\OptInStatus;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Event\AfterCurrentPageIsResolvedEvent;

/**
 * Double opt-in, second part: a form is opened with the confirmation link of the mail
 * (query parameters tx_formplus_optin[form] and tx_formplus_optin[token]) or, with the finisher
 * option "confirmWithButton", the confirm button of that page is pressed (POST with
 * tx_formplus_optin[confirm]).
 *
 * The stored form values are restored and the form is switched to "after the last step", so
 * EXT:form runs the finishers instead of rendering the first step. The DoubleOptInFinisher then
 * marks the submission as confirmed and lets the following finishers do their work, or it shows
 * a message for an invalid, expired or already used link.
 */
final readonly class DoubleOptInConfirmationListener
{
    public function __construct(
        private OptInRepository $repository,
        private OptInConfirmationRegistry $registry,
        private FormValueSerializer $serializer,
    ) {}

    #[AsEventListener('brain-form-plus/double-opt-in-confirmation')]
    public function __invoke(AfterCurrentPageIsResolvedEvent $event): void
    {
        $request = $event->request;
        $formRuntime = $event->formRuntime;
        $parameters = $request->getQueryParams()[DoubleOptInFinisher::PARAMETER] ?? null;
        // POST: only the confirm button of the finisher option "confirmWithButton", not a form submission
        $body = $request->getParsedBody();
        $explicit = $request->getMethod() === 'POST'
            && is_array($body)
            && (string)($body[DoubleOptInFinisher::PARAMETER]['confirm'] ?? '') === '1';
        if (
            ($request->getMethod() !== 'GET' && !$explicit)
            || !is_array($parameters)
            || ($parameters['form'] ?? null) !== $formRuntime->getIdentifier()
            || !$this->hasDoubleOptInFinisher($formRuntime->getFormDefinition())
        ) {
            return;
        }
        $token = is_string($parameters['token'] ?? null) ? $parameters['token'] : '';
        $row = $this->repository->findByToken($token, $formRuntime->getIdentifier());
        if ($row === null) {
            $confirmation = new OptInConfirmation(OptInStatus::Invalid);
        } elseif ((int)$row['confirmed'] > 0) {
            $confirmation = new OptInConfirmation(OptInStatus::AlreadyConfirmed, (int)$row['uid']);
        } elseif ((int)$row['valid_until'] < time()) {
            $confirmation = new OptInConfirmation(OptInStatus::Expired, (int)$row['uid']);
        } else {
            $confirmation = new OptInConfirmation(OptInStatus::Confirmable, (int)$row['uid'], $explicit);
            foreach ($this->serializer->unserialize($this->decode((string)$row['form_values'])) as $identifier => $value) {
                $formRuntime->getFormState()?->setFormValue($identifier, $value);
            }
        }
        $this->registry->set($formRuntime, $confirmation);
        // no current step = the form is finished: FormRuntime::render() invokes the finishers
        $event->currentPage = null;
    }

    private function hasDoubleOptInFinisher(FormDefinition $formDefinition): bool
    {
        foreach ($formDefinition->getFinishers() as $finisher) {
            if ($finisher instanceof DoubleOptInFinisher) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        try {
            $values = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        return is_array($values) ? $values : [];
    }
}
