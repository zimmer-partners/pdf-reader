# Schema 2.0, part 6b: pages of blocks, page marks, page references Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every block carries the PDF page where it starts (`pdfPage`) and the page number as printed (`printedPage`); the renderers write an anchor `<a id="p-16"></a>` before the first block of a printed page; "Seite 16" / "S. 54 ff." in the text become `page` spans that link to that anchor.

**Architecture:** `FlowItem` already knows `pageIndex` and `printedPage`; `DocumentStructurer` copies them into the blocks when it builds the document (`TextBlock::onPage()`), before the span builder runs. `PageMarks` (`@internal`, `PdfReader\Document`) is the one definition of "the first block of a printed page"; `PageReferenceLinker` (`@internal`, `PdfReader\Structure`) uses it to add `page` spans for page references that resolve, the renderers use it to write the anchors. Hints keep their page in `pdfPage` (the old use of `number` for hints ends). No further schema bump (develop is unreleased until 4.0.0); `CacheKey::FORMAT_VERSION` 18.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan, php-cs-fixer (`composer check`); git flow (`feature/page-marks` from `develop`).

Spec: `docs/superpowers/specs/2026-12-15-schema-2-design.md`. Decisions of this plan (the spec leaves them open):

- `pdfPage` is `?int` (from 1; null only on the plain text path, which knows no pages), `printedPage` is `?string` ("12"; the scheme gives integers today, a string keeps roman numerals open). Both are written for every kind (null left out). A hint requires `pdfPage` (from 1); its `number` is gone from the model and the raw data.
- A page mark is made by the first block (not a footnote) with a printed page that no earlier block had; a printed page that repeats later (numbering that starts again) gets no second anchor, so ids stay unique and a reference goes to the first.
- `page` span: `target` is the printed page ("16"), the link is `#p-16`. Only resolvable references become spans; the text stays as printed. `Conventions::$pageReferencePatterns` (`list<string>`, each with a named group `page`, no delimiters; default `Seite`/`S.` + number + optional `ff.`). Spans of other kinds win where they overlap; a match that contains a footnote marker is left alone.
- Page references are read in paragraphs, list items, footnotes and table cells; not in headings and tables of contents.
- Proof: HTML and Markdown of both corpora against 3.1.0 differ only by the anchors and the page links; with both removed they are byte-identical (`tools/render-corpus.php` gets nothing new; the comparison strips them).

---

### Task 1: Model (`pdfPage`, `printedPage`, hints)

**Files:** Modify `src/Document/TextBlock.php`, `src/Structure/InlineSpanBuilder.php`, `src/Cache/CacheKey.php`, `src/Corpus/BlockLineFormatter.php`, `src/Render/HintText.php`, `src/Render/HtmlRenderer.php`, `src/Render/MarkdownRenderer.php`; tests `tests/Unit/Document/TextBlockTest.php` (+ those that fail).

- [ ] **Step 1:** `git flow feature start page-marks`.
- [ ] **Step 2: Failing tests** in `tests/Unit/Document/TextBlockTest.php`: a paragraph `->onPage(3, '12')` has `pdfPage` 3 and `printedPage` '12', `toArray()` holds `pdfPage` and `printedPage`, `fromArray` round-trips (assertEquals); a block without pages writes neither key; `figureHint(5, 2)` has `pdfPage` 5, `number` null and `toArray()` has `pdfPage` 5 and no `number`; `fromArray` of a hint without `pdfPage` is null; `onPage(0, null)` throws `InvalidArgumentException`; `onPage` keeps `quoted` and the spans.
- [ ] **Step 3:** Run `vendor/bin/phpunit tests/Unit/Document`: FAIL.
- [ ] **Step 4: Implement.** `TextBlock` gets the constructor parameters `public ?int $pdfPage = null, public ?string $printedPage = null` (last), a check (`pdfPage` null or >= 1, `printedPage` null or not empty, else `InvalidArgumentException`), `onPage(?int $pdfPage, ?string $printedPage): self` (copy of all fields), `figureHint`/`graphicHint` set `pdfPage: max(1, $page)` and no `number`. `asQuote` and the two copy sites in `InlineSpanBuilder` pass the new fields on. `toArray()`: for hints `pdfPage` replaces `number`; every kind writes `pdfPage`/`printedPage` when not null. `fromArray`: reads both (`pdfPage` int >= 1, `printedPage` non-empty string, else the block is refused), a hint takes its page from `pdfPage` (`hasPageAndCount` checks `pdfPage`), then `->onPage()`. `HintText`, both renderers and `BlockLineFormatter` read `pdfPage` instead of `number` for hints (the snapshot line stays `FIGURE-HINT p5 n2`). `CacheKey::FORMAT_VERSION` 18.
- [ ] **Step 5:** `composer check` green except tests that name hint `number`: fix them. Commit `Feat: carry the PDF page and the printed page in a block`.

### Task 2: `PageMarks`

**Files:** Create `src/Document/PageMarks.php`, `tests/Unit/Document/PageMarksTest.php`.

- [ ] **Step 1: Failing test:** blocks with printed pages `null, '1', '1', '2', footnote '3', '2', '1'` (paragraphs unless noted) give marks `[1 => '1', 3 => '2']`; a document without printed pages gives `[]`.
- [ ] **Step 2: Implement** (`@internal`):

```php
final class PageMarks
{
    /**
     * @param list<TextBlock> $blocks
     *
     * @return array<int, string> position of the block => the printed page it opens
     */
    public static function of(array $blocks): array
    {
        $marks = [];
        $seen = [];

        foreach ($blocks as $position => $block) {
            $page = $block->printedPage;

            if ($page === null || $block->kind === BlockKind::Footnote || isset($seen[$page])) {
                continue;
            }

            $seen[$page] = true;
            $marks[$position] = $page;
        }

        return $marks;
    }

    public static function anchorOf(string $printedPage): string
    {
        return 'p-' . $printedPage;
    }
}
```

  `$seen` keys of numeric strings become ints: harmless. A printed page may contain only `[0-9A-Za-z]` (else `anchorOf` would break the id): `PageMarks::of` skips a page that does not match `/^[0-9A-Za-z]{1,8}$/` (test it with `'a b'`).
- [ ] **Step 3:** Run, pass, commit `Feat: find the blocks that open a printed page`.

### Task 3: The pipeline fills the pages

**Files:** Modify `src/Structure/DocumentStructurer.php`; test `tests/Unit/Structure/DocumentStructurerTest.php`.

- [ ] **Step 1: Failing test:** a layout of two pages (use the helpers the file already has) gives blocks with `pdfPage` 1 and 2; with a page numbering scheme the `printedPage` is set (take the scheme setup of `tests/Unit/Structure/PrintedPageOfBlocksTest.php`).
- [ ] **Step 2: Implement:** in the loop `$blocks[] = $item->block->onPage($item->pageIndex + 1, $item->printedPage === null ? null : (string) $item->printedPage)` for blocks whose `pdfPage` is still null (a hint has it already: it keeps its own, which must equal `pageIndex + 1`; the corpus proof of Task 6 checks that).
- [ ] **Step 3:** Run all tests; commit `Feat: put the page of every block into the document`.

### Task 4: Page references

**Files:** Modify `src/Profile/Conventions.php`, `src/Document/InlineSpanKind.php` (docblock), `src/Document/InlineSpan.php` (a `page` span has width and a target like a link); create `src/Structure/PageReferenceLinker.php`; modify `src/Structure/DocumentStructurer.php`; tests `tests/Unit/Profile/ConventionsTest.php`, `tests/Unit/Structure/PageReferenceLinkerTest.php`.

- [ ] **Step 1: Failing tests.** Conventions: default `pageReferencePatterns` is one pattern; a pattern without the group `page`, an invalid one, one with `~` or one that matches the empty text throws; the fingerprint of the defaults is the same as before the parameter (leave it out while it has its default, like `pageNumberDashes`). Linker (`PageReferenceLinker::document(Document): Document`): a document of three paragraphs with printed pages '1', '2', '16' and the text "Siehe Seite 16 und S. 54 ff. sowie Seite 2." in the first gives `page` spans over "Seite 16" (target '16') and "Seite 2" (target '2', without the point) and none over "S. 54 ff." (no such page); a text with a URL span "www.x.ch/Seite 3" keeps its span and gets no page span; a footnote span inside a match: no page span; a table cell with "Seite 2" gets the span; a heading with "Seite 2" stays plain; spans stay sorted by start.
- [ ] **Step 2: Implement.** `Conventions`: `public array $pageReferencePatterns = [self::DEFAULT_PAGE_REFERENCE]` with `DEFAULT_PAGE_REFERENCE = '(?:Seite|S\.)\s?(?<page>\d{1,4})(?:\s?ff?\.)?'`, checked like the reference pattern (usable, `~` free, has `(?<page>`, no match of the empty text); the part "ff." belongs to the match so the link covers "S. 54 ff.". `InlineSpan::isValidShape`: `Page` needs width and a target like a link. `PageReferenceLinker`: builds the set of printed pages from `PageMarks::of`, then for every block of kind paragraph, list item, footnote and every cell runs each pattern `~...~iu` with `preg_match_all(PREG_OFFSET_CAPTURE)`, converts byte offsets to characters, keeps a match when its `page` group is in the set, no existing span intersects `[start, end)` (a zero-width footnote span at `start < p < end` counts), trims a trailing "." that is not part of "ff." (the match of "Seite 2." must end after "2"; the pattern never ends in a bare dot), and inserts the `Page` span in order. A document without printed pages is returned as it is. `DocumentStructurer::structure()` runs it after the span builder: `$this->pageReferences->document($this->spanBuilder->document(...))` (constructed from the profile conventions).
- [ ] **Step 3:** Run, fix, `composer check`; commit `Feat: link page references to the page they name`.

### Task 5: Renderers

**Files:** Modify `src/Render/InlineTokens.php`, `src/Render/HtmlRenderer.php`, `src/Render/MarkdownRenderer.php`; tests `tests/Unit/Render/InlineTokensTest.php`, `HtmlRendererTest.php`, `MarkdownRendererTest.php`.

- [ ] **Step 1: Failing tests.** InlineTokens: a `Page` span becomes a link token with target `#p-16` and the shown text. HTML: a document with blocks on printed pages '1','1','2' has `<a id="p-1"></a>` before the first and `<a id="p-2"></a>` before the third block only; before a list that opens a page, before a heading and inside a `<blockquote>`; a footnote on a new page makes no anchor; a paragraph with a `page` span has `<a href="#p-2">Seite 2</a>`. Markdown: the anchor is a chunk of its own (blank lines around it) `<a id="p-2"></a>`, also before a heading and before a list; link `[Seite 2](<#p-2>)`.
- [ ] **Step 2: Implement.** `InlineTokens`: a `Page` span is `InlineToken::link('#' . PageMarks::anchorOf($target), text)`. `HtmlRenderer::renderDocument`: `$marks = PageMarks::of($document->blocks)`; in the block loop, before anything is written for the block at `$position` (also before a list item that is collected: write the anchors of all items of a list before the list, i.e. emit the anchor into `$blocks` after the `renderList` call of the group before it and before the quote tag logic would complicate things, so: emit the anchor right when the block is visited; for a list item this puts the anchor before the list that is flushed later, so keep a string `$pendingAnchors` that is written before the next flushed list or block) `'<a id="' . Html::escape(PageMarks::anchorOf($page)) . '"></a>'`. `MarkdownRenderer`: `renderBlocksAsChunks` gets the marks (positions refer to `$blocks` before grouping, so compute the anchor per block while grouping and emit an anchor chunk `[anchors, quoted]` before the group's chunk).
- [ ] **Step 3:** Run all tests, `composer check`; commit `Feat: write page marks and links to them in HTML and Markdown`.

### Task 6: Corpus proof and review

- [ ] **Step 1:** `git archive 3.1.0 src | tar -x -C $TMP/old`; run `php tools/render-corpus.php` for the old tree and for the working tree against both corpora (the commands of `docs/session-notes/2026-12-14-numeric-tables.md`, store of the library corpus `tests/Corpus/` and `../bs-docs/var/corpus`). Strip `<a id="p-[^"]*"></a>` lines/tags and `[text](<#p-…>)` / `<a href="#p-…">text</a>` from the new output and `diff -rq` against the old: expected identical. List the number of anchors and page links per corpus and read all page links of the library corpus beside their pages (is the target the page that is named?).
- [ ] **Step 2:** Check `pdfPage`: a script over the new documents of both corpora that every hint has `pdfPage` equal to the page its `FlowItem` had, and that `pdfPage` is non-decreasing along the blocks except for footnotes (report the counts; every violation is read).
- [ ] **Step 3:** Opus review of the diff (`superpowers:requesting-code-review`); fix findings.
- [ ] **Step 4:** Update CLAUDE.md (status of part 6b), the session note; `git flow feature finish page-marks` as a call of its own; no push.
