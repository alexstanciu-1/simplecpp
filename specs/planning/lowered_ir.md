# Two-stage backend and Lowered IR

Doc Status: planning

## Boundary

Prepare resolves source meaning. Lower turns each prepared body into inspectable typed operations and control flow. Emit translates that body to C++ or LLVM IR. Both emitters must be able to determine behavior from the lowered function, its referenced declarations and layouts, and the operation contracts. The previous callback-based middleware is reference material for this design.

| Resolved before emission | Available to emission |
|---|---|
| Name lookup, access, overloads, inheritance, interface selection | Symbol and field IDs, concrete aggregates, explicit receiver adjustments and dispatch slots |
| Template resolution and collection policy | Concrete types, descriptors and selected operations |
| Ownership, source survival, conversions and evaluation order | Typed values and places, acquisitions, transfers on success, releases, presence checks and failure edges |
| Source loops, foreach, short-circuiting, break, continue, returns and unwinding | Blocks, branches, typed calls, returns, lifetime ends and exception propagation |

Keep source locations and useful names for debugging. Use symbolic fields. The emitter chooses physical offsets, registers, SSA, private ABI and cleanup spelling within the specified semantics and external ABI. A C++ destructor may realize a lifetime end exactly once.

## Two acceptance cases

Illustrative dump for an integer price calculation. The multiplication operation must specify overflow and failure behavior according to the prepared arithmetic contract.

~~~text
total(quantity: i64, unitPrice: i64) -> i64
  amount = mul.i64 quantity, unitPrice
  return amount
~~~

Illustrative dump for by-value iteration over owning handles. Here begin and skip are nonthrowing, the calls borrow their argument, and cursor advancement can fail.

~~~text
visit(items: ref ItemsStorage) -> i64
entry:        cursor = ItemsCursor.begin(items); jump next
next:         produced = invoke next_owned(cursor, out item) unwind unwind_cursor
              branch produced -> body, done
body:         ignored = call skip(borrow item)
              branch ignored -> finish_item, inspect_item
inspect_item: invoke inspect(borrow item) success finish_item unwind unwind_item
finish_item:  drop item; jump next
done:         drop cursor; return 0
unwind_item:  drop item; jump unwind_cursor
unwind_cursor: drop cursor; resume_exception
~~~

Advance publishes one live item on success with a value. End leaves the output uninitialized. A throwing advance cleans its partial output. A body return ends the item lifetime before the cursor lifetime. The selected cursor contract defines mutation visibility. Validate behavior against [collection traversal](../collection_traversal.md) and [expression evaluation](../expression_evaluation.md).

## First implementation

Build, validate, dump and emit one function at a time. Use linear walks, compact instruction lists, canonical type and symbol references, and slots for addressable values. Record direct uses while lowering, distinguishing signature, layout, embedded constant and incorporated body. Emission can add target-specific dependencies. Iterating handles alone need not embed the payload layout. Defer incremental scheduling, parallel lowering and optimization. First gate is readable dumps and matching observable behavior on both targets, including cleanup on failure.

## Implementation order and progress

The opt-in driver now uses published symbol contracts and structured bodies for Categories 1–4. The [migration tracker and measurements](structured_lowered_ir.md#migration-backlog-on-devllvm) record the five verified steps and the first Category 5 case.

Track the new IR and its two emitters. A checked slice has an inspectable dump and a runnable comparison with current C++ on success and applicable failure paths. Add its fixture beside the checkmark. The archived backends supply reference cases. Features listed below follow their existing source contracts and admitted syntax flavors. Discuss any parser or semantic-preparation change before implementation.

| Order | Category | Verified slice | Remaining work and next observable check |
|---|---|---|---|
| 1 | Scalar values and expressions | ✓ i64 literals, initialized locals, multiplication and entry exit conversion. ✓ Mutable i64 slots, plain assignment, and snapshots across writes to locals and by-value parameters. [Mutable fixture](../../compiler/tests/fixtures/lowered_ir/mutable.phs) | Other integer widths, bool, float, conversions, unary and binary operators, comparisons, compound updates and checked arithmetic. Exercise values at the conversion boundaries. |
| 2 | Functions and places | ✓ Single-file positional i64 calls and value returns, including runtime argument count. ✓ Writable i64 parameters bound to named locals and parameters, including forwarding and aliasing. [Reference fixture](../../compiler/tests/fixtures/lowered_ir/reference.phs) ✓ Writable i64 results, forwarded returns and writes through the returned slot. [Reference-return fixture](../../compiler/tests/fixtures/lowered_ir/reference_return.phs) ✓ Direct cross-file i64 reference call and definition, independently compiled and linked. [Two-unit fixture](../../compiler/tests/fixtures/lowered_ir/cross_reference/) ✓ Direct i64 calls with void, readonly views, named/default arguments and mutable or readonly integer packs, including unpacked forwarding. [Category 2 fixture](../../compiler/tests/fixtures/lowered_ir/function_calls/) | Direct-call slice complete for i64. Extend operand types as categories 1, 3 and 5 land. |
| 3 | Declarations, storage and records | ✓ Integer constants, global and static i64 storage, integer-backed enum cases, static scalar calls, flat and nested value records, symbolic field places, defaults and keyed initialization. Cross-file record pass/return by value, independent copies, qualified identities and layout dependencies. [Three-unit fixture](../../compiler/tests/fixtures/lowered_ir/records/) | Extend storage and enum backing/value operations as other scalar widths and strings arrive (categories 1 and 5). Authored constructors and inheritance belong to category 7. |
| 4 | Control flow and lexical scopes | ✓ Signed integer branches, lexical locals, if/else-if/else, lazy booleans, ternary, match and switch fallthrough, while/do/for, Python while-else, resolved break/continue including numbered transfers, and early return. [Cross-file fixture and IR](../../compiler/tests/fixtures/lowered_ir/flow/) · [Skipped effects and exceptions](../../compiler/tests/fixtures/lowered_ir/flow_guard.phs) | Extend condition and selection types as their scalar, string and carrier representations land. Owned cleanups on exceptional edges belong with their first owning operations. Typed foreach is in category 8. |
| 5 | Strings, ownership and cleanup | Verified on three paths. [Concrete unique construction, explicit move, replacement and failed argument cleanup](../../compiler/tests/fixtures/lowered_ir/unique_calls/). [Cross-file string value/readonly/writable arguments and owned or borrowed returns, shared/weak parameters and results, binary length/comparisons, checked byte reads/writes, scalar PHP echo and interpolation in PHP/C++/JavaScript flavors](../../compiler/tests/fixtures/lowered_ir/string_calls/). Owned binary string locals, copy, replace, concatenate, append and self-append, including failure before and after the second initializer. [Three-path lifetime fixture](../../compiler/tests/fixtures/lowered_ir/structured/string_lifetime.phs) and [cleanup edges](../../compiler/tests/fixtures/lowered_ir/structured/string_lifetime.ir). [Shared copy/replacement, weak observation, payload field aliasing and checked empty access](../../compiler/tests/fixtures/lowered_ir/structured/owner_lifetime.phs). Binary literal output, fieldless observable destructors, ordered normal and exception exits. [Cleanup fixture](../../compiler/tests/fixtures/lowered_ir/structured/cleanup.phs) | Binary strings, interpolation and output; initialized lifetimes, copies, moves, replacement and reverse destruction; shared/unique/weak and lock. Verify embedded NUL, aliasing and cleanup of a partially constructed value. |
| 6 | First suspension checks | [Scalar generator with an owned capture and observable local](../../compiler/tests/fixtures/lowered_ir/suspension/generator.phs) verified on all three paths. [Frame states and ordered cleanup](../../compiler/tests/fixtures/lowered_ir/suspension/generator.ir). [Awaited receiver replacement](../../compiler/tests/fixtures/lowered_ir/suspension/await.phs) and [cleanup IR](../../compiler/tests/fixtures/lowered_ir/suspension/await.ir) verified on all three paths for actual suspension, ready success, child failure and empty receiver. | First suspension checks complete. Extend to live traversal cursors in Category 8 and full suspension in Category 11. |
| 7 | Methods, polymorphism and callables | Verified on three paths. [Cross-file inline and heap struct construction, direct void and integer methods, a static method, named/default inputs, independent copies, throwing construction, three-level struct inheritance, hidden private fields, explicit and inherited base constructors, heap class inheritance, fixed parent method calls and by-value shared base arguments (including a required-view failure before a later argument)](../../compiler/tests/fixtures/lowered_ir/methods/). [Virtual dispatch](../../compiler/tests/fixtures/lowered_ir/dispatch/) agrees across three paths for a concrete class, inherited override, static defaults, fixed parent call and a later argument replacing the selected owner. An empty receiver fails before the replacement runs. The same fixture verifies abstract and re-abstract methods, one trait bound to two lexical parents, cross-unit class membership and checked downcasts, including empty and wrong-type failures. Interface calls select two implementations across files, keep the selected owner during argument replacement, and retain interface defaults. Intersection parameters project to both class and interface contracts. A closed two-class union passes and returns one owner and narrows each arm. [Function values](../../compiler/tests/fixtures/lowered_ir/callables/) cover cross-file named callbacks, forwarding, aliased mutable inputs, a capture-free arrow and local scalar captures by value and by reference. Owned closures retain integer and strong-owner captures across return, copy, replacement and unwinding. | Extend operand and capture types with their respective families. See the [Category 7 measurements and coverage](#category-7-on-dev002). |
| 8 | Concrete collections and traversal | Scalar and record vectors, fixed byte arrays, owner-key and aggregate-value hashes, staged hash literals, destructible record values, writable scalar and record traversal, and suspended vector cursors verified on three paths. [Cross-file fixture](../../compiler/tests/fixtures/lowered_ir/vector_prices/) covers a readonly traversal, ordered mutation, independent copies, append, empty inputs and checked indexing. | Six checkpoint slices verified. [Destructor tests and dev002 matrix](#category-8-traversal-suspension-and-keyed-initialization). Extend record field types as their storage and lifetime operations are lowered. Mixed/dynamic packed adapters belong to Category 9. |
| 9 | Conditional values and boxed storage | [Four checkpoints verified](#category-9-conditional-values-and-boxed-storage). Cross-unit nullable i64 and false-sentinel bool, checked extraction, boxed scalar construction, packed and keyed access, copy independence, aliasing and rebinding. | Extend carrier payloads to owning strings and other types, boxed call/return contracts, and additional boxed conversions and nested mutation. Error-bearing results and `take` belong to Category 10. |
| 10 | Errors and exception handling | [Four synchronous checkpoints](#category-10-errors-and-exception-handling) verified across current C++, IR → C++ and IR → LLVM on WSL and dev002. | Extend result payloads and source exception layouts. Suspending handlers belong with coroutine lowering. |
| 11 | Full suspension and runtime integration | Open | Suspending handlers/finalizers, keyed yield, receiver and reference lifetimes across await, blocking entry bridge. Then cover published runtime bindings, module calls, generated selectors and native parallel operations. Track coverage by operation family. |

Use focused WSL checks as each slice lands. Repeat the prepared-to-output benchmark with a representative batch for the new family, splitting lowering and emission and recording peak PHP memory. Broader application, incremental-rebuild and sustained performance comparisons follow on dev002.

## Async, await and yield

Lower suspension to explicit continuations. A named local, selected receiver, bound place, partial initializer or cursor can remain live across suspension. Record which values are initialized and who must release them on each exit. Initially preserve every live value. Each emitter chooses frame layout and native calling convention.

- **Await.** Evaluate the child once. Ready and suspended success paths deliver one result to the same continuation. Failure enters the caller’s exception path. First test an awaited argument that actually suspends after selecting its receiver. Replace the original owner while suspended, then verify the call reaches the selected object. Repeat with child failure and check cleanup.
- **Yield.** Capture arguments at producer creation. Run the body on first advance, convert outputs before publication, and resume after the yield. Breaking traversal of a named cursor leaves it resumable. Destroying it releases active locals in reverse construction order, then captured parameters. Test an unstarted cursor, abandonment after one yield, break and resume, and advancement past the final yield. Check that failed conversion publishes no output.
- **Pending exits.** A suspending finalizer preserves the saved return value, original exception or loop destination. Normal completion continues that exit. An escaping exception replaces it and releases displaced state. Test an inner finalizer that suspends and throws while a return value is pending, then verify outer cleanup runs once.

The producer and task protocols are distinct. Share continuation and lifetime machinery. Follow the admitted boundaries for synchronous generators and cooperative async. [Generator contract](../generators_v0_2.md) · [Async contract](../async_await.md) · [Exception contract](../exceptions_v0_2.md)

## Archive and develop follow-ups

The [December 7 experiment snapshot](https://github.com/alexstanciu-1/simplecpp/commit/d5cefaf2ff58b7b12ea2099935cc71f60562a4e5) preserves the historical implementations and fixtures.

- Primitive integer owners are a general language feature. Port the parser, canonical types, runtime metadata and current C++ support together. Use the archived integer-owner call fixture to verify shared replacement, weak expiration and explicit unique transfer.
- Review resident file detection independently. Develop's frontend reuse test accepts matching size and second-resolution mtime. The archived path also uses inode, ctime and conditional byte confirmation. Test same-size in-place edits and atomic replacement against cold compilation before selecting the shared fix.
- Develop checks MT safety during whole-program preparation. The archive adds persistent worker roots and caller retirement for repeated checks in the LLVM project driver. Carry this over when a resident path needs it and can exercise an unchanged caller after a worker edit.
- Selective preparation callbacks, middleware cache selection and fresh runtime entry points belong with their experimental consumers.

## Scalar increment on WSL2

The opt-in driver accepts a single source file via the standalone frontend, selecting its flavor by extension, or a directory of PHP-flavor sources. Run `php compiler/tools/lowered_ir.php dump compiler/tests/fixtures/lowered_ir/total.phs /tmp/total.ir`. The output modes are `dump`, `cpp`, `llvm` and the reference `current-cpp`. Only lowering reads source nodes. Both emitters consume the same per-function stream. Each emitter uses `unit.php` for translation-unit assembly, `function.php` for function bodies and `packs.php` for variadic operations. LLVM links against the existing runtime archive and two helpers under `compiler/05_backend/emit_llvm/native/`. The `entry.cpp` helper handles process arguments, checked exit conversion and the application exception boundary. The `packs.cpp` helper checks element bounds.

Supported operations are positional free-function calls with exact by-value i64 arguments, i64 literals, parameter reads, initialized scalar locals, signed multiplication, PHP argument count and scalar returns. The initial slice covered immutable operands. The mutable-local increment below extends it with explicit places. The 32-bit native entry check is explicit in the IR. Multiplication follows the current native signed-overflow contract. The [fixture](../../compiler/tests/fixtures/lowered_ir/total.phs) and [expected IR](../../compiler/tests/fixtures/lowered_ir/total.ir) exercise a runtime input, a direct call, a local and the checked entry return.

### Measurements, December 7, 2026

WSL2 x86-64, PHP 8.5.7 CLI, Xdebug off, Clang 18.1.3. Reproduce with `python3 -B compiler/tests/lowered_ir_scalar.py --benchmark` after building the runtime. One warm-up and nine measured fresh PHP processes per mode and input, reversing the run order each round. Each process prepares the same source through the same frontend. Time starts with a prepared unit and ends with complete output text in memory. Parsing, preparation, output file write, native compilation and linking are excluded. Emit includes output assembly and driver overhead. Each column is an independent median.

| Input and path | Lower (ms) | Emit (ms) | Total (ms) | PHP peak (MiB) | Backend peak above prepared baseline (KiB) |
|---|---:|---:|---:|---:|---:|
| total + entry, current C++ | — | 0.351 | 0.351 | 13.86 | 71.7 |
| total + entry, new C++ | 0.072 | 0.017 | 0.089 | 13.86 | 4.6 |
| total + entry, new LLVM | 0.074 | 0.016 | 0.089 | 13.86 | 4.2 |
| 128 functions + entry, current C++ | — | 7.340 | 7.340 | 14.90 | 359.1 |
| 128 functions + entry, new C++ | 0.884 | 0.356 | 1.253 | 14.82 | 60.7 |
| 128 functions + entry, new LLVM | 0.856 | 0.353 | 1.227 | 14.82 | 40.6 |

PHP peak measures live Zend allocator bytes through emission, including the frontend peak. Backend growth is the peak after resetting the meter at the prepared boundary, minus the live bytes at that boundary. The batch is a reachable call chain with one multiply per function. Current/new C++ emitted 34,531/23,792 bytes for that batch. The comparison measures this scalar-only implementation against the general emitter on the same program. It establishes a baseline for following increments.

## Mutable scalar locals on WSL2

One linear pass over the supported straight-line statements identifies plain assignment destinations by prepared binding identity. Each rewritten i64 local or by-value parameter gets one function-local slot. Other bindings keep their immutable operands. A load yields a snapshot; assignment evaluates the entire RHS before storing. C++ emits a native local and LLVM emits an entry-block alloca. Preparation continues to own binding and conversion decisions.

The source computes `before * price` after saving the original price and tripling the current price. All three native paths at `-O2` returned 3, 12 and 27 for argument counts 1, 2 and 3. A second case verifies repeated assignment, self-assignment, and independent caller and by-value parameter storage. [Source](../../compiler/tests/fixtures/lowered_ir/mutable.phs) · [Expected IR](../../compiler/tests/fixtures/lowered_ir/mutable.ir)

Reproduce with `python3 -B compiler/tests/lowered_ir_scalar.py --mutable --benchmark`. Same measurement boundary and nine-run median methodology as the first scalar increment. The batch has 128 reachable functions that each snapshot a local, update it, and use the old and new values.

| Input and path | Lower (ms) | Emit (ms) | Total (ms) | Peak PHP (MiB) | Backend growth (KiB) |
|---|---:|---:|---:|---:|---:|
| weigh + entry, current C++ | — | 0.370 | 0.370 | 13.86 | 71.7 |
| weigh + entry, new C++ | 0.091 | 0.022 | 0.114 | 13.86 | 5.8 |
| weigh + entry, new LLVM | 0.080 | 0.018 | 0.098 | 13.86 | 5.3 |
| 128 functions + entry, current C++ | — | 8.780 | 8.780 | 15.28 | 383.4 |
| 128 functions + entry, new C++ | 1.391 | 0.508 | 1.891 | 15.19 | 92.7 |
| 128 functions + entry, new LLVM | 1.350 | 0.515 | 1.866 | 15.19 | 80.6 |

## Writable i64 parameters on WSL2

Lowered signatures distinguish an i64 value from a borrowed i64 place. Reading a borrowed parameter loads the caller’s slot; assigning stores directly into it. If a previously immutable operand first needs an address at a call, lowering initializes one slot at that point. A forwarded reference reuses its original place. Value operands evaluated before later calls retain their earlier snapshots. C++ spells the formal as `int64_t&`; LLVM passes a `ptr` that permits aliasing.

The callee triples its argument and returns 7. The caller ignores 7, reads its local, and exits with 3, 6 or 9. Additional tests pass the same slot twice, forward a reference, borrow a private value parameter, preserve an earlier argument across later mutation, and reject a literal in the writable position. [Expected dump](../../compiler/tests/fixtures/lowered_ir/reference.ir) · [WSL parity harness](../../compiler/tests/lowered_ir_scalar.py)

Reproduce with `python3 -B compiler/tests/lowered_ir_scalar.py --reference --benchmark`. The 128-function batch forwards one caller slot down a reachable chain. Each link writes the slot and the final link triples it. Same prepared-input to in-memory-output boundary and independent nine-run medians as above.

| Input and path | Lower (ms) | Emit (ms) | Total (ms) | Peak PHP (MiB) | Backend growth (KiB) |
|---|---:|---:|---:|---:|---:|
| triple + entry, current C++ | — | 0.333 | 0.333 | 13.86 | 72.0 |
| triple + entry, new C++ | 0.087 | 0.020 | 0.105 | 13.86 | 6.2 |
| triple + entry, new LLVM | 0.094 | 0.017 | 0.113 | 13.86 | 5.8 |
| 128 functions + entry, current C++ | — | 7.251 | 7.251 | 14.91 | 362.7 |
| 128 functions + entry, new C++ | 1.095 | 0.452 | 1.548 | 14.86 | 100.7 |
| 128 functions + entry, new LLVM | 1.163 | 0.374 | 1.541 | 14.86 | 82.7 |

## Returning an i64 reference on WSL2

Organize lowering by semantic responsibility. `scalars.php` discovers unit signatures, `function.php` owns the current body, storage and aliases, and `expressions.php` selects value or place evaluation and lowers calls. Both emitters consume the target-independent definitions in `scalar_ir.php`. Introduce a separate file when a feature has a distinct contract, such as cleanup or control flow.

Preparation already identifies the writable parameter that a returned reference originates from. The lowered signature carries its index. A reference call produces a place. A lexical alias keeps that place, and reading it as a value emits a load at the read site. The fixture writes through the call result, then loads the original caller slot. C++ returns `int64_t&` and LLVM returns `ptr`. [Expected IR](../../compiler/tests/fixtures/lowered_ir/reference_return.ir)

WSL2, Clang 18, native parity at `-O2`. The basic fixture returns 3, 6 and 9. A side-effecting forwarded return used first as a snapshot and then as an alias returns 24, 96 and 216. All three paths reject returning a copy local. The 128-function batch forwards one reference through every frame. Reproduce with `python3 -B compiler/tests/lowered_ir_scalar.py --reference-return --benchmark`. Nine measured runs in alternating order after one warm-up, prepared input through in-memory output. Columns are independent medians.

| Input and path | Lower (ms) | Emit (ms) | Total (ms) | Peak PHP (MiB) | Backend growth (KiB) |
|---|---:|---:|---:|---:|---:|
| select_slot + entry, current C++ | — | 0.332 | 0.332 | 13.86 | 72.0 |
| select_slot + entry, new C++ | 0.096 | 0.021 | 0.117 | 13.86 | 6.2 |
| select_slot + entry, new LLVM | 0.086 | 0.017 | 0.102 | 13.86 | 5.8 |
| 128 functions + entry, current C++ | — | 3.383 | 3.383 | 14.55 | 305.9 |
| 128 functions + entry, new C++ | 0.631 | 0.258 | 0.888 | 14.63 | 83.7 |
| 128 functions + entry, new LLVM | 0.692 | 0.222 | 0.926 | 14.64 | 71.7 |

## Returning a caller slot across two source units on WSL2

The opt-in driver also accepts a flat directory of PHP-flavor sources with `main.phs` as entry. Existing program preparation resolves the provider. Lowering shares the prepared signature index across units and streams each body into its own unit’s emitter. The caller imports `select_slot`; the provider returns its writable argument. The new C++ and LLVM callers store through the returned reference and reload the original slot. Current C++ calls the provider and writes to the original slot using the known reference origin.

[Caller IR](../../compiler/tests/fixtures/lowered_ir/cross_reference/main.ir) · [Provider IR](../../compiler/tests/fixtures/lowered_ir/cross_reference/provider.ir). The focused test compiles each unit separately at `-O2` without LTO and links the existing runtime archive. Current C++ adds its generated entry adapter, LLVM adds its native bridge, and new C++ puts the entry adapter in the caller unit. All three executables returned 3, 6 and 9 with empty stdout and stderr.

Run `python3 -B compiler/tests/lowered_ir_scalar.py --cross-reference --benchmark`. WSL2 backend-only timings for the **whole two-source program**, from prepared input through in-memory output. Nine fresh PHP processes per path after warm-up, alternating order. Each column has its own median. Backend growth is measured above live PHP memory at the end of preparation.

| Path | Lower (ms) | Emit (ms) | Total (ms) | Peak PHP (MiB) | Backend growth (KiB) |
|---|---:|---:|---:|---:|---:|
| Current C++ program emitter | — | 0.450 | 0.450 | 13.87 | 73.1 |
| New C++ | 0.094 | 0.030 | 0.125 | 13.87 | 6.6 |
| New LLVM | 0.096 | 0.035 | 0.126 | 13.87 | 6.8 |

## Category 2 direct calls on WSL2 and dev002

Preparation owns readonly admission, exact storage binding, permitted mutation paths, and named parameter slots. Lowering evaluates explicit operands in written order and then places the resulting values or addresses into positional call order. Omitted scalar defaults become immediates. Void calls produce no value. Integer packs capture the element values, including the empty pack. Unpacking existing integer vector storage takes an independent snapshot. New C++ uses the existing vector runtime. LLVM uses a private address/count pair with call-local storage. Larger packs and bounded stack usage merit a separate representation measurement before scaling up this prototype.

The WSL2 test compiles separate objects at `-O2` and compares exact process results across current C++, Lowered IR → C++ and Lowered IR → LLVM. The integrated fixture exits 180, 104 and 28 for argc 1, 2 and 3 (POSIX exit statuses). It checks forwarded readonly observation after mutation, written order of side effects, default insertion, void fallthrough and explicit return, empty/single/multiple pack inputs and unpacked mutation isolation. The guard test compares a checked out-of-bounds failure and diagnostics for writing through a readonly alias or pack, escaping it as a writable reference, and binding a literal. The broader ordinary-type fixture exercises current C++ and preparation while the new emitters cover the i64 family. [Caller IR](../../compiler/tests/fixtures/lowered_ir/function_calls/main.ir) · [Provider IR](../../compiler/tests/fixtures/lowered_ir/function_calls/provider.ir)

On dev002 (PHP 8.5.12) the same staged compiler measured prepared input through complete in-memory output. One warm-up, nine fresh processes per path, alternating order. Each column has its own median. Peak PHP includes earlier frontend work. Backend growth is the additional live peak above the prepared baseline. The batch has 128 reachable wrapper functions in eight units, plus the provider and entry units. WSL2 and dev002 independently linked and ran the batch with all three paths (exit 10). The dev002 native readonly parameter, callable and metadata-provider regressions also passed. Reproduce with `python3 -B compiler/tests/lowered_ir_scalar.py --verify-calls-batch` and `--measure-calls --php /usr/bin/php8.5`.

| Fixture | Path | Lower ms | Emit ms | Combined ms | Peak PHP MiB | Backend growth KiB |
|---|---|---:|---:|---:|---:|---:|
| Two units | Current C++ | — | 0.630 | 0.630 | 13.86 | 85.6 |
| Two units | New C++ | 0.116 | 0.048 | 0.165 | 13.86 | 15.3 |
| Two units | New LLVM | 0.118 | 0.059 | 0.177 | 13.86 | 16.6 |
| 128 wrappers | Current C++ | — | 10.347 | 10.347 | 15.97 | 173.6 |
| 128 wrappers | New C++ | 1.770 | 0.943 | 2.718 | 16.05 | 135.7 |
| 128 wrappers | New LLVM | 1.822 | 0.948 | 2.778 | 16.10 | 171.1 |

## Category 3 records and static storage

The three-unit billing fixture defines two namespace-qualified functions named `seed`. Pricing receives an invoice by value, changes a field and returns it. The caller changes fields of the returned nested record and writes a static property. Its result depends on the original invoice, the copy, the static method reading the same property, a global and two constants. The checked dumps show layout, embedded-value, storage and call dependencies per body. Both new targets currently use i64 for integer enum fields; the physical layout is private to each backend.

| Independent provider edit | New C++ and LLVM application units with changed output |
|---|---|
| Add a field to the embedded line | `main`, `pricing` |
| Change the integer value of the issued case | `main` |
| Change the global seed initializer | `model` |

Restoring the original source reproduced the baseline bytes. This check compares complete unit outputs from fresh lowering runs. It measures the potential native invalidation set. The test does not run an incremental scheduler.

On WSL2, all ten focused CTest cases passed. The fixture and a 128-function batch also ran on dev002. The three paths returned 180, 104 and 28 for the fixture and 10, 20 and 30 for the batch, with empty stdout and stderr. Reproduce with `python3 -B compiler/tests/lowered_ir_scalar.py` and the individual switches `--records`, `--record-edits`, `--verify-records-batch` and `--measure-records`.

### dev002 prepared-to-output timings

One warm-up and nine measured fresh PHP 8.5 processes per path, alternating path order. Each column has its own median. The timed interval begins with prepared input and ends when output is complete in memory. Peak PHP includes earlier frontend work. Backend growth is the additional live peak above the prepared baseline. The three-unit fixture uses a real cross-file aggregate call. The ten-unit batch uses 128 scalar-signature functions constructing and copying nested records, plus entry and model declarations. These are bootstrap backend timings; disk output, Clang and linking are outside this interval.

| Workload | Path | Lower ms | Emit ms | Combined ms | Peak PHP MiB | Backend growth KiB |
|---|---|---:|---:|---:|---:|---:|
| Fixture | Current C++ | — | 0.892 | 0.892 | 13.86 | 395.1 |
| Fixture | Lowered IR → C++ | 0.164 | 0.047 | 0.212 | 13.86 | 24.9 |
| Fixture | Lowered IR → LLVM | 0.163 | 0.052 | 0.215 | 13.86 | 26.2 |
| 128 functions | Current C++ | — | 18.785 | 18.785 | 16.97 | 361.9 |
| 128 functions | Lowered IR → C++ | 4.841 | 1.184 | 6.016 | 17.09 | 219.1 |
| 128 functions | Lowered IR → LLVM | 4.814 | 1.560 | 6.374 | 17.21 | 326.6 |

## Category 4 control flow and lexical scopes

Functions now carry named destinations, signed comparisons on evaluated operands, conditional and unconditional transfers, lexical region boundaries and early returns. Direct conditions branch to successors. Expressions needing a result write the selected operand to a common slot. Lowering uses the prepared target of each break or continue. At the first branch, already-defined scalar locals acquire stable storage before either successor can borrow or change them.

In C++, labels and lexical blocks preserve scope exits. In LLVM, a region containing a pack allocation gets a stack mark. An edge leaving that region restores its mark; leaving multiple regions restores the outermost exited mark. A native function return releases the frame. A selected bounds failure propagates through the existing exception boundary. Source-level owning destructors and handler/finalizer edges remain future work.

The two-unit fixture exercises eight input paths, including switch fallthrough, a multi-label match, short-circuit side effects, for updates, a do-while continue and an early return. Additional fixtures cover sibling shadows, numbered continue and break, void calls in a comma-separated for test, skipped versus selected bounds failure, Python while-else on zero iterations, exhaustion and break, and 200,000 variadic pack copies across loop edges. LLVM's verifier accepted all five generated modules on WSL2. The pack executable also returned 17 at `-O0` with a 256 KiB process stack.

Run `ctest --preset default -R '^compiler_lowered_ir_flow'` for the focused native checks. Use `python3 -B compiler/tests/lowered_ir_scalar.py --verify-flow-batch` to compile and run the benchmark on all three paths, and `--measure-flow` to measure it. The batch has 128 reachable functions in eight units plus the entry unit. Each function loops, conditionally skips or exits, updates an accumulator and passes it to the next function. The three inputs return 90, 63 and 3.

### dev002 prepared-to-output timings

PHP 8.5.12, one warm-up and nine fresh measured processes per path in alternating order. Each column has its own median. The timed interval starts with prepared input and ends with complete in-memory output. Peak PHP includes earlier frontend work. Backend growth is the additional live peak above the prepared baseline. The native correctness checks used Clang 18 at `-O2` and the existing runtime archive. Native toolchain and disk-write time are outside these measurements.

| Workload | Path | Lower ms | Emit ms | Combined ms | Peak PHP MiB | Backend growth KiB | Output bytes |
|---|---|---:|---:|---:|---:|---:|---:|
| Two units | Current C++ | — | 0.573 | 0.573 | 13.86 | 82.4 | 3,004 |
| Two units | IR → C++ | 0.204 | 0.068 | 0.272 | 13.86 | 32.9 | 4,251 |
| Two units | IR → LLVM | 0.206 | 0.096 | 0.302 | 13.86 | 33.1 | 4,095 |
| 128 functions | Current C++ | — | 11.159 | 11.159 | 17.11 | 216.9 | 90,752 |
| 128 functions | IR → C++ | 4.889 | 1.823 | 6.738 | 17.54 | 289.0 | 170,634 |
| 128 functions | IR → LLVM | 4.967 | 2.912 | 8.008 | 17.56 | 288.5 | 165,430 |

On the batch, lowering plus C++ emission used 39.6% less elapsed time than current C++ emission. The new C++ produced 88.0% more source bytes. Measuring the effect of those explicit branches and slots on downstream native compilation is a separate comparison.

The [structured IR prototype](structured_lowered_ir.md) records the symbol boundary, counted loop and nested transfer with lexical cleanup.

## Category 7 on dev002

The three backends executed the same multi-unit dispatch and callable projects. The dispatch fixture selected the original override when an argument replaced the owner, and suppressed the argument on an empty receiver. The callable fixture returned an environment containing a heap-owned record, copied the callable, replaced its original binding and invoked the surviving copy. Its destructor printed once before the next statement on success and once during unwinding on a thrown call. Calling an empty owned callable evaluated the argument before raising the native callable error. [Dispatch cases](../../compiler/tests/fixtures/lowered_ir/dispatch/) · [Callable cases](../../compiler/tests/fixtures/lowered_ir/callables/) · [Exact output checks](../../compiler/tests/lowered_ir_methods.py)

Clang 18, libc++, `-O2`, LLD, up to four concurrent application object compilations. One warm-up followed by five measured runs per path in rotating order. Entries are independent medians in milliseconds except PHP peak in MiB. The PHP backend timer starts with prepared source and ends with in-memory output. File writes are outside it. Native object compilation starts a fresh compiler for each unit and includes C++ frontend work on the two C++ paths. The benchmark reuses the runtime archive and native LLVM helper objects. Execution includes process startup and output collection. [Benchmark driver](../../compiler/tests/lowered_ir_methods_benchmark.py)

| Fixture | Backend | Publish | Lower bodies | Emit | PHP backend total | PHP peak MiB | Application objects | Link | Execute |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Dispatch | Current C++ | — | — | 3.336 | 3.336 | 14.16 | 173.441 | 44.411 | 1.123 |
| Dispatch | IR → C++ | 0.226 | 1.131 | 0.685 | 2.037 | 15.25 | 146.482 | 43.731 | 1.077 |
| Dispatch | IR → LLVM | 0.231 | 1.151 | 0.973 | 2.361 | 15.39 | 68.471 | 42.828 | 1.439 |
| Callables | Current C++ | — | — | 1.230 | 1.230 | 13.90 | 897.031 | 47.787 | 1.066 |
| Callables | IR → C++ | 0.053 | 0.533 | 0.417 | 1.003 | 14.55 | 733.495 | 45.524 | 1.054 |
| Callables | IR → LLVM | 0.052 | 0.513 | 0.387 | 0.952 | 14.60 | 34.808 | 41.483 | 1.028 |

A separate executable computes a bill one million times. Each iteration calls a cross-unit function, dispatches through an interface and invokes a returned closure. All three printed `1000002000000` on WSL and dev002. The same executables printed `0` when run with zero iterations. The table gives median elapsed process time from nine measured runs per workload, alternating zero and one million iterations after warm-up. [Execution workload](../../compiler/tests/fixtures/lowered_ir/dispatch_cycles/)

| dev002 at `-O2` | Zero iterations | One million iterations |
|---|---:|---:|
| Current C++ | 1.264 ms | 20.220 ms |
| IR → C++ | 1.197 ms | 6.263 ms |
| IR → LLVM | 1.628 ms | 25.974 ms |

IR → LLVM took 28.5% longer than current C++ for the million-iteration process and 4.15× the time of IR → C++. The measured interface table uses linear lookup. Owned scalar or shared-record captures use an immutable heap environment. Typed callback tests cover integer values and borrows. These combined measurements do not identify how much execution time each operation contributes.

### Optimizer-visible owner operations

The LLVM emitter supplies available_externally definitions for shared retain/release, checked record and callable access, and method-table lookup. Units using owners get the fast paths in their own module. Clang can inline them while compiling each object independently. A last strong release calls the native destructor path after publishing the zero count. Empty receivers, empty callables and failed lookups use the native exception types. Uninlined calls use the native implementation. The native bridge checks the private field offsets and method-entry stride against the IR layout. [IR definitions](../../compiler/05_backend/emit_llvm/owner_fast_paths.ll) · [Native boundary](../../compiler/05_backend/emit_llvm/native/owners.cpp)

Paired dev002 check with Clang 18, libc++, LLD, separate application objects, no LTO and `-O2`. Execution includes startup and output collection. Each executable ran zero and one million iterations in randomized order, with one warm-up round followed by 31 measured rounds. All returned the expected totals of 0 and 1000002000000. Object compilation covers the three application units sequentially, excluding link and prebuilt helpers, with six measured rounds after warm-up.

| Billing cycles | Old IR → LLVM | Updated IR → LLVM | IR → C++ |
|---|---:|---:|---:|
| Zero iterations, median | 1.50 ms | 1.30 ms | 1.41 ms |
| One million iterations, median | 25.24 ms | 8.66 ms | 9.49 ms |
| One million iterations, middle 50% | 24.60–26.01 ms | 7.76–8.86 ms | 9.10–10.25 ms |
| Three application objects, median | 60.17 ms | 70.35 ms | 773.70 ms |
| Linked executable, bytes | 306,832 | 307,504 | 302,168 |

The earlier 6.26 ms IR → C++ timing did not reproduce in this comparison. Both indirect application calls survive in optimized LLVM. The eleven out-of-line ownership and lookup calls per successful iteration are gone. The optimized dispatch and callable checks cover receiver replacement, invalid casts, empty calls and destruction on success and exception. The owner lifetime fixture also passed LeakSanitizer on all three paths.

### Category 8 scalar vector checkpoint

The readonly sum provider and its caller compile independently. The [three-path check](../../compiler/tests/lowered_ir_collections.py) also visits a growing vector through a writable parameter: a future slot replacement is observed and the appended element lies beyond the captured limit. Independent copies preserve their original values. An invalid read preserves stdout and reports the native bounds error on stderr.

On dev002, `python3 compiler/tests/lowered_ir_collections.py --benchmark --php php8.5` timed the traversal of one million runtime-supplied integers, after vector construction, with separate provider objects and no LTO. Median of 15 interleaved runs after one warm-up per backend, Clang 18 at `-O2`: current C++ 2.453 ms, IR → C++ 1.819 ms, IR → LLVM 2.881 ms. All returned 499999500000. The LLVM bridge preserves the native boolean result, allowing a tail jump to the runtime advance operation. The original integer-return bridge took 3.959 ms in a separate run. All three use a per-element runtime advance; no vectorized loop was demonstrated.

The [fixed byte-array fixture](../../compiler/tests/fixtures/lowered_ir/fixed_bytes/main.phs) passes on all three paths for nested literals, row copies, checked indexing, a side-effecting index, and zero logical extent. A failed store checks its index before calling the right operand. By-value foreach now admits fixed arrays in preparation. Parallel WSL checks on the three paths cover zero extent, positional keys, copied rows, selection of the receiver once, visible changes to later bytes, and continue. See the [fixed-array traversal contract](../collection_traversal.md#fixed-arrays).

### Category 8 record-vector lifetime boundary

The [nested record-vector fixture](../../compiler/tests/fixtures/lowered_ir/record_vectors/main.phs) copies a row, edits a retrieved price, and writes the price and then the row back. Current C++, IR → C++ and IR → LLVM produce the prices 4, 4 and 9. On normal and exceptional exit the scope marker precedes ten final price destructor calls. The marker distinguishes scope order. Identical price markers cannot distinguish individual elements.

The [receiver-sensitive variant](../../compiler/tests/fixtures/lowered_ir/record_vector_drop_order/) reads the price’s cents in its destructor. It defines records in a separate source unit and appends a second, differently priced element. All three paths produce `4|4:94:9449|okS|9494449494944` on success and `4|4:94:9449|S9494449494944` on failure, with stderr `stop\n` and exit 1. Each IR cleanup action carries a typed receiver place. Vector storage visits the initialized elements in reverse and passes each element address to its destructor. Append and replacement snapshot their by-value record argument before the destination can change its storage. The current destructor body supports literal output and direct integer field output.

### Category 8 hashes with integer values

The [hash fixture](../../compiler/tests/fixtures/lowered_ir/hash_prices/main.phs) verifies embedded-NUL string keys, insertion order after replacement, independent table copies, and integer-key writable traversal. Both increment and compound assignment update the selected table entry immediately. The hidden iteration key survives independently of the visible key binding. All three backends produce the same byte stream on success and before the missing-key failure (`hash_missing_key\n`, exit 1). The test runs both cases on WSL and dev002. The two IR targets use the published native hash operations. The C++ emitter uses their concrete members and LLVM calls a small private native bridge.

### Category 8 owner keys and aggregate hash values

The [owner-key fixture](../../compiler/tests/fixtures/lowered_ir/owner_hash/main.phs) replaces the first entry through an alias and inserts a second owner with equal fields. It releases both external owners, looks up the first through a weak observer, removes it using a temporary lock, and verifies its destructor runs before the next statement. Empty owners compare equal. Both normal and exceptional exit destroy the second stored owner. The three paths produce `2:19/23|held|19|D4|expired|8|D7`.

The [aggregate-value fixture](../../compiler/tests/fixtures/lowered_ir/value_hash/main.phs) covers integer keys with a two-field integer record, a vector of integers and a nested integer hash. Checked reads copy the value; writing the changed value back to a copied table leaves the original intact. All paths produce `4/7:2|2/9|15/26|`. Looking up a missing nested value preserves stdout and reports `hash_missing_key`. For records the private bridge currently owns a separately allocated byte copy per value; admission here is limited to plain records with integer fields. Vectors and nested hashes use their existing native copy operations.

All seven collection fixtures passed on dev002. Both new fixtures passed the focused WSL runs and standalone LeakSanitizer on all three paths on dev002. A separate WSL AddressSanitizer check passed for owner keys. On the missing-key path it reported an allocation/deallocation mismatch in libc++ exception-string destruction, also reproducible with the preceding scalar hash fixture on current C++.

### Category 8 traversal, suspension and keyed initialization

[Writable vector traversal](../../compiler/tests/fixtures/lowered_ir/writable_vector/main.phs) reloads the selected slot after a separate write, preserves the hidden position through continue and break, and drops the iteration local on throw. The owner-key and aggregate-value hash fixtures now also traverse keyed and value-only bindings and check the table after editing a copied value.

[Await inside foreach](../../compiler/tests/fixtures/lowered_ir/await_vector/main.phs) preserves the cursor across a timer and observes the replacement of the next slot. A failure after the first await drops the active local. [Yield inside foreach](../../compiler/tests/fixtures/lowered_ir/yield_vector/main.phs) captures the input vector by value. Resuming twice prints `4|D7D`. Closing after one yield or unwinding the consumer prints `4|D`. Closing before the first advance produces no output.

Ten collection fixtures passed on all three paths on dev002. Repeating the scalar traversal measurement above gave medians of 2.145 ms for current C++, 1.413 ms for IR → C++, and 2.221 ms for IR → LLVM. These measure integer traversal only.

The eleventh fixture, [keyed hash literals](../../compiler/tests/fixtures/lowered_ir/hash_literals/main.phs), passed on all three paths on WSL and under LeakSanitizer on dev002. Each key and value is evaluated in source order. The IR stages those inputs before checking for duplicate keys. A duplicate in the second entry still prints the third entry’s effects before failure. An exception while evaluating the second value suppresses the third entry. The fixture also verifies independent vector and nested hash values.

[Record-vector traversal](../../compiler/tests/fixtures/lowered_ir/traverse_records/main.phs) now uses one observable loop value. Advancing into the body makes zero authored destructor calls. Editing the loop value to 9 and breaking or throwing destroys that value once, printing `D9`. The current C++ helper preserves atomic output publication when copying can throw and releases native members of internal moved-from storage without invoking an authored destructor. Both IR targets lower the successful selection directly into the published place.

[Writable aggregate traversal](../../compiler/tests/fixtures/lowered_ir/writable_records/main.phs) verifies immediate field updates in vector and hash records and whole-value replacement of nested vectors and hashes. A synchronous writable traversal borrows the selected checked slot. Preparation already protects the wrapper against relocation. A direct call using the same writable variadic element for both an integer reference and a readonly reference observes its own write. Empty packs execute zero iterations.

Before the traversal-contract change, all **13 fixtures passed across three paths** with LeakSanitizer on dev002. At that checkpoint a separate optimized, unsanitized traversal benchmark gave **2.465 / 1.780 / 2.816 ms** for current C++, IR → C++ and IR → LLVM respectively, using the same interleaved protocol above. This measures a million scalar integers. It does not measure record or hash traversal. The three-path tests include normal exit, early break and failure as applicable. The native `packed_storage` test also passed on WSL; the [packed representation](../packed_storage.md) is private, with source-level mixed/dynamic integration tracked in Category 9.

[Destructible record hashes](../../compiler/tests/fixtures/lowered_ir/hash_record_cleanup/main.phs) verify keyed traversal, early break, throw and exhaustion across deletion holes. The slot becomes live after the first successful selection. Normal traversal emits `1=42=7D9` between the setup and teardown markers. Break emits `1=4D9`. A throw emits the same traversal prefix before table and local cleanup. The stored records print `D4D7` when the table releases them. [Hash value lifetime checks](../../compiler/tests/fixtures/lowered_ir/hash_record_values/main.phs) cover independent table and value copies, replacement, removal, and cleanup of a partially built keyed literal before staged inputs on duplicate-key failure. The bridge supports flat integer-field records with the existing lowered destructor bodies.


On the revised lifetime contract all 15 fixtures passed on all three backends on dev002 under LeakSanitizer (45 fixture/backend combinations). The separate optimized million-integer traversal returned 499999500000 on every path. Medians over 15 interleaved runs were 2.523 ms current C++, 1.808 ms IR → C++ and 2.881 ms IR → LLVM. Focused WSL runs verified vector and hash traces and the native throwing-copy probe, including preserved output/key/position on failure and transfer of an active output. An additional GCC 13 probe stopped in the existing runtime storage headers on unsupported destructor-trait intrinsics; the executable matrix used Clang 18.

## Category 9 conditional values and boxed storage

The [two-unit fixture](../../compiler/tests/fixtures/lowered_ir/conditional_values/) uses the current C++ backend as its executable reference. The [test driver](../../compiler/tests/lowered_ir_conditional.py) checks status, stdout bytes and stderr bytes independently. It verifies both LLVM modules before native compilation. Run it with `python3 compiler/tests/lowered_ir_conditional.py`. Add `--check-leaks` for lifetime checks and `--benchmark` for the two paired workloads.

| Checkpoint | Observable result on current C++, IR → C++ and IR → LLVM |
| --- | --- |
| Nullable calls, replacement and coalescing | A present zero skips the fallback, absence calls it once, and seven leaves its counter untouched. A provider resets the caller’s nullable slot through a reference. A plain zero wraps when passed by value. |
| False sentinel and successful false | Both skip a truthy branch. Only the successful false passes the presence test. Extracting the sentinel raises `carrier_no_value`. |
| Scalar boxes and checked conversion | Check integers, boolean true, a floating literal, null and a string containing a NUL. The string round trip preserves all three bytes. Invalid integer conversions raise `boxed_scalar_kind`. |
| Container identity and access | A mixed copy isolates a keyed write. A dynamic copy shares the write, then rebinding the copy leaves the old container accessible. Two packed appends preserve order. Check count, present and absent indices, checked conversion of a missing key, and cleanup during an exception. |

WSL ran the three paths concurrently. On dev002 the complete Category 9 matrix passed all five process scenarios on each backend with LeakSanitizer. All 15 earlier Category 8 fixtures also passed on each backend.

**dev002, Clang 18, -O2.** Medians of 15 measured rounds after one warm-up, with backend order shuffled per round. Each workload takes a run-time count and returns a checked sum through a separately compiled provider. The timer surrounds only that call. The benchmark executables run without sanitizers.

| Per 100,000 iterations | Current C++ | IR → C++ | IR → LLVM |
| --- | ---: | ---: | ---: |
| Nullable integer return, by-value argument and lazy fallback | 2.509 ms | 0.027 ms | 0.027 ms |
| Update and read a boxed text key, then consume a nullable integer | 20.589 ms | 20.071 ms | 21.060 ms |

In the optimized nullable-only provider on WSL, current C++ still calls the runtime carrier constructor, presence test, getter and destructor. Both new paths pass an inline presence and payload pair. Their optimized loop contains zero calls. The boxed workload still uses the existing runtime on every iteration.

| Prepared program to output, dev002 | Current C++ | IR → C++ | IR → LLVM |
| --- | ---: | ---: | ---: |
| Contract publication | — | 0.040 ms | 0.040 ms |
| Body lowering | — | 0.688 ms | 0.694 ms |
| Emission | 1.122 ms | 0.421 ms | 0.601 ms |
| Total | 1.122 ms | 1.151 ms | 1.331 ms |
| Peak PHP process memory | 13.91 MiB | 14.99 MiB | 15.11 MiB |

Each PHP phase is the median of 11 interleaved sequential observations after warm-up. Total is measured directly. These are small two-unit timings. The private lowered scalar carrier ABI is shared by the two new emitters. Boxed operations use the existing runtime's mixed and dynamic contracts; the native LLVM bridge checks the size and alignment of its stack slots at compile time.

For replacement readiness, category counts measure the breadth of exercised examples. They do not measure the percentage of accepted programs. Comparing the complete current-C++ corpus against IR → C++ remains a separate parity check.

### Category 10. Errors and exception handling

The four fixtures in the [error matrix](../../compiler/tests/lowered_ir_errors.py) compile each provider and caller through all three paths. The matrix checks exit status, stdout bytes and stderr bytes and verifies each LLVM module with `opt-18`.

| Fixture | Observable contract |
| --- | --- |
| `error_take` | A false sentinel leaves the destination unchanged. A present boolean false writes the destination. Each lookup runs once. |
| `error_result` | A cross-unit integer result carries a value or the original exception. Passing the result by value preserves its error identity and its construction site in the provider. |
| `error_regions` | Source-order typed handlers match ancestors, including a bare rethrow after replacing the catch variable. A scalar return saves 17 before the finalizer writes 99. A nested continue leaves a guard and two finalizers in the order `DIO`. |
| `error_exits` | An owned string with embedded NULs survives mutation during finalization. A throwing finalizer replaces the saved return. A native bounds failure runs the destructor and finalizer, prints `DF`, then reports the original failure. Entry range checks, loop breaks and nested lexical rethrows also run through this fixture. |

Lowering records protected destinations, pending exceptions, ordered drops and saved exits. Both emitters consume the same decisions. The [saved-price IR dump](../../compiler/tests/fixtures/lowered_ir/error_regions/saved_price.ir) shows the saved value, guard drop, finalizer, and return or rethrow. The test compares this dump with fresh lowering.

This increment covers synchronous handlers, `result<int>` and fieldless source exception subclasses. Wider result payloads, exception subclasses with application fields and suspending handlers remain open. The WSL focused run passed the four new fixtures and the existing cleanup and conditional regressions.

On dev002 all nine Category 10 scenarios passed on all three paths at `-O2` with LeakSanitizer (27 executions). All eight emitted LLVM fixture modules passed verification and the saved-price dump matched the expected IR. The Category 9 conditional-value regression also passed on all three paths. Clang warned about `#pragma once` in generated C++ translation units that embed the private error helper.
