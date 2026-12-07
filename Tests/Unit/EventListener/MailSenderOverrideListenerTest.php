<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tests\Unit\EventListener;

use BrainAppeal\FormPlus\EventListener\MailSenderOverrideListener;
use BrainAppeal\FormPlus\Service\ExtensionSettings;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;

final class MailSenderOverrideListenerTest extends TestCase
{
    /**
     * @param array<string, string> $configuration
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function dispatch(array $configuration, array $options): array
    {
        $extensionConfiguration = $this->createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturnCallback(
            static fn(string $extension, string $key = ''): string => $configuration[$key] ?? ''
        );
        $event = new BeforeEmailFinisherInitializedEvent($this->createStub(FinisherContext::class), $options);
        (new MailSenderOverrideListener(new ExtensionSettings($extensionConfiguration)))($event);
        return $event->getOptions();
    }

    public function testWithoutSettingTheOptionsAreUntouched(): void
    {
        $options = ['senderAddress' => 'form@site.test', 'senderName' => 'Form'];

        self::assertSame($options, $this->dispatch([], $options));
        self::assertSame($options, $this->dispatch(['mailSenderAddress' => 'not an address'], $options));
    }

    public function testConfiguredSenderBecomesReplyTo(): void
    {
        $options = $this->dispatch(
            ['mailSenderAddress' => 'noreply@site.test', 'mailSenderName' => 'Site'],
            ['senderAddress' => '{email}', 'senderName' => '{name}', 'subject' => 'x'],
        );

        self::assertSame('noreply@site.test', $options['senderAddress']);
        self::assertSame('Site', $options['senderName']);
        self::assertSame(['{email}' => '{name}'], $options['replyToRecipients']);
    }

    public function testExistingReplyToAndSenderNameAreKept(): void
    {
        $options = $this->dispatch(
            ['mailSenderAddress' => 'noreply@site.test'],
            ['senderAddress' => 'form@site.test', 'senderName' => 'Form', 'replyToRecipients' => ['user@site.test' => 'User']],
        );

        self::assertSame('noreply@site.test', $options['senderAddress']);
        self::assertSame('Form', $options['senderName']);
        self::assertSame(['user@site.test' => 'User'], $options['replyToRecipients']);
    }
}
