<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of figures: a tab separated file with `#` comment lines and one line per page (document id, PDF
 * page, case, figures, pictures, note). "Figures" is what the figure hint of the page must count, "pictures" how many
 * pictures a reader sees. A page stands once.
 *
 * The cases: pictures that stand apart, one picture the PDF holds in pieces, pictures that touch or stand inside one
 * image, a picture that fills its page, a picture with drawn shapes (or a drawn graphic with pixel parts), an image
 * under the running text, decoration and nothing else, a scanned page.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FigureReferenceSet
{
    public const array CASES = [
        'picture', 'pieces', 'collage', 'full-page', 'mixed', 'background', 'decoration', 'scan',
    ];

    private const string FILE_NAME = 'the reference of figures';

    /**
     * @return list<FigureReference>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public static function fromFile(string $path): array
    {
        return (new ReferencePageFile(self::FILE_NAME, self::CASES, 'figures', 'pictures'))->read(
            $path,
            static fn(string $documentId, int $pdfPage, string $case, int $first, int $second, string $note): FigureReference => new FigureReference($documentId, $pdfPage, $case, $first, $second, $note),
        );
    }
}
