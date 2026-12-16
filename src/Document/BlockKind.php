<?php

declare(strict_types=1);

namespace PdfReader\Document;

enum BlockKind: string
{
    case Heading = 'heading';
    case Paragraph = 'paragraph';
    case TableOfContents = 'table-of-contents';
    case ListItem = 'list-item';
    case Footnote = 'footnote';
    case Table = 'table';
    case FigureHint = 'figure-hint';
    case GraphicHint = 'graphic-hint';
    /** A block of a kind that a project's stage defines (`TextBlock::$customKind`); the renderers write it as a paragraph. */
    case Custom = 'custom';
}
