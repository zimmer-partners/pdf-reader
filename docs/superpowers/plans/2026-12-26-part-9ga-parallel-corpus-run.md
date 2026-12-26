# Step 9Ga: Parallel Corpus Run Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `bin/corpus run` structures the documents of both states with several processes and writes the same bytes as with one.

**Architecture:** `WorkerPool` runs a list of `WorkerCall`s, a given number at a time, and returns their outputs. `CorpusRun` turns states and documents into calls: one per state on the store itself (one process), or one per state and document on a folder with links to that document (several). `CorpusCommand` gets the option `--jobs`.

**Tech Stack:** PHP ^8.4 (`proc_open`, `stream_select`), PHPUnit, git. No new dependency, no poppler call.

**Spec:** `docs/superpowers/specs/2026-12-26-part-9ga-parallel-corpus-run-design.md`

## Global Constraints

- Branch `feature/parallel-corpus-run` (git flow). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4). New classes are `final` and carry the `@internal` line of their neighbours in `src/Corpus`.
- Units of work are `9Ga.alpha` to `9Ga.delta`; their points are plain numbers, always named with their task.
- Test first; every guard has a test that fails without it (take it out once, say so in the report).
- `--jobs`: whole number 1 to 32, default 4. Time limits: 120 s per document, 900 s per state with one process. Output: at most 1,000,000 bytes per worker. Memory limit of a worker: 1G, as today.
- `src/Poppler/ProcessRunner.php`, `bin/corpus-structure` and `../bs-docs` are not changed. The arguments of the worker do not change. `tests/Unit/PublicApiTest.php` stays green without an edit. No version constant is raised: no reading changes.
- The parts of `composer check` (`check:style`, `check:analyse`, `test`, `test:integration`, `check:file-sizes`) may run at the same time in one call; all are run and green at the end of every task.
- Implementation by Opus subagents (`medium`; `high` for `9Ga.alpha`), review by Fable (`high`), no forks. `9Ga.delta` belongs to the main session.

## Review Focus

1. A worker that closes its output and goes on, or never ends: its time limit still ends it. (`9Ga.alpha`, point 1)
2. Workers that write more than a pipe holds on both streams at once: no deadlock, nothing lost, outputs not mixed. (`9Ga.alpha`, point 1)
3. A failed run leaves no process, no unpacked source and no link folder; the recordings behind the links are untouched. (`9Ga.alpha`, point 1; `9Ga.beta`, point 1)
4. A store given as a relative path (`--store ../bs-docs/var/corpus`): the links still lead to the documents. (`9Ga.beta`, point 1)
5. Two states with one snapshot name do not write into one folder at the same time. (`9Ga.beta`, point 1)

## File Structure

- Create `src/Corpus/WorkerCall.php` (what to start), `src/Corpus/WorkerPool.php` (starts, reads, ends), `src/Corpus/TemporaryDirectory.php` (makes and removes a folder of the tool; the code comes out of `SourceTree`), `src/Corpus/DocumentLinks.php` (the store with one document).
- Modify `src/Corpus/SourceTree.php`, `src/Corpus/CorpusRun.php`, `src/Corpus/CorpusCommand.php`, `README.md`.
- Tests: `tests/Integration/Corpus/WorkerPoolTest.php`, `DocumentLinksTest.php`, `CorpusRunParallelTest.php`, `CorpusCommandRunTest.php`; `tests/Unit/Corpus/CorpusCommandTest.php`.

---

### Task 9Ga.alpha: the pool of workers

**Interfaces, produces:**

```php
final readonly class WorkerCall
{
    /** @param list<string> $command program and arguments, no shell */
    public function __construct(public string $label, public array $command, public int $timeoutSeconds, public int $maxOutputBytes) {}
}

final class WorkerPool
{
    public function __construct(private readonly int $maxProcesses) {} // \InvalidArgumentException below 1

    /**
     * @param list<WorkerCall> $calls started in this order
     * @return list<string> the standard output of each call, in the order of the calls
     * @throws \RuntimeException for the first call that fails; every other process has ended by then
     */
    public function run(array $calls): array {}
}
```

- [ ] **1. Write the failing tests** in `WorkerPoolTest` with small PHP scripts in a temporary folder:
  - `testReturnsTheOutputsInTheOrderOfTheCalls`: the first call sleeps 0.3 s, the second does not; outputs `['slow', 'fast']`.
  - `testRunsNoMoreProcessesThanAllowedAndAsManyAsAllowed`: 6 calls, pool of 3; every script writes its start and end time to a file; the largest overlap is exactly 3.
  - `testReadsMoreThanAPipeHoldsOnBothStreams`: two calls of 300,000 bytes on each stream; both outputs whole and not mixed.
  - `testNamesTheCallThatFailsAndEndsTheOthers`: one call writes `broken` to the error output and exits 3, the other writes its process id to a file and sleeps 30 s; the exception holds the label, `exited with 3` and `broken`; `run()` returns within 5 s and `posix_kill($pid, 0)` is false.
  - `testEndsACallThatRunsOutOfTime`: limit 1 s, script sleeps 30 s; the message holds the label and `timed out after 1 seconds`.
  - `testEndsACallThatClosesItsOutputAndGoesOn`: as before after `fclose(STDOUT); fclose(STDERR);`.
  - `testEndsACallThatWritesTooMuch`: limit 1000 bytes; the message holds the label and `wrote more than 1000 bytes`.
  - `testNoCallsGiveNoOutputs` and `testRefusesAPoolWithoutProcesses`.
- [ ] **2. Run** `vendor/bin/phpunit tests/Integration/Corpus/WorkerPoolTest.php`: they fail, the classes are missing.
- [ ] **3. Implement both classes.** Non-blocking pipes and one `stream_select` over all running workers; standard input is `/dev/null`; a call's time runs from its own start. The error text in a message is cut at 2000 bytes, as in `ProcessRunner`. Whatever ends `run()`, no process is left (`finally`).
- [ ] **4. Run the test and `composer check`:** green.
- [ ] **5. Commit** `Feat: run several workers of the corpus tool at once`.

### Task 9Ga.beta: several snapshots from one queue

**Interfaces, consumes:** `WorkerCall`, `WorkerPool`. **Produces:**

```php
final class TemporaryDirectory // prefix and guard of SourceTree, which uses it from now on
{
    public static function create(): string {}
    public static function remove(string $directory): void {} // never follows a link; \LogicException for a foreign folder
}

final class DocumentLinks
{
    public function __construct(private readonly CorpusStore $store) {}
    /** @return string the root of a store that holds only this document, made of links */
    public function rootFor(string $id): string {}
    public function remove(): void {}
}

// CorpusRun: a last constructor parameter `private readonly int $maxProcesses = 1`; ProcessRunner is no longer needed there
/**
 * @param list<string> $refs
 * @param (\Closure(string $ref, string $messages): void)|null $showMessages
 * @return list<string> the names of the snapshots, one per ref
 */
public function snapshots(array $refs, ?\Closure $showMessages = null): array
// snapshot(string $ref, ?\Closure $showMessages = null): string stays and calls snapshots()
```

- [ ] **1. Write the failing tests.**
  - `DocumentLinksTest`: `testShowsAStoreWithOneDocument` (`(new CorpusStore($root))->recordedIds()` is `['b']` in a store of `a`, `b`; the layout, a drawing and `pdf/b.pdf` can be read), `testWorksForAStoreWithARelativePath`, `testRemovesTheLinksAndLeavesTheRecordings`.
  - `CorpusRunParallelTest` with a fake store of documents `a`, `b2`, `b10` and small workers, `maxProcesses` 3 unless named:
    - `testWritesTheSameFilesAsOneProcess`: a worker that writes every id of `(glob($argv[2] . '/poppler/*/layout.xml'))`; all files of the snapshot except `date` in `meta.json` equal those with `maxProcesses` 1.
    - `testGivesEveryWorkerOneDocumentAndOneProcessTheStore`: the worker appends the ids it sees to a log; three lines of one id against one line of three; with one process `$argv[2]` is the root of the store.
    - `testShowsTheMessagesPerStateInTheOrderOfTheIds`: the worker prints `<id>: seen` without a line break; messages `[['HEAD', "a: seen\nb2: seen\nb10: seen\n"]]`, also when `a` is the slowest.
    - `testStartsTheLargestDocumentFirst`: `maxProcesses` 2, the start order in a log begins with the document with the largest `layout.xml`.
    - `testRefusesAWrongSecondStateBeforeAnyWorkerStarts`: `snapshots(['HEAD', 'no-such-state'])` throws `\InvalidArgumentException`, no log.
    - `testMakesASnapshotOfTwoEqualStatesOnce`: `['HEAD', 'HEAD']` gives two equal names, each document is logged once, the messages come twice.
    - `testAFailingWorkerLeavesNothingBehind`: the worker fails for `b2`; the message holds `b2`, no new folder with the prefix of the tool is in the temporary folder, all recordings are still there.
    - `testNamesTheDocumentThatWasNotWrittenAfterTheMessages`.
- [ ] **2. Run them:** they fail.
- [ ] **3. Implement.** The states are worked on in groups: one after the other with one process, all together with several. Per group: empty the snapshot folders, unpack the sources, run the pool, then per state messages, missing documents, summary; `finally` removes sources and links. Constants: `STATE_TIMEOUT_SECONDS = 900`, `DOCUMENT_TIMEOUT_SECONDS = 120`. The label of a call is `<ref>: <id>` or `<ref>`. Failing `symlink()`: `\RuntimeException` that names `--jobs 1` as the way out.
- [ ] **4. Run the tests of `tests/Integration/Corpus` and `composer check`:** green; the older tests of `CorpusRun` change only where they pass the `ProcessRunner`.
- [ ] **5. Commit** in two: `Refactor: move the temporary folder of the corpus tool into a class`, `Feat: structure the documents of a corpus run in parallel`.

### Task 9Ga.gamma: the option `--jobs`

**Interfaces, consumes:** `CorpusRun::snapshots()` and `$maxProcesses`.

- [ ] **1. Write the failing tests.** `CorpusCommandTest`: `--jobs` with `0`, `33`, `-1`, `two` gives exit code 2 and `Option --jobs needs a whole number from 1 to 32`; `diff A B --jobs 2` gives `Unknown option --jobs`. `CorpusCommandRunTest`: the three tests of today stay green with the default; `testRunsWithOneProcess` runs `HEAD HEAD --jobs 1` with a worker that logs `$argv[2]`: it is the store, logged once.
- [ ] **2. Run them:** they fail.
- [ ] **3. Implement** in `compareStates()` with `DEFAULT_JOBS = 4`, `MAX_JOBS = 32`; the option in `OWN_OPTIONS['run']`, in `usage()` and in the class comment.
- [ ] **4. README:** the option in the list of calls; at `run` what it does, the default, when to take `--jobs 1`; at "Limit." that a worker may be started once per document on a store that holds only this document, 120 s and 1 MB each; a line at the upgrade notes from 4.5.0.
- [ ] **5. Run `composer check`:** green. **Commit** `Feat: add the option --jobs to the corpus run`.

### Task 9Ga.delta: proof and record (main session)

- [ ] **1. Compare the bytes** in all four stores for `4.5.0` and `HEAD`: `--jobs 1`, `--jobs 4`, and the code of `develop` before the branch; snapshots by `diff -r` without `date`, and the printed messages.
- [ ] **2. Run the worker of bs-docs** (`--worker ../bs-docs/bin/corpus-structure.php --project ../bs-docs`) with `--jobs 1` and `--jobs 4`: byte-equal.
- [ ] **3. Take the times** per store with 1 and 4 processes, nothing beside them.
- [ ] **4. Review of the branch** by Fable, fixes, `git flow feature finish`.
- [ ] **5. Record:** session note, `CLAUDE.md` "State", `docs/open-points.md` (`9G` closed, `9Gb` and `9Gc` stay), the roadmap, the handover of the release (`--jobs 1` on the host).
