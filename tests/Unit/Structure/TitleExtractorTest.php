<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class TitleExtractorTest extends TestCase
{
    public function testTakesTheTitleOutOfTheFirstParagraphAndDropsTheNumberInTheMiddle(): void
    {
        $result = $this->extract(['Motion betreffend Schaffung einer Fachstelle «Schule und Kultur» nach 23.5123.01 dem Vorbild des Kanton Zürichs - aus bestehenden Ressourcen', 'Der Kanton verfügt über Angebote.']);

        self::assertSame('Motion betreffend Schaffung einer Fachstelle «Schule und Kultur» nach dem Vorbild des Kanton Zürichs - aus bestehenden Ressourcen', $result->title);
        self::assertCount(1, $result->items);
        self::assertSame('Der Kanton verfügt über Angebote.', $result->items[0]->block?->text);
    }

    public function testReadsTheBusinessNumberFromTheConventions(): void
    {
        $paragraphs = ['Motion about bikes 2026/123 and more words in the title', 'Text.'];

        $result = $this->extract($paragraphs, new Conventions(businessNumberPattern: '\d{4}\/\d{3}'));

        self::assertSame('Motion about bikes and more words in the title', $result->title);
        self::assertNull($this->extract($paragraphs)->title);
    }

    public function testABusinessNumberPatternWithCapturingGroupsDoesNotShiftTheTitle(): void
    {
        $result = $this->extract(['Motion about bikes 2026/123 and more words in the title', 'Text.'], new Conventions(businessNumberPattern: '(\d{4})\/(\d{3})'));

        self::assertSame('Motion about bikes and more words in the title', $result->title);
    }

    public function testABusinessNumberPatternWithATopLevelAlternationIsKeptTogether(): void
    {
        $conventions = new Conventions(businessNumberPattern: '\d{4}\/\d{3}|\d{2}\.\d{4}');

        $result = $this->extract(['Motion betreffend Velowege in Basel 2024/123 Anzug von Jo Beispiel und Konsorten', 'Text.'], $conventions);

        self::assertSame('Motion betreffend Velowege in Basel Anzug von Jo Beispiel und Konsorten', $result->title);
        self::assertCount(1, $result->items);
    }

    public function testAnotherNumberWithoutItsLastPartDoesNotBlockTheExtraction(): void
    {
        $result = $this->extract(['Motion betreffend Schaffung einer Fachstelle 23.5123.01 23.1234 weitere Angaben', 'Text.']);

        self::assertSame('Motion betreffend Schaffung einer Fachstelle 23.1234 weitere Angaben', $result->title);
    }

    public function testAnotherNumberBlocksTheExtractionOnlyInTheShapeOfTheConventions(): void
    {
        $conventions = new Conventions(businessNumberPattern: '\d{4}\/\d{3}');

        self::assertNull($this->extract(['An den Grossen Rat betreffend Velowege 2026/123 2027/456 Basel', 'Text.'], $conventions)->title);
        self::assertSame(
            'An den Grossen Rat betreffend Velowege 25.0711.01 Basel',
            $this->extract(['An den Grossen Rat betreffend Velowege 2026/123 25.0711.01 Basel', 'Text.'], $conventions)->title,
        );
    }

    public function testTakesTheTitleWhenTheNumberIsAtTheEnd(): void
    {
        $result = $this->extract(['Interpellation Nr. 142 betreffend privates Feuerwerk 23.5001.01', 'Text.']);

        self::assertSame('Interpellation Nr. 142 betreffend privates Feuerwerk', $result->title);
    }

    public function testTheTitleKeepsNoFootnoteMarker(): void
    {
        $result = $this->extract(['Interpellation Nr. 142 betreffend privates Feuerwerk' . FootnoteMarker::encode(1) . ' 23.5001.01', 'Text.']);

        self::assertSame('Interpellation Nr. 142 betreffend privates Feuerwerk', $result->title);
    }

    public function testListsTheNumberItDropsOnThePageOfTheParagraph(): void
    {
        $result = (new TitleExtractor())->apply(new StructureDraft([
            FlowItem::ofBlock(TextBlock::paragraph('Interpellation Nr. 142 betreffend privates Feuerwerk 23.5001.01'), 2),
            FlowItem::ofBlock(TextBlock::paragraph('Text.'), 2),
        ], []));

        self::assertSame(['3 document-number-under-the-title 23.5001.01'], $this->describeRemoved($result));
    }

    public function testListsTheMarkersOfTheTitleWithTheirPrintedNumbers(): void
    {
        $result = (new TitleExtractor())->apply(new StructureDraft([
            FlowItem::ofBlock(TextBlock::paragraph('Interpellation Nr. 142 betreffend privates Feuerwerk' . FootnoteMarker::encode(1) . ' 23.5001.01'), 0),
            FlowItem::ofBlock(TextBlock::footnote(1, '7', 'Eine Quelle.'), 0),
        ], []));

        self::assertSame(['1 document-number-under-the-title 23.5001.01', '1 footnote-marker-of-a-heading 7'], $this->describeRemoved($result));
    }

    public function testListsTheNumberOfAProjectPatternWithAnAlternationAndAGroupOfAnyName(): void
    {
        $conventions = new Conventions(businessNumberPattern: '(?<numberOfTheTitle>\d{4}\/\d{3})|\d{2}\.\d{4}');

        $result = $this->extract(['Motion betreffend Velowege in Basel 2024/123 Anzug von Jo Beispiel und Konsorten', 'Text.'], $conventions);

        self::assertSame('Motion betreffend Velowege in Basel Anzug von Jo Beispiel und Konsorten', $result->title);
        self::assertSame(['1 document-number-under-the-title 2024/123'], $this->describeRemoved($result));
    }

    public function testListsTheNumberAtTheEndOfTheParagraph(): void
    {
        $result = $this->extract(['Interpellation Nr. 142 betreffend privates Feuerwerk 23.5001.01', 'Text.']);

        self::assertSame(['1 document-number-under-the-title 23.5001.01'], $this->describeRemoved($result));
    }

    public function testListsNoNumberThatHoldsNoVisibleCharacter(): void
    {
        $conventions = new Conventions(businessNumberPattern: "\x{200B}");

        $result = $this->extract(["Motion betreffend Velowege in der ganzen Stadt \u{200B} und mehr", 'Text.'], $conventions);

        self::assertSame('Motion betreffend Velowege in der ganzen Stadt und mehr', $result->title);
        self::assertSame([], $result->removedTexts);
    }

    public function testListsNoMarkerWhoseNoteHasAnEmptyPrintedNumber(): void
    {
        $result = (new TitleExtractor())->apply(new StructureDraft([
            FlowItem::ofBlock(TextBlock::paragraph('Interpellation Nr. 142 betreffend privates Feuerwerk' . FootnoteMarker::encode(1) . ' 23.5001.01'), 0),
            FlowItem::ofBlock(TextBlock::footnote(1, '', 'Eine Quelle.'), 0),
        ], []));

        self::assertSame(['1 document-number-under-the-title 23.5001.01'], $this->describeRemoved($result));
    }

    public function testListsNothingWhenItLeavesTheDocumentAlone(): void
    {
        self::assertSame([], $this->extract(['Kurz 23.5001.01', 'Text.'])->removedTexts);
    }

    public function testLeavesTheDocumentAloneWithoutANumber(): void
    {
        $result = $this->extract(['Ein erster Absatz ohne jede Nummer, der lang genug ist.', 'Text.']);

        self::assertNull($result->title);
        self::assertCount(2, $result->items);
    }

    public function testLeavesTheDocumentAloneForACoverWithSeveralNumbers(): void
    {
        $result = $this->extract(['An den Grossen Rat 25.0711.01 23.5233.02 JSD/P250711', 'Text.']);

        self::assertNull($result->title);
        self::assertCount(2, $result->items);
    }

    public function testLeavesTheDocumentAloneWhenTheTitleWouldBeTooShort(): void
    {
        $result = $this->extract(['Kurz 23.5001.01', 'Text.']);

        self::assertNull($result->title);
    }

    public function testLooksAtTheFirstParagraphEvenWhenAHeadingStandsBeforeIt(): void
    {
        $result = (new TitleExtractor())->apply(new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Ratschlag', 1, 'section-ratschlag'), 0),
            FlowItem::ofBlock(TextBlock::paragraph('Interpellation Nr. 142 betreffend privates Feuerwerk 23.5001.01'), 0),
            FlowItem::ofBlock(TextBlock::paragraph('Text.'), 0),
        ], []));

        self::assertSame('Interpellation Nr. 142 betreffend privates Feuerwerk', $result->title);
        self::assertSame(['Ratschlag', 'Text.'], array_map(static fn(FlowItem $item): string => $item->block?->text ?? '', $result->items));
    }

    public function testOnlyLooksAtTheFirstParagraph(): void
    {
        $result = $this->extract(['Ein erster Absatz ohne jede Nummer, der lang genug ist.', 'Ein langer Satz mit der Nummer 23.5001.01 mitten drin.']);

        self::assertNull($result->title);
        self::assertCount(2, $result->items);
    }

    /** @return list<string> */
    private function describeRemoved(StructureDraft $draft): array
    {
        return array_map(static fn(RemovedText $text): string => $text->pdfPage . ' ' . $text->reason->value . ' ' . $text->text, $draft->removedTexts);
    }

    /**
     * @param list<string> $paragraphs
     */
    private function extract(array $paragraphs, Conventions $conventions = new Conventions()): StructureDraft
    {
        $items = array_map(static fn(string $text): FlowItem => FlowItem::ofBlock(TextBlock::paragraph($text), 0), $paragraphs);

        return (new TitleExtractor($conventions))->apply(new StructureDraft($items, []));
    }
}
