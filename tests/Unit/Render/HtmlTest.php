<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\Html;
use PHPUnit\Framework\TestCase;

final class HtmlTest extends TestCase
{
    public function testEscapesHtmlSpecialCharacters(): void
    {
        self::assertSame('&lt;b&gt; &quot;x&quot; &amp; &#039;y&#039;', Html::escape('<b> "x" & \'y\''));
    }
}
