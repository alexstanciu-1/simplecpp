# RT3.5 — Checked native output and numeric formatting

Doc Status: planning

Baseline `b1b123691`. Contracts first in `9f5cd5165`, implementation through
`be3b3ef1a`. See [native projections](../../native_abi.md#synchronous-byte-projections),
[ordinary inputs](../../authored_libraries.md#numeric-formatting-inputs) and
[the original inventory](rt3_4_collection_audit.md).

## Stage 1 and checkpoint 1

The SDK qualifier validates one signed count and a bounded writable suffix.
The existing ReadableBytes path consumes initialized string bytes. Only
compact byte buffers qualify for WritableBytes, including inline, promoted
and heap-only owners with either counter width. Preparation binds a concrete
owner policy per call without altering cached metadata. Lowering records
the owner, then the emitter projects its current tail after operand effects.

```php
$runtime = $runtime->bind_output($argument);
$type = $runtime->parameters[$slot];
```

The native provider must obey the pointer bound, initialize the reported
prefix and never retain the pointer. The count check cannot undo a native
out-of-bounds write. There is no public view, automatic retry or growth.
The publisher grants native calls and byte operations independently per unit.

On dev002 the controlled read passed both emitters with ASan and UBSan.
Cases include later-operand growth, short reads, EOF, negative reports after
writing, invalid extents and an over-report. Five destination rejections,
seven privilege checks, twelve invalid metadata cases and 36 ordinary
declarations passed. Both core ABI builds demonstrated warm reuse and
fresh equivalence. The native reference harness now names its provider.
The exception probe uses the host libc++abi allocator mismatch workaround.
The checked reads ran with normal sanitizer settings.

## Stage 2 and checkpoint 2

Six PHP numeric shapes select ordinary exports through the original
declaration. Integer conversion uses Stringable. Three native digit routines
use bounded to_chars. Simple C++ owns precision selection, carry, rounding,
sign, padding, grouping and separator semantics. Three additional support
symbols expose the physical size limit, length failure and query warning.
Private scratch uses 1,400 inline bytes for fixed formatting and 64 for
general conversion. Stack and padding costs remain unoptimized.

A native reference rejected direct nullable float input after preparation.
Admitting the existing checked extraction in word lowering fixed the
reference. All four provider/consumer pairs passed 63 numeric cases each,
two capacity failures, ordered effects, edits, rejection and recovery.
The final sanitizer replay covered all four pairs.

## Stages 3 and 4

All 36 typed query shapes now bind authored functions. Float queries use
14 significant digits with the existing exponent and warning policy.
Both new providers omit scpp_query. Older profiles retain their original
dispatch. A withdrawn mapping initially disabled sibling query arities.
The availability check now uses the supplied count.

```php
if (isset($missing[-1]) || ($arity !== null && isset($missing[$arity]))) return false;
```

Both providers still define two native formatters for the six mixed and
dynamic wrappers. Ordinary exports lack box input lifetime and kind
qualification. A new boxed ABI or reverse native dependency was outside
scope. Numeric boxed tests pass independently. The larger boxes.py fixture
also uses four unpublished LLVM array_map/array_filter callback adapters.
Its default independent run still rejects those operations. The explicit
--companion-callbacks replay passed. Recursive mixed queries and parse_str
also use their existing companion. str_repeat shares the physical string
limit but retains negative-count errors, its distinct length error and
the direct repeated-output caller.

## Evidence

| Wide SDK | RT3.4 | RT3.5 |
|---|---:|---:|
| Authored associations | 132 | 142 |
| Supplied arities | 192 | 202 |
| Distinct targets | 155 | 165 |
| Main LLVM fields archive bytes | 193,930 | 215,324 |
| Defined t/T symbol bytes | 39,096 | 43,970 |

The corresponding RT3.5 C++ archive is 335,026 bytes with 50,404 t/T bytes.
Core has 141 associations, 197 arities and 160 targets. Archives include
object overhead. No application performance benchmark was undertaken.

- Both emitters and both publishers passed formatting, queries, partial
  profiles, installed/source library clients and 56 re-pinned package checks
  per publisher. Query checks include invalid calls, temporary ownership,
  snapshots and float warning bytes. The sanitized providers were built
  before factoring the identical string size bound into a common helper.
- The independent inventory traced 36 LLVM builds. Replayed numeric and
  collection cases against the rebuilt SDK and checked numeric calls on
  both old collections-v3 and new numeric-v4 with both consumer backends.
- Full default suites on dev002 passed core 990/990 in 99.10 seconds and
  wide 1,054/1,054 in 115.04 seconds. The wide configuration
  enabled numeric, datetime, JSON, regex, filesystem, IO, process, curl and
  mysqli. Optional UI, webview and FastCGI were outside this run.
- Three parallel workers covered physical projection, authored algorithms
  and independent tests. Integration owned qualification, role binding and
  final validation. The tests exposed nullable extraction and arity issues.
  There was no serial timing control for development throughput.

Line changes against the baseline, counting paired lines in each zero-context
hunk as changes, with the read fixture classified as test code.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler and role catalog | 179 | 19 | 3 |
| Runtime, generator and build | 421 | 19 | 35 |
| Tests | 345 | 10 | 0 |
| Contracts | 43 | 1 | 0 |
