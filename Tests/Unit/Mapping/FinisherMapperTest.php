<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tests\Unit\Mapping;

use BrainAppeal\FormPlus\Mapping\FinisherMapper;
use PHPUnit\Framework\TestCase;

final class FinisherMapperTest extends TestCase
{
    public function testSubjectAndMessageGetColumnsAndRoundTrip(): void
    {
        $mapper = new FinisherMapper();
        $finisher = [
            'identifier' => 'EmailToReceiver',
            'options' => [
                'subject' => 'Anfrage',
                'recipients' => ['a@b.test' => 'Team'],
                'senderAddress' => 'noreply@b.test',
                'addHtmlPart' => true,
                'message' => '<p>Hallo</p>{formValues}',
            ],
        ];

        $row = $mapper->toRow($finisher);
        self::assertSame('Anfrage', $row['subject']);
        self::assertSame('<p>Hallo</p>{formValues}', $row['message']);
        self::assertSame(['options' => ['recipients' => ['a@b.test' => 'Team'], 'senderAddress' => 'noreply@b.test', 'addHtmlPart' => true]], json_decode($row['options'], true));

        $rebuilt = $mapper->toArray($row);
        self::assertSame('EmailToReceiver', $rebuilt['identifier']);
        self::assertEquals($finisher['options'], $rebuilt['options']);
    }

    public function testPendingMessageOfDoubleOptInGetsItsOwnColumn(): void
    {
        $mapper = new FinisherMapper();
        $finisher = [
            'identifier' => 'DoubleOptIn',
            'options' => ['recipientAddress' => '{email}', 'subject' => 'Bitte bestätigen', 'pendingMessage' => '<p>Mail ist unterwegs</p>'],
        ];

        $row = $mapper->toRow($finisher);

        self::assertSame('<p>Mail ist unterwegs</p>', $row['pending_message']);
        self::assertSame(['options' => ['recipientAddress' => '{email}']], json_decode($row['options'], true));
        self::assertEquals($finisher['options'], $mapper->toArray($row)['options']);
    }

    public function testFinisherWithoutOptions(): void
    {
        $mapper = new FinisherMapper();

        $row = $mapper->toRow(['identifier' => 'DeleteUploads']);

        self::assertSame('{}', $row['options']);
        self::assertSame(['identifier' => 'DeleteUploads', 'options' => []], $mapper->toArray($row));
    }
}
