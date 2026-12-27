<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of losses: a tab separated file with `#` comment lines and one line per page (document id, PDF
 * page, case, words out, words lost, note). "Words out" is how many words of the page rightly stay out of the document
 * as rotated text or text of a graphic (0 for a page that must be read in full, the number of label words for a page
 * with a real graphic); "words lost" is how many may be lost without a reason (blur of the measure, or labels that
 * need not be read). A page stands once.
 *
 * The cases: a page set sideways, rotated margin furniture, a rotated label of a graphic, a single rotated label beside
 * the text, a watermark, upright text taken for rotated, a form, body text on a background panel, a sidebar on a tint,
 * a table whose cells were taken for a graphic or whose turned column heads are missing, the labels of a diagram.
 *
 * The pages of an observed case are measured and shown, but they are no target: the library does nothing for them, so
 * they count for no figure of the pages right (forms are neither recognised nor converted).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LossReferenceSet
{
    public const array CASES = [
        'sideways-page', 'margin-furniture', 'graphic-label', 'side-label', 'watermark',
        'not-rotated', 'form', 'panel-text', 'sidebar', 'table', 'diagram',
    ];
    public const array OBSERVED_CASES = ['form'];

    private const string FILE_NAME = 'the reference of losses';

    /**
     * @return list<LossReference>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public static function fromFile(string $path): array
    {
        return (new ReferencePageFile(self::FILE_NAME, self::CASES, 'words out', 'words lost'))->read(
            $path,
            static fn(string $documentId, int $pdfPage, string $case, int $first, int $second, string $note): LossReference => new LossReference($documentId, $pdfPage, $case, $first, $second, $note),
        );
    }
}
