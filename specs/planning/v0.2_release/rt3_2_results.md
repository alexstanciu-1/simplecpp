# RT3.2 — Authored text and CSV delivery

Doc Status: planning

[Audit](rt3_2_audit.md) · [SDK contract](../../authored_libraries.md#runtime-implementation-and-authority) · [CSV contract](../../stream_process_curl_modules.md) · [Role catalog](../../../compiler/types/sdk_roles.json)

Baseline `8de5a8b1c` contains the contracts and audit on top of RT3.1.
Three independent worktrees supplied case and comparison, ranges and byte
transforms with grouped clients. The coordinator owned CSV, publication,
policy selection, integration and dev002 qualification.

## Checkpoints

1. [Row formatting](../../../runtime_next/src/fields/write.phs) uses the existing
   control validator, ordinary traversal and checked byte operations. Four
   wrappers supply omitted defaults to a single full encoder. Preparation
   checks the public call, then binds the already checked trailing operands
   to an ordinary library call. The original syntax still owns them. Its
   result becomes the second argument of the existing native write. Both
   emitters use normal calls. All four producer/consumer pairs passed the
   stream gate before removing the old bridge definition. The explicit
   native reference and prior profiles retain their original routes.
2. [Case and comparison](../../../runtime_next/src/fields/casing.phs)
   qualified readonly managed inputs, fresh results, integer returns,
   receiver calls and optional arguments across all three syntax flavors
   and four installed backend combinations. Ordinary roles require no new
   ABI. The comparison leaf still serves language operators.
3. [Ranges](../../../runtime_next/src/fields/ranges.phs) and
   [byte transformations](../../../runtime_next/src/fields/transforms.phs)
   use the same path. C++ find and JavaScript indexOf share a native
   symbol. Their generated offset policies distinguish the bindings, including
   when a partial profile supplies only one. Repeated aliases share exports.
   No backend changed and the trusted error unit still handles literals only.

## Coverage and residual dependencies

| Inventory | RT3.1 | RT3.2 |
|---|---:|---:|
| Wide language role associations | 13 | 70 |
| Wide supplied-arity mappings | 19 | 107 |
| Distinct ordinary exports referenced | 17 | 78 |

The I/O role contributes one association and five arities on wide builds.
The 56 new ordinary text bindings cover 83 arities and 35 of the 37 names
from the signature screen. The installed SDK no longer needs 31 more native
string-function plan rows. Four migrated names still have native consumers.
PHP str_replace has a writable count, PHP strpos and strrpos return failure
sentinels, and compare_bytes supports string operators. The SDK still
publishes the shared native stream write and no longer defines scpp_write_csv.

- Keep str_repeat across all three flavors. Its negative and oversized
  counts have distinct native exception classes. Repeated output also
  consumes the native helper. Preserve both failures when revisiting it.
- Keep PHP str_decrement. Its underflow ValueError embeds the offending
  input. The trusted unit cannot currently supply a computed diagnostic.
- The eight general helper signatures, including byte primitives, UTF-8
  operations and digests, were outside this ordinary text migration.
  Review those separately from result, writable, callback, boolean and
  nullable transport. Native parse_str still consumes the form decoder.

## Verification

Run the [grouped clients](../../../compiler/tests/compiler_capabilities/standard_collections/)
from a wide preset checkout with the SDK layout documented by fields.py.
Use casing.py, ranges.py, transforms.py, streams.py, fields.py and
scalar_text.py with sanitized publications and the documented libc++abi
exception workaround for expected failures. Run partial_profiles.py,
runtime_export.py, runtime_next/string/tests/collections.php and
independent_inventory.py separately.

- All four pairings passed installed byte, range, case, comparison,
  stream and original field suites. The byte oracle compares 2,196 bytes
  and three errors. Range coverage groups 70 success expressions and 14
  failures. Original field coverage includes 452 cases across pairings.
- The CSV client checks mutation of the field vector and separator by later
  arguments, validation order, empty and embedded-NUL endings, quoting,
  multiple escapes and equal controls. A separately relinked probe wraps
  fwrite and ferror to check bytes, short counts and failure without retries.
  It also checks clean versus edited emission, rejection and recovery.
- Both publishers passed 41 re-pinned SDK checks. Partial profiles
  independently withdrew C++ find while keeping JavaScript indexOf.
  A concurrent inventory attempt failed on json_scalars. Its standalone
  build passed and the clean two-worker replay passed 33/33 traced LLVM
  applications against the ordinary reference, including CSV.
- Re-pinned I/O profiles missing the formatter or sink were rejected in
  all four pairings. Core passed 990/990 in 104.12 s and wide passed
  1,060/1,060 in 126.30 s on dev002. The local compiler writing check
  passed for 550 PHP files.

## Measurements on dev002

Compare the contract baseline with the integrated tree on CPU 6 after the
suites. [Text probe](../../../compiler/tests/compiler_capabilities/standard_collections/text_roles_bench.py)
with `--rt32` uses matching core publishers, a 96-byte input, and includes
input construction, result length and cleanup. Each entry is the median
of three runs of nine timed batches of 30,000 calls after warmup. The last
column counts scalar operator new calls and requested bytes per operation
for both backends. It excludes other allocation APIs and allocator rounding.

| Operation | C++ ns before → after | LLVM ns before → after | Calls/bytes before → after |
|---|---:|---:|---:|
| strtolower | 88.96 → 281.61 | 88.44 → 223.78 | 2/194 → 4/419 |
| strtoupper | 87.39 → 462.65 | 89.55 → 317.87 | 2/194 → 4/419 |
| trim | 43.32 → 132.98 | 45.18 → 100.29 | 2/194 → 2/194 |
| bin2hex | 148.66 → 1,713.46 | 152.95 → 717.65 | 2/290 → 5/787 |
| addslashes | 439.02 → 117.89 | 438.12 → 108.89 | 2/194 → 2/194 |
| quoted_printable_encode | 550.48 → 275.38 | 533.46 → 307.56 | 2/197 → 3/325 |

The [CSV probe](../../../compiler/tests/compiler_capabilities/standard_collections/csv_roles_bench.py)
uses an LLVM-published wide SDK with each consumer. The median of nine
whole-process runs after one warmup includes startup, 50,000 four-field
rows, buffered file output and close. Every byte was checked outside timing.
Both builds used Clang 18.1.3. Toolchain facts were regenerated between
the two SDK builds. C++ went from 391.62 to 744.99 ns/row and LLVM from
404.78 to 757.48 ns/row. Scalar new rose from approximately 1 call and 32
bytes to 7 calls and 548 bytes per row. CSV executables went from 835,168
to 817,792 bytes and 864,360 to 846,952 bytes respectively.

| Core text probe | C++ before → after | LLVM before → after |
|---|---:|---:|
| Clean client build with smoke run, excluding publication (ms) | 1,031.86 → 996.40 | 488.87 → 482.72 |
| Executable bytes | 747,984 → 747,088 | 910,872 → 887,408 |
| Field archives including link closure (bytes) | 121,608 → 216,568 | 422,826 → 459,442 |
| Provider archive bytes | 2,337,256 → 2,304,158 | 2,331,484 → 2,298,386 |

The build differences are too small to draw a speed conclusion. Archive
closures overlap. LLVM independent.a decreased from 352,524 to 323,012
bytes. Summing these figures would double count parts of the installation.

Track CSV field temporaries, output growth, case conversion, trimming and
hex emission with the bulk output optimization work. In particular,
csv_quote returns a string even for unquoted fields. Check direct output
and capacity planning against the same tests before adding primitives.
The trim slowdown with unchanged allocation counts also warrants separate
inspection of the generated loops.

## Publication and coordination

The first publication recovery run overlapped a toolchain rebuild and
did not reproduce the original pin. With build inputs held fixed, both
publishers passed source-only export, rejection with last-good pin,
restoration of the original pin and relocated lookup with both consumers.

About 29 minutes elapsed from goal start through verification and integration.
Three workers developed independent algorithm families in parallel with CSV.
That let the coordinator validate common bindings against three independent
clients and catch the shared-symbol policy collision. Publication, integration
and isolated timing remained sequential. There is no serial control run from
which to estimate a speedup.
