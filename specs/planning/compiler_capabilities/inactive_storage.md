# Genuine inactive physical storage

Doc Status: planning

Baseline `b04596bd6` · [Construction](../../data_initialization.md#construction-of-a-typed-destination) · [Carrier rules](../../carrier_slice.md) · [CR6 measurements](carrier_reset.md#cr61cr68-formation-and-operation-checks)

## Decision for review

Start with ordinary destinations. A deferred record can allocate and throw even when the program never initializes it. Fixing optional layouts alone would leave the same behavior in locals, required fields, snapshots and return destinations. Preserve legitimate defaults, including defaultable members that a constructor later overwrites.

Inactivity belongs to a **place**. Its type supplies the operations that can start and end a lifetime. An absent nullable, an empty handle and a failed result are live values. Their payload can be inactive. A moved-from native object can still require destruction. These states cannot share one unconditional cleanup rule.

## Observations on dev002

Temporary PHP-flavor modules imported JSON. Both emissions from `compiler/tools/lowered_ir.php` were compiled with Clang at -O0 and linked to the native runtime. A native harness used linker wrapping of the complete-object reader default constructor (`_ZN4scpp16json_pull_readerC1Ev`). Each entry ran normally, then with an integer exception injected immediately before attempt one or two. The harness caught that exception outside the generated function. Source failures used a caught Simple C++ Exception. These are counts of default construction attempts, excluding copy and move construction. They measure observable extra failure points, not elapsed time or leak freedom.

```php
struct Needs {
    public json_pull_reader $reader;
    public int $n;
    public function __construct(int $n) { $this->n = $n; }
}
function fail():int { throw new Exception("early"); }
```

| Independent entry, including creation of the source where shown | C++ | LLVM | Required defaults |
|---|---:|---:|---:|
| Integer control | 0 | 0 | 0 |
| Declare `$v Needs;` and return 1 | 1 | 1 | 0 |
| Direct `$v Needs = new Needs(1);` | 1 | 1 | 1 |
| Deferred declaration then `$v = new Needs(1);` | 2 | 2 | 1 |
| Direct construction then `$w = $v;`, read w.n | 2 | 2 | 1 |
| Direct construction then `consume($v)` by value, read parameter.n | 2 | 2 | 1 |
| Receive factory return `new Needs(1)` | 1 | 1 | 1 |
| Direct `new Needs(fail())` | 0 | 0 | 0 |
| Receive factory return `new Needs(fail())` | 1 | 1 | 0 |
| Outer constructor initializes a required Needs child directly | 1 | 1 | 1 |
| Outer constructor throws before initializing that child | 1 | 1 | 0 |

Every listed attempt could propagate the injected exception on both backends. In particular the second attempt escaped on copy and by-value delivery even though the reader copy constructor is nonthrowing. In the successful factory control the count hides the timing. C++ emits `r_Needs s0{};` before `fn_make(s0)`. LLVM calls `scpp_json_pull_reader_default_field` before invoking the factory. The factory uses the already initialized output. This explains the different failure behavior. Keep the two failing expressions as a paired test.

## Where the assumption enters

1. [A symbolic place](../../../compiler/05_backend/lowering/scalar_ir.php#L513) reserves an identity. LLVM [allocates space](../../../compiler/05_backend/emit_llvm/function.php#L25) independently of initialization. Both are useful foundations.
2. [record_layout_slot](../../../compiler/05_backend/lowering/record_values.php#L40) immediately begins a record, recursively initializes managed fields and registers cleanup. Copy staging then [writes into live fields](../../../compiler/05_backend/lowering/record_values.php#L86). A textual inventory of calls to record_slot and record_layout_slot gives 27 sites in ten lowering files after excluding the two declarations. This includes the wrapper forwarding call. It measures review scope, with no claim that all 27 are defects.
3. [C++](../../../compiler/05_backend/emit_cpp/function.php#L516) emits an aggregate default or native model slot and skips explicit member initialization. [LLVM](../../../compiler/05_backend/emit_llvm/function.php#L455) relies on explicit member operations. Removing either operation alone would break parity.
4. [Deferred locals](../../../compiler/05_backend/lowering/records.php#L50) use that same slot. Skipping a [required field initializer](../../../compiler/05_backend/lowering/records.php#L429) cannot undo the earlier physical default. [Optional records](../../../compiler/05_backend/lowering/optional_records.php#L89) acquire the whole layout before storing absence. Presence gates authored cleanup while physical members can already be live.
5. [Fresh take bindings](../../../compiler/05_backend/lowering/function.php#L314) are allocated at block entry, including [record outputs](../../../compiler/05_backend/lowering/optional_records.php#L609). Reserve their addresses early where needed. Start each output lifetime only on its producing edge. Inspect [call snapshots](../../../compiler/05_backend/lowering/calls.php#L595), [returns](../../../compiler/05_backend/lowering/returns.php#L206), [finally saves](../../../compiler/05_backend/lowering/handlers.php#L99) and conditional joins together. A reference to an existing destination always retains its original lifetime contract.

## Family inventory

The table records static inspection. Runtime measurements above concern reader-bearing records only.

| Family | Current storage behavior and boundary |
|---|---|
| Integers, floats, bool, null, integer enums | Scalar places and split carrier words can exist before a store. Preserve required zero, false and null defaults and enum admission. Inactive bits need no read or drop. Void and never have no value slot. |
| Payload enums and restricted unions | [Enum layouts](../../../compiler/05_backend/lowering/declarations.php#L536) reserve case fields. [Union activation](../../../compiler/05_backend/emit_cpp/function.php#L521) already uses placement construction. Distinguish a valid tag from completion of a managed case before extending these layouts. |
| Strings, nullable text, builders and errors | [String initialization](../../../compiler/05_backend/lowering/strings.php#L184) can construct directly. Some joins seed empty text before writing. [Errors](../../../compiler/05_backend/lowering/errors.php) and native outputs may require live destinations. Preserve pinning, borrowing and provider contracts. Builders and Exception retain their field restrictions. |
| Structs, data records, value classes and instantiated generic records | Ordinary field defaults are real. Required fields, deferred locals, copy stages and hidden results have the coupling above. Symbolic storage cannot imply DefaultConstructible. Apply the same plan after substitution. |
| Shared classes, explicit shared, weak, unique | Empty handles are valid. [Owner allocation](../../../compiler/05_backend/native/owner_support.hpp#L22) separates bytes from a construction callback, including direct copy, but field construction can default the entire payload. Preserve retain, lock, take, thread affinity and final release. Never infer handle ownership from byte copyability. |
| Nullable and all three result protocols | Split scalars already have cheap inactive payloads. Aggregate backing is initialized eagerly. Reset can [replace fields with empty values](../../../compiler/05_backend/lowering/optional_records.php#L370). Failure, success with absent inner payload and consumption remain distinct. Runtime wrappers keep their published representation. [Sequence carriers](../../../runtime/src/sequence/carrier_semantics.hpp#L10) show a real empty alternative. |
| Native providers and resource handles | [Opaque slots](../../../compiler/05_backend/lowering/native_values.php#L179) already choose default or direct copy construction before guarding. Some calls request the default first. [Native checks](../../../compiler/05_backend/lowering/declarations.php#L215) validate layout and operations. Check each published output as live assignment or fresh construction independently. |
| Fixed arrays, vectors, views and hashes | [Fixed arrays](../../../compiler/05_backend/lowering/fixed_arrays.php#L36) initialize live elements. Views borrow. Capacity and occupied entries differ. [Stored values](../../../compiler/05_backend/native/stored_value.hpp) and [sequences](../../../compiler/05_backend/native/sequence.hpp) have placement paths. [Stored optionals](../../../compiler/05_backend/native/stored_optional.hpp) default backing and snapshots. [Hash record bytes](../../../compiler/05_backend/native/application_hash.hpp#L46) have separate ownership. Preserve collection eligibility and defer migration. |
| Mixed and dynamic | [Box initialization](../../../compiler/05_backend/lowering/boxed.php#L94) can seed a real null. Keep runtime kind, active payload and unused destination distinct. No new boxing conversions. |
| Callables, references, generators, async and workers | [Captures](../../../compiler/05_backend/lowering/callables.php#L142) distinguish borrowed slots and snapshots. [Generator frames](../../../compiler/05_backend/emit_llvm/function.php#L152) can persist across exits. Frame allocation or zeroing proves no member lifetime. Carry completion through suspension, abandonment and joined cleanup. Preserve existing capture and grant restrictions. |
| Globals, statics and exported models | [LLVM startup](../../../compiler/05_backend/emit_llvm/unit.php#L354) and [C++ unit emission](../../../compiler/05_backend/emit_cpp/unit.php) establish published defaults. Keep startup and shutdown order. Audit model adapters separately before changing any public field layout. |

## How to admit the reader without naming it

The [reader](../../../runtime/src/json/pull_reader_impl.hpp#L11) allocates cursor state on default construction. Copies retain that same state even before start. Moves transfer it. Delaying allocation inside the provider could change aliasing and failure timing. Keep its default fallible and its inert-default evidence false.

Today [managed_value_storage](../../../compiler/types/definition.php#L258) grants the full carrier set for inert defaults and only staging and transfer otherwise. [CR6](carrier_reset.md#cr61cr68-formation-and-operation-checks) therefore covers 32 of 33 provider fields in the relevant holder profiles. Across all 75 profiles, 56 form nullable and each result family and 55 permit nullable replacement. These are baseline counts. No new admission was tested here.

Derive the ability to leave a slot inactive from representable size and alignment, a supported lifetime implementation and complete active cleanup. Treat an inert default as an optional implementation shortcut only where unobservable. Check each requested constructor separately. Genuine destruction can establish retirement when safe, with no default needed. Replacement still needs safe acquisition and commit. A result success needs its selected construction and cleanup. Keep collection transport independent.

For an absent holder reserve aligned space. For a failed result construct only the selected failure alternative. For a successful new holder invoke the reader default once at its actual field initialization point. For an existing holder copy-construct the reader directly, retaining the same cursor. Reset destroys the live payload once. Refill constructs into vacant storage. Apply the same rules to a second test provider with a throwing default, independent of its name.

## Proposed sequence for discussion

1. Freeze the measured cases, including failure injection, with grouped regression fixtures. Add a non-defaultable provider model, an over-aligned payload and a throwing copy. Keep generated sweeps outside Git.
2. Specify destination state in shared lowering. Distinguish vacant, live and path-dependent destinations. Split reservation from default, copy and move construction, assignment and destruction. A move normally leaves a destructible source. Relocation additionally ends its lifetime.
3. Establish direct construction for records and native members on both backends. Use a typed inactive slot or union in C++ and aligned storage with static operations in LLVM. Start the enclosing object's lifetime correctly. A no-argument construct_at on the whole record would still default all fields. Use member initializers for known inputs and independently activatable slots for deferred members. Preserve native ABI via explicit adapters.
4. Migrate deferred locals and required fields first, then snapshots, return destinations, branch joins, finally saves and take outputs. Define who constructs and who rolls back each hidden output on every edge. Keep existing native output preconditions. Never pass raw memory to an assignment helper.
5. Migrate aggregate nullable and result alternatives. Reuse an existing discriminator only where it exactly tracks completed lifetime. Track partial progress separately during construction, unwind in reverse completion order and publish only on success. Ensure exactly one owner for native destruction and authored cleanup. Preserve the old value during throwing acquisition.
6. Recompute eligibility only after both emitters support the transitions. Replay the 75 profiles, provider and replacement matrices, nested rollback, reset, repeated take, loops, exceptions, suspension and owner confinement. Compare compile time, peak memory, emitted bytes, constructor counts and runtime. Require zero extra defaults in the measured cases and no new provider-specific dispatch.

No public constraints, runtime descriptor dispatch for known fields, ABI changes or collection expansion are proposed. A compile-time proof can eliminate guards for definitely vacant or live slots. Avoid a permanent per-field flag where existing tags, construction order or control flow suffice.

## IS1–IS6 implementation and verification

2026-12-18 · Compared with `b04596bd6` on dev002.

| Slice | Result |
|---|---|
| IS1 | [Grouped sources](../../../compiler/tests/compiler_capabilities/inactive_storage/main.phs) and [native probe](../../../compiler/tests/compiler_capabilities/inactive_storage/probe.cpp) reproduced all eleven original counts on both backends. [Run the driver](../../../compiler/tests/compiler_capabilities/inactive_storage/run.sh) from the root with a JSON-enabled Clang build. |
| IS2 | [Field lifetime operations](../../../compiler/05_backend/lowering/record_values.php) separate reservation, start, copy, move and reset. The metadata default profile selects whether an ordinary field needs guarded storage. Existing inert fields keep their cheaper representation. |
| IS3 | [Private inline storage](../../../compiler/05_backend/native/inactive_field.hpp) uses a typed union. The live bit is set only after successful construction and cleared before destruction. C++ uses the operations directly. [LLVM](../../../compiler/05_backend/emit_llvm/unit.php) reserves matching aligned space and emits only requested slot helpers. Native compilation checks size and alignment. |
| IS4 | [Declared fields](../../../compiler/05_backend/lowering/records.php) start at actual initialization. [Snapshots](../../../compiler/05_backend/lowering/native_values.php) and [calls](../../../compiler/05_backend/lowering/calls.php) distinguish fresh from live destinations. A synchronous authored return of a guarded native value uses fresh output, then commits after success. A pending return crossing finally uses guarded storage. |
| IS5 | [Retirement](../../../compiler/05_backend/lowering/optional_records.php) ends guarded lifetimes directly. The shared [managed storage trait](../../../compiler/types/definition.php) no longer depends on a generated inert-default constant for admission. Provider metadata still controls physical backing. No new public runtime entry points or public layouts. |
| IS6 | The tables below separate runtime checks from frontend and emission coverage. |

### Lifetime checks

All eleven results now match the required column above. The original cases attempted 12 reader defaults in aggregate before the change and six after it. The standalone integer control and both producer failures now attempt zero. The [expanded driver](../../../compiler/tests/compiler_capabilities/inactive_storage/run.sh) checks 15 entries on each backend, with no injection and injection at attempts one and two, for 90 entry invocations. All passed. The four additions cover the following.

- Absence and failed take from all three protocols use zero reader defaults.
- Repeated refill, reset and successful take followed by failed take use one original reader.
- Field read, local copy, field commit, conditional choice, by-value calls, move and a return through finally use one original reader.
- A pair of fields needs two defaults. Throwing at the second leaves the first subject to rollback.

The [native slot test](../../../compiler/tests/compiler_capabilities/inactive_storage/slot.cpp) checks a 64-byte-aligned value with deleted default and copy assignment, throwing copy, nonthrowing move and explicit live counts. This tests the storage primitive independently of provider publication. The module binding contract still requires its published operations. The [JSON integration check](../../../compiler/tests/lowered_ir_modules.py) verifies reservation and reverse cleanup on a throwing field start.

Clang instrumented the probe and generated C++ with ASan and UBSan and the emitted LLVM functions with ASan. Linked runtime archives were reused. The expanded publication driver passed 99 ordinary holder checks and 33 carrier checks on both backends. The driver prints `done` and exits zero. It exercises the real modules' handle lifetimes without opening external resources.

### Eligibility and replay

| Shape, 75 candidates each | CR6 both emit | IS6 both emit | Frontend stops | Lowering stops |
|---|---:|---:|---:|---:|
| Plain field | 62 | 62 | 8 | 5 |
| Direct optional parameter clear | 22 | 22 | 53 | 0 |
| Nullable holder formation | 56 | 57 | 18 | 0 |
| Nullable holder clear | 56 | 57 | 18 | 0 |
| Fresh take of nullable holder | 56 | 57 | 18 | 0 |
| Nullable holder refill | 55 | 56 | 19 | 0 |
| result | 56 | 57 | 18 | 0 |
| result_or_false | 56 | 57 | 18 | 0 |
| result_or_bool | 56 | 57 | 18 | 0 |

All seven gains are the reader-bearing record. Direct nullable reader remains an unpublished runtime specialization. The 18 formation stops comprise two enum initializer requirements, one unique field awaiting move-only aggregates, four deferred collection profiles, two boxed profiles, two builders, Exception, a callable, a segment spelling, a forbidden result field and three special type probes. The additional refill stop is the nested authored destructor without a proved replacement commit. Ordinary field and direct optional parameter rows retain the CR6 boundaries.

The other 2,752 observations matched exactly, including intentional rejections and repeated controls. They comprise 756 field, 600 replacement, 520 control and 876 class rows. Together the nine eligibility shapes and four comparison sweeps give 3,427 observations. Generated matrix inputs remain outside the repository.

### Performance

The seven-entry reader fixture used for the initial audit provides a common input before and after the change. It excludes later carrier cases that the baseline rejects. The timed native driver calls each emitted function 500,000 times and verifies the sum. Median ns per call over 19 alternating trials pinned to CPU 6 on dev002 (Ryzen 9 5950X). No constructor wrapping or sanitizer instrumentation in these builds.

| Operation | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Unused deferred local | 12.34 | 1.24 | 12.86 | 3.30 |
| Direct construction | 12.31 | 12.54 | 12.53 | 14.53 |
| Deferred initialization | 25.73 | 14.75 | 26.18 | 18.90 |
| Copy | 25.48 | 14.75 | 25.94 | 18.66 |
| By-value argument | 25.48 | 14.73 | 25.93 | 18.88 |
| Factory result | 12.31 | 12.30 | 12.75 | 14.49 |

The LLVM cases that already needed exactly one default cost approximately 2 ns more. The generated IR calls separate slot helpers for reservation, start and drop. This warrants a visibility experiment before attributing the full change to one helper. C++ can see the small definitions directly. One internal reader field occupies 16 bytes instead of 8 on this target, including padding. A field can finish before the enclosing record, so the record's presence alone cannot govern partial rollback. The reader itself remains 8 bytes. No flag was added to inert fields. No additional heap allocation is needed for vacant storage.

Six alternating builds per configuration, Clang 18, libc++, -O2 -g0, one compile job, mold, no LTO, PCH or object cache. Reused the same native harness object and runtime archives. The driver renames the emitted entry symbol before linking. Native wall includes compiling the emitted units, symbol adjustment, trace reading and linking. Overall wall also includes invoking PHP and writing output. Frontend and backend are Clang trace totals summed across pieces, with optimizer time nested in backend. Medians are independent.

| Measurement | C++ before | C++ after | LLVM before | LLVM after |
|---|---:|---:|---:|---:|
| Lower and emit, ms | 1.49 | 1.46 | 1.39 | 1.44 |
| PHP process peak, bytes | 22,088,520 | 22,116,944 | 22,127,776 | 22,185,792 |
| Emitted bytes | 4,600 | 6,894 | 8,733 | 11,279 |
| PHP wall, ms | 114.54 | 106.12 | 121.90 | 107.88 |
| Clang frontend, ms | 43.89 | 49.68 | 45.52 | 46.42 |
| Backend including optimization, ms | 9.61 | 14.97 | 16.00 | 20.68 |
| Optimizer, ms | 4.03 | 7.29 | 7.25 | 9.82 |
| Link, ms | 38.19 | 37.43 | 31.80 | 32.87 |
| Native wall, ms | 123.72 | 133.14 | 142.96 | 152.49 |
| Overall wall, ms | 235.50 | 238.60 | 264.25 | 263.89 |
| Executable bytes | 1,420,272 | 1,420,784 | 1,421,888 | 1,422,896 |

Peak native RSS was 3,072 KiB in each sampled run. Separate preparation controls used three runs of ten warm samples each. Median reported storage preparation was 6.746 → 6.730 ms and generic record preparation was 13.563 → 13.513 ms. These small differences do not establish an overall speedup. Native build work grew on the small reader fixture, while overall build wall remained close.

### Regression and code review

The root default presets with JSON enabled and `ctest --preset default -j24` passed 962 of 990 tests on the final tree. The same 28 names failed on the baseline after rerunning with PHP diagnostics directed to stderr. A baseline incremental equivalence timeout passed in isolation and the candidate passed in the full suite. The remaining failures include existing collection behavior, IR expectations, JSON native source admission, generator and qualification checks and style. Normalized style reports matched across both checkouts. The focused incremental storage test and JSON lowering integration passed separately. The five unchanged plain-field lowering stops are vector of float, vector of nullable int, both text builders and Exception.

The physical change is internal. Rebuild compiler-generated callers and callees together. The LLVM output pointer for synchronous authored returns of guarded provider values receives placement construction into fresh storage. Published native runtime outputs keep their existing preconditions. No collection storage migration, generic constraint or new provider-specific branch was introduced.

Handwritten compiler changes include 301 added, 11 changed and nine removed lines. Tests and their runner documentation account for 208 added, five changed and one removed. The generator changed one line and removed one. Under the expanded publication 33 generated constants and 33 blank lines disappeared. The registry retains one physical profile per provider. Line counts pair overlapping replacements in each contiguous edit, with unpaired lines counted as additions or removals. Planning counts include the original audit.

Two examples from shared lowering show where the decision lives.

```php
field_lifetime::guarded($kind) => new lowered_field_lifetime($member, field_lifetime::reserve),
```

```php
$this->function->instructions[] = new lowered_field_lifetime($place, field_lifetime::start);
```

The remaining optimization question is whether LLVM can eliminate redundant guard operations on proved paths without losing reverse rollback on partial construction. Keep the two-field failure test and both direct construction controls when measuring that change.
