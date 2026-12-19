# G4C.4 — Physical element transfer, replacement and removal

Doc Status: planning

Audit of `c532ebea9`. See [G4C.4 results](#g4c4-results) for implementation and verification. Preserve the [vector contract](../../vector_slice.md), [evaluation order](../../expression_evaluation.md), ABI, current publication and opt-in sharing. This is part of [G4C](generic_collection_composition.md#g4-roadmap). Authored collection engines remain a separate goal after G4.

## Evidence

The [G4C.3 program](../../../compiler/tests/compiler_capabilities/shared_vectors/mutate.phs) had 46 specializations with sharing off. With sharing on it retained 11 specialized resize bodies alongside four shared algorithms. The remaining fills were bool, float, uint32, ?int, S, C, weak<C> and rows of bool, ?int, S and C. All ran successfully on both backends. Its direct fills were int, string, vector<int> and vector<string>.

Temporary dev002 probes used [observe.php](../../../compiler/tests/compiler_capabilities/shared_vectors/observe.php) to prepare and emit both backends. Each operation was an individual function with only the parameters used, a const vector reference for read and writable reference otherwise. The concrete wrapper invoked the same body directly or forwarded to f<T> with sharing disabled and enabled. S and C have one int field. The independent matrix uses weak<S>.

| Body | Both emit per 15 shapes, each route | Shared plans with sharing enabled |
|---|---:|---:|
| return a[i] | 14 | 4 |
| a[] = v | 15 | 4 |
| a[i] = v | 15 | 0 |
| return a.remove(i) | 12 | 0 |
| return a.remove(0) | 12 | 0 |
| a.resize(i,v) | 15 | 4 |
| a.resize(7,v) | 15 | 4 |
| a[i] = a[0] | 14 | 0 |

112/120 emitted per route, 360 probes total. Each column used int, string, S, C, weak<S>, uint32, bool, float, ?int and rows of int, string, S, C, bool and ?int. The four shared shapes match the direct fills. The failed reads involve weak<S>. Both remove forms fail for S, uint32 and ?int. The [original sweep](../../../compiler/tests/compiler_capabilities/shared_vectors/sweep.php) counts variable removal once. Closing those three cells would give 180/192. The other 12 are two weak reads and ten traversal cases. The temporary probes measure emission only.

An additional seven shapes × eight operations × three routes exposed boundaries hidden by the 15 shapes. Column order matches the table. E means both emit, L unsupported lowering, X LLVM lifetime error, P unavailable publication. Results agreed across routes.

| T | Outcome |
|---|---|
| M with a string field | XXXLLLLX |
| H with a C field | EEELLLLE |
| ?string, int32 | EEELLEEE |
| byte | PPPPPPPP |
| shared<S>, vector<vector<int>> | EEEEEEEE |

A separate populated reproducer passed on dev002 with Clang C++ -O2 and ASan/UBSan. LLVM stopped with `LLVM vector element lifetime is unavailable for r_M`. It also fails on the read function without a caller. The [LLVM policy](../../../compiler/05_backend/emit_llvm/sequences.php#L53) recognizes selected managed layouts and otherwise rejects managed elements. Investigate the existing stored-value provider before widening admission.

```php
struct M {public string $text;}
function read_at(const vector<M> &$a,int $i):M {return $a[$i];}
$x M; $x->text="original";
$a vector<M> = [$x];
$y = read_at($a,0);
$x->text="changed";
if ($y->text!=="original") {return 1;}
return 0;
```

## Decisions to separate

- **Call representation and physical slot.** [Exact qualification](../../../compiler/types/definition.php#L397) and [binding](../../../compiler/04_analyze/prepare/generics.php#L185) restrict shared resize. The [ordinary typed staging](../../../compiler/05_backend/lowering/sequences.php#L190) can already create narrow words, optional slots, retained handles and nested values. Bind a source input role and conversion during preparation. Lower an exact slot, a scoped physical snapshot or the existing specialization. Share one body after projection. A source by-value snapshot can serve directly when independent and compatible. Do not copy it twice.
- **Fresh acquisition and live replacement.** Resize reads a stable fill. Append constructs into fresh storage. Set writes a live slot. Read copies out to a result. These require different lifetime proofs. Preserve receiver retention and key order, acquire the source once and resolve the current destination at the contract's commit point. Never cache an interior pointer across possible growth. Test invalid indices, RHS rebind, same-slot and sibling alias, throwing acquisition and old-value final release.
- **Existing replacement helper.** [relocatable::replace](../../../compiler/05_backend/native/generic_storage.hpp#L40) stages a copy, drops the old target and consumes the staged value. It has a [native test](../../../compiler/tests/compiler_capabilities/composed_generics/lifetime.cpp). The vector layout's move leaves its source alive for later destruction. [Owner assignment](../../../compiler/05_backend/native/sequence.hpp#L115) installs the new owner before releasing the old one. A destructor can observe that order. Reuse typed live assignment wherever required. A fresh copy over live storage, destructive relocation without lifetime proof or using shift_left as arbitrary assignment is unsafe.
- **Removal.** [Lowering](../../../compiler/05_backend/lowering/calls.php#L260) recognizes nested sequences and handles explicitly. [Storage](../../../runtime/src/sequence/shared_vector_storage_impl.hpp#L183) already shifts and destroys the tail. [Native policies](../../../runtime/src/sequence/vector_element_layout.hpp) provide typed nonthrowing assignment. The [owner policy](../../../compiler/05_backend/native/sequence.hpp#L25) releases the removed owner and clears the moved tail. Byte shifting requires a proven trivial policy. A missing shift callback alone gives insufficient evidence for a record with custom destruction. Return false on negative and out-of-range indices. Preserve order and capacity. Qualify the common storage base before using the existing LLVM helper across native wrappers.
- **Weak semantics.** Copying a weak handle as a fill or replacing it does not lock it. The unsupported ordinary weak value read is a separate question. Keep explicit lock and expiry semantics unchanged.

## Proposed slices

| Slice | Acceptance evidence |
|---|---|
| 1 | Freeze both new matrices alongside the 192-case sweep. Separate publication, lowering, emission and execution. Record exact and staged call counts. |
| 2 | Derive operation-specific slot requirements from the resolved binding. Validate physical size, alignment, representation, acquisition and cleanup. Keep source permissions unchanged. |
| 3 | Audit and repair the admitted managed-record lifetime gap on both backends. Check owner-bearing records separately. Keep unproved cases out of shared plans. |
| 4 | Extract reusable typed input staging. Target all eleven remaining resize specializations and verify that argument order, ownership, exceptional cleanup and the literal-count form survive. Count any residual specializations by reason. |
| 5 | Reuse input staging for append and independent result delivery for read where proved. Preserve weak read boundaries. |
| 6 | Share indexed replacement where live assignment is proved. Keep provider assignment when observable ordering or lifetime requires it. Review any need for an ABI extension before adding one. |
| 7 | Share literal and variable removal through the retained shift policy. Exercise empty, first, middle, last, invalid, repeated removal and final release. |
| 8 | Replay matrices, grouped native failure tests, incremental edits and optimized builds on dev002. Compare canonical bodies, adapters, handwritten dispatch, generated branches, compile and execution time, IR and binary size. |

The objective is fewer independent algorithms with preserved behavior. A specialization count of zero is a measurement target only where the physical proof exists.

## G4C.4 results

G4C.4.1–8 complete on dev002. Sharing remains opt-in. The vector still occupies 24 bytes. The public ABI, source permissions and default specialization policy are unchanged. Rebuild generated headers for the inline width accessor.

### Physical evidence

[Preparation](../../../compiler/04_analyze/prepare/shared_generics.php) validates the same by-value parameter and identity conversion for append, resize and plain indexed replacement. It accepts a variable or literal index and requires a writable receiver for removal. [Binding](../../../compiler/04_analyze/prepare/generics.php) distinguishes physical inputs from normalized results. Forwarding through other algorithms still requires its own proof.

```php
if ($plan->vector === generic_vector_op::replace) return vector_storage_kind::plain_slot($type);
if ($plan->vector === generic_vector_op::remove) return vector_storage_kind::removable($type);
```

[Lowering](../../../compiler/05_backend/lowering/sequences.php) snapshots the argument at its written position. Owners stay retained, weak values stay weak and narrow values use physical width. The direct descriptor path remains available for exact slots. A null private append descriptor selects the retained copying policy, including when spare capacity exists. The original grow helper already handles both cases. Read projections widen signed and unsigned slots into independent words. Floating reads preserve all eight bytes.

```php
if ($handle = Lowered_Declarations::sequence_handle($type)) return $this->owner_snapshot($handle, $value, $conversion);
if ($type instanceof record_type_definition) return $this->stage_record($this->record_source($value));
```

[LLVM](../../../compiler/05_backend/emit_llvm/stored_value.php) now uses the native member layout for plain records containing strings. Both backends wrap an owner-bearing record in a retained element for typed resize. Its raw record and physical element have different lifetime responsibilities even when their sizes match. Removal uses the retained shift and tail destructor. Trivial set uses checked indexing and the receiver's actual width. Managed set keeps typed live assignment and the required release order. No new method table or exported runtime entry point was needed. LLVM still generates a private stored-record resize bridge.

### Matrices and runtime

Run each [matrix](../../../compiler/tests/compiler_capabilities/shared_vectors) PHP script with an empty temporary directory argument. Emission requires C++ and LLVM. Counts overlap. Concrete, specialization and sharing routes have the same emission totals where all three are tested.

| Matrix, default publication | Both emitted before → after | Shared before → after |
|---|---:|---:|
| transfer.php, original 15 × 8 | 112 → 118 / 120 | 16 → 87 |
| transfer.php, extra 7 × 8 | 32 → 48 / 56 | 0 → 29 |
| sweep.php | 177 → 180 / 192 | 91 → 127 |
| mutations.php | 74 → 74 / 75 | 34 → 45 |
| boundaries.php, sharing enabled | 342 → 342 / 345 | 34 → 37 |

Across the 176 transfer cases, eight byte cases lack publication. Two weak value reads remain unsupported, including the sibling write that requires a read. Of 166 emitted, 116 share. The 50 specializations comprise 12 reads, one owner-record append, 15 typed sets, two owner-record resizes and 20 sibling sets. All 42 removal cases share. The 192 sweep retains two weak reads and ten traversal restrictions. The G4A 126-case replay with sharing off and on retained 67 emissions, 44 unpublished combinations, 14 storage gaps and one weak read.

The separate regex-enabled build passed capture rows on both backends. Its native vector of nullable strings lacks parameter storage, so eight transfer cases report S on every route (158 emissions, 111 shared). Default application vectors passed additional populated nullable-string and triple-nested integer vector checks with sharing off and on. Preserve this configuration distinction for follow-up.

| Grouped fixture | Specialized signatures and bodies with sharing off | Residual with sharing on | Shared algorithms | Projections | Shared calls |
|---|---:|---:|---:|---:|---:|
| main | 28 | 0 | 7 | 4 | 36 |
| parameters | 39 | 0 | 5 | 2 | 40 |
| mutate | 46 | 0 | 4 | 0 | 48 |
| transfer | 38 | 4 | 7 | 4 | 45 |

Mutate has seven exact and eleven staged resize calls. [Transfer](../../../compiler/tests/compiler_capabilities/shared_vectors/transfer.phs) retains the string-member record read and set, string set and owner-record resize. Its four exact integer pushes and thirteen staged pushes use one algorithm. Each fixture is a separate build. No per-binding generic adapters are introduced.

The [grouped runner](../../../compiler/tests/compiler_capabilities/shared_vectors/run.sh) passed at -O2 under ASan/UBSan for both backends in specialized, opaque shared, visible and inline modes. It checks bounds, same-slot and sibling aliasing, receiver rebinding, high unsigned and negative signed values, record independence, final release, capacity and ordering. The [native harness](../../../compiler/tests/compiler_capabilities/shared_vectors/transfer_lifetime.cpp) checks failed acquisition with and without capacity, invalid set and remove, typed shifts and tail cleanup. Only bounds subprocesses and the separate Integer suite disable ASan allocator mismatch detection for the known dev002 libc++abi issue.

Composed, shared, Integer and capability groups passed. [Incremental replay](../../../compiler/tests/compiler_capabilities/shared_generics/revisions.php) adds 18 edits to 71, including changes between append, replacement and removal. All 89 edits matched clean publication on each backend in three visibility modes. Default CTest with 24 jobs passed 962/990 with the same 28 failing names as G4C.3. Style output matched the existing baseline. PHP lint and whitespace checks passed.

### Performance

Dev002, Clang 18, libc++, -O2 -g0, serial split compilation, LLD one thread, one ThinLTO job where enabled, reused archives, no PCH or compilation cache. [Driver](../../../experiments/generic_visibility/vectors.py) with a fresh directory per run. See [transfer](g4c4_transfer.csv) with --transfer, [mutation](g4c4_mutations.csv) with --mutations and [read and append](g4c4_vectors.csv) without flags. Each has 12 builds across two backends, three modes and two link settings. Three shuffled compilation samples and eleven checked executions per build on CPU 6. Re-emission matched the benchmark sources byte for byte. Times below are medians without ThinLTO. Clang trace times are cumulative, optimization is inside backend time. Native and total are wall times.

| Transfer | C++ specialized | C++ visible | LLVM specialized | LLVM visible |
|---|---:|---:|---:|---:|
| PHP ms | 120.77 | 118.45 | 119.24 | 120.14 |
| Lower and emit ms | 1.69 | 1.64 | 1.62 | 1.54 |
| Frontend ms | 31.35 | 55.10 | 21.88 | 0 |
| Backend ms | 12.49 | 16.38 | 17.65 | 16.96 |
| Optimizer ms | 4.27 | 7.89 | 6.85 | 8.43 |
| Link ms | 47.83 | 49.69 | 43.91 | 47.93 |
| Native ms | 131.22 | 173.12 | 152.93 | 107.58 |
| Total ms | 253.56 | 292.23 | 274.23 | 229.33 |
| Emitted bytes | 6,652 | 10,983 | 8,894 | 8,511 |
| Optimized IR bytes | 19,332 | 21,017 | 10,855 | 9,585 |
| Stripped bytes | 640,712 | 640,792 | 658,784 | 658,352 |
| Integer set ns | 4.84 | 4.91 | 4.71 | 5.45 |
| Integer self set ns | 4.42 | 4.85 | 4.64 | 5.30 |
| Integer first removal ns | 6.77 | 6.28 | 7.32 | 6.66 |
| Integer middle removal ns | 6.68 | 5.40 | 7.16 | 6.44 |
| Integer last removal ns | 4.40 | 3.55 | 5.10 | 4.20 |
| String set ns | 86.63 | 84.98 | 86.40 | 87.33 |
| String middle removal ns | 49.81 | 49.82 | 50.01 | 50.24 |

The timed call includes the result observation on a fresh 32-element input. Setup and validation are untimed. Seven specialized functions become four shared algorithms and one typed string set. Visible callers eliminate all eight shared calls. Integer removal improves in these builds. Width-dependent set and additional C++ frontend work warrant further investigation. LLVM avoids compiling the native adapter unit on this fixture. String timings are close. The other fixtures show mixed effects, including faster visible append but slower C++ growth in resize. Keep the existing default.

### Handwritten dispatch

Four separate staging blocks for optional records, other optionals, narrow words and owners now share one scoped operation. Three duplicate submission paths disappear. One common fill check replaces the two earlier checks and covers set. The former nested-or-handle removal test now checks storage and shift eligibility. Across touched compiler PHP files the G4C.3 metric remains **27 → 27** conditional lines naming concrete type_vector_* classes and **48 → 48** such name occurrences. No generated branches or generator templates changed. Compiler code grew by 109 lines, including 22 in lowering. The reduction is in specialized output and duplicated staging, with no net reduction in concrete vector dispatch.

Relative to c532ebea9, added / changed / removed lines are compiler 137 / 32 / 28, runtime 1 / 0 / 0, tests 199 / 18 / 0, benchmark code 21 / 4 / 0, this planning note including the audit and progress entry 154 / 1 / 0, result CSV 39 / 0 / 0. Paired replacements count once as changed. Other roadmap edits are separate.
