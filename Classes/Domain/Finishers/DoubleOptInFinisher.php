<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Domain\Finishers;

use BrainAppeal\FormPlus\DoubleOptIn\FormValueSerializer;
use BrainAppeal\FormPlus\DoubleOptIn\OptInConfirmationRegistry;
use BrainAppeal\FormPlus\DoubleOptIn\OptInRepository;
use BrainAppeal\FormPlus\DoubleOptIn\OptInStatus;
use BrainAppeal\FormPlus\Service\ExtensionSettings;
use BrainAppeal\FormPlus\Utility\HtmlToText;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\TemplatedEmailFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\ViewHelpers\RenderRenderableViewHelper;

/**
 * Double opt-in: the finishers after this one only run after the user has confirmed the
 * submission with the link of a mail. Has to be the first finisher of the form.
 *
 * First run (form submitted): stores the form values (table tx_formplus_optin), sends the mail
 * with the confirmation link, shows "pendingMessage" and cancels the remaining finishers.
 *
 * Second run (confirmation link opened, see DoubleOptInConfirmationListener): marks the
 * submission as confirmed and continues with the remaining finishers. For invalid, expired or
 * already used links a message is shown instead.
 *
 * Options:
 *
 * - recipientAddress (mandatory): address the confirmation mail is sent to, e.g. "{email}"
 * - recipientName
 * - senderAddress (mandatory), senderName
 * - subject (mandatory)
 * - message: mail text (HTML). "{confirmationLink}" is replaced by the link; without this
 *   placeholder the link follows the text. Form values can be used ("{name}").
 * - validityPeriod: hours the link is valid (default 48)
 * - confirmWithButton: the link opens a page with a confirm button instead of confirming at once
 *   (protection against mail scanners that open links); text: confirmationRequiredMessage
 * - pendingMessage: text shown after the form was submitted
 * - alreadyConfirmedMessage, expiredMessage, invalidMessage: texts for links that cannot be used
 * - addHtmlPart, title, templateName, messageTemplateName, templateRootPaths, layoutRootPaths,
 *   partialRootPaths, variables
 *
 * Texts that are not set come from EXT:brain_form_plus/Resources/Private/Language/locallang.xlf.
 *
 * Scope: frontend
 */
final class DoubleOptInFinisher extends AbstractFinisher
{
    public const PARAMETER = 'tx_formplus_optin';
    private const LINK_PLACEHOLDER = '{confirmationLink}';
    private const LINK_MARKER = '###FORMPLUS_CONFIRMATION_LINK###';
    private const LANGUAGE_FILE = 'LLL:EXT:brain_form_plus/Resources/Private/Language/locallang.xlf:doubleOptIn.';

    /**
     * @var array<string, mixed>
     */
    protected $defaultOptions = [
        'recipientName' => '',
        'senderName' => '',
        'addHtmlPart' => true,
        'validityPeriod' => 48,
        'templateName' => 'Mail',
        'messageTemplateName' => 'Message',
    ];

    public function __construct(
        private readonly OptInRepository $repository,
        private readonly OptInConfirmationRegistry $registry,
        private readonly FormValueSerializer $serializer,
        private readonly TemplatedEmailFactory $templatedEmailFactory,
        private readonly MailerInterface $mailer,
        private readonly ViewFactoryInterface $frontendViewFactory,
        private readonly ExtensionSettings $settings,
    ) {}

    protected function executeInternal(): ?string
    {
        $formRuntime = $this->finisherContext->getFormRuntime();
        $confirmation = $this->registry->get($formRuntime);
        if ($confirmation === null) {
            $this->requestConfirmation($formRuntime);
            $this->finisherContext->cancel();
            return $this->renderMessage('pending', $formRuntime);
        }
        $status = $confirmation->status;
        if ($status === OptInStatus::Confirmable && !$confirmation->explicit && $this->isOptionEnabled('confirmWithButton')) {
            // the link was opened (possibly by a mail scanner): the user has to press the button
            $this->finisherContext->cancel();
            return $this->renderMessage('confirmationRequired', $formRuntime);
        }
        if ($status === OptInStatus::Confirmable && !$this->repository->confirm($confirmation->uid)) {
            // confirmed by a parallel request in the meantime
            $status = OptInStatus::AlreadyConfirmed;
        }
        if ($status === OptInStatus::Confirmable) {
            // confirmed: the following finishers process the restored form values
            return null;
        }
        $this->finisherContext->cancel();
        return $this->renderMessage($status->value, $formRuntime);
    }

    /**
     * Stores the submission and sends the mail with the confirmation link.
     */
    private function requestConfirmation(FormRuntime $formRuntime): void
    {
        $request = $this->finisherContext->getRequest();
        $recipientAddress = trim((string)$this->parseOptionAsString('recipientAddress'));
        $senderAddress = trim((string)$this->parseOptionAsString('senderAddress'));
        $senderName = (string)$this->parseOptionAsString('senderName', true);
        if ($this->settings->getMailSenderAddress() !== '') {
            // extension setting "mailSenderAddress": one sender for all mails
            $senderAddress = $this->settings->getMailSenderAddress();
            $senderName = $this->settings->getMailSenderName() ?: $senderName;
        }
        $subject = trim((string)$this->parseOptionAsString('subject', true));
        if (!GeneralUtility::validEmail($recipientAddress)) {
            throw new FinisherException('The option "recipientAddress" of the DoubleOptInFinisher must resolve to a valid email address.', 1795780001);
        }
        if (!GeneralUtility::validEmail($senderAddress)) {
            throw new FinisherException('The option "senderAddress" must be set for the DoubleOptInFinisher.', 1795780002);
        }
        if ($subject === '') {
            throw new FinisherException('The option "subject" must be set for the DoubleOptInFinisher.', 1795780003);
        }

        $validityPeriod = max(1, (int)$this->parseOption('validityPeriod'));
        $token = bin2hex(random_bytes(32));
        $this->repository->add(
            (int)($request->getAttribute('frontend.page.information')?->getId() ?? 0),
            $formRuntime->getIdentifier(),
            (string)$formRuntime->getFormDefinition()->getPersistenceIdentifier(),
            $token,
            $recipientAddress,
            $this->serializer->serialize($this->getSubmittedValues($formRuntime)),
            time() + $validityPeriod * 3600,
        );
        $confirmationUrl = $this->buildConfirmationUrl($formRuntime, $token);

        // the placeholder of the link is no form value: protect it from the placeholder replacement
        $message = (string)($this->options['message'] ?? '');
        if (trim(strip_tags($message)) === '') {
            $message = '<p>' . htmlspecialchars($this->translate('mail.message')) . '</p>';
        }
        $this->options['message'] = str_replace(self::LINK_PLACEHOLDER, self::LINK_MARKER, $message);
        $message = (string)$this->parseOptionAsString('message', true);
        // see EmailFinisher: no whitespace between tags, parseFunc would turn it into blank lines
        $message = (string)preg_replace('/>\s+</', '><', $message);
        $linkInMessage = str_contains($message, self::LINK_MARKER);
        $escapedUrl = htmlspecialchars($confirmationUrl);

        $addHtmlPart = $this->parseOption('addHtmlPart');
        $mail = $this->templatedEmailFactory->createWithOverrides(
            is_array($this->options['templateRootPaths'] ?? null) ? $this->options['templateRootPaths'] : [],
            is_array($this->options['layoutRootPaths'] ?? null) ? $this->options['layoutRootPaths'] : [],
            is_array($this->options['partialRootPaths'] ?? null) ? $this->options['partialRootPaths'] : [],
            $request,
        );
        $mail
            ->setTemplate((string)$this->parseOption('templateName'))
            ->from(new Address($senderAddress, $senderName))
            ->to(new Address($recipientAddress, (string)$this->parseOptionAsString('recipientName', true)))
            ->subject($subject)
            ->format($addHtmlPart === false || $addHtmlPart === '0' ? FluidEmail::FORMAT_PLAIN : FluidEmail::FORMAT_BOTH)
            ->assignMultiple([
                'title' => (string)$this->parseOptionAsString('title', true) ?: $subject,
                'form' => $formRuntime,
                'finisherVariableProvider' => $this->finisherContext->getFinisherVariableProvider(),
                'confirmationUrl' => $confirmationUrl,
                'linkInMessage' => $linkInMessage,
                'message' => str_replace(self::LINK_MARKER, '<a href="' . $escapedUrl . '">' . $escapedUrl . '</a>', $message),
                'messageText' => HtmlToText::convert(str_replace(self::LINK_MARKER, $escapedUrl, $message)),
                'validityPeriod' => $validityPeriod,
            ]);
        if (is_array($this->options['variables'] ?? null)) {
            $mail->assignMultiple($this->options['variables']);
        }
        $mail->getViewHelperVariableContainer()->addOrUpdate(RenderRenderableViewHelper::class, 'formRuntime', $formRuntime);

        try {
            $this->mailer->send($mail);
        } catch (TransportExceptionInterface $e) {
            throw new FinisherException('Failed to send the double opt-in mail: ' . $e->getMessage(), 1795780004, $e);
        }
    }

    /**
     * Values of the form elements; the honeypot field is not part of the submission.
     *
     * @return array<string, mixed>
     */
    private function getSubmittedValues(FormRuntime $formRuntime): array
    {
        $values = [];
        foreach ($this->finisherContext->getFormValues() as $identifier => $value) {
            $element = $formRuntime->getFormDefinition()->getElementByIdentifier((string)$identifier);
            if ($element !== null && $element->getType() !== 'Honeypot') {
                $values[(string)$identifier] = $value;
            }
        }
        return $values;
    }

    /**
     * URL of the current request (the "perform" action of the form plugin, a valid cHash
     * included) plus the parameters of the confirmation, which are excluded from the cHash.
     */
    private function buildConfirmationUrl(FormRuntime $formRuntime, string $token): string
    {
        $uri = $this->finisherContext->getRequest()->getUri();
        $query = [];
        parse_str($uri->getQuery(), $query);
        $query[self::PARAMETER] = ['form' => $formRuntime->getIdentifier(), 'token' => $token];
        return (string)$uri
            ->withQuery(http_build_query($query, '', '&', PHP_QUERY_RFC3986))
            ->withFragment($formRuntime->getIdentifier());
    }

    /**
     * Text shown instead of the form: "pending" after the submission, "confirmationRequired" with
     * the confirm button, otherwise the reason why a confirmation link cannot be used (value of
     * OptInStatus).
     */
    private function renderMessage(string $status, FormRuntime $formRuntime): string
    {
        $message = (string)$this->parseOptionAsString($status . 'Message', true);
        if (trim(strip_tags($message)) === '') {
            $message = '<p>' . htmlspecialchars($this->translate($status . 'Message')) . '</p>';
        }
        $view = $this->frontendViewFactory->create(new ViewFactoryData(
            templateRootPaths: is_array($this->options['templateRootPaths'] ?? null) ? $this->options['templateRootPaths'] : [],
            partialRootPaths: is_array($this->options['partialRootPaths'] ?? null) ? $this->options['partialRootPaths'] : [],
            layoutRootPaths: is_array($this->options['layoutRootPaths'] ?? null) ? $this->options['layoutRootPaths'] : [],
            request: $this->finisherContext->getRequest(),
        ));
        if ($view instanceof FluidViewAdapter) {
            $view->getRenderingContext()->getViewHelperVariableContainer()
                ->addOrUpdate(RenderRenderableViewHelper::class, 'formRuntime', $formRuntime);
        }
        if (is_array($this->options['variables'] ?? null)) {
            $view->assignMultiple($this->options['variables']);
        }
        $view->assignMultiple([
            'form' => $formRuntime,
            'status' => $status,
            'message' => $message,
            // "confirmationRequired": the button posts to the URL of the confirmation link
            'confirmationUrl' => (string)$this->finisherContext->getRequest()->getUri(),
            'confirmationParameter' => self::PARAMETER . '[confirm]',
        ]);
        return $view->render((string)$this->parseOption('messageTemplateName'));
    }

    private function isOptionEnabled(string $optionName): bool
    {
        $value = $this->parseOption($optionName);
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    private function parseOptionAsString(string $optionName, bool $displayValue = false): string
    {
        $value = $displayValue ? $this->parseOptionAsDisplayValue($optionName) : $this->parseOption($optionName);
        return is_scalar($value) ? (string)$value : '';
    }

    private function translate(string $key): string
    {
        $languageKey = (string)($this->options['translation']['language'] ?? '');
        return (string)LocalizationUtility::translate(
            self::LANGUAGE_FILE . $key,
            null,
            null,
            $languageKey !== '' && $languageKey !== 'default' ? $languageKey : null,
            $this->finisherContext->getRequest(),
        );
    }
}
