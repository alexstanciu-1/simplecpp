# RT-C — fixed operations in the runtime package

Doc Status: planning

Baseline `432ee7209`. See the [audit](rt_c_audit.md), [ownership contract](../../authored_libraries.md#fixed-runtime-operations-in-installed-builds) and [LLVM application build follow-up](llvm_application_build.md). Production selection, source permissions and value layouts are unchanged. Collection SDKs predating this private profile need republication.

## 1. Inventory on dev002

Published matched C++ and LLVM collection SDKs before and after the change. The release pin prefixes were `a68a8229861e` and `fc9df8292318`, then `8722962d5433` and `c4087ee3c3f8`. Both installed LLVM clients gave the same counts below. One manifest adapter request can emit several definitions.

| LLVM fixture | Baseline requests | Baseline functions + data | Application C++ bytes before → after | Fixed symbols referenced by IR after |
|---|---:|---:|---:|---:|
| Documents, renamed and nested fields | 9 | 13 + 2 | 3,478 → 0 | 15 |
| Exceptions | 2 | 1 + 1 | 1,078 → 0 | 3 |

The exception input also references the existing initializer. The document IR files were byte-identical between builds. The old checkout path still emits native support for unqualified providers. The mixed checkout Hotel JSON round trip returned 17 in C++ and LLVM. Its binding unit retained only the typed structural export and decode functions. The result-string and exception constructor wrappers disappeared.

## 2. Qualification and link ownership

Both backends publish the same private profile. The package builder checks one external definition per promised symbol in the owning archive. The loader checks pinned interface bytes, artifact hashes and exact operation and storage evidence. It trusts the producer's archive inspection. A local pin proves consistency, not publisher authenticity. There is no client-side symbol scan.

| Archive member | Responsibility |
|---|---|
| provider.a, exception.o and value_carriers.o | Reuse the two placement initializers on fresh storage |
| provider.a, fixed.o | 35 functions and 3 layout objects, including 20 generated builder operations, default and field operations, lifetime support and exception checking |
| libscpp_llvm_support.a, integer_error.o | Weak integer failure helper, separately extractable without the application entry point |

The collection provider archive grew 21,834 bytes for either publisher. Its support archive grew from 5,360 to 9,530 bytes. A single fixed.o is simple but coarse. The documents executable links unused functions too. The checked symbol subset in that executable grew from 15 to 38. Splitting objects or using section garbage collection belongs to future size work.

## 3. Shared implementation

[Fixed operations](../../../compiler/05_backend/emit_llvm/fixed.php) reuse the generated builder operation names, ordinary runtime signatures, argument modes, native field adapters and common C++ renderer. The same lowered call produces the same symbol at both ends.

```php
$symbol = Fixed_Operations::runtime_symbol($step);
```

The ordinary emitter keeps its control flow, lifetime and exceptional cleanup. Only the request to emit a body is suppressed for a qualified symbol. For example, the field operation is recorded only when the package does not provide it.

```php
if (!isset($this->fixed[$symbol])) $this->runtime_calls[$name] ??= new Llvm_Field_Adapter($type, $operation);
```

Retained LLVM partitions compare profiles before reuse. Ordinary LLVM libraries carry the prebuilt support archive for integer failure edges even with scalar-only exports. No generic implementation or public constraint was added.

## 4. Verification

- [Installed tests](../../../compiler/tests/compiler_capabilities/element_eligibility/run.py) passed for both publishers crossed with both clients, 13 groups and 14 sanitizer executions per pairing. The fixed group exercises both builders, helper-unit edits, clean comparisons, no-op and restoration. Documents, exceptions, callable, enum and fixed groups require no application binding unit, adapter requests or native source inputs in LLVM. Missing operation in a repinned profile, missing support archive and stale pin were rejected by both publishers' clients.
- Each SDK reproduced 152/200 basic, 228/300 access, 128/132 composition and 192/198 composition plus access admissions. All 130 other rows per SDK stopped in preparation. No new eligibility is claimed.
- [Library tests](../../../compiler/tests/compiler_capabilities/libraries/generics.sh) passed six source/archive cases, 62 Element clients per backend, sanitizer rollback and incremental relinking. Sixteen nested sanitized library cases passed. A separate LLVM Integer-only library returned 42 through both installed clients of both SDKs.
- Focused CTest selection passed 39 of 41. Replayed both failures on the baseline. The JSON selector fixture asks for an unavailable sequence decoder for Customer::$Codes. The JSON native fixture passes whole results as parameters. Neither reaches the changed emission path. Review those fixtures and intended permissions separately.
- The style checker still reports existing findings. Comparing normalized diagnostics found no additions. No full-suite or release-readiness claim.

## Remaining frontend dependencies

A separate strace of the installed documents build counted 10 Clang driver invocations before and 9 after on a fresh output and qualification cache. The removed command compiled runtime_bindings.cpp. The remaining work included the C++ argument-order probe, compiling three IR units and linking. Identical no-op, changed output literal and restored literal needed 0, 2 and 1 driver invocations respectively on both versions. The restored object was reused. No change to production defaults or qualification policy.

The next inventory must still account for checkout adapters, typed JSON, callbacks, captures, authored behavior, structural dumps and other application-specific operations. Keep native runtime production, C++ application emission and Clang used as an IR driver distinct from invoking a C++ frontend during an LLVM application build.

## Timing and size

Installed documents client, LLVM-published runtime, dev002 x86-64, Clang 18.1.3, libc++, C++23, -O1, no debug symbols, one job, GNU ld 2.42, no PCH or LTO. Prebuilt archives were reused. Five alternating fresh-output builds after warmup, with a persistent qualification cache per configuration. Native times are medians. Main-unit Clang traces are single replays with nested times, not additive. Link is the Ninja link edge for C++ and link plus publication for LLVM.

| Measurement | C++ before → after | LLVM before → after |
|---|---:|---:|
| End to end, seconds | 1.52 → 1.53 | 1.30 → 0.99 |
| Native stage, ms | 1,351 → 1,355 | 1,124 → 816 |
| Qualification, ms | 3.94 → 3.90 | 581 → 585 |
| Main frontend, ms | 367 → 346 | IR input |
| Main optimizer / code generation, ms | 158 / 146 → 158 / 146 | 24.8 / 87.5 → 24.5 / 87.6 |
| Link, ms | 51 → 52 | 58.8 → 57.3 |
| No-op median of three, ms | 115.8 → 114.0 | 155.0 → 146.8 |
| Peak RSS, KiB | 131,756 → 131,760 | 124,928 → 113,408 |
| Generated C++ plus IR, bytes | 117,622 → 117,622 | 233,746 → 230,268 |
| Executable, bytes | 851,472 → 851,472 | 847,440 → 850,048 |
| Process including startup, ms | 1.089 → 1.111 | 1.046 → 1.138 |

LLVM object time changed from 179 to 175 ms. The combined C++ and plan stage fell from 301 to 2.8 ms. An early implementation increased C++ no-op time by about 36 ms by loading all lowering and LLVM emission for package checks. Loading only the signature and adapter definitions removed that regression. Executions checked stdout on every run. The process samples include launch and are too short to establish algorithm speed.

Lines added / changed / removed by paired diff hunks were 134 / 24 / 17 in the compiler including native support, 2 / 0 / 0 in the generator, 12 / 2 / 1 in runtime publication, 77 / 2 / 0 in tests and 19 / 0 / 0 in contracts. Planning includes the preceding audit and this report. Generated compiler publications are build artifacts.
