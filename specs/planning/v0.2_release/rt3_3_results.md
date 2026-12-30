# RT3.3 — Authored text with carrier results and writable arguments

Doc Status: planning

[Audit](rt3_3_audit.md) · [Ordinary library contract](../../authored_libraries.md) · [Catalog](../../../compiler/types/sdk_roles.json) · [Grouped tests](../../../compiler/tests/compiler_capabilities/standard_collections/)

The comparison starts at RT3.2 `fe163cfeb`. The contracts landed at
`9d2c5e7c1` before implementation. Three worker branches covered boolean
operations, search and counted writes. Integration covered the shared
signature model, nullable spans, HTML encoding, exception delivery and
qualification. The measured implementation is `e826418d3`.

## Checkpoints

1. **Boolean operations and roles** at `4e29bf3a3`. Ordinary library
   signatures carry ordered modes separately from types. Existing managed
   and integer signatures keep their publication format. New signatures use
   ordinary-v2. Aliases with identical source policy share mappings. A
   conflicting target or parameter mode fails validation. Boolean branches
   passed all three syntax flavors in all four SDK pairings.
2. **Sentinels and nullable borrows** at `4edcb968e`. A mixed-backend
   failure exposed an implicit C++ return convention for managed carrier
   results. The producer and consumer now agree on the explicit destination
   for these exports. The active alternative distinguishes success at zero
   and a successful empty string from a miss. Readonly nullable inputs
   distinguish absence from zero without extending result parameter admission.
3. **Writes and diagnostics** at `e826418d3`. Both replacement variants use
   the existing match loop. The counted wrappers construct the output, commit
   the count once and move the completed string. The authored decrement
   validator constructs its message. Only the trusted error unit can project
   a borrowed message into the native ValueError boundary. Ordinary library
   exceptions retain their existing behavior.

## Inventory

| Metric | RT3.2 | RT3.3 |
|---|---:|---:|
| Wide source associations | 70 | 98 |
| Wide supplied arities | 107 | 158 |
| Distinct ordinary targets referenced | 78 | 121 |
| Native SDK string-function plan rows | 28 | 7 |

Core omits the stream binding and its five targets. The new group covers
21 of the 22 audited families, 28 of 31 spellings and 51 of 54 arities.
The installed native plan counts definitions selected by sdk_native_text,
not symbols in all native libraries. The reference generator, prior SDKs,
bootstrap callers and direct provider headers still exist.

- Keep str_repeat in all three flavors. The native implementation checks
  negative counts before the empty shortcut and checks the target string
  maximum before multiplying. The native invalid_argument and length_error
  identities and the separate repeated-output path still need joint proof.
- strcmp supports operators. Native parse_str uses urldecode. strlen and
  string_byte_from_int remain general leaves. The remaining implode and
  number_format overloads need separate collection and formatting work.
- Hash joins, typed queries, callbacks, numeric policy and builders remain
  separate work. There is no general cross-library exception protocol.

## dev002 measurements

Run text_roles_bench.py with --rt33 on the core reference and candidate
using prebuilt SDKs. Three alternating runs pinned to CPU 6, median of
nine measured batches per run after warmup, 30,000 calls per batch.
Each function creates its 96-byte input and consumes the answer. Values
are medians of the three run medians in ns per call. Counts use wrapped
operator new on one warmed call and include input construction.

| Operation | C++ before → after | LLVM before → after | Calls before → after, C++ / LLVM |
|---|---:|---:|---:|
| str_contains | 56.20 → 60.71 | 59.59 → 68.95 | 2 → 2 / 2 → 2 |
| strpos | 71.63 → 64.36 | 76.73 → 72.41 | 3 → 2 / 3 → 2 |
| strstr | 129.76 → 247.42 | 141.21 → 294.71 | 5 → 11 / 5 → 13 |
| strspn | 66.75 → 56.65 | 72.94 → 67.09 | 2 → 2 / 2 → 2 |
| htmlspecialchars | 464.07 → 224.22 | 497.65 → 264.49 | 3 → 3 / 3 → 3 |
| str_replace | 238.67 → 420.81 | 253.76 → 458.68 | 3 → 5 / 3 → 5 |

Median clean client build and check went from 1,049 to 1,034 ms for C++
and 474 to 472 ms for LLVM. Treat these small differences as inconclusive.
Executable bytes rose from 728,784 to 754,336 and 869,712 to 879,496
respectively. The SDK build is excluded. Investigate managed slice
delivery first. Requested bytes for strstr grew from 432 to 910 on C++
and 1,053 on LLVM. Replacement grew from 291 to 516 on both. Measure
intermediate copies separately before attributing cost to the algorithm.

## Verification

- All four publisher and consumer pairings passed boolean.py, search.py,
  spans.py, write_text.py and scalar_text.py with regular and ASan/UBSan
  builds. The documented host libc++abi mismatch workaround applies only
  to expected exception processes. Search covers 76 answers and nine errors.
  Spans and HTML compare 5,759 oracle bytes including malformed UTF-8.
  The write group checks argument effects, references, failed inputs,
  aliases, empty searches and seven exact decrement diagnostics.
- The ordinary library clients cover source and installed forms, mixed
  producers, failed edits, signature changes, restoration and unwind.
  Both publishers passed 50 re-pinned package checks each. Partial profiles
  and RT3.2 SDK consumption passed all four pairings.
- A separate RT3.2 versus RT3.3 replay compared exit code, stdout and
  stderr for 28 invocations per pairing across the grouped sources.
  All 112 matched. Both publishers passed runtime_export.py, including
  failed publication, recovery and relocation to both consumers.
- The extended LLVM inventory produced 172 independent traces. A second
  check examined all traces for C++ invocations, checked for generated
  application C++ and compared 171 application outputs to ordinary LLVM.
  The remaining case is a library build. The new combined carrier case
  printed `2true0bb2&amp;z`.
- Core 990/990 and wide 1,060/1,060 passed including focused reruns on
  dev002 with PHP 8.5.12 and Clang 18.1.3. Initial runs had four core
  failures and one wide failure. The two standalone ownership probes
  clear CPLUS_INCLUDE_PATH and need the system compiler's default standard
  library. Forcing the staged libc++ caused missing headers and a keyed
  allocation proof failure. Changing the driver also invalidated the
  layout probe seed, which passed again with its original driver. The PHP
  differential gate matched output and diagnostics but expected a native
  strstr call. It now requires both installed authored arities and rejects
  both native alias spellings. No ownership or probe assertion was relaxed.
- Local checks passed all 33 library declaration cases and the compiler
  style check across 550 files.

Parallel development separated the three algorithm groups from ABI work.
The shared integration checks caught the managed return mismatch and stale
native-call assertion. There was no serial control run to measure speedup.
