# Step 9Gc: `composer check` runs its parts at the same time (2026-12-27)

Decided by the owner on 2026-12-26. No reading changes, no version is raised, and nothing of it is in the package (`tools/` and `tests/` are left out of it).

## Result

| | before | now |
|---|---|---|
| `composer check` | about 49 s (style 1, analysis 1, unit 13, integration 33, file sizes 0.3) | 15 to 16 s |

Four parts run at once. The integration tests decided the time, so each of their files is a part of its own. The unit suite (about 15 s) is now the longest part and bounds the whole; it was not divided.

`composer test`, `composer test:integration` and the other scripts are unchanged and run alone as before.

## How it works

- `tools/run-checks.php` starts the parts of `CheckPartList` with `ParallelCheckRunner`. A part that fails does not stop the others; the output of each stands in one piece, the failed parts are named at the end.
- `WorkerPool` of the corpus tool was not taken: it ends everything at the first failure and shortens the messages.
- **Each part has its own temporary directory** (`TMPDIR`). `PopplerPdfTextExtractorTest` compares the files `pdfreader-pdf*` there before and after, and would find those of a test beside it. The first run was green by luck; the fault was found by reading the tests for what they share. A `sys_temp_dir` in php.ini goes before `TMPDIR`, so the check refuses to run with one.
- Limits: 240 s for a part, 200 s for the program of a Composer script. The limit of Composer for the whole check is off.

## Proof

- The same tests as before: 170 integration tests over the parts, 4218 unit tests, and the new ones.
- With a failing unit test and a skipped integration test put in for the trial, both parts were named and the exit code was 1.
- Review (Fable): no false green and no flakiness (4 of 4 runs green, also with 12 busy processes beside it). Three ways of failing were weaker than before and are cured, with tests for the first two: a temporary directory that cannot be removed ended the whole run; the test that guards the list of files was itself in that list (it is a unit test now); Composer ended the whole check after 300 s without naming a part.

## Left on purpose

- The number of processes is fixed. To tell a fault from an influence of the parts on each other, `composer test:integration` runs the same tests one after the other.
- An interrupted check (Ctrl-C) leaves its temporary directories, like an interrupted corpus run. A part that runs out of time leaves the programs it started, as with Composer's own limit before.
