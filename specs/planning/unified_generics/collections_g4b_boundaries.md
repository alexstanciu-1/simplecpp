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
