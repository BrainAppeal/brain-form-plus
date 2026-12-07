<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tests\Unit\ConditionalMandatory;

use BrainAppeal\FormPlus\ConditionalMandatory\ConditionalMandatoryRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConditionalMandatoryRuleTest extends TestCase
{
    public function testCheckboxRuleInPowermailNotation(): void
    {
        $rule = ConditionalMandatoryRule::fromArray([
            'marker' => 'rueckrufvereinbaren',
            'affectedFields' => 'telefon',
            'map' => [1 => 'telefon'],
        ]);

        self::assertNotNull($rule);
        self::assertSame('rueckrufvereinbaren', $rule->field);
        self::assertSame(['telefon'], $rule->mandatoryFields('1'));
        self::assertSame([], $rule->optionalFields('1'));
        // unchecked: the hidden field of the checkbox submits an empty string
        self::assertSame(['telefon'], $rule->optionalFields(''));
        self::assertSame(['telefon'], $rule->optionalFields(null));
    }

    /**
     * @return array<string, array{mixed, list<string>}>
     */
    public static function choiceValues(): array
    {
        return [
            'mapped value' => ['local', ['address', 'zip']],
            'mapped value without fields' => ['online', []],
            'unmapped value uses default' => ['other', ['address', 'zip', 'city']],
            'no value uses default' => [null, ['address', 'zip', 'city']],
            'several values are combined' => [['online', 'local', ''], ['address', 'zip']],
        ];
    }

    /**
     * @param list<string> $expectedMandatoryFields
     */
    #[DataProvider('choiceValues')]
    public function testMandatoryFieldsOfChoice(mixed $value, array $expectedMandatoryFields): void
    {
        $rule = ConditionalMandatoryRule::fromArray([
            'field' => 'locality',
            'affectedFields' => ['address', 'zip', 'city'],
            'map' => [
                'local' => ['address', 'zip'],
                'online' => [],
                '__default' => 'address, zip, city',
            ],
        ]);

        self::assertNotNull($rule);
        self::assertSame($expectedMandatoryFields, $rule->mandatoryFields($value));
        self::assertSame(
            array_values(array_diff(['address', 'zip', 'city'], $expectedMandatoryFields)),
            $rule->optionalFields($value),
        );
    }

    public function testEntryForEmptyValueWinsOverDefault(): void
    {
        $rule = ConditionalMandatoryRule::fromArray([
            'field' => 'newsletter',
            'affectedFields' => ['email'],
            'map' => ['0' => [], '__default' => ['email']],
        ]);

        self::assertNotNull($rule);
        self::assertSame([], $rule->mandatoryFields(null));
        self::assertSame(['email'], $rule->mandatoryFields('1'));
    }

    public function testIncompleteConfigurationIsIgnored(): void
    {
        self::assertNull(ConditionalMandatoryRule::fromArray(['field' => 'a']));
        self::assertNull(ConditionalMandatoryRule::fromArray(['affectedFields' => 'b']));
        self::assertSame([], ConditionalMandatoryRule::listFromConfiguration(null));
        self::assertCount(1, ConditionalMandatoryRule::listFromConfiguration([
            'valid' => ['field' => 'a', 'affectedFields' => ['b']],
            'invalid' => ['field' => 'a'],
            'scalar' => 'x',
        ]));
    }
}
