# Several kinds of project references (release 4.1.0)

## Problem

A project may link several kinds of references to different URL shapes. bs-docs links a document number ("23.5123.01") to `/read/23.5123.01` and a business number ("23.5123") to `/23.5123`. 4.0.0 has one `referencePattern` with one `referenceUrlTemplate`.

## Design

- New public value class `PdfReader\Profile\ReferenceRule(string $pattern, string $urlTemplate)`, checked like `referencePattern` and `referenceUrlTemplate` today.
- `Conventions` gets `list<ReferenceRule> $referenceRules = []` as its last parameter. `referencePattern` and `referenceUrlTemplate` stay.
- Order: the pair first, then the rules in list order, all after the fixed alternatives (web, DOI, e-mail). At the same position the first that matches wins.
- Each pattern may have named groups of its own; two rules with the same group name are allowed (the combined pattern must still compile, checked in the constructor).
- Without rules the output, the profile version and `CacheKey::FORMAT_VERSION` are unchanged.

## bs-docs

Requires `^4.1`, two rules (document number, business number), `TextViewDocument::FORMAT_VERSION` 11, page reference links stay off, page anchors stay invisible.

## Proof

Unit tests in the library; the corpora render byte-identical without rules. In bs-docs the links of the recorded documents before (3.0.1) and after are compared, and pages are looked at in a browser.
