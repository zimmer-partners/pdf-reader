<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The bounding box of one or more drawn paths of a page SVG, in points (y grows downwards like in the SVG). The path
 * count counts the shapes of a graphic; a connector (a thin stroked line) links shapes but counts as none. The box of a
 * raster image is an image box; a joined box is an image box when all of its parts are.
 *
 * A background shape is an area that only lies under other things: a placed image or a filled path that is as good as a
 * rectangle (SvgDrawingReader decides). A joined box knows the background shapes it is made of as long as all of its
 * parts are some; one other shape among them, and it may be a drawing.
 *
 * A finished group may be joined by a connector: some of its shapes lie too far apart to belong together by themselves,
 * and only a connector that bridges the gap makes them one group. This is said of the group as a whole, so a copy or a
 * part of a box does not carry it. The mark is for the reading of the text only; the ruled grids do not ask it.
 *
 * A finished group may also be a large image with nothing but small marks (SvgDrawingReader says what both are). This too is
 * said of the group as a whole, and a group can carry both facts.
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
final readonly class DrawingBox
{
    /**
     * @param ?list<DrawingBox> $backgrounds the background shapes the box is made of; null when one of its shapes is none
     */
    public function __construct(
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
        public int $pathCount = 1,
        public bool $isStrokedOnly = false,
        public bool $isImage = false,
        public ?array $backgrounds = null,
        public bool $isJoinedByConnector = false,
        public bool $isImageWithMarksOnly = false,
    ) {}

    /**
     * The same box as one background shape.
     */
    public function asBackground(): self
    {
        $background = new self($this->left, $this->top, $this->right, $this->bottom);

        return new self($this->left, $this->top, $this->right, $this->bottom, $this->pathCount, $this->isStrokedOnly, $this->isImage, [$background]);
    }

    /**
     * The same box as a connector: it links the shapes it touches but is no shape of its own.
     */
    public function asConnector(): self
    {
        return new self($this->left, $this->top, $this->right, $this->bottom, 0, $this->isStrokedOnly, $this->isImage);
    }

    /**
     * The same box as a finished group that only a connector holds together. Asked last, like asImageWithMarksOnly(): the
     * two keep the fact of each other, every other copy drops both.
     */
    public function asJoinedByConnector(): self
    {
        return new self($this->left, $this->top, $this->right, $this->bottom, $this->pathCount, $this->isStrokedOnly, $this->isImage, $this->backgrounds, isJoinedByConnector: true, isImageWithMarksOnly: $this->isImageWithMarksOnly);
    }

    /**
     * The same box as a finished group of a large image and nothing but other images and small marks.
     */
    public function asImageWithMarksOnly(): self
    {
        return new self($this->left, $this->top, $this->right, $this->bottom, $this->pathCount, $this->isStrokedOnly, $this->isImage, $this->backgrounds, isJoinedByConnector: $this->isJoinedByConnector, isImageWithMarksOnly: true);
    }

    /**
     * Whether a finished group is read as an image: it is made of nothing but images, or is a large
     * image with small marks.
     */
    public function isReadAsAnImage(): bool
    {
        return $this->isImage || $this->isImageWithMarksOnly;
    }

    public function width(): float
    {
        return $this->right - $this->left;
    }

    public function height(): float
    {
        return $this->bottom - $this->top;
    }

    public function widenedBy(float $margin): self
    {
        return new self($this->left - $margin, $this->top - $margin, $this->right + $margin, $this->bottom + $margin, $this->pathCount, $this->isStrokedOnly, $this->isImage);
    }

    /**
     * The part of the box that lies on the page; null when nothing of it does.
     */
    public function clippedTo(float $pageWidth, float $pageHeight): ?self
    {
        return $this->intersectedWith(new self(0.0, 0.0, $pageWidth, $pageHeight));
    }

    /**
     * The part of the box that lies inside the other box (a clip region); null when they do not overlap. What is left of
     * a background shape is one too. Meant for a single shape: a joined box would lose the list of its background shapes
     * and become one background as large as the group.
     */
    public function intersectedWith(self $other): ?self
    {
        $left = max($this->left, $other->left);
        $top = max($this->top, $other->top);
        $right = min($this->right, $other->right);
        $bottom = min($this->bottom, $other->bottom);

        if ($right <= $left || $bottom <= $top) {
            return null;
        }

        $visiblePart = new self($left, $top, $right, $bottom, $this->pathCount, $this->isStrokedOnly, $this->isImage);

        return $this->backgrounds === null ? $visiblePart : $visiblePart->asBackground();
    }

    /**
     * Whether the boxes overlap or lie at most the given distance apart, horizontally and vertically.
     */
    public function isNear(self $other, float $distance): bool
    {
        return $this->left - $distance <= $other->right && $other->left - $distance <= $this->right
            && $this->top - $distance <= $other->bottom && $other->top - $distance <= $this->bottom;
    }

    public function joinedWith(self $other): self
    {
        return new self(
            min($this->left, $other->left),
            min($this->top, $other->top),
            max($this->right, $other->right),
            max($this->bottom, $other->bottom),
            $this->pathCount + $other->pathCount,
            false,
            $this->isImage && $other->isImage,
            $this->backgrounds === null || $other->backgrounds === null ? null : [...$this->backgrounds, ...$other->backgrounds],
        );
    }
}
