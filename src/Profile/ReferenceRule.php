<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;

/**
 * One kind of reference of a project in the text and the URL it links to, for `Conventions::$referenceRules`.
 */
final readonly class ReferenceRule
{
    /**
     * @param string $pattern     a regular expression without delimiters, with the limits of `Conventions::$referencePattern`
     *                            and more: no `_rule<number>`, no quoting with `\Q`, no `\K`, no `(*` (backtracking verbs; in a
     *                            class write `[*(]`), and it has to compile on its own (parentheses of a class or of a
     *                            comment of the extended mode do not count)
     * @param string $urlTemplate the URL of a reference, with `{number}` where the match goes
     *
     * @throws InvalidArgumentException when the pattern cannot be used or the template has no `{number}`
     */
    public function __construct(
        public string $pattern,
        public string $urlTemplate,
    ) {
        if (!Conventions::isUsableReference($pattern, $urlTemplate)) {
            throw new InvalidArgumentException('A reference rule needs a usable pattern and a URL template with {number}.');
        }
    }
}
