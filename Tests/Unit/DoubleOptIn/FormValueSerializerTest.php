<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tests\Unit\DoubleOptIn;

use BrainAppeal\FormPlus\DoubleOptIn\FormValueSerializer;
use BrainAppeal\FormPlus\DoubleOptIn\OptInRepository;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

final class FormValueSerializerTest extends TestCase
{
    public function testScalarsArraysAndDatesSurviveTheJsonRoundTrip(): void
    {
        $serializer = new FormValueSerializer($this->createStub(ResourceFactory::class));
        $values = [
            'email' => 'a@example.org',
            'newsletter' => '1',
            'topics' => ['a', 'b'],
            'empty' => null,
            'birthday' => new \DateTime('2000-02-03T00:00:00+01:00'),
            'unsupported' => new \stdClass(),
        ];

        $json = json_encode($serializer->serialize($values), JSON_THROW_ON_ERROR);
        $restored = $serializer->unserialize(json_decode($json, true, 512, JSON_THROW_ON_ERROR));

        self::assertSame('a@example.org', $restored['email']);
        self::assertSame('1', $restored['newsletter']);
        self::assertSame(['a', 'b'], $restored['topics']);
        self::assertArrayNotHasKey('empty', $restored);
        self::assertInstanceOf(\DateTime::class, $restored['birthday']);
        self::assertSame('2000-02-03', $restored['birthday']->format('Y-m-d'));
        self::assertArrayNotHasKey('unsupported', $restored);
    }

    public function testUploadedFilesAreRestoredAsFileReferencesOfExtForm(): void
    {
        $storage = $this->createStub(ResourceStorage::class);
        $storage->method('getUid')->willReturn(1);
        $file = $this->createStub(File::class);
        $file->method('getStorage')->willReturn($storage);
        $file->method('getIdentifier')->willReturn('/user_upload/cv.pdf');
        $file->method('getUid')->willReturn(42);
        $coreFileReference = $this->createStub(CoreFileReference::class);
        $resourceFactory = $this->createMock(ResourceFactory::class);
        $resourceFactory->expects(self::exactly(2))
            ->method('getFileObjectFromCombinedIdentifier')
            ->with('1:/user_upload/cv.pdf')
            ->willReturn($file);
        $resourceFactory->expects(self::exactly(2))
            ->method('createFileReferenceObject')
            ->with(self::callback(static fn(array $data): bool => $data['uid_local'] === 42))
            ->willReturn($coreFileReference);
        $serializer = new FormValueSerializer($resourceFactory);
        $files = new ObjectStorage();
        $files->attach($file);

        $serialized = $serializer->serialize(['cv' => $file, 'attachments' => $files]);
        $restored = $serializer->unserialize(json_decode(json_encode($serialized, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertSame(['__formPlusType' => 'file', 'identifier' => '1:/user_upload/cv.pdf'], $serialized['cv']);
        self::assertInstanceOf(FileReference::class, $restored['cv']);
        self::assertSame($coreFileReference, $restored['cv']->getOriginalResource());
        self::assertInstanceOf(ObjectStorage::class, $restored['attachments']);
        self::assertCount(1, $restored['attachments']);
    }

    public function testOnlyTheHashOfATokenIsStored(): void
    {
        $token = bin2hex(random_bytes(32));

        self::assertSame(64, strlen(OptInRepository::hashToken($token)));
        self::assertNotSame($token, OptInRepository::hashToken($token));
        self::assertSame(OptInRepository::hashToken($token), OptInRepository::hashToken($token));
    }
}
