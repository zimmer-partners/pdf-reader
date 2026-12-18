<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;
use PdfReader\Structure\OrderedStage;
use PdfReader\Structure\StructureStage;

/**
 * Puts stages into the order their constraints demand (OrderedStage), and finds the place of one more stage in a chain.
 *
 * @internal Helper of Profile, not part of the public API.
 */
final class StageOrder
{
    /**
     * A topological sort that gives the valid order smallest by the given positions: of all stages whose predecessors are
     * placed, the one given first goes next. A stage that waits for a later-given one does not hold back the stages given
     * in between, plain stages included (see Profile::fromUnorderedStages()).
     *
     * @param list<StructureStage> $stages
     *
     * @return list<StructureStage>
     *
     * @throws InvalidArgumentException when a constraint names no stage class or the constraints form a cycle
     */
    public static function sort(array $stages): array
    {
        $successors = self::buildSuccessorsByIndex($stages);
        $predecessorCounts = self::countPredecessors($successors);

        $sorted = [];
        $placed = [];

        while (count($sorted) < count($stages)) {
            $next = self::findFirstUnplacedIndexWithoutPredecessors($stages, $predecessorCounts, $placed);

            if ($next === null) {
                throw new InvalidArgumentException(self::describeCycle($stages, $successors, $placed));
            }

            $placed[$next] = true;
            $sorted[] = $stages[$next];

            foreach ($successors[$next] as $target) {
                --$predecessorCounts[$target];
            }
        }

        return $sorted;
    }

    /**
     * The position at which a stage goes into a chain that is already in order: right behind the last stage it must follow
     * or, when it follows none, right before the first stage it must precede (the end when it names no stage of the chain).
     *
     * @param list<StructureStage> $stages
     *
     * @throws InvalidArgumentException when the stage has no constraint and no stage of the chain names it, or its
     *                                  constraints and those of the chain cannot all hold
     */
    public static function findPositionFor(StructureStage $newStage, array $stages): int
    {
        $runsAfter = [];
        $runsBefore = [];

        if ($newStage instanceof OrderedStage) {
            self::assertAreStageClasses($newStage);
            $runsAfter = $newStage->runsAfter();
            $runsBefore = $newStage->runsBefore();
        }

        $isNamedByAStage = false;
        $lowestPosition = 0;
        $highestPosition = count($stages);
        $followsAStage = false;
        $lastStageToFollow = null;
        $firstStageToPrecede = null;

        foreach ($stages as $position => $stage) {
            $namesTheNewStageAsPredecessor = $stage instanceof OrderedStage && self::matchesOneOf($newStage, $stage->runsAfter());
            $namesTheNewStageAsSuccessor = $stage instanceof OrderedStage && self::matchesOneOf($newStage, $stage->runsBefore());
            $isNamedByAStage = $isNamedByAStage || $namesTheNewStageAsPredecessor || $namesTheNewStageAsSuccessor;
            $mustPrecede = self::matchesOneOf($stage, $runsBefore) || $namesTheNewStageAsPredecessor;
            $mustFollow = self::matchesOneOf($stage, $runsAfter) || $namesTheNewStageAsSuccessor;

            if ($mustFollow) {
                $followsAStage = true;
                $lowestPosition = max($lowestPosition, $position + 1);
                $lastStageToFollow = $stage::class;
            }

            if ($mustPrecede) {
                $highestPosition = min($highestPosition, $position);
                $firstStageToPrecede ??= $stage::class;
            }
        }

        if ($runsAfter === [] && $runsBefore === [] && !$isNamedByAStage) {
            throw new InvalidArgumentException(sprintf('The stage %s has no constraint (OrderedStage::runsAfter() and runsBefore() are empty) and no stage of the profile names it: use withStageInsertedBefore() or withStageInsertedAfter().', $newStage::class));
        }

        if ($lowestPosition > $highestPosition) {
            throw new InvalidArgumentException(sprintf('The stage %s cannot be placed: it must run after %s and before %s, which is the other way round in the profile.', $newStage::class, $lastStageToFollow ?? '?', $firstStageToPrecede ?? '?'));
        }

        return $followsAStage ? $lowestPosition : $highestPosition;
    }

    /**
     * @param list<StructureStage> $stages
     *
     * @return array<int, list<int>> for each stage index the indexes of the stages that must run after it
     */
    private static function buildSuccessorsByIndex(array $stages): array
    {
        $successors = array_fill(0, count($stages), []);

        foreach ($stages as $index => $stage) {
            if (!$stage instanceof OrderedStage) {
                continue;
            }

            self::assertAreStageClasses($stage);

            foreach ($stages as $otherIndex => $other) {
                if ($otherIndex === $index) {
                    continue;
                }

                if (self::matchesOneOf($other, $stage->runsAfter())) {
                    $successors[$otherIndex][] = $index;
                }

                if (self::matchesOneOf($other, $stage->runsBefore())) {
                    $successors[$index][] = $otherIndex;
                }
            }
        }

        return array_map(static fn(array $targets): array => array_values(array_unique($targets)), $successors);
    }

    /**
     * @param array<int, list<int>> $successors
     *
     * @return array<int, int> for each stage index the number of stages that must run before it
     */
    private static function countPredecessors(array $successors): array
    {
        $counts = array_fill(0, count($successors), 0);

        foreach ($successors as $targets) {
            foreach ($targets as $target) {
                ++$counts[$target];
            }
        }

        return $counts;
    }

    /**
     * @param list<StructureStage> $stages
     * @param array<int, int>      $predecessorCounts
     * @param array<int, true>     $placed
     */
    private static function findFirstUnplacedIndexWithoutPredecessors(array $stages, array $predecessorCounts, array $placed): ?int
    {
        foreach (array_keys($stages) as $index) {
            if (!isset($placed[$index]) && $predecessorCounts[$index] === 0) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<StructureStage> $stages
     * @param array<int, list<int>> $successors
     * @param array<int, true>      $placed
     */
    private static function describeCycle(array $stages, array $successors, array $placed): string
    {
        $remaining = array_diff(array_keys($stages), array_keys($placed));
        $path = [];
        $current = (int) reset($remaining);

        // Every stage that is left has an unplaced predecessor, so walking back the edges must end in a cycle.
        $predecessors = [];

        foreach ($remaining as $index) {
            foreach ($successors[$index] as $target) {
                if (in_array($target, $remaining, true)) {
                    $predecessors[$target] = $index;
                }
            }
        }

        while (!in_array($current, $path, true)) {
            $path[] = $current;
            $current = $predecessors[$current];
        }

        $cycle = array_reverse(array_slice($path, (int) array_search($current, $path, true)));
        $firstInTheChain = 0;

        foreach ($cycle as $position => $index) {
            if ($index < $cycle[$firstInTheChain]) {
                $firstInTheChain = $position;
            }
        }

        $cycle = [...array_slice($cycle, $firstInTheChain), ...array_slice($cycle, 0, $firstInTheChain)];
        $names = array_map(static fn(int $index): string => $stages[$index]::class, [...$cycle, $cycle[0]]);

        if (count(array_unique($names)) === 1) {
            return sprintf('The stages cannot be ordered: %d stages of the class %s name their own class in a constraint, so each one must run before the others (a stage never constrains itself, but another stage of the same class matches).', count($cycle), $names[0]);
        }

        return sprintf('The stages cannot be ordered, their constraints contradict each other (each stage must run before the next one): %s.', implode(' -> ', $names));
    }

    private static function assertAreStageClasses(OrderedStage $stage): void
    {
        foreach ([...$stage->runsAfter(), ...$stage->runsBefore()] as $className) {
            if ($className !== StructureStage::class && !is_subclass_of($className, StructureStage::class, true)) {
                throw new InvalidArgumentException(sprintf('The stage %s names "%s" in a constraint, which is no stage class (a class that implements StructureStage).', $stage::class, $className));
            }
        }
    }

    /**
     * @param list<class-string<StructureStage>> $classNames
     */
    private static function matchesOneOf(StructureStage $stage, array $classNames): bool
    {
        foreach ($classNames as $className) {
            if ($stage instanceof $className) {
                return true;
            }
        }

        return false;
    }
}
