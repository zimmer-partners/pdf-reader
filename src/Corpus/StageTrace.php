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
 * carries a list of removed text, every step also names the entries its stage appended (the list only grows).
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
     * @throws \InvalidArgumentException when a stage has no apply method or does not return a draft
     */
    public static function run(object $draft, iterable $stages): array
    {
        $trace = [];
        $timesByName = [];

        $removedBefore = StateWords::removedTextsOf($draft);

        foreach ($stages as $stage) {
            $draft = self::applyStage($stage, $draft);
            $name = self::shortNameOf($stage);
            $timesByName[$name] = ($timesByName[$name] ?? 0) + 1;

            $step = [
                'name' => $timesByName[$name] === 1 ? $name : $name . self::NUMBER_SIGN . $timesByName[$name],
                'words' => StateWords::ofDraft($draft),
            ];
            $removedAfter = StateWords::removedTextsOf($draft);

            if ($removedAfter !== null) {
                $step['removed'] = array_slice($removedAfter, count($removedBefore ?? []));
            }

            $trace[] = $step;
            $removedBefore = $removedAfter;
        }

        return $trace;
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
