<?php

declare(strict_types=1);

namespace BrainAppeal\FormPlus\Tests\Unit\Utility;

use BrainAppeal\FormPlus\Utility\HtmlToText;
use PHPUnit\Framework\TestCase;

final class HtmlToTextTest extends TestCase
{
    public function testBlocksAndLineBreaksBecomeNewLines(): void
    {
        self::assertSame(
            "Hallo,\n\nvielen Dank.\nBis bald &amp; viele Grüße\n\n- a\n- b",
            HtmlToText::convert('<p>Hallo,</p><p>vielen Dank.<br>Bis bald &amp;amp; viele&nbsp;Grüße</p><ul><li>a</li><li>b</li></ul>'),
        );
    }

    public function testOnlyAbsoluteLinkUrlsAreKept(): void
    {
        self::assertSame(
            'Seite (https://example.org/?a=1&b=2), intern, a@example.org, https://example.org/?a=1&b=2',
            HtmlToText::convert(
                '<p><a href="https://example.org/?a=1&amp;b=2">Seite</a>, <a href="t3://page?uid=1">intern</a>, '
                . '<a href="mailto:a@example.org">a@example.org</a>, '
                . '<a href="https://example.org/?a=1&amp;b=2">https://example.org/?a=1&amp;b=2</a></p>'
            ),
        );
    }
}
