# Step 9Ga: `bin/corpus run` works with several processes (2026-12-26)

Design: `docs/superpowers/specs/2026-12-26-part-9ga-parallel-corpus-run-design.md`. Plan: `docs/superpowers/plans/2026-12-26-part-9ga-parallel-corpus-run.md`. No reading changes, no version is raised.

## Result

`run` structures the documents of both states from one queue, the largest first, with four processes (`--jobs N`, 1 to 32). `--jobs 1` is the way of before: one worker per state on the whole store.

| Both states, 4.5.0 and HEAD | before | `--jobs 4` |
|---|---|---|
| general (65) | 164.6 s | 41.8 s |
| bs-docs (166) | 71.2 s | 24.1 s |
| library (8) | 73.1 s | 18.6 s |
| private (8) | 2.3 s | 1.2 s |
| all | 311 s | 86 s |

The times with four processes were taken alone on the machine. Those of before were taken with four single runs side by side, so they may be a little too long: one state alone took 77 s (general) and 35 s (bs-docs) with two runs side by side. `--jobs 1` takes as long as before. The library store is bounded by its longest document (bl-afp-2027-2030, about 16 s).

## Proof

- The code before the step, `--jobs 1` and `--jobs 4` give byte-equal files in all four stores (2960 files), equal `meta.json` apart from `date`, and the same printed output.
- The stores print no messages of the worker today. So a store of twelve documents without their recorded word boxes was made: ten messages, equal in all three ways.
- The worker of bs-docs, unchanged, with 2.7.1 (its own old parser) and 2.12.0 (the library): `--jobs 1` and `--jobs 4` byte-equal, no document failed.
- After the last fixes library, general and private were compared once more with `--jobs 4`: equal.
- `composer check` green: 4218 unit, 170 integration tests.

## Decisions on the way

- Two names that give the same snapshot (`run HEAD HEAD`) make it once; the messages are shown for both.
- A failing worker is named by its state and document (`HEAD: <id> exited with 1: …`), with one process by its state; before, the message named the PHP program.
- Standard input of a worker is a closed pipe and not `/dev/null`, which `open_basedir` can forbid.
- Only the workers are ended when a run fails, not programs they started; the README says so for workers of a project.

## What the reviews found

- No test had noticed if both states were structured with the source of the first; the comparison would then have said "no difference". The code was right; `testKeepsTheStatesApart` pins it now.
- `f7a282f` of bs-docs cannot be used as an old state: its own formatter is missing there, every document reads `FAILED`, also with one process. 2.7.1 works.

## Left

`9Gb` and `9Gc`: `docs/open-points.md`, "Corpus tool". An interrupted run (Ctrl-C) leaves its temporary folders, as before.
