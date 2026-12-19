# G4C.3 — Shared vector mutation and lifetime

Doc Status: planning

Audit of `cbee73414`. The original audit and agreed order precede the [implementation results](#g4c3-results). The [vector contract](../../vector_slice.md#L272) owns source behavior. The [G4 plan](generic_collection_composition.md#suggested-goals) separates vector operations from hash operations and cross-composition.

## Baselines

In the [G4C.2 sweep](../../../compiler/tests/compiler_capabilities/shared_vectors/sweep.php), reserve, clear and resize account for 8 + 6 + 6 = 20 of the 35 open cells per route. 16 of their 36 cells emit. No mutation in this trio selects a shared algorithm.

Additional dev002 probes used [observe.php](../../../compiler/tests/compiler_capabilities/shared_vectors/observe.php) on 15 element shapes. For each column, replace the body with one statement in a writable vector function. Include only the arguments used. Compare the concrete function with a concrete wrapper forwarding to the generic function, sharing disabled and enabled. Example in PHP flavor.

```php
function f<T>(vector<T> &$a, int $n, T $v):void { $a->resize($n,$v); }
function g(vector<int> &$a, int $n, int $v):void { f<int>($a,$n,$v); }
```

All 225 cases prepared. Each row held for all three routes. E reached C++ and LLVM emission, L stopped in lowering. No shared bodies were selected. These probes do not execute the generated code.

| T | reserve(n) | clear() | resize(n,v) | resize(n,a[0]) | compact(n) |
|---|---|---|---|---|---|
| int, string, S | E | E | E | E | E |
| C | L | E | E | E | E |
| weak<S> | L | E | E | L | E |
| uint32 | L | L | L | L | E |
| bool, float | L | E | L | L | E |
| ?int | E | L | E | E | E |
| vector of int, string, S, C, bool or ?int | L | L | L | L | E |
| Both emit per 15 | 4 | 7 | 6 | 5 | 15 |

S and C each have one int field. Each route emits 37/75. The weak indexed fill adds a separate read requirement. Keep that read visible as a separate outcome.

## Findings

- [Generic selection](../../../compiler/04_analyze/prepare/shared_generics.php#L105) recognizes append statements and selected returned observations and reads. A void receiver method statement has no plan. The [binding exception](../../../compiler/04_analyze/prepare/generics.php#L232) for a collection-valued input assumes the second parameter. A dynamic resize fill can be third. [Argument staging](../../../compiler/05_backend/lowering/calls.php#L686) also assumes particular vector snapshot representations.
- [Ordinary reserve and clear](../../../compiler/05_backend/lowering/calls.php#L258) test different receiver and element families. [Resize](../../../compiler/05_backend/lowering/collections.php#L38) excludes bool and float wrappers and restricts application fills to handles, optional elements and selected simple records. Reuse receiver retention and count conversion. Preserve hash routing, vector_filled and other existing consumers of resize helpers.
- [C++](../../../compiler/05_backend/emit_cpp/sequences.php) and [LLVM](../../../compiler/05_backend/emit_llvm/sequences.php#L204) already support sequence actions. [Native helpers](../../../compiler/05_backend/native/sequence.hpp#L147) check signed counts and byte limits using a separate width. [LLVM exports](../../../compiler/05_backend/emit_llvm/native/packs.cpp#L84) take a sequence pointer, while shared append already accepts vector_storage. An arbitrary wrapper is not a sequence object. Use the qualified common storage address and keep the exported calling convention.
- [Physical storage](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L77) already holds width, alignment and lifetime operations, relocates the live prefix, clears while retaining capacity and rolls back a partially copied suffix. Growth reads an aliased fill before relocation. The raw unsigned methods alone omit the signed and byte-limit checks. A header proves neither actual stride nor compatible fill storage.
- [Physical element qualification](../../../compiler/types/definition.php#L397) currently concerns transfer between call storage and slots. Reserve and clear never transfer an individual argument into a slot. Resize must have a stable physical fill. Exact input, staged conversion and unavailable projection are distinct cases. Reuse a prepared by-value snapshot where valid. Preserve the specialized path for unproved projections.

## Proposed order

| Slice | Work and exit test |
|---|---|
| G4C.3.1 | Freeze both matrices. Keep literal and dynamic counts, independent and indexed fills, compact as a control, negative and oversized requests, and explicit runtime expectations. |
| G4C.3.2 | Recognize prepared writable method statements. Record count and fill roles by binding position, evaluation order and failure effects. Reject unqualified plans before publication and retain specialization. |
| G4C.3.3 | Share the checked storage boundary using the retained layout width. Preserve the 24-byte layout and existing symbols. Verify error precedence and both native and application storage. |
| G4C.3.4 | Route ordinary and shared clear and reserve through that boundary. Require no separate element descriptor or copy operation at the call. Verify capacity, relocation and final release. |
| G4C.3.5 | Prepare resize fill delivery by physical compatibility. Cover typed narrow slots, scalar wrappers, nullable state, records, owners and nested rows. Keep unsafe or unsupported reads separate. |
| G4C.3.6 | Emit checked resize through the same provider on C++ and LLVM. Exercise retained receivers, once-only fills even on shrink and zero, aliasing, exception cleanup and rollback with spare capacity and growth. |
| G4C.3.7 | Remove superseded concrete selection, check existing compact and vector_filled paths and count handwritten and generated dispatch separately. |
| G4C.3.8 | Replay both matrices and grouped instrumented programs on dev002. Compare clean and incremental builds, canonical body counts, native calls, compilation, execution, IR and binary size. Benchmark clear with live elements and resize with real growth separately from no-op paths. |

Aim for 177/192 per original route while preserving every prior success. Count physical sharing independently. Keep compact as a control, defer erase, traversal and general weak reads. No new source permissions, layout changes, new public descriptors or default sharing change are proposed.

## G4C.3 results

All eight slices keep the source contract, 24-byte storage, exported native calling convention and opt-in sharing. New generated source needs the updated generated headers. No descriptor is added to a vector or passed separately to these three algorithms.

[Preparation](../../../compiler/04_analyze/prepare/shared_generics.php) accepts one prepared writable receiver statement, void return, identity conversions and positional operands. Counts can be literals or int parameters. Resize requires a by-value fill from the corresponding binder. The [binding check](../../../compiler/04_analyze/prepare/generics.php) keeps unproved call-to-slot projections specialized.

```php
if ($plan->vector === generic_vector_op::resize && !vector_storage_kind::direct_element($this->generic_arguments[0])) return false;
```

[Ordinary lowering](../../../compiler/05_backend/lowering/collections.php) retains the receiver before evaluating the count and fill. Application resize reuses staged typed element writes. Native wrappers use their published methods, including regex capture rows. Scalar fill transport now uses the same representation query as other scalar arguments.

```php
$transport = self::payload_argument($type->element_type, 'exact_int');
$args[] = new lowered_runtime_argument($transport, $this->word_operand($type->element_type, $value, $site->conversion(2)));
```

[Checked storage](../../../runtime/src/sequence/shared_vector_storage.hpp) validates negative counts, then byte capacity using the retained width. The existing provider enforces the 32-bit limit, copies the suffix and performs rollback. Generated wrappers and C++ shared operations use these checks. LLVM keeps the existing helper symbols and width argument, reading width from the retained layout for ordinary and shared operations. This avoids forming a size expression on an opaque nested LLVM type. The support implementation accepts the common storage base. Compact remains a control and retains its existing signed validation.

### Matrices

Dev002, PHP preparation through C++ and LLVM emission. Run each PHP file in [shared_vectors](../../../compiler/tests/compiler_capabilities/shared_vectors) listed below with a separate temporary directory argument. Emission success requires both backends. Counts for separate matrices overlap and should not be added.

| Matrix | Before | After | Shared after | Remaining |
|---|---:|---:|---:|---:|
| sweep.php, concrete and specialization, each | 157/192 | 177/192 | 0 | 15 |
| sweep.php, sharing enabled | 157/192 | 177/192 | 91 | 15 |
| mutations.php, each route | 37/75 | 74/75 | 34 with sharing | 1 |
| boundaries.php, sharing enabled | 326/345 | 342/345 | 34 | 3 |

The original 63 shared cells gained 12 reserves, 12 clears and four resizes. All 36 targeted cases emit on all routes. Remaining failures are remove 3, read-only traversal 2, writable traversal 8 and weak reads 2. In the 15-shape matrix reserve, clear, resize from a parameter and compact all emit for every shape. Indexed fill still needs an unsupported weak read. The independent boundary probes leave three weak uses. The 126-case G4A replay in both modes retains 67 emissions, 44 unpublished, 14 storage gaps and one weak read.

[Grouped execution](../../../compiler/tests/compiler_capabilities/shared_vectors/run.sh) uses OPT=-O2, ASan and UBSan for Clang-compiled C++ and ASan attributes for generated LLVM. Specialization, opaque, visible and forced-inline modes passed. The [mutation fixture](../../../compiler/tests/compiler_capabilities/shared_vectors/mutate.phs) goes from 46 specialized bodies to 11 plus four canonical algorithms (including a literal-count resize), 37 shared calls and zero descriptor constants. The four exact generic fills are int, string, vector of int and vector of string. Other fills use existing typed representations. Indexed fills remain specialized. No general weak read, user-destructor relocation or new element publication is introduced.

[Failure injection](../../../compiler/tests/compiler_capabilities/shared_vectors/mutation_lifetime.cpp) throws on the third suffix copy with spare capacity and growth. It checks live counts and retained contents, aliasing during growth, shrinking, repeated clear, error categories and count precedence. The dev002 libc++abi allocator mismatch workaround is limited to bounds/error subprocesses and the existing separate Integer suite. The [regex-enabled focused check](../../../compiler/tests/compiler_capabilities/shared_vectors/capture_rows.sh) passed both backends in an isolated build. The larger regex module fixture stops before these operations on existing result reassignment and extraction diagnostics in main.phs and rewrite_rules.phs.

The composed, shared, Integer and capability groups passed. The [incremental replay](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) covers 71 edits per backend and visibility mode, including changing the operation, count form and arity. Resident and clean output matched. Default CTest with 24 jobs passed 962/990 with the same 28 failing names as G4C.2. The PHP style check retained its baseline findings.

### Performance

[Raw medians](g4c3_mutations.csv) from [vectors.py](../../../experiments/generic_visibility/vectors.py) with a new directory and `--mutations`. Dev002, Clang 18, libc++, -O2 -g0, serial split compilation, LLD one thread, one ThinLTO job for ThinLTO rows, reused runtime archives, no PCH or compilation cache. Three shuffled compilation samples and eleven checked executions per build on CPU 6. The table uses plain builds. Frontend and backend are cumulative Clang trace times, optimization is inside the backend, native and total are wall times. LLVM shared builds have no C++ adapter unit on this fixture. The benchmark sources matched final emission byte for byte.

| Measurement | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| PHP ms | 116.7 | 119.9 | 119.2 | 115.6 |
| Clang frontend ms | 33.6 | 40.8 | 22.7 | 0 |
| LLVM backend ms | 12.0 | 17.7 | 15.6 | 13.0 |
| Optimizer ms | 4.1 | 8.4 | 5.5 | 5.6 |
| Link ms | 48.5 | 40.9 | 41.6 | 45.3 |
| Native wall ms | 136.3 | 144.1 | 134.3 | 99.3 |
| Total wall ms | 259.0 | 266.2 | 255.4 | 226.1 |
| Emitted bytes | 6001 | 8817 | 9931 | 5851 |
| Optimized IR bytes | 20457 | 20889 | 13837 | 6802 |
| Stripped bytes | 641816 | 641832 | 660048 | 659488 |
| Reserve 32 live ints to 128, ns | 60.28 | 60.33 | 65.98 | 60.76 |
| Retain existing capacity, ns | 3.07 | 2.64 | 3.29 | 2.86 |
| Clear 32 ints, ns | 2.65 | 2.43 | 2.85 | 2.64 |
| Resize 32 to 128 ints with growth, ns | 329.93 | 350.79 | 329.94 | 309.50 |
| Same with spare capacity, ns | 281.84 | 280.76 | 260.70 | 260.89 |
| Clear 32 strings, ns | 394.12 | 387.41 | 387.41 | 390.60 |
| Grow 4 to 32 strings, ns | 826.12 | 810.11 | 831.97 | 809.40 |
| Shrink 32 to 2 strings, ns | 747.63 | 707.86 | 751.97 | 705.18 |
| Reserve 32 live strings to 64, ns | 507.94 | 517.20 | 499.64 | 518.58 |

Each timed wrapper includes its source-level result observation. The [driver](../../../experiments/generic_visibility/mutations.cpp) populates a distinct vector before each timed call and verifies sizes, capacity and return sums outside timing. The fixture has six specialized bodies or three canonical shared algorithms. Visible builds eliminate all nine shared calls from optimized callers. Opaque builds retain nine. Integer growth is slower for visible C++ and faster for visible LLVM in this run. Keep specialization as the default. These are comparisons within G4C.3, not a time series against a different G4C.2 workload.

### Dispatch and size

Three separate lowering branches for record/owner clear, record/optional reserve and integer/string reserve were removed. The existing vector member path now handles all three operations. Across changed compiler PHP files the G4C.2 count of lines containing a concrete type_vector_* name plus an if, elseif or match arrow fell from 15 to 13. Concrete name occurrences fell from 32 to 29. This metric excludes storage-kind decisions and new operation selection. Lowering shrank by 13 lines overall.

Two generator templates now call the shared checks. Four reserve/resize wrapper pairs in the default dev002 publication lose 16 duplicated conditional checks and 24 lines. The regex-enabled publication has 15 pairs, removing 60 checks and 90 lines. The common checked count adds two conditions. Compact keeps its own checks. No generated PHP dispatch changed.

Relative to cbee73414 the added / changed / removed line counts are compiler 79 / 27 / 45, runtime 11 / 0 / 0, generator templates 0 / 2 / 6, tests 327 / 19 / 2, benchmark code 69 / 3 / 1, planning Markdown including the audit 128 / 1 / 0 and result CSV 13 / 0 / 0. Paired replacements count once as changed. The complete compiler grew by 34 lines.
