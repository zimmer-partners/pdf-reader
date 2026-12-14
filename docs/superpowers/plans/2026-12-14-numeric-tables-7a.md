# Grouped lists of amounts (5c-7a) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:test-driven-development. One task after the other, a commit per task.

**Goal:** The lists of credits of the Zurich budget (pages 3, 6, 9) are one table each, with their group headings as rows.

**Architecture:** `GroupedAmountListFinder` finds the lists of a draft; `GroupedAmountListDetector` (stage before `TableDetector`) turns them into table blocks; `HeadingDetector` uses the same finder to leave their lines alone, as it does for `TextCellRegionFinder`. `TableDetector` and `TableBuilder` are not changed.

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Rules: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`, section "5c-7a".

## Global Constraints

- Branch `feature/grouped-amount-lists` (`git flow feature start grouped-amount-lists`). Commit messages `Prefix: imperative`. No push.
- New classes are `@internal`, `final`.
- `composer check` passes at the end.

---

### Task 1: the finder and the stage

**Files:**
- Create: `src/Structure/GroupedAmountListFinder.php`, `src/Structure/GroupedAmountListDetector.php`
- Test: `tests/Unit/Structure/GroupedAmountListDetectorTest.php`

**Interfaces (produces):**
- `new GroupedAmountListFinder(AmountText $amountText)`; `find(StructureDraft $draft): array` returning `list<array{start: int, end: int, header: ?array{string, string}, rows: list<array{string, string, bool, bool}>, lines: list<LayoutLine>}>` (item positions; row = label, amount or '', label bold, amount bold). The shape may become a small `@internal` class if PHPStan or A6 ask for it.
- `new GroupedAmountListDetector(GroupedAmountListFinder $finder)` implements `StructureStage`. It builds `TextBlock::table()` with `TableCell(label, CellAlignment::Left, bold)` and `TableCell(amount, CellAlignment::Right, bold)`, header row first with `header: true` (label cell left, value cell right); the `FlowItem` keeps `pageIndex`, `pageHeight`, `FlowBounds::around($lines)` and `printedPage` of its first line.

Use `TableLine::segmentsOf()` for the segments, `TableBuilder::ANCHOR_TOLERANCE` for both edges, `LinePitches::of($draft)->pitchFor($item)` for the distances (3.0 pitches between rows, 1.4 for a wrapped group line), `TableLine::wrapsOnto()` for the wrap, `SentenceEnd::isAt()`. Constants with names: `MIN_VALUE_ROWS = 5`, `MIN_GROUP_BREAKS = 2`, `MIN_GROUPED_AMOUNTS = 3`, `MIN_SHARE_OF_LARGE_OR_EMPTY = 0.5`, `MAX_NOTE_LENGTH = 120`, `MAX_ROW_DISTANCE_IN_LINE_PITCHES = 3.0`, `MAX_WRAP_DISTANCE_IN_LINE_PITCHES = 1.4`, `LARGER_TYPE_FACTOR = 1.15`.

The right edge of a list is the right edge of the amount of its first value row. The header: going up from the first row, lines of the same page within 3 pitches whose last segment ends on that edge, is no amount, and whose other segments are at most one, at the left edge. Label of the header = the left segments joined with a space; value = the right segments joined with a space from top to bottom.

- [ ] **Step 1: write the failing tests** (positions of zh page 3; helpers `heading()` = one bold run at 85, `note()` = one plain run at 85, `value()` = label at 85 plus amount ending at 844, rows 18 apart):

```php
public function testReadsAGroupedListOfAmountsAsOneTableWithItsHeader(): void
{
    $result = $this->detect([[
        $this->header('Budgetkredite in Franken', 'Budgetentwurf', 104.0),
        $this->headerLine('Regierungsrat', 122.0),
        $this->headerLine('(26.8.2026)', 140.0),
        $this->heading('Direktion der Justiz und des Innern', 176.0),
        $this->heading('2201 Generalsekretariat Direktion der Justiz', 194.0),
        $this->heading('und des Innern', 208.0),
        $this->value('Budgetkredit Erfolgsrechnung', '–34 190 364', 226.0),
        $this->value('Budgetkredit Investitionsrechnung', '–8 187 780', 244.0),
        $this->heading('2204 Staatsanwaltschaft', 262.0),
        $this->value('Budgetkredit Erfolgsrechnung', '–115 952 917', 280.0),
        $this->value('Budgetkredit Investitionsrechnung', '0', 298.0),
        $this->note('Leistungsindikatoren L6, L7 und L8', 316.0),
        $this->heading('2205 Jugendstrafrechtspflege', 334.0),
        $this->value('Budgetkredit Erfolgsrechnung', '–42 292 033', 352.0),
        $this->heading('1Legende:', 420.0),
    ]]);

    self::assertSame([
        'table: Budgetkredite in Franken | Budgetentwurf Regierungsrat (26.8.2026)'
        . ' / Direktion der Justiz und des Innern | '
        . ' / 2201 Generalsekretariat Direktion der Justiz und des Innern | '
        . ' / Budgetkredit Erfolgsrechnung | –34 190 364'
        . ' / Budgetkredit Investitionsrechnung | –8 187 780'
        . ' / 2204 Staatsanwaltschaft | '
        . ' / Budgetkredit Erfolgsrechnung | –115 952 917'
        . ' / Budgetkredit Investitionsrechnung | 0'
        . ' / Leistungsindikatoren L6, L7 und L8 | '
        . ' / 2205 Jugendstrafrechtspflege | '
        . ' / Budgetkredit Erfolgsrechnung | –42 292 033',
        '1Legende:',
    ], $this->describe($result));
}
```

Plus one counter test each, all asserting `assertSame($draft, $detector->apply($draft))`:
  1. a cost table with one heading per group and no two label rows in a row (two bold rows "Investitionen", "Betrieb", each followed by three value rows);
  2. a table of contents with bold chapter rows in a row and page numbers as values (no grouped amounts);
  3. fewer than 5 value rows;
  4. a paragraph (a sentence, not bold) between the value rows ends the list, so neither half is enough.

And one test that a list with no header lines above gives a table without header row.

- [ ] **Step 2:** `vendor/bin/phpunit --filter GroupedAmountList` fails (class not found).
- [ ] **Step 3:** implement both classes.
- [ ] **Step 4:** the same command passes.
- [ ] **Step 5:** commit `Feat: read a grouped list of amounts as one table`.

### Task 2: into the profile, headings left alone

**Files:**
- Modify: `src/Structure/HeadingDetector.php` (constructor and `apply()`), `src/Profile/Profile.php` (stage before `TableDetector`, `STANDARD_VERSION = '10'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION = 10`)
- Test: `tests/Unit/Structure/HeadingDetectorTest.php`, tests that pin the versions

- [ ] **Step 1:** failing test in `HeadingDetectorTest`: a page with the list of Task 1 (bold group rows) and running text; no line of the list becomes a heading, a bold heading outside it still does. Also one for a group line with a bookmark of the same text: it stays a row.
- [ ] **Step 2:** run it, it fails.
- [ ] **Step 3:** in `HeadingDetector::apply()` collect the ids of the list lines like `$textCellLines`, and `continue` at the top of the loop over `$textLineIndexes` for them (do not remove them from `$textLineIndexes`: the body style of the document must not change). Add the stage to the profile, bump both versions.
- [ ] **Step 4:** `composer check` passes.
- [ ] **Step 5:** commit `Feat: keep the group rows of amount lists out of the headings`.

### Task 3: proof (main session)

- [ ] `php bin/corpus tables` (before: 15/20 found, 11/20 shapes, 166/391 rows, 0 missing).
- [ ] `php bin/corpus run develop HEAD`, both corpora (bs-docs: `--store ../bs-docs/var/corpus` with its manifest); `diff` and read every changed document beside its pages.
- [ ] columns, cells, pages, frames unchanged.
- [ ] Look at zh pages 3, 6, 9 as HTML in a browser.
- [ ] Opus review, then `git flow feature finish`, record the step in `CLAUDE.md`.
