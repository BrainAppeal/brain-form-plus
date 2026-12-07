<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\EventListener;

use BrainAppeal\FormPlus\Service\ExtensionSettings;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;

/**
 * Extension setting "mailSenderAddress": all mails of the email finishers are sent from one
 * address, whatever the form (or an editor in the plugin) configured. The configured sender
 * is kept as reply-to address unless the finisher has one.
 *
 * The DoubleOptInFinisher applies the same setting to its mail.
 */
final readonly class MailSenderOverrideListener
{
    public function __construct(
        private ExtensionSettings $settings,
    ) {}

    #[AsEventListener('brain-form-plus/mail-sender-override')]
    public function __invoke(BeforeEmailFinisherInitializedEvent $event): void
    {
        $senderAddress = $this->settings->getMailSenderAddress();
        if ($senderAddress === '') {
            return;
        }
        $options = $event->getOptions();
        $configuredAddress = is_string($options['senderAddress'] ?? null) ? trim($options['senderAddress']) : '';
        if (
            $configuredAddress !== ''
            && strcasecmp($configuredAddress, $senderAddress) !== 0
            && empty($options['replyToRecipients'])
        ) {
            $options['replyToRecipients'] = [$configuredAddress => (string)($options['senderName'] ?? '')];
        }
        $options['senderAddress'] = $senderAddress;
        if ($this->settings->getMailSenderName() !== '') {
            $options['senderName'] = $this->settings->getMailSenderName();
        }
        $event->setOptions($options);
    }
}
