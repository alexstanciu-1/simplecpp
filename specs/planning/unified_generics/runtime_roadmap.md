# Runtime composition with compiler-managed buffers

Doc Status: planning

Baseline [Goal 13](goal13.md) at `d7ac64133`. This is the next project after [unified generic compilation](roadmap.md). [Goal A audit](goal_a_audit.md).

The library work supporting Goal C proceeds through [private native declarations](r1_results.md), [authored source and compiled libraries](r2_audit.md) and [generic publication](r1_r3_audit.md). R2 uses individual source exports and a generated interface.

## Direction

The active migration follows the [Runtime 2 architecture checklist](../../authored_libraries.md#runtime-2-architecture-checklist) and [physical services contract](../../native_abi.md#runtime-2-physical-services). LLVM is the implementation target. Keep the previous runtime, SDK and emitters as references. No C++ exception has been approved for Runtime 2. Production selection remains unchanged.

| Milestone | State | Exit evidence |
|---|---|---|
| R2-0 and R2-0B | Audited | [Bootstrap boundary](../v0.2_release/runtime_2_r20_audit.md) and [renderer inventory](../v0.2_release/runtime_2_r20b_audit.md). |
| R2-1 | Verified at `a62267cb7` | [Independent scalar compiler and libraries](../v0.2_release/runtime_2_r21_results.md), including two checkpoints and dependency inspection. |
| R2-2 | [Verified](../v0.2_release/runtime_2_r22_results.md) | Four-tag returns, managed rollback and protected exits. Track [performance debt](../runtime_optimizations/README.md#o9-runtime-2-synchronous-returns) separately. |
| R2-3 | [Verified](../v0.2_release/runtime_2_r23_results.md) | Allocation, dense byte storage, record delivery, owned intrinsic errors and checked ranges. |
| R2-4 | [Verified](../v0.2_release/runtime_2_r24_results.md) | Private authored canonical strings, managed delivery, byte operations and installed library calls. |
| R2-5 | [Verified](../v0.2_release/runtime_2_r25_results.md) | Static managed element lifetimes, string buffers, atomic range delivery and failure recovery. |
| R2-6 | [Verified](../v0.2_release/runtime_2_r26_results.md) | Private Element calls, scalar and string slots, projected dense buffers, bounded locals and record method forwarding. |
| R2-7 | [Verified](../v0.2_release/runtime_2_r27_results.md) | Private authored vector source, fixed method arguments, dense erase, compaction, repeated construction and tagged failures. |
| R2-8 | [Verified](../v0.2_release/runtime_2_r28_results.md) | Opt-in standard vector binding, typed literals, indexed updates, snapshots and writable traversal. |
| R2-9 | [Verified](../v0.2_release/runtime_2_r29_results.md) | Recursive physical descriptors for compact vectors, inline records and exact strong slots. |
| R2-10 | [Verified](../v0.2_release/runtime_2_r210_results.md) | Shared compact collection factories and managed return delivery. Review the measured factory call overhead before optimization. |
| R2-11 | [Verified](../v0.2_release/runtime_2_r211_results.md) | Compact owner geometry, terminal transfer and budgeted visibility at concrete factory calls. Monitor text size for mixed callers. |
| R2-12 | [Verified](../v0.2_release/runtime_2_r212_results.md) | Intermediate compact owners, protected delivery and bounded wide snapshots. Review chain visibility, stack costs and declaration-order fallback. |
| R2-13 | [Results](../v0.2_release/runtime_2_r213_results.md) | Settle generic relays independently of declaration order and expose bounded chains to LLVM. |
| R2-14 | [Results](../v0.2_release/runtime_2_r214_results.md) | Ordered map methods, projected HashKey operations and checked control groups. |
| R2-15 | [Results](../v0.2_release/runtime_2_r215_results.md) | Ordered map syntax, checked writable places, traversal, recursive storage and immediate lookup coalescing. |
| R2-16–R2-22 | [Proposed six-hour run](../v0.2_release/runtime_2_switch_preparation.md) | Close established implementation gaps and rehearse standalone selection before a separate switch review. |
| Subsequent work | Order subject to review | Qualify descriptor-based collections and wider ownership and carrier composition. Revisit deferred services and parity before promotion. |

For each milestone, record applicable checklist items, implementation evidence and deferrals. Use small focused WSL checks during development and dev002 for final verification. Compare with the reference where useful. Keep target builds independent of the reference. Optimization work follows semantic qualification.

## Previous RT-R migration and evidence

The following RT-R plan records the earlier target and its permissions. It supplies reference evidence only for Runtime 2. RT-R2 and R2-2 are distinct milestones.

**Previous plan from RT7A, `87fa5d372`.** Target B, a runtime authored in Simple C++ using compiler intrinsics and external ABI services. Allow A, a small handwritten native bootstrap, during migration. Record its responsibilities, callers and retirement conditions. The C++ emitter remains useful for verification. A C++ implementation of the compiler host, toolchain or an external library is outside the runtime rewrite.

Authored source owns algorithms. Generate its interface from prepared declarations. Metadata owns external contracts and intrinsics. Common lowering chooses when ownership effects occur and how to realize physical operations. RT-R2 permits a private C++-authored physical provider for ownership. Keep application-specific lifecycle callbacks in the compiler. Measure substitution or specialization later. Keep the existing compiler pipeline.

| Stage | Objective | Exit evidence |
|---|---|---|
| RT-R0 | [Refresh dependency audit](../v0.2_release/rt_r0_audit.md) and agree on the migration baseline. | Distinguish built, packaged, linked and executed dependencies. Review bootstrap, deferrals and gates before changing code. |
| RT-R1 | [Verified scalar bootstrap](../v0.2_release/rt_r1_results.md). | Clean LLVM build and installed scalar client without legacy SDK or optional providers. Inventory each temporary native service and its removal test. |
| RT-R2 | [Publish physical ownership primitives and bind qualified operations](../v0.2_release/rt_r2_primitives_audit.md). | Verify publication, aliasing, rollback, exact/erased boundaries and final release. Preserve RT7A and RT2B evidence. Review indexed weak storage independently. |
| RT-R2B | [Consolidate isolated ownership, managed fields and general destruction](../v0.2_release/rt_r2b_results.md). | Both checkpoints passed. Carry checked conversion and package-size findings into the string review. |
| RT-R3 | Complete string, builders and scalar text. | One canonical implementation. Preserve checked bytes, borrowing, lifetime, numeric and failure contracts. |
| RT-R4 | Complete authored collections and descriptor composition. | Nested lists and ordered maps, mutation, traversal, element cleanup and shared exports without native algorithm twins. |
| RT-R5 | Complete language services, exceptions, basic I/O and carrier composition. | Verify unwinding and entry, diagnostics, formatting, nullable/result semantics and installed execution. Minimal failure and output support must already work in R1. |
| RT-R6 | Restore deferred services through external ABI and authored code. | Restore boxed operations, JSON, regex, database and platform integrations in reviewed groups. Reconcile all retained tests with release scope. |
| RT-R7 | Requalify performance and retire remaining project-owned native dependencies. | Account for every retained source, header, generated service, archive and symbol. Review any exception to B with measurements. |

Preserve the working reference at `c9fd43e45`. Isolate disruptive work on `codex/runtime-migration`. Keep unavailable features explicit at compile time. Maintain a mandatory migration suite plus the full recovery ledger. No silent native fallback, deleted coverage or release waiver. A green subset alone cannot authorize Alpha. Review any change to the [authority contract](../../authored_libraries.md#runtime-implementation-and-authority) before implementation.

### Earlier RT milestones and evidence

The following IDs remain cross-references. RT-R0–RT-R7 supersede their execution order and the proposed RT7B policy expansion. [RT1 inventory](../v0.2_release/rt1_audit.md).

| Goal | Scope | Exit evidence |
|---|---|---|
| RT1 · Before Alpha | Derive the installed interface from ordinary prepared exports. Prove join, split and CSV through shared publication. | A further supported function needs only authored source. Verify source and installed parity, removal of redundant bridges and LLVM application independence. |
| RT2 · Physical storage | [P9 integration](../v0.2_release/rt2_integration.md) qualified through common descriptors, lifetime and installed publication. | [Results](../v0.2_release/rt2_results.md) include rollback, independent LLVM, guarded probing, replacement and borrowing. Retain ordered maps. Review string-key insertion cost before broader use. |
| RT2B · Compact ownership representation | [Qualified results](../v0.2_release/rt2b_results.md). One allocation with an 8-byte exact or 16-byte dynamic header. Ordinary handles stay one pointer wide. | Track long-lived weak retention and remaining opaque release calls. |
| RT3 · Standard algorithms | [Six stages](../v0.2_release/rt3_audit.md) through [builders and repeat](../v0.2_release/rt3_6_results.md), then [checked byte transfers](../v0.2_release/rt3_7_results.md). | Review remaining result transfers and parts snapshots separately. Keep boxed policy with RT5. |
| RT6 · Allocation and physical primitives | [Allocation audit and two checkpoints](../v0.2_release/rt6_audit.md). Consolidate aligned storage and matching release under trusted ABI metadata. Qualify the minimum primitives for RT7. | [Results](../v0.2_release/rt6_results.md) cover provider pairing, failure rollback, optimizer imports and the isolated RT7 projection witness. |
| RT7 · Compact ownership with a weak observation pool | [Integration audit](../v0.2_release/rt7_audit.md). [Preferred indexed pool candidate and O3 comparison](../runtime_optimizations/o3_weak_pool.md). Reuse [RT7B lowering evidence](../v0.2_release/rt7b_audit.md) for physical operations under RT-R2. Review pool implementation language with the physical provider. | Verify construction, copy and transfer, weak expiry, last release, unwind and independent installed clients. Review representation separately. |
| RT4 · JSON | Author reader, writer and structural algorithms using existing encode/decode contracts. | Verify grammar, number fidelity, field traversal, error positions, cleanup and round trips. |
| RT5 · Modules | Author wrappers and remaining language policies over trusted ABI services. Review boxed algorithms and native exceptions. | Account for every retained native dependency by responsibility and evidence. |
| RT8 · Carrier composition | Consolidate generated nullable and result layouts around state and payload capabilities. Verify inline value storage throughout. | Compare inactive storage, success and failure, borrowing, consumption and rollback. Count remaining named physical adapters separately. |
| RT9 · Final native inventory | Reconcile source, generated code, archives, linked symbols and compiler knowledge for every row below across SDK profiles. | Give each retained native dependency a reason, owner and test. Prove migrated paths on both emitters and installed LLVM without application C++. |

RT1 remains evidence for Alpha. Keep the [optimization track](../runtime_optimizations/README.md) separate from the migration.

### Component consolidation

These are responsibilities within existing goals. **Discuss every Partial or Significant work row before implementing it**, including the proposed boundary, migration path, ABI consequences, rollback and acceptance tests. Agreement on the roadmap does not approve those implementations. Recheck all rows at RT-R7.

| Component | State | Owner and consolidation target |
|---|---|---|
| `buffer<T>` | Close | RT6. Keep checked intrinsic storage, shared lifetime operations and descriptor arguments. Consolidate allocation and audit native helpers. |
| `sparse_buffer<T>` | Close | RT6. Reuse allocation and lifetime primitives while preserving slot liveness, checked groups and rollback. |
| `string` | Partial | RT3. Keep authored storage, migrate text policy and algorithms, separate native facade use from bootstrap requirements. |
| `vector<T>` | Close | RT3. Keep authored shared methods. Move residual list helpers and reduce physical assumptions in bindings. RT6 covers underlying storage. |
| `hash<V,K>` | Close | RT3. Preserve ordered authored methods. Consolidate joins, typed queries and traversal through capabilities. Keep sparse experiments separate. |
| `shared<T>` | Significant work | RT-R2. Bind checked retain, release and last-strong decisions. Preserve static and dynamic evidence across aliases. |
| `unique<T>` | Significant work | RT-R2. Bind reusable physical disposal. Compiler retains move and lifetime enforcement. Direct payloads are qualified for closed local groups. Preserve ordinary transport across unproved boundaries. |
| `weak<T>` | Significant work | RT-R2. Bind observation, locking and final weak disposal. Review [O3](../runtime_optimizations/README.md#o3-weak-retention) before any layout change. |
| `nullable<T>` | Partial | RT8. Compose presence, inactive payload and transfer using common compiler facts. Qualify existing native string borrowing first. |
| `result<T>` and result families | Partial | RT8. Keep protocol separate from payload operations. Qualify every existing alternative and consuming extraction. |
| `value<T>` | Essentially aligned | RT8. Verify exact inline storage, field lifetimes and no implicit shared allocation. |
| Atomic operations | Deferred | Revisit with a real concurrent consumer and a memory-ordering contract. Preserve existing native synchronization and confined ordinary counts. |
| Memory allocation | Partial | RT6. Extend the existing service roles to current physical consumers. Preserve matched deallocation and failure behavior. |

### Independent core and ownership follow-ups

**Open optimization debt — weak retention.** In the [RT2B measurement](../v0.2_release/rt2b_results.md#allocation), an expired weak observer kept 136 requested bytes for a 128-byte inline record, up from 56. Live peak fell from 184 to 136. Payload destruction still releases owned resources immediately. Measure the number, inline sizes and lifetimes of expired observations in weak-key maps and long-lived caches, including peak resident bytes, allocation throughput and fragmentation. Compare RT2B and the three [indexed pool alternatives](../runtime_optimizations/o3_weak_pool.md#o3-comparison) first. Preserve the reference until independent qualification and ABI review.

**RT2B qualified.** Closed ownership groups use two 32-bit counts followed by aligned payload storage. Dynamic records reuse the lifecycle pointer for immutable descriptor evidence. External views use the dynamic contract. Last strong release destroys the payload. Surviving weak handles keep the allocation until final release. The eight-byte target excludes alignment padding and allocator rounding. RT7 prefers replacing the inline weak count with a lazy slot index. Policy B keeps an implicit observation hold through destruction, even across intervals with no explicit observers.

RT6 must build the [native core](../../native_abi.md#native-core-dependency-direction) independently. Validate trusted metadata, compile the authored library and publish its derived interface with matching binaries. Keep consumer adapters above the core. Track remaining reverse dependencies until RT-R7.

[RT7A](../v0.2_release/rt7a_results.md) qualifies direct storage for closed unique groups. RT-R2 reuses closed groups and existing cleanup planning. See the [physical provider results](../v0.2_release/rt_r2_results.md). Keep native support until parity. Test last strong release, the implicit weak hold during destruction, expired locks, rollback, nested releases and thread confinement. Preserve current layouts and worker permissions pending review. Any concurrent provider requires an explicit ordering proof.

- **Future optimization pass.** Use prepared ownership and effect facts to prove which operations can disappear. Evaluate count elimination, control-block elimination and allocation elimination separately. Authored bodies can improve visibility. Keep an ordinary shared fallback for unknown escapes. Measure generated calls and allocations alongside destructor traces and failure behavior on both backends.

```php
$worker = new MyClass();
// Other operations may publish or retain the receiver.
return $worker->result;
```

Compare an independent scalar result against a managed field, a constructor publishing the receiver, a weak observer, a retained alias and an exceptional exit. Follow the [ownership proof requirements](../../ownership_slice.md#ownership-policy-and-optimization). These follow-ups do not block Alpha.

### Collection scope

Ship the standard library without requiring imported generic implementations. A type like `vector<hash<vector<MyStruct>,string>>` should be available when its constituents satisfy their contracts. Keep canonical identities for the bindings. Share physical algorithms across compatible bindings. Measure descriptors, private adapters and generated implementations separately.

The compiler owns safe physical storage primitives and their lifetime rules. Ordinary Simple C++ code owns growth policy, text operations and vector algorithms. The current authored hash owns probing and insertion order. G4.H will evaluate alternative physical providers under the same ordered Map contract. Native libraries may use templates privately. A concrete ABI boundary must describe ownership, bounds and failure without requiring the compiler to interpret a C++ template. Preserve everyday source syntax and behavior. Review changes to published layouts, native interfaces or source permissions before adopting them.

| Goal | Work | Evidence required to finish |
|---|---|---|
| A | Recover the parked experiment as reference, map runtime dependencies, qualify and implement safe fresh-slot append. | Reproducible reference, inventory and disposition for every provider family, alias and failure tests, both backends and repeated-growth measurements. Complete append before string work. |
| B | Introduce the minimum safe buffer intrinsic using ordinary preparation, lowering and physical descriptors. | Empty, live and inactive storage, capacity checks, over-alignment, nontrivial copy, relocation, rollback and final release. Demonstrate recursive cleanup after escape. |
| C | Migrate string storage and algorithms first. [C8 audit](string_c8_audit.md) and [C8A width results](string_c8a_results.md). | Preserve 24 bytes, 22 inline payload bytes, terminator, embedded zeros, borrowing, pinning and native calls. Compare allocations, compile and execution costs. |
| D | [Shared library and collection foundation](goal_d_results.md). | Verify bootstrap, source-free generic record methods, nested ownership, static contracts and the two mutation proofs. |
| E | Implement vector with ordinary authored generics and Element. | Nested vectors of records, strings and handles, indexed writes, traversal, growth, aliases, exceptions and shared implementation checks. |
| F | Implement insertion-ordered hash with Element values and HashKey keys. | Nested vectors and hashes in both directions, key equality, missing entries, erase and reinsert, order and lifetime. |
| G | Complete runtime migration and retire superseded publication paths. | Rebuild every module, validate consuming APIs and old diagnostics, inventory remaining concrete adapters and demonstrate no delivered generic depends on imported specialization lists. |

## Earlier language surface work

[Goal D audit](goal_d_audit.md) and [results](goal_d_results.md). See the [E and F audit](collections_ef_audit.md) and [integrated results](collections_ef_results.md) before the standard-name switch.

[Goal G audit](collections_g_audit.md) and [G1 standard SDK results](collections_g1_results.md). The distribution switch remains gated on the G4 parity checks.

[G2 ordinary surface audit](collections_g2_audit.md) and [G2 verification](collections_g2_results.md). [G2E eligibility and verification](collections_g2e_results.md) precedes [G3 writable storage and traversal](collections_g3_results.md).

[G4 native collection boundaries and production readiness](collections_g4_audit.md) records the remaining switch gates.

[G4.0 runtime feasibility](runtime_g40.md) compares six algorithm patterns and selective optimizer visibility.

[G4.1 audit](runtime_g41_audit.md) and [results](runtime_g41_results.md) precede the G4.H provider comparison. Keep the existing distribution until the G4 switch gates pass.

[G4.2 managed delivery](runtime_g42_results.md), [G4.3 traversal](runtime_g43_results.md), [G4.4 field construction](runtime_g44_results.md) and [G4.5 installed split and CSV](runtime_g45_results.md) qualify a first set of SDK operations. See the [post-G4.5 switch review](collections_g4_audit.md#switch-review-after-g45) for the remaining G4A–D gates. Treat [allocator spacing](#allocator-optimization-debt) and G4.H as independent follow-ups.

## Runtime implementation responsibilities

These are preferred destinations. Existing implementations remain until their replacements meet the source, lifetime and performance requirements.

| Owner | Responsibilities |
|---|---|
| Compiler and physical support | Checked buffer operations, layout and descriptor projection, construction and cleanup decisions, safe range operations and lowering to native memory operations. |
| Simple C++ library | String storage and algorithms, vector, builders, split and join, CSV, integer conversions, collection helpers, validation, URL and Base64 handling. Own safe application-facing wrappers and orchestration for IO, filesystem, HTTP, MySQL, regex, time and processes. |
| Native support initially | Exception machinery, ownership counts, scheduling, dynamic and mixed storage, floating-point parsing and formatting. Reassess each as the authored library gains coverage. |
| Native services behind private metadata | Allocation and matched release, OS and thread primitives, connectors, PCRE and Unicode libraries. Qualify external structures and error conventions. Use narrow C++ shims where required. |

Target one consumer-facing [library interface](../../authored_libraries.md#canonical-library-interface) with source metadata, physical ABI, lifetime and error rules, descriptor requirements and matched artifacts. Generate it from source exports or qualify a native provider. Keep [private native imports](../../native_abi.md) inaccessible to applications. An optional optimization artifact must preserve a callable archive entry and invalidate clients that used a changed body. Current loaders support a subset of this target.

Prioritize LLVM performance work. Keep C++ usable for independent behavior, lifetime and cross-provider checks. Revisit maintenance scope before dropping backend coverage.

## G4.H — interchangeable hash providers (follow-up)

Keep the authored ordered hash. Compare alternatives as controls under R07. The unordered sparse experiment at `51f790432` motivates RT2. Its capability-based optimization needs separate evidence for managed keys, fallback cost, code size and incremental identity. The ordered study at `dd84a3314` supplies the order-preserving comparison. Neither study authorizes changing observable ordering or production optimization defaults.

1. Audit record publication, private projections, HashKey operations, descriptor lifetime and rollback. Reuse shared symbols and ordered descriptors. No imported C++ templates, per-combination algorithms or source-visible provider changes.
2. Compare equal ordered semantics and comparable lookup counts. Measure hits, misses, insertion, replacement, growth, traversal, erase and reinsertion with scalar and managed keys and values. Separate probing costs from repeated calls in frequency counting.
3. Verify aliased writes, exception safety, nested vector and map values, consumer-defined records, clean and incremental builds, archive compatibility and implementation counts. A changed layout requires a matched rebuild. Review before selecting a provider.

Establish bootstrap, runtime preparation and loading, application compilation and lowering through working shared library calls. Exercise the same source behavior on both backends. Defer performance parity, probing strategy and sustained benchmarks until the vector and hash surfaces stabilize. Keep correctness, ownership and failure tests in the implementation loop.

## Allocator optimization debt

Open after [G4.5](runtime_g45_results.md) at `ccd4d8598`. Defer to allocator qualification. Preserve string layout, terminator and checked search. No production padding change.

On dev002 (Ryzen 9 5950X, glibc 2.39), tracing the installed LLVM split showed a 4,095-byte copy with destination 4,112 bytes above the source. Its relative page offset was +16. With the length held fixed, independent libc memcpy took 984 ns at +16, 43 ns at +32 and 49 ns at +80. The corresponding memchr took 19 ns. The +16 slowdown reproduced at 4,000 and 4,200 bytes when the spacing was forced. This is consistent with 4 KiB aliasing. The exact CPU mechanism remains unconfirmed.

| Disposable end-to-end probe | Original gap 4,112 B | Gap 4,176 B |
|---|---:|---:|
| Split, 4,095 B without a delimiter | 1,116 ns | 201 ns |
| CSV, 4,096 B without a delimiter | 1,134 ns | 198 ns |

Medians of three runs on core 6. The test allocation override requested 64 extra bytes for 4,096- and 4,097-byte allocations only. Changing just the first size improved split and left CSV slow. The two gaps have identical residues modulo 64. Track relative page offsets separately from absolute alignment.

Compare allocator size classes and placement policies, including jemalloc if available. Sweep sizes around page multiples, vary live allocation order, and report latency distributions, requested bytes, usable bytes and peak memory. Recheck the separate C9–C11 batch-copy observation before assigning it the same cause. Keep size-specific workarounds out of the compiler and string implementation.

## Deferred string performance debt

Revisit these three issues together after the language surface stabilizes. Use [C9–C11 results](string_c9_c11_results.md) at `dc209cba5` and the [production measurements](string_c11_measurements.csv) as the baseline.

| Issue | Reproduction and follow-up |
|---|---|
| Growth after exact-fit construction | Append one byte to 4 KiB. Time rose from 70 ns to 145–146 ns. Evaluate spare capacity alongside allocation counts and retained memory. |
| Allocator interaction | Hold 128 fresh 4 KiB copies concurrently, then destroy them. Copy time rose from 109 ns to about 1,100 ns per value. Measure minor faults and batch lifetimes separately. A trimming experiment isolated sensitivity without changing production defaults. |
| Inline operations | Recheck empty and 22-byte construction, copying and assignment. Assignment rose from 10 ns to 16 ns. Preserve inline storage after assigning a short value over a long one. |

Keep the direct comparison with `std::string` as a separate final benchmark.

## Guardrails

- Use the existing compiler pipeline for ordinary and generic functions. Preserve single evaluation and observable failure order. Keep explicit physical parameters out of source syntax.
- Track module consumers from A onward. Migrate each caller with its provider where possible. Retain the old route as a comparison until its replacement is qualified.
- Decide inline storage, maximum size and counter width independently. Compare zero inline capacity by default with an optional inline policy against string-owned inline bytes and a compact external buffer. Defer a public wide-count family until justified.
- For the earlier dual-backend milestones, check every stage on C++ and LLVM, including incremental recovery and sanitizer runs where relevant. Reserve compilation, memory, optimized IR, binary size, execution and allocation comparisons for performance work. Keep sustained work under the dev002 account's home directory and source control in WSL.
- In a by-value append such as `$v[] = $v[0];`, preserve the element’s copy semantics. The compiler may choose where to construct the copy when it proves the same evaluation order, lifetime, alias behavior and failure outcome. A shared handle retains its referent. A string value remains independent after replacement. Never borrow an address across invalidating growth.
- This roadmap changes no contracts. [Goal A](goal_a_results.md) is committed in `1621e2b06`. [Goal B](goal_b_results.md) has been implemented and measured against the [audit](goal_b_audit.md). [B2](goal_b2_results.md) qualifies an opt-in 16-byte buffer. [B2.5](goal_b25_results.md) consolidates physical providers and forwarding. [B2.6](goal_b26_results.md) measures numeric lowering and private headers. [B2.7](goal_b27_results.md) measures checked integer visibility and shared scratch. [B3](goal_b3_results.md) qualifies an authored zero-inline string. [B4](goal_b4_results.md) qualifies checked range transfer, including managed elements. [B5](goal_b5_results.md) qualifies atomic growth and managed replacement without changing allocation sizes. [C1](string_provider_results.md) binds the current native string ABI. [C2](string_c2_results.md) qualifies the isolated compact provider. [C9–C11](string_c9_c11_results.md) replace production ownership with the authored inline buffer. Growth, allocator sensitivity and short copies remain performance follow-ups.

## Independent follow-up — application compilation performance

[Cold and warm C7 measurements](string_c7_results.md#measurements) exclude SDK compilation. The cold residual includes qualification and orchestration. Measure those separately before optimizing. This audit is independent of C8 and the final string execution comparison.

1. Time the qualification cache lookup, preprocessing, toolchain identification, probe compile, link and execution. Compare identical builds across directories and projects. Test safe reuse per equivalent compiler, target, flags, environment, probe and include dependencies. Verify invalidation on meaningful edits.
2. Separate PHP process startup and compiler loading from parsing, preparation, lowering, emission and publication. Compare single-shot and retained sessions.
3. Attribute SDK verification, header staging and cache reads. Preserve external pins and rejection of altered inputs on every supported reuse path.
4. Measure Clang launch, frontend, optimization, code generation, linking and executable publication individually. Report wall time separately from cumulative traces.
5. Compare ordinary invocations with the existing persistent frontend and build-scoped LLVM executor. Check memory, clean versus incremental equivalence, diagnostics and failure recovery before recommending a default.

On dev002 use a prebuilt SDK and separate cold qualification, qualified clean build, unchanged build, source edit, archive-only edit and ABI change for both emitters. Include a small and a multi-unit application. Measure SDK publication separately. Investigate whether a qualified small LLVM build can finish below 200 ms. This is a question for measurement, not an acceptance threshold.
