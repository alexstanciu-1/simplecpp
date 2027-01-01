# Physical scratch intervals and joint descriptor budgets

Doc Status: planning

SG84 starts at a44e1a2f8 on codex/writable-projections, targeting PHS,
Runtime 2 and LLVM 2. Keep the 2,048-byte shared scratch limit. Ordinary
stack storage, heap-owned payloads and RuntimeHash staging are separate.

* SG84 reproduce repeated source statements and unequal fields separately.
  At 90 reads, 48 nested calls and 48 scoped copies the original planner
  charged 90, 145 and 99 places respectively. Even 128+2 buffer elements
  failed the equal 1,024-byte partition.
* SG85 release trivial word scratch only after loading the widened value.
* SG86–87 reserve whole destinations before construction and hold them
  through cleanup. Exercise rollback, simultaneous arguments and scopes.
* SG88–89 validate each frame as a sum over concrete aligned descriptor
  widths, preserve independent forwarded constraints and check the emitted
  backing against the prepared plan.
* SG90–91 compare emitted storage and executions, retained edits, negative
  controls and signatures. Keep local checks focused. Qualify supported
  defaults and long matrices on dev002, then publish the verified commit.

## SG84–86 measurements and decision owners

The programs in shared_frame_scaling.py generate separate statements.
They vary only probe's implementation and retain shared helpers. The
read case adds each indexed value to an accumulator. The other cases
finish with one indexed read. The fixture checks actual definitions,
call counts, physical input and output addresses, output and verified IR.

| Probe | Repetitions | Baseline shared element bytes or failure | Prepared places after | Emitted backing after |
|---|---|---|---:|---:|
| Reads | 2, 48, 90 | 48, 1,152, then 90 slots requiring 2,160 | 1 | 24 |
| Nested identity argument | 2, 12, 24, 48 | 184, 984, then 40 exceeds 24 per copy, then 145 slots requiring 3,480 | 3 | 104 |
| Separate named blocks | 2, 12, 48 | 232, 1,032, then 99 slots requiring 2,376 | 5 | 152 |
| Direct argument | 2, 12, 48 | 72 throughout | 3 | 72 |

Preparation used to reserve a slot for every widening, two additional
row places per successive identity and a redundant argument place for
a whole producer already delivered as fields. The new high-water counts
distinguish normalized words, whole rows and split fields. Whole-row
call delivery, local initialization and replacement share reserve_row.
A result and its input are distinct even before either has a cleanup guard.

A computed Integer takes a free 24-byte element place before evaluating
its operands. Nested construction cannot take that place. Its last use
is the load to an independent word. The non-owning slot can then return
to the pool. References, named storage, managed values and staged
transfers do not use that proof.

Whole storage uses a descriptor-specific occupied prefix. Lowering
claims a backing before construction and restores the prefix at the
cleanup region boundary. Each logical destination retains its own
initialization state, guards and failure edges. Guarded field copies
continue to use the live chain. The two sets of backing assignments
coexist in the cleanup planner. Scalar and row pools are per function.

The peak overlapping scratch in the four cases is respectively 24, 80,
88 and 48 bytes, using 40-byte rows and normalized 24-byte slots.
Separate backing classes account for the difference from the emitted
totals. The final scalar read does not overlap completed calls. At 90
reads the shared unoptimized body still has 181 ordinary i64 allocas.
At 48 scoped copies it has 50 i64 allocas and five element backings.
At two repetitions the ordinary controls had 7, 5, 5 and 5 i64 allocas
and 0, 8, 10 and 2 concrete Unit allocas respectively. These counts
do not measure the optimized native stack.

## SG87 lifetime controls

Two live identity results used three 40-byte backings. The first
construction input could be reused for the second output. Its first
result stayed distinct until combine consumed both, printing
`37|A21|B71`. The two-level nested control used 120 bytes, selection
104 and rollback 80. The throwing helper printed `3stop|32|A21`.
A later scalar argument throwing after construction printed
`Bstop|32|A21` under Valgrind in all three modes. The callee did not
run on that path. The earlier destination and source remained intact.

Additional focused probes covered 32 discarded identity results,
four scoped rounds of replacement, nested indexing, loop backedges
and a pending return through finally. Keeping 52 named rows alive
instead required 53 construction slots and one word. Preparation
rejected the 2,144-byte plan before emission. Replacement assembled
from split members now explicitly reserves the fresh whole owner.
Its previous value stays live through the last fallible acquisition.
The existing partial field guards transfer ownership on commit only.

## SG88–89 joint bounds

The baseline rejected 128+2 and 128+120 at the same per-copy cap of
1,024 even though each concrete pair fits. The first divergence was
the equal partition in record_projection, applied during supplies.
The new frame requirement contains fixed bytes and counts keyed by
physical descriptor position. Only reservations paired with physical
backings can use the joint budget. The concrete caller checks each
stride and alignment, then sums counts times the independently
eight-byte-aligned width with a 24-byte normalized floor. A repeated
slot contributes its full multiplicity. Neither independent maximum
is evidence that both maxima fit together.

| Capacities | Aligned bytes | Outcome |
|---|---:|---|
| 128+2, either order | 1,056 | 12 |
| 128+120 | 2,000 | 12 |
| 120+120 | 1,936 | 12 |
| 127+127 or 128+126 | 2,048 | 12 |
| 128+127 | 2,056 | rejected |
| 128+128 | 2,064 | rejected |
| Two retained 128 copies with two fixed places | 2,112 | rejected |

The same definition receives int and byte in either order. The
128+2 backing totals are 1,056 and 160 respectively. Forwarding
remaps each frame independently, folds closed providers, combines
repeated slots, canonicalizes the count map and deduplicates recursive
edges. A relay and its callee can each use a 1,056-byte pair. They are
separate activations. The normalized constraints participate in
incremental convention comparison. A forwarded excess still fails.

LLVM consumes each covered descriptor multiplicity at most once per
backing. Any additional occurrence pays its full independent limit.
Unused credits cannot hide fixed places. The renderer retains the
internal plan-disagreement check. The initial qualification caught
a distinction between provider demands and actual private copies in
older lexical bodies and an uncounted whole replacement destination.
Both were corrected before rerunning qualification.

The planner remains conservative for unpaired demands and multiple
operations within one statement. It does not infer a general last-use
rule for owners, change borrowing, introduce a spill path or specialize
implicitly. The separate 4,120-byte RuntimeHash provider is unchanged.

## Compiler excerpts

The word is independent before its temporary is returned.

```php
$word = $this->element_load($source, $this->element_descriptor($value->type_def()));
if ($temporary) $this->function->release_word_storage($temporary);
```

Binding checks each frame, including repeated positions.

```php
$total = $fixed;
foreach ($copies as $slot => $count) $total += $count * $widths[$slot];
```

## SG90–91 qualification

The Clang default preset on dev002 published the Runtime 2 SDK with PHP
8.5 and the existing host flags. At 24 jobs all 148 supported SDK
defaults passed in 15.66 seconds. All 51 on-demand shared and storage
suites passed in 177.37 seconds, including the 51 scaling and 37 width
programs and the previous ownership, pending and frame controls. This
scope excludes the retired backends and unrelated non-SDK tests.

All 15 supplemental checks passed after updating the ledgers. The
first run used stale inventories. Both strict dependency checks
inspected 467 units without migration sites or errors. Style passed
on 724 PHP files. Inventories report 256 static decisions, 174 routes,
1,748 live and 377 retired sites, with 35 frame sites and zero location
drift. Checksums matched between local and dev002 compiler, fixture
and policy files.

The existing 60 serialized signature controls are byte-identical to
SG83. Frame, scale and width histories matched fresh builds across
9, 7 and 7 edits, verifying 9, 10 and 10 distinct LLVM units per
history. The unchanged callers saw reordered fields, changed body
pressure, genuine overflow, other errors and repair.

Final focused Valgrind checks passed the 90-read and 48-block probes,
overlapping results, throwing rollback, mixed byte-first bindings,
forwarded by-value pairs, throwing owner construction, cancellation in
finally and split replacement. The separate throwing-later-argument
probe also passed in all three modes. Local preparation samples were
1.184 ms on SG83 and 1.206 ms here, with process peaks of 21,064,592
and 21,090,656 bytes. These are frontend samples only.

All 19 slower defaults passed in isolation. Seven pre-existing policy
and projection tests remained above three seconds. No tests moved.
Five dev002 preparation medians ranged from 0.639 to 0.651 ms, with a
21,369,768-byte process peak.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and policies | 181 | 24 | 3 |
| Tests and CMake | 378 | 27 | 4 |
| Planning and inventories | 251 | 545 | 0 |
