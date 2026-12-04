# LLVM lowering in a resident Simple C++ compiler

Doc Status: planning

The compiler should stay alive across edits. Given a changed input, it should identify which consumers observed a changed fact, rebuild the affected assets, and tell the client exactly which revision produced a runnable executable. The first demonstration should be two builds and a recovery in the **same process**. A cold executable alone proves very little about this design.

## Starting point on v0.2/develop-php

Two existing paths cover different parts of the job. The app-local frontend service owns a resident session and accepts requests over a socket. It currently ends at symbol publication and checks files on request. Separately, the in-process executable coordinator retains prepared bodies, a set of changed source units and the last published C++ bundle. It already handles removals, failed preparation and selective object rebuilds. The proposed host should retain an executable coordinator and feed changes into the existing frontend and preparation owners. Watching the filesystem and publishing LLVM assets are new work. [Frontend service](../../compiler/docs/frontend_service.md) · [Retained executable builds](../../compiler/docs/incremental_executable.md) · [Failure cleanup](../../compiler/docs/failure_cleanup.md)

## Where the existing compiler hands work to LLVM

The first integration point is inside `Incremental_Project::compile()`. Today it runs incremental preparation, constructs a `prepared_program`, obtains `emission_sources()`, accounts for entry and destination-plan changes, emits C++, writes the bundle, and then calls `complete_emission()`. For an LLVM-only build context, use that same handoff and acknowledge emission after verified IR publication. The pending body queue may already be empty at this point. The separate source-key set still includes units whose outputs need attention, including units containing only globals or constants. [Coordinator](../../compiler/compiler/incremental_project.php) · [Work record](../../compiler/04_analyze/prepare/structures.php)

Treat the set as **candidates for emission**. The C++ emitter also consults prior output, generated headers and type visibility. For LLVM, check the actual declarations, linkage, entry role and ABI assumptions represented in each module. For the first scalar cross-file slice, give callable functions stable external symbols regardless of current caller count. Adding a first caller then needs a declaration in the caller's module and can reuse the provider object. Choosing internal linkage based on caller count later would introduce a real dependency on that count. [Current C++ emitter](../../compiler/05_backend/cpp/program.php)

A changed source is reparsed as a unit today. Its replacement bodies are attached for preparation, so editing one of ten functions can revisit the other nine in that file. Other source units can keep their ASTs and prepared bodies. Count bodies prepared, units rendered, objects compiled and links separately. If a comment edit produces identical verified IR with the same build settings, the latter two counts should be zero. Debug locations can legitimately change that result. Use these counts to identify whether the next improvement belongs in parsing/preparation, LLVM emission, or native compilation. [Preparation work](../../compiler/docs/preparation_work.md)

## Which assets survive an edit?

Here an asset is an identifiable input or product with an owner, observed dependencies and a last successful revision. Some already live in memory as declarations or prepared bodies. Only products consumed through files need a disk representation. The table proposes ownership and invalidation boundaries. It does not require a generic asset class or serializing the AST.

| Asset and identity | Owner and inputs | What a change schedules |
| --- | --- | --- |
| Source snapshot, keyed by module and source path | Input owner observes file bytes and module membership | Reparse the changed source. A rename withdraws the old identity and introduces the new one. |
| Declaration contract, keyed by existing stable symbol | Declaring scope publishes resolved signature, type or constant facts | Notify registered consumers of the affected fact. Preserve missing-symbol watches through deletion and recovery. |
| Prepared body, keyed by its current declaration or entry owner | Preparation observes local syntax and settled declarations | Mark its source unit for LLVM lowering. A private body edit with an identical public contract can stop at the provider. |
| LLVM module, keyed by backend, target context and source-unit identity | Private emitter consumes completed local bodies, external declarations, linkage and target ABI facts | Verify the candidate. Identical emitted content permits reuse of the previous object when its code-generation inputs also match. |
| Native object, keyed by module identity and build configuration | Native builder consumes verified IR, target triple, data layout, CPU/features, LLVM toolchain and optimization/debug settings | Rebuild the affected object. A change to object-generation flags can reuse IR when those flags did not affect emission. |
| Executable, keyed by entry and build configuration | Link owner consumes exact object membership, runtime/dependency archives, linker and flags | Relink when any link input changes, including removal. An archive implementation change under a stable ABI can require only relinking. |

Keep a source unit as the first LLVM module and object boundary. It matches today's changed-source set and gives each lowering job one writer. Each function gets private block, temporary and local-storage state for the duration of emission. Retain the published asset and its dependencies across edits. A persistent LLVM context, function-level object cache or whole-program optimizer would each need a measured workload to justify its lifetime and invalidation cost.

## From observation to publication

1. The host queues path changes and reconciles them against the module inventory. Coalesce editor save/rename bursts. On watcher overflow or reconnect, reconcile the full inventory. For notified files, compare actual bytes even when size and timestamp match. On a lost-event rescan, use content or another reliable change identity. The current timestamp-and-size check alone can miss an edit.
2. Freeze the candidate inputs for one build revision. Reuse unchanged roots and stable symbol entries. Let the existing watch owner route changed declarations to affected bodies. Lower only after their contracts and prepared facts settle. A new edit arriving during a build stays pending for the next revision.
3. Stage each affected unit privately. Foreign calls consume the callee's published signature and linkage. Use stable symbol names and deterministic local numbering so an unrelated file addition cannot change every IR file. Verify each module before publishing the replacement set and its manifest. Remove withdrawn units from the new manifest in the same transaction.
4. Track pending work separately at each boundary. An IR write failure retains the unit's pending emission. An object failure after IR publication retries from verified IR. A link failure retains successful objects. Only the stage that published its product acknowledges that work. If two backends are active, publishing one cannot clear the other's pending units.
5. Associate diagnostics, success and the last runnable product with explicit revisions. If revision 12 succeeds and 13 fails, a client asking to run 13 receives the failure. Readers already using 12 may finish. Retire obsolete buffers, roots and build products after their readers finish. On service restart, begin with a fresh semantic session and validate any reused disk artifacts against their complete inputs.

**Worked edit.** Suppose the entry calls a function in a second source. Changing its return literal from 8 to 9 keeps the signature stable. Reprepare the affected provider body, emit the provider module, compile its object and relink. Reuse the caller's prepared body, module and object. Deleting the provider should wake the caller's symbol watch and produce a source diagnostic. Recreating it should resolve that same watch and produce the same result as a fresh build. This example assumes ordinary external calls and no cross-unit inlining.

## Lowering the first source unit

Use the repository's existing integer entry fixture, `$ret int = 8; return $ret;`. Preparation already binds the read and decides whether narrowing to target native int is proven safe or needs a runtime guard. For a qualified target with 32-bit native int, the proven path can return LLVM `i32 8` from the process entry. Source `int` retains its signed 64-bit meaning. A dynamic exit requires a single evaluation, a signed bounds check and the specified failure path before narrowing. Restrict the first slice to the proven path until the runtime adapter implements that failure contract. Report an unsupported prepared operation at the backend boundary. [Entry contract](../compiler_entry_v0_2.md) · [Existing entry fixture and checks](../../compiler/docs/entry_slice.md)

For the PHP bootstrap, start with deterministic textual IR. Inspect and verify it with a matching LLVM toolchain, compile it to an object, and link through the qualified native driver. Derive triple and data layout from the selected target and check them against the preparation target facts. The first cross-unit slice should use a scalar function with an explicit signature. Before passing runtime-owned strings, objects or exceptions across this boundary, specify linkage, ownership, calling convention and failure transport, then exercise a real call in both directions. A Clang-emitted probe for a small runtime adapter provides target-specific ABI evidence.

Lower lazy evaluation as control flow. For example, emit a branch for the left operand of a short-circuit expression, evaluate the right operand only in its block, and merge the result where control rejoins. Later arithmetic slices must define overflow and division failure edges before selecting instructions or adding optimizer promises such as `nsw`. An IR verifier checks structure. Behavioral tests must also check side effects, lifetime and runtime failures at both low and optimized settings. [Evaluation contract](../expression_evaluation.md) · [LLVM language reference](https://llvm.org/docs/LangRef.html)

### Next scalar and string checks

The single-file LLVM command emits and runs the literal entry and `$price int = 5; return $price;`. The prepared declaration binding identifies the initializer as the i64 operand for the proven exit conversion. In the single-entry resident test, changing 5 to 17 prepares one body, renders one module, rebuilds one object and relinks. Changing 17 to 017 prepares and renders again but preserves identical IR on disk, so Ninja reuses the object and executable. A later scalar slice can exercise a bool comparison as a branch condition. For smaller integer types keep signedness in the selected operation, including extension and comparison, even when both types have the same IR width. For float64 literals use the binary64 value already settled by preparation. Storage layout and call ABI require separate checks before passing these types to runtime providers. [Canonical types](../../compiler/docs/types.md)

The LLVM entry lowers prepared string expressions and statements through the selected runtime publication. The runtime owns native string and builder layouts. Literal output borrows private constant bytes, and calls requiring owning values share a frame with statement-level cleanup. The single-source resident check measures the initial build, unchanged request, initializer edit and equivalent spelling. The separate parity test compares the compiled outputs of the two backends. [Operation inventory](llvm_string_operations.md) · [Executable tests](../../compiler/tests/llvm_string_library.py)


## Runtime linkage and metadata

### What the C++ backend already gets

The runtime metadata describes source types, admitted operations, result types and lowering policies. For example, the comparison rules select a runtime comparison for strings. The CLI publication maps both `cli_argument_count()` and PHP-flavor `cli_argc()` to one operation returning int64. The API generator combines these records with generator code and template fragments to publish C++ APIs and executable PHP lowering traits. Some operations become expressions in the application, some are implemented in a header, and others call compiled runtime code. A published source operation therefore does not by itself identify a linkable native symbol. [Runtime metadata](../../runtime/metadata/runtime.json) · [CLI publication](../../runtime/metadata/publication.json) · [Argument-count implementation fragment](../../tools/api_generator/templates/cli/argument_count.cpp.tpl) · [Generated lowering](../../compiler/docs/generated_lowering.md)

The native build already takes dependency artifacts from the selected modules. The default runtime manifest supplies the Clang runtime archive. Keep that selection and the native link driver when adding LLVM objects. The new work is to agree the binary interface between the objects and those providers. [Runtime manifest](../../runtime/module.json) · [Native build host](../../compiler/docs/native_build.md)

### Proposed generator and runtime responsibilities

| Prepared operation | LLVM lowering | Runtime publication |
| --- | --- | --- |
| Same-width signed integer comparison | Select the appropriate signed comparison predicate from the prepared operation and operand types. | No external symbol is needed. A recipe change can affect emitted callers. |
| Read executable argument count | Emit an ordinary call returning an i64, using the provider declaration. Both source aliases select the same binding. | Generate one externally defined C-linkage wrapper around the public C++ helper and compile it with the owning runtime provider. Preserve argument initialization in the native entry adapter. |
| Operation on a string, collection or other owned value | Consume the provider's representation and lifetime contract once the slice defines it. | Specify creation, borrowing, retention, destruction, failure and target ABI before admitting the operation. For a concrete collection recipe, establish who supplies the specialization and its callable entry points. |

Extend the existing API generator for the operations in each slice. Keep source admission and overload choice in preparation. Have the generator produce the LLVM backend's operation dispatch and, for external calls, derive **both** the LLVM declaration and C++ bridge declaration/definition from the same binding. Give each binding a stable operation identity and owner module. Record its exported symbol, parameter and result representations, calling convention, required ABI attributes, failure behavior and ownership where applicable. Review generated declarations against a target-matched Clang ABI probe. C linkage stabilizes symbol spelling; the target still determines the machine ABI.

For the first bridge, use a fixed-width scalar and an operation proved safe to return normally. Leave exception and cleanup handling in the existing C++ entry boundary. A throwing runtime call from a function with live owned values needs an explicit unwind-and-cleanup design or a bridge that translates failure and preserves source behavior. In particular, declaring a call nonthrowing is a semantic promise. Carry that promise only when the implementation and contract establish it. Keep LLVM backend recipes under the generator's ownership and emitted-module construction under the LLVM backend. Add a binding when a supported operation first needs it.

### What changes in a running build?

Record which lowering recipes and external ABI declarations each emitted source unit used. Keep the provider archive's implementation identity on the link step. Compare the effective contracts when adopting a runtime publication:

- A bridge implementation changes with identical ABI and caller behavior contract. Rebuild the provider archive and relink. Application IR and objects remain reusable, provided no provider body was imported for optimization.
- An LLVM recipe or external ABI declaration changes. Re-emit units that used it and compare their output before rebuilding objects. Rebuild the matching bridge for an ABI change. A changed source signature additionally goes through the existing declaration watches and preparation.
- An unused binding changes. The compiler has no consuming unit to lower. Replacing a linked archive can still schedule a link under the initial archive-level policy.
- Provider metadata and its archive disagree. Reject that combination before publishing a runnable revision. Package generated bindings and the archive with a matching ABI identity. Distinguish ABI compatibility from the archive content identity used for relinking.

The current PHP service requires a restart to load changed compiler/generated PHP code. For an initial implementation, start a fresh build context when adopting a new generated dispatch implementation. Fine-grained live adoption above is a proposed invalidation policy and requires a versioned publication the running process can actually load. Ordinary application edits can reuse the selected publication throughout the session. [Service lifecycle](../../compiler/docs/frontend_service.md)

### First linked proof

After the constant-entry slice, compile a PHP-flavor entry that reads `cli_argc()` and returns a small known exit code selected by the count. This exercises startup, a real runtime read and a scalar result without passing a C++ aggregate or requiring a dynamic exit conversion. Run with different argument lists and compare with the current C++ backend, counting the executable slot. Inspect the LLVM object for its external reference and the selected runtime archive for the matching definition. Link through the normal native driver. Repeat after a body-only application edit to prove archive reuse. Then change only the bridge implementation and verify a relink with zero application objects rebuilt. A missing bridge or incompatible publication must fail the build and preserve the previous runnable revision. [Existing CLI native fixture](../../compiler/tests/cli_environment_native.py) · [Runtime API contract](../runtime_api_summary.md)

## What to take from rustc and Clang

- **rustc incremental compilation.** Recomputing a provider can produce the same result. Apply that distinction at our existing symbol and asset boundaries. Rebuilding a source snapshot alone should not force recompilation of every caller. Our resident process can retain the live symbol and its watches directly. [rustc incremental compilation](https://rustc-dev-guide.rust-lang.org/queries/incremental-compilation-in-detail.html)
- **rustc lowering.** Its separation of places, operands and terminators gives us concrete review questions. Does this expression designate storage, yield a value, or transfer control? Answer from our prepared nodes. Introduce a shared intermediate representation only when a specific transformation requires it. [Lowering MIR](https://rustc-dev-guide.rust-lang.org/backend/lowering-mir.html)
- **Clang code generation.** Clang keeps emission state for an individual function. Use that lifetime for block construction and local storage, then discard the state when the function is complete. The project coordinator owns cross-edit dependencies and publication. [Clang CodeGenFunction](https://clang.llvm.org/doxygen/classclang_1_1CodeGen_1_1CodeGenFunction.html)

## Workload inventory and growth sequence

Use a PHP-flavor Simple C++ CLI inspired by the offer selection in tf-ecomm. In the demo checkout, `travelfuse-api/search/PricingListingSelection.php` compares sources, consumes rows and produces a selection. `Hotel_Offer_Window.php` matches filters and resolves offer periods. Our program can compare synthetic hotel offers, apply a stay or provider rule, select a winner and print its ID and price in integer cents. Give equal prices a deterministic tie break on offer ID. Represent the catalog as source definitions so changing an offer exercises the compiler. Keep input to command-line arguments and observable output to echo and exit status.

The table inventories the proposed source subset. Introduce each row when its predecessor runs. Each increment gets a small valid source fixture and expected results before growing the catalog. Only syntax actually introduced in those fixtures counts toward workload coverage.

| Increment | Symbols | Statements and expressions | Executable and incremental evidence |
| --- | --- | --- | --- |
| 1. Two offers | Entry, two typed free functions in separate source units, typed parameters and int64 results | Typed local initialization, integer literal, local read, positional call, value return | Return a small offer ID. Edit the winning function's body; observe the new exit status with the caller object reused. Repeat unchanged. |
| 2. CLI selection and output | Existing argument-count operation, echo providers for int64 and byte literals | Call, integer comparison, braced if/else, ordered multi-item echo, string literal, zero exit | Zero or one user argument selects a different offer. Assert exact stdout and exit. Exercise ordered echo with a later operand that calls a printing function. |
| 3. Prices and ranking | Typed constants in provider files, pricing and tie-break functions | Constant reads, assignment, signed comparisons, short-circuit conditions, integer addition with its specified overflow behavior | Give three known consumers a tariff constant. Change its value; verify affected output and work counts. Exercise equal-price tie breaking and a skipped RHS with an observable effect. |
| 4. Offer records | Inline struct with offer ID and cents fields, typed locals | Field initialization, read and write, function and method bodies using fields | Read distinct values from both fields. Edit a field contract, verify its consumers, exercise a diagnostic, then restore and compare with a fresh build. Start within one unit before admitting records in cross-unit signatures. |
| 5. Policy dispatch | Base class, derived class, ordinary instance method, virtual method and override | Construction, member access, receiver and method calls through a base-typed parameter | Apply two policies to identical input and observe different selected prices. Change only an override body; then break and repair its signature. Account separately for objects rebuilt because their own source changed and callers affected by a contract change. |
| 6. Catalog growth | Multiple hotel/provider families using those same declarations | Compose existing calls into bounded per-family functions and combine their winners in the entry | Keep one low-fan-out implementation, one exactly-three-consumer tariff and one high-fan-out contract identifiable at every size. Compare selected IDs and prices against an independent fixture calculation. |

For increment 2, the presence of a user argument is sufficient. Reading its text through the existing PHP argument API would introduce an owned collection. If named options become necessary, inventory the source operation and its lifetime contract first. Literal echo can use a pointer and a byte count; integer echo can reuse the runtime formatter. Preserve write failures and ordered effects. The class increment requires compiler-private object representation, lifetime and dispatch even with this small external I/O surface. Prove these with local aliases and cross-file calls before scaling the class workload. [Executable arguments](../runtime_api_summary.md) · [Echo](../../compiler/docs/output_slice.md) · [Class representation](../../compiler/docs/classes.md) · [Virtual methods](../../compiler/docs/virtual_methods.md)

For each increment, compile through normal preparation, verify emitted LLVM modules, link, and run. Keep one coordinator resident for an unchanged build, an affecting edit, and failure/repair. Record prepared bodies, rendered modules, compiled objects, links and exact observable output. Compare the repaired result with a fresh LLVM build. A small equivalent C++ fixture can resolve a semantic question cheaply.

### Five sample projects

Use decimal sizes for planning. Count the bytes of manifest-selected Simple C++ source, including comments. Report the actual byte count, comment bytes, source units and dependency fan-out for each project. Generated LLVM IR, objects, manifests and build scripts are separate artifacts.

| Stage | Project | Source target |
| --- | --- | ---: |
| 1 | Sample project 1 | 50 KB (50,000 bytes) |
| 2 | Sample project 2 | 200 KB (200,000 bytes) |
| 3 | Sample project 3 | 800 KB (800,000 bytes) |
| 4 | Sample project 4 | 3.2 MB (3,200,000 bytes) |
| 5 | Sample project 5 | 12.8 MB (12,800,000 bytes) |

### Stage 1 proposal and checklist

The [Stage 1 backlog](llvm_stage_1_backlog.md) gives the implementation order, feature probes, runnable quote oracle and resident edit matrix for the 50 KB project.

1. **Observable program.** Build a PHP-flavor hotel quote CLI. Each provider publishes a quote in integer cents. A run with no user arguments prints the standard quotes in a fixed order. With one user argument it prints the discounted quotes. Use hand-calculated expected bytes and exit status for a small catalog before growing it.
2. **Dependency graph.** Start with `main → provider A → shared tariff`, `main → provider B → shared tariff`, and `main → independent provider C`. For example, start A at 12,000 cents, B at 9,000 and C at 8,000. A shared 500-cent discount produces 11,500, 8,500 and 8,000. Editing it to 600 changes exactly two prices. A change to the shared function body should require one new object and one link. Its two direct callers are observable consumers for a later signature edit.
3. **Stage 1 scope.** Use functions, variables and typed constants. The initial fixture uses free functions. The expanded booking sample adds property-only classes and structs and reads and publishes filesystem batches. Include shared and unique ownership, weak observation, vectors, and hashes with string, uint32 and int64 keys. The key list constrains keys only. Use braced if/elseif/else and while loops in the quote calculation. Use a named tariff constant from two provider units so its value edit can be compared with the shared function body edit.
4. **Capabilities to prove before scaling.** Start with a three-file function call. Add checked price arithmetic, comparisons, short-circuit predicates, early return, and loop continue/break. Traverse offer IDs in vector order, probe the hash before a checked read, and distinguish a missing tariff from a valid zero discount. Exercise by-value and by-reference collection arguments in a small fixture. Select a concrete ownership payload that can be used without declaring an application class. Prove unique transfer, shared alias lifetime, successful weak lock and expiration after the last strong owner leaves scope. Check source admission, C++ behavior and LLVM behavior for that payload and for uint32 hash keys. General source-level unique ownership and uint32 hash keys need explicit design/publication work where the existing contracts do not admit them. [Ownership contract](../ownership_slice.md) · [Hash keys](../../compiler/docs/hash_keys.md)
5. **Grow real code to 50 KB.** Add provider families, offer-specific price functions and distinct rule bodies, keeping each reachable from the entry. Preserve one independent family and at least one shared rule with known direct callers. Keep an inventory of source keys and dependency edges so the test can identify the exact unaffected objects.
6. **Acceptance.** In one resident session, record cold build, no-op, leaf body edit, shared body edit, whitespace edit, and an incompatible shared signature followed by repair. Record bodies prepared/reused, IR modules rendered/changed, objects compiled and links. Verify exact output after each successful revision. Check the last executable on failure and compare repaired IR and behavior to a fresh build. Record cold and warm timings separately. Use local checks for the small examples and dev002 for the full edit matrix and sustained measurements.

## First acceptance run

Extend the retained executable fixture in stages. First drive edits explicitly through one resident coordinator to isolate lowering and invalidation. Then replay them through the observing host, including an atomic save and a lost-event rescan. Capture the PID, observed/build revisions, prepared bodies, emitted units, rebuilt objects, link count, diagnostics and executed revision. Use the existing C++ backend for observable behavior and a fresh LLVM build for incremental equivalence. Accept every operand order the source permits. [Incremental equivalence](../../compiler/docs/incremental_equivalence.md)

| Stimulus | Required observation |
| --- | --- |
| Cold integer entry, then unchanged request | Executable exits 8. Second request reuses IR, object and executable with zero lowering, code generation or linking. |
| Change 8 to 9, including a same-size edit | Same PID observes the edit and the next executable exits 9. |
| Break the source, then repair it | Diagnostic identifies the failing revision. Previous output stays identifiable. Recovery agrees with a clean build. |
| Add a second source and call its scalar function | Both units verify and link. A body-only edit rebuilds only the provider object. A signature edit revisits dependent callers. |
| Delete and restore the provider | Missing-symbol diagnostic, no stale runnable success, then successful recovery without restarting. |
| Fail IR publication, object generation and linking in turn | Each retry starts from the last successful stage, preserves pending work and publishes a complete current manifest. |
| Repeat edits while another revision builds | Every acknowledged revision has consistent inputs. The latest edit is eventually built. Retired generations stop accumulating once readers finish. |

Record cold build and warm edit-to-runnable latency separately. Break warm time into observation, preparation, lowering, verification, object generation and link. Record retained memory after repeated edit/delete/recovery cycles. These measurements decide whether finer asset boundaries or keeping LLVM in-process would repay their complexity. Run sustained measurements on dev002.
