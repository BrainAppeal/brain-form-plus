<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Tests\Unit\Mapping;

use BrainAppeal\FormStorage\Mapping\ElementMapper;
use PHPUnit\Framework\TestCase;

final class ElementMapperTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function textElement(): array
    {
        return [
            'identifier' => 'telefon',
            'type' => 'Text',
            'label' => 'Telefon',
            'defaultValue' => '0621',
            'properties' => [
                'fluidAdditionalAttributes' => ['placeholder' => '+49 ...', 'required' => 'required'],
                'elementDescription' => 'Optional',
                'containerClassAttribute' => 'form-element col-md-6',
                'validationErrorMessages' => [['code' => 1221560910, 'message' => 'Pflicht']],
            ],
            'validators' => [['identifier' => 'NotEmpty'], ['identifier' => 'StringLength', 'options' => ['minimum' => 2, 'maximum' => 8]]],
            'renderingOptions' => ['enabled' => true],
            'variants' => [['identifier' => 'v1', 'condition' => 'traverse(formValues, "x") == "y"', 'renderingOptions' => ['enabled' => false]]],
        ];
    }

    public function testTextElementIsSplitIntoColumnsAndRest(): void
    {
        $mapped = (new ElementMapper())->toRow($this->textElement());

        self::assertSame('telefon', $mapped['row']['identifier']);
        self::assertSame('Text', $mapped['row']['type']);
        self::assertSame('Telefon', $mapped['row']['label']);
        self::assertSame('0621', $mapped['row']['default_value']);
        self::assertSame('+49 ...', $mapped['row']['placeholder']);
        self::assertSame('Optional', $mapped['row']['element_description']);
        self::assertSame([['code' => 1221560910, 'message' => 'Pflicht']], $mapped['messages']);
        self::assertSame([], $mapped['options']);
        self::assertSame([], $mapped['children']);
        self::assertSame(
            ['properties' => ['fluidAdditionalAttributes' => ['required' => 'required'], 'containerClassAttribute' => 'form-element col-md-6'], 'renderingOptions' => ['enabled' => true]],
            json_decode($mapped['row']['configuration'], true)
        );
        self::assertSame($this->textElement()['validators'], json_decode($mapped['row']['validators'], true));
        self::assertSame($this->textElement()['variants'], json_decode($mapped['row']['variants'], true));
    }

    public function testRoundTripIsLossless(): void
    {
        $mapper = new ElementMapper();
        $element = $this->textElement();

        $mapped = $mapper->toRow($element);
        $rebuilt = $mapper->toArray($mapped['row'], $mapped['options'], $mapped['messages'], $mapped['children']);

        self::assertEquals($element, $rebuilt);
    }

    public function testOptionsBecomeRowsAndMapAgain(): void
    {
        $mapper = new ElementMapper();
        $element = [
            'identifier' => 'standort',
            'type' => 'RadioButton',
            'label' => 'Standort',
            'properties' => ['options' => ['ma' => 'Mannheim', 'remote' => 'Remote'], 'fieldsetClassAttribute' => 'x'],
            'defaultValue' => 'ma',
        ];

        $mapped = $mapper->toRow($element);
        self::assertSame([['value' => 'ma', 'label' => 'Mannheim'], ['value' => 'remote', 'label' => 'Remote']], $mapped['options']);

        $rebuilt = $mapper->toArray($mapped['row'], $mapped['options'], $mapped['messages'], []);
        self::assertEquals($element, $rebuilt);
    }

    public function testArrayDefaultValueStaysInConfiguration(): void
    {
        $mapper = new ElementMapper();
        $element = ['identifier' => 'multi', 'type' => 'MultiSelect', 'defaultValue' => ['a', 'b'], 'properties' => ['options' => ['a' => 'A', 'b' => 'B']]];

        $mapped = $mapper->toRow($element);

        self::assertSame('', $mapped['row']['default_value']);
        self::assertEquals($element, $mapper->toArray($mapped['row'], $mapped['options'], [], []));
    }

    public function testFormAndPagesExtractButtonLabelsAndChildren(): void
    {
        $mapper = new ElementMapper();
        $form = [
            'type' => 'Form',
            'identifier' => 'kontakt',
            'label' => 'Kontakt',
            'prototypeName' => 'standard',
            'renderingOptions' => ['submitButtonLabel' => 'Absenden', 'honeypot' => ['enable' => true]],
            'renderables' => [
                ['identifier' => 'page-1', 'type' => 'Page', 'label' => 'Seite 1', 'renderingOptions' => ['nextButtonLabel' => 'Weiter', 'previousButtonLabel' => 'Zurück'], 'renderables' => [
                    ['identifier' => 'name', 'type' => 'Text', 'label' => 'Name'],
                ]],
                ['identifier' => 'summarypage', 'type' => 'SummaryPage', 'label' => 'Zusammenfassung'],
            ],
        ];

        $mapped = $mapper->toRow($form);
        self::assertSame('Absenden', $mapped['row']['submit_button_label']);
        self::assertSame(['prototypeName' => 'standard', 'renderingOptions' => ['honeypot' => ['enable' => true]]], json_decode($mapped['row']['configuration'], true));
        self::assertCount(2, $mapped['children']);

        $page = $mapper->toRow($mapped['children'][0]);
        self::assertSame('Weiter', $page['row']['next_button_label']);
        self::assertSame('Zurück', $page['row']['previous_button_label']);
        self::assertSame('{}', $page['row']['configuration']);

        $rebuiltPage = $mapper->toArray($page['row'], [], [], [['identifier' => 'name', 'type' => 'Text', 'label' => 'Name']]);
        self::assertEquals($mapped['children'][0], $rebuiltPage);

        $rebuiltSummary = $mapper->toArray($mapper->toRow($mapped['children'][1])['row'], [], [], []);
        self::assertEquals($mapped['children'][1], $rebuiltSummary);
        self::assertArrayNotHasKey('renderables', $rebuiltSummary);
    }

    public function testEmptyFieldsetStillHasRenderables(): void
    {
        $mapper = new ElementMapper();

        $rebuilt = $mapper->toArray(['identifier' => 'fs', 'type' => 'Fieldset', 'label' => '', 'configuration' => '{}'], [], [], []);

        self::assertSame(['identifier' => 'fs', 'type' => 'Fieldset', 'renderables' => []], $rebuilt);
    }
}
