<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The command line of bin/corpus: the command, the words after it and the options (`--name value` or
 * `--name=value`, repeatable). Every option takes a value.
 */
final readonly class ArgumentList
{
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
            } elseif (isset($arguments[$index + 1])) {
                $value = $arguments[++$index];
            } else {
                throw new \InvalidArgumentException(sprintf('Option --%s needs a value', $name));
            }

            $options[$name][] = $value;
        }

        return new self($command, $words, $options);
    }

    public function option(string $name): ?string
    {
        $values = $this->options[$name] ?? [];

        return $values === [] ? null : $values[array_key_last($values)];
    }

    public function stringOption(string $name, ?string $default = null): ?string
    {
        return $this->option($name) ?? $default;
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
