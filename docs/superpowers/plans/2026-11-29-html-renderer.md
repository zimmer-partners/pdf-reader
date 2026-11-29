# HTML Renderer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move the reading part of bs-docs' HTML output (`InlineTextFormatter` and the reading methods of `PageRenderer`) into the library as `PdfReader\Render\HtmlRenderer`, with exactly the same HTML when configured like bs-docs.

**Architecture:** `HtmlRenderer implements Renderer`: `renderDocument(Document): string` returns the HTML of the blocks (headings, paragraphs, quotes, lists, tables, hints, table of contents) followed by the footnote list. It returns **a fragment only**: no `<article>`, no title, no notice, no page frame; the project wraps it (bs-docs keeps `<article class="reading">`, the title, the notice, the links and the stylesheet). Three constructor options: `?ReferenceLinker $referenceLinker` (project links, for example a business number to its page), `?string $pdfUrl` (hints at figures and graphics link to `<pdfUrl>#page=N`; without it they are not links) and `string $classPrefix = 'pdf-'` (bs-docs passes `''`). Ids (`fn-1`, `fnref-1`, `footnotes-title`, heading anchors) are not prefixed. The code is **moved, not tidied**: names, structure and the German texts stay (see "Decisions"). The proof is a comparison with bs-docs' own output on the real PDFs of the corpus.

**Tech Stack:** PHP ^8.4, PHPUnit ^13.4, PHP-CS-Fixer, PHPStan level 8.

---

## Decisions (made while writing this plan, veto welcome)

1. **Fragment only.** The wrapper `<article class="reading">`, the title (`h1.doc-title`), the notice and the links stay in bs-docs. The library does not know them.
2. **German texts stay** ("Fussnote", "Fussnoten", "Zurück zum Text", "Inhalt", "Tabelle N", "Abbildung im PDF, Seite N", "Grafiken im PDF, Seite N"). Identical output is the goal of this plan. Making the texts a replaceable set (a `Labels` object, for other languages) is a planned development (item 9 in `CLAUDE.md`). The Markdown renderer (next plan) uses the same German texts until then.
3. **`ReferenceLinker`** is the plugin for project links. Because the alternatives of the token regex are tried left to right at every position (so that a web address is taken whole before a number inside it could match), the linker supplies a **regex fragment** and the library puts it as the last alternative into the one combined pattern. That is the only way to keep the output identical, a second pass over the plain pieces would see other characters before and after the text. The interface (new public API, names after A1):
   ```php
   interface ReferenceLinker
   {
       /** PCRE source without delimiters; the flags `i` and `u` apply; no group named marker, web, doiReference, doi, email or reference. */
       public function providePatternOfReferences(): string;

       /** The link target for a text the pattern matched. */
       public function buildLinkTargetForReference(string $reference): string;
   }
   ```
4. **`LinkDetector`** (the shared finding of web addresses, e-mail addresses and DOIs for both renderers) is **not** part of this plan. It is extracted from the moved `InlineTextFormatter` in the Markdown plan, proved by the same HTML comparison. This plan moves the formatter as it is.
5. **No `pdfUrl`:** a hint at a figure or graphic is then a `<span class="…figure-placeholder">` with the same content instead of an `<a>` (new behaviour, covered by a test).
6. The moved methods keep their (generic) names; `HtmlRenderer` is on the list for the tidy-up (planned development 8).

---

## File structure

- Create `src/Render/Html.php` (moved: `BsDocs\Web\Html`): escape helper.
- Create `src/Render/ReferenceLinker.php` (new interface, see decision 3).
- Create `src/Render/InlineTextFormatter.php` (moved from `src/Web/InlineTextFormatter.php`).
- Create `src/Render/HtmlRenderer.php` (moved parts of `src/Web/PageRenderer.php`).
- Create `tests/Support/DocumentNumberReferenceLinker.php` (test double with the pattern and targets of bs-docs).
- Create `tests/Unit/Render/InlineTextFormatterTest.php` (moved from `tests/Unit/Web/InlineTextFormatterTest.php`), `tests/Unit/Render/HtmlRendererTest.php` (moved from the reading tests of `tests/Unit/Web/PageRendererTest.php`), `tests/Unit/Render/HtmlTest.php` (the escape test).

Sources (bs-docs, read only): `/Users/Moritz/Sites/bs-docs/src/Web/InlineTextFormatter.php`, `.../src/Web/Html.php`, `.../src/Web/PageRenderer.php` (lines 27-56 constants; 282-352 `textViewContent`; 355-372 `renderTextBlock`; 374-602 `renderTable` to `renderTableOfContentsTitle`), `.../tests/Unit/Web/InlineTextFormatterTest.php`, `.../tests/Unit/Web/PageRendererTest.php` (the `testShows…`/`testHeadings…`/list/footnote/table/figure tests of lines 206-720 and helpers `renderBlocks`, `renderTableOfContentsEntry`).

**Rules for every task:** move mechanically: only the edits the task lists, nothing else (A1 exception of `CLAUDE.md`); `composer fix:style` in its own `Chore:` commit when the move needs formatting; new code has no PHPStan baseline entries; findings of the moved code go into the baseline in their own `Chore:` commit, each reviewed as harmless (the reviewer decides); commits end with the two session attribution lines.

---

### Task 1: Html, ReferenceLinker and InlineTextFormatter

**Files:** create `src/Render/Html.php`, `src/Render/ReferenceLinker.php`, `src/Render/InlineTextFormatter.php`, `tests/Support/DocumentNumberReferenceLinker.php`, `tests/Unit/Render/HtmlTest.php`, `tests/Unit/Render/InlineTextFormatterTest.php`.

- [ ] **Step 1: The test double** `tests/Support/DocumentNumberReferenceLinker.php` (namespace `PdfReader\Tests\Support`, `final class implements ReferenceLinker`): `providePatternOfReferences()` returns exactly the `number` alternative of the old pattern without its name: `(?<![\w./-])\d{2}\.\d{4}(?:\.\d{2})?(?![\w/-]|\.\d)`; `buildLinkTargetForReference($reference)` returns `'/read/' . $reference` for a number with two dots (a document) and `'/' . $reference` otherwise (this mimics `UrlBuilder::textView()` and `results()` for such numbers; look at `src/Web/UrlBuilder.php` of bs-docs to confirm the encoding of these simple strings).
- [ ] **Step 2: Tests first.** Copy `HtmlTest` (the escape assertion of `PageRendererTest::testEscapesHtmlSpecialCharacters`) and `InlineTextFormatterTest` to the new namespace/directory: change only namespaces, `use` lines, the construction of the formatter (see Step 4 for its constructor) and the class names. The expected strings stay as they are, with the test double as linker and prefix `''`. Add tests for the new behaviour: without a linker a number stays plain text; a non-empty prefix (`'pdf-'`) turns `class="fn-ref"` into `class="pdf-fn-ref"` and leaves `id="fnref-1"` and `href="#fn-1"` alone. Run: expected FAIL (classes missing).
- [ ] **Step 3: Move `Html`** (namespace `PdfReader\Render`, otherwise unchanged, add `@internal` is NOT done now).
- [ ] **Step 4: Move `InlineTextFormatter`** to namespace `PdfReader\Render`. Edits, and only these:
  1. `use PdfReader\Document\FootnoteMarker;` instead of the `BsDocs` uses; no `UrlBuilder`, no `SearchQuery`.
  2. The constant `TOKEN_PATTERN` becomes a constant `FIXED_ALTERNATIVES` (the first four alternatives as a list of strings, in the same order, with the same text and the same docblock) plus the method `buildTokenPattern(?ReferenceLinker): string` that joins them with `|`, appends `(?<reference>` + the linker's pattern + `)` as the last alternative when a linker is given, and wraps the result in `~ … ~iu`. The result for the linker of the test double must be character for character the old `TOKEN_PATTERN` (assert that in a test, with the old pattern copied into the test as a string; the group is named `reference` instead of `number`).
  3. Constructor: `(private readonly string $classPrefix, private readonly ?ReferenceLinker $referenceLinker = null, private readonly array $footnoteLabels = [])`; the pattern is built once in the constructor.
  4. In `renderToken` the last branch (the number) becomes: `$reference = (string) $match['reference'][0]; return $this->link($this->referenceLinker->buildLinkTargetForReference($reference), $reference);` (the branch is only reachable when a linker was given).
  5. `class="fn-ref"` becomes `class="' . $this->classPrefix . 'fn-ref"`.
- [ ] **Step 5: Run** `composer test`: all green. `composer fix:style` (own `Chore: format the moved formatter` commit if it changes anything), then `composer check:analyse`; findings of the moved code to the baseline in an own commit after review.
- [ ] **Step 6: Commits:** `Feat: add the ReferenceLinker interface`, `Feat: move the inline text formatter from bs-docs`, formatting and baseline separately.

---

### Task 2: HtmlRenderer (the move)

**Files:** create `src/Render/HtmlRenderer.php`, `tests/Unit/Render/HtmlRendererTest.php`.

- [ ] **Step 1: Tests first** (part 1) in `HtmlRendererTest`, moved from `PageRendererTest`: every test about the reading part that does not concern tables, figures or graphics: the escaped headings and paragraphs, heading levels and anchors and no skipped level, the table of contents (nested, numbers set apart, jump of several levels, starts deeper, escaped anchors), block quotes (3 tests), lists (nested, numbered, jump, kind change), footnotes (list at the end, back link only when referenced, same number twice, links in paragraphs/list items/footnotes but not headings). Adapt only: build a `Document(title, blocks)` from `PdfReader\Document\*` and call `(new HtmlRenderer(new DocumentNumberReferenceLinker(), 'https://grosserrat.bs.ch/dokumente/100404/000000404291.pdf', ''))->renderDocument($document)`; expectations that contained `<article class="reading">` lose that wrapper (assert the inner string, the old tests assert with `assertStringContainsString` so most stay unchanged). Run: expected FAIL (class missing).
- [ ] **Step 2: Write `HtmlRenderer`.** `final class HtmlRenderer implements Renderer`, constructor `(?ReferenceLinker $referenceLinker = null, ?string $pdfUrl = null, string $classPrefix = 'pdf-')`. Move from `PageRenderer`, with the edits below and nothing else:
  - constants `FIGURE_ICON`, `GRAPHIC_ICON` (the SVG strings; the class `figure-placeholder-icon` inside them gets the prefix: build them in private methods `figureIcon()`/`graphicIcon()` that concatenate the prefix, the paths stay the same strings) and `MAX_COUNTED_FIGURES`;
  - the body of `textViewContent` from "The footnotes by their number" to `renderFootnotes(...)` becomes `renderDocument(Document $document): string`: no availability check, no `$content` with title/notice/article, it returns `$blocks`; the `InlineTextFormatter` is created inside the method (`new InlineTextFormatter($this->classPrefix, $this->referenceLinker, $footnoteLabels)`), so a renderer keeps no state between documents;
  - `renderTextBlock`, `renderTable`, `cellClasses`, `renderPdfPlaceholder`, `renderList`, `renderListItemContent`, `renderFootnotes`, `renderHeading`, `renderTableOfContents`, `renderTableOfContentsEntry`, `renderTableOfContentsTitle` as private methods with the same names; `$pdfUrl` parameters disappear (the option is used instead);
  - every CSS class literal gets the prefix: `list`, `list-marker`, `list-text`, `footnotes`, `footnote-list`, `fn-number`, `fn-text`, `fn-back`, `toc`, `toc-title`, `toc-entry`, `toc-number`, `toc-text`, `table-scroll`, `data-table`, the classes of `cellClasses` (`indent-N`, `cell-right`, `cell-bold`, `cell-italic`), `figure-placeholder`, `figure-placeholder-text`. Ids are not prefixed;
  - `renderPdfPlaceholder`: with a `pdfUrl` the `<a class=… href=…>…</a>` as before; with `null` a `<span class="…figure-placeholder">…</span>` with the same inner markup.
  - `use PdfReader\Structure\HeadingNumber; use PdfReader\Structure\ListMarker;` and the `PdfReader\Document\*` classes.
- [ ] **Step 3: Run** the tests: all green. Quick sanity probe: an empty `Document` renders `''`.
- [ ] **Step 4: Format, baseline** (own commits, reviewed), `composer check`.
- [ ] **Step 5: Commits:** `Feat: move the HTML rendering of the blocks from bs-docs` (code and part 1 tests), then `Chore:` commits for format and baseline.

---

### Task 3: Tests for tables, hints and options

**Files:** modify `tests/Unit/Render/HtmlRendererTest.php`.

- [ ] **Step 1: Move** the remaining reading tests from `PageRendererTest` the same way: tables with header, alignment, emphasis and indentation; no header row; numbering of table regions; figure hints (link to the PDF page, escaped URL, several, many without number, icon hidden from screen readers, a hint ends a list); graphic hints (the same). They pass at once (the code was moved in Task 2): they are characterization tests of the moved code. Run and see them pass.
- [ ] **Step 2: New behaviour, test first** (see it fail, then it passes with the code of Task 2 or is fixed): (a) without `pdfUrl` a figure hint is a `<span class="figure-placeholder">` with the same inner markup and there is no `href`; (b) with `classPrefix 'pdf-'` the output of a document with every kind of block contains no class without the prefix (collect all `class="…"` values with a regular expression and assert each token starts with `pdf-`, except the `indent-N` etc., which also have the prefix: assert all); (c) the same document rendered twice gives the same string (no state), and with a footnote referenced twice the second render again has `id="fnref-1"` on the first marker; (d) the renderer is a `Renderer` (`instanceof`).
- [ ] **Step 3:** `composer check`; commit `Test: cover tables, hints and the options of the HTML renderer`.

---

### Task 4: Proof against bs-docs on the real PDFs

**Files:** a throwaway script in the scratchpad directory (not committed); the result goes into the commit message and `CLAUDE.md`.

- [ ] **Step 1: Write the script** `compare-html.php` (scratchpad): load both autoloaders (`/Users/Moritz/Sites/bs-docs/vendor/autoload.php` and the library's; namespaces `BsDocs\` and `PdfReader\` do not collide). For every PDF in `/Users/Moritz/Sites/bs-docs/var/corpus/pdf/*.pdf`: (1) with the library `PopplerPdfTextExtractor::extractLayout` and `DocumentStructurer::forProfile(Profile::standard())->structure($layout)` make a `PdfReader\Document\Document`; skip a PDF over 60 pages like the corpus tool does; (2) convert every block with `BsDocs\TextView\TextBlock::fromArray($block->toArray())` and wrap them in a `BsDocs\TextView\TextViewDocument` (available, with `DocumentDetails` as in `PageRendererTest::textViewDetails()`); (3) render it with `BsDocs\Web\PageRenderer::renderTextView()` and cut out the content between `<article class="reading">` and the last `</article>` (when the document has blocks); (4) render the library document with `new HtmlRenderer(<linker with the number pattern and bs-docs' UrlBuilder>, <pdfUrl of the details>, '')`; (5) compare the two strings byte for byte, print the number of documents compared, equal and different; for a difference print the document number and the position and 100 characters around the first difference. The script needs poppler (`composer check:poppler`).
- [ ] **Step 2: Run it.** Expected: all compared documents equal. A difference is a bug of the move: fix the renderer (own `Fix:` commit with a regression test) or, if bs-docs behaves oddly on purpose, report it and stop.
- [ ] **Step 3:** Record the numbers in the commit message of Task 5 and in `CLAUDE.md`.

---

### Task 5: Docs (main session, no subagent)

- [ ] `CLAUDE.md`: status (HTML renderer done, proof numbers); planned developments: add item **9** "Texts of the renderers as a replaceable set (`Labels`), German today", and under item 8 the list of known tidy-up points of `HtmlRenderer` (generic method names, long `renderList`/`renderTable`, hand-built HTML strings, the `$headingLevel` loop, duplicated list logic in `renderTableOfContents`); the spec (`HtmlRenderer` section: fragment only, options, the `ReferenceLinker` shape with the reason, ids not prefixed, `LinkDetector` moves to the Markdown plan); the README (no change needed).
- [ ] Commit `Docs:` on `develop`, push `develop`.
