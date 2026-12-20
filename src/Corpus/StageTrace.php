<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordBag;

/**
 * Runs the stages of a profile one by one from outside and keeps the words of the draft after every stage, so the word
 * measure can tell in which stage a word is lost.
 *
 * The worker of the corpus comparison loads this file against old git states: it takes the draft and the stages as
 * plain objects (a stage is anything with `apply(draft): draft`) and reads the drafts with `StateWords`. When the draft
 * carries a list of removed text, every step also names the entries its stage appended; a stage may only append to the
 * list, one that replaces it or loses entries of it is refused like a stage that fails.
 *
 * @phpstan-import-type ListedEntry from StateWords
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class StageTrace
{
    private const NUMBER_SIGN = '#';

    /** The name of a stage of an anonymous class (its class name holds a NUL byte and the path of its file). */
    private const NAME_OF_AN_ANONYMOUS_STAGE = 'anonymous';

    private const MARK_OF_AN_ANONYMOUS_CLASS = '@anonymous';

    /**
     * @param object           $draft  the draft of the layout (StructureDraft::fromLayout of the state)
     * @param iterable<object> $stages objects with apply(draft): draft
     *
     * @return list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> the bag after every stage, in the
     *                                                                                   order of the chain; the name is the
     *                                                                                   short class name of the stage
     *                                                                                   ('anonymous' for an anonymous
     *                                                                                   class); removed only when the draft
     *                                                                                   has a list of removed text
     *
     * @throws \InvalidArgumentException when a stage has no apply method, does not return a draft or replaces the list
     *                                   of removed text
     */
    public static function run(object $draft, iterable $stages): array
    {
        $trace = [];
        $timesByName = [];

        foreach ($stages as $stage) {
            $removedBefore = self::removedTextsOf($draft);
            $draft = self::applyStage($stage, $draft);
            $name = self::shortNameOf($stage);
            $timesByName[$name] = ($timesByName[$name] ?? 0) + 1;

            $step = [
                'name' => $timesByName[$name] === 1 ? $name : $name . self::NUMBER_SIGN . $timesByName[$name],
                'words' => StateWords::ofDraft($draft),
            ];
            $removedAfter = self::removedTextsOf($draft);

            if ($removedAfter !== null) {
                $step['removed'] = self::entriesAppendedBy($stage, $removedBefore ?? [], $removedAfter);
            }

            $trace[] = $step;
        }

        return $trace;
    }

    /** @return list<mixed>|null the raw list of removed text of a draft, null when it has none */
    private static function removedTextsOf(object $draft): ?array
    {
        $properties = get_object_vars($draft);

        if (!array_key_exists('removedTexts', $properties)) {
            return null;
        }

        return is_array($properties['removedTexts']) ? array_values($properties['removedTexts']) : [];
    }

    /**
     * The listed entries a stage appended to the list of removed text.
     *
     * @param list<mixed> $before the list before the stage
     * @param list<mixed> $after  the list after it
     *
     * @return list<ListedEntry>
     *
     * @throws \InvalidArgumentException when the list after the stage does not begin with the entries before it (the
     *                                   stage replaced the list or lost entries of it)
     */
    private static function entriesAppendedBy(object $stage, array $before, array $after): array
    {
        foreach ($before as $index => $entry) {
            if (!array_key_exists($index, $after) || $after[$index] !== $entry) {
                throw new \InvalidArgumentException(sprintf('The stage %s replaced the list of removed text instead of appending to it.', $stage::class));
            }
        }

        return StateWords::removedTextsOf((object) ['removedTexts' => array_slice($after, count($before))]) ?? [];
    }

    private static function applyStage(object $stage, object $draft): object
    {
        if (!method_exists($stage, 'apply')) {
            throw new \InvalidArgumentException(sprintf('The stage %s has no method apply.', $stage::class));
        }

        $result = $stage->apply($draft);

        if (!is_object($result)) {
            throw new \InvalidArgumentException(sprintf('The stage %s returned no draft.', $stage::class));
        }

        return $result;
    }

    /** The part of the class name after the last backslash; an anonymous class is 'anonymous'. */
    private static function shortNameOf(object $stage): string
    {
        if (str_contains($stage::class, self::MARK_OF_AN_ANONYMOUS_CLASS)) {
            return self::NAME_OF_AN_ANONYMOUS_STAGE;
        }

        $position = strrpos($stage::class, '\\');

        return $position === false ? $stage::class : substr($stage::class, $position + 1);
    }
}
