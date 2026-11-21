<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Tests\Unit\Mapping;

use BrainAppeal\FormStorage\Mapping\FinisherMapper;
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

    public function testFinisherWithoutOptions(): void
    {
        $mapper = new FinisherMapper();

        $row = $mapper->toRow(['identifier' => 'DeleteUploads']);

        self::assertSame('{}', $row['options']);
        self::assertSame(['identifier' => 'DeleteUploads', 'options' => []], $mapper->toArray($row));
    }
}
