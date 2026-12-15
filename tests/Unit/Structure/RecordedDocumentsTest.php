<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\Profile;
use PdfReader\Document\Document;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

/**
 * The whole chain on real pdftohtml output, with the drawings of real pdftocairo output where a test names them. The
 * assertions rely on the ranking of the styles and on the text, never on absolute font sizes, because poppler versions
 * report different sizes (host 20.11, developer machine 26.10).
 */
final class RecordedDocumentsTest extends TestCase
{
    public function testStructuresTheMotionWithoutHeadings(): void
    {
        $result = $this->structure('motion-23.5123.01.xml');

        self::assertSame('Motion betreffend Schaffung einer Fachstelle «Schule und Kultur» nach dem Vorbild des Kanton Zürichs - aus bestehenden Ressourcen', $result->title);
        self::assertSame([], $this->ofKind($result, BlockKind::Heading));
        self::assertSame([], $this->ofKind($result, BlockKind::TableOfContents));
        $paragraphs = $this->ofKind($result, BlockKind::Paragraph);
        self::assertGreaterThanOrEqual(8, count($paragraphs));
        self::assertStringStartsWith('Der Kanton Basel-Stadt verfügt über eine Vielfalt an kulturellen Angeboten', $paragraphs[0]->text);
        self::assertStringEndsWith('um nur einige zu nennen.', $paragraphs[0]->text);
    }

    public function testLettersWithADotBelowANumberedQuestionAreListItemsNotATable(): void
    {
        // 26.5439.01: the letters a. to c. stand at a tab stop like the numbers, with the question at a second stop.
        $result = $this->structure('interpellation-26.5439.01.xml');

        self::assertSame([], $this->ofKind($result, BlockKind::Table));
        $items = array_map(static fn(TextBlock $block): string => $block->level . ' ' . $block->marker, $this->ofKind($result, BlockKind::ListItem));
        self::assertSame(['1 1.', '2 a.', '2 b.', '2 c.', '1 2.', '1 3.', '1 4.', '1 5.', '2 a.', '2 b.', '2 c.'], $items);
        $first = $this->ofKind($result, BlockKind::ListItem)[0];
        self::assertStringEndsWith('(Bitte aufschlüsseln nach Quartier)', $first->text);
        $last = $this->ofKind($result, BlockKind::ListItem)[10];
        self::assertStringEndsWith('Arbeit zu bewältigen?)', $last->text);
        self::assertSame('Brigitta Gerber', $this->ofKind($result, BlockKind::Paragraph)[array_key_last($this->ofKind($result, BlockKind::Paragraph))]->text);
    }

    public function testStructuresTheRatschlagWithHeadingsAndATableOfContents(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-1-6.xml');

        $tables = $this->ofKind($result, BlockKind::TableOfContents);
        self::assertCount(1, $tables);
        self::assertSame('Inhalt', $tables[0]->text);
        self::assertGreaterThanOrEqual(25, count($tables[0]->entries));

        $entries = [];
        foreach ($tables[0]->entries as $entry) {
            $entries[$entry->title] = $entry;
        }
        self::assertSame(1, $entries['1. Begehren']->level);
        self::assertSame('section-1', $entries['1. Begehren']->anchor);
        self::assertSame(3, $entries['2.2.1 Stellenwert und Ziel der Sensibilisierung']->level);
        self::assertSame('section-2-2-1', $entries['2.2.1 Stellenwert und Ziel der Sensibilisierung']->anchor);
        self::assertSame(1, $entries['7. Prüfungen']->level);
        self::assertNull($entries['7. Prüfungen']->anchor, 'chapter 7 is not on the first six pages');

        $headings = [];
        foreach ($this->ofKind($result, BlockKind::Heading) as $heading) {
            $headings[$heading->text] = $heading;
        }
        self::assertSame(1, $headings['1. Begehren']->level);
        self::assertSame(2, $headings['2.1 Ausgangslage']->level);
        self::assertSame(3, $headings['2.2.1 Stellenwert und Ziel der Sensibilisierung']->level);
        self::assertSame('section-2-1', $headings['2.1 Ausgangslage']->anchor);
    }

    public function testNothingOfThePageHeaderOrTheDotLeadersReachesTheText(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-1-6.xml');

        foreach ($result->blocks as $block) {
            if ($block->kind !== BlockKind::TableOfContents) {
                self::assertStringNotContainsString('....', $block->text);
                self::assertStringNotContainsString('Seite 3/16', $block->text);
            }
        }

        $headingTexts = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Heading));
        self::assertNotContains('Regierungsrat des Kantons Basel-Stadt', $headingTexts);
        self::assertNotContains('schen Museum Basel', $headingTexts, 'the continuation of a wrapped title is no heading of its own');
        self::assertNotContains('– Langfristiges Angebot und regelmässige Wiederholung: Um das Bewusstsein aufrechtzu-', $headingTexts, 'a list item is no heading');

        $paragraphTexts = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph));
        self::assertNotContains('Inhalt', $paragraphTexts, 'the word Inhalt is the title of the table of contents only');
    }

    public function testBuildsTheParagraphsOfTheFirstChapter(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-1-6.xml');

        $texts = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph));
        $matching = array_values(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'Mit diesem Ratschlag werden einmalige neue Ausgaben')));

        self::assertCount(1, $matching);
        self::assertStringEndsWith('ab dem Jahr 2029 beantragt.', $matching[0]);
    }

    public function testTheFootnoteOfTheRatschlagIsLinkedAndListedAtTheEnd(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-1-6.xml');

        $footnotes = $this->ofKind($result, BlockKind::Footnote);
        self::assertCount(1, $footnotes);
        self::assertSame($footnotes[0], $result->blocks[array_key_last($result->blocks)], 'the footnotes come last');
        self::assertSame(1, $footnotes[0]->number);
        self::assertSame('1', $footnotes[0]->marker);
        self::assertStringStartsWith('Marti, M. (2020): Understanding earthquake communication', $footnotes[0]->text);
        self::assertStringEndsWith('doi: 10.3929/ethz-b-000417933 – und darin zitierte Quellen.', $footnotes[0]->text);

        $paragraphTexts = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph));
        $withMarker = array_values(array_filter($this->ofKind($result, BlockKind::Paragraph), static fn(TextBlock $block): bool => str_contains($block->text, 'Gemäss wissenschaftlichen Studien')));
        self::assertCount(1, $withMarker);
        self::assertStringContainsString('Studien liegen die Herausforderungen', $withMarker[0]->text);
        self::assertStringNotContainsString("\u{E000}", $withMarker[0]->text);
        self::assertEquals(
            [new InlineSpan(mb_strpos($withMarker[0]->text, 'Studien') + mb_strlen('Studien'), mb_strpos($withMarker[0]->text, 'Studien') + mb_strlen('Studien'), InlineSpanKind::Footnote, '1')],
            array_values(array_filter($withMarker[0]->spans, static fn(InlineSpan $span): bool => $span->kind === InlineSpanKind::Footnote)),
        );
        foreach ($paragraphTexts as $text) {
            self::assertStringNotContainsString('Marti, M.', $text, 'the footnote left the running text');
        }
    }

    public function testTheDashListOfTheRatschlagBecomesBulletItems(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-1-6.xml');

        $items = $this->ofKind($result, BlockKind::ListItem);
        self::assertCount(8, $items);
        foreach ($items as $item) {
            self::assertSame('•', $item->marker);
            self::assertSame(1, $item->level);
        }
        self::assertSame('Kommunikation in beide Richtungen: Interaktive, explorative und inklusive Formate und Dialoge sind gegenüber rein passiver, unidirektionaler Informationsvermittlung zu bevorzugen.', $items[0]->text);
        self::assertSame('Ressourcen: Um die Langfristigkeit der Massnahmen und damit deren Effektivität zu gewährleisten, ist die Verfügbarkeit von qualifiziertem Personal und ausreichend finanzieller Mittel sicherzustellen.', $items[7]->text);

        $paragraphTexts = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph));
        self::assertContains('Auf Basis der identifizierten Herausforderungen können folgende Empfehlungen abgeleitet werden, die bei der Wahl und bei der Ausgestaltung einer Sensibilisierungsmassnahme berücksichtigt werden sollten:', $paragraphTexts);
    }

    public function testTheQuestionsOfTheAnfrageBecomeANumberedList(): void
    {
        $result = $this->structure('anfrage-24.5111.02-pages-1-2.xml');

        $items = $this->ofKind($result, BlockKind::ListItem);
        self::assertSame(['1.', '2.', '3.', '4.'], array_map(static fn(TextBlock $item): ?string => $item->marker, $items));
        self::assertSame([1, 1, 1, 1], array_map(static fn(TextBlock $item): int => $item->level, $items));
        self::assertSame('Auf welcher Grundlage basiert die temporäre Ausserbetriebnahme (bspw., wenn sich kein Tram ankündigt) am Tag?', $items[1]->text);
        self::assertSame('Ist der Regierungsrat angesichts der Unfälle bereit, die Ausserbetriebnahme zu prüfen, um die Sicherheit aller Verkehrsteilnehmer zu erhöhen?', $items[3]->text);

        $paragraphTexts = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph));
        self::assertContains('Roger Stalder»', $paragraphTexts, 'the signature after the last question is no part of it');
        self::assertSame([], array_filter($paragraphTexts, static fn(string $text): bool => str_starts_with($text, '11. Juni 1979')), 'the chronology is a table');
        self::assertContains('1. Auf welcher Grundlage basiert die Ausserbetriebnahme von Ampeln in der Nacht?', $paragraphTexts, 'a repeated question between answers stays a paragraph');
    }

    public function testTheCostTableOfTheRatschlagKeepsEveryRow(): void
    {
        $tables = $this->ofKind($this->structure('ratschlag-25.0711.01-pages-11-12.xml'), BlockKind::Table);
        self::assertCount(2, $tables, 'Termine and the cost table');
        $rows = $tables[1]->rows;

        self::assertSame([
            ['Investitionskosten Erdbebensimulator', 'In Franken (gerundet)'],
            ['Übergeordnete Leistungen', '302’000'],
            ['Medienproduktionen', '1’087’000'],
            ['Systementwicklung', '113’000'],
            ['Softwareentwicklung', '154’000'],
            ['Installationsarbeiten', '279’000'],
            ['Hardware', '1’533’000'],
            ['Hardware Ersatz', '220’000'],
            ['Nebenkosten (Baureinigung, Transport, Versicherungen)', '56’000'],
            ['Zwischentotal I', '3’743’000'],
            ['Reserven (10%)', '374’000'],
            ['Kostenungenauigkeit (+25%)', '936’000'],
            ['Zwischentotal II', '5’053’000'],
            ['Bauseitige Anpassungen', '100’000'],
            ['Zwischentotal III', '5’153’000'],
            ['MWST 8.1%', '417’000'],
            ['Total Investitionskosten', '5’571’000'],
            ['Wiederkehrende Betriebs- und Unterhaltskosten ab 2029', ''],
            ['Personal für Betrieb und Administration (LK 7, St. 14, 30% Nebenleistungen)', '150’000'],
            ['Jährlicher Unterhalt (Service, Wartung, Reinigung)', '90’000'],
            ['Total Wiederkehrende Kosten', '240’000'],
            ['Ausgaben gesamt', "5'811’000"],
            ['Einnahmen Ticketverkauf ab 2030', '150’000'],
            ['Total Deckungsbeitrag ab 2030', '90’000'],
            ['Gesamtkosten', '5’661’000'],
        ], $this->cellTexts($rows));

        self::assertTrue($rows[0]->header);
        self::assertSame(CellAlignment::Right, $rows[0]->cells[1]->alignment);
        self::assertSame(1, $rows[1]->cells[0]->indent, 'the items are indented');
        self::assertSame(0, $rows[9]->cells[0]->indent, 'the subtotal is not');
        self::assertTrue($rows[9]->cells[0]->italic);
        self::assertTrue($rows[9]->cells[1]->italic);
        self::assertTrue($rows[16]->cells[0]->bold);
        self::assertTrue($rows[16]->cells[1]->bold);
        self::assertFalse($rows[1]->cells[1]->bold);
        foreach (array_slice($rows, 1) as $row) {
            self::assertSame(CellAlignment::Right, $row->cells[1]->alignment);
        }
    }

    public function testTheScheduleOfTheRatschlagHasThreeColumnsAndAHeader(): void
    {
        $tables = $this->ofKind($this->structure('ratschlag-25.0711.01-pages-11-12.xml'), BlockKind::Table);
        $rows = $tables[0]->rows;

        self::assertSame([
            ['Phasen', 'von', 'bis'],
            ['Auftragsvergabe und Projektvorbereitung', 'Oktober 2025', 'Dezember 2025'],
            ['Entwurfsplanung', 'Januar 2026', 'Mai 2026'],
            ['Ausführungsplanung', 'Juni 2026', 'September 2027'],
            ['Ausführung', 'Oktober 2027', 'September 2029'],
            ['Betrieb Simulator', 'Oktober 2029', ''],
        ], $this->cellTexts($rows));
        self::assertTrue($rows[0]->header);
        self::assertSame(CellAlignment::Left, $rows[1]->cells[1]->alignment, 'dates are no amounts');
    }

    public function testTheLabelsOfTheOrganigramStayText(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-11-12.xml');

        foreach ($this->ofKind($result, BlockKind::Table) as $table) {
            self::assertStringNotContainsString('Lenkungsausschuss', $table->readableText());
            self::assertStringNotContainsString('Präsidialdepartement', $table->readableText());
        }
        $paragraphTexts = implode(' ', array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph)));
        self::assertStringContainsString('Lenkungsausschuss', $paragraphTexts);
        self::assertStringContainsString('Präsidialdepartement', $paragraphTexts);
    }

    public function testTheTableOfContentsOfTheRatschlagStaysATableOfContents(): void
    {
        $result = $this->structure('ratschlag-25.0711.01-pages-1-6.xml');

        self::assertSame([], $this->ofKind($result, BlockKind::Table));
        self::assertCount(1, $this->ofKind($result, BlockKind::TableOfContents));
    }

    public function testTheChronologyOfTheAnfrageBecomesATable(): void
    {
        $tables = $this->ofKind($this->structure('anfrage-24.5111.02-pages-1-2.xml'), BlockKind::Table);

        self::assertCount(1, $tables);
        self::assertSame([
            ['11. Juni 1979', 'Versuchsweise Einführung von Gelbblinken in der Nacht für ein Jahr bei 59 von damals 111 LSA'],
            ['01. Dez. 1983', 'Erweiterung des Blinkbetriebs in der Nacht auf 77 der damals 11'],
            ['19. Feb. 1985', 'Erweiterung des Blinkbetriebs in der Nacht um 7 zusätzliche LSA'],
            ['21. März 1985', 'Anzug Dr. Th. Mall umweltschonendere Verkehrsregelung (wurde am 18. Februar 1988 abgeschrieben)'],
            ['12. Jan. 1994', 'Kleine Anfrage J. Vitelli betreffend Blinken ist flinker'],
            ['Juli 1995', 'Ausdehnung des Blinkbetriebs am Abend ab 20:00 Uhr'],
            ['18. März 2015', 'Anzug Stephan Luethi-Brüderlin und Konsorten betreffend Schaltung von Lichtsignalanlagen'],
            ['01. Feb. 2017', 'Ausdehnung des Blinkbetriebs bei 17 von 128 LSA auch tagsüber'],
        ], $this->cellTexts($tables[0]->rows));
        self::assertFalse($tables[0]->rows[0]->header);
    }

    public function testTheOrganigramOfTheRatschlagBecomesOneGraphicHint(): void
    {
        $result = $this->structureWithDrawings('ratschlag-25.0711.01-pages-11-12.xml', ['ratschlag-25.0711.01-page-11.svg', 'ratschlag-25.0711.01-page-12.svg']);

        $hints = $this->ofKind($result, BlockKind::GraphicHint);
        self::assertCount(1, $hints);
        self::assertSame(1, $hints[0]->pdfPage, 'the first page of the fixture, page 11 of the PDF');
        self::assertSame(1, $hints[0]->count);

        $kinds = array_map(static fn(TextBlock $block): BlockKind => $block->kind, $result->blocks);
        $hintPosition = array_search(BlockKind::GraphicHint, $kinds, true);
        self::assertStringEndsWith('leitung begleitet.', $result->blocks[$hintPosition - 1]->text, 'after the text that introduces it');
        self::assertSame('5. Termine', $result->blocks[$hintPosition + 1]->text, 'before the next chapter');

        $allText = implode(' ', array_map(static fn(TextBlock $block): string => $block->readableText(), $result->blocks));
        foreach (['Kommandant Kapo (JSD)', 'Co- Projektleitung', 'Präsidialdepartement', 'Szenografie', 'Fa.Tweaklab AG', 'FA. Mati AG'] as $label) {
            self::assertStringNotContainsString($label, $allText);
        }
    }

    public function testTheTablesOfTheRatschlagStayTablesNextToTheOrganigram(): void
    {
        $withDrawings = $this->structureWithDrawings('ratschlag-25.0711.01-pages-11-12.xml', ['ratschlag-25.0711.01-page-11.svg', 'ratschlag-25.0711.01-page-12.svg']);
        $withoutDrawings = $this->structure('ratschlag-25.0711.01-pages-11-12.xml');

        $tables = $this->ofKind($withDrawings, BlockKind::Table);
        self::assertCount(2, $tables, 'Termine and the cost table');
        self::assertSame(
            array_map(fn(TextBlock $table): array => $this->cellTexts($table->rows), $this->ofKind($withoutDrawings, BlockKind::Table)),
            array_map(fn(TextBlock $table): array => $this->cellTexts($table->rows), $tables),
        );
    }

    public function testTheHeadingsOfTheRatschlagStayTheSameWithTheDrawings(): void
    {
        $headingTexts = fn(Document $result): array => array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Heading));

        self::assertSame(
            ['4. Projektorganisation für den Bau', '5. Termine', '6. Finanzielle Auswirkungen'],
            $headingTexts($this->structureWithDrawings('ratschlag-25.0711.01-pages-11-12.xml', ['ratschlag-25.0711.01-page-11.svg', 'ratschlag-25.0711.01-page-12.svg'])),
        );
        self::assertSame($headingTexts($this->structure('ratschlag-25.0711.01-pages-11-12.xml')), ['4. Projektorganisation für den Bau', '5. Termine', '6. Finanzielle Auswirkungen']);
    }

    public function testTheChronologyOfTheAnfrageStaysATableWithItsDrawing(): void
    {
        $result = $this->structureWithDrawings('anfrage-24.5111.02-pages-1-2.xml', [1 => 'anfrage-24.5111.02-page-2.svg']);

        self::assertSame([], $this->ofKind($result, BlockKind::GraphicHint));
        self::assertCount(1, $this->ofKind($result, BlockKind::Table));
        self::assertCount(8, $this->ofKind($result, BlockKind::Table)[0]->rows);
    }

    public function testTheLetterOfTheRegierungsratQuotesTheQuestionAndFindsItsFootnotes(): void
    {
        // 26.5151.02, pages 1 to 3: the quoted question with its three footnotes on the second page, the first question
        // again in italics, a heading counted with a letter.
        $result = $this->structure('anfrage-26.5151.02-pages-1-3.xml');

        $headings = array_map(static fn(TextBlock $block): string => $block->level . ' ' . $block->text, $this->ofKind($result, BlockKind::Heading));
        self::assertSame([
            '1 Schriftliche Anfrage Christoph Hochuli betreffend «der Kantonspolizei und der Staatsanwaltschaft die Bildfahndung mit KI-Tools ermöglichen»',
            '1 1. Vorbemerkungen',
            '1 2. Zu den einzelnen Fragen',
        ], array_slice($headings, 0, 3));

        $quoted = array_values(array_filter($result->blocks, static fn(TextBlock $block): bool => $block->quoted));
        self::assertStringStartsWith('«Im Rahmen der unbewilligten Demonstration', $quoted[0]->text);
        self::assertSame(['1.', '2.', '3.', '4.', '5.'], array_values(array_filter(array_map(static fn(TextBlock $block): ?string => $block->marker, $quoted))));
        self::assertSame('Christoph Hochuli»', $quoted[count($quoted) - 2]->text);
        self::assertStringStartsWith('1. Wie sieht der Regierungsrat die rechtliche Zulässigkeit', $quoted[count($quoted) - 1]->text);

        $footnotes = $this->ofKind($result, BlockKind::Footnote);
        self::assertSame(
            [
                'https://www.police.be.ch/de/start.html?newsID=673af34c-a30c-4f7d-a199-aa8c5c43c9c9',
                'https://www.bazonline.ch/bern-kantonspolizei-fahndet-nach-31-palaestina-demo-teilnehmern-347191096177',
                'https://www.edoeb.admin.ch/de/11022020-ungefragte-beschaffung-von-gesichtsdaten-ist-persoenlichkeitsverletzend',
            ],
            array_map(static fn(TextBlock $block): string => $block->text, array_slice($footnotes, 0, 3)),
        );

        $texts = implode("\n", array_map(static fn(TextBlock $block): string => $block->text, $result->blocks));
        self::assertStringContainsString('begangen zu haben', $texts);
        self::assertStringNotContainsString("\u{E000}", $texts);
        self::assertContains('1', $this->footnoteTargetsAfter($result, 'begangen zu haben'));
        self::assertContains('2', $this->footnoteTargetsAfter($result, 'Basler Zeitung'));
        self::assertStringNotContainsString('Publiziert am', $texts);
    }

    public function testTheTitleAndTheLetteredHeadingsOfAnAnzugWrittenInWord(): void
    {
        // 26.5406.01: the title wraps over three lines beside the document number; "A." and "B." are headings set like
        // the text; the paragraphs stand only 20 apart (lines 15.5); the names of the signers end the document.
        $result = $this->structure('anzug-26.5406.01.xml');

        self::assertSame(
            'Anzug betreffend Überweisung eines Antrags zur Änderung der Ausführungsbestimmungen zur Geschäftsordnung des Grossen Rates (Schaffung einer ständigen Sachkommission «Informatik und Digitalisierung»)',
            $result->title,
        );

        $headings = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Heading));
        self::assertContains('A. Antrag auf Änderung der Ausführungsbestimmungen zur Geschäftsordnung des Grossen Rates', $headings);
        self::assertContains('B. Begründung', $headings);

        $paragraphs = array_map(static fn(TextBlock $block): string => $block->text, $this->ofKind($result, BlockKind::Paragraph));
        self::assertContains('Systemgerechte Einordnung und klare Kompetenzordnung:', $paragraphs);
        self::assertStringStartsWith('Olivier Battaglia, Adrian Iselin', $paragraphs[count($paragraphs) - 1]);

        $items = $this->ofKind($result, BlockKind::ListItem);
        self::assertStringContainsString('Mit 13 Mitgliedern entspricht die Informatikkommission', $items[count($items) - 1]->text);
        self::assertContains('h) die Informatikkommission (IK).', array_map(static fn(TextBlock $block): string => $block->text, $items));
    }

    public function testTheNamesOfTheSignersStandBelowTheLastListItem(): void
    {
        // 26.5405.01
        $result = $this->structure('anzug-26.5405.01.xml');

        $last = $result->blocks[count($result->blocks) - 1];
        self::assertSame(BlockKind::Paragraph, $last->kind);
        self::assertStringStartsWith('Christoph Hochuli, Michael Graber', $last->text);
        self::assertStringEndsWith('Niggi Daniel Rechsteiner', $last->text);

        $items = $this->ofKind($result, BlockKind::ListItem);
        self::assertCount(4, $items);
        self::assertStringEndsWith('zur Verfügung stellen dürfte.', $items[3]->text);
    }

    /**
     * The layout fixture with the vector graphics that SvgDrawingReader finds in the recorded drawings of its pages.
     *
     * @param array<int, string> $drawings page index in the fixture => SVG fixture
     */
    private function structureWithDrawings(string $fixture, array $drawings): Document
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/' . $fixture));
        $regions = [];
        foreach ($drawings as $pageIndex => $drawing) {
            array_push($regions, ...(new SvgDrawingReader())->read((string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $drawing), $pageIndex));
        }

        return DocumentStructurer::forProfile(Profile::standard())->structure($layout->withVectorRegions($regions));
    }

    private function structure(string $fixture): Document
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/' . $fixture);

        return DocumentStructurer::forProfile(Profile::standard())->structure((new PopplerXmlLayoutReader())->read($xml));
    }

    /**
     * @param list<TableRow> $rows
     *
     * @return list<list<string>>
     */
    /**
     * @return list<string> the numbers of the footnote spans that stand directly behind the text in some block
     */
    private function footnoteTargetsAfter(Document $result, string $text): array
    {
        $targets = [];
        foreach ($result->blocks as $block) {
            $position = mb_strpos($block->text, $text);

            if ($position === false) {
                continue;
            }

            foreach ($block->spans as $span) {
                if ($span->kind === InlineSpanKind::Footnote && $span->start === $position + mb_strlen($text)) {
                    $targets[] = (string) $span->target;
                }
            }
        }

        return $targets;
    }

    private function cellTexts(array $rows): array
    {
        return array_map(static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells), $rows);
    }

    /**
     * @return list<TextBlock>
     */
    private function ofKind(Document $result, BlockKind $kind): array
    {
        return array_values(array_filter($result->blocks, static fn(TextBlock $block): bool => $block->kind === $kind));
    }
}
