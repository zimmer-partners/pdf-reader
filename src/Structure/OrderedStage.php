<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * A stage that says where it belongs in the chain, so that a profile can be built from stages in any order
 * (Profile::fromUnorderedStages()) and a project can add a stage of its own at the right place
 * (Profile::withStageOrdered()).
 *
 * A constraint names a stage class; a stage of a subclass of it matches, too. A constraint that names a class that is not
 * in the chain is ignored: it only says "if that stage is there". A sort gives the valid order that is smallest by the
 * given positions: of all stages whose predecessors are placed, the one given first goes next. So stages that wait for
 * nobody keep their given order, but a stage A that has to wait for a stage B given after it (B runs before A) lets every
 * stage given in between go first, plain stages without constraints included.
 *
 * The constraints are also the phases of a chain: a stage that belongs "before the stages that turn lines into blocks"
 * names those stages with runsBefore().
 */
interface OrderedStage extends StructureStage
{
    /**
     * @return list<class-string<StructureStage>> the stages that must run before this one
     */
    public function runsAfter(): array;

    /**
     * @return list<class-string<StructureStage>> the stages that must run after this one
     */
    public function runsBefore(): array;
}
