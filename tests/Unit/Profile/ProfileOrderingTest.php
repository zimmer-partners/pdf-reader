<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Profile\Profile;
use PdfReader\Structure\OrderedStage;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PHPUnit\Framework\TestCase;

final class ProfileOrderingTest extends TestCase
{
    public function testStagesWithoutConstraintsKeepTheOrderTheyWereGiven(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [new SecondPlainStage(), new FirstPlainStage(), new ThirdPlainStage()]);

        self::assertSame([SecondPlainStage::class, FirstPlainStage::class, ThirdPlainStage::class], $this->classNamesOf($profile));
    }

    public function testAStageThatRunsAfterAnotherOneIsPlacedBehindIt(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [
            new OrderedTestStageB([OrderedTestStageA::class]),
            new FirstPlainStage(),
            new OrderedTestStageA(),
        ]);

        self::assertSame([FirstPlainStage::class, OrderedTestStageA::class, OrderedTestStageB::class], $this->classNamesOf($profile));
    }

    public function testAStageThatRunsBeforeAnotherOneIsPlacedAheadOfIt(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [
            new OrderedTestStageA(),
            new FirstPlainStage(),
            new OrderedTestStageB([], [OrderedTestStageA::class]),
        ]);

        self::assertSame([FirstPlainStage::class, OrderedTestStageB::class, OrderedTestStageA::class], $this->classNamesOf($profile));
    }

    public function testTheOtherStagesKeepTheirOrderAroundAMovedStage(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [
            new OrderedTestStageB([OrderedTestStageA::class]),
            new FirstPlainStage(),
            new SecondPlainStage(),
            new OrderedTestStageA(),
            new ThirdPlainStage(),
        ]);

        self::assertSame(
            [FirstPlainStage::class, SecondPlainStage::class, OrderedTestStageA::class, OrderedTestStageB::class, ThirdPlainStage::class],
            $this->classNamesOf($profile),
        );
    }

    public function testAConstraintThatNamesAStageOfTheChainIsMatchedBySubclasses(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [
            new OrderedTestStageB([OrderedTestStageA::class]),
            new SubclassOfTestStageA(),
        ]);

        self::assertSame([SubclassOfTestStageA::class, OrderedTestStageB::class], $this->classNamesOf($profile));
    }

    public function testAConstraintThatNamesAStageThatIsNotInTheChainIsIgnored(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [
            new OrderedTestStageB([FirstPlainStage::class], [ThirdPlainStage::class]),
            new SecondPlainStage(),
        ]);

        self::assertSame([OrderedTestStageB::class, SecondPlainStage::class], $this->classNamesOf($profile));
    }

    public function testAStageNeverConstrainsItself(): void
    {
        $profile = Profile::fromUnorderedStages('test', '1', [new OrderedTestStageB([OrderedTestStageB::class], [OrderedTestStageB::class])]);

        self::assertSame([OrderedTestStageB::class], $this->classNamesOf($profile));
    }

    public function testTheProfileKeepsNameVersionAndConventions(): void
    {
        $conventions = new \PdfReader\Profile\Conventions(defaultContentsTitle: 'Index');
        $profile = Profile::fromUnorderedStages('mine', '4', [new FirstPlainStage()], $conventions);

        self::assertSame('mine', $profile->name);
        self::assertSame('4', $profile->version);
        self::assertSame($conventions, $profile->conventions);
    }

    public function testRefusesAnEmptyNameOrVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Profile::fromUnorderedStages('', '1', []);
    }

    public function testNamesTheCycleOfStagesThatCannotBeOrdered(): void
    {
        try {
            Profile::fromUnorderedStages('test', '1', [
                new FirstPlainStage(),
                new OrderedTestStageA([OrderedTestStageB::class]),
                new OrderedTestStageB([OrderedTestStageC::class]),
                new OrderedTestStageC([OrderedTestStageA::class]),
            ]);
            self::fail('A cycle must be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString(
                OrderedTestStageA::class . ' -> ' . OrderedTestStageC::class . ' -> ' . OrderedTestStageB::class . ' -> ' . OrderedTestStageA::class,
                $error->getMessage(),
            );
            self::assertStringNotContainsString(FirstPlainStage::class, $error->getMessage());
        }
    }

    public function testNamesTwoStagesWhoseConstraintsContradictEachOther(): void
    {
        try {
            Profile::fromUnorderedStages('test', '1', [
                new OrderedTestStageA([OrderedTestStageB::class]),
                new OrderedTestStageB([OrderedTestStageA::class]),
            ]);
            self::fail('Contradicting constraints must be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('contradict', $error->getMessage());
            self::assertStringContainsString(OrderedTestStageA::class . ' -> ' . OrderedTestStageB::class . ' -> ' . OrderedTestStageA::class, $error->getMessage());
        }
    }

    public function testTheCycleIsFoundWhenOneStageRunsAfterAndTheOtherBeforeTheSameStage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot be ordered');

        Profile::fromUnorderedStages('test', '1', [
            new OrderedTestStageA([], [OrderedTestStageB::class]),
            new OrderedTestStageB([], [OrderedTestStageA::class]),
        ]);
    }

    public function testRefusesAConstraintThatNamesNoStageClass(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('NoSuchStage');

        Profile::fromUnorderedStages('test', '1', [new OrderedTestStageA(['NoSuchStage'])]);
    }

    public function testAStageIsPlacedWhereItsConstraintsDemandIt(): void
    {
        $profile = (new Profile('test', '1', [new FirstPlainStage(), new SecondPlainStage(), new ThirdPlainStage()]))
            ->withStageOrdered(new OrderedTestStageA([FirstPlainStage::class], [ThirdPlainStage::class]));

        self::assertSame([FirstPlainStage::class, OrderedTestStageA::class, SecondPlainStage::class, ThirdPlainStage::class], $this->classNamesOf($profile));
    }

    public function testAStageThatOnlyRunsBeforeIsPlacedRightAheadOfTheFirstStageItNames(): void
    {
        $profile = (new Profile('test', '1', [new FirstPlainStage(), new SecondPlainStage(), new ThirdPlainStage()]))
            ->withStageOrdered(new OrderedTestStageA([], [SecondPlainStage::class, ThirdPlainStage::class]));

        self::assertSame([FirstPlainStage::class, OrderedTestStageA::class, SecondPlainStage::class, ThirdPlainStage::class], $this->classNamesOf($profile));
    }

    public function testAStageIsPlacedByTheConstraintsOfTheStagesThatNameIt(): void
    {
        $profile = (new Profile('test', '1', [new FirstPlainStage(), new OrderedTestStageB([OrderedTestStageA::class]), new ThirdPlainStage()]))
            ->withStageOrdered(new OrderedTestStageA([SecondPlainStage::class]));

        self::assertSame([FirstPlainStage::class, OrderedTestStageA::class, OrderedTestStageB::class, ThirdPlainStage::class], $this->classNamesOf($profile));
    }

    public function testAStageWhoseConstraintsNameNothingInTheProfileGoesToTheEnd(): void
    {
        $profile = (new Profile('test', '1', [new FirstPlainStage(), new SecondPlainStage()]))
            ->withStageOrdered(new OrderedTestStageA([ThirdPlainStage::class]));

        self::assertSame([FirstPlainStage::class, SecondPlainStage::class, OrderedTestStageA::class], $this->classNamesOf($profile));
    }

    public function testRefusesAStageWhoseConstraintsCannotBothHold(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(SecondPlainStage::class);

        (new Profile('test', '1', [new FirstPlainStage(), new SecondPlainStage()]))
            ->withStageOrdered(new OrderedTestStageA([SecondPlainStage::class], [FirstPlainStage::class]));
    }

    public function testRefusesAStageWithoutConstraints(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no constraint');

        (new Profile('test', '1', [new FirstPlainStage()]))->withStageOrdered(new SecondPlainStage());
    }

    public function testRefusesAnOrderedStageThatDeclaresNoConstraint(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Profile('test', '1', [new FirstPlainStage()]))->withStageOrdered(new OrderedTestStageA());
    }

    public function testTheProfileThatTheNewStageWasAddedToStaysUnchanged(): void
    {
        $original = new Profile('test', '1', [new FirstPlainStage()]);
        $original->withStageOrdered(new OrderedTestStageA([FirstPlainStage::class]));

        self::assertSame([FirstPlainStage::class], $this->classNamesOf($original));
    }

    /**
     * @return list<class-string>
     */
    private function classNamesOf(Profile $profile): array
    {
        return array_map(static fn(StructureStage $stage): string => $stage::class, $profile->stages);
    }
}

abstract class PlainTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class FirstPlainStage extends PlainTestStage
{
}

final class SecondPlainStage extends PlainTestStage
{
}

final class ThirdPlainStage extends PlainTestStage
{
}

abstract class ConfigurableOrderedTestStage extends PlainTestStage implements OrderedStage
{
    /**
     * @param list<class-string<StructureStage>> $after
     * @param list<class-string<StructureStage>> $before
     */
    public function __construct(private readonly array $after = [], private readonly array $before = [])
    {
    }

    public function runsAfter(): array
    {
        return $this->after;
    }

    public function runsBefore(): array
    {
        return $this->before;
    }
}

class OrderedTestStageA extends ConfigurableOrderedTestStage
{
}

final class OrderedTestStageB extends ConfigurableOrderedTestStage
{
}

final class OrderedTestStageC extends ConfigurableOrderedTestStage
{
}

final class SubclassOfTestStageA extends OrderedTestStageA
{
}
