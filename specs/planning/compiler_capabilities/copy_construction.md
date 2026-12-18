# Composition 1.3 — Copy construction and Copyable

Doc Status: planning

CP1–CP11 implemented. The inventory and initial probes below describe baseline `9154fc041`. See [verification](#cp1cp6-verification-on-dev002) for the outcome. See [generic contracts](../../metaprogramming_contract.md), [type uses](../../type_use_modifiers.md#authored-generic-free-functions) and [result use](../../carrier_slice.md#source-result-use).

## Meaning of the promise

A copy constructs another live value from a readable source without consuming it. Each value can end its own lifetime. Retaining a shared handle preserves referent identity. Copying a weak observation must never extend the target's lifetime. A copy can allocate, throw or introduce observable cleanup. A failed copy must unwind completed parts and leave the source valid.

Check destination permission, borrowing, replacement, move, native recipe availability and optimization separately. Do not equate lack of a native fact with permission or prohibition. An operation on a symbolic type must follow from its binder.

## Baseline inventory

| Family | Current evidence and boundary |
|---|---|
| Integers, float, bool, string | Native evidence establishes source copy. Text has managed lifetime. Float, int8 and int16 show why collection publication is a separate query. The uint64 compatibility type gains no arithmetic from copying. |
| Null, void, never, sentinel markers | Explicit null-to-null initialization emits. Null does not satisfy the generic constraint. No ordinary live value of void or never. Sentinels belong to their protocol. |
| Integer enums, payload enums | Integer cases have native evidence. Payload enum layout intersects case operand requirements. Copy only the active alternative. Tested a scalar case and an integer enum through generic identity. |
| Structs, inline classes, bases | Layout folds source and physical facts through members and bases. An authored destructor makes cleanup observable. A symbolic member can lack a copy promise while ordinary whole-record initialization still succeeds. |
| Ordinary class, shared, weak, unique | Shared and weak copy their handles independently of the object. Unique has negative native evidence and its own move rule. A unique field still encounters the separate move-only aggregate restriction. |
| Nullable | Generated concrete carriers can supply native evidence. Otherwise source copy derives from the payload. Presence selects the live payload. Optional records with owners face additional collection restrictions. |
| Result families | Whole protocols fail generic Copyable. Copyable payloads allow repeated checked extraction. Named move-only results require consumption tracking. A second inferred binding of result<int> emits a whole copy. Clarify this case separately from assignment and forwarding. |
| Fixed arrays, segments and ranges | Fixed bytes copy into exact inline destinations. Segment views have lifetime and join restrictions. Neither implies an unrestricted generic copy. |
| Vectors, hashes, weak tables | Base vector and hash storage advertises native operations. Concrete publication and key rules are separate. A symbolic vector can currently promise copy without proof for T. Check weak-key and weak-value semantics independently when qualifying collection operations. |
| Mixed and dynamic | Same-type initialization emits. Both report storage with managed lifetime and fail the generic constraint. Establish value and alias semantics before exposing a promise. |
| Callbacks, closures, owned functions | Borrowed signatures and environments carry escape restrictions. Owned callable storage has native copy evidence. Capture, erasure and invocation remain separate checks. |
| Generator, async, workers | Cursors enforce move or borrow at conversion. Async task bindings describe delivery. A task or worker crossing still needs its own lifetime check even for a copyable payload. |
| Exceptions, builders and imported module values | Core Exception and both text builders emit ordinary copies but fail generic Copyable. Generated module types generally publish storage alone. Audit JSON, regex, filesystem, process, FastCGI and other resource semantics per provider before granting any new copies. |
| Generic functions, methods and records | Shared constraint parsing and binding exist. The direct symbolic conversion check does not cover all composites. Generic record constraints and generic calls must agree with local use. |

## Baseline decision points

1. [Parsing](../../../compiler/03_parse/structs.php) retains capability flags in binder order. [Generic preparation](../../../compiler/04_analyze/prepare/generics.php) checks explicit constraints against source copy. Declaration changes must still invalidate specialized callers.
2. [Value storage and conversions](../../../compiler/types/definition.php) separate source and native bits for records. The default query falls back to local inference plus effect-free copying when native evidence is absent. Local initialization can then fall through to identity conversion despite a negative source answer. [Promoted field parameters](../../../compiler/04_analyze/prepare/functions.php) reject explicit native denial and fixed arrays.
3. [Vector](../../../compiler/types/vector.php) and [hash](../../../compiler/types/hash.php) storage and [generated collection selection](../../../tools/api_generator/php/render_compiler_hashes.php) need independent proof for the operation being requested. [Module generation](../../../tools/api_generator/php/render_compiler.php) distinguishes storage and collection traits. [Native recipe checks](../../../tools/api_generator/php/concrete.php) check physical C++ construction.
4. Lowering already has [record member walks](../../../compiler/05_backend/lowering/record_values.php), [optional copies](../../../compiler/05_backend/lowering/optional_records.php), [owner snapshots](../../../compiler/05_backend/lowering/owners.php) and [ordered call staging](../../../compiler/05_backend/lowering/calls.php). Copy permission alone cannot authorize skipping a temporary. Retain the distinct execution strategies.

## Initial probes

Local PHP probes enumerated 115 loaded concrete type definitions with zero-argument singleton accessors. 59 reported source copy, all with positive native copy evidence. The other 56 had unknown native evidence. This sample excludes constructed record, handle and symbolic identities. It cannot establish that the source and native questions are equivalent.

Temporary PHP-flavor programs were checked through C++ and LLVM emission. No native execution or performance comparison was performed for this audit.

```php
data struct Box<T> where T: DefaultConstructible { public T $item; }

function example<T>(): int where T: DefaultConstructible {
    $a Box<T>;
    $b Box<T> = $a;
    return 0;
}
```

The unused body passes. Calling it for int also emits. Replacing the two declarations with a direct T copy rejects. Sending the box to a function constrained by Copyable rejects. Replacing the box with vector<T> permits both the local copy and forwarding to a Copyable binder. These are symbolic proof gaps even if every eventual concrete caller happens to supply a copyable argument.

Generic identity emitted for integer and payload enums, inline records, class handles, inline classes, nullable records, shared and weak handles, integer vectors and string-keyed integer hashes. Ordinary same-type copies emitted for null, mixed, dynamic, Exception, both text builders and fixed bytes while corresponding generic calls rejected. The last group needs a policy decision for each category. Ordinary unique copying rejected.

## Implementation and review

| Slice | Outcome |
|---|---|
| CP1 | Defined second-live-value construction and prohibited whole-result copies. The carrier matrix distinguishes fresh binding, forwarding and extraction. |
| CP2 | Source permission is independent of native evidence, copy effects, storage and destination admission. Fixed arrays still require exact permitted destinations. |
| CP3 | Records fold member evidence, including payload enum cases. Nullable, vector and hash copy depend on their constituents. A symbolic vector supplies no native proof. Shared and weak copy handles, unique retains its move requirement. |
| CP4 | Existing storage reads share a check in preparation. Covered unused generic bodies, indexed and field reads, selection, by-value iteration, captures, parameters, calls and local construction. Exact native handle borrows remain separate. Removing and restoring Copyable invalidates preparation, preserves last good units on failure and reproduces clean output on recovery. |
| CP5 | Builders, retained JSON values, records with reviewed fields and explicitly retained resource handles use one implementation trait. Unknown, duplicated and malformed provider promises were rejected in focused generation probes. |
| CP6 | [Grouped native program](../../../compiler/tests/compiler_capabilities/value_copy.phs) and [preparation and incremental tests](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) cover identity, mutation, absence, repeated extraction, rollback after the second argument throws and cleanup. No lowering or ABI changes. |

The same local publication went from 59 to 82 source-copy promises among 115 singleton definitions, with unchanged native evidence. Its 39 generated artifacts gained 19 trait inclusions, zero new dispatch branches. The other four gains are null, mixed, dynamic and the segment offset/length pair. Segment views remain borrowed. A separate expanded publication including I/O, curl, mysqli, UI and webview yielded 93 promises among 147 definitions. These counts exclude constructed application types.

The [filesystem](../../filesystem_module.md), [JSON](../../json_module.md), [process and stream](../../stream_process_curl_modules.md), [FastCGI](../../fastcgi_module.md) and [database and desktop](../../database_desktop_modules.md) contracts explain why some copies must share state. The file pin retains one descriptor. The pull reader advances one shared cursor. A lock token can be released through an alias. Shared state does not establish worker safety.

### CP1–CP6 verification on dev002

The default CMake preset and ctest --preset default -j24 gave 955/980 before and 956/981 after. The same 25 tests failed in both runs. These cover collections, IR comparisons, style, generation and native qualification. The isolated copy, construction and storage fixtures passed in 1.38, 1.88 and 1.98 seconds. C++ and LLVM copy executables also produced identical expected output under Clang -O2 with ASan and UBSan, linking the existing runtime archive. The failure probe checks rollback of a staged retained argument, without injecting allocation failure.

In a separate filesystem, process and JSON build, the JSON module test passed. Both filesystem native suites failed on the baseline and candidate. A focused generic file-lock copy and release passed with sanitizers on both backends. FastCGI native configuration lacked fcgiapp.h. The expanded publication was checked at generation and PHP preparation level, without native qualification of every optional module.

| Fixture | Baseline preparation | CP preparation | Live PHP bytes before / after | Output C++ / LLVM bytes |
|---|---:|---:|---:|---:|
| Storage | 6.570 ms | 6.607 ms | 14,873,792 / 14,925,888 | 180,769 / 363,150 |
| Authored generic records | 13.566 ms | 13.581 ms | 15,426,440 / 15,478,536 | 127,034 / 307,295 |

Each process collected fresh trees before timing Program_Preparation, warmed once and reported the upper median of ten iterations. Results are medians across 18 processes per revision and fixture, interleaved ABBA on CPU 7. Both live and peak PHP allocation increased by 52,096 bytes. This includes loaded implementation code. All 19 emitted files compared byte-for-byte equal. These are preparation samples only. No end-to-end compile or execution speedup is claimed.

## CP7–CP10 — imported handle copies

Baseline `63a371b71`. The [provider contracts](../../database_desktop_modules.md#copying-imported-handles)
now specify shared state for all six reviewed handles. There is one generated
retain implementation per published handle and one shared PHP permission trait.

| Slice | Decision and evidence |
|---|---|
| CP7 | Layouts retain immutable descriptions. Buffered result copies share a fetch position. Statements share execution and close state. An application shares its queue, an event retains the delivered snapshot and a view shares pending reply tickets. |
| CP8 | Publish `copy: retain` for the six handles. Preserve the existing whole-body proof for retained parameter slots. Test both alias orders and copying through a generic call. |
| CP9 | Generate the storage header map from the same opaque resource declarations and nullable publications used by the native generator. Exclude field records and whole results. Native success observation uses the existing result adapter. |
| CP10 | The [grouped fixture](../../../compiler/tests/compiler_capabilities/imported_copy.py) uses a private database and virtual display. It combines ordinary and generic calls in one program for the enabled modules and runs C++ and LLVM. The desktop integration fixture also consumes one ticket through two aliases. |

A provider's handle representation and its permission to copy remain separate.
The compiler still has concrete cleanup and runtime adapter cases. This pass
removed 13 manual resource-header entries and reduced the native handle
classifier from 30 to 11 type predicates. The remaining predicates include
records and collections. No native layout or helper ABI changed.

### CP11 discussion

Audit thread affinity separately. Start with `ui_app`, `ui_window`, `ui_event`
and `webview`. Track final release through the queue, retained window and
WebKit view as well as direct toolkit calls. Include captures, cancellation,
exception cleanup and shutdown. Existing segment workers have a closed set
of eligible types. Cooperative suspension alone does not establish a thread
crossing. Distinguish shared database state and required serialization from
a toolkit requirement to execute on a particular thread. No new concurrency
permission or affinity mechanism is included in CP7–CP10.

### CP7–CP10 verification on dev002

Enabled mysqli, UI and Webview with the default preset for both revisions.
The private SDK directory supplied JSON-GLib development headers matching
the host library. The default suite at 24 jobs went from 960/987 to 962/988.
The new grouped test and the previously failing Webview integration passed.
All 26 remaining failures also occurred on the baseline. The older mysqli
integration fixture still encounters result extraction and operator errors.
The grouped native test passed in 2.79 seconds in isolation, including the
nullable event round trip and exit through an application alias. The separate
LLVM desktop run verified one-shot replies and navigation with the same
local HTTP fixture. The host emitted libunwind compatibility warnings during
that run.

| Preparation fixture | Baseline | CP7–CP10 | Change |
|---|---:|---:|---:|
| Storage | 6.590 ms | 6.598 ms | +0.11% |
| Authored generic records | 13.555 ms | 13.537 ms | −0.14% |

Using the same interleaved methodology as CP1–CP6, live and peak PHP
allocation increased by 1,496 bytes. The timing distributions overlap.
All 19 emitted files for the two fixtures were byte-identical across revisions.
The optional publication gained six copy trait inclusions and a 15-line
header table with 13 entries. No generated dispatch branches were added.
These measurements do not establish end-to-end compile or execution speed.

Both grouped executables also passed with ASan and UBSan on the emitted
units and adapters. Leak detection was disabled and the provider archives
were reused without sanitizer instrumentation.

### CP11 audit at 0118ad62b

Baseline observations before CP11. The implementation and verification follow the audit.

| Boundary | Evidence | Consequence |
|---|---|---|
| Joined workers | [Grant preparation](../../../compiler/04_analyze/prepare/mt_provisioning.php), [signature checks](../../../compiler/04_analyze/prepare/functions.php#L366), [worker checks](../../../compiler/04_analyze/prepare/mt_safety.php) and [syntax traversal](../../../compiler/04_analyze/prepare/mt_traversal.php) | The caller evaluates scalar bindings before launch. Segment data is restricted to numeric and boolean scalars and recursively isolated structs. Hash keys have separate read rules. Worker helpers are checked transitively. Runtime calls, globals, indirect calls and unaudited syntax are restricted. |
| Suspension | [Async contract](../../async_await.md) and [runtime event loop](../../../runtime/src/async/task.cpp) | Direct cooperative awaits resume on the driving thread. Sleeping or retaining a frame does not itself cross threads. |
| Application owners | [Application control](../../../tools/api_generator/templates/ownership/application_control.cpp.tpl) and [backend support](../../../compiler/05_backend/native/owner_support.hpp) | Strong and weak counts use ordinary increments and decrements. The standard smart-pointer guarantees for separately published native owners in [the ownership specification](../../ownership_slice.md) need clearer scoping. Do not infer cross-thread use of application owners from their payload. |
| Desktop calls | [UI provider](../../../runtime/src/ui/ui.cpp) and [Webview provider](../../../runtime/src/webview/webview.cpp) | The first successful GTK initialization establishes the owner thread. Many entry points check it. Event getters read stored data. A failed operation, false, absence or a no-op are all possible depending on the operation. |
| Last release | [Resource lifecycle](../../../tools/api_generator/templates/resources/lifecycle.cpp.tpl), [UI state](../../../runtime/src/ui/ui_private.hpp) and [view detach](../../../runtime/src/webview/webview.cpp#L20) | The last decrement deletes state inline. A queued or retained event keeps a window and possibly a view. Releasing the queue, a capture, a field or an unwind temporary can reach toolkit teardown indirectly. There is no dispatcher for off-thread final release. |

Focused temporary PHP-flavor probes used the expanded provider publication and both emission paths. These were admission and emission checks, without deliberately performing wrong-thread toolkit operations.

- Numeric jobs and a plain integer-field segment declaration passed. UI handles, a statement handle, a shared owner, an optional integer and a struct holding a window failed segment eligibility. Direct and transitive UI calls, inline handle and callable bindings, qualified global reads and writes and static writes rejected. Both emitters placed the poll in `value: $x = ui_app_poll($app)` on the caller before join, with only the boolean passed to the job.
- An owned callable capturing the app, a class field, unwind after a retained copy, and a local or parameter surviving an await emitted. No tested joined-worker path admitted the UI handle.
- An inferred local closure capturing the app, a generator retaining it across yield and an async function returning the app reached unsupported scalar lowering on both paths. These require ordinary representation support or a deliberate preparation diagnostic. They do not demonstrate cross-thread access.

### CP11 implementation

| Slice | Outcome |
|---|---|
| CP11.1 | [Ownership](../../ownership_slice.md), [worker admission](../../compiler_entry_v0_2.md#parallel-block-expressions), [suspension](../../async_await.md) and [desktop resources](../../database_desktop_modules.md) distinguish copy, transfer, isolated borrowing and owner-thread use. |
| CP11.2 | [Thread access](../../../compiler/04_analyze/prepare/mt_safety.php) distinguishes transferable numeric and boolean scalars, isolated aggregates, confined values and UI-bound state. No generally shared worker-access permission is granted. |
| CP11.3 | An on-demand walk follows stored fields, base records, enum payloads, ownership edges, carriers and collections. A per-query visited set breaks cycles without retaining declaration generations. Concrete captures can report UI affinity. Erased callables remain confined. The query cannot infer a dynamically selected subclass from a base handle. |
| CP11.4 | Signatures and grants share segment eligibility. Value bindings, worker locals, constants and helper contracts share the scalar predicate. Helper traversal, range checks and caller-side evaluation are unchanged. |
| CP11.5 | Four retained desktop handles declare UI affinity. The generator validates the provider and copy convention, emits a marker interface and guards final deletion. Invalid names, null and a UI designation on a database handle failed focused generation probes. |
| CP11.6 | The GTK claim is serialized and published only on success. A thread-local flag identifies its owner without accepting a recycled thread ID. The last native release checks the flag before deleting state, including shutdown, queued events and unwinding. Native misuse terminates. There is no scheduling or disposal queue. Application ownership counts remain non-atomic. |
| CP11.7 | Local closures snapshot retained handles. Async returns use the caller-owned output slot. Generators keep a retained handle in one aligned frame word and activate cleanup after empty construction, before a potentially throwing initializer. Both emitters use the same parent cleanup chain across resume, failure and abandonment. This covers initialized handle locals and does not generalize every generator expression. |
| CP11.8 | [Preparation and incremental tests](../../../compiler/tests/compiler_capabilities/value_storage_incremental.php) cover recursive UI retention, worker rejections and a nested segment member changing from integer to string and back. The invalid edit preserves published output. Recovery matches a clean build and a no-op revisits zero bodies. [Grouped desktop tests](../../../compiler/tests/compiler_capabilities/imported_copy_ui.phs) exercise both backends. A [native subprocess](../../../compiler/tests/compiler_capabilities/desktop_release.cpp) verifies worker creation refusal and intercepts termination on wrong-thread last release. |

### CP11 verification on dev002

Baseline `0118ad62b` and candidate used the same default preset with mysqli, UI and Webview enabled. The ordinary local publication verified all 39 compiler artifacts. The expanded publication changed four generated PHP declarations and four native destructors. There is one extra last-release guard per desktop type and no added generated compiler dispatch. The prepared metadata snapshot also changed.

The grouped C++ and LLVM runs used a private database and virtual display. ASan and UBSan passed on the emitted units, adapters and native test with leak detection disabled and uninstrumented provider archives. The host still reported libunwind compatibility warnings. The test runner isolates source discovery from parallel emitter outputs after one run discovered the other backend's generated C++ as an input.

| Preparation fixture | Baseline | CP11 | Change |
|---|---:|---:|---:|
| Storage | 6.789 ms | 6.780 ms | −0.14% |
| Authored generic records | 13.962 ms | 13.960 ms | −0.01% |

The previous interleaved protocol used 18 processes per revision and fixture. Live and peak PHP allocation increased by 13,480 bytes. The timing distributions overlap. All 19 emitted files for these fixtures matched byte for byte (978,248 bytes). A two-job segment benchmark also produced identical source and IR (9,043 bytes combined) and identical optimized executables per backend. This measures preparation and selected outputs, not end-to-end compile time.

The final default suite passed 962 of 988 tests on both revisions with the same 26 failures by name. Imported-copy and storage groups took 2.03 s and 1.97 s in isolation. All 26 focused worker probes agreed between the emitters (five emitted, 21 rejected). The unqualified assignment probe that emitted declares a local. Qualified global writes rejected.

| Runtime median | Baseline | CP11 |
|---|---:|---:|
| C++ two-job join | 8.407 µs | 8.328 µs |
| LLVM two-job join | 7.182 µs | 7.241 µs |
| Native app retain and nonfinal release | 3.405 ns | 3.383 ns |
| Native app creation and last release | 46.449 ns | 38.160 ns |

Worker runs used 30 interleaved samples per backend and revision, each timing a process with 200 joins including startup. Initial CPU-pinned measurements varied strongly with scheduling. Identical binaries and overlapping distributions provide no evidence for a worker speed change.

The first guard took the GTK mutex on final release and measured 57.4 ns versus 45.5 ns in its paired baseline. The final implementation uses a thread-local marker and skips repeated initialization locking. In the isolated UI run, a virtual display and one pinned core served 24 samples per revision after warmup in alternating ABBA order. Each process initialized GTK first, then timed one million retain/release pairs and 100,000 create/release pairs. Creation includes allocator and queue costs. The difference is specific to this workload. Native misuse terminates synchronously, with no attempt to recover or transfer destruction.

A separate native shutdown probe failed initialization without a display, retried successfully after restoring the virtual display, unwound a copied window through an exception and released the last window and app through static destruction on the owner thread.
