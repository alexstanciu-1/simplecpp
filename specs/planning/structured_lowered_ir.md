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

## Category 5 checkpoints

The string lifetime fixture runs current C++, IR C++ and IR LLVM on successful construction, failure during the second initializer and a throw after both strings are live. Copies, replacement, self-append and concatenation also run on the success path. The cross-file fixture gives by-value arguments a caller-owned snapshot at their written evaluation position. Readonly and writable references designate the existing string. LLVM constructs an owned return in caller-provided storage before dropping callee locals. The caller activates cleanup for that destination only after a successful call. C++ uses its native string return convention. Standalone LeakSanitizer verified the cross-file success and provider-throw paths. The fixture also exercises binary length and comparisons and interpolation of string, i64 and bool.

Ownership reference case: current C++ emits exactly `LDDE` on success (17), and `LDD` plus stderr `owners live\n` on failure (1). The weak observer locks successfully while a shared copy survives replacement of the original owner, and expires after the scope exits. Before the concrete unique increment, the default source compiler diagnosed `unique<Product>` as “Type does not accept arguments: unique”. Registered native ownership wrappers have their own publication contract. The subsequent source change is recorded below.

The opt-in emitters now match that fieldless Ticket case. Standalone LeakSanitizer reported no leaks for the three paths on either exit. The IR distinguishes acquiring a fresh control, retaining a strong handle, observing weakly, locking, replacing a handle and dropping it. Both targets use the existing application control block's strong/weak count operations. General payload field access, including checked empty access, requires additional coverage.

The Seat fixture adds checked access to an integer payload. A shared alias changes its field from 3 to 7, a weak lock observes 7, and dereferencing an expired lock exits 1 with `ownership_empty_access` after stdout `LDDE`. All three paths passed standalone LeakSanitizer for all three inputs. This first data-carrying allocation uses separate control and payload allocations. The last strong release destroys the payload and the last weak release frees the control. Plain string replacement consumes a freshly evaluated temporary with a nonthrowing move and preserves named sources by copying.

### dev002 ownership batch

The reproducible driver is `compiler/tests/lowered_ir_owned_benchmark.py`. Eight provider units contain 128 distinct functions that allocate a Seat, lock a weak observer, mutate a field, format a binary string across a unit boundary and read its byte length. Each executable returned the expected 17 and 18 for two different inputs. Measured on 7 December with PHP 8.5, Xdebug off, Clang 18.1.3, libc++, -O2, lld and four concurrent compilations. Median of nine backend measurements after warm-up, and three rotating-order cold application builds against the prebuilt runtime. PHP memory is peak across the entire PHP process. Replay times are elapsed over the parallel batch. On the IR LLVM path the Clang frontend replay covers its three C++ native helpers.

| Path | Publish / body / emit (ms) | Backend total (ms) | PHP peak (MiB) | Bytes emitted | Objects (ms) | Replay frontend / LLVM (ms) | Link (ms) | End to end (ms) | Process (ms) |
| --- | --- | ---: | ---: | ---: | ---: | --- | ---: | ---: | ---: |
| Current C++ | — / — / 13.38 | 13.38 | 16.74 | 114,556 | 332.65 | 151.09 / 245.98 | 44.32 | 525.77 | 0.96 |
| IR C++ | 0.24 / 7.12 / 2.73 | 10.06 | 19.11 | 164,551 | 276.52 | 107.11 / 235.13 | 40.59 | 459.87 | 0.98 |
| IR LLVM | 0.22 / 6.99 / 3.71 | 10.98 | 19.39 | 455,062 | 147.10 | 45.34 / 136.99 | 41.20 | 339.99 | 0.81 |

Startup contributes materially to these short executable timings. This rerun includes the move assignment, checked byte operations, string reference returns and shared/weak parameters, return values and receiver selection. The benchmark workload is unchanged.

### Unique ownership provenance

Historical `compiler/my-try` implemented application-record unique creation (`210bd08aa`), explicit local moves and replacement (`49dae1899`), and consuming arguments and returns (`c8ad57805`). The latter revision's `compiler/my-try/tests/ownership.php` includes moved-from empty state, self-move through aliases, failing later arguments and rejected copies. The archived LLVM branch's active PHP resolver instead admitted integer ownership and explicitly rejected `unique` for record payloads. Before this increment the PHP resolver recognized application-record shared and weak. An interface rejection test captured the former generic diagnostic for unique. These are three different compiler implementations. The current registered native unique tests `ownership_consumer` and `ownership_value_const` pass and verify transfer, checked empty access, replacement and released allocations.

### Binary strings and cross-file lifetimes

The cross-file string fixture also exercises a by-value snapshot of a heap string. Writing 255 over its embedded NUL leaves the caller's bytes intact. All three paths print `65:255:0:D` before an out-of-range read exits with `sequence_index_out_of_range`. When the write index and byte are both invalid, all report `integer_cast_out_of_range` first. The final `D` is the function-scope destructor, observed exactly once on success and both failure paths. Direct scalar output of −17, false and true yields `-17::1:` with the fixture's separators.

Cross-file reference returns preserve the caller’s string slot. The fixture writes through the returned alias, copies from a second call returning the same slot, and verifies both values byte-for-byte. Handle parameters retain their payload identity in the callable contract. A private by-value shared slot can be replaced without changing the caller, a readonly view observes replacement through another argument, and a weak snapshot expires after the original last strong owner is replaced. In the partial-argument fixture the first argument constructs a shared owner and the second prints `F` and throws. All three builds print exactly `FH`: the destructor runs once and the callee never prints its entry marker. The three-path fixture also passed standalone LeakSanitizer.

A throwing concatenation constructs a 192-byte prefix before its suffix throws. The three builds emit exactly `SD` from the throwing suffix and the enclosing guard. The incomplete string stays private, and the caller never receives a live return value.

Shared and weak results retain their reference across callee cleanup. The returned shared slot can also be selected by reference and replaced in another source unit. The ownership fixture exercises discarding a returned owner and throwing while computing its replacement. All three builds produce `HRFHH`, accounting for each of the three constructed payloads. The PHP interpolation failure case writes exactly `prior` before an empty shared-field lookup throws. The bytes belonging to the failing operand remain unpublished.

Three spelling fixtures exercise PHP interpolation, C++ formatted strings and JavaScript template literals. Each renders a UTF-8 string with an embedded NUL, a negative int, byte 255 and boolean false. Reassigning the source string and byte after formatting preserves the saved bytes. All three compilation paths verify the same output for each spelling.

The receiver-replacement fixture checks which payload a field write reaches. A plain named owner observes a replacement made by the RHS before field selection. A computed shared receiver is retained through RHS evaluation and receives the write on its originally selected payload. The stable alias and replacement slot are both checked after each write. This follows the prepared `retain_selected_owner` fact and the current C++ assignment order.

### Concrete unique transfer

Preparation selects unique construction from the exact destination. Named owners transfer by explicit move. The cross-file fixture exercises return from a factory, transfer through a by-value parameter and return, replacement, self-move through aliased reference parameters, and checked moved-from access. Current C++, IR C++ and IR LLVM agree. A failing later argument emits `DRFDG`; a successful call emits `DRCDG`. The unique payload is destroyed before the enclosing guard in both cases. The LLVM relay takes the pointer from the parameter and return slot without retaining or reallocating its payload. The three executables also passed standalone LeakSanitizer. Preparation tests cover rejected copies, readonly moves, the three source spellings, and resident recovery after a factory changes from unique to shared and back.

Final dev002 benchmark on the unchanged 128-function shared/weak and string workload, Clang 18, `-O2 -j4`. Backend medians cover nine runs; native medians cover three builds. Frontend and code generation are isolated replays. The unique fixture runs separately for correctness.

| Path | Publish / body / emit (ms) | Backend (ms) | Peak PHP (MiB) | Bytes | Objects (ms) | Replay frontend / LLVM (ms) | Link (ms) | End to end (ms) | Process (ms) |
| --- | --- | ---: | ---: | ---: | ---: | --- | ---: | ---: | ---: |
| current-cpp | 0.00 / 0.00 / 13.74 | 13.74 | 16.79 | 115,739 | 332.18 | 151.03 / 247.62 | 46.71 | 531.37 | 0.80 |
| cpp | 0.23 / 7.13 / 2.74 | 10.09 | 19.16 | 166,567 | 273.89 | 105.81 / 234.64 | 41.84 | 463.02 | 1.00 |
| llvm | 0.24 / 7.19 / 3.80 | 11.23 | 19.44 | 456,286 | 154.92 | 54.67 / 148.78 | 45.81 | 352.69 | 1.19 |

### Category 6 suspension checkpoint

The scalar generator has one caller-owned frame. Opening the cursor transfers the shared capture into the frame and leaves the producer at state zero. A resume step activates each reached fieldless local. Each literal integer yield publishes its output and records the next state. Close destroys the active prefix of locals in reverse order and then releases the capture. A completed cursor stays closed. Current C++, IR C++ and IR LLVM print exactly `AC` before first advance, `AS11BLC` after abandoning the first yield, and `AS11BR22ELCX` on break, resume, completion and one further advance. The fixture checks the IR dump and runs LLVM verification before native compilation.

WSL timing snapshot, one pass on this small generator. All times are milliseconds; each path starts after preparation. These are development observations, not throughput estimates.

| Path | Publish | Lower bodies | Emit | Backend total | Peak PHP (MiB) |
| --- | ---: | ---: | ---: | ---: | ---: |
| Current C++ | — | — | 1.94 | 1.94 | 13.90 |
| IR C++ | 0.04 | 0.21 | 0.24 | 0.49 | 13.98 |
| IR LLVM | 0.07 | 0.31 | 0.25 | 0.63 | 14.01 |

The awaited call selects target 3 before entering a child. The child replaces the holder's target with target 40 and either returns 7 or throws. All three paths return 10 and print `SRMDD` on success. On child failure they exit 1, print `SRDD`, and report `child failed`. With an empty receiver they raise `ownership_empty_access` before entering the child. A test-only linker wrapper observes one real runtime timer suspension on delayed success and failure, and zero on the ready and empty-receiver paths. A separate synchronous fixture exercises the same retained receiver and record-field destruction independently. Generator and await fixtures passed standalone LeakSanitizer on all three paths.

Lowering emits a retained owner and checked receiver place before the awaited argument. The child result resumes the pending direct call; its exception unwinds the argument snapshot, selected owner and holder in order. C++ emits a coroutine, while LLVM emits explicit suspend points and delegates frame spilling to CoroSplit. The synchronous entry waits on the existing runtime event loop. Fixed LLVM allocas belong in the entry block before the initial suspension. LLVM 18's debug pipeline produced invalid dominance with later allocas. The permanent check verifies after the O0 and O2 coroutine passes. Both optimization levels produced the same exact cleanup traces on WSL.

This first producer slice admits a shared capture, a straight-line body, fieldless observable locals, literal byte output and integer literal yields. The async slice returns i64, with a direct concrete method call, a shared field on a heap-owned struct, and an authored destructor with literal output. General by-value copying of records with owned fields, dispatch, arbitrary producer bodies, async finalizers and cancellation require further work.

#### Completed Category 6 timings

dev002, Clang 18, `-O2`, medians of five measured runs after one warm-up, rotating backend order. Application object time covers one translation unit. Native LLVM helpers and the runtime archive are already compiled. Process time includes startup and, in the await case, the requested two-millisecond timer. The three backend stage medians are measured independently.

| Case | Backend | Publish / body / emit (ms) | Backend (ms) | PHP peak (MiB) | Object (ms) | Link (ms) | Process (ms) |
| --- | --- | --- | ---: | ---: | ---: | ---: | ---: |
| generator | current-cpp | 0.0 / 0.0 / 0.498 | 0.498 | 13.894 | 61.104 | 38.88 | 1.333 |
| generator | cpp | 0.016 / 0.114 / 0.118 | 0.249 | 14.004 | 50.554 | 41.376 | 1.385 |
| generator | llvm | 0.015 / 0.104 / 0.107 | 0.226 | 14.057 | 34.762 | 42.476 | 1.051 |
| await | current-cpp | 0.0 / 0.0 / 0.876 | 0.876 | 13.894 | 220.347 | 42.116 | 3.481 |
| await | cpp | 0.049 / 0.182 / 0.146 | 0.375 | 14.035 | 202.441 | 44.485 | 3.49 |
| await | llvm | 0.05 / 0.177 / 0.148 | 0.375 | 14.103 | 40.856 | 41.238 | 3.143 |

[Runnable suspension checks](../../compiler/tests/lowered_ir_suspension.py) · [Benchmark](../../compiler/tests/lowered_ir_suspension_benchmark.py)
