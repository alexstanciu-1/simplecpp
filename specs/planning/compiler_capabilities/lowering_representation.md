# Carrier representation in shared lowering

Doc Status: planning

Goal 1C compared with `649561d9f`, following the [composition audit](carrier_composition_audit.md).

## Decision boundary

Preparation authorizes the operation and records the access and proof for this occurrence.
For example, `isset` needs ordinary presence, and a present zero can still be false.
Result success and sentinel tests keep their own meaning.
[Shared lowering](../../../compiler/05_backend/lowering/carriers.php) classifies the canonical
definition and materializes the operand once. Slots and signatures keep exact layout names.
The physical choices cover split words, nullable text, aggregates, native scalar wrappers,
integer and text results, owner handles and exceptions. The existing ABI and admission set stay fixed.

Only stable carrier classifications use weak keys. Owner ancestry can change during
incremental relinking. Presence proofs, transfer modes and cleanup obligations depend on the use.
None of those decisions belong in the cache. Aggregate presence reuses the already bound field.

## Measurements

The same expanded [value storage fixture](../../../compiler/tests/compiler_capabilities/value_storage.phs)
on both revisions gave these results. The classifier counts came from a separate instrumented run.

| Observation | Goal 1B | Goal 1C |
|---|---:|---:|
| Canonical carrier queries reaching the cache / classifier executions | unavailable | 319 / 12 |
| PHP bytes after loading scalar lowering | 22,105,472 | 22,101,752 |
| Retained bytes for warmed lowering including IR | 1,230,384 | 1,227,600 |
| LLVM getelementptr instructions before optimization | 1,298 | 1,279 |
| LLVM call and invoke sites before optimization | 3,009 | 3,009 |
| LLVM getelementptr instructions after O2 | 355 | 355 |
| LLVM call and invoke sites after O2 | 2,749 | 2,749 |

PHP 8.5 ran with Xdebug off and equal-length checkout paths. The retained deltas were
stable over three runs after collection. Eight preparation probes had unchanged visit
counts and retained bytes. LLVM 18 O2 output matched after stripping names. These are
compiler and IR observations. Runtime speed was not measured.

Across the same 18 handwritten implementation files, built-in singleton and concrete
type checks fell from 520 to 490, and all instanceof sites from 1,909 to 1,890.
These counts overlap. PHP if and elseif tokens fell from 2,414 to 2,408, spaced ternaries
rose from 506 to 513 and match counts stayed at 63. Generated dispatch was unchanged.
The new shared machinery increases source size. The gain is a single layout policy.

## Verification

- All 46 concrete generated carrier classifications agreed with the previous layout queries.
- The 98-case C++ emission probe retained 78 emissions and 20 preparation rejections.
  The selected 26 modules emitted on both backends. These probes measure admission and emission.
- The expanded grouped fixture ran on C++ and LLVM. The [incremental test](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php)
  checks layout changes, recovery and release of old definitions.
- On dev002 all 21 capability tests passed. The default preset with 24 jobs passed 947 of 972
  with the same 25 failing names as Goal 1B. Value storage took 3.33 seconds in parallel
  and 1.71 seconds in isolation, so it remains in the default suite.

## Payload delegation before generalized results

| Form | What can delegate | What stays with the outer value |
|---|---|---|
| Nullable | Admitted payload operations and truth of a present value | Absence, extraction policy, presence and coalescing |
| Shared, including ordinary classes | Field and method resolution on a borrowed record | Handle presence, identity, retention and receiver lifetime |
| Unique | Field and safe method resolution on a borrowed record | Move, exclusivity and borrow validity across effects |
| Weak | A successful lock provides a shared receiver | Explicit lock and expiry. Direct member access stays unavailable |
| Inline value of a class | The canonical record supplies its members and visibility | Inline construction, field-dependent copying and destruction |

The existing [presence query](../../../compiler/types/definition.php) still enumerates
admitted payload categories. Receiver selection and [operator extraction](../../../compiler/types/carrier.php)
also have separate entry points. Review these by operation before expanding results.
Keep an operation on the whole value when it observes state or transfers ownership.
For payload operations establish a checked or proven access, or a valid borrow, then
ask the payload once. Preserve explicit lock requirements and rejection cases.
