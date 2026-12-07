# IR symbols and structured function bodies

Doc Status: planning

Lowering publishes generation-scoped contracts for every selected unit before lowering executable bodies. Units own function signatures, concrete record layouts, integer storage and embedded integer constants or enum cases. Local value IDs and typed places are function-scoped. The publication owns the pending source links and checks the preparation revision. A caller reads the published signature and records its direct dependencies. Both emitters consume completed units after the driver releases the publication and prepared input.

Counted loops with a simple induction variable preserve their native for shape. More general loops preserve ordered regions for initialization, test, body and update, including calls with side effects. Conditionals and selections retain their resolved successor labels. C++ uses ordinary loops and conditionals where applicable. LLVM selects native blocks at emission.

A multi-level continue carries its resolved destination and the ordered regions it exits. In the example it exits the conditional, inner iteration and outer iteration. Both iterations contain a temporary integer pack. C++ jumps out of the nested scopes to a label immediately before the outer increment. Its normal loop uses native for syntax. LLVM restores the outer iteration’s stack mark and branches to the outer update. One restore reclaims both nested packs. The scope restore applies to integer-pack storage. Observable destruction has separate ordered actions.

The [source](../../compiler/tests/fixtures/lowered_ir/structured/loops.phs), [IR](../../compiler/tests/fixtures/lowered_ir/structured/loops.ir), [C++](../../compiler/tests/fixtures/lowered_ir/structured/loops.cpp) and [LLVM](../../compiler/tests/fixtures/lowered_ir/structured/loops.ll) form one runnable example. The focused CTest compares emitted text and executes current C++, structured C++ and structured LLVM. Its optional stress case runs 120,000 outer iterations with a 256 KiB stack at -O0.

## Observable cleanup on loop transfer and exception

The [cleanup fixture](../../compiler/tests/fixtures/lowered_ir/structured/cleanup.phs) uses four fieldless structs with source-authored, nonthrowing destructors that echo distinct bytes. A lexical local becomes live at its declaration. In C++ it is a scoped object. Shared lowering records live locals and attaches the ordered drop list to each applicable exit or throwing operation. LLVM renders those actions, and C++ uses lexical destruction. A potentially throwing call with live actions gets an invoke and a cleanup landing pad. After running the actions the pad resumes the original exception into the existing runtime entry handler.

The default test executes all three paths concurrently and compares exit status, stdout and stderr independently. Continuing twice prints `LILIOLILIO`. Throwing on the first or second outer iteration prints `LILIO` or `LILIOLILIO` and reports `inner failure`. Throwing before constructing Last prints `IO` and reports `before last`. The prototype covers default-constructed fieldless locals in nested scopes, literal output in their destructors, and a root Exception constructed from a string literal. Field-bearing destructors, member cleanup, partial construction and typed source catches are separate increments.

## Migration backlog on dev/llvm

**Implemented on dev/llvm.** Use a lowered symbol table and structured function bodies as the common input to both opt-in emitters. Keep today's C++ backend as the executable reference throughout migration. The existing category tracker lists language coverage. The checkpoints below track conversion of that coverage to the shared representation. The completed cases below are verified on both emitters and compared with current C++.

| Order | Work | Acceptance case |
|---|---|---|
| 1 · Verified | Put cleanup decisions in lowering. Register a local after successful construction. Give fallthrough, transfers, returns and potentially throwing calls a reference to their ordered cleanup actions and destination. Share identical action sequences within a function where convenient. C++ can satisfy them through RAII. LLVM chooses calls, landing pads and stack restoration. | The dump names Last, Inner, Outer on the late throw and Inner, Outer on the early throw. Check the existing four exact traces. Add a failure originating in a called function and an early return. Each target must be able to emit from the frozen IR. |
| 2 · Verified | Publish contracts for all selected units before requesting any body. Give layouts ordered fields with identities and lowered types, callables signatures including receiver and reference modes where applicable, storage a type, initializer and defining unit, and embedded constants and enum cases an identity and value. Keep AST access inside the generation that owns lowering. | Two units can refer to each other’s published signatures. Request one body and verify its callee body stays unloaded. Emit the same frozen result twice after releasing preparation. A changed or removed declaration cannot resolve through a previous generation. |
| 3 · Verified | Migrate Category 1–3 bodies and direct dependencies. Use typed operations, compact value IDs and distinct addressable places. Preserve source names for debugging. Collect signature, storage, embedded-value, layout and incorporated-body dependencies at use sites. | Run scalar, shadowing, by-reference, variadic and cross-unit record fixtures. Check the existing field-add, enum-edit and global-initializer edit expectations for affected units. Inspect the emitted C++ includes and LLVM declarations. |
| 4 · Verified | Migrate Category 4 control. Represent initialization, test, body and update independently. Preserve lazy tests, explicit destinations, ordered effects and cleanup references. Emit native C++ loops where they express those semantics directly. | Match the ordinary for, side-effecting for header, nested continue, break, loop exhaustion, switch fallthrough and early return fixtures. Verify the dump, exact observables and LLVM verifier results. |
| 5 · Verified | Make the structured pipeline the normal path of the opt-in IR driver once Categories 1–4 pass. Consolidate duplicate lowering paths. Resume the language backlog at Category 5 using this boundary. | Run the three-path regression suite. Record current C++ emit versus contract publication + body lowering + new C++ emit, LLVM emit, output bytes and peak PHP memory on the existing multi-unit batch. Compare native compile and execution on dev002 before recommending a delivery default. |

Run independent focused checks in parallel on WSL at each checkpoint. Keep examples of the IR, generated C++ and LLVM for each new semantic case. Use the existing dev002 batches for sustained measurements. Readability already has evidence in the ordinary for fixture. Compile-time and execution improvements need their own measurements.

Generation-aware identities in step 2 establish validity boundaries. Persistent caches, incremental scheduling and parallel lowering can follow after the semantic migration. A missing prepared fact that would require parser or analyzer changes comes back for discussion first.

## Migration evidence, December 7, 2026

The [dump](../../compiler/tests/fixtures/lowered_ir/structured/cleanup.ir) identifies guard instance, destructor and order on each edge. Early throw leaves Inner then Outer. Late throw, caller unwind, early return and outer continue leave Last, Inner, Outer. The callee unwinds its own Callee before propagating. New exact observations are exit 1, stdout `CLIO`, stderr `callee failure\n`, and exit 73, stdout `LIO`, empty stderr. Ordinary binary literal output starts Category 5 with exit 74 and stdout hex `41 00 42 4c 49 4f`. The two emitters implement these IR obligations using lexical C++ lifetimes or explicit LLVM cleanup and resume.

The [publication check](../../compiler/tests/lowered_ir_publication.php) requests a cross-unit caller, observes that the callee body is still unloaded, and checks that both point to the same signature. It invalidates the prepared generation, checks that further body requests fail, then emits the frozen caller through both targets. A reverse import resolves through the first unit’s contract. Replacing and deleting the provider checks stale dependency removal and missing-symbol diagnostics. The records suite checks two independently qualified names, record copies, by-reference calls and three declaration edits. Changing an embedded layout changes output in main and pricing, changing an enum value changes main, and changing the storage initializer changes model. This measures affected generated units. Persistent native rebuild scheduling is a separate concern.

The opt-in driver uses the published units for cpp, llvm and dump, including their structured aliases. The current-cpp mode continues to invoke the production backend. The WSL focused suite passed 17/17 with CTest -j12. The cleanup test compiles all three native paths concurrently and compares exit, stdout and stderr independently for seven inputs.

### dev002 measurements

Flow batch with 128 functions in eight provider files and one entry file. PHP 8.5, Xdebug off. One warm-up, nine fresh PHP measurements per path in alternating order. Each column has its own median. The timed backend interval starts after preparation and ends at complete in-memory output. Peak PHP covers the entire process.

| Backend | Contract publication ms | Body lowering ms | Emit ms | Combined ms | Peak PHP MiB | Output bytes |
|---|---:|---:|---:|---:|---:|---:|
| Current C++ | — | — | 10.795 | 10.795 | 17.12 | 90,752 |
| IR → C++ | 0.214 | 4.803 | 1.708 | 6.729 | 18.43 | 127,630 |
| IR → LLVM | 0.209 | 4.790 | 3.585 | 8.610 | 18.49 | 175,034 |

A separate cold native run used Clang 18.1.3, libc++, LLD, -O2 -g0, up to four concurrent compile jobs, fresh objects, no PCH or compiler cache, warm filesystem and the prebuilt runtime archive. The LLVM path also compiled entry and pack bridges. End to end includes the PHP process, frontend preparation, emission, writes, native compilation and link. The frontend and codegen columns come from a separate staged replay via bitcode. Their elapsed times include intermediate I/O and process launches. Execution is elapsed process time including startup, median of nine three-input groups divided by three. All executables returned 90, 63 and 3.

| Backend | Objects | Cold compile ms | Link ms | End to end ms | Replay Clang frontend ms | Replay LLVM codegen and optimization ms | Execution ms/process |
|---|---:|---:|---:|---:|---:|---:|---:|
| Current C++ | 10 | 159.7 | 38.1 | 351.6 | 81.9 | 139.7 | 0.91 |
| IR → C++ | 9 | 155.1 | 37.7 | 333.3 | 78.9 | 129.0 | 1.08 |
| IR → LLVM | 11 | 147.5 | 36.7 | 331.7 | 32.7 (bridges) | 136.9 | 0.70 |

On this batch lowering plus C++ emission took 37.7% less time than current C++ emission and used 1.31 MiB more peak PHP memory. Completing all bodies before emission retains more live IR. Compared with the prior 170,634-byte flat-IR C++ output, the structured path emits 25.2% fewer bytes. Reproduce the backend and native runs with `compiler/tests/lowered_ir_scalar.py --measure-flow` and `--native-flow`, using dev002's libc++ SDK headers and library paths. The executable is short enough that these figures give little information about hot-loop performance.

## Operation-owned unwind effects

Executable operations expose `may_throw()`. Scalar instructions delegate to an exhaustive opcode match. Cleanup planning uses that answer to attach the active destructor sequence. Normal returns and scope exits also run their ordinary cleanup. During emission a target that implements an operation entirely with nonthrowing instructions can omit the exceptional edge.

The first allocating string slice covers positional `echo str_repeat(literal, count)` with an integer literal or name as the count. The runtime temporary lives through output. The cleanup fixture repeats three bytes including NUL 64 times while Last, Inner and Outer are live. A negative count exercises the runtime failure before output and both new emitters preserve the destructor trace. General owned string locals and results remain open.

## C++ expression spelling on the 128-function flow batch

Two successive experiments used the same generated input. The first folds a single-use i64 load or arithmetic result into its immediately following consumer. An intervening call, store or scope boundary keeps the snapshot explicit. In the flow fixture, `step` now emits one assignment followed by a return. The second keeps nested short-circuit predicates structured for single-arm conditionals. In `walk`, C++ emits the nested disjunction and conjunction directly, including the conditional call to `step`. LLVM consumes the same resolved operand regions and destinations. Other conditional shapes retain their existing handling.

dev002, Clang 18, libc++, -O2, four parallel compilations, no PCH, warm filesystem. Each column is the median of eight builds after one warm-up, rotating the order of the four versions. Source bytes include generated headers. The frontend elapsed column times all sources through unoptimized bitcode emission in parallel. The trace column sums Clang's Total Frontend events across the translation units of each build in a separate traced series. Native object compilation and linking were timed without tracing.

| Generated C++ | Bytes | Frontend elapsed, ms | Frontend trace sum, ms | Object compilation elapsed, ms | Link, ms |
| --- | ---: | ---: | ---: | ---: | ---: |
| Current C++ | 90,752 | 82.12 | 80.65 | 158.93 | 39.55 |
| Opt-in before | 127,630 | 83.22 | 77.60 | 153.46 | 38.84 |
| Single-use scalars | 104,563 | 81.90 | 66.14 | 155.06 | 40.65 |
| Scalars and structured conditions | 78,707 | 78.97 | 65.91 | 154.14 | 42.46 |

Scalar folding accounted for most of the reduction in traced frontend work. Structured conditions brought the largest additional readability improvement, with just 0.23 ms difference in the frontend trace medians. Object compilation stayed roughly tied. All four executables returned 90, 63 and 3 for the three batch inputs with empty stdout and stderr. The WSL flow test checks the generated spellings and eight execution paths. The cleanup fixture tests a skipped throwing predicate and its selected path with four observable destructors.
