# R2-0 — Independent LLVM bootstrap and emitter audit

Doc Status: planning

Working tree at `1bac3fe76` plus RT-R3.2. [Runtime 2 direction](../../../runtime_2/README.md). Local Linux x86-64, LLVM 18. Audit only. No compatibility target for the old libraries, no new C++ runtime code approved.

## Decision

Keep one LLVM instruction emitter and one lowering pipeline. Start fresh at the target, service publication and link boundary. Give the compiler a minimal target contract before it has any installed library. Load ordinary authored exports only when they exist. Never silently try a previous SDK, synthesize a C++ adapter or weaken a checked operation. No new public runtime selector is needed for the initial internal test.

## What was measured

Used locally staged RT-R3.2 scalar and LLVM text packages, with checkout LLVM emitter and lowering sources matched to the stage (refreshed requirements.php). Fresh project builds used general_api and --ir-llvm at -O1. Inspected emitted .ll, recompiled raw IR with llc-18 -O0 -filetype=obj, compared nm -u on raw and actual build objects, read llvm-current/build.json and readelf -d. These probes are evidence of dependencies, not full suite qualification.

| Source or fixture | Observed result | Raw object requirements beyond application functions |
|---|---|---|
| return 0 | exit 0 | None |
| return add(10,12) with int arguments and result | exit 22 | scpp_scalar_exit |
| helper returns 2147483648 as entry result | exit 1, Entry return is outside native int range | scpp_scalar_exit |
| integer division helper, 44 / 2 | exit 22 | scpp_generic_integer_error, scpp_scalar_exit |
| same helper, 44 / 0 | exit 1, division_by_zero | Same as above before optimization |
| echo 42 then return 0 | 42 | scpp_output_int |
| new record, destructor echoes field | 7 | Exact owner create, require, drop, output and unwind |
| concatenate two literals through locals and echo | hello world | String bytes, copy, append, echo, drop and unwind |
| [Ownership fixture](../../../runtime_next/bootstrap/tests/owners.phs) | 192354466 | Direct and exact ownership including weak lock, output and unwind |
| [Byte fixture](../../../runtime_next/bootstrap/tests/bytes.phs) | 780780 | Inline64 grow, assign, replace, drop, failure, output and unwind |

The empty unit declared 29 external functions (27 buffer declarations) and used none. All ten link plans listed libscpp_llvm_support.a, independent.a and provider.a. Listing an archive does not mean all members are extracted. Ordinary add depended directly on libc++, libc++abi, libunwind, libm, libgcc_s and libc. After ownership imports the optimized ownership fixture also referenced operator delete and scpp::throw_empty_owner(). Counting only application C++ translation units misses these dependencies.

### Link isolation experiment

Relinked the unmodified optimized application objects with the system C driver and GNU ld, using a temporary symbol alias for the current no-argument entry. No SDK objects, helper archives or explicit C++ libraries. The empty program exited 0. A separate two-unit app exited 22. Both had only libc.so.6 in DT_NEEDED.

```php
// helper.phs
function add(int $a, int $b): int { return $a + $b; }
// main.phs
if (add(10, 12) === 22) { return 22; }
return 1;
```

```sh
clang -Wl,--defsym,main=scpp_scalar_entry bin/llvm-objects/*.o -o only
readelf -d only
```

The cross-unit call remained. Both entry exits were literal and did not need checked narrowing. Directly returning the calculated sum still requires the check. The alias is a diagnostic on this host. Generate a proper main for the real implementation. Both experiments still used a staged SDK to compile. They prove link independence for these cases only.

## Where the old runtime enters

| Boundary | Reuse | Change for the first independent build |
|---|---|---|
| Compiler boot | [Generated type registry and bindings](../../../compiler/boot.php#L95), normal type identity, metadata generator | [Bootstrap staging](../../../cmake/BootstrapCompiler.cmake) edits the old publication and consumes runtime.json, C++ templates and sequence headers. Establish compiler-owned scalar definitions and target facts using the same generator. Keep external library functions out of this catalog. Check generated dependencies from a clean tree. |
| Target | [Clang IR qualification](../../../compiler/host/llvm_qualification.php), driver identity, object and linker hashes | [Toolchain](../../../compiler/host/llvm_toolchain.php#L155) requires libc++ facts. Derive and verify the supported target triple, data layout and C ABI without the C++ layout probe. Include target and service identity in cache keys. |
| Preparation and lowering | Ordinary symbols, signatures, conversions, lifetime plans, [service recording](../../../compiler/05_backend/lowering/requirements.php) | Keep target services separate from installed library services. An absent capability must diagnose. Later replace C++ recipes for [constant tables](../../../compiler/05_backend/lowering/publication.php#L81), [cardinality](../../../compiler/05_backend/lowering/calls.php#L462) and [callable storage](../../../compiler/05_backend/lowering/callables.php#L42) as their operations enter scope. |
| LLVM | [Per-source publication](../../../compiler/05_backend/emit_llvm/program.php), [flow and cleanup](../../../compiler/05_backend/emit_llvm/control.php), direct scalar instructions, calls, [native ABI projections](../../../compiler/05_backend/emit_llvm/native_abi.php) and descriptor forwarding | Bind a target entry and checked failure operations. Use [existing use-site recording](../../../compiler/05_backend/emit_llvm/unit.php#L82). Avoid unused declarations where practical. The independent emitter already rejects outstanding C++ recipes. Keep that check. |
| Packaging | Existing immutable outputs, retained source tracking, dependency invalidation, pin verification, link plan and object reuse | [Bootstrap package](../../../compiler/host/bootstrap_sdk.php) requires headers and three archives even before text. Start without a package. Later derive library interfaces from authored declarations and qualify only required physical services. |
| Physical services | Ownership timing, destructor callbacks, scope exit and exceptional cleanup, existing safety tests | [Ownership imports](../../../runtime_next/bootstrap/primitives.py) compile C++ to LLVM. [String bridge](../../../runtime_next/string/bridge.inc) has native algorithms. [Generic lifetime](../../../compiler/05_backend/emit_llvm/generics.php) uses concrete descriptor offsets. Reuse semantics, review physical layouts and transitive symbols before admission. |

## Proposed R2-1 gates

1. Clean compiler bootstrap. Build the minimum catalog and target contract with runtime/ and runtime_next/ absent, no copied legacy publication or prebuilt SDK. Use Linux x86-64 and normal C startup first. Allow compiler-host tooling independently of target code. Record all inputs.
2. Emit a real entry, link the empty and cross-unit probes, then the computed exit. Check signed native int range before narrowing. Exercise the out-of-range diagnostic. Checkpoint on clean and incremental object reuse, zero project runtime archives, no C++ frontend jobs and no C++ target dependency.
3. Exercise checked division, remainder and narrowing plus ordered failure/output. For this closed scalar subset, an uncaught failure can report static bytes through libc and return failure via a terminal path only when there are no live cleanups or handlers. Reject unsupported cases explicitly. Keep integer formatting outside the minimal gate if it requires a new library facility.
4. Verify missing-service diagnostics, recovery, changed helper bodies, clean equivalence, target mismatch and the installed build outside the source tree. Audit emitted IR, actual objects, link inputs and final dynamic dependencies. Run authoritative validation on dev002.

Before enabling managed values, settle the unwind ABI. Existing invokes and landing pads use __gxx_personality_v0 and _Unwind_Resume. Options include a declared external platform unwinder with a qualified exception protocol or explicit failure propagation. The latter affects ordinary signatures, generic calls and cleanup. Avoid committing to it during the scalar pilot. Never terminate through a live scope to avoid cleanup.

Later specialize the work by capability. Introduce allocation and checked dense byte storage before string construction. General managed descriptors and ownership can follow independently when required. Reuse authored algorithms and tests after their dependencies qualify. No second compiler, new public syntax, old ABI compatibility or production switch is required by this investigation.
