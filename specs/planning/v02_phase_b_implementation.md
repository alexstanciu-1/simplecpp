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
| B01.A | Adding an unused generic parameter to an eligible function preserves concrete behavior. | Pass · differential context · int and string |
| B01.B | Concrete operations remain independent of unrelated generic work in the same body. | Pass · differential context · carry keeps direct addition |
| B01.C | Determine legality locally from concrete facts or declared and derived capabilities, even for an uncalled body. | Pass · differential invalid · uncalled specialized and called shared |
| B02.A | Two operands of the same Integer binder calculate in T for addition. Restore its width before any enclosing conversion. | Pass · integer_output · narrow wrap before display |
| B02.B | Adding T and the canonical int word in either order calculates in int. Apply the declared return or destination conversion afterwards. | Pass · shared_mixed_add and generated left/right operand audit |
| B02.C | Independent Integer binders provide no common addition domain. | Pass · controls · independent binder denial |
| B02.D | Propagate conversion requirements through generic forwarding. | Pass · controls and adapter_forwarding · 4 and 260 |
| B03.A | Use known concrete representations inside generic functions. | Pass · differential context · direct i64 |
| B03.B | Select the implementation per operation and operand, including mixed expressions. | Pass · shared_mixed_add and shared_casts |
| B03.C | Apply the same rule to collection access, result delivery and lifetime. | Pass · shared_carrier_locals and shared_collection_carriers |
| B04.A | Use common semantic preparation for ordinary, shared and mixed bodies. | Pass · differential invalid and integer audit |
| B04.B | Prepare each unchanged generic body once while its semantic dependencies remain valid. | Pass · traversal_counts · unchanged relay |
| B04.C | Propagate transitive requirements through recorded dependencies and binder mappings. | Pass · carrier_inference and adapter_forwarding |
| B04.D | Settle the physical convention from recorded occurrences without a second semantic traversal. | Pass · traversal_counts · sealed generations and declines |
| B05.A | Preserve written argument order while binding named arguments and defaults to declared parameters. | Pass · adapter_arguments · 124 and 121 |
| B05.B | Represent an omitted physical input explicitly. | Pass · shared_input_mapping · omitted positions |
| B05.C | Preserve evaluation and lifetime for unused arguments. | Pass · shared_input_lifetimes and terminal audit |
| B05.D | Forward values and their required descriptors according to the callee's binder mapping. | Pass · adapter_forwarding · permuted and repeated binders |
| B05.E | Allow one source parameter to supply multiple physical inputs. | Pass · shared_input_mapping and shared_parameters |
| B06.A | Accept equivalent local and inline producers. | Pass · differential composition and shared_owner_arguments |
| B06.B | Deliver indexed, field and nested projected values directly. | Pass · shared_selected_delivery and shared_row_delivery |
| B06.C | Preserve lazy selection through delivery. | Pass · differential composition · eager control differs |
| B06.D | Permit direct assignment to a compatible destination. | Pass · shared_update_delivery and indexed |
| B06.E | Compose nested calls within applicable resource limits. | Pass · shared_frame_scaling and shared_comparisons |
| B06.F | Justify restrictions by source semantics, ownership, stability or resource limits. | Qualified · session retains a managed result lifetime restriction, see below |
| B07.A | Preserve value semantics for inline records and their managed fields. | Pass · ownership · inline Row |
| B07.B | Preserve shared object identity when copying a handle. | Pass · ownership · shared Node |
| B07.C | Preserve writable references and safe self-assignment. | Pass · ownership · long string |
| B07.D | Establish the returned value's lifetime before releasing its source. | Pass · ownership · selected Item |
| B07.E | Clean up partially evaluated calls and exceptional exits. | Pass · ownership · later throw |
| B07.F | Preserve the exact borrowed location through its last use. Accept stable borrows and reject invalidation or unresolved safety. | Pass · indexed and owner_safety · clear denied |
| B07.G | Preserve replacement semantics through destructor re-entry. | Pass · replacement and hash staging failures |
| B08.A | Preserve element semantics through collection access, local storage and return. | Focused pass · carrier_lifetime.py managed Item vector and saved owner |
| B08.B | Check nested collection capabilities recursively. | Focused pass · carrier_lifetime.py nested vectors |
| B08.C | Support nullable payloads over eligible binders across locals, arguments, returns and forwarding. | Focused pass · nullable_integer.py seven widths and carrier_edits.py |
| B08.D | Support checked results over eligible binders with independent success and error states. | Focused pass · checked_generic.py and carrier_lifetime.py |
| B08.E | Require key capabilities independently from value storage. | Focused pass · controls.py and carrier_inference.py rejected missing HashKey |
| B09.A | Reuse temporary storage across completed sequential operations. | Pass · shared_frame_scaling · sequential |
| B09.B | Provide independent storage for simultaneous snapshots. | Pass · shared_frame_intervals · overlap |
| B09.C | Reuse storage across disjoint lexical scopes after cleanup. | Pass · shared_frame_intervals · lexical |
| B09.D | Charge aligned physical widths jointly, including fixed costs. | Pass · shared_frame_widths and fixed_frame |
| B09.E | Preserve live storage on normal and exceptional paths. | Pass · frame_lifetime and hash rollback |
| B09.F | v0.2 option D, subject to performance qualification. Keep shared scratch on the stack through 2,048 bytes. Use one heap allocation per invocation when additional backing is required. | Pass · frame_backing and BQ06 · threshold |
| B10.A | Share authored generic implementations by default. | Pass · policy and shared_signatures |
| B10.B | Honor an eligible declaration's explicit `#[Specialize]` request. | Pass · policy and adapter_element |
| B10.C | Preserve semantic admission and behavior across implementation policies. | Pass · shared_comparisons · eligible bindings |
| B10.D | Never silently specialize when shared implementation selection fails. | Pass · policy · rejected implementations |
| B10.E | Keep optimizer visibility budgeted and independent of semantic admission. Qualify generic performance and investigate extending visibility to ordinary functions and methods in v0.2. | Pass · BQ06 · visibility comparison |
| B10.F | v0.2 option B. Treat `#[Specialize]` as a contractual requirement. Supply a typed call adapter when a shared caller forwards a symbolic binding to a specialized callee. | Qualified · forwarded adapters, see BP04.3 limits |
| B11.A | Preserve the published generic contract across source and installed libraries. | Pass · installed_copy · relocated archive |
| B11.B | Accept eligible consumer-defined types unknown when the library was built. | Pass · installed_copy · six consumer shapes |
| B11.C | Invalidate calls when semantic requirements change. | Pass · installed_ranges and grant_edits |
| B11.D | Track physical and propagated requirements independently of signature text. | Pass · shared_call_edits and carrier_edits |
| B11.E | Reconcile specialization and optimizer visibility after edits. | Pass · adapter edits and policy |
| B11.F | Recover coherently from failed builds. | Pass · collection_identity and installed_ranges |
| B12.A | Diagnose invalid source operations at the relevant expression or declaration. | Pass · differential invalid · exact operation location |
| B12.B | Distinguish unavailable concrete SDK support from invalid source. | Pass · audit · optional provider and missing module |
| B12.C | Supply generic implementations for advertised compositions. | Qualified · active generated families only, see scope |
| B12.D | Establish physical implementation availability before emission. | Qualified · physical bindings, see validation scope |
| B12.E | Treat failures after successful physical qualification as compiler defects. | Qualified · typed widening repaired, see limitations |
| B12.F | Automatically compare checking and building under identical source, target, SDK and policy inputs. | Pass · audit · identical target and profile |
| B12.G | Generate and execute an implementation completeness audit from advertised capabilities. | Pass · audit · generated operations with independent required sets |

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

## BQ01–05 · Differential evidence

Fixture names in the ledger refer to compiler/tests/phase_b and compiler/tests/generic_operations. The generated examples compare eligible shapes. A negative source case does not count as a working provider. The eligibility tests use concrete declarations, shared definitions and explicit specialization. The mutation controls compare stored state and aliases independently of return values.

- **BQ01–02.** The same update compiles to direct i64 addition with no descriptor for the unused binder. The independent copy adds one. Named and inline calls both traced `M2KK2D2|M3KK3D3`. Evaluating both arms eagerly changed creation and retirement. An uncalled specialized body still rejected addition on Element alone at the operator.
- **BQ03.** traversal_counts.py tracks preparation, sealing, binding and graph visits independently. See BP01.4 for the retained graph cost. The proof covers the instrumented workloads.
- **BQ04.** The installed registry supplies active widths and operation roles. audit.py checks those against independent operation names, required bindings and results. The concrete numeric intersection includes strict identity. The symbolic source contract requires the same binder, so four mixed identity cases are intentional denials. A genuine check/build mismatch was `function f<T>(T $x):void where T:Integer {$w int=$x;echo $w;}`. Lowering now honors the prepared widening for a word delivered through an Integer descriptor. integer_output.py verifies signed values and unsigned maxima for all seven providers.
- **BQ05.** An application RuntimeVector shadowed the private SDK alias in the shared method index. Colliding owners now use their source symbol identity. collection_identity.py observed 0, 77, a missing method, 77 and 0, with canonical vector value 31 throughout. Reusing an unchanged declaration after withdrawing a grant also preserved stale permissions. Reuse now compares the provider family, access grants and projection facts. Both element access and writable iteration recover on the unchanged caller.
- **Installed consumers.** installed_copy.py published once per route, relocated the archive and removed provider source. Struct, class, nested record, vector, hash and container consumers passed direct and forwarded delivery against the original archive hashes and subsequent source controls. A stale interface and an ineligible unique owner were rejected. installed_ranges.py changed the published range 7 → 200 → 7 with fresh parity and removed the final demand. Focused nested ownership passed local Valgrind. The dev002 account lacked Valgrind on PATH.

### Scope of the storage proof

session.py exercises a shared session, name index and string-bearing rows. Both forms of `$s->rows[$i]->revision += change(2)` yield 5 with the original row still 2. A producer which clears the aliased collection is unsafe. The inline `first<Row>($s->rows)->revision` on that same RHS still lacks a proof. The current direct-call summary covers scalar effects and cannot prove retirement of a managed generic result or a const collection reference. Saving the projected integer before selection yields 4 and preserves the original 2. The direct computation also works in a detached integer accumulator. This is a conservative proof boundary, separate from backing retention across structural mutation.

Two old negative fixtures assumed scoped vector elements were always unstable. expression_use.php and composed_selection_edits.php now admit an exact word slot. Keyed access without a scoped provider stays negative. indexed.py executed both arms and printed K23 with only one reached key. mixed_providers.php now requires staging and the correct delivery companion together. A replacement through that acquisition callback remains invalid.

### Pre-encoding call verification

The original validator accepted a changed result route, input address mode or source index when descriptor counts still matched. Signature construction now keeps the selected source order and passing modes, resolved provider identity, result ownership, adapter width and substituted target key. Destination adaptation updates the binding only on the adapted copy. Call construction checks actual operand lists and hidden destinations. structured_unit validates the committed facts and provider roles before collecting dependencies. No new source traversal is involved.

physical_calls.php accepts the valid plan and rejects 23 one-fact corruptions, including reversed same-width adapters and changed descriptor roles. destination_identity.php checks rejection at instruction construction and independently injects the malformed operands after lowering to exercise the encoder guard. The original sixty signature controls are unchanged. This verification covers the compiler's structured call operations. An LLVM pointer type by itself cannot establish source aliasing or ownership.

### Escaping closures

A returned closure capturing both T and a vector of T originally passed checking and failed in owned_closure with an unavailable closures service. The new path uses the prepared collection arguments and owner projections for an independent snapshot. The environment owns its copied payload. Only immutable operation tables are retained. The closure worker loads them from its environment parameter before sizing descriptor-dependent scratch. This ordering matters for a managed element read.

closure_lifetime.py copies the callable, passes it through a relay, saves it on a holder and calls it after the creator exits. The Integer and shared-object vector controls printed F1010 and F66D1. Independent scalar, owner and rethrow probes printed F55, F33D1 and F3CstopD1. A borrowed vector could not escape. The two-string construction exercised nine separate allocation failures with the rollback harness. Focused Valgrind runs included shared vector and managed-vector captures and the partial construction control. This scope covers owned, zero-argument word observers. It does not grant arbitrary captures or escaping references.

### Reproducing qualification

The reference is ef8009f98. The final candidate is the commit containing this qualification record, based on 1f1acfd83. The dev002 evidence directory is phase-b.mr0XSd84 under the qualification account. The installed registry digest was 7362ff49a5c4bb8830c025b3246270e758c51265640938c22d2abfe8311a7f1e. PHP 8.5.12 ran with Xdebug off on Linux x86-64. The supported targets were scpp_runtime2_sdk and scpp_compiler_publication using the default preset with the installed standard library. The generator audit used a separate SDK copy with the JSON pull reader published. The input seed was fixed-5-2, with Debug unless the fixture requests Release.

```sh
php compiler/tests/phase_b/physical_calls.php
python3 -B compiler/tests/phase_b/audit.py "$audit_sdk" "$new_results" --full
python3 -B compiler/tests/phase_b/visibility_profile.py --sdk "$sdk" --out "$new_profiles" --samples 3
```

The audit writes each source, module, check and build transcript, verified output and definition evidence under the new results directory. A missing required operation, unrecognized new operation, profile mismatch, unexpected diagnostic, wrong implementation mode or failed execution fails the audit. The operation matrix covers the named Phase B promises. Additional SDK families still require independent witnesses when their contracts change.

## BQ06 · Cost and recommendation

Three independent Release projects per row, each with seven timed executions after warm-up, on dev002. The table gives medians across the three projects and the range of their process medians, including startup. Scalar probes perform approximately one million updates. The many profile uses 100 callers. Frame probes use 50,002 invocations. Cold build and comment-only caller edits include the CLI. Peak is the cold process RSS. Text and executable sizes are bytes. A separately instrumented binary counts only frame allocations and verifies matching frees. The last column reports a remaining named helper call in optimized main. These are shared-host observations, with some isolated test reruns overlapping measurement.

| Profile | Run ms | Cold ms | Edit ms | Peak KiB | Text | File | Run range ms | Frame allocs | Call |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---|
| twice-visible | 0.805 | 556.547 | 368.722 | 87040 | 1605 | 16040 | 0.792–0.879 | – | no |
| twice-hidden | 4.215 | 584.769 | 377.733 | 87040 | 11218 | 20800 | 4.080–5.032 | – | yes |
| twice-explicit | 2.452 | 573.625 | 378.02 | 88576 | 10792 | 20656 | 2.313–2.849 | – | yes |
| twice-concrete | 2.2 | 573.501 | 369.723 | 87040 | 10792 | 20544 | 2.200–3.573 | – | yes |
| many-visible | 0.539 | 790.62 | 429.953 | 90368 | 3082 | 19736 | 0.519–0.557 | – | no |
| many-hidden | 6.024 | 798.993 | 431.118 | 90368 | 23943 | 40872 | 5.801–7.284 | – | yes |
| many-explicit | 1.799 | 775.765 | 427.584 | 90368 | 19831 | 36632 | 1.763–2.176 | – | yes |
| many-concrete | 1.724 | 756.967 | 421.742 | 90368 | 19831 | 36520 | 1.704–1.860 | – | yes |
| 2048-visible | 5.081 | 632.425 | 372.723 | 87552 | 15627 | 25504 | 4.924–5.581 | 0 | yes |
| 2048-hidden | 5.383 | 619.433 | 384.586 | 87552 | 15627 | 25504 | 5.353–7.112 | 0 | yes |
| 2048-explicit | 4.979 | 611.392 | 375.478 | 87296 | 13889 | 25048 | 4.792–5.549 | 0 | yes |
| 2048-concrete | 5.349 | 601.294 | 380.851 | 87040 | 13889 | 24824 | 5.029–5.542 | 0 | yes |
| 2056-visible | 6.647 | 618.075 | 369.545 | 87552 | 15627 | 25504 | 6.198–7.224 | 50002 | yes |
| 2056-hidden | 6.412 | 627.409 | 369.759 | 87552 | 15627 | 25504 | 6.388–6.413 | 50002 | yes |
| 2056-explicit | 5.046 | 612.294 | 386.598 | 87552 | 13873 | 25048 | 5.016–6.239 | 0 | yes |
| 2056-concrete | 5.119 | 612.303 | 382.392 | 87296 | 13873 | 24824 | 4.451–6.256 | 0 | yes |
| twice-local | 0.751 | 549.299 | 363.176 | 87040 | 1526 | 16072 | 0.669–0.825 | – | no |
| twice-method | 2.194 | 561.884 | 368.9 | 87040 | 10824 | 20568 | 2.004–2.833 | – | yes |
| twice-method_local | 0.756 | 543.679 | 375.446 | 87040 | 1528 | 16104 | 0.686–0.757 | – | no |

Retain the 2,048-byte inclusive threshold. The dynamic case pays for sizing and for overflow when needed. The visible 2,056-byte workload took 1.566 ms more than the exact fit over 50,002 calls. The eight extra payload bytes also change copy work. A static fit does not need runtime sizing of a descriptor cohort. The threshold concerns shared scratch only and gives no bound on total native stack use.

Keep budgeted generic visibility. The optimized visible scalar body removed the helper call in both the one-caller and many-caller cases. A colocated ordinary function and method each removed a call and had lower median process time than their separate-unit counterparts. These are proxies. Defer extending cross-unit visibility to ordinary functions and methods until a dedicated change can verify size budgets, dependency tracking and invalidation on helper edits. No source rule relies on visibility.

The five preparation medians were 0.655, 0.692, 0.661, 0.661 and 0.667 ms. The median of medians rose from 0.656 to 0.661 ms and peak bytes rose from 21,831,832 to 22,139,024. The baseline and final simple visibility_cost.py profiles produced identical executable sizes per mode. The measurements do not establish an application-wide speedup.

## Qualification decision

- The final compiler passed 176 SDK defaults, 33 additional compiler checks and 107 on-demand Phase B, shared and storage tests on dev002. All 25 isolation reruns passed. Seven existing policy and projection tests remained above three seconds in isolation. No existing tests were moved out of the default set. Scripts and logs are under final/, q3tests.log, q3extra.log, q3demand.log and q3isolated.log.
- The generated audit completed 87 successful executions with 438 verified LLVM units and eight expected denials. No registry gaps or untested cases remained within that inventory. See q3results/report.json, q3results/inventory.json and profiles3.jsonl on dev002. The original sixty signature comparisons and the two strict dependency scans passed. The staged SDK and PHP publication were rebuilt locally and the five focused ABI, descriptor, environment, call and destination checks passed.
- The repository-wide build could not build the retired C++ emitter and the previous SDK target. One still calls lowered_exit with the old constructor and the other requested unavailable libc++ headers. An unfiltered `ctest --preset default -j24` after building the supported targets recorded 297 passes, 977 failures and 28 tests that could not run. 824 failure transcripts mentioned emit_cpp. No test named with llvm2 or phase_b failed in that run. The two physical fixtures still using the old element table or combined C++ and LLVM harness were subsequently migrated to the current table and staged LLVM-only SDK. Both passed separately on dev002 and locally. The unfiltered run was not repeated after those fixture edits. This is not a green repository-wide qualification.
- All 62 criteria have dispositions above. The managed inline projection proof, unsupported adapter targets, carrier publication boundaries and unguarded provider limits are retained restrictions. Phase B evidence should be reviewed against those boundaries before declaring broader compiler readiness.
