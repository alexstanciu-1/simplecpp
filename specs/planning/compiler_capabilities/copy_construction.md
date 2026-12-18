# Composition 1.3 — Copy construction and Copyable

Doc Status: planning

CP1–CP6 implemented. The inventory and initial probes below describe baseline `9154fc041`. See [verification](#verification-on-dev002) for the outcome. See [generic contracts](../../metaprogramming_contract.md), [type uses](../../type_use_modifiers.md#authored-generic-free-functions) and [result use](../../carrier_slice.md#source-result-use).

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

### Unresolved optional handles

Keep ordinary whole-value copies and generic Copyable unpublished for these six until their providers specify the promise. Existing code relying on unchecked copies may now receive a preparation diagnostic. This also affects nullable UI events and webviews and whole copies of the statement hash.

| Type | Decision needed |
|---|---|
| mysqli_stmt | Can an unbound statement be aliased while retaining confinement for bind_param and its caller slots? |
| mysqli_result | Do aliases share row advancement, close and release of buffered rows? |
| mysqli_layout | Is it an immutable shared description or a mutable binding with a shorter lifetime? |
| ui_app | Who can stop the event queue and on which thread can the final owner release it? |
| ui_event | Does copying retain an immutable snapshot, its window and any outstanding reply obligation? |
| webview | What survives navigation, close and outstanding one-shot replies across aliases? |

### Verification on dev002

The default CMake preset and ctest --preset default -j24 gave 955/980 before and 956/981 after. The same 25 tests failed in both runs. These cover collections, IR comparisons, style, generation and native qualification. The isolated copy, construction and storage fixtures passed in 1.38, 1.88 and 1.98 seconds. C++ and LLVM copy executables also produced identical expected output under Clang -O2 with ASan and UBSan, linking the existing runtime archive. The failure probe checks rollback of a staged retained argument, without injecting allocation failure.

In a separate filesystem, process and JSON build, the JSON module test passed. Both filesystem native suites failed on the baseline and candidate. A focused generic file-lock copy and release passed with sanitizers on both backends. FastCGI native configuration lacked fcgiapp.h. The expanded publication was checked at generation and PHP preparation level, without native qualification of every optional module.

| Fixture | Baseline preparation | CP preparation | Live PHP bytes before / after | Output C++ / LLVM bytes |
|---|---:|---:|---:|---:|
| Storage | 6.570 ms | 6.607 ms | 14,873,792 / 14,925,888 | 180,769 / 363,150 |
| Authored generic records | 13.566 ms | 13.581 ms | 15,426,440 / 15,478,536 | 127,034 / 307,295 |

Each process collected fresh trees before timing Program_Preparation, warmed once and reported the upper median of ten iterations. Results are medians across 18 processes per revision and fixture, interleaved ABBA on CPU 7. Both live and peak PHP allocation increased by 52,096 bytes. This includes loaded implementation code. All 19 emitted files compared byte-for-byte equal. These are preparation samples only. No end-to-end compile or execution speedup is claimed.
