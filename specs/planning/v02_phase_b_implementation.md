# Phase B · Generic operations and physical delivery

Doc Status: planning

Branch `codex/compiler-stage-skeleton` starts this work at `ef8009f98`. PHS, Runtime 2 and LLVM 2 are the sole qualification path. This plan tracks the Phase B handoff and its 62 criteria. The native port and detached backing for invalidated borrows remain deferred.

## Ownership and sequence

A owns semantic preparation and dependency publication. B owns physical selection, delivery and lifetime. C owns LLVM encoding and differential and retained tests. The integrator reviews across boundaries, runs independent gates and commits one verified increment at a time. Paths below are relative to compiler/04_analyze/prepare, compiler/05_backend/lowering, compiler/05_backend/emit_llvm_2 and compiler/tests. Keep facts on existing occurrences, settle physical demands once and verify caller and callee mappings before emission.

| Increment | Files and decision | Required evidence before advancing |
|---|---|---|
| B00 | phase_b/{support,borrows,boundaries,controls,visibility_cost}.py and traversal.php | Freeze SDK, 16-case replay, edit instrumentation, timing controls and acceptance inventory |
| BP01.1 | storage_origin.php, storage_dependency.php, storage_stability.php, 03_parse/structures/common.php | Same scalar stability proof for concrete and constrained updates, exact type and negative controls |
| BP01.2 | prepare.php, arguments.php, physical_selection.php, physical_destination.php, calls.php | F.2 and F.5 store 11 at the original address across modes |
| BP01.3 | storage_effects.php, storage_stability.php, 03_parse/structures/functions.php, call_requirements.php | F.4 A–C, F, later arguments and alias rejection including D. E can remain conservative |
| BP01.4 | cleanup.php, exact_ownership.php, storage_call_edits.py and scoped borrow fixtures | Exceptional mutation, invalidating edit and recovery, B07.A–G including reentrant replacement |
| BP02.1 | types/resolution.php, prepare.php, carrier providers | Inventory all Integer widths and execute result<int16> |
| BP02.2 | semantic_requirements.php, generics.php, shared_generics.php, generic_requirements.php | Infer private structural obligations and validate exported guarantees through substitution and edits |
| BP02.3 | operation_requirements.php, storage_requirements.php, carriers.php, signatures.php, LLVM storage.php | Direct, named and selected inputs, locals and results for nullable and checked T |
| BP02.4 | physical_resolver.php, cleanup.php, shared_carrier_boundaries.py, shared_result_edits.php | Present zero, absence, errors, managed rollback, checked extraction, prohibited nesting, installed recovery |
| BP03.1 | generics.php, signature_requirements.php, record_projection.php, scratch_requirements.php | Separate owner limits from aligned frame demand and compare planned and emitted storage |
| BP03.2 | projection_binding.php, scratch_frame.php, scalar_ir.php | Unequal descriptors, lifetime reuse, unpaired and simultaneous demand |
| BP03.3 | scratch.php, function.php, LLVM storage.php and control.php | Fixed and dynamic regions share one plan. 2048 bytes inclusive on stack, 2056 spills once, checked arithmetic and failure |
| BP03.4 | cleanup.php, LLVM composition.php, shared_frame_*.py, runtime_2/hash_checks.py | Loops, pending results, unwind, 136 and 4120 byte staging, allocation counts and cost |
| BP04.1 | physical_binding.php, physical_resolver.php, calls.php | Common binding contract with typed call binding and supplied route. Preserve direct calls |
| BP04.2 | arguments.php, shared_generics.php, generic_requirements.php, generic_planning.php | Demand propagation by declaration and canonical substitution, permuted and repeated binders |
| BP04.3 | adapters.php, calls.php, signatures.php, LLVM calls.php and signatures.php | One shared calculate, two typed twice implementations, 4 and 260, exact references and failure cleanup |
| BP04.4 | policy.py, shared_call_edits.php, shared_signatures.py | Last demand, marker and ABI changes, retained/fresh recovery, callback and collection permutations |
| Qualification | BQ01–06 | Compare modes and named/inline forms, traversal counts, check/build agreement, immutable installed consumers and measured costs. Report every criterion |

Use focused local tests with Xdebug off. Check generated IR with opt-18 and actual output and cleanup. Exercise failure, deletion and repair against a fresh build. Include builder move, Integer output, grant scheduling, SDK identity, JSON defaults, terminal arguments and forwarded results. Run sustained measurements, default ctest -j24 and full shared/storage matrices on dev002. Preserve explicit specialization and all valid existing physical mappings.

## B00 evidence

Local PHP 8.5.7, staged numeric SDK, shared visibility, Linux x86-64. The frozen local copy is /tmp/bp00/sdk. The dev002 copy is phase-b.mr0XSd84/baseline under the qualification account. Existing preparation_cost.php on dev002 PHP 8.5.12 produced five medians of 0.661, 0.656, 0.649, 0.658 and 0.646 ms, with 21,831,832 bytes process peak.

New visibility_cost.py --sdk baseline uses separate helper and caller units, Release, cli_argc and a comment-only caller edit. One baseline run per profile follows. Process time includes startup and is the median of 11 executions. These samples establish controls only.

| Profile | Cold ms | Edit ms | Peak KiB | Executable bytes | Process ms |
|---|---:|---:|---:|---:|---:|
| Visible | 536.25 | 365.38 | 86784 | 16040 | 0.663 |
| Hidden | 576.04 | 366.52 | 86784 | 20800 | 0.800 |
| Explicit | 553.06 | 360.84 | 87040 | 20656 | 0.621 |
| Concrete | 577.06 | 361.48 | 87040 | 20544 | 0.692 |

## Acceptance ledger

The reviewed Phase B requirements supply the identifiers and source rules. Only verified evidence closes an item.

| ID | Source rule | Disposition |
|---|---|---|
| B01.A | Adding an unused generic parameter to an eligible function preserves concrete behavior. | Open |
| B01.B | Concrete operations remain independent of unrelated generic work in the same body. | Open |
| B01.C | Determine legality locally from concrete facts or declared and derived capabilities, even for an uncalled body. | Open |
| B02.A | Two operands of the same Integer binder calculate in T for addition. Restore its width before any enclosing conversion. | Open |
| B02.B | Adding T and the canonical int word in either order calculates in int. Apply the declared return or destination conversion afterwards. | Open |
| B02.C | Independent Integer binders provide no common addition domain. | Open |
| B02.D | Propagate conversion requirements through generic forwarding. | Open |
| B03.A | Use known concrete representations inside generic functions. | Open |
| B03.B | Select the implementation per operation and operand, including mixed expressions. | Open |
| B03.C | Apply the same rule to collection access, result delivery and lifetime. | Open |
| B04.A | Use common semantic preparation for ordinary, shared and mixed bodies. | Open |
| B04.B | Prepare each unchanged generic body once while its semantic dependencies remain valid. | Open |
| B04.C | Propagate transitive requirements through recorded dependencies and binder mappings. | Open |
| B04.D | Settle the physical convention from recorded occurrences without a second semantic traversal. | Open |
| B05.A | Preserve written argument order while binding named arguments and defaults to declared parameters. | Open |
| B05.B | Represent an omitted physical input explicitly. | Open |
| B05.C | Preserve evaluation and lifetime for unused arguments. | Open |
| B05.D | Forward values and their required descriptors according to the callee's binder mapping. | Open |
| B05.E | Allow one source parameter to supply multiple physical inputs. | Open |
| B06.A | Accept equivalent local and inline producers. | Open |
| B06.B | Deliver indexed, field and nested projected values directly. | Open |
| B06.C | Preserve lazy selection through delivery. | Open |
| B06.D | Permit direct assignment to a compatible destination. | Open |
| B06.E | Compose nested calls within applicable resource limits. | Open |
| B06.F | Justify restrictions by source semantics, ownership, stability or resource limits. | Open |
| B07.A | Preserve value semantics for inline records and their managed fields. | Focused pass BP01.4, full qualification pending |
| B07.B | Preserve shared object identity when copying a handle. | Focused pass BP01.4, full qualification pending |
| B07.C | Preserve writable references and safe self-assignment. | Focused pass BP01.4, full qualification pending |
| B07.D | Establish the returned value's lifetime before releasing its source. | Focused pass BP01.4, full qualification pending |
| B07.E | Clean up partially evaluated calls and exceptional exits. | Focused pass BP01.4, full qualification pending |
| B07.F | Preserve the exact borrowed location through its last use. Accept stable borrows and reject invalidation or unresolved safety. | Focused pass BP01.4, full qualification pending |
| B07.G | Preserve replacement semantics through destructor re-entry. | Focused pass BP01.4, full qualification pending |
| B08.A | Preserve element semantics through collection access, local storage and return. | Focused pass · carrier_lifetime.py managed Item vector and saved owner |
| B08.B | Check nested collection capabilities recursively. | Focused pass · carrier_lifetime.py nested vectors |
| B08.C | Support nullable payloads over eligible binders across locals, arguments, returns and forwarding. | Focused pass · nullable_integer.py seven widths and carrier_edits.py |
| B08.D | Support checked results over eligible binders with independent success and error states. | Focused pass · checked_generic.py and carrier_lifetime.py |
| B08.E | Require key capabilities independently from value storage. | Focused pass · controls.py and carrier_inference.py rejected missing HashKey |
| B09.A | Reuse temporary storage across completed sequential operations. | Open |
| B09.B | Provide independent storage for simultaneous snapshots. | Open |
| B09.C | Reuse storage across disjoint lexical scopes after cleanup. | Open |
| B09.D | Charge aligned physical widths jointly, including fixed costs. | Open |
| B09.E | Preserve live storage on normal and exceptional paths. | Open |
| B09.F | v0.2 option D, subject to performance qualification. Keep shared scratch on the stack through 2,048 bytes. Use one heap allocation per invocation when additional backing is required. | Open |
| B10.A | Share authored generic implementations by default. | Open |
| B10.B | Honor an eligible declaration's explicit `#[Specialize]` request. | Open |
| B10.C | Preserve semantic admission and behavior across implementation policies. | Open |
| B10.D | Never silently specialize when shared implementation selection fails. | Open |
| B10.E | Keep optimizer visibility budgeted and independent of semantic admission. Qualify generic performance and investigate extending visibility to ordinary functions and methods in v0.2. | Open |
| B10.F | v0.2 option B. Treat `#[Specialize]` as a contractual requirement. Supply a typed call adapter when a shared caller forwards a symbolic binding to a specialized callee. | Open |
| B11.A | Preserve the published generic contract across source and installed libraries. | Open |
| B11.B | Accept eligible consumer-defined types unknown when the library was built. | Open |
| B11.C | Invalidate calls when semantic requirements change. | Open |
| B11.D | Track physical and propagated requirements independently of signature text. | Open |
| B11.E | Reconcile specialization and optimizer visibility after edits. | Open |
| B11.F | Recover coherently from failed builds. | Open |
| B12.A | Diagnose invalid source operations at the relevant expression or declaration. | Open |
| B12.B | Distinguish unavailable concrete SDK support from invalid source. | Open |
| B12.C | Supply generic implementations for advertised compositions. | Open |
| B12.D | Establish physical implementation availability before emission. | Open |
| B12.E | Treat failures after successful physical qualification as compiler defects. | Open |
| B12.F | Automatically compare checking and building under identical source, target, SDK and policy inputs. | Open |
| B12.G | Generate and execute an implementation completeness audit from advertised capabilities. | Open |

## B00 replay

Run python3 -B compiler/tests/phase_b/{controls,traversal,borrows,boundaries}.py separately with the frozen SDK path and --baseline for borrows. The original slice reproduced four executions, two intended rejections and ten gaps (six borrows, three carrier formations and one adapter). The broader borrow set matched all 21 baseline expectations. The 18 boundary checks included nine executions, eight check/build rejections and one build-only failure for explicit builder movement. Direct symbolic Integer output failed in both policies. Cast controls worked. Successful programs passed opt-18 verification.

The two-to-100 call edit retained both generic publications. A bad body edit followed by repair matched fresh LLVM. Visit counts were 1/3/2 for twice and 1/2/2 for relay (statements, expressions, lookups). Convention attempts still need separate instrumentation. The existing 60-signature snapshot compared byte-for-byte equal.

## BP01.1 · Conditional scalar writes

A concrete bridge had a signature but its shared family owned the prepared body. Projection validation now follows that binding. Scalar assignments and updates consult the current proof's conditional scalar assumptions. F2 and F2Assign each stored 11 in ordinary, shared and explicit modes. The latter uses Element and derives scalar evidence from the actual binding. The family check still conservatively requires every binder to be scalar, including an unused managed binder. Keep B01 open for this case.

The F2 edit fixture matched fresh compilation through unsafe replacement, restoration, deletion and repair in each mode. The strict expression and type scans, stage composition, storage observers, retirement inventory and 60-signature baseline passed. The retirement inventory now recognizes Phase B identifiers and accounts for the B00 publication probe.

## BP01.2 · Direct positional borrows

prepare_inline_slot now checks the provider once for the selected slot. Direct signed machine-word positional elements use the existing scoped-element delivery when the collection grants live access and replacement. The formal and actual types must match. No widened temporary or copy-back is involved. Keyed scalar slots and compact widths still need separate evidence of compatible live addresses.

F5 stored 11 in all three modes. indexed.py observed K11|Kstop12|20 in each mode, including one key evaluation per call and visible mutation after throw. A later alias clear, a second writable collection argument and an incompatible narrow slot all failed check and build. opt-18, both strict scans, stage and storage inventories, retirement and the signature controls passed.

## BP01.3 · Shared-owner lifetime

For a single checked selection, preparation can identify a direct owned receiver. An identity-converted later by-value argument from that same slot stays alive across release. The published body proof admits a scalar field write on the by-value owner. Replacement of its collection still invalidates the selected storage. Branch-dependent, earlier or distinct owner arguments lack this evidence and remain conservative.

F4 A/B/C/F executed 11, 12, 11:3 and 12 in all modes. D reached callee validation and failed, E retained the distinct-owner diagnostic. Owner release printed 11D. A known alias, indirect erase and later erases through either name failed check and build. A→D→A matched fresh LLVM with the caller unchanged. Strict scans, provider requirements, stage, signature and retirement checks passed.

## BP01.4 · Lifetime and recovery

The scalar proof now validates the substituted signature positions it uses. F2Assign with an unrelated Session binder passed in both orders. A reordered relay produced 13. A managed input and transitive invalidation remain negative. shared_projection_edits.php now expects the unused Slot binding to work and keeps the real Slot input negative. This resolves the BP01.1 unused-binder example.

New ownership.py observed old|new and new|new, preserved long-text self-assignment and traced XDCED! across all policies. The existing generic replacement suite and its six failure paths passed. The added field test observed PD2R1S2C9R2R9 and PR2F1R1. Builder moves now use the same physical transfer layout as implicit results. Both builders preserved text through explicit local and return movement. Focused Valgrind checks of builder movement, mutation before throw and field re-entry had zero errors and zero remaining blocks.

The default SDK build and four registered Phase B smoke tests passed. The retained F2 and F4 fixtures, 60-signature check, strict inventories and opt-18 passed. traversal_counts.py instruments a disposable SDK copy. It observed one convention attempt per new demand sequence, including a declined implementation. Idle builds did no body work but still visited 101 edges in each graph pass for 100 calls. Keep that cost visible in BQ06.

## BP02.1 · Concrete word carriers

The active numeric SDK lacked checked int8 and int16. The metadata publisher now derives eligible word slots from active arithmetic definitions and verified target precision. The generated registry supplies the payload and service. Lowering uses the canonical payload for conversion and one error-owner drop for the tagged result. Individual service identities remain observable.

The published SDK passed integer_carriers.py for int8, int16, int32, int64, uint8, uint16 and uint32. Each verified nullable presence, absence, success zero, checked relay, failed take preserving 7, and boundary values. The compatibility uint64 exclusion remains. Ordinary result parameters still require explicit extraction under type_use_modifiers.md, checked for int and int16. The unsigned result qualification passed Debug and Release, including prior destinations on failure. The boundaries, strict scans, SDK publication, 60 signatures and inventories passed.

## BP02.2 · Semantic formation and substitution

Each Integer binder owns canonical nullable and checked applications. Rebinding resolves the same family on the mapped payload, including permuted relay arguments. Shared physical delivery is checked separately in BP02.3. The source rule still prohibits ordinary checked parameters, nullable-of-result, repeated nullable and result-of-result. Successful result-of-nullable remains distinct from error. The installed descriptor interface still rejects wrapped exports, including explicit Integer contracts. Broader export ABI support requires separate qualification.

carrier_binding.php preserved canonical identity across substitution. carrier_constraints.py checked inferred arguments, weak capabilities, nested wrappers and explicit execution. carrier_edits.php matched fresh results on twelve edits including invalidation, deletion and recovery. An installed module removal and repair matched fresh diagnostics but reparsed consumer syntax. That does not establish fine-grained grant invalidation.

The generator now intersects actual PHS output transports for Integer. All seven active members selected the integer writer. integer_output.py verified direct and width-restored arithmetic output through one shared body. Element alone failed. Generated inventory format version 8 covers the word slot table and output guarantee.

Private structural inference moves to BP02.3 alongside the layout witness. Until that witness is validated at each binding, formation requires the explicit Integer guarantee.

## BP02.3 · Binding and delivery

Preparation records each private carrier family once per binder and propagates it with the existing range worklist. Each binding must supply the family and a supported physical layout. Exported owners require an explicit guarantee. This infers no arithmetic, equality, output or key operations. Shared scalar delivery uses the Integer word convention and keeps the presence or error alternative independent. Exact-width locals adapt active values only. Explicit specialization continues to support ordinary managed layouts, while an inferred shared string binding reports the missing layout.

The first two-binder failure arose at whole local initialization. The same prepared extraction now delivers to the indexed binder, including when a relay reverses the order. The narrow nullable control caught a second difference between direct generic bindings and instantiated shared bodies. Both now consume the projected delivery convention. Seven nullable widths, checked relay and take, prior destination on error, narrow signed and unsigned boundaries, selected conversions and lazy inactive arms passed check, build, opt-18 and execution. Private propagation, transitive negative exports, disallowed operations and twelve retained edits passed. Strict inventories and the sixty prior physical signatures agree.

## BP02.4 · Cleanup and retained callers

Both unchanged relay histories matched fresh builds through 7, 8, invalid 200 for int8 and restoration to 7. LLVM verification and Valgrind with all leak kinds treated as errors passed nested vector access (7), pending payload and cancellation (N0NC4294967295CbadFstop7), and managed owner forwarding (FFD7cancel77D7). The held value survived a failed replacement. Missing HashKey remained a source error. SDK export of wrapped generic signatures remains a separate interface limitation. Installed consumer checks remain in BQ.

## BP03.1 · Independent budgets

Separated the inline buffer owner limit from shared scratch accounting in resolution, provider validation, substitution, physical sizing and lowering. A buffer of 255 int elements and its header fit. 256 int, 2049 byte and 86 string owners remained invalid. Before allocation changes, the shared unequal-width fixture ran at 1032 + 1016 bytes and rejected 1032 + 1024 in record provider qualification. The latter is a combined frame restriction on two individually valid owners. Strict scans, inventories and all 60 signatures passed.

## BP03.2 · Backing identity

Lowering now groups staged slots by cleanup-proven backing identity and records a reverse index for the final commit check. Independent descriptors may use different widths. The destination fixture rejected duplicate assignments and simultaneous source and destination aliases and accepted separate backings. Shared reversed (24 + 1032) and exact fit (1032 + 1016) verified on the existing allocator. Source publication was refreshed with scpp_compiler_publication for the direct PHP test. Strict inventories and sixty signatures passed.

## BP03.3 · One invocation backing

Only complete cohorts with independent guarded acquisitions qualify for dynamic sizing. Other copies keep their static or joint reservations, including whole-row construction. Each group charges its widest member after checked alignment. The first reached acquisition obtains the overflow backing. Failed attempts are cached through handlers and finalizers. The common return block releases the backing after owned payload cleanup.

The allocation trace observed zero heap calls at 2048, exactly one allocation and release at 2056 through a loop and finally, and one failed attempt with no release on allocation failure. Reversed inputs used 1056 bytes, the forwarded 2064-byte case and inline_over executed shared, and seven retained width edits verified fourteen units. Staged RuntimeHash::put now accepts the 4120-byte row. Both 136 and 4120 executed shared. Explicit specialization of the outer merge also passed. All six acquisition or copy failures preserved the prior destination through finally. These nine executions passed opt-18 and Valgrind. The inline owner cap is unchanged. Strict gates and sixty signature controls passed.

## BP03.4 · Fixed storage and unwind

The earlier signature gate rejected 86 logical slots before cleanup could group them. The completed physical frame now publishes offsets for a fixed overflow prefix, including unpaired slots. Fixed addresses that must dominate moves obtain their backing at entry. A mixed frame appends dynamic groups to this prefix with a single allocation. Purely dynamic acquisition remains lazy. The stack threshold and inline owner admission remain separate. A pending opaque Element result across a cancelling finally still requires a provider for its guarded return and retains element.pending_result.

Fixed 2064, mixed 3096 and independent 2088 byte programs each passed allocation counts, injected allocation failure, opt-18, Valgrind and finally traces. The 43-local shared case executed. A managed buffer of 85 strings survived repeated calls, loop exit and unwind, with Fstop|Ffirst managed string longer than inline. The direct destination and sixty signature controls and strict scans passed. Adoption remains subject to BQ06.

## BP04.1 · Typed supply

The call binding distinguishes direct definitions from supplied inputs. The requirement stores target identity, transport, arity and ordered binder positions independently of a lowered place. The physical resolver produces the direct or supplied operand. Activation waits for propagation and delivery. The binding test verified reversal, missing substitutions, stable keys and distinct operand roles. Physical resolver tests, shared 4|260, the HashKey denial, signatures and strict scans passed.

## BP04.2 · Propagation and retirement

The existing edge worklist now maps ordered target substitutions into the caller, deduplicates repeated targets and supplies ordinary specialization demands to the existing publication queue. Hidden input keys participate in the convention fingerprint. The binding test verified distinct positions, stable indices and retirement back to the original convention. The physical resolver, prior relay, strict inventories and sixty signatures passed. Source activation follows in BP04.3.

## BP04.3 · Delivery and pre-emission verification

The original 130 probe produced 4|260, one shared calculate and two specialized twice definitions with no additional bridge. A two-layer permutation with repeated demand printed 260|4|2. The same physical resolver supplies the address at a closed call and selects its hidden slot at an open relay. LLVM encodes a compact integer bridge when an Element call needs the ordinary word convention. Managed string transfer, exceptions before publication, a method calling a free specialization, observable argument order, defaults, and exact mutable and readonly aliases passed. The uint16 reference control requires incompatible storage and is rejected before emission. A specialized method as the target still needs a receiver transport. The earlier shared-call edit history, resolver, inventories, dependency scans and sixty signatures passed.

## BP04.4 · Relinking and implementation policy

Changing the marker alone, rejecting a body edit, repairing it, dropping one and both concrete demands, restoring them and returning to shared implementation matched fresh compilation. The retained runner verified the distinct successful LLVM units and the fixture checked actual definitions. Equal-width substitutions and distinct declaration identities used three separately forwarded targets. Policy checks now count compact bridges independently from typed definitions, preserve the uncalled case, and retain the unsupported specialized method target diagnostic. The sixty original controls and strict scans passed.
