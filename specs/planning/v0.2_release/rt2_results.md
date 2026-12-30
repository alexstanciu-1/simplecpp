# RT2 — Private sparse storage qualification

Doc Status: planning

The [integration plan](rt2_integration.md) was committed at `baef69939`,
the contracts at `5f726667b` and the integrated code and tests at
`cdacad274`. The P9 reference remains at `40c89aa62`. The production hash
retains insertion order. The unordered table is a qualification fixture.
The shared ownership representation remains a separate RT2B decision.

## What passed

1. The native leaf owns independent slots and checked 16-lane snapshots.
   The LP64 header is 24 bytes with no stored descriptor. The authored
   table owns placement, probing and growth. The native tests compare
   masks with a scalar reference and exercise stale access, tag mirrors,
   failed acquisition, aliasing, invalid plans, allocation failure,
   over-alignment, reverse retirement and final resource release.
2. The first checkpoint passed with separate native and instrumented
   storage tests and four installed producer/consumer pairs. Copy and
   move, managed fields, exceptional cleanup, the exact missing-key
   diagnostic and incremental recovery passed. Native isolation passed
   without an authored dependency.
3. The second checkpoint passed with C++ and LLVM on either side of the
   installed boundary. The 13 table methods have 13 shared exports, with
   two extra internal fallback bodies for position and probe. Changing
   either callback identity selected the ordinary implementation. The
   observer fixture has 15 exports. The composition fixture has 24 total
   including 11 additional methods. No concrete table method fallback
   was observed. In the LLVM-to-LLVM consumer, distinct private product
   layout symbols grew from three to six with the extra products. Count
   these separately from executable methods and repeated unit-local data.
4. On dev002 the core suite passed 990/990 in 113.12 s and the wide suite
   passed 1,060/1,060 in 117.62 s with `ctest --preset default -j24`.
   Both relocated workflows, library clients, source exports, SDK
   rejection tests, R02 and the compiler style check passed. The two
   new default tests each took under half a second in the core run.

The [permanent tests](../../../compiler/tests/compiler_capabilities/rt2/)
include frontend edits to 17 re-pinned headers, dependency failures,
private access, observation barriers and the 160/161 instruction boundary.
The installed gate also re-pins a broken projection against the real archive
and checks that the prior executable survives. On the final extended grid,
four permutations of 2,048 insertions, self-assignment and erase with an
independent copy passed. The eight base and composition runs compared
generated units byte for byte after edits against fresh builds and after
restoration against the original. Unchanged builds skipped linking.

Run `installed.py WORK` with the two SDK publications described in
`standard_collections/fields.py`. Repeat with `--sanitize` and matching
instrumented SDKs. All 16 cases passed in each run. Trace separately
because LeakSanitizer rejected the first combined invocation under ptrace.
All 80 traced Clang application compiles for LLVM consumers selected IR.
None compiled C++ source. The sanitizer check recompiles the provider
units and client with instrumentation, using ASan for raw IR and
ASan/UBSan for C++ with leak detection. The expected failing process
uses the ordinary build. Run `native/check.py WORK` and repeat in a fresh
directory with `--sanitize`. Run `backend/providers.py` after the preset
build for the cross-archive callback checks.

## Execution measurements

Clang 18.1.3, dev002 CPU 18, -O2, libc++, no LTO or debug symbols.
P9 supplied the comparison drivers and handwritten traversal. The old
driver passed a context pointer and failed with the current ABI. The
corrected driver passes each published provider in projection order and
uses the current two-field row layout. The fixture uses the ordinary
publisher and SDK archives. Final emitted sources matched the timed
sources byte for byte. These comparisons isolate sparse operations and
do not compare two production hash implementations.

Medians in ns per operation at 4,096 entries. Two independent runs used
21 measured shuffled rounds each after warmup, with matching checksums.
The control keeps borrowing enabled while disabling the guard and direct
replacement. The two middle columns enable just one of these optimizations.

| Backend and operation | Control | Guard | Direct | Both | Both, repeat |
|---|---:|---:|---:|---:|---:|
| C++ integer hit | 7.487 | 5.880 | 7.249 | 5.938 | 5.885 |
| LLVM integer hit | 7.362 | 5.763 | 7.382 | 5.748 | 5.739 |
| C++ integer replacement | 13.120 | 12.052 | 12.893 | 10.643 | 10.569 |
| LLVM integer replacement | 13.069 | 11.887 | 12.998 | 10.691 | 10.701 |
| C++ string-key insertion | 77.827 | 79.023 | 82.154 | 78.832 | 78.057 |
| LLVM string-key insertion | 78.749 | 86.777 | 80.185 | 88.797 | 88.550 |

The LLVM string-key insertion regression repeated. The guard-only arm
accounts for much of it. Investigate the shared fallback and code layout
before widening the policy. Integer hit and miss times also remain above
the historical P9 combined measurements under its earlier ABI.

Traversal used 15 measured rounds per run after warmup. With heap-backed
string keys and values, fresh C++ traversal fell from 54.59 to 17.54 ns
per live entry and LLVM from 55.64 to 16.08. With alternating holes the
corresponding changes were 56.33 to 17.54 and 57.32 to 16.00. Handwritten
borrowed traversal took 18.12 and 16.66 on fresh tables. A separate
untimed C++ allocation counter saw two calls per entry become zero for
two strings, one become zero for one string and zero throughout for two
integers. This counts operator new calls in the measured region only.

- [Operations](rt2_evidence/operations.csv) use key then value. The codes
  i, s and v stand for int, string and an owned integer buffer. Probe
  means guard only. Walk uses external accessors.
- [Traversal](rt2_evidence/traversal.csv) compares four profiles with
  fresh tables and alternating holes, including matched handwritten
  observations and the external accessors.
- [Build costs](rt2_evidence/build.csv) include byte counts and timings.

## Compilation and implementation costs

One CPU, one job, one warmup and three fresh output directories per arm.
The wall measurement includes compiler publication, Clang archive build
and LLD executable link against reused SDK archives and a prebuilt driver.
Every executable was run and checked separately. No PCH or object cache
was supplied. Clang trace times come from a separate compilation of the
emitted unit. They overlap with compiler work and must not be added to wall
time. The LLVM arm has no C++ frontend pass for the provider.

| Control → combined | C++ | LLVM |
|---|---:|---:|
| Build and link, ms | 365.15 → 375.86 | 253.12 → 265.10 |
| Optimized IR bytes | 84,818 → 97,907 | 51,662 → 67,697 |
| Object text bytes | 6,578 → 7,682 | 4,106 → 5,170 |
| Executable bytes | 107,912 → 109,472 | 149,072 → 150,368 |

Both combined objects contain 15 movemask instructions versus 10 in
the controls. Fallback calls remain. In the separate visit comparison,
owned to borrowed reduced indirect assembly calls across the object
from 58 to 40 for C++ and 37 to 22 for LLVM. The CSV counts textual
indirect call sites in optimized IR separately.

From the planning commit through the integrated tests, zero-context
diff hunks pair old and new lines as changes and count the remainder
as additions or removals. Compiler PHP added/changed/removed
1,142/74/5 lines, physical support and runtime 374/5/6, tests and
registration 1,300/1/0 and contracts 56/0/0. Three workers covered the
physical leaf, preparation and emitters. Coordinator integration caught
an imported role callback arity issue and the comparison ABI mismatch.
Parallel work allowed independent validation. No serial control was run.

Two excerpts show the division of responsibility. Preparation records
the permitted observation in `iteration_observation.php`.

```php
if ($sibling !== null && (!$sibling instanceof ast_name_expression || !$sibling->local_binding() instanceof ast_parameter_declaration)) return;
$read->borrow_read();
```

Shared lowering in `lowering/sparse.php` requires the paired hash
identity whenever the guarded method also hashes that key.

```php
$bindings = [$key => 'g_key_equal_word'];
$paired = $hash[$equal[$key]] ?? null;
if ($paired !== null) $bindings[$paired] = 'g_key_hash_word';
```

## Boundaries for review

Keep the intrinsic private to trusted shared record methods. Unsupported
receiver shapes fail in preparation. Published transparent products use
binders, fixed int/string leaves and nested fields. A projected operand
needs an exact physical representation. Arbitrarily nested generic
arguments, general authored destructors on products and public sparse
containers remain outside this result. The installed nested product
fixture checks its empty layout and count. The native fixture exercises
live nested owners. Broader borrowing requires a stronger proof of
stability and unobservable acquisition. The word guard remains limited
to bounded synchronous sparse loops with one equality provider.
