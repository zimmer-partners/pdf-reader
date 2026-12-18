<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;

/**
 * Writes the hints at figures (images) and graphics (vector drawings) of a PDF page as a placeholder in the text.
 *
 * @internal Helper of the HTML renderer, not part of the public API.
 */
final readonly class HtmlFigureHintWriter
{
    /**
     * @param ?string $pdfUrl the address of the original PDF (empty counts as none)
     */
    public function __construct(
        private ?string $pdfUrl,
        private string $classPrefix,
        private Labels $labels,
    ) {}

    public function buildHintAtFigures(TextBlock $hint): string
    {
        return $this->buildPlaceholder($hint, $this->buildFigureIcon());
    }

    public function buildHintAtGraphics(TextBlock $hint): string
    {
        return $this->buildPlaceholder($hint, $this->buildGraphicIcon());
    }

    /**
     * Where the PDF shows figures (images) or graphics (vector drawings), a grey placeholder with a symbol and a short
     * text stands in the text: "Abbildung im PDF, Seite 17", "3 Grafiken im PDF, Seite 31". The whole area is one link to
     * that page of the PDF (the #page fragment opens it there in the PDF viewers of the browsers); without a PDF address
     * it is a plain span with the same content. Many on one page are not counted.
     *
     * @param string $icon the inline symbol, hidden from screen readers
     */
    private function buildPlaceholder(TextBlock $block, string $icon): string
    {
        $page = (int) $block->pdfPage;
        $text = Html::escape(HintText::describe($block, $this->labels));

        $content = $icon . '<span class="' . $this->classPrefix . 'figure-placeholder-text">' . $text . '</span>';

        if ($this->pdfUrl === null || $this->pdfUrl === '') {
            return '<span class="' . $this->classPrefix . 'figure-placeholder">' . $content . '</span>';
        }

        return '<a class="' . $this->classPrefix . 'figure-placeholder" href="' . Html::escape($this->pdfUrl . '#page=' . $page) . '">' . $content . '</a>';
    }

    /**
     * The picture symbol of the figure placeholder (two paths, no colour: the stylesheet colours it with currentColor, so
     * it follows light and dark mode). The text beside it names the figures, so screen readers skip the symbol.
     */
    private function buildFigureIcon(): string
    {
        return '<svg class="' . $this->classPrefix . 'figure-placeholder-icon" viewBox="0 0 23.018 17.9906" aria-hidden="true" focusable="false">'
            . '<path d="M2.99877 17.2982L19.3652 17.2982C21.1338 17.2982 22.0195 16.31 22.0216 14.4354L16.2197 8.98936C15.7834 8.59041 15.2685 8.3847 14.7468 8.3847C14.2087 8.3847 13.729 8.57795 13.272 8.9769L8.86677 12.9169L7.05551 11.2777C6.6443 10.9122 6.20414 10.721 5.73254 10.721C5.30445 10.721 4.88097 10.8997 4.48222 11.2653L0.765046 14.6321C0.821821 16.4003 1.53933 17.2982 2.99877 17.2982ZM3.06359 17.9906L19.9544 17.9906C22.0008 17.9906 23.018 16.9692 23.018 14.9581L23.018 3.04078C23.018 1.02964 22.0008 0.00824052 19.9544 0.00824052L3.06359 0.00824052C1.02753 0.00824052 0 1.02542 0 3.04078L0 14.9581C0 16.9734 1.02753 17.9906 3.06359 17.9906ZM3.08851 16.4095C2.11324 16.4095 1.57069 15.8877 1.57069 14.8814L1.57069 3.11745C1.57069 2.10078 2.11324 1.58928 3.08851 1.58928L19.9295 1.58928C20.8963 1.58928 21.4473 2.10078 21.4473 3.11745L21.4473 14.8814C21.4473 15.8877 20.8963 16.4095 19.9295 16.4095Z"/>'
            . '<path d="M7.26795 9.09337C8.5265 9.09337 9.56076 8.05911 9.56076 6.7881C9.56076 5.52954 8.5265 4.48283 7.26795 4.48283C5.99693 4.48283 4.96267 5.52954 4.96267 6.7881C4.96267 8.05911 5.99693 9.09337 7.26795 9.09337Z"/>'
            . '</svg>';
    }

    /**
     * The diagram symbol of the graphic placeholder (two boxes joined by an arrow, supplied by the user; one path, no
     * colour, like the picture symbol). Images keep the picture symbol, vector graphics get this one.
     */
    private function buildGraphicIcon(): string
    {
        return '<svg class="' . $this->classPrefix . 'figure-placeholder-icon" viewBox="0 0 20.9875 23.1202" aria-hidden="true" focusable="false">'
            . '<path d="M2.33292 8.20175L18.6546 8.20175C20.1165 8.20175 20.9875 7.34104 20.9875 5.91023L20.9875 2.61614C20.9875 1.17498 20.1165 0.314272 18.6546 0.314272L2.33292 0.314272C0.871064 0.314272 0 1.17498 0 2.61614L0 5.91023C0 7.34104 0.871064 8.20175 2.33292 8.20175ZM2.35784 6.72422C1.81187 6.72422 1.47754 6.38988 1.47754 5.82532L1.47754 2.69071C1.47754 2.13649 1.81187 1.79181 2.35784 1.79181L18.6297 1.79181C19.186 1.79181 19.5204 2.13649 19.5204 2.69071L19.5204 5.82532C19.5204 6.38988 19.186 6.72422 18.6297 6.72422ZM9.78606 10.5234L11.2118 10.5234L11.2118 7.44404L9.78606 7.44404ZM2.33292 17.5019L18.6546 17.5019C20.1165 17.5019 20.9875 16.6412 20.9875 15.2104L20.9875 11.9039C20.9875 10.4752 20.1165 9.61446 18.6546 9.61446L2.33292 9.61446C0.871064 9.61446 0 10.4752 0 11.9039L0 15.2104C0 16.6412 0.871064 17.5019 2.33292 17.5019ZM2.35784 16.0244C1.81187 16.0244 1.47754 15.6797 1.47754 15.1234L1.47754 11.9909C1.47754 11.4346 1.81187 11.0899 2.35784 11.0899L18.6297 11.0899C19.186 11.0899 19.5204 11.4346 19.5204 11.9909L19.5204 15.1234C19.5204 15.6797 19.186 16.0244 18.6297 16.0244ZM9.78395 19.5449C9.78395 19.9408 10.1031 20.2599 10.5093 20.2599C10.8969 20.2599 11.2139 19.9408 11.2139 19.5449L11.2139 16.4624L9.78395 16.4624ZM9.96986 22.8548C10.2727 23.2097 10.7583 23.2076 11.0591 22.8548L13.2901 20.0897C13.7172 19.5526 13.458 18.8496 12.7593 18.8496L8.25929 18.8496C7.55022 18.8496 7.27035 19.5422 7.71814 20.0897Z"/>'
            . '</svg>';
    }
}
