<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The command line of bin/corpus: the command, the words after it and the options (`--name value` or
 * `--name=value`, repeatable). Every option takes a value but the flags.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class ArgumentList
{
    /** The options that take no value. */
    private const array FLAGS = ['touched'];

    /**
     * @param list<string>                $words
     * @param array<string, list<string>> $options
     */
    private function __construct(
        public string $command,
        public array $words,
        private array $options,
    ) {}

    /**
     * @param list<string> $arguments the arguments without the name of the script
     *
     * @throws \InvalidArgumentException when an option has no value
     */
    public static function parse(array $arguments): self
    {
        $command = '';
        $words = [];
        $options = [];

        for ($index = 0; $index < count($arguments); ++$index) {
            $argument = $arguments[$index];

            if ($argument === '--') {
                // Everything after a bare "--" is a word, even when it starts with "--".
                foreach (array_slice($arguments, $index + 1) as $word) {
                    if ($command === '') {
                        $command = $word;
                    } else {
                        $words[] = $word;
                    }
                }

                break;
            }

            if (!str_starts_with($argument, '--')) {
                if ($command === '') {
                    $command = $argument;
                } else {
                    $words[] = $argument;
                }

                continue;
            }

            $name = substr($argument, 2);

            if (str_contains($name, '=')) {
                [$name, $value] = explode('=', $name, 2);
            } elseif (in_array($name, self::FLAGS, true)) {
                $value = '';
            } elseif (isset($arguments[$index + 1]) && !str_starts_with($arguments[$index + 1], '--')) {
                $value = $arguments[++$index];
            } else {
                throw new \InvalidArgumentException(sprintf('Option --%s needs a value', $name));
            }

            $options[$name][] = $value;
        }

        return new self($command, $words, $options);
    }

    /**
     * @return list<string>
     */
    public function optionNames(): array
    {
        return array_map('strval', array_keys($this->options));
    }

    /**
     * @param list<string> $allowed the names of the options (without the dashes) that the command understands
     *
     * @throws \InvalidArgumentException for the first option that is not on the list
     */
    public function assertOnlyOptions(array $allowed): void
    {
        foreach ($this->optionNames() as $name) {
            if (!in_array($name, $allowed, true)) {
                throw new \InvalidArgumentException(sprintf('Unknown option --%s', $name));
            }
        }
    }

    public function hasFlag(string $name): bool
    {
        return isset($this->options[$name]);
    }

    public function option(string $name): ?string
    {
        $values = $this->options[$name] ?? [];

        return $values === [] ? null : $values[array_key_last($values)];
    }

    /**
     * @return list<string>
     */
    public function optionValues(string $name): array
    {
        return $this->options[$name] ?? [];
    }

    /**
     * @throws \InvalidArgumentException when the value is not a whole number
     */
    public function intOption(string $name, int $default): int
    {
        $value = $this->option($name);

        if ($value === null) {
            return $default;
        }

        if (preg_match('/^\d+$/', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('Option --%s needs a whole number, not "%s"', $name, $value));
        }

        return (int) $value;
    }
}
