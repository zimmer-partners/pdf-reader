<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\Document;
use PdfReader\Layout\PdfLayout;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TextReflower;

/**
 * The word measure of one document for the worker of the corpus comparison, and the document of the path it measures.
 *
 * The words of pdftotext are compared with the state of the layout as it was read ('reading'), with the draft after
 * every stage of the profile (traced from outside, stage by stage) and with the finished document ('end'). The path
 * mirrors PdfConverter: the layout when it and the structured document hold enough text, else the plain text through
 * the state's TextReflower, else no text. A state that cannot be traced stage by stage gets 'reading' and 'end' only and
 * `stagesTraced` false. An error of the measure costs the numbers of the document, nothing else: its words file names
 * the error (`path` 'failed').
 *
 * The worker loads this file against old git states, so it reads the objects of the state duck-typed, as StateWords
 * does; the classes it names (Conventions, Document, InlineSpanBuilder, PdfLayout, StructureDraft, TextReflower) are those of the state.
 *
 * @phpstan-import-type ListedEntry from StateWords
 *
 * @phpstan-type LayoutReading array{structured: object, document: object, removed: list<ListedEntry>|null}
 * @phpstan-type State array{name: string, words: \PdfReader\Completeness\WordBag, removed?: list<ListedEntry>}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordMeasure
{
    /** The least text, without whitespace, that is a document: the same as PdfConverter::MIN_TEXT_CHARACTERS. */
    private const MIN_TEXT_CHARACTERS = 20;

    /**
     * The words file of a document (null when the plain text of pdftotext is not recorded: run fetch) and the document of
     * the path the measure took (null when there is none).
     *
     * @param object|null        $layout        the layout as structured (without the content of scan pages)
     * @param LayoutReading|null $layoutReading the reading of the layout path, null when the layout could not be structured
     *
     * @return array{words: ?string, document: ?object}
     */
    public static function ofDocument(string $textPath, ?object $layout, ?object $profile, ?array $layoutReading): array
    {
        $layoutDocument = $layoutReading['document'] ?? null;

        if (!is_file($textPath)) {
            return ['words' => null, 'document' => $layoutDocument];
        }

        try {
            $text = @file_get_contents($textPath);

            if ($text === false) {
                throw new \RuntimeException('The recorded text of pdftotext cannot be read.');
            }

            return self::ofText($text, $layout, $profile, $layoutReading);
        } catch (\Throwable $error) {
            // The measure only looks at the reading: its error costs the numbers of the document, not its other files.
            return ['words' => WordsJsonFormatter::jsonOfAFailedMeasure($error), 'document' => $layoutDocument];
        }
    }

    /**
     * Whether a text holds enough characters, without whitespace, to be a document, as PdfConverter::hasEnoughText counts
     * them: a text that the pattern cannot read (an invalid UTF-8 byte) counts as no text there, so here too.
     */
    public static function hasEnoughText(string $text): bool
    {
        $withoutSpace = preg_replace('/[\s\f]+/u', '', $text);

        return $withoutSpace !== null && mb_strlen($withoutSpace) >= self::MIN_TEXT_CHARACTERS;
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
     * The words file of a document on the path PdfConverter takes: the layout, else the plain text, else no text.
     *
     * @param LayoutReading|null $layoutReading
     *
     * @return array{words: string, document: ?object}
     */
    private static function ofText(string $text, ?object $layout, ?object $profile, ?array $layoutReading): array
    {
        $source = StateWords::ofPlainText($text);

        if ($layout !== null && $profile !== null && $layoutReading !== null && self::hasEnoughText(self::textOfLayout($layout)) && self::hasEnoughText(self::textOfDocument($layoutReading['structured']))) {
            [$states, $isTraced] = self::statesOfTheLayoutPath($layout, $profile, $layoutReading);
            $document = $layoutReading['document'];

            return ['words' => WordsJsonFormatter::json(WordsJsonFormatter::PATH_LAYOUT, $source, $states, SuspiciousForms::recordsOf($document), $isTraced), 'document' => $document];
        }

        if (self::hasEnoughText($text)) {
            // The recorded text goes in unchanged, with its form feeds, as PdfConverter passes the text of pdftotext.
            [$plainDocument, $end] = self::stateOfThePlainPath($text, self::reflowerOf($profile));

            return ['words' => WordsJsonFormatter::json(WordsJsonFormatter::PATH_PLAIN, $source, [$end], SuspiciousForms::recordsOf($plainDocument)), 'document' => self::withSpans($plainDocument, $profile)];
        }

        return ['words' => WordsJsonFormatter::json(WordsJsonFormatter::PATH_NO_TEXT, $source, [], []), 'document' => null];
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
     * The states of the layout path: the layout as read, the draft after every stage and the document. When the stages
     * cannot be run from outside (a state without the draft or the stages as this measure expects them), only the first and
     * the last.
     *
     * The reading state names the text the layout reader removed when the layout lists it, a traced stage the text it
     * removed (see StageTrace::run), the end state the text the reflow of the scan pages removed.
     *
     * @param LayoutReading $layoutReading
     *
     * @return array{list<State>, bool} the states and whether the stages were traced; removed holds listed entries, see
     *                                  StateWords::removedTextsOf
     */
    private static function statesOfTheLayoutPath(object $layout, object $profile, array $layoutReading): array
    {
        $reading = ['name' => WordsJsonFormatter::STEP_OF_READING, 'words' => StateWords::ofLayout($layout)];
        $removedByTheReader = StateWords::removedTextsOf($layout);

        if ($removedByTheReader !== null) {
            $reading['removed'] = $removedByTheReader;
        }

        $end = ['name' => WordsJsonFormatter::STEP_OF_THE_END, 'words' => StateWords::ofDocument($layoutReading['document'])];

        if ($layoutReading['removed'] !== null) {
            $end['removed'] = $layoutReading['removed'];
        }
        $stages = get_object_vars($profile)['stages'] ?? null;

        if (!is_iterable($stages) || !$layout instanceof PdfLayout || !(new \ReflectionClass(StructureDraft::class))->hasMethod('fromLayout')) {
            return [[$reading, $end], false];
        }

        try {
            return [[$reading, ...StageTrace::run(StructureDraft::fromLayout($layout), $stages), $end], true];
        } catch (\Throwable) {
            // A stage that fails when run from outside costs the steps of the stages, not the end-to-end measure.
            return [[$reading, $end], false];
        }
    }

    private static function textOfLayout(object $layout): string
    {
        $texts = [];

        foreach (self::objectsOf($layout, 'pages') as $page) {
            foreach (self::objectsOf($page, 'lines') as $line) {
                $texts[] = (string) (get_object_vars($line)['text'] ?? '');
            }
        }

        return implode(' ', $texts);
    }

    /** @return list<object> the objects of a list property of a state's object, in their order */
    private static function objectsOf(object $holder, string $name): array
    {
        $value = get_object_vars($holder)[$name] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_object(...))) : [];
    }
}
