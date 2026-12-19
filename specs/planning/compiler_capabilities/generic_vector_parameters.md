# G4C.2 — Vector parameter storage and physical element qualification

Doc Status: planning

Audit of `9c0c195ce` on dev002. The initial audit and agreed order precede the [implementation results](#g4c2-results).

## What the baseline measures

The [G4C.1 sweep](../../../compiler/tests/compiler_capabilities/shared_vectors/sweep.php) uses an ordinary wrapper with a const or writable vector reference. All 16 operations per shape need that signature before the wrapper can run. For `T = bool, ?int, vector<S>, vector<C>` the 64 blocked cells therefore give four repeated parameter failures. They give no evidence about the body after that check. The [other 21 lowering failures](generic_vector_operations.md#g4c1-results) occur elsewhere. Five successful shared presence checks still lack ordinary lowering.

## Independent probes

Two temporary PHP runs used the sweep's preparation and dual-emission harness with sharing enabled, 15 element shapes and 11 plus 12 probes per shape. Each probe was a separate PHS program. The table shows selected results. S is a single-int struct and C a single-int class. Each row describes the entire vector passed. A dash means lowering failed after successful preparation. Each successful cell reached both emitters.

| Vector | Empty local | Local copy | Local count | Const ref | Writable ref | Value | Value call returning 1 | Return local | Generic count from local |
|---|---|---|---|---|---|---|---|---|---|
| int, string elements | yes | yes | yes | yes | yes | yes | yes | yes | shared |
| S, C, uint32 elements | yes | yes | yes | yes | yes | yes | yes | yes | shared |
| `weak<S>` element | yes | yes | yes | yes | yes | yes | yes | yes | specialized |
| `vector<int>`, `vector<string>` elements | yes | yes | yes | yes | yes | yes | yes | yes | shared |
| bool, float elements | yes | yes | — | — | — | yes | yes | — | — |
| ?int element | yes | yes | yes | — | — | — | — | — | — |
| `vector<S>`, `vector<C>`, `vector<bool>`, `vector<?int>` elements | yes | yes | — | — | — | — | — | — | — |

Reference and value signature probes return a constant. Return probes construct an empty local and return it by value. Generic count calls originate from a local to remove the ordinary wrapper as a prerequisite. A second by-value probe with count in the body fails for bool and float even without a caller. The ordinary local capacity probe emits for all 15 shapes. Ordinary local `has(0)` emits only for int and string in this set. Unexecuted read probes on empty inputs test compilation only.

Five additional populated programs each ran on C++ and LLVM with Clang at -O1, libc++, the existing runtime archives and sanitizer-linked executables. All ten exited successfully. Direct LLVM IR did not receive additional sanitizer instrumentation in these probes.

| Test | Observed |
|---|---|
| bool and float, separately | A by-value function returned element zero from [true] or [1.5]. |
| nullable int | Copied [null,7], appended null to the original and checked independent size, absence and payload. |
| nested S | Constructed an outer vector from a row, read the row, appended to the original and checked copied size and field value. |
| nested C | Read a row, mutated the original object's field and observed the new value through the copied handle. |

## Where selection diverges

1. [Signature lowering](../../../compiler/05_backend/lowering/scalars.php#L57) asks for a native borrow, then tests [sequence categories](../../../compiler/05_backend/lowering/scalars.php#L96) and later handles some [native snapshots](../../../compiler/05_backend/lowering/scalars.php#L146). [Native vector storage](../../../compiler/05_backend/lowering/declarations.php#L944) recognizes int and string. Bool and float have native value handling and indexed reads through other routes.
2. [Nested sequence discovery](../../../compiler/05_backend/lowering/sequences.php#L92) recurses through recognized collection children. A row with record or class elements has no qualifying collection child at its leaf. [Local layout selection](../../../compiler/05_backend/lowering/sequences.php#L127) can still represent that row as a sequence, and can obtain [nullable slot storage](../../../compiler/05_backend/lowering/carriers.php#L237). The local fallback for a vector child alone is insufficient proof for arbitrary native wrappers.
3. [Cardinality](../../../compiler/05_backend/lowering/calls.php#L538), [argument delivery](../../../compiler/05_backend/lowering/calls.php#L744) and [return eligibility](../../../compiler/05_backend/lowering/sequences.php#L255) use different tests. Fixing a parameter alone exposes additional failures. Changing the native vector helper globally could also alter callbacks and returns.
4. [Generic binding](../../../compiler/04_analyze/prepare/generics.php#L185) tests physical slots in preparation and requires addressable generic arguments even for header-only operations. [Whole-value descriptor children](../../../compiler/types/definition.php#L357) currently associate the sequence case with a vector of int child. Broadening that case indiscriminately would publish incorrect descriptors.
5. [Native sequences](../../../compiler/05_backend/native/sequence.hpp#L11) already use the common header and retain distinct strong and weak policies. LLVM uses separate owner and nested layout providers for the nested class program. Equal pointer widths cannot interchange these policies.

## Agreed implementation order

| Slice | Work and acceptance test |
|---|---|
| G4C.2.1 | Freeze separate signature, local, caller, return and operation expectations. Add float and nested controls to the original matrix without changing its denominator. |
| G4C.2.2 | Keep permission, passing mode and operation requirements in preparation. Resolve physical support once for each closed binding before publishing shared or specialized demands. Keep specialization available on missing proof. |
| G4C.2.3 | Reuse existing physical providers. Distinguish wrapper or sequence, dense header, whole-value lifetime and exact element slot. Derive child identity recursively and invalidate dependent callers when a child changes. |
| G4C.2.4 | Route direct synchronous const and writable parameters through the common query. Verify a real caller for each, including aliases and mutation. |
| G4C.2.5 | Add qualified by-value snapshots and copies returned from these functions. Preserve owned results, unwinding and fresh versus live delivery. Keep callbacks, async and foreign ABI expansion separate. |
| G4C.2.6 | Use one header qualification for ordinary and shared count, empty, capacity and has. Avoid demanding an element descriptor for these operations. |
| G4C.2.7 | Require an exact physical slot for shared reads and append. Prove width, alignment, conversions to and from call storage and acquisition semantics. Retain fallback for unproved projections. |
| G4C.2.8 | Replay all routes and classify newly reachable failures by operation. Check both native backends, copy independence, alias identity, nullable state, weak expiry, failed copies, incremental edits, implementation counts, compile time and execution. |

Keep the 24-byte layout, existing source permissions and opt-in sharing. A successful parameter pass should eliminate avoidable signature failures and preserve the original successes. Treat general mutation, traversal and any missing per-element transfer adapters as separately measurable work. No requirement to make every operation share a body in this pass.

## G4C.2 results

G4C.2.1–2.8 keep the existing source permissions, 24-byte vector, native symbols and opt-in sharing. Direct synchronous parameters use [one storage query](../../../compiler/05_backend/lowering/sequences.php) across reference modes. Native wrappers retain their own copy and destruction operations. Application sequences derive the slot from the child, including record, owner and optional leaves. Header observations can borrow the vector even when an element cannot use generic call storage. An int transported as a word supplies no proof of an eight-byte physical slot.

From [signature lowering](../../../compiler/05_backend/lowering/scalars.php) and [generic preparation](../../../compiler/04_analyze/prepare/generics.php), respectively.

```php
$parameter_types[$i] = $vector->value;
$inputs[] = match ($p->mode) {
    passing_mode::value => 'snapshot', passing_mode::reference => 'place', passing_mode::readonly_reference => 'view',
};
```

```php
$type = $this->descriptor_type($plan, $slot);
if (!vector_storage_kind::direct_element($type)) return false;
```

The [physical provider](../../../compiler/types/definition.php) keeps exact shared read and append eligibility at int, string, vector of int and vector of string. Whole-copy eligibility stays independent. The two emitters reuse native wrapper policies for bool and float rows. LLVM loads header size and capacity at offsets 16 and 20 and compares full-width unsigned indices. Ordinary has retains a shared field receiver across an index that rebinds its owner. No new callback, async or imported ABI coverage is claimed.

### Matrices and runtime evidence

Run [boundaries.php](../../../compiler/tests/compiler_capabilities/shared_vectors/boundaries.php) and [sweep.php](../../../compiler/tests/compiler_capabilities/shared_vectors/sweep.php) separately with PHP and a new temporary directory as the sole argument on dev002. Each case must prepare and reach both emitters to count as emitted. These programs check compiler coverage. Empty-vector read probes are never executed.

| Matrix | Emitted before → after | Shared before → after | Missing parameter storage | Other lowering failures |
|---|---:|---:|---:|---:|
| 15 shapes × 23 independent probes | 210 → 326 | 18 → 34 | 83 → 0 | 52 → 19 |
| 12 shapes × 16 operations, concrete | 102 → 157 | 0 → 0 | 64 → 0 | 26 → 35 |
| Same, specialization | 102 → 157 | 0 → 0 | 64 → 0 | 26 → 35 |
| Same, sharing enabled | 107 → 157 | 43 → 63 | 64 → 0 | 21 → 35 |

All prior emissions survive. Of the 64 blocked cells, 49 now emit and 15 expose an operation gap. Ordinary has gained six more cases and shared has gained one on previously reachable shapes. All four observations emit on 12 of 12 shapes, and share without an element callback. The 35 open cells per route comprise remove 3, reserve 8, clear 6, resize 6, traversal 2, writable traversal 8 and weak reads 2. The independent probes leave 16 clear cases (local and reference forms) and three weak element uses. The [G4A matrix](../../../compiler/tests/compiler_capabilities/generic_collections/sweep.php) gives 67 emissions (previously 57), 44 unpublished, 14 lowering gaps and one weak read restriction with sharing off and on.

[Grouped tests](../../../compiler/tests/compiler_capabilities/shared_vectors/run.sh) passed with OPT=-O2 on dev002, C++ and LLVM, specialization, opaque sharing, visible and forced inline. ASan instruments the direct IR functions. UBSan applies to Clang-compiled C++ sources. The existing libc++abi allocator mismatch workaround is confined to the bounds subprocess and separate Integer suite. Tests include failed acquisition, aliasing growth, snapshot independence, weak expiry, nullable state, deep record rows, shared class identity, receiver rebinding and maximum uint32 through specialized access.

| Populated fixture | Specialized signatures and bodies | Remaining specialized bodies with sharing | Shared algorithms | Descriptor constants | Shared calls |
|---|---:|---:|---:|---:|---:|
| Original plus five presence checks | 28 | 0 | 7 | 4 | 36 |
| Parameter and nested storage | 39 | 1 | 4 | 0 | 38 |

The remaining body serves uint32 indexed reads. Its slot is four bytes. The two fixtures are separate programs. Composed generics, shared generics, Integer and capability suites passed. [Incremental checks](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) compare resident and clean outputs across 64 revisions per backend and visibility mode, including changed child types and restored bindings. Default CTest with 24 jobs passed 962/990 with the same 28 failing names as G4C.1.

### Handwritten dispatch

Across changed preparation and backend PHP files, lines containing a concrete `type_vector_*` name and an if, elseif or match arrow fell from 52 to 40. In types/definition.php these lines rose from 3 to 6. Net reduction is nine concrete dispatch lines. Concrete vector name occurrences fell from 97 to 78 across both groups. This counts source sites, including multi-condition lines once. Storage-kind selection and physical ABI distinctions remain. Generated dispatch and generator changes are zero.

### Performance on dev002

[Vector observations and operations](g4c2_vectors.csv) and [whole-value delivery](g4c2_delivery.csv) use the [G4C.1 method](generic_vector_operations.md#performance). Clang 18, libc++, -O2 -g0, serial split compilation, LLD with one thread and one ThinLTO job, reused archives, no PCH or compiler cache. Three shuffled compilation samples and eleven checked executions per build on CPU 6. The vector file includes plain and ThinLTO results. The table shows plain medians. Frontend, backend and optimizer are cumulative trace times with optimization nested in the backend. Native and total are wall times.

| Vector fixture | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| PHP ms | 119.4 | 115.7 | 122.0 | 122.9 |
| Clang frontend ms | 33.3 | 44.9 | 22.5 | 21.7 |
| LLVM backend ms | 19.5 | 28.4 | 18.9 | 24.9 |
| Optimizer ms | 8.4 | 16.4 | 7.7 | 12.1 |
| Link ms | 45.6 | 53.5 | 47.4 | 47.7 |
| Native wall ms | 136.9 | 174.5 | 147.0 | 154.2 |
| Total wall ms | 259.6 | 292.3 | 269.3 | 273.1 |
| Emitted bytes | 8276 | 12367 | 11668 | 12824 |
| Optimized IR bytes | 29264 | 32445 | 16783 | 21163 |
| Stripped bytes | 639464 | 639384 | 657248 | 657312 |
| Count ns | 1.543 | 1.097 | 1.416 | 1.097 |
| Checked read ns | 1.534 | 1.096 | 1.753 | 1.096 |
| Scan ns/element | 1.325 | 0.218 | 1.763 | 0.224 |
| Reserved append ns/element | 2.667 | 1.570 | 3.098 | 1.566 |
| Growing append ns/element | 3.072 | 1.758 | 3.298 | 1.536 |
| String read ns | 28.339 | 27.608 | 29.968 | 25.492 |
| String append ns/element | 53.420 | 51.045 | 53.905 | 50.571 |
| Separate direct int vector copy ns | 27.068 | 16.346 | 23.730 | 16.997 |
| Separate forwarded copy ns | 37.825 | 16.065 | 45.632 | 16.653 |

The first run included the application sequence implementation for native size and capacity. C++ visible frontend took 173.0 ms and total 416.7 ms. Qualifying the include reduced emitted bytes from 19,737 to 12,367 with identical optimized IR size. The boundary test checks this dependency. Compared with [G4C.1](g4c1_vectors.csv), visible C++ total rose from 276.0 to 292.3 ms and LLVM fell from 281.1 to 273.1 ms. The latter scan moved from 0.238 to 0.224 ns/element. These are separate runs of small existing fixtures. The newly supported shapes have correctness evidence and no equivalent pre-change runtime baseline.

### Review

Keep the existing opt-in policy. Reserve, clear and resize account for 20 of the 35 gaps. A follow-up should first separate capacity changes from construction and destruction of live slots. Writable traversal and weak reads require independent lifetime rules.

Relative to 9c0c195ce, added / changed / removed lines are 157 / 61 / 45 in the compiler, 247 / 38 / 28 in tests, 137 / 1 / 0 in planning Markdown including the initial audit, and 22 / 0 / 0 in measurement CSVs. Paired replacements count once as changed. Handwritten compiler size grew by 112 lines. The style checker reproduces its existing findings unchanged.
