<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * One step of the chain that turns the lines of a PDF into blocks. A stage knows one thing (running headers,
 * headings, a table of contents, ...) and leaves everything else alone. New features add a stage.
 */
interface StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft;
}
