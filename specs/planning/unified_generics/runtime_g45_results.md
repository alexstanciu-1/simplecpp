# G4.5 checked byte search and installed field producers

Doc Status: planning

Baseline `f918fed7f`. [Reproduction](../../../experiments/runtime_feasibility/README.md#g45-installed-split-and-csv).
Production remains the default. The opt-in collections SDK now supplies
PHP explode and str_getcsv and the C++ and JS string split methods.

## Four stages

1. Confine byte search and region equality to authorized, scoped views.
   Check the start before subtraction, return the view length on a miss,
   and skip comparison for a suffix shorter than the delimiter.
2. Share one authored split body. Check candidates at the first matching
   byte and consume non-overlapping delimiters. Count kept fields from a
   negative PHP limit without negating it. Normalize JS caps after argument
   evaluation. Preserve PHP remainder and C++ cap policies.
3. Scan ordinary CSV spans for separators and quoted spans for enclosures.
   Count immediately preceding escapes. Copy contiguous fields directly
   and assemble disjoint spans only as needed. Reserve from a bounded hint
   with a 64-byte initial sample and a 4096-byte ceiling. A wrong estimate
   affects growth only. Explicit move transfers the completed vector.
4. Publish one private Simple C++ library unit against the validated
   collection generation. The native boundary supplies controls, validates
   widths and limits, and commits the compact result on success. Four public
   ABI names cover two producers and one private capacity helper. The
   publisher checks the physical result and argument contracts, localizes
   private code and hashes the completed archive. The installed consumer
   needs neither source nor permission to construct byte views.

## Compatibility

The independent production oracle uses generated native flavor adapters.
57 PHP, 28 C++ and 28 JS cases across four provider/client pairings give
452 comparisons per pass. The release and instrumented matrices exercise
ordered effects, nested joins, defaults, empty fields, NUL, high bytes,
UTF-8 delimiters, partial matches, limit extremes, malformed CSV, escapes,
line endings and error messages. Same-backend checks include no-op builds,
edits, rejected calls, recovery and fresh builds. The separate binary
differential uses 25,000 seeded rows each for CSV and PHP split per provider,
including replacement of an already populated output. All matched production.

The private bounds harness exercises a live managed value during failure,
negative and too-large starts, subviews, empty suffixes and failed equality.
ASan instruments LLVM producer and consumer definitions. UBSan covers
Clang C++ inputs. The dev002 libc++abi mismatch workaround is limited to
expected ValueError processes. Successful inputs and checked view failures
retain the allocation mismatch check. No production exception policy changed.

The existing standard collection suite passed all four pairings, including
24 sanitizer executions, edited observations, layout edits, failure recovery,
aliases and depths 1, 4 and 8. Provider counts remain 22 shared methods and
three private helpers. The depth sweep still has zero typed hooks and the
separate forwarding fixture retains four concrete client bodies.

## Optimized code

Clang 18 -O2 with libc++ lowers a dynamic single-character string_view find
to memchr and a dynamic substring find to candidate search and equality.
On dev002 the resolved libc search uses AVX2. Neither backend needs a new
CPU feature flag. Each optimized field object has six memchr sites including
the reservation sample, plus one bcmp for region equality. The final IR
and object relocations agree. An immediate separator can bypass the search.
Clang vectorized the count loop for uncapped one-byte split reservation.
That loop only estimates capacity. It never determines the field boundaries.

| Private function symbol bytes | C++ | LLVM |
|---|---:|---:|
| Capacity hint | 517 | 517 |
| Split | 982 | 826 |
| CSV | 1820 | 1672 |

The publisher uses the existing module loader, frontend, lowering, emitters
and runtime adapters. Packaging these private functions currently requires
ELF tooling (ld, nm, objcopy, ar). Validate symbol isolation when porting to
another object format. Four strong public text symbols were present in each
field object. One native bridge still owns control defaults and errors.

## Performance

Dev002 core 6, Clang 18, libc++, -O2 without LTO. One warmup, then 12
rotating rounds per arm, 2,520 timed samples including controls. Median
nanoseconds per complete operation, including the checksum. Allocation counts
are separate ordinary operator new requests. Both installed providers made
the same number of requests. The G4.4 quoted fixture has a narrower grammar
and runs directly in the application. The installed arm pays the public call
and full compatibility costs. See [all medians](runtime_g45_medians.csv).

| Workload | Production | Hand C++ | G4.4 C++ / LLVM | SDK C++ / LLVM | Allocations production → SDK |
|---|---:|---:|---:|---:|---:|
| Split 16 B, no delimiter | 52 | 31 | 64 / 62 | 89 / 102 | 1 → 1 |
| Split 4,096 B, 129 fields | 6956 | 6544 | 7631 / 7914 | 6319 / 6175 | 135 → 129 |
| Split 4,000 B, no delimiter | 125 | 93 | 1035 / 1043 | 172 / 185 | 2 → 2 |
| Split 4,095 B, no delimiter | 125 | 94 | 2073 / 2074 | 1099 / 1121 | 2 → 2 |
| Split 4,200 B, no delimiter | 134 | 104 | 1103 / 1080 | 168 / 182 | 2 → 2 |
| Split 255 separators | 5328 | 4067 | 2159 / 2092 | 2389 / 2211 | 7 → 1 |
| CSV 17 B | 210 | 194 | 154 / 147 | 196 / 220 | 2 → 1 |
| CSV 2,303 B, 640 fields | 22492 | 19404 | 16020 / 15985 | 18530 / 19210 | 9 → 1 |
| CSV 2,050 B quoted run | 3331 | 7432 | 1027 / 617 | 207 / 234 | 9 → 2 |
| CSV 4,096 B, no delimiter | 141 | 94 | 3023 / 2901 | 1117 / 1130 | 2 → 2 |

The first integrated split cost 9105 / 9132 ns for 129 fields. A bounded
prefix search, a simple count for the uncapped single-byte case and skipping
search over immediate separators brought this down to 6319 / 6175 ns.
For the same mixed CSV row, handwritten libc++ vector with SDK strings took
19199 / 19786 ns. The production string and SDK arms use different storage
and allocation paths.

## Open points

* Near 4 KiB, sparse input is much slower than adjacent lengths on both
  backends. Reserving one slot did not remove the spike. A separate copy
  probe varied with allocation spacing. The [allocator follow-up](runtime_roadmap.md#allocator-optimization-debt)
  reproduced the effect with libc memcpy alone and changed the spacing in
  an instrumented client. No allocation policy changed.
* Small splits and some dense runs trail the narrower G4.4 fixture. Assess
  fixed call costs separately from field construction. Negative PHP limits
  require counting and the candidate loop can repeat comparisons for long
  common prefixes.
* This qualifies the pinned SDK producers only. It leaves stream CSV,
  writers, other native collection clients and the production switch separate.
  The selected cases and seeded differential do not prove exhaustive parity.
