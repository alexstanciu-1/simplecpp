# General operations in the PHP compiler

Doc Status: planning

Branch `codex/general-operations` starts at [PR 252](https://github.com/alexstanciu-1/simplecpp/pull/252), commit `db343eb828b8906c74d4204eb63e9c32c3d52e2f`. This extends [physical operations](physical_operations.md). The [evaluation](../expression_evaluation.md), [type-use](../type_use_modifiers.md), [authored library](../authored_libraries.md), [generic](../metaprogramming_contract.md) and [native ABI](../native_abi.md) contracts govern observable behavior.

## Ownership and acceptance

Preparation selects a semantic operation, operand and result conversions, access mode, effects, and destination on existing syntax. Lowering consumes that selection and binds a concrete recipe or a binder's descriptor. Emitters consume physical facts. Keep name resolution, type identity, declaration rules, physical implementations and exact external contracts with their owners. Review each concrete reference individually, including generated logic and helpers. A type spelling used in diagnostics grants no behavior.

Run short focused checks locally on WSL at each gate. Verify the affected end-to-end slice before the next phase. Defer broad matrices, sustained measurements and the default suite until GC15. Do not upload intermediate work to dev002. Record focused observations below. Keep unrelated language expansion, a replacement AST and a new public protocol language out of this migration.

For each applicable operation compare a metadata-generated type, a Simple C++ declaration in application or library source, and a hybrid such as the runtime vector with published bindings and authored methods. Include a shared generic caller and a concrete caller where promised. Validate the declared signatures, associated types, ownership modes, provider identity and physical transport separately. Private runtime storage is never inferred from shape. Remove a grant, change a signature and restore it. Check the first failing stage and incremental recovery against fresh compilation. An absent fast path must retain the general route.

## Phase gates

Paths start at compiler/ unless stated. P is 04_analyze/prepare, L is 05_backend/lowering, E is 05_backend/emit_llvm_2. Each gate includes the dependency check and targeted PHP style checks.

1. **GC01 — Enforcement.** Add tools/check_type_dependencies.php, scanner, policy, focused tests, documentation and CMake checks. Inventory existing dependencies across handwritten code, generator templates and emitted PHP. Reject new unreviewed sites. Separate temporary migration debt from reviewed exceptions.
2. **GC02 — Independent capabilities.** Start in types/definition.php. Separate reading, presence, replacement, insertion, construction, writable projection and iteration. Reuse typed operation entry points. Change P/collection_roles.php, P/prepare.php and L/collections.php together when needed. Test a read-only provider, a read plus replace provider without an addressable slot, mismatched signatures and a hybrid vector.
3. **GC03 — Type owners.** In types/, review resolution.php, conversion.php, runtime.php, availability.php and sdk_roles.json for grants. Separate vector.php, hash.php, fixed_array.php, position_index.php, segment.php and sequence_header.php recipes from access. Compose required presence and owner view in exception.php, struct.php and the conversion consumers. Preserve enum.php, void.php, carrier.php and boxed.php semantics. Check callback.php, generator.php and async.php delivery separately. Keep physical_description.php, physical_storage.php, physical_lifetime.php and record_storage.php as physical evidence. Audit native_abi.php, library.php and library_{generic,inline_record,opaque_record,projection,query,record,regex_fixed_order,regex_offset}.php against actual export contracts. Test optional derived exceptions at call, local and return boundaries, plus controls.
4. **GC04 — Publication.** Check metadata/fundamental.json, publish.php, target and library facts, tools/api_generator/php/{compiler_families,compiler_plans,families,checked_conversions,render_compiler*}.php and related templates. Compare generated and authored grants. Remove one capability and verify unrelated operations survive. Regenerate two focused profiles.
5. **GC05 — Inputs and syntax.** Check 01_prepare_inputs/{modules,manifest,changes,program}.php, provider bindings, tokenizer, 03_parse/{parser,structs,constants}.php, flavors and structures. Apply effective readonly before parsing closed union fields. Compare implied, explicit and mutable controls.
6. **GC06 — Preparation.** In P/prepare.php, literals.php, strings.php, functions.php, methods.php, object_access.php, bound_slots.php, program.php and incremental.php preserve the selected declaration, operation, conversions, lifetime and dependencies. Test decline diagnostics, edits, failed preparation and recovery.
7. **GC07 — Operators and conversions.** Migrate L/expressions.php, numeric.php, strings.php, selection.php, carriers.php, boxed.php, errors.php, effects.php and returns.php. Verify qualified constant effects for words, floats and text, float match through cast, arithmetic and call, and Python identity chains with a single middle evaluation.
8. **GC08 — Destinations.** Extend P/destination.php, collection_io.php, iteration_observation.php and element_provider.php, L/field_places.php, collections.php, hashes.php, sequences.php, fixed_arrays.php, weak_identity.php, foreach.php and stored_value.php. Exercise once-only keys, conditional updates, lifetime, removal during RHS, missing keys and snapshot isolation. Preserve existing invalidation policy.
9. **GC09 — Calls.** Coordinate P/authored_roles.php and callable preparation with L/calls.php, callables.php, methods.php, owners.php, function.php, declarations.php, publication.php, requirements.php and runtime_calls.php. Reuse captured values on lexical-to-owned delivery. Compare inferred, typed, inline and unused callbacks. Verify weak-key map formals select the same storage as locals and fields. Keep Regex-specific authorization.
10. **GC10 — Generic bodies.** Reuse the same operation decisions in P/generics.php, shared_generics.php, record_projection.php and element_contract.php. Bind through L/descriptor.php, physical_binding.php, physical_resolver.php, projection_binding.php, elements.php, scalars.php and storage.php. Compare direct, specialized and shared results, independent equal-width binders and checked restoration. Preserve the current Integer promises.
11. **GC11 — Lifetime and suspension.** Check P/mt_*.php and L/cleanup.php, exact_ownership.php, structured.php, records.php, task_frame.php, generator*.php, parallel.php and handlers.php. Verify failure unwind, reentrant replacement, abandonment, suspension and worker isolation independently.
12. **GC12 — Provider boundaries.** In host/sdk*.php, library.php, regex.php, selector*.php and compilation.php validate exact endpoint contracts. Compare authored source, installed and hybrid profiles. Reject wrong providers, unavailable services, bad signatures and unauthorized private operations.
13. **GC13 — LLVM 2.** In E/renderer.php, numeric.php, text.php, boxed.php, nullable.php, descriptors.php, composition.php, buffers.php, managed.php, ownership.php, mutation.php, keys.php and specialized renderers consume physical recipes. Compare equivalent operations with distinct source origins and verify effects.
14. **GC14 — Remaining consumers.** Audit emit_cpp, cpp_support, reference emit_llvm, native helpers, 06_native and compiler/{dependencies,incremental,incremental_project,program,project,symbols,generation_cleanup,diagnostics}.php. Compare C++ and LLVM 2 effects, clean and incremental output, ABI and provider invalidation.
15. **GC14E — [Expression composition](expression_composition.md).** Expressions should compose at any depth unless statically invalid, with runtime checks where needed. Review 03_parse/parser.php, expression nodes, preparation, lowering and all emitters, including effect-only contexts. Keep assignability separate from value production. Replace implementation-limit negatives in tests/indexed_updates.php with positive prefix and postfix value and for-header cases. Compare nested field, index and call paths, conditional, coalescing and match operands, conversions, operators and callable results against equivalent locals. Check single evaluation, order, short-circuiting, ownership, failure cleanup and RHS invalidation. Exercise valid and statically invalid cases and dynamic failures on C++ and LLVM 2, including concrete and shared bodies where applicable. Record remaining restrictions and verify this gate before qualification.
16. **GC14G — [Shared generic generalization](generic_operations.md).** After verifying GC14E, inventory implicit fallback paths and their reasons in P/{element_contract,shared_generics,generics}.php, generic_call_binding and shared lowering. Share ordinary generic declarations by default. Specialization requires explicit author intent. The proposed declaration attribute is `#[Specialize]` and changes physical implementation only. Keep optimization independent of correctness. Collect operation and physical requirements at declaration preparation, propagate through nested calls and validate actual descriptors or forwarded binder evidence at call preparation. Distinguish missing semantic guarantees from unavailable shared implementations at the responsible expression or call. Use common expression algorithms and retain constraint checking for explicit specialization. Verify actual emitted body sharing, nested calls, descriptor diagnostics, explicit opt-in and migrated fallback fixtures on both backends. Report unresolved restrictions before GC15.
17. **GC15 — Qualification.** Reconcile all files and reverse trace remaining decisions to their authority. Require zero migration entries, zero unclassified sites and reviewed exceptions only. Exercise type substitution, isolated capability removal, equivalent expression producers, generic parity, the seven audit regressions, negative controls and recovery. Only now run the full generated matrices, preparation and lowering measurements, and default regression suite on dev002 at 24 jobs. Report configuration and unverified combinations.

## GC14E acceptance and inventory

“Adding a new expression producer that supplies existing semantic properties should require no changes to general expression consumers.”

Track expression-shape decisions alongside the type inventory. Include origin, AST class, parent, surrounding statement, depth and operand position in parsing, preparation, lowering and emission, including helpers and generated code. For each location record the decision, justification and disposition. Separate syntax and producer dispatch from semantic checks for assignability, constant evaluation, ownership, lifetime and physical safety. Remove historical restrictions and explicitly report any that remain before GC15. Verify equivalent producers in multiple nested consumer contexts, effects-only use, static negatives and runtime checks.

## Verification record

Record outcomes per phase. A recorded baseline is migration work, not permission to retain a dependency.

### GC01

The focused scanner tests and repository check passed under the default Clang publication. The Runtime 2 baseline also passed. A temporary extra generated PHP unit containing a concrete string identity test failed with its file, method, rule and reference. The two profiles initially yielded 7,575 and 6,809 lexical occurrences respectively. Their per-key maxima form 5,390 temporary rows. These include repeated references, declaration and physical implementation candidates, and false positives. No permanent exceptions were granted. See [the checker limits](../../compiler/docs/type_dependencies.md).

### GC02

Separated read and replace from empty construction, native codec traversal from append and stable slot borrowing, and filter input from result construction. Kept the existing typed interfaces and call bindings. A named local adopting List and IndexReplaceable can now update through at and replace without a private slot. Conditional writes, nested projections, captured values and writable traversal retain separate checks.

Local Clang project builds using C++ and staged LLVM 2 both printed KR7 for a source list and KR7 for a vector, with one key evaluation and the original value across RHS replacement. Both filter controls printed 235. The updated physical_collections.py passed on the staged runtime, including failure paths. Focused independent access, roles, qualification, indexed updates and compounds, list initialization, incremental collections, negative source-role checks, style and dependency checks passed. The single-file C++ inspection tool did not link the separate generic algorithm definition, so qualification used project emission.

### GC03

Construction, collection application arguments and callable delivery now have distinct provider contracts. Scalar and record delivery use published kinds, ownership and geometry. Reserved optional text storage additionally verifies the exact registered specialization. The callback signature annotations and this physical lookup have six individually scoped policy entries. The two-profile inventory dropped by 91 temporary rows and 105 occurrences. Remaining signature tables, worker and callback restrictions, carrier replacements and native layout selections stay visible for the publication, preparation, calls, suspension and backend gates.

Nullable derived exceptions now check presence before exposing the required base owner. A nullable derived parameter can use the established retained slot. Run python3 -B compiler/tests/exception_presence.py with a fresh Runtime 2 stage and the C++ runtime archive. Eight cases passed on each backend, including forwarding and clearing the source in a later argument. Changing the separate callee from required to optional, introducing an invalid type and restoring the original produced fresh-equivalent output and diagnostics. The combined check takes about 4.4 seconds locally and is kept on demand.

Focused provider contracts, type roles, callback and owned callable cases, boxed containers, carrier and physical storage tests, enum defaults, vector publication, casts, export visibility, style and both dependency profiles passed. Hybrid vector and filter smoke outputs remained KR7 and 235.

### GC04

The selected word, text, Boolean and floating providers now drive numeric strategies, output and text bindings. Cooperative delivery publishes eight direct and three split results separately from ordinary async support. Box metadata separates scalar interpolation, keyed access, move and storage. Generated bindings resolve canonical scalar identities, including rejection of a same-name lookalike. Weak collection factories validate the declared owner, flag transport and key policy. The generated registry forwards arguments. Hash presence and lookup use separate owner requirements.

The local publication tests withdrew and restored Python indexing, authored append, hybrid reserve, cooperative delivery and box access. Independent operations survived. Invalid signatures, incompatible storage and wrong delivery modes failed. The reference catalog and Runtime 2 default and cooperative profiles passed the dependency checker. Registration entries identify exact declaration, specialization, overload and cooperative frame bindings per method and reference count. These account for most of the inventory decrease. The ledger still has 5,048 rows across the two baseline profiles.

The focused string, conversion, iterator, vector, carrier, hash, weak collection, callback-provider, box and interpolation checks passed. Two provider tests initially used an older metadata snapshot during concurrent generation. Both passed after regeneration. The staged LLVM 2 vector and filter printed KR7 and 235.

### GC05

The module loader now pins the same source digests used for generation and shares the archive's default ABI. The tokenizer needed no semantic change. Parsing uses registered extent syntax, canonical literal roles, bracket cast syntax and the provider's static null spelling. Reserved result words and unsupported historical cast diagnostics remain grammar. Predicate nodes get the Boolean result from the registered keyword provider. Signed word transport uses one qualified scalar check. The remaining AST ledger includes borrow, projection, reset, storage, access and call decisions for the corresponding operation gates.

The class modifier now reaches field type parsing after methods and static members are excluded. Both backends printed 8 for an implied readonly union. Nine edits matched fresh preparation and publication, including both field orders, redundant explicit readonly, mutable rejection and invalid initialization. Local focused provider input, AST access, casts, computed constants, enum and string tables, dynamic static, boxed, parser, carrier and collection checks passed, as did style and both dependency profiles. The staged hybrid vector still printed KR7.

### GC06

Preparation distinguishes normal values, void completion and no continuation. Joining owners requires the stored record handle and its published mode. A narrowed base view alone cannot satisfy that requirement. Branch result support is separate from inferring a local. The selected literal provider now comes from flavor and syntax form in both catalogs. Withdrawing the PHP list default left explicit destinations and keyed literals available. Field access, matching, predicate results, callback checks, nominal readers, reflection and selector traversal now consume more of the recorded scalar, provider and access evidence. The checked buffer transfer requires a bound receiver operation.

Eleven owner revisions matched fresh preparation including diagnostics and recovery. Nineteen focused CTest cases passed, as did reflection flavors, standalone selection and collection checks, style and both dependency profiles. The first capability and reflection runs lacked the local LLVM support archive and standard SDK. Building those two preset targets enabled the reruns. Hybrid and filter smoke cases produced KR7 and 235 on both backends. The readonly union stage still produced 8. The ledger contains 4,821 rows. Cooperative parameter signatures, private collection transports, callback delivery and installed endpoints still require their later gates.

### GC07

Qualified constant reads now evaluate their receivers once across word, float and text operations. Float matches use conditional lowering. Python identity chains retain the middle owner across a field replacement. Operand and carrier choices use scalar kinds and physical layout. A nested result has no projected payload, so sentinel overlap testing must allow an absent projection before the normal specialization diagnostic.

All 15 distinct focused CTests passed after correcting the absent projection, including the native carrier control. Both dependency profiles passed with 129 fewer temporary occurrences. The qualified match and Python chain scripts passed on C++ and LLVM 2 with fresh and retained edits, throwing receivers, lazy arms and invalid edit recovery. The quick match check took 2.26 seconds. The paired run took 3.6 and 4.31 seconds in isolation and remains on demand.

### GC08

A normalized word slot now has a common physical query. Shared field construction and forwarding use the same direct field word rule as reads. Native traversal and updates use the published layout, iteration type, owner mode and selected element conversion. The Regex writer still checks the exact published subject. The weak identity adapter resolves a single value transport across calls and iteration. Iteration observation already guarded the relevant byte layout and generic promises.

All 20 selected destination, owner, snapshot, provider and weak key CTests passed. The hash and iteration review also passed its 12 focused checks. C++ and freshly staged LLVM 2 produced `2:2:9:42:5:890` for nested inline writes and `KR7` for both an authored read/replace provider and the hybrid vector. Potential inline removal and replacement during the RHS still failed preparation, while a value update reselected its saved key. The Runtime 2 collection probe passed hit, miss, skipped fallback, failure, iteration and lifetime checks. Both dependency profiles passed with 164 fewer temporary occurrences.

### GC09

The specified base predates WK01–WK06. At the user's request, integrated the weak-key implementation from `fe51039e7` as `37ac01241` and the allocation plan from `dbc07d08a` as `d392eb015`. Included the necessary inline product query and test helper from WP. The separate WP writable-path work remains on its original branch. The weak identity provider publishes its binding, uses the GC default construction contract and shares storage selection across local, field and borrowed signatures. Checking absence separately from nominal identity closes a nullable shared structure hole in both key and owner admission.

Preparation and lowering now ask for the invocation signature independently of pointer and owning conversions. Lexical delivery copies saved operands without reevaluating initializers. Regex archive authorization is still required. Runtime adapters use scalar and storage descriptions. Exact installed signatures in authored_roles.php remain for GC12 provider review.

Focused runs of 12, 15 and 13 CTests passed with overlapping coverage. Both publication checks passed with 290 fewer temporary occurrences after WK. Fresh C++ and LLVM 2 mapper delivery produced `10|10|10|10|5|11|12|25`. Both weak-map suites passed with unused formals, mutable and const references, field owner replacement, unsupported keys and values, incremental rejection and recovery. The existing borrow path already pinned the old field owner. Shared and weak capture probes passed on both engines. Additional text, word vector and owner sequence capture probes passed on C++ only. Runtime 2 still requires the corresponding closure service. Native snapshot and authored record capture copies were not independently exercised in these profiles.

### GC10

Shared plans carry a typed collection projection. Serialized interfaces and incremental fingerprints retain their original scalar spellings. Generic substitution uses the declared collection application, preserving key and value positions. Buffer operands use the prepared method signature. Symbolic integer arithmetic keeps the exact binder, while slot transport uses physical evidence. Checked text sequence results share one query across signatures, calls, locals and returns.

All 18 focused CTests passed. The paired integer fixture passed concrete and shared modes on C++ and Runtime 2, including both equal-width binder orders, checked failures and RHS counters. Shared collection operations, nullable exception transport, incremental binder edits and the direct projection convention check passed. Five emitted C++ comparisons matched their baseline. A pre-existing debug dump failure for lowered_literal_comparison limited that comparison to emitted C++. Both dependency scans passed with 199 fewer temporary occurrences.

### GC11 — Lifetime and suspension

Worker settings, generator publication, task frames and cleanup now consume scalar, payload, ownership and result facts. Dense segment stride and split nullable enum storage still need their physical grants. The root literal throw keeps its exact construction contract. IR dumps now preserve literal comparison mode and operand order, with a publication test for both orientations.

All 16 focused CTests passed, as did worker edits and segment checks, paired cleanup and owner lifetime, generator abandonment and resumption, exception replacement, and weak-key replacement. The captured-word arithmetic probe still requires an unavailable Runtime 2 generator service, as on the baseline. The two-local variant passed. LeakSanitizer could not run under ptrace. Both dependency profiles passed with 163 fewer temporary occurrences.

### GC12 — Provider boundaries

The private source provider grants owned callable slots independently per family. The selected provider masks same-spelled metadata grants. The effective grants participate in interface invalidation. Callback archive rebinding now checks the selected row identity. SDK text bridges verify exact registrations. Selector projections consume prepared payload and absence facts. The policy groups reviewed endpoint references with exact counts per declaration and rule.

Source C++, installed C++ and Runtime 2 produced the same replacement and count trace. Grant removal and restoration, missing roles, incorrect providers, signature and row mismatch, inspection scalars and selector checks passed. Eleven focused tests passed on the first run. The dependency check identified stale entries during migration and passed after the review, alongside five focused checks. Both dependency profiles passed with 227 fewer temporary occurrences. The five Runtime 2 owned callable paths and the installed stored Regex callback application passed. The installed archive correctly rejected the explicit source profile with a different collection generation.

### GC13 — LLVM 2

Forward retirement now walks the available Element bindings for nested products and erased dense owners. It no longer recognizes a single integer-buffer tuple. The descriptor still requires eligible services, destructor bindings and private rollback operations. Equality consumes the published carrier, widths and floating comparison recipe. Boxed writes derive the target policy bit from copy and null-write behavior. The worker probe signature and MySQLi compact ID transport remain exact.

All 11 focused tests and both dependency profiles passed. Reviewed LLVM 2 dependencies retired 214 temporary occurrences. Nested managed map rows printed `4D4D4D7D7` on both backends using clear. LLVM 2 previously rejected the forward range. The independent clean expression on this row shape is still unavailable and needs review at GC14E. Nullable equality produced `SMENIFWT`. LLVM verification passed on both probes. Shared and concrete integer checks, collection failures, boxed aliasing and mutation traces passed. The MySQLi probe checked IR and rejected five wrong layouts without a live database. Full worker archive integration remains for qualification.

### GC14 — Remaining consumers

C++ local declaration timing now comes from native storage and drop recipes. The full optional-module comparison matched all 164 previous slots. Reference LLVM shares layout facts for vectors, optional collections, boxes and cleanup. The canonical iterator annotation query now belongs to the function declaration and participates in incremental invalidation. Stored callable invocation and reference cycle tracking share the owning-slot contract. The dependency scanner now treats interpolated brace text as data. This exposed additional native adapter references and corrected declaration attribution.

The 16 dependency, namespace and reference checks, nine iterator and suspension checks and final 23-test selection passed, with overlap. Weak-key edits passed. Reference LLVM matched 141 layout comparisons and eight emitted units. Two reference Regex fixtures lacked the callback binding on both revisions. Both dependency profiles passed. The ledger still has 3,255 distinct temporary entries across the compiler. GC14E follows this gate. GC14G and GC15 have not started.

### GC14E and GC14G — Focused gates

See [expression composition](expression_composition.md) for E01–E12 evidence
and [generic operations](generic_operations.md) for G01–G12. The generic
implementation now requires explicit physical specialization. Both shared
and marked source declarations receive symbolic validation. The inventory
distinguishes bridge signatures from separate executable bodies. The old
environment override no longer changes application compilation.

### GC15 — Qualification on dev002

Both dependency checks now run strictly by default. Each inspected 461
PHP units and templates in the C++ publication and 460 in the Runtime 2
publication. Both reported zero migration sites and zero errors. The two
temporary ledgers have been removed. The policies retain 830 type and 880
expression exception groups with exact sites and counts, including syntax,
producer implementations, registration, physical bindings and ABI contracts.
No transition exceptions remain. The PHP style check covered 692 files.
These checks detect the documented patterns. They cannot establish semantic
equivalence for every new composition.

The clean Clang default preset on dev002 used PHP 8.5, 24 build and test
jobs and no historical archive. All 1,160 default tests passed in 126.57 s.
After the reference LLVM cleanup repair all 1,160 passed again in 99.39 s.
This includes retained compilation, capability removal and recovery,
publication and authored, generated and hybrid collection checks.

The [expression matrix](../../compiler/tests/expression_composition/README.md)
passed 396 of 396 cells per backend on C++ and Runtime 2 LLVM 2. Each had
316 execution cases and 80 expected diagnostics. Both also passed 14 depth
cases through depth 64 and five direct throw cases. The separate suspension
controls passed one case on C++ and two on LLVM 2. LLVM 2 units were checked
with opt-18. The maximum tested depth is a probe, not a language limit.

The final audit rerun passed exception presence, qualified constants and
float match, Python identity chains, saved mapper delivery, implied readonly
fields and weak-key values including edits.

Qualification repaired owner snapshots during replacement, conditional
managed map writes, saved boxed keys, returned writable references, throwing
operands and delivery through suspended calls. The installed Regex checks
passed including archive restoration with a 90-second build timeout.
The boxed PHP and JavaScript checks include a key modified by the RHS.
Earlier phase notes describe the restrictions observed at those checkpoints.

#### Shared and explicitly specialized controls

The supplemental unified composition run used the JSON and numeric profiles
and 48 families. These are preparation, lowering and C++ and reference LLVM
emission results. They do not represent 9,036 native executions.

| Mode | Emitted | Expected rejection | Unpublished profile | Blocked in lowering |
| --- | ---: | ---: | ---: | ---: |
| Shared | 4,410 | 32 | 76 | 0 |
| Explicit specialization | 4,386 | 32 | 76 | 24 |

Seven shared rejection checks now require the exact missing record provider
and binder tuple. The specialized and earlier compiler checks retain the
concrete storage diagnostic. Two supplemental specialized suites still fail
their full emission expectations. All 24 failures reproduce on db343eb828
with matching case, stage and reason. All 24 shared controls emit on both
revisions. Keep these cases visible in the matrix.

* `iteration_destinations` has 16 cases across set, observe, forward and swap.
* `nested_walks` has eight cases across free and method calls.

Each family borrows vector slots of bool, uint16, int32 or uint32. A concrete
reference parameter expects i64 storage. The existing diagnostic prevents
access at the wrong width. Use the shared declaration for these operations.
A follow-up should carry the actual reference layout through the private
calling convention, including views, forwarding, swaps and returned aliases.
Copying into a wide temporary and writing back would change observations
through aliases and during exceptions.

The composed generic and unified collection lifetime checks passed on C++
and reference LLVM in specialized, shared, visible and inline modes with
ASan and UBSan. The latter used static libc++, libc++abi and libunwind after
a standalone throw of std::out_of_range reproduced a sanitizer mismatch in
the host shared libraries. No sanitizer check was suppressed. Managed generic
cleanup now declares the private discard helper when used, including when
compact collection storage is disabled.

#### Measurements

The physical_measure.py fixture alternated db343eb828 and the candidate on
dev002 with one warmup and five measured samples. Execution uses seven seeds.
Times are medians in milliseconds. LLVM here is the reference emitter.
The measurement preceded the final reference LLVM cleanup declaration fix.

| Backend and revision | Prepare | Lower | Emit | Peak bytes | Source bytes | Overall build | Execution |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| C++ base | 5.94 | 1.33 | 0.96 | 32,323,432 | 25,002 | 1,286.63 | 48.89 |
| C++ candidate | 7.21 | 1.56 | 1.06 | 33,724,000 | 26,094 | 1,287.40 | 49.19 |
| LLVM base | 6.10 | 1.35 | 0.72 | 32,913,328 | 14,719 | 1,188.18 | 46.94 |
| LLVM candidate | 7.33 | 1.41 | 0.72 | 34,300,472 | 14,719 | 1,183.93 | 46.69 |

All four retained three bodies and six descriptors. Preparation increased
by about 1.2–1.3 ms and peak memory by about 1.4 MB. Overall build and
execution medians differed by less than 1% on this fixture. These samples
do not establish a general performance bound or an LLVM 2 speedup.
