# G4C.5 — Managed replacement and physical projections

Doc Status: planning

Audit of `2f5c553c5`. See [G4C.5.1–3 results](#g4c513-results) for the first implementation. See [managed replacement](#g4c54-results--managed-replacement) for slice 4. Slices 5–7 remain proposals. The [vector](../../vector_slice.md), [evaluation](../../expression_evaluation.md) and [shared delivery](../../metaprogramming_contract.md#shared-vector-operations-and-delivery) contracts govern the work. [G4C.4](generic_vector_transfer.md#g4c4-results) has the measured baseline.

## Baseline before managed replacement

The [transfer matrix](../../../compiler/tests/compiler_capabilities/shared_vectors/transfer.php) counts independently compiled cases. It does not count distinct functions in one executable. Of 176 default cases, 116 share, 50 emit through a specialized body, eight lack publication and two require unsupported weak reads. The regex publication has a separate eight-case nullable string parameter gap.

| Specialized cases | Count | Missing proof or operation |
|---|---:|---|
| Parameter set | 15 | Assignment into a live destination. Includes nullable, owner, text, record and nested representations. |
| Sibling set | 20 | The recognizer accepts a parameter as the value. Even int misses for a source index. Check and acquire the source before looking up the destination. |
| Read | 12 | Independent result delivery for records, owners, nullable and additional vector layouts. |
| Append and both resizes | 3 | H contains an owner field. A raw record cannot stand in for its retaining wrapper. |

### Focused emission comparison

In a temporary two-source PHP-flavor module with numeric enabled, emit with SCPP_SHARED_GENERICS=1 and SCPP_GENERIC_VISIBILITY=shared using compiler/tools/lowered_ir.php for cpp and llvm. The operation source declares the following functions.

```php
function put<T>(vector<T> &$a,int $i,T $v):void {$a[$i]=$v;}
function sib<T>(vector<T> &$a,int $i):void {$a[$i]=$a[0];}
function get<T>(const vector<T> &$a,int $i):T {return $a[$i];}
```

The caller source declares a class C with one int field, struct M with one string and struct H with one C. For string, C, M, H, vector<int>, vector<C> and int, emit a direct function with the same body as put, a caller passing its parameters to put then sib and a read wrapper returning get. Both emitters produced two shared bodies (put and get), six specialized puts, seven specialized sibs and four specialized gets. In each backend the multiset of the six managed put definitions, from the opening parameter parenthesis through the function body, exactly matched the corresponding direct definitions. This compares unoptimized output only. The six cases already use ordinary assignment implementations. A wrapper count alone overstates duplicated compiler logic.

The generated string caller copies its by-value argument to a local. The specialized body passes that local to the native by-value set operation. Check optimized copies and possible exceptions before eliminating any acquisition. Direct and generic writes have different argument lifetime obligations.

## Where complexity accumulates

1. [Preparation](../../../compiler/04_analyze/prepare/shared_generics.php) recognizes the operation. [Binding](../../../compiler/04_analyze/prepare/generics.php) checks addressability, transfer and descriptor availability separately. The [storage queries](../../../compiler/types/definition.php) mix scalar transport, record field eligibility, whole collection providers and element compatibility. A positive answer for one use cannot be used for all others.
2. [Call lowering](../../../compiler/05_backend/lowering/calls.php) and [signature binding](../../../compiler/05_backend/lowering/scalar_ir.php) repeat direct-element selection. A null append descriptor means retained copy. A narrow read descriptor widens a slot into a word, so its copy operation cannot also copy a physical element. Both emitters decode signedness and width from read_* strings. The whole-collection provider for application sequences assumes a vector<int> child. Reusing its child array for every row would publish false evidence.
3. [Ordinary writes](../../../compiler/05_backend/lowering/function.php) select native scalar wrappers, strings, integer vectors and application sequences. [Sequence lowering](../../../compiler/05_backend/lowering/sequences.php) shares part of input staging with generic calls, then splits again for native wrappers, rows and special providers. Both emitters ask for the [owner wrapper](../../../compiler/05_backend/lowering/declarations.php) during resize. The LLVM stored-value adapter emits a resize function even for plain string-member records whose resize uses the common helper.
4. The retained [element layout](../../../runtime/src/sequence/shared_vector_storage.hpp) supports copy to inactive storage, move construction, range destruction and adjacent shift. It has no arbitrary live assignment operation. [Owner assignment](../../../compiler/05_backend/native/sequence.hpp) retains, installs and then releases. [Stored optionals](../../../compiler/05_backend/native/stored_optional.hpp) distinguish present and absent states. [Generic relocation](../../../compiler/05_backend/native/generic_storage.hpp) drops before installing and consumes its source. None of relocation, shift or fresh copy is a universal implementation of live assignment.

## Original sequence for discussion

| Slice | Work and acceptance |
|---|---|
| 1 | Freeze ordinary and generic paired probes. Separately count recognized bodies, caller-expanded operations, typed bridges, retained specializations, snapshots and optimized calls. |
| 2 | Keep operation, receiver mode, source role, conversion and result obligations in preparation. Resolve one physical plan per closed binding using existing layout and lifetime evidence. Keep concrete facts off shared open declarations. Include changed delivery in incremental invalidation and forwarding checks. |
| 3 | Let ordinary and shared paths consume the same input and result projection. Consolidate width, signedness and provider decisions. Preserve exact fast paths and distinguish fresh, live and discarded outputs. Retire duplicated checks in the same change. |
| 4 | Extract the common checked store after argument evaluation. For exact single-operation generic wrappers, test lowering the bound operation at the caller through that store. Reuse typed assignment, including string, owner and row providers. Preserve the specialized reference and leave opaque calls specialized when a direct expansion is inappropriate. |
| 5 | Represent sibling input as an independent checked read followed by the same commit. Test both invalid indices, same-slot and sibling aliasing, throwing acquisition, RHS rebinding, final release and cleanup. Weak reads stay outside. |
| 6 | Use proven result projections for remaining reads and a single owned-record projection for append and resize. Keep typed fallback for unsupported delivery. Only emit needed private bridges. |
| 7 | Replay both publications and incremental edits, sanitizer groups and original benchmarks on dev002. Include many callers of the same operation across translation units. Compare source size and optimized code separately. |

First review after slices 1–3. Require a named list of deleted dispatch sites and a net handwritten reduction for that refactor before expanding coverage. Baseline across G4C.4's touched compiler PHP files was 27 conditional lines naming concrete vector types, unchanged from G4C.3. Track representation switches and helper counts as well. Moving a branch into a helper alone earns no reduction.

Caller expansion is a bounded optimization for a recognized primitive. It can duplicate code across callers and must preserve by-value evaluation, named argument order, cleanup and invalidation on body edits. Count it separately from shared algorithms. For genuinely opaque generic code, retain specialization pending evidence for a private assignment projection. An additional runtime layout callback would change the native provider contract even with an unchanged 24-byte vector header. Defer that decision, along with new source permissions, traversal and regex-native publication work.

## G4C.5.1–3 results

Baseline `2f5c553c5`. No source, runtime, native ABI or generic visibility changes. The measurements in this section precede managed replacement.

### What changed

**1. Paired evidence.** Run [projections.php](../../../compiler/tests/compiler_capabilities/shared_vectors/projections.php) with a fresh temporary directory. It generates both source files there, checks the six matched ordinary and generic definitions and counts put, sib and get independently. The [grouped assertions](../../../compiler/tests/compiler_capabilities/shared_vectors/counts.php) check four direct and thirteen retained pushes and all three narrow read layouts in transfer. The paired fixture checks emission. The separate grouped programs exercise live values and exceptions.

**2. One closed input decision.** [Publication](../../../compiler/04_analyze/prepare/generics.php) records the parameter needing a physical snapshot, using the existing plan's element binder. Incremental comparison includes that parameter. No concrete type is written onto the open algorithm. The call site uses the prepared argument position even when source order differs. The signature selects retained append using the same fact. Forwarded demands still require a compatible direct descriptor.

```php
$input = $plan?->vector ? array_search(0, $plan->inputs, true) : false;
$physical = $input !== false && !vector_storage_kind::direct_element($this->parameters[$input]) ? $input : null;
```

**3. Shared physical projections.** [Sequence lowering](../../../compiler/05_backend/lowering/sequences.php) now stages native rows, application row literals and managed scalar inputs in the same scope as ordinary writes. By-value generic vector arguments use that same acquisition routine. Borrowed sources, staged tables and typed native calls retain their distinct lifetime requirements. Five scoped write blocks become one. The native int and string row checks in argument lowering disappear. One scalar layout query covers both input storage and word reads. [Unit lowering](../../../compiler/05_backend/lowering/structured.php) interns the collection layout or a signedness and width projection. Both emitters consume it. The private read symbol encoding stays inside lowering.

```php
$extend = $projection->signed ? 'sext' : 'zext';
```

No caller expansion, new provider adapters, broader read permissions or removal of specialized managed assignments. The transfer matrix still contains the 50 specialized cases detailed above. Remaining duplication includes ordinary versus shared store dispatch, owner-record wrappers and separate handling of typed results whose delivery requires cleanup.

### Verification on dev002

Compared baseline and candidate output directories with identical input names. All 32 combinations of main, parameters, mutate and transfer × C++ and LLVM × specialized, shared, visible and inline were byte-identical. Both paired probes matched. The transfer, sweep, mutation and boundary logs were identical. Default publication retained 166/176 transfer emissions, including 116 shared cases. Regex retained 158/176 and 111 shared, with its eight known native parameter failures. Regex capture rows ran on both backends. Both G4A modes kept 67 emissions, 44 unpublished combinations, 14 storage gaps and one restricted read.

Grouped -O2 ASan/UBSan runs passed on both backends in all four modes. Composed generics, shared generics, Integer and capability groups passed with the existing [allocator exception](generic_vector_transfer.md#matrices-and-runtime). Resident and fresh builds agreed across all 89 edits per backend in shared, visible and inline modes. Default CTest with 24 jobs passed 962/990 with the same 28 failing names as G4C.4. PHP lint and whitespace checks passed. The compiler style report matched the baseline.

### Paired compiler measurements

Same dev002 checkout, same generated publication, separate compiler trees differing only in the eight changed implementation files. PHP 8.5 with Xdebug off, CPU 6, shared generics and inline visibility. Alternated baseline and candidate order over twelve measured pairs after one warm-up pair per row. Wall time includes process startup and file writing. Lowering plus emission is the compiler's internal total. Peak is PHP process memory. Each output directory matched its counterpart.

| Fixture | Wall ms, before → after | Lower and emit ms | Peak bytes |
|---|---:|---:|---:|
| Mutation C++ | 136.538 → 136.856 | 9.141 → 9.135 | 24,552,328 → 24,539,528 |
| Mutation LLVM | 139.216 → 139.318 | 11.490 → 11.540 | 24,917,752 → 24,909,128 |
| Transfer C++ | 122.507 → 122.611 | 5.462 → 5.446 | 23,651,528 → 23,639,000 |
| Transfer LLVM | 124.196 → 124.408 | 6.353 → 6.331 | 23,883,880 → 23,875,528 |

Absolute median wall changes were below 0.25% and lower plus emit changes below 0.5%. These samples show no material compiler speed difference. Peak memory fell by 8–13 KB.

### Native builds and execution

The [driver](../../../experiments/generic_visibility/vectors.py) ran [transfer](g4c5_transfer.csv), [mutations](g4c5_mutations.csv) and [vectors](g4c5_vectors.csv) on dev002. Each program covers two backends, three visibility modes and plain or ThinLTO linking. Clang 18, libc++, -O2 -g0, serial split compilation, LLD with one thread and one ThinLTO task where enabled. Reused runtime archives, no PCH or compilation cache. Three shuffled compilation samples and eleven checked executions per build on CPU 6. The following medians compare G4C.4 and G4C.5 visible transfer without ThinLTO. Optimizer time is included in backend time. Use the paired measurements above for compiler cost.

| Milliseconds | C++ before → after | LLVM before → after |
|---|---:|---:|
| PHP | 118.451 → 115.879 | 120.140 → 117.296 |
| Lower and emit | 1.635 → 1.580 | 1.538 → 1.513 |
| Clang frontend | 55.098 → 52.091 | 0 → 0 |
| LLVM backend | 16.377 → 16.320 | 16.962 → 16.964 |
| Optimizer | 7.892 → 7.887 | 8.429 → 7.793 |
| Link | 49.688 → 47.695 | 47.930 → 47.503 |
| Native wall | 173.121 → 159.605 | 107.576 → 107.811 |
| Total wall | 292.231 → 279.419 | 229.334 → 224.818 |

| Nanoseconds per operation | C++ before → after | LLVM before → after |
|---|---:|---:|
| Integer set | 4.911 → 4.896 | 5.447 → 5.597 |
| Middle removal | 5.396 → 5.385 | 6.440 → 6.415 |
| String set | 84.983 → 85.832 | 87.331 → 86.457 |

All 36 builds retained emitted size, text size, stripped size, specialization, shared body and hot call counts. Optimized IR size matched in 35. C++ shared ThinLTO mutation changed from 20,592 to 20,577 bytes. Visible transfer retained one specialization, four shared bodies and zero hot shared calls on both backends. Opaque shared transfer retained eight calls. No execution speedup is established.

For the paired probe, all five optimized outputs matched after removing module and source filenames at -O2 -g0 without ThinLTO. Each backend's unlinked caller retained 17 specialized calls and four shared calls. The managed string put still has one caller copy and separate normal and exceptional release paths.

### Handwritten reduction

Aligned replacements count as changed lines. Across eight compiler files, 46 added, 46 changed and 62 removed give a net reduction of 16 lines (Git +92/-108). Lowering alone shrank by 17 lines. Conditional lines naming concrete vector types fell from 11 to 8, all if/elseif lines from 629 to 622. These are textual counts across the same files on both sides. Generator and generated code are unchanged. Tests added 57 lines and changed two. The three CSVs add 39 lines.

## G4C.5.4 results — managed replacement

Baseline `34bcb20b9`. MR1–MR10 use an explicit private replacement descriptor from the outset. The proposed caller expansion in the original audit was skipped. No changes to the source language, public native ABI, retained element layout, 24-byte vector, or default specialization policy.

### MR1–MR4 — Live stores

The [paired probe](../../../compiler/tests/compiler_capabilities/shared_vectors/projections.php) previously found six typed managed puts with bodies identical to their ordinary counterparts. It now finds one, the owner-bearing record H. The five other managed calls pass replacement descriptors. Integer put passes the trivial storage marker.

Five branches in statement lowering for native scalars, integer append, string writes, sequences and integer indexed assignment now call [one ordered write routine](../../../compiler/05_backend/lowering/sequences.php). Select the receiver, evaluate the index once, acquire the input and dispatch the physical store. Scalar wrappers consume the prepared vector type directly. Packs retain their dedicated indexed instruction. The input snapshot for a generic call remains independent of the destination. Shared vector statement arguments now have a cleanup scope even for nested values without a scalar signature type.

The [owner helper](../../../compiler/05_backend/native/sequence.hpp) serves ordinary and descriptor writes. Retain the incoming reference, install it, then release the old reference. The equivalent LLVM projection calls the existing retain and replace helpers. A fresh copy operation cannot substitute for assignment. A relocation that drops the old value first also has different observable release order.

### MR5–MR8 — Physical descriptor

The [private projection](../../../compiler/05_backend/native/generic_replacement.hpp) contains just the demanded operation.

```cpp
struct replacement {
    void (*assign)(void*, const void*);
};
```

Preparation requires a qualified snapshot and live replacement. The closed binding supplies the physical slot projection. The vector supplies its existing stride and checked address. Trivial words, plain records and supported split scalar optionals use the overlap-safe byte path. A non-null descriptor supplies assignment for a live slot. The C++ body contains the following decision.

```cpp
auto* slot = v.slot(static_cast<uint64_t>(index), width);
if (d0) return d0->assign(slot, input);
__builtin_memmove(slot, input, width);
```

String, nested vector and nullable text assignment reuse native value semantics. String-member records use staged construction and assignment. LLVM reuses existing assignment symbols and adds the live-slot entry to the native record adapter. Owner-bearing records still need a wrapper that retains member references when projecting a raw argument. The replacement descriptor is a separate demand, so unrelated descriptors keep their old sizes. C++ emits the replacement header only where needed.

The private convention includes the descriptor demand and vector operation for incremental invalidation. Existing value-returning generic forwarders cannot express a writable receiver and void result. Those wrappers retain the specialized fallback. No new forwarding syntax or permission was added. The two emitters keep distinct physical implementations. No algorithm was expanded at its call sites by the compiler.

### MR9 — Verification on dev002

| Matrix | Before shared | After shared | Remaining specialized | Other |
|---|---:|---:|---:|---|
| Default transfer, 176 | 116 | 130 | 36 | 8 unpublished byte, 2 weak reads |
| Regex transfer, 176 | 111 | 124 | 34 | Also 8 unavailable nullable string parameter slots |
| Operation sweep, 192 | 127 | 135 | 45 | 12 lowering gaps |

Default parameter replacement shares 20 of 21 emitted cases. Fourteen previously specialized cases migrated. The remaining 36 specialized cases are 20 sibling writes, 12 reads, one parameter replacement, one append and two resizes. All four of the latter cases involve H. These counts describe independently compiled cases. They are distinct from binary implementation counts.

The [grouped program](../../../compiler/tests/compiler_capabilities/shared_vectors/transfer.phs) exercises same-slot input, receiver rebinding, replacement of the collection during RHS evaluation, final release, nullable state changes, shared and weak ownership and nested copy independence. The default publication adds [nullable text](../../../compiler/tests/compiler_capabilities/shared_vectors/replacement.inc) after the common implementation-count probe. The [native harness](../../../compiler/tests/compiler_capabilities/shared_vectors/transfer_lifetime.cpp) checks both invalid bounds and a throwing assignment callback, including preserved content and live count. The common transfer fixture has 46 specialized signatures and bodies with sharing off. With sharing on it has two specialized bodies, seven algorithms, twelve projections and sixty calls.

Both emitters passed the four grouped vector fixtures at -O2 under ASan/UBSan in specialized, shared, visible and inline modes. Replayed transfer after adding the RHS replacement assertion. Capture rows passed under regex. Transfer, sweep, mutation and boundary checks passed on the default publication. Shared, composed, Integer and capability groups passed. The Integer and capability reruns and the bounds-only native invocation used the existing libc++abi allocator mismatch exception. [Incremental replay](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) matched fresh builds for 95 edits per backend in three visibility modes, including changes between append and replacement for nested text and boolean vectors.

Default CTest with 24 jobs passed 960/990 with JSON and numeric enabled. All 30 failing names also failed in a separate baseline replay of 955 top-level tests. That replay had 36 failures and excluded subdirectory tests, so it cannot establish a full-suite improvement. PHP lint and whitespace checks passed. The style checker retained its baseline findings after normalizing line numbers. Explicit named arguments to these generic calls were rejected in both modes.

### MR10 — Compiler cost and execution

[Baseline](g4c54_baseline.csv) and [candidate](g4c54_transfer.csv) use the [transfer driver](../../../experiments/generic_visibility/vectors.py) with --transfer on dev002. Clang 18, libc++, -O2 -g0, serial split compilation, LLD with one thread, one ThinLTO task where enabled, reused runtime, JSON and LLVM support archives, no PCH or compile cache. Twelve builds per revision cover both backends, three modes and two link settings. Three shuffled compilation samples and eleven checked executions per build. The [second execution comparison](g4c54_paired.csv) alternated the same binaries over 16 pairs on CPU 6 without ThinLTO.

| Visible, no ThinLTO | C++ before → after | LLVM before → after |
|---|---:|---:|
| PHP ms | 109.099 → 109.761 | 109.518 → 110.364 |
| Lower and emit ms | 1.570 → 1.486 | 1.609 → 1.450 |
| PHP peak bytes | 22,694,576 → 22,691,960 | 22,825,904 → 22,892,968 |
| Clang frontend ms | 49.155 → 40.148 | 0 → 0 |
| LLVM backend ms | 16.504 → 17.596 | 14.096 → 14.962 |
| Optimizer ms, within backend | 7.966 → 8.824 | 6.010 → 6.593 |
| Link ms | 33.763 → 34.726 | 33.536 → 33.892 |
| Native wall ms | 137.230 → 131.628 | 82.365 → 84.123 |
| Total wall ms | 246.696 → 242.573 | 192.691 → 195.613 |
| Emitted bytes | 10,983 → 11,829 | 8,511 → 8,711 |
| Optimized IR bytes | 21,017 → 21,001 | 9,585 → 10,674 |
| Stripped bytes | 642,552 → 642,504 | 660,112 → 660,144 |
| Paired integer set ns | 5.684 → 4.905 | 6.155 → 5.681 |
| Paired string set ns | 85.025 → 84.855 | 86.418 → 84.732 |

Treat small timing differences as noise. No broad speedup is established. The shared transfer executable drops from one specialized body to zero with four shared algorithms. Visible callers retain zero hot shared calls and no indirect assignment in the string workload. With opaque bodies and plain linking, nine hot shared calls replace eight plus a typed call. The indirect operation remains inside the opaque shared algorithm. ThinLTO removes the hot shared calls in both modes.

An additional eight-source probe used four functions per source, each calling the same string put. All 32 calls ran with a checked final value on both backends, plain -O2 linking. Splitting the private header reduced candidate opaque C++ output from 39,616 to 21,850 bytes. One shared definition replaced one typed definition.

| 32 callers | Emitted bytes before → after | Executable .text bytes before → after |
|---|---:|---:|
| C++ opaque | 18,481 → 21,850 | 427,081 → 428,121 |
| C++ visible | 18,481 → 26,522 | 427,081 → 428,585 |
| LLVM opaque | 48,752 → 48,315 | 437,081 → 438,153 |
| LLVM visible | 48,752 → 55,899 | 437,081 → 437,129 |

Handwritten compiler lines added / changed / removed were 135 / 20 / 38, net +97 including native headers. Tests were 61 / 32 / 0. No generator or generated-source edits. Across the same touched compiler PHP files, concrete vector type mentions fell from 63 to 57 and conditional lines naming concrete vector types from 37 to 35. All if/elseif lines rose from 1,328 to 1,339. The ordinary write refactor removed repeated dispatch, but the descriptor infrastructure increased total handwritten code. Review this cost and the remaining owner-record projection before widening the implementation.
