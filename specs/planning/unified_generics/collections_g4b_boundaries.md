# G4B carrier and execution boundary observations

Doc Status: planning

At `500272750` the [probe](../../../compiler/tests/compiler_capabilities/standard_collections/boundaries.php)
ran on dev002 with each of the C++ and LLVM provider publications. Both
produced identical observations. It runs each PHS program twice through
preparation, lowering and both source emitters. It records the first failure.
These are emission probes. They do not prove successful native compilation or
execution. Re-run from the checkout root with a pinned SDK and fresh output.

```sh
php compiler/tests/compiler_capabilities/standard_collections/boundaries.php SDK OUT
```

| Group | Probes | Both emit | Ordinary emits, SDK preparation fails | Ordinary emits, SDK lowering fails | Neither emits both |
| --- | ---: | ---: | ---: | ---: | ---: |
| Variadic pack (P) | 9 | 0 | 7 | 0 | 2 |
| Nullable reference (R) | 5 | 1 | 4 | 0 | 0 |
| Generator (G) | 11 | 1 | 3 | 3 | 4 |
| Async (A) | 16 | 5 | 9 | 0 | 2 |
| Joined worker (W) | 6 | 0 | 5 | 0 | 1 |
| Total | 47 | 7 | 28 | 3 | 9 |

## Follow-up boundaries

- **P**. Pack formation currently compares a written vector against the
  native factory. The installed vector is an applied record. Reuse prepared
  collection initialization for the supplied tail and ordinary snapshot
  delivery for exact unpack. Preserve original operand ownership, evaluation
  order, empty tails, preceding defaults and read-only pack rules. Keep
  mismatched unpack rejected. The ordinary string pack already fails lowering.
- **R**. A nullable standard vector or map now uses aggregate storage. The
  nullable record restriction on parameters excludes both read-only and
  writable aliases in the SDK. Ordinary nullable collections admit the four
  reference examples. Confirm how to preserve those permissions without
  widening arbitrary nullable records. The by-value control succeeds.
- **G**. The ordinary generator captures a collection by value. The SDK
  selects a record frame, whose snapshot creation accepts scalar-only
  layouts. Direct indexing also uses a native-only word path. Collection
  traversal in generators and async bodies fails the synchronous provider
  gate. Check snapshot ownership and guarded execution of ordinary provider
  calls before considering any additional frame representation.
- **A**. Local vector and hash storage across await, an awaited vector
  literal and an awaited compound update emit. Parameters and results hit
  recursive storage qualification. Distinguish the existing LLVM task
  result failure for vector of integers and the earlier lowering failure
  for vector of strings from newly missing routes.
- **W**. Both named and inline grants require a read or write segment
  contract. The SDK needs equivalent stable backing identity and coordinates,
  live ordered key/value grants, overlap validation, and an applied result
  vector for the batch. Keep isolated-element validation. A string element
  segment rejects in both profiles. See [the joined worker contract](../../compiler_entry_v0_2.md#hash-segments).

The separate grouped [carrier fixture](../../../compiler/tests/compiler_capabilities/standard_collections/carriers.phs)
ran on dev002 for all four provider and consumer combinations, including
ASan and UBSan. Five additional checks with paired C++ and LLVM builds,
both ordinary and sanitized, produced `carrier_no_value` for absent count,
absent map read, resetting either collection during traversal, and failed
result extraction.

## Owned generator capture follow-up

Replaying the same 47 probes against both dev002 publications after the
snapshot change gave identical observations. The generator group now has
four cases where both emit, two where only the SDK emits (map index and
list count), three where only the ordinary compiler emits (traversal),
and two where neither emits. The other four groups are unchanged.

The existing single-owner cursor slot holds an independent by-value
snapshot. Ordinary record initialization handles the source and ordinary
synchronous expression lowering reads the held record during resume.
The [capture fixture](../../../compiler/tests/compiler_capabilities/standard_collections/capture.phs)
passed on dev002 with all four C++ and LLVM provider/consumer pairings,
both normally and with ASan and UBSan. It checks caller mutation after
capture, explicit move, direct literals, managed yields, exhaustion,
abandonment and an exception after suspension.

The synchronous traversal restriction remains. The change does not add
collection slots to generator locals or packed multi-argument frames.

## Suspended locals and task delivery

The same differential suite on dev002 produced identical observations
with the C++ and LLVM SDKs. The SDK now emits G-local using the private
record snapshot and the existing owned frame slots. Four generator cases
emit in both profiles and three in the SDK alone. The SDK rejects all
four generator traversal probes during preparation. Three of those emit
in the ordinary profile. The ordinary compiler also rejects the string
vector traversal during lowering.

All 16 ordinary async probes now emit, including integer and string vector
results. The SDK emits five, with the other eleven rejected at preparation
by its current parameter, result and synchronous traversal rules. No new
worker, traversal or signature permissions were added.

- The [capture fixture](../../../compiler/tests/compiler_capabilities/standard_collections/capture.phs)
  exercises independent local and captured values, replacement, indexed
  updates and cleanup. Two observable finalizers read live managed locals,
  first during abandonment and then during failure after suspension.
- The [frame fixture](../../../compiler/tests/compiler_capabilities/standard_collections/frames.phs)
  exercises suspended initialization, compound writes, caught failures and
  partial initialization. Both fixtures ran with the four SDK provider and
  consumer combinations in ordinary and ASan/UBSan builds.
- On the production paths the grouped async delivery and generator
  finalizer checks passed on C++ and LLVM. Focused native task delivery
  also passed with sanitizers. Native collection task results use the
  existing delivery slot, including protected return through finalizers.

The next decision for provider traversal is how to carry prepared size,
position, key and item operations across a suspension. The ordinary
provider calls already exist, but opening the synchronous-only gate needs
agreement on applicable sources and lifetimes. Multiple simultaneous
collection parameters are a separate question from independently owned
generator locals.

## Synchronous collection follow-up

Standard vectors and hashes use authored records as storage. Their source
operations remain subject to the [standard binding](../../authored_libraries.md#standard-collection-operations),
[vector](../../vector_slice.md) and [hash](../../hash_slice.md) contracts.
Both families exclude implicit truth tests. Prior to the preparation guard,
both SDK backends evaluated an empty vector and hash as true, treating
them like ordinary inline records. The regression checks cover negation,
branching, logical operands, nullable payloads and all three published
result protocols for string vectors. Count and emptiness remain separate
from condition admission.

### Position indexes

Both of these expressions reproduce the provider gap with
`$ids vector<int> = [3,5];` in a synchronous local scope.

```php
$hashed = index_positions($ids, index_strategy::hash);
echo $hashed->find(3) ?? -1;
```

```php
$direct = index_positions($ids, index_strategy::direct);
echo $direct->find(3) ?? -1;
```

Ordinary C++ emission accepts both. LLVM explicitly rejects
`lowered_position_index` and `lowered_position_lookup`. SDK preparation
stops earlier because the applied vector does not implement
`position_index_source`. The current C++ recipe requires the native vector
cursor or typed contiguous data and the SDK does not publish that header.

Reuse the integer key allowlist, source stability check in
`position_index_type::verify_scope`, and the existing lowered index and
lookup operations. A provider must prove a stable, aligned, contiguous
view of live keys for the retained hash strategy. The direct strategy needs
the input only through construction. Both require a scoped index lifetime
in LLVM and SDK linkage. Keep duplicate-ID failures, direct budgets,
position zero and the independent nullable result. Exercise the existing
[production checks](../../../compiler/tests/position_index.py) for all
published widths and both strategies when that support is available.
No index admission or ABI changes were made here.

## Integration follow-up on dev002

The tables above describe earlier checkpoints. The position-index boundary
now passes the ordinary PHP and C++ source fixtures on both backends and on
all four installed combinations. The retained strategy uses a checked,
scoped view with the original stability rule. Both consumers cover duplicate
keys, insufficient direct budgets, position zero and rollback. See
[positions.py](../../../compiler/tests/compiler_capabilities/standard_collections/positions.py).

The nine P cases now agree on both providers and both emitters. All eight
valid cases emit and the wrong unpack element is rejected during preparation.
Pack admission requires the existing published vector contract. A written
tail uses the ordinary collection initializer with its already checked
conversions. Unpack takes an independent snapshot. No new caller syntax or
lifetime permissions are required. The same preparation pass now settles
late-bound static methods and generic dependencies together, so requests
from static bodies reach lowering with complete plans.

[packs.py](../../../compiler/tests/compiler_capabilities/standard_collections/packs.py)
checks direct, captured, named, read-only, indirect, virtual and implicit
constructor calls, empty tails, aliases, source order and recovery. The direct
fixture runs on both production backends. All four SDK pairs passed the two
grouped programs with ASan and UBSan, including clean equivalence after a
multifile edit and recovery after invalid unpack. The eight focused CTests
passed. Isolated reruns took 2.41 s for interface static methods and 4.30 s
for the existing native clean test. No test was moved out of the default set.

## Suspended values on the installed provider

The 47-case replay with both providers built on dev002 now gives the same
SDK stage outcomes on C++ and LLVM. All 16 async and 11 generator probes
emit. The production probes still fail lowering four generator cases
(hash indexing, local vector storage, vector count and vector of strings).
The nine pack probes still agree. Four nullable references and five valid
worker grants still differ at this checkpoint.

* [Suspended traversal](../../../compiler/tests/compiler_capabilities/standard_collections/suspended_iteration.phs)
  uses the prepared size, key and item calls, with fresh owned slots for
  values crossing suspension. It covers nested traversal, shrinking, growth,
  exceptions, continue, break, early abandonment and snapshots. No writable
  suspended traversal or borrowed read optimization is introduced.
* [Task delivery](../../../compiler/tests/compiler_capabilities/standard_collections/task_snapshots.phs)
  preserves argument order across later mutations, failure, delivery through
  nullable and result carriers and independent list and map copies. It uses
  the existing owned record snapshot and caller result slot. The exact
  publication must offer a task and the compact fields must have eligible
  elements. Async references, ordinary nullable record parameters and raw
  buffer parameters remain denied.
* Both grouped programs passed all four SDK producer and client combinations
  with ASan and UBSan. Of 26 focused CTests, only the previously failing
  generator parity baseline check failed. The worker and reference rows are
  separate from these results.

Automatic approval review declined an earlier change to the production
boolean and floating vector parameter guard. Both have published async
contracts, but their native wrapper lowering still rejects a parameter.
The SDK independently stores an owned inline record snapshot and exercises
both kinds. No native guard was relaxed.

## Integrated worker and generator replay

The expanded dev002 build at `8e7b4dc9f` plus the joined worker changes
emitted 41/47 cases in both profiles. The two installed publications agreed
byte for byte. Wrong pack element and a non-isolated string segment fail
during preparation on both sides. Four R reference cases remained open then.
The later standard collection binding covers those four cases. The final
47-probe comparison agrees across profiles, with 45 emitted and the two
expected rejections. Ordinary record permissions remain unchanged.
The 11 G cases now emit on each profile, including a generator-local list,
return after suspension and use of the captured collection from an ordinary
expression. Generator-owned snapshots can allocate additional storage.

The installed provider reuses the ordinary segment scheduler, batch
admission, overlap checks and failure order. Grant storage retains the
owner address until argument evaluation finishes. The checked map projection
uses dense key and value columns and a single join-scoped live mask per
backing. The provider publishes the result list after all jobs complete.
The SDK loader validates the field roles and module availability.

[Worker checks](../../../compiler/tests/compiler_capabilities/standard_collections/segments.py)
passed in all four SDK combinations with ASan and UBSan, including active
and sleeping waits, inline jobs, repeated jobs, records, aliased ranges,
bounds, worker failure and recovery. The first LLVM run leaked 728 bytes
in the repeated-job return. Its batch cleanup lacked the guard count that
enables planning. Both emitters now see the existing cleanup. Five focused
production CTests passed. The host libc++ exception allocation workaround
is restricted to instrumented failing programs.
