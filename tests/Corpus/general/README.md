# The general corpus

A corpus of 65 public PDF documents of many kinds and languages: laws, government reports, official journals, minutes, academic papers, annual reports, forms, slides, letters and CVs, scans and others, in German, English, French, Italian, Arabic and Russian. It comes from the quality review of 2026-12-19 (`docs/session-notes/2026-12-19-quality-review-findings/`, the source lists `sources-*.tsv` and the reports `B` to `G`), which read these documents beside their pages. The library corpus (`tests/Corpus/manifest.tsv`) and the corpus of bs-docs are about Swiss budgets and parliament papers; this corpus shows what a change does to everything else, above all whether words of the PDF are lost on the way to the blocks.

## Files

- `manifest.tsv`: id, address, SHA-256 of the PDF (the format of every corpus manifest). Written by `bin/corpus`; comments are not kept, so everything said about a document stands here.
- `documents.tsv`: id, kind, language (ISO 639-1), description, scope. The scope is empty, or `out` for a document the library does not cover (`un-ar` and `un-ru`: the library covers Latin scripts only); the word measure lists such a document but sums it in its own row `out of scope (n)`, not in its kind and not in the total. Kinds, exactly: `law`, `government-report`, `official-journal`, `minutes`, `academic`, `annual-report`, `form`, `slides`, `letter-cv`, `scan`, `other`. The kind says what a document is, not how it was made: the scanned minutes (Herrliberg, Payerne, Budenheim) are `minutes`; `scan` is a scan that is nothing else of the list.
- `losses.tsv`: the reference pages of losses (document id, PDF page, case, words out, words lost, note), read by `bin/corpus losses`; see its head lines.

Only the addresses are in the repository. The PDFs and the recordings lie in `var/corpus-general/` (ignored through `/var/`).

## Commands

```sh
php bin/corpus fetch --corpus general --max-pages 1000   # load and record every document (once)
php bin/corpus run --corpus general [BASE [HEAD]]        # structure two git states and compare them
php bin/corpus words --corpus general                    # the word measure of the last run
php bin/corpus losses --corpus general                   # the reference pages of losses of the last run (tests/Corpus/general/losses.tsv)
```

`--corpus general` is short for `--manifest tests/Corpus/general/manifest.tsv --store var/corpus-general`.

**Page limit: 1000** (`--max-pages 1000`, the highest the tool takes). The default of 60 pages would skip 13 documents. The longest document is `ff-de` with 252 pages (then `thinkpython` 244, `ff-fr` 238, `ff-it` 234, `jorf-20230930-p000` 233); with 1000 no document is skipped.

The first full fetch (64 documents, 2026-12-20, poppler 26.10) took about 6 minutes (one second of pause after every request, most of the time is the recording with poppler); a fetch with everything present takes under a second. The largest file is `rpi4-brief` with 21.4 MB, close to the 25 MB limit of the URL loader (`UrlPdfSource`): if a new edition of it grows past the limit, `fetch` reports it as too large.

## Checksums

Every line carries the SHA-256 of the file loaded first. `fetch` stores a load only when its checksum is the one of the manifest; a document that a site has changed is reported (`replaced`) and not stored, so the corpus never changes quietly. All 62 documents taken from the review are byte for byte the files the review read (checked against its copies). A document that is changed or gone at its source for good is replaced in the manifest in a commit of its own (a new id or a new address and checksum), with the reason here.

## Unavailable documents and documents loaded by hand

An address that cannot be reached or delivers another file does not stop `fetch`; it is listed, the exit code is 1, and the reports name the documents that were measured.

- `bgbl-2020-corona` (BGBl. I 2020 Nr. 31, the original two-column file of the Bundesanzeiger Verlag, 5 pages, PDFlib): the archive of bgbl.de shows the issue only in its viewer, the address answers with an HTML page and `fetch` reports `the loaded file is no PDF`. **Put the file into `var/corpus-general/pdf/bgbl-2020-corona.pdf` by hand** (from the free archive of bgbl.de, BGBl. I 2020 S. 1512, the single law, not the whole issue); `fetch` accepts it when its checksum is the one of the manifest. bgbl.de builds the file anew for every download (creation date, "erstellt am" in the keywords, the width of the footer stamp), so a new download never has the checksum of an earlier one: the manifest pins the copy downloaded on 2026-12-20 (the PDF link sits in the `iframe` of the viewer, `media.xav/...bgbl120s1512.pdf`). Its text equals that of the copy recorded first; a new download needs a new checksum in the manifest. It was kept and not replaced by the OffeneGesetze copy of issue 31 because that copy is the whole issue (16 pages) re-rendered with Ghostscript, as `bgbl-2020-jstg` already is: the original born-digital file is the reason the document is here.
- EUR-Lex (`oj-gdpr-eng`, `oj-gdpr-deu`, `c-eesc-gdpr-eng`, `c-eesc-gdpr-deu`, `c-horiz-eng`): the review expected a bot challenge. EUR-Lex answers a browser-like user agent with HTTP 202 and an empty page, but it delivered the PDFs to the user agent of the corpus tool on 2026-12-20, byte for byte the files of the review. Should the challenge come back, `fetch` reports `the loaded file is no PDF`; then put the file into `var/corpus-general/pdf/<id>.pdf` by hand from the same address in a browser.

## Addresses changed, replaced and dropped

The source lists of the review held 64 entries; 13 of their addresses were marked unconfirmed (7 journals, 6 minutes) and two entries were generated locally. Every unconfirmed address was checked by hand and compared with the review's copy (checksum, page count, producer).

Addresses that differ from the source lists, same document:

- Redirects: the URL loader of the tool follows no redirect (`UrlPdfSource`, on purpose), so the manifest holds the final address where a source address redirects: `un-hrc`, `un-ar`, `un-ru` (`documents.un.org/api/symbol/access?...` redirects to `/doc/undoc/gen/...`), `de-jena-leitfaden` (`gw.uni-jena.de` to `www.gw.uni-jena.de`), `ch-sbb-timetable` (`fahrplanfelder.ch` to `oev-info.ch`), `slides-cs231n` (http to https), `rpi4-brief` (`datasheets.raspberrypi.com` to `pip-assets.raspberrypi.com`), `ocr-pricelist-1919` (`archive.org/download/...` to the storage node `dn720708.ca.archive.org`; the node can change, then the `archive.org/download` address must be followed by hand again).
- Unconfirmed addresses found, each byte for byte the file of the review: `zh-altikon-gv` (altikon.ch; the file name says `06-06-2023`, the minutes are of 26 June 2023), `vd-vucherens-pv` (vucherens.ch), `at-stanton-prot` (st-anton.at), `us-bedfordhts-min` (the city's document host cms5.revize.com), `de-budenheim-ns` (budenheim.de), `de-karlsruhe-ns` (the council information system of Karlsruhe, document 00679605).
- `vd-payerne-pv`: the "probable" address of the review (`.../2025/06/02-pv-seance-conseil-communal-du-14-mai-2025-caviarde-site.pdf`) answers 404 now; the signed version of the same minutes (`.../2025/09/pv-seance-consiel-communal-du-14-mai-2025-caviarde-signe.pdf`) is byte for byte the review's file.
- `jorf-20230930-p000`: Légifrance gives no stable address for a complete issue (its download addresses carry a token and answer 403 to automatic loads). The same official file (PDFlib, title "Journal officiel de la République française - N° 227 du 30 septembre 2023", byte for byte the review's file) is served by `bassinversant.org`, a third-party host; the manifest uses that address. If it goes, load the issue from Légifrance by hand.

Dropped:

- `gen-filled-acroform`: a synthetic one-page form generated locally for the review; it has no public address and the corpus holds only public documents. No public PDF of a filled form was searched for.
- `scan-noocr-berkshire-p1`: generated locally (page 1 of the Berkshire letter rendered as an image), no public address. The corpus has no scan without any text layer now; the scans it holds (`ocr-pricelist-1919`, `zh-herrliberg-gv`, `vd-payerne-pv`, `de-budenheim-ns`) carry an invisible OCR layer. A public scan without text is wanted for the OCR part (part 17).

Added:

- `oj-l-2006-egtc-eng`: a two-column EU Official Journal L from before 2014 (OJ L 210, 31.7.2006, Regulation (EC) No 1082/2006, 6 pages), from legislation.gov.uk (the National Archives keep the original OJ files of EU law adopted before 2020; the PDF is the OJ layout, two columns with the OJ running header). The review's journals were single-column L issues or two-column C issues only.
- `ch-efk-whistleblowing`: an A5 brochure of a public body (published by the Swiss Federal Audit Office for the staff of the federal administration, "Korruptionsprävention und Whistleblowing", 8 pages of 148 × 210 mm, InDesign). Several brochures of admin.ch found by a search no longer exist at their addresses (404) or are A4.
- `ff-it`: the Italian Federal Council message 17.059 (the same message as `ff-de` and `ff-fr`), so that Italian is not present with a single law only.

## Kinds and languages

| kind | de | en | fr | it | ar | ru | total |
|---|--:|--:|--:|--:|--:|--:|--:|
| law | 2 | 4 | 2 | 1 | 1 | 1 | 11 |
| government-report | 4 | 1 | 1 | 1 |  |  | 7 |
| official-journal | 4 | 4 | 1 |  |  |  | 9 |
| minutes | 8 | 2 | 2 |  |  |  | 12 |
| academic | 3 | 5 |  |  |  |  | 8 |
| annual-report | 1 | 2 |  |  |  |  | 3 |
| form | 2 | 2 |  |  |  |  | 4 |
| slides |  | 1 |  |  |  |  | 1 |
| letter-cv |  | 2 |  |  |  |  | 2 |
| scan |  | 1 |  |  |  |  | 1 |
| other | 3 | 4 |  |  |  |  | 7 |
| total | 27 | 28 | 6 | 2 | 1 | 1 | 65 |

The rule: German, English, French and Italian each have at least one document of the kinds `law`, `government-report`, `official-journal` or `minutes` (German 18, English 11, French 6, Italian 2). The Arabic and the Russian resolution stay: they show a regression in other scripts at no cost (scripts other than Latin are out of scope for the reading itself).

The four forms stay and are observed: forms are neither recognised nor converted (decided by the owner on 2026-12-25), so the words a form loses as text of a graphic are no target and no step is planned for them. What another change makes better or worse on a form is still shown: by the comparison, by the word measure, and for the five pages of `ch-sz-stipendium-form` by `losses.tsv`, where the case `form` stands apart as "observed, no target" and counts for no figure of the pages right.

## Private samples

Documents that may not be published are kept in the private repository `zimmer-partners/pdf-reader-artefacts`, a submodule at `docs/private-artefacts` (only those with access get it: `git submodule update --init`). The samples of the quality review stand in `docs/private-artefacts/quality-review-samples/` and are run with a manifest of their own in that folder and a store of their own:

```sh
php bin/corpus fetch --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private --max-pages 1000
php bin/corpus run --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
php bin/corpus words --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
```

Nothing of them is in this public repository, only the address of the submodule.
