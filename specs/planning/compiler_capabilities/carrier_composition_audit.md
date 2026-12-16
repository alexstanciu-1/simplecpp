# Goal 1B — Nullable and ownership composition

Doc Status: planning

The [implementation review](#implementation-review) compares Goal 1B with
`a8b387cc9`. The original audit below describes that revision relative to
`c8dfffe4b` on 2026-12-16. Scope covers nullable scalars, strings,
enums and inline records, explicit shared, weak and unique handles and
ordinary shared classes. Vectors, hashes, mixed and dynamic are deferred.
Generalized results await review.

## Original finding — Source copy regression

The [Copyable contract](../../type_use_modifiers.md#authored-generic-free-functions)
requires source-level copy evidence. The following PHP-flavor program ran on
both backends at the baseline and printed `DDD`. Current preparation rejects
the call with `Generic argument must satisfy Copyable: R`.

```php
struct D {
    public float $n = 2.0;
    public function __destruct() { echo "D"; }
}
struct R { public D $d; }
function identity<T>(T $x): T where T: Copyable { return $x; }
$a R;
$b = identity($a);
return 0;
```

On the current revision, replacing the call with `$b R = $a;` executes and
prints `DD` on both backends. Keeping the generic call and changing the
field to `int $n = 2` prints `DDD` on both. Passing a named empty
`shared<R>` through identity also executes on both. The latter checks
handle admission only.

[Record copy](../../../compiler/types/struct.php#L505) falls back to
`STAGE` when native copy evidence is unknown. A float has source copy
support but unreported native recipe evidence. [Composition](../../../compiler/types/definition.php#L117)
clears staging for a nested authored destructor because replacement needs
additional guards. These two independent facts accidentally disable generic
copy. [Direct local initialization](../../../compiler/types/definition.php#L1260)
can still use ordinary conversion. This is a regression in the new
capability derivation, independent of shared ownership.

**First proposed correction.** Derive source copy construction independently
from native recipe evidence and staged replacement. Fold base, member and
possible active-case source operations during binding. An explicitly
move-only member blocks copy. Preserve unknown evidence while a declaration
is pending and recheck when settled. Use the same settled answer in generic
constraints, direct copies and nullable copy. Keep cleanup accessibility
and whether an occurrence may move as separate checks. Do not repair this
by marking every unknown type copyable or enabling unsafe staged writes.

## Handle copying and payload copying

| Value | Copying the value | Observing presence | Obtaining the payload |
|---|---|---|---|
| Nullable inline T | Copy the payload only if present. Static permission still depends on T. | Read the presence state without extraction | Check presence or use a valid proof. Borrow or copy as the operation requires. |
| Explicit shared or ordinary class | Retain the same allocation | Check the strong slot. A required class boundary enforces presence. | Borrow the selected object while retaining the necessary lifetime. |
| Weak | Copy the observer without retaining the object | Empty and expired differ. No direct truth or isset. | Explicit lock obtains a shared handle that may be empty. |
| Unique | Copy prohibited. Named ownership transfer requires move. | Check the strong slot without consuming it | Borrow with invalidation checks or transfer through an authorized use. |

A noncopyable object can safely have multiple references when its contract
permits shared ownership. All observers see the same mutations. Exclusive
access, thread safety and permission to duplicate the object are separate
properties. Today's [owner formation](../../../compiler/types/resolution.php#L239)
and [unique field restriction](../../../compiler/types/struct.php#L414)
limit the available examples. The R regression is **not** evidence of a
genuinely noncopyable object. Do not grant shared ownership to every type
merely because its handle would be copyable.

A separate runtime probe allocated a struct with a destructor, copied a
shared handle through a by-value function, wrote 9 through the returned
handle and read 9 through the original. A weak observer locked after the
first reset and expired after the last. Moving an independent unique
owner emptied its source. C++ and LLVM each printed `DD` for two allocations
and returned zero.

## Remaining checks and proposed owners

| Stage and area | Current implementation | Recommendation |
|---|---|---|
| Parsing and binding | [Written modifiers](../../../compiler/types/resolution.php#L239) select bare record, default class and explicit owner identities. [Optional resolution](../../../compiler/types/resolution.php#L289) distinguishes explicit handles from required classes. | Preserve written syntax, declaration identity, aliases, scope watches and flavor restrictions. Centralize which storage choices a declaration offers. A generic copy bit cannot authorize a new spelling. |
| Formation | [Nullable factory](../../../compiler/types/resolution.php#L306) dispatches on record, class, exception, enum and generated specializations. [Existing modifiers](../../../compiler/types/definition.php#L730) expose payload, mode and absence. | Query a canonical optional representation once. Keep provider availability, layout readiness, accessible destruction and rejection of nested modifiers. Explicit handles remain empty-capable. No second presence bit for classes. |
| Construction and lifetime | [Record folding](../../../compiler/types/struct.php#L276), [nullable evidence](../../../compiler/types/carrier.php#L24) and [handle facts](../../../compiler/types/struct.php#L1059) already share the model. | Keep one layout walk. Distinguish source copy, staged commit, native guarantees and live-member cleanup. Never recurse through an owner to derive handle copy. |
| Operators and conditions | [isset admission](../../../compiler/04_analyze/prepare/prepare.php#L2673), [isset lowering](../../../compiler/05_backend/lowering/expressions.php#L186), [comparison](../../../compiler/05_backend/lowering/carriers.php#L488) and [truth](../../../compiler/05_backend/lowering/selection.php#L142) route independently. | Share one prepared presence observation across admitted isset, strict null comparisons and coalescing tests. Preserve both operand effects, inversion, and one evaluation. Ordinary truth still delegates to the value. Weak stays lock-only. |
| Selection and control | [Ternary](../../../compiler/04_analyze/prepare/prepare.php#L2095), [match](../../../compiler/04_analyze/prepare/prepare.php#L840) and [coalescing](../../../compiler/04_analyze/prepare/prepare.php#L2729) inspect strong, weak and unique classes. | Share the common payload or view calculation for compatible arms, then prepare a transfer for each reachable arm. Preserve lazy evaluation, requiredness, explicit unique moves, unselected source validity and throw arms. Keep presence distinct from truth in short ternary. |
| Casts and conversions | [Shared view conversion](../../../compiler/types/struct.php#L1320) already selects identity, view, require or empty. Unique and weak have different permitted views. | Factor common ancestry and requiredness checks. Keep interface projection, polymorphic deletion safety, explicit lock and move rules. No implicit ownership conversion. |
| Calls, assignments and returns | [Slot conversion](../../../compiler/05_backend/lowering/owners.php#L363) and [argument conversion](../../../compiler/05_backend/lowering/calls.php#L841) overlap. [Snapshots](../../../compiler/05_backend/lowering/owners.php#L320) already arm cleanup before a required-owner check. | Prepare transfer intent and presence requirement once. Share the common conversion subset. Calls retain extra ABI layout and interface checks. Preserve receiver selection, RHS order and failure before replacement. |
| Access and cleanup | [Unique borrowing](../../../compiler/04_analyze/prepare/prepare.php#L1779), [owner reads](../../../compiler/05_backend/lowering/owners.php#L334) and [optional reset](../../../compiler/05_backend/lowering/optional_records.php#L370) implement different lifetime operations. | Share the selection of borrowed place versus guarded temporary. Keep occurrence-specific alias and invalidation proofs. A weak lock must hold a strong reference for the entire borrow. |
| Lowering and emission | [Owner representation](../../../compiler/05_backend/lowering/declarations.php#L956) already uses storage mode. [Split carriers](../../../compiler/05_backend/lowering/carriers.php#L297) and [optional records](../../../compiler/05_backend/lowering/optional_records.php#L61) have different transports. [C++](../../../compiler/05_backend/emit_cpp/function.php#L248) and [LLVM](../../../compiler/05_backend/emit_llvm/owners.php#L12) consume retain and take operations. | Keep physical width, address, ABI, cleanup and retain versus take distinctions. Replace repeated semantic classification before touching emitter instructions. |

## Focused nullable evidence

PHP-flavor probes used a local initialized to null for records, 1 for
integer and "a" for text. Each column used a fresh program. Both module
emitters agreed on all 20 cases. Pass means emitted, without a runtime claim.

| Local type | isset | !== null | null === operand | Full ternary | Short ternary |
|---|---|---|---|---|---|
| ?S | Pass | Late failure | Late failure | Late failure | Late failure |
| ?value<C> | Pass | Late failure | Late failure | Late failure | Late failure |
| ?int | Pass | Pass | Pass | Pass | Late failure |
| ?string | Pass | Pass | Pass | Pass | Late failure |

The observation forms were `if (isset($a)) {}`, `if ($a !== null) {}`
and `if (null === $a) {}`. Selection used `$x = true ? $a : $a;`
and `$x = $a ?: $a;`. Late failures occurred in shared lowering after
successful preparation. Representative record comparisons, both record
selection forms and both scalar short ternaries also failed at the baseline.
These predate the copy regression. Existing optional record lowering already
has a presence slot. Strict comparisons should reuse it.

Separate preparation and standalone C++ probes confirmed that an exact
record fallback in `$a ?? $fallback` emits, while a second optional record
as fallback is rejected during preparation. Loose record comparisons to
null were rejected during preparation. Named unique selection without
move was rejected, and `move($a) ?? move($b)` emitted. Direct weak
presence was rejected and explicit locking emitted. These are distinct
admission boundaries. No new syntax or fallback rules are assumed.

## Agreed implementation order

1. Correct the source-copy regression first. Keep native evidence unknown
   where appropriate and keep nested destructor staging disabled.
2. Share presence selection for the admitted operations. Test absent,
   present-false, present-zero, empty strings, effectful operands in both
   orders and owner lifetime through the check.
3. Share arm selection and transfer for the admitted full and short
   ternaries. Confirm the intended short-ternary result type and behavior
   for absent and present-false values before expanding admission.
4. Consolidate slot and argument conversion classification, then review
   formation queries. Preserve current owner target, signature and lifetime
   rules. Keep any expansion of eligible payloads for a separate decision.

The findings are based on focused PHP 8.5 probes, Clang 18 with libc++,
LLVM verification of executed probes and source inspection. No full matrix
or default suite was rerun for this audit.

## Implementation review

All four slices landed in the working tree against `a8b387cc9`. The source
rules for inferred alternatives, explicit handles and owner signatures stay
unchanged. No additional result or collection specialization was introduced.

1. [Source copy](../../../compiler/types/definition.php#L125) is folded with
   bases, fields and variant payloads during layout binding. The nested
   float and destructor case now prints `DDD` on both backends. Its native
   copy evidence remains unknown and staged replacement stays disabled.
   A handle contributes its own operations without walking the target.
2. [Presence](../../../compiler/types/definition.php#L785) selects a state
   read for ordinary isset and strict null comparisons. Indexed probes and
   result success retain their own contracts. [Slot reads](../../../compiler/05_backend/lowering/carriers.php#L335)
   allow coalescing to reuse the saved operand. The strict comparison keeps
   the operand side so both effects execute in order. Weak still needs lock.
3. [Owner joins](../../../compiler/04_analyze/prepare/prepare.php#L2170)
   share supplied ancestry and preserve requiredness, explicit moves and
   unreachable arms. [Short selection](../../../compiler/05_backend/lowering/selection.php#L448)
   reuses the tested value and evaluates only a needed fallback. Present
   zero, false, negative zero and empty text survive `??` and take the
   fallback with `?:`. Two matching nullable arms retain the wrapper.
   An inferred `?int ?: int` still fails preparation. A declared `int` return
   supplies the conversions for that same expression.
4. [Written owners](../../../compiler/types/struct.php#L148) retain the
   declaration's storage restrictions. Nominal optional providers reuse
   canonical identities. Owner views share mode and ancestry checks.
   [Call arguments](../../../compiler/05_backend/lowering/calls.php#L841)
   reuse ordinary slot classification and additionally check ABI layout
   and interface projections. Unique deletion safety remains separate.

### Verification

The [grouped program](../../../compiler/tests/compiler_capabilities/value_storage.phs#L111)
and [preparation and incremental checks](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php)
cover copies, null comparisons, lazy alternatives, contextual returns, owner
aliasing, expiry and move, and negative admission. C++ and verified LLVM
executables both exited zero with `LLLRNNRRRRIIISSSFrollbackDE`.
The four-flavor incremental sequence compared resident and fresh emission
across layout edits, rejection, deletion, recovery and no-op preparation.

| Focused probe | Before | After |
|---|---:|---:|
| 14 types × 7 operations, standalone C++ emission | 67 | 78 |
| Same probe, rejected in preparation | 20 | 20 |
| Same probe, failed after preparation | 11 | 0 |
| Original 20 nullable cases emitted by both module backends | 10 | 20 |
| Original 26 cases including copy and owner controls emitted by both | 15 | 26 |

The 98 probes use the 14 rows S, R, shared of each, unique and weak of S,
C, ?C, ?S, ?value of C, ?int, ?float, ?string and ?E. Each checks local
copy, isset, strict inequality to null, condition, same-type coalescing,
short ternary and full ternary independently. The 20 rejections were the
same cases. These emission counts overlap and give no runtime guarantee
outside the executed programs. Two previously accepted inline record short
ternaries also now lower by evaluating the always-truthy record once.

On dev002 the default configure and build presets followed by
`ctest --preset default -j24` passed 947 of 972 before and after. The
same 25 names failed, including style, generator parity and collection and
provider tests. All 21 capability tests passed in a separate run. The
expanded fixture took 3.48 s under load and 1.69 s alone. The local PHP
style checker reported the same 307 findings by file and message.

### Measurements

| Source scope | if, elseif, case | Ternaries | match | instanceof | Concrete built-in checks |
|---|---:|---:|---:|---:|---:|
| Shared lowering | 765 → 767 | 158 → 157 | 25 → 27 | 561 → 557 | 184 → 176 |
| AST, preparation and type definitions | 1451 → 1460 | 330 → 330 | 24 → 25 | 1073 → 1069 | 121 → 120 |
| Generated registry | 41 → 41 | 10 → 10 | 24 → 24 | 8 → 8 | 2040 → 2040 |

The [Goal 1 counting method](value_capability_inventory.md#measurements-against-c8dfffe4b)
applies to the 16 changed compiler PHP files. Nine concrete built-in checks
and eight instanceof occurrences disappeared on balance. Eleven conditional
statements and three match expressions were added on balance. One ternary
disappeared. The columns overlap. There was no generated change. The new
execution paths close coverage gaps while increasing total source size.

| PHP 8.5 sample | Visits, both | Retained bytes, both |
|---|---:|---:|
| 200 nullable integer isset conditions | 402 | 777,008 |
| 200 strict nullable integer null tests | 602 | 756,208 |
| 200 shared short selections | 603 | 626,920 |
| 80 distinct record layouts | 81 | 948,392 |
| 100 wrap and reset pairs | 203 | 327,192 |

With Xdebug off, equal-length checkout paths and the same generated files,
memory after loading the compiler rose from 15,848,480 to 15,867,128 bytes
(+18,648). Each sample used entry target 31, one warmup, garbage collection
and three identical retained deltas. The three prior 200-sum samples also
retained their previous visit and memory counts. PHP allocation size classes
can hide property costs on other workloads.

The previous five-result and three-owner smoke program and the optional
string-record program emitted byte-identical C++ and LLVM, including the
applicable native bindings. LLVM verification passed. Textual call and
invoke counts stayed at 156 and 79 respectively. These measurements do
not establish a runtime speedup. Generalized results remain a separate
decision, as do vectors, hashes, mixed and dynamic.
