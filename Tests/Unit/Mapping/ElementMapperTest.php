<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Tests\Unit\Mapping;

use BrainAppeal\FormPlus\Mapping\ElementMapper;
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
                'fluidAdditionalAttributes' => ['placeholder' => '+49 ...', 'required' => 'required', 'autocomplete' => 'section-privat home tel'],
                'elementDescription' => 'Optional',
                'containerClassAttribute' => 'form-element col-md-6',
                'cssClass' => 'col-md-6',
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
        self::assertSame('col-md-6', $mapped['row']['css_class']);
        self::assertSame(1, $mapped['row']['mandatory']);
        self::assertSame('tel', $mapped['row']['autocomplete_token']);
        self::assertSame('privat', $mapped['row']['autocomplete_section']);
        self::assertSame('', $mapped['row']['autocomplete_type']);
        self::assertSame('home', $mapped['row']['autocomplete_purpose']);
        self::assertSame([['code' => 1221560910, 'message' => 'Pflicht']], $mapped['messages']);
        self::assertSame([], $mapped['options']);
        self::assertSame([], $mapped['children']);
        // required attribute, autocomplete and cssClass are represented by columns; containerClassAttribute stays
        self::assertSame(
            ['properties' => ['containerClassAttribute' => 'form-element col-md-6'], 'renderingOptions' => ['enabled' => true]],
            json_decode($mapped['row']['configuration'], true)
        );
        // NotEmpty is represented by the mandatory column
        self::assertSame([['identifier' => 'StringLength', 'options' => ['minimum' => 2, 'maximum' => 8]]], json_decode($mapped['row']['validators'], true));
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

    public function testMandatoryColumnAddsValidatorAndRequiredAttribute(): void
    {
        $mapper = new ElementMapper();
        $row = $mapper->toRow(['identifier' => 'name', 'type' => 'Text', 'label' => 'Name', 'validators' => [['identifier' => 'Alphanumeric']]])['row'];
        self::assertSame(0, $row['mandatory']);

        $row['mandatory'] = 1;
        $rebuilt = $mapper->toArray($row, [], [], []);

        self::assertSame([['identifier' => 'NotEmpty'], ['identifier' => 'Alphanumeric']], $rebuilt['validators']);
        self::assertSame(['fluidAdditionalAttributes' => ['required' => 'required']], $rebuilt['properties']);
    }

    public function testUncheckedMandatoryRemovesValidatorAndRequiredAttribute(): void
    {
        $mapper = new ElementMapper();
        $mapped = $mapper->toRow($this->textElement());
        $mapped['row']['mandatory'] = 0;

        $rebuilt = $mapper->toArray($mapped['row'], $mapped['options'], $mapped['messages'], $mapped['children']);

        self::assertSame([['identifier' => 'StringLength', 'options' => ['minimum' => 2, 'maximum' => 8]]], $rebuilt['validators']);
        self::assertArrayNotHasKey('required', $rebuilt['properties']['fluidAdditionalAttributes']);
    }

    public function testRequiredAttributeAloneMarksElementMandatory(): void
    {
        $mapper = new ElementMapper();

        $row = $mapper->toRow(['identifier' => 'x', 'type' => 'Text', 'properties' => ['fluidAdditionalAttributes' => ['required' => 'required']]])['row'];

        self::assertSame(1, $row['mandatory']);
        self::assertSame('{}', $row['configuration']);
    }

    public function testNonCanonicalAutocompleteStaysInConfiguration(): void
    {
        $mapper = new ElementMapper();
        $element = ['identifier' => 'user', 'type' => 'Text', 'properties' => ['fluidAdditionalAttributes' => ['autocomplete' => 'username webauthn']]];

        $mapped = $mapper->toRow($element);

        self::assertSame('', $mapped['row']['autocomplete_token']);
        self::assertSame(['properties' => ['fluidAdditionalAttributes' => ['autocomplete' => 'username webauthn']]], json_decode($mapped['row']['configuration'], true));
        self::assertEquals($element, $mapper->toArray($mapped['row'], [], [], []));
    }

    public function testAutocompleteColumnsAreComposed(): void
    {
        $mapper = new ElementMapper();
        $row = $mapper->toRow(['identifier' => 'plz', 'type' => 'Text'])['row'];
        $row['autocomplete_token'] = 'postal-code';
        $row['autocomplete_section'] = 'lieferung';
        $row['autocomplete_type'] = 'shipping';
        $row['autocomplete_purpose'] = 'home'; // not allowed for postal-code => dropped

        $rebuilt = $mapper->toArray($row, [], [], []);

        self::assertSame('section-lieferung shipping postal-code', $rebuilt['properties']['fluidAdditionalAttributes']['autocomplete']);
    }

    public function testOptionsBecomeRowsAndMapAgain(): void
    {
        $mapper = new ElementMapper();
        $element = [
            'identifier' => 'standort',
            'type' => 'RadioButton',
            'label' => 'Standort',
            'properties' => ['options' => ['ma' => 'Mannheim', 'remote' => 'Remote'], 'fieldsetClassAttribute' => 'x', 'cssClass' => 'col-md-6'],
            'defaultValue' => 'ma',
        ];

        $mapped = $mapper->toRow($element);
        self::assertSame([['value' => 'ma', 'label' => 'Mannheim'], ['value' => 'remote', 'label' => 'Remote']], $mapped['options']);
        self::assertSame('col-md-6', $mapped['row']['css_class']);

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
            'renderingOptions' => ['submitButtonLabel' => 'Absenden', 'honeypot' => ['enable' => true], 'cssClass' => 'nolabel', 'fluidAdditionalAttributes' => ['autocomplete' => 'off']],
            'renderables' => [
                ['identifier' => 'page-1', 'type' => 'Page', 'label' => 'Seite 1', 'renderingOptions' => ['nextButtonLabel' => 'Weiter', 'previousButtonLabel' => 'Zurück', 'cssClass' => 'nolabel'], 'renderables' => [
                    ['identifier' => 'name', 'type' => 'Text', 'label' => 'Name'],
                ]],
                ['identifier' => 'summarypage', 'type' => 'SummaryPage', 'label' => 'Zusammenfassung'],
            ],
        ];

        $mapped = $mapper->toRow($form);
        self::assertSame('Absenden', $mapped['row']['submit_button_label']);
        self::assertSame('nolabel', $mapped['row']['css_class']);
        self::assertSame('off', $mapped['row']['autocomplete_token']);
        self::assertSame(['prototypeName' => 'standard', 'renderingOptions' => ['honeypot' => ['enable' => true]]], json_decode($mapped['row']['configuration'], true));
        self::assertCount(2, $mapped['children']);
        self::assertEquals($form, $mapper->toArray($mapped['row'], [], [], $mapped['children']));

        $page = $mapper->toRow($mapped['children'][0]);
        self::assertSame('Weiter', $page['row']['next_button_label']);
        self::assertSame('Zurück', $page['row']['previous_button_label']);
        self::assertSame('nolabel', $page['row']['css_class']);
        self::assertSame('{}', $page['row']['configuration']);

        $rebuiltPage = $mapper->toArray($page['row'], [], [], [['identifier' => 'name', 'type' => 'Text', 'label' => 'Name']]);
        self::assertEquals($mapped['children'][0], $rebuiltPage);

        $rebuiltSummary = $mapper->toArray($mapper->toRow($mapped['children'][1])['row'], [], [], []);
        self::assertEquals($mapped['children'][1], $rebuiltSummary);
        self::assertArrayNotHasKey('renderables', $rebuiltSummary);
    }

    public function testPageCssClassIsARenderingOptionButFieldsetCssClassAProperty(): void
    {
        $mapper = new ElementMapper();

        $page = $mapper->toRow(['identifier' => 'p', 'type' => 'Page'])['row'];
        $page['css_class'] = 'nolabel';
        self::assertSame(['identifier' => 'p', 'type' => 'Page', 'renderingOptions' => ['cssClass' => 'nolabel'], 'renderables' => []], $mapper->toArray($page, [], [], []));

        $fieldset = $mapper->toRow(['identifier' => 'f', 'type' => 'Fieldset'])['row'];
        $fieldset['css_class'] = 'nolabel';
        self::assertSame(['identifier' => 'f', 'type' => 'Fieldset', 'properties' => ['cssClass' => 'nolabel'], 'renderables' => []], $mapper->toArray($fieldset, [], [], []));
    }

    public function testEmptyFieldsetStillHasRenderables(): void
    {
        $mapper = new ElementMapper();

        $rebuilt = $mapper->toArray(['identifier' => 'fs', 'type' => 'Fieldset', 'label' => '', 'configuration' => '{}'], [], [], []);

        self::assertSame(['identifier' => 'fs', 'type' => 'Fieldset', 'renderables' => []], $rebuilt);
    }
}
