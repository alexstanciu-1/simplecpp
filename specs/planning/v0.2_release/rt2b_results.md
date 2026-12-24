# RT2B compact ownership qualification

Doc Status: planning

Baseline `92b8137bb` with unchanged executable code through contracts `ad57a5006`.
Implementation through `0a159d6ce`. See the [audit](rt2b_ownership.md) and
[physical contract](../../ownership_slice.md#physical-ownership).

## Decisions and checkpoints

1. **Evidence and ABI.** All ordinary lowered shared and weak slots remain one pointer.
   An erased drop has no guaranteed payload type. Treat exported, returned, passed,
   stored, polymorphic and otherwise unproven groups as dynamic. Neither an inspection
   at offset eight nor a conversion after escape is safe. SDK, archive and optimization
   consumers must agree on the new `owner2` target. Rebuild previous packages.
2. **Exact local owners.** [Common lowering](../../../compiler/05_backend/lowering/exact_ownership.php)
   follows connected strong and weak slots before cleanup planning. Scalar presence
   and checked payload access are safe. Unsupported instructions conservatively exclude
   the function. Unverified sources and escape edges exclude the connected group.
   Both emitters supply static destruction and target-aligned payload offsets.
   Successful and throwing constructors, managed replacement, weak self-observation
   and expiry passed on C++ and LLVM, including the trace `B2RXD1B1Y`.
3. **Composition.** Dynamic controls reuse the existing lifecycle pointer. Their
   immutable five-pointer table carries final destruction, disposal, payload cleanup,
   identity and method lookup. The constructor changes the table on completion.
   Erased operations continue using that prefix through fields, collection descriptors,
   generic calls and separately compiled consumers. No new per-type retain/release API.
   The same managed class produced one exact site and three dynamic sites across
   local, argument, strong return and weak return tests, with trace `D1D2D3D4rollback`.
4. **Qualification.** dev002 Linux x86-64, Clang 18.1.3. See [probes](../../../compiler/tests/compiler_capabilities/rt2b/).
   C++ and LLVM consumers crossed both installed SDK producers, with no-op, changed
   layout, clean equivalent and restored outputs. ASan and UBSan covered emitted units,
   instrumented SDKs and isolated native helpers. The native isolation test linked
   four objects with 16 physical headers, including foreign rejection, checked size
   overflow and 16-aligned payload access. Both release workflow profiles passed.
   LLVM independence checks passed for applications, projects and libraries.
   Selective import revisions, all four import profiles, archive fallback, damaged
   SDK rejection, SDK activation and structural JSON clients passed. Sparse storage
   ran in isolation with and without instrumentation and across installed pairs.
   Its fixture removes CPLUS_INCLUDE_PATH, so a temporary driver supplied libc++
   via -isystem. JSON requires the wide SDK.

The initial suites caught an obsolete check for a separate identify call and
three frozen header checks. Verified direct table publication at construction.
The sole changed runtime-generated file was owner_access.hpp. Full captures
matched the reviewed snapshots exactly across 17/37, 129/244 and 19/537
accepted/rejected cases for generator, runtime and scalar contracts.

## Allocation

Each cell gives allocation calls, peak requested and peak usable bytes.
Both backends agreed. The counting driver uses posix_memalign and
malloc_usable_size. Measurements exclude allocator metadata and static tables.

| Case | Baseline | RT2B |
| --- | --- | --- |
| 8-byte struct, implicit class, copied alias or weak lock | 2 / 64 / 80 | 1 / 16 / 24 |
| Managed 32-byte payload plus 45-byte text allocation | 3 / 133 / 152 | 2 / 85 / 96 |
| Derived 24-byte payload with base and virtual views | 2 / 80 / 80 | 1 / 40 / 40 |
| 128-byte payload with surviving weak handle | 2 / 184 / 192 | 1 / 136 / 136 |

The weak observer retained **136 instead of 56 requested bytes** after expiry.
The payload is destroyed immediately at zero strong count. The backing allocation
remains until final weak release. Every case returned to zero live bytes. With
16-byte alignment, the exact header requires eight padding bytes. The local
eight-byte record used 24 requested bytes in the dynamic-only intermediate build.

## Measurements

Both default suites passed on dev002 with 24 lanes, 990/990 core and
1,060/1,060 wide. The final PHP setter-visibility adjustment to the two
lowered instructions was followed by 12 focused ownership tests and the
paired builds. The full suites preceded that visibility-only edit.

Median nanoseconds per complete operation, including construction and cleanup,
15 shuffled rounds of 200,000 calls after warm-up, one CPU, identical source,
separate driver and application objects. Allocation counting was disabled.

| Workload | C++ before | C++ RT2B | LLVM before | LLVM RT2B |
| --- | ---: | ---: | ---: | ---: |
| Tiny | 20.49 | 10.57 | 26.20 | 14.26 |
| Implicit class | 20.65 | 10.62 | 26.11 | 13.98 |
| Copy | 21.11 | 10.93 | 26.99 | 14.72 |
| Weak lock | 21.71 | 10.92 | 27.39 | 14.96 |
| Managed text | 54.03 | 40.73 | 57.53 | 45.97 |
| Base cast and dispatch | 21.28 | 11.15 | 33.84 | 24.98 |
| Expired weak | 22.34 | 12.15 | 28.35 | 16.27 |

For a separate non-final pair test, 4,096 handles including nulls, 1,000
passes, 15 shuffled rounds, the ABI-only and optimizer-visible paths gave
the following medians in ns. No isolated last-release timing is inferred.

| Pair | Dynamic opaque | Dynamic visible | Exact opaque | Exact visible |
| --- | ---: | ---: | ---: | ---: |
| Retain and release | 2.53 | 1.95 | 2.75 | 1.95 |
| Weak retain and release | 2.34 | 1.95 | 2.55 | 1.95 |
| Lock and release | 2.53 | 1.94 | 2.75 | 1.95 |

Each visible loop lost both external owner symbols. Real optimized LLVM still
calls exact allocation and some drop helpers, including the tiny local's
final release. Retain, lock and weak drop disappear from that fixture's
undefined-symbol set. Keep generated optimizer-visible operations, with no
handwritten counter IR or mandatory inlining. The LLVM fixture has six exact
allocation sites, four dynamic sites and four static dynamic descriptors
(including construction and completion for Derived). Both backends keep
13 authored function definitions in optimized IR, excluding C++ lambda thunks.

Five alternating fresh builds per checkout, medians in ms, two application units,
Clang -O2, libc++, no debug info, no LTO, single job pinned to CPU 18, lld,
no PCH or object cache, reused prebuilt runtime and support archives.
Wall spans PHP invocation through link. Every executable ran and checked its trace.
Clang frontend, optimizer and code generation are cumulative trace components
within native compile. Column medians need not sum.

| Build | PHP emit | Native compile | Frontend | Optimize | Codegen | Link | Native wall | Total |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| C++ before | 126.10 | 451.29 | 311.94 | 60.21 | 32.38 | 35.15 | 486.44 | 612.47 |
| C++ RT2B | 126.65 | 460.32 | 321.27 | 61.45 | 29.82 | 34.24 | 496.05 | 622.69 |
| LLVM before | 127.36 | 113.38 | — | 34.69 | 38.66 | 35.15 | 148.52 | 275.36 |
| LLVM RT2B | 129.98 | 119.58 | — | 38.27 | 39.57 | 35.29 | 154.36 | 286.49 |

| Bytes | C++ before | C++ RT2B | LLVM before | LLVM RT2B |
| --- | ---: | ---: | ---: | ---: |
| Emitted main unit | 39,936 | 47,854 | 51,265 | 62,204 |
| Optimized main IR | 124,197 | 114,081 | 149,390 | 152,078 |
| Main object text | 7,349 | 6,415 | 7,790 | 7,830 |
| Linked executable | 963,392 | 963,104 | 992,200 | 995,848 |

These measurements cover the focused fixture. They do not predict the cost
for a whole project or for a workload with many long-lived weak observers.

## Remaining boundaries

The eight-byte goal applies to the count header on a proven closed group,
with alignment padding separate. Dynamic payload-bearing shared records use
16 bytes of header, including in collection storage. Cleanup-only owners with
no payload, unique owners, callable and generator controls and foreign providers
retain their existing paths. A statically known source type alone cannot prove
that all release sites have static evidence. No automatic escape promotion,
pointer tagging, worker admission changes or forced optimization flags.

Implementation excerpts from common lowering and the native helper follow.

```php
Exact_Ownership::settle($this->function);
(new Cleanup_Planner())->finish($this->function);
```

```cpp
if (c && !--c->count) {
    if (drop) drop(payload(c, offset));
    drop_weak(c);
}
```

Line accounting against the committed plan pairs replacements within zero-context
diff hunks. Added / changed / removed totals are 290 / 28 / 3 in compiler code,
199 / 18 / 0 in native support, 4 / 2 / 6 in templates, 106 / 6 / 0 in the
generated LLVM index, 725 / 178 / 0 in tests including frozen artifacts
and 190 / 4 / 0 in contracts and results.
