<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\RotatedWord;

/**
 * The end of the structuring: lists the rotated lines that no stage took as lost, so a profile without a stage that reads
 * them loses nothing unlisted. No stage of a profile: DocumentStructurer runs it after the last one, whatever the profile.
 *
 * @internal Part of the structuring, not part of the public API.
 */
final readonly class UnreadRotatedText
{
    /**
     * @return StructureDraft without rotated words, with one entry more for each of their lines, page by page
     */
    public function apply(StructureDraft $draft): StructureDraft
    {
        if ($draft->rotatedWords === []) {
            return $draft;
        }

        $wordsByPageIndex = $draft->rotatedWords;
        ksort($wordsByPageIndex);
        $unreadLines = [];

        foreach ($wordsByPageIndex as $pageIndex => $words) {
            foreach (RotatedWord::textsOfLines($words) as $textOfALine) {
                $unreadLines[] = RemovedText::tryToList($pageIndex + 1, $textOfALine, RemovalReason::Rotated);
            }
        }

        return $draft->withAddedRemovedTexts(array_values(array_filter($unreadLines)))->withRotatedWords([]);
    }
}
