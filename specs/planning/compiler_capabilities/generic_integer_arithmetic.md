# G3 audit — Integer arithmetic in shared generic bodies

Doc Status: planning

Baseline `80924f054` after G2B.3. The initial audit below predates the [contract change](../../metaprogramming_contract.md#L79). See the [implementation results](#g31g37-results) for current behavior.

## Two useful proofs

```php
function add_ten<T>(T $x):int where T: Integer {
    return $x + 10;
}

function add_ten_as<T>(T $x):T where T: Integer {
    return $x + 10;
}
```

The first proves that a universal operation can use one shared implementation. The second proves that the same calculation can honor a destination that varies by binding. Also exercise the second as `$x += 10; return $x;` on a by-value parameter. Compound assignment is a statement. No new assignment expression is needed.

| Input | Return the calculation as int | Return as T or write back with += 10 | Return $x + (T)10 as T |
|---|---:|---|---|
| int8 117 | 127 | 127 | 127 |
| int8 118 | 128 | checked conversion fails | same-width result conversion |
| byte 250 | 260 | checked conversion fails | 4 |
| uint32 4294967295 | 4294967305 | checked conversion fails | 9 |

These are predictions from the concrete rules and emitted code, not generic runtime measurements. The literal is int64. Each current member combined with int64 calculates in int64. Casting the literal to T changes the operand pair to T and T. Same-type arithmetic restores the selected width **before** the next operation. A wider destination does not undo that step. Keep native [overflow limits](../../../compiler/docs/arithmetic.md) and check zero divisors. Do not prescribe a result for signed native overflow.

## What was checked

Local PHP-flavor scratch modules enabled numeric and called a constrained function through a concrete int8 caller. Compared 13 body/return variations with ordinary functions for int8, int16, int32, int, byte, uint16 and uint32. Ran preparation, lowering and both emitters in default mode and with shared generics and inline visibility enabled. Admission agreed across modes. No native execution or performance runs in this audit.

| Body or expression | Symbolic T | Concrete controls |
|---|---|---|
| Return x, including parenthesized x | accepted | accepted |
| Return x + 10 as int or T, or x + x as int | binary preparation rejects | accepted |
| x += 10 then return x | compound preparation rejects | accepted |
| Initialize a T local from 10 or cast x to int | conversion preparation rejects | accepted |
| Cast 10 to T in addition or compound assignment | parser does not recognize binder cast | accepted |
| Return a compound assignment directly | parser rejects | parser rejects |

Concrete int8 output shows an int64 addition and a separate checked return conversion when returning int8. LLVM used numeric and conversion adapters for this case. With two int8 operands the emitted C++ restores int8 directly. The [active scalar contract](../../compiler_scalars_v0_2.md#L17), [registry](../../../compiler/generated/types/registry.php#L366) and [eligibility matrix](../../../compiler/tests/compiler_capabilities/generic_capabilities/matrix.php#L25) agree that byte aliases uint8. The [numeric module byte section](../../numeric_module.md#L47) instead separates them and excludes arithmetic. Reconcile this documentation conflict before using it as a generic oracle. Preserve current PHP compiler behavior.

## Reuse and gaps

1. [Binder admission](../../../compiler/04_analyze/prepare/generics.php#L445) already uses the generated arithmetic family and passes promises through forwarding. Integer implies Element, Movable, DefaultConstructible and Equatable. Keep enums, uint64, bool, floats and carriers outside. Element alone grants no arithmetic. [Symbolic binary handling](../../../compiler/04_analyze/prepare/generics.php#L48) exposes same-binder strict identity and its complement.
2. [Integer metadata](../../../runtime/metadata/runtime.json#L2209) and the [generator](../../../tools/api_generator/php/compiler_families.php#L105) own arithmetic groups, promotion and checked compound rules. Derive and validate symbolic rules against every admitted substitution during generation. Distinguish same binder, binder with int64 in either order, and unrelated binders. Never infer that two independent Integer parameters have the same type. Mixed unsigned widths can select a different domain. Defer pairs without a supported uniform rule. Revalidate if the family grows.
3. [Cast lookahead](../../../compiler/03_parse/parser.php#L1654) relies on registered types. A scoped binder cast needs disambiguation from parentheses and calls, plus a prepared conversion proof. It can be staged separately. Substitution cannot rescue a rejected symbolic body.
4. [Shared selection](../../../compiler/04_analyze/prepare/shared_generics.php#L155) accepts a single copy, literal or exact forwarding return. Extend the prepared plan with typed operations, operands, result domain, conversions, failure and local write-back where needed. Keep evaluation order and worker eligibility explicit. Use one plan in opaque and visible bodies. Preserve the specialized reference and fallback for admitted bodies outside the shared subset.
5. The [private descriptor](../../../compiler/05_backend/native/generic_storage.hpp) describes storage. The [LLVM projection](../../../compiler/05_backend/emit_llvm/generics.php#L10) uses eight bytes for word transport. Stride cannot tell int8 from uint32. For normalized inputs the first proof needs no runtime integer facts. Verify normalization for values, borrows and forwarding. For T destinations and same-width calculations forward only required static width and signedness facts, deriving bounds and normalization from them. Preserve error identities and exception cleanup. Avoid per-operator function pointers, per-type bodies and a larger universal lifetime descriptor.
6. Reuse [numeric lowering](../../../compiler/05_backend/lowering/numeric.php#L324) semantics and word operations where equivalent. The existing word opcode map alone cannot implement division, remainder or checked narrowing. Keep generic emitters from becoming separate numeric policy owners. Include operations, literals, conversion policy and forwarded requirements in visibility costs and fingerprints.

## Proposed sequence for review

| Slice | Work |
|---|---|
| G3.1 | Reconcile byte documentation and specify supported operand shapes, result types, checks and exclusions. |
| G3.2 | Validate family-wide rules from metadata and prepare symbolic arithmetic and destination conversions. |
| G3.3 | Share promoted calculations for +, -, *, / and % with int64 in both operand orders. Check failures through both backends. |
| G3.4 | Add demand-driven integer facts, checked T returns and the corresponding compound family on by-value parameters. |
| G3.5 | Cover same-binder arithmetic and scoped integer casts, including typed literals and enclosing operations. |
| G3.6 | Verify forwarding, fallback, worker restrictions, visibility and incremental edits to literal, operator and return policy. |
| G3.7 | Compare all seven bindings against concrete controls on dev002, including boundaries, negative diagnostics, zero divisors and caught failures. Count bodies, adapters and descriptor facts. Compare compilation, runtime, IR and binary size in specialized, shared opaque and visible modes on both backends. |

Keep the pilot bounded. Independent T and U, numeric unions, new constraints, automatic inference and a new public ABI need separate agreement. No special treatment for an example name, parameter spelling or literal value.

## G3.1–G3.7 results

The active PHP compiler now accepts all three add-ten forms above and the corresponding compound statement followed by return. Specialization stays the default. Sharing and cross-unit visibility still use the G2B switches. No new public ABI or constraint was introduced.

- **G3.1–2.** The active byte contract agrees with the scalar registry. The generator intersects the normalized same-type arithmetic and both int64 promotion directions across eligible providers. Compound availability stays independent. The generator also derives the common nonnegative literal limit. On this publication that limit is 127. Scoped casts resolve through the current function during symbolic and concrete preparation.
- **G3.3–5.** A prepared summary records ordered parameter reads, literals, arithmetic, range checks and width restoration. Both emitters consume the same summary. A promoted leaf needs no integer descriptor. Where a range is needed, a private constant extends the ordinary descriptor with two 64-bit bounds derived from the canonical integer layout. The lifetime prefix and per-value storage are unchanged. The bounds support both checked narrowing and same-width restoration. LLVM calls a native exception helper only on failure. There are no arithmetic function pointers.
- **G3.6.** Forwarded range requirements travel through the settled graph. They are part of call invalidation even if an existing copy already required the same descriptor position. Visible bodies include ordered steps in equality and budget accounting. The expanded [incremental fixture](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) compares resident and clean output across 27 states per backend, including edits, deletion, rejection and recovery. Opaque, visible and forced-inline runs passed locally.
- **G3.7.** [Grouped fixture](../../../compiler/tests/compiler_capabilities/generic_integer/cases.php) and [runner](../../../compiler/tests/compiler_capabilities/generic_integer/run.sh) exercise the five operators across seven integer bindings, both operand orders with int64 literals, same-binder inputs, compound forms, typed and dynamic conversions, const borrows, a worker, forwarding and deliberate fallback. The generated applications stay in scratch storage.

### Scope and failure behavior

The shared subset covers pure integer return expressions and one local by-value compound statement immediately returning that same parameter. Other admitted bodies still specialize. A literal outside the universally proven interval retains concrete substitution for its compile-time range diagnostic. Independent binders, mixed floating arithmetic, automatic constraint inference and writable reference parameters in the shared convention remain outside this pilot. Integer promotion does not add a signed overflow guarantee.

The grouped run has 231 ordinary assertions before boundary and worker checks. Each of the eight backend/policy combinations additionally runs five failing invocations. These native errors reach the entry boundary. The harness asserts exit status 1, exact diagnostic and the value printed during finally cleanup. The expected failures cover three range errors and both zero-divisor errors. Each shared build checks 34 strong algorithm definitions. One explicit multi-statement fallback accounts for seven specialized instances. This fixture is broader than the five-algorithm benchmark below.

On dev002 the libc++ exception allocation and libc++abi deallocation trigger the ASan allocator mismatch diagnostic even on the specialized control. The grouped run used `ASAN_OPTIONS=alloc_dealloc_mismatch=0` for that toolchain. Address and undefined behavior instrumentation otherwise stayed enabled, with address instrumentation on emitted LLVM. The existing generic capability and shared lifetime suites also passed at -O2 without that override.

The capability matrix passed 161 admission checks and 16 storage checks with 7 of 43 Integer providers. The final default dev002 CTest run passed 962/990. The 28 failing names matched G2B.3 exactly. The generator test caught an early regression in reduced catalogs. Deriving the intersection after normalization fixed it. Local PHP lint and whitespace checks passed. The mechanical style checker still reports 376 findings, the prior count.

### Split benchmark

[All medians, counts and sizes](generic_integer_dev002.csv). Run `python3 -B experiments/generic_visibility/integer.py /tmp/new-directory` from the repository root with the dev002 Clang environment and built runtime. Three source units, Clang -O2, no ThinLTO. Five algorithms across seven bindings, with nine separately compiled driver entry points. Inputs cycle through 0..127. Every driver validates its sum. These are successful calls, including a checked byte destination. The failure paths are verified separately. Medians use seven fresh PHP processes, five sequential native builds and fifteen execution samples of 250,000 calls each. PHP wall includes startup. Native time includes linking. Optimized IR is summed textual Clang output for emitted sources. Binary sizes include linked runtime code.

| Backend and policy | PHP wall ms | Lower + emit ms | Native ms | Emitted bytes | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|---:|
| C++ specialized | 125.66 | 4.21 | 184.06 | 26,681 | 39,624 | 640,192 |
| C++ opaque | 120.87 | 2.44 | 182.44 | 13,838 | 40,307 | 641,336 |
| C++ visible | 118.51 | 2.39 | 199.31 | 16,298 | 40,023 | 641,992 |
| C++ inline | 119.00 | 2.47 | 198.71 | 16,453 | 38,236 | 641,792 |
| LLVM specialized | 125.04 | 4.09 | 197.48 | 37,467 | 45,490 | 647,488 |
| LLVM opaque | 121.63 | 2.45 | 135.30 | 11,877 | 17,483 | 646,896 |
| LLVM visible | 118.96 | 2.40 | 151.97 | 14,672 | 17,985 | 645,680 |
| LLVM inline | 117.09 | 2.37 | 136.43 | 14,737 | 20,227 | 644,880 |

| Median ns/call | C++ specialized | C++ inline | LLVM specialized | LLVM inline |
|---|---:|---:|---:|---:|
| Ordinary int + 10 | 1.790 | 1.790 | 1.790 | 1.790 |
| Promoted int | 2.147 | 1.789 | 2.147 | 1.789 |
| Promoted byte | 3.237 | 2.881 | 4.672 | 2.879 |
| Checked byte return | 4.671 | 3.237 | 7.912 | 2.864 |
| Byte compound | 4.668 | 2.881 | 6.820 | 3.238 |
| Typed byte arithmetic | 3.238 | 2.863 | 4.669 | 2.863 |
| Forwarded checked byte | 5.027 | 2.879 | 8.267 | 3.237 |

Each backend went from 35 concrete implementations to five canonical shared definitions. Optimized drivers retained eight direct shared calls with opaque bodies, one with ordinary visibility and zero with selective inlining. The remaining call under ordinary visibility was forwarding, taking 9.34 ns in C++ and 9.72 ns in LLVM. Shared inline saved 2,608 stripped bytes on LLVM and added 1,600 on C++. C++ native build time also increased by about 8%. Keep the existing default while evaluating more workloads and incremental fan-out. A measurement near the ordinary driver floor establishes parity only for this probe.
