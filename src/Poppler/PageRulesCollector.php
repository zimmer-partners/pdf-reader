<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;

/**
 * Reads the ruled lines of the pages that the layout reader asked for, all or nothing: when one page cannot be drawn or
 * read (a timeout, a budget that is used up, too many lines), no page of the document gets rules, so that a document is
 * never read half with and half without them.
 *
 * The reading has a budget of its own (as long as the one of the vector graphics) and stays within what is left of the
 * budget of the conversion. Everything read from a drawing goes to the drawn pages of the PDF, also when the document gets
 * no rules; a page that is among them already costs no time.
 *
 * @internal Helper of the poppler extractor, not part of the public API.
 */
final class PageRulesCollector
{
    /**
     * @param \Closure(int, int): string $drawPage writes the SVG of the page with the given number (from 1) within the
     *                                             given seconds
     */
    public function __construct(
        private readonly SvgDrawingReader $drawingReader,
        private readonly \Closure $drawPage,
        private readonly DrawnPagesOfAPdf $drawnPages,
        private readonly int $pageTimeoutSeconds,
        private readonly TimeBudget $rulesBudget,
        private readonly ?TimeBudget $conversionBudget = null,
    ) {}

    /**
     * @param list<int> $pageIndexes the pages from 0
     *
     * @return array<int, PageRules>|RulesShortfall the rules by page index, or why there are none
     */
    public function collect(array $pageIndexes): array|RulesShortfall
    {
        $rulesOfPages = [];

        foreach ($pageIndexes as $pageIndex) {
            $rules = $this->drawnPages->rulesOf($pageIndex) ?? $this->drawAndReadRules($pageIndex);

            if ($rules instanceof RulesShortfall) {
                return $rules;
            }

            if ($rules instanceof TextExtractionFailedException) {
                // The reader only looks at the drawing and its limits: it refuses the same drawing every time.
                return RulesShortfall::onEveryReading($this->describeFailedPage($pageIndex, $rules));
            }

            $rulesOfPages[$pageIndex] = $rules;
        }

        return $rulesOfPages;
    }

    /**
     * Draws the page and reads its rules, with everything else that the drawing holds.
     *
     * @return PageRules|TextExtractionFailedException|RulesShortfall the exception when the drawing gives no rules, the
     *                                                                shortfall when there is no drawing
     */
    private function drawAndReadRules(int $pageIndex): PageRules|TextExtractionFailedException|RulesShortfall
    {
        $timeLimit = $this->findTimeLimit();

        if ($timeLimit < 1) {
            return RulesShortfall::ofThisReading(sprintf('the time for the drawn rules is used up before page %d', $pageIndex + 1));
        }

        try {
            $svg = ($this->drawPage)($pageIndex + 1, $timeLimit);
        } catch (TextExtractionFailedException $error) {
            $reason = $this->describeFailedPage($pageIndex, $error);

            return $error->getCode() === ProcessRunner::TOO_MUCH_OUTPUT_CODE
                ? RulesShortfall::onEveryReading($reason)
                : RulesShortfall::ofThisReading($reason);
        }

        return $this->readRulesAndRememberThePage($svg, $pageIndex);
    }

    /**
     * An unexpected fault beside the rules (in the search for grids or images) costs not the layout: the rules
     * are read alone, and nothing is remembered. So the pass for the graphics draws the page again and meets the fault
     * itself, where the converter reports it.
     */
    private function readRulesAndRememberThePage(string $svg, int $pageIndex): PageRules|TextExtractionFailedException
    {
        try {
            $read = $this->drawingReader->readPage($svg, $pageIndex);
            $this->drawnPages->remember($pageIndex, $read);

            return $read['rules'];
        } catch (TextExtractionFailedException $error) {
            return $error;
        } catch (\Throwable) {
            return $this->readRulesAlone($svg);
        }
    }

    private function readRulesAlone(string $svg): PageRules|TextExtractionFailedException
    {
        try {
            return $this->drawingReader->readRuledLines($svg);
        } catch (TextExtractionFailedException $error) {
            return $error;
        }
    }

    private function describeFailedPage(int $pageIndex, TextExtractionFailedException $error): string
    {
        return sprintf('page %d: %s', $pageIndex + 1, $error->getMessage());
    }

    private function findTimeLimit(): int
    {
        $limit = $this->rulesBudget->limitFor($this->pageTimeoutSeconds);

        return $this->conversionBudget === null ? $limit : $this->conversionBudget->limitFor($limit);
    }
}
