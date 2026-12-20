<?php

declare(strict_types=1);

namespace FixtureProject;

use PdfReader\Profile\Profile;
use PdfReader\Structure\PageNumberRemover;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;

/**
 * A made-up profile of a project for the tests of the word measure of `bin/corpus-structure`: the standard profile with
 * a stage in front that works when the document is structured and fails every later time, as a stage would that cannot
 * be run again from outside. The measure then cannot trace the stages one by one.
 */
final class UntraceableProfile
{
    public static function profile(): Profile
    {
        $stageThatWorksOnce = new class implements StructureStage {
            private int $numberOfRuns = 0;

            public function apply(StructureDraft $draft): StructureDraft
            {
                ++$this->numberOfRuns;

                if ($this->numberOfRuns > 1) {
                    throw new \LogicException('This stage runs only once.');
                }

                return $draft;
            }
        };

        return Profile::standard()->withStageInsertedBefore(PageNumberRemover::class, $stageThatWorksOnce)->withIdentity('untraceable', '1');
    }
}
