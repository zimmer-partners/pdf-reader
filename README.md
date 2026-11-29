# pdf-reader

Reads a PDF with poppler and turns it into structured blocks (headings, paragraphs, lists, tables, footnotes, quotes, hints at figures and graphics). The blocks can be written out as raw data (JSON), HTML or GitHub Flavored Markdown. The heuristics that recognise the structure and the output formats are plugins.

Licence: [MIT](LICENSE).

Status: design phase, nothing is released yet. The design decisions and the planned developments are in [CLAUDE.md](CLAUDE.md).

## Requirements

### Runtime

| Dependency | Why |
| --- | --- |
| PHP `^8.4` | language level of the code |
| PHP extension `mbstring` | text handling of the layout and the heuristics |
| poppler `pdftotext` | plain text, fallback when the layout cannot be read |
| poppler `pdfinfo` | page count and size of a document |
| poppler `pdftohtml` | the layout (lines, positions, font sizes) as XML, the basis of all heuristics |
| poppler `pdfimages` | position and number of raster images (hints at figures) |
| poppler `pdftocairo` | vector graphics page by page (hints at graphics) |

The poppler tools have to be installed on the machine and found in the `PATH`; the library does not ship them. Results differ between poppler versions (sizes and line breaks of long documents): pin the version per environment and compare with the corpus tool after an update.

There are no Composer dependencies besides PHP and the extension.

### Development

- `phpunit/phpunit`, see `composer.json`
- Fixtures are real public documents; where each one comes from is in `tests/fixtures/SOURCES.md`
- Test PDFs are small and committed as normal files (no Git LFS). No file over about 1 MB is committed. The PDFs of a project's corpus are never part of this repository

Commands (all through Composer):

| Command | What it does |
| --- | --- |
| `composer test` | the unit tests |
| `composer test:integration` | the tests that run the real poppler programs (fails when they are skipped, e.g. without poppler) |
| `composer check:poppler` | checks that the five poppler programs are installed and prints their versions |
| `composer check:style` / `composer fix:style` | formatting with PHP-CS-Fixer (check / fix) |
| `composer check:analyse` | PHPStan, level 8, with a baseline for the code moved from bs-docs |
| `composer check:file-sizes` | fails for a committed file over about 1 MB |
| `composer check` | all of the above |

### Corpus tool (`bin/corpus`)

Compares the structure of a set of real PDFs between two git states. It needs `git` and the poppler tools above. The URL loader for the corpus needs a way to download files; the exact requirement is fixed in the design.
