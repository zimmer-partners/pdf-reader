# pdf-reader: part 2 of the table roadmap, conventions

Date: 2026-12-05. Status: design agreed in the brainstorming of 2026-12-05, waiting for review. Context and the other parts: `2026-12-04-table-reading-roadmap-design.md`.

## Goal

The words and patterns of one language and one kind of document are fixed in the code of several stages today (German page numbers, the title of a table of contents, the business number of the Grosser Rat, the Swiss number format). Part 2 collects them in one object that a profile carries, so that a project can read documents with other conventions and the new table detection (part 5) shares the number rules with the old stages. The standard profile reads exactly as before.

Release: minor version 1.2.0 (new public class, new optional parameters). bs-docs needs no change; its output stays byte for byte the same.

## `Conventions`

A new `final readonly` class `PdfReader\Profile\Conventions` (public API). Its constructor parameters have the defaults of today's constants. Every list must be non-empty and every word non-empty (`InvalidArgumentException` otherwise).

| Group | Parameters (default) | Used by |
| --- | --- | --- |
| Page number | `pageWord` (`Seite`), `pageOfWords` (`/`, `von`), `maxPageNumberDigits` (3) | `RunningHeaderRemover`, `TextReflower` |
| Table of contents | `contentsTitles` (`inhalt`, `inhaltsverzeichnis`, `verzeichnis`, matched case-insensitively), `defaultContentsTitle` (`Inhalt`) | `TableOfContentsDetector` |
| Business number | `businessNumberPattern` (`\d{2}\.\d{3,5}\.\d{1,3}`, a regular expression without delimiters) | `TitleExtractor` |
| Numbers | `thousandsSeparators` (`’ ‘ ' ´ .`), `currencyWords` (`CHF`, `Fr.`, `Franken`, `EUR`, after an amount), `currencyPrefixWords` (`CHF`, `Fr.`, `EUR`, before an amount), `millionWord` (`Mio.`) | `AmountText` |

Notes:
- Words are quoted with `preg_quote` when the patterns are built; the business number pattern is the one regular expression a project writes itself, and it is checked at construction (an invalid pattern throws `InvalidArgumentException`).
- The business number is wrapped as `(?:...)` wherever the stages paste it, so a top-level `|` stays inside; the pattern may not hold the named groups `title` or `rest` or backreferences. `TitleExtractor` refuses a cover with several numbers only when the text after the first number starts with a whole business number: a rest that starts with a partial number (`23.1234 ...`, no third group) no longer blocks the extraction, which is stricter than the old check and documented by a test.
- A small value object per group (`PageNumberWords`, ...) is not made now (YAGNI); one flat object is enough for eight parameters.
- Not part of `Conventions`: the detection of lettered headings (`A.`, `a)`) is the same in every language and stays as it is; the texts of the renderers belong to `Labels` (planned development 9); the page number scheme per section (parts 3 and 4); number values (part 6).

## Wiring

- `Profile` gets a public property `Conventions $conventions`, a new trailing constructor parameter `Conventions $conventions = new Conventions()`. Every `with…` method of the profile keeps it.
- `Profile::standard(Conventions $conventions = new Conventions())` builds its stages with the conventions.
- The stages that use conventions take `Conventions` as a trailing constructor parameter with the default, so that every existing `new` call stays valid: `RunningHeaderRemover`, `TableOfContentsDetector`, `TitleExtractor`, `TableBuilder`, `HeadingDetector`.
- `AmountText` is static today. It becomes an instance (`new AmountText(Conventions)`) that `TableBuilder` and `HeadingDetector` hold; the three static calls in `TableBuilder` and the one in `HeadingDetector` change to the instance. It stays `@internal`.
- `PdfConverter` builds the `TextReflower` (the plain text fallback) from the conventions of its profile.
- **Cache key:** the key contains the name and the version of the profile. `Profile::standard()` with the default conventions keeps version `1`, so every cache stays valid. With other conventions the version gets a suffix, `1+` and the first 12 hex digits of the SHA-256 of the serialised conventions. A project with its own profile gives its own version, as today.

## Tests and proof

- Test first. Unit tests:
  - `Conventions`: defaults, invalid values, invalid business number pattern
  - per stage: the default conventions give the same result as today's constants (the existing tests of the stages stay unchanged and pass), and other conventions work (`Page 3 of 7`, `Contents`, `Fr.` replaced by `kr`, a business number `\d{4}/\d{3}`, a space as thousands separator)
  - `Profile`: conventions survive every `with…` method; the cache version of the standard profile is `1` with the defaults and differs with other conventions
- `PublicApiTest` lists `Conventions`.
- Proof: `bin/corpus run` of the bs-docs corpus between `1.1.0` and `HEAD` shows 166 documents unchanged, and the library corpus shows 8 unchanged; `bin/corpus tables` gives the same baseline (3/20, 0/20, 0/391, 85).

## Not in this part

Layout analysis, page number schemes, a new table detector, schema 2.0, `Labels`, ready-made language packages (`Conventions::english()`): a project builds its own object until a corpus in that language exists to prove it.
