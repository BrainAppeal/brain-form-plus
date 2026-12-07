<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tests\Unit\Service;

use BrainAppeal\FormPlus\Service\ExtensionSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

final class ExtensionSettingsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function uploadSizes(): array
    {
        return [
            'megabytes' => ['20M', '20M'],
            'lower case with space' => ['500 k', '500K'],
            'bytes without unit' => ['1048576', '1048576'],
            'empty' => ['', ''],
            'zero' => ['0', ''],
            'no size' => ['big', ''],
        ];
    }

    #[DataProvider('uploadSizes')]
    public function testUploadMaxFileSizeIsNormalized(string $configured, string $expected): void
    {
        $extensionConfiguration = $this->createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($configured);

        self::assertSame($expected, (new ExtensionSettings($extensionConfiguration))->getUploadMaxFileSize());
    }

    public function testMissingConfigurationMeansNoOverride(): void
    {
        $extensionConfiguration = $this->createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(new \RuntimeException('not configured'));
        $settings = new ExtensionSettings($extensionConfiguration);

        self::assertSame('', $settings->getMailSenderAddress());
        self::assertSame('', $settings->getMailSenderName());
        self::assertSame('', $settings->getUploadMaxFileSize());
    }
}
