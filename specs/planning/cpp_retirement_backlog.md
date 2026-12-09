# C++ emitter retirement backlog

Doc Status: planning

At backend checkpoint `4a13fd9b8`, the dev002 replay compared current C++ and IR → C++ against the same executable fixture oracles. All 2,997 comparable cases matched, including all 114 from the previous seven batches. The same 273 cases lacked a comparison before and after the checkpoint. The inventory includes syntax flavors and successive project revisions. It measures observable behavior rather than generated C++ text identity.

The table below is the original backlog. The [acceptance summary](#retirement-acceptance-summary) gives the measured results and remaining integration work.

## Direct legacy callers after selector migration

The [test inventory](cpp_legacy_test_inventory.tsv) records 115 scripts that construct
`Cpp_Emitter`, call `Cpp_Program::emit`, or call a remaining static method on
`Cpp_Emitter`. Of these, 95 have a registration in the WSL default CTest
configuration. The blank CTest cells include other profiles, direct scripts,
and benchmarks. The count excludes callers that select legacy C++ through a
driver or the comparison tool. A separate search found 32 test scripts that
mention `--legacy-cpp` or `current-cpp`.

The next test migration should preserve executable, diagnostic, lifetime, and
documented native ABI assertions. Assertions on private C++ spelling need an
equivalent Lowered IR assertion or an observable test of what the spelling
enforced. The remaining static-only test exercises the legacy signature
dependency walk. Review it with that walk's retirement.

The explicit project fallback and comparison driver still invoke the old
emitter. The compiler panel and the vector-storage experiment also call it
directly. Shared C++ publication, private partitions, literal rendering, and
selector catalogs now live under `compiler/05_backend/cpp_support`. Callable
and qualified C++ names live on `Cpp_Identifier`.


### Migration on dev/llvm

All 95 scripts in the original default-suite mapping were migrated. Following
the Python native runners identified 11 further default registrations that
load an inventoried fixture. All 106 default-suite callers now use IR → C++.
The native structural decoder publishes ordered schema contracts for the
by-value `Packet` and `Envelope`. The probe checks defaulted fields, nested
reads, independent vector storage, indexed failure diagnostics, and one
authored destructor call when a parent fails after decoding its child.
The full default suite passed 844 of 844 tests in 69.63 s on dev002 after
the decoder migration.

The application field replay uses the standalone IR command. The first
Clang run on dev002 stopped at `Bag::$lookup`, a hash whose record values
own text. The lowered layout now carries the same typed hash contract as
local hashes. Both string and integer keys passed a WSL probe on all
three backends, including field assignment and copy isolation. The
three-flavor project's resident, restarted and standalone checks pass
on dev002 with Clang. This covers copy isolation, a record layout edit,
failure recovery, and retiring generated files. The default suite also
passed 844 of 844 tests in 66.58 s. The dual-toolchain run exposed an
existing GCC builtin incompatibility in the runtime vector element layout.

The synchronous and suspended application collection iteration replays use
IR C++. Collection captures own a snapshot at cursor open. A record slot
survives suspension, and an existing destination changes only when advance
produces an element. A field range pins the selected owner through receiver
replacement. The mixed-capture frame keeps the strong handle and integer
arguments alive until close. Checked division goes through the runtime.

The suspended replay passed resident and fresh equivalence, the provider body
and record layout edits, deletion and recovery, and standalone execution in
all three syntax flavors with Clang on dev002. The native observer passed
cursor move, explicit close, abandonment before and after the first resume,
and checked failure under AddressSanitizer and UndefinedBehaviorSanitizer.
The final default suite passed 844 of 844 tests in 66.75 s with the added checks
for snapshot isolation and checked division through a generated call.
GCC 13 fails earlier on the checked-in runtime's destructibility intrinsics.
LLVM generator emission diagnoses these new record traversal and mixed
capture shapes explicitly.

All 111 active scripts in the original 115-script inventory now exercise
IR C++ or its preparation and runtime contracts. The four remaining
entries are historical benchmarks. The async exporter's explicitly
selected legacy mode and the archived parity scripts remain available
for reproducing comparisons.

The legacy C++ catalog excerpts remain historical. The catalog test lowers
all 73 source examples with the active backend. Provider probes now exercise
the common bulk factory recipe using prepared metadata, while the list
ownership probe injects failures through the lowered functions and checks
published factory presizing separately. Bulk vector literal construction
still uses ordered appends in IR → C++.

The carrier admission matrix checks prepared conversion flags. Its lowered
controls verify nullable boxed arguments and checked nullable-string writes.
This keeps admission coverage for cross-payload conversions that the IR path
does not yet implement, including `nullable<int>` to `bool` locals.

The async exporter emits all 606 revisions through IR → C++ by default. Its
explicit legacy mode preserves the historical grouped task-layout comparison
and its benchmark inputs. Ten selected revisions passed resident and fresh
native execution on dev002. The default suite passed 844 of 844 tests in
63.33 s, including the added invalid-enum and failed collection-write
observers. The last two test-only diagnostic assertions were also checked
independently on WSL.

## Original backlog

| Order | Work and evidence | First checkpoint and completion test | Owner |
| --- | --- | --- | --- |
| 1 | Recover 170 missing captures. Start with `vector_operations` (24), `yield` (24) and `yield_foreach` (18), covering 66 cases. | Trace one fixture from the source snapshot through any generated-code rewriting to the native observer. Associate each exported case with its actual inputs, entry and flavor. Re-run the existing oracle on both executables. | Fixture producers and replay harness |
| 2 | Disambiguate 100 captures. Different prepared sources can emit identical reference C++. The largest family is `string_equality` (12). | Use `bitwise/cpp_recovery_4` and the adjacent recovery revisions to verify explicit producer and revision identity. Preserve each revision as its own test even when the reference code matches byte for byte. | Fixture producers and replay harness |
| 3 | Restore the three instrumented `strings` cases (cpp/php/js). | Apply the existing native copy observer to both paths, preserving the original fixture expectations and binary output. Record an observer incompatibility separately from an execution mismatch. | Native test harness |
| 4 | Recover the async exporter that failed a reference generated-text assertion before it exported cases. This family is outside the 273. | Reproduce the first assertion independently with current C++. Determine whether it tests a required property or an obsolete spelling. Report newly exported case counts separately. | Async fixture and reference harness |
| 5 | Fix confirmed IR → C++ defects discovered by queues 1–4. There are currently zero confirmed failures in the 2,997 comparable fixtures. | Take one minimal source per cause, compare reference and candidate exit, allowed stdout bytes and stderr, and verify any lifetime or ordering observer. Keep the existing matches green on dev002. | Lowering or C++ emitter for failures on settled prepared input |
| 6 | Exercise the normal project path. The replay compiles emitted units independently of normal driver selection. | Use billing-small for cold build, no-op, five-file edit and restart. Include public layout and signature edits, remove/error/recover, last-good executable, precise rebuilt objects and links. Verify equivalence to a fresh build. | Driver, incremental build and test infrastructure. Assign observed emission or dependency defects to the backend |
| 7 | Complete retirement acceptance beyond the exporter matrix. The historical inventory classified 206 CTest registrations by exported family, 87 as IR-specific and 810 as outside the replay or unmapped. A registration can contain several checks. | Map relevant native ABI, module, selector, async, diagnostic and generated-layout observers to their real commands. Reuse earlier Category 11 evidence as a baseline. Run the default suite and applicable on-demand matrices on dev002. Compare native consumers, output organization, paired execution, peak memory and split compile timings before selecting a default. | Test infrastructure and integration, with individual backend defects assigned by cause |

The [case ledger](cpp_retirement_unexercised.tsv) names every exported exclusion by family, case and queue. Queues 1–3 partition those 273 rows. Queues 4–7 have separate denominators. A mismatch enters queue 5 once it has an executable reproducer. The first recommended goal is recovering the 66 vector and generator comparisons under queue 1. Its permanent implementation belongs in the test harness and requires widening the current backend-only code scope.

## Implementation and integration boundary

During a backend-only goal, use existing tests and temporary probes for evidence. Implement an established emission defect under `compiler/05_backend` when the required prepared facts already exist. Bring missing preparation facts, fixture provenance, runtime changes and driver integration back for separate agreement. Keep runtime performance questions, such as the cost of native scalar-carrier comparisons, as measurements until a representative benchmark shows a regression. The checked owner borrow remains a separate optimization debt.

The desktop checkout also contains earlier uncommitted harness, fixtures, driver, runtime-generator templates and documentation work. Inventory and verify those changes separately before using a clean checkout for retirement acceptance. The backend checkpoint covers its 30 backend files.

## Retirement replay and native boundaries, 2026-12-08

Preserve source behavior and the layout observed at storage and supported native boundaries. Preserve a generated C++ name when a supported native consumer uses it. The selector catalog and its identity-reader callback are documented native interfaces. A spelling used only by an observer can be translated in that observer. Ownership transfer, destructor behavior and lookup must still come from the emitted program. [Selector API](../selector_writers.md) · [Native generator contract](../generators_v0_2.md)

| Queue | Observed result |
| --- | --- |
| Missing and ambiguous sources | Scratch instrumentation identified source, flavor and revision for all 170 missing and 100 ambiguous cases. It compared each tagged export with the reference producer's artifact after removing the tag. Keeping this capability in the normal test suite requires editing the producers or replay harness. |
| Previously excluded executions | 267 passed paired behavioral observations, including native result equality, writes, implicit conversions and the full take observer. Six enum cases have companion native storage checks. All 273 recovered identities are accounted for. |
| Async | The scratch exporter produced 606 additional revisions. Current C++ could compile the shared-view exception adapter once the emitter requested the source payload's complete layout. The latest paired replay matched 603 and produced a different output trace for three boxed writes (revision 181 in three flavors). All 606 lowered and executed. Those three failed the fixture's exact output expectation. The keyed-write contract permits either order for the validated key and converted RHS. [Evaluation contract](../expression_evaluation.md#typed-hash-and-boxed-keyed-writes-2026-11-12) |
| Project integration | A normal dev002 billing-small build took 7.127 s cold, 0.974 s for the five-file resident edit, 0.968 s to reverse, 2.620 s after restarting, and 0.098 s for a no-op (single run). Each edit rebuilt five objects and linked once. A parse failure preserved a runnable last-good binary and the Ninja log. Repair recovered identical binary bytes. The release driver and resident driver select current C++ directly. IR contract publication passed the by-value model vector setters and readonly CSV vector parameters. The opt-in backend now emits and compiles all 232 billing translation units. The linked binary passes the six invoice workflow calls in the entry on dev002. |
| CTest | 815/822 default tests passed on dev002 after restoring the test inputs and pairing the default runtime publication with its archive. The Category 11 profile passed 38/39 with both its compiler and runtime publications installed. The await test stopped at an old IR snapshot. A separate run retained its scheduler, native output, error and LLVM verification checks and passed on all three paths. The original CTest remains failing. |

**Generator move.** All twelve native witnesses on dev002 passed with leak checking, across vector, hash, mixed and dynamic captures in three syntax flavors. The original cursor yielded 10. After move construction, the original was exhausted and the destination yielded 20 exactly once. The native probe calls the generated next function and uses the actual C++ move constructor. In the IR emitter the cursor now transfers its continuation, live locals and captured storage and closes on destruction.

**Typed exception identity.** A typed catch local was replaced with a new exception on the same line as the original allocation. Matching file, line and message masked the allocation change. The IR compares allocation identity for a prepared shared-owner comparison. WSL current C++, IR → C++ and IR → LLVM all printed `12` for bare rethrow followed by explicit throw of the replacement. All six recovered suspending-handler cases matched the reference on dev002.

**Enum field layout.** A WSL native probe used an ordinary record with two fields of an enum whose values were 1 and 255. Both programs printed `1|255`, while current C++ used 2 bytes for the record and IR → C++ initially used 16. Lowering now publishes the prepared enum storage width for each record field. C++ and LLVM widen loaded values for computation. The record now measures 2 bytes with alignment 1 and its second field starts at offset 1 on both C++ paths. A second native check compared seven signed and unsigned fields, including field widths and offsets, total size (24 bytes) and alignment (8). All three paths passed exact output for the full range of those fields and for a record passed and returned by value across translation units. Preparation currently rejects a mutable reference to a field as a direct call argument.

The normal driver acceptance gate remains open for IR → C++. Both the driver selection and permanent provenance instrumentation belong outside the backend. The old await snapshot also lives in the test tree. Keep the existing default while these gates are open.

Additional native checks covered shared captures, nullable comparisons and wide string-enum tags. Three shared-capture cursors kept the payload alive after the caller released its owner, released it on exhaustion or early destruction, and passed leak checking. The two nullable-enum comparison sources exercised the IR presence/tag comparison directly and matched all expected bytes. For the three 257-case string enum fixtures, a companion test put the tag in an actual record field, checked its two-byte size at native compile time, and read case 256 back through the field in each syntax flavor. This is complementary evidence for those three fixture behaviors, because the assertion in the original harness names a legacy generated C++ type. The 273 exclusions now consist of 233 matched original behaviors including native-observer adaptations, three with companion storage checks, and 37 that stopped at lowering in the diagnostic inventory.

A paired dev002 run on the small suspension fixtures measured current C++ and IR → C++ as follows. Times are milliseconds. Run-to-run variation and process startup matter at this scale. Billing-small still lacks a paired IR build.

| Fixture | Backend processing, current / IR | Native object, current / IR | Link, current / IR | Execution, current / IR |
| --- | ---: | ---: | ---: | ---: |
| finally | 0.747 / 0.758 | 229.572 / 215.734 | 46.849 / 42.187 | 1.411 / 1.026 |
| handler | 0.855 / 0.840 | 208.630 / 229.296 | 46.442 / 47.238 | 1.152 / 1.236 |
| keyed text | 0.557 / 0.573 | 66.117 / 67.658 | 42.950 / 41.630 | 1.328 / 1.092 |

The final ordinary replay on dev002 reproduced the same 3,270 family/case identities and statuses as the baseline, including all 2,997 previously matching executions. The 273 exclusions in that harness are accounted for separately above.


**Async scalar and void results.** The dev002 replay gained 81 matches across 606 revisions. Every previously matching revision still matched. On WSL, current C++, IR → C++ and IR → LLVM each printed `YN512|255|-18|T` for delayed calls with boolean, byte, enum, floating-point and void results. The probe covered both explicit return and fallthrough from a void coroutine.

Of the remaining 264 lowering stops, 123 occur at the async signature gate, 27 at general result admission, 66 at instance-field publication, and 48 at other sites. These are first-stop counts. The current task transports scalar bits in a word and has a separate string result destination. Extending transport to owned aggregates requires identifying who owns the destination before suspension, after successful construction, and on abandonment or failure. The [async result contract](../async_await.md) requires construction only on successful return.

**Completed task with an unclaimed owned result.** A dev002 native probe awaited completion of the generated tracked task while deliberately skipping extraction of its result. At final suspension, one object was live and no payload had been released. Destroying the child balanced both native constructions with two destructions and released its payload exactly once. The existing native test also passed for unstarted abandonment, a failing producer, and delivery through a relay. These observations exercise the production C++ task recipe. The opt-in emitters still need to demonstrate the same lifetime at their task boundaries. [Native fixture](../../tests/async_runtime/frame_boundary.cpp) · [Generated promise recipe](../../tools/api_generator/templates/core/async_task_value.cpp.tpl)

**Recovered integer enum fixtures.** Three entries in the earlier 37-case lowering inventory now pass their source behavior. Each recovered source was also compiled with a companion record containing all 17 enum types. Native static assertions checked every field width and offset, record size (88 bytes) and alignment (8). All six WSL executions, covering current C++ and IR → C++ in the cpp, php and js flavors, matched the original 107 stdout bytes, exit 8 and empty stderr. The earlier saved diagnostic predates the integer enum helper fix. Counting these as companion storage checks gives 233 matched original cases, six with companion storage checks, and 34 still outstanding among the 273. The original exporter still uses legacy C++ type names for its size assertions.

**Checked builtin arguments.** The recovered PHP fixture now completes on WSL and dev002. Both C++ programs printed the same 15 bytes (`320L!!2++144ab1`), returned 8 and left stderr empty. The native observer also exercised two failing calls. An absent string stopped argument evaluation before the later side effect, a boxed integer supplied as a string reported the expected exception, and the count output stayed at 77. Shared lowering now applies the prepared string conversion for both native and source calls, and consumes the converted index of a vector method after selecting its receiver. dev002 compiled the paired WSL-emitted sources at `-O2`. This was a focused check.


**Full replay after checked arguments and string reference returns.** The opt-in caller mistook a returned string reference for an application record and requested its layout. The string reference now uses the published runtime type and aliases the original slot. The dev002 string-calls CTest passed all eight scenarios on current C++, IR → C++ and IR → LLVM, including embedded NULs, writes through the returned reference, and exception cleanup. The subsequent ordinary 3,270-case replay preserved every baseline case identity, status and reason (2,997 matched, 273 outside the ordinary harness). In the recovered-case accounting, 33 of those 273 remain outstanding.

**CTest environment and snapshots.** A checksum comparison identified missing test drivers and stale fixtures in the dev002 scratch copy. Refreshing them exposed the string-reference defect above. Two existing negative tests still expect scalar remainder and a float function declaration to be rejected. Two dump checks expect the previous variadic-pack representation and eight-byte storage for a compact enum field. On WSL, running their executable checks separately passed all three backends at each of three argument counts for both the function-call and record projects. The unmodified snapshot tests still fail. The two frontend service CTests passed on dev002 with their tracked sample restored.

With the matching default publication, `ctest --preset default -j24` passed 815/822 in 56.89 seconds. Five failures were the scalar and structured negative tests and the function-call, record and await snapshots. Compiler style also failed. The seventh test, native qualification caching, invokes the system compiler by absolute path and failed with the SDK header override. It passed separately with that override removed. After restoring the Category 11 publication the on-demand profile passed 38/39, with the await snapshot as its single failure. Counts refer to each unmodified suite run.

**Recovered PHP decimal arguments.** Lowering now consumes the decimal literal value validated by preparation. For dynamic text it materializes the operand once and invokes the published decimal parser. Formatting a checked integer result passes its extracted integer to the selected runtime overload. The original fixture produced `12346549,007,199,254,740,99390071992547409931.25`, exit 8 and empty stderr on both C++ paths on WSL and dev002. Its native observer checked invalid input (including an embedded NUL), overflow, signed endpoints, one call per conversion, an unchanged destination on failure, a false carrier and a boxed value of the wrong kind. A separate WSL probe on all three backends printed `-9223372036854775808|7|1`. The subsequent dev002 replay reproduced the same 3,270 case identities, statuses and reasons, including all 2,997 previously matching executions.

**Checked byte generators.** Six recovered fixtures (two producers in three syntax flavors) passed on current C++ and IR → C++ on WSL and dev002. All twelve dev002 executions passed leak checking. The moved cursor rejected 300 while preserving the original output byte of 77. A vector producer published 10, rejected 300, left 10 in the output, and reported exhaustion on the next call. The private next function writes a one-byte slot. On WSL an LLVM native caller checked the exception text, preserved byte, eight adjacent guard bytes and exhausted cursor. A source traversal on all three paths printed `10`, exited 1, and wrote `integer_cast_out_of_range` followed by a newline to stderr. This increment covers value-only byte yields. Keyed byte yields still require transactional publication of the key and value.

**Weak-owner generators.** Seven native cursor observers in three source flavors passed on both C++ paths on dev002 (42 leak-checked executions). They exercise locking while suspended, identity across yields, expiry of nested locals, loop-header lifetime across continue and break, close after move, and failure while resuming. Observing a freshly allocated temporary yields an expired weak handle. A separate WSL traversal on current C++, IR → C++ and IR → LLVM printed `LLLE`, exited 8 and left stderr empty. All 21 emitted LLVM modules passed the verifier. The subsequent dev002 replay preserved all 3,270 statuses and reasons, including 2,997 matched executions.

**Five remaining recovered cases.** With the matching dev002 publication, current C++ emitted all five inputs. IR → C++ first stops at a by-reference `result<string>` parameter in the peer-comparison and carrier-write cases, a by-reference `result<dynamic>` parameter in explicit casts, a `result<mixed>` return in implicit conversions, and a `result<string>` return in take. These are first stops only. The probes must also exercise extraction, assignment and lifetime after signature publication succeeds.

**Native result comparisons and writes.** Both recovered fixtures passed their original native observers on current C++ and IR → C++ on dev002. The comparison observer checked error equality and identity, embedded NULs, zero allocations across comparisons with simple operands, and a call that replaces the left operand. Unconditionally copying the left result failed the allocation counter even when the booleans matched. Lowering now keeps the snapshot for a potentially effectful right operand. The write observer checked the original error after failed extraction, the effect of replacing the left slot during RHS evaluation, all 47 output bytes (including a NUL), empty stderr and exit 8. On WSL the two LLVM source programs reproduced their entry-point output. A separate reference-forwarding program emitted bytes `41 00 42 21` on all three paths after a callee updated a caller's `result<string>`. The final dev002 replay retained all 3,270 statuses and reasons, including 2,997 matched executions.

**String-result producers and take.** Current C++, IR → C++ and IR → LLVM consumed a successful string containing a NUL and then a failed result. They emitted `41 00 42 7c 65 6e 64 7c 41 00 42 7c 32`, exited 8 and left stderr empty. The caller retained the last successful string and made exactly two producer calls. On a reduced copy of the recovered take fixture (starting at `length_or_error`), both C++ paths passed the original native observer on WSL, including error identity, checked forwarding of an absent diagnostic, early loop exit and exact bytes. The IR → C++ observer also passed leak checking on dev002. All 3,270 statuses and reasons matched the preceding dev002 replay.

The full take fixture remains outstanding. Constructing `PortFailure` stops because the IR exception allocation carries the runtime exception and its ancestry but has no storage for source-defined fields. Removing construction and compiling only a function reading the field revealed a second defect: C++ emission passes a two-pointer `scpp::exception` to an accessor that expects a control-block pointer. The constructor also reads the inherited line before initializing the source field. Both construction and field access need a shared view of the same allocation through result transport and catch. A companion take test does not cover that boundary.

**Explicit carrier casts.** With matching Category 11 metadata, both C++ paths passed the original native observer on WSL and dev002. Its 45 missing-payload checks cover nullable, error, false and true sentinel states. It also checked a present boxed false and dynamic integer. The C++ probes returned 8, wrote exactly `58 31 30 66 61 6c 73 65 61 00 62 30 39` to stdout, and left stderr empty. Both dev002 runs passed leak checking. The LLVM module verified and reproduced the source entry output on WSL. Lowering uses the prepared conversion after checking or extracting the payload once. The existing direct integer extraction remains available.

The separate implicit-conversion fixture also checks boxing on assignment, on entry to a by-value parameter and on return. A paired probe on those three paths preserved the previous destination on failed extraction, stored a present integer, and diagnosed true and false sentinel inputs. The full implicit fixture still needs boxed-result returns and conversions involving nullable destinations, including evaluation counts on failure. Both focused implicit observers passed leak checking on dev002. The final replay preserved all 3,270 statuses and reasons, including 2,997 matched executions.

**Recovered implicit conversions.** On WSL and dev002 the original current-C++ observer and the adapted IR → C++ observer emitted the archived 12 bytes (`X7X7P0-17301`), returned 8 and passed the failure-path checks. Both dev002 runs passed leak checking. The observers distinguish a null box from an empty string, verify the number of producer and callee calls after failure, and test that a failed integer assignment preserves the previous destination. The recovered source entry also reproduced the bytes and status on LLVM. A separate WSL test returned a boxed result through a finally block and printed `F19` on all three paths.

The dev002 replay following the conversion changes preserved all 3,270 statuses and reasons. The additional saved-result handling for finally was verified separately on WSL. Of the 273 recovered identities, 266 now match their original behavioral observers, six have companion enum storage checks, and one remains open. The remaining take fixture stops at construction of its derived exception with application fields. Its reference C++ uses one allocation and retains the same payload view through conversion to the base exception and a typed catch.

**Derived-exception allocation probe.** A standalone native probe supplied a concrete field record (integer and owning string) beside the inherited exception metadata in the same allocation. The constructor read the line through the runtime exception view. A result transported that exception through throw and catch. Both the base and derived catch matched, an unrelated catch missed, and writes through the caught view were visible through the original. A throwing constructor released its payload once. On success a weak reference kept the allocation alive after the last strong reference destroyed the payload, and releasing the weak reference disposed the allocation. The dev002 run passed with address, undefined-behavior and leak checks enabled. Probe in the dev002 acceptance tree: `build/exception-layout-061/probe.cpp`.

This tests a candidate layout only. The lowered field-access probe currently emits `require.owner` on a two-pointer exception, and a constructor-only source stops on its inherited `get_line()` call. Both need an explicit distinction between the runtime exception view and the projected source record. A native probe cannot count as a pass for the recovered source.

**Derived-exception receiver.** The opt-in IR now publishes a runtime exception receiver for source-defined exception methods. Its constructor dump shows `exception.fields p0 as r_PortFailure`, followed by initialization of the field and a read of `line.exception(&p0)` from the same receiver. An ordinary field reader also uses the checked projection. In four focused WSL executions, the actual emitted constructor and field reader ran separately on IR → C++ and IR → LLVM against a native allocation exposing the source layout. Each probe checked the value 8 at construction, the mutation to 42 across catch, identity, and balanced destruction and disposal under AddressSanitizer and UndefinedBehaviorSanitizer. Leak detection was disabled on WSL. The standalone source still needs allocation lowering for `new PortFailure()`.


**Complete recovered take fixture.** On WSL and dev002, both the original native observer and IR → C++ observer executed the complete `php_take/php` entry. Both returned 8, emitted exactly `001-102816171700` and left stderr empty. Both dev002 runs passed leak checking. The LLVM source entry reproduced the bytes and status on WSL. The source constructor now receives its runtime exception view and initializes its own scalar fields. Result transport and typed catch preserve the allocation, including the write to 42 that the original owner subsequently reads. A throwing constructor during reassignment left the previous owner intact on all three paths (`construction|17`). An implicit constructor with a default field and a direct method printed `41` on all three.

This covers a source-derived exception with a scalar field layout and no source destructor. Managed fields and derived field layouts still require lifetime and projection support. The dev002 replay retained every identity, status and reason across 3,270 rows. The independent recovered inventory now contains 267 paired behavioral checks and six companion enum layout checks. Async, driver integration and retirement acceptance have separate inventories.


**Async replay after the recovered fixture fixes.** All 606 revision identities were retained. Three former lowering stops now match (revision 183 in each syntax flavor), bringing the total to 342 matched, 261 stopped during lowering, and three differing fixture traces. No previously matched outcome regressed. The first remaining signature fixture, `cppparams_26`, returns six different values after a suspension and relays each through a second coroutine. The first unsupported result is a vector of integers. This requires owned-result construction, delivery and abandonment across two frames.

**Async result delivery across two frames.** The opt-in C++ emitter uses the existing runtime task recipe for integer vectors, integer-keyed integer hashes, nullable integers, mixed and dynamic results. The promise constructs its payload on successful return. A waiting parent extracts it, and frame destruction releases an unclaimed payload. The blocking caller and suspended relay both use the same task contract. LLVM still diagnoses these result types pending its own frame implementation.

On dev002 all six recovered revisions 26 and 28 (PHP, JS and C++ flavors) moved from a lowering diagnostic to an executable match. The 606-case async replay now has 348 matches, 255 lowering stops and the same three observable trace differences. The ordinary replay preserved all 3,270 statuses and reasons. A separate vector observer covered abandonment before starting and destruction after completion without reading the result, including failure, on both C++ paths under leak checking. The next recovered PHP revision 36 returns a Point with integer and owning string fields across two frames, copies the delivered record, edits the copy, and observes guard destruction when its producer throws.

**Record-valued async calls and suspended finalizers.** The 606-revision dev002 replay now matches 378. Since the previous checkpoint, 30 former lowering stops became executable matches and all earlier outcomes were preserved. The three remaining exact-trace differences are the previously documented boxed writes. The ordinary 3,270-case replay preserved its baseline at both the initial record-task checkpoint and the final constructor/finalizer checkpoint.

The recovered Point fixture delivered an integer and heap-backed string across two suspended calls, copied them, modified the copy and observed a local destructor on success and failure. Current C++ and IR → C++ printed `D7910488Dcaught` and exited 8. Separate dev002 native observers destroyed an unstarted task and completed children with unread success and failure. Both printed exactly `DD` and passed address, undefined-behavior and leak checks. The IR's saved return slot now owns its record fields during a suspended finally block. On WSL an overriding throw from that block produced `Fheap-backed record for finally cleanup|Fcaught` on both C++ paths. The original async finalizer revisions 227 and 229 matched in all three syntax flavors.

The constructor check uses an ordinary record, assigns its owning string, throws and then constructs another record successfully. All three source paths reproduced the same output on WSL; both C++ paths also passed the dev002 sanitizers. The next vector fixture returns a vector of these records and prints `7:42:1V` with current C++. A separate synchronous fixture isolates storage: modifying the copied vector leaves the original record's integer and heap-backed string intact. IR lowering currently rejects that element layout. Its C++ slot replacement helper uses a byte move for the admitted byte-copyable records. Extending admission requires typed replacement and lifetime handling before using that path for records containing strings.

**Vectors of managed records and strong and weak task results.** Three vector-only revisions first moved from lowering failures to matches. The recovered combined fixture returned a vector and a shared owner through separate relay frames. Current C++ and IR → C++ printed `8:42:1V19LXES` and exited 8. Separate dev002 tests exercised heap-backed record fields, replacement in the copy, clearing it, return through a suspending finalizer, and a finalizer throwing after its vector result was acquired. On both paths an out-of-range write stopped at the native entry boundary with exit 1 and `sequence_index_out_of_range`. A WSL AddressSanitizer check of that native exception reported an allocator mismatch in libc++ on both paths. The dev002 bounds check used LeakSanitizer. Successful delivery and source exception paths passed address, undefined-behavior and leak checks on dev002.

An unread shared or weak result holds its reference in the promise. Destruction of the unstarted, completed-success and completed-failure tasks printed exactly `DD` in each native observer, with no sanitizer report on dev002. The recovered weak fixture printed `LIDLDXNNE`, distinguishing an expired weak reference from an empty one. Ordinary shared identity captures the left operand before evaluating the right. When the right operand replaced the caller's slot, all three backends printed `ABCD`. A separate throwing constructor assigned heap storage before failing; all three paths preserved the following successful construction. The combined async matrix reached 435 matches in 606 cases. The ten ordinary JS qualifier regressions first seen in the weak-method experiment were traced to inspecting a namespace qualifier as a value; the emitter path now identifies the operation from its prepared runtime binding. The final dev002 replay reproduced all 3,270 baseline identities, outcomes and reasons, including all ten JS cases. Across the 606 async revisions, the only changes from the previous 378-match checkpoint were 57 new matches.

**Paired dev002 timing.** Recovered revision 45, three source files, `-O2`, at most four concurrent Clang invocations, a warm runtime archive, one warmup pair then seven alternating pairs. Each build generated fresh source and objects. Execution is median process duration across five launches per build and includes the fixture's timers. Every launch was checked for exact bytes, status and empty stderr. These are medians per phase, not additive. Code generation starts after semantic preparation. Native object compilation includes Clang's frontend and code generation.

| Observed phase | Current C++ | IR → C++ |
| --- | ---: | ---: |
| Contract publication | — | 0.128 ms |
| Body lowering | — | 1.111 ms |
| C++ emission | 2.861 ms | 0.998 ms |
| Combined backend | 2.861 ms | 2.235 ms |
| Compile generated objects | 237.769 ms (4) | 271.765 ms (3) |
| Link | 56.582 ms | 55.708 ms |
| Execute including timers | 5.489 ms | 5.384 ms |
| Peak PHP allocation | 17,895,768 B | 21,416,656 B |

The next recovered table fixture returns `hash<Point,string>`. Its synchronous control stops at admission of a managed record value. The existing scalar-record hash helper uses byte copies for reads and assignments. A concrete `application_hash<scpp::string, Point, string_identity>` probe exercised separate copies, replacements, rehash and removal with heap-backed strings. A working native container is only one part of this checkpoint; the source fixture also requires typed value publication, reads and task delivery.

**Hash returns containing managed record fields.** IR → C++ now uses a typed table for inline struct values with scalar and string fields and native member-wise lifetime. The async return saves the table before running a suspended finalizer. A finalizer that completes delivers the saved table to the caller. A finalizer that throws destroys it. Both C++ paths printed `Flong owned table string before copy|Fcaught` and exited 8. Separate copies retained distinct heap-backed strings after a checked read and write-back. Both cases passed dev002 AddressSanitizer, UndefinedBehaviorSanitizer and leak checks on both generated paths with the existing runtime archive. An integer-keyed WSL fixture also verified ordered traversal, independent by-value iteration and a side effect in the second initializer.

On dev002 all 3,270 ordinary case identities, statuses and reasons matched the previous replay. The only status changes in the 606 async revisions were 39 additional exact matches, bringing the total to 474. There are 129 lowering stops and three permitted evaluation-order differences. In revision 61 the first remaining stop is publishing the async return of `nullable<bool>`. That same program also exercises nullable, result and sentinel carriers with string and vector payloads.

**Coroutine carrier returns.** A scalar carrier travels through the promise with both lowered words intact. Published native carriers use the runtime task recipe with their concrete payload. The multi-file async revisions 61, 63, 65 and 95 now match current C++ in all three syntax flavors. The final dev002 replay retained all 3,270 ordinary case identities, statuses and reasons. Of the 606 async cases, 486 now match exactly, 117 stop during lowering and three produce permitted differences in evaluation order. The only status changes were 12 additional matches.

On WSL a suspending finalizer returned absent, false and true in sequence (`F-FfFT`). The corresponding nullable-string check distinguished absent, empty and a heap-backed string with an embedded NUL. The dev002 sanitizer run also checked a failed boolean result, a true sentinel, and a vector-of-strings result whose pending return was overridden by a throwing finalizer. Both generated paths printed `D1D!` on delivery and `DD` in an independent native observer that destroyed an unstarted task and discarded unread completed tasks. Both passed address, undefined-behavior and leak checks with the existing runtime archive. The next recovered source, revision 105, printed `49` and exited 8 with current C++ on WSL. IR contract publication first stops at its by-value `vector<Point>` parameter. That same coroutine also accepts a record-valued hash, primitive vector and strong and weak owners.

**Record collection parameters.** A by-value argument snapshots the vector or hash at its written argument position. The generated coroutine takes ownership of that snapshot. A readonly reference reads the original storage, and a writable reference updates it. The caller reacquired 7 and 19 respectively when a later argument replaced the first vector entry. When the later argument replaced the entry and threw, the catch saw 23. Both paths printed `7|19|caught23` and passed address, undefined-behavior and leak checks on dev002. The test exposed a missing lexical region for temporaries created by a record vector write in a function with only reference parameters.

Independent dev002 checks paired both paths for heap-backed record copy independence, alias writes, clearing a class vector during iteration, and recovered revision 105. The weak observer printed `R1expired|R2!expired` on break and throw. A native IR → C++ observer destroyed the original vector and hash before starting one task and abandoned another without starting it. Both owned their arguments through frame destruction under the sanitizers. The full ordinary replay preserved every identity, outcome and reason across 3,270 rows. Revisions 105 and 107 now match in three flavors, bringing the async replay to 492 exact matches, 111 lowering stops and three permitted ordering differences.

The dev002 billing manifest advanced through the generated setters and readonly CSV collection signatures. Its next stop is `hash<DeliveryRejection,int>` in `receive_consignment`, an integer-keyed table of class owners. In the separate async queue, revision 161 involves a shared struct with an authored destructor and a vector field. A scratch trial admitting the layout alone delayed destruction past the loop. Scoping the receiver to the traversal reproduced the current C++ trace `0812315DBTDC7`. A separate inline-local control still lost its authored destructor with that trial (`B|` versus `BD|`), so the workspace retains its admission guard pending support for both lifetimes.

**Revision 105 on dev002.** Seven alternating measured pairs after one warmup, -O2, four compiler slots, warm runtime archive, and five checked launches per build. Current C++ versus IR → C++ medians were 3.803 versus 1.319 ms for the full backend, 226.182 versus 268.082 ms for object compilation (four objects versus three), 56.510 versus 55.891 ms for link, and 2.181 versus 2.172 ms per process including its timer. On the IR path contract publication took 0.120 ms, body lowering 0.700 ms and emission 0.496 ms. Peak PHP allocation was 17,895,768 versus 21,193,096 bytes. Phase medians were calculated independently.

**Recovered coroutine exits and field writes.** Inline records with managed fields now activate authored cleanup after field initialization. Copied locals emitted `BD2D1|BD2D1!` on return and throw. The suspended vector traversal in revision 161 released its selected receiver on leaving the loop and printed `0812315DBTDC7`. Paired dev002 address, undefined-behavior and leak checks passed. Scalar coalescing assignment tests retained present zero and skipped a throwing fallback. A throwing match default unwound the live local before the catch. Checked reads of an awaited vector preserved receiver and index evaluation. The full async replay advanced from 492 to 519 exact matches with all ordinary outcomes preserved.

**Replacing a field receiver during suspension.** A property compound snapshots its destination and old value before evaluating the RHS. The first full replay with this operation admitted also exposed a distinct ordinary field assignment defect in revisions 177 and 179, in all three syntax flavors. The awaited RHS replaced the containing field, and the write incorrectly reached the replacement. Lowering now keeps the selected shared receiver across a suspending RHS. In an independent failure control, both paths printed `6/190|C7/190`: the original received 6 on success and kept 7 on throw, and the replacement kept 19. The scalar, match, vector-read and property controls passed paired sanitizers on dev002.

**Vectors of records with shared fields.** Each occupied native vector slot retains the record's shared fields on copy, transfers them on relocation, and releases them in reverse field order on removal. Source record locals continue to use their existing explicit lexical guards. Revision 165 printed `LDBTDC7`: clearing the vector during traversal leaves the iteration value alive until break or unwind. The two-owner write-back and self-append control printed `13|D2D1|D4D3!`. Both C++ paths matched, including under dev002 sanitizers. The full replay at this point matched 549 of 606 async cases with 54 lowering stops and the original three boxed key-order differences. All 3,270 ordinary case identities, statuses and reasons remained stable.

**Iterator temporaries and record fields.** A by-value iterator factory supplies one receiver for the entire loop. With a suspended body, revision 171 printed `011` (the failed final advance wrote 99 to its private output). A destructor observer that broke early printed `0D0`. A struct with a hash field and authored destructor preserved its members on return and throw. Copy and write-back produced `79D2D10|79D2D1!` independently of the source. Those controls and the recovered hash traversal passed under dev002 sanitizers on both paths. The full replay reached 558 exact async matches, 45 lowering stops and the same three permitted order differences. All ordinary statuses and reasons were preserved.

**Replacing a vector element's last two owners.** The reference released displaced fields in declaration order on assignment, and destroyed the stored fields in reverse declaration order when the vector was cleared. A probe that retained no other owner at the replacement site exposed the distinction: `RD1D2|D4D3`. The vector slot now transfers each field in declaration order and releases the previous owner immediately. The selected record's physical layout and identity remain available on a checked read.

**Revision 165 performance on dev002.** This is the cross-file record-vector case that clears the container and awaits in its traversal. Seven alternating optimized build pairs followed a warmup, with four compile slots, a warm runtime archive, and five checked process launches per build. Current C++ and IR → C++ backend medians were 1.978 and 1.077 ms. IR contract publication took 0.070 ms, body lowering 0.590 ms and emission 0.422 ms. Compiling four versus three objects took 214.504 versus 250.242 ms, linking took 55.052 versus 56.282 ms, and process execution including startup and timers took 3.198 versus 3.405 ms. Peak PHP allocation was 17,895,768 versus 21,076,680 bytes. Each phase median was computed separately. This fixture measures the cost of the new path for an ownership-heavy coroutine; billing-small and CPU-only timing remain separate measures.

**Required and nullable async object results.** A by-value nullable shared parameter accepts preparation's empty-owner conversion and evaluates a null-producing expression once. A return converting the nullable object to a required view checks presence before publishing it. WSL current C++ and IR → C++ printed `11N` for the successful async case. The failing async case exited 1 with `ownership_empty_access`. With a destructor and an effectful null producer, stdout was `RD11|NRD` on both paths. The synchronous version produced the same stdout, diagnostic and exit on all three paths, including verified LLVM IR. LLVM still declines async shared-result transport. A second field-write control selected a scalar inside an embedded record on a shared receiver before the RHS suspended. Both C++ paths printed `6/190|C7/190`.

**Billing-small reproducer.** In the local consignment control, the callee receives a by-value integer-keyed table of class owners, mutates the selected object's quantity and then replaces its own table entry. Current C++ printed `11|7|1`: the replacement belonged to the callee's table, the shared object mutation reached the caller, and the caller retained its original entry. IR → C++ stops during parameter publication. The real caller also tests membership, reads the selected owner, and uses its quantity and condition fields.

**Required-owner dev002 replay.** All 3,270 ordinary rows retain their identity, status and reason. Of 606 recovered async cases, 564 matched exactly, 39 stopped during lowering and three had the documented permitted boxed-write ordering difference. The 39 stops are 13 distinct revisions in three syntax flavors. Two revisions traverse a mixed or dynamic field whose receiver changes during suspension, six use construction and authored destruction with an inline record result, and five use a nested or inherited record with observable inner destruction. These are first-stop groups; later issues can be identified only after admission. The unsuppressed AddressSanitizer check of an uncaught required-owner failure hits an allocation/deallocation mismatch in the dev002 SDK. Current C++, IR → C++, and a standalone program that only throws and catches `std::runtime_error` reproduce it. The standalone control has no Simple C++ code or runtime dependency. Separate unsuppressed LeakSanitizer and UBSan builds passed the successful nullable return, the required empty return and its cleanup observer on both generated paths, including exact stdout, stderr and exit status.

**Boxed record fields.** The dev002 replay matched 570 of 606 async cases exactly. Six cases moved from lowering failure to exact match, covering mixed and dynamic field traversal in three syntax flavors. The three permitted ordering differences and every ordinary status and reason across 3,270 cases stayed the same. The remaining 33 lowering stops span eleven source revisions. Replacing the traversed field during suspension printed `010D`, diagnosed `boxed_expected_container`, and exited 1 on each C++ path. Each passed standalone LeakSanitizer and UBSan. A local record copy containing a heap-backed boxed string passed ASan, UBSan and leak checking in both C++ paths on return and throw. A separate WSL check copied a dynamic field between two heap-owned records, replaced the original field and released its owner. Current C++, IR → C++ and verified LLVM each printed `D1/heap-backed original dynamic field/D20|D1/heap-backed original dynamic field/D2!`.

**Constructed local cleanup.** A WSL lexical record with an integer and a heap-backed string ran its authored destructor after a successful return and after a throw following construction. When the constructor itself threw after writing the string, only the initialized fields required cleanup. All three paths produced `C1UD17|C0!|C2UD2!` and exited 8. This focused case precedes checking the transfer of destruction responsibility when an already-constructed local is returned by value. Heap allocation with this authored constructor and destructor still stops at owner construction in both IR emitters.

**Returned record with authored destruction.** Four recovered WSL revisions (184, 186, 187 and 188) now produce identical stdout, stderr and exit status on current C++ and IR → C++. Their traces are `ABKXD7`, `ABRXD7`, `ATC0` and `ABKXD7`. The branch selecting a throwing argument never constructs the result. A separate synchronous control on all three paths printed `C1RUD11|C0!|C2D2!` and exited 8. The caller destroys the successful named return once. If construction finishes and the callee then throws, the callee destroys its local. The new IR exit transfers the authored destructor while retaining member cleanup for the copied-from slot.

The next parameter case (189) exposed a distinct issue. A trial passed its recovered trace but failed a smaller by-value call with a later throwing argument. Current C++ printed `C1RTD1D1!|C3TD3D3!|U7D4/3D3`, whereas the trial produced `C1RTD1D1!|C3TD3!|UD47/3D3`. The differences distinguish materialization of the parameter from the argument snapshot and destruction at the surrounding full expression. That parameter admission remains disabled pending a matching lifetime contract. Revision 197 first stops at publication of the record-valued hash local.

**Named return, complete dev002 replay.** Twelve async cases moved from lowering failure to exact match: revisions 184, 186, 187 and 188 in each syntax flavor. The resulting 582 exact matches, 21 lowering stops and three permitted ordering differences account for all 606 cases. The ordinary replay preserved all 3,270 statuses and reasons.

**Hash of records with authored destructors.** WSL revision 197 on IR → C++ now prints `ABKTDC7`: the staged first value is destroyed when the second key throws. A typed entry owns its string through normal C++ member construction. The hash runtime invokes authored destruction at the same storage lifetimes as the reference. Tests on both C++ paths covered a successful two-entry literal, a throwing key, a duplicate key after partial insertion, replacement of an existing entry, copying and reading the table, and returning a by-value table parameter across source units. Using 18 entries forced multiple reallocations; both generated executables produced the same 274-byte trace, including destructor calls during relocation. The separate LLVM emitter still declines managed record hash tables.

On dev002 all five focused controls matched stdout, stderr and process exit on both C++ paths. The returned record, two-entry hash, cross-unit table return, and revision 197 passed AddressSanitizer and UBSan with leak detection. The uncaught duplicate-key test passed separate UBSan and LeakSanitizer builds.

**Record-valued hash, complete dev002 replay.** All three syntax flavors of revision 197 moved from lowering failure to exact match. All 3,270 ordinary outcomes were preserved. Async now has 585 exact matches, 18 lowering stops and the same three permitted order differences. The 18 stops are six source revisions in three flavors.

**Revision 197, paired dev002 performance.** Seven alternating measured build pairs after warmup, four compiler slots, Clang 18 at -O2 and five checked process launches per build. Every launch produced `ABKTDC7` and exited 8. This fixture includes two successful timers and one timer that throws.

| Observed median | Current C++ | IR → C++ |
| --- | ---: | ---: |
| Backend total | 2.045 ms | 1.125 ms |
| Publish contracts | — | 0.137 ms |
| Lower bodies | — | 0.582 ms |
| Emit C++ | 2.045 ms | 0.398 ms |
| Compile native objects | 244.950 ms (4) | 279.176 ms (3) |
| Link | 59.558 ms | 59.281 ms |
| Execution including launch and timers | 4.353 ms | 4.343 ms |
| Peak PHP allocation | 17,895,768 B | 21,102,736 B |

The backend took 45.0% less time and native object compilation took 14.0% more. Execution differed by 0.010 ms; the timer-based fixture cannot establish a CPU speedup.

**Destructor control flow.** A field-backed destructor with general statements now uses ordinary function IR with an explicit receiver. The compact literal and scalar-field echo form remains available. WSL current C++, IR → C++ and verified LLVM matched on a two-file conditional destructor (`E7|D99!`), a handled callee failure with a nested live local (`!C47`), and an arithmetic echo (`37|100!`). All three aborted on an escaping exception before the caller's catch printed anything. LLVM uses a native noexcept call boundary so that unwinding has the required termination behavior. Nested record fields with an authored destructor still require lifetime publication for their containing object.

**Nested destruction and coroutine result ownership.** The full destructor-method replay retained every ordinary and async outcome (3,270 and 606 respectively). The five remaining nested-record revisions only print from their inner destructor when its value is 99. A stronger cross-file control printed both field identifiers unconditionally, which exposed missing destruction during successful delivery.

In a WSL scratch compiler, arming each subobject after successful initialization reproduced the reference on normal return and unwind (`C1C1D3D27|C1C1D3D2!`). If the second constructor threw, only the first field was destroyed (`ABa1!`). Giving the independent copy its own subobject guards reproduced `C1C12D5D4D3D27|C1C1D5D4D3D2!`. All three paths matched stdout, stderr and exit code. The dev002 reference passed ASan, UBSan and leak checks for all three and the coroutine probes below.

The local guard change alone lost two right/left destructor pairs before the caller consumed a completed result. The ordinary task recipe constructs a by-value return parameter, a promise value, and the delivered result. A separate generated-C++ experiment kept the nested cleanup on task-owned values and transferred it to the caller on delivery. The result matched the reference for delivery, a discarded successful result, and failure (`RD3D2D3D2D3D2U2D3D27|RD5D4D5D4D5D4D5D4|D1D0!`). A native observer discarded an unstarted task and completed tasks without calling await_resume; both executables printed `RD3D2D3D2D3D2D1D0` and exited 0. The emitted experiment is confined to scratch. Production admission still requires a general subobject lifetime description used by construction, copies and task delivery, including inherited storage and fixed-array fields.

**Published subobject lifetimes.** Concrete layouts now retain ordered field paths for authored destruction, including the base subobject. Initializing a field activates its cleanup on successful construction. Copying an aggregate activates independent cleanup at its destination. On a synchronous named return the exit transfers the active authored guards; throwing before that return retains the source obligations. The C++ task recipe consumes a result carrier with the same subobject paths. An unread promise owns its result, while successful delivery transfers the returned object's cleanup to the receiving slot.

WSL matched `7DC`, exit 8 and empty stderr on both C++ paths for revisions 205, 206, 208, 212 and 214. A separate inherited-base control used distinct field and base markers and a fixed byte array. Both paths printed `RF8B7F8B7F8B7U7/8|F1B0!F8B7`. Nineteen focused WSL executions covered the recovered programs and three synchronous success/failure/copy fixtures. On dev002 both C++ paths passed five exact-output fixtures and the native unstarted/unread-task observer under ASan, UBSan and leak checking. This covers the opt-in C++ coroutine path; native LLVM does not lower this task-result ABI.

The full dev002 replay after the subobject change added 15 exact async matches (revisions 205, 206, 208, 212 and 214 in three flavors). All 3,270 ordinary cases retained their previous status and reason. Revision 189 remains the by-value argument lifetime case. Its focused control observes both destruction when a later argument throws and destruction after the enclosing output operation succeeds.

**Nested async record return, dev002.** Seven alternating paired builds after a warm-up used Clang 18 at `-O2` and up to four object jobs. The medians for current C++ and IR → C++ were 0.929 / 1.165 ms in the backend, 192.227 / 218.888 ms compiling objects, 56.101 / 56.963 ms linking and 4.397 / 4.394 ms per process launch with coroutine timers. The builds emitted three / two translation units, respectively. Peak PHP usage was 17,895,768 / 21,102,712 bytes. Five launches of each binary per build checked the destructor trace, status and stderr. These are fixture measurements.

**Call argument lifetime control.** The current emitter stages a nontrivial record ahead of a side-effecting peer, then passes the staged record as an rvalue. A focused native control using these two statements established a toolchain difference at `-O2`. When the peer threw, Clang 18.1.3 had already moved the parameter and destroyed both objects. GCC 13.3 evaluated the peer before the move and destroyed only the staged object. Both copied the source before the peer. On the separate direct call in an output expression, both printed the returned integer before destroying the parameter. Check these two properties separately when reviewing the by-value call lowering. The toolchain control does not establish a general source-level argument order.

**Record argument experiment on WSL.** The temporary caller-owned argument implementation reproduced revision 189's `BKDAUDD9` on IR → C++. A separate synchronous control matched all three backends, including printing the result before the parameter destructor. Inspecting the string member distinguished the two live objects: after a move the parameter retained `label` and the staged record's destructor saw an empty string. A throwing await likewise produced `BKDTD[label]D[]!7` on both C++ paths. A three-argument control showed why moving every snapshot immediately is incorrect. With `consume($p, fail(), later())`, only the staged record exists when the middle argument throws. With `consume($p, fail(), 7)`, the Clang reference has already moved the parameter. The trial reproduced both after distinguishing the last effectful operand. Its integer-literal classification is provisional. The full matrix count above still describes the repository backend.

**Shared argument-order predicates and scalar initializer checks.** Current C++ and the working argument-lifetime prototype now use the same inert-literal and nonthrowing scalar-conversion predicates. The prototype queries the prepared formal parameter type and written operand conversion. Sixteen paired WSL executions checked eight cases, including a trailing boolean literal, direct construction into a by-value parameter and an awaited sibling that throws. A further control exposed cleanup delayed through the following statement for an integer initialized by `1 + consume($p, 7)`. Scoping the entire initializer through its final scalar use produced `C3UD4[label]after8D3[label]` on current C++, IR → C++ and IR → LLVM. Checking just the top-level call missed this defect. The argument and expression-region changes still require integration and wider verification.

**Integrated argument lowering on dev002.** The 606-case async replay moved all three flavors of revision 189 to exact matches. The 3,270-case ordinary replay retained every previous outcome and reason. Revision 181 accounts for all three remaining output differences.

**Billing hash investigation on WSL.** The scratch backend published both integer- and string-keyed tables of class handles across function boundaries. Both C++ paths printed `11|7|1` for integer keys and for a cross-unit string-key control. The preserved value 7 and private replacement 11 distinguish copying the table from copying the object. On the local billing module the scratch frontend completed contract publication, including `receive_consignment` and `revise_with_options`. The next body stop moved from membership in `AccountContact::orm_relation_state` to `Amendment.phs:82` after implementing membership for native string tables. Full billing emission and its normal-build comparison remain open.

**Billing collections integrated.** On the exact dev002 billing model, IR → C++ now passes publication and the vector setter, reaching keyed construction in `billing/account_contacts.phs:25`. Current C++, IR → C++ and IR → LLVM produced the same WSL observations: `1|7|2|2|11` for vector field replacement with shared elements, `FD9X7D7` for by-value table replacement and final-owner destruction, `11|7|1` for class-valued hashes under both key types, and `missing|found` for string hash membership on a field. Full dev002 replay retained all 3,270 ordinary outcomes and 606 async outcomes.

A subsequent WSL trial evaluated keyed class arguments in written order before constructing the owner, retained the old destination when a later argument threw, and moved the initialized field snapshots into the new record. All three paths produced `TRC|7ok|CR!Tok`, including the surviving nullable date. A nullable-string conditional control produced `PaPabsentF!` on all three. With those trials, billing body lowering advanced to `hash<bool,string>` in carrier_manifest.phs:26. These two trials are separate from the integrated dev002 replay.

**Full billing executable on dev002.** IR → C++ emitted 8,710,580 bytes across 232 translation units for a scratch copy of the exact five-file benchmark model. Publication took 26.3 ms, body lowering 512.1 ms, C++ emission 268.3 ms and artifact writing 22.3 ms in one run. Peak PHP usage was 156,468,280 bytes. The first native build identified one further defect in generated quote revision code: a string key and shared value used integer iteration slots. After carrying their correct types through lowering, all 232 units compiled at `-O2` and linked against the existing runtime archive. Both the current-C++ executable and the opt-in binary returned zero, printed exactly `Billing workflows passed.\n`, and had empty stderr. Across 31 alternating checked process launches, after warm-up, median launch-to-exit was 2.076 ms for the existing current binary and 1.930 ms for the opt-in binary. These include startup.

Focused WSL controls checked absent versus stored false on string and integer hash keys, independent copies, nullable floating-point coalescing, lazy conditional arms, property receiver rebinding and failure, keyed construction, and vector replacement. Replacing a table entry during by-value iteration produced `A11D1B22D2!D3D3` on all three paths. The current public drivers and the opt-in artifact writer still need separate incremental integration.

**Billing five-file object reuse on dev002.** The workspace backend that linked and passed billing retained all 3,270 ordinary and 606 async replay outcomes. Reversing the usual ten exception-message edits in each of five billing sources changed exactly five of 232 emitted translation units: carrier_manifest, contract_calendar, milestone_billing, remittance and returns. Relinking five freshly compiled objects with the other 227 original objects passed the workflow oracle and removed all five edit markers from the executable. In one run from a new compiler process, preparation through output writing took 2.302 s end to end including PHP startup; compiling the five objects took 510 ms and linking took 133 ms.

An independent Ninja harness used the same outputs, a prebuilt runtime archive, Clang 18 at -O2 and ten jobs, with ordinary depfiles. The cold native build took 4.963 s (232 objects, one link). With publication limited to changed bytes, reversing, reapplying, and reversing again with a fresh Ninja process each compiled the same five objects and linked once (620, 642, 658 ms native). No-op Ninja invocations took 5 ms, compiled zero objects, and skipped linking. Each built executable passed the billing workflows. These are native phase observations after emission. The harness does not exercise a resident IR compiler.

The actual opt-in tool rewrote all 232 files when the source had not changed; their contents matched exactly. After this real no-op emission a Ninja dry run scheduled 232 compiles plus one link. The normal resident driver still selects current C++ in compiler/compiler/incremental_project.php. Delivering these reuse results through ordinary build invocations requires changes to driver selection and artifact publication outside 05_backend.

**Billing layout and public signature edits on dev002.** In two separate trials against the 232-unit baseline, each edited application passed the billing workflow checks both with selective object reuse and with a clean compile of every generated unit. Adding a defaulted integer field to Product changed nine generated units: Product, Product.csv, billing/catalogue, billing/purchasing, billing/quote_revision, billing/tax_policy, tests/deal_to_order, tests/partial_sale and tests/product_tax. The selective build reused 223 objects. Adding a required integer to freight_weight while leaving its caller unchanged returned status 1 with an argument count mismatch at tests/consignment.phs:14:7. All 232 previously published units kept their bytes and timestamps. The previous executable kept its SHA-256 and passed. Supplying the new argument changed only billing/carrier_manifest and tests/consignment and allowed reuse of 230 objects. Object selection used comparisons of emitted bytes in an independent scratch harness. These trials exercise the opt-in emitter and fresh driver invocations.

**Billing source addition and removal on dev002.** Moving the consignment test’s expected weight into a new cross-file function produced 233 units. A selective build compiled the new provider and the changed caller, reused 231 objects, and passed the same workflow check as a clean 233-unit build. Removing the provider from the manifest and filesystem while retaining its caller failed with a diagnostic naming the missing function. The emitted files and last working executable survived. Restoring the original caller produced exactly the 232 baseline files by content in a fresh destination. Emitting to the previously populated destination left the removed provider’s C++ file on disk alongside all 232 current files. Driver integration needs an authoritative output list and retirement of obsolete artifacts on successful publication.

**Paired cold application compilation on dev002.** Six fresh output directories in current/IR, IR/current, current/IR order used the same billing099 manifest, Clang 18, -O2, ten Ninja jobs, prebuilt runtime and warm filesystem caches. Both paths compiled their full emitted translation units without a PCH or driver splitting. All six executables passed the billing workflow check. Median observed PHP process duration (through disk publication) was 1.961 s current and 2.245 s IR. Current C++ emission took 501.6 ms. For IR, publication took 25.7 ms, body lowering 491.9 ms and C++ emission 255.5 ms. Median output writing took 25.6 ms current and 11.5 ms IR. Peak PHP memory was 92.18 and 149.22 MiB respectively. Compiling all objects took 4.999 s current (233 units) and 4.540 s IR (232 units). Linking took 122 ms current and 112 ms IR. The median of each run's PHP + compile + link durations was 7.083 s current and 6.905 s IR. These timings isolate the emitted code and exclude harness setup between phases. Production current-C++ builds can also use their existing PCH and split policies.

**Acceptance rerun after billing.** The dev002 suites exposed two regressions. The LLVM regex adapter lacked the const-reference argument form of result_or_false_vector_string. The conditional project unexpectedly needed an out-of-line native conversion for extracting a boolean carrier as an integer. Lowering now uses the checked payload word for that conversion, preserving the absent check. With both fixes the default suite passed 814/822 in 59.88 s and Category 11 passed 37/39 in 16.12 s. Both ran with matching runtime publications; Category 11 used the private socket-wrapper fixture. The tested backend tree digest matched WSL. The eight default failures were style, scalar and structured negative tests, call and record snapshots, generator and await dumps, and the native qualification environment. The two Category 11 failures were the generator and await dumps. Their independent execution, leak and LLVM verification checks passed on all three paths. Generator's changed dump includes inner lexical scopes; await's includes the shared holder construction.

**Writable hash elements holding shared owners.** A subsequent WSL trial exposed a reference to the wrapper in generated C++ and two missing native cursor entry points in LLVM. The current-entry reference now denotes the control-pointer slot owned by the table. Six executions across the three backends verified keyed by-reference replacement followed by by-value reading. String keys produced exactly A1D1B2D277!D7D7 and integer keys 11D122D277!D7D7, both with exit 8. The two original owners were destroyed at replacement and the two new owners survived to table cleanup. This correction postdates the full CTest counts above.

**Resident IR integration experiment after hash verification.** A temporary dev002 host selected IR → C++ inside a copy of the resident project driver and packaged its output as cpp_program_output. It used the real incremental frontend, Cpp_Bundle, Native_Build, Ninja and the prebuilt runtime. No production driver changed. For this single application the adapter selected the known runtime archive explicitly and lowered every unit on each successful invocation. It did not persist frontend generations across restart.

| billing-small operation | Frontend sources marked for emission | Native objects compiled | Links | Observed end to end |
| --- | ---: | ---: | ---: | ---: |
| Cold | 232 | 232 | 1 | 7.395 s |
| Resident no-op | 0 | 0 | 0 | 1.123 s |
| Resident five-file edit | 6 | 5 | 1 | 1.725 s |
| Restart and reverse same edit | 232 | 5 | 1 | 3.142 s |
| Add defaulted Product field | 109 | 9 | 1 | 1.752 s |
| Add called source | 2 | 2 | 1 | 1.430 s |
| Remove source and restore caller | 2 | 1 | 1 | 1.399 s |
| Restart after removal | 232 | 0 | 0 | 2.543 s |

All executable checks passed. The added unit was retired from the output directory on removal. An invalid required parameter produced the caller diagnostic in 18 ms, with zero native work. Restoring the prior signature reused every object and retained the executable checksum. The existing bundle writer, when given the candidate inventory, handles changed-content publication and removal. Production integration still requires driver selection, an emitter-aware reusable build identity, and forwarding real native module inputs. PHP can also avoid the full lowering on a no-op. Counts distinguish what preparation selected, what this experimental adapter lowered, and what Ninja rebuilt.

The final WSL and dev002 backend inventories matched by content. Address and undefined-behavior sanitizer runs for both writable owner-hash fixtures passed all three backends on dev002. The full ordinary and async replays retained the previous outcome for every case identity (2,997 ordinary matches, 273 routed to separate coverage, 603 exact async matches and three permitted order differences). With the hash fix, CTest again passed 814/822 default and 37/39 Category 11. Native qualification passed separately without the SDK header override.

**Selective IR body experiment on dev002.** In a separate scratch resident host, each new generation published current symbol contracts and materialized ordinary bodies only for preparation-selected sources. Unselected sources reused their last emitted text. A no-op skipped publication and body lowering. The experiment still planned destructor contracts globally when doing work and started from all sources after restart. Each successful checkpoint compared the complete set of published C++ sources, by logical path and exact bytes, with an independent fresh IR emission of that revision. All comparisons and billing executions passed.

| Operation | Source units rendered | Objects rebuilt | Observed end to end |
| --- | ---: | ---: | ---: |
| Cold | 232 | 232 | 7.199 s |
| Resident no-op | 0 | 0 | 0.309 s |
| Resident five-file edit | 6 | 5 | 1.079 s |
| Reverse after restart | 232 | 5 | 3.164 s |
| Resident recovery of invalid signature | 2 | 0 | 0.351 s |
| Product layout edit | 109 | 9 | 1.455 s |
| Cross-file source addition | 2 | 2 | 0.722 s |
| Cross-file source removal | 1 | 1 | 0.715 s |
| Restart after removal | 232 | 0 | 2.451 s |

The missing-argument failure took 20 ms, ran no native jobs and preserved the executable. Fresh reference emissions ran outside the measured interval. A three-file control changed only a destructor's printed marker. Preparation selected its definition and consumer, both objects rebuilt, the executable changed from UA7 to UB7, and all three generated units matched fresh output. These are single-run results from a temporary selector, with no change to default behavior.

**Build reuse across emitter switches.** A two-file WSL probe selected a different emitter in a new project compiler process with the same source, target and output directory. With the old shared cache tag the request returned a hit on the other emitter's generated entry. Both directions reproduced, and forcing the build produced the correct distinct entry bytes. The backend bundle now takes a typed emitter/version identity for cache lookup and publication. Current C++ retains the previous tag so existing current-C++ builds remain reusable. The opt-in identity is lowered-ir-cpp-v1. Seven fresh-process builds on each of WSL and dev002 verified a rebuild on every switch, same-emitter restart hits and the expected emitted content each time. The existing loading-plumbing and native bundle-publication checks passed on both hosts. Normal driver selection still needs to supply the IR identity at lookup and publication when the opt-in backend is requested.

**Declared native inputs.** A two-source filesystem application was built on WSL and dev002 through the real bundle writer and native build. A temporary IR selector forwarded the same prepared-session native inventory as current C++. Each bundle contained libscpp_filesystem.a followed by libscpp_runtime.a, and no dependency source files. Current → IR → IR restart → current produced exactly the bytes for payload:abc followed by NUL and def in all eight executions. The IR restart reused the bundle. On dev002 the dependency manifests pointed at a scratch SDK layout backed by the configured Category 11 archives. With the optional filesystem archive absent, Native_Build diagnosed the missing absolute input. In the normal manifest contract dependencies supply prebuilt artifacts; their C++ sources are not loaded or compiled.

**Native invoice consumer.** Replaying the documented two-file invoice selector project exposed a backend rejection of string and collection fields on classes with authored constructors. Lowering now uses the existing native-field allocation path for authored constructors, including payloads with owned shared fields. On dev002, six ASan/UBSan executions across all three backends produced exactly N1:Ada:Reception:2:Paper for the invoice and D2!1long tag heap string for preservationD1 for a throwing replacement constructor. The latter released the temporary member, preserved the previous owner and released it at scope exit. Source model emission and the opt-in selector both succeeded.

The unchanged compiler/tests/selector_writer_invoice.cpp consumer compiled against current C++ on the JSON-enabled dev002 profile. Against the IR model, the same catalog header failed at its first field read through incomplete sales::orm::scpp_records::InvoiceItemData. Existing opt-in selector tests explicitly adapt their native caller to a single-selection opaque handle; they do not discharge the documented C++ model-reference, multi-selection and reflection contracts. This is a separate native compatibility gap from linking the module archives. The full suite counts above predate the constructor change.

**Native invoice storage experiment on dev002.** In a scratch copy of the two IR-emitted units, the allocated payloads were defined as the three catalog-visible C++ records. A typed owner exposed the existing control block's payload. The items view read the same vector slots as lowered code. The native host supplied the process entry. The existing four-selection writer header and compiler/tests/selector_writer_invoice.cpp were used unchanged. The ordinary executable passed its reflection, encoding, decoding, mutation, snapshot and exception-rollback assertions. A separate ASan/UBSan executable verified that both item callbacks received the original shared payload address and that a native write through one item appeared in both serialized items. No model copy or cross-layout cast was needed. These were hand-adapted outputs; automatic publication from the configured module and its export contracts is still pending. On the full consumer, ASan reported an operator-new/free mismatch during JSON decode exception cleanup with both the prototype and current C++ against the same prebuilt SDK. The focused identity check passed with the sanitizer enabled.

**Embedding an IR C++ unit.** Scalar_Cpp::finish(with_main: false) emits the lowered entry body and omits the generated process main so a native host can supply it. The default still emits the executable adapter. On WSL an ordinary executable and a host calling the embedded entry both returned 17, wrote bytes 41 00 42 and left stderr empty. A separate native host linked the two-source invoice with the embedded model, invoked the lowered factory, checked the vector contained two items and released the owner. The child unit remained byte-identical. This is a backend API exercised by a scratch driver. The ordinary driver still needs to choose the host mode when requested. The prepared program already retains the module session and its configured C++ namespace; publishing native record contracts from that information does not require a parser change.

**Recursive invoice selection.** The opt-in IR catalog for InvoiceData::{**} stopped at RecipientIds because it admitted vector<string> fields but omitted the existing vector<int> native storage. Both IR emitters now generate the recursive invoice adapter. A separate three-path native row consumer on WSL and dev002 selected [0, -19, INT64_MAX] and checked the sequence size, field name, index and exact signed value in every cell. On the JSON-enabled dev002 profile all three projected readers also decoded the array and retained INT64_MAX. This covers the integer-vector operation independently of the pending typed C++ model export.

**Using the existing public record headers.** Independent native layout probes on WSL and dev002 measured both InvoiceData types at 152 bytes with alignment 8. Eight of the ten field offsets differed. Current C++ versus IR C++ sizes were 8 versus 16 for nullable Id, 1 versus 8 for in_create_list and 16 versus 8 for the DeliveryNote owner. Number starts at byte 16 versus 24. A size/alignment check would therefore accept incompatible storage. The existing public nullable field exposes operations including checked_ref and pin, while the lowered body directly projects presence and payload words.

For DeliveryNoteData and InvoiceItemData, a scratch native TU used the *unchanged* current-C++ public record headers and called both declared constructors. Their separate implementation TU used the IR-emitted constructor bodies on those exact public records with direct string field accesses. No current-C++ implementation object was linked. Both hosts passed ASan/UBSan checks of absent nullable fields, a heap-backed string with embedded NUL, and independent subsequent mutation. Leak detection ran on dev002. The production emitter does not yet generate these bindings. For InvoiceData itself, using current public headers also requires lowering the nullable, bool and owner accesses against the selected representation.

**Category 11 acceptance refresh on dev002.** The two previously failing profile tests still stop at the checked-in IR snapshots. Generator adds two pairs of lexical scope markers. Await now allocates a shared Holder and transfers it into the destination. With only the snapshot copies refreshed in scratch, the original runtime assertions passed all 21 invocations (three generator scenarios and four await scenarios on each backend), with leak checks enabled. Await also passed both optimization-pipeline verification checks and the wrapped native timer assertions.

The paired profile separately checked exit status, stdout and stderr for all 54 invocations. Each row gives the median of five measured runs after one warm-up, rotating backend order. Process time includes program startup.

| Case and backend | Contract / body / emission (ms) | PHP peak (MiB) | Application object (ms) | Link (ms) | Process (ms) |
| --- | --- | ---: | ---: | ---: | ---: |
| finally, current C++ | — / — / 0.649 | 17.029 | 242.176 | 42.099 | 1.339 |
| finally, IR C++ | 0.057 / 0.480 / 0.275 | 20.323 | 222.501 | 41.070 | 1.121 |
| finally, LLVM | 0.054 / 0.446 / 0.331 | 20.448 | 42.993 | 46.881 | 1.177 |
| handler, current C++ | — / — / 0.793 | 17.029 | 212.294 | 46.046 | 1.136 |
| handler, IR C++ | 0.072 / 0.523 / 0.296 | 20.271 | 241.009 | 43.937 | 1.191 |
| handler, LLVM | 0.070 / 0.521 / 0.453 | 20.412 | 46.164 | 39.946 | 1.172 |
| keyed text, current C++ | — / — / 0.511 | 17.029 | 63.499 | 46.275 | 1.089 |
| keyed text, IR C++ | 0.066 / 0.334 / 0.240 | 20.325 | 67.916 | 39.950 | 1.133 |
| keyed text, LLVM | 0.057 / 0.324 / 0.304 | 20.454 | 41.152 | 45.718 | 1.098 |

**Byte at the native selector boundary.** The numeric-width fixture covered int8, int16, int32, uint16, uint32 and uint64. A separate core byte field completed the unsigned 8-bit case. On WSL and dev002, current C++, IR C++ and LLVM each published 255 in the unsigned row-cell alternative. The dev002 JSON-enabled checks produced exactly `{"code":255}`, accepted 0 and 255, and rejected -1 and 256 on every path. This checks the public wire width and native row value; it makes no assertion about private field size.

**Project bundle entry for Lowered IR.** Lowered_Cpp_Program::emit now takes a prepared program and returns a cpp_program_output with source membership, source namespaces, a separate process adapter and the same dependency-ordered native inputs as current C++. The two-source filesystem build used this backend entry on WSL and dev002. The scratch project driver only selected the emitter and its cache identity. Current → IR → IR restart → current produced eight successful executions with exact stdout bytes 7061796c6f61643a61626300646566. Each IR bundle had two source units without main, a separate entry.cpp and both declared runtime archives. Restart hit the bundle and both switches rebuilt it. The IR cache identity advanced to lowered-ir-cpp-v2 for the separate entry artifact. This API currently renders the complete prepared program on a cache miss. Selective resident lowering was previously measured with a scratch host. Normal driver selection and typed native model exports remain open.

**Resident reuse through the project emitter.** Lowered_Cpp_Program accepts the previous candidate and preparation's affected-source set. It materializes selected bodies, plans shared destructor contracts before ordinary bodies, retains clean source text and excludes removed sources. Each candidate carries its emitter identity, which the bundle writer uses by default. Candidates from a different emitter trigger full emission. A scratch copy of the real resident driver selected this API on WSL and dev002. On each host every successful checkpoint compared all generated source units and entry.cpp byte-for-byte against independent fresh preparation and full IR C++ emission. Cold built four objects (three sources plus the process adapter). A no-op rendered and compiled zero. A provider-body edit rendered and compiled one, changing output from 8 to 17. An invalid signature diagnosed the caller, preserved output 17 and ran zero native jobs. Recovery rendered two sources and reused every object. Adding a called source rendered and compiled two; removal rendered and compiled one. Restart rendered all three remaining sources and reused every object. The production driver still needs emitter selection outside 05_backend.

**Billing-small through the backend project API on dev002.** The resident driver in scratch selected Lowered_Cpp_Program and otherwise used its ordinary preparation, bundle publication and Ninja build. Clang used -O2 and ten jobs. Each time below is one observation from the start of the project build through completion of the native build. Independent full preparation and emission ran afterward and compared every source unit and the separate entry.cpp by exact bytes. All successful checkpoints matched, and the executable printed the billing workflow success line.

| Operation | Sources rendered | Objects rebuilt | Links | Observed time |
| --- | ---: | ---: | ---: | ---: |
| Cold | 232 | 233 | 1 | 7.058 s |
| Resident no-op | 0 | 0 | 0 | 0.338 s |
| Five-file edit | 6 | 5 | 1 | 1.024 s |
| Restart and reverse edit | 232 | 5 | 1 | 2.970 s |
| Subsequent no-op | 0 | 0 | 0 | 0.316 s |
| Recover previous signature | 2 | 0 | 0 | 0.373 s |
| Add Product field | 109 | 9 | 1 | 1.482 s |
| Remove Product field | 109 | 9 | 1 | 1.452 s |
| Add helper and edit caller | 2 | 2 | 1 | 0.689 s |
| Remove helper and restore caller | 1 | 1 | 1 | 0.702 s |
| Restart after removal | 232 | 0 | 0 | 2.332 s |

The invalid required parameter produced the caller diagnostic with zero Ninja jobs and preserved the executable checksum. Its time was not measured. The removed helper's generated file disappeared. The five-file edit changed ten tagged literals per file in the existing billing fixture. A separate WSL generator control verified a caller-only edit and a provider-only edit against fresh emission. Each rebuilt one object, with observed outputs 89, P89 and P87 in sequence.

**Full replay and extended Hotel catalog after project integration.** WSL and dev002 had the same complete 05_backend inventory SHA-256, 94477b8a6d8e5bdc9776f361a246a7fbe4c1201fd0cabf076e0a60a06adb452a. The fresh dev002 ordinary replay reproduced each of the 3,270 baseline case identities, statuses and reasons: 2,997 matched and 273 require their separate observers. The recovered async exporter produced 606 executions, with 603 exact matches and the three previously identified revision-181 differences in cpp, php and js. These replays use the per-unit emitter; the resident bundle path has separate billing checks.

The unchanged current-C++ Hotel native consumer passed its independent JSON, row, sequence-size and owned-cell oracles for all 40 selections. Both IR backends emitted the fixture's 27-model project. For all 40 choices separately, Clang accepted the IR C++ accessor unit and both generated native headers, and LLVM verified the LLVM accessor module (80 target/selection pairs). Those compile checks exercise individual opaque-handle adapters; execution of the unchanged typed, multi-selection Hotel consumer against IR C++ remains pending with typed model exports.

**Typed invoice payloads.** The opt-in IR project emitter exported InvoiceItemData and DeliveryNoteData from the unchanged two-file invoice fixture. A standalone C++ translation unit including only the emitted public header constructed both with a heap-backed string containing NUL. A second caller read and mutated the IR-created payload through two vector entries pointing to the same item. Both passed Clang ASan/UBSan on WSL and dev002. A WSL-only source edit prepending six bytes in the note constructor changed both the directly constructed and factory-created note as expected. The parent InvoiceData and the unchanged typed Hotel consumer remain open. A separate spelling using compound string append on the record field reached the unsupported property-compound diagnostic.

**Compound append on a string field.** Lowering now selects the destination before an effectful RHS, retains its shared root, copies its original string and commits the append after success. On WSL and dev002, current C++, IR C++ and IR LLVM returned zero and produced identical bytes for embedded-NUL self-append, an RHS that mutates the field and returns, one that mutates and throws, and one that replaces the caller's owner. The throwing RHS left its own mutation visible. Replacing the receiver delivered the append to the original object and preserved the replacement. The parent invoice still requires a public nullable integer, owner and item collection.

**Automatic typed invoice and Hotel exports.** On dev002 the IR project emitter produced all three invoice records and the requested sample_invoice() factory. The unchanged selector_writer_invoice.cpp passed all four selections against those emitted files and the normal catalog writer, including exception rollback. A separate public-header caller on WSL and dev002 verified a checked absent Id, child identity, embedded-NUL mutation and continued access to an item after releasing the invoice. The success path passed ASan/UBSan. The exception check passed in a separate ordinary executable. A WSL control consisting solely of the runtime nullable_int64 empty extraction reproduces the sanitizer allocator mismatch seen when destroying the exception.

All 27 Hotel models and 27 factories were exported by the same API. The native host constructed its recursive graph, wrote nullable zero, repeated shared children in collections and cleared the graph through the generated public types. The existing Hotel oracle verified JSON, row identity, order, sequence lengths and typed cells for all 40 selections across three roots. Only project emission and linking the generated bridge changed in the scratch runner. The consumer, catalog generator and Python expectations were unchanged.

Three paired dev002 Hotel runs at -O2 passed all 40 selections on each backend. Median project CLI/driver invocation (including preparation, emission and file writes) was 100.3 ms current vs 109.5 ms IR C++. Median native compile plus link was 7.068 s vs 6.581 s. Median subprocess execution including stdout collection was 17.4 ms vs 14.2 ms. The two paths compile different numbers of translation units in one Clang invocation. Python oracle checking and catalog generation are outside these intervals. The ordinary compiler driver still needs backend selection outside 05_backend. These native tests exercise the opt-in project API.

**Export changes and restart.** Reversing the invoice export list previously missed the persisted cache although resident emission produced identical C++. Bundle publication and restart lookup now use a sorted, unique export set. WSL and dev002 checked each resident candidate against fresh emission and opened each published manifest in a separate PHP process. Adding the two child exports, then the parent and factory, compiled three objects and linked once per edit. Reordering with a duplicate rendered zero units, compiled zero objects and skipped linking. An invalid request preserved the previous bundle, which was reused on recovery. Clearing exports removed the public header and bridge source, compiled two objects and linked once. Ninja ran its context check even on the two native no-ops.

**Native construction.** The previous raw default constructor permitted a native caller to bypass required arguments. Exported models with authored constructors now give the backend private access to field initialization. A scalar-only payload first exposed a duplicate effect from an internal stack temporary. Both scalar-only and string-bearing models now print exactly CC for one native direct construction followed by one lowered factory construction. A C++ static assertion rejects default construction of a model requiring a string. Both cases passed ASan/UBSan on WSL and dev002. The unchanged invoice and Hotel consumers passed again on dev002 after the correction.

**Acceptance beyond the exporter, PHP nullsafe calls.** The 50 registrations using php_nullsafe_call.py are outside the ordinary exporter. Their source revisions and typed native guard observers produce 109 comparisons. Before this change current C++ emitted 83 runnable revisions and both frontends diagnosed 26 as expected. IR C++ stopped during lowering on all 83 runnable revisions. The shared lowering now snapshots a guarded shared receiver once, branches on its presence, evaluates the member suffix and its arguments only on the present branch, and can wrap a scalar result. On dev002 16 of the 83 now match their original exit, output bytes, stderr and applicable native exception observers on current C++ and IR C++. The 26 diagnostics still match. The remaining 67 first stop at instance field publication (21), callable publication (17), record publication (15), nullsafe expression lowering (11), or an unsettled call target (3). These are first stops, not independent defect counts. Four focused cases ran on all three paths on WSL and dev002, including a suspended argument, a checked empty intermediate, and present zero versus absent.

Immediately before this nullsafe increment, the full dev002 ordinary replay preserved all 3,270 baseline statuses and reasons; the separate async replay preserved 603 exact matches and the three revision-181 allowed-order differences. Neither replay exercises the newly identified cohort. The production integration points are Project_Compiler::compile and Incremental_Project's emission call outside 05_backend. Replacing the default before closing the newly measured source gaps would regress currently runnable code.

**Backend style baseline.** Using the same current checker on the 90 backend PHP files at HEAD and the 94 working files on WSL yielded 362 and 357 diagnostics respectively after fixing additions in this round. The opt-in project emitter, native model publisher, argument-order helper and both C++ bundle files passed their focused check. The full compiler style gate remains open.

**Nullsafe callable fields and vector elements.** The next two dev002 replays raised the number of matching executable revisions from 16 to 21 and then to 26 of 83. Both C++ paths matched every emitted revision against its original native observer. All 26 expected diagnoses still matched. The remaining 57 first stops occur at callable publication (17), record publication (15), guarded expression lowering (13), and instance field publication (12). Lowering snapshots the selected callable before evaluating the arguments. For a guarded vector call whose argument replaces the selected element, current C++, IR C++ and IR LLVM on WSL printed exactly `P9PKXA0PKXB8` and exited 8. The first call used the original callable and the next call used its replacement. The missing-index C++ observers checked that lookup throws before the argument runs.

**Direct method results and guarded strings.** Dev002 replayed all 109 nullsafe revisions after each change. Publishing shared record returns and scalar carriers on direct instance methods raised the matching executable count from 26 to 38. Keeping a returned shared owner alive during field access and staging guarded nullable strings raised it to 45 of 83. Both C++ backends matched the original native observers for every emitted case, and the 26 expected diagnostics still matched. The remaining 38 first stops are 15 record declarations, 12 instance fields, eight guarded enum expressions and three parameter declarations. The record cases use classes with destructors, while lowered_destructor currently admits only structs. On WSL the nested owner-return chain and named-argument/nullable-result cases also ran through LLVM, with the same exact traces and exit status 8 as both C++ paths.

**Hash-field lifetime and guarded enums.** The broad dev002 replay at the preceding checkpoint reproduced all 3,270 ordinary case identities and statuses and all 606 async outcomes. Two subsequent focused dev002 replays raised matching runnable nullsafe revisions from 45 to 58, then 66 of 83. Both C++ paths matched every emitted revision against its original observer, and all 26 expected diagnoses matched. String-keyed hash fields retain callable and shared-record values. The hash tests check lookup failure before argument evaluation, selection before argument replacement, and the observable destruction of replaced elements. WSL additionally ran the two representative successful hash cases on LLVM. Guarded enum properties and methods now snapshot the chosen case before evaluating arguments. The WSL LLVM checks for an empty string-backed case and a case changed by reference during argument evaluation matched both C++ paths. The 17 remaining first stops comprise 13 instance fields, three class declarations and one construction expression. A fresh WSL current-C++ probe of throwing construction printed exactly C1C2E1D1 and exited 8. The failed second construction preserves the old owner and skips the failed object's authored destructor.

**Constructor completion and unwind.** Field storage is live while the constructor runs. A new IR operation arms the authored destructor after a successful call, before publishing the replacement owner. Both emitters update the existing allocation cleanup callback. A vector field read also holds its enclosing shared owner while evaluating the index. The dev002 nullsafe replay reached 69 of 83 executable matches and all 26 expected diagnoses. Fourteen executable revisions still stop at nested collection fields. One more native probe constructed a parent owning a destructible child, threw from the replacement constructor, caught the error, and observed the old parent. Current C++, IR C++ and IR LLVM printed exactly C1C2d2E1D1d1 and exited 8 with empty stderr under ASan, UBSan and leak checking on dev002. The failed child ran its destructor; its parent skipped its authored destructor. Normal destruction ran the old parent before its child.

**Nested collections and the full PHP nullsafe cohort.** On dev002 all 83 runnable revisions now matched current C++ and the original executable observers, and all 26 expected diagnostics matched. The 14 newly passing revisions include a suspended key that replaces the selected row, checked outer and inner misses, vectors of shared owners in hashes, and an owner's destructor traversing three collection levels. Both C++ paths and LLVM on WSL printed P9P9PGL0PGR7PGL90 in both nesting orders. The original selected row yielded 7 and the subsequent read saw 90. The owner-lifetime case printed KD7R7D90. The broad ordinary/async replay of the preceding constructor checkpoint preserved all baseline outcomes.

**Expression access paths beyond the ordinary replay.** Replaying the 36 existing registrations against both C++ paths on dev002 produced 70 comparisons. Initially 22 of 41 runnable revisions matched and all 29 diagnoses matched. Conditional and match results now use the same branch traversal when selecting a shared owner or callable, and a grouped nullsafe owner can serve as the receiver of an ordinary field read. The repeat matched 34 of 41 runnable revisions, with all 29 diagnoses preserved. Seven revisions still stop in lowering. These comparisons execute fresh emitted programs; resident and restart evidence is tracked in the separate project tests.

**Coalescing access paths.** The dev002 replay of all 70 comparisons now matches 37 of 41 executable revisions and all 29 expected diagnostics. The three newly passing revisions cover a nullable scalar fallback, shared-owner selection and a suspended fallback. An additional focused WSL native observer checked that two absent scalar operands each run once, printing `12` before both C++ paths throw `std::domain_error("coalesce_selected_branch_has_no_usable_value_domain")`. The remaining four stops are dynamic field access in two revisions, method signature publication in one and a nested collection literal in one.

**Variadic methods and nested vector literals.** Dev002 matched 38 of 41 runnable access-path revisions and all 29 diagnoses. The method receiver occupies its existing final ABI slot while unpacking a returned integer vector snapshots the argument at its written position. All three paths on WSL printed `KE7KRL7KS3` and exited 8. Separate WSL C++ probes verified empty and three-element method packs (`03`) and a typed nested vector literal (two rows summing to 8). The Python revision now reaches the boxed Python list literal after successfully lowering its typed vector. Two PHP revisions still stop at dynamic field access.

**Python nested list write.** Dev002 matched 39 of 41 runnable access-path revisions and all 29 expected diagnostics. Both C++ paths and LLVM on WSL exited 8 with empty output for the nested list revision: writing 5 through the inner dynamic list is visible through the original list, and the independent typed vector still contains 3. Lowering selects the Python list factory, stages the RHS before the assignment target, and applies Python boxed equality to the converted operands. Two PHP revisions remain at dynamic field access.

**PHP boxed path writes and failure recovery.** The complete access-path suite on dev002 now matches all 41 executable revisions and all 29 diagnostic revisions. The two final executables also matched on LLVM on WSL: `KRCmarker|3/1` for a throwing RHS and `8738` for mixed write-back and dynamic child identity. A successful compound whose RHS replaced the selected child printed `KR38` on all three paths: the old leaf supplied 3, and the replacement received 8. An extra native observer on both C++ paths verified that replacing the child with an empty container throws at the final checked store after printing `KR`. The broad replay at the preceding Python-list revision preserved all 3,270 ordinary baseline statuses and all 606 async outcomes, including the three revision-181 allowed-order differences.

**Deep boxed mutation and store registrations.** The 25 registrations in deep_boxed_store.py and deep_boxed_mutation.py produced 51 revision/observer comparisons on dev002. Initially 8 executables and 12 diagnoses matched. Extending checked paths to append and discarded prefix/postfix updates raised executable matches to 30. Admitting the published mixed/dynamic method bindings then brought the total to 38 executable matches plus all 12 diagnoses. Native guards included removal by the RHS and a missing leaf before the RHS. The remaining executable revision changes the class field from mixed to a string-keyed hash of string-keyed integer-vector hashes. Current C++ uses checked writable inner slots for its store, append and updates; IR stops during field contract publication. Its two boxed revisions execute correctly.

The broad regression run at the preceding boxed path checkpoint retained the original ordinary and async outcomes (2,997 ordinary direct matches, 273 separately covered, 603 exact async matches and the three revision-181 allowed-order differences).

**Typed nested hash field edit.** All 51 comparisons from the 25 deep store and mutation registrations passed on dev002 (39 executable revisions and 12 expected diagnoses). The previously unsupported revision changes Holder.data to a string-keyed hash of string-keyed integer-vector hashes. Checked slot operations resolve the stored vector at the point of mutation. A compound saves the keys and old integer before the RHS, then resolves the destination again. Current C++, IR C++ and IR LLVM printed `108` and exited 8 in the field-edit fixture. A second WSL probe replaced the entire inner hash during the RHS. All three printed `hvS72`: each key ran once, the new vector received 7 and an independent copy retained 2. The LLVM executable and native helpers also passed the address, undefined-behavior and leak sanitizer probe.

**Acceptance after the typed hash edit.** The broad dev002 replay preserved all 3,270 ordinary baseline statuses and all 606 async outcomes. Default CTest passed 814/822 in 58.45 s and Category 11 passed 37/39 in 29.44 s. Both had the same failing registrations as the previous full suite run.

**Larger access-path inventory.** Replaying 140 additional CTest registrations from 14 related fixture producers on dev002 yielded 314 fresh comparisons. Initially 87 executables passed their original oracles, 115 diagnoses matched, and 112 revisions stopped during lowering. The largest first stops were collection literals (18), instance fields (18), parameters (16) and locals (13). Three static dynamic cases hit a PHP type error while trying to evaluate a missing initializer; publication now reports the unsupported global storage contract. An explicitly initialized integer static still reads and writes correctly. WSL subsequently passed nine named-member executions across three flavors and all eight executable revisions in four focused PHP computed-member registrations. The latter included a throwing RHS: the written key is evaluated before the RHS, including when both are calls.

**Computed mutations and nested mixed reads.** Two successive dev002 replays of the 314-revision group raised executable matches from 87 to 103 and then 126. All 115 expected diagnoses matched in both runs. The 73 remaining first stops comprise 18 instance fields, 16 parameters, 13 locals, nine collection literals, nine callable declarations, three globals, three closure captures and two other expressions. The backend now applies the same checked compound write to a direct boxed entry, accepts boxed elements in a sequential literal and supplies computed values to readonly runtime arguments. On WSL, both C++ paths and LLVM printed `KR7K8K9K8K7Kab` for direct computed compound and prefix/postfix writes. A nested mixed read whose second key suspended while replacing the first receiver printed `ASR79` on all three. A subsequent WSL-only three-dimensional integer vector literal compiled and returned 8 on both C++ paths.

**Nested integer vectors.** The 314-revision dev002 replay reached 140 executable matches and all 115 expected diagnoses, with 59 lowering stops. Integer vectors nested in other vectors can be initialized recursively and passed by reference. Lowering saves the root and evaluates path indices once; it resolves the destination again after an effectful RHS. The replacement fixture printed `R417R52R1452R44M418` on all three paths on WSL, covering changes to outer rows and an intermediate vector. Ordinary out-of-range stores evaluated the RHS, whereas a compound with an already missing leaf failed on the initial read. A follow-up WSL change stages replacement string-keyed vector hash fields. Its three owner and failure cases matched both C++ paths. The last-owner fixture also matched LLVM: `RKBXDE90D` retains the selected parent through the RHS and destroys it before the next statement.

**Nested collections at a call boundary.** Dev002 verified 143 executable matches, 115 diagnoses and 56 lowering stops after the field-replacement change. Supporting a hash containing nested integer vectors brought the 314-revision replay to 149 executable matches, 115 diagnoses and 50 lowering stops. The six new matches are the PHP, C++ and JS nested-append fixture before and after restoring its helper. A second full replay with collection parameter binding preserved those counts. On WSL, current C++, IR C++ and LLVM each printed TIV and returned 8 for the PHP fixture. A cross-file call passed the same hash by reference and by value. All three printed 53 and returned 8: the snapshot received 5, while the caller received 8.

A subsequent WSL probe replaced a hash's entire vector of integer hashes while computing a compound assignment. All three backends printed R8 and returned 8: the old leaf supplied 2 and the replacement entry received 8. The LLVM executable passed address and undefined-behavior checks with leak detection disabled on WSL. This last change has focused coverage; the preceding dev002 counts are for the parameter checkpoint.

**Record field cohort.** The 18 first stops at field publication came from two different storage contracts. Twelve revisions initialize boxed class properties in a constructor, including a readonly dynamic field whose selected child is mutable. Six copy a value record containing a string-keyed hash of vectors. Record locals now construct, copy and clean up those application hash fields through their concrete operations. On dev002 all 18 passed their original executable observers. The complete 314-revision replay matched 167 executions and 115 diagnoses, leaving 32 lowering stops (previously 50). On WSL, current C++, IR C++ and IR LLVM printed 213 for the independent record copy and 10 for mutation through the readonly dynamic field, each exiting 8. The two LLVM probes ran with ASan and UBSan, with leak detection disabled. Additional current/IR C++ probes verified that a checked zero vector element skips the coalescing RHS and a missing parent raises hash_missing_key before the RHS runs.

The remaining first stops in this group include nine indexed callable provider signatures, eight nested hash parameters, six vector-of-hash element layouts, three globals, three closure captures and one each at a name, local and lambda. The callable provider returns both a vector and a hash of owning callables. Its selection observer checks lookup and argument order while an argument replaces the selected callable.

One additional WSL revision stores a vector of owning callables in a field, selects one through an indexed shared owner, and writes through a separately selected shared record. Treating callable elements as strong slots during field replacement made all three executables print 36457 and return 8. This revision is still counted among the 32 stops at the preceding dev002 checkpoint. The LLVM copy, readonly-field and indexed-owner probes subsequently passed with leak detection explicitly enabled outside the WSL ptrace sandbox.

**Indexed callable return and selection.** Dev002 verified 168 executions plus 115 diagnoses after the indexed-owner change, then 177 plus 115 after admitting returned strong-owner vectors and owner hashes. Each executable matched its original observer. Of 314 comparisons, 22 still stop at lowering. The nine newly passing cases cover C++, JS and Python consumers of PHP providers. The selected callable survives replacement by an argument. Missing hash lookup throws before the argument, while an empty callable throws after the argument. On WSL, LLVM also matched KRAKXBA on success, empty output with hash_missing_key for the missing key, and KX with bad_function_call for the empty callable. The missing-key LLVM observer passed without sanitization. The local ASan build reported a new/free mismatch inside the standard library exception; throwing and catching std::out_of_range from a standalone C++ main reproduced that sanitizer report.

The broader full-tree replay at the record-field checkpoint preserved all 3,270 ordinary statuses and all 606 async outcomes. A scratch-tree ordinary export had failed while digesting an invalid capture value and was superseded by that full-tree run. A separate broad regression for the callable return checkpoint was launched afterward.

**Expanded collection and global checkpoints.** The 314-revision dev002 inventory progressed from 177 to 186 matched executions after nested hash mutation, to 192 after admitting vector elements that contain hashes of integer vectors, then to 195 after boxed dynamic globals. All 115 expected diagnoses matched at each checkpoint. The remaining four executable revisions belonged to PHP callable expressions. Two nested hash LLVM probes on WSL printed `Rother11` and `RD9`. The vector-of-hashes probe printed `TIKVTIKVTIKTIK6`. The global LLVM probe printed `1KR74K8K7K8K7KR37KR133K22K11`, exited 8 and passed ASan/UBSan with leak detection enabled.

**PHP callable expressions.** A synchronous closure now borrows the selected owning-callable local through the original shared slot. A concrete lambda publishes its scalar defaults for direct invocation. Owned callable headers and thunks carry the reference-result contract. The call saves the returned address across cleanup of the selected callable and its arguments, and a later value read takes a snapshot through that address. Unsetting the callable releases its owner. On WSL, current and IR C++ matched all four executable traces and all four diagnostic revisions. The selection trace was `R7:16:FA8F578`. The reference trace was `FF2:7:9` after mixing value copies and writes through returned references. Both probes also passed LLVM with ASan and UBSan (leak detection disabled for these runs).

Dev002 then passed **314/314** in the expanded access-path cohort: 199 matching executions and 115 matching diagnoses across 140 registrations, with zero lowering stops. Ledger directory: `expr136-b8in5teg`. A follow-up WSL test used a named reference-returning function as the owned factory target; all three paths printed `FF2:7:9` and exited 8. The focused erased-reference fixture also matched its execution and both expected diagnostics on both C++ paths. The named-function adapter change follows the 314-revision run.

**Reference-returning callable fields.** The full erased-reference fixture exposed one additional case. While evaluating an argument, the caller replaces a callable field. The originally selected closure must still echo its captured string and return the caller’s string slot. Captured managed fields now initialize in an owned environment with cleanup armed before population. All three WSL paths printed `firstold:new` and exited 8. A heap-backed capture control changed the original local before the call. All three printed 64 original `m` bytes followed by `old:new`; LLVM passed ASan/UBSan with leak detection enabled. On dev002 the 22 erased-reference revisions plus the named-function adapter matched 11 executable and 12 diagnostic oracles. The updated 314-revision access suite also passed (199 executions and 115 diagnoses).

**String copy observer recheck.** The source identities of the C++, PHP and JS inputs were verified against the captured reference emission digests. Both C++ emitters regenerated native files from each input. Injecting the existing native observer into the generated function clears the first string and checks that the copy still has 13 bytes, with NUL at offset 6 and newline at offset 12. All six WSL executions passed the observer, exact stdout and exit 8. C++ and PHP printed 52 bytes and JS printed 53, including its escaped backtick.

## Retirement acceptance summary

**Acceptance on the same backend tree.** The desktop and full dev002 acceptance checkout matched by SHA-256 over all backend file names and contents (`231c98faed6d4deab04e515a1b41915627e7ed7a82e1c6ac2f2b47ba35647625`). The dev002 replay matched the status and reason of each of the 3,270 baseline cases. The async replay had 603 exact matches and the same three permitted order differences. The default CTest run passed 814/822 in 54.75 seconds. Category 11 passed 37/39 in 23.34 seconds. The failure names matched the previous run. The two suites overlap at the generator and await dump checks. Six default failures concern stale negative or dump expectations, one is compiler style and one is the SDK-dependent native qualification-cache test. The WSL backend style comparison with the same checker reported 367 diagnostics across the 94 working PHP files and 362 across the 90 files at HEAD. Style is an open gate with findings on both revisions.

| Backlog item | Verified evidence and remaining boundary |
| --- | --- |
| Missing inputs and ambiguous revisions (1–2) | Scratch instrumentation identified 170 missing inputs and distinguished 100 revisions. Permanent provenance requires changes in the fixture producers or replay harness. |
| Native copy observer (3) | Three source flavors exercised both C++ paths with the original copy checks. |
| Async recovery (4) | All 606 exported revisions executed. The exact-output oracle still overconstrains one keyed write in each of three flavors. |
| Backend defects (5) | All original cases have a direct or separately documented behavioral/storage check. The expanded 314 access cases and 23 erased-reference/adapter cases passed on dev002. These are fixture inventories, not a proof over all admissible programs. |
| Driver and Ninja (6) | The opt-in scratch host verified five-object edits, no-op, restart, source add/remove, layout and signature changes, and last-good recovery against fresh emission. Both normal drivers still select current C++ directly. A production selection must choose the emitter at cache lookup and publication and supply native inputs and exports. |
| Retirement acceptance (7) | Native invoice and Hotel consumers, paired billing and Hotel builds, and both CTest profiles have evidence above. Outstanding gates include permanent fixture updates, compiler style, an environment-dependent qualification result and running acceptance with a production IR driver. |

**Native consumers on the acceptance revision.** Dev002 reproduced all six instrumented string runs. The unchanged invoice C++ consumer passed all four catalog selections. The public-header probe passed the checked nullable read, owner aliasing and access after releasing the invoice. All six Hotel builds passed all 40 selection oracles. In three alternating pairs at `-O2`, median project invocation was 98.6 ms current C++ and 110.0 ms IR C++. Median native compilation plus linking was 6.940 s and 6.570 s respectively. Median execution including launch and stdout collection was 14.35 ms and 14.61 ms. The execution difference was 0.26 ms in this run; the earlier three-pair run favored IR, so these runs do not establish an execution-speed advantage for either backend.

**Billing cold-build regression and final rebuild check.** Repeating the normal-driver experiment on the callable checkpoint uncovered a missing lexical region in `inspect_return_line`. Evaluating `foreach ($request->Lines as $line)` retained the owner of the source field before the loop had opened a region for cleanup. A minimal function reproduced the same planner exception. The record-vector traversal now opens its region before evaluating its source. On WSL, current C++, IR C++ and sanitized LLVM matched normal exhaustion, break, early return, throw and empty input with the exact destructor trace `12EZD2D1|1EZD2D1|1ZD2D1|1XZD2D1|EZ`.

The complete backend directory after the fix had matching WSL and dev002 digests (`6036cb1e524dcff2216462b946ea79e8bd1eb01f6cd1c380870bbf82975f79ad`). In one dev002 billing run the opt-in scratch driver rendered 232 units cold, compiled 233 objects and linked once in 7.323 s. The resident five-file edit rendered six units and compiled five objects with one link in 1.059 s. Reversing the edit after restart rendered 232 units and compiled the same five objects with one link in 3.015 s. Both resident no-ops compiled and linked zero times (315 and 323 ms). A bad required parameter preserved the runnable executable and its checksum. Repair compiled no objects and skipped linking. Adding/removing a Product field compiled nine objects each; adding a called source compiled two and deleting it compiled one. Restarting after removal reused all objects. Every successful output inventory matched an independent fresh IR emission of that revision. The isolated native qualification-cache test passed after removing the SDK header and library overrides.

A second cleanup control iterated a field on the sole owner returned by a factory. All three WSL paths printed `M12HD2D1EZ|M1HD2D1EZ|M1HD2D1Z|M1HD2D1XZ|MHEZ`. The holder and its two elements were destroyed before the next statement or the enclosing catch, including when the loop returned early. LLVM also passed address, undefined-behavior and leak checks on this control.

The post-fix dev002 replay retained every ordinary status and reason (`retirement118-a62gei0h`). All 606 async programs executed; the same three revision-181 traces were the only differences. All 199 valid access-path cases ran and 115 invalid revisions had the expected diagnostics (`expr136-ewdd3zyo`). The erased-reference/adapter cohort passed 11 executions and 12 diagnoses (`expr136-1f_dfrtt`).

Final CTest on the corrected backend passed **814/822 default** (61.10 s) and **37/39 Category 11** (23.50 s), with exactly the failure names recorded above. This closes the seven-batch backend investigation. Production migration, permanent test instrumentation and fixture maintenance remain separate work. The current C++ emitter remains the default.

## Production driver opt-in and lowering audit checkpoint

Both project drivers can now publish IR C++ through the ordinary bundle and Ninja
path. The CLI accepts `--ir-cpp` on `project` and `build`. A resident host selects
the same emitter when constructing `Incremental_Project`. Current C++ stays the
default. The manifest distinguishes emitter versions and native model export sets.

The [normal-driver regression](../../compiler/tests/lowered_ir_driver.py) switches
emitters three times in one build directory. On WSL the resident provider edit and
the provider edit after restart each compiled one of three objects and produced the
new price. An invalid caller preserved the executable byte for byte. Repair,
restart without a source change, and the final no-op reused every object and kept
the executable timestamp. A separate export selection on the same input publishes
and removes the native model header.

The [two-unit regression](../../compiler/tests/fixtures/lowered_ir/lowering_audit/main.phs)
compares current C++, IR C++ and verified LLVM. An absent nullable default stays
distinct from a supplied zero or false. A generator evaluates two named integer
arguments in source order and reads their captured values in parameter order.
Passing a record by value across a later throwing operand runs the staged, parameter
and local cleanups in the observed order, including when only the inner record has
an authored destructor. All four traces matched on all three paths. Multi-parameter
generator capture here covers by-value integers.

Record completion is shared by calls, locals and hash entries. Return lowering has
its own file. Native carrier adapter recipes and common C++ bundle assembly now
have explicit homes. This focused production-driver run complements the earlier
scratch-driver matrix. Repeating the full application and native-consumer matrix
on this revision, resolving the previously recorded CTest gates, and providing
generated reflection remain prerequisites for changing the default.

## Normal-build acceptance on dev002, c615b0cd0

The committed compiler ran in `/tmp/scpp-normal-c615b0cd0-rIBeUMEC` on dev002.
The normal `build --ir-cpp` CLI produced the application bundles and executables.
The resident host used the production `Incremental_Project` selection and
`Native_Build`. The run reused the published Category 11 SDK and archives.
External native consumers linked against the generated application units with
their own process entry.

Billing-small passed its workflow oracle after every valid change. One cold
pair at `-O2 -j10` with warm filesystem caches compiled 233 translation units
from 232 sources. Current C++ took 7.616 s end to end (5.587 s native), and
IR C++ took 7.591 s (5.302 s native). Each immediately repeated CLI build
reused its published bundle. These are individual observations.

| Billing change, IR C++ | Objects | Links | Observed time |
| --- | ---: | ---: | ---: |
| Five-file resident edit | 5 | 1 | 1.177 s |
| Reverse five-file edit after restart | 5 | 1 | 3.370 s |
| Resident no-op after reversal | 0 | 0 | 0.415 s |
| Invalid signature / repair | 0 / 0 | 0 / 0 | 0.021 / 0.469 s |
| Add / remove Product field | 9 / 9 | 1 / 1 | 1.598 / 1.616 s |
| Add called source / remove it and repair caller | 2 / 1 | 1 / 1 | 0.785 / 0.787 s |
| Restart after removal | 0 | 0 | 2.708 s |

The five edited units were carrier_manifest, contract_calendar, milestone_billing,
remittance and returns. The bad signature preserved the executable checksum.
A second run verified identical generated C++ and header inventories against
forced fresh emission at every successful checkpoint.

Hotel passed all 40 selection oracles across three roots. The unchanged native
invoice consumer passed its four selections. The standalone public-header probe
verified checked nullable access, shared identity, embedded-NUL mutation and a
child surviving parent release. The success path also passed ASan/UBSan.
The three instrumented string copies passed the original byte, ownership and
exit-code checks (52/52/53 bytes for C++/PHP/JS). The optional filesystem
application produced `payload:abc\0def` throughout current → IR → IR restart →
current. Both archives appeared in dependency order. Native outputs were placed
in an excluded build directory for the restart cache check.

A reflection-enabled module built with current C++ and was rejected explicitly
by IR C++. The legacy destination optimizer option and single-file emission path
still require a migration decision. Public native model exports still call legacy
naming and namespace helpers. Of the eight previously failing CTest commands,
the isolated native qualification check passed. Six IR fixture assertions and
compiler style still failed on the committed compiler. Four compare IR dumps
(function calls, records, generator, await), two expect rejection (scalar,
structured). Their assertions precede or replace some execution checks.
This run covered the application and native-consumer matrix and those eight
commands. The complete default/Category 11 suites and ordinary/async capture
replays were not rerun on this revision.

## Retirement scope decision

Generated reflection is frozen. Its previous performance cost warrants a separate design
and measurements before implementation resumes. Reflection-enabled projects can continue
to select current C++. The IR driver keeps its explicit diagnostic. Reflection parity is deferred from the active retirement backlog.

Targeted optimization through `--optimize-function` is required. Keep the current C++
implementation available until an IR-backed replacement demonstrates the requested
function selection, execution behavior, and incremental invalidation.

### Seven-gate recheck on dev002

All seven previously failing gate commands passed in the isolated acceptance
checkout `/tmp/scpp-seven-gates-sg7uajw0`. The native qualification control also
passed. The scalar and structured tests execute modulo and a floating-point
identity call on all three paths and check rejection of a two-string generator
capture. The records, calls, generator and await fixtures compare their current
IR and then check execution, including the authored cleanup and real suspension
observations. The compiler style checker passed without rule changes. These are
targeted results for the working changes on top of `c615b0cd0`.

### Selected scanner construction on dev002

Both production C++ paths accept `--optimize-function=scan`. The existing
preparation proof supplies the record writes. Lowering snapshots the scalar
inputs and publishes an append operation that can fail. The IR C++ emitter
materializes the helper only in a unit with a selected site. The scanner
also exercises a vector of scalar records in a returned struct and checked
reserve on that vector. The IR C++ bundle version is v4.

On dev002 the scanner and its unselected sibling returned the expected token
fields with growth and spare capacity. Injected allocation failure preserved the
vector size and its earlier tokens. Selecting or deselecting the scanner rebuilt
one object. Repeating the selection rebuilt zero. The same object counts held
across fresh compiler processes. The extended IR C++ test exercised the cpp,
php and js syntaxes, loss of eligibility, source and layout edits, recovery,
and a provider without the optimization capability.

Clang 18.1.3, `-O2 -stdlib=libc++`, 8,704 input bytes, 2,048 tokens. Times are
median microseconds per scan across 12 interleaved rounds, 128 scans per sample.
The native timer surrounds the call and result check. Builds and process startup
are outside the timer.

| Capacity at start | Current off | Current on | IR C++ off | IR C++ on |
| --- | ---: | ---: | ---: | ---: |
| Empty, grow on demand | 13.18 | 14.91 | 123.44 | 111.80 |
| Reserve for all tokens | 11.69 | 12.37 | 87.86 | 79.11 |

Selection helped IR C++ on this mixed-token input. A substantial execution gap
remains even with identical selection. The generated IR C++ copies the token
sequence at publication and again when copying the scan result. This comparison
does not isolate the cost of those copies or of byte access in the scanner loop.
[Runnable comparison](benchmarks/tokenizer/destination/ir_cpp.py) and
[paired samples](benchmarks/tokenizer/destination/ir_cpp.dev002.json).
