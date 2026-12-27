<?php

declare(strict_types=1);

namespace PdfReader\Tools;

/**
 * The parts of `composer check`: the scripts of `composer.json`, and each file of the integration tests by itself.
 */
final readonly class CheckPartList
{
    private const COMPOSER_SCRIPTS = ['check:style', 'check:analyse', 'test', 'check:file-sizes'];

    /**
     * @param list<string> $composerCommand the program that runs a Composer script, without the name of the script
     */
    public function __construct(private string $projectDirectory, private array $composerCommand) {}

    /**
     * @return list<CheckPart> the unit tests, which take longest, among the first
     *
     * @throws \RuntimeException when no integration test is found, because the check would be green without them
     */
    public function buildParts(): array
    {
        $testFiles = (new IntegrationTestFiles($this->projectDirectory))->listRelativePaths();

        if ($testFiles === []) {
            throw new \RuntimeException('No integration test was found in ' . $this->projectDirectory);
        }

        return [
            ...array_map($this->buildPartOfComposerScript(...), self::COMPOSER_SCRIPTS),
            ...array_map($this->buildPartOfIntegrationTest(...), $testFiles),
        ];
    }

    /**
     * Without the history of the test runs, which all of these parts would write at the same time.
     */
    public function buildPartOfIntegrationTest(string $testFile): CheckPart
    {
        return new CheckPart($testFile, [
            PHP_BINARY,
            'vendor/bin/phpunit',
            '--fail-on-skipped',
            '--do-not-record-test-run-history',
            '--no-progress',
            $testFile,
        ]);
    }

    private function buildPartOfComposerScript(string $script): CheckPart
    {
        return new CheckPart('composer ' . $script, [...$this->composerCommand, $script]);
    }
}
