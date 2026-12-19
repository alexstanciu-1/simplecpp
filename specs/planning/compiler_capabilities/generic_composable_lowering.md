# G4X — Composable descriptor-based generic lowering

Doc Status: planning

Audit of `97572068e`. [Generic contracts](../../metaprogramming_contract.md) and [evaluation order](../../expression_evaluation.md) govern the design. This proposal changes no source permissions, defaults or public ABI.

## Finding

Sharing is selected for a few complete function shapes. The useful unit of reuse is an operation inside an already prepared function. Keep one implementation and one private calling convention per eligible declaration. Compute the physical requirements of those operations independently of how many statements surround them. Keep concrete qualification at binding time.

## Focused evidence

Local emission only, without linking, running or timing. Scratch copies of the [two-file module](../../../compiler/tests/compiler_capabilities/shared_vectors/module.json) used one probe per module in ops.phs. In main.phs a function called each probe twice with distinct bindings and was called at top level. Run `php compiler/tools/lowered_ir.php cpp module.json out` and the LLVM equivalent with `SCPP_GENERIC_VISIBILITY=shared` and `SCPP_SHARED_GENERICS=0` then `1`. Count definitions of `scpp_g_` and `generic_internal_` in the operations unit, excluding declarations and calls. Both emitters agreed on all 13 positive modules. Off produced two specialized definitions per declaration, four for each two-function example.

| Body change | Shared definitions with sharing enabled | Specialized definitions remaining |
|---|---:|---:|
| Return parameter | 1 | 0 |
| Initialize local T from parameter and return local | 0 | 2 |
| Return identity call with explicit T | 2 | 0 |
| Integer return v + 10 | 1 | 0 |
| Integer initialize local T to 10 and add local | 0 | 2 |
| Indexed assignment from parameter | 1 | 0 |
| Same assignment followed by assignment to index 0 | 0 | 2 |
| Guard assignment with positive index | 0 | 2 |
| Decrement index and assign in a while loop | 0 | 2 |
| Assign from index 0 of same vector | 0 | 2 |
| Append then assign | 0 | 2 |
| Forward writable vector, index and value to single-store helper | 1 (helper) | 2 (caller) |
| Integer assign v + 10 into vector | 0 | 2 |

Use int and string for Element. Use int and byte for arithmetic and int and uint32 for arithmetic with a vector. The local publication rejected vector<byte> before body selection. Omitting the Integer promise from the addition failed symbolic preparation in both modes even with only an int caller. These are separate from accepted programs using specialized code.

```php
function probe<T>(vector<T> &$a,int $i,T $v):void {
    $a[$i]=$v;
    $a[0]=$v;
}
```

Removing just the second statement restores sharing. The two stores need the same replacement evidence. A failure of the first store must prevent the second. A later failure must preserve earlier completed effects.

## Reuse and gaps

| Stage | Reuse | G4X gap |
|---|---|---|
| [Symbolic preparation](../../../compiler/04_analyze/prepare/prepare.php#L157) | Ordinary semantic checks, conversions, bindings and last-use analysis precede summary selection. | [Selection](../../../compiler/04_analyze/prepare/shared_generics.php#L387) recognizes one vector statement or a narrow return pattern. Integer steps already compose expressions. Extract requirements from each validated use while retaining the ordinary body. |
| [Direct binding](../../../compiler/04_analyze/prepare/generics.php#L187) | Ordered substitution, canonical applications, publication and specialized fallback. | Two gates. Signature binding assumes one binder for writable vectors in first position. Physical qualification then short-circuits on one vector operation. Validate every demand, including all argument positions and compile-time checks. |
| [Call graph](../../../compiler/04_analyze/prepare/shared_generics.php#L284) | Demand propagation, binder remapping, recursion guard, worker checks and reachability. | One outgoing call and one forwarding map. Track each call site, including repeated calls with different substitutions. Converge over finite recursive components and fall back for growing substitutions. |
| [Private convention](../../../compiler/05_backend/lowering/scalar_ir.php#L354) | Descriptor-first delivery, ordered arguments, physical inputs and fresh outputs. | One physical input index and one root operation determine delivery. [Imports](../../../compiler/05_backend/lowering/structured.php#L70) have one replacement flag. Preserve the ordered kind of every projection across definitions, imports and incremental edits. |
| [Lifetime](../../../compiler/05_backend/native/generic_storage.hpp) | Copy into inactive storage, aligned scratch, drop, integer bounds and separate [live assignment](../../../compiler/05_backend/native/generic_replacement.hpp). | Forwarding scratch has a bounded convention. General locals need proven size, alignment, initialized state and cleanup on every exit. The relocation helper alone cannot qualify a provider. |
| [Publication](../../../compiler/05_backend/lowering/publication.php#L168) and [control](../../../compiler/05_backend/lowering/control.php) | Ordinary statements, labels, scoped cleanup, call evaluation and exceptional exits. | Shared plans currently bypass ordinary function lowering. Ordinary places assume concrete representations. Introduce descriptor-backed places and leaf operations. Prove these integrate with ordinary cleanup before admitting managed locals. |
| [C++](../../../compiler/05_backend/emit_cpp/generics.php#L124) and [LLVM](../../../compiler/05_backend/emit_llvm/generics.php#L159) | Existing checked operations, native providers, descriptor constants, and cross-unit visibility. | Both emitters interpret complete plans independently. Lower once to common instructions and keep target-specific leaf emission. Generalize the visibility budget from chains to reachable bodies, separately from eligibility. |

## Recommended model

1. Keep explicit source promises, the Element default and existing implications. Preparation records permitted operations and conversions. Physical requirements derived from them cannot infer new source capabilities.
2. Keep the prepared AST as the sole source body. Summarize demands and call edges for publication. Lower statements through the ordinary control and lifetime machinery with a symbolic storage environment. Avoid a parallel interpreter for generic statements.
3. Identify each requirement by ordered binder or composed type expression, physical representation and operation. Deduplicate identical requirements, preserve hash value/key positions and order projections deterministically. Keep execution order separate from descriptor order.
4. For example, a checked read of uint32 can produce a normalized word. Arithmetic may need range bounds. A subsequent live store needs the physical slot representation. Giving all three operations the same word address is unsound. A managed sibling write may instead need a checked source snapshot, its drop and a live assignment. Preserve receiver selection, source checks and destination checks at their specified points. A borrow alone needs no descriptor.
5. Keep static projections small. Allow several projections for one binder when necessary. Encode trivial replacement and retained append explicitly in the compiler even if their current calls both pass a null pointer. Avoid per-operator callbacks and descriptor layouts for every combination.
6. If a valid binding lacks any proof, retain its specialized implementation and record why. Other bindings may still share. Semantic errors remain errors. Preserve existing source restrictions, worker confinement and ABI adapters. No automatic borrowing, new collection publication or generic method expansion here.

## Proposed checkpoints

| Slice | Work and exit test |
|---|---|
| X1 | Turn the probes into grouped permanent tests. Count signature fallback, body fallback, missing physical evidence and publication failures separately. |
| X2 | Replace the single operation convention with ordered demands, delivery positions and stable import identity. Migrate existing single operations without losing coverage. |
| X3 | Prove ordinary statement lowering with two writes and append then write. One algorithm across int and string, one replacement projection for repeated stores, no special two-write recognizer. Test failure order. Review before widening. |
| X4 | Integrate Integer steps, checked conversion, read and physical write. Verify narrow bounds, aliasing and independent result storage. |
| X5 | Add scoped descriptor-backed locals and managed snapshots. Test same-slot reads, throwing acquisition, cleanup, early return and fallback beyond scratch bounds. |
| X6 | Generalize direct call edges and forwarding, including writable receivers, multiple calls, transitive worker checks and recursion limits. |
| X7 | Exercise branches and loops through ordinary control flow. Verify zero iterations, repeated cleanup, conditional initialization and exceptional edges. |
| X8 | Migrate remaining eligible body shapes and remove superseded selectors and emitter logic. Preserve the specialized reference. |
| X9 | Compare both backends on dev002 across specialization, opaque sharing and visible bodies. Check fresh versus incremental edits including same-arity demand changes, implementation counts, sanitizer runs, compile time, memory, execution time, IR, binary size and net handwritten dispatch. |

Run focused equivalence checks at each slice. Keep visibility conservative for new shapes until its graph costs are measured. Review X1–X3 first. The main risk is how much concrete storage the ordinary lowering entry point assumes.

The [MR baseline](generic_vector_projections.md#g4c54-results--managed-replacement) leaves 36 specialized transfer cases. Twenty sibling writes are candidates for composition **when source acquisition and replacement both qualify**. Twelve reads and four owner-bearing record operations need physical evidence independently. G4X should precede further whole-body exceptions. It does not promise to eliminate all 36 cases or implement hash operations.

## X1–X3 results

The experimental switch and default specialization policy are unchanged. No new source permissions, provider publications, runtime layout changes or generated files.

### Architecture

* **X1** adds [route probes](../../../compiler/tests/compiler_capabilities/shared_vectors/composition.php), a [split fixture](../../../compiler/tests/compiler_capabilities/shared_vectors/compose.inc) with [runtime assertions](../../../compiler/tests/compiler_capabilities/shared_vectors/compose.phs) and a [failure harness](../../../compiler/tests/compiler_capabilities/shared_vectors/compose_lifetime.cpp). A 50-store body shares. Guards, loops, sibling reads, forwarding a writable receiver and computed Integer writes still take the body fallback. H with an owner field fails the address convention. Reading a nested vector of vectors can bind but lacks the required physical read. The unpublished byte vector retains its diagnostic.
* **X2** separates statement order, unique qualification obligations and deterministic physical arguments. [Preparation](../../../compiler/04_analyze/prepare/shared_generics.php) records parameter positions and literal operands. [Binding](../../../compiler/04_analyze/prepare/generics.php) checks every required operation and delivers all physical inputs. Replacement and append can both receive null for a narrow integer. Their different meanings survive in the ordered signature. A repeated store requests one replacement projection. No descriptor is added to a vector or allocated per call.
* **X3** runs the prepared owner body through the [ordinary statement dispatcher](../../../compiler/05_backend/lowering/function.php). Vector writes, call statements and result delivery can emit descriptor operations. [Publication](../../../compiler/05_backend/lowering/publication.php) lowers a requested owner once per finish and shares its instruction stream with eligible visibility consumers. The [C++](../../../compiler/05_backend/emit_cpp/generics.php) and [LLVM](../../../compiler/05_backend/emit_llvm/generics.php) leaves rejoin the next statement on success. A failing instruction unwinds before later instructions. Earlier completed changes survive. Visibility charges each operation against the existing cost budget.

The current stream covers prepared vector uses with one receiver, one binder, by-value parameters and literal or parameter indices. The existing identity, Integer and forwarding algorithms retain their previous paths. Arbitrary expressions, managed generic locals, multiple call edges and control flow remain X4–X8. The implementation uses one prepared fact per eligible statement. Subsequent expression work should key facts to the operation consuming them, since a statement can contain several expression uses.

### Implementation counts and verification

In the grouped fixture, specialization and the pre-X3 opt-in path each produced seven concrete signatures and bodies. The candidate has zero of each, three shared algorithms, three concrete descriptor constants and seven shared call sites. Two stores share one projection. Append plus store and the six-operation rebuild use two projections each. Rebuild uses two independent value parameters with the index between them, including uint32 snapshots.

On dev002 all five vector groups passed C++ and LLVM with Clang 18 at -O2 under ASan/UBSan in specialized, shared, visible and forced-inline modes. The native harness checks first and second assignment failures and append followed by an invalid index. The established libc++abi exception-message allocator mismatch exception was used for bounds-only harness invocations and the Integer suite. Shared, composed and Integer generic groups passed. The host lacked libc++ headers, so matching Ubuntu LLVM 18 packages were extracted into the private test directory. System packages were unchanged.

The four standard vector matrices and paired projection checks passed on the default publication. Transfer stayed at 130 shared, 36 specialized, eight unpublished and two unsupported weak reads across 176 cases. Existing sibling writes still require X5. The initial regex publication has different vector coverage and failed the default sweep and boundary expectations on vector of string vectors. No publication was widened. [Incremental replay](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) adds ten edits to the prior 95 per backend and visibility policy. All three sharing policies matched fresh builds including operation reordering, fallback, deletion, recovery and no-op rebuilds.

Handwritten compiler diff against 97572068e is 276 lines added and 125 removed across 11 files, net +151. Generator and generated deltas are zero. The new requirements, instruction stream and private convention add code. No handwritten recognizer for a pair or sequence length was added.

The separate clean default preset with JSON and numeric enabled built successfully. CTest at -j24 passed 960 of 990. The 30 failed names matched the preceding MR run exactly. This is a comparison of failed test names, not a clean suite. PHP lint and whitespace checks passed. The focused style check retained the previous missing purpose comment in emit_cpp/unit.php.

### Measurements

Use `python3 -B experiments/generic_visibility/vectors.py /tmp/new-directory --compose` with the compiler, public headers and matching archives. The [nine split callers](../../../experiments/generic_visibility/compose.phs) exercise int and string. [Setup and checks](../../../experiments/generic_visibility/mutations.cpp) surround the timed batch. Three shuffled compilation samples and eleven execution samples per configuration, CPU 6 for execution. Medians in milliseconds for wall and lowering plus emission, bytes for memory and sizes, nanoseconds per call for two stores. The timing harness excludes setup and final release. These small build samples are directional.

| Backend | Sharing | Link | Wall | Lower + emit | PHP peak | Emitted | Optimized IR | Stripped | Hot shared calls | Int twice | String twice |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| cpp | shared | plain | 281.663 | 1.672 | 22618256 | 12772 | 38735 | 753336 | 9 | 8.71 | 116.673 |
| cpp | shared | thin | 313.331 | 1.676 | 22618256 | 12772 | 50963 | 753680 | 2 | 7.591 | 114.978 |
| cpp | spec | plain | 276.573 | 2.015 | 22436016 | 7348 | 32318 | 752832 | 0 | 4.489 | 115.524 |
| cpp | spec | thin | 280.971 | 1.993 | 22436016 | 7348 | 31826 | 752992 | 0 | 4.421 | 116.344 |
| cpp | visible | plain | 286.265 | 1.667 | 22619856 | 15887 | 51502 | 753768 | 2 | 7.75 | 114.682 |
| cpp | visible | thin | 318.971 | 1.686 | 22619856 | 15887 | 45165 | 753248 | 2 | 7.754 | 113.762 |
| llvm | shared | plain | 226.193 | 1.743 | 22833584 | 14587 | 19403 | 769400 | 9 | 8.71 | 114.458 |
| llvm | shared | thin | 255.32 | 1.723 | 22833584 | 14587 | 30777 | 769696 | 2 | 7.986 | 112.802 |
| llvm | spec | plain | 266.102 | 1.984 | 22626816 | 12650 | 17281 | 769016 | 0 | 5.744 | 117.246 |
| llvm | spec | thin | 301.555 | 1.921 | 22626816 | 12650 | 19372 | 769352 | 0 | 5.193 | 117.584 |
| llvm | visible | plain | 240.557 | 1.786 | 22835184 | 21850 | 30747 | 769672 | 2 | 8.238 | 112.777 |
| llvm | visible | thin | 252.375 | 1.731 | 22835184 | 21850 | 25770 | 769264 | 2 | 8.665 | 113.298 |

On this smaller two-type benchmark the prior opt-in compiler emitted byte-identical C++ and LLVM to the current specialized reference. Six typed definitions become three shared definitions before optimization. Visible plain linking leaves only the two rebuild calls. With visible ThinLTO only one global shared definition survives. Sharing implementations does not guarantee smaller IR or binaries at two bindings.

| Workload, ns per call, plain linking | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| Twice | 4.489 | 7.75 | 5.744 | 8.238 |
| Same slot | 4.652 | 7.95 | 5.332 | 8.401 |
| Append with spare capacity then set | 4.702 | 6.077 | 5.552 | 5.438 |
| Grow then set | 49.538 | 48.065 | 45.031 | 46.848 |
| Rebuild | 100.444 | 103.105 | 109.358 | 104.245 |
| String twice | 115.524 | 114.682 | 117.246 | 112.777 |
| String spare then set | 88.855 | 82.099 | 90.113 | 83.392 |
| String grow then set | 591.519 | 611.859 | 590.077 | 592.77 |
| String rebuild | 1042.38 | 1005.626 | 1045.419 | 1018.861 |

Both visible integer twice callers inline the generic body and still read the receiver layout width for two dynamic-length llvm.memcpy operations. Constant replacement selection alone does not supply a constant stride. This is a plausible contributor to the regression. ThinLTO did not close it. The next design review should consider supplying known physical width through the private projection and measuring whether it folds to fixed-width stores, without specializing the body or weakening overlap and bounds guarantees. Keep descriptor sharing opt-in pending that review.

## G4X.W results

Against `8034ba7a2` on dev002. W1–W6 keep the current source rules, opt-in sharing, vector layout and public ABI. X4 remains open.

### Physical evidence and private calls

* **W1** traced the width lost in replacement. The vector knows its runtime stride. The caller also knows it for many bindings, but previously supplied only the assignment operation. Both visible stores still loaded the runtime width after inlining.
* **W2** introduces a [physical slot projection](../../../compiler/05_backend/lowering/structured.php). Use the existing vector representation for boolean, integer and floating slots, the qualified 24-byte, 8-aligned string and existing collection layouts. For other records, owners and carriers without proof, use the retained provider. A null layout chooses that fallback. A null assignment independently chooses overlap-safe byte replacement.
* **W3** changes the private standalone store signature to layout plus assignment. Repeated stores reuse those two arguments. When append is present, its descriptor already supplies the stride and alignment, so the call still needs only two projections. No per-vector field, per-call allocation or per-type body was added.
* **W4** uses the same dimensions for reads and physical snapshots. Signed and unsigned narrow reads widen differently. Their physical copies share a width. Copy into inactive storage and assignment into live storage remain separate. Both emitters preserve bounds checks, order and the fallback. No stronger alignment is assumed for arbitrary byte accesses.
* **W5** covers signed 32-bit negatives, high unsigned values, adjacent boolean slots, self and partial overlap at nonzero offsets, bounds errors, managed failure and cleanup. [Incremental tests](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) now include 14 more edits switching layout, fallback and append requirements with the same argument count.
* **W6** compares the same split benchmark and the optimized callers below. Handwritten compiler changes across eight files total +91 / −18 lines. No generator or generated changes.

### Verification

C++ and LLVM passed all five grouped vector fixtures in specialized, shared, visible and inline modes at O2 with ASan and UBSan. Shared, composed and Integer generic tests, four vector matrices and paired projections passed. The same private LLVM 18 headers and libraries and allocator mismatch exceptions as X1–X3 applied. Incremental output matched clean output for 119 edits per backend and sharing policy. The default preset build with numeric and JSON passed 960/990 tests under CTest -j24. All 30 failure names matched X1–X3. PHP lint and whitespace checks passed. The pre-existing style warning in emit_cpp/unit.php remains.

Transfer classifications stayed at 130 shared, 36 specialized, eight unpublished and two unsupported weak reads. The expanded transfer fixture has 48 specialized reference bodies versus seven shared and two specialized, 18 constants and 75 shared calls. Fourteen appends use direct projections and eleven retain the provider. The composition fixture still shares all seven concrete bindings in three algorithms. Constants increased from three to six, including two layout constants and one four-byte copy. The two-type benchmark still has six specialized reference definitions or three shared implementations before optimization.

### Measurements

Same [driver](../../../experiments/generic_visibility/vectors.py) and units as X1–X3, three compilation samples and eleven timed executions per build. Plain visible builds reduce optimized IR by 1,320 bytes for C++ and 1,970 for LLVM. Both stripped binaries shrink by 96 bytes. Wall time moves from 286.265 to 296.399 ms and 240.557 to 240.198 ms respectively. Three samples cannot establish a small compilation regression or improvement.

| Backend | Sharing | Link | Lower + emit | PHP peak | Wall | Emitted | Optimized IR | Stripped | Hot shared calls | Int twice | String twice |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| cpp | shared | plain | 1.733 | 22639224 | 282.582 | 13338 | 40219 | 753432 | 9 | 8.922 | 115.46 |
| cpp | shared | thin | 1.718 | 22639224 | 314.773 | 13338 | 49768 | 753616 | 2 | 2.79 | 112.751 |
| cpp | spec | plain | 2.047 | 22452560 | 264.829 | 7348 | 32318 | 752832 | 0 | 4.603 | 114.804 |
| cpp | spec | thin | 1.996 | 22452560 | 286.077 | 7348 | 31826 | 752992 | 0 | 4.24 | 116.19 |
| cpp | visible | plain | 1.744 | 22640824 | 296.399 | 16566 | 50182 | 753672 | 2 | 2.45 | 113.165 |
| cpp | visible | thin | 1.75 | 22640824 | 316.802 | 16566 | 43077 | 753120 | 2 | 3.141 | 113.53 |
| llvm | shared | plain | 1.806 | 22861832 | 233.884 | 15175 | 19969 | 769528 | 9 | 9.555 | 113.487 |
| llvm | shared | thin | 1.82 | 22861832 | 266.446 | 15175 | 28917 | 769584 | 2 | 2.875 | 112.294 |
| llvm | spec | plain | 1.998 | 22643328 | 279.074 | 12650 | 17281 | 769016 | 0 | 5.574 | 117.67 |
| llvm | spec | thin | 1.985 | 22643328 | 286.818 | 12650 | 19372 | 769352 | 0 | 5.14 | 117.3 |
| llvm | visible | plain | 1.792 | 22863432 | 240.198 | 22830 | 28777 | 769576 | 2 | 3.147 | 112.391 |
| llvm | visible | thin | 1.831 | 22863432 | 254.307 | 22830 | 23667 | 769088 | 2 | 2.932 | 112.565 |

A second run interleaved X1–X3 and W binaries on CPU 6 in shuffled order with one warmup and eleven measured rounds. Plain linking, median ns per call. Old and W columns use visible bodies. Reference uses the W specialized split build.

| Workload | C++ old | C++ W | C++ reference | LLVM old | LLVM W | LLVM reference |
|---|---:|---:|---:|---:|---:|---:|
| Twice | 7.777 | 2.643 | 4.784 | 8.261 | 3.161 | 5.908 |
| Same slot | 7.957 | 2.25 | 4.664 | 8.392 | 2.693 | 5.338 |
| Append with spare capacity then set | 6.082 | 3.372 | 4.683 | 5.421 | 2.966 | 5.547 |
| Grow then set | 48.146 | 43.979 | 49.45 | 46.875 | 44.328 | 45.448 |
| Rebuild | 102.997 | 109.43 | 100.369 | 104.323 | 110.075 | 109.217 |
| String twice | 115.49 | 113.151 | 115.318 | 112.946 | 112.264 | 117.399 |
| String spare then set | 83.078 | 82.296 | 88.977 | 83.157 | 83.105 | 91.471 |
| String grow then set | 606.695 | 598.536 | 587.698 | 606.289 | 608.931 | 589.316 |
| String rebuild | 1000.865 | 1036.837 | 1027.26 | 1007.182 | 1019.478 | 1049.917 |

In the visible integer twice caller, both optimized IR files replace two runtime-sized memcpy intrinsics with two `store i64` instructions at offsets 120 and 0, alignment 1. Both x86-64 callers replace two memcpy calls and dynamic offset arithmetic with `mov %rax,0x78(%rcx)` and `mov %rax,(%rcx)`. The comparisons against 15 and 0 remain in order. The surrounding input and output reads still call vector access helpers. The split specialized reference has different inlining opportunities.

Opaque plain twice regresses from 8.719 to 9.361 ns in C++ and 8.745 to 9.459 in LLVM. Its out-of-line body grows from 114 to 153 and 136 bytes respectively. ThinLTO can expose the width across units. Rebuild still has two out-of-line callers, dynamic memmove and a layout fallback. Integer rebuild slowed about 6% in the interleaved run. String results show no comparable speedup to the integer stores. Keep sharing opt-in and review visibility and these costs before X4.

## X4 results

Against G4X.W at `9c86dc006`. No source permission, public ABI, collection layout or default sharing change. The [Integer contract](../../metaprogramming_contract.md#L123) and [indexed updates](../../array_semantics.md#indexed-compound-updates) remain authoritative.

### Implementation

* **X4.1** established the [124-case emission matrix](../../../compiler/tests/compiler_capabilities/shared_vectors/composition.php), a [split generic fixture](../../../compiler/tests/compiler_capabilities/shared_vectors/integer.inc) and [runtime checks](../../../compiler/tests/compiler_capabilities/shared_vectors/integer.phs). The old compiler used 24 specializations in that fixture. Both old backends agreed on the successful run and all seven failure observations.
* **X4.2** separates the range projection from physical reads. A checked update can request bounds, a widening read and live assignment together. A read or append already supplies the stride. Standalone replacement retains the previous layout fallback. A repeated request for the same operation on a binder adds no descriptor.
* **X4.3–4.4** use one [ordered stream](../../../compiler/04_analyze/prepare/shared_generics.php) for standalone Integer calculations and composed vector statements. Index and value operands can reference earlier instructions. Separate scalar results keep both reads alive. Physical arguments use the widening projection. Ordinary integer arguments are already normalized. Prepared execution types select width restoration. Prepared conversions select range checks. All five arithmetic operators share that handling.
* **X4.5–4.6** expose only the native bytes of a converted word at the append or replacement boundary. A compound snapshots its checked old element before the RHS, evaluates its index once and checks the destination again at commit. No slot address crosses an append. Failure preserves earlier committed effects. A constant requiring substitution-specific diagnostics still takes the existing fallback.
* **X4.7** removed the two whole-body Integer emitter branches and consolidated three statement-specific descriptor checks into one shared statement path. The emitters still distinguish individual word and slot instructions. The compiler diff is **242 added, 77 removed, net +165** across nine handwritten files. The 77 include edits to existing lines. There is no net handwritten reduction. Generator and generated deltas are zero.
* **X4.8** keeps the 64-unit visibility budget and gives smaller operation streams priority with deterministic name tie-breaking. In the first split benchmark only four of eight definitions fit in name order. LLVM reported dynamic alloca for fixed temporaries after branches and inlined none of the nine call sites. One reusable eight-byte scratch slot now lives in the entry block. Reads become independent SSA values before reuse. Seven small definitions fit, leaving the long calculation out of line. No global inlining flag was added.

### Verification on dev002

| Emission case | W | X4 |
|---|---:|---:|
| Shared | 8 | 116 |
| Specialized | 109 | 1 |
| Expected diagnostics | 7 | 7 |

The matrix covers 31 forms across int, int32, uint16 and uint32 in both modes. The one remaining specialization admits the large literal for int. Narrow bindings reject it. Generic indexed increment remains rejected. Element-only sibling copies remain on the existing route pending X5. The 176-case Element transfer matrix is unchanged at 130 shared, 36 specialized, eight unpublished and two unsupported weak reads.

The grouped runtime fixture changes 24 concrete signatures and bodies to **12 shared definitions, zero specializations, 12 interned projections and 28 shared calls**. The assertions cover overlapping reads, checked narrow writes, same-width restoration, high unsigned values, signed widening, growth, spare capacity, all five compounds and independent returns. The failure runs check conversion, division, remainder, earlier writes, append size and invalid-index precedence over RHS division by zero.

Both backends passed all six vector groups in specialized, shared, visible and inline modes at O2 with ASan and UBSan, all four vector matrices, paired projections and the shared, composed and Integer generic suites. The previously documented libc++abi allocator mismatch exception applies to throwing harness runs and the Integer suite. Scratch LLVM 18 dependencies were unchanged. All 128 incremental edits per backend and visibility policy agreed with fresh builds. The separate default preset build with numeric and JSON passed 960/990 at -j24. The 30 failed names matched G4X.W exactly. PHP lint and whitespace checks passed. The previous missing field_name purpose comment in emit_cpp/unit.php remains.

### Optimized code

For a visible uint16 indexed addition of 10 at index 1, both optimized callers contain a bounds check, load i16, unsigned range check and store i16. The threshold rejects old values above 65525. The x86-64 LLVM hot path includes these instructions, with cold branches for each failure.

```asm
cmpl    $1, 16(%rdi)
jbe     bounds_failure
movq    8(%rdi), %rax
movzwl  2(%rax), %ecx
cmpw    $-10, %cx
jae     range_failure
addl    $10, %ecx
movw    %cx, 2(%rax)
```

The signed int32 read sign-extends. The uint32 read zero-extends. The typed uint16 addition restores width before the next operation. These were separate optimized probes with small callers, outside the timed benchmark.

### X4 measurements

Run `python3 -B experiments/generic_visibility/vectors.py /tmp/new-directory --integer` from the root with the usual archives. The [nine split callers](../../../experiments/generic_visibility/integer_vectors.phs) exercise eight algorithms with one int binding each. The prior opt-in compiler emitted byte-identical sources to the X4 specialization reference on both backends. This small benchmark measures the cost of the general implementation at one binding. The multi-width grouped test above measures implementation reuse.

Three shuffled compilation samples and eleven timed executions per build on dev002, CPU 6 for execution. Medians in milliseconds and bytes. Plain linking without ThinLTO is the primary comparison. The shared rows keep bodies opaque before linking.

| Backend | Mode | Link | Wall | Lower + emit | PHP peak | Emitted | Optimized IR | Stripped | Typed definitions | Shared definitions | Hot shared calls |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| cpp | shared | plain | 331.162 | 1.577 | 22787472 | 23766 | 60907 | 754784 | 0 | 8 | 9 |
| cpp | shared | thin | 356.304 | 1.568 | 22787472 | 23766 | 61816 | 754632 | 0 | 8 | 7 |
| cpp | spec | plain | 263.475 | 1.928 | 22613512 | 8914 | 17301 | 751760 | 8 | 0 | 0 |
| cpp | spec | thin | 277.042 | 1.926 | 22613512 | 8914 | 14928 | 751840 | 8 | 0 | 0 |
| cpp | visible | plain | 338.873 | 1.597 | 22797264 | 32191 | 62296 | 754512 | 0 | 8 | 3 |
| cpp | visible | thin | 352.756 | 1.636 | 22797264 | 32191 | 41314 | 752776 | 0 | 2 | 3 |
| llvm | shared | plain | 244.804 | 1.582 | 23040384 | 33645 | 37092 | 770648 | 0 | 8 | 9 |
| llvm | shared | thin | 276.263 | 1.577 | 23040384 | 33645 | 43796 | 770440 | 0 | 8 | 1 |
| llvm | spec | plain | 259.126 | 1.826 | 22733208 | 11733 | 14258 | 762632 | 8 | 0 | 0 |
| llvm | spec | thin | 302.049 | 1.843 | 22733208 | 11733 | 11759 | 762680 | 8 | 0 | 0 |
| llvm | visible | plain | 250.217 | 1.656 | 23041984 | 50230 | 43651 | 770472 | 0 | 8 | 1 |
| llvm | visible | thin | 263.489 | 1.629 | 23041984 | 50230 | 25441 | 768792 | 0 | 1 | 1 |

| ns per call, plain linking | C++ spec | C++ opaque | C++ visible | LLVM spec | LLVM opaque | LLVM visible |
|---|---:|---:|---:|---:|---:|---:|
| read_add | 2.452 | 3.402 | 1.58 | 2.573 | 3.341 | 1.166 |
| sum_at | 3.956 | 4.663 | 1.261 | 3.74 | 4.569 | 1.41 |
| put_add | 4.178 | 7.956 | 2.661 | 3.971 | 9.078 | 2.901 |
| inc_at | 4.398 | 7.081 | 1.803 | 5.972 | 7.505 | 1.581 |
| nested_at | 5.49 | 7.947 | 1.585 | 5.271 | 8.782 | 1.585 |
| push_spare | 4.202 | 5.374 | 5.769 | 4.643 | 6.031 | 2.713 |
| push_grow | 41.434 | 44.405 | 46.876 | 41.65 | 48.196 | 42.737 |
| store_read | 4.201 | 8.006 | 2.233 | 4.412 | 15.163 | 2.232 |
| calculate | 15.982 | 24.1 | 26.885 | 21.522 | 24.925 | 24.51 |

For inc_at the optimized integer load, addition and store combine into `addq $0xa,0x78(%rax)` in both executables after one remaining bounds branch. The final observation still calls the vector read helper. The optimizer can merge the two source checks when no intervening effect can change the vector. The W two-store control still emits two fixed i64 stores, both bounds comparisons and no dynamic copy in either caller.

Visible plain linking leaves three hot C++ calls (both push_add sites and calculate) and one LLVM call (calculate). The longer calculation remains outside the visibility budget and is slower than specialization. Computed C++ append also loses to the split reference. The shorter visible paths benefit from inlining unavailable to the split specialized calls. This does not predict a win against a fully inlined specialized body.

Lowering plus emission is cheaper in this sample but C++ native compilation rises from 143.014 to 215.493 ms. LLVM native compilation moves from 135.696 to 127.607 ms. Wall time samples are directional. Visible plain IR grows by 44,995 bytes in C++ and 29,393 bytes in LLVM. The corresponding stripped executable increases are 2,752 and 7,840 bytes. Keep sharing opt-in while reviewing the out-of-line operations, repeated emitted logic and compilation cost. X5 remains open.

## X5 results

Compared with `df91d5993`. Sharing remains opt-in. The source permissions, native runtime and ABI are unchanged.

### X5.1–X5.6 checkpoint

The [permanent matrix](../../../compiler/tests/compiler_capabilities/shared_vectors/locals.php) crosses 12 forms with 11 types. Each admitted case reaches both emitters. The [grouped fixture](../../../compiler/tests/compiler_capabilities/shared_vectors/locals.phs) initially had 25 concrete bindings. The checkpoint produced ten shared algorithms with no residual specializations. Each backend passed specialized, shared, visible and forced-inline builds. [Injected failures](../../../compiler/tests/compiler_capabilities/shared_vectors/locals_lifetime.cpp) cover acquisition one and two, failed output copy, failed live replacement, invalid second index, early return, successful fresh delivery and reverse release. The wider matrix identified a missing managed record layout in the LLVM caller. Publishing the existing sequence layout when binding replacement fixed it. The final fixture adds that record case.

Preparation identifies bindings, short-lived checked addresses and independent owned places. A borrowed slot is consumed immediately by an alias-safe operation. A saved value crossing mutation has independent storage. Integer calculations reuse normalized words. Physical copies retain the element width until delivery. Each admitted addressable local reserves 24 bytes aligned to eight for the current closed set of providers. The 2 KiB scratch budget admits 85 such locals and specializes at 86. This is a bound on payload scratch, not total stack use. Forwarding retains dynamic alignment and its 64-copy limit. C++ activates RAII after a successful copy. LLVM uses ordinary live guards and cleanup edges with one unwind suffix per live depth for both forwarding and locals.

### X5.7–X5.10 closeout

A local immediately returned from acquisition can use the fresh result address directly. The result provider still widens narrow slots. The grouped tests assert that this removes scratch copies for saved and picked and retains the required snapshots for exchange, keep, guarded, changed and pair. A caller with only a managed record sibling write now publishes the record layout even without a separate record argument.

| Matrix | X4 shared | X5 shared | X5 specialized | Other |
|---|---:|---:|---:|---|
| 132 local and snapshot cases | 8 | 71 | 53 | 8 unavailable collection parameters |
| 176 transfer cases | 130 | 149 | 17 | 8 unpublished, 2 unsupported weak reads |
| 75 mutations | 45 | 59 | 15 | 1 unsupported weak read |

The final grouped fixture changes **26 concrete signatures and bodies to ten shared definitions, zero specializations, 12 interned projections and 29 calls**. The seven paired sibling implementations fall to one specialization beside the shared algorithm. The Integer suite now has 35 shared definitions. Preparation changed by +186/−21 lines and the backend by +219/−57. That gives **+327 net handwritten compiler lines**. The implementation count fell, but the compiler grew. No generated code changed.

Both backends passed all seven vector fixtures under all four policies at O2 with ASan and UBSan, the existing sweep, boundary, mutation, transfer and paired projection checks, and shared, composed and Integer generic suites. The existing dev002 libc++abi exception allocator mismatch exemption remains limited to designated failure runs and the Integer suite. Scratch LLVM 18 headers and libraries supplied the missing libc++ development files. The numeric and JSON default preset passed 960/990 at -j24 with the same 30 failed names as X4. After the final return optimization the local suite, matrix, scratch boundaries and incremental checks were rerun. All 135 edits per backend and sharing policy matched fresh output, including unchanged rebuilds. The benchmark's specialized output matched the X4 files byte for byte. Changed compiler files pass style, PHP lint and whitespace checks.

### Performance on dev002

Run `python3 -B experiments/generic_visibility/vectors.py /tmp/new-directory --locals` with the Clang 18 runtime archives. The [full measurements](g4x_x5.csv) cover 12 split builds including ThinLTO. Three shuffled compilation samples and eleven execution samples per build. Times below are medians in ns per call without LTO. Each input starts with 32 elements. Setup, validation and final disposal are outside the timed interval. The timing harness uses repeated fill values. The separate runtime tests use distinguishable values to verify ordering and independence.

| Operation | C++ specialized | C++ shared | C++ visible | LLVM specialized | LLVM shared | LLVM visible |
|---|---:|---:|---:|---:|---:|---:|
| Integer read | 1.608 | 2.928 | 1.225 | 1.91 | 2.918 | 1.173 |
| Integer swap | 5.522 | 11.221 | 1.933 | 6.423 | 11.478 | 1.953 |
| Integer sibling assignment | 3.985 | 6.434 | 2.038 | 5.08 | 6.477 | 2.258 |
| Integer self-append with growth | 52.509 | 49.934 | 46.922 | 46.414 | 50.368 | 50.182 |
| Integer save, clear and append | 5.088 | 7.559 | 3.999 | 5.967 | 8.459 | 8.23 |
| String read | 36.395 | 36.376 | 36.044 | 36.986 | 29.568 | 29.071 |
| String swap | 133.075 | 112.563 | 107.726 | 136.237 | 108.983 | 110.251 |
| String sibling assignment | 95.309 | 64.289 | 63.708 | 98.144 | 67.26 | 65.545 |
| String save, clear and append | 592.757 | 586.823 | 583.523 | 594.106 | 589.007 | 589.859 |

Visible string reads first took 58.429 ns in C++ and 56.833 ns in LLVM. Direct result construction reduced two optimized copy calls to one in each backend. Both visible integer reads compile to the same hot path of bounds check, data pointer load, indexed word load and return. The nine benchmark specializations become five shared bodies. With visibility C++ keeps zero shared calls and LLVM keeps three across nine callers, including both save-clear-append operations and string exchange. ThinLTO leaves the same three in visible LLVM.

| Plain build | Total ms | Lower and emit ms | PHP peak bytes | Optimized IR bytes | Stripped bytes |
|---|---:|---:|---:|---:|---:|
| cpp spec | 270.783 | 2.045 | 22659432 | 31635 | 751536 |
| cpp visible | 319.409 | 1.719 | 22909552 | 46731 | 751840 |
| llvm spec | 288.802 | 2.028 | 22788632 | 14048 | 767704 |
| llvm visible | 244.95 | 1.832 | 23098616 | 24190 | 768048 |

Keep sharing opt-in. Visible C++ adds compilation work and both visible backends grow optimized IR. LLVM integer save-clear-append remains slower. The 53 residual specializations include by-value collection boundaries, records, owners and nullable payloads without the necessary standalone providers. The retained vector provider can still serve immediate sibling operations. General control flow, call composition and broader physical providers remain separate work.

## G4X.C results

Baseline `de8ecdd05`. The source contract, native ABI, scratch budget and specialized default remain unchanged. Sharing is opt-in. The [local matrix](../../../compiler/tests/compiler_capabilities/shared_vectors/locals.php) checks delivery in both emitters. The [grouped runtime test](../../../compiler/tests/compiler_capabilities/shared_vectors/locals.phs) checks independent values, aliasing and repeated writes.

### C1–C4 qualification and argument transport

The [independent storage provider](../../../compiler/04_analyze/prepare/generics.php) supplies normalized words, owned text or an existing closed collection lifetime implementation. A borrow alone still needs no copy. Narrow slots require their own physical width. Retained mutation alone cannot grant independent storage. Generic arguments now reuse the physical snapshots used by ordinary writes and the ordinary hash snapshot operation. Nested vectors use the existing sequence provider. A live collection assignment uses its assignment adapter.

| Matrix | X5 shared | G4X.C shared | G4X.C specialized | Other |
|---|---:|---:|---:|---|
| 132 locals and snapshots | 71 | 88 | 36 | 8 unavailable collection parameters |
| 176 transfer cases | 149 | 150 | 16 | 8 unpublished and 2 unsupported weak reads |
| 75 mutations | 59 | 59 | 15 | 1 unsupported weak read |

Of 53 previous local specializations, 36 stopped at the signature and 17 at physical qualification. Four collection types each gained three by-value forms. Nested integer vectors gained five more forms. Each of the remaining plain record, text-containing record, shared class and nullable integer rows has six signature and three physical fallbacks. These need independent transport or bounded storage and lifetime evidence. No remaining specialization failed body selection. The eight unavailable cases concern vectors of integer hashes and remain separate.

### C5–C8 lowering, lifetime and optimizer visibility

The prepared stream folds an acquisition immediately returned into fresh delivery before counting live locals or requesting lifetime operations. The checked slot instruction shares the vector access path. A single width selection serves multiple checked addresses. The emitted code keeps separate bounds checks in source order. The private convention still distinguishes a normalized output from a physical slot. The redundant forwarded element list was removed. The current call graph already refuses forwarding a vector operation requiring physical projections. X6 must propagate the ordered projections explicitly before relaxing that restriction.

C++ retains its scoped guards. LLVM retains cleanup after successful acquisition and shared reverse unwind paths. A direct read through a returned local now requests just the read projection, with no snapshot descriptor or exception personality. In an adjacent clear and append on the same receiver, lowering knows that size is zero. Capacity can also be zero. Both emitters preserve growth checks and publish the new size after successful acquisition. The test appends twice from an initially empty vector to catch stale use of this fact.

The ten handwritten compiler files changed by +106/−137 lines. Preparation shrank by 19 and the backend by 12, for **31 fewer lines**. Across those files PHP token counts for if and elseif combined fell from 1,019 to 1,016 and foreach from 139 to 135. These are structural counts, not a measure of execution speed. No generator, generated code or runtime edits. Tests grew by 42 lines net.

The same expanded fixture with 37 concrete bindings produced 12 shared bodies plus eight specializations at X5. It now produces 12 shared bodies, zero specializations, 20 interned projections and 40 shared calls. A local paired emission check reduced shared C++ output from 59,254 to 49,963 bytes and LLVM from 131,186 to 119,364 bytes. The specialized reference output was identical for each backend. These counts describe the grouped correctness fixture, independently of the nine benchmark callers.

### C9 verification and measurements

On dev002 both C++ and LLVM passed the vector matrices, projection checks, grouped vector tests under ASan and UBSan, and the shared, composed and Integer generic suites. The existing throwing and Integer harnesses retain the libc++abi allocator mismatch exception. Across shared, visible and inline policies, 147 incremental edits per backend and policy gave 882 checks against fresh builds and no-op rebuilds. The default suite passed 960 of 990. The 30 failed test names matched X5 exactly.

[Raw G4X.C measurements](g4x_c.csv) and [X5 baseline](g4x_x5.csv) use split callers and operations. Each of the 12 builds has three compilation samples and eleven execution samples. The table shows median ns per operation without ThinLTO. Specialized columns use the current reference. X5 and C use caller-visible shared bodies.

| Operation | C++ specialized | C++ X5 | C++ C | LLVM specialized | LLVM X5 | LLVM C |
|---|---:|---:|---:|---:|---:|---:|
| Integer read | 1.608 | 1.225 | 1.194 | 1.839 | 1.173 | 1.371 |
| Integer swap | 5.552 | 1.933 | 1.949 | 6.423 | 1.953 | 2.138 |
| Integer sibling assignment | 4.011 | 2.038 | 2.038 | 5.085 | 2.258 | 2.692 |
| Integer self-append with growth | 50.72 | 46.922 | 47.581 | 46.867 | 50.182 | 47.539 |
| Integer save, clear and append | 5.122 | 3.999 | 3.602 | 6.005 | 8.23 | 4.239 |
| String read | 36.522 | 36.044 | 35.798 | 37.626 | 29.071 | 28.892 |
| String swap | 132.337 | 107.726 | 109.406 | 136.347 | 110.251 | 107.555 |
| String sibling assignment | 95.207 | 63.708 | 64.223 | 98.096 | 65.545 | 65.374 |
| String save, clear and append | 592.666 | 583.523 | 585.826 | 596.691 | 589.859 | 587.276 |

Nine specializations become five shared definitions. Without ThinLTO, opaque shared builds retain nine hot generic calls on each backend. Visible C++ remains at zero and visible LLVM falls from three to zero. Both visible ThinLTO builds also have zero. At Clang's observed threshold of 225, LLVM inline costs for integer and string exchange fell from 195 and 225 to 180 and 210. Both save, clear and append costs fell from 235 to 210. No threshold or forced inlining change was necessary.

| Visible build without ThinLTO | C++ X5 | C++ C | LLVM X5 | LLVM C |
|---|---:|---:|---:|---:|
| Total build ms | 319.409 | 327.865 | 244.95 | 240.94 |
| PHP peak bytes | 22909552 | 22938280 | 23098616 | 23128648 |
| Emitted bytes | 19587 | 19224 | 28447 | 25271 |
| Optimized IR bytes | 46731 | 48160 | 24190 | 27298 |
| Stripped bytes | 751840 | 751920 | 768048 | 767992 |

LLVM integer save, clear and append improved by 48.5%. The shorter LLVM integer read, swap and sibling assignment regressed against X5, though all three beat the specialized reference here. String save, clear and append remains near 586 ns on both backends. Emitted bytes fell while optimized IR grew. Total build time moved in opposite directions and the samples do not establish a general compilation speedup. Keep visibility opt-in and recheck the short operations when measuring X6.
