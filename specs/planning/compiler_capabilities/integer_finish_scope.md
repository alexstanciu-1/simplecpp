# Signed and unsigned integer finish scope

Doc Status: planning

Reviewed: 2026-12-14 · `v0.2/develop-php` at `e396534cd`

[Integer correction tracker](integer_scalar_progress.md) · [Numeric operator audit](numeric_operators_audit.md)

## What is already in place

| Area | Verified scope |
|---|---|
| Active arithmetic types | Signed int8, int16, int32, and int64, and unsigned uint8, uint16, and uint32. `int` and `byte` are core aliases for int64 and uint8. The other widths require the numeric module in source. |
| Storage and conversions | Shared integer representation for local values, casts, ordinary by-value arguments and returns. Optional-width literal namespace globals and static fields, supported instance-field compounds and updates, and exact reference binding have focused coverage. |
| Operators | Generated family rules and prepared execution for ordinary numeric operators and compound promotion. The common path preserves checks, conversion permissions, and write-back. The two retained generated operand-pair branches are the existing Python mixed int64/float64 true-division cases. |
| Compact enums | Generated storage candidates select a private width from case extrema. Fixed source backing, nominal identity and string ordinals have regression coverage. |
| Published uint64 transport | Existing typed value boundaries preserve the unsigned range when the runtime publishes uint64. This is the current storage and call contract. |

[Optional integer contract](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14)
· [Operator verification](numeric_operators_audit.md#implementation-evidence)
· [Enum guide](../../../compiler/docs/enums.md)
· [uint64 transport contract](../../datetime_module.md#general-source-api)

## Proposed closeout for the current PHP compiler surface

| Slice | Work to finish | Acceptance |
|---|---|---|
| **1. Integer selector leaves** | Use generated representation facts for scalar and nullable integer projections. Selector lowering still checks concrete widths and its shared header emitter derives signedness from a type-name prefix. Keep leaf admission with selector preparation. | C++ and LLVM agree on signed minima, unsigned maxima through `UINT64_MAX`, present nullable zero and absent null. Preserve native field layout and published visitor values. [Selector lowering](../../../compiler/05_backend/lowering/selectors.php#L120) · [Native fixture](../../../compiler/tests/fixtures/lowered_ir/selector_widths/check.cpp) |
| **2. Published collection and storage boundaries** | Review the remaining hash-key, indexed write and record/layout checks against the generated word representation. Remove duplicate classification where an admitted consumer asks the same representation question. Keep key identity, provider specialization, storage shape and exact native ABI as separate contracts. Trace generator frames and joined workers where an integer crosses their existing storage boundaries. | Existing published key and element specializations preserve exact values and write behavior. Any admission/lowering mismatch in a supported path has a focused reproducer and resolution. A use needing a new collection specialization, frame contract or worker transport gets a separate decision. [Key classification](../../../compiler/05_backend/lowering/declarations.php#L881) · [Hash lowering](../../../compiler/05_backend/lowering/hashes.php#L761) · [Generator words](../../../compiler/05_backend/lowering/generator_words.php#L130) · [Joined segments](../../../compiler/05_backend/lowering/parallel.php#L109) |
| **3. Registration and publication** | Review PHP bootstrap imports, build byproducts and binding lists against the generated inventory. Keep deliberate source admission and exact ABI names explicit. Trace the core-only generator fixture's uint64 text-helper warnings to the owning publication requirement. | Core-only and default publications generate and boot. Numeric-module availability still gates source use. The fixture has a clean, valid publication for its selected helpers, or a specific diagnostic where the publication is genuinely invalid. [Bootstrap](../../../compiler/boot.php#L91) · [CMake publication](../../../CMakeLists.txt#L200) · [Warning evidence](integer_scalar_audit.md#validation-evidence) |
| **4. Closeout verification** | Collect the existing regressions as a signed/unsigned capability matrix by flavor, storage boundary and backend. Verify remaining supported paths and record intentional exclusions and specializations. Recount removed dispatch and run the prescribed dev002 build and suite. | Cover signed/unsigned extrema, checked failures and successful-only writes, exact references and keys, one-evaluation where required, and incremental edit/deletion/recovery against fresh output. Cover published native ABI and both C++ and LLVM where supported. Record reproducible verification and any explicitly deferred item. [Validation rules](../../../AGENTS.md#validation) |

This closes the current PHP compiler surface for the seven active arithmetic
widths and existing uint64 transport. Native compiler mirror parity is a
separate porting deliverable. The current PHS scalar descriptor renderer
explicitly selects int64, bool and string. Generated descriptor coverage alone
would still need native preparation, lowering and execution proof.
[PHS descriptor renderer](../../../tools/api_generator/php/render_compiler_phs.php#L7)

## uint64 is deferred

The closeout covers the seven active arithmetic widths and preserves existing
published uint64 transport for compatibility, including typed storage,
parameters and returns. New uint64 arithmetic, casts, source literals, and
constant evaluation are deferred because of the PHP bootstrap's integer
limits. Today the bootstrap deliberately
rejects mixed unsigned operations that need the uint64 execution domain,
including arithmetic, binary bitwise operations, ordinary comparisons,
three-way comparison and their applicable compound forms. Signed with uint64
arithmetic remains rejected under the agreed numeric policy. Exact comparison
across signedness has its own contract and must handle negative signed inputs
and unsigned values above `INT64_MAX`.
[Compiler activation boundary](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14)
· [Numeric domain policy](../../numeric_module.md#integer-arithmetic-and-comparison)

A later uint64 activation track would cover:

1. Agree source availability and the same-type and mixed-unsigned operation
   matrix. Carry values above `INT64_MAX` exactly through locals, calls,
   returns, native adapters and supported writes.
2. Admit generated uint64 arithmetic, applicable unary/updates, bitwise and
   checked shifts. Validate the full shift count before any narrowing and
   keep checked compound write-back.
3. Implement exact ordinary comparison and three-way comparison with the
   signed/unsigned boundary represented in the operation contract. Keep
   strict identity independent of numeric promotion.
4. Verify explicit checked conversions, signed-boundary and unsigned-maximum
   cases, the existing floating and assignment permissions, and equivalent
   C++/LLVM transport. Let upper-range host constant evaluation report
   unavailable and keep runtime checks where the source permits runtime work.

Full PHP-side uint64 constant evaluation is already deferred to v0.3. Full-range
unsigned source literals and any expansion of mandatory compile-time contexts
require separate decisions. The existing int64 literal contract stays in force
during an execution-only activation.
[Constant-evaluation boundary](../uint64_constant_evaluation_debt.md)

**Proposed goal order.** Finish selectors, published representation boundaries,
and publication cleanup, then run closeout verification. Preserve existing
source admissions and native ABIs for supported types. Record any newly
discovered gap that requires a source-contract change for separate review.

## Closeout evidence

| Slice | Result |
|---|---|
| Integer selector leaves | Selector lowering records the native integer type and unsignedness from generated facts. The shared header uses those facts for JSON and row visitors. C++ and LLVM native checks passed for signed minima, unsigned maxima through `UINT64_MAX`, present nullable zero, and absent null. [Selector fixture](../../../compiler/tests/fixtures/lowered_ir/selector_widths/check.cpp) |
| Published collection and storage boundaries | Exact enum and narrow vector layouts use the same integer layout query. Hash keys and integer-backed enum lookup reuse word representation. Record slots and joined-worker scalar value grants use that representation where already admitted. Existing key specializations, exact runtime bindings, generator-frame limits, and indexed-write contracts retain their own rules. A native PHP fixture exercises two distinct published uint64 hash keys, including one above `INT64_MAX`, through an ordinary value call. [Layout and word queries](../../../compiler/05_backend/lowering/declarations.php#L850) · [Unsigned key fixture](../../../compiler/tests/optional_integers.php) |
| Registration and publication | PHP bootstrap consumes the generated registry's descriptor includes. CMake tracks the publication entry points and inventory. With a default scratch publication, removing the int16 descriptor caused the publication check to restore it byte for byte. A core-only scratch bootstrap resolved int64 and byte and prepared arithmetic. A native-only text helper with a missing compiler signature descriptor stays out of the compiler bindings. The core-only generator fixture passes without the uint64 lookup warnings, while the production stable hash fixture passes. [Publication guide](../../../compiler/docs/generated_lowering.md#generation-and-verification) |
| Verification | Sixteen focused CTest checks passed. Standalone native runs covered both selector backends and the C++, PHP and JS integer value-call recovery fixtures. Other focused runs checked joined workers and retained key handling. The full dev002 build and test matrix could not run from this workspace because the validation hostname did not resolve. |

## Remaining boundaries by area

| Area | Remaining boundary |
|---|---|
| Operators | Mixed unsigned operations that require a uint64 execution domain stay deferred. The retained Python int64/float64 true-division cases express an existing flavor rule. |
| Casts and conversions | uint64 casts and constant evaluation remain deferred. Existing published uint64 transport remains supported. Full-range unsigned source literals are also deferred. |
| Calls | Ordinary by-value arguments and returns, defaults, and exact reference binding have focused coverage. Callback, generator, and async signatures retain their existing admission and ABI limits. |
| Storage, access, and lifetime | Narrow indexed arithmetic and updates still need a decision about admission and lowering. The nullable-string hash signature failure predates the closeout. Both have reproducers below. |
| Control structures | The closeout review prepared and emitted a uint32 maximum `switch` and an int16 minimum `match` with exact-type constants. Untyped labels correctly rejected. These additional probes stopped at emission. The full dev002 matrix is outstanding. |
| Declarations and binding | The PHP bootstrap uses generated registration, alias and module-availability facts. The native PHS compiler's integer behavior and descriptor parity remain a separate deliverable. |

### Findings for separate review

- **Narrow indexed arithmetic and updates.** With the numeric module selected,
  `$a vector<uint16>=[13]; $a[0]+=1;` and `$a[0]++;` pass preparation and
  fail scalar lowering. The same applies to
  `$a hash<uint16,string>=["a"=>13]; $a["a"]+=1;`. Ordinary reads and
  assignments on these collections emit successfully, and `vector<int>`
  increment emits. Resolving this mismatch requires a decision on the
  fixed-width indexed compound boundary. The closeout preserves the existing
  behavior.
  [Evaluation contract](../../expression_evaluation.md#compound-updates--2026-10-10)
  · [Indexed lowering](../../../compiler/05_backend/lowering/collections.php#L573)
- **Nullable-string key signature.** The broad `compiler_lowered_ir_hash_nested_fields`
  fixture stops at line 156 of its source on `edit_digests(hash<?string,string>)`.
  The same unsupported-signature result was reproduced from a fresh publication
  at baseline `e396534cd`. The dedicated uint64-key regression exercises the
  transport path independently.
  [Baseline fixture](../../../compiler/tests/fixtures/lowered_ir/hash_nested_fields/main.phs#L156)
