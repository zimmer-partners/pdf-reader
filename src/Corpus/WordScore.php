<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The word measure of one document of a snapshot, as `<id>.words.json` holds it (see WordsJsonFormatter): what became of
 * the words of pdftotext, the steps that lost them, the pages and the suspicious forms. A document without text and one
 * whose measure failed (path `failed`, with its error) have no numbers: they are named, never summed.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class WordScore
{
    private const PERCENT = 100;
    private const NUMBERS = ['words', 'found', 'joined', 'split', 'lost', 'onPurpose', 'surplus'];

    /**
     * The constructor takes the numbers as they are, unchecked; `fromJson` (and `failed`) is the interface, which reads
     * and checks a words file.
     *
     * @param list<array{name: string, lost: int, surplus: int}>                                    $steps           every state against the one before it
     * @param array<int, int>                                                                       $lostCountByPage page => lost words (not on purpose), every page with a loss
     * @param array<int, array<array-key, int>>                                                     $lostByPage      page => word => count, the listed pages and words only (a word of digits is an int key: cast it with (string))
     * @param array<string, array{count: int, places: list<array{page: int, text: string}>}>        $forms           by the name of the form
     */
    public function __construct(
        public string $id,
        public string $path,
        public bool $stagesTraced,
        public int $words,
        public int $found,
        public int $joined,
        public int $split,
        public int $lost,
        public int $onPurpose,
        public int $surplus,
        public array $steps,
        public array $lostCountByPage,
        public array $lostByPage,
        public array $forms,
        public ?string $error = null,
    ) {}

    /** A document whose measure failed with the given error ("RuntimeException: ..."): it has no numbers. */
    public static function failed(string $id, string $error): self
    {
        return new self($id, WordsJsonFormatter::PATH_FAILED, false, 0, 0, 0, 0, 0, 0, 0, [], [], [], [], $error);
    }

    /**
     * @return self|null null when the text is no word measure (broken JSON, a missing or wrongly typed field)
     */
    public static function fromJson(string $id, string $json): ?self
    {
        $data = json_decode($json, true);

        if (!is_array($data) || !is_string($data['path'] ?? null)) {
            return null;
        }

        if ($data['path'] === WordsJsonFormatter::PATH_FAILED) {
            return is_string($data['error'] ?? null) ? self::failed($id, $data['error']) : null;
        }

        if (!is_bool($data['stagesTraced'] ?? null)) {
            return null;
        }

        $numbers = self::readNumbers($data);
        $steps = self::readSteps($data['steps'] ?? null);
        $lostCountByPage = self::readCountsByPage($data['lostCountByPage'] ?? null);
        $lostByPage = self::readWordsByPage($data['lostByPage'] ?? null);
        $forms = self::readForms($data['forms'] ?? null);

        if ($numbers === null || $steps === null || $lostCountByPage === null || $lostByPage === null || $forms === null) {
            return null;
        }

        return new self(
            $id,
            $data['path'],
            $data['stagesTraced'],
            $numbers['words'],
            $numbers['found'],
            $numbers['joined'],
            $numbers['split'],
            $numbers['lost'],
            $numbers['onPurpose'],
            $numbers['surplus'],
            $steps,
            $lostCountByPage,
            $lostByPage,
            $forms,
        );
    }

    /** Whether the document has numbers to show and to sum: not when it has no text or its measure failed. */
    public function hasNumbers(): bool
    {
        return $this->path !== WordsJsonFormatter::PATH_NO_TEXT && $this->path !== WordsJsonFormatter::PATH_FAILED;
    }

    /** The lost words (not on purpose) in percent of the words of pdftotext; 0.0 for a document without words. */
    public function lostShare(): float
    {
        return $this->words === 0 ? 0.0 : self::PERCENT * $this->lost / $this->words;
    }

    /**
     * The step that lost the most words, leaving out the stages that remove words on purpose; the first of equals.
     *
     * @return string|null null when no other step lost a word, or when the document lost no word in the end (a step can
     *                     lose a word that a later step brings back)
     */
    public function worstStep(): ?string
    {
        if ($this->lost === 0) {
            return null;
        }

        $worst = null;
        $mostLost = 0;

        foreach ($this->steps as $step) {
            if ($step['lost'] > $mostLost && !in_array($step['name'], WordsJsonFormatter::STAGES_THAT_REMOVE_ON_PURPOSE, true)) {
                $worst = $step['name'];
                $mostLost = $step['lost'];
            }
        }

        return $worst;
    }

    public function formCount(string $name): int
    {
        return $this->forms[$name]['count'] ?? 0;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array{words: int, found: int, joined: int, split: int, lost: int, onPurpose: int, surplus: int}|null
     */
    private static function readNumbers(array $data): ?array
    {
        $numbers = [];

        foreach (self::NUMBERS as $name) {
            if (!is_int($data[$name] ?? null)) {
                return null;
            }

            $numbers[$name] = $data[$name];
        }

        /** @var array{words: int, found: int, joined: int, split: int, lost: int, onPurpose: int, surplus: int} $numbers */
        return $numbers;
    }

    /**
     * @return list<array{name: string, lost: int, surplus: int}>|null
     */
    private static function readSteps(mixed $steps): ?array
    {
        if (!is_array($steps) || !array_is_list($steps)) {
            return null;
        }

        $read = [];

        foreach ($steps as $step) {
            if (!is_array($step) || !is_string($step['name'] ?? null) || !is_int($step['lost'] ?? null) || !is_int($step['surplus'] ?? null)) {
                return null;
            }

            $read[] = ['name' => $step['name'], 'lost' => $step['lost'], 'surplus' => $step['surplus']];
        }

        return $read;
    }

    /**
     * @return array<int, int>|null
     */
    private static function readCountsByPage(mixed $counts): ?array
    {
        if (!is_array($counts)) {
            return null;
        }

        $read = [];

        foreach ($counts as $page => $count) {
            if (!is_int($count)) {
                return null;
            }

            $read[(int) $page] = $count;
        }

        return $read;
    }

    /**
     * @return array<int, array<array-key, int>>|null
     */
    private static function readWordsByPage(mixed $pages): ?array
    {
        if (!is_array($pages)) {
            return null;
        }

        $read = [];

        foreach ($pages as $page => $words) {
            if (!is_array($words) || array_filter($words, is_int(...)) !== $words) {
                return null;
            }

            $read[(int) $page] = $words;
        }

        return $read;
    }

    /**
     * @return array<string, array{count: int, places: list<array{page: int, text: string}>}>|null
     */
    private static function readForms(mixed $forms): ?array
    {
        if (!is_array($forms)) {
            return null;
        }

        $read = [];

        foreach ($forms as $name => $form) {
            $places = is_array($form) && is_int($form['count'] ?? null) ? self::readPlaces($form['places'] ?? null) : null;

            if ($places === null) {
                return null;
            }

            $read[(string) $name] = ['count' => $form['count'], 'places' => $places];
        }

        return $read;
    }

    /**
     * @return list<array{page: int, text: string}>|null
     */
    private static function readPlaces(mixed $places): ?array
    {
        if (!is_array($places) || !array_is_list($places)) {
            return null;
        }

        $read = [];

        foreach ($places as $place) {
            if (!is_array($place) || !is_int($place['page'] ?? null) || !is_string($place['text'] ?? null)) {
                return null;
            }

            $read[] = ['page' => $place['page'], 'text' => $place['text']];
        }

        return $read;
    }
}
