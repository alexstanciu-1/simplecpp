# Runtime composition with compiler-managed buffers

Doc Status: planning

Baseline [Goal 13](goal13.md) at `d7ac64133`. This is the next project after [unified generic compilation](roadmap.md). [Goal A audit](goal_a_audit.md).

The library work supporting Goal C proceeds through [private native declarations](r1_results.md), [authored source and compiled libraries](r2_audit.md) and [generic publication](r1_r3_audit.md). R2 uses individual source exports and a generated interface.

## Direction

The [runtime authority contract](../../authored_libraries.md#runtime-implementation-and-authority) and the RT sequence below supersede earlier provider preferences. [RT1 audit and C++ inventory](../v0.2_release/rt1_audit.md).

| Goal | Scope | Exit evidence |
|---|---|---|
| RT1 · Before Alpha | Derive the installed interface from ordinary prepared exports. Prove join, split and CSV through shared publication. | A further supported function needs only authored source. Verify source and installed parity, removal of redundant bridges and LLVM application independence. |
| RT2 · Physical storage | [P9 integration](../v0.2_release/rt2_integration.md) qualified through common descriptors, lifetime and installed publication. | [Results](../v0.2_release/rt2_results.md) include rollback, independent LLVM, guarded probing, replacement and borrowing. Retain ordered maps. Review string-key insertion cost before broader use. |
| RT2B · Compact ownership representation | [Qualified results](../v0.2_release/rt2b_results.md). One allocation with an 8-byte exact or 16-byte dynamic header. Ordinary handles stay one pointer wide. | Track long-lived weak retention and remaining opaque release calls. |
| RT3 · Standard algorithms | [Audit and proposed stages](../v0.2_release/rt3_audit.md) for text, builders, CSV, collection helpers and suitable numeric conversions. | Compare observable behavior, failures, allocations and required native leaves. |
| RT4 · JSON | Author reader, writer and structural algorithms using existing encode/decode contracts. | Verify grammar, number fidelity, field traversal, error positions, cleanup and round trips. |
| RT5 · Modules | Author wrappers and remaining language policies over trusted ABI services. Review boxed algorithms and native exceptions. | Account for every retained native dependency by responsibility and evidence. |

Freeze the ownership rules and prove publication before Alpha. RT2–RT5 can continue afterwards within those boundaries. Review any change to frozen architecture, defaults or public permissions separately.

### Independent core and ownership follow-ups

**Open optimization debt — weak retention.** In the [RT2B measurement](../v0.2_release/rt2b_results.md#allocation), an expired weak observer kept 136 requested bytes for a 128-byte inline record, up from 56. Live peak fell from 184 to 136. Payload destruction still releases owned resources immediately. Measure the number, inline sizes and lifetimes of expired observations in weak-key maps and long-lived caches, including peak resident bytes, allocation throughput and fragmentation. Compare co-allocation with a split payload selected at allocation for large records. Consider allocator-specific in-place shrinking only if it preserves the control address, matching release and safe fallback. Never relocate a published control. Keep the current policy until workload evidence justifies a change.

**RT2B qualified.** Closed ownership groups use two 32-bit counts followed by aligned payload storage. Dynamic records reuse the lifecycle pointer for immutable descriptor evidence. External views use the dynamic contract. Last strong release destroys the payload. Surviving weak handles keep the allocation until final release. The eight-byte target excludes alignment padding and allocator rounding. Evaluate split storage for large, frequently observed records only with workload evidence.

Choose representation consistently at allocation and across all legal aliases, including erased, polymorphic, generic and foreign calls. Prove that the last strong and last weak sites have the required evidence. Where runtime identity is necessary, evaluate a 16-byte header with a shared descriptor pointer. Keep a separate allocation option under review for large payloads. Validate constructor rollback, failed publication, identity, casts, methods, expired locks, deallocation alignment, nested releases, weak-only retention and confinement. Review ABI and SDK compatibility before changing layouts, including generated ownership helpers. Compare raw allocation, existing ownership and compact forms on C++ and independent LLVM. Treat pointer-only unique storage, authored reference counting and escape-based allocation elimination as separate decisions.

Build the [native core](../../native_abi.md#native-core-dependency-direction) independently. Validate external and intrinsic metadata, compile the authored library, then publish its generated interface and matching binaries. Keep the application entry adapter and native consumer facades on the consumer side. During RT1, classify existing reverse dependencies and enforce the rule for the migrated subset. Track remaining exceptions by owner until the entire core qualifies.

- **Ownership migration after RT2 qualification.** Audit which physical operations are missing. Prototype retain, release and weak locking in a low-level authored unit whose own initialization and failure paths require no shared ownership. Keep the native implementation until parity. Test last strong release, the implicit weak hold during destruction, expired locks, rollback, nested releases and thread confinement. Require atomic primitives and an explicit ordering proof for any permitted concurrent provider. Preserve public layouts and existing worker permissions.
- **Future optimization pass.** Use prepared ownership and effect facts to prove which operations can disappear. Evaluate count elimination, control-block elimination and allocation elimination separately. Authored bodies can improve visibility. Keep an ordinary shared fallback for unknown escapes. Measure generated calls and allocations alongside destructor traces and failure behavior on both backends.

```php
$worker = new MyClass();
// Other operations may publish or retain the receiver.
return $worker->result;
```

Compare an independent scalar result against a managed field, a constructor publishing the receiver, a weak observer, a retained alias and an exceptional exit. Follow the [ownership proof requirements](../../ownership_slice.md#ownership-policy-and-optimization). Neither follow-up blocks Alpha.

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

## Current priority — language surface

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
- Check every stage on C++ and LLVM, including incremental recovery and sanitizer runs where relevant. Reserve compilation, memory, optimized IR, binary size, execution and allocation comparisons for performance work. Keep sustained work under the dev002 account's home directory and source control in WSL.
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
