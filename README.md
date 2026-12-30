# pdf-reader

Reads a PDF with poppler and turns it into structured blocks (headings, paragraphs, lists, tables, footnotes, quotes, hints at figures and graphics). The blocks can be written out as raw data (JSON), HTML or GitHub Flavored Markdown. The heuristics that recognise the structure and the output formats are plugins.

Licence: [MIT](LICENSE).

Version: 4.7.0. The design and the rules of development are in [CLAUDE.md](CLAUDE.md), the planned developments in [docs/quality-improvement-roadmap.md](docs/quality-improvement-roadmap.md) (German).

## Usage

```php
use PdfReader\Cache\FileParseCache;
use PdfReader\PdfReader;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Render\{HtmlRenderer, JsonRenderer, MarkdownRenderer, PlainTextRenderer};

$cache = new FileParseCache('/var/cache/pdf-reader', lifetimeInSeconds: 86_400 * 365, maxTotalSizeInBytes: 200_000_000);
$reader = new PdfReader(Profile::standard(), new ReaderSettings(maxPages: 100), $cache);

$document = $reader->parsePdfFile('/path/to/file.pdf');   // or parsePdf($bytes)
$json = $reader->renderDocument($document, new JsonRenderer());
$html = $reader->renderDocument($document, new HtmlRenderer());
$markdown = $reader->renderDocument($document, new MarkdownRenderer());
$plainText = $reader->renderDocument($document, new PlainTextRenderer());
```

The cache is optional and keyed by the bytes of the PDF and the profile; only a `Document` is stored. A parse call throws:

- `PdfReader\Exception\TooManyPagesException` when the PDF has more pages than `ReaderSettings::$maxPages` (it carries `pageCount` and `maxPages`)
- `PdfReader\Exception\NoTextException` when the PDF holds too little text, as a scan does
- `PdfReader\Exception\TextExtractionFailedException` when a poppler program fails or the time budget is used up
- `PdfReader\Exception\PdfFileNotReadableException` (`parsePdfFile` only) when the file is missing, unreadable or larger than `ReaderSettings::$maxPdfBytes`

**Scan pages.** pdftotext runs in every conversion, beside the layout of pdftohtml. A page whose text pdftotext reads and the layout does not (a scan with an invisible text layer) gets the reflowed plain text of that page at its place. Such a page meets three conditions: pdftotext holds at least 20 characters there; the layout, together with every text the reader lists as removed on that page (so a page of rotated tables is no scan page, and unreadably small text counts too) and with the rotated words it hands on to the stages, holds less than a tenth of them; and at least a tenth of the characters of pdftotext stand in words of three or more letters, so the OCR noise of a scanned map or picture is not taken. Each run of consecutive scan pages is reflowed as one text (a paragraph goes on over a page break of the scan); its blocks stand before the first block of a later page (footnotes stay at the end of the document) and carry `pdfPage`, but no `printedPage`. A document whose layout holds too little text once those pages are taken out (only stamps beside the scans) takes the plain text path as a whole. When pdftotext fails beside a layout that could be read, or no time is left for it, the document is built from the layout alone, the problem is reported and the document is not stored in the cache (another reading may get the scan pages), unless pdftotext wrote more than its output limit, which it does on every reading. Its cost, measured on the developer machine (poppler 26.10) over the 73 documents of the library and the general corpus: a median of 4 ms per page and 2 % of the conversion, at most 1.1 s for a document (bs-budget, 368 pages); the word check (see "Reading report") adds less than the run-to-run scatter of a conversion there. On a shared web host with poppler 20.11, over the 180 PDFs of the bs-docs corpus: a median of 7 ms per page and 4 % of the conversion, at most 2.5 s for a document (68 pages, converted in 33 s); the word check took a median of 7 ms (2 %) per document, 620 s against 614 s for all of them, again less than the scatter between two conversions of one document (up to about 3 s). A slower host or an older poppler takes longer.

Problems that only cost a detail (an unreadable layout, a failing image list or vector scan, a plain text that cannot be read beside the layout, missing word boxes) do not stop the parse; they go to `ReaderSettings::$problemReporter`, one message each, never with a path.

**Rotated text.** pdftohtml does not say where rotated text stands, so the reader asks pdftotext for the word boxes of the pages that need them (`pdftotext -bbox-layout`, within the time of the conversion). A page whose text is set sideways throughout (at least 0.8 of its characters run up the page, or down it, such as a wide table turned by a quarter) is turned upright and read like any other page; its upright text, such as a page number, keeps its place on the sheet. On any other page a rotated label beside the text becomes a margin note (see **Margin notes** below); a label at a graphic, in a row of labels or without a letter is left out of the document and listed as removed. When a page set sideways cannot be turned because of a fault, it is read as it stands, the problem reporter gets one sentence ("The text is set sideways and could not be turned, so it is missing on" with the pages and the reason) and the document is cached, since the fault is the same on every reading. When the word boxes of some pages cannot be read, these pages are read without them and the problem reporter gets one sentence with the pages and the reason. Where another reading may do better (pdftotext failing or out of time), the document is **not cached**; an answer over the output limit for a single page, or one that cannot be read, is the same on every reading and does not keep the document out of the cache.

**Limits of the poppler programs.** `ReaderSettings::$popplerLimits` (a `PdfReader\Poppler\PopplerLimits`) holds the time and output limit of each poppler program and the limits of the drawing reader (paths per page, bytes of one path). The defaults are the values of release 1.0.0. A large document (hundreds of pages, a long image list) needs raised limits, for example `new ReaderSettings(popplerLimits: new PopplerLimits(pdftohtmlMaxOutputBytes: 20_000_000))`. The cache key does not contain the limits; readers with different limits should not share a cache directory.

**Time for the drawings.** Every page is drawn once (`pdftocairo`): the pages whose rules the layout asks for within the 45 seconds of the ruled tables (see "Column reading"), the others within `ReaderSettings::$vectorBudgetSeconds` (30 by default). Both passes share the work: a page drawn for its rules is read there with its graphics and grids too, so this reading counts against the 45 seconds and the time of the conversion and no longer against the time of the second pass. When this time ends before the last page, the pages after that have no graphic hints and no place of their images, and the whole document has no drawn grids (the lines and coloured areas that enclose cells), so that it is never read half with and half without them; the problem reporter gets one sentence that says so ("Vector graphics partly detected: … of … pages not scanned within the time budget; no table is read from a drawn grid"). A page that was tried and failed costs only its own findings. What counts is less the number of pages than how long pdftocairo takes for one. On the developer machine (poppler 26.10) `bl-afp-2027-2030` (446 pages), `bs-budget-2027` (368) and `jorf-20230930-p000` (233) need 3 to 5 seconds of the 30, because 85 to 91 % of their pages are drawn for the rules already; `24.0790.01` of bs-docs (161 pages, about half a second each) gets no grids, as its 30 seconds end near page 140; it needs 38. A longer budget gives them, for example `new ReaderSettings(vectorBudgetSeconds: 60)`; a slower host needs it earlier. The cache key does not contain the budget: a document that is cached without grids gets them only from an empty cache directory.

**Two steps.** `openPdf($bytes)` looks the PDF up in the cache and otherwise counts its pages (and refuses a PDF that is too long); it returns an `OpenedPdf` with `isCached()` and `pageCount`. `parseDocument()` on it converts. Use this when a page has to be sent between the two, for example a frame with a loading hint while a large document is converted. The time budget of the conversion starts in `openPdf`.

## Reading report

Every conversion can say what it did not deliver as its layout would. Set `ReaderSettings::$readingReporter` (a `\Closure(ReadingReport): void`, the last constructor parameter) and it gets a `PdfReader\Report\ReadingReport` once per conversion that produced a document:

```php
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;

$settings = new ReaderSettings(readingReporter: static function (ReadingReport $report): void {
    if ($report->path === ReadingPath::PlainText) {
        // the whole document was read from the plain text, $report->fallbackCause says why
    }
    $lostShare = $report->wordCheck === null ? null : $report->wordCheck->lost() / max(1, $report->wordCheck->words);
});
```

- `path` (`ReadingPath::Layout` or `PlainText`) and `fallbackCause` (`FallbackCause`: `LayoutNotRead`, `StructuringFailed`, or `TooLittleTextInTheLayout`, which is a scan whose text layer pdftohtml does not see, also a layout that holds too little text once its scan pages are taken out). A document read from the plain text has paragraphs and a guess at headings and lists, but no tables and no footnotes.
- `pageCount` and `plainTextPages`: the PDF pages (from 1) whose text came from pdftotext, the scan pages on the layout path (see "Scan pages" above), every page on the plain path; `pathOfPage($pdfPage)` tells it for one page.
- `wordCheck` (`WordCheck`) or `uncheckedCause` (`UncheckedCause`), never both: the words of pdftotext counted against the document page by page. `words` of pdftotext; `found` in the document (also where it joins two words into one or splits one); `removedRightly`, the words of text that does not belong to the reading text; `lostWithReason` by reason and `lostWithoutReason`; `lost()` is both; `pagesWithLoss` lists every page with a lost word (`PageLoss`: `pdfPage`, `lostWithoutReason`, `lostWithReason` by reason, up to five `examples` of the words lost without a reason, the most frequent first). `words = found + removedRightly + lost()`.

The reasons of the list of removed text (the keys of `lostWithReason`; the rightful ones only count in `removedRightly`):

| Reason | Kind | Text |
| --- | --- | --- |
| `drawn-twice` | rightly | the second copy of a text drawn twice on the same spot (a shadow, a heavier look) |
| `written-twice` | rightly | a text whose characters were written twice ("ZZwwiisscchheenn"), read once |
| `outside-the-page` | rightly | text that lies outside the page |
| `tab-cut-by-the-page-edge` | rightly | a chapter tab that the right edge of the page cuts off |
| `page-number` | rightly | a page number |
| `running-header-or-footer` | rightly | a running header or footer |
| `contents-page-number` | rightly | the page number behind an entry of a printed table of contents |
| `document-number-under-the-title` | rightly | the number of the document under its title |
| `bullet-written-as-a-letter` | rightly | a bullet written as a letter (the "o" of Word); the list item shows its bullet |
| `printers-slug` | rightly | the slug of a layout program (file, page, date and time of the output) outside the text frame, left by a page placed into the page |
| `margin-furniture` | rightly | rotated text that repeats in the margin (the tab of a department or a chapter, the line of a printer) |
| `watermark` | rightly | a watermark set as text: large, pale text under the text of the page |
| `squeezed-text` | rightly | upright text squeezed into a width far too small for its letters (the name of an icon in an icon font) |
| `rotated` | loss | a rotated label at a graphic, in a row of labels (axis titles, turned column heads) or without a letter; rotated text whose place is not known (above all on a page without word boxes); a line of the other direction on a turned page; the lines of a sheet set sideways that could not be turned; other labels beside the text are read as margin notes, and a page set sideways throughout is turned and read |
| `unreadably-small` | loss | text too small to read, or a sign that the PDF gives no width (it shows nothing) |
| `text-of-a-graphic` | loss | a label inside a detected graphic (the graphic hint stands in its place) |
| `footnote-marker-of-a-heading` | loss | the number of a footnote marker in a heading, a contents entry or the title (they show no markers) |

What a project may show its readers: that the document, or which pages of it, were read from the plain text, and the share of the words that are missing with the pages they are missing on. A loss with a reason is a known limit of the library; a loss without a reason may be a fault of the library worth reporting (with the document and the examples).

The same goes to `ReaderSettings::$problemReporter` as sentences: "The layout holds too little text, the document was read from the plain text." (the other fallbacks were reported already), "Pages 18 to 33 and 40 had no text layer the layout could read; they got the plain text.", "412 words of the plain text are missing from the document (12 without a known reason), most on pages 30 to 35.", when too little memory was left for the check, "The words were not checked: too little memory left (needs about 106 MB).", when the check itself failed, "The words could not be checked: ..." and, when the reading reporter threw, "The reading reporter failed: ...".

The check runs only when a reading reporter or a problem reporter is set. It never changes the document; its own faults, those of the report and an exception of the reading reporter are caught (the reading reporter is called before the document is cached, and its fault goes to the problem reporter), while the problem reporter is called as it is everywhere in the conversion, so an exception it throws ends the conversion. It needs the PHP extension `intl` (else `UncheckedCause::IntlMissing`), the plain text of pdftotext (`PlainTextNotRead`; also when the budget was used up before pdftotext could run), the time it needs left in the budget of the conversion (`NoTimeLeft`: estimated as 8 microseconds per byte of the plain text) and the memory it needs left below `memory_limit` (`NotEnoughMemory`: estimated as 4 MB plus 80 bytes per byte of the plain text); a fault of the check is `CheckFailed`. The two estimates are measured on the corpora of the library, documents of Latin script and one Arabic document, with a margin; they are no guarantee: a text of other words, or a slower machine, can need more, and a check that runs out of memory ends the process (PHP cannot catch that). Its cost, measured on the corpora without poppler: a median of 3 to 42 ms per document by corpus, up to 0.8 s for a document of 446 pages (bl-afp) and 1.3 s for the Arabic one of the general corpus; the memory the process takes from the system at its peak grows by about a tenth for a document of a few hundred pages (bl-afp, 446 pages: 120 MB without the check, 128 MB with it; bs-budget, 368 pages: 92 MB either way). With the default `memory_limit` of 128 MB the check of such a document is skipped (`NotEnoughMemory`, about 106 MB needed for bl-afp, 73 MB for bs-budget) and the conversion succeeds; raise `memory_limit` to about 256 MB to have them checked. A document answered from the cache gives no report, nor does a refused one (`NoTextException`, `TooManyPagesException`, `TextExtractionFailedException`).

The corpus tool counts the same way (`bin/corpus words`); `tools/check-reading-report.php <store> <snapshot directory>` proves on a corpus that the reports of the conversion equal its words files.

## Ordering stages

The order of the stages matters (footnotes before lists, tables before paragraphs, ...). `Profile::standard()` builds its chain in an explicit order. A project that adds a stage of its own need not know that order: the stage says where it belongs by implementing `PdfReader\Structure\OrderedStage`.

```php
use PdfReader\Structure\{OrderedStage, ParagraphBuilder, StructureDraft, TableDetector};

final class SignatureDetector implements OrderedStage
{
    public function runsAfter(): array
    {
        return [TableDetector::class];   // the tables are read, the lines that are left are mine
    }

    public function runsBefore(): array
    {
        return [ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft { /* ... */ }
}

$profile = Profile::standard()->withStageOrdered(new SignatureDetector())->withIdentity('mine', '1');
```

A constraint names a stage class; a stage of a subclass matches, too. A constraint that names a class that is not in the chain is ignored (it says "if that stage is there"), a name that is no stage class throws an `InvalidArgumentException`.

- `withStageOrdered($stage)` puts the stage right behind the last stage it runs after, or, when it runs after none, right before the first stage it runs before (the end when its constraints name no stage of the profile). The constraints of the stages already in the profile that name the new stage count, too, so a stage without constraints of its own is accepted when a stage of the profile names it. A stage that nothing names and that has no constraint is refused: use `withStageInsertedBefore()` or `withStageInsertedAfter()`. Constraints that cannot all hold throw.
- `Profile::fromUnorderedStages($name, $version, $stages, $conventions)` sorts a list of stages by their constraints. The result is the valid order that is smallest by the given positions: at each step, of all stages whose predecessors are placed, the one given first goes next. Stages that wait for nobody keep the order they were given in; but a stage without constraints is not tied to its neighbours, so when B, given after A, must run before A, a plain stage given between A and B ends up before A (and before B), because only A waits. Stages that are no `OrderedStage` have only their given position. A cycle ("A runs before B runs before A") throws an `InvalidArgumentException` that names the stages of the cycle.

All standard stages implement `OrderedStage`, so the standard stages given in any order are sorted into the standard order (except fourteen pairs whose order does not matter; `tests/Unit/Profile/StandardProfileOrderTest.php`). The constraints of a stage name the stages that must run before or after it, so they also say which phase a stage belongs to: there are no separate fixed phases. The profile version is not changed by any of this: a project that changes the stages of a profile gives it a new version (`withIdentity()`).

## Conventions

`PdfReader\Profile\Conventions` holds the words and patterns of one language and one kind of document that the stages need. The defaults are those of the documents of the Grosser Rat Basel-Stadt (German, Swiss number format). A project that reads other documents passes its own values:

```php
use PdfReader\Profile\Conventions;

$profile = Profile::standard(new Conventions(businessNumberPattern: '\d{4}\/\d{3}'));
```

| Parameter | Meaning |
| --- | --- |
| `pageWord`, `pageOfWords`, `maxPageNumberDigits`, `pageNumberDashes` | how a page number is written ("Seite 3 von 7", "3 / 7", "- 3 -"; the dashes are read by the page number analysis) |
| `contentsTitles`, `defaultContentsTitle` | what a table of contents is called |
| `businessNumberPattern` | what a business number looks like (a regular expression without delimiters; a slash is written `\/`) |
| `thousandsSeparators`, `currencyWords`, `currencyPrefixWords`, `millionWord` | how an amount is written |

Words are quoted, so they may contain characters of regular expressions. An invalid value throws an `InvalidArgumentException`.

**Cache version.** With the default conventions the profile version is `Profile::STANDARD_VERSION`; with other conventions it is `Profile::STANDARD_VERSION` plus `+<fingerprint>`, so cached results of different conventions never mix. A project that builds a profile by hand gives it its own version (see `Profile::withIdentity()`).

Five further parameters are off by default:

| Parameter | Meaning |
| --- | --- |
| `referencePattern`, `referenceUrlTemplate` | a reference of the project in the text (for example a business number) and the URL it links to, with `{number}` where the match goes; both or neither |
| `referenceRules` | further kinds of references, each with its own URL: a list of `ReferenceRule` (pattern and URL template with `{number}`) |
| `pageReferencePatterns` | how a text names a page of its own document; each pattern has a group `page`. `Conventions::GERMAN_PAGE_REFERENCE` ("siehe Seite 16", "S. 54 ff.") is one to choose: it is not a default, because texts also name pages of other documents |
| `bracketedAmountsAreNegative` | whether "(1,5)" is a negative number; by default it is a former value and has no number value |

```php
$profile = Profile::standard(new Conventions(
    referencePattern: '(?<![\d.])\d{2}\.\d{4}\.\d{2}(?!\d)',
    referenceUrlTemplate: 'https://example.org/business/{number}',
    pageReferencePatterns: [Conventions::GERMAN_PAGE_REFERENCE],
));
```

**Several kinds of references.** Where references of different kinds link to URLs of different shapes, give one `ReferenceRule` per kind (a pattern is checked like `referencePattern`, and more strictly: it may not contain `_rule<number>`, `\Q`, `\K` or a backtracking verb `(*`, and it has to compile on its own, so that no parenthesis hidden in a class or in a `(?x)` comment leaves its rule). The rules are a list, without keys of their own. With rules, `referencePattern` may not name a group `_rule<number>` either. A slash in a pattern is written `\/`, also inside a character class.

```php
use PdfReader\Profile\ReferenceRule;

$profile = Profile::standard(new Conventions(referenceRules: [
    new ReferenceRule('(?<![\d.])\d{2}\.\d{4}\.\d{2}(?!\d)', 'https://example.org/document/{number}'),
    new ReferenceRule('(?<![\d.])\d{2}\.\d{4}(?!\.?\d)', 'https://example.org/business/{number}'),
]));
```

`referencePattern` is tried first, then the rules in the order of the list; where two match at the same place, the first wins. A web address, a DOI or an e-mail address goes before both.

**Not part of the conventions:** the lettered headings ("A.", "B."), the texts of the renderers (they are German and fixed for now) and the number values themselves. A space separates thousands, too; a number with spaces has one kind of space and no other separator.

## Headings

A line is a heading by its style (larger than the body text, or bold) or by a bookmark of the PDF; the number of such a heading gives its level. Three rules look beyond the single line:

- A line that continues the line above it (close below it and overlapping it sideways) is not a heading by its style: the rest of a hyphenated word, or the next line of a bullet item.
- A numbered line set like the body text is a heading when a printed table of contents (at least three lines with dot leaders and page numbers) lists the same number and title; the number gives the level. This finds headings in a bold font that `pdftohtml` does not report. A line that could be a list item (`1. Ausgangslage`) is left to the list detection, and a list under the title of a list of figures, tables or attachments counts for nothing.
- No line inside a table of contents is a heading.

Related for paragraphs: a line that begins with a raised small number (1 to 99, the clause of a law or a note) starts a new paragraph, unless a word is hyphenated before it.

## HTML tables

`HtmlRenderer` writes the header rows as `<th scope="col">` (`<th scope="colgroup" colspan="…">` for a label over several columns) and the cell of the row header column of every other row as a row header (`<th scope="row">`), unless it is empty. A cell over several rows or columns, in the header or below it, has `rowspan="…"` and `colspan="…"`, and the cells it covers are not written; a `rowspan` ends with the `<thead>`, because HTML cuts it there. The model carries this column (`TextBlock::$rowHeaderColumn`, null for a table without row headers): it is the first column, or the second where the first holds account numbers or codes. A row header has to be a label, so a table whose first column holds running text (a synopsis, parallel texts in two languages, a box of challenges and measures) has plain cells only below its header row. A table of amounts (at least 40 % of the filled cells right of the first column are numbers or amounts such as `10'000 CHF`, `8.0 Mio. CHF` or `+3.0 FTE`) always has row headers. In other tables the first column holds running text when one of its cells below the header row begins as a list item (`•`), ends a sentence and is longer than 80 characters, or is longer than 130 characters. Known limit: a table of short text cells (lines of one or two sentences under 80 characters, or short fragments) keeps its row headers. The thresholds were chosen on the two corpora of this library and of bs-docs.

The renderer sets no alignment itself; the look lives in the stylesheet of the project, and browsers centre `<th>` by default. It writes classes as hooks: `cell-right` on cells read right-aligned and on the header cell over a column of amounts, percentages or years (from `columnKinds`; a header over several columns gets none from that rule, but a header cell read right-aligned keeps the class), `cell-bold`, `cell-italic` and `indent-N`, each with the class prefix of the renderer (default `pdf-`, so `pdf-cell-right`). A starting point: `th { text-align: left; } th.cell-right { text-align: right; } th[scope="colgroup"] { text-align: center; }`.

## Column reading

The layout reader first measures the columns of every page and of the whole document (`ColumnAnalysis`) and then builds the lines: text columns are read one column after the other, a table stays in whole rows (the numbers of all its columns end up on one line), and the halves of a double-page spread are read one after the other. There is no option for it (the reading of release 1.0.0, which cut a row at a gutter that looked like the gutter of running text, is gone since release 3.0.0).

On the reference tables of the library corpus this reading finds 23 of 23 tables, 17 of 23 with the right shape and 375 of 404 rows exactly (92.8 %) with no missing number; the column analysis is right on all 35 reference pages (`tests/Corpus/columns.tsv`). Drawing the pages with many amounts also reads the rules of pages that stage 1 of the amount grids does not need; where such a page holds a ruled synopsis, it is a table now (7 of 166 documents of bs-docs changed this way, better in each, but a document with one bold heading style left can lose it: 26.0321.01 page 7 "Beilagen"). Known limits:

- **Text-cell tables.** A synopsis (two or three columns of paragraphs that start on the same rows) is read as a table: one row per gap in all columns, one cell per column and row, the title row of the columns as header row. Known limits: a region can end early where the column analysis cuts the page, and the thresholds were tuned on the corpus of this library and of bs-docs only.
- **Ruled tables.** Where the columns of such a page are divided by a drawn rule, the reader also reads the drawing of the page (`pdftocairo -svg`): a vertical rule in the gutter and at least two rules across all columns make a table of text cells with the columns and rows as drawn, also where the cells touch without any gap. The rules alone separate the rows of a box; a gap in all columns ends a row, too. The first line is the header row when its cells are short and either bold or stand above a bullet list in every column (pdftohtml does not report some bold fonts). Only the pages with candidate columns, with text side by side or with at least 10 amounts are drawn, within 45 seconds in all (not a setting) and within the time of the conversion. If the rules of one of these pages cannot be read, no page of the document uses rules: this is reported to the problem reporter and the document is answered. Where another reading may do better (a page over its time limit, the 45 seconds or the time of the conversion used up, `pdftocairo` failing or missing), the document is **not cached**. A drawing over a limit of the drawing reader (`PopplerLimits`, 8 MB by default; large embedded pictures count) or a damaged drawing ends the same way every time, so such a document is cached without rules; raising the limit needs an empty cache directory, because the cache key does not contain the limits. Known limits:
  - A grid that holds a picture, a chart or a map (a dashboard) is not read as a table, also when it is a table with a picture in a cell.
  - Whether a ruled table with narrow columns (closer than 150 pixels) is a table of text depends on what its cells hold. One with fewer than two rows with text in two columns, or with numbers only in 40 % or more of the cells right of its first column, is refused: unless the reading of amount tables takes it, it stays paragraphs, and its lines may be read in another order than in release 4.5.0.
  - In a ruled table without rules between its rows, only a gap ends a row, so rows of a single line at the usual line distance become one row.
  - On a page whose text is mostly in such tables, the line distance for the remaining paragraphs is measured on headings, and lines that belong to different paragraphs can be joined.
  - A table that runs over a page break is one table per page; pages that are double-page spreads are not refined.
  - The thresholds were chosen on the two corpora only, and the drawings of poppler 20.11 were checked on a test file only.
- **Large tables with footnotes and section headers.** In the large tables of bl-afp-2027-2030, footnotes and section headers stay rows of the table.
- **Columns beside a rule.** Where a drawn vertical rule separates two or more columns of text, the columns are a table also without a band of the column reading: when rules cross all columns at least twice (a framed table, a synopsis), or when the paragraphs of the columns start on the same rows (parallel texts in two languages, as the German and French agreement of 26.0645.01 pages 41 to 48; a row is a pair of paragraphs, and headings stand in cells). Columns of flowing text beside a separator rule stay text, as their paragraphs start wherever they fall. So the reader also draws the pages where text stands on both sides of a gutter. Known limits: a table over a page break is one table per page (see below); that flowing text beside a rule stays text is proved by a test with made up text only, as neither corpus holds such a page; two paragraphs that no white line across all columns separates are one row; a line that reaches left over the rule (a list marker set out) keeps its box as flowing text (23.5237.03 page 13).
- **A cell cut by a page break.** Where the next page begins with a box that has the column rules of the table above, and a cell of its first row goes on (a word hyphenated at the end, no sentence end before a small letter, or a comma where the box has text in that column only), the rest goes back into the last row of that table; the further rows are the table of their own page. The first row of the box ends at its first row rule; where no rule runs inside it, at the first white line across its columns (so further paragraphs of the same cell start rows of their own). Known limits: a header row repeated on the new page is the first row of the box, so nothing is joined; a cell that was cut exactly at a sentence end starts a row of its own in the next table; a box without horizontal rules of its own on a third page in a row is not read.
- **Goals tables.** A table of goals and measures can stay paragraphs (26.1326.01 page 28).
- **Tables that TableBuilder refuses.** A wide table whose last cell holds a footnote number in the same text fragment, a table with a rotated tab letter in its header, or cells such as `2025 - 2026` stays a paragraph per row: no text is lost, but there is no table. A drawing around such a table can then make `VectorFigureStage` take the page for a graphic and drop its text (a few pages of the budget of Basel-Stadt). Footnote numbers and tabs that stand as their own fragment right of a table (at most 25 pixels wide) are cut out of its rows; wider fragments are cells and stay.
- A text-columns region can end one row too early when the last row of the right column is indented (a hanging indent), so that two columns are glued in that row.
- The results depend on the poppler version, as everything else.

### Page numbers

Page numbers and running headers are removed by the page numbering scheme of the whole document (`PageNumberAnalysis`, run by the layout reader; `PageNumberRemover`, the first stage of the standard profile). Lines that repeat in the header and footer zone and are no page numbers of the scheme (a running header with the same text on many pages) are removed as before (`RepeatedLines`), now only where they stand above or below the text frame.

The page numbering scheme is the offset between the page of the PDF and the printed number, per run of pages (a section; a restart of the count starts a new one). Pages without a number inside a section (a picture page) keep their expected number, a number is never invented, and a count that is not clear (two counts with the same support on the same pages) gives no page numbering scheme for those pages. The analysis reads the forms of the conventions (`12`, `Seite 12`, `12/40`, `Seite 12 von 40`, `- 12 -`, digits with gaps such as `1 0`), numbers on the left and right of a double-page spread (each half has its own number), numbers that alternate between left and right pages, a count that moves from the footer to the head (a synopsis that turns to landscape pages), and two layers of numbers on one page (the number drawn last is the visible one, the covered one is removed with it). A running header with a changing title (`3.12 Nichtzweckgebundene Positionen 303`) is removed whole when its number is the expected one and, on at least two other pages of the section, its title recurs or the title of another running header stands in its place and style (same row, the number at the same end, one edge in common within 3 px, same weight and size: a chapter of a single odd page has its title once); a table of contents entry in the foot of a page stays.

`ListDetector` ranks the indentation of list items per page: where the running header at a page break is removed, a list runs over several pages, and the pages of a document may have alternating margins (`bs-budget-2027`, pages 19 to 21: the bullets stand at x=313 on odd pages and at x=305 on even ones). Each page of a list is ranked on its own; an item that stands at an indentation that an earlier page of the list had (within 2 pt, the latest such item counts) takes the level of that item, and the other items of the page are placed relative to the first matched one. If the matches would change the order of a page (a negative rank, or an item further right that would not get a deeper level), they are ignored for that page and its items keep their ranks within the page.

Known weakness of the per-page ranking: it knows only the indentations that earlier pages of the list showed. A sub-list that continues onto a page with the other margin and has no top item there is ranked as a top list when none of its indentations was seen before (page A at 108 and 128, page B only at 120: the items of page B are level 1, level 2 would be right). The same happens where a sub-list starts on a page whose margin differs from that of its parent list.

This reading came with release 2.0.0. The change against 1.3.0 is proved on bs-docs and the library corpus: 12 of 166 documents and 4 of 8 differ, only in page numbers, running headers, covered layers of two overlaid numbers, `- n -` numbers and labelled footers, which are removed; the numbers of footnote texts stay. The zone of the numbers was the fixed 12 % of the page height in release 2.0.0; the next release replaces it by the text frame (see "Upgrading from 2.0.0"). On the reference of pages (53 pages of the 8 documents of the library corpus) the page numbering scheme reads 53/53, where it was tuned, so the figure says little about other documents. Known weaknesses:

- A line that holds the page number and another text that neither recurs nor stands in the place and style of the titles of other running headers (a chapter title page) stays whole. A safe rule would cut only the number out of the line (a separate run, the expected number, at the side of the section); it is not built yet. Running titles that change weight from page to page (`rpi4-brief`) are not matched by place.
- A page without any number outside a section, a stamp at the foot (`v2021... 1`) and a section with fewer than three numbered pages (two with the page word) have no page numbering scheme and keep their lines.
- Where two layers lie on a page, the one drawn last counts as visible; a page that covers it with a white box is not seen.
- Header and footer lines that are body text (inside the text frame) stay as text; they are not page furniture.
- Per-page ranking of lists cannot tell a page that starts with deeper items at an indentation that no earlier page of the list had from a page with another margin: it ranks such a page among its own items (a sub-list that starts on a new page at an indentation not seen before becomes level 1).
- A document with a long run of pages without a number (more than 12 in a row) starts a new section.

Compare two states of the reading on your own documents with the corpus tool: `bin/corpus run BASE HEAD`, `bin/corpus columns` (the analysis against the reference of `tests/Corpus/columns.tsv`) and `bin/corpus tables A B`.

## Raw data (schema 2)

`Document::toArray()` (the JSON of `JsonRenderer`) has `schemaVersion` 2, `title` and `blocks`. `Document::fromArray()` returns `null` for another version and for data that breaks the rules below.

**Text and spans.** The text of a block or a table cell is plain text. What it means besides its letters is a list of `spans` (`InlineSpan`: `start`, `end`, `kind`, `target`); offsets count characters (code points), `end` is exclusive.

| `kind` | meaning | `target` |
| --- | --- | --- |
| `footnote` | a footnote marker, zero-width (`start == end`): the text holds no digit for it | the number of the footnote in the document |
| `url`, `email`, `doi`, `reference` | a link (`reference`: see `Conventions::$referencePattern` and `$referenceRules`) | the link target |
| `page` | a page reference (only with `Conventions::$pageReferencePatterns`) | the printed page |
| `bold`, `italic` | part of a table cell in another style than the rest | none |

A renderer ignores kinds it does not know; `fromArray()` refuses raw data with a kind it does not know. Spans do not overlap partly; only `bold` and `italic` may contain other spans or lie inside them. Every block with a text and every cell has the key `spans` in the raw data; for headings and tables of contents the list is empty (tables and hints themselves have no key). Spans, `rowHeaderColumn`, `columnKinds` and `value` are set by the last steps of the pipeline, **after your stages, and replace what a stage has set** (a cell keeps only its bold and italic spans). A `colspan` above 1 and a `rowspan` that a stage has set are kept; the last steps only add a `colspan` to a label of a header row that has none. The links are found at the end of the pipeline, so a `Document` that you build yourself shows links and footnotes only where you pass `spans` to `TextBlock` and `TableCell`.

**Pages.** `pdfPage` (from 1) is the page where a block starts, `printedPage` the number that page prints (a string; absent where it prints none). Plain text read without a layout has neither. A figure or graphic hint keeps its page in `pdfPage`, too.

**Tables.** `rows` hold `header` and `cells`; several leading header rows are possible. A cell has `text`, `alignment`, `bold`, `italic`, `indent`, `spans` and, only when they apply, `colspan` (a cell over several columns, in any row), `rowspan` (a cell over several rows) and `value` (`number`, an integer or a float, and `unit`, for example `%` or `CHF`, or null). The cells that a span covers, to the right, below and in the rectangle of both, stay in their rows, empty and without a span of their own, so every row has the same number of cells; `fromArray()` refuses a table with a span that leaves the table or covers anything else. The text stays as printed. A cell that means "no number here" ("n.a.", "k.A.", "x", ">100%") has no value. A point is a decimal sign in the whole document once one cell can only be decimal. A table has `rowHeaderColumn` (absent for a table without row headers) and `columnKinds`, one of `text`, `amount`, `percent`, `year`, `reference`, `account` per column (absent when not read). A kind is only set where the cells show it; everything else is `text`.

**Own kinds and data.** A block of kind `custom` has a `customKind`; every block may have `meta` (see "Own block kinds").

## Own block kinds

`BlockKind::Custom` with `TextBlock::custom($customKind, $text, $spans, $meta)` puts a block of a kind of your own into the document. The name is lower case letters, digits and hyphens, starting with a letter (at most 64 characters). Every block has a free `meta` (`withMeta()`; keys are strings of at most 64 characters, values strings, whole numbers, finite numbers or booleans). HTML and Markdown write a custom block exactly as a paragraph (with its spans and page anchors) and ignore `customKind` and `meta`, with one exception: the kind `TextBlock::MARGIN_NOTE` (`margin-note`) is known to them (see "Margin notes"). A renderer of your own may use `customKind` and `meta`.

A stage turns what it recognises into a custom block; the stages after it and the renderers pass it on:

```php
final class ProtocolHeaderStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        $items = array_map(
            static fn(FlowItem $item): FlowItem => $item->block?->kind === BlockKind::Paragraph && str_starts_with($item->block->text, 'Protokoll der Sitzung')
                ? FlowItem::ofBlock(TextBlock::custom('protocol-header', $item->block->text, [], ['role' => 'header']), $item->pageIndex, $item->pageHeight, $item->bounds())
                : $item,
            $draft->items,
        );

        return $draft->withItems($items);
    }
}
```

## Margin notes

Some reports set short notes in a margin beside the text (a few words that name what the paragraph beside them is about, hyphenated at the line end). The standard profile reads them with `MarginGlossExtractor`: the note is cut off the lines it stands in and becomes a block of its own, a custom block of the kind `margin-note` (`TextBlock::MARGIN_NOTE`), placed before the paragraph its first line stands beside. The note gets the page of that paragraph. A page has notes when its body text ends at a common edge, measured only on the long lines that share their left edge with another one (the title of a chart that stands alone does not move it; a page with few long lines takes the edge of a page beside it where its own agree), the space beyond the edge is narrower than the body text (a wider space is a column of the page, the titles of its charts are no notes), at least two lines of short runs (up to six words and forty characters, the first line of a note is not mostly numbers) stand beyond it and share their left or right edge, and the lines are no table rows; a note has up to eight lines, and one with a footnote marker stays in the text. On the right margin this holds for any gloss. On the left margin (as in the reports of Basel-Landschaft) most of the glosses of a page must wrap onto a second line, because the terms of a glossary, the labels of a form and the first column of a table are single lines left of their text; no note stands under the heading row of a table (a bold row with a word of letters beside the column of the notes; a bold row of totals such as "Total 256.3 0.0 256.3" is none).

A rotated label beside the text (a form hint, a section label, a photo credit) is a margin note too: `RotatedLabelReader` places it before the paragraph, table or heading at the height of its upper edge. A label at a graphic or in a row of labels (axis titles, turned column heads) and one without a letter stay out and are listed as removed text with the reason `rotated`.

A project that wants no notes from rotated labels leaves the stage out; all rotated labels are then listed as removed text with the reason `rotated`:

```php
use PdfReader\Structure\RotatedLabelReader;

$profile = Profile::standard()->withoutStage(RotatedLabelReader::class)->withIdentity('mine', '1');
```

Which labels stand at a graphic the stage learns from `VectorFigureStage`. A profile without that stage, or with a replacement that hands on no graphics (`StructureDraft::withAcceptedGraphics()`), reads the labels inside and beside graphics as margin notes, unless they stand in a row of labels or have no letter.

HTML writes `<aside class="margin-note">…</aside>` (with spans and page anchors as for a paragraph), so the stylesheet decides how to show it, for example `aside.margin-note { float: right; width: 12em; font-size: .85em; }` or a block above the paragraph. Markdown writes a paragraph in italics (`*text*`, or `<em>text</em>` where the text holds a `*`). The JSON has `"kind": "custom", "customKind": "margin-note"`; a renderer of your own that knows no such kind should write it as a paragraph.

## Plain text

`PlainTextRenderer` writes the document as text without any markup (no tags, no Markdown marks, no link syntax), for search indexes, summaries, e-mails and terminals. It takes the address of the PDF and the `Labels` like the Markdown renderer: `new PlainTextRenderer($pdfUrl, Labels::english())`. The rules, all of them:

- The title of the document (if it has one) comes first, underlined with `=`. Blocks are separated by a blank line; one line feed ends the text; a document with nothing to write gives an empty string.
- A heading of the first level is underlined with `-`; deeper headings are a line of their own without an underline. No level is skipped; a heading without text is not written.
- A paragraph is its text: a link is its text only, bold and italic are dropped, a footnote marker is `[n]` with the footnote number as printed (where the document has no such footnote, the marker is its bare number glued to the word: `und7`). A margin note and a block of an own kind are paragraphs.
- A list item starts with its printed marker; a deeper item is indented by two spaces per level, the lines of an item that go on stand under its text.
- A table is rows of aligned columns, two spaces between them, numbers right-aligned as in the PDF; the line breaks of a cell become ` / `; a line of hyphens separates the header rows from the rows below; a cell with a `colspan` stands in its first column, one with a `rowspan` in its first row. The table of contents is its title and one line per entry, indented by level.
- A hint at figures or graphics is `[Abbildung im PDF, Seite 17]` (the words are the `Labels`), followed by `[<pdf address>#page=17]` when there is an address.
- A quoted block is indented by four spaces.
- The footnotes come at the end, under the title of the footnote list (underlined with `-`): `[n] text`.

Page anchors are HTML and Markdown things; the plain text has none.

## Labels

The renderers write a few fixed texts besides the text of the document: the title of the footnote list ("Fussnoten"), the accessible names of the table of contents, of every table ("Tabelle 2"), of a footnote marker ("Fussnote 1") and of the link back to the text ("Zurück zum Text"), and the words of the hints at figures and graphics ("3 Abbildungen im PDF, Seite 17"). They are the values of `PdfReader\Render\Labels`, an immutable object that `HtmlRenderer`, `MarkdownRenderer` and `PlainTextRenderer` take as their last constructor argument. The default is German (`Labels::german()`); `Labels::english()` is the English set:

```php
use PdfReader\Render\HtmlRenderer;
use PdfReader\Render\Labels;
use PdfReader\Render\MarkdownRenderer;

$html = new HtmlRenderer($pdfUrl, 'pdf-', Labels::english());
$markdown = new MarkdownRenderer($pdfUrl, new Labels(figureSingular: 'Picture', figurePlural: 'Pictures'));
```

| Parameter | Meaning |
| --- | --- |
| `footnotes`, `backToText`, `tableOfContents` | the title of the footnote list, the name of the link back, the name of the table of contents |
| `table` | the name of a table, with `{number}` for its number in the document |
| `footnoteReference` | the name of a footnote marker, with `{label}` for the printed footnote number |
| `figureSingular`, `figurePlural`, `graphicSingular`, `graphicPlural` | the nouns of a hint; the plural follows the count ("3 Abbildungen") or stands alone where a page has more than twelve |
| `hintAtPdfPage` | the text of a hint, with `{subject}` ("3 Abbildungen") and `{page}` |

Not every renderer writes every text: the hint nouns and `hintAtPdfPage` are used by all three renderers; `footnotes` by HTML and plain text (Markdown writes no title for its footnote definitions); `backToText`, `tableOfContents`, `table` and `footnoteReference` are accessible names and only HTML writes them.

A text is plain text: the renderers escape it for HTML or Markdown. An empty text, one with a line break or invalid UTF-8, or a template without its placeholder throws an `InvalidArgumentException`. The text of the document itself (headings, the title of a table of contents, cells) is never a label.

## Cache and purging

`FileParseCache` keeps one JSON file per key. Every entry starts with a clear text header (`cache`: the `CacheKey::FORMAT_VERSION` of the library that wrote it, the name and the version of the profile of the key) next to the `schemaVersion` of the document, because the file names are hashes. An entry without the header (written by a release before it) is a miss when looked up and is deleted.

When the size limit is exceeded, a store first deletes the entries that no key of the current library reaches any more (older format, other schema version, no readable header; an entry whose header is current is kept, even if its body is damaged: a lookup deletes that one) and only then the oldest of the others. Pass `currentProfiles: [$profile->name => $profile->version]` (the last constructor parameter; the name and the version of the profile you parse with, which for `Profile::standard($conventions)` is `standard` and `Profile::STANDARD_VERSION` plus a fingerprint) to let that pass also delete entries of an outdated version of the named profiles. A name may have several current versions (`[$profile->name => [$versionOne, $versionTwo]]`), for example when one cache directory serves several conventions. A profile that is not named is never judged by its version. The entry that a store has just written is never deleted by its own size sweep. Only the first bytes of each entry (its header) are read, so the sweep stays cheap on a full cache.

To clean a directory in one pass, for example from a cron job, use `CachePurger`:

```php
$report = (new CachePurger('/var/cache/pdf-reader'))->purgeOutdated(CacheKey::FORMAT_VERSION, [$profile->name => $profile->version]);
// $report->numberOfRemovedEntries, numberOfKeptEntries, removedSizeInBytes, keptSizeInBytes
```

It looks only at regular files named like entries (64 hex characters and `.json`), never at links, temporary files of a write that is going on or other files. A file that vanishes meanwhile is ignored, and an entry that was rewritten or replaced between the check and the delete (inode, size and age are compared again) is kept.

## Upgrading from 4.7.0

Release 4.8.0 is a minor release: the public API only grows, `Document::SCHEMA_VERSION` stays 2. The standard profile version is `43` (4.7.0: `42`) and `CacheKey::FORMAT_VERSION` is 50 (4.7.0: 49), so every cache entry of 4.7.0 is a miss and its document is parsed again once.

- **A drawn grid with text is a table.** A new stage of the standard profile, `DrawnGridTableDetector`, reads the grids that the drawing of a page shows (lines, or borders between tints) and that no other stage has made a table, when two cells side by side hold text; before, their cells were running text. The rows and columns are the drawn ones, without those that hold no text; where a table draws a line only under its header or between groups of rows, the lines of text that stand side by side in all cells are rows too, unless they are wrapped text. In the same way a gap at the same place from cell to cell parts a drawn column (an amount and its percentage, a label and its number), and a cell over several columns whose texts stand in these columns with a gap between them is cut into them; a label over several columns stays one cell. A cell drawn over several of them has a `rowspan` or a `colspan`. A chart whose bars stand on its grid lines, a grid with a picture, a grid with a line down that ends beside a line of text (a timetable whose lines join the times of a train) and a double page are left. A grid is left as text too when its text gives no sure cells: when its only line is a word with lines between its letters, when a side of a cell lies in the middle of a word of a longer text, when a cell goes on over the end of the page, when another stage has taken a text of its cells for a note in the margin or a footnote, when a text of a cell goes on outside the frame, or when one drawn row holds several rows of text that cannot be parted. A single row is no table either (the frame around a title), unless the grid draws an empty row of the same columns too, another stage has made a table directly below it, or its cells hold several lines side by side with no text directly below. A grid with a line of the first paragraph of the document, or of what stands before it, stays text, so that no table takes the title, and so does a grid whose cells hold a numbered heading of the outline ("2.1 …" after the heading 2 or before 2.2), so that no section is missing. A heading in a cell of such a grid is the text of the cell, so a link to it from the table of contents ends; the same holds for a heading in the grid that a table stage of before now takes as its header row. Where the grid becomes no table, the heading, the entry of a table of contents and the quote are what they were. The numbers of notes that stand in the margin beside the rows are a last column of the table. Where another stage has read only a part of a grid, a list in the rest of it begins with its first marker, also directly below a row, when a second marker of the same kind stands further down in the same cell.
- **A table may be part of a quote.** `TextBlock::$quoted` may be true for a table too (before, only for paragraphs and list items): one whose lines all stand inside a quoted text, so that the quote around it stays one. The renderers write it into the block quote.
- **A table cell may span rows, and columns in any row.** `TableCell` has the new member `$rowspan` (1 by default, the last parameter of the constructor), in the raw data the optional key `rowspan`, written only when above 1. A `colspan` may stand in a row below the header too; before, only a header cell had one. Raw data of 4.x stay valid.
- **The other direction does not hold.** The releases up to 4.7.0 refuse raw data with a `colspan` in a row below the header (`Document::fromArray()` returns null), and they ignore `rowspan`: the text then stands in the first of its rows, with empty cells below it. A project that hands raw data to another one updates the reading side first.
- **A renderer or a stage of a project** that builds a new `TableCell` from another one carries `$rowspan` along, and a renderer that leaves out the cells under a `colspan` does the same for those under a `rowspan`. One that knows no spans needs no change: the covered cells are empty.
- **A project that builds the objects of the reading itself hands the drawn grids on.** Without them a document has no table of a drawn grid, and nothing reports it: its cells stay running text, as in 4.7.0.
  - An extractor of a project fills `VectorRegionScan::$drawnGrids` with the grids that `SvgDrawingReader::readDrawing()` gives together with the regions (`PageDrawing::$grids`). The converter uses them only when the scan reached the last page.
  - A corpus worker of a project passes them to `PdfLayout::withDrawnGrids()`, else it tests other tables than the converter makes (`src/Corpus/RecordedDrawings.php` shows how, also for a git state that does not know them yet).
  - A stage that builds a new draft with `new StructureDraft(...)` carries `$drawnGrids`, `$openedHeadings`, `$linesOfMarginNotes` and `$pageTurns` along; the `with…()` methods keep them, as those of `PdfLayout` do. One that builds a new `FlowItem` for a line carries `$isRestOfATableLine` and `$headingOfTheLine` along, or uses `FlowItem::withRewrittenLine()`; one that builds a new item for a heading or a table carries `$linesOfTheBlock` along (`FlowItem::withLinesOfTheBlock()`).

  These members are `@internal`: a project that uses them checks that code at every update of the library.

Compared on the host of bs-docs with poppler 20.11 (205 documents, 180 of them of bs-docs): of the 2,574 tables of 4.7.0 all are as they were but three, which got their header row back; no text is lost, and the new tables are the same as with poppler 26.10 but for one sign that the older version does not read.

## Upgrading from 4.6.0

The public API only grows, `Document::SCHEMA_VERSION` stays 2. The standard profile version is `42` (4.6.0: `40`) and `CacheKey::FORMAT_VERSION` is 49 (4.6.0: 47), so every cache entry of 4.6.0 is a miss and its document is parsed again once.

**What readers of the output see:** other hints at figures and graphics; the text of a document does not change. A hint says what the page shows, not how the PDF stores it:

- **Images that touch count once.** A photograph that the PDF holds in pieces, a map with its legend or a collage is one figure ("Abbildung", not "8 Abbildungen"). "Touch" means at most 6 pt apart, so photographs with a hairline between them are one figure too.
- **A picture that fills its page has a hint**, such as a title photograph or a plan, unless more than 12 lines of text stand on the page: then it is the background of the page. A cover photograph with a longer list of contents on it therefore has none, and cover art that is a pixel image has one.
- **A picture and a drawn graphic that touch are one figure** with one figure hint. "Grafik" stands only for what is drawn throughout.
- **A wide image has a hint**, such as a flow diagram or a table set as a picture. The bound of four to one, which kept them out, holds only for images whose place on the page is not known.

An inch in both directions stays the smallest figure, so a logo or a signature of that size still counts.

**What a project may have to change:**

- **An extractor of a project that builds its own `VectorRegionScan`** may fill the new optional member `$placedImages` with the images that the drawings place (`SvgDrawingReader::readDrawing()` gives them together with the regions). Without it images are judged by the image list alone, as in 4.6.0, with two differences: an image that fills its page is a figure when at most 12 lines stand on the page, and the image list now holds entries that were skipped before, those printed with less than one pixel per inch (`PdfImage` with the resolution 0). An extractor that cannot list the images must throw in `extractImages()`: an empty list says that there are none.
- **A project with its own corpus worker** passes the placed images to the layout with `PdfLayout::withPlacedImages()`, beside the regions, else the worker tests other hints than the converter gives. `src/Corpus/RecordedDrawings.php` shows how, also for a git state that does not know them yet.
- **A stage that builds a new draft with `new StructureDraft(...)`** carries `$placedImages`, `$lineCountsByPage`, `$pageTurns` and `$graphicsInFigures` along; the `with…()` methods keep them, and a project that copies a `PdfLayout` or a `VectorRegionScan` keeps `$placedImages`. Without the lines per page a page counts as one without text, so a background gets a hint; without the page turns a picture on a page set sideways is compared at the wrong place; a draft that loses `$graphicsInFigures` after `VectorFigureStage` loses the hints of these graphics.
- **A stage between `VectorFigureStage` and `FigureHintInserter`** finds the hint of a graphic that is part of a figure still in the flow, marked with `FlowItem::$isPartOfAFigure`, and hands it on as it is; `FigureHintInserter` takes it out. A profile without `FigureHintInserter` keeps these graphic hints.
- **A stage in place of `FigureHintInserter`** also reads `StructureDraft::$graphicsInFigures`: `$graphicsWithoutText` no longer holds the graphics that a picture touches.
- `PopplerLimits::$maxDrawnPathsPerPage` now bounds the images that a drawing places as well. Past it a page keeps its graphics, and its images are judged by the image list.

**What handing on the placed images costs:** `SvgDrawingReader`, its result `PageDrawing`, `PlacedImage` and the members that hold the placed images are `@internal`. They are not covered by semantic versioning and may change in any release. A project that fills `$placedImages` checks that code at every update of the library; one that leaves it empty has its images judged by the list.

Compared on the host of bs-docs with poppler 20.11 (166 documents of its corpus): the same ten documents change against 4.6.0 as with poppler 26.10, in their hints only, and the hints of all documents are the same with both versions. Between the two poppler versions the reading of 4.7.0 differs in the same seven documents as that of 4.6.0.

## Upgrading from 4.5.0

Release 4.6.0 is a minor release: the public API only grows (checked by `tests/Unit/PublicApiTest.php` and by comparing the signatures of all non-`@internal` classes of 4.5.0 and 4.6.0 with reflection). `Document::SCHEMA_VERSION` stays 2. The standard profile version is `40` (4.5.0: `34`) and `CacheKey::FORMAT_VERSION` is 47 (4.5.0: 41), so every cache entry of 4.5.0 is a miss and its document is parsed again once.

**What readers of the output see:** text that release 4.5.0 left out is now in the document.

- **Pages set sideways are read.** A page whose text stands turned by a quarter throughout, such as a wide table, is turned upright and read like any other page, see "Rotated text" under "Usage".
- **Rotated labels are margin notes.** A rotated label beside the text (a form hint, a section label, a photo credit) becomes a block of the kind `margin-note`, so documents that had no margin notes may have some now. A stylesheet needs a rule for `aside.margin-note`, see "Margin notes", which also says how a project leaves the notes out (`withoutStage(RotatedLabelReader::class)`).
- **Text on photographs, dark panels and tinted cells is read.** A drawing that is nothing but the background of its text is no graphic any more: its graphic hint goes, and its text becomes headings, paragraphs or a table. But an organigram of filled boxes joined by lines stays a graphic with its hint, and the labels on an image with a few small marks leave the text as they do without the marks. Whether a drawing is a graphic or the background of its text is decided once, so a page is no longer read half as headings and half behind a hint.
- **More tables.** A ruled table keeps its grid when its cells are tinted, and a ruled grid with narrow columns beside a drawn rule is a table of text when its cells hold text. Among them are wide project plans of 25 and more columns: a page that shows tables should let them scroll sideways.
- **Watermarks set as text are removed** (large, pale text under the text of the page), where they stood in the document as headings or inside paragraphs.

**What a project may have to change:**

- The list of removed text has three new reasons, all rightful: `margin-furniture`, `watermark` and `squeezed-text`, see "Reading report". They count in `removedRightly`; a project that translates the reasons one by one adds them.
- `VectorRegion` has a new public property `$backgroundBoxes` (an optional constructor parameter). A project that builds or copies `VectorRegion` objects itself must carry it, else text on backgrounds stays out as before. A second new optional property, `$isJoinedByConnectors` (the constructor parameter after it), is carried the same way, else the labels of an organigram of filled boxes enter the text. A region serialized by an older version cannot be read.
- `VectorRegion::$rasterOnly` is now also true for an image of at least an inch in both directions with nothing but small filled marks (under an inch in both directions) on or beside it; `$pathCount` counts the marks too, so it may be larger than the number of images.
- A project that builds a `StructureDraft` itself need not set the new `$regionsJudgedAsGraphics`. A stage of a project changes a draft with its `with…()` methods, as before; one that builds a new draft with `new StructureDraft(...)` drops the answer which regions are graphics, and `VectorFigureStage` then judges them again, as in 4.5.0. What a stage changes between `HeadingDetector` and `VectorFigureStage` no longer changes that answer.
- `pdftotext` runs again for a document with rotated text (`-bbox-layout`, one or more calls, only for the pages that need it and within the time of the conversion). When it fails, the page is read without the places of its rotated text and the problem reporter gets one sentence.
- A project with its own corpus worker passes the recorded word boxes, as well as the drawn rules, to `PopplerXmlLayoutReader::read()`, else the worker does not test rotated text (`bin/corpus-structure` shows how). Run `fetch` once on an older store: it adds the word boxes.
- `bin/corpus run` now works with four processes by default (`--jobs N`). A project with its own worker has to know that it is started once per state and document, on a store that holds only this document, with 120 seconds each. A worker that needs all documents at once runs with `--jobs 1`, as in 4.5.0. The snapshots stay the same.

Compared on the host of bs-docs with poppler 20.11 (166 documents of its corpus): the same ten documents change against 4.5.0 as with poppler 26.10, with the same figures; the words left out with a reason fall from 2630 to 2173, those lost without one from 522 to 475. Between the two poppler versions the reading of 4.6.0 differs in the same seven documents as that of 4.5.0.

## Upgrading from 4.4.1

The public API only grows: the namespace `PdfReader\Report` (`ReadingReport`, `ReadingPath`, `FallbackCause`, `UncheckedCause`, `WordCheck`, `PageLoss`) and the last parameter `ReaderSettings::$readingReporter`, see "Reading report". The reading changes in four points (profile version 34, cache format 41). First, a running header with its page number whose title stands only once in its section is removed when it stands in the place and style of the titles of other pages (see "Page numbers"). Second, more margin notes are found: the edge of the body text is measured on the lines that share their left edge (the title of a chart beside it no longer moves it), a bold row of totals above a note is no heading row of a table of two columns, and a space beside the text that is wider than the text is a column of the page, no margin (see "Margin notes"; bl-afp and bs-budget differ in the library corpus, no document of bs-docs). Third, the slug of a layout program that a placed page leaves outside the text frame ("tabelle.indd 2 19.08.2026 14:19:34": file, page, date and time) is removed and listed as `printers-slug`. Fourth, a paragraph at the foot of a column goes on at the top of the next column of the page only into a line set like it, as over a page break (a note in small print no longer runs into the heading of the next column; captions of figures and tables part from the text beside them).

Compared on the host of bs-docs with poppler 20.11 (166 documents of its corpus): the same five documents change against 4.4.1 as with poppler 26.10 (the three with scan pages, two by the reading changes above); between the two poppler versions the reading of 4.5.0 differs in the same six documents as that of 4.4.1, and in the document with scan pages, whose plain text pdftotext 20.11 writes a little differently; 522 words of pdftotext are lost without a reason there (26.10: 594).

The problem reporter gets new sentences when it is set: the fallback to the plain text of a layout with too little text (silent before), the scan pages that got the plain text, and the words of pdftotext missing from the document. Because the problem reporter alone also starts the word check, a project that sets one pays the time and the memory of the check (see "Reading report"); install `ext-intl` for it, without it the check is skipped.

## Upgrading from 4.3.0

Release 4.4.1 changes the reading again (profile version 33, cache format 38): a contents box with entries that end in a page number is one paragraph per entry. Cache entries of 4.4.0 are misses.

Release 4.4.0 is a minor release: the public API only grows (checked by `tests/Unit/PublicApiTest.php` and by comparing the signatures of all non-`@internal` classes of 4.3.0 and 4.4.0 with reflection: nothing is removed or changed, new parameters are optional). `Document::SCHEMA_VERSION` stays 2. The standard profile version is `32` (4.3.0: `27`) and `CacheKey::FORMAT_VERSION` is 37 (4.3.0: 32).

**Cache.** Every cache entry written by 4.3.0 or earlier is a miss now and is deleted when it is looked up: entries carry a clear text header (see "Cache and purging"), and the profile version changed anyway. Nothing breaks; documents are parsed again once. A project that keeps entries of its own profile versions can clean the directory in one pass with `CachePurger`.

**What readers of the output see:**

- **Margin notes are blocks of their own.** Glosses set in a margin beside the text are no longer woven into the paragraphs. They are custom blocks of the kind `margin-note` (`TextBlock::MARGIN_NOTE`), placed before the paragraph they stand beside. HTML writes `<aside class="margin-note">…</aside>`, so a stylesheet needs a rule for `aside.margin-note` (for example `float: right; width: 12em; font-size: .85em;`); without one the note is a block before the paragraph. Markdown writes it as a paragraph in italics, JSON as `"kind": "custom", "customKind": "margin-note"`. A project with its own renderer that treats custom blocks as paragraphs shows them as paragraphs. See "Margin notes".
- **Header cells with `colspan`** (in the model since 4.0.0) are set in more places: the header of a ruled grid is read by its rules, so a title over several columns, also over a column that was split into parts, is one cell with a `colspan` (HTML `<th scope="colgroup" colspan="n">`, see "HTML tables"), where it was cut into several rows before; a title that reaches the right edge of a split column is none.
- **Further changes to tables:** two indicator codes of one series are a column of their own, a row of totals in a box below a grid is its last row, a part of a split column without any text is no column, a tab cut off by the page edge is dropped, and the next number of a series of notes (1, 2, 3 ...) starts a paragraph once the note above has ended. The numbers of the corpora differ: tables 39/39 references found, 36/39 shapes, exact rows 627/648; bl-afp has 825 instead of 833 tables and bs-budget 560 instead of 565 (the corpus tool's guardrail reports the drop; the reading of these tables was reviewed in the steps of the header and note-series changes), and 4 of 8 documents of the library corpus and 4 of 166 of bs-docs differ in paragraphs, tables or text.
- `ColumnKind::holdsValues()` says whether a column holds values (amount, percent, year); the renderers use it for `cell-right`.

**New classes (all public):**

- `PlainTextRenderer`: the document as text without markup, see "Plain text".
- `Labels`: the fixed texts of the renderers as a value object (`Labels::german()`, `Labels::english()`), the last constructor argument of the three renderers, see "Labels".
- `CachePurger` and `PurgeReport`: delete the outdated entries of a cache directory in one pass; `FileParseCache` takes `currentProfiles`, see "Cache and purging".
- `OrderedStage` with `Profile::fromUnorderedStages()` and `Profile::withStageOrdered()`: a stage declares what it runs before and after (`runsBefore()`, `runsAfter()`, class names) and the profile sorts the chain and reports cycles; the standard stages declare theirs. A stage that does not implement `OrderedStage` works as before, see "Ordering stages".
- `bin/corpus run --profile CLASS --bootstrap FILE` compares two states of a project's own profile.

Everything else of the release (the renderers split into writers, the text frame analysis split into three measures, the guideline refactors) is `@internal` and changes no output.

## Upgrading from 4.2.0

Release 4.3.0 is a minor release: the public API, the standard profile version and `CacheKey::FORMAT_VERSION` are unchanged. The HTML of a table changes in one place: a header cell over a column of amounts, percentages or years carries the class `cell-right` (see "HTML tables"), so a stylesheet can align it with its numbers. Nothing else in the HTML or Markdown differs.

## Upgrading from 4.1.0

Release 4.2.0 is a minor release: the public API is unchanged (`PublicApiTest`), the standard profile version is `27` and `CacheKey::FORMAT_VERSION` is 32, so every older cache entry is read again. What changes is the reading of the finance tables and some lists:

- Drawn grids of tables of amounts are read from their rules from 3 columns on (before: 12), also when several stand on one page; note numbers beside the last column are a column of their own, the header rows are found by their labels, not only by bold type.
- A list marker below a line that stops far short of the text width starts a list ("Beilagen" with its dashes).
- Text with a margin gloss next to it is no table when its lines end in a cut word; a number that a cell breaks at its edge is joined, a word is not (it keeps a space, whatever the language).
- Several rules of the layout reader about cut cells, doubled bold text, raised note numbers in headers and footnote markers of a repeated header changed; see the plans `docs/superpowers/plans/2026-12-17-*`.

## Upgrading from 4.0.0

Release 4.1.0 is a minor release: it adds `ReferenceRule` and `Conventions::$referenceRules` (the last constructor parameter), see "Conventions". Nothing changes without rules: what is read and written, the profile version (`16`, also the fingerprint of other conventions) and `CacheKey::FORMAT_VERSION` (21) are the same. With rules the profile version is `16+<fingerprint>`, as with any other conventions.

## Upgrading from 3.1.0

Release 4.0.0 is a major release: the raw data have a new shape (schema 2) and some public classes and constructors changed. What the PDFs are read as is the same: the profile version stays `16`; `CacheKey::FORMAT_VERSION` is 21, so cached results of 3.1.0 are read again. Checked on the two corpora of this library and of bs-docs, HTML and Markdown differ from 3.1.0 only by the page anchors, by `colspan` in some table headers and by bold and italic inside table cells.

**Removed or changed, check your code:**

- `ReferenceLinker` and `LinkDetector` are gone. A reference of the project is set in the conventions (`referencePattern`, `referenceUrlTemplate`). Release 4.0.0 has one pattern and one template, so references that need different URL shapes cannot be expressed there (4.1.0 adds `referenceRules`).
- The first constructor parameter of `HtmlRenderer` and `MarkdownRenderer` (the `ReferenceLinker`) is gone. **Positional calls change their meaning:** `new MarkdownRenderer(null, $url)` now passes `null` as the PDF address and silently drops `$url`; `new HtmlRenderer(null, $url)` passes the address as class prefix, which is refused. Write `new MarkdownRenderer($url)` and `new HtmlRenderer($url, $prefix)`.
- The text of blocks and cells holds no footnote marker characters any more; footnotes are `spans`. `FootnoteMarker` stays public for stage authors, because the text inside the pipeline still carries the markers.
- A figure or graphic hint has no `number` any more; its page is `pdfPage`.
- `BlockKind` has a ninth case, `Custom`: a `match` over all kinds needs an arm for it.
- The renderers no longer find links or footnote markers in a text. A `Document` that you build or change yourself needs `spans`; a `FootnoteMarker` left in such a text is written out as it is (as private use characters).
- `TableCell::isEmpty()` is false for a cell without text that holds a footnote span.
- A table built by hand (`TextBlock::table()`) has no row headers in HTML until it carries `rowHeaderColumn`.
- A stored `Document` of schema 1 is refused by `fromArray()`.

**New:**

- `InlineSpan`, `InlineSpanKind`, `CellValue`, `ColumnKind`; `TextBlock` has `spans`, `pdfPage`, `printedPage`, `rowHeaderColumn`, `columnKinds`, `customKind` and `meta`; `TableCell` has `spans`, `colspan` and `value` (see "Raw data" and "Own block kinds").
- HTML and Markdown write an anchor `<a id="p-16"></a>` before the first block of each printed page; with page reference patterns in the conventions, "Seite 16" links to it.
- Bold and italic inside a table cell are `<strong>`/`<em>` in HTML and `**`/`*` in Markdown.

**Known limits:** bold and italic are read in table cells only, not in running text; the anchor of a page that starts inside a list stands before the whole list; a header row repeated on a new page prevents that a cell cut by the page break is joined.

## Upgrading from 3.0.1

Release 3.1.0 is a minor release: the public API is unchanged (`tests/Unit/PublicApiTest.php` pins it) and the JSON schema stays the same. The standard profile is version 16 and `CacheKey::FORMAT_VERSION` is 16, so cached results of 3.0.1 are read again.

The reading of numeric tables (financial reports) is much better:

- Margin numbers, one column of several anchors, numbers in cells (a space is a thousands separator, empty cell dashes, fused cells), header rows, wrapped labels and footnote markers in rows, account number and indicator code columns.
- Where a table ends: before a footnote, a heading in larger type or the header of another table; lists of numbered notes are no tables.
- Grouped lists of amounts and lists that explain the margin numbers of a table are read as tables.
- Notes under a table in the size of the body are footnotes; raised marker lists ("2, 3") are several markers; paragraphs are no longer glued after notes are taken out.

On the table measure of the library corpus: 23/23 tables found (before 3/20 at 2.0.0 and 12/20 at 3.0.0), exact rows 375/404, no missing number. Documents that contain such tables change, mostly in their tables and footnotes; no word was lost in the reviewed differences. Results depend on the poppler version.

## Upgrading from 3.0.0

Release 3.0.1 changes only the HTML of tables (`HtmlRenderer`); the JSON, the Markdown, the public API and cached results stay as they are.

- Line breaks in a table cell (paragraphs, list items) are written as `<br>`.
- A table whose first column holds running text has no row headers any more (see "HTML tables").

## Upgrading from 2.2.0

Release 3.0.0 is a major release: there is only one column reading left, the measured one (see "Column reading").

**Removed from the public API:**

- the enum `PdfReader\Profile\ColumnReading`
- `Profile::$columnReading` and the parameter `$columnReading` of the constructor of `Profile` and of `Profile::standard()`
- the parameter `$columnReading` of the constructor of `PopplerPdfTextExtractor` and of `PopplerPdfTextExtractor::forLimits()`, which is now `forLimits($limits, $conventions)`: a caller that passed the arguments by position has to drop the reading

A project that passed `ColumnReading::Measured` drops the argument; its results do not change by that. The standard profile version is `5` (without the suffix `+columns-measured`) and `CacheKey::FORMAT_VERSION` is 5, so cached results of 2.2.0 are not reused.

**Changed behaviour** (compared with the standard reading of 2.2.0, 6 of the 8 documents of the library corpus and 18 of 166 of bs-docs differ):

- Text columns and the halves of double-page spreads are read one after the other by the measured columns; a table stays in whole rows.
- Synopses and other texts in cells are tables, and ruled tables are read from the drawn rules. So `pdftocairo` now also draws the pages with candidate columns by default, which costs time, and a document whose rules could not be read in time is not cached (see "Column reading").
- Footnote references in a column of their own right of a table stay in their rows; tab labels in the page margin are dropped.
- A shaded box around rows of values is no graphic, so its text is kept. This also holds for a `StructureDraft` that was built by hand.
- The thousands separators of the `Conventions` now also decide how the columns are read.

**Corpus tool:** `bin/corpus run` has no option `--columns` any more and `bin/corpus columns` no longer counts the columns of the old splitter. `run` structures every git state with that state's own standard reading, and a worker passed with `--worker` gets no fourth argument.

**Known weaknesses:** footnotes and section headers stay rows of the large tables of bl-afp-2027-2030 and the goals table of 26.1326.01 page 28 stays paragraphs.

## Upgrading from 2.1.0

The set of public classes and methods is unchanged (`tests/Unit/PublicApiTest.php` pins it). The profile version is `4` and `CacheKey::FORMAT_VERSION` is 4, so cached results of 2.1.0 are not reused.

The **standard reading** changes:

- A paragraph no longer runs over a page break into the column headings of the next page: across a page break it continues only into a line with the size and weight of its first or last line. A bold line cut into columns far apart also ends at a blank line.
- The rest of a hyphenated word and the next line of a bullet item are no headings any more.
- A numbered line that the printed table of contents lists is a heading, also in a bold font that `pdftohtml` does not report; no line inside a table of contents is a heading (see "Headings").
- A line that begins with a raised small number (the clause of a law, a note) starts a new paragraph.

With **`ColumnReading::Measured`** (opt-in) more tables are found: synopses become tables of text cells, and tables whose cells only drawn lines separate are read from the drawing of the page (see "Column reading", also for the time limits and what is not cached). `PdfLayout` and `StructureDraft` have new members for this (`$columnRegions`, `$ruledLinesShortfall` of `PdfLayout`); they are `@internal`.

## Upgrading from 2.0.0

The set of public classes and methods is unchanged (`tests/Unit/PublicApiTest.php` pins it); two public behaviours change with the results: `FootnoteExtractor` finds no footnotes at the foot for a hand-built `PdfLayout` or `StructureDraft` without text frames (before: the lower 30 % of the page), and `FootnoteMarker::leadingNumber()` no longer reads a line that starts with an amount (`2 838 980 (Vorjahr ...`) as footnote 2 (a number followed by a group of three digits is no footnote number, unless the group is a cited page: `10 118. Geschäftsbericht`). The text frame, the measured edges of the text of each page, is new (`PdfLayout::$textFrames` and `StructureDraft::$textFrames` (both `@internal` members), `TextFrameAnalysis`, `TextFrames`, `PageFrame`, `BodyTextStyle`, `RunningRows`, `RunningRowMark`, `PageNumberForm`, `FootnoteRowFinder`, all `@internal`):

- **Running lines are found by the identity of their text first.** A row among the first or last three rows of a page whose text (digits read as 0, case folded, a text drawn twice read once, page numbers at its ends left out) is the first or last row of at least 3 pages and at least a quarter of the pages (the thresholds are shared with `RepeatedLines`), and that stands apart from the text behind it on at least half of those pages, is a running line; a page number in the outermost row or behind a running row belongs to it, a number behind a label counts only if it fits the sequence of the pages. Running lines never count as text of the frame, never start a heading run and never widen the frame of the document; they are page furniture also on a page without a frame. A real heading or table title at the top that repeats but is followed directly by body text in the same size stays in the frame. The pages are grouped by height, each group of at least three measured pages of a parity has a document frame of its own.
- **Running headers, footers and page numbers** are found outside the text frame (the rows above its top and below its bottom), no longer in a fixed 12 % band of the page height at the top and at the foot. A heading that stands inside the text frame and repeats on several pages is no longer taken for a running header; a page number that stands further from the edge than 12 % is found. `PageNumberAnalysis::analyse()` takes the frames as a second argument (the class is `@internal`); `HeaderFooterZone` is removed (`@internal`, replaced by the frames).
- **Footnotes at the foot** are found in the footnote area of the frame (below the body text, above the footer), no longer in the lower 30 % of the page; a block of footnotes that starts higher is found, a small line low on a page of body text is not taken. A page without a footnote area (no frame, a table page) has no footnotes at the foot; the numbered paragraphs of the cells of a synopsis (two columns of text in two rows in a row) are no footnotes.
- The standard profile version is `4` and `CacheKey::FORMAT_VERSION` is 4, so cached results of 2.0.0 are not reused.
- `bin/corpus` has the command `frames` (below) and its worker writes the frames of every git state that has them.

Known weaknesses of the text frame reading:

- A paragraph that ran on over a page break is joined once the page number between the two parts is gone (24.1391.01 p19/20, 26.1253.01 p20 and p22, bvb p26/27); the text of both parts is complete, only the paragraph is one block instead of two (or the other way round: the break was hidden by the number before).
- A table head set in several lines of columns can be glued to the text before it (bvb p27 "Note Details zu").
- The budget tables of the Leistungsgruppen of zh-budgetentwurf-2027 are read as paragraphs of 2600 to 4700 characters (they were before; part 5, table detection).

Proved on bs-docs (166 documents) and the library corpus (8): the differences are page furniture that is no longer removed or is removed, and footnotes found or no longer found; the frames read 27/40 pages right on the reference `tests/Corpus/frames.tsv` (frames 31/40, headers 38/40, footers 40/40, footnote areas 32/40) and the page numbers 53/53 on `tests/Corpus/pages.tsv`.

## Upgrading from 1.3.0

Release 2.0.0 is a major release because one public class is gone and the standard output changes. Against 1.3.0:

- **Removed:** `PdfReader\Structure\RunningHeaderRemover`. A custom chain that names it uses `PageNumberRemover` (`@internal`, built by `Profile::standard()`) or builds its profile from `Profile::standard()` with `withStageReplaced()`.
- **Changed without a signature change:** a custom chain with `new ListDetector($lineJoiner)` now ranks the indentation of list items per page, so the levels of lists over page breaks can differ. The standard profile has version `2` instead of `1` (results cached with version 1 are not reused), and its output changes where page numbers and running headers are read by the page numbering scheme (the corpus figures are below).
- **New and `@internal`:** `HeaderFooterZone` (removed again in the next release) and `RepeatedLines`.
- **Unchanged:** `ReaderSettings`, the rest of the public API (`tests/Unit/PublicApiTest.php` pins it) and the raw data schema.

## Public API

Semantic versioning (from release 1.0.0) covers every class, interface and enum that is **not** marked `@internal` in its class docblock; a marked type may change or go in any release. This is checked by `tests/Unit/PublicApiTest.php`: a new class in `src/` fails the test until it is either marked `@internal` or added to the public list there.

- **Public**: the facade (`PdfReader`, `ReaderSettings`, `OpenedPdf`), the exceptions, the document model (`Document`, `TextBlock`, `BlockKind`, `TableRow`, `TableCell`, `CellAlignment`, `CellValue`, `ColumnKind`, `TocEntry`, `FootnoteMarker`, `InlineSpan`, `InlineSpanKind`), `Profile`, `Conventions`, `ReferenceRule`, the stage contract (`StructureStage`, `OrderedStage`, `StructureDraft`, `FlowItem`, `FlowBounds` and the layout data `PdfLayout`, `LayoutPage`, `LayoutLine`, `LayoutRun`, `OutlineEntry`, `PageSize`, `PdfImage`, `VectorRegion`, `VectorRegionScan`), the stages themselves but for eleven (see "Internal"; a project names them in `Profile::withStageReplaced()` and the like), the poppler extractor (`PdfTextExtractor`, `PopplerPdfTextExtractor`, `PopplerLimits`, `TimeBudget`), the renderers (`Renderer`, `JsonRenderer`, `HtmlRenderer`, `MarkdownRenderer`, `PlainTextRenderer`, `Labels`), the reading report (`ReadingReport`, `ReadingPath`, `FallbackCause`, `UncheckedCause`, `WordCheck`, `PageLoss`), the cache (`ParseCache`, `FileParseCache`, `CacheKey`, `CachePurger`, `PurgeReport`) and the corpus extension points (`CorpusCommand`, `PdfSource`, `FilePdfSource`, `UrlPdfSource`).
- **Internal**: the helpers of the stages (for example `LinePitches`, `ListMarker`, `TableBuilder`), the layout readers, the render helpers (`Html`, `InlineTokens`, the inline formatters), `InlineSpanBuilder`, `ProcessRunner`, `PdfConverter`, `DocumentStructurer` and the rest of the corpus tool. The stages are public, their helpers are not. Eleven stages of the standard profile are exceptions and `@internal`: `PageNumberRemover` (it works on the `@internal` `PageNumberingScheme`), `RotatedLabelReader` (it works on the `@internal` `RotatedWord`), `MarginGlossExtractor`, `AmountGridTableDetector`, `TextCellTableDetector`, `GroupedAmountListDetector`, `ExplainingListDetector`, `DrawnGridTableDetector` and the three that give the table stages the headings in drawn grids, `DrawnGridHeaderRowOpener`, `DrawnGridHeadingOpener` and `DrawnGridHeadingRestorer`. The profile builds them, a project does not build or replace them, with one exception: `DrawnGridHeaderRowOpener` tries out the table stages that run after it, so a profile that replaces one of these with `Profile::withStageReplaced()`, leaves one out or adds one replaces the opener too, by `new DrawnGridHeaderRowOpener($tableStages)` with the same stages in the same order; else the opener judges by tables that the profile does not make. A project that leaves one out with `Profile::withoutStage()` names a class that may change in any release. The page number scheme is carried by members that are not covered by semantic versioning either: `PdfLayout::$pageNumberingScheme` (and its constructor parameter), `StructureDraft::$pageNumberingScheme`, `FlowItem::$printedPage` and the `printedPage` parameters of `FlowItem::ofLine()` and `ofBlock()`; so are the pages that the scan page reading emptied, `PdfLayout::$emptiedPageIndexes` (and its constructor parameter) and `StructureDraft::$emptiedPageIndexes`, and the words that run up or down the page with their place (they are no part of the text), `PdfLayout::$rotatedWords`, `PdfLayout::rotatedWordsOfUprightPages()`, `PdfLayout::$wordBoxShortfalls`, `StructureDraft::$rotatedWords` and `StructureDraft::withRotatedWords()`; so are the graphics that `VectorFigureStage` hands on to `RotatedLabelReader`, `StructureDraft::$acceptedGraphics` and `StructureDraft::withAcceptedGraphics()`; so is the answer which regions are graphics, which the first stage that asks stores for the later ones, `StructureDraft::$regionsJudgedAsGraphics` and `StructureDraft::withRegionsJudgedAsGraphics()`; so are the pages that were turned upright and those that could not be, `PdfLayout::$pageTurns` and `$pagesNotTurned` (and their constructor parameters); so are the images as the drawings of the pages place them, `VectorRegionScan::$placedImages` (with its constructor parameter and the one of `VectorRegionScan::complete()`), `PdfLayout::$placedImages` (and its constructor parameter), `PdfLayout::withPlacedImages()` and `StructureDraft::$placedImages`; so is what the figure hints are judged by, `StructureDraft::$lineCountsByPage`, `$pageTurns`, `$graphicsInFigures` and `withGraphicsInFigures()`, `FlowItem::$isPartOfAFigure` and `FlowItem::asPartOfAFigure()`, and the parameter of the constructor of `VectorFigureStage`; so are the drawn grids, `VectorRegionScan::$drawnGrids` (with its constructor parameter and the one of `VectorRegionScan::complete()`), `PdfLayout::$drawnGrids` (and its constructor parameter), `PdfLayout::withDrawnGrids()` and `StructureDraft::$drawnGrids`, the mark of what a table left of a line, `FlowItem::$isRestOfATableLine` and `FlowItem::asRestOfATableLine()` (`FlowItem::withRewrittenLine()` carries it along), the headings in drawn grids and their lines, `StructureDraft::$openedHeadings` and `withOpenedHeadings()`, `FlowItem::$linesOfTheBlock`, `withLinesOfTheBlock()`, `$headingOfTheLine` and `asLineOfTheHeading()`, the lines of the notes in the margin, `StructureDraft::$linesOfMarginNotes` and `withLinesOfMarginNotes()`, and `StructureDraft::itemsBeforeTheDrawnTables()`. Do not use them; they may change in any release. The placed images, the drawn grids and what the figure hints are judged by are an exception: a project that builds the objects that hold them itself (an extractor, a corpus worker, a stage that builds a new draft) hands them on, in the cases and at the cost that "Upgrading from 4.6.0" and "Upgrading from 4.7.0" name. On a turned page `PdfLayout::withVectorRegions()` takes the regions in positions of the sheet and turns them itself, as the layout reader does with what its closures answer, so a worker of a project needs no change for turned pages. The stages are public, their helpers are not: write a stage against `StructureStage`, `StructureDraft` and `FlowItem`, not against the helpers. Constructor parameters of an internal type (such as the readers of `PopplerPdfTextExtractor`) are test seams.
- **Two version numbers that are not the release number**: `Document::SCHEMA_VERSION` is the version of the raw data (`toArray()` / the JSON of `JsonRenderer`); `CacheKey::FORMAT_VERSION` is the version of the cache format and of the heuristics behind it. Each changes on its own, a raised cache format version only empties the cache and breaks no code, and neither is the version of the library.

## Requirements

### Runtime

| Dependency | Why |
| --- | --- |
| PHP `^8.4` | language level of the code |
| PHP extension `mbstring` | text handling of the layout and the heuristics |
| PHP extension `intl` (optional) | the word check of the reading report and the word measure of the corpus tool; without it the check is skipped |
| poppler `pdftotext` | plain text: the fallback when the layout cannot be read, and the text of scan pages whose text layer the layout misses |
| poppler `pdfinfo` | page count and size of a document |
| poppler `pdftohtml` | the layout (lines, positions, font sizes) as XML, the basis of all heuristics |
| poppler `pdfimages` | page, size and resolution of the raster images (hints at figures) |
| poppler `pdftocairo` | vector graphics page by page (hints at graphics), the place of the raster images on the page (hints at wide figures) and the rules of ruled tables |

The poppler tools have to be installed on the machine and found in the `PATH`; the library does not ship them. Results differ between poppler versions (sizes and line breaks of long documents): pin the version per environment and compare with the corpus tool after an update.

There are no Composer dependencies besides PHP and the extensions.

### Development

- `phpunit/phpunit`, see `composer.json`
- Fixtures are real public documents; where each one comes from is in `tests/fixtures/SOURCES.md`
- PDFs are kept in Git LFS (install it before cloning, or the test PDFs are pointer files). No other file over about 1 MB is committed. The PDFs of a project's corpus are never part of this repository

Commands (all through Composer):

| Command | What it does |
| --- | --- |
| `composer test` | the unit tests |
| `composer test:integration` | the tests that run the real poppler programs (fails when they are skipped, e.g. without poppler) |
| `composer check:poppler` | checks that the five poppler programs are installed and prints their versions |
| `composer check:style` / `composer fix:style` | formatting with PHP-CS-Fixer (check / fix) |
| `composer check:analyse` | PHPStan, level 8, with a baseline for the code moved from bs-docs |
| `composer check:file-sizes` | fails for a committed file over about 1 MB that is not kept in Git LFS |
| `composer check` | style, analysis, the unit tests, the file sizes and the integration tests (so it needs the poppler programs): four parts at the same time, each file of the integration tests as a part of its own. A part that fails does not stop the others; the failed ones are named at the end |

### Corpus tool (`bin/corpus`)

Compares the structure of a set of real PDFs between two git states, so that a change of a heuristic is proven on many documents before it is released. It needs `git` and the poppler tools above. Loading PDFs from addresses needs the PHP extension `curl` (a corpus of local files works without it).

```
composer corpus -- fetch [ID...] [--limit N] [--max-pages N] [--limits FILE]
composer corpus -- add ID LOCATION [--max-pages N] [--limits FILE]
composer corpus -- run [BASE [HEAD]] [--accept KIND:ID ...] [--profile CLASS] [--bootstrap FILE] [--jobs N]
composer corpus -- diff A B [--accept KIND:ID ...]
composer corpus -- show ID [A B]
composer corpus -- tables [A [B]] [--tables DIR]
composer corpus -- cells [A] [--cells FILE]
composer corpus -- columns [A] [--columns FILE]
composer corpus -- pages [A] [--pages FILE]
composer corpus -- frames [A] [--frames FILE]
composer corpus -- losses [A] [--losses FILE]
composer corpus -- figures [A] [--figures FILE]
composer corpus -- grids [A] [--grids FILE] [--touched]
composer corpus -- words [A [B]] [--document ID]
```

- `fetch` loads the PDFs of the manifest that are not in the store and records the poppler output of each once, with the word boxes of the pages with rotated text (`--limit` counts loads, recordings and added texts and word boxes; `--max-pages` skips longer documents, default 60, at most 1000; `--limits FILE` is a JSON object of `PopplerLimits` values that replace the recorder's defaults). It writes the SHA-256 of a loaded PDF into the manifest. A stored PDF that no longer matches the SHA-256 is reported and kept.
- `add ID LOCATION` puts one document into the manifest and fetches only that one. A document is recorded once; to record it again with other limits, delete `<store>/poppler/<id>/`.
- `run` structures the recorded documents with two git states of the project (default: the latest tag against `HEAD`; commit first, uncommitted changes are not part of a state), each with its own standard reading, writes a snapshot for each and prints the comparison. The snapshot `<id>.txt` shows the path that the conversion (`PdfConverter`) takes: the document of the layout, else the reflowed plain text of pdftotext (when the layout holds too little text or cannot be structured; such a document has no `<id>.tables.json`), else a line `FAILED: ...` when the conversion refuses it; without the recorded text of pdftotext (run `fetch`) it shows the layout. What the worker prints is shown for each state before the comparison: the worker of the library names the pages read without word boxes with the reason, scan pages or drawings that could not be read, and a layout that could not be structured. The worker also writes `<id>.columns.json` per document (the regions of the column analysis, per page) for git states that have the column analysis.
  - **Several documents at once.** `--jobs N` structures up to N documents at the same time, each in a process of its own (a whole number from 1 to 32, default 4). Every process may take 1 GB of memory. With the worker of the library the snapshots and the messages are the same for every N; from 2 on, the messages of another worker come in the natural order of the ids, and what it prints once per run comes once per document. Take `--jobs 1` on a machine that you share with others, for a document that needs more than its 120 seconds, and for a worker of a project that needs all documents at once: then one process per state structures the whole store, one state after the other.
  - **A project with its own profile** needs no worker of its own: `--profile 'App\Pdf\InvoiceProfile'` names a class of the project with a static method `profile()` that returns the `PdfReader\Profile\Profile` to structure with (no interface, so every git state can have one). The class is loaded from the `src/` of each git state only through the autoloader that `--bootstrap FILE` registers: the file is a PHP file of the repository (relative path, committed in both states) that the worker requires first. Only `src/` and the bootstrap file of a state are unpacked (a `git archive` of the two, no `vendor/`), the file keeping its path: `--bootstrap tools/b.php` lands in `tools/b.php` beside `src/`, so there the project's source is `dirname(__DIR__) . '/src'`, not `__DIR__ . '/src'` (which is right only for a file in the repository root).
  - **Which library does the work.** If the `src/` of a state holds the classes of the library (the library's own repository), the state's own classes do the work, so the profile is compared against its own stages. A project that installs the library through Composer has none there; then the worker uses the library that runs it (the checkout whose `bin/corpus` you started) for both states, so both states are read by the same library and the diff shows the changes of the project's profile only. Take care that the bootstrap does not undo that: a bootstrap that requires the `vendor/autoload.php` of the working tree maps the project's own namespace to the working tree as well, and then both states run the same project code (the diff is empty). Register the project's namespace for the unpacked `src/` only (as above), and leave Composer's autoloader out. The snapshots are named `<state>-<commit>-profile-<class>-bootstrap-<file>`, so the same class under another bootstrap does not overwrite a snapshot. Page numbers are still measured with the standard profile. Without the options nothing changes. A custom `--worker` receives the options after its three arguments (`--profile CLASS`, `--bootstrap FILE`).
- `diff A B` compares two snapshots (names in the store or directories); `show ID [A B]` prints the changed blocks of one document (default: the last `run`).
- `tables [A [B]] [--tables DIR]` measures the tables of a snapshot against hand-checked reference tables (`index.tsv` and one CSV per table in `DIR`, default `tests/Corpus/tables`): per table found or not, shape, exact rows and missing numbers; with two snapshots it shows both side by side. The snapshot needs `<id>.tables.json` files, which the worker of the library writes (default: head of the last `run`).
- `cells [A] [--cells FILE]` scores the tables of text cells of a snapshot against the hand-checked reference (`tests/Corpus/textcells.tsv`; `tests/Corpus/textcells-bsdocs.tsv` needs the store of bs-docs): per page the size of the table and the number of right cells.
- `columns [A] [--columns FILE]` scores the column analysis of a snapshot against the hand-checked reference of columns (`tests/Corpus/columns.tsv`, one line per page with the expected number of columns, `table` or `spread`): per page expected and measured, and the summary `pages right: n/N` with the count of unclear regions. The snapshot needs `<id>.columns.json` (made by `run`).
- `diff` does not count changes of list levels alone: a document whose blocks differ only in the level of list items is summarised as unchanged. Compare the levels byte for byte (`cmp` of the snapshot `.txt` files) when a change touches lists.
- `pages [A] [--pages FILE]` scores the page numbers of a snapshot (the worker writes `<id>.pages.json` per document for every git state that has the page number analysis and the text frames, from release 2.1.0: the page numbers found and the header and footer lines that stay in the text, per page) against the hand-checked reference of pages (`tests/Corpus/pages.tsv`: document id, PDF page, expected, note; expected is the printed number, `-` for a page without one, or `a+b` for the two numbers of a double-page spread, with `-` for a half without a number: `-+1`, `2+-`, `-+-`; the analysis must then find no number on that half): per page expected and measured, the summary `pages right: n/N` and the count of header and footer lines left in the text per document.
- `frames [A] [--frames FILE]` scores the text frames of a snapshot (the worker writes `<id>.frames.json` per document for every git state that has the text frames: per page the frame measured on the page itself in per mille of the page height (none for a page with little body text, which takes the frame of the document), and whether text stands in the header zone, in the footer zone and in a footnote area) against the hand-checked reference of frames (`tests/Corpus/frames.tsv`: document id, PDF page, frame, header, footer, footnotes, note; the frame is `top-bottom` in per mille of the page height, the top edge of the text and the bottom edge of the text including its footnotes, or `-` for a page without a frame of its own (cover, letter head, a page with little body text; the edges are then not compared); the three flags are `y` or `n`): per page expected and measured, wrong pages marked `*`, and the summary `pages right: n/N` with the number of right frames, headers, footers and footnote areas. Edges count as equal within 15 per mille of the page height (about one and a half body lines).
- `losses [A] [--losses FILE]` scores what a snapshot leaves out on single pages (it reads the `<id>.words.json` that the worker writes, see **Word measure** below) against the hand-checked reference of losses (default: the file `losses.tsv` beside the manifest, so `tests/Corpus/losses.tsv`, or `tests/Corpus/general/losses.tsv` with `--corpus general`; the pages of bs-docs stand in `tests/Corpus/losses-bsdocs.tsv`, to be named with `--losses` together with `--store`: document id, PDF page, case, words out, words lost, note; the case names what stands on the page, one of `sideways-page`, `margin-furniture`, `graphic-label`, `side-label`, `watermark`, `not-rotated`, `form`, `panel-text`, `sidebar`, `table`, `diagram`; words out is how many words of the page rightly stay out of the document as rotated text or text of a graphic, 0 for a page that must be read in full; words lost is how many may be lost without a reason: blur of the measure, or labels of a graphic that need not be read): per page expected and measured, wrong pages marked `*`, and the summary `pages right: n/N` in total and per case. The pages of the case `form` are observed only: forms are neither recognised nor converted, so these pages are measured and marked like the others, but the summary names them apart (`observed, no target: form n/N`) and counts them for no figure of the pages right. A page is right when exactly the expected number of its words is out with one of these two reasons and no more than the allowed number is lost without a reason. A page is not measured (named at the end of the summary, counted neither right nor wrong) when its document has no readable words file, no text or a failed measure, or when the words file names no loss per page (a git state without the list of removed text, or a snapshot written before the file had it).
- `figures [A] [--figures FILE]` scores the figure hints of a snapshot (the lines `[FIGURE-HINT p6 n2]` and `[GRAPHIC-HINT p6 n1]` of `<id>.txt`) against the reference of figures, whose pages were judged by eye (default: the file `figures.tsv` beside the manifest, so `tests/Corpus/figures.tsv`, or `tests/Corpus/general/figures.tsv` with `--corpus general`; the pages of bs-docs stand in `tests/Corpus/figures-bsdocs.tsv`, to be named with `--figures` together with `--store`: document id, PDF page, case, figures, pictures, note; the case names what makes the page hard, one of `picture`, `pieces`, `collage`, `full-page`, `mixed`, `background`, `decoration`, `scan`; figures is what the figure hint of the page must count, pictures how many pictures a reader sees): a line for every page whose figure hint does not count that number, or that was not measured (its document has no snapshot file, or could not be structured; these pages are named again in a last line), then per case and in all: the pages measured, those with the presence right (a figure hint exactly when the page has a figure) and with the count right, the pages with a figure and no figure hint (and how many of these have a graphic hint instead), and the pages with a figure hint and no figure.
- `grids [A] [--grids FILE]` scores the drawn grids of a snapshot (lines or borders between tints that enclose cells; the worker writes `<id>.grids.json` per document for every git state that reads them: per grid the page, the box in points, the drawn rows and columns, the enclosed cells, the table that the other stages make over it, whose rows and columns are those right after the first stage that makes it, before later stages change it, and what the stage of the drawn grids does with it: its `refusal` (also that its text stands in the table of another grid), or the `table` it makes with rows, columns and spanned cells; a grid whose drawing has another size than the page is marked as not comparable and counted apart) against the reference of drawn grids, whose grids were judged by eye (default: the file `grids.tsv` beside the manifest, so `tests/Corpus/grids.tsv`, or `tests/Corpus/general/grids.tsv` with `--corpus general`; the grids of bs-docs stand in `tests/Corpus/grids-bsdocs.tsv`, to be named with `--grids` together with `--store`: document id, PDF page, box in points as `left top right bottom`, verdict, rows, columns, note; the verdict is one of `table`, `table-part`, `table-graphic`, `form`, `chart`, `diagram`, `box`, `boxes`, `furniture`, `picture`, `other`; rows and columns are what a reader counts, `-` for none, with `~` before an uncertain count): the grids of the reference that were not found (no grid of the page whose box differs by 3 pt at most on every side), the found grids judged as a table that are text or a table of another size, the grids with another verdict that the stage of the drawn grids made a table (forms and panels apart), per verdict the grids found (for tables also by which stage, and whether rows and columns agree; how many the stage of the drawn grids took and why it left the others), and the grids not measured.

- `grids [A] --touched` compares instead, for every grid that a table of today touches, that table with the one the stage of the drawn grids would make of the grid (the worker writes it into `<id>.grids.json`: `isHalfATable`, whether lines in the grid stand in no table; `tableCount`, how many tables of today stand over the grid; `hasTextInTheTableOfThePageBefore` where a cell goes on over the page and today's table of the page before holds that text, also for a grid that no table touches because of it; `wouldBe` with rows, columns, spanned cells, `sameWords` and the words that only one of the two readings holds; or `wouldBeRefusal`, why the rule of the stage leaves the grid). The new reading gets the lines of the layout before any stage, so its cells also hold a running header or a margin gloss that stands in the grid, and each grid is read as if it were alone on its page. It prints the grids that would change, each with its document, page and box; per stage of today how many keep their shape, get another one, are half a table today or are left by the rule; and for the grids judged as a whole table (`table`, `table-graphic`) which of the two readings has the rows and columns of the reference. Grids with text in the table of the page before stand apart in both counts: the reference counts the rows on the page, today's table has some of them on the page before. A line at the end names the documents of a snapshot whose worker did not write the comparison. Rows and columns only: whether the cells agree, a reader has to look
- `words [A [B]] [--document ID]` prints the word measure of a snapshot (default: the head of the last `run`): whether every word of the PDF reaches the document. With two snapshots it compares them document by document; with `--document ID` it shows one document with its steps, the pages that lose the most words and the places of the suspicious forms. See **Word measure** below.

Options of every command: `--manifest FILE` (default `tests/Corpus/manifest.tsv`), `--store DIR` (default `var/corpus`), `--sources FILE`, `--worker FILE`, `--project DIR` (the git repository whose states `run` compares, default the current directory), `--corpus NAME` (short for the manifest `tests/Corpus/NAME/manifest.tsv` and the store `var/corpus-NAME`, not together with either; for example `--corpus general`, see `tests/Corpus/general/README.md`).

**Word measure.** `fetch` also records the plain text of pdftotext (`<store>/poppler/<id>/text.txt`); a store recorded before it gets the text by running `fetch` once more (nothing is downloaded or recorded again, only the text is added; a document whose text pdftotext cannot write is noted as `textFailed` in its `meta.json` and not tried again until the key is deleted by hand). The worker of `run` then splits the text of pdftotext, the layout as read, the state after each stage of the profile and the finished document into words (letters and digits; case counts and accents count, only the reconciliation of cut and joined words below ignores accents; the measure needs the PHP extension `intl`, suggested by `composer.json`: without it `run` prints one line that the measure was skipped, and every words file names the error) and writes `<id>.words.json`. Per document:

| Number | Meaning |
| --- | --- |
| words | the words of pdftotext, the reference |
| found | words the document holds |
| joined | pieces of words that pdftotext cuts and the document holds whole |
| split | words that the document holds cut into pieces (two or three parts, or single letters of a spaced word) |
| lost | words the document does not hold, without a reason in the list of removed text |
| on purpose | words the library removed rightly (see below) |
| with reason | words the library lost with a reason it lists (see below) |
| surplus | words the document holds more often than pdftotext (a surplus can hide a loss of the same word elsewhere) |

`found + joined + split + lost + on purpose + with reason = words`. The steps are `reading` (the layout of pdftohtml as the reader reads it), one per stage and `end` (the finished document; on the plain text path, when the layout has too little text or cannot be structured, the whole reflow); each step compares its state with the one before it page by page, as end to end (a word counts as kept only on its page, a neighbouring page or in a block that runs on to it), so a word that a step moves far from its page is lost in that step; a word that one step loses can come back in a later one, so the numbers of the steps need not add up to the loss end to end. The rotated words that the reader hands on to the stages are such a case: `reading` counts them as lost, and the stage that takes or lists them (`RotatedLabelReader`) brings them back as notes or names them with the reason `rotated`. A loss at `ParagraphBuilder` can be an artefact of the matching: the pieces of a word hyphenated at a line end that the builder joins inside a block over two or more page breaks are not matched with the joined word. A git state older than 4.0.0 puts every block on page 0, so against such a base its words match only page 0 (spaced letters of a page are not reconciled with its words) and it shows more lost words than a newer state. The path is `L` (layout), `P` (plain text path: the layout had too little text or could not be structured), `-` (no text) or a failed measure, named with its error. A document of the snapshot without a readable words file is listed as not measured, with the reason: pdftotext failed for it when it was recorded (the message is named; `fetch` does not try it again until `textFailed` is deleted from its `meta.json`), the store has no text of pdftotext for it (run `fetch`), its words file holds no readable word measure (the file is named), or the snapshot was written by an older worker or a project worker without the measure. Five suspicious forms are counted in the finished document: `1w` paragraphs of one word, `rep` lines repeated on many pages, `acc` loose accents, `spc` words set in spaced letters, `hyp` headings that end in a hyphen.

The library keeps a list of the text it removes (PDF page, text, reason), and the measure counts with it. A reason is either a rightful removal, counted as `on purpose` (page numbers, running headers and footers, the second copy of a text drawn or written twice, text outside the page, chapter tabs cut by the page edge, page numbers of contents entries, the document number under the title, the letter of a Word bullet, the name of an icon squeezed into its width, a watermark), or a loss with a reason, counted as `with reason` and named per reason in the line `loss with a reason: ...` below the sums (rotated text, unreadably small text, text of a graphic, footnote markers of a heading). pdftotext cuts a slanted watermark into single letters and pairs of letters: they count as `on purpose` when all of them on a page together spell exactly the watermarks removed there (end to end only, the step `reading` still names them as lost). The file `<id>.words.json` also names the losses with a reason and the whole list page by page: `lossWithReasonByPage` (page, reason, number of words lost with that reason; a word that also stands on a neighbouring page can be counted there instead of on the page of its entry) and `removedTextsByPage` (page, then every entry of the list with its reason, whether it is a loss, and its text). A git state without the list (written before it was added) keeps the old rule: only the words that `PageNumberRemover` removes count as on purpose, and its words file has neither key.

```
document                kind               path    words   lost  lost %  on purpose  with reason  split  surplus  worst step              1w  rep  acc  spc  hyp
ch-sz-stipendium-form   form               L         954      0     0.0          16          501      0        0  -                        1    0    0    0    0
fedlex-dsg-de           law                L       8759      0     0.0         158            1      1        1  -                        1    0    0    0    0
```

(two lines of `--corpus general`; the report also sums per kind when the manifest has a `documents.tsv` beside it, and ends with the legend.)

`documents.tsv` holds per line, tab separated: id, kind, language, description and, optionally, a scope. A document whose scope is `out` (the library covers Latin scripts only; in the general corpus the Arabic and the Russian resolution of the UN, `un-ar` and `un-ru`) keeps its line in the table (its kind reads `law, out of scope`), but is in no sum of its kind, not in the total and not in the line of the loss with a reason: the row `out of scope (n)` below the total sums it, so a document the library does not read does not hide what happens to the others. An empty or missing scope means in scope; any other value is refused.

The measure is a guardrail of `run` and `diff` too (kind `words`): a document that loses more words than before fails the run (`lost + with reason` when both states have the list of removed text, else `lost`), accepted for one call with `--accept words:ID`. Documents whose path changed, whose stages could not be traced, that have no text or whose measure failed are not compared and are named. A document that the base measured with numbers but whose measure fails in the head, or that has no readable words file there, is a violation too (`the word measure failed: ...`, `no word measure in the head snapshot`), so a lost measure does not switch the guardrail off. In a state without the list, text that the reading drops on purpose (drawn twice, a tab cut by the page edge, rotated text) shows as lost at `reading`, and page numbers of contents entries as lost at `TableOfContentsDetector`.

**Library corpus.** `tests/Corpus/manifest.tsv` lists the public documents of the table work (financial reports, a CV, documents with columns) with their addresses. Large ones need raised recorder limits: `composer corpus -- fetch --max-pages 500 --limits tests/Corpus/limits.json`. Then `composer corpus -- run` structures them, and `composer corpus -- tables` measures the 20 reference tables in `tests/Corpus/tables/` against the head snapshot. Only limits that the recorder uses are accepted in `--limits` (the four poppler programs; not pdftotext or the drawing reader).

**Manifest.** One document per line, separated by tabs: id, location of the PDF, SHA-256 (may be empty until the first load). Lines starting with `#` are comments; the tool rewrites the file without them. An id is a file name: lowercase letters, digits, `.`, `_`, `-`, at most 80 characters, starting with a letter or digit, no `..` (lowercase only, because two ids that differ in case would be one file on macOS). A location has no white space at its ends. A location is an address, a file path (relative paths are resolved against the directory of the manifest) or anything one of your own sources understands.

**Store.** `<store>/pdf/<id>.pdf`, `<store>/poppler/<id>/{layout.xml,images.txt,text.txt,page-N.svg,words-N.xhtml,meta.json}` (the raw poppler output, recorded once with the poppler of the machine) and `<store>/snapshots/<name>/{<id>.txt,<id>.tables.json,summary.tsv,meta.json}`. `words-N.xhtml` holds the word boxes of page N (`pdftotext -bbox-layout`), only for the pages with text that is far too narrow for its letters, such as rotated text; a store recorded before it gets them by one more `fetch`, which notes `wordBoxes` in `meta.json` and does it once. A page that pdftotext fails for is named there (`wordBoxesFailed`) and has no file; delete `wordBoxes` by hand to try again. `run` reads a page without its file as a conversion does that gets no word boxes. Keep the store out of version control. Snapshots of two poppler versions are not comparable; the report says so.

**Guardrails.** `run` and `diff` exit with 1 when the number of tables or of figure or graphic hints of a document changed, a document lost text, or a document cannot be structured any more. A wanted change is accepted for one call with `--accept KIND:ID`, the kinds being `tables`, `hints`, `text` and `broken`. Exit code 2 means a bad call or a run that could not finish (for example a worker that crashed, a recorded document that was not structured, or a missing curl extension).

**Own sources.** `fetch` asks the sources in order and the first that supports a location loads it. The default is files, then http and https addresses. Pass `--sources FILE` with a PHP file that returns a list of objects that implement `PdfReader\Corpus\PdfSource`, for example for business numbers of a project that a search service turns into PDF addresses:

```php
<?php

use PdfReader\Corpus\FilePdfSource;
use PdfReader\Corpus\PdfSource;

return [new class implements PdfSource {
    public function supports(string $location): bool
    {
        return str_starts_with($location, 'case:');
    }

    public function loadPdf(string $location): string
    {
        // return the bytes of the PDF, or throw PdfReader\Exception\PdfSourceException
    }
}, new FilePdfSource('/path/of/the/corpus')];
```

A `FilePdfSource` you build yourself resolves relative paths against the base directory you give it (without one, against the current directory); the default sources use the directory of the manifest.

**What a worker hands to the layout.** A project with its own worker passes the drawn rules and the word boxes to `PopplerXmlLayoutReader::read()`, the placed images to `PdfLayout::withPlacedImages()` and the drawn grids to `PdfLayout::withDrawnGrids()`, else it does not test what the converter does (`src/Corpus/RecordedDrawings.php` shows how, also for a git state that knows neither of the last two).

**Limit.** Comparing states runs the worker `bin/corpus-structure` of this library on the `src/` of each git state, with the standard profile. A project with its own profile or classes passes its own worker with `--worker FILE` (same protocol: `<source root> <store root> <output directory>`, one text file per recorded id; `run` shows what it writes to its standard output). By default such a worker is started once per state and document: its `<store root>` then holds only that document (as links into the store), it has 120 seconds and may print at most 1 MB. With `--jobs 1` it is started once per state on the whole store and has 900 seconds, again with at most 1 MB. When a run fails, only the workers themselves are ended: a worker that starts further programs must replace itself by them (`pcntl_exec`) or give them a time limit of their own, else they outlive the run: it is killed and cannot react.
