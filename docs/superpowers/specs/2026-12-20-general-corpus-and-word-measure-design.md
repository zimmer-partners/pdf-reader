# General corpus and word measure (stage 2, part 8a)

Approved on 2026-12-20. Background: `docs/session-notes/2026-12-19-quality-review-report.md` (sections 6.1 F1, 7.1 part 8, 7.2).

## Problem

Only the tables of the financial reports are measured today. The quality review found text that is lost without anyone noticing (the wage tables of the GAV, half of the words of a form, 99 % of a scanned protocol), and none of the existing measures would have shown it. Every later part of stage 2 must show its fault as a number first, so a corpus of general documents and a measure of lost text come before everything else.

## Split of part 8

Part 8 of the report is split into three:

- **8a (this spec):** the corpus "general", the word measure in the corpus tool with the loss assigned to its step, the counters of suspicious forms, the report and one guardrail. Nothing in the reading changes.
- **8b:** the library reports by itself: the loss check in every conversion (the stages keep account of what they remove on purpose), the silent fallback to the plain text path, the note "scan with a text layer". It reuses the core of 8a unchanged.
- **8c:** hand-checked reference pages per kind of document, chosen by the numbers of 8a; may move into the parts 9 to 16 that need them.

## Decisions

- The measure counts **words as a multiset per document**. Order is not checked (pdftotext reads columns and tables in another order than the library; the counters and later the reference pages cover order).
- The loss is assigned to **the step where it arises**: reading, a single stage, or the end. The tool runs the chain of a state stage by stage from outside; no stage changes.
- Suspicious forms: **the five of the report as extensible counters**, numbers only, no verdict. Each later part adds the counter of its fault before it changes the reading.
- A document whose address fails or delivers another file **is counted as unavailable, the run goes on**. The checksum stays pinned.
- The numbers are information, with **one guardrail in `run`**: the lost words of a document rise against the base state. No target numbers in the repository.
- Structure: the word comparison is a core of its own (`PdfReader\Completeness`), the corpus tool is built around it.

Rejected: comparing characters (cannot say what is missing), a word sequence diff per page (false alarms from pdftotext's own reading order), a stand-alone script in `tools/` (knows neither stages nor git states), a mirror of the PDFs (a second store to keep, unclear rights), target numbers in a file (depend on the poppler version, need upkeep).

## 1. The corpus "general"

**Files.** `tests/Corpus/general/manifest.tsv` (id, address, SHA-256, the format of today) and `tests/Corpus/general/documents.tsv` (id, kind, language, description). The store is `var/corpus-general` (ignored through `/var/`). `--corpus general` is a short form for `--manifest tests/Corpus/general/manifest.tsv --store var/corpus-general`; without it nothing changes. Where no `documents.tsv` lies beside a manifest (the existing corpora), the report has no groups.

**Kinds:** law, government report (Botschaft, Drucksache), official journal, minutes, academic, annual report, form, slides, letter and CV, scan, other.

**Documents.** The 64 public documents of the review (`docs/session-notes/2026-12-19-quality-review-findings/sources-*.tsv`). Each address is fetched and its checksum pinned. The 13 unconfirmed addresses (7 journals, 6 minutes) are checked on the way; one that is gone is replaced by a document of the same kind or left out, with the reason in the commit. Added if reachable: a two-column EU Official Journal L from before 2014 and an A5 brochure. Checked: German, French, Italian and English are present, each with at least one legal or government document. The Arabic and the Russian document stay (they show a regression in other scripts at no cost).

**Private samples.** A manifest in the ignored folder `docs/session-notes/2026-12-19-mz-quality-review/`, run with `--manifest` and `--store`. Nothing of it is in the repository.

**Unavailable documents.** An address that cannot be reached or delivers a file with another checksum does not stop `fetch`; the document is listed as unavailable and every report names the number of measured documents and the missing ones. Sums of two states are compared over the same set of documents only. `fetch` accepts a PDF that already lies in the store when its checksum is right (documents that can only be loaded by hand, EUR-Lex). A document that is gone for good is replaced in the manifest in a commit of its own.

**Page limit.** The general corpus runs with a higher page limit than the default, so the long documents (RFC 9110, the textbook) are part of it. The value is set when the documents are fetched (the longest document decides) and written where the corpus is described.

## 2. The measure

**A word** is a maximal run of letters and digits (`\p{L}`, `\p{N}`); case counts. Before splitting, the text is brought to Unicode NFKC (so "ﬁ" equals "fi" and "¹" equals "1") and soft hyphens (U+00AD) are removed, on both sides alike. This needs `ext-intl`; in 8a it is a requirement of the corpus tool only (`require-dev` and a clear message when it is missing), 8b decides for the library. A footnote marker counts as its number at its place ("Statistik³" is the same word on both sides). Texts that do not come from the PDF (hint labels) do not count.

**The states** of a document:

1. pdftotext, per page: a new recording of `fetch`, `text.txt` (`pdftotext -enc UTF-8`, pages separated by form feeds). A document recorded before gets it on the next `fetch`.
2. the layout as read, per page;
3. the draft after each stage of the chain (the lines and blocks of its items; the copies of lines that the draft keeps for measuring do not count);
4. the finished document.

On the plain text path there are only the states 1 and 4 and the document is marked so; a refused document (too many pages, no text) is marked and has no numbers.

**The comparison of two states** (the core) gives four numbers:

- **found:** the word is in the later state as often.
- **reshaped:** the word is there but cut differently. *Joined:* two or three missing words make up one surplus word ("Aus" + "schuss" is "Ausschuss"), harmless. *Split:* one missing word is made up by two or three surplus words ("für" is "f" + "ur"), a fault but no loss. Both are counted apart.
- **lost:** the word is rarer in the later state and cannot be reconciled.
- **surplus:** the word is only in the later state (text read twice).

**Assignment.** A loss belongs to the step where it arises: "reading" (state 1 to 2), the class name of the stage, or "end" (last stage to document; must be zero). Removed on purpose is, in 8a, only what `PageNumberRemover` removes. The page of a lost word is taken from the earlier state; where a word occurs on several pages the page is an estimate (the page with the largest shortfall first).

**Known blur,** named in the report of the tool: text that the reading drops on purpose (drawn twice, a side tab cut by the page edge) shows as a loss of reading until 8b keeps account; pdftotext is not free of faults itself (it can cut words differently from pdftohtml), most of which the reconciliation absorbs.

**Suspicious forms,** counted on the finished document, each a small class with a rule that needs no language, giving a number and the first three places with their page:

1. paragraphs of a single word;
2. the same line on many pages: the first or last block of a page equals, with its digits replaced, that of at least three pages and at least a fifth of the pages;
3. a free-standing accent before a letter ("f¨ur");
4. spaced-out letters: at least five single letters in a row, at least four of them different ("b e s c h l i e s s t");
5. a heading that ends with a hyphen.

**Snapshot.** The worker writes `<id>.words.json` per document and state: the numbers per step, the lost words per page (capped; the numbers are always complete), the counters, the reading path.

## 3. Report and guardrail

**`bin/corpus words [A [B]]`.** Without a state it reads the last run. One state: a line per document (words of pdftotext, lost with share, removed on purpose, split, surplus, the step with the largest loss, the five counters, the reading path), sums per kind and in total, the unavailable documents. Two states: the same columns as changes, only documents that change. `--document ID` shows one document: loss per step and per page, the lost words of the worst pages, the places of the counters.

**Guardrail.** `run BASE HEAD` reports a violation of the new kind `words` when the lost words of a document rise against BASE (what is removed on purpose does not count); accepted with `--accept words:ID`. Split and surplus words and the counters raise nothing. A document whose reading path changes is named in the summary.

**Old states.** The worker lays the measure onto the chain of a state from outside, with classes of the running library that depend on nothing of the state (loaded like the formatters). A state before 8a is measured too, so the guardrail holds from the first day. A state that does not hand out its stages one by one is measured for reading and document only, and marked.

**Missing data.** Without `text.txt` a document is "not measured, run fetch", never zero.

## Structure of the code

- `PdfReader\Completeness` (new, `@internal`): the splitting of text into words, the multiset of words with count and page, the comparison of two multisets with reconciliation and its result. No dependency on other classes of the library.
- `PdfReader\Corpus`: the trace of the chain stage by stage, the five counters behind one interface, the JSON formatter of the snapshot, the measure, report and score classes after the pattern of `tables` and `frames`, the kind `words` of `Violation`, the reading of `documents.tsv`, `--corpus`, the handling of unavailable documents in `PdfFetcher`, the recording of `text.txt` in `PopplerRecorder`.
- `bin/corpus-structure` requires the new classes of the running library and writes the new file.

## Tests

- The core is built test first with small texts: hyphen join, split, ligature, footnote marker, counts, page assignment.
- Each counter: one case that counts and one counter case.
- The trace of the chain on a real page of the existing fixtures: `PageNumberRemover` removes exactly the page number.
- The guardrail, `--corpus`, the unavailable documents and the missing `text.txt` with the existing test means of the corpus tool.

## Proof at the end of 8a

- The three findings of the report show as numbers at the right step: the GAV pages 30 to 35 as a loss of reading; the Schwyz form with about 460 words lost in a stage (which one the measure shows; `VectorFigureStage` is assumed); Payerne with about 99 %.
- The existing corpora (8 and 166 documents) are measured once. Every loss above a small number is looked at: a real finding, or a blur of the measure that is then fixed or named.
- The output of the library is unchanged: profile version and `CacheKey::FORMAT_VERSION` stay, `run develop HEAD` shows 0 changed documents on both existing corpora.
- A table of the starting numbers per kind of document in the session notes: the base of 8b and of the parts 9 to 17.

## Not part of 8a

Messages of the library itself (8b), hand-checked reference pages (8c), any change of the reading.

## Changes during the implementation

- No cut between two digits (numbers cut or glued at a digit matched unrelated numbers by chance).
- At most one part of a single character per cut ("f" + "ur" reconciles, "z" + "u" does not).
- Words over 100 characters are not reconciled (the search for their cuts grows with the square of their length).
- Letter-spaced words are reconciled page by page, the longest first: their letters must be surplus on a page where the word is missing.
- `onPurpose` is computed through the comparison: lost against the document minus lost against the document plus the words removed on purpose.
- `RunningHeaderRemover` counts as removing on purpose for the states before 2.0.0.
- `lostCountByPage` is complete, `lostByPage` is capped per page (and in the number of pages listed).
- A failed measure writes a words file with `path: failed` and its error.
- The guardrail compares only documents with the same path and stages traced on both sides, and reports a measure that fails or vanishes in the head.
