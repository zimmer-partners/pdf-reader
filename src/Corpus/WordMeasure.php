<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordBag;
use PdfReader\Document\Document;
use PdfReader\Layout\PdfLayout;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TextReflower;
use PdfReader\Structure\UnreadRotatedText;

/**
 * The path PdfConverter takes for one document, chosen for the worker of the corpus comparison, with its document and
 * its word measure.
 *
 * The path mirrors PdfConverter: the layout when the document structured from it holds enough text, else the plain text
 * through the state's TextReflower (the document gets its inline spans, as in the converter), else no text (the
 * converter refuses the document). The path and its document are chosen first; the words are measured after it, so an
 * error of the measure costs the numbers of the document, never its path: the words file then names the error (`path`
 * 'failed').
 *
 * The measure compares the words of pdftotext with the state of the layout as it was read ('reading'), with the draft
 * after every stage of the profile (traced from outside, stage by stage) and with the finished document ('end'). A state
 * that lists its unread rotated text at the end of the structuring (UnreadRotatedText) gets that step after its stages. A
 * state that cannot be traced stage by stage gets 'reading' and 'end' only and `stagesTraced` false.
 *
 * The worker loads this file against old git states, so it reads the objects of the state duck-typed, as StateWords
 * does; the classes it names (Conventions, Document, InlineSpanBuilder, PdfLayout, StructureDraft, TextReflower,
 * UnreadRotatedText) are those of the state.
 *
 * @phpstan-import-type ListedEntry from StateWords
 *
 * @phpstan-type LayoutReading array{structured: object, document: object, removed: list<ListedEntry>|null}
 * @phpstan-type State array{name: string, words: WordBag, removed?: list<ListedEntry>}
 * @phpstan-type Measure array{words: ?string, document: ?object, error: ?\Throwable}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordMeasure
{
    /** The least text, without whitespace, that is a document: the same as PdfConverter::MIN_TEXT_CHARACTERS. */
    private const MIN_TEXT_CHARACTERS = 20;

    /** @var \Closure(string, WordBag, iterable<State>, list<array{page: int, kind: string, text: string}>, bool): string */
    private readonly \Closure $wordsFile;

    /**
     * @param (\Closure(string, WordBag, iterable<State>, list<array{page: int, kind: string, text: string}>, bool): string)|null $wordsFile
     *        writes the words file (WordsJsonFormatter::json; a seam for tests)
     */
    public function __construct(?\Closure $wordsFile = null)
    {
        $this->wordsFile = $wordsFile ?? WordsJsonFormatter::json(...);
    }

    /**
     * The words file of a document (null when the plain text of pdftotext is not recorded: run fetch), the document of the
     * path PdfConverter takes and, when there is none although the plain text path was taken, the error of the reflow.
     * Without the recorded text, or when it cannot be read, the path cannot be chosen: the document is the one of the
     * layout (as PdfConverter delivers it when pdftotext fails beside a layout).
     *
     * @param object|null        $layout        the layout as structured (without the content of scan pages)
     * @param LayoutReading|null $layoutReading the reading of the layout path, null when the layout could not be structured
     *
     * @return Measure
     */
    public function ofDocument(string $textPath, ?object $layout, ?object $profile, ?array $layoutReading): array
    {
        $layoutDocument = $layoutReading['document'] ?? null;

        if (!is_file($textPath)) {
            return ['words' => null, 'document' => $layoutDocument, 'error' => null];
        }

        $text = @file_get_contents($textPath);

        if ($text === false) {
            return ['words' => WordsJsonFormatter::jsonOfAFailedMeasure(new \RuntimeException('The recorded text of pdftotext cannot be read.')), 'document' => $layoutDocument, 'error' => null];
        }

        // An invalid byte becomes a question mark, as PdfConverter makes the text of pdftotext valid UTF-8.
        $text = mb_scrub($text, 'UTF-8');

        if ($layoutReading !== null && self::hasEnoughText(self::textOfDocument($layoutReading['structured']))) {
            return [
                'words' => self::unlessFailing(fn(): string => $this->wordsOfTheLayoutPath($text, $layout, $profile, $layoutReading)),
                'document' => $layoutReading['document'],
                'error' => null,
            ];
        }

        if (!self::hasEnoughText($text)) {
            return ['words' => self::unlessFailing(fn(): string => ($this->wordsFile)(WordsJsonFormatter::PATH_NO_TEXT, StateWords::ofPlainText($text), [], [], true)), 'document' => null, 'error' => null];
        }

        return $this->ofThePlainPath($text, $profile);
    }

    /**
     * Whether a text holds enough characters, without whitespace, to be a document, as PdfConverter::hasEnoughText counts
     * them. Like the converter, it counts a text that is valid UTF-8 (the recorded text is scrubbed when it is read).
     */
    public static function hasEnoughText(string $text): bool
    {
        return mb_strlen((string) preg_replace('/[\s\f]+/u', '', mb_scrub($text, 'UTF-8'))) >= self::MIN_TEXT_CHARACTERS;
    }

    /** The text of the blocks as PdfConverter counts it to choose the path (`TextBlock::readableText()`). */
    public static function textOfDocument(object $document): string
    {
        return implode(' ', array_map(StateWords::readableTextOfBlock(...), self::objectsOf($document, 'blocks')));
    }

    /**
     * The reflower of the plain text path as PdfConverter builds it, with the conventions of the profile; the default one of
     * a state whose reflower takes no conventions, or when the profile is not known (the layout could not be read).
     */
    public static function reflowerOf(?object $profile): TextReflower
    {
        $conventions = $profile === null ? null : (get_object_vars($profile)['conventions'] ?? null);
        $constructor = (new \ReflectionClass(TextReflower::class))->getConstructor();
        $parameterNames = $constructor === null ? [] : array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getName(), $constructor->getParameters());

        if (!$conventions instanceof Conventions || !in_array('conventions', $parameterNames, true)) {
            return new TextReflower();
        }

        return new TextReflower(conventions: $conventions);
    }

    /**
     * The document of the plain text path, reflowed and with its spans as PdfConverter builds it, and its words file. A
     * reflow that fails leaves no document (PdfConverter would fail too) and names its error.
     *
     * @return Measure
     */
    private function ofThePlainPath(string $text, ?object $profile): array
    {
        try {
            // The recorded text goes in unchanged, with its form feeds, as PdfConverter passes the text of pdftotext.
            [$plainDocument, $end] = self::stateOfThePlainPath($text, self::reflowerOf($profile));
            $document = self::withSpans($plainDocument, $profile);
        } catch (\Throwable $error) {
            return ['words' => WordsJsonFormatter::jsonOfAFailedMeasure($error), 'document' => null, 'error' => $error];
        }

        return [
            'words' => self::unlessFailing(fn(): string => ($this->wordsFile)(WordsJsonFormatter::PATH_PLAIN, StateWords::ofPlainText($text), [$end], SuspiciousForms::recordsOf($plainDocument), true)),
            'document' => $document,
            'error' => null,
        ];
    }

    /** @param LayoutReading $layoutReading */
    private function wordsOfTheLayoutPath(string $text, ?object $layout, ?object $profile, array $layoutReading): string
    {
        if ($layout === null || $profile === null) {
            throw new \LogicException('The layout path is measured with its layout and profile.');
        }

        $source = StateWords::ofPlainText($text);
        $records = SuspiciousForms::recordsOf($layoutReading['document']);
        $stages = get_object_vars($profile)['stages'] ?? null;

        if (!is_iterable($stages) || !$layout instanceof PdfLayout || !(new \ReflectionClass(StructureDraft::class))->hasMethod('fromLayout')) {
            return ($this->wordsFile)(WordsJsonFormatter::PATH_LAYOUT, $source, self::untracedStatesOfTheLayoutPath($layout, $layoutReading), $records, false);
        }

        // As DocumentStructurer of the state does. The class is missing only in git states before the end step (before task
        // 9Bc.delta), whose reader lists the rotated lines: no unit test reaches that case, the corpus runs against such a
        // state prove it.
        $stagesAndEndStep = class_exists(UnreadRotatedText::class) ? [...$stages, new UnreadRotatedText()] : $stages;
        $tracedStates = self::tracedStatesOfTheLayoutPath($layout, $stagesAndEndStep, $layoutReading);
        $words = ($this->wordsFile)(WordsJsonFormatter::PATH_LAYOUT, $source, $tracedStates, $records, true);

        if ($tracedStates->valid() || $tracedStates->getReturn() === true) {
            return $words;
        }

        // A stage that fails when run from outside costs the steps of the stages, not the end-to-end measure: the words
        // file of the states up to the failure is discarded and the document is measured again without the stages.
        return ($this->wordsFile)(WordsJsonFormatter::PATH_LAYOUT, $source, self::untracedStatesOfTheLayoutPath($layout, $layoutReading), $records, false);
    }

    /**
     * The words file the measure writes, or the file that names its error: the measure only looks at the reading, so its
     * error costs the numbers of the document, not its path or its other files.
     *
     * @param \Closure(): string $measure
     */
    private static function unlessFailing(\Closure $measure): string
    {
        try {
            return $measure();
        } catch (\Throwable $error) {
            return WordsJsonFormatter::jsonOfAFailedMeasure($error);
        }
    }

    /**
     * The document of the plain text path and its end state; the end state names the text the reflower removed when the
     * state's reflower lists it (`reflowWithRemovedTexts`).
     *
     * @return array{object, State} the document and the end state; removed holds listed entries, see StateWords::removedTextsOf
     */
    private static function stateOfThePlainPath(string $text, TextReflower $reflower): array
    {
        if (!(new \ReflectionObject($reflower))->hasMethod('reflowWithRemovedTexts')) {
            $document = $reflower->reflow($text);

            return [$document, ['name' => WordsJsonFormatter::STEP_OF_THE_END, 'words' => StateWords::ofDocument($document)]];
        }

        $result = $reflower->reflowWithRemovedTexts($text);
        $document = $result->document;

        return [$document, [
            'name' => WordsJsonFormatter::STEP_OF_THE_END,
            'words' => StateWords::ofDocument($document),
            'removed' => StateWords::removedTextsOf($result) ?? [],
        ]];
    }

    /**
     * The document of the plain path with its inline spans, as PdfConverter builds it; unchanged for a state without the
     * span builder or a profile without conventions.
     */
    private static function withSpans(object $document, ?object $profile): object
    {
        $conventions = $profile === null ? null : (get_object_vars($profile)['conventions'] ?? null);

        if (!$document instanceof Document || !$conventions instanceof Conventions || !class_exists(InlineSpanBuilder::class)) {
            return $document;
        }

        return (new InlineSpanBuilder($conventions))->document($document);
    }

    /**
     * The states of the layout path, given one by one as the words file takes them: the layout as read, the draft after
     * every stage and the document. The reading state names the text the layout reader removed when the layout lists it,
     * a traced stage the text it removed (see StageTrace::run), the end state the text the reflow of the scan pages
     * removed.
     *
     * @param iterable<object> $stages
     * @param LayoutReading    $layoutReading
     *
     * @return \Generator<int, State, mixed, bool> returns false when a stage failed when run from outside: then the
     *                                             states stop after the last stage that was traced, without 'end'
     */
    private static function tracedStatesOfTheLayoutPath(PdfLayout $layout, iterable $stages, array $layoutReading): \Generator
    {
        yield self::readingStateOf($layout);

        try {
            foreach (StageTrace::run(StructureDraft::fromLayout($layout), $stages) as $step) {
                yield $step;
            }
        } catch (\Throwable) {
            // Reported to the caller by the return value: it measures the document again without the stages.
            return false;
        }

        yield self::endStateOf($layoutReading);

        return true;
    }

    /**
     * The states of the layout path when its stages cannot be traced (a state without the draft or the stages as this
     * measure expects them, or a stage that fails when run from outside): the layout as read and the document.
     *
     * @param LayoutReading $layoutReading
     *
     * @return list<State>
     */
    private static function untracedStatesOfTheLayoutPath(object $layout, array $layoutReading): array
    {
        return [self::readingStateOf($layout), self::endStateOf($layoutReading)];
    }

    /** @return State the layout as read, with the text the layout reader removed when the layout lists it */
    private static function readingStateOf(object $layout): array
    {
        $reading = ['name' => WordsJsonFormatter::STEP_OF_READING, 'words' => StateWords::ofLayout($layout)];
        $removedByTheReader = StateWords::removedTextsOf($layout);

        if ($removedByTheReader !== null) {
            $reading['removed'] = $removedByTheReader;
        }

        return $reading;
    }

    /**
     * @param LayoutReading $layoutReading
     *
     * @return State the document, with the text the reflow of the scan pages removed when it is listed
     */
    private static function endStateOf(array $layoutReading): array
    {
        $end = ['name' => WordsJsonFormatter::STEP_OF_THE_END, 'words' => StateWords::ofDocument($layoutReading['document'])];

        if ($layoutReading['removed'] !== null) {
            $end['removed'] = $layoutReading['removed'];
        }

        return $end;
    }

    /** @return list<object> the objects of a list property of a state's object, in their order */
    private static function objectsOf(object $holder, string $name): array
    {
        $value = get_object_vars($holder)[$name] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_object(...))) : [];
    }
}
