<?php

declare(strict_types=1);

namespace FixtureProject;

use PdfReader\Profile\Profile;
use PdfReader\Structure\TitleExtractor;

/**
 * A made-up profile of a project for the tests of `bin/corpus-structure --profile`: the standard profile without the
 * stage that takes the title out of the text.
 */
final class NoTitleProfile
{
    public static function profile(): Profile
    {
        return Profile::standard()->withoutStage(TitleExtractor::class)->withIdentity('no-title', '1');
    }
}
