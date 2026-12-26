# Handover: step 9G, the corpus tool runs its work in parallel (2026-12-26)

> Done on 2026-12-26 as step `9Ga`: `2026-12-26-part-9ga-parallel-corpus-run.md`. What it left out stands as `9Gb` and `9Gc` in `docs/open-points.md`, "Corpus tool".

Wish of the owner (2026-12-26): `bin/corpus run` shall use several processes, so that a comparison takes less time. It comes before the comparisons and the release of 4.6.0; the session recommended the same. No design and no code exist yet.

## Why before the release

- The tool does not touch the reading of a PDF, so it cannot change a result of the library; and its proof is simple (below).
- The release needs the four comparisons against 4.5.0 and the one on the host, and after it `9F` and part 21 compare after every task.
- **Limit:** if the design shows that it is more than one small step, the release goes first and the owner is told.

## What was seen in the code (nothing measured with care yet)

- `CorpusCommand::run…` makes the two snapshots one after the other (`CorpusRun::snapshot()` for the base, then for the head), and each is one worker process that goes through all documents in the order of their ids (`bin/corpus-structure`, `foreach ($store->recordedIds() …)`). So one run uses one core; the developer machine has 8 cores and 16 GB.
- Rough times of one state, from the times of the snapshot files of a run beside three others: general (65 documents) about 75 s, no document over 6 s; bs-docs (166) about 32 s, none over 2 s; library (8) 18 s plus bl-afp-2027-2030, whose time does not show there (it is the first document), with bs-budget-2027 alone 13 s; private about 1 s. The longest document bounds the library store, whatever the number of processes.
- `ProcessRunner::run()` waits for its program; nothing in the library runs several at once today. It is also the runner of the poppler calls: do not change its behaviour for them.

## Two levers

1. The two states at the same time: at most half the time, small change.
2. The documents of a state shared out over several workers: the larger gain for general and bs-docs.

## To settle in the design

- **The call of the worker is a contract with the projects.** `--worker FILE` gets three arguments (source root, corpus directory, output directory); `bin/corpus-structure.php` of bs-docs refuses any other number and hands the same three to the worker of the library. A part of the documents must reach the worker without breaking it (an optional argument only the own worker gets; or a folder with links to a part of the recordings as the corpus directory, which every worker understands).
- **How many processes:** an option (`--jobs N`) with a default that leaves the machine usable. A worker may take 1 GB (`WORKER_MEMORY_LIMIT`). The host of bs-docs is shared: few processes there, and one must stay possible.
- **What must stay as it is:** the messages of the worker per state and in a fixed order, the exit codes, the time limit (`WORKER_TIMEOUT_SECONDS`), "The worker did not write …", the snapshot folder emptied once before the workers start, the unpacked source removed only when all have ended, also after an error; one failing worker stops the others.
- Long documents first, so that none starts last; by the size of the recorded `layout.xml`.
- Not part of the step unless the owner wants it: keeping the snapshot of an unchanged base instead of making it again (the worker, the word measure and the recordings can change without the commit), and `composer check` in parallel parts.
- The tool is shipped with the package and `CorpusCommand` is public: the option is additive, and the README names it.

## Proof

- Snapshots made with one process and with several are byte-equal in all four stores, for two states (`diff -r`, apart from `date` in `meta.json`).
- The times before and after per store, measured alone on the machine, in the session note.
- The wrapper of bs-docs (`bin/corpus.php` with its own worker) still runs; its repository is not changed from here.
- `composer check` green; tests first, with a small worker of the tests that writes, fails or hangs.

## After it

`docs/session-notes/2026-12-25-release-4.6.0-handover.md`, "State after step `9E`": points 4 and 5, then the release.
