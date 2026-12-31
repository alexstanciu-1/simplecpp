# Capability-driven physical operations

Doc Status: planning

Base `v0.2/develop-php` at `b32e85f84a4491d68205d126d8ed3de02e9f5c83`. Work on `codex/physical-operations`.
The [generic contract](../metaprogramming_contract.md), [buffer contract](../buffer_storage.md) and [evaluation contract](../expression_evaluation.md) govern behavior.

The [v0.3 capability plan](v03_compiler_capabilities.md) tracks four follow-up proposals.

## Ownership and acceptance

Preparation decides legality, conversions, effects and destination semantics on existing AST nodes. Derive representation evidence from metadata, target policy and settled children. A description belongs to a qualified storage position. Semantic capabilities and use-specific transport requirements remain independent. Lowering selects a binding by operation and sequences evaluation, acquisition, publication and cleanup. LLVM 2 emits primitives and checks ABI consistency. Preserve the existing shared ABI and the C++ reference path.

Start each phase only after its predecessor passes review and verification. Record the revision, checks, results, unresolved cases and intentional differences below. Implementation alone leaves a phase open. Use focused PHP 8.5 checks with XDEBUG_MODE=off, lint, compiler/tools/check_style.py, and differential fixtures. For affected language slices compare a live edit, failed edit or deletion, recovery and no-op against fresh compilation in supported flavors. Check observable results, diagnostics, evaluation counts, lifetime traces and emitted bindings across concrete, specialized, shared and imported routes as applicable. Preserve stable identities, watches, pending work and source-local publication. Use dev002 for native matrices, long tests and measurements with Clang and the root default CMake presets. Run ctest --preset default -j24 there for final acceptance. Review every failure and rerun any slow default test in isolation before changing its coverage.

File names below are relative to compiler/. P means 04_analyze/prepare/, L means 05_backend/lowering/, E means 05_backend/emit_llvm_2/. Suite directories are under tests/compiler_capabilities/.

## P01 — Concrete leaf descriptions

Add types/physical_description.php and load it in boot.php. In types/physical_storage.php expose qualified value, field and dense leaf descriptions using existing integer and provider evidence from types/definition.php and generated profiles. Retain types/sequence_header.php as header authority. Keep caches query-local. Add tests/physical_description.php and incremental coverage to root CMakeLists.txt.

Pass when size, stride, alignment, guards, nullable text policies, enum storage, handles and native/boxed profiles match established consumers. Assert logical integer width independently of slot width. Check unsupported and unsettled types, edit recovery, compact_layout_native, optional_integers, integer_promotion and element_eligibility/profiles. Compare selected C++ and LLVM 2 output byte-for-byte against the base. No new per-expression state, semantic changes or ABI changes.

## P02 — Concrete composition and geometry

Use types/physical_storage.php, record_storage.php, struct.php, enum.php, library_projection.php and sequence_header.php for fields, tags, alternatives, reserved encodings, completion guards and buffers. Migrate L/declarations.php, structured.php, elements.php, field_places.php, sequences.php and task_frame.php. E/composition.php verifies the selected layout.

Pass exact offsets, padding, empty slots, nested owners, active alternatives, inline capacity overflow, recursive handle and illegal inline cycle tests. Reject mismatched published geometry. Compare unified_composition, unified_records and element_eligibility deep, nested, nullable and budget cases across backends and check ABI parity.

## P03 — Lifetime evidence and publication

Complete types/physical_description.php and physical_storage.php for initialization, acquisition, live replacement, relocation, retirement and discard. Derive evidence in types/definition.php, record_storage.php, struct.php, enum.php, callback.php, library_record.php and library_opaque_record.php. In P/generics.php and element_provider.php separate foundational evidence from qualification. Preserve dependency tracking in P/incremental.php.

Pass when pending, building, settled and unsupported are distinct, order-independent and cycle-safe. A type cannot ask for its own Element qualification during publication. Exercise A containing B containing C as C changes destructor, copyability and validity. Verify authored access, nullable payloads, throwing acquisition unwind, internal relocation versus public move and independent default construction. Run element_eligibility matrix, retirement, exceptions, value_storage_incremental and unified_records edits and composition lifetime tests.

## P04 — Qualification by use

Refactor P/element_provider.php, element_contract.php, generics.php, record_projection.php and shared_generics.php. Replace duplicated eligibility lists in types/physical_storage.php, struct.php and library_projection.php with evidence queries. Keep semantic roles separate from shape.

Pass element_eligibility, generic_capabilities, composed_generics and unified_composition. Prove a large eligible record can be borrowed while failing a 24-byte fixed slot. Qualify range, projection, staged scratch, delivery, relocation and initialization separately. Test positive SDK providers and lookalike records with missing roles. Document every admission change.

## P05 — Symbolic descriptions

Add binder and projection references in types/physical_description.php and physical_storage.php. Use P/generics.php, shared_generics.php, record_projection.php and element_contract.php to collect demands. Bind and forward them in L/scalar_ir.php, field_places.php, function.php and calls.php. Keep ABI names at boundaries.

Pass when Element and Integer promises settle without concrete layouts. Exercise independent binders, normalized caller storage, nested fields, relay calls, unused projections, stable signature order and body counts. Verify changed callee obligations invalidate callers. Require published implementations for bodyless imports and preserve valid local specialization. Run shared_generics counts, revisions, visibility, composed_generics counts, unified_records bindings and unified_generics verification.

## P06 — Physical resolver

Add L/physical_resolver.php and physical_binding.php. Wire function.php, scalar_ir.php, elements.php, record_values.php, stored_value.php, storage.php, owners.php, cleanup.php, effects.php, publication.php and returns.php. Selection is pure. Sequence fresh acquisition, live replacement, relocation, retirement and discard in lowering.

Pass direct, intrinsic, provider, composed and descriptor bindings through the same operation entry points. Check self-assignment, aliases, failed acquisition, partial member assignment, exceptional edges, ownership transfer and reentrant writes after publication. Run shared_generics, composed_generics, unified_composition and unified_records lifetime checks plus managed_field_writes, record_references_cleanup, value_copy and value_move.

## P07 — Descriptor generation

Collect concrete bindings in L/physical_resolver.php, declarations.php, requirements.php and elements.php. Consume them in E/descriptors.php, composition.php, managed.php, mutation.php, ownership.php, buffers.php and target.php. Retire duplicated eligibility and identifier decoding as consumers migrate.

Pass binary format, forwarding, required-entry completeness, minimal dependencies, imported calls, LLVM verification and concrete versus projected cleanup traces. Run indexed_descriptor_native, runtime_operand_projection_native, unified_composition, unified_generics and unified_records.

## P08 — Integer operations and casts

Use types/definition.php, conversion.php, metadata/fundamental.json and repository tools/api_generator/php/{compiler_families,render_compiler}.php for generated strategies. Reuse 03_parse/structures/{common,expressions}.php facts in P/prepare.php and generics.php. Unify L/physical_resolver.php, numeric.php, elements.php, expressions.php and function.php. Keep physical primitives in E/numeric.php and descriptors.php.

Pass generic_integer, operator_discovery, arithmetic, argument order, promotion, compound, mixed and unary suites. Compare signed and unsigned widths, normalized slots, two binders, division, shifts, checked narrowing, truncation and nested width restoration. Verify single RHS evaluation and no failed write-back. Check metadata regeneration and excluded enum and transport types.

## P09 — Collections and remaining capabilities

1. Indexing and writable paths. Review P/destination.php, prepare.php, collection_roles.php, authored_roles.php, types/vector.php, hash.php and L/collections.php, element_collections.php, hashes.php, field_places.php. Test replacement versus insertion, missing keys, append, readonly rejection, invalidation and both branches of indexed writable coalescing assignment with single key evaluation.
2. Iteration and algorithms. Review P/iteration_observation.php, functions.php, collection_io.php and L/foreach.php, collection_algorithms.php, callables.php, sequences.php. Test value, keyed and writable iteration, inline and local filter captures, shared method calls and output lifetime.
3. Published roles. Review types/sdk_roles.json, library.php, library_generic.php, library_projection.php, library_record.php, host/sdk.php, metadata/publish.php, runtime/metadata/runtime.json and generator render_compiler.php. Record each retained, split, merged, removed or newly required capability. Justify compiler intrinsics for ownership, optional, result, buffer, callable, move, exception and ABI handling.

Pass collection_access, unified_collections, unified_callbacks, generic_collections, runtime_collections, writable_foreach_native and scoped_element_borrows_native. Verify role absence and lookalike providers as negative controls.

## P10 — Removal and final qualification

Reaudit every method under 02_tokenize, 03_parse, P, L, E, types and their metadata and generator dependencies. Remove temporary parity paths, redundant shape checks, identifier parsing, duplicate arithmetic and lifetime selection, dead helpers and unused flags. Classify retained checks by syntax, semantic capability, metadata, intrinsic representation, provider or ABI responsibility.

Update compiler/docs/{types,generated_lowering,ast_model,arithmetic}.md and the owning generic, buffer and type-knowledge documents where warranted. Compare baseline and final preparation time, memory, lowering, IR size, descriptor and body counts, native build and execution under matched conditions. Verify generation retirement, selective reuse, recovery, full default suite and applicable on-demand matrices. Close only after independent review and explicit accounting for all remaining items.

## Verification ledger

| Phase | State | Evidence |
| --- | --- | --- |
| P01 | Verified | ea91939a6 based on origin/v0.2/develop-php. See evidence below. |
| P02 | Verified | Common geometry, nested ABI validation and two corrections. See below. |
| P03 | Verified | Lifetime evidence and publication on 8d78eef47. |
| P04 | Verified | Qualification by use on 619ca4d51. |
| P05 | Verified | Symbolic descriptions and projections on 5987e1ff4. |
| P06 | Verified | Physical operation resolver and LLVM 2 replacement order on a9300fdc3. |
| P07 | Verified | Typed physical descriptor generation on 577b4ea53. |
| P08 | Verified | Metadata-driven Integer operations, casts and shared calculations on 3acaf87e8. |
| P09 | Verified | Collection capabilities and published roles on 1486efb82. |
| P10 | Verified | File audit, cleanup, measurements and qualification on ddd203ee8. |

### P01 evidence

Verified the physical leaf changes on b32e85f84. Local PHP lint and style (625 files) passed. Incremental PHP, C++ and JS syntax tests retained the caller across compact enum width changes, duplicate rejection, recovery, string backing and no-op. Compared six emitted C++ and LLVM 2 units for dense integers, fields and nullable text against a separate baseline (180,200 bytes identical). The staged Runtime 2 reservation gave 24-byte nullable text with alignment 8. The default generated profile correctly reports no reservation.

On dev002, isolated Clang 18, libc++ and PHP 8.5.12 default builds passed compiler_style, compiler_physical_description, compiler_physical_description_incremental, compiler_optional_integers, compiler_integer_promotion and compiler_compact_layout_native (6/6). Native eligibility profiles reported two default and six numeric plus JSON entries. The JSON leaf test also passed. No source admission or emitted implementation was changed.

Existing mismatch for P02. A string-backed enum uses compact field storage and dense signed 64-bit ordinals. The legacy element query takes integer_stride of string and obtains zero. Both 255 and 256 inline entries with 32-bit capacity reproduce an internal layout failure. Migrate the consumer with boundary tests and restore unconditional snapshot parity.

### P02 evidence

Folded record offsets, variant order, guards, dense element selection and optional layout into physical descriptions. Verified identical output for eight C++ and LLVM 2 units against ea91939a6 (266,512 bytes). Negative ABI checks cover reordered and widened fields including a nested reorder. Fresh and retained compilation agree across PHP, C++ and JS syntax, including illegal inline recursion and recovery.

Two corrections were required. String-backed enum buffers now store dense word ordinals. Both emitters accepted 255 compact and 254 wide inline entries at the 2,048-byte limit and diagnosed one more entry. The budget fixture exposed a pre-existing nonprojected nullable string failure. Control and candidate produced identical failing binaries before the fix. Buffer operations and owners now share the compact-cell policy. All combinations of heap and inline storage with both projection policies have a lowering regression check.

On dev002 the default suite passed 999/999. After final guard and split-carrier consolidation, both default and numeric plus JSON profiles passed the eight affected checks. Six native provider cases passed both backends. All four provider/client combinations passed deep, nested, nullable, budget and enum checks. Unified records passed specialization, sharing, visibility, inline, lifetime and edit checks. All 48 composition groups passed the matrix oracle (4,410 shared, 32 rejected, 76 unpublished). Eight selected groups passed 202 native checks. Both targets passed rollback and visible composition edits for functions and methods.

The overflow fixture triggered the host libc++abi exception destruction mismatch under ASan. The native composition rerun used the existing workaround documented in [Goal 10](unified_generics/goal10.md), ASAN_OPTIONS=alloc_dealloc_mismatch=0. That sanitizer check remains unverified. It was independent of the nullable string failure, which reproduced without sanitizers and passed after the storage correction.

### P03 evidence

Published lifetime evidence alongside record capabilities. A pending layout has no proof. Guarded nullable retirement now consumes settled payload facts, and authored products consult only their children for provider eligibility. Physical relocation remains independent of public move and inactive storage remains independent of source construction.

Focused tests cover nested dependency invalidation, failed declarations, recovery, access and nontransferable children. Compared 108 eligibility observations across projected and compact policies with 8d78eef47. The dev002 default suite passed 1,001/1,001. All four provider/client combinations passed retirement, exceptions, nullable, nested, callable and managed checks. Incremental storage and unified record edits passed. After final description and publication changes, 11 affected default checks, both eligibility matrices and the two native private rollback checks passed. The same host ASan exception workaround as P02 applies.

### P04 evidence

Separated borrowing, fixed ABI recipes, projection, owner initialization, staged replacement and range qualification. Shared plans own inline argument and symbolic owner charges. Retained providers check their child obligations, including the key policy. The common geometry checks stride and alignment. The compact header predicate grants no semantic role. Source delivery, exact sparse member access and ordinary range relocation keep independent requirements. An optional private transfer can use the range fallback.

No intentional admission change. A 32-byte record can be borrowed and relocated but cannot occupy a 24-byte snapshot. A four-byte record fits the snapshot yet lacks a fixed recipe. A pointer-sized unique owner gains neither. Checked standard and unbound copies of the same source provider. The JSON profile reserves the opaque SDK name, so its negative control uses a local name and the same private owner shape. Tested three syntax flavors through width changes, authored retirement, failed declarations, deletion, recovery and no-op with fresh output comparisons. Review against 619ca4d51 covered 30 field cases, ten local types and four JSON providers under both projection policies. A separate 172-case frame comparison retained the prior limits.

On dev002 all 48 composition groups passed (4,410 shared, 32 rejected, 76 unpublished). All 572 generated modules passed on each backend at -O0 with ASan and UBSan, including 118 checked failures across the two. The P02 host ASan exception workaround still applies to composition. Generic capabilities passed 249 checks and 16 storage checks. Both backends passed generic collections, composed body counts and lifetime, private rollback and 86 visible composition edits apiece. All 13 eligibility groups passed with all four provider/client combinations using the previously published SDKs. After consolidating native slot geometry, reran the managed, document and exception groups for all four pairs, both eligibility matrices (332 cases), all six native profile and provider fixtures on each backend, and the default suite (1,002/1,002).

### P05 evidence

Declaration-relative symbolic descriptions carry promises with no invented geometry. Typed projections distinguish a binder or nested path, operation and destination parameter. Ordered ABI names and serialized convention tuples remain stable. Preparation, forwarding, output fields, SDK interfaces and all emitters now consume the typed entries. Checked independent same-name binders, mixed normalized destinations and missing import requirements. An unsupported local body still specializes. Count and capacity on non-inline shared buffers now carry a header-only operation without a fictitious element layout. SDK publication caught that dependency and a lazy enum loading issue. The projection vocabulary now loads with the physical descriptions.

Compared 12 conventions and interfaces, version 1 and 2 digests, map output, header reads, inline capacity, reversed destinations and projected field results against 5987e1ff4. All 252 generated files from incremental and fresh runs matched the control. PHP, C++, JS and Python callers used the same PHS bridge through changed, swapped and extended binder obligations, failure, recovery and no-op. Checked selective re-emission after body-only and same-arity contract edits.

On dev002 all 48 composition groups passed the matrix oracle. Shared and composed counts, revisions, visibility, unified generics, record bindings and edits, collections, native lifetimes and both SDK publications passed. Six eligibility groups passed with each of four provider/client pairs. The library client suite passed source and archive imports across C++ and LLVM, including changed imports and invalid packages. These client runs reused the P02 SDKs. The default suite passed 1,004/1,004. After extending the test assertions for normalized destinations and header-only observations, both symbolic checks and style passed again. The same host ASan exception workaround as P02 applies to the native generic runs.

### P06 evidence

Introduced a pure operation resolver for direct, intrinsic, provider, composed and descriptor implementations. Record and field copies carry one operation through nested lowering. Independent string movement and the live shell of an active alternative retain their own rules. Native member qualification now consults storage kinds instead of comparing C++ spellings. Checked the previous and current decisions for text, nullable text and four vector wrappers. Handle acquisition, transfer, native construction, retirement and descriptor cleanup use the same operation vocabulary. Allocation, weak observation and locking remain ownership primitives.

The replacement test found an LLVM 2 ordering defect. On both direct and staged shared replacement, the old destructor saw item 1, while concrete replacement exposed item 2. Publishing by exchange with the disjoint stage before releasing the retired storage fixes both cases. Self-assignment preserves the live object. The destructor sees item 2, its write of item 3 survives, and a weak observer cannot revive item 1. Both probes passed at -O0 and -O2. The permanent combined fixture returned 8 with AD1R3D2D3|AD1R3D2D3 across concrete and shared C++, LLVM and LLVM 2. For the two LLVM targets run compiler/tests/physical_operations.php --llvm with a fresh work directory, staged Runtime 2 compiler and LLVM SDK matching the driver compiler's profile.

On dev002 all four projected record provider/client pairs passed. Updated the lifetime probe to implement the existing private discard and live release ABI. Failed acquisition, aliasing and successful assignment passed on the C++ descriptor and extracted LLVM assignment. Both extracted probes passed separate ASan and UBSan instrumentation. Full sanitized SDKs were unavailable for the projected-record clients. The generic composition runs used the P02 ASan exception workaround.

All 48 composition groups passed. The native run passed 1,144 checks including 118 checked failures. Shared and composed generics, unified records and unified generics passed, including native lifetimes, provider checks and edits. Both backends passed private rollback and 86 visible composition edits apiece. The default suite passed 1,006/1,006 including managed field writes, record reference cleanup, value copy and move. After the final storage and scratch changes, reran the default suite, generic suites, composition oracle, edits and replacement checks. All 1,420 generated C++ and LLVM files matched the native run after removing its injected sanitizer attributes.

### P07 evidence

Prepared storage evidence retains the slot and element requirement separately. Lowering binds each declaration-relative demand to a concrete role, a forwarded parameter or an optional absent entry. Result transport is applied separately. The binding selects nested ranges, leaf lifetime, integer bounds, private cleanup and the required service. LLVM 2 still verifies the actual field offsets, geometry, target availability and frame limits. Reference emitters spell the same private ABI. A missing required entry fails before publishing its import or dependencies.

The local inline-buffer regression reproduced on b32e85f84 and 577b4ea53. The local owner check recognized only heap-buffer demand after the inline projection split. Both now require a qualified range and the existing value and frame checks. Runtime 2 shares the heap and inline bodies for the supported scalars and text. Oversized frames, wide products and compact nullable text retain specialization. C++ and LLVM 2 each printed 255 followed by the same 26-character string in the indexed inline read. The C++ check used its host-selected storage policy. Forcing the Runtime 2 projected-local policy into the C++ renderer is unsupported for inline reads and also failed on 577b4ea53.

Compared twelve emitted application units (489,349 bytes) including native, integer, shared handle, composed, range and indexed cases against 577b4ea53. LLVM verification passed. Compared 123 rows of descriptor order, output facts and C++ and reference LLVM hashes. All four source and detached installed SDK checks passed on dev002, including record replacement, PairStore, keyed rollback, exports, checked Integer admission, changed metadata and warm recovery. Runtime 2 incremental and import checks reported 61 builds, 39 runs and 13 expected rejections. Separate sanitized projection and composition checks passed 41 ordinary and 16 transformed runs. The direct and staged P06 fixture matched in all four LLVM routes. The full operand projection test passed all three flavors and their revisions.

All 48 composition groups passed with 1,144 native checks including 118 checked failures under the P02 host workaround. Shared and composed generics, unified records and unified generics passed. The dev002 default suite passed 1,007/1,007. After final reference-emitter changes all 1,420 generated files matched the native inputs after removing injected sanitizer attributes. The four generic suites passed again, as did 21 affected defaults including indexed_descriptor_native and runtime_operand_projection_native.

The additional standalone runner exposed outdated expectations for entry-owned text, supported callable invocations, two scalar cursor arguments and the three generic hash helpers. Confirmed the behavior independently on P06 before correcting the oracles. The mutation test still checks the entire 384-step trace, uniqueness and the exact helper names. The broader standalone check.py run is tracked separately for P10. Its first checkpoint and corrected cursor case passed on the rerun.

### P08 evidence

Generated the Integer operation categories, mixed promotion and cast permissions from validated operator, promotion and conversion rows. The binder promises only operations common to its members. Existing expression facts carry execution and conversion decisions. Concrete and projected arithmetic share one lowering path. Execution width, checked destination width and physical slot stride remain distinct. The LLVM 2 boxed integer arm and generator resume path consume selected primitives. Power retains its checked service. Mixed Element and Integer inputs exposed an unused C++ descriptor parameter under -Werror. Definition parameters now permit unused projections without changing the ABI.

Regenerated both catalogs. The reduced and asymmetric generator cases passed. Tests reject enum and opaque uint64 substitutions and cross-binder arithmetic. Incremental changes swapped executing binders, promoted them, introduced a bad operand, removed the declaration and recovered. Resident and fresh outputs agreed across four entry flavors and both reference emitters. Runtime 2 differential checks observed equivalent behavior with changes to temporary numbering. Focused native probes covered shifts, unary operations, nested width restoration, boxed arithmetic and generator resume.

On dev002 all 1,008 defaults passed after fixing two style markers. This included arithmetic, mixed, unary, compound and promotion suites. The full Clang 18 argument order run passed at -O2. Generic Integer passed all eight backend and visibility combinations, including 35 shared definitions and five failure cases. Operator discovery passed on C++ and LLVM. Shared and composed generics, unified records and unified generics passed with the P02 sanitizer workaround. The staged scalar checks reported 52 builds, 35 runs and 17 expected rejections. Import and incremental checks reported 61 builds, 39 runs and 13 expected rejections. The instrumented projection and composition checks passed 41 ordinary and 16 transformed runs.

Run python3 -B compiler/tests/physical_integer.py STANDALONE_STAGE build/clang/runtime2-sdk/current after publishing the standalone metadata and text. Concrete and shared C++ and Runtime 2 and the installed shared launcher all passed five observations each. The two descriptor orders produced 54 and 25398. The effectful RHS advanced once, yielding 253|3 on success and preserving 250|9 on failed narrowing or division. Forcing all sharing off on the installed launcher rejects the default RuntimeVector provider's read-only summary. The isolated stage permits the concrete control without that provider. The low-level build driver with explicit providers also differs from the installed launcher's default collection generation.

### P09 evidence

Base 1486efb82. The role and transport catalogs live in compiler/types/sdk_roles.json. Generation validates arity, canonical alias identity, key eligibility and duplicate rows, and omits grants whose optional providers are absent. A catalog change participates in compiler publication and project change detection. A source declaration must satisfy its adopted signatures and projections. An installed declaration must also come from the selected collections archive. A structurally identical record in another module cannot gain private storage access.

| Decision | Responsibility |
| --- | --- |
| Retain Collection, List and Map | Provide traversal, positional access and keyed observation through associated types. A lookup alone gives no write permission. |
| Keep Appendable, IndexReplaceable and IndexInsertable independent | Literal construction, replacement, append and insertion consume the required grants. A writable counter needs lookup, replacement and insertion. |
| Retain derived count, iteration, keyed iteration, element access and writable iteration | Shared traversal and prepared selections use the declaration's role mask and the actual delivery mode. Reference borrows retain the selected slot through nested captures. |
| Separate transport permissions | Reset, result, ordinary snapshot, callback by value or reference, dispatch, transformation, cooperative delivery and counter keys have independently withdrawable grants. These restrictions describe the verified provider combinations. They do not add source-language constraints. |
| Merge duplicated recognition | Standard arguments expose associated value and key. Source arguments additionally require the selected source. Native layout describes dense and keyed storage only after admission. The scan binding supplies the source operand. Inline predicates capture once and local predicates reuse the environment. |
| Remove duplicate policy | Source and installed providers share the role catalog. The archive profile translates public flags and rejects constraints the ABI cannot represent. Table cursors and nested snapshots reuse the selected key and entry lifetime. |

The compiler still owns presence and result discriminants, weak lock and removal, buffer geometry, callable environment ownership, move and exception cleanup, and the sequencing of publication before retirement. Compact headers, saved hashes, buckets, scalar frame widths, archive versions, method names and concrete symbols remain physical or provider contracts. The sparse cursor has distinct storage. Its proof cannot be inferred from a dense list. No new AST node or runtime ABI was needed.

Focused checks passed for missing role, lookalike archive, invalid and reduced catalogs, 20 reset profiles, sparse preparation and recovery, and incremental indexed updates. The latter compare fresh and resident C++ and LLVM output, preserve the unchanged caller, reject readonly and invalidating fallbacks and retain the prior output on failure. Compared 112 table layout selections and five LLVM fixtures against P08.

The collection access fixtures now exercise the supported indexed writes and distinguish bounds failures from readonly and invalidating edits. The runtime collection test host grants private operations only to its isolated provider and control. It retains an untrusted library negative. Two native suites exposed an unused selected C++ reference and missing selected-record capture lowering. The reference keeps its checked initializer even if ignored. Nested by-reference closures forward the original slot.

On dev002 the generic collection compatibility sweep matched all 126 outcomes (67 emitted by both backends, 44 publication denials, 14 parameter storage denials and one weak read denial). Both shared modes passed generic_capabilities including generic_collections on C++ and reference LLVM. Unified collections, unified callbacks and runtime collections passed. Writable foreach and scoped borrows passed with 19 and 23 successful revisions respectively, plus the intervening rejection and recovery checks. Four installed generic SDK suites and operand projection passed. Native sanitizer runs used the documented dev002 libc++abi exception workaround ASAN_OPTIONS=alloc_dealloc_mismatch=0.

Run python3 -B compiler/tests/physical_collections.py with the standalone Runtime 2 stage and with build/clang/runtime2-sdk/current. Both passed success, failing RHS and missing parent, with a single ordered evaluation of both keys, append after a mutating RHS, callback failure and destructor replacement. The installed typed filter debug and release runs each passed 24 inline/local combinations including accepts(), 103 allocation denials with zero live blocks, and equivalent fresh and warm LLVM.
All four installed C++ and reference LLVM provider/client combinations passed collection_access, including unsupported transform callbacks, readonly and invalidation negatives, missing-index bounds and recovery. Both dev002 trees matched all 48 code and test files by checksum. The final default configure, build and ctest --preset default -j24 passed 1,010 of 1,010 tests. Local lint, generator tests, whitespace and compiler style (647 files) passed.

### P10 publication and cleanup

The matched baseline comes from git archive b32e85f84 with numeric and JSON publication enabled. The measurement harness uses the same unified composition workload and driver in both checkouts. It alternates order, discards the warmup and records individual samples as well as medians. A pilot established the harness works. Its times are excluded from acceptance.

The audit found a single compound permission bit that lost independent operations on reduced Integer profiles. The generator now intersects write-back permissions by operator and by destination direction. The reduced fixture withdraws addition for one destination while retaining subtraction, ordinary addition and reverse write-back. Generated admission and focused Integer recovery passed.

Runtime 2 now fingerprints the role catalog and all PHP units in lowering and LLVM 2 with stable relative paths. Standalone checks rejected stale roles, recovered after restoration and detected changes to both a sparse renderer and the physical resolver. The target ABI is unchanged. The broad test expected a previously supported initialized heap string to fail and two stale type diagnostics. For the latter, b32e85f84 and P09 both rejected the bool conversion to a one-word record vector and diagnosed an exact-storage mismatch for a readonly boolean vector. Added distinct negative controls for an unsupported managed record result and an unpublished archive argument.

### P10 independent review and verification

The [audit index](physical_audit_metadata.md) links the six reports. Review included the complete tokenizer, parser, preparation, lowering, type and LLVM 2 files and their publication dependencies. Frontend and lowering reviewers swapped responsibilities for independent checks. The review found an unchecked forwarded parameter in shared calls. A missing caller projection now fails before dependencies are published. Reordered Integer arguments and repeated hash and buffer binders retain their original ordering. The installed Runtime 2 sharing and owned fixtures each reported 11 shared application bodies and zero concrete copies in Debug and Release. Removal, restoration and a fresh build produced identical LLVM.

Catalog review pinned the six v1 method contracts and both standard binding profiles independently in tests. Resource signatures reject a 33rd mask bit and accept 32 parameters. The 157 published resource and boxed PHP operations have at most six arguments. Independent comparison of 256 admitted Integer cases across PHP, C++, JavaScript and Python matched b32e85f84. Renderer changes preserved 3,765,314 bytes across 86 publication samples. The generated registry now carries authored result services through lowering to the LLVM 2 service list. Withdrawing the vector sentinel service withdrew all six dependent false-result shapes and preserved checked results. Restoring it restored all six. Stale registry bytes and stale role bytes each require republication.

A dense nullable child test expected two extra temporary drops and failure ordinals past the last allocation. On dev002 the baseline and candidate both made 41 allocations, with matching success and post-arm traces. All 41 denial probes ran in each build. Denials 27 through 35 exercise assignment before publication. Later denials fail in the observation after commit. The oracle now verifies all nine assignment failures, the empty destination, the original source and reverse destruction.

An admitted generator word call used directly in a yield could skip the yield. LLVM 2 now consumes the common word interface and unwinds a staged key on call failure. Debug and Release boxed cursor tests passed. The six instrumented cases denied 12, 14, 21, 8, 8 and 8 allocations with no outstanding storage. Direct and projected buffer range transfers now distinguish live member assignment, private discard and logical retirement. The range test passed all 20 allocation denials. Native and Runtime 2 record vector copy, assignment and replacement checks passed, including failure preservation. Native reference checks used the installed Clang 18 toolchain. The broader C++ sanitizer matrices use the previously documented libc++abi exception workaround.

The dev002 P10 composition run passed all 48 groups and 1,144 native observations. Re-emission after the forwarding checks reproduced all 1,420 generated C++ and reference LLVM sources after removing instrumentation attributes. All four projected record and collection access provider/client pairs passed. Other passes include shared and composed generics, unified records and generics, eight Integer and two operator discovery combinations, the generic collection sweep, both capability modes, three collection and callback suites, range lifetime and edit checks, writable foreach, scoped borrows, six eligibility groups, four installed generics suites and operand projection. Typed filters passed Debug and Release with 103 allocation denials each. LLVM 2 and reference LLVM gave AD1R3D2D3|AD1R3D2D3 on the concrete and shared replacement probes.

The standalone Integer comparison against b32e85f84 passed all five executable observations per mode. Concrete LLVM 2 output was byte identical at 48,350 bytes. Shared LLVM 2 output retained six bodies, three physical descriptors and 72,705 bytes with different temporary slot numbering. The removed destination friend required a one-line adjustment to the translated reference. Its isolated renderer and native consumer passed on dev002. After the nested owner correction the default configure, build and ctest --preset default -j24 passed all 1,010 tests on dev002 in 124.37 seconds of test time. Local style validation covered 648 PHP files.

Nested compact, wide and inline buffer copies passed 31, 31 and 22 allocation denials respectively. Of these, 6, 6 and 4 reached the transfer itself. No unpublished row ran an authored destructor and all allocation balances returned to zero. Private discard now applies to descriptor leaves with owned children even when the descriptor has no member entries.

The nullable hash baseline and candidate agreed across 372 allocation positions. Nested vector transfer probes compared 11, 27 and 19 positions and nullable replacement compared 30. Rollback probes now cover every emitted unit. The shared visibility check distinguishes application routines from internal always-inline slot helpers. Both b32e85f84 and the candidate retained the string in a copied enum case after replacing the source vector element. The former rejection fixture now checks this output directly.

The 4,120-byte merge row specializes on both revisions. Retained it as a control and added the same behavior with a 136-byte row. The latter emits one shared merge routine with four scratch operations, no allocation instruction inside the traversal and two independent injected failures that preserve the destination.

### P10 matched measurements

On dev002, run `python3 -B compiler/tests/physical_measure.py BASELINE CANDIDATE EMPTY_PATH` with both numeric and JSON profiles built. The unified composition PHP-flavor fixture uses shared visibility. Preparation excludes initial module loading. Compiler wall time includes PHP startup, loading and writes. The native build uses Clang 18.1.3, libc++, -O2 -g0, one job, LLD with one thread, no LTO, PCH or compiler cache, fresh objects and reused runtime, JSON and LLVM support archives. The host was shared. One warmup per cell was discarded, then five paired measurements alternated checkout order. Each executable checked nine functions with 250,000 calls each on seven seeds. Execution reports the median of those seven sums per build. All counts and checksums passed.

| Metric | Baseline C++ | Final C++ | Baseline reference LLVM | Final reference LLVM |
| --- | ---: | ---: | ---: | ---: |
| Preparation ms | 6.126 | 6.211 | 6.483 | 6.581 |
| Lowering ms | 1.375 | 1.513 | 1.499 | 1.623 |
| Emission ms | 1.057 | 0.997 | 0.764 | 0.778 |
| Peak PHP bytes | 32,358,392 | 32,447,328 | 32,951,032 | 33,037,560 |
| Source bytes | 24,900 | 25,002 | 14,719 | 14,719 |
| Compiler wall ms | 150.13 | 156.50 | 156.92 | 160.42 |
| Clang frontend ms | 1013.76 | 1018.22 | 927.98 | 921.05 |
| Backend ms | 36.68 | 36.19 | 29.82 | 29.62 |
| Optimizer ms | 17.80 | 17.59 | 12.98 | 13.12 |
| Code generation ms | 16.13 | 15.80 | 14.18 | 13.78 |
| Link ms | 40.57 | 41.60 | 40.68 | 39.17 |
| Native wall ms | 1162.75 | 1167.08 | 1066.87 | 1061.31 |
| Overall build wall ms | 1312.93 | 1323.58 | 1221.13 | 1223.02 |
| Execution ms | 45.49 | 45.39 | 41.98 | 39.51 |

All four cells emitted three shared bodies and six descriptors. Six unused-parameter annotations account for the added C++ bytes. Trace rows accumulate across translation units, including the driver. Optimizer and code generation are nested in backend time. Each median is independent. The observed build wall changes were +0.81% and +0.16%. Lowering took about 0.13 ms longer. The small shared-host sample supports no general speed claim. See the separate standalone LLVM 2 comparison above.

### P10 standalone acceptance

Ran the staged Runtime 2 integration checks on dev002. The package, incremental and recovery sequence ran separately from 21 isolated groups of failure and collection checks. A temporary runner checked coverage of the original invocation ranges and uniqueness of case names. Earlier serial runs with superseded fixtures were stopped. This verifies the combined coverage in separate workspaces and does not establish order independence in a single process.

The runner reported 1,632 build attempts, 1,308 executions, 292 expected rejections and 1,064 distinct named cases. The 1,529 sanitizer executions include 1,065 ordinary checks (weak element lifetime is explicitly repeated) and 464 transformed checks. The final combined audit passed across 4,040 object and archive paths. Every inspected program depended only on libc. Cross-unit cursor cleanup symbols required a matching text definition in the same executable. No C++ sources were found. The separate native C++ exception matrices used `ASAN_OPTIONS=alloc_dealloc_mismatch=0` for the host libc++abi issue documented in [goal 10](unified_generics/goal10.md). Runtime 2 IR checks retained leak detection.

Both remote trees matched the P10 compiler and test changes by checksum. The final test-only edits concerned standalone integration oracles. No compiler changes followed the default suite. No observed API retry or unexplained interval over four minutes was identified in the available timing evidence. Long native builds, the standalone checks and benchmark were command time.
