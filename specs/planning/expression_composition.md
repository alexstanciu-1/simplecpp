# GC14E — General expression composition

Doc Status: planning

Part of [general operations](general_operations.md), after GC14 and before GC14G and GC15. Start from `886faece0`. Verify each step before beginning the next. Until GC15 use focused local checks on WSL only. Record evidence and limitations separately from the language contracts.

**Adding a new expression producer that supplies existing semantic properties should require no changes to general expression consumers.**

Expressions compose at any depth unless statically invalid, with runtime checks where needed. A consumer requests a value, effects, condition, destination, read-modify-write access or a compatible reference. Distinguish the caller's demand from the producer's capabilities. Keep prepared facts on existing syntax, without cloning paths or allocating descriptions for every node.

## Semantics to establish

* All well-formed expressions can be discarded. Preserve failures, effects, construction, retirement and short circuiting. A known result alone never permits eliding evaluation. A void path is valid for discard. A non-returning branch supplies no value or destination.
* Ordinary, compound and conditional assignments plus prefix updates may continue through the selected destination. A value consumer gets the committed snapshot. Postfix updates supply the previous value only. A writable result need not expose an address. Never copy a unique owner implicitly.
* For ternary, match and coalescing, validate each normally completing alternative against the requested operation. Preserve each alternative's own conversions, storage and ownership. Only value delivery needs a common result type. Reference consumers require compatible reference guarantees. Observe the left of coalescing once. A missing key selects the fallback without insertion. Conditional assignment initializes the original destination on miss.
* Preserve evaluated receivers, branches and keys. Read the old value before an update RHS. Revalidate existing-element writes without reinserting removed keys. Preserve stronger inline and unique lifetime proofs. Retain shared receivers when needed. Publish before retirement, preserve reentrant writes and distinguish the committed snapshot from later reads. A failing outer operation leaves earlier commits intact.
* Merge compatible places directly, preserve saved operands for method-backed replacement and share equivalent work. Do not duplicate unrelated alternatives, require a runtime polymorphic destination object or impose an arbitrary nesting cap.

## Implementation and gates

Paths start at compiler/. S means 03_parse/structures, P means 04_analyze/prepare and L means 05_backend/lowering. Review files before changing them. Changes depend on the inventory and the operation being implemented.

| Step | Files and implementation | Focused gate |
|---|---|---|
| E01 | tools/{expression_dependency_scan,check_expression_dependencies}.php, expression_dependency_policy.json, expression_dependency_debt.tsv, docs/expression_dependencies.md, tests/expression_dependencies.php, AGENTS.md and root CMakeLists.txt. Inventory compiler/, generator inputs, generated profiles, helpers, native code and negative fixtures. | Account for files and methods. Check scanner positives, exclusions, stale allowances and new dependencies. Record each decision, justification, disposition and unresolved restrictions. |
| E02 | specs/{expression_evaluation,array_semantics,compiler_frontends,native_reference_safety,type_use_modifiers}.md, S/{abstract,expressions,common,collections,object_access,functions,match}.php and types/definition.php. Establish independent value, destination, reference and effect facts. | Reset and reprepare. Distinguish known from elidable, writable from addressable, void from non-returning. |
| E03 | 02_tokenize/{tokens,structures}.php, 03_parse/{parser,cursor,collect/collect,flavors/php,flavors/cpp,flavors/js,flavors/python}.php and S/{loops,functions,expressions,collections}.php. Generalize discard, assignment, update and postfix parsing within each grammar. | Parse prefix and postfix in initializers, arguments and for headers. Check precedence, declarations, parents, ranges and malformed input. Keep unsupported execution behind preparation diagnostics during migration. |
| E04 | P/{prepare,functions,object_access,readonly,bound_slots,byte_view,transfer,incremental}.php and types/{conversion,resolution}.php. Propagate use explicitly rather than infer it from parent syntax. | Compare equivalent producers, discarded void branches and throws. Reject illegal reads, writes, conversions and references. |
| E05 | P/{prepare,collection_roles,element_provider,object_access,readonly}.php and L/{destinations,expressions,field_places,collections,sequences,hashes,fixed_arrays,object_access,storage,physical_resolver}.php. Centralize binding independently of P/destination.php's optimization. | Compare locals, references, fields, nested indices, shared and unique owners, authored read/replace without address, metadata and hybrid providers. |
| E06 | S/{expressions,common,collections}.php, P/prepare.php, L/{control,collections,expressions,numeric,strings,carriers,owners,records,destinations}.php. Deliver discard, value, destination or both from one evaluation. | Check chained assignments, prefix continuation, postfix snapshots, conversion order, noncopyable values, earlier commits and key counts. |
| E07 | S/{expressions,match}.php, P/prepare.php and L/{selection,destinations,control_ir,collections,carriers,optional_records,owners}.php. Reuse write_conditional, write_match and short_selection for branch-specific delivery. | Check mixed widths, owners and storage, throwing arms, absence versus insertion, branch-local cleanup and code growth. |
| E08 | L/{expressions,function,control,structured,selection,effects,returns,calls,record_values,native_values,boxed,scalar_ir}.php. Share value, destination, discard and condition lowering. | Compare expression statements, arguments, initializers, loop clauses, returns and lazy operands. Preserve bounds failures, destructors and qualified constant receiver effects. |
| E09 | P/{prepare,readonly,byte_view,transfer,mt_safety}.php and L/{destinations,cleanup,exact_ownership,handlers,errors,task_frame,generators,generator_control}.php. Bind lifetimes and revalidation across effects and suspension. | Test replacement, relocation, removal, changed key or condition, throws, conversion failure, unique interference, reentrant writes, abandonment and cleanup order. |
| E10 | types/{definition,conversion,callback,carrier}.php, P/{generics,shared_generics,element_contract,record_projection,collection_roles}.php and L/{calls,callables,methods,runtime_calls,numeric,strings,boxed,carriers,elements,element_collections,projection_binding,descriptor,physical_binding,physical_resolver}.php. Use the same requirements for symbolic and concrete operands. | Compare operators, casts, callable results, Integer restoration, Element transfer, independent binder identities and actual descriptor use. |
| E11 | 05_backend/emit_cpp/{function,conditions,folding,generics,generators,hashes,sequences,boxed,errors,unit}.php and emit_llvm_2/{renderer,numeric,text,nullable,ownership,mutation,managed,composition,descriptors,buffers,keys,boxed,boxed_tables,generators,returns,root_error}.php. Review reference LLVM, cpp_support, 06_native, host/{compilation,syntax}.php and compiler/{dependencies,incremental,incremental_project,generation_cleanup,symbols,diagnostics}.php. | Compare C++ and Runtime 2 output, failure and ownership traces. Verify LLVM with opt-18, preserved reference behavior and fresh versus incremental recovery. |
| E12 | tests/expression_composition/ paired runner, generated cases and edit checks. Migrate tests/{indexed_updates,updates,assignments,coalesce_assignment,match_conditions}.php and related native, nested path, physical collection, integer and qualifier tests. | Verify representative intersections locally. Require reviewed inventory, no new type debt and explicit outstanding restrictions. Reserve exhaustive execution and measurements for GC15. |

## Qualification matrix

Cross 22 producers (literal, local, parameter, field, index, function, reference return, callable, operator, conversion, conditional, match, coalesce, assignment, compound, conditional assignment, prefix, postfix, construction, generic result, throw and await) with 18 consumers (discard, initialization, assignment RHS, return, value argument, readonly and mutable reference, operator, cast, condition, field and index receivers, key, callable target, assignment, compound, update and loop clause). Classify applicability and negative results from the contract independently of compiler output. Include nesting depths 1, 2, 4, 8, 16, 32 and 64 as probes. Compare evaluation counts, diagnostics and failure order. Investigate the nested managed map clean limitation separately from clear and account for the reset capability.

## Evidence

### E01 inventory

See [inputs, types and infrastructure](expression_review/boundaries.md), [parser and preparation](expression_review/front.md), [lowering](expression_review/lowering.md), [emission and publication](expression_review/back.md) and [fixture migration](expression_review/negative.md). These baseline locations precede the implementation changes. Use the [scanner](../../compiler/docs/expression_dependencies.md) for current lines.

Both scanner controls and repository checks passed locally. The default profile reported 7,976 expression candidates across 457 PHP units and templates. The staged Runtime 2 profile reported 7,901 across 456. Their combined envelope has 6,087 distinct temporary rows. No permanent permissions were granted. An isolated fixture passed with its exact allowance and failed under strict mode, a new generated parent lookup and retirement of the original dispatch. Both concrete dependency profiles retained their previous counts.

A callback invoked directly in a condition produced an undeclared fn_callback in C++ while a local worked. Both LLVM 2 forms produced Y7. E11 owns the corresponding emitter check. Ordinary indexed update expressions currently enter a lowering path that assumes conditional assignment. Guard this transition until E06. The census records candidates, including legitimate syntax. E12 must account for the dispositions and remaining restrictions before qualification.

### E02 prepared facts

Expression use and storage access are distinct. Normal completion comes from the existing return contract, with a separate throw path. Local reads, prefix and postfix results, property writes and condition assignments now publish preliminary access evidence. A checked payload projection or guarded view drops the original slot grant. Borrowing still requires the separate lifetime, origin and type proofs. Literal producers own the proof used by existing effect checks. Field and provider permissions and consumer propagation remain for E04–E06.

All 25 expression reset overrides delegate to their parent. A focused key-hash reset reproduced stale access and a second-settlement failure. The owned operand now resets as well. The 11 focused tests and native reference binding passed locally, including repeat preparation, constant facts, update snapshots and assignment cases. Both dependency profiles passed. Four literal dispatch rows retired. No new syntax is enabled by this step.

### E03 expression syntax

The ordinary value parser recognizes prefix and postfix paths and right-associative writes. Existing update, property write, assignment and discard nodes carry the syntax. Loop clauses preserve initialization-only declarations. Direct indexed prefix and postfix actions use the existing statement route. The inspection path now handles ordinary indexed steps without assuming a conditional initializer.

The focused 20-test selection passed, plus a separate 13-test selection with overlap including indexed native execution, Python and nullsafe controls. The parser fixture checks parents, ranges, precedence, malformed input, all four discard grammars and three update grammars. C++ and freshly staged LLVM 2 matched on two local programs including indexed loop actions, both conditional assignment branches, argument ordering, short circuit and update snapshots. The indexed fixture executes four initialized one-iteration loops in each of nine flavor and collection combinations. Both dependency profiles passed. Nine temporary preparation guard occurrences remain visible to strict mode. General indexed result delivery, assignment continuations and arbitrary discard execution remain pending.

### E04 preparation by use

Preparation now carries expression_use through calls, conditions, reference arguments and selected arms. Discarded ternary and match branches can differ in type or produce no value. Their conditions and unreachable operands still undergo checking. A terminating arm contributes no storage state to its continuing sibling. A selection with no returning arm has no continuation. Ordinary void return checking stays separate from discard.

All 15 focused checks passed locally including same-file reset, invalid operands, discarded void/value combinations, throw alternatives, ordinary reference binding, loop conditions and nullsafe paths. The two dependency inventories reconciled across default and staged profiles. The four E06 transition guards remain. This is a preparation gate. Mixed destination and truth projections, reference-return forwarding, all-throw value returns and never calls inside selections need later delivery work. General discard and non-final loop tests can still reach unsupported lowering until E08.

### E05 destination binding

A writable field now publishes replacement permission after owner and lifetime checks. A live indexed projection requires scoped element access, separate from read and replacement. Managed siblings no longer block a scalar field store. The receiver is retained when needed. A literal or lexical read can preserve a selected inline slot, while an effectful call remains unproven even when it returns a reference. Reference calls forward the original slot across nested calls.

All 20 focused CTests passed locally. C++ and freshly staged LLVM 2 agreed on managed field writes and copy isolation (`0:2:3:new:0:old`), nested reference calls (`SSS77`) and bounds failure after one index evaluation. Incremental edits and recovery passed. PHP, C++ and JS preparation repeated successfully with cleared access facts. This does not grant an escaping reference to a collection element or relax inline RHS invalidation.

### E06 mutation results

Existing assignment, property and update nodes expose the prepared operation through `prepared_mutation`. A continuation selects its original destination once. Each step commits separately and a later failure leaves prior commits intact. Numeric operations use the existing conversion and update workers. Managed assignments preserve an independent incoming value, including a retained shared owner before retirement. A discarded unique replacement does not require a copy. Captured byte updates now keep their changed local beyond the output operand's lexical scope.

The focused C++ and freshly staged LLVM 2 fixtures cover assignments and updates, both optional branches, failed RHS after an inner commit, single receiver and key evaluation, shared identity, isolated text, record, vector and hash snapshots, and incremental rejection and recovery. Additional paired probes covered nullable text, discarded unique chains, provider and native indexed text, fixed byte assignment, narrow indexed integers and hash replacement during fallback. LLVM 2 reported `hash_missing_key` when a continued compound RHS removed the key.

Indexed result restrictions still include borrowed or nullable receivers, text continuations, fixed-array continuations and storage without a supported snapshot path. Keep these visible in the E09 and E12 reviews. The ordinary property-update path still requires numeric storage. Branch-selected destinations are E07.

### E07 branch-selected destinations

Preparation checks every normally completing arm and records the operation and required result conversion by leaf identity. Exact lexical slots can join through the existing reference representation before the RHS. Other alternatives keep storage, lifetime and checked replacement in their own branch. The ownership optimization treats an exported address as a representation boundary. C++ preserves const on readonly joins.

All 22 focused local CTests and six freshly staged LLVM 2 selection cases passed. Both dependency profiles passed. Depth 4 and 16 probes bound preparation visits and generated C++ growth for conditional references and continued writes. Additional C++ and LLVM 2 probes agreed on nested short selectors, mixed-width snapshots, nullable payloads and shared receiver replacement. A missing key selected the fallback without insertion. An existing key removed by the RHS produced `hash_missing_key` on both backends. Selected text continuations now reuse the saved key.

References require compatible whole slots and at least one normally returning arm. Mixed integer results require a supplied type covering the values. The general non-returning expression path remains an E08 review item. No exhaustive matrix was run.

### E08 effects, truth and completion

Discarded expressions and non-final loop tests run the same effects path. Evaluate reached calls, checks and construction, preserve short circuits and clean up temporary owners. A discarded or condition-only selection needs no common payload representation. Coalescing tests presence before truth, so a present zero skips the fallback. Returning a void selection checks every continuing arm. Terminating returns and arms supply no value.

All 29 focused CTests, five freshly staged LLVM 2 cases and both dependency profiles passed locally. The paired cases cover effects, mixed conditions, owner lifetime, bounds and division. Additional probes checked reset, void returns, bare collection literals, nullable strings and owners, direct stores in loop headers and checked record reads. A focused Python comparison-chain failure exposed missing keyword operators in shared infix parsing. Restoring keyword dispatch fixed it.

Native record storage can check a slot without copying. An authored by-value accessor still runs and retires its result. The indexed record destructor probe therefore observed different temporary counts across providers. Preserve this distinction in the E09 lifetime review. Generator and mixed probes used C++ only because the staged Runtime 2 profile lacks those services. Direct non-returning operands in eager arithmetic, initialization and argument binding still need consumer review in E10.

### E09 invalidation and lifetime

An active unique borrow now surrounds the keys and RHS that could invalidate it. Shared selection retains the original owner. Preparation uses the change in suspension count instead of recursively enumerating RHS syntax. Continued writes keep the saved receiver and key and reacquire storage after effects. Each short selector tests the result at its own commit boundary. A discarded managed write must leave the published value in place. Native adapters preserve the evaluated key argument even if the native recipe folds a constant.

The 31-case selection, ten additional focused CTests, nine freshly staged LLVM 2 cases and both dependency profiles passed locally. The tests cover destructor reentry, hash removal, reinsertion, relocation, changed keys and branches, nested numeric and managed writes, nullable receivers, fixed bytes, post-commit conversion failure, unique interference and edit recovery. Additional checks covered generator abandonment, throwing arguments and suspension. They do not independently qualify Runtime 2 coroutine timing.

A nullable collection field remains unavailable where the native metadata rejects the declaration. Direct indexed text continuation now works. Conditional text insertion, unsupported physical element snapshots and unproven inline or unique lifetimes remain restricted. Authored by-value reads retain their own result cleanup. Native checked slot reads do not force a temporary record. The seven type-dependency occurrences in the extracted index helpers moved with the implementation and remain in the temporary ledger.

### E10 checkpoint before generic work

One concrete callback case passed on C++ and the local E09 LLVM 2 stage with trace `RA6:B1|A6`. The argument replaces the callable field. The first call uses the original target and the next call uses its replacement. Both skipped calls remain silent. This is a partial checkpoint. Pause for discussion before continuing generic work. E10, E11, E12, GC14G and GC15 remain open.

### E10 callback and symbolic baseline after resumption

The C++ short-circuit shortcut printed an undeclared fn_callback when it
mistook an indirect callback for a named function. Only direct calls may
use that shortcut. The paired composed_callback fixture now compares
a saved callback result with direct uses in a condition, addition and cast.
C++ and a fresh local Runtime 2 stage returned 8 with RA6:B1|A6. All four
generated LLVM files passed opt-18 verification and the build used zero C++
objects. Nine focused CTests covering callback selection, arguments,
arithmetic failure, post-write predicates and physical composition passed.

The physical_integer reference and shared modes agreed on C++ and LLVM 2
including four failing cases. Symbolic, descriptor and lifetime checks
passed. A managed string survived forwarding with reversed int and string
binders on both backends. Inspecting the actual routes still showed concrete
instances for returned Element assignment and Integer compound assignment.
Both backends rejected prefix and postfix updates on symbolic Integer.
Track these explicitly in [G01, G05, G06 and G07](generic_operations.md).
This evidence does not establish shared support for those expressions.

### E10 concrete gate

Registered query syntax, a direct authored factory, an indexed scalar and
a record field in a runtime vector all passed the converted first argument
before the second argument changed its source. Both backends printed
`7 19 3|7:8|7:8|7:8|7:8`. The C++ test selects the same SDK headers as the
manifest link inputs. The separate schema, grammar and diagnostic edit test
passed on the original source in 2.72 seconds in isolation. Concrete E10
checks passed. The symbolic intersections above remain required in GC14G.

### E11 emitter and recovery gate

A managed vector field with one old element was replaced by two. During
retirement the old destructor saw count 2 on C++ but 1 on LLVM 2. A read
of the incoming element also failed on LLVM 2. The dense managed owner
commit now detaches the old representation in call-local storage, publishes
the new one, empties the source and only then retires the detached value.
The copy helper first acquires its private incoming elements. The paired
reentry case printed `MD2:2:1:9|CD2:2:1:9:2:2` after the existing trace.
Both source-level move and copy preserved the destructor's replacement.
In the copy case LLVM 2 acquires into a temporary before committing the field.
This is evidence for whole-owner replacement, not every range mutation.

Seven focused CTests passed. The fresh local LLVM 2 stage matched six
reentry, managed, nested, recheck, owner and conversion traces including
failure status and stderr. opt-18 verified all 22 generated files. The
short-circuit and exception probe printed SSYD7FDC on both backends.
Reference LLVM IR verified with an indirect invoke and unwind edges.
No reference native execution was inferred from that check.

Syntax inspection now reports a continued update's selected expression
instead of an empty local name. Callback signature edits invalidated
unchanged callers, recovered after a result-type error and matched fresh
outputs on both backends. Both dependency checks passed for the ordinary
and staged profiles. The edit test uses a named callback, since the local
stage excludes returned owned closures. Proceed to E12.

### E12 focused gate

The generated runner under compiler/tests/expression_composition compares
ten selected intersections by default. Its cast column covers 19 integer
producers. It exposed a C++ folding error in `(string)($x++)` at x=3.
Formatting reread the updated slot and printed 44 instead of 34 including
the final value. Count the format operand and the other scalar consumers
found during the same use review. The dependency checker flagged the IR
segment position. Its exact optimization allowance documents why this is
an operand use. No temporary ledger entry was added.

Both backends passed the selected cases and cast column and the two depth
probes at 2, 4 and 8. The 12 functional and type checks passed locally,
and the expression check passed after review. Both published profiles
passed both dependency checks. See [negative migration](expression_review/negative.md)
for edit and rejection coverage. The complete 22 by 18 qualification,
including dedicated receiver, reference, throw and suspension cases and
the remaining depths, is outstanding for GC15.

The GC13 nested managed map now uses the registered native record table's
cleanup kind and ordinary hash take. C++ clean and clear produced
`4D4D4D7|0D7`. Reentry produced `D0:1:9`. The current staged provider
supports clear and callback-free clean. It denies clean for both cases
requiring authored retirement, as checked separately from clear. All eight
reset verdicts passed. This provider difference is still visible. The
staged target also has the closure and suspension limits described above.
These focused gates allow G01 inventory to start. They do not qualify
automatic specialization or any omitted generic intersection.
