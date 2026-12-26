# Step 9Ga: `bin/corpus run` works with several processes (design)

Approved by the owner on 2026-12-26 (way A, the folder with one link, 120 s per document, four processes by default). Handover: `docs/session-notes/2026-12-26-part-9g-parallel-corpus-handover.md`.

## Intent

A comparison is run after every task and takes minutes, because it uses one core. It shall take about a third of the time and give the same bytes.

- **Goals:** `run` uses several processes; the snapshots and the messages stay as they are; the worker of a project needs no change.
- **Not part of it:** reusing results of an earlier run (`9Gb`), `composer check` in parallel (`9Gc`), any change of a reading, any change of `ProcessRunner` or of the repository of bs-docs.
- **It would have failed if** a snapshot depended on the number of processes, or if a failed run left processes behind.

## Measured (2026-12-26, one state, throwaway scripts)

| Store | one worker | 4 processes | 8 processes |
|---|---|---|---|
| general (65) | 77 s | 23.4 s | 17.2 s |
| bs-docs (166) | 35 s | 15.8 s | 11.5 s |

- One process per document: all files byte-equal to those of one worker, in all four stores (library and private one after the other, general and bs-docs with 4 and 8 processes), the messages of the library and private stores equal in the order of the ids (the other two print none).
- Longest documents: bl-afp-2027-2030 15.9 s, bs-budget-2027 12.5 s, every other under 10 s, also with 8 processes. So the library store cannot take less than 16 s, and both states should share the processes.
- A folder with one link: 0.3 ms to make and remove. Start of the worker: about 60 ms.

## Approaches

- **A (chosen): one process per document, the documents of both states in one queue, the longest first.** The load spreads by itself and the messages are put in the order of the ids. Price: one start per document.
- **B: fixed groups of documents per process.** Fewer starts, but a division to compute and messages to sort.
- **C: only the two states at the same time.** Smallest change, at most half the time.

## Design

- **Option:** `run --jobs N`, a whole number from 1 to 32, default 4 (8 bring little more and take every core of the developer machine). Any other value is a bad call (exit code 2).
- **`--jobs 1` is the way of today:** one worker per state gets the store itself, the states one after the other, 900 s per state. For a shared host, and for a worker of a project that needs all documents at once.
- **From 2 on:** every worker gets the same arguments as today, but as its corpus directory a temporary folder that holds links to one document (`poppler/<id>`, and `pdf/<id>.pdf` when it is there). The worker cannot tell it from a store with one document, so its protocol does not change. Nothing is copied. 120 s per document.
- **Queue:** the documents of all states, by the size of `layout.xml`, largest first.
- **Before the start** all states are resolved, so a wrong name of the second is told at once. Two names that give the same snapshot (`run HEAD HEAD`) make it once; its messages are shown for both.
- **Messages:** per state, base first, inside a state in the order of the ids. The output of a document that does not end with a line break gets one. The limit of 1 MB holds per worker.
- **Failure:** the first worker that fails, runs out of time or writes too much ends the others (`SIGKILL`); the message names its document; exit code 2. The unpacked sources and the link folders are removed in every case. "The worker did not write …" stays, after the messages.
- **Code:** a new internal class starts and watches the processes; `ProcessRunner` stays the runner of poppler and git. `CorpusRun` makes several snapshots in one call.

## Proof

- Snapshots with `--jobs 1`, with `--jobs 4` and with the code before this step are byte-equal in all four stores for two states (apart from `date` in `meta.json`), and so are the messages.
- The times before and after per store, alone on the machine, in the session note.
- The worker of bs-docs runs with `--jobs 4`: byte-equal to `--jobs 1`.
- `composer check` is green; tests first, with small workers that write, fail, hang and write too much.

## Left to the builder

The inside of the classes. The names and signatures are in the plan.
