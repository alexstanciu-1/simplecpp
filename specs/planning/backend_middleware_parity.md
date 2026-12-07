# Middleware parity checks

Doc Status: planning

Use the current C++ output as the language and application reference. Track observable parity separately from how much prepared code both experimental emitters traverse through middleware. Keep the two opt-in selectors and distinct native cache identities throughout migration.

## Cross-backend coverage

| Prepared operation | Shared responsibility | Evidence |
| --- | --- | --- |
| Direct method with a replaceable owner | Pin and check the receiver before arguments, evaluate named arguments in written order, supply omitted defaults and invoke in formal order | `middleware_receiver.py`, `llvm_fresh_ownership.py`. Changing a provider default changes the observed result from C453 to C457 across restart. |
| Conditional arms | Visit test, body and closing edge in source order. The backend owns emitted scopes and exception regions | C++ regression suite including suspending expressions, fresh LLVM booking and flow tests |
| Heap-backed binary string | Fresh LLVM uses a native string slot, distinct construction and explicit cleanup on unwind | `llvm_fresh_strings.py` checks snapshot, mutation by reference, self-append, call failure, exact output and object reuse |
| Integer and enum control flow | Fresh LLVM covers for, do-while, short-circuit conditions and constant-backed switch targets | `llvm_fresh_flow.py` checks loop transfer, enum dispatch, snapshot before mutation and a restarted no-op |

## Billing-small on dev002

Build the 233-unit application with each C++ selector using [the runner](../../tests/on_demand/llvm_patterns/middleware_billing.py). It runs every executable and compares the output to the application oracle. Five selected business units each have ten throw statements reformatted over twenty lines. This measures a body edit with stable behavior. Times are one paired observation at -O2 with eight jobs and no shared PCH. See [the raw object lists, link counts and timings](../../tests/on_demand/llvm_patterns/middleware_billing_dev002.json).

| Build | Current C++ | Middleware C++ | Objects each |
| --- | ---: | ---: | ---: |
| Cold | 13.391 s | 13.397 s | 233 |
| Resident edit | 1.458 s | 1.412 s | 5 |
| Resident revert | 1.425 s | 1.433 s | 5 |
| Same edit after restart | 3.023 s | 3.015 s | 5 |
| No change | 149 ms | 143 ms | 0 |

After adding the collection regression and migrating bounded by-value vector traversal, the opt-in C++ suite reached 1,211 passes out of 1,220, with the same nine failing test names observed on current C++. Unmigrated C++ operations still use the existing emitter. The first fresh LLVM billing pass is recorded below.

## Execution on the 30,000-booking oracle

Each path passed the checksum and allocation tests. Medians in milliseconds for the whole loop on dev002, -O2. [Raw observations](../../tests/on_demand/llvm_patterns/02_bookings/middleware/parity-execution.json).

| Invoice lifetime and unit layout | Current C++ | Middleware C++ | Fresh LLVM |
| --- | ---: | ---: | ---: |
| Reused, split | 0.3733 | 0.3739 | 0.3609 |
| Created per booking, split | 0.6489 | 0.6431 | 0.6338 |
| Reused, single unit | 0.0324 | 0.0324 | 0.0321 |
| Created per booking, single unit | 0.0279 | 0.0279 | 0.0283 |

A split unit requested one allocation for the reuse case and 30,000 for the per-booking case on all three paths. Each fresh LLVM allocation requested 40 bytes. Each C++ allocation requested 24. All three builds eliminated allocations in the single-unit per-booking loop.

## String fields in records

Stage 1 initially stopped on the string field in `Area`. Fresh LLVM now stores native strings inline, copies each initialized member in declaration order, and cleans up completed copies in reverse order on unwind. A record with string fields travels by address across calls. Its return destination receives the moved fields. The cross-file regression returns an offer containing an embedded NUL, mutates an independent parameter copy, assigns to a heap-owned record, overwrites a record and reads back both string fields. A provider-only body edit after restart rebuilds one object. Stage 1 next reaches the local `vector<string>` in argument processing.

The integer flow regression edits a constant and verifies that the provider embedding its value is the only object recompiled. Changing the backed enum case after restart recompiles both units embedding the value, then a no-op rebuilds zero objects.

## Full Stage 1 checkpoint on dev002

Fresh LLVM passed the permanent 27-unit quote application matrix, including 36 successful revisions in each resident and restarted run, rejected edits, damaged cache recovery, and comparison of every incremental module with a clean build. The quote driver also verified the CLI plans, filesystem reports, rollback, the retained executable after a bad signature and the C++ application against the same oracle. [Revision observations](../../tests/on_demand/llvm_patterns/middleware_stage1_dev002.json).

| Edit | Prepared resident / restart | Native objects in either mode |
| --- | ---: | ---: |
| Supplier body, same size and timestamp | 1 / 1 | 1 |
| Shared fee constant | 2 / 137 | 2 |
| Insert a string field into Stay | 23 / 137 | 22 |
| Warm no-op | 0 / 0 | 0 |

The fresh backend embeds the concrete Stay layout in by-value signatures, projections and copies. The 22 objects are the declaring unit and its concrete consumers. Legacy LLVM's accessor-based representation recompiles one object on that edit. This difference remains relevant when choosing a development ABI.

Native string and integer vectors now pass through calls and returns, use checked writes and reads, and preserve independent element copies. CLI argument transport and the false-sentinel results of filesystem calls use the native runtime publication. The 200 KB application next needs application-record vectors and hashes, bounded iteration and their lifetime rules.

## Stage 2 reservations

Fresh LLVM and middleware C++ passed the booking, sell-out, amendment, refund, rebooking, invoice and missing-room oracles. All 48 checkpoint revisions passed at 50, 100 and 200 KB resident and after restart. Each successful incremental build was checked against a clean IR generation and a fresh executable. The final manifest contained 201,267 source bytes and 85 units. [Timing and object evidence](../../tests/on_demand/llvm_patterns/middleware_stage2_dev002.json).

| Edit at 201 KB | Objects | Resident | Restart |
| --- | ---: | ---: | ---: |
| Cold | 85 | 724 ms | 710 ms |
| Unchanged | 0 | 97 ms | 174 ms |
| Supplier private rate | 1 | 223 ms | 471 ms |
| Shared refund method body | 1 | 226 ms | 494 ms |
| Nested Stay layout | 6 | 392 ms | 619 ms |
| Repair signature and caller | 2 | 244 ms | 618 ms |
| Cancellation policy case value | 79 | 512 ms | 727 ms |

These are single observations with the checkpoint runner's development flags. It starts a native driver per transaction. A rejected signature edit preserved both published state files and the previous executable in both modes.

Application record vectors reuse the runtime's contiguous vector storage. Record hashes use its associative slots and lookup index. Type descriptors describe how to copy, relocate and destroy the inline record at an element slot. Bounded vector iteration shares one source selection, output binding and advance sequence with middleware C++. An ASan/UBSan run initially diagnosed an incompatible function pointer for string-key rehashing. The callback now takes the exact erased pointer type of the runtime descriptor. The rerun covered all 85 application IR units and both private native bridges and passed the default booking scenario with leak detection. The prebuilt runtime archive was reused. [Sanitizer runner](../../tests/on_demand/llvm_patterns/middleware_sanitize.py).

## Stage 3 collection fields

Fresh LLVM can now initialize, copy, move and destroy embedded native vectors. A cross-file itinerary test appends to a by-value copy and verifies both original and returned string vectors. A second test inserts a room into a class-owned record hash, checks membership, reads the record, removes its key and checks absence. Both cases run in the focused vector suite on dev002. Field writes retain the selected owner through the operation. Record hash lookup and removal share one collision probe.

The inventory calendar now uses the runtime's published integer-keyed hash. An indexed increment or decrement selects one checked slot. The cross-file regression deletes the first physical entry and verifies that bounded iteration still reaches both remaining entries. A missing-key update preserves earlier output, exits with status 1 and reports the runtime error. Record-hash traversal also checks that appending during iteration respects the initial physical limit and editing a by-value output leaves the entry intact. Both native and record hashes use the shared middleware iteration sequence.

## Stage 3 executable and rebuilds on dev002

A converted interface value carries its owning pointer and a borrowed immutable method table. The implementing class publishes that table in its own unit. The caller retains the selected receiver through argument evaluation, checks its presence and calls the selected slot. Other concrete class allocations keep their original layout. Cross-file tests dispatch two methods on two implementations, replace the receiver during argument evaluation and exercise unwinding. The five-file and regular 800,169-byte matrices include resident and restarted runs. Every successful revision matches fresh output. Incompatible interface edits preserve the previous executable.

| Stage 3 at -O2, eight workers | Fresh LLVM | Middleware C++ |
| --- | ---: | ---: |
| Cold application, resident | 4.132 s | 4.797 s |
| Five body edits, resident | 420 ms, 5 objects | 443 ms, 5 objects |
| Five body edits after restart | 1.368 s, 5 objects | 2.062 s, 5 objects |
| Supplier body, resident | 358 ms, 1 object | 205 ms, 1 object |
| Insert a NightlyStock field | 451 objects | 454 objects |
| Repair the interface signature and its consumers | 4 objects | 7 objects |

The real five-file patch, applied independently to the clean baseline, rebuilt five objects and linked once in each backend and mode. Before the lookup optimization it took 434/451 ms resident and 1.427/2.047 s restarted (LLVM/C++). These are single compile observations. [Full matrix](../../tests/on_demand/llvm_patterns/middleware_stage3_dev002.json) and [independent patch](../../tests/on_demand/llvm_patterns/middleware_stage3_five_dev002.json).

Four hot lookup sites copied an entire record hash to evaluate a string key made from an integer local. Formatting this built-in value cannot replace the collection. Borrowing its storage removed both copy sites in pricing and one each in inventory and reconciliation. In alternating dev002 runs the batch median fell from 10.398 to 2.751 ms (21 observations per executable, identical bytes). On the full checkpoint matrix the fresh and C++ resident batch medians were 3.18 and 2.89 ms. Measurements include process startup. [Paired lookup experiment](../../tests/on_demand/llvm_patterns/middleware_stage3_key_dev002.json).

The separate collection scenario passes by-value snapshots, receiver/key single evaluation and bounded traversal with mutation on both backends. Its sanitized fresh LLVM run instruments application modules and both fresh bridges, reuses the runtime archive, and checks that a failed increment left the native hash unchanged.

## First full Stage 4 execution

Fresh LLVM and middleware C++ passed the Stage 4 executable oracle for startup, 30,000 booking cycles and the full 937-operator annual audit. Eleven randomized-order measured runs at -O2 gave 21.075/13.162 ms for booking cycles, 2.384/2.032 ms for the audit and 0.962/0.942 ms for startup (fresh LLVM/middleware C++). The cycle test exercises application hashes, record vectors and checked invoice changes. [Raw observations](../../tests/on_demand/llvm_patterns/middleware_stage4_execution_dev002.json).

The complete 3,205,624-byte build and edit matrix passed all 28 cases across both modes and backends. Fresh LLVM built 988 cold objects; C++ built 989. Both rebuilt one supplier object for a private change, five for five supplier edits, zero for a no-op, and two for signature repair. They preserved the executable after rejection. A five-supplier resident edit took 599 ms fresh and 492 ms middleware C++; after restart it took 826 ms and 10.19 s. The LLVM restarted runner can project body-only preparation, while the C++ test runner pays its full publication cost for this case. [Rebuilds and phase observations](../../tests/on_demand/llvm_patterns/middleware_stage4_dev002.json).

A separate three-way -O2 comparison now exercises both C++ paths and fresh LLVM on the same project. Fresh LLVM can borrow the record vector when the key is a scalar field of a local inline record. Twenty-one measured rounds gave 13.086 ms current C++, 13.228 ms middleware C++, and 17.122 ms fresh LLVM for the 30,000 cycles. Audit times were 2.082/2.073/2.395 ms respectively. The 31% fresh execution gap against current C++ remains open. [Three-way observations](../../tests/on_demand/llvm_patterns/middleware_stage4_three_way_dev002.json).

On dev002 the nested layout edit rebuilt six objects in each backend, both resident and after restart. Editing the invoice report rebuilt one in each backend. Changing the invoice item layout rebuilt four fresh LLVM objects and five middleware C++ objects in both modes. Every subsequent no-op skipped compiling and linking. [Layout observations](../../tests/on_demand/llvm_patterns/middleware_stage4_layout_dev002.json) and [invoice observations](../../tests/on_demand/llvm_patterns/middleware_stage4_invoice_dev002.json).

Fresh LLVM emits the AccountContact CSV writer. The nullable regression covers integer, boolean and string values, a borrowed vector of application owners, and a provider edit followed by a no-op. All ten fresh backend tests passed on dev002 with plan verification. New root-exception throws now use the native language exception, preserve the construction site, and unwind registered live values. On dev002 a heap-backed binary message kept its NUL byte, destructors ran in order D2/D1/D3 through caller and callee, and editing the message after restart rebuilt the provider alone. Strict comparisons of two nullable values use the same prepared equality recipe as current C++. The native two-word exception value now survives copying, field replacement and cross-unit returns. A separate dev002 case throws the saved copy, checks the original binary message, and moves the constructor down one line on disk. After restart only the provider recompiled and the observed line changed from 3 to 4. The exception case completes in 1.63 seconds in isolation. On the full middleware C++ suite 1,215 of 1,224 tests passed, with the same nine known baseline failures.

The next billing probe passes the nullable float field and its CSV formatter, reaching the uint32 ByteCount field in StoredFile.phs at line 70. Fresh LLVM carries float64 parameters and results as double, uses aligned floating slots for reference arguments and fields, and calls the existing checked float division helper. The nullable regression verifies fractional values, a struct copy, a reference mutation, formatting and three revisions on dev002, including a provider-only rebuild and a no-op. All twelve focused fresh tests passed after splitting the cleanup-loop import into its own executable check (0.96 seconds in isolation, 2.57 seconds for the remaining ownership cases). Whole-application LLVM execution remains pending.

## Remaining acceptance work

1. Share selection and sequencing for additional writes, calls, branches and cleanup using prepared operands directly. Keep each backend responsible for its representation.
2. Compare scalar widths, conversions, globals, nullable values, record fields and collection element operations against executable C++ cases, including exceptional cleanup and edits.
3. Exercise the whole 50 KB quote project first, then the 200 KB, 800 KB and 3.2 MB projects with their semantic oracles. Exercise the real billing fixture on fresh LLVM, including runtime module dependencies.
4. Record cold and warm phases, object rebuild sets after resident and restarted edits, and repeated execution and allocation measurements. Require explicit errors for unsupported constructs during migration.

## Execution cases deferred until the optimization goal

* Stage 4 booking cycles append two newly returned PackageInvoiceItem records per cycle. Fresh LLVM executes 60,000 element copies over 30,000 cycles.
* Inside the invoice_item factory, fresh LLVM executes 120,000 string copies in that workload. The optimized Clang caller has no string copy constructor call on that factory path. Its independent timing contribution is unmeasured.

[Profiles, inputs and matched timings](stage4_booking_profile.md).

* The full billing workflow makes 877 more allocations and requests 26,602 more bytes on fresh LLVM than on either C++ backend. The allocation sites have not been attributed. See the whole-billing measurements below.

## Billing selection and data-class construction

The real billing module reached account contact selection, including nullable-string and nullable-integer coalescing and a conditional choice of two nullable fields. The dev002 regression also checks missing and present nullable floats, boolean coalescing in a condition, exact binary string output, a restarted provider edit and a no-op. The bank import then reached ordinary zero-argument construction of the data class App. The existing default allocation path now accepts this prepared form. The data regression checks field defaults independently of explicit named-field construction. All 15 focused fresh LLVM and middleware receiver tests passed on dev002.

The next real fixture diagnostic is the protected bank receipt call in bank_import.phs at line 32. The C++ reference catches the native language exception, copies it into the source binding, and lets other native exception types propagate. Fresh LLVM currently emits cleanup landing pads which resume unwinding. Comparable execution requires handler selection and cleanup of only the scopes being exited before control enters a handler.

Fresh LLVM now handles a single root-language catch without finally. A dev002 cross-file test checks a binary exception message, inner destructor execution before the handler, outer lifetime through the handler, successful fallthrough, and propagation of a native division error with both destructors in order. The restarted caller edit rebuilds one object. The billing probe passed its bank-import protected call and reached the carrier manifest. Its string-keyed hashes of class owners and boolean flags now lower. Executable regressions cover hash snapshots, replacement preserving the identity of the old class instance, shared field mutation, and the difference between a present false flag and an absent key. All 15 focused tests passed after rebuilding the private runtime. The whole billing fixture next reached floating compound assignment at carrier_manifest.phs line 95.

Fresh LLVM now lowers floating local compound arithmetic, including a reference-mutating integer RHS. The regression checks that multiplication uses the destination value captured before the call, that the integer RHS converts to float, and that both freight-style ternary choices produce the expected numbers. Ternary_Walk visits prepared arms and their conversions in ordinary middleware C++ expressions and full fresh LLVM ternaries. The backends construct their own C++ expressions or LLVM branches. All ten targeted C++ ternary tests passed separately on current C++ and middleware C++ on dev002. The fresh nullable test passed after integration, and the 15-test focused suite passed after adding null checks on projected owner fields. The next billing diagnostic is the integer-keyed hash of DeliveryRejection owners at carrier_manifest.phs line 157.

The shipping workflow now supplies an integer-keyed hash of owned rejection records. Keys retain their signed integer representation in the runtime table and its generated descriptor distinguishes the key type across modules. The regression exercises negative keys, membership, replacement, independent hash copies, alias identity, deletion and keyed iteration. The same record-map scenario ran on current C++, middleware C++ and fresh LLVM on dev002, returning 8 with the exact expected bytes. Additional fresh checks cover signed decimal substring casts in contract dates, truncating a float for indexed prices, present false flags on integer keys, signed attempt counts on string keys and the prepared owner conversion when inserting into a typed collection. The final focused run passed 15/15. Whole billing emission now reaches the indexed compound operation in document_adjustments.phs at line 84.

## Whole billing on all three backends

On dev002 all three executables returned 0 and printed exactly `Billing workflows passed.\n` with empty stderr for every measured revision. The final emission gaps were indexed integer compound assignment and numeric property compound assignment. Focused cases snapshot the old value before a reference-mutating RHS, report a bounds failure after an RHS removes a vector element, and keep a replaced field receiver alive through write-back. All 15 focused tests passed.

| Build at -O2 with eight workers | Current C++ | Middleware C++ | Fresh LLVM |
| --- | ---: | ---: | ---: |
| Cold | 13.562 s | 13.606 s | 6.308 s |
| Resident five-file edit | 1.401 s | 1.458 s | 0.848 s |
| Resident revert | 1.461 s | 1.417 s | 0.740 s |
| Edit after restart | 3.099 s | 3.306 s | 1.978 s |
| No-op after restart edit | 143 ms | 155 ms | 53 ms |

Each build time is one end-to-end observation. All builds used the same generated input model and five-file patch, with independent application output and a prebuilt runtime. C++ compiled 233 cold objects and LLVM 232. Each edit compiled five objects. The LLVM runner verifies the exact source-unit set and a single link, and checks that the no-op skips linking. The C++ runner counts changed objects using file timestamps. [Fresh LLVM build reports](../../tests/on_demand/llvm_patterns/middleware_billing_fresh_dev002.json) · [C++ reports, execution samples and Memcheck logs](../../tests/on_demand/llvm_patterns/middleware_billing_comparison_dev002.json).

Whole-process medians across 101 randomized blocks after nine warmups, pinned to CPU 4, were 1.650 ms current C++, 1.649 ms middleware C++ and 1.606 ms fresh LLVM. Each runtime check compared exact output and exit status. Memcheck counted 2,887 allocations and 201,263 allocated bytes on each C++ path and 3,764 allocations and 227,865 bytes on LLVM. Each executable left 16 bytes reachable, with zero lost bytes and zero reported errors. The fresh executable also passed with leak detection enabled, sanitizer-instrumented native bridges and the normal runtime archive. This run does not establish sanitizer coverage of every access in the emitted LLVM IR.

## Short ternary selection and full-suite comparison

Fresh LLVM now uses the same prepared ternary-arm traversal as middleware C++ for a scalar short ternary with an identity-converted true arm. LLVM captures the scalar once. The true edge reads that captured value and only the false edge evaluates the fallback. The flow regression checks a negative integer and zero, returned values from both branches and exactly three side-effecting calls across the two selections. The resident provider edit and restarted no-op still reuse the expected objects.

With the billing test environment, both full selector runs passed 1,213 of 1,227 tests with exactly the same 14 failing names. One failure came from the LLVM PHP style check. After correcting that check's findings, all 16 focused fresh LLVM, middleware receiver and style tests passed on dev002. The two full selector runs using the ordinary preset environment are measured separately.

Both C++ selectors and fresh LLVM now run the same binary-string condition probe. A one-byte NUL is true, the ASCII digit zero and the empty string are false, and a short ternary preserves its heap-backed left result including the embedded NUL. The exact trace LLLLLR counts five left evaluations and one selected fallback. Fresh LLVM registers the saved string through the branch and releases it after the result is initialized or during unwinding. The provider edit and restarted failing edit each rebuilt only the provider. [Shared probe](../../compiler/tests/string_selection_case.py).

Running the ordinary preset without the dev002 toolchain environment failed 1,080 tests on each selector. The native worker and standalone native tests reported that the loader could not find libc++.so.1. Those results do not measure backend parity. Use the dev002 toolchain environment for this checkout.

## Prepared argument defaults in the shared call path

Both experimental emitters select an explicit argument and its prepared conversion together. An omitted ordinary parameter uses its declaration default and conversion. An omitted data field uses its initializer and field conversion, or asks the backend for default construction. The helper borrows prepared nodes. C++ and LLVM still choose temporaries, addresses and the native call representation. The same selection applies to checked receiver calls.

The C++ named-call oracle now runs directly on fresh LLVM too. On dev002 all ten revisions passed separately with PHP, C++ and JS syntax (30 revision checks), including effectful arguments supplied in reverse formal order, a skipped optional parameter, duplicate and missing argument diagnostics, a parameter rename, preservation of the last executable after rejection and reuse of the positional caller on repair. The focused matcher, default, ownership and style run passed 19/19. [Shared executable oracle](../../compiler/tests/named_arguments_native.py) · [LLVM entry point](../../compiler/tests/llvm_fresh_named_calls.py).

The preceding full runs passed 1,214/1,227 on both C++ selectors with identical failing test names. Three of the failures passed on rerun after putting the configured libc++ compiler wrapper first on PATH. The launcher failure was a real fixture mismatch: the translated help omitted the three LLVM commands already published by the PHP launcher. The updated launcher passes the native help comparison. Run both complete selectors with the corrected PATH for the comparable result.

## Whole-suite baseline and named methods

With the configured compiler wrapper on PATH, each C++ selector passed 1,227/1,235 tests after the named-call additions. The eight failing tests all reproduced on a separate clean checkout of commit 67abd87e8a2b, configured and built on dev002. They exercise generator publication, providers and frozen artifacts. [Counts and exact test names](../../tests/on_demand/llvm_patterns/middleware_ctest_dev002.json).

The C++ reference method oracle also passes on fresh LLVM for PHP, C++, JS and Python syntax, including caller repair after a parameter rename. The PHP case also switches to a virtual declaration, diagnoses unstable reference arguments and exercises an interface call. A distinct regression changes a default heap string with an embedded NUL while resident, then changes a default boolean after restart. Each change rebuilds only the source unit that omits those arguments, and the next no-op skips linking. Default expressions belong to the call site. A callee signature now describes its parameter transport independently of the default expression's syntax.

An inline struct containing an integer and heap string can also declare ordinary instance methods on fresh LLVM. A named argument mutates a by-value copy and a default argument mutates the original local. The executable verifies both integer values and the original string bytes. User-defined struct construction and destruction still need separate lifetime rules.

Fresh LLVM also publishes each prepared static method instance from its declaring file. The native symbol includes the called type. An expression qualifier is evaluated and discarded before the first argument. In the shared C++/LLVM test a returned Ticket is destroyed before the named argument executes (QDA8), and a throwing qualifier skips the argument (QF). Removing the call and reintroducing it after restart preserves behavior.

The billing rerun maps Ninja's compilation database and log back to the compiler's published source manifest. On all three backends, each edit compiled exactly carrier_manifest, contract_calendar, milestone_billing, remittance and returns and linked once. Each no-op compiled zero objects and skipped linking. The complete workflow passed at every revision. [Exact source lists, link counts and single-run end-to-end times on dev002](../../tests/on_demand/llvm_patterns/middleware_billing_binding_dev002.json).

## Inline construction and breadth of fresh LLVM coverage

Fresh LLVM stages inline struct constructor operands in written order, initializes member storage and field literals, then invokes the prepared constructor on that storage. An argument failure destroys completed argument temporaries. A failure in the constructor destroys initialized fields and then its arguments. The shared regression checks the exact trace and a heap string containing NUL on success. A restarted argument failure and a resident failure inside the body both rebuild main alone. Current C++, middleware C++ and fresh LLVM passed on dev002. All five fresh revisions, including contextual inline and shared data construction, also passed Memcheck with definite, indirect and possible leaks counted as errors. The pre-existing nested constructor matrix passed all nine revisions for each of PHP, C++ and JS syntax. At this checkpoint fresh LLVM diagnosed both user-defined struct destructors and embedded fields requiring a user constructor.

The earlier whole-suite selector comparison ran most LLVM tests with the default LLVM backend. A separate cross-backend inventory ran 338 existing CTest cases that pass the --llvm argument, excluding the dedicated fresh tests, with fresh LLVM and plan verification enabled. The first replay passed 14. Three trait fixtures expected the initializer in the host object, whereas fresh embeds the value at the construction site. Both LLVM backends passed all subsequent trait revisions with the precise backend-specific object checks. Fresh also gained the runtime source-path operation used by PHP file and directory constants. The binary ran through a symlink after relocation and relinked with only the source-root object changed when its relative position changed. The final replay passed 18. All remaining 320 failures report an explicit unsupported source node. All 33 focused fresh, source-path, C++ construction, receiver and style tests passed on dev002. These are counts of multi-revision fixtures, and a failure can occur after earlier revisions passed. The cases overlap across syntax flavors and do not estimate a percentage of the language implemented. Keep the representative billing and Stage 1–4 results separate from this measure. [Per-test outcomes and first reported unsupported node](../../tests/on_demand/llvm_patterns/fresh_corpus_dev002.json) · [Runnable inventory](../../tests/on_demand/llvm_patterns/fresh_corpus.py).

## Embedded struct constructors

The [seven-revision fixture](../../compiler/tests/nested_constructor_parity.py) exercises implicit constructors for two embedded structs in separate source units from their consumer. Both C++ paths and fresh LLVM agree on constructor order, the heap string including its embedded NUL, and reverse destruction of the acquired Stamp owners. A throw inside the second constructor produces `S1AS2BD2D1F`. Copying the containing struct and visiting an empty or populated vector introduces no extra constructor effects. Six fresh revisions also passed Memcheck before the isolated default-only revision was added. User-defined struct destructors remain outside this case.

On dev002 the throwing body edit compiled only `parts`. After restart, restoring the body and changing a default compiled `parts` and `main`. A separate resident edit changed only the embedded constructor's default from 7 to 9. Fresh LLVM compiled only `main`, where the default is materialized. Both construction and destruction printed the new value. The following no-op compiled zero objects and skipped linking. Each subsequent foreach edit compiled only `main`.

## Conditional writes to nullable fields and locals

Both middleware selectors now select a local or instance-field destination before emitting the absent branch of `??=`. The backend owns the branch and its cleanup. On dev002 the [six-revision regression](../../compiler/tests/coalesce_field_native.py) passed under current C++, middleware C++, fresh LLVM and llvm_try1. It checks a present zero, owner replacement during the fallback, a write followed by an exception, successful overwrite after a fallback write, a readonly diagnostic and recovery, and a local heap string containing NUL. The observed field trace was `S0D0RD7E90D90T123D3`. Both LLVM selectors compiled only main for the resident entry edit and again for the restarted string revision. The following no-op compiled zero objects and skipped linking. The fresh suite plus style and controls passed 33/33; the separate middleware C++ checks passed 2/2. Typed collection entries and boxed paths have independent selection and write-back contracts.

## Single-key conditional collection writes

Middleware C++ and fresh LLVM select the writable collection before capturing the key once. A hash miss can insert into the replacement table at the saved key. An absent vector owner can be filled after a fallback replaces the vector. A shortened vector must fail its second bounds check. The clear case printed `I0C0` before `sequence_index_out_of_range`; invalid starting indices never ran the fallback. The instance-field case kept the original holder alive across replacement and printed `0IRD7E90I35D3`. Seven fresh CTest fixtures permanently replay the existing C++ oracles. The fresh suite and current C++ controls passed 45/45, and the middleware C++ controls passed 8/8 on dev002.

The cross-file vector case changed the fallback's returned item's field from 7 to 8. Both LLVM backends rebuilt only model on the resident edit and on its reversal after restart, then skipped compiling and linking on the no-op. The separate hash-field case still stops on a nonempty keyed literal in fresh LLVM. That constructor must evaluate all input pairs before reporting a duplicate. Nested and boxed paths also remain open. [Vector and rebuild fixture](../../compiler/tests/coalesce_vector_native.py) · [Hash selection](../../compiler/tests/coalesce_hash_native.py) · [Instance-field cases](../../compiler/tests/coalesce_collection_field_native.py).

## Typed integer/string hash literals

Both middleware selectors now walk keyed inputs in source order. Fresh LLVM calls the published native hash factory after filling its private typed input. The [cross-file regression](../../compiler/tests/keyed_input_parity.py) exercises all four combinations of integer and string keys and values. With a duplicate heap-backed key containing NUL, all three backends printed `K1V1K2V2V3` before the native `duplicate_initializer_key` error. A separate language exception during value evaluation suppressed the next entry and left the old destination at 42. A later source string edit preserved both independently captured hash values including the NUL.

On dev002 all five fresh runs (the duplicate failure plus four successful revisions) passed Memcheck. The provider body edit and its reversal after restart each compiled only inputs and linked once; the no-op compiled zero objects and skipped linking. Current and middleware C++ passed the same semantic fixture. The fresh suite passed 39/39, including the formerly failing hash-field conditional write. The scalar constructor does not yet cover application-record or boxed inputs.

Deferred performance case: fresh LLVM allocates the private typed input array on the heap even for a one-entry scalar hash literal. The incremental and execution timing contribution has not been measured.

## Application record hash inputs

Fresh LLVM uses the shared key/value walk to capture application record inputs. It prepares the table for the final count and checks duplicates after the last input. The [dev002 regression](../../compiler/tests/keyed_records_parity.py) compared both C++ selectors and fresh LLVM. A later input mutated the source record from 1 to 9, while the first entry retained 1 and the original embedded-NUL string. An owner stored in a string-keyed hash retained shared identity. A failure during input evaluation destroyed the two completed owners in reverse order and left the old destination usable. The duplicate-key path produced `KC1KC2C3D1D3D2` and the native duplicate diagnostic on all three paths. Five fresh runs passed Memcheck. The provider body edit and its restarted reversal each compiled model alone; the no-op skipped compiling and linking. The dedicated fresh suite plus style passed 41/41.

The independent 338-case inherited LLVM replay now passes 29, up from 18 at its previous checkpoint. All 309 remaining failures reported an unsupported AST node. This cumulative comparison includes preceding conditional-write and scalar hash changes. Eleven fixtures turned green and none regressed. [dev002 changes against the saved per-test baseline](../../tests/on_demand/llvm_patterns/fresh_corpus_record_input_dev002.json). Custom struct destructors, unsupported record layouts and boxed hash inputs remain outside the verified record-literal surface.

## Rethrow from nested root exception handlers

Both C++ and fresh LLVM now use the nearest lexical catch to identify a bare rethrow. The fresh handler retains its original exception independently of the source binding. The [four-revision test](../../compiler/tests/root_rethrow_parity.py) reassigns both outer and inner catch variables. Bare rethrow in the inner handler delivers the inner original; after that handler finishes, bare rethrow delivers the outer original with line 7 and its embedded NUL. Throwing the reassigned binding delivers the replacement. Returning and both throwing exits release the handler's Tag once before the caller observes delivery.

Current C++ and middleware C++ passed the same byte oracle on dev002. The fresh run compiled only api on the resident provider edit and its restarted reversal; the no-op skipped compiling and linking. All four fresh revisions passed Memcheck. The dedicated fresh suite plus style passed 42/42, and the middleware C++ rethrow, exception and finally controls passed 3/3. Fresh LLVM still diagnoses finally regions. Pending return ownership, replacement by a throwing finalizer, native error propagation and loop transfers across finalizers remain separate obligations.

Deferred execution case: fresh LLVM also retains a separate original exception in a root handler that never rethrows. Its timing contribution is unmeasured.

## Synchronous finally and pending exits

The [dev002 differential](../../compiler/tests/pending_exception_parity.py) exercises fallthrough, a root language exception rethrown from its catch, a native division failure, a finalizer that supplants that failure, nested hash returns and loop transfers. Fresh LLVM captures the native exception across finalizer execution. The source catch accepted the language exception and skipped the division failure. The runtime failure printed `D1ID2O` before `division_by_zero`. A returned hash remained live after its source was cleared. When the outer finalizer threw instead, the pending hash released its Tag before the caller's catch printed the replacement message. The inner loop's break stayed inside the protected region; continue and break targeting the outer loop each ran the finalizer once.

Both C++ paths and fresh LLVM passed the byte oracles. All five fresh runs passed Memcheck. The resident finalizer edit and its restarted reversal each compiled only api and linked once; the subsequent no-op skipped compiling and linking. The fresh suite and style passed 43/43. Suspending finalizers and derived exception handler selection remain open. Deferred cost case: a finalizer body may appear at several lexical exits in the emitted plan. Its size and timing contribution have not been measured.

## Application collection storage methods

The post-finalizer replay passed 31/338 inherited LLVM fixtures, up from 29. Indexed reference parameters and the expression-path arithmetic failure both passed for the first time in this replay. The pending collection-return case reached an unsupported hash clear. Fresh LLVM now supports clear and reserve on record hashes, and clear, reserve, capacity and both compact overloads on record vectors. The runtime uses the existing vector and hash storage operations.

The three dev002 backends agreed on vector capacity after reserve (9), compact (4), clear (still 4 with zero elements), and compact on empty (0). Rebinding a Catalog during its field's reserve argument left the original field at capacity 8 and the new field at 0. Clearing a hash during a finalizer preserved its pending returned copy. The fresh fixtures verified one provider object per resident/restarted edit and no compile or link on the no-op. Both fixtures passed Memcheck before the additional receiver-rebinding assertion; that assertion then passed separately on all three paths. The combined inherited collection-return test now stops on construction of the derived exception Failure at api.phs:7. The test also contains a suspending finalizer. [Collection fixture](../../compiler/tests/keyed_records_parity.py) · [Pending return fixture](../../compiler/tests/pending_exception_parity.py).

## Derived exceptions across source units

Fresh LLVM now carries the source creation site and the application owner together when a direct subclass of Exception is returned as the root type. The dev002 fixture constructs a Failure in api and throws it from main. A handler for an unrelated type misses, the outer Failure handler reads its application field (17) and its inherited message (Exception), and the destructor runs once. A root exception skips the Failure arm and reaches the root handler. Calling get_line on an empty derived receiver raises ownership_empty_access on all three backends.

Current C++, middleware C++ and fresh LLVM passed the byte oracles. All four fresh revisions of the cross-file case passed Memcheck. The provider edit and its restarted reversal each compiled api alone and linked once. The no-op skipped compiling and linking. The 42 fresh checks and compiler style passed on dev002. The inherited collection-finally-return fixture now reaches the async function declaration at api.phs:18. Suspending handlers and layouts with an application-defined base remain outside this checkpoint. [Executable fixture](../../compiler/tests/root_rethrow_parity.py).

Deferred execution case: a typed catch following a missed sibling catch checks the dynamic exception type again. The fixture verifies handler selection and cleanup. The individual cost has not been measured.

Both emitters use the same middleware walk for handler order and the terminal root arm. Each emitter owns its handler binding, branch and cleanup instructions. Replaying all 338 inherited LLVM fixtures after adding derived exceptions produced 31 passes; every remaining fixture stopped at an explicit unsupported source node.

## Owned conditional values and collection returns

On dev002 a ternary returning a two-element vector local or a factory's reserved vector initially gave capacities 2:1 on fresh LLVM and 2:12 on current C++. The capacity loss occurred when the factory returned its own local. Both C++ selectors and fresh LLVM now produce 2:12. A separate protected return leaves the original at capacity 9 for its finalizer to observe and clear; the returned one-element copy remains usable. Returning a reference parameter as a collection value leaves its caller's storage independent.

The three backends also agreed on a selected shared handle's identity and destructor order, an independent struct result with a heap-backed embedded-NUL string, an unselected throwing arm, and single evaluation of an optional shared handle in Elvis and coalescing expressions. A present nullable integer zero skips the fallback. Two absent nullable integers destroy a live application object before reporting coalesce_selected_branch_has_no_usable_value_domain. Current preparation admits homogeneous nullable pairs only for int; it rejected the attempted string pair on both C++ and fresh LLVM. The broader scalar contract and other carrier families remain open.

All five fresh executions passed Memcheck. The provider capacity edit and its restarted reversal each compiled api alone and linked once. The no-op compiled zero objects and skipped linking. The fresh suite and style passed 44/44. [Permanent differential](../../compiler/tests/owned_ternary_parity.py).

The full inherited replay passed 33/338, up from 31. Only compiler_llvm_expression_path_wrapper_coalesce and compiler_llvm_expression_path_handle_coalesce changed outcome. Both passed. Each of the remaining 305 cases reported an unsupported source node.

## Byte-string and nullable switch subjects

Fresh LLVM executed the production escape decoder against its independent table for all 256 byte values in both flavor modes. The cross-file control distinguishes a named embedded-NUL label from a longer string with the same prefix, the empty string and a one-byte prefix. The subject runs once even with zero arms. Clause-local destruction precedes fallthrough, including fallthrough into a default in the middle. Absent nullable strings and integers skip the ordinary labels, whereas present empty bytes and zero match them. A named uint32 constant at 4294967295 matches across files. Both C++ selectors, llvm_try1 and fresh LLVM passed the byte oracles on dev002. [Permanent switch tests](../../compiler/tests/escape_selection_native.py).

The resident body edit and its restarted reversal each compiled api alone and linked once. The no-op compiled zero objects and skipped linking. The production decoder and all four fresh revisions passed Memcheck. The dedicated fresh suite and style passed 44/44. The inherited replay after byte and nullable dispatch, before adding uint32, improved from 33/338 to 35/338. Only compiler_llvm_escape_selection and compiler_llvm_string_control_returns changed outcome. Both passed. The other 303 fixtures reported unsupported nodes.

Deferred execution case: a byte-string switch with a late match compares the subject against preceding labels. This checkpoint verifies its results and lifetimes. Its timing contribution is unmeasured.

## Match guards, selected values and predicate lifetimes

Fresh LLVM and C++ share the ordered walk for tested match arms. Fresh LLVM reuses switch dispatch for constant labels. The dev002 fixture covers guard order, subject receivers with observable destructors, two byte labels selecting one result, an embedded NUL in that result, nullable absence selecting a throwing default written first, and a directly returned selected vector retaining capacity 12.

The initial fresh trace printed D1A4 for an echoed ternary with an ordinary predicate call. Both C++ paths printed A4D1: the predicate's argument remained alive through printing. The corrected trace agrees on both normal and exceptional exits. When the selected arm throws, the trace is FD7caught: the argument is destroyed after the arm starts and before the handler runs. A match guard releases its argument before evaluating the next guard or result.

Current C++, middleware C++, llvm_try1 and fresh LLVM passed the byte oracles on dev002. All four fresh revisions passed Memcheck. The provider edit and restarted reversal each compiled ops alone and linked once. The no-op compiled zero objects and skipped linking. The fresh suite and style passed 44/44. The inherited replay reached 36/338; only compiler_llvm_selection_owner_lifetime changed outcome, from failing to passing. The remaining 302 fixtures reported unsupported nodes. [Executable trace](../../compiler/tests/selection_owner_lifetime.py).

## Nullsafe member runs on shared application owners

Fresh LLVM captures the guarded receiver once, tests presence, and lowers the selected field, method or indexed suffix on the present edge. A missing receiver skips method arguments and index keys. The guard keeps the original allocation live through the selected operation, including exceptional exits. The dev002 controls exercised named arguments in written order, chains mixing ordinary and guarded hops, empty intermediate receivers, discarded void calls and checked scalar vector/hash reads.

The first indexed replacement run printed D7KR7D9; the two C++ paths printed KD7R7D9. Copying the collection prematurely released the field's owner. The two emitters now share the decision identifying an indexed field within the guarded run. The extended control separately replaces the owner, edits the selected collection in place, and throws while replacing the owner. All three paths produce KD7R7U6FD6XD4. The element read sees the in-place update, and the original owner is released between the throwing key and the outer catch. All four fresh revisions passed Memcheck. The provider edit and restarted reversal each compiled api alone and linked once. The no-op compiled zero objects and skipped linking. [Indexed lifetime test](../../compiler/tests/php_nullsafe_call.py).

The expanded fresh suite and style passed 48/48. Suspending access, nullable enum receivers, nested collection layouts and callable-valued fields still have independent coverage gaps.

The inherited replay reached 43/338, up from 36, with seven newly passing fixtures and zero previously passing fixtures lost. Of the 295 outstanding cases, 294 stop at unsupported syntax. The member_argument_lifetime fixture now executes and exposes a separate destructor-order mismatch in its first ordinary argument case: FDO instead of FOD. The remaining bytes match the oracle. This case is still failing.

## Temporary receiver of a direct nullable field argument

For `opt(fresh()?->n)`, fresh LLVM now keeps the temporary owner through the sole by-value argument's call. All four selectors on dev002 printed FOD on success and FTDC on a throwing callee. The latter observes destruction after entering the callee and before entering the catch. Coalescing and staging before an effectful second argument retained their existing traces. The restarted initializer edit rebuilt only ops, and the no-op skipped compilation and linking. [Differential fixture](../../compiler/tests/member_argument_lifetime.py).

The full inherited replay on dev002 reached **44/338**. Only this fixture changed outcome. The largest remaining groups by first rejected node are parameter declarations (76), record declarations (61), and instance fields (54).

## Prepared kinds and parameter coverage

The inherited replay now captures the compiler's prepared type at the first rejected parameter, local or field. Among the 76 parameter failures, 15 first encounter dynamic, nine RecordDecl|TraitDecl, eight mixed, seven uint8 and six Base&Readable. The same replay found 11 first failures at dynamic locals and three at dynamic fields. A single fixture can exercise more features after its first unsupported operation.

Fresh LLVM now consumes the known boolean answer on a prepared kind predicate and evaluates its operand once. On dev002 both C++ selectors and fresh LLVM printed I1I2V34FC. The calls returning an integer or vector each ran at their written site, and the throwing call entered the source handler even though its static kind would have answered false. All three fresh revisions passed Memcheck. The provider edit after restart compiled ops alone; the no-op skipped linking. The focused run passed 49/49. The inherited replay remained at 44/338. Dynamic and mixed still need runtime kind observation. [Differential fixture](../../compiler/tests/known_kind_parity.py).

## Boxed inputs, kind tests and contextual missing keys

Fresh LLVM transports mixed and dynamic parameters and results through native value slots. The bridge checks both 24-byte layouts at compile time. Ordinary list inputs in C++ and fresh LLVM share the middleware walk for prepared elements and conversions. Both runtime families preserve the distinction between an absent entry and a stored null. A PHP key-expression test replaces its source local while probing the original receiver. A separate write test replaces the local while evaluating the RHS and observes the store on the replacement.

On dev002 all six runtime kind predicates agreed with current C++ for null, false, zero, floating zero, text and an empty collection through C++ and JS syntax. The boxed input fixture also checks partial-list cleanup on a throwing element, string-key normalization, and cross-file returns. Four fresh revisions passed Memcheck. The resident provider edit and restarted reverse edit compiled only ops and linked once each. The no-op compiled zero objects and skipped linking. An out-of-range key printed K and failed before the RHS ran.

The 52 focused checks passed. The inherited replay reached 48/338 with four new passes and zero regressions. These were general mixed predicates and missing-key fixtures in PHP, C++ and JS syntax. Nested mutations, value extraction and boxed arithmetic remain open. [Boxed input fixture](../../compiler/tests/boxed_input_parity.py) · [Missing-key fixture](../../compiler/tests/undefined_key_native.py).

## Boxed reads and scalar destinations

Fresh LLVM takes the extraction operation from the prepared destination type and conversion context. The bridge generator emits the expression supplied by the same runtime publication used for C++. This preserves the difference between typed destinations, assignments and explicit casts even when a boolean and an integer share a machine-word transport. Indexed reads use the source runtime's key normalization. Python reads use the Python runtime operation and capture the receiver before evaluating the key.

On dev002 both C++ selectors and fresh LLVM passed the boxed input fixture. It reads through integer and string keys, passes a boxed string across a function boundary, and compares exact output containing embedded NULs. A named dynamic property produced the three bytes 5a 00 4b. A typed integer destination receiving a container printed P before failing with boxed_scalar_kind. A Python key that rebound its source local printed K once, observed 7 in the selected container and left 9 in the replacement.

All four fresh PHP revisions passed Memcheck. The provider edit while resident and its restarted reversal each compiled only ops and linked once. The no-op compiled zero objects and skipped linking. The focused run passed 51/51. The inherited replay reached 50/338 with two new passes (CLI environment and expression-path predicate after write) and zero prior passes lost. Keyed boxed literals and nested writes remain open. [Executable checks](../../compiler/tests/boxed_input_parity.py).

## Keyed boxed literals and nested writes

C++ and fresh LLVM now use the same middleware walk to identify the writable root and the ordered intermediate keys in a boxed path. Fresh LLVM captures the root and evaluates keys once. A conditional store checks the selected entry before running the fallback, then resolves the captured keys against the current root before storing. Mixed children publish their changes back through the parents in reverse order. Dynamic children retain the runtime's shared-container semantics. In the differential fixture, assigning 5 to a nested entry left the separately held mixed child at 1 and changed the dynamic child to 5.

Fresh LLVM also consumes the prepared keyed-literal walk. PHP-style inputs normalize each key before evaluating its value and call the published factory after collecting the inputs. A duplicate-key case printed KVVV before both C++ and fresh LLVM diagnosed duplicate_initializer_key. The four fresh PHP revisions passed Memcheck, including a throw during keyed-value construction. A resident provider edit and restarted reverse edit each rebuilt ops alone and linked once. The no-op skipped compilation and linking.

On dev002 the focused suite passed 67/67. The original 338-case replay reached 67 passing, up from 50, with zero previously passing cases lost. Eight gains cover conditional writes on local, field and nested boxed values. The remaining nine cover computed nested stores and appends, missing intermediate keys, and mixed reads. Compound arithmetic and increment/decrement on nested paths remain outstanding. [Conditional-path fixture](../../compiler/tests/coalesce_boxed_path_native.py) · [Shared-input and failure fixture](../../compiler/tests/boxed_input_parity.py).

## Compound writes through boxed paths

Fresh LLVM snapshots the selected value before evaluating the RHS, then resolves the captured keys against the current root and checks the leaf again before publishing the result. In the dynamic replacement case the original leaf stayed at 4 and its replacement received 7, even though its value before write-back was 99. A missing leaf failed before the RHS ran. Removing the leaf during the RHS failed after its side effect. The shared input fixture also throws during the RHS with both mixed and dynamic containers and verifies the previous value survives.

On dev002 all 11 focused tests passed. The inherited replay reached 81/338, with 14 new passes and zero regressions against the previous 67. The extended input fixture passed on current C++, C++ via middleware and fresh LLVM. Four fresh revisions passed Memcheck. The resident and restarted provider edits each rebuilt only ops and linked once. The no-op compiled zero objects and skipped linking. [Compound mutation cases](../../compiler/tests/dynamic_arrow.py) · [Cleanup and rebuild checks](../../compiler/tests/boxed_input_parity.py).

## Weak fields in application records

A fresh LLVM record can now embed a weak application handle. Its field uses the same pointer representation, weak retain and weak drop as a standalone observer. An is_empty call compares the observer's control pointer with null. This keeps an expired observer distinguishable from a default-initialized observer even though neither can acquire its payload.

The shared dev002 fixture passed on current C++, C++ via middleware, and fresh LLVM. It passes and returns the containing record by value, replaces the original field, and acquires through the copy. The temporary payload's destructor ran first, followed by two reads of the original payload, then its destructor. All four fresh revisions passed Memcheck. The provider body edit and its restarted reversal each compiled only the provider and linked once. The no-op skipped both. The full inherited corpus still passes 81/338. The inherited static-expression case advances past its weak field and stops at the derived record. [Weak-field differential fixture](../../compiler/tests/weak_field_parity.py).

## Single-base storage and owning views

Fresh LLVM embeds the base record as its first member. Inherited methods receive the address of their declaring subobject. A strong base view carries the same allocation pointer and cleanup responsibility as the concrete owner. Both C++ emitters and fresh LLVM select the prepared leading constructor initializer through the middleware. Authored base constructors, base destructor chaining and virtual overrides remain separate implementation work.

The three-level differential case exercises two private fields named id, a mutable inherited string, owner identity and destruction through a base view. On dev002 current C++, C++ via middleware and fresh LLVM produced identical bytes. Adding a field before the base string and editing its default rebuilt base, child and main and linked once. Reversing the edit after restart rebuilt the same objects and linked once. The no-op rebuilt zero objects and skipped linking. Four fresh revisions passed Memcheck.

All 52 fresh-specific and style checks passed. The inherited replay reached 91/338, with ten new passes and zero regressions. Staged ownership, static calls through expressions and trait fields passed in all three syntax flavors. The tenth gain was the translated callable signatures fixture. [Base layout and rebuild fixture](../../compiler/tests/base_layout_parity.py).

## Authored and inherited base constructors

Fresh LLVM emits member initialization in the authored constructor's unit. The shared argument walk selects the effective base operands and their defaults. An inherited constructor receives its declaring subobject, then each derived level initializes its own members in order. A base constructor that throws skips all derived initialization.

Current C++, C++ via middleware, and fresh LLVM agreed on the exact output from a three-level construction, a throwing base, and an implicit call with a default argument. The failure printed ABDstop: argument evaluation, base body, destruction of its acquired payload, then the catch. All four fresh revisions passed Memcheck. A child body edit and its restarted reversal each compiled only child and linked once. The no-op compiled zero objects and skipped linking. In the existing nested constructor fixture, changing an embedded constructor's default now recompiles the containing constructor provider (host). The application entry object remains reusable.

The dev002 focused run passed 54/54. The inherited replay reached 95/338, with four new passes and zero regressions. The gains were readonly constructors and required fields in PHP, C++ and JS syntax. Variadic constructors, base destructor chaining and virtual overrides remain open. [Base constructor differential fixture](../../compiler/tests/base_constructor_parity.py) · [Nested defaults and rebuilds](../../compiler/tests/nested_constructor_parity.py).

## Base destructor chaining for class owners

When an immediate base has an authored destructor, fresh LLVM reserves an eight-byte field in the derived payload. It starts at zero and is set after the base finishes construction and before derived member construction. Cleanup visits derived members in reverse declaration order, then calls the base provider with the saved construction state. Each provider calls its own destructor body only for a completed subobject and cleans up its own members. This also handles a completed base inside a partially constructed child.

On dev002 all three selectors agreed on failure in the base constructor, failure in the child constructor, and destruction of a fully constructed three-level hierarchy. When the base threw, its held object was released and its own destructor body was skipped. When the child threw after the base completed, the base destructor ran before its held object was released. All six fresh revisions passed Memcheck. The child body edit and restarted reversal each compiled only child. Removing the protected base destructor and restoring it after restart each compiled base, child and main. Each change linked once and the no-op skipped linking. The 53 fresh-specific and style checks passed. The inherited replay kept the same 95/338 passing cases. [Constructor and destructor fixture](../../compiler/tests/base_constructor_parity.py).

## Python comparison chains

The middleware visits each written operand once and carries its unconverted value into the next link. Each backend emits the conditional edge before the next operand. Fresh LLVM handles signed integer, boolean, binary64 and string comparisons in this walk. For mixed numeric links it converts the saved operand separately for each comparison. Fresh LLVM still needs membership and boxed comparisons for the full projected-membership fixture.

Current C++ and C++ via middleware both passed the existing Python comparison-chain matrix with PHP, C++ and JS providers on dev002. Both also matched fresh LLVM on a permanent fixture covering a rebound middle local, temporary record destructor order, early exit, mixed numeric comparisons, heap-backed strings and a throwing final operand. All four fresh revisions passed Memcheck. The provider body edit and restarted reverse edit each compiled only ops and linked once. The no-op skipped compilation and linking. All 54 tests in the focused fresh/middleware run passed, as did compiler style. The inherited replay kept the same 95/338 passing cases. [Differential fixture](../../compiler/tests/comparison_chain_parity.py).

## Python boxed equality and tuple construction

Fresh LLVM now applies the runtime's Python equality operation to mixed and dynamic values, including scalar peers. Each chained comparison can box the previously captured operand for its own comparison. Tuple literals use the same prepared element walk as C++. Fresh LLVM snapshots each converted element before its successor and cleans up all captured elements on failure.

On dev002 all three selectors agreed on nested mapping equality, tuple versus list inequality, numeric and boolean peers, projected owners' destructor order and a skipped throwing operand. Two independent 260-level containers printed P, then failed with the published recursive comparison diagnostic. Four fresh revisions passed Memcheck, including a throw during tuple construction after a heap-backed string. The provider body edit and its restarted reversal each compiled only ops and linked once. The no-op skipped both. All 54 focused checks passed, along with compiler style. The 338-case inherited replay retained exactly its previous 95 passes. Membership remains a separate lowering gap. [Differential fixture](../../compiler/tests/comparison_chain_parity.py).

## Projected Python membership

The dev002 projected membership fixture now covers typed vector membership, exact integer versus floating-point comparison, boxed containers and projected owner cleanup through a throwing ternary arm. Four fresh revisions passed Memcheck. The inherited replay reached 96 passes out of 338. [Membership fixture](../../compiler/tests/projected_membership.py).

Current C++, middleware C++ and fresh LLVM also agree on a disjoint vector membership test. An owned needle and a projected collection both execute even when their types rule out a match. The owner destructors ran in the same order on all three paths. Null against an integer vector and an integer against a string vector returned false. The expanded fixture passed all four fresh revisions under Memcheck, including the restarted reversal and no-op.

Fresh LLVM now checks shared-owner vector membership by comparing the stored control pointer at each slot. On dev002 all three selectors accepted an alias, rejected an independently allocated object with identical fields, and distinguished an empty owner slot from a populated slot. A throwing collection operand released the temporary needle before the exception handler ran. Four fresh revisions passed Memcheck. The provider-only edit and restarted reversal each compiled one object, and the final no-op compiled none.

Ordinary membership now shares its operand traversal between middleware C++ and fresh LLVM. The middleware visits the needle and collection once in source order and forwards the prepared capture decision. C++ owns coroutine staging and lambda spelling. LLVM owns slots, branches and unwind cleanup. On dev002 the membership, comparison-chain, Python async and style selection passed all six checks under each C++ selector with fresh LLVM enabled. The Python async case includes an awaited needle in a vector and a direct hash-key test.

## Caller-owned reference results

Fresh LLVM transports a prepared direct reference result as a pointer to the caller's writable slot. The reference result has its own symbol suffix. A value consumer copies from the slot while call operands are still live. Local alias uses already point at the canonical binding from preparation. An alias initialized by a reference call still executes the call once. Final methods and cross-file forwarding use the same result ABI.

The dev002 inherited replay advanced from 96 to 100 passes out of 338 with no previous passes lost. New passes cover reference returns, forwarding, final methods and readonly parameters. The local-alias fixture now reaches a separate failure on a captured lambda. Current C++, middleware C++ and fresh LLVM agreed on scalar and vector aliases and a heap-backed string with an embedded NUL. The string provider edit and restarted reversal rebuilt one object each and the no-op rebuilt zero. Memcheck passed all successful revisions of the scalar/vector and binary-string reference-return tests. [Reference parameter fixture](../../compiler/tests/reference_parameters_native.py).

## Direct lexical closure calls

The C++ and fresh LLVM emitters consume the same prepared capture origins in declaration order. Fresh LLVM captures value snapshots at declaration, passes borrowed slots and the optional receiver to a private per-lambda function, and uses the existing argument, result and unwind paths for its body. The new path covers direct calls of inferred local closures. Passing a closure through an erased callable remains a separate contract.

On dev002 all three selectors agreed on a captured alias to a heap-backed string with an embedded NUL, mutation through a borrowed integer and nested closures borrowing the same receiver. The fixture checks the borrowed integer after a throwing invocation. Both resident and restarted provider edits compiled one object each and the no-op compiled zero. Fresh LLVM passed Memcheck. The inherited replay reached 102/338, adding local aliases and closure reference returns with no lost passes. [Fixture](../../compiler/tests/reference_parameters_native.py).

## Cross-file typed callbacks

Fresh LLVM transports a typed callback as a function pointer. Direct and indirect calls classify value and reference parameters with the same ABI logic. Prepared argument selection comes from the middleware. Taking a named target's address imports its declaration in the consuming unit. Capture-free lambdas use private functions.

On dev002 the inherited replay reached 108/338, with six new passes and zero previous passes lost. These cover aliasing writable callback arguments and source-loader callbacks in PHP, C++ and JS syntax. All six passed again after sharing argument selection. A separate cross-file fixture passed a heap-backed string with an embedded NUL by value, returned its modified copy, verified the original bytes and caught a throwing callback. Current C++, middleware C++ and fresh LLVM agreed. Fresh LLVM passed Memcheck. The provider body edit and its restarted reversal each compiled only the target and linked once. The no-op compiled zero and skipped linking. [Callback fixture](../../compiler/tests/callable_reference_inputs_native.py).

## Scalar vector readers through callbacks

Fresh LLVM uses the published bool and float vector storage. Floating elements pass as binary64. Boolean iteration converts the native one-byte output into a fresh integer word on success. The plan verifier checks the output slot against the vector element representation.

The full dev002 inherited replay advanced from 108 to 110 passes out of 338, adding the C++ and JS syntax count-reader tests with no lost passes. All three backends agreed on keyed boolean iteration and fractional sums when a callback's readonly view and writable argument designate the same vector. The provider edit changed the measured sum, compiled only the target and linked once. Its restarted reversal had the same rebuild scope and the no-op skipped linking. Fresh LLVM passed Memcheck. Python membership also agreed across all three backends for a non-integral floating needle and an integer beyond the binary64 exact range. [Cross-file fixture](../../compiler/tests/callable_reference_inputs_native.py) · [Membership fixture](../../compiler/tests/projected_membership.py).

## Whole-slot reset

Fresh LLVM lowers prepared clean and unset operations through the original binding. Native layouts construct a fresh default before replacement. Record vectors and hashes republish their element descriptor for writes after reset. An owner slot is cleared before releasing its displaced owner.

Current C++, middleware C++ and fresh LLVM agreed on scalar zeroes, string and boxed copies, writes to cleared record collections, nullable absence, weak references and the exact destructor trace when a second owner kept the payload alive. Four fresh revisions passed Memcheck. The provider body edit and restarted reversal each compiled one object and linked once. The no-op compiled zero and skipped linking. The inherited replay kept the same 110/338 passing cases. Its broader clean fixture advanced from the reset statement to unsupported uint8 storage. [Reset fixture](../../compiler/tests/clean_native.py).

## Byte storage across units

On dev002 all three backends agreed on a byte returned across units, a write through a named byte reference, and a vector snapshot of a record containing adjacent byte fields and integer fields. Converting 255 and 0 preserved both values and the adjacent fields. Four fresh LLVM revisions passed Memcheck. The provider edit and restarted reversal each rebuilt one provider object and linked once. The no-op skipped both. For both −1 and 256, all three backends raised the native range error. A destructor read the destination during unwinding and printed its original value, 255. The broader clean fixture now reaches an owned callable initialized from a named function, then cleared and tested with `isset`. This requires the owned callable lifetime contract, including copies of a captured environment. [Fixture](../../compiler/tests/clean_native.py).

The byte replay passed 114/338 inherited tests, up from 110/338 with all previous passes retained. The newly passing cases cover expression-path conversion failure and match conditions in C++, JS and PHP syntax. The fresh LLVM byte success and failure cases passed Memcheck on dev002.

## Owned callable selection before arguments

Call_Arguments now owns the existing decision to snapshot a stored callable before evaluating supplied arguments. Its consumers include current C++, middleware C++ and llvm_try1. The backend still materializes the snapshot and owns its cleanup. On dev002 the callable capture lifetime, scalar-input and collection-input fixtures passed in each of those three configurations. The lifetime fixture replaces the selected callable during an argument, checks the original target executes, and verifies destructor order both on success and when argument evaluation throws. Fresh LLVM still needs storage, copy, release and invocation of an owned environment before it can run that fixture. [Shared decision](../../compiler/05_backend/middleware/arguments.php) · [Lifetime oracle](../../compiler/tests/callable_capture_lifetime.py).

## Owned callables with stateless targets

Fresh LLVM transports an owned callable containing a named function or capture-free lambda through ordinary locals, instance fields, by-value parameters and returns. A selected field is evaluated before its arguments. The empty-target check runs after argument effects. The cross-file fixture replaces both a local and an instance field from inside an argument. Current C++, middleware C++ and fresh LLVM agree on which target executes and when the replacement becomes observable. The empty field case prints A before failing even though the argument installed a valid target. C++ checked the native exception type; on this dev002 libc++ build the fresh executable printed its native message, std::exception.

The changed provider rebuilt one object, its restarted reversal rebuilt one object, and the no-op skipped linking. Fresh LLVM passed all five revisions under Memcheck. The inherited replay reached 117/338 from 114/338 with no lost passes. The three additions are expression-path signatures through match and ternary selection, and integer owner calls. The broader reset fixture now reaches a writable foreach. Escaping callables with captured environments still need owned environment construction, independent copies, invocation and destruction. [Cross-file fixture](../../compiler/tests/stateless_owned_callable.py).

## Writable vector and integer hash traversal

Middleware C++ and fresh LLVM now use the same traversal order for writable elements. LLVM binds the loop variable to the selected slot. The vector or hash owns that slot through continue, break, return and unwind. The integer hash bridge uses the physical cursor after selecting a live entry, so rewriting the visible key cannot redirect a write.

The dev002 differential covered mutating strings through a function parameter, changing an inline record while preserving a prior vector copy, and observing a float write after an exception. All three backends produced the same output. Preparation rejected an append during traversal and recovered after reversal. The provider edit and restarted reversal each rebuilt one provider and linked once. The no-op skipped both. The fresh executable revisions passed Memcheck. The inherited replay reached 118/338, adding writable foreach without losing prior passes. Its single-unit hash case removes an entry before traversal, changes the visible key and mutates the selected value through a borrowed closure. The broader reset fixture now reaches the unsupported nested hash-of-vectors return. Boolean vectors still require an adapter for their native one-byte slots. [Cross-file fixture](../../compiler/tests/writable_iteration_slots.py) · [Hash cursor fixture](../../compiler/tests/writable_foreach_native.py).

## Stage 4 replay after writable traversal

On dev002 all three backends passed the exact startup, 30,000-cycle and 937-operator annual audit outputs. Both C++ paths produced byte-identical executables (SHA-256 beginning 12b40a00). The first 21 unpinned rounds nevertheless gave 10.426 and 12.727 ms for the two C++ executables. Repeating 101 interleaved rounds pinned to CPU 4 gave 8.437 ms current C++, 8.493 ms middleware C++ and 12.240 ms fresh LLVM. That is a 3.803 ms gap between fresh and current C++. Pinned audit medians were 1.294, 1.295 and 1.476 ms respectively. All execution timings include process startup.

One clean application build per backend, with -O2, eight compile jobs and a prebuilt runtime, took 15.969 s current C++, 16.027 s middleware C++ and 14.299 s fresh LLVM. Source through publication took 10.041, 10.175 and 10.190 s. Object compilation took 5.744, 5.674 and 3.706 s, measured from first start to last finish, and linking took 161, 156 and 207 ms. Driver overhead accounts for the rest. The LLVM path used the Clang driver on each IR unit. The C++ harness used the sample's Ninja graph. [Raw observations](../../tests/on_demand/llvm_patterns/middleware_stage4_writable_dev002.json) · [Phase-aware runner](../../samples/llvm-package-reservations-3200k/tests/execution.py).

## Namespace and record constants

Record constants have no instance storage. Fresh LLVM now permits their declarations when constructing a record layout. Reads use the prepared scalar value or construct the published string literal with its exact byte length. The dev002 cross-file fixture exercised signed and unsigned boundaries, a boolean, a float, a converted byte member and a binary string member. Changing the float rebuilt only the reader. A no-op rebuilt nothing. Removing the string member after restart diagnosed the missing name and preserved the last executable. Restoring it with different bytes rebuilt only the reader. Both C++ configurations, llvm_try1 and fresh LLVM passed the five revisions. The fresh inherited replay reached 119/338 from 118/338 with no lost passes. [Fixture](../../compiler/tests/typed_constant_values.py).

## Scalar static properties and namespace storage

Fresh LLVM emits one externally linkable scalar slot in its declaring unit. Each consuming unit imports its prepared type. The implementation covers int64, bool, byte, uint32 and float64. Expression-qualified access evaluates the qualifier once. Compound writes read the old value before evaluating their RHS and publish only after checked conversion succeeds. Reading the backing value of a word-sized integer enum evaluates its operand once.

All three backends agreed on a static compound assignment whose RHS mutates the same property. Editing the initializer rebuilt only its defining object and linked once. The restarted reversal had the same scope, and the no-op skipped compiling and linking. The test also rejected a private access and recovered. All 19 focused dev002 tests passed, including visibility, called-type selection, expression-qualified access, and preserving the old byte on division or narrowing failure. The inherited replay reached 137/338 from 119/338, with all prior passes retained. The 18 additions span six test families in PHP, C++ and JS syntax. Nontrivial static storage still needs initialization and destruction. [Storage fixture](../../compiler/tests/scalar_global_storage.py) · [Protected and late-bound access](../../compiler/tests/protected_static_data_native.py).

## Heap-backed static strings and dynamic properties

On dev002 the three backends agreed on a cross-file static string containing an embedded NUL beyond byte 24. A saved copy retained its original bytes after replacement. A runtime length call observed the replacement. A dynamic property started null, accepted a container, and exposed a subsequent indexed write through a different unit. Fresh LLVM registers each native destructor after its initializer succeeds. The resident initializer edit and its restarted reversal each compiled only the declaring object and linked once. The no-op compiled zero objects and skipped linking. Fresh passed the executable revisions under Memcheck, including process exit. [Storage fixture](../../compiler/tests/scalar_global_storage.py)

The inherited replay passed 141 of 338 cases, up from 137 with no lost passes. The four gains cover PHP computed member reads, writes, static mutation with a receiver-replacing RHS, and static admission limits. The replay also exercises direct boolean echo, where false writes zero bytes and true writes one byte. Direct floating output uses the runtime formatter. The 197 remaining failures still preclude a claim of full parity. Dev002 retained per-test results in `/tmp/mw-static-echo-dec05/summary.json`.

## Checked string byte access and host-specific ancestor calls

The byte-slot fixture passed on current C++, middleware C++ and fresh LLVM on dev002. The index replaced the selected string and the RHS replaced it again before the write. The checks cover the original heap-backed copy, embedded NUL, unsigned 255, and a narrowing failure before a competing bounds failure. The fresh executable revisions passed Memcheck. The provider edit and restarted reversal each rebuilt one provider and linked once. The no-op skipped both. Three token-source translations passed their PHP byte-offset oracle, and the C++ literal emitter round-tripped every byte value through Clang. [Byte-slot fixture](../../compiler/tests/string_byte_slots.py)

Fresh LLVM now uses the middleware's current-instance lifetime decision for ancestor calls. In all three syntax flavors the same trait selected different base methods in different hosts and recovered after a base method was removed. For an omitted enum default changing from 300 to 70000, five of six fresh IR modules remained byte-identical. Only the omitted caller embedded the changed literal. The permanent rebuild check distinguishes this from llvm_try1, which also rebuilt the token unit. [Trait fixture](../../compiler/tests/trait_parent_native.py) · [Default argument fixture](../../compiler/tests/llvm_default_consumers.py)

The inherited replay reached 149/338 from 141/338, with no lost passes. Seven additions exercise new lowering and one corrects the expected rebuild set using the IR comparison. The translated closure dependency graph still requires a weak interface view that keeps the selected method table through lock. Its two-word strong view cannot be passed to the existing one-word weak helper.

## Weak interface views and the translated closure dependency graph

Fresh LLVM keeps a weak control reference and the selected interface method table in a 16-byte observer. Lock acquires the strong reference only while the payload is alive. An expired observer still identifies its control block until cleared. Both words survive record and vector copies. The fresh ABI cache identity advanced to version 2 because this changes the layout of records containing these observers. For a final class implementing the source interface directly, a checked cast can use the dispatch table's identity. Other dynamic cast relationships still need lowering.

The new dev002 regression passed on current C++, middleware C++ and fresh LLVM. Two price implementations returned 4 and 9 through observers copied inside a vector. Lock kept the first payload alive until its last strong owner dropped. A wrong-class cast printed the expected destructor output and failed with invalid_object_cast. Editing the first price changed 4 to 7, compiled one provider and linked once. Reversing the edit after restart had the same scope. The no-op skipped compiling and linking. All four fresh success revisions and all three translated closure graph revisions passed Memcheck. The corpus gained the closure graph test, reaching 150/338 with no lost passes. [Weak interface fixture](../../compiler/tests/weak_interface_parity.py) · [Closure graph fixture](../../compiler/tests/translated_closure_dependencies.py)

## Checked concrete class and struct views

Middleware C++ and fresh LLVM now use the same single-operand walk for ordinary object tests and casts. Fresh LLVM checks presence for statically established same-type and base views. For dynamic class checks it reads the concrete ancestry recorded by the allocation site. A successful cast acquires a strong reference to the same allocation. A missing owner or incompatible class raises invalid_object_cast. Polymorphic allocations carry a pointer to a static ancestry literal; the allocation cost and dynamic lookup time have not been independently measured. The fresh ABI cache version is 3. Record hashes with integer or string keys also support nullable owner lookup, retaining a present value before releasing the receiver.

Current C++, middleware C++ and fresh LLVM agreed when Booking changed its base from Room to Meal without changing its layout. The program output changed from A110D to A101D and returned to A110D after restart. Each edit compiled only the factory that constructed Booking and linked once. The no-op skipped both steps. The wrong-class check evaluated the factory once and destroyed its temporary on failure. All four fresh success revisions passed Memcheck. [Cross-file fixture](../../compiler/tests/class_cast_parity.py)

The complete dev002 replay passed 159/338, up nine with no lost passes. Runtime binding lookup, runtime operand projection and shared struct view tests passed across PHP, C++ and JS syntax. Ordinary concrete downcasts are now covered; sibling interface casts and virtual method dispatch still need independent implementation and verification.

## Interface selection and virtual method calls

Fresh LLVM now selects sibling interface views through the concrete provider's interface directory. Each view retains the same owner and carries the selected method table. Explicit shared-class receivers can dispatch through a virtual slot and stay alive while arguments are evaluated. The fresh cache ABI is version 4. Provider-body revisions rebuilt only the provider, including after restart. Current C++, middleware C++ and fresh LLVM passed the sibling-interface and class-dispatch controls on dev002. The full fresh replay reached 164/338 from 159/338 with no lost passes. [Interface fixture](../../compiler/tests/interface_access_quick.py) · [Virtual dispatch fixture](../../compiler/tests/class_dispatch_parity.py)

## Owned variadic argument packs

The middleware visits prepared tail elements in source order for both C++ and fresh LLVM. Each backend finishes inserting an element before evaluating the next one. Fresh LLVM protects the partly built vector during evaluation and transports an explicitly unpacked vector through the ordinary by-value parameter path. Named fixed arguments and their defaults use the existing prepared slot mapping.

The complete fresh replay on dev002 reached **172/338** from 164/338, with eight new passes and zero lost passes. Gains include named packs, readonly packs, typed callbacks, constructors, static methods and explicit unpacking. Current and middleware C++ also passed the full static-method revision fixture, including invalid signature edits and recovery. The closure fixture still stops at a capturing owned callable. The instance-method fixture still stops at a derived class whose base implements an interface. [Static methods](../../compiler/tests/variadic_static_methods_native.py) · [Closures](../../compiler/tests/variadic_closures_native.py)
