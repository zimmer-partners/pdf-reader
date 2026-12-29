<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus\StandIn;

use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;

/** Stands in for the later stage of that short name, which the measure tells apart by its name alone. */
final class DrawnGridTableDetector implements StructureStage
{
    public function __construct(private readonly StructureStage $stage) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        return $this->stage->apply($draft);
    }
}
