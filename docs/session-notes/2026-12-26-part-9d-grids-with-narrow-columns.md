# Step 9D: a ruled grid with narrow columns is a table of text (2026-12-26)

Branch `feature/grids-with-narrow-columns`. No spec and no plan: the step is one condition taken out after a measure, decided by the owner on the pages themselves.

## How it came about

The owner looked at 26.1326.01 in a browser after `9Cb` and saw that the tables of goals ("Tabelle 1 Überblick über die Ziele und Massnahmen", pp. 11, 15, 18, 21, 22, 23, 24) were paragraphs, on p11 with the cell "k.A." inside the sentence of the cell beside it.

Measured cause: `RuledGridRefiner::findGridBesideRules()` found each grid with its right four columns (Scope, Z/M, Titel, Beurteilung), no graphic and no text across a rule, and refused it by `isDataGrid()` alone: two columns start closer than `TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS` (150); "Scope" and "Z/M" are 48 and 51 pixels wide. The condition dates from commit `855df44` (2026-12-13). Before `9Cb.alpha` the borders of the rows were a shape, so the grid was a graphic and its text a reported loss; `9Cb` brought the text back and so uncovered the older refusal.

Proof: with that one condition taken out of a copy of the source tree, all seven grids are tables of four columns with every row. Over the four corpora 8 of 247 documents change, 49 pages. The owner read all 49 pages beside their PDF pages (today's reading and the reading without the condition side by side) and judged the readings without the condition decidedly better.

Decision of the owner (2026-12-26): the kind of a column must not depend on its measures; if on anything, on what it holds. It stands in `CLAUDE.md`, "Design".

## What was built

- `9D.alpha`: the condition `isDataGrid()` is gone from `findGridBesideRules()`. What follows it stays and decides by content (`areCellsOfText()`: at least two rows, a row with text in two columns, the share of amounts, and two row rules or paragraphs that start on the same rows). `isDataGrid()` stays for `findGrid()`. Test on the real page 26.1326.01 p11 (`BackgroundRegionsRealPagesTest`, fixtures that were in the repository already); the test of the removed guard in `RuleSeparatedColumnsTest` now proves the new reading, with a counter-test that amounts in close columns stay as they are.
- `9D.beta`: `Profile::STANDARD_VERSION` 39, `CacheKey::FORMAT_VERSION` 46.
- `9D.gamma` (from the review): in the reading of text cells a dash, a space and a number without letters is a signed number and no bullet (`TextCellRows::findBulletOf()`, used by `buildCell()` and `hasBulletList()`). Without it the 17 amounts "– 5.5" to "– 1.7" of bs-fkom-budget-2027 p9 read "• 5.5": the grid of that page is a table of text cells since `9D.alpha`. Test on the real page (new drawing `tests/fixtures/svg/bs-fkom-budget-2027-page-9.svg`).
- `9D.delta` (from the review): docblocks of `TextCellMeasures` and `RuledGridRefiner` say where the distance of columns still decides; `TextCellContinuationTest` selects its table by place; the README names the rule and the two limits that remain.

## Figures

Corpus comparison `develop` (`4cabb6b`) against the branch, poppler 26.10:

| Corpus | Changed | Documents |
|---|---|---|
| library | 2 of 8 | bl-afp-2027-2030 (tables 826 to 839), bs-fkom-budget-2027 (38 to 39) |
| general | 4 of 65 | bgbl-2020-jstg (3 to 7), invoice (2 to 3), jorf-20230930-p000 (35 to 36), thinkpython (23 to 24) |
| bs-docs | 2 of 166 | 26.1326.01 (22 to 27), 25.2044.01 (7 to 8) |
| private | 0 of 8 | |

The renderings of the branch after `9D.alpha` are byte-equal to the simulation the owner read; `9D.gamma` changes only the 17 cells of bs-fkom-budget-2027 back to their sign.

Held: tables 39/39 found, 36/39 shapes, exact rows 627/648, 0 missing numbers (private 2/2, 14/14); cells 9/9 (235/235); ruled tables of bs-docs 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40; `bin/corpus losses` 70 of 81 (library 16/21, general 30/34, bs-docs 12/14, private 12/12). `tools/check-reading-report.php`: 0 documents differ in all four stores. `composer check` green.

One guardrail of the word measure: bgbl-2020-jstg, lost words 204 to 206. The two words are "Ab" and "satz" of p94, where the cell now reads "… nach § 64 Absatz 5a EEG 2021 ergeht" and pdftotext puts the neighbouring cell between the halves: a blur of the measure, the reading is right.

## What the review found (Fable, high; one fix round, one scoped re-review)

- Important, fixed as `9D.gamma`: the minus signs of bs-fkom-budget-2027 p9 (above). The figures to hold did not catch it and the owner's reading of the pages may not have seen it.
- Important, recorded as an open point, no code: a narrow grid that the layout takes and the structure refuses ends as neither its old reading nor a table (jorf-20230930-p000 pp. 117, 121, 127, 130, 141), because the two places measure content in two ways and `TextCellRows` keeps its own rule of 150 pixels.
- thinkpython p225: seven rows of one line each become one row, since the grid has no rules between its rows. Open point.
- Minors fixed in the branch (`9D.delta`, and a test that pinned "– 2 Fahrzeuge" as a bullet although bt-drs-19-25160 p11 sets negative quantities that way).

## Rulings

1. The step is named `9D` and built without a spec: the owner had judged every changed page. Cost if wrong: a record that is thinner than that of the other steps; this note carries it.
2. `9D.gamma` was built in the branch without asking: a negative amount read as a list item is a wrong reading that the step itself causes. The rule decides by content, as the owner asked. Cost if wrong: a dash list of bare numbers ("– 2027", "– 2028") in a cell keeps its dashes and its lines are joined; no page of the corpora shows one.
3. The pages of jorf and thinkpython that read worse or no better stay as they are. The owner saw them among the 49 pages and judged the whole better; the cause lies in `TextCellRows`, which was out of scope. Cost if wrong: five pages of jorf and one of thinkpython read worse than in 4.5.0 until the open point is built.

## Left open

All in `docs/open-points.md`: the places where a width still decides (first point of the group that replaced the closed point in "Not assigned"), thinkpython p225, the shapes no corpus shows, the sign rule and bt-drs-19-25160 p11, the word measure of bgbl p94, the heading "3.1.2.2" of 26.1326.01 p11 (part 16), the empty head cells and the missing assessment of the seven tables (parts 21 and 18).
