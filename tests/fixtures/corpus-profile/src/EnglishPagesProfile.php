<?php

declare(strict_types=1);

namespace FixtureProject;

use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;

/**
 * A made-up profile of a project for the tests of `bin/corpus-structure --profile`: the standard profile with English
 * page numbers ("Page 2"), so the plain text path removes them only when it reflows with the conventions of the profile.
 */
final class EnglishPagesProfile
{
    public static function profile(): Profile
    {
        return Profile::standard(new Conventions(pageWord: 'Page'))->withIdentity('english-pages', '1');
    }
}
