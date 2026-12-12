# Calibration evidence

Doc Status: planning

| Case | Source and scope | Evidence |
|---|---|---|
| C1 | Compiler mirror, [Source_Frontend::collect](../../../compiler-scpp/compiler/frontend.phs). Constructs a parser from the token stream and immediately calls it. | The probe reduces constructor inputs to isolate local inference. Native call through the resulting object returns 7. |
| C2 | Compiler mirror, [symbol_entry::direct_signature](../../../compiler-scpp/03_parse/collect/structures.phs). Exposes a nullable signature contract over a method returning a nullable concrete declaration. See [interface handles](../../inheritance_v0_2.md). | The reduced example isolates the required interface return. Replacing the returned parser with integer 7 failed preparation with “Unsupported explicit conversion from int64 to Reader”. |
| C3 | OpenM3, `modules/orm/read/runtime/query.phs`, method `slot`. Production uses a membership guard followed by indexing. The alternative uses [indexed coalescing](../../hash_slice.md). | The native probe returned zero for the first alias and checked the exact exception message for the missing alias. |
| C4 | Application scenario inspired by OpenM3, `modules/model/json_reader.phs`, functions `optional_flag` and `read_required_refinements`. Those readers distinguish absent properties from supplied values. A three-state update is a constructed use case. Its score was withdrawn. The flag-based alternative in the report is illustrative. | Native checks kept 9 for an omitted update, cleared 9 for present-null and set 9 to zero for present-zero. |
| C5 | Compiler mirror, [scope::publish](../../../compiler-scpp/03_parse/collect/structures.phs). Traverses a read-only vector and builds separate indexes. The probe reduces the elements to integers. See [existing reference tests](../../../compiler/tests/readonly_parameters_native.py). | Native count on −1, 0, 1 was one. Adding `$values[] = 2;` failed preparation with “Cannot write through read-only reference: values”. Passing `[1]` directly failed with “Reference argument requires stable variable storage: a named local or parameter”. |
| C6 | Reduced closed enum modeled on compiler tags such as [constant_fact_kind](../../../compiler-scpp/types/conversion.phs). The label function is illustrative. See the [match contract](../../match_v0_2.md). | Removing the default failed with “Match requires a default arm”. Adding `case name = 3;` succeeded. The edited binary returned “unknown” for that case, as checked at its entry point. |

## Reproduce the six cases

From the repository root with the configured Clang runtime and layout facts, run:

```sh
work=$(mktemp -d)
probe=specs/planning/phs_language_surface_audit/probes/pilot.phs
php compiler/main.php cpp php "$probe" build/clang/native-layout/facts.json "$work/pilot.cpp"
clang++ -std=c++23 -stdlib=libc++ -Iruntime/generated/public "$work/pilot.cpp" build/clang/libscpp_runtime.a -o "$work/pilot"
"$work/pilot"
```

The baseline binary exited zero. For each edit above, copy the probe and apply that edit independently. To inspect admission, replace the `cpp` subcommand with `prepare` and omit the output path. For the new enum case, change the final label assertion to require `label(Kind::name) === "unknown"` before repeating the native run.

**Separate implementation observation.** Replacing the string match's `default => "unknown"` with `default => throw new Exception("Unknown kind")` triggered “Expression type is not settled” in standalone C++ lowering. The match contract admits throwing defaults. The string-valued fallback in the scored example generated and ran successfully. This probe covers the standalone C++ path.

## Evaluation and vector assignment

E1, E2 and E3 use [evaluation.phs](probes/evaluation.phs). Both `./scpp specs/planning/phs_language_surface_audit/probes/evaluation.phs` and feeding the same file to `./scpp -` exited 0. The assertions observe the skipped RHS, the ordered trace from separate statements, and distinct integer values after mutation of the copied vector. Comparator snippets are illustrative.

## Callback capture

The [closure probe](probes/closures.phs) exited zero through `./scpp`. Its F1 callable returns 7 for offset 5 and input 2 after the source local is changed to 99. Its F2 invocation observes a later write to the referenced local and returns 11. Changing F1 to capture by reference failed with “Owned callable cannot erase a borrowed environment”. Changing the declared closure parameter to string and making the body return the integer offset failed with “Expected exact callable signature function<int64(int64)>”.

## Call boundaries and lazy traversal

The [combined probe](probes/calls-and-yield.phs) exited zero and wrote only `first` through the local launcher. Constructing the unused iterator produced no output. Breaking after the first value left the second effect unexecuted. Named calls yielded the same values after moving the defaulted rate before units and giving units a default for the edited declaration. Both call sites continue to supply units. Replacing the label with `quantity` produced an unknown-named-argument diagnostic.

The earlier variant `function numbers(int $limit): Iterator<int>` used a counted loop with `$i <= $limit`. Standalone lowering rejected the name expression. A parameterized variant with straight-line echo and yields also failed at the integer echo literal. These are implementation observations for the standalone backend. The probe gives direct executable evidence for the parameterless case.

## Checked conversions and typed failure

The [checked-result probe](probes/checked-results.phs) exited zero. Input 255 survived narrowing and conversion back to int. A successful zero replaced the output from an earlier value of 8. The failure preserved 8 and returned the original message through the forwarding layer. Calling the same narrowing function with 256 exited 1 with `integer_cast_out_of_range`. Replacing the cast operand in the function body with constant 256 exited 1 with a source-located range diagnostic. Putting extraction under `||` received the source diagnostic requiring an allowed extraction context. A direct guard passed.

The wire-octet probe constructed a value struct with `["value" => (byte)255]`, passed it to a typed reader and got 255. Passing a bare `uint8` to that reader was rejected. A separate reader taking the built-in `byte` accepted the same `uint8`. Strict equality treated the two spellings identically, and adding the integer 1 to byte 255 yielded 256. Passing constant 256 to the built-in byte parameter was rejected for range. The current [scalar contract](../../compiler_scalars_v0_2.md) describes the canonical alias and supersedes the distinct-byte description still present in the [numeric module](../../numeric_module.md#distinct-byte). The Rust nominal wrapper is reference-based. [Rust struct reference](https://doc.rust-lang.org/reference/items/structs.html).

The PHS arithmetic probes observed `uint8` 255 increment to zero and addition of two `uint8` values produce zero. Adding an `int` 1 returned 256 as an expression, and a compound write of that wider result failed with `integer_cast_out_of_range`. A `catch (Exception …)` did not intercept that tested runtime check. The matching Node probe normalized the circular cursor on typed-array storage and checked the general sum before storing. The branch-local launcher rejected `uint16`, `int32` and `uint64` without the numeric module. The focused PHP preparation test for optional widths passed module isolation, numeric families and incremental recovery. [PHS integer compound write-back](../../compiler_scalars_v0_2.md#integer-compound-write-back--2026-11-06), [ECMAScript ToUint8](https://262.ecma-international.org/16.0/#sec-touint8), [Rust wrapping addition](https://doc.rust-lang.org/std/primitive.u8.html#method.wrapping_add).

A project opted into the numeric module and linked the emitted native units. It verified that `uint16(65535) + uint16(1)` wrapped to a `uint16` zero, while adding a signed `int32` −1 to 65535 produced the `int64` result 65534. Mixed `uint8` and `uint16` binary addition failed preparation. Editing the narrower operand to an explicit `uint16` conversion recovered native execution. A plain integer literal initializing a `uint64` failed with “Unsupported explicit conversion from int64 to uint64” in the same project. This tests that source conversion independently of publishing a native helper whose signature already contains `uint64`. [Optional integer contract](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14).

## Awaiting work

The [async probe](probes/async.phs) exited zero through `./scpp`. A suspended child added one to 41 and the parent relayed 42. Replacing the parent's direct await with `$task = child(41); return await $task;` returned a syntax diagnostic at the await use. The normative direct-call contract explicitly defers task variables.

## Multifile imports

The [consumer](probes/imports/main.phs) imported the [provider](probes/imports/lib.phs) as `unit_rate`. The branch's multifile CLI generated three C++ translation units. Linking those units with the Clang runtime and running the result exited zero. Renaming only the provider from `rate` to `new_rate` produced `Unknown function import: Billing\rate` at the import. Updating the import target and leaving the local alias and call intact recovered native exit zero. The repository's focused `php -n compiler/tests/imports.php` check also passed lookup, diagnostics and incremental recovery.

The standalone launcher takes one file or stdin. The multifile command takes a flavor/path pair per source. Its usage string currently mentions the flavor only once. The tested form is:

```sh
root=specs/planning/phs_language_surface_audit/probes/imports
work=$(mktemp -d)
php compiler/main.php program "$root" main.phs build/clang/native-layout/facts.json "$work" php main.phs php lib.phs
clang++ -std=c++23 -stdlib=libc++ -Iruntime/generated/public "$work"/units/*/*.cpp "$work/entry.cpp" build/clang/libscpp_runtime.a -o "$work/program"
"$work/program"
```

## Owner-controlled property updates

The [property probe](probes/property-access.phs) exited zero through `./scpp`: default count 0, owner increments twice, records 1, and an external copy edit preserves the original 1. Append `$counter->count = 9;` or `$counter->history[0] = 9;` to the probe independently. Both fail with “Cannot modify private(set) property”. Appending `$alias =& $counter->count;` also fails, under the general named-storage restriction for local aliases. That diagnostic does not establish a separate setter-specific alias rule.

## Text literals

The [literal probe](probes/literals.phs) exited zero and verified interpolation, single-quote marker preservation, and byte length. A separate echo emitted UTF-8 é followed by NUL and Z. Writing the same intended bytes using hex escapes received “Unsupported string escape”. A literal source line break compared equal to a newline escape. A PHP heredoc in the PHS source received “Expected variable name”, and `$café` received “Unsupported token”. For the shell heredoc in A01, the shell supplies the source bytes and PHS sees only the body. Nonnamed text `{1 + 1}` was retained as literal text in a quoted interpolated operand.

## Registered expression provider

The [registered invoice example](../../../compiler/examples/query_provider/main.phs) contains a typed provider expression and an ordinary function named `query`. The module has a PHS entry and Simple C++ JS-flavor companion. With the example provider registered through `SCPP_EXPRESSION_PROVIDERS`, the branch's `project` command emitted three C++ translation units. Compiling them against the Clang runtime and running the result printed `7 19 3` and exited zero. The first two values came from factory captures in the two source flavors. The third came from the ordinary same-name function. The sample binds identifiers and creates a typed record. It does not execute SQL.

## Type abstraction

The [concrete specialization probe](probes/type-abstraction.phs) exited zero through `./scpp`. A free declaration written as `function first<T>(vector<T> $items): T { return $items[0]; }` yielded “Expected (” at the parameter-list marker. A scalar-union parameter and result in `function scalar(int|string $value): int|string { return $value; }` each yielded “Union requires two distinct required classes with a common class base”. The existing PHS contract documents [class-based variants and intersections](../../inheritance_v0_2.md).

## Native representation

The [data-struct probe](probes/representation.phs) exited zero and verified independent field updates after assignment. A plain struct also worked when initialized through individual field assignments. The standalone keyed initializer with an ordinary struct declaration received “Keyed initializer requires an explicitly typed published keyed destination”.

A `struct Header` with `uint8` and `int` fields was admitted, but calling `layout_offsetof(Header, length)` received “Unknown function”. A standalone restricted `union Scalar` declaration received “Expected variable name”. Both forms have normative documentation. These observations identify the tested compiler path without inferring an ABI result.

### Project delivery check

A fresh module with `general_api: true`, one PHS entry and an ordinary two-field struct received “Unknown function: layout_offsetof”. Replacing it with the restricted union declaration received “Expected variable name” at the first token. The standalone path produced the same respective diagnostics. A tracked-source search of the active compiler, its mirror, runtime, generator tools and CMake definitions found no offset-query binding. Planning records mention a historical donor surface. The two layout rows are scoped to active branch authoring. The normative contract still describes the intended syntax and semantics.

## Defaults and binding

The [probe](probes/defaults-and-binding.phs) exited zero through `./scpp`. This revises the historical result for omitted `new Item()` defaults. It also confirms typed vector destructuring into two locals.

I reran smaller examples from the earlier audit on the same entry point:

| PHP feature | Current observation |
|---|---|
| Fresh object default | Accepted and executed. The previous “Parameter defaults require literals” observation has been superseded for the tested form. |
| Mutable reference to a bare indexed argument | Rejected. The diagnostic requires named stable storage. |
| Destructuring directly in the foreach binding | Rejected. The parser expected a variable name. |
| Delegated yield | `yield from [1,2]` was rejected. |
| Persistent function-local storage | The `static` local declaration was rejected. |
| Spread inside a vector literal | `[0,...$parts]` was rejected. |

[Earlier missing-capability audit](../php_missing_language_capabilities.md).

## Exact values at dynamic boundaries

The [boxed probe](probes/boxed-boundary.phs) exited zero through `./scpp`. It distinguishes integer zero from digit string, boolean false, floating zero and null, and checks that copying the boxed integer retains it across rebinding. Removing the `is_int` guard made the same probe exit 1 with `boxed_scalar_kind` at extraction. The guarded spelling communicates a recoverable missing-value policy, while the unguarded typed conversion enforces an exact scalar kind with runtime failure.

## Cleanup across exits

The [cleanup probe](probes/cleanup.phs) exited zero and emitted `cleanclean`. A return of 7 survived assignment of 9 to the protected local in finally. A thrown work error reached the enclosing catch with its message intact after cleanup ran. A separate finally that threw displaced a pending return. Editing that finally to return directly was rejected with “Return cannot leave a finally block”.

## Selection and loop exits

The [control-flow probe](probes/control-flow.phs) exited zero through `./scpp`. Removing the subtype guard in `inspect` produced “Unknown method Readable::concrete”. A standalone Python-style foreach completion clause and a PHP goto/label program both received “Expected variable name”. The former observation checks the proposed PHS analogue `foreach (...) {} else {}`, not every way to model normal loop completion. The native `break 2` result verifies a numeric level on the tested loop nesting.

## Ordered tables

A second walk in the same fixture removes pending key `b` at `a` and reinserts it with value 20. The visited keys are `ac` and the final lookup returns 20. The test checks that the original entry is skipped and its replacement lies outside the initial traversal extent.

The [native hash probe](probes/hash-traversal.phs) exited zero through `./scpp`. The visited keys were `01`, `1`, `a\0`, and `a` in that order. After the first visit a write changed the second value to 20 and appended a fifth key. The walk summed 28, which includes the updated value and excludes the new key. The table still contained the fifth key afterward. A Node.js check of the analogous capped Map walk agreed on the sum and retained key count.

## Composing implementations

The [trait probe](probes/traits.phs) exited zero through `./scpp`, requiring 7 through the interface and 14 through a private alias used by the class. Removing `override choose;` caused “Interface implementation requires override”. Adding a second directly used trait with its own `choose` produced “Conflicting trait method choose” and identified both contributors. A PHP-style adaptation combining `insteadof` and an alias in a multi-trait block was rejected. The PHS trait contract allows a private alias on a direct use and declares distinct same-name contributions conflicting.

## Binding and initialization

The [bindings probe](probes/bindings.phs) exited zero through `./scpp`, verifying namespaced global reads, local shadowing and typed constants. Removing `global` from the storage declaration kept an ordinary entry local and made the reader fail preparation. Adding `$seed = 9;` to entry still gave exit zero. Adding it inside the reader gave exit 1 from the probe's assertion because the reader now returned 9. Separate unconditional read-before-declaration and conditional assignment probes both received “Unknown or not-yet-initialized local/global”.

Both arms of an `if/else` assigning a fresh name still left the enclosing PHS return unresolved. PHP returned 1 and 2 for the same statement-shaped function. PHS accepted an unconditional typed declaration initialized by a ternary and returned both expected values. In a separate test, an explicitly typed inner declaration and its outer namesake printed 2 and 1 respectively. An uninitialized integer declaration received the struct-only diagnostic. The rejection in V2 therefore establishes the observed safety outcome for branch-local declarations. It does not show general definite-assignment analysis. [PHS entry binding contract](../../compiler_entry_v0_2.md), [Rust let statements](https://doc.rust-lang.org/reference/statements.html#let-statements).

## Object lookup protocols

The Node probe created an object with a prototype getter reading the receiver's own seed. The getter returned 5, while `Object.hasOwn(value, "count")` returned false. An own property explicitly storing undefined was reported present, while an absent property was reported missing. A get trap attempting to return a different value for a fixed own data property threw TypeError. The corresponding [reference ledger](script-reference-index.md#ecmascript-object-feature-ledger) indexes the protocol.

A fixed PHS class accepted its declared field and rejected assignment to an undeclared field with “Unknown field Value.explicit”. The tested PHP-style property hook syntax received “Expected ;”. PHS method calls and variable collection keys remain available for those different operations.

## Reference return origins

The [reference probe](probes/references.phs) exited zero through `./scpp`, verifying writeback through an explicit alias and independence of an ordinary copy. Returning a new local instead produced “Reference return must originate in its writable parameter”. Adding a second writable parameter of the same type produced “Reference return requires exactly one writable parameter of the return type”.

## Moving and observing owners

The [ownership probe](probes/ownership.phs) exited zero through `./scpp`. Copying a nullable shared handle retained the object until both owning variables were reset to null. The unique struct handle moved successfully and retained field value 8. Removing `move` produced “Cannot copy a local of type unique<UniqueOwner>”. Appending a read of the moved source exited 1 with `ownership_empty_access`. The latter is a runtime observation and does not establish a static moved-from rejection.

## Automatic destruction

The [destruction probe](probes/destruction.phs) exited zero and emitted only `innerouter`. The two inline structs have nested scope lifetimes and an early return of 7. Adding an explicit destructor call immediately before that return produced “Explicit destructor invocation is forbidden”. This probe covers normal early return. The ownership and cleanup contracts separately specify last-owner release, exceptional exits and nonthrowing destructor boundaries.

## Joining object contracts

The [class union and intersection probe](probes/class-unions.phs) exited zero through `./scpp`. A returning positive union branch let the continuation access the other arm's field directly. Passing the sibling OtherExpr in its place caused “Argument must belong to FieldExpr|NameExpr”. A negative interface guard admitted an intersection call after the early return. Removing the guard caused “Argument must statically satisfy Expr&Readable”. The branch body calls methods from both constituents.

## Variable argument tails

The [variadic probe](probes/variadic.phs) exited zero through `./scpp`, verifying empty and populated packs, ordinary arguments, final unpack and copy isolation. An extra argument after the expansion received “Unpacked vector must be the final argument”. Expanding an indexed scalar received “Unpacked argument requires vector<int64>”. The initial `isset($values[0])` probe failed the standalone presence slice. The supported count check tests the pack before reading its first element.

PHP 8.5.7 passed the three call forms from A22a and preserved the original array. Python 3.12.3 passed the equivalent checks with a local list built from the rest tuple and accepted the partial unpack in A22b.

## Keyed producers and delegation

The [keyed probe](probes/keyed-yield.phs) verified native key order and value trace 78. A second producer with `foreach(a() as $x) { yield $x; }` reached the explicit “Nested cursor traversal is deferred” diagnostic. A local vector constructed and traversed inside the producer reached “Unsupported scalar lowering” on the standalone path. This latter case is a lowering observation and does not establish a language-level exclusion of collection traversal.

## Derived declarations and attributes

`python3 -B compiler/tests/reflection_flavors.py build/clang` exited zero. The [fixture](../../../compiler/tests/reflection_flavors.py) compares attribute syntax and selector output over PHS and Simple C++ JS source combinations. It asserts the generated writer's named field, rejects public generated reflection, and verifies that a declaration edit at the internal reflection-binding boundary catches the wrong argument type and recovers after the edit is reverted. The internal binding test does not enable the public reflection path.

PHP 8.5.7 executed a property attribute with named width 18, retrieved it by `ReflectionProperty::getAttributes()`, and confirmed that constructing the reflected attribute preserved that value.

## Numeric identity and promotion

The [numeric comparison probe](probes/numeric-equality.phs) passed through `./scpp`, verifying exact adjacent integers, mixed numeric rounding, integer-versus-float exact comparison and signed-zero equality. PHP 8.5.7 agreed on the tested numeric promotion, exact-kind and signed-zero examples. CPython 3.12.3 distinguished the integer 9007199254740993 from the float 9007199254740992.0 before an explicit float conversion. Node.js distinguished the adjacent BigInt literals but not the analogous Number literals, and distinguished signed zeros using Object.is.

## JavaScript and PHS coercion boundaries

Node confirmed that Map distinguishes Number 1 and BigInt 1n, finds a NaN key and treats negative and positive zero as the same key. Object.is treated NaN as the same value and separated signed zeros. Mixing BigInt and Number in addition threw TypeError. An object-to-primitive hook ran once when adding the object to 1. Simple PHS string conditions observed false for “0” and true for “00”. The scoped results and remaining features are mapped in the [coercion ledger](script-reference-index.md#ecmascript-coercion-and-identity-ledger).

## Lazy presence checks

The [optional-call and hash-assignment probe](probes/lazy-presence.phs) passed through `./scpp`. An absent receiver skipped its argument, a present receiver evaluated it once, zero in a present integer slot skipped fallback, and a missing slot evaluated fallback once and stored 7. A Node check reproduced the same counter and value observations, with undefined supplied by the absent optional call.

## Live module bindings and asynchronous iteration

The Node 22.23.1 module probe used a source module with exported mutable state and a function that updates it, plus an intermediate explicit reexport. The consumer observed 7 after the source's top-level await, then 8 after the function call. Dynamic import returned a namespace with the same current binding and function identity. Assignment through the static import produced TypeError as expected. A separate async generator awaited a value before yielding 7 and emitted `closed` from finally when for-await exited by break. An explicit `export function value(): int` in PHS received “Expected variable name”. [Module and suspension ledger](script-reference-index.md#ecmascript-modules-and-suspension-ledger).

## Parallel writes

The [parallel capture probe](probes/parallel-captures.phs) passed through `./scpp`, verifying cell results 7 and 8 and result entries 0 and 1. Editing both jobs to select the same exclusive segment returned exit 1 with “Overlapping exclusive segments”. The probe verifies the observable admission and output boundaries. It does not claim an observed worker count.

A CT2 follow-up interleaved one marked scalar capture before its write grant and another after its write grant in a second job. Both grants selected the same slot. The marked inputs ran in order, and the finally observer read the original 42 after rejection. The trace `AB:42` ties the capture ordering and unchanged destination to the same rejected batch. [Parallel block contract](../../compiler_entry_v0_2.md#parallel-block-expressions).


## Interface result implementation choices

The [interface boundary probe](probes/interface-boundary.phs) ran through `./scpp`, verifying outputs 7 and 9 from the two unrelated implementing classes. Returning an integer from the second branch produced “Unsupported explicit conversion from int64 to Reader” at the return. The Swift comparison is reference-based.

## Constant evaluation

The [constant dependency probe](probes/constant-evaluation.phs) passed through `./scpp`, verifying the computed match label and the fallback. Replacing the initializer with an ordinary function call returned “Unsupported integer constant expression”. Editing BASE to depend on WIDTH returned “Cyclic integer constant dependency: const:BASE -> const:WIDTH -> const:BASE”. These checks concern integer constant initialization in the current front end.

### Reject overflow in an intermediate constant

For RC8, branch-local PHS and PHP 8.5.7 rejected an initializer computing the signed maximum plus one and then subtracting one. An echo statement appearing before each declaration produced no output. PHS reported the out-of-range intermediate. PHP rejected the float as the final value of an integer-typed class constant. Reversing the operations in either program printed the initial marker followed by the signed maximum. The Rust illustration is reference-based. [PHS initializer probes](phs-reference-index.md#integer-constant-initializer-admission-and-arithmetic), [PHP integer overflow](https://www.php.net/manual/en/language.types.integer.php#language.types.integer.overflow), [Rust constant overflow](https://doc.rust-lang.org/reference/const_eval.html#constant-expressions).

## Callable file bodies

The [entry](probes/file-bodies/main.phs) and [callable source](probes/file-bodies/total.phs) generated three C++ units via `compiler/main.php program`. The native binary exited zero after receiving 42 from the file body. Removing the second argument produced a call-site count diagnostic with the generated file symbol. Selecting the callable file alone as the entry produced “A file with include as cannot be the application entry”. Separately, a leading PHP tag compiled and ran with a deprecation warning. The classic strict-types directive failed with the message that type checking is always enabled.

## Retryable one-time initialization

Build the [entry](probes/file-once/main.phs) and [setup body](probes/file-once/setup.phs) using the multifile command in the import case, repeating the `php <source>` pair for both files. The generated three translation units linked and the executable exited zero, printing only `setup`. The first call evaluated its argument and threw in the setup body. The second call evaluated its argument and succeeded. The third bypassed both. The entry asserted two argument evaluations.

A separate [entry](probes/file-once-argument/main.phs) throws from the argument before the first setup invocation. The second call succeeds and prints 7, and the third skips its argument. The linked binary exited zero and asserted two evaluations. A separate recursive setup using the same literal path compiled, then exited 1 with `Recursive require_once`.

## Membership and completion

A PHS function accepting `const hash<int,string> &` returned true for `isset` on a present zero and false for an absent key. A second PHS program searched a string vector, returned from its loop for a match, and returned “missing” after exhausting an empty input. Both passed through `./scpp`. A CPython probe verified that user-defined membership called `__contains__` once and stopped iteration. Its `for … else` path ran for the empty input. The PHS `foreach … else` form was rejected in the previous control-flow probe.

## Nonfinite numbers and checked truncation

The [floating probe](probes/floating-edges.phs) passed through `./scpp`, verifying unordered comparisons, positive infinity against zero, signed-zero comparison, and truncation of −1.75 toward zero. Appending a three-way comparison of NaN exited 1 with `unordered_comparison`. Appending an int conversion of infinity exited 1 with `integer_cast_out_of_range`. CPython 3.12.3 agreed on the tested NaN relation and truncation and raised OverflowError for int conversion of infinity. PHP 8.5.7 emitted a warning and returned int zero for its tested infinity cast.

The signed-zero probe used unary minus on an underflowing decimal literal. The result compared strictly equal to positive zero, compared three-way as zero and converted to false. Formatting it, positive zero and the sign-flipped result printed `-0;0;0`. Python produced a signed zero too and formatted it with a fractional digit. Node observed equality under `===` and opposite signs under `Object.is`. Rust's sign inspection is reference-based. [ECMAScript numeric comparison](https://262.ecma-international.org/16.0/#sec-numeric-types-number-sameValue), [Rust f64 sign inspection](https://doc.rust-lang.org/std/primitive.f64.html#method.is_sign_negative).

## Bitwise width

The [bitwise probe](probes/bitwise.phs) passed through `./scpp`: arithmetic right shift produced −2 from −3, complement of zero was −1, and shifting 1 to bit 62 produced 4611686018427387904. Separate runtime counts −1 and 64 each produced `shift_count_out_of_range` and exit 1. PHP 8.5.7, CPython 3.12.3 and Node 22.23.1 reproduced the comparator observations in BW1–2. Node used both Number and BigInt forms.

The branch-local launcher evaluated a mask predicate with present, absent and partially present flags. The parenthesized form returned the expected three results. In the constant comparison example, removing the bitwise parentheses made PHS reject the operands. PHP printed 0 for the unparenthesized form and 1 for the intended grouping. Rust’s stronger bitwise precedence is reference-based. [PHP operator precedence](https://www.php.net/manual/en/language.operators.precedence.php), [Rust expression precedence](https://doc.rust-lang.org/reference/expressions.html#expression-precedence).

## Literal bases and dense index boundaries

The PHS standalone compiler accepted `0x10`, `0o10`, `010`, `1e3`, and `1.25e-2` and emitted 16, 8, 10, 1000 and 0.0125. Binary-prefixed and digit-separated cases failed with “Unsupported numeric literal”. A vector of one integer received `sequence_index_out_of_range` for both read and write at index 3. Node reported that index assignment to a sparse array grew length to three and left holes. It also truncated 257 to 1 at an in-bounds Uint8Array index and ignored an out-of-bounds index write, as verified by read and length.

A focused spelling sweep accepted uppercase hex and explicit octal prefixes, decimal exponents with either case of the exponent marker, and decimal literals with either an omitted leading or omitted trailing digit. Both cases of the binary prefix, digit separators in integer and float literals, a hexadecimal exponent, the JavaScript bigint suffix and a Rust-style unsigned-width suffix received “Unsupported numeric literal”. The PHS hex mask and plain decimal limit evaluated to the same integers as the executed PHP binary mask and grouped decimal limit. The Rust illustration is reference-based.

## Comments and token boundaries

The checkout launcher ran `echo 4/**/+2;` with a preceding hash comment and trailing slash comment, then ran `echo 3;`. The output was `63`. It rejected `echo 1/**/2;` near the second number and reported an unterminated block comment at the opening delimiter. PHP also rejected the split number and unterminated comment. Both printed `12` for `echo 1; /* outer /* inner */ echo 2; // */`. The PHS line-comment probe `echo 1; # ?> echo 2;` followed by `echo 3;` printed `13`. PHP instead printed `1` followed by the remaining text after the closing tag. Rust is reference-based for this case.

## Backslash-heavy text

The checkout launcher ran the extended literal probe and checked exact byte equality for a date pattern and an apostrophe-delimited word. PHS and PHP kept a backslash before ordinary letters, reduced doubled backslashes to one and decoded an escaped apostrophe. A doubled backslash immediately before the final quote delivered one trailing backslash. The Python raw path literal was checked locally. Rust's raw delimiters are reference-based.

## Unicode identifiers

The launcher rejected both a local containing U+00E9 and one containing U+0065 followed by U+0301. A separate local with Cyrillic U+0430 in an otherwise ASCII spelling also failed. In Python, assigning the second acute-accent spelling changed the value read through the first. PHP and Node accepted two locals and returned the separate values 6 and 7. Rust's NFC behavior is reference-based.

## Keywords in name positions

The checkout launcher and PHP printed 42 for locals named `$class` and `$match`. A class with a `$class` property compiled through declaration and construction. Adding `echo $row->class;` made the PHS parser report “Expected identifier” at the member, while PHP printed 42. The braced spelling `$row->{"class"}` reached the PHS dynamic-receiver diagnostic. PHS rejected `match` as a method name where PHP accepted and invoked it. Both rejected a free function named `class`. Rust is reference-based.

## Nested type delimiters

The checkout launcher printed 42 for a one-level vector followed immediately by `=` and for a two-level vector with or without a space before `=`. A three-level vector followed immediately by `=` printed 42 from the nested element and 42 from a separate right shift in the same source. The Python annotation and read ran locally. The Rust illustration is reference-based.

## Rethrow and replacement

The [rethrow probe](probes/rethrow.phs) passed through `./scpp`. After rebinding the catch local to a base Exception, bare throw still reached the handler for the original subclass. Explicit throw of the rebound value reached the base handler and carried the replacement message. Replacing the bare throw with the explicit form made the formerly specialized case escape with the replacement message. An earlier direct identity comparison of the two exception handles was rejected with “Unsupported binary operands or operator”, so the native probe asserts dynamic type and message only. Python executed the corresponding bare and explicit raise and observed identity for the original exception.

## Writable traversal

The [native probe](probes/writable-traversal.phs) exited zero and verified in-place element values 3 and 5, followed by an append of 9 after break. Inserting that append into the loop produced “Cannot structurally mutate or borrow the collection during writable foreach”. Attempting assignment to the loop binder after the loop likewise produced a source diagnostic. PHP 8.5.7 executed the corresponding loop and accepted assignment through the remaining alias after break, changing the second value to 11.

## Field parameter initialization

The [native constructor probe](probes/field-parameter.phs) exited zero through `./scpp`, verifying the written field type, independent local parameter, constructor-specific default and supplied override. Removing the required argument produced an argument-count diagnostic. Replacing `set:$id` with an ordinary int parameter and leaving out the field assignment compiled. A separate observer read zero from the scalar field. The latter observation scopes any claim that a missing scalar-field assignment is rejected.

The [field binding admission ledger](phs-reference-index.md#constructor-field-binding-admission) records additional branch-local controls for explicit zero, type mismatch, default fallback, readonly write accounting and an inherited-field binding.

## Ancestor dispatch

The [dispatch probe](probes/ancestor-dispatch.phs) exited zero through `./scpp`, requiring 9 from the base instance and 14 from a derived instance passed through the base parameter. The derived body adds its own virtual hook result to the lexical parent method's result. Changing the overriding parameter from int to float produced the exact-signature diagnostic. Removing the override marker from the hook received “Inherited virtual method requires override”.

## Static methods qualified by a value

The [native qualifier probe](probes/static-qualifier.phs) exited zero and emitted `receiverargument`. A PHP 8.5.7 equivalent emitted the same trace followed by 9, exposing the different target selection. Changing the PHS qualifier to echo and throw instead of returning skipped the argument and exited 1 with the thrown message. The probe tests the ordering and target-selection boundary. It does not measure qualified static data access.

## Backed enum values

The [backed-enum probe](probes/backed-enum.phs) exited zero through `./scpp`, verifying case identity, exact empty and embedded-NUL backing bytes, and name/value extraction. The near-match input without its NUL exited 1 with “Invalid value for enum helper”. Comparing the backed cases from two distinct enum declarations produced “Unsupported binary operands or operator”. PHP 8.5.7 passed the comparable valid decode, rejected the invalid input through ValueError, returned absence through tryFrom, and returned false for a strict cross-enum equality test.

## Ordered range checks

The PHS shorthand `0 < step($calls, 7) < 10` received “Unsupported binary operands or operator”. A program binding the middle value before an explicit conjunction exited zero through `./scpp`, verifying one middle evaluation per check and no evaluation of the upper expression when the lower comparison failed. CPython 3.12.3 verified the same observations with direct chained comparisons. The Simple C++ frontend contract documents chained semantics for Python-flavor source.

A mixed comparison with an exclusive lower bound and an inclusive upper bound tested three effectful calls. The explicit PHS binding and conjunction produced `LMH1` for success at the upper boundary and `LM0` for failure at the lower boundary. A direct Python chain produced the same effect order and boolean results. PHS rejected both the unparenthesized chain and the explicitly nested bool-to-int ordering. PHP rejected the unparenthesized chain in parsing, but accepted `(10 < 5) < 1` and evaluated it to true.

### Rejecting empty runtime intervals

For CC3, PHS and CPython 3.12.3 accepted the inclusive lower endpoint, excluded the upper endpoint and signaled a recoverable failure for both equal and reversed bounds. The four input triples were `(0,0,7)`, `(7,0,7)`, `(7,7,7)` and `(5,7,0)` in value, lower, upper order. PHS returned 42 and −1 for the valid intervals and the caller caught both authored exceptions. An unvalidated PHS predicate selected the ordinary miss result for invalid intervals, which would hide an invalid configuration from the caller. The Rust sketch is reference-based. Its range value accepts runtime endpoints and the caller distinguishes an error from a miss through `Result<bool, EmptyInterval>`. [Rust Range checks](https://doc.rust-lang.org/std/ops/struct.Range.html#method.is_empty), [Rust pattern admission](systems-reference-index.md#rust-range-endpoints-and-admission).

## Fixed-capacity values

The [fixed-array probe](probes/fixed-shape.phs) exited zero through `./scpp`, verifying named constant extent, copy isolation and a valid dynamic index. Appending a read of element 3 either directly or through an index parameter exited 1 with `sequence_index_out_of_range`. Adding a fourth value to the three-element initializer failed before native execution with “Fixed-array initializer must match extent 3”.

### Computed extent edit and fixed-array initialization

For FX3 the standalone baseline printed `3,42`. Changing only the folded width from 3 to 4 failed at the unchanged three-element initializer. Adding its fourth byte printed `4,42`. In a two-source project the provider defined the width, and the consumer imported it for the array type. The retained build and a fresh build reported the same extent diagnostic after the provider edit. The retained build preserved the prior native artifacts. Fixing the consumer emitted the same artifacts as a fresh build. The CPython 3.12.3 sketch accepted the baseline and reported the mismatch through an explicit runtime length check. The Rust illustration is reference-based. [PHS constant extent probe](systems-reference-index.md#rust-const-contexts-and-evaluated-forms), [Rust const contexts](https://doc.rust-lang.org/reference/const_eval.html#const-context).

A zero-extent `fixed_array<byte,0>` admitted an empty literal, reported count zero and ran no loop body. Reading element zero in a separate run produced `sequence_index_out_of_range`. A string key `"0"` on a one-element array failed preparation with `Fixed-array index requires int64`. These branch-local controls distinguish logical bounds from the physical size used in generated storage. [PHS checked indexing](../../index_operator.md), [fixed-array implementation](../../../compiler/types/fixed_array.php).


A two-dimensional `fixed_array<fixed_array<byte,2>,2>` retained both extents. A typed local initialized from row one could be changed to 42 while the original cell retained 3. The trace `2242` recorded the outer count, row count and changed cell. A ragged second row failed preparation with `Fixed-array initializer must match extent 2`. Reading column two in row zero failed at runtime with `sequence_index_out_of_range`. FX4 also ran on CPython 3.12.3 with a two-row list of bytearrays. The explicit bytearray copy kept the original cell at 3 and the edited one at 42. Python expresses the copy explicitly, and its list and bytearray lengths can change. The Rust illustration is reference-based. Its fixed arrays carry both extents and its byte array is copyable. [Python mutable sequences](https://docs.python.org/3/library/stdtypes.html#mutable-sequence-types), [Rust arrays](https://doc.rust-lang.org/reference/types/array.html), [Rust copy semantics](https://doc.rust-lang.org/std/marker/trait.Copy.html).


## Integer power

A PHS function returning the power of two int parameters gave 1024 for 2 raised to 10 and 1 for 0 raised to 0. A separate call with 2 and 63 exited 1 with `power_overflow`. Both ran through the repository launcher.

## Output ordering on failure

The PHS source `function fail(): string { throw new Exception("stop"); } echo "first", fail(), "last";` exited 1. Captured stdout was exactly `first` and stderr contained `stop`. The PHS source `$bad mixed = ["x" => 1]; echo "first", "prefix {$bad} suffix", "last";` also exited 1. Stdout was again exactly `first`, with `boxed_scalar_kind` on stderr. A scalar check `echo "A", true, false, null, "Z";` exited zero with stdout `A1Z`. The PHP 8.5.7 ordered-echo comparison also output only `first` before the exception.

## Fallthrough and nullable selection

The [switch probe](probes/switch-flow.phs) passed through `./scpp`, verifying `zerodefault` for present zero, `default` for absence, and `two` for the final matched case. Its counter recorded one subject evaluation per call. Replacing case 2 with case 0 triggered “Duplicate switch label”. Node accepted the analogous null-to-default case, and PHP 8.5.7 evaluated its null subject as matching case 0 before falling through.

## Loop transfer cleanup

The [native probe](probes/loop-finally.phs) exited zero and asserted the trace `bodycleanupbodycleanup` and the final loop index 1. PHP 8.5.7 passed the same assertions. Adding an outward break inside finally produced “Break/continue cannot leave a finally block”. The PHS variant first introduced the loop index inside the for header and received an unknown-name diagnostic on the later read. Declaring the index before the loop made the final value available to its consumer.

## Signed quotient and remainder

Standalone PHS checks for `divide(-7, 3)`, `rem(-7, 3)`, `divide(7, -3)`, and `rem(7, -3)` exited zero after observing −2, −1, −2 and 1. Calling the same divide function with 7 and 0 failed with `division_by_zero`. The direct decimal int64-minimum literal received a range diagnostic. Constructing it as `-9223372036854775807 - 1` and dividing by −1 terminated the executable with a floating point exception and shell exit status 136. PHP 8.5.7 verified the signed quotient and remainder and rejected the minimum divided by −1 with ArithmeticError. CPython 3.12.3 verified the distinct floor-and-modulo results.

### Native division and remainder boundary

Remainder on the computed int64 minimum and −1 independently terminated the tested executable with status 136. Inspection of generated C++ confirmed division and remainder route to `scpp::int64_divide` and `scpp::int64_remainder`. Their scalar implementations check a zero divisor, then apply native C++ division or remainder. The published compiler arithmetic notes explicitly retain the signed overflow limitation, so the observed signal is evidence for one build and does not establish a guaranteed failure mode. [Scalar implementation](/home/alexv/__AI/simple_cpp/simple_cpp_03/runtime/src/numeric/scalar_semantics.hpp:67), [Compiler arithmetic](../../../compiler/docs/arithmetic.md).

## Boxed container assignment

The [boxed collection probe](probes/boxed-collection-copy.phs) exited zero through `./scpp`, verifying detached writes for a copied mixed table, sharing for a copied dynamic table, and isolation of a later binding replacement. PHP 8.5.7 passed the separate array-copy observation. Node 22.23.1 passed the shared object and binding-replacement observations.

The branch-local launcher ran a known-field snapshot built from a shared table. After the input changed from 42 to 100, the snapshot still held 42. A Node scalar-property copy behaved the same. PHS rejected both direct cross-family casts for tables, both direct casts for scalar values already boxed in the other family, and inserting a dynamic child directly into a mixed literal. The [boxed contract](../../boxed_slice.md) describes native scalar factories when requested, distinct from source-cast admission. The Swift class-to-struct example is reference-based. [Swift structures and classes](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/classesandstructures/).

## Nested boxed writes

The [nested probe](probes/boxed-nested.phs) passed through `./scpp`, verifying detached mutation under mixed and shared updates under dynamic. The initial dynamic nested literal was rejected with “Unsupported boxed conversion to dynamic”. Constructing the child as its own dynamic value before insertion admitted the program. Both a copy of the parent binding and the original child binding then observed the update. PHP 8.5.7 and Node 22.23.1 reproduced the respective detached and shared observations.

## Sentinel and payload states

The [sentinel probe](probes/sentinel-result.phs) passed through `./scpp`, verifying successful zero and false payloads, and a failed extraction leaving the prior output in place. Returning null instead of false_sentinel in either function was rejected with “Null cannot construct this carrier”. A separate `result<?int>` return signature received “Unavailable runtime specialization: result<nullable<int>>” from standalone compilation.

A fresh module enabling `general_api` rejected the same nested signature with the same specialization diagnostic. In a separate standalone attempt, wrapping the nullable int in an authored class and returning `result<Found>` also failed because that specialization was unavailable. The exact nested-result score is scoped to the current branch and carrier contract. Application-specific tagged records remain a different representation.

## Nullable slot reset

The [nullable reset probe](probes/nullable-reset.phs) passed through `./scpp`: reset made both reads absent and assignment of 9 was subsequently visible through the original alias. Calling unset directly on the alias produced “Cannot unset a native alias or reference parameter”. PHP 8.5.7 verified that unsetting the original variable removed its name while the reference alias retained its value of 7.

## Missing keys and present null

A standalone declaration of `hash<?int,string>` and the same declaration in a fresh general-API project each received “Unavailable runtime specialization: hash<nullable<int>,string>”. The [boxed string-keyed probe](probes/boxed-null-key.phs) did run natively: a present null entry was encountered in iteration, null and missing reads both returned null, and zero remained integer. A PHS `array_key_exists` call was unknown, and an indexed mixed `isset` probe was rejected in this standalone profile. PHP 8.5.7 passed the key-existence and nullable value distinction without scanning.

A follow-up verified the built-in receiver `has` method on both `mixed` and `dynamic`: stored null and zero reported present, and a missing key reported absent. That operation supersedes the earlier traversal workaround. Indexed `isset` remained rejected for both boxed families on the local launcher.

## Import kinds and alias scope

The [consumer](probes/import-kinds/main.phs) imported a type, a constant and a grouped pair of functions from the [provider](probes/import-kinds/lib.phs). The `program` command emitted three C++ translation units. They linked with the default Clang runtime and the native executable exited zero. Adding `as unit_rate` to the second function in the group resulted in “Conflicting function import: unit_rate”. Adding a third file in namespace App and calling the otherwise valid alias from its function produced “Unknown function: unit_rate” in that file. This resolves the type/constant admission boundary against the executing branch and the owning namespace contract.

NI3 compiled a root provider returning 7 and an App entry with a local rate returning 3. Linking the emitted units and running the program printed 37 for the unqualified and rooted calls, respectively. Removing the local declaration caused “Unknown function: rate” at an unqualified call. The rooted call still linked and printed 7. PHP printed 37 with both declarations, and 7 for its unqualified call after the local declaration was removed. Rust is reference-based.

## Callbacks with a retained receiver

The [retained-receiver probe](probes/bound-receiver.phs) exited zero through `./scpp`, verifying callability after the binding helper returned and the caller cleared its former owner variable. Replacing the explicit closure with a direct instance method reference produced “Callback reference requires a named free function or explicitly qualified static method”. PHP 8.5.7 passed the direct instance form. Node 22.23.1 passed the analogous explicit `bind` form, with access to receiver state after the original local was cleared.

## Static data qualified by a value

The [static data probe](probes/static-data.phs) exited zero and emitted `receivervaluereceiver`. A write through an expression producing Child as Base changed the inherited storage read through both names. The constant read ran the qualifier before yielding 7. Adding `produce()::LIMIT` as a match label failed with “Match label requires a literal, named constant or enum case”. PHP 8.5.7 passed the comparable runtime reads and writes for the inherited members and emitted the same trace.

## Compound update effects

The [compound-write probe](probes/compound-write.phs) exited zero through `./scpp`, verifying `indexright` and the final slot value 10. A separate integer reference-parameter function using `$target /= $divisor` failed with `division_by_zero` for divisor 0. An enclosing finally printed the original 7. Both observations are scoped to the concrete integer operations exercised.



For CW3, the PHS target selected slot 0 of `[7,2]`. The divisor function wrote 9 to slot 1, printed `right,`, and returned zero. Finally printed `7,9` and the launcher exited 1 with `division_by_zero`. Python 3.12.3 used floor division in the matching zero-divisor probe and caught `ZeroDivisionError` with the same trace. The Rust staged `checked_div` example is reference-based. [Python augmented assignment](https://docs.python.org/3.14/reference/simple_stmts.html#augmented-assignment-statements), [Rust checked division](https://doc.rust-lang.org/std/primitive.i64.html#method.checked_div).


## Fixed-shape results

The PHS record test returned both states and checked that a successful hit at index zero and a miss with the same stored index remained distinguishable by the boolean. The equivalent Python annotated tuple ran for both states. The Swift labeled tuple is reference-based. Separate PHS tests rejected `(bool, int)`, `tuple<bool,int>` and bare `tuple` in the return type position. A boxed mixed list with one item unpacked into two destinations and gave null for the second slot in the tested case.


## Domain arithmetic

A PHS value struct named `Span` took a second `Span` through a `plus` method and returned a new record. The checkout launcher printed 42 for lengths 40 and 2. In separate probes, applying infix `+` to two structs or to a struct and a scalar produced an unsupported-operand diagnostic. The Python protocol example returned the same length and raised `TypeError` on addition with an unsupported scalar.


## Invalid destinations and right-hand effects

The PHS source printed `I` while selecting the index and `R` while computing the adjustment. Valid plain assignment produced `IR2` and valid compound addition `IR42`. Out-of-range plain assignment exited with `sequence_index_out_of_range` after printing `IR`; out-of-range compound addition exited with the same diagnostic after printing only `I`. Coalescing assignment on an existing nonnullable slot printed `I40`, and the invalid variant failed after printing only `I`. Python produced `I` before the invalid augmented assignment and `RI` before invalid ordinary assignment. The Rust illustration is reference-based.


## Coalescing across a replaced parent

The branch-local launcher began with a row containing null. The expression printed `K` for the hash key, `I` for the index and `R` for the fallback. Replacing the row during the fallback produced `KIR78`: 7 replaced the first cell and 8 remained in the replacement row's second cell. Removing the row instead produced the same three effects and failed with `hash_missing_key`. Replacing it with an empty vector failed with `sequence_index_out_of_range` after the same effects.

In Node, direct property `??=` held the initial array reference and stored there even after the map associated the key with a different array. Explicitly reacquiring the map row produced the PHS success result. Rust is reference-based. [Native nested coalescing fixture](../../../compiler/tests/coalesce_nested_native.py), [ECMAScript assignment operators](https://262.ecma-international.org/16.0/#sec-assignment-operators), [Rust mutable map lookup](https://doc.rust-lang.org/std/collections/struct.HashMap.html#method.get_mut).


## Cursor updates as statements

The checkout launcher ran a typed reader taking an integer cursor by reference. Two reads returned 10 and 20 and left the caller's cursor at 2. PHS rejected both prefix and postfix update syntax inside a vector subscript, and rejected using two postfix updates as addition operands. PHP's direct postfix form produced the same valid-index trace as the PHS reader. The Rust illustration is reference-based. [PHS discarded-value updates](../../compiler_scalars_v0_2.md#discarded-value-int64-updates--2026-11-05), [PHP increment operators](https://www.php.net/manual/en/language.operators.increment.php), [Rust assignment expressions](https://doc.rust-lang.org/reference/expressions/operator-expr.html#assignment-expressions).


## Required fields after model edits

The checkout launcher first constructed a data struct from `{id:7}`. Adding an ordinary `int $revision` preserved that call and supplied zero. Changing the new field to source-language readonly without a default made the old call fail with “Missing required argument: revision”. Supplying `revision:0` recovered. Giving the readonly field a declared default of 4 also restored the old call and produced 4. In a separate variant, an authored constructor with `set:$id,set:$revision` made the mutable field required. It rejected the old construction and accepted an explicit zero. PHP’s promoted-parameter version accepted zero and raised `ArgumentCountError` on omission. Swift is reference-based. [PHS named data construction](../../data_initialization.md#named-construction-of-data-records), [Swift initialization](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/initialization/).


## Fixed references to mutable children

The checkout launcher constructed a model holding a readonly child reference. Updating the child through its original binding or through the owner's property produced 8 through the other path. Replacing the child reference was rejected with “Cannot modify readonly property child”. A scalar readonly property also rejected both an external store through a copied model handle and a store from a normal owner method. The attempted local reference alias received the general named-storage diagnostic, so that probe does not isolate a readonly-specific reference rule. PHP also allowed mutation through the readonly field and raised an error on replacing the child. Swift is reference-based. [PHP readonly properties](https://www.php.net/manual/en/language.oop5.properties.php#language.oop5.properties.readonly-properties), [Swift stored properties](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/properties/).


## Computed read access

The checkout launcher returned 4 and 18 from a typed method before and after the meter's source data changed. It rejected the PHP hook declaration at the opening brace and rejected an ordinary field read using the method's name. PHP executed the property hook and returned 4 and 18 under the same edits. The Swift computed property is reference-based. [PHP property hooks](https://www.php.net/manual/en/language.oop5.property-hooks.php), [Swift computed properties](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/properties/#Computed-Properties).


## Indexed model access

PHS read a cell through a typed method, updated it to 7, and caught an authored exception when trying to write −1. The stored cell remained 7. A separate nominal receiver with an `offsetGet` method still failed at a direct subscript with “Indexed read requires a vector, hash, boxed container or readable string”. PHP’s `ArrayAccess` version implemented the same checked update successfully with bracket syntax. The Swift sketch is reference-based and leaves the caller’s failure policy to the setter.


## Computed property names

The checkout launcher ran a computed member compound write from 1 to 7, evaluated the name once and returned null for a missing member. The checked runtime extraction of the resulting counter returned 7. A computed read on a nominal object failed with the dynamic-receiver diagnostic, even for an existing field. Declaring a PHP-style `__get` method on a nominal object did not make an unknown direct field readable. In PHP a property-overloading fixture ran one key expression, updated the counter to 7 and returned null for the absent name. The Rust illustration is reference-based.


## Virtual dispatch and final overrides

The checkout launcher passed a derived instance to a base-typed function and printed 7 from the derived final override. Adding a third class that overrode the method failed with “Cannot override final method”. Removing the derived override marker failed with “Inherited virtual method requires override”. Removing `virtual` from the base instead produced “Nonvirtual method hiding is forbidden”. The PHP base-typed call dispatched to its final derived method and returned 7. Swift is reference-based. [PHS inheritance](../../inheritance_v0_2.md), [PHP final methods](https://www.php.net/manual/en/language.oop5.final.php), [Swift inheritance](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/inheritance/#Preventing-Overrides).


## Operations on an existing type

The native PHS project put a final `Range` in a provider namespace and added a typed `width(Range $r)` in a separate consumer. It linked and printed 3. The branch-local launcher rejected a Swift-style extension block and rejected calling the free function as a member. The PHP free function also returned 3; Swift's extension is reference-based.


## Shared override variance

A derived PHS reader narrowed a virtual return from `Node` to `Token`. A concrete caller accessed a token-only field. A base-typed caller received a polymorphic node, narrowed it and read the same field. Both reads printed 42. A separate edit broadening the result in the override failed preparation. A consumer override widened its by-value parameter from `Token` to `Node`. Both a base-typed call with a token and a derived-typed call with a plain node printed 5. PHP's covariant example ran locally. The Rust examples use distinct declaration sites for the narrow and broad APIs and are reference-based. [PHS signature compatibility](../../inheritance_v0_2.md), [PHP variance](https://www.php.net/manual/en/language.oop5.variance.php), [Rust trait implementations](https://doc.rust-lang.org/reference/items/implementations.html#trait-implementations).


## Shared policy updates

The branch-local launcher constructed two existing clients over the same settings object. Both called the first interface implementation, returning 2 and 3. Replacing the policy in the shared settings changed those same clients' results to 11 and 12. Node verified the same outputs by replacing a callable stored on an ordinary settings object shared by two existing class instances. Swift 6.2.3 in Swift 6 mode verified the same transition with a shared class storing an `any Policy` field. [Swift reference types](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/classesandstructures/#Classes-Are-Reference-Types).


## Independent interface composition

The branch-local PHS probe implemented `Readable` and `Sized` on one class. A parameter spelling `Readable&Sized` failed with “Intersection requires one required class and one interface”. Introducing a nominal `View extends Readable,Sized` worked after changing the class to implement `View`. A separate class already implementing both constituents was still rejected when passed to `View`. The two-parameter API ran when passed the same receiver twice, but accepts two distinct objects as well. PHP’s single intersection parameter worked on the existing class and returned 42. Swift is reference-based. [PHS intersection contract](../../inheritance_v0_2.md#class-and-interface-intersection-parameters), [PHP type declarations](https://www.php.net/manual/en/language.types.declarations.php), [Swift protocol composition](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/protocols/#Protocol-Composition).


## Hidden implementations behind factory results

The branch-local launcher ran a factory with a `Reader` result that returned `One` or `Two` based on a boolean. Both results dispatched through `Reader`; the calls printed 1 and 2. PHP ran the same two branches. PHS rejected both the Swift-style `some Reader` spelling and an `auto` return annotation. This distinguishes the supported interface result from the opaque-result design in the magenta table. Swift's boxed and opaque result examples are reference-based. [Swift opaque and boxed protocol types](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/opaquetypes/), [Rust abstract return types](https://doc.rust-lang.org/reference/types/impl-trait.html#abstract-return-types).


## Authored aliases for specializations

A branch-local PHS function accepted a nested vector with explicit repeated type spelling and returned 42. The standalone parser rejected `type Id = int`, `typealias Id = int`, `typedef int Id` and a `use` path containing specialization arguments. The repository separately supports aliases for imported symbols and built-in canonical synonyms. Python ran a nested-list annotation with an equivalent `TypeAlias` and returned 42. Rust is reference-based. [PHS import aliases](../../namespaces_v0_2.md), [Python type aliases](https://docs.python.org/3/library/typing.html#type-aliases), [Rust type aliases](https://doc.rust-lang.org/reference/items/type-aliases.html).


## Erased selectors and caller borrows

One owned PHS callable returned references to two different integer slots on two calls. Updating the two returned aliases changed the original slots to 7 and 9. Extending the callable signature to two writable integer inputs failed with the single-eligible-parameter diagnostic. Calling it with an integer literal as the writable input also failed. PHP ran the same reference closure and slot updates. Rust's higher-ranked bound is reference-based. [Reference return fixture](../../../compiler/tests/erased_reference_returns_native.py), [Rust higher-ranked trait bounds](https://doc.rust-lang.org/reference/trait-bounds.html#higher-ranked-trait-bounds).


## Structural and nominal pass-through

PHS rejected a structurally matching parser when passed to a nominal reader parameter. With an editable class, adding `implements Reader` and marking the implementation `override` made it work. With a final class left unchanged, an explicit delegating adapter also returned 42. The Python protocol example ran without nominal inheritance. That run exercises runtime method dispatch. Structural acceptance by a static checker is reference-based. Swift retroactive conformance is also reference-based. [Python protocol specification](https://typing.python.org/en/latest/spec/protocol.html), [Swift extensions](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/extensions/#Adding-Protocol-Conformance-with-an-Extension).


## Nullable receiver chains

The branch-local launcher returned 9 for an absent root and for a present root holding an absent leaf. Both cases ran the fallback without evaluating the method argument. With both receivers present, it evaluated the argument once and returned zero without calling the fallback. Removing the second nullsafe marker still returned 9 for an absent root, but an absent leaf on a present root failed with `ownership_empty_access`. Node verified the equivalent fully guarded chain for all three states. Swift is reference-based. [PHS nullsafe contract](../../conditional_expression_matrix.md#php-nullsafe-access), [ECMAScript optional chains](https://262.ecma-international.org/16.0/#sec-optional-chains), [Swift optional chaining](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/optionalchaining/).


## Returning a two-arm payload result

The checkout launcher returned and forwarded `Clear|SetValue` through a consumer. The clear branch returned 9 and the set branch returned zero from the narrowed payload. Editing the producer to return a sibling `Keep` failed with “Argument must belong to Clear|SetValue”. Writing a third class directly into the union return declaration failed parsing. PHP's executed union example admitted three explicit class alternatives and preserved a zero payload. Rust's payload enum is reference-based. [PHS closed class unions](../../inheritance_v0_2.md#closed-class-unions-in-parameters-callable-returns-and-readonly-instance-fields), [PHP type declarations](https://www.php.net/manual/en/language.types.declarations.php), [Rust enumerated types](https://doc.rust-lang.org/reference/types/enum.html).


## Two sentinels and an integer payload

The checkout launcher constructed false sentinel, true sentinel and integer zero from a function returning `result_or_bool<int>`. Taking the payload first and checking strict equality with literal true only on the absent path produced the intended labels 2, 1 and 0. An independent probe tested strict comparisons before extraction. It observed `=== true` for both the true sentinel and a present zero, while `take` distinguished the two. A direct comparison with `true_sentinel` was rejected. The audited call sequence uses the successful extraction as the primary state test. PHP ran the equivalent int-or-bool classifier, and Rust is reference-based. [Carrier states](../../carrier_slice.md), [Carrier comparison contract](../../expression_evaluation.md).


## Subtype payload guards

The branch-local launcher ran a classifier with an early exit for nonliteral expressions and a value guard for literals. It returned 42 for a positive literal and zero for either a negative literal or a different expression class. Combining `instanceof Literal` and the payload predicate in one `&&` expression failed to resolve the payload field. PHS also rejected the attempted match arm with a payload binder and a guard. A Python guarded class pattern ran for the same three cases. Rust is reference-based. [PHS match contract](../../match_v0_2.md), [Python match guard](https://docs.python.org/3/reference/compound_stmts.html#guards), [Rust match guards](https://doc.rust-lang.org/reference/expressions/match-expr.html#match-guards).


## Loop exit targets after a nesting edit

The checkout launcher traced `ID` when `break 2` exited both original loops directly. Inserting a third enclosing loop changed the unchanged expression's trace to `IMD`, because it now resumed inside the outer loop. Updating it to `break 3` restored `ID`. PHS rejected both a labeled loop with an unlabeled break and a labeled loop with a named exit. PHP reproduced the nested numeric exit trace. Node preserved the original labeled target after insertion and traced `ID`. Rust's labels are reference-based. [PHS loop contract](../../loop_statements_v0_2.md), [ECMAScript break statement](https://262.ecma-international.org/16.0/#sec-break-statement), [Rust loop labels](https://doc.rust-lang.org/reference/expressions/loop-expr.html#loop-labels).


## Fallthrough and case-local state

A grouped PHS switch returned 42 for either grouped label, 2 when entering the shared tail directly and −1 for the default. It used a typed accumulator initialized before the switch. When a declaration inside the first case was read by the second case, the compiler diagnosed an unknown or not-yet-initialized local. Reading the local inside its own case and then falling through to an independent action worked. Node accepted the first-case `let` binding when reached through tested fallthrough. Its switch has one lexical block for its cases. The Rust illustration is reference-based. [ECMAScript switch](https://262.ecma-international.org/16.0/#sec-switch-statement), [Rust or-patterns](https://doc.rust-lang.org/reference/expressions/match-expr.html#or-patterns).


## Numbered loop transfers through cleanup

The branch-local launcher ran `break 2` inside two protected bodies. It printed `BIOD`, recording the body, inner cleanup, outer cleanup and code after the loop. It skipped the ordinary statement between the two handlers. With `continue 2` in a two-iteration outer for loop, it printed `0IO1IOD`, proving cleanup completed before the next iteration and before normal exit. A break attempting to exit from the cleanup itself failed preparation. PHP reproduced the nested break trace and Node reproduced the continue trace with a named target. Rust’s cleanup sketch is reference-based. [PHS exceptions](../../exceptions_v0_2.md), [ECMAScript try statement](https://262.ecma-international.org/16.0/#sec-try-statement), [Rust drop scopes](https://doc.rust-lang.org/reference/destructors.html#drop-scopes).


## Decimal key spellings in boxed tables

PHS `mixed` and `dynamic` normalized string keys `"1"` and `"0"` to integers, but kept `"01"`, `"+1"` and `"-0"` distinct. A typed `hash<int,string>` preserved the string key domain. In a separate boxed boundary check, decimal string 2147483647 worked, 2147483648 and 4294967295 failed with `packed_integer_key_limit`, and 4294967296 worked as a string. A negative decimal string was retained as a string by PHS. PHP on the local 64-bit build normalized `"-1"` and the tested large decimal keys to integers. Prefixing both large identifiers worked in the PHS boxed probe. Node's Map kept their string identity without encoding. The Rust illustration is reference-based. [PHS boxed key classification](../../boxed_slice.md#semantics-and-limits), [Typed hashes](../../hash_slice.md), [PHP array keys](https://www.php.net/manual/en/language.types.array.php).


## Detached sequence windows

A const-reference PHS function copied indices 1 and 2, then the caller replaced one element without changing the source vector. Equal start and end indices produced an empty vector. The launcher rejected the attempted colon and range subscripts. An initial assertion with `count(window(...))` failed in scalar lowering; binding the returned vector to a local before counting succeeded. Python ran the equivalent valid window and empty-window cases. Python's slice clamps out-of-range ends, which this comparison does not require. The Rust range-and-copy example is reference-based. [Python list slicing](https://docs.python.org/3/tutorial/introduction.html#lists), [Rust slice conversion](https://doc.rust-lang.org/std/primitive.slice.html#method.to_vec).


## Filter and transform

The branch-local PHS loop copied positive inputs through an effectful transform. For `[2,-1,3,0]` it printed `23` and produced `[4,6]`. The attempted comprehension expression received “Expected ]”. Python ran the equivalent comprehension with the same result and transform trace. The Rust iterator expression is reference-based. [Python comprehensions](https://docs.python.org/3/reference/expressions.html#displays-for-lists-sets-and-dictionaries), [Rust Iterator](https://doc.rust-lang.org/std/iter/trait.Iterator.html).


## Exact arity before unpacking

The branch-local launcher ran a two-element count guard followed by positional assignment. It returned 42 for the exact pair and raised the authored exception before binding either a short or an oversized vector. Without the guard, an oversized vector supplied the first two slots and a short vector failed bounds checking. For boxed storage, the missing entry read as null when bound to a fresh local and failed integer extraction when assigned to an existing integer local. The PHS statement contract publishes each write as it is reached, so unpacking itself provides no rollback if a later conversion fails. In an unguarded short-vector run, a `finally` block observed `42:9` after the first write had published and the second read failed. In the guarded run, the authored exception reached the catch and both destinations remained `7:9`. Python raised `ValueError` for both arity mismatches. A short-list check on CPython 3.12.3 also confirmed that two previously bound names remained `7:9`. Rust’s dynamic slice pattern is reference-based. [PHS flat destructuring](../../array_semantics.md#php-flat-destructuring-assignment), [Python assignment](https://docs.python.org/3/reference/simple_stmts.html#assignment-statements), [Rust slice patterns](https://doc.rust-lang.org/reference/patterns.html#slice-patterns).


## Named fixed arguments before a spread

The checkout launcher ran two fixed expressions in reverse parameter order and evaluated the vector last. It printed `ABV42`, confirming both ordering and correct binding. An empty vector supplied an empty tail. Leaving out a defaulted fixed argument while spreading was rejected, although the same fixed argument defaulted on a call without a spread. A label targeting the variadic parameter and a spread trying to supply all arguments were rejected. Node's options-object sketch preserved the same written effect order and result. Swift's labeled array parameter is reference-based. [PHS variadic argument contract](../../compiler_entry_v0_2.md), [ECMAScript argument lists](https://262.ecma-international.org/16.0/#sec-argument-lists), [Swift declarations](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/declarations/).


## Authored callable overloads

The local compiler rejected duplicate free functions whose parameter types differed. It rejected duplicate method names on a class for the same edit. Changing the return types as well did not make the free declarations distinct. Declaring separate names compiled and selected the two intended bodies. Python's checker-only overload set and Swift's typed functions are reference-based. [Python overload specification](https://typing.python.org/en/latest/spec/overload.html), [Swift functions](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/functions/).


## Effects in omitted defaults

The branch-local launcher evaluated two explicit named arguments written in reverse parameter order, then constructed two omitted object defaults in declaration order. It printed `BAFS42`. PHP produced the same trace. PHS rejected using a general function call or an earlier parameter as a scalar default, and rejected object defaults with explicit constructor arguments. Those are declaration diagnostics rather than restrictions on constructor effects once an admitted default runs. Rust's explicit-staging illustration is reference-based. [PHS parameter defaults](../../compiler_entry_v0_2.md), [PHP initializer RFC](https://wiki.php.net/rfc/new_in_initializers), [Rust expression evaluation](https://doc.rust-lang.org/reference/expressions.html#evaluation-order-of-operands).


## Field writeback after owner replacement

The branch-local launcher selected a field by reference, passed the owner variable separately by reference and replaced the owner inside the callee. The field write reached the original object, yielding 42 there and leaving the replacement object at 80. A reference-returning function could neither return the field from a model parameter under the single-source scalar rule nor accept the field directly through a reference-returning call. PHP retained a returned property reference across owner replacement in a separate probe. Rust's shared-owner sketch is reference-based. [PHS whole-field borrows](../../native_reference_safety.md#explicit-whole-field-borrows), [PHP returning references](https://www.php.net/manual/en/language.references.return.php), [Rust reference counting and interior mutability](https://doc.rust-lang.org/book/ch15-05-interior-mutability.html).


## Writable callback arguments

A stored PHS callback incremented its first slot by 1 and its second by 10. A typed forwarding function produced 2 and 12 for distinct slots, and 12 when both parameters named the same slot initially holding 1. Passing a literal instead of stable storage was rejected. An authored callback missing a reference marker also failed the declared callable signature. PHP ran the same distinct and aliased mutations. The Rust illustration covers distinct slots; exclusive mutable borrows prohibit that direct same-slot call. [PHS callable input fixture](../../../compiler/tests/callable_reference_inputs_native.py), [Rust reference borrowing](https://doc.rust-lang.org/book/ch04-02-references-and-borrowing.html).


## Callable identity and registration keys

Three PHS callable bindings ran successfully: a closure, its copy and an independently defined closure returning the same value. Both ordinary equality and strict identity produced unsupported-operand diagnostics. A typed hash with integer registration keys stored two callbacks, removed one and successfully invoked the remaining callback. A direct `has` probe on the function-valued hash failed scalar lowering in the tested profile. The verified registry probe instead used removal and cardinality. Node deleted an original function through an alias and retained the independently created function. PHP strict identity also distinguished separately constructed closures. Rust's registration token design is reference-based. [ECMAScript Set deletion](https://262.ecma-international.org/16.0/#sec-set.prototype.delete), [Rust boxed closures](https://doc.rust-lang.org/book/ch20-04-advanced-functions-and-closures.html#returning-closures).


## Taking a child out of an aggregate

The branch-local launcher rejected a struct whose field was `unique<Leaf>` with the move-only aggregate diagnostic. A named unique local transferred successfully and the destination printed 42; reading the moved-from source then failed with `ownership_empty_access`. A separate PHS model copied a nullable shared field and cleared the original slot, preserving access through the copied handle. Python ran the equivalent field-clearing operation with ordinary object identity. Rust's unique-owner transfer is reference-based. [PHS application ownership](../../ownership_slice.md#application-struct-ownership), [Rust Option take](https://doc.rust-lang.org/std/option/enum.Option.html#method.take).


## Weak expiry after callback release

A PHS factory returned a closure that retained an object by value. Clearing the caller's nullable owner left the weak reference live and the callback returned 42. After outputting `C`, the code unset the callable. The destructor emitted `D` before the final weak probe observed expiry and emitted `E`. PHP reproduced `CDE`. PHS rejected directly unsetting the original owner when declared as a required class local, so the verified variant used nullable owner storage. Swift's strong-capture sketch is reference-based. [PHS ownership](../../ownership_slice.md), [Swift ARC](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/automaticreferencecounting/), [PHP WeakReference](https://www.php.net/manual/en/class.weakreference.php).


## Handler order and shadowing

A branch-local PHS probe threw a specific exception and produced `SF` from its handler and the finalizer. Reordering the broad catch ahead of it failed with “Catch is shadowed by an earlier handler”. PHP and Python accepted the reversed ordering and ran the broad handler. A separate PHS probe threw a replacement from the specific catch. It printed that catch and the finalizer, then an enclosing catch observed the replacement. The sibling broad catch did not run. Swift's pattern and cleanup sketch is reference-based. [PHS typed catches](../../exceptions_v0_2.md), [Python try statement](https://docs.python.org/3/reference/compound_stmts.html#the-try-statement), [Swift error handling](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/errorhandling/).


## Partial construction and assignment

The branch-local launcher constructed two child resources, then threw. It printed `TBAC` for the throw site, second child teardown, first child teardown and catch. The failed object's authored destructor would have printed `X`; it did not run. A separate assignment case left an existing destination intact after the replacement constructor threw. PHP also tore down both children before its catch and skipped the failed object's destructor, with the observed order `TABC`. The Rust illustration is reference-based. [PHS exception cleanup](../../exceptions_v0_2.md), [Rust destructors](https://doc.rust-lang.org/reference/destructors.html).


## Authored errors and entry-boundary failures

The local PHS probe wrapped an authored exception and two native guard failures in the same catch/finally structure. The authored exception produced `CF` and exit zero. The out-of-range read and integer division by zero produced only `F`, exit 1 and the diagnostics `sequence_index_out_of_range` and `division_by_zero` respectively. A branch-local attempt to invoke `assert($ok)` was rejected as an unknown function. An explicit `if (!$ok) { throw new Exception(...); }` provided an always-evaluated, catchable check. Python separately caught both its requested application exception and its indexing failure by type, and ran cleanup in both cases. Rust's panic comparison is reference-based. [PHS entry exception boundary](../../exceptions_v0_2.md), [Python exceptions](https://docs.python.org/3/library/exceptions.html), [Rust panic and unwinding](https://doc.rust-lang.org/book/ch09-01-unrecoverable-errors-with-panic.html).


## Generator break, resumption and abandonment

The branch-local temporary cursor emitted `A1DE`: it started, yielded 1, then destroyed its active resource before code after the loop ran. Naming the cursor changed the trace to `A1ED`. The resource remained live after the loop and was destroyed when the named cursor went out of scope. Resuming the same cursor in another loop produced `A1EB2FDZ`, including the second item and completion cleanup. An attempted producer body with `try/finally` was rejected. Python's explicit `close()` ran its generator finalizer after the break. Rust is reference-based. [PHS generator cursor lifetime](../../generators_v0_2.md), [Python generator close](https://docs.python.org/3/reference/expressions.html#generator.close), [Rust drop scopes](https://doc.rust-lang.org/reference/destructors.html#drop-scopes).


## Cancelling a started task

The branch-local direct await printed 42. Assigning the unawaited call to a local failed with “Async call requires await”, awaiting a task variable failed parsing, and a `cancel` call received an unknown-function diagnostic. The [PHS async contract](../../async_await.md) explicitly defers task variables and cancellation. The Python probe waited for an event raised from inside the task before cancelling it. Its trace recorded start, the child’s finalizer, then the awaiter observing cancellation. Swift's cancellation and cleanup illustration is reference-based. [Python task cancellation](https://docs.python.org/3/library/asyncio-task.html#task-cancellation), [Swift task cancellation](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/concurrency/#Task-Cancellation).


## Parallel admission and worker scope

An inline PHS batch copied two caller-side values after printing their job indices and then wrote 7 and 8 to disjoint vector slots. The trace was `01:78`. Editing the starts so both grants targeted the same slot produced `01:00` and “Overlapping exclusive segments”. The two argument effects survived, but neither worker write ran, as checked by an enclosing finalizer. A separate worker body referencing an ordinary caller local without a capture grant was rejected. The Node coordinator probe checked the overlapping case before dispatch and confirmed that neither cell changed. It did not start worker threads. Rust is reference-based. [PHS parallel blocks](../../compiler_entry_v0_2.md#parallel-block-expressions), [Rust mutable chunks](https://doc.rust-lang.org/std/primitive.slice.html#method.chunks_mut), [Rust scoped threads](https://doc.rust-lang.org/std/thread/fn.scope.html).


## Mutual imports and namespace reopening

A four-file native PHS program imported even and odd predicates into each other's defining files, declared a separate marker in a second file in the even predicate's namespace, and called the reopened namespace from an entry file. Linking and running verified both parity outcomes and the marker. Editing the entry to import the even file's local alias failed with “Unknown function import”. Node ran equivalent reciprocal ES module function imports and rejected importing a local alias that the module had never exported. The test only establishes cycles through function declarations; it contains no cyclic top-level value initialization. Rust is reference-based. [PHS import rules](../../namespaces_v0_2.md), [ECMAScript cyclic module records](https://262.ecma-international.org/16.0/#sec-cyclic-module-records), [Rust use declarations](https://doc.rust-lang.org/reference/items/use-declarations.html).


## Stable façade function

The three-file PHS program imported the internal provider as `impl_compute` within `PublicApi`. A separately declared `PublicApi.compute` forwarded the call and the consumer printed 42 after native linking. Replacing the façade declaration with the attempted `export use function` spelling failed parsing. Node ran a direct named re-export without an additional function declaration. Rust's public use is reference-based. [PHS import aliases](../../namespaces_v0_2.md), [ECMAScript exports](https://262.ecma-international.org/16.0/#sec-exports), [Rust re-exports](https://doc.rust-lang.org/reference/visibility-and-privacy.html#re-exporting-and-visibility).


## Cross-file constant dependencies

A native PHS entry read \`Front.WIDTH\`, derived from \`Back.BASE\`. The inputs listed the entry and derived constant before the base provider. The executable printed 42. A provider edit making BASE refer back to WIDTH failed during preparation with a cyclic integer constant dependency and both qualified names. A separate mutable global initializer depending on another global failed the scalar-literal rule. Node evaluated the acyclic module constants to 42 and raised a ReferenceError for the cyclic early read. Rust is reference-based. [PHS constant dependencies](../../namespaces_v0_2.md), [ECMAScript module environment records](https://262.ecma-international.org/16.0/#sec-module-environment-records), [Rust constant items](https://doc.rust-lang.org/reference/items/constant-items.html).


## Constant validation and compile-time assertions

The checkout launcher rejected an overflowing integer constant and an unused constant containing integer division by zero before entry could print anything. It also rejected an attempted ternary initializer, so that probe does not establish lazy branching during constant evaluation. A boolean comparison initializer was rejected, as was an attempted `static_assert` call. Python's ordinary assertion syntax provides a runtime check; Rust's unnamed constant assertion is reference-based. [PHS constant declarations](../../compiler_entry_v0_2.md), [Python assert](https://docs.python.org/3/reference/simple_stmts.html#the-assert-statement), [Rust constant evaluation](https://doc.rust-lang.org/reference/items/constant-items.html#evaluation).


## Authored attribute syntax versus schema checking

Branch-local PHS compiled and ran a data model with the dotted field attribute `orm.column` carrying `width: 18`. The ordinary build also ran when the width became a string or the dotted attribute name changed to an unregistered name. Duplicate labels and a computed argument were rejected before emission. A plain undotted field attribute in the tested position was rejected as an unsupported method attribute. These results concern ordinary source compilation. The internal binding fixture above checks schema types on an explicit internal path. PHP instantiated a reflected numeric width successfully and rejected a nonnumeric string width with TypeError when reflection instantiated the attribute. Rust's derive macro validation is reference-based. [PHP attribute syntax](https://www.php.net/manual/en/language.attributes.syntax.php), [Rust derive helper attributes](https://doc.rust-lang.org/reference/procedural-macros.html#derive-macro-helper-attributes).


## Selector generation after a model rename

The local selector command generated a writer for `Invoice::{Number}` with `property_Number` in its output. Renaming only the model field to `Reference` failed at the selector source location with “No selectable public field Number on Invoice”. The failed command emitted no writer on stdout. Renaming the selector too regenerated the writer with `property_Reference`. This focused check verified generation output and diagnostics. The Python metadata resolver also rejected a stale name and recovered after updating it. Rust's derive sketch is reference-based. [PHS selector writers](../../selector_writers.md), [Python dataclass fields](https://docs.python.org/3/library/dataclasses.html#dataclasses.fields), [Rust derive macros](https://doc.rust-lang.org/reference/procedural-macros.html#derive-macros).


## Native export versus source layout queries

With an explicit IR project build and general APIs enabled, PHS rejected `layout_sizeof`, `layout_alignof` and `layout_field_sizeof` as unknown, and rejected the restricted union and attempted C linkage declarations in parsing. The project did emit a native header for a scalar source function selected by `--native-model=scale()`. A separate C++ entry included that header, linked the manifest's source units and returned success after `App::scale_(21)` produced 42. A Python-hosted native probe called a `ctypes` function pointer from a compiled C library and got 42. Rust's explicit ABI illustration is reference-based. [PHS native model publication](../../../compiler/docs/incremental_executable.md), [Python ctypes callbacks](https://docs.python.org/3/library/ctypes.html#callback-functions), [Rust ABI](https://doc.rust-lang.org/reference/abi.html).


## Opaque native owner lifetime

The project exported two functions taking and returning a shared PHS model while leaving the class itself unexported. Its header named an incomplete payload type and returned a typed owner wrapper. A compiled native consumer copied the wrapper, verified matching identities and two owners, reset the original and inspected the surviving copy. The value was 42 and the source destructor emitted one `D` on final release. A separate native compile attempting `x->value` was rejected because the opaque wrapper had no usable member access operator. This establishes the tested same-toolchain lifetime and opacity boundary. Python and Rust ownership sketches are reference-based. [Native model publication](../../../compiler/docs/incremental_executable.md), [Python ctypes types](https://docs.python.org/3/library/ctypes.html#fundamental-data-types), [Rust Arc](https://doc.rust-lang.org/std/sync/struct.Arc.html).


## Authored cursor protocol

A PHS struct cursor emitted 0, stopped early, and was copied at that point. Both the original and the copy then emitted 1 and 2, yielding `012/12`. Removing the writable reference marker from the item parameter produced the exact Iterator signature diagnostic. Python ran a custom iterator with explicit state copying and observed the two independent tails. Rust is reference-based. [PHS iterator fixture](../../../compiler/tests/iterator.php), [Python iterator protocols](https://docs.python.org/3/library/stdtypes.html#iterator-types), [Rust Iterator](https://doc.rust-lang.org/std/iter/trait.Iterator.html#tymethod.next).


## Nominal string conversion

The local PHS probe implemented `Stringable` and returned the same text through direct echo, interpolation and an explicit string cast. A trace marker inside the override appeared once per conversion. Omitting nominal conformance rejected direct echo even with a method named `to_string`. Omitting `override` after adding conformance was also rejected, and PHP’s `__toString` spelling did not satisfy the PHS interface. PHP ran the inverse comparison: a class declaring `__toString` implicitly satisfied its `Stringable` contract and formatted in the tested contexts. Rust is reference-based. [PHS Stringable](../../inheritance_v0_2.md#core-stringable-interface), [PHP magic methods](https://www.php.net/manual/en/language.oop5.magic.php#object.tostring), [Rust Display](https://doc.rust-lang.org/std/fmt/trait.Display.html).


## Statement boundaries

The checkout launcher returned 42 with the result on a line after `return` and also when a call's parentheses moved to the next line. A CRLF line break before a semicolon was accepted. Removing the semicolon entirely gave a diagnostic. In Node the line break after return ended the return statement and the function returned undefined, while a split call still invoked the function. A first-line hashbang was accepted in both languages. A mid-file hashbang failed JavaScript parsing but PHS consumed it as an ordinary hash comment. The deprecated PHP opening tag worked with a warning and the ending tag was rejected as PHS source. [ECMAScript lexical grammar](https://262.ecma-international.org/16.0/#sec-ecmascript-language-lexical-grammar).


## Regular-expression literals

The checkout launcher rejected both a valid slash pattern and an invalid one inside a statically false branch. It accepted division using slash and also accepted the invalid pattern bytes in an ordinary string. Node parsed a valid regex in an unreachable branch, but rejected an unterminated character class, a group that did not close and duplicate flags at script compilation. This covers the lexical goal and selected literal early errors. Matching semantics, captures and Unicode character classes remain separate protocol and grammar checks.


## Tagged template payloads

Node passed a newline to the tag in the cooked segment and a backslash followed by n in the raw segment, alongside the evaluated substitution. Two executions of one literal site passed the same frozen template object. A second site with the same spelling passed a distinct object. A malformed escape yielded an undefined cooked segment while preserving the raw spelling. The same escape in an untagged template failed source parsing. Branch-local PHS rejected the tested tag followed by backticks. The separate registered provider successfully used braced source expressions earlier in the audit. Its protocol transfers source text to a parser and generation request, and the site identifier is an opaque cross-build hint. [ECMAScript template objects](https://262.ecma-international.org/16.0/#sec-gettemplateobject), [PHS provider protocol](../../expression_provider_protocol.md).


## Thenable adoption and job order

Node ran an async function that awaited a plain object with a getter for `then`. The trace recorded function entry, synchronous getter observation, caller continuation, invocation of the hook and async resumption with 42. A second probe threw from the getter and verified that the awaiting function caught that same error only after the caller continued. The checkout PHS launcher accepted direct await of an async declaration, but rejected an awaited local object and an otherwise ordinary function returning that object. The PHS tests exercise declared-async admission and do not imply a matching promise or job protocol. [ECMAScript promise resolution functions](https://262.ecma-international.org/16.0/#sec-promise-resolve-functions), [ECMAScript await](https://262.ecma-international.org/16.0/#await), [PHS direct await](../../async_await.md).


## Atomic shared counter

Two actual Node worker threads received views of the same shared integer slot. Each applied `Atomics.add` once. The sorted old values were 0 and 1, and an atomic load after their reports observed 2. PHS rejected the tested `atomic<int>` spelling. No matching atomic addition publication was found in the active runtime metadata, and CT2 independently established that the supported grant path rejects overlapping writes before dispatch. Rust's shared atomic counter is reference-based. [ECMAScript Atomics.add](https://262.ecma-international.org/16.0/#sec-atomics.add), [Rust atomic integer addition](https://doc.rust-lang.org/std/sync/atomic/struct.AtomicI32.html#method.fetch_add).


## Lazy object state observation

PHP 8.5.7 created a lazy ghost and took an alias. A type test and reflection status check left the initializer untouched. The first property read attempted initialization and threw. Reflection then still reported an uninitialized ghost. Reading through the other alias retried and returned 42. A later read did not rerun initialization. The PHS comparison rejected the attempted ReflectionClass construction. A typed `read()` method with an explicit ready bit recovered after a first failure and let both owner handles see the value, but ordinary property observation did not implement that protocol. [PHP lazy ghosts](https://www.php.net/manual/en/reflectionclass.newlazyghost.php).


## PHP pipes and partial application

PHP 8.5.7 ran a pipe with an effectful input and two stages, yielding `IAB42` for input, first stage, second stage, and result. The branch-local PHS launcher produced the same trace with written locals before the final call, and rejected the PHP pipe token sequence. A partial application placeholder was rejected by both installed compilers. A typed PHS closure captured a supplied argument at construction and returned 42 after the original local was changed. The PHP manual attributes placeholder partial application to 8.6, outside the installed 8.5 baseline.


## Bind a fixed argument and a selected callable

F6 ran on the branch-local PHS runner and PHP 8.5.7. Both printed `FA42,A7`. The construction evaluated the fixed argument once and captured the selected addition callable. The source variables were then rebound to 100 and subtraction. Calling the bound function twice still ran addition with 7 and received the uncaptured inputs 35 and zero at call time. The Rust illustration is reference-based. PHP placeholder syntax is outside the pinned 8.5 baseline. [PHP release-sensitive call syntax](script-reference-index.md#php-release-sensitive-call-syntax), [Rust closure capture](https://doc.rust-lang.org/reference/expressions/closure-expr.html).

## Immutable record edits and PHP clone-with

The branch-local launcher reconstructed a readonly PHS point with a new x and the original y. The original held 1 and 2, the new value held 42 and 2, and omitting y failed with a missing-required-input diagnostic. Assigning a value copy and then setting its readonly x was rejected, as were the attempted PHP clone spellings. In PHP 8.5.7 a class method successfully cloned and overrode x. The clone hook printed 1, showing it ran before the override, and the original and modified object had distinct identity. Rust's functional update is reference-based. [PHP cloning with overrides](https://www.php.net/manual/en/language.oop5.cloning.php), [Rust functional update](https://doc.rust-lang.org/reference/expressions/struct-expr.html#functional-update-syntax).


## Constant callable values

PHP 8.5.7 ran a first-class callable from a namespace constant and a class constant, a capture-free static block closure from a constant, and a first-class callable passed as an attribute argument. Each returned 42. A static arrow closure in a constant initializer was rejected. The PHS tests rejected the callable constant forms, including an explicit callable type with an arrow initializer, and accepted a typed callable local for the same operation. The Rust fn-pointer example is reference-based. [PHP closure constants RFC](https://wiki.php.net/rfc/closures_in_const_expr), [PHP 8.5 release](https://www.php.net/releases/8.5/en.php), [Rust constant items](https://doc.rust-lang.org/reference/items/constant-items.html).


## Generator resumption input and terminal result

In PHP, reading the first yield returned 1, sending 7 resumed the generator and yielded 7, and advancing to completion exposed 42 through `getReturn()`. Python ran the same exchange and exposed 42 as the value carried by `StopIteration`. PHP also accepted a bare yield and emitted null. The branch-local PHS launcher rejected bare yield, a yield used as an expression, and a value return after yield. Rust's explicit state-machine sketch is reference-based. [PHP generator send](https://www.php.net/manual/en/generator.send.php), [PHP generator return](https://www.php.net/manual/en/generator.getreturn.php), [Python yield expressions](https://docs.python.org/3/reference/expressions.html#yield-expressions), [PHS generators](../../generators_v0_2.md).


## Full-stack Fiber suspension

PHP 8.5.7 paused a Fiber from an ordinary nested integer-returning function and yielded 7 to the caller. Resuming with 40 let that same function return 42 through the Fiber. The trace showed its nested continuation and enclosing finalizer running after the resume. A second Fiber caught no exception itself; injecting an exception at its suspension point ran its finalizer, terminated the Fiber and propagated the original exception object to the caller. The branch-local PHS launcher rejected `Fiber::suspend` as an unknown static method and rejected awaiting the timer inside a non-async function. Marking the function async and directly awaiting it returned 42. [PHP Fibers](https://www.php.net/manual/en/language.fibers.php), [PHS direct await](../../async_await.md).


## Annotation evaluation modes

CPython 3.12.3 failed to define the tested function with an eager annotation referring to a class defined later. With the future import, the annotation was available as a string and `get_type_hints` resolved it after the class definition. A second probe placed a function call in an annotation. The eager form ran it during definition; the stringified form ran it only when the test explicitly requested resolved hints, after an ordinary call to the annotated function. The branch-local PHS launcher accepted a typed parameter referring to a later class and returned 42. A missing parameter type on an unused declaration failed preparation. Separate CPython 3.14.11 controls verified default deferred evaluation and all three annotation formats. [Python 3.14 execution evidence](python-reference-index.md#python-annotation-evaluation-modes). [Python 3.14 annotation semantics](https://docs.python.org/3.14/library/annotationlib.html#annotation-semantics), [Deferred evaluation PEP](https://peps.python.org/pep-0649/).


## Python typed patch shapes

A Python 3.12.3 dictionary annotated with `NotRequired[str | None]` preserved an omitted address, a present null and a present empty string. An incorrectly typed integer payload still flowed through the runtime, demonstrating why the checker guarantee is recorded separately. A total-false base with an explicit required key and an inherited optional key exposed the expected runtime key metadata. A function annotated with `Unpack[Inputs]` received declared named arguments but also accepted one undeclared key at runtime. The branch-local PHS owned-address fixture still passed its explicit supplied-bit cases. [Python TypedDict specification](https://typing.python.org/en/latest/spec/typeddict.html), [OpenM3 workflow](workflows.md#openm3-owned-address-edits).


## Signature-preserving wrappers

Branch-local PHS wrapped a concrete `function<int(int)>` and returned 42. A typed callback invocation with a named operand failed, even though the underlying closure had a matching parameter name. The attempted authored generic wrapper failed parsing at its type parameter list. Python 3.12.3 ran a ParamSpec-annotated wrapper around a function with a required keyword-only argument. A good call succeeded and forwarding a positional value to the keyword-only slot raised TypeError from the wrapped function. Checker preservation of the parameter list is reference-based. The Rust illustration is also reference-based and uses one explicitly modeled input rather than Python's keyword and positional parameter kinds. [Python ParamSpec](https://peps.python.org/pep-0612/), [Typing callable specification](https://typing.python.org/en/latest/spec/callables.html), [Rust call traits](https://doc.rust-lang.org/reference/types/closure.html#call-traits-and-coercions).


## Reusable subtype tests

The checkout launcher rejected subtype-only member access after a call to a boolean helper, even when that helper directly returned an `instanceof` test. Inlining the test admitted the member. Returning `?Literal` from a checked helper let the caller use a nullsafe field read and produced 42 for a literal and zero otherwise. Python's TypeGuard example ran both inputs locally; the caller narrowing is reference-based. TypeIs has different checker rules and was not needed for this runtime probe. Rust's optional downcast is reference-based. [Python narrowing specification](https://typing.python.org/en/latest/spec/narrowing.html), [Rust Any downcasts](https://doc.rust-lang.org/std/any/trait.Any.html#method.downcast_ref).


## Raw identifiers and keyword migration

The checkout launcher accepted an ordinary declaration and call named `gen`. It rejected bare `match` as a function name, and the attempted `r#match` declaration did not provide a usable source name. Renaming it to an ordinary identifier compiled. PHP also ran an ordinary `gen` function. Rust's Edition 2024 reserved keyword and raw-identifier migration are reference-based; no local Rust compiler was available. [Rust 2024 gen migration](https://doc.rust-lang.org/edition-guide/rust-2024/gen-keyword.html), [PHS lexical boundary](../../compiler_frontends.md#lexical-boundary).


## Adding conformance outside the model source

A native project left an imported final parser unchanged. Using it directly through a local Reader interface failed preparation. Adding a local adapter recovered native execution and printed 42. A separate probe rejected extension-style and trait-implementation-style declarations, and subclassing the final parser failed. Rust permits the local-trait implementation for a foreign type under its orphan rule; it also rejects overlapping implementations. Swift permits explicit extension conformance when applicable. Those compiler rules are reference-based. [Rust coherence](https://doc.rust-lang.org/reference/items/implementations.html#trait-implementation-coherence), [Swift extension conformance](https://docs.swift.org/swift-book/documentation/the-swift-programming-language/extensions/#Adding-Protocol-Conformance-with-an-Extension).

## Receiver-borrowed cursor items

The checkout-local `./scpp -` rejected a reference return from receiver storage with `Reference return requires exactly one writable parameter of the return type`.

```phs
struct Counter {
    public int $n = 42;

    final public function &item(): int {
        return $this->n;
    }
}

$c = new Counter();
echo $c->item();
```

SG3 exercises the supported protocol, where an authored cursor writes a typed item into a caller-provided variable. Rust's lifetime-indexed associated item can carry a borrow from the current advance, so overlapping mutable windows cannot remain usable simultaneously. The Rust example is reference-based. [Rust associated types](https://doc.rust-lang.org/reference/items/associated-items.html#required-where-clauses-on-generic-associated-types).

## Descendant reads with owner-only writes

The [protected setter probe](probes/protected-private-set.phs) printed `42` through the checkout's `./scpp -`. Inserting `$this->phase = 0;` in `Child::inspect` failed preparation with `Cannot modify private(set) property phase`. Replacing the final method call with a direct read of `$m->phase` produced `Cannot access protected field phase`. The Swift approximation is reference-based and uses file scope for reads. [PHS member contract](../../instance_methods_v0_2.md), [Swift access control source](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/AccessControl.md).

## Restricted control transfer and update

The [throw-comment probe](probes/throw-comment.phs) printed `42` with checkout-local `./scpp -`. PHP also caught the authored exception with the same comment placement. Node v22.23.1 rejected the corresponding `throw /* line\nbreak */ new Error('42');` with `SyntaxError: Illegal newline after throw`. The newline in an ECMAScript block comment participates in the syntactic restriction. Swift is a reference-based comparator for explicit typed throw. [ECMAScript comments and insertion](https://262.ecma-international.org/16.0/#sec-12.4), [Swift statement grammar](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md).

Node evaluated `let x=1,y=4; x\n++y; return [x,y];` as `[1, 5]`. PHS printed 2 after `$x = 1;` followed by `$x\n++;`. The PHS variant with another operand after the two plus signs failed at that operand with `Expected ;`. The standalone PHS prefix statement `++$y;` worked after an explicit previous statement terminator.

In Node, an outer loop with two iterations and a nested `while (true)` incremented a counter before `break\nouter;`. It printed 2. Attaching the outer label to the same statement exits both loops on the first increment. The equivalent PHS nested loop with `break\n2;` printed 1. In these excerpts, `\n` denotes a source line break. [ECMAScript restricted productions](https://262.ecma-international.org/16.0/#sec-rules-of-automatic-semicolon-insertion).

## Python provider rename and binding identity

The M1 two-file PHS fixture was built with the checkout CLI and Clang runtime. The original and repaired executables both exited 0. Changing just the provider from `rate` to `new_rate` failed preparation with `Unknown function import`. The repaired consumer changed the import target and retained `unit_rate()`.

The Python analogue used `billing.py` and `main.py` under CPython 3.12.3, with `from billing import rate as unit_rate` followed by `assert unit_rate() == 7`. The original ran. Changing only the provider gave `ImportError: cannot import name 'rate'` at runtime. Changing the import to `from billing import new_rate as unit_rate` recovered the same call. In a separate process, assigning a new function to `billing.rate` after the import changed the qualified call to 8. The previous alias still called the original function and returned 7. [Python import statement](https://docs.python.org/3.14/reference/simple_stmts.html#import).

## Node entry and process boundary

Node v22.23.1 preserved an empty argument and one argument containing a space in both `node entry.cjs '' 'two words'` and `node - '' 'two words'`. Both processes emitted the two strings as JSON from `process.argv.slice(2)` and exited 7 after setting `process.exitCode = 7`. In `node -e '…' -- '' 'two words'`, the same arguments began at index 1. Malformed source following a would-be write produced `SyntaxError`, exit 1 and empty stdout. These are Node host behaviors. [Node CLI](https://nodejs.org/docs/latest-v22.x/api/cli.html), [Node process arguments](https://nodejs.org/docs/latest-v22.x/api/process.html#processargv).

The checkout's `./scpp -` printed `42` and exited 7 for `echo 6 * 7; return 7;`. A malformed second statement produced a diagnostic, exit 1 and empty stdout. The same two extra arguments at the launcher boundary produced usage and exit 2. The generated PHS executable argument path was exercised separately by the focused `entry_runtime` CTest. [Entry contract](../../compiler_entry_v0_2.md), [Argument evidence](inventory.md#argument-and-process-boundary).

## JavaScript error dispatch and finally

In Node v22.23.1, the X1 comparator used one catch with an `instanceof Specific` check, returned 7 normally and 8 after catching that specific error, and ran its finally body once per call. For X2, `try { return 7; } finally { throw new Error("cleanup"); }` delivered the cleanup failure to the caller. A catch without a binding ran successfully on a thrown integer. A source containing two consecutive catches for the same try failed with `SyntaxError`. EX2's PHS typed catch ordering therefore corresponds to explicit dispatch inside the single JavaScript catch. [ECMAScript try statement](https://262.ecma-international.org/16.0/#sec-try-statement).

## Weak observation and finalization in JavaScript

Node v22.23.1 was run with `--expose-gc`. The probe created a `WeakRef` and a `WeakMap` entry for `{value: 7}`. An equal-looking fresh object missed the map. Clearing the owner local and calling `global.gc()` within the same synchronous execution left the original object available through `deref()` and its map value available through that object. The explicit GC call is a test instrument. The kept-alive interval comes from the specification. The test did not require a collector run or a finalizer to be delivered. [ECMAScript kept-alive operation](https://262.ecma-international.org/16.0/#sec-addtokeptobjects).

A `FinalizationRegistry` registration rejected the target as its own held value. Registering with a distinct held string and token allowed one successful `unregister(token)` call, followed by `false` on a second call. A fresh symbol was accepted by `WeakRef`. A number and a symbol from `Symbol.for` were rejected. [ECMAScript WeakRef and finalization](https://262.ecma-international.org/16.0/#sec-weakref-objects).

The [PHS ownership probe](probes/ownership.phs) reran through the checkout's `./scpp -` and exited 0. Its first clear left a live strong alias and its second clear released the last strong owner; the subsequent weak lock returned null. That guarantee is the basis for using the weak slot as an immediately testable lifetime boundary in PHS.

## One startup body in a multifile build

The checkout CLI selected `one.phs` as entry and included `two.phs` as a secondary source. Putting `echo 8; return 8;` in the latter made preparation fail at `two.phs:1:1` with `Top-level executable statements are only allowed in the selected entry`. Moving the work into `Billing\rate(): int` in the secondary file and calling its import alias from the entry restored the build. The emitted C++ linked against the checkout runtime, printed `7`, and exited 7.

The Swift sketch uses one `@main` type in a module containing only declarations besides the entry implementation. The Swift reference also shows a diagnostic for combining that attribute with top-level executable code. This checkout has no Swift toolchain on PATH, so the Swift entry and import comparisons in this section are reference-based. [Swift entry attribute](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Attributes.md), [PHS entry contract](../../compiler_entry_v0_2.md#bounded-multifile-executable).

## One-way property contracts

PHP 8.5.7 ran the getter case below and printed `Token`. The branch-local PHS launcher rejected the interface declaration with `Interface fields are forbidden`.

```php
class Node {}
class Token extends Node {}

interface Source { public Node $item { get; } }
class TokenSource implements Source { public Token $item; }

$source = new TokenSource();
$source->item = new Token();
echo get_class($source->item);
```

With a setter-only interface `public Token $item { set; }`, PHP accepted an implementation using `public Node $item;`. An interface-typed consumer stored a `Token`. A concrete consumer then stored a plain `Node`. PHP rejected an implementation narrowing `Node` to `Token` when the interface declared both `get` and `set`.

The PHS method equivalents ran through checkout-local `./scpp -`. For reads, `Source::item(): Node` was implemented as `override function item(): Token`. An interface-typed call read the returned record's integer value and printed 42. For writes, `Sink::put(Token $item): int` was implemented as `override function put(Node $item): int`. The interface-typed call with a `Token` reached the implementation and printed 42. The smaller signatures express the direction and allowed types without an interface field. [PHP variance](https://www.php.net/manual/en/language.oop5.variance.php), [PHS inheritance](../../inheritance_v0_2.md).

## Call-scoped read-only callback input

The [scalar callback probe](probes/readonly-callback-slot.phs) printed 42 through checkout-local `./scpp -`. Replacing the named argument with `6 * 7` gave `Reference argument requires stable variable storage: a named local or parameter`. Adding assignment to the parameter inside the callback was rejected as a write through a read-only reference. A function attempting to return an owned callback that captured its reference parameter with `use (&$x)` failed with `Owned callable cannot erase a borrowed environment`. The PHP 8.5.7 comparator printed 42 with an ordinary by-value scalar argument.

The Rust sketch is reference-based. A higher-ranked bound can accept a callback valid for every invocation lifetime, allowing a local expression temporary to be borrowed for its one call. The score uses the verified scalar callback path. A callback taking a read-only vector also reached a lowering diagnostic in project mode. The [project follow-up](#read-only-vector-input-in-project-mode) records which call path worked and which failed. [PHS reference parameters](../../native_reference_safety.md#reference-parameters-and-defaults), [Rust higher-ranked bounds](https://doc.rust-lang.org/reference/trait-bounds.html#higher-ranked-trait-bounds).

## Read-only vector input in project mode

On branch revision `57df4bbd8`, a two-file PHS project passed a named `vector<int>` to `function read(const vector<int> &$values): int` and printed 42. The resident and fresh builds agreed. An edit that passed `make_values()` in the same argument position failed with `Reference argument requires stable variable storage` in both builds. Restoring the named slot recovered the original native output.

Replacing the direct call with an erased call failed even with named storage. The failing consumer was:

```phs
function apply(function<int(const vector<int>&)> $op, vector<int> &$values): int {
    return $op($values);
}
```

The entry supplied `$op function<int(const vector<int>&)> = fn(const &$v) => count($v);` and a named vector. Both resident and fresh preparation reached `Unsupported scalar lowering: scpp\compiler\ast_call_expression` in the helper. Assigning the call result to a typed local before returning it still failed. Calling the closure locally without the helper instead reached `Unsupported scalar lowering: scpp\compiler\ast_lambda_expression`. The current checkout therefore verifies the direct collection borrow and the scalar callback separately. The collection callback examples are a documented contract with a lowering discrepancy in the tested shapes. [Callable contract](../../native_reference_safety.md#read-only-collection-inputs-on-php-callables), [Resident/fresh harness](../../../compiler/tests/collection_goal_native.py).

## Omission and clear at a named call boundary

The [PHS call probe](probes/optional-limit-edit.phs) verified omission, explicit null, and zero via the checkout-local `./scpp -`. A bare nullable parameter defaulted to null gives the same parameter value for omission and explicit null. The wrapper instead gives the call a typed request object that can carry null intentionally. A misspelled label failed with `Unknown named argument`. A string payload failed before execution with `Unsupported explicit conversion from string to int64`.

The Python 3.12.3 comparator uses presence in the received keyword dictionary:

```python
from typing import NotRequired, TypedDict, Unpack

class Options(TypedDict):
    limit: NotRequired[int | None]

def option(**options: Unpack[Options]) -> int:
    if "limit" not in options:
        return 42
    limit = options["limit"]
    return 7 if limit is None else limit
```

All three Python calls produced the expected distinct results. The runtime also accepted an unexpected keyword and a string payload. The keyword type rules are reference-based, with no checker run recorded. The Rust enum comparator is reference-based. [Python keyword typing](https://peps.python.org/pep-0692/), [Rust enumerations](https://doc.rust-lang.org/reference/items/enumerations.html).

## Python import failure, retry and hooks

With CPython 3.12.3, `billing.provider` imported `billing.state` and incremented `state.attempts`. The provider raised on attempt 1. The caller caught the original exception, found no provider cache entry and found no provider attribute on the parent package. The state sibling remained in `sys.modules`, with the increment intact. Retrying the import set the package attribute, returned the provider value 42, and advanced the same state object to attempt 2. Reload kept provider object identity and advanced the count to 3. Evicting the provider and reimporting returned a different object and advanced the count to 4. Assigning `None` to its cache entry then raised `ModuleNotFoundError`. [Python 3.12 import loading](https://docs.python.org/3.12/reference/import.html#loading).

A second probe installed a finder for one synthetic name and delegated module construction to the default machinery. The loader observed its module already in the cache during execution. Importing again bypassed the finder and loader. Reload passed the existing module as the finder's target and executed the loader again without creating a module. The probe removed the finder and cache entry on exit. [Python 3.12 finders and loaders](https://docs.python.org/3.12/reference/import.html#finders-and-loaders).

The PHS comparison uses the branch's tested single-entry contract in EN2 and the retained build transition in the compiler workflow. The compiler's retained build leaves the old generated units intact after a failed preparation. It does not execute secondary source initializers on import. [PHS entry evidence](cases.md#one-startup-body-in-a-multifile-build), [Retained compiler workflow](workflows.md#retained-project-verification).

## Forwarding the called class

The [forwarding probe](probes/static-called-type.phs) printed `221` with checkout-local `./scpp -`. PHP 8.5.7 produced the same result. `Child::run()` selected the base implementation while retaining Child as the called class. `self::run()` forwarded that class through another method. An explicit `Base::run()` reset it. Swift is a reference-based comparison using a metatype receiver in a class method. [PHP late static bindings](https://www.php.net/manual/en/language.oop5.late-static-bindings.php), [Swift type methods](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Methods.md).

A second PHS program defined `Base::build(): Base { return new static(); }`. The child's zero-argument constructor set its inherited integer field to 42, and `Child::build()->code` printed 42. Adding a required child constructor argument made the demanded call fail preparation with `Argument count mismatch for function: Child::__construct`. Removing the call let the program run, consistent with validation of demanded called-type bodies. In PHP, executing the stale call raised `ArgumentCountError`. Moving `static::tag()` into an inherited instance method returned the child tag in PHP and failed preparation in PHS with `Late-static call requires a called type in a static method`. [PHS static member contract](../../static_members_v0_2.md), [PHS called-type rules](../../inheritance_v0_2.md).

## Boxed floating extraction

On branch `57df4bbd8`, a function taking `mixed` or `dynamic` and returning `?float` attempted to guard with `is_float` and then extract the value. Branch-local `./scpp -` rejected a cast at `ast_cast_expression` during lowering and rejected a typed local extraction at `ast_local_declaration`. The project compiler likewise failed at the guarded typed declaration. Both profiles also rejected lowering a cast to float from a boxed indexed slot, the shape in OpenM3's decimal accessor. Starting from a statically typed string instead produced an explicit-conversion diagnostic before lowering.

The controls passed through the branch-local launcher. A typed `?float` function preserved 1.25 and null. A boxed row reader using `(int)$row[0]` read a boxed integer and preserved null, while a boxed numeric string caused `boxed_scalar_kind`. A PHP 8.5.7 function guarded by `is_float` accepted the floating value and mapped null and the string `"1.25"` to null. Rust 1.88.0 in Edition 2024 matched a closed enum with float, integer, text and null cases. Both `1.25` and floating negative zero returned their payloads. The other three kinds returned `None`. PHP 8.5.7 likewise retained the two floats and rejected the integer, text and null in the expanded control. [Boxed storage contract](../../mixed_storage.md), [Rust enumerations](https://doc.rust-lang.org/reference/items/enumerations.html).


A follow-up isolated return conversion from indexed rows and the projection's callable field. A `dynamic` parameter could be classified as float, null or string using the kind predicates. Inputs `1.25`, `null` and `"1.25"` printed `1,2,3`. Both `(float)$cell` and `(float64)$cell` still failed scalar lowering. Returning the boxed local directly to either `float` or `?float` failed at `ast_name_expression`. Initializing a typed float local from it failed at `ast_local_declaration`. The control starting with a typed `?float` printed 1.25 after extraction to a concrete float local. These controls distinguish the admitted kind predicate, nullable typed representation and unsupported boxed payload transfer.


Further branch-local controls rejected passing a boxed float to an ordinary typed float parameter or a field-bound constructor, and rejected inserting it into a typed float vector literal at scalar lowering. The copied OpenM3 encoder accepted float values that were typed before the call. [Typed encoder workflow](workflows.md#typed-decimal-encoding-before-projection).

D5 ran equivalent textual kind dispatch in PHS and PHP 8.5 with inputs `1.25`, `null` and `"1.25"`. Both printed `float,null,text`. Rust explicitly classified the closed variants and produced the corresponding labels. This is a separate operation from retrieving the payload through a typed return, which remains the D3 lowering finding.

## Stored object-returning callback

A reduced OpenM3 cursor had `private function<Row()> $get` initialized with `fn() => $row`. Its reader copied the callable to a local, invoked it into `$row Row`, and read an integer field. Checkout-local `./scpp -` failed at the invocation with `Unsupported scalar lowering: scpp\compiler\ast_call_expression`. The two-file project path reproduced the lowering failure. The project had already built with a direct shared `Row` field and recovered when the field instead stored a `function<int()>` closing over the row. Both control executables printed 42, and the resident and fresh project results agreed at each edit.

PHP 8.5.7 ran the object-returning variant using a `Closure` field and a `static fn(): Row` target. It printed 42. The Swift sketch is reference-based. [PHS closures](../../language/closures.md), [Swift closures](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Closures.md).


A follow-up changed the typed reader to `$row Row = ($this->get)();`. Both this spelling and the inferred local `$row = ($this->get)();` printed 42 through `./scpp -`. The copied-local control still failed. The extracted OpenM3 projection also compiled, linked and ran when it invoked the stored field directly, while retaining the existing slot adaptation and omitting decimal access in that run. This establishes object return through the stored callable. The failure is specific to the tested callable-local path. [OpenM3 workflow](workflows.md#native-check-of-the-projection-class).

## Module-supplied compatibility names

CPython 3.12.3 ran a two-file compatibility edit. The provider declared `rate()` and supplied the old name through this module hook:

```python
def __getattr__(name):
    if name == "legacy_rate":
        return rate
    raise AttributeError(name)
```

A qualified call and `from billing import legacy_rate` both returned 42. The fallback name remained absent from `vars(billing)`. A bare `legacy_rate()` inside the provider raised `NameError`. A named import of a member the hook did not supply raised `ImportError`. With `__all__ = ["rate", "legacy_rate"]`, star import bound both names, including the fallback. A separate `__dir__` returned the two advertised names for discovery. [PEP 562](https://peps.python.org/pep-0562/).

The branch-local PHS project tried `use function Billing\legacy_rate as rate;` with a provider declaring only `Billing\rate`. It failed preparation with `Unknown function import`. Adding `legacy_rate(): int` as a typed forwarding declaration recovered the unchanged caller and printed 42. Resident and fresh builds agreed. [PHS namespace contract](../../namespaces_v0_2.md), [Resident/fresh harness](../../../compiler/tests/collection_goal_native.py).

## Required fields with typed extra keys

The [PHS record probe](probes/fixed-fields-and-extra-keys.phs) verified a required text label and a named integer metric with zero through checkout-local `./scpp -`. Assigning the string `"wrong"` to the metric failed preparation with `Unsupported explicit conversion from string to int64`. A misspelling of the fixed field failed with `Unknown field Projection.lable`.

In CPython 3.12.3, a baseline `TypedDict` declared `label: str` and `subtotal: NotRequired[int]`. Its type metadata listed the expected required and optional keys. The runtime dictionary still accepted a write of a string under an extra key. The PEP 728 comparator uses a flat dictionary with `extra_items=int`. It is reference-based because the installed `typing_extensions` 4.10.0 lacked the declaration option and no checker was available. In particular, Python's fixed key is part of the same key space as the extras, while PHS and the reference-based Rust record keep them apart. [Python typed dictionary specification](https://typing.python.org/en/latest/spec/typeddict.html), [PEP 728](https://peps.python.org/pep-0728/), [Rust HashMap](https://doc.rust-lang.org/std/collections/struct.HashMap.html).

## Refutable sequence binding

The [endpoint probe](probes/sequence-endpoints.phs) verified that the empty and singleton inputs take the same failure path. The two-element input `[0, 42]` and the longer input `[1, 100, 41]` both returned 42 using only the endpoints. Branch-local PHS rejected `[$first, ...$middle, $last] = $parts;` with `Expected variable name`. The PHS program saves the count and checks it before indexing, so it avoids both out-of-range reads and a copy of the middle.

CPython 3.12.3 matched `case [first, *_, last]` on the same inputs and obtained the same results. Rust 1.88.0 in Edition 2024 ran `let [first, .., last] = parts else { return -1; };` on a slice parameter and returned −1, −1, 42 and 42 for the four input shapes. Its bindings remain in the enclosing block, and the failure arm must leave that block's continuation. [Python sequence patterns](https://docs.python.org/3/reference/compound_stmts.html#sequence-patterns), [Rust let statements](https://doc.rust-lang.org/reference/statements.html#let-statements).

## PHP reference containers in copied arrays

PHP 8.5.7 ran `$slot = 42; $original = [&$slot]; $copy = $original; $copy[0] = 7;`. The original local and both elements read 7. After `unset($copy[0]); $copy[0] = 9;`, the source and original entry still read 7. Unsetting a local alias and assigning it a new value similarly left the source unchanged. An alias to an integer property continued to enforce the property type and rejected a string write with `TypeError`. [PHP reference behavior](https://www.php.net/manual/en/language.references.whatdo.php), [PHP unsetting references](https://www.php.net/manual/en/language.references.unset.php).

The checkout's `./scpp -` rejected a vector literal containing `&$slot` with `Expected variable name`. It rejected unsetting a local native alias and diagnosed a second `=&` binding of the same local as a duplicate declaration. In the alternate representation, a `vector<Slot>` held a shared object with a typed integer field. Copying the vector and updating that field through the copy let all three handles observe 7. The source now names a shared object and the field access is explicit. [PHS reference safety](../../native_reference_safety.md).

## Weak values and stale-slot reclamation

The [weak cache probe](probes/weak-value-cache.phs) exited zero through checkout-local `./scpp -`. Two string keys initially observed the same object. Dropping its last owner made the logical count zero and membership false. Locking one stale key returned null and erased its slot. A subsequent prune removed exactly the other slot and a second prune removed zero. The focused `compiler_weak_hash` test also passed. [Weak hash contract](../../collection_traversal.md#weak-hashes).

CPython 3.12.3 used a `WeakValueDictionary` with two keys referring to one object. Both entries became absent after destruction of the sole strong owner in this run. Python's removal follows actual collection timing. Rust's `Weak::upgrade` comparison is reference-based. [Python weak values](https://docs.python.org/3/library/weakref.html#weakref.WeakValueDictionary), [Rust weak upgrade](https://doc.rust-lang.org/std/rc/struct.Weak.html#method.upgrade).

## Weak object keys and owned cache values

The [object-key probe](probes/weak-object-keys.phs) verified that the map retained a fact after its external value owner was cleared. Clearing the key made the entry stale. A weak observer still locked the fact until explicit pruning released the map's strong value. A second probe stored a fact that itself strongly referenced the key. Prune removed zero entries until the back-reference was cleared and the last temporary key handle was dropped. It then removed one entry. Both ran with checkout-local `./scpp -`. The focused `compiler_weak_key_map` native test also passed, covering identity across interface views, distinct live keys, iteration and cache generations.

The compiler mirror uses this shape to track dependency watchers and index specialized types by object identity. The focused fixture exercises the lifetime policy independently of the mirror coordinator. PHP 8.5.7 immediately released the map's value after destroying the sole external key in the acyclic control. The Rust illustration is reference-based. [PHS weak object key contract](../../collection_traversal.md#weak-object-keys), [Mirror dependency tables](../../../compiler-scpp/compiler/dependencies.phs#L18), [Native fixture](../../../compiler/tests/weak_key_map.phs), [PHP WeakMap](https://www.php.net/manual/en/class.weakmap.php), [Rust weak pointer identity](https://doc.rust-lang.org/std/rc/struct.Weak.html#method.ptr_eq).

## Optional stored callback and argument effects

The [optional callback probe](probes/optional-stored-callback.phs) printed one `A` through checkout-local `./scpp -`. The initial empty callback and the cleared callback both returned the absence marker without evaluating the argument. Installing the typed closure returned 42 and evaluated the argument once. An ordinary call to an empty field copied to a local printed the argument's trace before the empty-call failure.

PHS rejected `unset($router->op)`, direct assignment of `null`, and the tested `?.(` spelling. Copying an empty value of the same callable type worked. The direct truthiness guard on a callable local failed lowering in a branch that invoked the callable. The `isset` guard worked in that shape. Node v22.23.1 verified `router.op?.(argument())` across absence, installation and deletion. The Swift optional-closure call is reference-based. [PHS optional callable selection](../../conditional_expression_matrix.md), [ECMAScript optional chains](https://262.ecma-international.org/16.0/#sec-optional-chains), [Swift chaining](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/OptionalChaining.md).

## Guard and snapshot an indexed callback

For OP13, branch-local PHS and Node 22.23.1 printed `P9PKXA0PKXB8`. An absent router ran only the receiver probe before fallback 9. On the first present router call, the key selected the original callback. The argument replaced the slot, and the original callback still ran and returned zero. The next call selected the replacement and returned 8. The missing-slot control printed only the receiver and key markers before failure. PHS exited with `sequence_index_out_of_range`, and the JavaScript sketch explicitly raised `RangeError`. The JavaScript bounds check assumes a dense array. The Rust sketch is reference-based and uses typed function pointers for these noncapturing callbacks. [PHS native observations](phs-reference-index.md#nullsafe-indexed-callable-selection), [Rust slice lookup](https://doc.rust-lang.org/std/primitive.slice.html#method.get).

## Choose the first present boolean

For OP14, the branch-local PHS runner and Node 22.23.1 followed the same source effects. A present false selected the first value with only the left marker. An absent first value and present true evaluated each producer once in order and returned true. Two absent values evaluated both producers once and signaled a recoverable failure. PHS used typed nullable locals and non-null checks. Rust is reference-based and represents two absences as a typed error. [PHS wrapper admission and recovery](phs-reference-index.md#homogeneous-scalar-wrapper-coalescing-on-the-branch), [Rust lazy Option choice](https://doc.rust-lang.org/std/option/enum.Option.html#method.or_else).

## Conditional field write with receiver rebinding

For OP15 the branch-local PHS runner and PHP 8.5.7 with an explicit receiver snapshot both printed `R42,-1,0,Fstop,7`. After rebinding the receiver variable, the original owner held 42 and the replacement's null field yielded the observation marker −1. A separate field set to zero skipped the fallback. A throwing fallback wrote 7 first, and the caller caught the exception and still read 7. A direct PHP version that used the rebound variable as the assignment receiver printed `R-1,42` in the first control. The Swift sketch is reference-based and uses a retained class reference and an explicit assignment after the potentially throwing call. [PHS field semantics](phs-reference-index.md#conditional-assignment-to-a-nullable-field), [Swift class references](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/ClassesAndStructures.md).

## Bind endpoints and copy the middle

B10 uses a dense sequence of integers. Branch-local PHS and CPython 3.12.3 accepted a pair with an empty middle and a four-element sequence with a two-element middle. Both preserved the first value zero and last value seven. For a singleton the PHS guard threw an authored exception before reading either endpoint, and Python raised `ValueError` before assigning the flat destinations. The PHS tests used a typed vector and did not verify arbitrary iterables. The Rust illustration is reference-based. Its rest pattern borrows the middle, so the subsequent copy supplies the same independent middle collection. [Python target and iterator controls](python-reference-index.md#python-starred-assignment-targets-and-iterator-completion), [Rust slice pattern controls](systems-reference-index.md#rust-fixed-and-borrowed-slice-patterns).

## Test a record field and bind another

For B11, the branch-local PHS runner and CPython 3.12.3 printed `42,-1,0` for `Move(42,0)`, `Move(42,1)` and `Move(0,0)`. The first and third records reached the payload read, including the zero payload. The comparison uses stored integer fields. Python class patterns can perform runtime attribute access, so these controls do not establish equivalent behavior for effectful properties. The PHS match arm with a nominal record pattern failed to parse. The Rust illustration is reference-based. [Python class patterns](https://docs.python.org/3.14/reference/compound_stmts.html#class-patterns), [Rust record pattern disposition](systems-reference-index.md#rust-pattern-grammar-reconciliation).

## Fresh default storage and caller writeback

For B12, branch-local PHS and PHP 8.5.7 both printed `8,8,1,1`. Two calls without a caller slot each incremented fresh storage initialized to 7. A call with a named slot incremented its initial zero and the caller read the new value 1. PHP used one signature with a writable reference default. PHS routed the omitted case through a separate function with a typed local. Both tested PHS entry modes rejected the direct reference default. The Rust illustration is reference-based and makes omission explicit through an optional mutable reference. [PHS reference-default admission](phs-reference-index.md#reference-parameter-default-admission), [Rust reference types](https://doc.rust-lang.org/reference/types/pointer.html#references--and-mut).

## Invalidate a cached attribute by deleting it

CPython 3.12.3 printed `R7,7,R42` for the first descriptor read, another read after changing the source, and a final read after deleting the attribute. The descriptor's deletion hook removed only the instance's cached value. The next read used the same class-level descriptor, recomputed and cached 42.

The branch-local PHS runner printed the same trace through a private nullable integer cache, a typed `value()` method and a separate `invalidate()` method. The proof of the cache hit preserved a typed local. The invalidation method assigned null to the backing field. [Descriptor deletion controls](python-reference-index.md#python-descriptor-deletion-and-attribute-fallback).

## Select a subclass-specific constant policy

For RC7, branch-local PHS and PHP 8.5.7 printed `7,7,42` for the named base constant, a base instance through a base-typed caller, and a child instance through the same caller. PHP selected the redeclared constant via late-static access. PHS used an explicit virtual method override and a distinct child constant. The direct class constant redeclaration and the attempted `static::K` from an instance method each failed before caller execution. The Swift sketch is reference-based and uses an overridable computed type property for the runtime selection. [PHP object chapter probes](script-reference-index.md#php-classes-and-objects-chapter-reconciliation), [Swift overriding rules](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Inheritance.md).

## Catch a failure from a resumed generator

For SG8 the branch-local PHS runner and Node 22.23.1 printed `S0BXDstopE`. The first advance yielded zero. After the caller printed the pause marker, the second advance ran the helper and raised “stop”. Cleanup ran before the consumer caught the exception. A further advance produced no item. PHS used an owned captured record and observed its destructor. JavaScript used explicit cleanup in the generator's finally body. The Rust sketch is reference-based and makes the failure an iterator item with an explicit finished state. A PHS typed local initialized from the throwing helper before the next yield produced the same trace. [PHS traversal and lowering controls](phs-reference-index.md#generator-traversal-cleanup-and-lowering), [Rust iterator state](https://doc.rust-lang.org/std/iter/fn.from_fn.html).

## Lookup in a snapshot after a key effect

For CV9 the branch-local PHS runner and PHP 8.5.7 printed `K7,0,Kmissing,42`. The first key call removed the entry from the source, while the snapshot still supplied 7. The second started from an empty source and inserted value 42. The entry remained missing from the snapshot, so the caller caught the authored error and read 42 from the source. The direct checked PHS lookup also reported a missing snapshot key. The Rust illustration is reference-based and uses an explicit clone and optional lookup without assuming any copy optimization. [PHS mutation and failure controls](phs-reference-index.md#collection-snapshots-through-aliased-effects), [Rust hash lookup](https://doc.rust-lang.org/std/collections/struct.HashMap.html#method.get).

### Snapshot initialization and later alias writes

The branch-local launcher ran two functions taking the same vector by writable reference. The first changed its first element to 7, initialized a local snapshot, saved its first element in a scalar local, and returned that scalar plus the snapshot’s second element. It returned 42. The second initialized its own snapshot, changed the shared source to 40, and returned the sum of the snapshot’s 7 and the source’s 40. The final trace was `42,47,40`. These results establish when the source became visible to each snapshot. Allocation elision was outside the observation. [Private local snapshot contract](../../native_reference_safety.md#private-local-collection-snapshots).

## Keep the selected receiver across an awaited argument

For S9, both the branch-local PHS runner and Node 22.23.1 invoked the reader holding 7 after the awaited argument replaced the owner's reader with one holding 42. A failed argument skipped the selected method, propagated “stop” and left the new reader published. The PHS trace additionally recorded the old reader's destructor after the successful call or before the catch on failure. The JavaScript probe checked only receiver identity and event order. The Swift sketch is reference-based and uses explicit staging within one isolation context. [PHS receiver and cleanup traces](phs-reference-index.md#async-expression-and-exit-dispositions), [Swift await semantics](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Concurrency.md).

## Passing a checked field projection at runtime

The [projection reader](probes/member-projection-callback.phs) printed 42 through checkout-local `./scpp -`. Renaming only the model field produced `Unknown field Row.amount` in the reader. Updating the reader restored the unchanged caller. A local assignment from `Row::{amount}` failed with `Selector requires a projection consumer`.

The tested path uses a named, capture-free reader passed directly to a callback parameter. An owned `function<int(Row)>` initialized from the reader reference or a matching closure reached a lowering diagnostic in the standalone mode. The Python comparator's lambda reads the member at execution, so stale attribute access raises only when the reader runs unless a checker inspects it. Swift's reference-based read-only key path also carries the root and value types and can be passed independently of a named reader. [PHS selector contract](../../selector_writers.md), [Swift key-path expressions](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Expressions.md).

## Overlapping writable parameters

The [overlapping-field probe](probes/overlapping-field-borrows.phs) passed through checkout-local `./scpp -`. Two handles to one object supplied the same field for both writable arguments. Starting at 39, the two ordered writes produced 42, and the final read through the first parameter observed both writes. A second call with separate objects updated their fields independently. Passing the same local twice likewise produced 42 in PHS and PHP 8.5.7.

Swift 6.2.3 in Swift 6 mode diagnosed the same local passed to two `inout` parameters during compilation. Passing the same field through two class handles compiled, then terminated at runtime with a simultaneous-access diagnostic when the handles aliased. The distinct-owner control printed `8 9`. Rustc 1.88.0 in Edition 2024 rejected the duplicated local borrow with E0499. PHP 8.5.7 and the branch-local PHS stdin run both printed 10 after writing through two parameters bound to the same local. PHS can intentionally use the overlapping behavior, but the tested signature provides no way for a callee to require disjoint writable slots. [PHS field borrowing](../../native_reference_safety.md#explicit-whole-field-borrows), [Swift access conflicts](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/MemorySafety.md), [Rust E0499](https://doc.rust-lang.org/error_codes/E0499.html).

## Failure-type drift at a call boundary

A two-file branch-local project declared `parse(int $mode): int` in the provider and handled only `ParseFailure` in the consumer. Its original cases produced `7` for the handled parse failure and `42` for both succeeding inputs. The provider edit introduced `StorageFailure` for one former success input. The consumer compiled unchanged. The new error reached the outer handler and changed the native trace from `74242` to `742storage`. Fresh and resident builds agreed. Adding `throws(ParseFailure)` after the return type failed parsing with `Expected {`.

Swift 6.2.3 compiled `Provider` as a separate module and linked a consumer that switched exhaustively on the caught `ParseFailure`. The two-file baseline printed `74242` in Swift 5 and 6 language modes. Adding `throw StorageFailure.offline` in the former success branch produced a provider diagnostic at that throw in both modes. Widening the provider signature to plain `throws` let the edit compile in Swift 6 mode. Recompiling the unchanged consumer then failed because its catch binding was `any Error` where `ParseFailure` was required. [Swift typed throws](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0413-typed-throws.md).

CPython 3.12.3 likewise propagated the new exception past the inner typed handler. Swift's typed-throws control demonstrated that a `throws(ParseFailure)` signature constrains the type of propagated errors, requiring the edited provider to handle or translate the incompatible failure, or change its contract. PHS N2 carries failure explicitly as a result value. That separate return-channel shape does not express a typed exception effect. [PHS exception contract](../../exceptions_v0_2.md), [Swift Evolution SE-0413](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0413-typed-throws.md).

## Direct result predicates versus typed staging

A one-source project enabled the JSON runtime module and the general API. It parsed `{"properties":null}`, obtained the root as a `json_node`, and checked membership. Both `if (json_node_has($node, "properties"))` and `if (!json_node_has($node, "properties"))` failed at the call with `Unsupported scalar lowering: scpp\compiler\ast_call_expression`. The branch accepted the following form:

```phs
$has bool = json_node_has($node, "properties");
if (!$has) { return 1; }
echo "yes";
return 8;
```

The emitted program linked against this checkout's JSON and core runtime archives, printed `yes`, and exited 8. The null member therefore counted as present in this observed path. A separate direct guard on an authored `bool` function also linked and ran, so a call expression in a condition is generally supported for that control. An authored function returning `result<bool>` hit an unsupported function-declaration lowering diagnostic before its consumer was tested. The evidence isolates the interaction with the published JSON call shape and does not establish a general rule for every result-producing condition. [JSON native fixture](../../../compiler/tests/json_native.py), [PHS result extraction](../../carrier_slice.md#php-take-outputs).

## Guarded optional name written into a required field

The [native probe](probes/guarded-field-write.phs) staged a nullable name into a typed `string` local after rejecting a disabled mode, null, or an empty name. It exited zero through checkout-local `./scpp -` and verified that all three failures preserved the previously written field. Replacing the typed local and assignment with `$field->reference_home = $home;` failed at `ast_field_assignment` during lowering. Simplifying the guard to one `isset` check or one null comparison still failed at that assignment.

PHP 8.5.7 ran the direct assignment behind the compound guard and preserved the field on rejection. Swift's optional binding comparison is reference-based. [Swift guard statements](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md), [Real provider evidence](workflows.md#full-query-provider-build-on-the-audit-compiler).

### Conditional reassignment in the staged OpenM3 reader

After extracting the guarded reference-home string in the staged provider, the next compile failed at `$has_ref = json_node_has(...);` inside a fallback branch. Extracting that result into a fresh `bool` declaration and then assigning the local advanced emission. This distinguishes conversion during declaration from conversion during assignment to an existing slot in the tested profile. The staged edit preserved deferred evaluation of the right-hand read.

A standalone control replaced the member read with a boolean function that printed `R`. With a true and then false left operand, the equivalent guarded typed-local form printed exactly one `R`. No provider binary executed the staged OpenM3 branch. [Staged provider results](workflows.md#full-query-provider-build-on-the-audit-compiler).

## Author-defined inline copy policy

The [inline record probe](probes/inline-record-copy-policy.phs) printed `427DD` through checkout-local `./scpp -`. The two record values had distinct inline integer fields and each ran its destructor. The authored destructor preserved ordinary memberwise copying. Adding the attempted `noncopyable struct` spelling failed parsing. Calling `move($first)` on a declared inline `Ticket` failed with `move() requires a writable named unique owner`. A separate `unique<Ticket>` allocation and named move printed 42.

The Rust comparator chooses move behavior by leaving `Copy` unimplemented. Swift can declare a move-only value using `~Copyable`. Both examples are reference-based. [PHS destructor and copy rules](../../destructors_v0_2.md#shared-implementation-and-copymove-preservation), [Rust Copy](https://doc.rust-lang.org/std/marker/trait.Copy.html), [Swift noncopyable structs and enums](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0390-noncopyable-structs-and-enums.md).

## Exception escaping automatic destruction

The branch-local launcher ran a function that owned a named inline data record and returned 42. A nonthrowing destructor printed `exit` first and the caller then printed `42`. Adding `throw new Exception("cleanup");` to that destructor body, or calling a separate throwing function from it, made the native process abort with status 134 and a libc++abi termination diagnostic. The caller's `catch (Exception $error)` did not run. Captured stdout was empty for the aborting probes, so those probes do not establish which buffered writes would have been visible on an unbuffered stream.

PHP 8.5.7 ran the comparable ordinary-return path with a sole local owner. Its caller caught the destructor exception and printed `cleanup` in place of the return value. Swift's comparison is reference-based. PHS can attach the recoverable failure to an explicit cleanup action, including the `finally` case in X2. [PHS nonthrowing boundary](../../destructors_v0_2.md#nonthrowing-boundary), [PHP destructors](https://www.php.net/manual/en/language.oop5.decon.php), [Swift deinitializer declaration](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md).

## Context-manager suppression and outer observation

CPython 3.12.3 ran two managers in one `with` statement. The inner manager's `__exit__` returned true for `Missing`. Its outer manager then received no exception. With a distinct `Broken` error, both managers saw `Broken`, then the caller caught it. Both paths entered outer then inner and exited inner then outer.

In separate controls, raising from the inner `__enter__` called only the already-entered outer manager's exit hook. Raising from an exit hook replaced the pending failure, and the original remained available as the new exception's `__context__`. [Python with statement](https://docs.python.org/3.12/reference/compound_stmts.html#the-with-statement).

Checkout-local PHS reproduced the selective recovery using nested `try` and `finally` regions and a `catch (Missing $error)` in the inner region. On suppression, execution resumed after inner cleanup and reached the outer normal path. For `Broken`, both cleanup traces ran and the outer normal path was skipped before the caller caught it. The tested `with ($scope) { … }` spelling was rejected. [PHS exception contract](../../exceptions_v0_2.md), [Automatic destruction failure comparison](cases.md#exception-escaping-automatic-destruction).

On CPython 3.14.11, an instance-level `__exit__` override was ignored. The manager's entry hook replaced the class-level exit hook and returned a one-element list. A two-name target failed with `ValueError` before the body, and the original exit hook received the error and traceback and suppressed it. A second statement selected the replacement hook before entering and successfully bound 42. A separate truthy exit hook received three `None` values on return, continue and break, and those transfers proceeded. The PHS `finally` control printed `cleanup 42` on protected return. [Python context-manager clause ledger](python-reference-index.md#python-context-manager-clause-boundaries).

## Grouped failures and selective handling

CPython 3.12.3 raised `ExceptionGroup("batch", [ValueError("bad input"), ExceptionGroup("nested", [OSError("offline"), ValueError("bad format")])])`. The inner `except* ValueError` received both matching failures while keeping the nested group around the second one. The caller caught a remainder containing just the nested `OSError`. A separate two-handler example ran both `except*` handlers for disjoint sibling error types. Mixing ordinary and starred handlers on one try was rejected during compilation. [PEP 654](https://peps.python.org/pep-0654/).

Three functions put an `except*` handler inside an enclosing loop. CPython rejected a handler return, break, or continue during compilation. A separate program raised `TypeError` when dispatch reached `except* ExceptionGroup`. [Starred handler rules](https://docs.python.org/3.14/reference/compound_stmts.html#except-star).

A tagged `ExceptionGroup` subclass copied its batch tag in `derive`. Splitting a raised group on `ValueError` kept the subclass and tag in both halves. Both halves carried the original traceback, cause and context objects and the same note contents. In a separate propagation check, the first handler reraised the matching `ValueError` and the second raised a replacement `RuntimeError` from its matched `TypeError` subgroup. The outer catch received the replacement alongside the residual original group, which retained the `ValueError` and the unmatched `OSError` in original order. [Exception group methods](https://docs.python.org/3.14/library/exceptions.html#exception-groups), [PEP 654](https://peps.python.org/pep-0654/).

The branch-local PHS launcher rejected `catch* (Exception $error)` with `Expected (` and rejected a declaration of `vector<Exception>` as an unavailable specialization. An explicit `vector<ItemFailure>` of shared records with a backed enum kind and a message compiled and ran. It consumed the invalid-input record and kept the offline record. This tested the flat partition only. The caller owns the work of representing nested grouping and forwarding the remainder.

## Class and mapping patterns

CPython 3.12.3 matched `Literal(payload=n)` on a dataclass instance and a subclass. A nonnegative guard preserved zero and accepted 42, while negative data and an unrelated object reached the fallback. The generated `__match_args__` also allowed `Literal(n)`. A property getter ran in a separate positional class-pattern test, and the guard saw its returned value. That probe records the observed order, without imposing a general guarantee about the number of lookups in arbitrary patterns. A missing class attribute caused the match to fall through.

A Python mapping pattern `{"id": identifier, **extra}` preserved an identifier of zero and captured the remaining label. For a dictionary subclass with no identifier it failed without calling the subclass's `__missing__`. An OR pattern with inconsistent binding names failed compilation. An `as` pattern bound the successful whole subject. [PEP 634](https://peps.python.org/pep-0634/).

The branch-local PHS K4 variant narrowed an interface value with `instanceof Literal`, read the payload into an explicit `int` local, and guarded the value. It preserved zero and rejected negative and unrelated cases. The attempted `match ($node) { Literal(payload: $value) => $value, default => -1 }` received `Match subject requires constant-label dispatch or literal true`. [PHS match contract](../../match_v0_2.md).

### Partial bindings and guard completion

A local initially held `"original"`. On CPython 3.12.3, `case (0, x, 1) if False` left that value in place for subject `(0, 7, 2)`. For `(0, 7, 1)`, the pattern bound `x` to 7, and the binding was still present after the false guard skipped the case body. The reference leaves partial binding on pattern failure unspecified. A separate guard saw the captured zero and raised a `ValueError`. The caller caught the same object and neither case body ran. [Match and guard semantics](https://peps.python.org/pep-0634/#match-semantics).

### Literal comparisons and OR bindings

CPython 3.12.3 tested `case True` without calling the subject's custom equality method. The next case, `case 0 | 1 | 2 as whole`, compared the subject to 0 and then 1, stopped at the first match, and bound the original subject as `whole`. A float equal to 1 matched the numeric alternative and retained its type. Two tuple alternatives bound the same name, and the bound zero remained accessible after the match statement. CPython rejected a wildcard before another OR alternative, a wildcard as the target of `as`, and an f-string used as a pattern. [Literal and OR rules](https://peps.python.org/pep-0634/#literal-patterns).

### Class pattern metadata and attribute failures

On CPython 3.12.3, `case Node(value)` raised `TypeError` on a `Node` subject when `__match_args__` was a list, a tuple containing an integer in the consumed slot, or an empty tuple. An unrelated subject fell through in each configuration. In a separate keyword pattern, a property raising `AttributeError` caused fallback, while a property raising `ValueError` propagated the same exception object. The built-in positional pattern `int(value)` bound the integer subject itself and rejected a string containing the same digits. [Class-pattern specification](https://peps.python.org/pep-0634/#class-patterns).

### Value lookup and capture placement

A CPython 3.12.3 subject recorded an equality call with the current value of `Codes.accepted` when matched against `case (Codes.accepted)`. Assignment to the class attribute changed the match on the next invocation. The reference permits reuse of a lookup within one execution of the same match statement. [Value patterns](https://docs.python.org/3.14/reference/compound_stmts.html#value-patterns).

A tuple pattern captured its first element and left a preexisting local named `_` untouched. A guarded bare capture could fail its guard and allow the next case to run. The compiler rejected an unguarded bare capture, its parenthesized form, and an unguarded wildcard when followed by another case. It also rejected `[name, name]` with a multiple-assignment diagnostic. [Pattern matching specification](https://peps.python.org/pep-0634/).

### Sequence pattern admission and rest capture

On CPython 3.12.3, `case (first, last)` matched a user-defined class registered with `collections.abc.Sequence`. An unregistered class with the same length and indexing methods and a list iterator both fell through. `case [first, *middle, last]` bound the interior of `range(4)` as the list `[1, 2]`, bound an empty list for two endpoints, and fell through with only one input. A second star in the same pattern caused a syntax error. B7 verifies the PHS endpoint operation through a length check and indexed reads. This Python probe also observes what happens when the caller captures the interior. [Sequence-pattern specification](https://peps.python.org/pep-0634/#sequence-patterns).

### Mapping pattern lookup and duplicate keys

On CPython 3.12.3, a dictionary subclass recorded a two-argument `get` call for each of two distinct dotted keys. The pattern captured both a present zero and a present `None`. When both dotted keys resolved to the same string, a subject with two keys raised `ValueError`. A subject with only one key fell through before duplicate detection. Duplicate literal keys and the wildcard rest form `{**_}` were rejected at compile time. PHS HK2 verifies explicit boxed membership when the caller needs to distinguish absent and present keys. [Mapping-pattern specification](https://peps.python.org/pep-0634/#mapping-patterns).

## Resizable buffers and live views

Node v22.23.1 created an eight-byte resizable buffer with maximum 16 and two views starting at offset two. Shrinking to four bytes left two elements visible through the tracking view. The four-element fixed view became out of bounds. Its length was zero, its first indexed read returned undefined, and its bulk `set` threw. Growing to nine bytes gave the tracking view seven elements and restored the fixed view to four elements. The bytes that had survived the shrink retained their values. Newly accessible bytes were zero.

The DataView wrote `0x0102` in big-endian order and read `0x0201` when asked for little-endian interpretation of those bytes. Transferring to a fixed-length buffer left the old buffer detached, kept the surviving bytes in the new buffer, and made `byteLength` on the old DataView throw. A separate growable shared-buffer check increased a tracking view's length and rejected shrink. [ECMAScript ArrayBuffer](https://262.ecma-international.org/16.0/#sec-arraybuffer-objects), [SharedArrayBuffer](https://262.ecma-international.org/16.0/#sec-sharedarraybuffer-objects).

Checkout-local PHS ran a shared class exposing a `vector<int>` field. A second owner handle saw an append to that field, and a vector value copied before the append retained its earlier length. This verifies owner aliasing and copied sequence behavior. The attempted standalone `vector<uint8>` specialization was unavailable, so the control is a vector of integer values rather than a byte-storage equivalence claim.

## Fixed byte fields and native publication

The [source record probe](probes/fixed-byte-record.phs) ran through checkout-local `./scpp -`. An ordinary inline record had four byte positions. Copying it and editing the copy preserved the original bytes. Marking the record as `data struct` for keyed construction failed with `An inline fixed array cannot be passed as a data constructor input`.

The branch-local project compiler rejected `--native-model=Header` for the ordinary record containing `fixed_array<byte,4>` with `Unsupported native model field Header::magic`. Replacing the field with a single `uint8` also failed publication. Replacing it with `int` emitted a native-model header declaring `::scpp::int64 magic{}`. The fixed-array storage CTest passed separately and supplies no evidence of export support.

CPython 3.12.3 produced a four-byte `ctypes.Structure` with a `c_uint8 * 4` field at offset zero on this host. Setting its first byte to 42 yielded the bytes `[42, 0, 0, 0]`. The Rust C-representation example is reference-based. [Python native arrays and structs](https://docs.python.org/3.12/library/ctypes.html#arrays), [Rust C representation](https://doc.rust-lang.org/reference/type-layout.html#the-c-representation), [PHS native model publication](../../../compiler/docs/incremental_executable.md).

## Lazy proxy identity and initialization bypass

PHP 8.5.7 created a lazy proxy for a nominal model. The type test and reflection status query did not run its factory. The first property read initialized it once. A prior alias still referred to the proxy, and the proxy and backing object had distinct identity. A subsequent write through the proxy changed the backing object. A factory returning an incompatible object raised `TypeError`. The uninitialized proxy accepted a valid object on the next read. [PHP proxy constructor](https://www.php.net/manual/en/reflectionclass.newlazyproxy.php).

For a lazy ghost, a reflected raw write supplied the integer ID without initialization. Reading the ID preserved lazy state, and reading the uninitialized label ran the initializer without overwriting the ID. Default serialization initialized a separate ghost. With `SKIP_INITIALIZATION_ON_SERIALIZE`, a preseeded ID appeared in serialization while the uninitialized label did not and the callback remained uncalled. These probes exercise the language's lazy-object observation policy through serialization, without comparing serializer APIs. [PHP lazy object lifecycle](https://www.php.net/manual/en/language.oop5.lazy-objects.php).

Checkout-local PHS ran a `LazyReader` with an optional private target and a typed `get(): int` method. A call through an interface alias constructed the target once. A later call reused it. The attempted `ReflectionClass` construction was rejected before a proxy could be created. The adapter's method declares an ordinary function call, so the lazy behavior lives in authored control flow.

## Conditional implementation selection

The checkout-local [factory selection probe](probes/conditional-interface-choice.phs) printed `CA7CB42`. Each call evaluated the condition once. Only the selected interface-returning factory ran and the selected implementation dispatched through `Reader`. An explicit pair of statement branches also worked.

In the same checkout, `return $pick ? new First() : new Second();` failed at `ast_new_expression` during lowering. Assigning that ternary to a typed `Reader` local gave `Ternary result types must be identical`. An inferred join of a concrete arm with a pretyped interface arm also gave that diagnostic, as did a separate base/child pair. The latter results differ from the documented supplied-ancestor join for shared handles in the tested standalone path. Using two already typed interface arms worked, with construction deferred only when the arms invoked factories.

PHP 8.5.7 executed the direct construction variant and ran only the selected constructor on each call. The Swift sketch uses explicit existential conversions and remains reference-based. [PHS ternary and shared-handle rules](../../conditional_expression_matrix.md#v02-shared-handle-joins), [Swift conditional operator](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Expressions.md).

## Project-mode shared-handle joins

The branch-local project compiler independently rejected the supplied-type join for a required base and derived object in both arm orders. It also rejected an implementation/interface pair, an optional derived/required base pair, and an Elvis choice of related handles, all with `Ternary result types must be identical`. Coalescing an optional derived handle with a required base handle failed with `Coalescing requires identical shared class handle types`. A standalone coalescing control with optional and required handles of the same nominal class received that diagnostic as well. The project compiled, linked and printed 42 after both ordinary ternary arms were pretyped as the same base class.

SW3 isolates the automatic join of compatible types already represented in an arm. Coalescing and Elvis now have separate supplied-ancestor controls in standalone and project mode. [Coalescing and Elvis ledger](phs-reference-index.md#supplied-ancestor-in-shared-coalescing-and-elvis). SW2 separately scores how to express lazy implementation choice with interface-returning factories. The negative observations describe the tested branch against its documented shared-handle policy. Rust 1.88.0 inferred a supplied trait-object reference from either arm and rejected coercing an already formed optional wrapper. [Rust coercion controls](systems-reference-index.md#rust-coercion-sites-and-common-result-types), [PHS shared-handle join contract](../../conditional_expression_matrix.md#v02-shared-handle-joins), [Rust coercion sites and common types](https://doc.rust-lang.org/reference/type-coercions.html).

A PHP 8.5.7 control selected between a nullable leaf and a required root, staged the result in an ordinary local, and returned it from a function declaring `?Root`. It printed `42:1 7:1 -1:1 7:1`. The first component recorded the selected payload or absence. The second checked strict identity with the selected operand. This verifies runtime selection and the typed return boundary. PHP does not infer a static root type for the local. The [PHS destination-context controls](phs-reference-index.md#nullable-supplied-ancestor-ternary-across-destination-contexts) distinguish direct return lowering from local binding rejection.

## Selecting compatible providers per build

The branch-local multifile CLI built the same entry, `echo platform_value();`, with two inventories. The portable provider printed 7. The optional provider and its separate backend source printed 42. Including the optional provider without its dependency failed preparation with `Unknown function: backend_only`. Including both providers produced a duplicate declaration with both locations. The successful cases emitted C++ and linked with the checkout runtime.

Checkout-local PHS standalone preparation rejected the missing function even inside `if (false)`. A separate probe placed the call between `#if` and `#endif` lines. Those lines were consumed as hash comments and the call still failed name resolution. PHP 8.5.7 ran a conditional declaration and selected the portable body without calling the absent provider. Rust and Swift configuration probes verified the comparable declaration and clause selection boundaries. [Execution controls](#conditional-compilation-admission-controls). [PHS multifile entry](../../compiler_entry_v0_2.md#bounded-multifile-executable), [Rust conditional compilation](https://doc.rust-lang.org/reference/conditional-compilation.html), [Swift statements](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md).

## Mutable collection invariance and explicit element upcasts

Checkout-local `./scpp -` rejected a `vector<Token>` passed to `function mutate(vector<Node> &$nodes)` with `Reference argument requires exact storage type vector<Node>, received vector<Token>`. The same mismatch applied to `const vector<Node>&`, and the ordinary by-value parameter also rejected the collection conversion. A `Token` itself could be inserted into a `vector<Node>`.

The [positive probe](probes/invariant-vector-borrows.phs) built a distinct base vector from the subtype entries. Appending a plain Node through the writable parameter changed only the new vector's length. Mutating a shared object through that vector was still visible through the original subtype vector's element. The conversion therefore preserves each object's identity while isolating the collection's slots.

CPython 3.12.3 accepted the analogous `list[Token]` at runtime and allowed the base-only append. The Python type-system rule makes mutable `list` invariant and allows a covariant read-only `Sequence` interface. Those checker claims are reference-based, as is Rust's coercion sketch. [PHS reference binding](../../native_reference_safety.md#reference-parameters-and-defaults), [Python variance](https://typing.python.org/en/latest/spec/generics.html#variance), [Rust subtyping and variance](https://doc.rust-lang.org/reference/subtyping.html).

## Computed reads and write admission

Node v22.23.1 read an inherited getter `total` using the child as its receiver. The getter doubled the child's `base` value to 42 and incremented an observation counter. `Reflect.set(child, "total", 9)` returned false. An ordinary non-strict assignment left the property unchanged, and the same strict assignment threw `TypeError`. Neither called the getter nor added a child field. An explicit `Object.defineProperty` on the child shadowed the getter, after which reads returned the own value. A separate inherited setter wrote to its child receiver. A nonconfigurable accessor on its declaring object resisted deletion and redefinition, while a child could still explicitly define an own property of that name. [ECMAScript ordinary property writes](https://262.ecma-international.org/16.0/#sec-ordinarysetwithowndescriptor).

PHP 8.5.7 read 42 through a virtual `public int $total { get => $this->base * 2; }` and raised `Error` on assignment. The checkout PHS probe used `total(): int`, read 42, then read 16 after changing the input. Attempting direct assignment to `$model->total` failed preparation with `Unknown field Model.total`. The PHS behavior is tied to a declared method and distinct field namespace. [PHP property hooks](https://www.php.net/manual/en/language.oop5.property-hooks.php), [PHS member contract](../../instance_methods_v0_2.md).

## Descriptor precedence and declared fields

CPython 3.12.3 ran a class with a data descriptor that computed `doubled` through `__get__` and rejected writes through `__set__`. Its computed value was 42 even after a value of 99 was injected directly into the instance dictionary under the same name. An ordinary assignment to the descriptor raised `AttributeError`. A separate getter-only descriptor yielded its default until shadowed by an instance write. Deleting the instance entry revealed the default again.

A class access returned the descriptor object from a getter receiving no instance. The object learned its attribute name via `__set_name__` during class creation. A later descriptor assignment did not trigger that hook. A missing-name `__getattr__` fallback supplied a compatibility value that a later ordinary instance assignment replaced. [Python attribute access](https://docs.python.org/3.12/reference/datamodel.html#customizing-attribute-access), [Python descriptor precedence](https://docs.python.org/3.12/howto/descriptor.html#descriptor-protocol).

The checkout PHS probe used `public private(set) int $base` plus a typed `doubled(): int` method. It read 42 and then 16 after an owner update. A separate class declared a method named `__get`. A read of its undeclared `legacy` field still failed during preparation with `Unknown field Model.legacy`. [PHS members](../../instance_methods_v0_2.md), [Computed property evidence](cases.md#computed-reads-and-write-admission).

## RegExp pattern grammar and match state

Node v22.23.1 evaluated `/(?<head>a)(?<tail>b)?/d` on `"xa"`. The head capture was `"a"` with span `[1, 2]`. The optional tail and its span were undefined. A named backreference matched the repeated letter, and a lookbehind located the next letter after its preceding condition. An index and span after an astral symbol were measured in code units. Separate probes distinguished greedy from lazy repetition, newline behavior with `s`, and line starts with `m`.

The Unicode-aware dot matched the astral character as one code point. A property escape matched a non-ASCII letter, while a `v`-mode intersection of ASCII and letters excluded it. Unicode-aware case folding matched the Kelvin sign with `k`. Both mixed `u` and `v` flags and a legacy `\8` escape under `u` were rejected. Without `u`, the legacy escape matched the digit.

On `"ba"`, a global `/a/g` starting at zero found index one, advanced to two, and reset to zero on the next failed read. A sticky `/a/y` failed at zero and matched only after assigning one to `lastIndex`. PHS `./scpp -` rejected a corresponding named-capture literal before executing source and accepted its characters as quoted text. These checks cover source literal admission and the comparator's language-defined regexp state. [ECMAScript regular-expression objects](https://262.ecma-international.org/16.0/#sec-regexp-regular-expression-objects), [PHS literal comparison](report.md#regular-expression-literals).

## Numeric text at a typed call boundary

The branch-local PHS launcher rejected `accept("42")` for `function accept(int $value): int` with `Unsupported explicit conversion from string to int64`. The [explicit cast probe](probes/explicit-decimal-argument.phs) verified digit text and zero. A runtime text argument `"42x"` failed checked conversion with `invalid_decimal_text`. A source catch did not handle that runtime guard in the test. The scope is textual admission. Separate controls passed an integer to a floating parameter and passed `42.75` to an integer parameter, with the latter reading 42. [PHS checked decimal conversion](../../compiler_scalars_v0_2.md).

PHP 8.5.7 ran the four combinations of strict or coercive provider and caller in separate files. The caller's directive determined whether the textual integer argument was accepted or produced `TypeError`. In a separate two-file return test, the provider's directive determined whether an integer-returning function could return digit text. The strict PHP integer-to-float exception also ran. Rust's explicit parse comparison is reference-based. [PHP strict typing](https://www.php.net/manual/en/language.types.declarations.php#language.types.declarations.strict), [Rust string parse](https://doc.rust-lang.org/std/primitive.str.html#method.parse).

## Variadic alias observation and writeback

The [read-only pack control](probes/readonly-variadic-alias.phs) passed through checkout-local `./scpp -`. A fixed writable parameter and both pack entries bound the same integer. The write through the fixed parameter changed the value to 21, and the two reads through the pack observed the new value and summed to 42.

Changing the body to update `$items[0]` or use `foreach ($items as &$value)` failed with `Cannot write to read-only variadic pack`. Forwarding an indexed pack entry as a writable argument failed the stable-storage check. PHP 8.5.7 ran the writable pack with one caller slot supplied twice and incremented that slot twice. A second call with distinct slots updated each once. The Rust sketch uses explicit cell references and is reference-based. [PHS pack contract](../../instance_methods_v0_2.md), [PHP variadic arguments](https://www.php.net/manual/en/functions.arguments.php#functions.variable-arg-list), [Rust Cell](https://doc.rust-lang.org/std/cell/struct.Cell.html).

## Generator argument ownership and abandonment

The [PHS ownership trace](probes/generator-argument-ownership.phs) printed `AUDASBD` through checkout-local `./scpp -`. Each `A` is eager argument construction. `U` marks an unstarted cursor before scope exit and `S` marks starting the second cursor on the first advance. `B` follows a break after the yielded 42. Each `D` is destruction after abandonment. The second probe section also verified by weak observation that clearing the external owner did not release the parameter while the cursor was unstarted or suspended, and that leaving its scope did release it. Neither cursor ran the post-yield effect.

PHP 8.5.7 produced the same trace when unsetting the sole generator variable in each case. A separate CPython 3.12.3 probe verified that closing an unstarted generator did not enter its body and closing a suspended one ran its `finally` block. That Python check concerns body cleanup. The Rust owning-iterator sketch is reference-based. [PHS generator lifetime contract](../../generators_v0_2.md), [Python generator close protocol](https://docs.python.org/3.12/reference/expressions.html#generator-iterator-methods), [Rust deferred single-item iterator](https://doc.rust-lang.org/std/iter/fn.once_with.html).

## Conditional and constructor contract rechecks

Checkout-local `./scpp -` checked homogeneous `?int` coalescing with present zero and absent left operands. Zero skipped an effectful nullable fallback, while absence called it exactly once and yielded 42. A separate pair of empty wrappers failed with `coalesce_selected_branch_has_no_usable_value_domain`. This round exercised one scalar and carrier family. [Wrapper coalescing](../../conditional_expression_matrix.md#v02-homogeneous-scalar-wrapper-coalescing--2026-10-20).

A PHS inline `data struct Row` with integer payload zero failed as an ordinary condition with `Unsupported condition type: Row`. Declaring `?Row` failed with `Nullable record spelling requires a bare class type`. Resident and fresh project tests reproduced both standalone diagnostics. These observations distinguish the selected source shape from other object and nullable conditions that execute. [Inline conditional contract](../../conditional_expression_matrix.md).

A constructor successfully accepted `const vector<int> &$items` and assigned it to a typed collection field. Updating the caller's vector afterward left the field value at 42. A variant that wrote through the constructor parameter instead failed preparation with `Cannot write through read-only reference: items`. [Constructor collection borrows](../../native_reference_safety.md#constructor-collection-borrows).

## Required child fields and constructor exit paths

A branch-local PHS project constructed a `Model` with `public private(set) Detail $detail`. Its constructor threw on invalid input and otherwise assigned a shared `Detail` with value 42. A failed replacement left the old model intact. Editing that same path to use a bare `return;` failed preparation with `Required property is not initialized: detail`. Restoring the throw recovered native output 42. Fresh and resident builds agreed.

Standalone controls showed that assigning the field in both branches was accepted. Assigning only in a loop failed with `Required property must be initialized outside a loop`, and reading through the required field before assigning it also failed. An ordinary integer field with implicit default storage remained readable as zero after an early return in a separate control. A backed enum owner-written field without a default did require explicit initialization. These are distinct admission cases.

PHP 8.5.7 allowed the early normal return for a declared object property and reported the uninitialized property when the caller later read it. Swift definite initialization is reference-based. [PHS required object rules](../../type_use_modifiers.md#required-and-optional-objects), [PHP properties](https://www.php.net/manual/en/language.oop5.properties.php), [Swift initialization](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Initialization.md).

## Empty nominal fields in struct and static storage

The [struct field probe](probes/deferred-struct-field.phs) passed through checkout-local `./scpp -`. A separately tested project variant printed `7427`, observing absence, then 42 after assigning a shared child, then absence after clearing to null. The branch accepted null comparison, a nullsafe field read and copying the empty field into a nullable local. It rejected `isset($slot->node)` with `This isset slice requires a carrier or owned callable`. Reading the empty field through required member access or passing it to a required object parameter failed at runtime with `ownership_empty_access`.

A separate `public static Node $node = null;` declaration was rejected as `Unsupported static property type: Node` in both tested modes. The no-initializer static form failed parsing in the standalone launcher. This distinction keeps the supported instance storage case separate from the documented static exception. PHP 8.5.7 reproduced the three results with an explicitly nullable property. Swift is reference-based. [PHS temporary field storage exceptions](../../type_use_modifiers.md#temporary-field-storage-exceptions), [PHP properties](https://www.php.net/manual/en/language.oop5.properties.php), [Swift optional chaining](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/OptionalChaining.md).

## Required nominal locals and later assignment

Checkout-local PHS rejected both `$node Node;` and `$node Readable;` with `Required class locals need an initializer in this slice`, even when the very next statement supplied a concrete object. A variant assigning a required local on one branch and throwing on the other failed at the same declaration in standalone and in resident and fresh project builds.

Using an initialized `?Node` local for the branch and then assigning to a typed `Node` extracted the value and printed 42 in the project control. If the branch leaves that staging local null and returns normally, the required extraction fails at runtime with `ownership_empty_access`. A separate standalone control used an early validation exit followed by immediate required initialization. It also printed 42. The constructor field guarantee in IC5 remains a different storage boundary.

PHP executed the assignment on its successful branch and caught the failure from its throwing branch. The Rust illustration is reference-based. [PHS required locals](../../type_use_modifiers.md#required-locals), [Rust initialization diagnostic](https://doc.rust-lang.org/error_codes/E0381.html).

## Lexical destructor access and allocation helpers

The [private inline resource](probes/private-inline-destruction.phs) printed `D42` through the checkout launcher and the project build. The resource was created in its own static method. Moving its declaration to the external entry failed preparation with `Inaccessible destructor: Resource`. Separately, a static method calling `new Resource()` for a shared class with a private or protected destructor failed with the same diagnostic. Factory scope does not grant special access to shared cleanup.

An attempted private-base hierarchy failed with an inaccessible base destructor. The protected-base shared construction path instead hit an unsupported record-declaration lowering diagnostic in both tested modes, so this check does not verify the specified protected-base cleanup path. The PHP counterpart used a private constructor and public destructor. Its internal operation printed `D42`, and external construction raised `Error`. Swift is reference-based. [PHS destruction access](../../destructors_v0_2.md#destruction-access), [PHP constructors and destructors](https://www.php.net/manual/en/language.oop5.decon.php), [Swift access control](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/AccessControl.md).

## Result status and payload initialization

The [status proof control](probes/result-status-proof.phs) ran through checkout-local `./scpp -`. An untouched successful status allowed reading a fresh payload of zero. Failure returned the fallback without reading the fresh slot. Three edited variants overwrote the status directly, assigned through a writable alias, or passed it to a writable parameter that replaced its value. Each failed at the payload read with `Check take success before using fresh output: value`.

When the payload was independently initialized to 7, a failed extraction preserved it and the subsequent read still returned 7 even after the status was overwritten. Direct forwarding of an unchanged `result<int>` returned its successful 42 in a separate control. The attempted postfix `?` propagation syntax was rejected. PHS N2 uses explicit extraction and error forwarding through a transformation. Python ran a try/except/else control retaining zero on success, and Rust is reference-based. [PHS take outputs](../../carrier_slice.md#php-take-outputs), [Rust try propagation](https://doc.rust-lang.org/reference/expressions/operator-expr.html#the-try-propagation-expression).

## Result-driven while and post-loop state

The [native while probe](probes/result-driven-while.phs) printed `1:F:-1;3:F:1;2:T:1;` through checkout-local `./scpp -`. The producer advanced once on the empty case, leaving the old payload unchanged and writing false status. Exhaustion after two successful payloads, including zero, required three producer calls and preserved the last value. Breaking at the second success used only two producer calls and retained true status and value 1. Continuing after zero returned to the producer test.

A fresh payload was usable in the loop body but rejected after the loop with `Check take success before using fresh output`. The tuple spelling `while (($value,$ok) = source())` made the final status available after a miss. Putting a negated extraction in a while header, or a direct extraction in a for header, failed the allowed-context check. CPython 3.12.3 ran the corresponding explicit loop and produced the same three states. Rust is reference-based. [PHS take outputs](../../carrier_slice.md#php-take-outputs), [Rust loop expressions](https://doc.rust-lang.org/reference/expressions/loop-expr.html).

## Shared-word wait and notification

Node v22.23.1 ran the tests on shared integer views. A failed compare-exchange returned the prior value and left it unchanged. A successful compare-exchange returned the same prior value and stored the replacement. Uint8 atomic add returned 255 before wrapping the slot to zero. A floating-point view, an invalid index, and a byte view passed to `Atomics.wait` each raised the expected type or bounds error.

The synchronous wait probes used zero timeout. A mismatch immediately returned `not-equal`; a matching value immediately returned `timed-out`. Both outcomes were also immediate in `waitAsync`. Two enqueued waits returned promises. Limiting each notification to one woke them in the tested registration order, and a later notification reported no waiting entry. A timed asynchronous wait also resolved to `timed-out`. In a separate control, notification returned `ok` to a waiter without a store, and the shared value was still zero. These cases do not establish an observed cross-agent ordering or browser blocking policy. [ECMAScript Atomics](https://262.ecma-international.org/16.0/#sec-atomics-object), [ECMAScript memory model](https://262.ecma-international.org/16.0/#sec-memory-model).

Checkout-local PHS rejected the tested `atomic_wait` spelling as unknown. The existing parallel execution cases verify disjoint-grant processing and the overlapping-counter boundary separately.

## Trait origin and conflict after an edit

The [trait origin probe](probes/trait-origin-diamond.phs) passed through checkout-local `./scpp -`. In a four-source project, Left and Right both used Shared and the consumer used both. The project printed 42. Replacing Right's nested use with a separate method of identical text caused a conflict. Reversing the consumer's use order still failed. Restoring the shared origin recovered 42, then editing the common method changed the native result to 7. The resident and fresh project results agreed at each edit. PHP 8.5.7 accepted the common-origin form and rejected the distinct declaration. Rust's supertrait sketch is reference-based and supplies a shared interface contract with method implementation supplied separately.

Standalone PHS rejected two direct uses of one trait and a reachable trait-use cycle. A source containing the same unused cycle printed 42 without resolving those uses. A separate abstract protected trait hook dispatched to the consumer's implementation, and variants with a missing or private implementation produced requirement diagnostics. A contributed destructor on an inline data record ran once, yielding `42D`. [PHS trait composition](../../inheritance_v0_2.md#trait-composition), [PHP traits](https://www.php.net/manual/en/language.oop5.traits.php), [Rust supertraits](https://doc.rust-lang.org/reference/items/traits.html#supertraits).

## Trait static storage and lexical namespace

The [counter probe](probes/trait-static-storage.phs) printed `112212` through checkout-local `./scpp -`. The two independent consumers started at zero. The subclass bump updated the first consumer's existing slot, leaving counts 2, 1 and 2. PHP 8.5.7 produced the same trace. Adding a direct trait use to the subclass gave PHP a separate counter and trace `111111`. The PHS variant failed with `Inherited property redeclaration: count`. [PHP trait static members](https://www.php.net/manual/en/language.oop5.traits.php), [Swift type properties](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Properties.md).

A project with a trait in namespace Library and a consumer in App supplied a separate `code()` function in each namespace. The contributed method's unqualified call used the Library declaration. Editing App's function left the result at 42. Editing Library's function changed it to 43. Resident and fresh builds agreed on all three versions. [PHS trait lexical provenance](../../inheritance_v0_2.md#trait-composition).

### Lifecycle precedence across trait contributions

The PHS branch-local launcher ran independent constructor and destructor variants. Each consumed a trait in a class and placed a marker in the class’s usage scope.

| Edit | Constructor output | Destructor output |
|---|---|---|
| One contributed lifecycle method | `TV` | `VT` |
| One contribution and an owner-authored lifecycle method | `CV` | `VD` |
| Two paths to the same originating contribution | `TV` | `VT` |
| Two distinct contributions and an owner-authored lifecycle method | Preparation diagnosed conflicting trait methods and named both traits. | Preparation diagnosed the corresponding destructor conflict. |

The markers distinguish the trait body `T`, owner constructor `C`, owner destructor `D` and use site `V`. PHP 8.5.7 accepted the control with two distinct traits and both lifecycle methods supplied by the consuming class. It printed `CVD`. [PHS trait lifecycle contract](../../inheritance_v0_2.md#trait-lifecycle-methods), [PHP trait precedence](https://www.php.net/manual/en/language.oop5.traits.php).

### Imported aliases in a contributed trait body

A three-source PHS project declared `Values\code`, imported it as `selected` in the trait source and used a different alias for the same provider in the consumer. The contributed method called `selected()` and printed 42. Renaming only the trait import alias left its body stale. Retained and fresh preparation both reported `Unknown function: selected` at the call in the trait source. The error preserved the retained generated artifacts. Restoring the trait alias recovered byte-identical resident and fresh C++ and the linked program again printed 42. [Trait lexical provenance](../../inheritance_v0_2.md#trait-composition), [Compiler verification by stage](workflows.md#compiler-verification-by-workflow-stage).


## Interface-specific names and defaults

The branch-local project used one class implementing two interface methods with matching integer input and result types. First declared `get(int $left = 7)`, Second declared `get(int $right = 42)`, and the implementation declared `get(int $n = 3)`. The unchanged shared object produced `7:42:3` through the First, Second and concrete views. Changing only First's default yielded `8:42:3`. Replacing the default with an explicit named argument used First's label. Renaming that label caused a caller diagnostic. Repairing the label recovered `5:42:3`. Resident and fresh builds agreed through each edit.

A standalone `Combined extends First, Second` check failed to call `get()` through the Combined view with `Ambiguous inherited interface method: get`. Adding an explicit Combined declaration with default 21 made the call return 21. PHP 8.5.7 invoked the same implementation through two interface-typed parameters and the concrete value. All returned 3, and a call using the First label `left` failed at runtime. The Swift extension illustration is reference-based. [PHS interface call contract](../../inheritance_v0_2.md#interface-handles-and-calls), [PHP interfaces](https://www.php.net/manual/en/language.oop5.interfaces.php), [Swift protocols](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Protocols.md).


## Forward type references

TR1 ran on branch-local `./scpp -`. The source declared the consumer before `class Model { public int $id = 42; }` and printed 42 through `read_model(new Model())`. A separate source declared an unused function with a `Missing` parameter and attempted to print 1 at top level. Preparation exited 1 with `Unknown or unsupported parameter type: Missing` at line 1, column 21. The top-level print did not run.

PHP 8.5 ran both matching sources. It printed 42 for the later declaration and 1 for the unused missing-type signature. Rust remains reference-based. [TR1 comparison](report.md#forward-type-references), [Python evaluation comparison](python-reference-index.md#python-annotation-evaluation-modes).


## Counter update across a line break

LX11 used two integer counters starting at 1 and 7. PHS and PHP 8.5 both printed `2,7` with a newline between `$a` and `++;`. Node 22 does not allow that break before a postfix update. In the complete two-counter source, `a` followed by a newline and `++b;` ran as separate statements and printed `1,8`. Splitting before `+= 1;` instead printed `2,7`. The Rust compound assignment comparison is reference-based. [Statement-boundary comparisons](report.md#statement-boundaries), [ECMAScript update grammar](https://262.ecma-international.org/16.0/#sec-update-expressions), [Rust compound assignment](https://doc.rust-lang.org/reference/expressions/operator-expr.html#compound-assignment-expressions).


## Authored base destructor lowering

A focused project compared `class Child extends Base` with an authored destructor on neither class, the child only, the base only, and both classes. The first two forms emitted successfully. The latter two stopped at the child record with `Unsupported scalar lowering: scpp\compiler\ast_record_declaration`. Two unrelated classes with authored destructors also emitted successfully. The controls verify emission.

Splitting the base, child and caller into three source files preserved the diagnostic with the default and explicit IR C++ project modes. Resident and fresh compilation agreed on the diagnostic in the split-source case. The standalone launcher also failed on the derived record. Thus none of these authored-base probes reached native cleanup, even though the inheritance contract specifies automatic cleanup of the base subobject. [PHS inheritance contract](../../inheritance_v0_2.md#construction-copying-and-cleanup), [PHP lifecycle comparison](script-reference-index.md#php-object-cleanup).


For Y6, PHP 8.5 ran a child destructor calling `parent::__destruct()` at the end of its body. The caller released its last owner on function return and then printed the completion marker. The trace was `child,base,done`. Swift's automatic superclass call is reference-based. [Y6 comparison](report.md#automatic-destruction), [Swift deinitialization](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Deinitialization.md).


## Compound power failure

A branch-local PHS function initialized a local to 2, attempted `$value **= $exp;` inside `try`, and printed distinct markers from a source `catch (Exception $error)` and the continuation. Input −1 exited 1 with `power_negative_exponent`. Input 63 exited 1 with `power_overflow`. Neither marker printed. The contract specifies no writeback on failure. These first executions established propagation to the entry boundary. A follow-up added a finally that printed the destination before the failure escaped and verified its unchanged value. [IP1–IP2](report.md#checked-integer-power).

Python 3.12.3 caught both explicitly checked failures and printed the prior destination value of 2 in each handler. Rust is reference-based.

The follow-up used the same initial value and function shape for six independent branch-local runs.

| Operation | Status | Source trace | Entry diagnostic |
|---|---:|---|---|
| `**=` with −1 | 1 | `finally=2` | `power_negative_exponent` |
| `**=` with 63 | 1 | `finally=2` | `power_overflow` |
| `**=` with 3 | 0 | `finally=8,after` | None |
| `/=` with 0 | 1 | `finally=2` | `division_by_zero` |
| `%=` with 0 | 1 | `finally=2` | `modulo_by_zero` |
| Authored `throw new Exception("bad")` | 0 | `catch,finally=2,after` | None |

The three arithmetic diagnostics are observable at the entry boundary after finally. The authored exception reached the catch and the continuation. [PHS exception and finally contract](../../exceptions_v0_2.md), [Compound division comparison](report.md#compound-update-effects).

## Runtime byte narrowing and writeback

A branch-local function initialized a `uint8` destination to 7, assigned the checked expression `(uint8)$input` from an `int` parameter, printed the destination in finally and printed a continuation marker after the handler. Input 0 printed `finally=0,after` and 255 printed `finally=255,after`. Inputs −1 and 256 printed only `finally=7` and exited 1 with `integer_cast_out_of_range`. Neither failure entered the source `catch (Exception $error)` arm.

The direct constant initializer `$value uint8 = 256;` failed preparation with `Conversion is outside uint8 range`. The control `$value uint8 = 255; $value++;` printed 0. [Integer operators and conversion contract](../../integer_slice.md), [Checked conversion comparisons](report.md#checked-conversions-and-typed-failure).


## Effects across suspension

S4 ran a PHS async function returning 42 from a try with an awaited sleep in finally. The finalizer traced both sides of suspension and the caller printed the result. The trace was `cleanup,resume,42`. An earlier false left operand skipped an awaited sibling entirely. Node 22 reproduced the cleanup and return trace with an awaited fulfilled promise. The Rust sketch stages the return value explicitly and awaits cleanup before returning. It covers the ordinary return path. [PHS async finally contract](../../async_await.md), [ECMAScript try statement](https://262.ecma-international.org/16.0/#sec-try-statement), [Rust await expression](https://doc.rust-lang.org/reference/expressions/await-expr.html).

A second branch-local PHS probe evaluated a marked vector index, updated its slot with an awaited right operand, then passed a named local by reference as the first argument of an ordinary call with another awaited sibling. The right producer printed before and after each sleep. The trace `key,right,resume,right,resume,call,44` verified one evaluation of the index, mutation of the intended vector slot from 40 to 42, then writeback to the named local from 42 to 44. [Async expression contract](../../async_await.md).


## Rethrow after suspension

The [retained PHS probe](probes/suspended-rethrow.phs) prints `original,replacement` when passed to the checkout launcher.

A branch-local PHS nested catch caught an exception carrying `original`, reassigned its catch variable to an exception carrying `replacement`, and awaited a sleep before rethrowing. The outer handler printed `caught,resume,original,42` with bare `throw;` and `caught,resume,replacement,42` with `throw $caught;`. Both exited 0. An attempted direct identity comparison of Exception values was rejected as unsupported binary operands, so the PHS run distinguishes the payloads. An attempted split that passed an Exception directly into the async child was rejected by the owned parameter admission check. The same-function nested catch isolated the supported case.

Python 3.12.3 used bare `raise` after awaiting and verified object identity with `is` in the outer handler. Swift is reference-based. [PHS asynchronous catch contract](../../async_await.md), [Python raise statement](https://docs.python.org/3/reference/simple_stmts.html#the-raise-statement), [Swift error handling](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/ErrorHandling.md).

## Pending control flow through suspended finally

Three branch-local executions used `await async_sleep_ms(1)` within a finally block.

| Pending exit | Observed trace |
|---|---|
| Return 7, then throw a replacement exception after cleanup resumes | `cleanup,replacement,42`. The caller caught the replacement and returned 42. |
| Continue a two-iteration for loop | `0,cleanup,1,cleanup,42`. Each finalizer completed before control advanced to the next iteration or exited the loop. |
| Break from a while loop | `cleanup,resume,42`. The caller continued after the loop once cleanup completed. |

All three programs exited 0. [Async finalizer contract](../../async_await.md), [Exception cleanup and transfer](../../exceptions_v0_2.md).


## Missing method compatibility routing

A PHP 8.5 class defined a typed `quote(int $units): int` method and handled its old name `rate` in `__call`. It forwarded the original named arguments with `$this->quote(...$arguments)`. Calling `rate(units: 6)` returned 42. Calling a misspelled `rat` reached the hook and threw the deliberately authored `BadMethodCallException`. Calling `rate(quantity: 6)` reached the hook and failed at the actual forwarding call with `Unknown named parameter $quantity`.

The PHS branch-local counterpart declared `rate(int $units): int` as a typed compatibility method and returned 42 for the valid call. Renaming only the caller's label to `quantity` failed preparation with `Unknown named argument: quantity on Rate::rate`. This comparison distinguishes a runtime compatibility hook from an explicitly declared compatibility member. [PHP method overloading](https://www.php.net/manual/en/language.oop5.overloading.php), [Magic dispatch ledger](script-reference-index.md#php-magic-member-dispatch).


## Throw expression contexts

A branch-local PHS test passed an expression to `consume(int $n)`, which added one. With a nullable input, both `consume($input ?? throw new Exception("absent"))` and `consume(match ($input) { 0 => 0, default => throw new Exception("absent") })` printed `1,absent` across the present-zero and absent inputs. The absent case reached a source catch. In contrast, a throw in the false arm of the conditional argument and a throw as an arrow-closure body both failed preparation with `Throw expression requires a ?? fallback or match default`.

PHP 8.5 ran all four expression positions. The three conditional forms passed zero through and threw on absence. The arrow body threw when called. Thus the call-argument position is independently usable in PHS when the throw belongs to a supported nested expression. [PHS throw contract](../../exceptions_v0_2.md), [PHS match contract](../../match_v0_2.md), [PHP throw expression RFC](https://wiki.php.net/rfc/throw_expression), [Historical gap disposition](php-gap-reconciliation.md).


## Selective exception recovery

The branch-local PHS probe used three declared subclasses of `Exception`. The two inner catch arms for `ParseFailure` and `ValidationFailure` forwarded their bindings to the same helper. `StorageFailure` passed through and reached the outer typed catch. The trace was `recover,recover,outer:storage`. Trying a single catch with the two type names joined by a pipe failed with `Expected variable name`. The zero-argument descendant construction was used on both executable paths.

PHP 8.5 ran the same three cases with one multi-catch and produced the identical trace. The Rust example matches two variants and explicitly propagates the unrelated error value. It is reference-based. [PHS exception contract](../../exceptions_v0_2.md), [Rust or-patterns](https://doc.rust-lang.org/reference/patterns.html#or-patterns).

## Floating literal admission and range

The branch-local launcher ran each token in its own echo expression. These are source literal observations, independent of parsing numbers from input strings.

| PHS literal | Outcome |
|---|---|
| `1.5`, `15e-1`, `1.5E+1` | Printed 1.5, 1.5 and 15 respectively. |
| `.5`, `1.`, `+1e0` | Printed 0.5, 1 and 1 respectively. |
| `0x1.8p0`, `0x1p1`, `1_000.5` | Rejected as unsupported numeric literals. |
| `1e` | Rejected with `Expected exponent digits`. |
| `1.7976931348623157e308`, `1.7976931348623159e308`, `1e9999` | The first printed a finite value. The latter two were rejected as outside the finite float64 range. |
| `5e-324`, `1e-9999`, `-0.0` | Printed `5e-324`, `0` and `-0` respectively. |

PHP 8.5, Node 22 and Python 3.12.3 accepted the tested separator and admitted infinity for `1e9999`. All three also retained the tested subnormal, rounded `1e-9999` to zero, and preserved negative zero. [PHS scalar contract](../../compiler_scalars_v0_2.md), [Swift lexical comparison](systems-reference-index.md#swift-lexical-forms).


For NF1, a preceding top-level `echo "started,";` was added before the declaration `$value float64 = 1e9999;`. The branch-local launcher exited 1 with a source diagnostic on the literal and empty stdout. Rust's lint behavior is reference-based. [Rust deny-by-default literal lint](https://doc.rust-lang.org/rustc/lints/listing/deny-by-default.html#overflowing-literals).


## Instance method on a class with an authored destructor

Follow-up to the cleanup control in the Rust edition comparison. In standalone PHS, an ordinary instance method returning bool worked directly in a guard, in a typed local and in an inferred local. Adding an empty authored destructor to that class made the tested method call fail at `ast_call_expression` even with the typed local. An integer result failed the same way. Adding a trace in the destructor body did not change the result.

The default project entry point independently exercised three declaration shapes. A plain method with construction and invocation emitted. A destructor-only class also emitted. Combining an ordinary method with the authored destructor failed at `ast_record_declaration` with construction alone and at `ast_call_expression` when the caller used the method. These are emission observations for the tested member combination. The earlier destructor-only guard control used a free function and ran. [PHS destructor contract](../../destructors_v0_2.md), [Guard lifetime comparison](systems-reference-index.md#rust-edition-sensitive-cleanup-and-captures).


For Y7, a PHS function created the last owning `Guard` local and returned `$guard->read()`. The standalone launcher rejected the combined record during lowering. PHP 8.5 ran the same owner scope and returned 42 after the destructor printed `drop,`. The Swift counterpart uses a method and a `deinit` on a class and is reference-based. [Y7 comparison](report.md#automatic-destruction).


## Required keyed binding

The [retained PHS probe](probes/required-keyed-binding.phs) prints `42,0` when passed to the checkout launcher.

B8 ran a PHS `hash<int,string>` containing `limit => 0` and `rate => 42` with a binding that named the keys in reverse order. It printed `42,0`. In a follow-up, the source contained only rate and the two destination locals already held 7 and 9. The binding wrote 42 to rate, then failed on the missing limit. A finally observed `42,9` before the launcher exited 1 with `hash_missing_key`. The check establishes ordered writes rather than all-or-nothing publication.

PHP 8.5 ran the same keyed spelling with both keys and preserved zero. Its missing-key case warned and supplied null. Rust map lookup is reference-based. [PHS flat destructuring](../../array_semantics.md#php-flat-destructuring-assignment), [PHP keyed destructuring](https://www.php.net/manual/en/function.list.php), [Rust map lookup](https://doc.rust-lang.org/std/collections/struct.HashMap.html#method.get).

The follow-up guarded both required integer keys before assigning through two reference parameters. For a read-only typed hash without limit, the helper returned false and left the caller's destinations at 7 and 9. With both keys present it returned true and assigned 42 and 0. The combined trace was `7,9;42,0`. The guard verifies the two presence conditions for this concrete integer hash. Other destination conversions can still require independent validation.

The three-key variant used a read-only input hash and three writable integer reference parameters. A missing middle key threw before any write, even though the third key was present. A present zero passed the guard, and the complete read updated all destinations. The trace was `1:2:3,42:0:99`. The unguarded comparison instead begins publishing immediately. [Three-key failure evidence](phs-reference-index.md#flat-destructuring-failure-and-published-writes).


## Strong object keys

The [retained PHS probe](probes/interface-view-hash-key.phs) prints `1:42` when passed to the checkout launcher.

The branch-local PHS identity control used `hash<int,shared<Point>>` with two allocations that initially had the same fields. Writing through an alias of the first allocation replaced that entry. Writing the second allocation created a second entry. Mutating a field of the first object did not affect lookup. The result `2:2:3` recorded the entry count and the two distinct values.

The lifetime control returned only a weak observer from a function. After clearing its original owner local, the function could still lock the observer and read 42 through the key held by the local hash. The caller found the observer expired after scope exit. The trace was `42,expired`. A separate standalone attempt to clear the original hash after copying it stopped at unsupported call-expression lowering. Replacing the whole hash with an empty literal instead hit unsupported collection-expression lowering. These failures limit the standalone copy-and-removal evidence. [Shared-owner key contract](../../array_semantics.md#shared-owner-hash-keys), [Project fixture source](../../../compiler/tests/shared_hash_keys_native.py).


In the copied-table follow-up, point removal worked through `$table->remove($p)` even though the whole-table `clear()` call failed lowering in standalone and project mode. Deleting the first key from the original left both entries in the copy. Clearing all other strong owners let a weak observer lock the object through the copy's key. After removing that key from the copy and clearing the temporary locked owners, the observer expired. Both the standalone launcher and the linked project executable printed `2:2:3,2:2,expired` and exited 0. A separate standalone control admitted an empty `shared<Point>` key and read back 4. A PHS spelling using indexed `unset` was rejected at parsing.


For HK4, Node 22 reproduced alias replacement, identity across field mutation and independent entry removal after `new Map(table)`. The original retained one entry and the copy retained two, with values 2 and 3. This Node run checked key identity and value retention across copy, while the PHS weak observer supplied separate evidence for lifetime. Rust is reference-based. [ECMAScript Map objects](https://262.ecma-international.org/16.0/#sec-map-objects), [Rust Rc identity](https://doc.rust-lang.org/std/rc/struct.Rc.html#method.ptr_eq), [HK4 comparison](report.md).


A base-view probe created one `Leaf` and converted it into two written `Base` locals. Writes through those locals to `hash<int,Base>` selected one key and printed `1:42`. Using the unconverted Leaf directly as a key for either read or write failed with `Hash key requires Base`. Passing a present `?Base` as a key for that exact Base-key table also failed.

An interface probe gave one object both Left and Right views, converted the Right view back to Left using `object_cast($right,Left::class)`, and wrote via the original and converted Left keys to `hash<int,Left>`. It also printed `1:42`. The branch-local runs establish the observed key equivalence. They do not measure native view pointer addresses. [Shared-owner key type and identity rules](../../../compiler/docs/hash_keys.md).


## Protected descendant update

In PHS, an owner declared `public private(set) int $x = 41` and a typed protected method that assigned the field. The derived method called it on its own receiver. The public read returned 42. A caller outside the hierarchy could not invoke the protected method and a separate writable-reference attempt on the field failed preparation. The direct `public protected(set)` spelling failed during parsing.

PHP 8.5 ran a derived assignment to a field declared `public protected(set)` and the public read returned 42. Swift provides a file-scoped setter that can support a subclass in that file. Its access boundary also includes same-file peers, so it only illustrates the read and setter separation. [PHP setter matrix](script-reference-index.md#php-asymmetric-setter-visibility-and-inheritance), [PHS inherited access](../../inheritance_v0_2.md), [Swift access levels](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/AccessControl.md).


## Shared state in returned callbacks

The [retained PHS probe](probes/shared-callback-state.phs) printed `7,8,8,7` through the branch-local launcher. The first pair's reader observed the update through the step callback. A second factory call's reader still returned 7. Both callbacks capture a shared owner by value and can outlive the factory call.

A keyed record literal with inline lambdas failed at `ast_lambda_expression`. Extracting the lambdas into typed locals but keeping the record literal failed at `ast_name_expression`. Assigning the closures to the typed fields of a local record and returning that record ran successfully. Python 3.12.3 used a closure rebinding `nonlocal` state and an observer of that binding to produce the same trace. Swift is reference-based. [Swift closure captures](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Closures.md), [Python lexical scope evidence](python-reference-index.md#python-lexical-binding-and-comprehension-scope).


The retained probe and an alternative calling `($first->read)()` and `($first->advance)()` directly both printed `7,8,8,7` in standalone and in a compiled and linked project. The parenthesized form makes the field's callable value the callee. The unparenthesized `$first->read()` instead selected method-call syntax and failed in both entry modes with `Unknown method Callbacks::read`. These controls use the typed callable fields of the returned record.


## Optional receiver writes

OP7 called a typed void setter through `?->` with a marked argument. The first receiver was null and the second referenced a model initialized to 7. Both PHS and PHP 8.5 printed `1,0`: the argument ran once and the model retained the zero it supplied. The explicit-guard control also printed `1,0`. The two compilers each rejected direct assignment to `$model?->value`. Swift optional chaining assignment is reference-based. [PHS conditional expression matrix](../../conditional_expression_matrix.md), [PHP nullsafe operator RFC](https://wiki.php.net/rfc/nullsafe_operator), [Swift optional chaining](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/OptionalChaining.md).

The follow-up rejected compound updates, coalescing assignment, append, prefix and postfix changes, and writable references through nullsafe targets. A void setter at the end of two guards ran only when both receivers were present. Using the same void call as an assigned value failed preparation. With a present root and an empty child, `$root?->leaf->value ?? -1` failed at the ordinary hop with `ownership_empty_access`.


## Matching result payloads

SR6 matched the value of a marked function returning `result<int>`. Its four modes returned 0, returned 41, returned an Exception as a stored result error, and threw a different Exception. The default arm appeared first. The branch-local run printed `zero,value,fallback,thrown:4`, preserving the two payload cases and calling the producer once per selection. The thrown exception reached the surrounding source catch while the stored error selected the fallback. Python 3.12.3 used a tagged tuple and raised the fourth error to reproduce the trace.

A separate PHS nullable string match selected the empty-string label for a present empty value and default for null. A null literal label on the tested `?int` match was rejected with `Match label type must equal subject type`. [PHS match carrier rules](../../match_v0_2.md), [Rust match expressions](https://doc.rust-lang.org/reference/expressions/match-expr.html).


## Exact byte-string match labels

ML1 used the same typed string classifier in branch-local PHS and PHP 8.5. Both printed `1,42,0` for `"a"`, `"a\0b"` and `"a\0"`. The comparison checks the full bytes and length of the label. The Rust slice pattern is reference-based. [PHS match labels](../../match_v0_2.md), [PHP match reference](https://www.php.net/manual/en/control-structures.match.php), [Rust slice patterns](https://doc.rust-lang.org/reference/patterns.html#slice-patterns).


## Typed call after a null guard

K6 used three inputs. The lookup returned null for −1, zero for 0 and seven for 7. The typed predicate accepted only zero. The lookup and predicate each logged when called. The branch-local launcher printed `load,0;load,guard,42;load,guard,0` for the staged form.

```php
function select(int $mode): int {
    $candidate ?int = load($mode);
    if ($candidate === null) { return 0; }
    $value int = $candidate;
    if (accept($value)) { return 42; }
    return 0;
}
```

Replacing the guard and extraction with `if ($candidate !== null && accept($candidate))` failed at the argument with `Unsupported scalar lowering: scpp\compiler\ast_name_expression`. Nesting the predicate under `if ($candidate !== null)` failed at the same argument. The diagnostic concerns lowering of the supported source spelling. An explicit local is the tested way to carry the proven value across this typed call.

CPython 3.12.3 ran the assignment-expression form. It produced 0, 42 and 0, evaluated each lookup once and skipped the predicate for null. Static Python checker behavior was not tested. [Rust edition evidence](systems-reference-index.md#rust-2024-syntax-and-inference-changes), [Scored comparison](report.md#selection-and-loop-exits).


## Leading byte-order mark on an otherwise valid source

LX12 held the PHS program bytes `echo 42;` and its final newline constant. Only the leading UTF-8 mark changed. Without the mark, both launcher modes printed 42 and the project emitted C++. With the mark, `./scpp -`, `./scpp main.phs` and the selected project all exited 1 with `Unsupported token` at line 1, column 1. The project used an explicit one-source manifest and the branch-local Clang layout facts.

CPython 3.12.3 printed 42 from the named source file in both revisions. Rust's preprocessing rule is reference-based. [Source framing ledger](systems-reference-index.md#rust-source-framing-and-comments).


## Asynchronous pull with an explicit cursor owner

SG5 used a class with a private setter for the integer position and an owner method to advance it. The direct async free function awaited a suspension point before returning the next typed item or null after two items. The consumer used this loop.

```php
while (true) {
    $row ?int = await next_row($state);
    if ($row === null) { break; }
    $value int = $row;
    echo $value, ",";
    if ($first_only) { break; }
}
```

Early stop printed `step,0,position=1`. Normal exhaustion printed `step,0,step,1,step,position=2`. Node.js 22.23.1 performed the matching request counts with an async generator and `for await`. Swift 6.2.3 ran a two-item `AsyncSequence` whose iterator awaited `Task.yield()` before producing each result. In Swift 5 and 6 modes, early break requested zero once. Full traversal requested zero and one, then made one end check. A variant throwing at the second request reached the caller’s typed catch without an item or a third request. The comparison covers serialized requests and early stop by the consumer. It does not infer a shared request queue or automatic cancellation for the PHS owner.

The combined PHS `async function rows(): Iterator<int>` containing await and yield failed with `Unpublished async result: cursor:func:rows`. A separate attempt to traverse a generated synchronous cursor inside an async function while awaiting between items failed with `Nested cursor traversal is deferred`. [Async iterator ledger](script-reference-index.md#ecmascript-async-iterator-requests-and-cleanup), [PHS async contract](../../async_await.md).


## Visiting nullable vector elements

IX3 used a regex-enabled, isolated build of branch revision `57df4bbd8`. A focused project matched `^(a)?(b*)(c)$` against `c` and requested nullable numbered captures. Its indexed loop printed `[c],<missing>,[],[c],` for the full match and the three captures. The Python control produced the same three capture values using a regular expression and ordinary iteration. No Python checker was run.

Replacing the indexed loop with foreach failed at `ast_foreach_statement`. An independent project reproduced that diagnostic with an empty `vector<?string>` and an empty loop body, in both a function and the program entry. There was no regex call in that reduction. A `vector<string>` foreach control emitted, linked and printed both strings. A separate attempt to construct `vector<?string>` directly from `[null, ""]` reached an earlier `ast_collection_expression` failure. The working scored example starts from an already populated vector and leaves its length fixed. [Scored comparison](report.md#indexed-model-access), [PHS traversal contract](../../collection_traversal.md).


## Constructing a sequence of optional text

CV4 exercised one source edit from `vector<string>` to `vector<?string>`. In the isolated regex-enabled build of revision `57df4bbd8`, the plain string vector emitted and read back. Changing only the declared element type failed at `ast_collection_expression`, even before adding a null entry. With an empty nullable vector as the starting point, direct append of null failed at `ast_keyword_expression`. Appending from typed nullable locals instead reported `Unsupported vector element: nullable<string>`. Copying an empty vector of the nullable type emitted and ran.

The branch-local launcher accepted a nominal class containing a private-set nullable string and a typed constructor that assigned it. Constructing a vector of three such handles and traversing it printed `missing,[],[x],`. The equivalent attempted `data struct` declaration with a nullable field reached `ast_record_declaration` during lowering. The class example adds object identity and does not establish value-copy semantics for the representation. [Scored comparison](report.md), [Nullable traversal case](#visiting-nullable-vector-elements).


## Typed callback substitution for a class hierarchy

MB4 paired `adapt(Base $item): Child` with a desired callable view of `function<Base(Child)>`. Both branch-local stdin and a one-source project rejected direct binding with a signature mismatch. Binding the exact `function<Child(Base)>` type, or referencing a separate exact-signature forwarding declaration, advanced to `ast_callable_reference` lowering failures. A forwarding lambda advanced to an `ast_lambda_expression` failure. An ordinary call to the forwarding declaration emitted, linked and printed 7 in both entry modes. A scalar exact-binding control printed 42 in stdin mode.

Mypy 1.19.1 in strict mode accepted the combined substitution `callback: Callable[[Child], Base] = adapt`. Swift 6.2.3 in Swift 6 mode accepted direct assignment `let callback: (Child) -> Base = adapt`. Both executables called `adapt` once with a child holding 7 and returned a child holding 7 through the base-typed result. A fresh branch-local stdin control rejected direct binding with `Callback target signature mismatch` at the callable target.

A callable-returning factory and a stored callable field each reached a call-expression failure when the test attempted to invoke them with the child argument. The focused result covers this class-argument and class-result shape. The existing MB3 control verifies a stored callable returning a shared record without parameters. [Python variance evidence](python-reference-index.md#python-variance-inference-and-generic-substitutability), [Scored comparison](report.md#callbacks-with-a-retained-receiver).


## Passing a returned reference through a named alias

O6 started with an integer slot of 7. A reference-returning selector printed `select,`. The writable consumer printed `increment,` and incremented the slot once. The direct nested call failed in both the branch-local launcher and an independent one-source project with `Reference argument requires stable variable storage: a named local or parameter`.

Binding the selector's result with `$alias =& select_slot($value);` and passing `$alias` emitted, linked and printed `select,increment,8` in both modes. PHP 8.5.7 produced the same trace with the direct nested call. Rust remains reference-based. [PHP reference ledger](script-reference-index.md#php-reference-binding-and-detachment), [PHS reference safety](../../native_reference_safety.md).


## Handing off a suspended generated cursor

SG6 used a producer with two items and an effect before each yield. The first traversal broke after 7. A second traversal of the same PHS local produced 42 and printed the resume marker only once, for a combined trace of `start,7,resume,42`. The branch-local launcher and an independent one-source project both ran that control.

Trying to route the suspended local through `handoff(Iterator<int> $cursor): Iterator<int>` failed on the parameter in both modes. A separate factory-shaped control that only returned `items()` from an `Iterator<int>` declaration failed with `Void function cannot return a value`. The active generator contract treats that result spelling as a producer declaration. PHP 8.5.7 passed the suspended generator through the typed function, preserved object identity, and produced the same trace after advancing it. The Rust sketch is reference-based. [Cursor admission ledger](phs-reference-index.md#generated-cursor-admission-and-deferred-clauses).


## Filling a nullable hash entry

OP8 seeded the same key with missing, null, empty string and nonempty string across four calls. The PHS code evaluated the key, checked membership, read only an existing entry and performed a typed store only for null or absence. The branch-local launcher and an independent one-source project both printed `[key,fallback,made];[key,fallback,made];[key,];[key,value]`. PHP 8.5.7 printed the same trace with direct indexed conditional assignment. Rust is reference-based. The tested fallback does not mutate or inspect the hash.

Using the direct conditional write on a writable hash parameter was rejected in both entry modes with `Indexed coalescing assignment requires a local or writable instance field`. An independent local nullable hash stopped with `Unsupported scalar lowering: scpp\compiler\ast_index_compound`. That is distinct from the existing nonnullable integer hash control. [Target dispositions](phs-reference-index.md#conditional-assignment-target-dispositions), [Scored comparison](report.md#lazy-presence-checks).


## Rethrowing from nested cleanup

EX6 threw a core exception with message `original`, reassigned the catch binding to one with message `replacement`, and used a bare throw in a nested finally after a cleanup marker. Both the branch-local launcher and an independent one-source project linked and printed `body,cleanup,original`. The PHS trace observes the message and order. The earlier sibling-finally negative control rejected bare throw outside the lexical catch body.

CPython 3.12.3 produced the same trace and additionally verified that the outer handler received the original Python object by identity. The Swift sketch uses explicit preservation of the caught value. [Exception disposition ledger](phs-reference-index.md#exception-handler-and-rethrow-dispositions), [PHS exception contract](../../exceptions_v0_2.md#handler-and-lifetime).


## Invoking ordered transaction completion actions

MB5 reduced the OpenM3 completion registry to two actions that each remember a label and receive a boolean outcome. The typed interface and vector form printed `a=abort,b=abort,a=commit,b=commit,` in branch-local stdin and a linked one-source project. PHP 8.5.7 produced the same trace with an array of typed closures. A PHS variant made the first interface action throw on the abort outcome. It printed `first,observer` and skipped the second action, confirming failure propagation in the standalone reduction.

With either a vector of `function<void(bool)>` or a single field of that type, invoking the stored callable failed at `ast_call_expression` in both entry modes. The corpus already verifies a zero-argument object-result field in MB3. This case tests boolean input and void completion. The nominal interface alternative was exercised only in reductions, while the production OpenM3 integration remains source-traced. [Workflow and callback controls](workflows.md#checking-nested-failure-and-finish-order).


## Rollback after an observed completion error

X3 modeled the OpenM3 error path using marker functions and two completion outcomes. The nested catch observed a secondary exception from finish. Its finally ran the rollback marker, after which the outer handler bare-rethrew its original write exception. The two traces were `remove,finish,rollback,write` and `remove,finish,observer,rollback,write` in both branch-local stdin and a linked one-source project.

CPython 3.12.3 produced both traces and verified the original write error by identity. This probe assumes the observer and rollback do not themselves throw. It exercises control flow without issuing SQL or modifying production source. [OpenM3 transaction workflow](workflows.md#checking-nested-failure-and-finish-order), [Python raising and rethrowing](https://docs.python.org/3.14/reference/simple_stmts.html#the-raise-statement).


## Preserving both write and rollback diagnostics

OpenM3's transaction owner throws a new core exception combining the write message and rollback diagnostic on rollback failure. The branch-local baseline reduction printed `rollback,write; rollback failed: connection` on that branch. X4 replaced the combined message with an authored descendant carrying separately named, private-set string fields. With an explicit typed extraction of the original message before constructing the replacement, the branch-local launcher and native project printed `rollback,write,rollback,write,connection` over successful and failed rollback controls. CPython ran the same two branches and also exposed the original exception as the explicit cause.

A version declaring fields of canonical type Exception failed at `ast_instance_field`. A separate version with concrete authored Exception descendant fields reached `ast_field_expression` when reading them back, including a version with typed local staging. The scored case therefore concerns separate diagnostic text. The database and production transaction source were outside those reductions. [OpenM3 rollback branch](/home/alexv/__AI/open_m3/open_m3_01/modules/orm/mariadb/transaction.phs:91), [PHS exception contract](../../exceptions_v0_2.md#construction-and-transport).

## Missing exit before nullable extraction

K7 stages a nullable result slot as a required integer before calling `consume(int $value)`. Both runs used branch-local `./scpp -`. The baseline prints `C0,M-1` and exits zero. It includes a consumer effect for the present zero and a missing-branch effect for null.

```php
function project(?int $slot): int {
    if ($slot === null) { echo 'M'; return -1; }
    $value int = $slot;
    return consume($value);
}
```

Deleting only `return -1;` compiled and started native execution. It printed `C0,M`, then exited 1 with `carrier_no_value` before the second consumer call. The typed local represents a checked extraction. In this form, it does not require the preparer to prove presence. PHP 8.5.7 with `declare(strict_types=1)` ran the analogous broken edit with the nullable slot passed directly to the typed consumer. Its caller caught `TypeError` on the second call. Swift 6.2.3 rejected the missing guard exit in both language modes. [Swift guard audit](systems-reference-index.md#swift-guard-and-conditional-binding).

The reduced OpenM3 renderer confirms the caller-visible distinction: both finalizers run on failed extraction, the authored catch is bypassed, and a deliberately thrown alias diagnostic reaches that catch. [Renderer policy edit](workflows.md#edit-to-recover-from-a-missing-required-alias).

A fresh two-file PHS project exercised another edit to the checked extraction. The entry verified that its nullable integer held 41, then called a separate function that printed `R` and cleared the slot through `?int &`. Leaving the required integer extraction after that call compiled and exited with status 1 after `R`, reporting `carrier_no_value`. Moving the extraction before the call saved the value and printed `R42`. Keeping the read after the call and using a fresh `?? -1` fallback printed `R-1`. Both successful alternatives exited zero. This corroborates the checked-value contract and identifies the timing of the read as part of the authored behavior. [Carrier contract](../../carrier_slice.md), [Python mutation comparison](python-reference-index.md#python-callable-and-narrowing-checker-rules).

## Publication after successful work

EX7 uses a success flag inside an outer cleanup region. PHS and CPython executed normal completion, recovered work failure, early return and publication failure. The ordered traces were `WSFT`, `WCFT`, `WF` and `WSFOT`. The letters mark work, success action, work catch, finalizer, outer catch and tail.

A follow-up PHS edit moved only the throwing `publish()` call from the success continuation into the work handler's protected body. The baseline trace `WSFOT` became `WSCFT`. Cleanup still ran, but the publication failure reached the work handler and never reached the outer handler. This is a reduced model of the separation between building and publishing application output. The Rust illustration uses a `Result` discriminator and scope-based destruction and is reference-based. [Python and PHS trace ledger](python-reference-index.md#python-try-success-and-recovery-boundaries), [Rust Result](https://doc.rust-lang.org/std/result/), [Rust drop scopes](https://doc.rust-lang.org/reference/destructors.html#drop-scopes).

## Temporary cursor gap and terminal completion

SG7 is a poll boundary for a producer that can temporarily have no item. It does not depend on scheduler or wakeup behavior. An authored PHS cursor published a backed `Step` enum with pending, item and done cases. Its `poll(int &$item): Step` method changed the caller's integer only on the item path. Branch-local PHS printed `pending,item=0,done,done,`. The probe also asserted that the pending call left a sentinel 9 untouched and both later completion calls left the most recent item unchanged. Node verified the same four states using a tagged object with a value field only on the item. The Rust `Poll<Option<i64>>` type sketch is reference-based.

The PHS consumer used a statement switch. A string-valued match with a throwing default reproduced the earlier `Expression type is not settled` lowering failure, also reproduced independently with a literal subject and one string arm. A nonthrowing string default passed that reduction. [PHS iterator completion ledger](systems-reference-index.md#rust-iterator-completion-and-fused-traversal), [Rust Poll](https://doc.rust-lang.org/std/task/enum.Poll.html).

## Recoverable tag-to-string dispatch

C6c uses incoming integer tags to keep the unknown-input case distinct from C6b's edit to a declared enum. Both the branch-local PHS switch and PHP 8.5.7 match returned `literal` and `call` for the two known tags. An unknown tag reached the caller's catch with `Unknown tag`. The counters in the execution trace `literal,call,Unknown tag,3,1` recorded one subject computation per call and one exception construction for all three calls.

The PHS switch used typed case returns and an authored throw after a miss. The direct string-valued match with a throwing default failed before native execution in the earlier controls. A Swift throwing function with a string-valued switch expression passed both language modes, including the same two labels, caught unknown tag and one subject evaluation per call. [PHS throwing-default matrix](phs-reference-index.md#throwing-match-defaults-by-result-type), [PHP match reference](https://www.php.net/manual/en/control-structures.match.php), [Swift statement reference source](https://github.com/swiftlang/swift-book/blob/main/TSPL.docc/ReferenceManual/Statements.md#throw-statement).

## Observing an optional void update

OP9 keeps the setter's declared `void` result. A typed PHS wrapper checks the nullable receiver and returns false before evaluating the argument when absent. On a present receiver it calls the setter, then returns true. The branch-local run asserted both flags, the skipped argument and the updated field. The final count and value printed `1,42`. Node ran the same explicit wrapper and also observed that the ordinary optional call returned undefined in both states for the tested void-style setter.

In PHS the direct nullsafe void call worked as a statement, but assigning its result failed with `Void call cannot be used as a value`. Changing the method result to Boolean gave an alternative typed `?bool` completion result and changed its signature. Swift 6.2.3 verified the direct `Void?` comparison in both language modes, including the absent argument effect and present field update. [Swift optional-chain mutation ledger](systems-reference-index.md#swift-optional-chain-mutation-and-completion).

## Effectful bounds and a single midpoint

E4 used a half-open range and marked each evaluation. The branch-local PHS helper named the lower bound and input in typed locals before testing `$low <= $input && $input < upper()`. The CPython helper used a chained comparison.

The successful case used zero at the inclusive lower edge. Both runtimes evaluated lower bound, midpoint and upper bound in order. With the midpoint below the lower bound, both skipped an upper bound deliberately configured to throw. When the midpoint itself threw, both retained the earlier lower-bound effect and skipped the upper bound. The PHS trace was `LMHT,LMF,LMbound`. The branch rejected direct chained comparison syntax. The Rust form is reference-based. [Python conditional evaluation ledger](python-reference-index.md#python-conditional-evaluation-and-operand-values), [Rust lazy Boolean operators](https://doc.rust-lang.org/reference/expressions/operator-expr.html#lazy-boolean-operators), [PHS evaluation contract](../../expression_evaluation.md).

## Stage context and early result propagation

SR7 reduced a two-stage publication pipeline to loading an integer, validating it and recording a publication effect. Branch-local PHS used two `take` guards and returned an authored diagnostic on a failed stage. PHP 8.5.7 used separate catches around the stages and also verified its explicit previous-exception link.

Both produced `Lload: missing\|LVvalidate: invalid\|LVP0\|`, where `L`, `V` and `P` are load, validate and publish effects. The first failure skipped both later stages, the second failure skipped publication, and success published zero. The caller's prior output value 9 survived both failures. The new PHS diagnostic preserved the stage name and original message. The Rust `map_err(...)?` example is reference-based. [Rust propagation ledger](systems-reference-index.md#rust-residual-propagation-and-result-carriers), [Rust Result mapping](https://doc.rust-lang.org/std/result/enum.Result.html#method.map_err).

## Conditional write when the key variable changes

OP10 used an integer slot table containing a separate secondary entry with value 9. On a primary hit with value zero, both branch-local PHS and PHP 8.5.7 skipped the fallback and kept the key unchanged. On a primary miss, the fallback moved the key variable to secondary and returned 42. PHS stored at primary and preserved the secondary entry. PHP's direct subscript overwrote secondary. A copied PHP key reproduced the PHS result. The Rust `Entry` sketch is reference-based. [Write-back ledger](script-reference-index.md#php-coalescing-assignment-write-back), [Rust lazy entry insertion](https://doc.rust-lang.org/std/collections/hash_map/enum.Entry.html#method.or_insert_with).

## Missing hop to an isolated registry

S6 used a registry with a private revision, a void publisher and a reader. Swift 6.2.3 compiled the `@MainActor` registry with a nonisolated async caller using `await` at both accesses. It printed 42 in Swift 5 and 6 language modes with complete concurrency checking. Deleting only the await before publication failed typechecking in both modes with `main actor-isolated instance method 'publish()' cannot be called from outside of the actor`.

The PHS nominal class with a private revision compiled and printed 42 from a synchronous caller. The attempted `#[MainActor()]` attribute on that class received `Reflection attributes require a data class or data struct`. The PHS direct-async contract describes explicit suspension at admitted async calls. Node's async function with an ordinary private-field class likewise called its publisher directly and printed 42. The registry is a reduced compiler-style example. [Swift isolation ledger](systems-reference-index.md#swift-isolation-and-transfer-rules), [PHS async contract](../../async_await.md).

## Attached body and generated companion

A Swift `@attached(body)` plugin filled an authored bodyless function with `return 42`. The client invoked that same declaration and printed 42 in Swift 5 and 6 language modes under Swift 6.2.3. Changing only the declared result to `String` gave a type mismatch in the expansion. Branch-local PHS ran the ordinary equivalent function with the body written in source. The attempted `#[Supply()]` on a bodyless function received `Reflection attributes require a data class or data struct`.

The PHS provider protocol puts generated statements in a separate companion. The compiler assigns its parameter types and signature, then checks the generated body before publishing the bundle. This is the path exercised by the OpenM3 query-provider workflow. [Swift macro evidence](systems-reference-index.md#swift-623-focused-toolchain-observations), [PHS companion protocol](../../expression_provider_protocol.md), [OpenM3 provider workflow](workflows.md#full-query-provider-build-on-the-audit-compiler).

## Generated body at a declared result boundary

MP6 uses the retained companion fixture's string-for-`App` edit. All three generation replies arrived, but preparing their return statements failed before native emission. The successful manifest, C++ files and headers stayed byte-for-byte intact. Restoring the previous declared input reused the retained bundle with zero protocol frames. A subsequent valid input change regenerated bodies with the same emitted files as a fresh build.

The CPython 3.12.3 control compiled and executed an annotated generated declaration with the wrong return value. The annotation remained `App`, and the call returned a string. An explicit runtime check rejected that result. The Swift 6.2.3 body-macro control passed with an `Int` declaration and rejected a `String` declaration with the same generated integer body, in both language modes. [Retained provider workflow](workflows.md#rejecting-a-generated-body-with-the-wrong-result), [Swift toolchain observations](systems-reference-index.md#swift-623-focused-toolchain-observations).

## Storage order in an initialization accessor

The Swift computed property used an `init` accessor to write its backing field from the incoming value plus an offset. With input 35 and offset 7, initialization produced 42. A later ordinary setter stored the raw value 9. Swift 6.2.3 ran both in Swift 5 and 6 language modes. Reversing only the constructor assignments failed compilation in both modes because `self.offset` was used before initialization.

In branch-local PHS the explicit constructor and owner mutation method printed `42,9`. Reversing only the constructor assignments still compiled. Reading the integer field before assigning 7 used its initial zero, so the resulting value was 35. This observation is for the default-initialized scalar field. IC5 separately verifies required shared field initialization. [Swift init accessor evidence](systems-reference-index.md#swift-property-observers-and-initialization-accessors), [PHS integer initialization](../../integer_slice.md).

IC7 scores the compile-time check on this constructor edit. Its additional PHP 8.5.7 control declared the offset as a typed property with no initializer. The intended order produced 42. The reversed order threw a catchable `Error` on the uninitialized property read. Both PHS variants ran, and Swift rejected the revised order during compilation. [Scored constructor comparison](report.md#constructor-parameters-bound-to-fields).

## Opaque return identity and runtime selection

The Swift 6.2.3 comparator for SW1 ran an `any Reader` factory in both Swift language modes and printed `7 42` through two conforming structs. The branch-local PHS interface factory printed `7,42` through two implementing classes. A Swift factory with a `some Reader` result required the same underlying type across branches. Replacing only one return with the second implementation failed. The same-type generic operation accepted two calls to one opaque factory and rejected calls to two separately declared opaque factories, even though both factories returned the same underlying struct. [Swift toolchain observations](systems-reference-index.md#swift-623-focused-toolchain-observations).


## Take output proofs across exception regions

The branch-local stdin controls used `result<int>` returning either zero or an authored exception. A fresh extraction with a stored status was admitted under a guard in the same scope, as in SR4. Exception regions changed which proofs the compiler carried.

| Edit | Observed branch-local result |
|---|---|
| Extract with a saved status outside try, then check it inside try before reading the fresh payload | Preparation reported `Check take success before using fresh output: value`. |
| Keep the success proof and payload read inside try by using the direct extraction as the condition | Native execution printed `F,0,F,-1`. Finally ran on both calls. |
| Prove the fresh payload before entering try, then read the proven payload in both try and finally | Native execution printed `0,0,-1`. The false path returned before entering try. |
| Extract outside try, throw on failure, return from catch, then use the fresh payload after the region | Preparation rejected the read even though the catch returned. The variant with a falling-through catch also failed preparation. |
| Initialize the output to 7 before extraction and read it in finally and after the region | Native execution printed `0,0,caught,7,7`. Failure preserved the initialized value, and present zero replaced it on success. |

SR8 added a producer marker to the direct guard and observed `S,F,0,S,F,-1`. CPython 3.14.11 used nullable success with explicit finally, and rustc 1.86.0 in Edition 2024 used Result dispatch and a local Drop owner. Both produced the same effect and value sequence. [Python try](https://docs.python.org/3.14/reference/compound_stmts.html#the-try-statement), [Rust drop scopes](https://doc.rust-lang.org/reference/destructors.html#drop-scopes).

This distinguishes proof retention for a fresh output from independent initialization of its slot. The rejection of the saved-status guard applies to the tested branch-local exception-region shapes. [PHS result extraction contract](../../carrier_slice.md#php-take-outputs), [PHS exception regions](../../exceptions_v0_2.md), [Scored result comparisons](report.md#sentinels-and-successful-false-values).

## Lazy initialization through protocol hooks

PHP 8.5.7 ran four focused cases. An `Inspect` class stored `public int $value = 7`. Its `__serialize()` and `__debugInfo()` each returned `['value' => $this->value]`. A fresh ghost initialized that property to 42. With `SKIP_INITIALIZATION_ON_SERIALIZE` set, the serializer entered the hook, the property read ran the initializer, and the payload stored 42. On a separate ghost, the debug dump trace contained the initializer marker and reflection reported the ghost initialized.

A separate `Rows implements IteratorAggregate` ghost yielded `'fixed' => 1` from `getIterator()` without reading its stored field. Reflection still reported it uninitialized after the loop. In the capture case, a weak reference to the initializer's captured `stdClass` was alive after removing the original variable. Reading the ghost property returned 42 and the weak reference then resolved to null.

These cases extend the unscored PHP design. The PHS example continues to expose initialization through an authored method. [Design comparison](report.md#language-specific-designs), [PHP lifecycle inventory](script-reference-index.md#php-lazy-objects), [PHP lazy objects](https://www.php.net/manual/en/language.oop5.lazy-objects.php).

## Python path and meta finder controls

CPython 3.14.11 ran three isolated controls in one process. With the empty string as its only search path, it imported `audit_left` with value 7 and then `audit_right` with value 42 after changing directories. The finder cache contained both resolved directories. Deleting a third, empty working directory and attempting a fresh import produced `ModuleNotFoundError` without creating another finder-cache entry.

Two synthetic path entries contributed loader-free namespace specs. The combined package path preserved their order, and importing its child from the second portion returned 42. A separate control replaced all standard meta-path finders with one custom finder. Both the import statement and the import API found their respective synthetic modules and returned value 42. The already cached `sys` still resolved. The uncached `fractions` import failed during replacement and succeeded after restoring the finders. [Import ledger](python-reference-index.md#python-import-feature-ledger), [Python import system](https://docs.python.org/3.14/reference/import.html).

## Python typing checker controls

Mypy 1.19.1 ran in strict mode using Python 3.12.3 and typing_extensions 4.16.0. The positive and negative files ran separately. The positive file passed and the negative file reported the four diagnostics below.

| Contract | Positive control | Rejected control |
|---|---|---|
| ParamSpec forwarding and a positional prefix | A wrapper forwarded `P.args` and `P.kwargs` to `render(n: int, /, *, width: int) -> str`. A `Concatenate[int, P]` wrapper bound the first argument and kept `width` keyword-only. Both result assertions resolved to `str`. | Calling the preserved signature with `n=42` failed with `call-arg`. |
| Callable with an optional extra argument | `render_default(n: int, width: int = 0) -> str` satisfied `Callable[[int], str]`. | |
| TypeGuard versus TypeIs | `TypeGuard[list[str]]` narrowed `list[object]` only when true. `TypeIs[str]` narrowed `str \| int` to `str` when true and to `int` otherwise. | Returning `TypeIs[list[str]]` for `list[object]` failed with `narrowed-type-not-subtype`. Using a `TypeIs[bool]` callback where `TypeIs[int]` was required failed with `assignment`. |
| ReadOnly TypedDict item | Calling `view["items"].append(42)` passed with `items: ReadOnly[list[int]]`. | Replacing the list through the same key failed with `typeddict-readonly-mutated`. |

[Callable and narrowing inventory](python-reference-index.md#python-callable-and-narrowing-checker-rules), [Mypy release](https://pypi.org/project/mypy/1.19.1/), [Python narrowing specification](https://typing.python.org/en/latest/spec/narrowing.html).

## Python variance and typed dictionary assignability

Mypy 1.19.1 in strict mode accepted assigning an output-only `Output[Child]` to `Output[Base]` and an input-only `Input[Base]` to `Input[Child]`. It rejected both reverse assignments and both directions for a writable `Cell[T]`. An explicitly covariant legacy `TypeVar` worked in an output-only class, while using it for a writable protocol member produced a diagnostic. A callable accepting `Base` and returning `Child` satisfied both the widened result signature and the narrowed input signature.

Pyright 1.1.407 targeting CPython 3.14.11 accepted a read-only nullable item view over a required integer item, an open structural view of a closed table with an additional key, and a view with read-only nullable extras over either a closed table or a table with integer extras. A closed integer-only table satisfied `Mapping[str, int]`. A table with `extra_items=int` and only non-required writable integer keys satisfied `dict[str, int]`. Its arbitrary-key `get` result was `int | None`.

The same run rejected making a writable item nullable or deletable through an alias, giving a closed destination an open source or an extra key, widening writable integer extras to nullable, and adding a required key in a subclass of the writable-extra table. It also rejected giving an open table to `Mapping[str, int]` and giving a closed table with required keys to `dict[str, int]`.

Mypy 1.19.1 rejected both declaration options through the tested `typing_extensions.TypedDict` spelling. Mypy 2.4.1 accepted the closed declaration and rejected the two incompatible assignments into it. It still rejected the `extra_items` declaration option. The extra-item assignability findings therefore use Pyright. [Python TypedDict specification](https://typing.python.org/en/latest/spec/typeddict.html), [Variance inventory](python-reference-index.md#python-variance-inference-and-generic-substitutability), [TypedDict inventory](python-reference-index.md#python-typeddict-structural-assignment-and-mutation).

## Swift noncopyable parameter and member controls

Swift 6.2.3 compiled the same positive control in Swift 5 and 6 language modes. A `~Copyable` envelope with no deinitializer stored a private `Ticket: ~Copyable`. Its `consuming func payload() -> Ticket` returned `consume self.ticket`. Passing the returned ticket twice to one borrowing function printed `read 42 42`. Passing it to a consuming parameter next printed `deliver 42` and ran its deinitializer once, printing `drop 42`.

Three independent edits were rejected in both modes. Borrowing the ticket after delivery produced a use-after-consume diagnostic. Calling the consuming method again produced a multiple-consumption diagnostic on the envelope. Passing the ticket to both a consuming and a borrowing parameter of the same call produced a use-after-consume diagnostic.

The tested `consuming get` spelling in a computed property failed with a diagnostic that `self` was borrowed, both with `return ticket` and with explicit `return consume self.ticket` tested in Swift 5 mode. The tested explicit getter also failed in Swift 6 mode. The successful partial transfer therefore uses a consuming method. [Swift noncopyable structs and enums](https://github.com/swiftlang/swift-evolution/blob/main/proposals/0390-noncopyable-structs-and-enums.md), [PHS ownership comparisons](report.md#moving-and-observing-owners).

## Conditional compilation admission controls

Swift 6.2.3 ran the fallback and printed 42 in Swift 5 and 6 language modes when an inactive `#if false` clause called an unknown function. An inactive clause containing `let invalid =` still failed parsing. Guarding that malformed declaration with `swift(>=6)` instead let Swift 5 mode run the fallback and failed parsing in Swift 6 mode. With `compiler(>=99)` both modes ran the fallback. With `compiler(>=6)` both diagnosed the malformed declaration. A false `canImport(AuditMissingModule)` condition skipped name resolution inside its clause and ran the fallback. The `canImport(Swift)` control selected the clause and diagnosed the missing function.

Rustc 1.88.0 in Edition 2024 selected the portable provider using `#[cfg(not(fast))]` and printed 42. Building the same source with `--cfg fast` selected the alternate declaration and reported E0425 for its missing function. A runtime `if cfg!(fast)` left that missing name subject to resolution in both builds. A separate `#[cfg_attr(not(fast), cfg(any()))]` control excluded the declaration only when `fast` was absent. [Swift compilation control](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md), [Rust conditional compilation](https://doc.rust-lang.org/reference/conditional-compilation.html), [PHS provider selection](#selecting-compatible-providers-per-build).

## Swift authored diagnostics and source locations

Swift 6.2.3 ran separate sources in Swift 5 and 6 language modes. A `#sourceLocation(file: "Authored.swift", line: 42)` directive placed the next line's `#warning("review me")` at `Authored.swift:42` and let the build succeed. The program printed `Authored.swift 43` from the following line's `#filePath` and `#line`. After `#sourceLocation()` it printed the physical line 5. Replacing the warning with `#error("stop build")` failed the build at the remapped line. The error under `#if false` emitted no diagnostic and the program printed 42. A variable supplied as the message of `#warning` failed with an expected-string-literal diagnostic.

The branch-local PHS stdin control treated the three hash-led spellings as comments and printed 42. The location-only control called a missing function on the next line. Its diagnostic pointed to `stdin.phs:2:6` and did not use the requested file or line. This probes author-level source control; diagnostic locations produced by the compiler's own lowering and publication pipeline are covered separately in the workflow. [Swift compiler control statements](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md), [Swift macro inventory](systems-reference-index.md#swift-macro-roles).

## Swift peer collisions and body macro edits

Swift 6.2.3 ran the fixture's compiler-hosted macro plugin in Swift 5 and 6 language modes. Adding an authored `func peerValue() -> Int` in the same scope as the fixed-name peer produced an invalid-redeclaration diagnostic at the macro expansion. Separately, adding an original body that called an undefined function still produced 42 because the body macro replaced it. Replacing the original body with a malformed declaration instead failed parsing.

The reference specifies one body macro per function. Both tested modes accepted repeating the same body attribute and applying two separately named body macros. The second probe gave the two expansions distinct bodies. `@supply @alternate` printed 7 and `@alternate @supply` printed 42. The observation records the behavior of this compiler and fixture. [Swift macro role reference](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Attributes.md), [Macro role inventory](systems-reference-index.md#swift-macro-roles).

## Promise rejection tracking and Node checkpoints

Node v22.23.1 registered the process events `unhandledRejection` and `rejectionHandled`. Rejections caught directly and through a previously queued promise reaction each ran their catch handler without a process report. Attaching the catch inside a later `setImmediate` callback let Node report the rejection first. The late catch then ran and the process emitted `rejectionHandled`.

A separate rejected parent used `parent.then(value => value)`. Node reported the derived promise's rejection with the original reason. The parent had no process report. Attaching a catch to the derived promise in the later callback ran its handler and produced a matching handled event for the derived promise. The host trace was:

```text
catch:immediate,catch:queued,reported:late:late,reported:child:forwarded,catch:late,catch:child,handled:late,handled:child
```

ECMAScript defines the rejection-tracker calls and the reaction that forwards the reason when the handler is absent. The process events and callback checkpoint in this test are Node behaviors. PHS awaits propagate an exception through the typed call. [ECMAScript rejection tracker](https://262.ecma-international.org/16.0/#sec-host-promise-rejection-tracker), [Promise reaction job](https://262.ecma-international.org/16.0/#sec-newpromisereactionjob), [PHS async contract](../../async_await.md), [Promise ledger](script-reference-index.md#ecmascript-promise-jobs-and-await-ordering).

## Scoped regex modifiers by Node release

Node 24.0.0 compiled and matched `/^a(?i:b)c$/` against `aBc` and missed `ABc`. The pinned Node 22.23.1 check rejected the literal. Earlier PHP and PHS controls matched `aBc` through the pattern engine.

Node 24 verified nested removal with `/^(?i:a(?-i:b)c)$/`, matching `AbC` and missing `ABC`. The first dot in `/^(?s:.).$/` accepted a newline but the second dot did not. The group in `/(?m:^row$)/` matched an exact interior line. In `/^(?i:k)$/u` the local case modifier used the inherited Unicode mode and matched the Kelvin sign. The combined group `/^a(?i-s:.)c$/s` overrode the outer dot-all flag for its dot.

The modifier groups `(?ii:a)`, `(?i-i:a)`, `(?u:a)`, `(?-:a)` and `(?g:a)` all produced JavaScript literal syntax errors. PHP 8.5.7 admitted the first, second and fourth and returned respectively match, miss and miss on uppercase A. The additional modifier cases were executed in Node and PHP at the stated scope. [ECMAScript modifier semantics](https://262.ecma-international.org/16.0/#sec-updatemodifiers), [Regex grammar ledger](script-reference-index.md#ecmascript-regex-set-grammar-and-early-errors), [PHS pattern contract](../../regex_module.md).

## JavaScript lexical disposal and failure order

Node 24.0.0 ran five controls. Two resources failed in reverse order, B then A, after a body failure. The resulting nested `SuppressedError` held A as its outer error, B as the inner error, and the body failure as the innermost suppressed value. In a separate declaration, the second resource had no disposal method. Registration raised `TypeError`, and the previously registered resource still ran its disposer. That disposer threw and the resulting error retained the registration failure.

A method getter ran when the resource was registered. A replacement installed during the body never ran. The original captured method ran on exit, and a null entry registered in the same scope completed without a disposer. A mixed `await using` scope traced `body,b:sync,a:start,a:end` before the caller resumed. Breaking from a `for (using entry of entries())` loop traced `body,dispose,iterator-close`.

The branch-local PHS stdin launcher rejected the attempted `using resource = 42;` form at its first token. The existing PHS rollback comparison preserves separately readable diagnostic messages in a declared error type. [Disposal algorithm](https://tc39.es/ecma262/multipage/abstract-operations.html#sec-disposeresources), [Resource ledger](script-reference-index.md#ecmascript-error-retention-and-resource-cleanup), [Rollback evidence](cases.md#preserving-both-write-and-rollback-diagnostics).

## PHP clone overrides, visibility and partial effects

In PHP 8.5.7, a global `clone($model, ['id' => 42])` changed a `public(set) readonly int` ID from 7 to 42 on the copy. The original still held 7. Both objects retained the same mutable child. A default-set-visibility readonly integer and a `private(set)` integer each rejected a global override. An authored method on the declaring class overrode both restricted fields and left the original values intact.

The clone hook exposed the copied object in a static slot before applying overrides. A patch with the public ID first and a forbidden private-set field second threw an error. The exposed clone already held ID 42. Reversing the order also threw, and the exposed clone held ID 7. A string supplied to the integer ID raised `TypeError`. A separate patch with numeric key 42 and named key `id` ran the hook once and changed the ID to 41. Inspecting the copy showed an additional property, and a control with `#[AllowDynamicProperties]` read `$copy->{'42'}` as 1. [PHP object cloning](https://www.php.net/manual/en/language.oop5.cloning.php), [PHP cloning ledger](script-reference-index.md#php-cloning-and-shared-member-storage).

## Casts in constant expressions

PHP 8.5.7 and rustc 1.88.0 in Edition 2024 each printed 42 when a named integer constant explicitly converted a named floating constant holding 42.9. Branch-local PHS accepted and printed the floating constant, then rejected the integer derivation with `Unsupported integer constant expression` when the cast was added. A runtime PHS cast from a typed floating local printed 42.

PHP also accepted the cast of a numeric literal in a typed class constant, an ordinary property initializer and a parameter default. PHS diagnosed the same typed class constant as an unsupported integer constant expression and rejected the two default sites under their literal restrictions. PHP rejected a constant cast whose operand was an ordinary function call. [PHP 8.5 changes](https://www.php.net/manual/en/migration85.new-features.php), [Constant comparison](report.md#constant-evaluation).

## Declaring that a call result should be used

PHP 8.5.7 emitted the requested diagnostic for a bare call to a function marked `#[NoDiscard('check the result')]`. Casting the call to `void` and assigning its result both ran the function without that warning. The marker on a trait method survived composition and warned at the bare call. A marker on an interface method alone did not warn when the implementing method lacked the marker.

Rustc 1.88.0 in Edition 2024 emitted `unused_must_use` during compilation for the bare call. The same program also used `let _ = result();` and retained one result for printing. It ran all three calls and printed 42. The branch-local PHS launcher rejected the exact PHP attribute spelling and rejected `#[NoDiscard()]` on a function with a reflection-target diagnostic. The explicit `(void)` call statement was rejected. An ordinary bare call and a typed assignment each ran once without an unused-result warning. [PHP NoDiscard](https://www.php.net/manual/en/class.nodiscard.php), [Rust must_use](https://doc.rust-lang.org/reference/attributes/diagnostics.html#the-must_use-attribute), [Scored comparison](report.md#derived-declarations-and-attributes).

## PHP global constant attributes and delayed validation

PHP 8.5.7 declared `OLD_LIMIT = 42` with `#[Deprecated("use NEW_LIMIT", since: "1.2")]`. Both a direct read and `constant("OLD_LIMIT")` returned 42 and emitted an `E_USER_DEPRECATED` diagnostic with the message and version. Reading the replacement constant produced no warning. `ReflectionConstant` enumerated the attribute. An independent attributed declaration with two constant names failed before entry with `Cannot apply attributes to multiple constants at once`.

Using `#[NoDiscard]` on a global constant failed compilation with a target diagnostic. Adding `#[DelayedTargetValidation]` let the same constant print 42 and allowed reflection to enumerate `NoDiscard`. Invoking `newInstance()` on that reflected attribute raised the target diagnostic. An independent method with `#[Override]` and no matching parent method still failed before entry despite the delay marker. This checks the attribute's functional constraint separately from its target.

The branch-local PHS launcher printed 42 from the unadorned typed constant. It rejected the named-argument `#[Deprecated(message: "use NEW_LIMIT")]` spelling on that declaration with `Reflection attributes require a data class or data struct`. [PHP Deprecated](https://www.php.net/manual/en/class.deprecated.php), [PHP DelayedTargetValidation](https://www.php.net/manual/en/class.delayedtargetvalidation.php), [PHP release-sensitive inventory](script-reference-index.md#php-release-sensitive-call-syntax).

For MP8, rustc 1.88.0 in Edition 2024 accepted the old constant marked `#[deprecated(since = "1.2", note = "use NEW_LIMIT")]`. Compiling the two reads emitted one warning at the old name with the replacement note. The executable printed `42 42`. PHP 8.5.7 likewise printed both values and issued its diagnostic only for the old name during execution. Branch-local PHS printed both unadorned constants. [Rust deprecated attribute](https://doc.rust-lang.org/reference/attributes/diagnostics.html#the-deprecated-attribute), [Scored comparison](report.md#derived-declarations-and-attributes).

## PHP property declaration controls

PHP 8.5.7 let the owning class change a `public private(set) static int` counter from 7 to 42 and let the global caller read it. Direct global writes and a write from a descendant method through `self::$count` each raised an access error. PHS rejected the asymmetric declaration with `private(set) requires an instance field`. A private static counter with an owner writer and a public typed reader printed 42 in branch-local stdin. An external write to the private static field failed preparation. Swift 6.2.3 in Swift 6 mode accepted a `private(set) static var` on a main-actor class, printed 42 after the owner update and rejected the external assignment at compilation.

PHP 8.5.7 accepted `#[Override]` on a child's redeclaration of a matching public integer field and printed the child's default of 42. A parent-only rename failed before entry with a missing parent property diagnostic. PHS rejected the same annotation on the child field with `Method modifier requires a method`. The promoted `public final int $value` constructor parameter produced 42 in PHP, and redeclaring it in a child failed before entry. PHS directed the author to declare the field in the class body and assign it from a constructor parameter. [PHP setter visibility](https://www.php.net/manual/en/language.oop5.visibility.php), [PHP Override](https://www.php.net/manual/en/class.override.php), [PHP 8.5 changes](https://www.php.net/manual/en/migration85.new-features.php), [Static comparison](report.md#static-data-qualified-by-a-value).

For J10, PHP 8.5.7 and Swift 6.2.3 started with an overriding child property reading 42 and writable to 9. Renaming only the parent property failed at the override declaration in both compilers. Renaming the child override and its caller recovered `42:9`. The PHS child redeclaration without the marker failed with `Inherited field redeclaration: value`. A separate PHS child constructor initialized the inherited field to 42 and the same public field write and read printed 9. That control uses the parent's storage directly. [PHS inherited storage](../../inheritance_v0_2.md), [Swift property overrides](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Inheritance.md), [Scored comparison](report.md#composing-implementations).

## Required constructor argument and inherited field redeclaration

Branch-local PHS ran a base class with `public int $value` and a constructor taking a required `int $value` and assigning it to the field. An empty child inherited the constructor and a public read from `new Child(42)` printed 42. A child that redeclared the inherited property failed with `Inherited field redeclaration: value`. An explicit `final` modifier on the field failed with `Method modifier requires a method`. The requirement for this case is the caller's constructor argument and the descendant boundary. The ordinary PHS integer field defaulted to zero in a separate control where the constructor assignment was removed.

PHP 8.5.7 promoted a `public final int $value` constructor parameter and printed 42. It rejected a child redeclaration of that field. Swift 6.2.3 in Swift 6 mode initialized a `final var` from its explicit constructor parameter and printed 42 through an inherited constructor. A child override failed with a final-property diagnostic. [PHS inheritance](../../inheritance_v0_2.md), [PHP 8.5 changes](https://www.php.net/manual/en/migration85.new-features.php), [Swift inheritance](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Inheritance.md), [Scored comparison](report.md#constructor-parameters-bound-to-fields).

## Conversion failure between named arguments

Branch-local PHS tested `pair(int $left, uint8 $right)` with arguments supplied by an effectful integer-returning function. Writing the right argument first with 256 produced stdout `R` and exited 1 with `integer_cast_out_of_range`. Writing the left argument first preserved both earlier effects as `LR` before the same failure. Neither invalid call entered the body. Supplying 255 with the right argument first printed `RLC7255`. The trace records right then left evaluation, callee entry, and the values in parameter order.

PHP 8.5.7 used an explicit range-checking function inside the right named argument. Rustc 1.88.0 used `u8::try_from(...)?` before evaluating the left argument. The same invalid case stopped after `R`, and the valid one produced `RLC7255`. Both comparators could report the failure directly in the caller. [PHS argument conversion contract](../../compiler_entry_v0_2.md#typed-value-parameters-and-returns), [Scored comparison](report.md#call-boundaries-and-lazy-traversal).

## Failing return conversion through finally

A branch-local PHS function declared a `uint8` result and returned the value of an effectful integer source from inside two nested `try` regions. The source printed `R`, and the inner and outer finalizers printed `I` and `O`. The inner finalizer then assigned 7 to the original parameter. Inputs 0 and 255 produced `RIO0` and `RIO255` respectively. The caller received the saved converted result after both finalizers.

Input 256 printed `RIO` and exited 1 with `integer_cast_out_of_range`. Neither the inner nor the caller's source `catch (Exception $e)` ran. No result was published to the caller. A one-finalizer control gave the same distinction: valid results reached the caller after cleanup and the invalid case printed `RF` before termination. This verifies the cleanup guarantee even for a runtime guard failure. [PHS delayed return contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02), [Cleanup comparison](report.md#cleanup-across-exits).

## Cleanup failure replacing a pending return conversion

A branch-local PHS function returned an integer through a `uint8` result boundary inside `try`. The return expression printed `R` and the finalizer printed `F`. With a `CleanupFailure` thrown out of the finalizer, the caller's typed catch appended `C`. Both 42 and 256 produced `RFC` and exited successfully after handling the cleanup exception. In the 256 case that exception replaced a pending range guard failure.

An edit caught the cleanup exception inside the finalizer and appended `H`. With input 42 the saved result reached the caller as `RFH42`. With 256 the trace was `RFH` and the original `integer_cast_out_of_range` diagnostic terminated the program. Node 24.0.0 matched the replacement and preservation ordering using an explicit `RangeError`; the caller there could catch the preserved range exception and append `range`. [PHS finally contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02), [Cleanup comparison](report.md#cleanup-across-exits).

## Loop transfer targets inside and across finally

The branch-local PHS launcher and Node 24.0.0 ran six corresponding cases. A protected body printed `B` then requested a break or continue. Its finalizer printed `F`. An escaping cleanup exception replaced either pending transfer. The catch outside the loop printed `C` and the program continued with `E`, giving `BFCE`.

| Finalizer behavior | Pending break | Pending continue |
|---|---|---|
| Throw beyond the finalizer | `BFCE` | `BFCE` |
| Break from a loop wholly inside the finalizer, then print `D` | `BFLDTE` | `BFLDBFLDTE` |
| Throw and catch wholly within the finalizer, printing `H` | `BFHTE` | `BFHBFHTE` |

Here `L` is the inner-loop effect and `T` is code reached after the outer loop inside the try. A separate PHS probe placed the entire loop inside a try region. A local continue followed by a local break printed `01DF`: both transferred normally inside the region, `D` ran after the loop, and only then did the finalizer run. [PHS loop transfer contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02), [Scored loop comparisons](report.md#loop-transfer-cleanup).

## Returning a writable slot after cleanup

A PHS function `function &pick(int &$slot): int` tried to return its parameter from inside `try` while a finalizer incremented the slot. The branch-local launcher rejected the protected return with `Reference returns across finally are deferred`. Moving `return $slot;` after the protected region ran. The body printed `S`, the finalizer printed `F` and incremented 7 to 8, then the caller read 8 through the returned alias and wrote 42 through it. The final read of the original slot printed 42.

PHP 8.5.7 produced the same `SF842` trace with the reference return inside `try`. Rustc 1.88.0 in Edition 2024 used an inner scope with a drop guard logging `F`, then incremented the slot and returned the input mutable reference. The caller produced the same trace. The PHS workaround covers this fixed-origin authoring shape. [PHS finally contract](../../exceptions_v0_2.md#finally-and-delayed-exits--v02), [PHP returning references](https://www.php.net/manual/en/language.references.return.php), [Rust drop scopes](https://doc.rust-lang.org/reference/destructors.html#drop-scopes), [Scored comparison](report.md#returning-writable-views).

## Forwarding a method reference past its receiver

The branch-local stdin launcher admitted a final instance method returning its one writable integer parameter directly, via a local alias or via a free-function reference selector through preparation. Each variant then failed with `Unsupported scalar lowering: scpp\compiler\ast_function_declaration`. Returning a receiver field or a local failed the writable-parameter origin check. A self-recursive forwarding call failed the recursive reference-return check. Removing `final` or changing the method to static failed the final non-overriding instance method requirement.

A four-source project adapted the branch compiler's method-return fixture. A forwarding function created a short-lived receiver, and its own caller attempted to write 42 through the returned alias. Retained and fresh builds agreed on the scalar lowering failure. Editing the method to return its receiver field produced the origin diagnostic in both builds. Restoring the method recovered the original lowering diagnostic. PHP 8.5.7 and rustc 1.88.0 each ran the comparable alias write after the helper's scope ended and printed `S42`. [PHS method reference contract](../../instance_methods_v0_2.md), [Scored comparison](report.md#returning-writable-views).

## Free-function reference forwarding across files

A four-source PHS fixture used `forward`, `middle` and `leaf` to return a writable alias to the original integer. The caller bound the first result as an alias, called again and took an ordinary value copy, then updated through the first alias. Both calls incremented the slot before returning it. Stdin and the project baseline printed `LL20:12`. PHP 8.5.7 reproduced the trace with explicit reference assignments in the forwarding functions.

A retained four-source project and clean rebuild agreed over five revisions. Changing a forwarding alias into an independent local raised the writable-parameter origin diagnostic. Restoring it recovered the original generated output and native trace. Editing the leaf to forward to the top-level selector introduced a cycle and raised the recursive reference-return diagnostic. Restoring the leaf recovered again. This verifies free-function forwarding separately from the instance-method lowering failure in O8. [PHS reference safety](../../native_reference_safety.md#same-origin-returns), [Instance-method comparison](#forwarding-a-method-reference-past-its-receiver).

## Optional positive ID and native representation

Rustc 1.88.0 in Edition 2024 and branch-local PHS classified inputs 0, 42, 4294967295, −1 and 4294967296 as `none`, 42, 4294967295, `invalid` and `invalid`. Rust returned `Result<Option<Id>, TryFromIntError>`. It validated the u32 range with `u32::try_from` and built the optional transparent ID from `NonZeroU32::new`. The executable asserted that `Option<Id>` and `u32` had equal size and alignment. The layout and ABI promises come from the Rust references.

PHS used an explicit range guard throwing on invalid input and a `?int` return mapping zero to null. A typed authoring helper called the decoder and handled the exception for each input. A direct variant invoking the decoder with a foreach binding inside the protected region failed scalar lowering at the argument, so the executed caller made the five helper calls explicitly. The PHS evidence covers the input states and propagation. Native size, alignment and ABI were not checked for its nullable value. [Rust layout ledger](systems-reference-index.md#rust-layout-guarantees-and-target-observations), [Language-specific designs](report.md#language-specific-designs).

## Integer calls from literal and typed traversal

Branch-local PHS reproduced the optional-ID probe's argument failure without nullable decoding or exceptions. An inline `foreach ([42] as $item)` and a collection inferred from `$rows = [42]` both failed scalar lowering at the direct call argument to `accept(int $value)`. Attempting to echo the inline loop binding directly described its type as `mixed`. Keeping the literal and declaring a typed local inside the loop recovered the output. The same staging worked before or inside `try`. A named `vector<int>` passed each loop binding directly, including inside `try`.

A one-source project ran the typed-vector baseline, then removed the explicit vector type and reproduced the lowering error, then staged the element in a typed local and recovered native output 42. Retained and fresh builds agreed across all three revisions. PHP 8.5.7 and rustc 1.88.0 directly passed the loop binding from a literal collection to a typed integer function and printed 42. [PHS collection traversal](../../collection_traversal.md), [Compiler foreach admission](../../../compiler/docs/foreach.md), [Scored comparison](report.md#literal-bases-and-dense-index-boundaries).

## Exact integer extraction during boxed traversal

The branch-local PHS launcher traversed `[0, "42", null, 4.2, false, 42]`. It tested `is_int`, staged matching values in an `int` local and invoked a typed consumer. PHP 8.5.7 passed the guarded value directly to a strict integer parameter. Swift 6.2.3 in Swift 6 mode cast a boxed `[Any?]` element with `as? Int`. All three printed `0,skip,skip,skip,skip,42,`.

In PHS, passing the boxed binding directly after the kind guard failed scalar lowering. Removing only the guard from the typed-local form allowed a boxed float 4.2 to become integer 4. The numeric text variant instead stopped with `boxed_scalar_kind` after processing the first zero. A separate nullable extractor with the kind guard mapped skipped entries to null. The exact-kind contract therefore uses both a guard and typed staging. [PHS boxed carrier contract](../../carrier_slice.md), [Scored comparison](report.md#exact-values-at-dynamic-boundaries), [Typed traversal control](#integer-calls-from-literal-and-typed-traversal).

## Independent private fields in a base and child

A base declared a private integer field initialized to 7, and its child declared a different private field of the same name initialized to 42. A single child instance exposed separate reads and writes through the methods of the declaring classes. Branch-local PHS, PHP 8.5.7 and Swift 6.2.3 in Swift 6 mode all printed `7:42;7:9;11:9`. The middle pair follows a child write, and the final pair follows a base write.

Making only the child field public or only the base field protected caused an inherited-redeclaration diagnostic in PHS. A separate three-source retained project verified the base visibility edit: it preserved prior artifacts on failure and recovered the original native trace after restoring private access. Fresh and retained builds agreed throughout. [PHS inherited storage contract](../../inheritance_v0_2.md), [Scored comparison](report.md#composing-implementations).

## Independent private static fields in a base and child

PHP 8.5.7 and Swift 6.2.3 in Swift 6 mode admitted same-named private static fields in the respective declaring classes. The base initialized its counter to 7 and the child initialized its counter to 42. A caller using both owners' methods through the child read the pair, wrote 9 through the child's method, then wrote 11 through the base's method. Both programs printed `7:42;7:9;11:9`.

PHS rejected the child's matching private static name with `Inherited property redeclaration: value`. Changing only the child's field to `$child_value` and adjusting its own methods preserved the caller and printed the same trace. The private instance-field comparison admits the matching names in PHS. [PHS inherited storage](../../inheritance_v0_2.md), [Static comparison](report.md#static-data-qualified-by-a-value), [Private instance control](#independent-private-fields-in-a-base-and-child).

## Live frame locals and explicit slot borrows

CPython 3.14.11 captured `locals()` while a declared local `item` held 7. A write through one frame proxy set the declared local to 42, and a second proxy also read 42. The earlier snapshot still read 7. Adding `extra` through one proxy made it visible through the other, while a bare `extra` expression raised `NameError`. Deleting the extra through the second proxy removed it from the first.

A branch-local PHS control copied the original 7 into a second typed local and passed the original slot to `function replace(int &$item): void`. The update produced `7:42`. It uses a statically selected caller slot. The separate attempted PHS `locals()` call was rejected. [Python name-resolution inventory](python-reference-index.md#python-class-and-dynamic-name-resolution), [PEP 667](https://peps.python.org/pep-0667/), [PHS storage rules](../../native_reference_safety.md).

## Exception handler bindings and outer locals

Branch-local PHS used an outer string `$target = "before"` and caught an exception as `$target` inside the handler. The handler printed the exception message 42, then the outer read printed `before`. Swift 6.2.3 in Swift 6 mode produced the same `42:before` trace using a typed do statement and a shadowing catch. In PHS a handler-only binding failed name resolution after the catch. Copying its message to an explicitly declared outer local made the message available after the handler.

CPython 3.14.11 produced `42:before` using a distinct catch target. Reusing the existing local name instead cleared that name when the handler completed. An ordinary local read failed with `UnboundLocalError`; a lexical closure over that same binding failed with `NameError`. A lambda that kept the exception as a default argument still printed its message. A nested-handler control verified restoration of the previous active exception by identity, followed by `None` outside both handlers. [Python except clause](https://docs.python.org/3.14/reference/compound_stmts.html#except-clause), [PHS exception contract](../../exceptions_v0_2.md), [Scored comparison](report.md#rethrow-and-replacement).

## Validate a dense pair before replacing live values

PHS, PHP 8.5.7 and Swift 6.2.3 each started with values 7 and 9. Inputs were the dense lists `[42, "8"]`, `[42, false]`, `[42]` and `[42, 0]`. Each test printed `7,9;7,9;7,9;42,0;`. PHS and PHP checked count, unpacked into fresh locals and tested both runtime kinds before publishing either value. Swift conditionally cast the array, checked its count and assigned a tuple after validation.

PHS's direct binding into existing typed locals had a different publication boundary. In the separate failure probe, the first write survived a checked conversion failure at the second binding. The staged version applies to dense input lists. Arbitrary keyed input needs a shape or key check before positional reads. [PHS destructuring evidence](phs-reference-index.md#flat-destructuring-conversion-and-publication-order), [Swift casting and assignment](https://docs.swift.org/latest/documentation/the-swift-programming-language/expressions/).

## Require an existing shared payload

PHS, PHP 8.5.7 and Rust 1.88.0 all printed `42,make,missing`. The client changed the object through the returned handle and read 42 through its original owner. The missing-value call constructed the authored failure once. Rust used an `Rc` around a record with interior mutation and reported its failure as a `Result`. PHP used a throwing RHS of coalescing. The PHS class-handle form rejected that expression, and the explicit null guard executed the required behavior through both branches.

[PHS shared-handle controls](phs-reference-index.md#shared-handle-coalescing-and-throwing-fallbacks), [Cross-file trigger](workflows.md#edit-change-the-payload-of-an-interface-slot), [PHP throw expressions](https://www.php.net/manual/en/control-structures.throw.php), [Rust lazy Option conversion](https://doc.rust-lang.org/std/option/enum.Option.html#method.ok_or_else).

## Guarded call with a writable field argument

Branch-local PHS, PHP 8.5.7 and Swift 6.2.3 each printed `0,7;revise,43,42;`. The first pair reports an absent return using a display fallback of zero and an unchanged state field of 7. The second call entered the writer once, returned 43 and updated the original field to 42. The state object and the optional writer were separate receivers.

The PHS controls separately verified that the argument owner is only checked after a writer is selected. An invalid reference argument still receives a preparation diagnostic, even if the only invocation would skip the guarded call. [PHS nullsafe call ledger](phs-reference-index.md#nullsafe-write-and-call-dispositions), [PHP nullsafe RFC](https://wiki.php.net/rfc/nullsafe_operator), [Swift optional chaining](https://docs.swift.org/latest/documentation/the-swift-programming-language/optionalchaining/), [Swift in-out parameters](https://docs.swift.org/latest/documentation/the-swift-programming-language/functions/#In-Out-Parameters).

## Caller slot borrow across suspension

The Rust future held an exclusive borrow of the caller's slot across a pending poll. Its next poll completed the update to 42. A caller read inserted between the two polls failed compilation. Swift accepted an async in-out call on a function local and rejected direct in-out access to an actor's stored property across suspension.

CPython 3.14.11 passed a shared mutable dataclass to a task. The caller read 7 while the task waited on an event and read 42 after task completion. PHS rejected the asynchronous writable reference declaration and accepted an owned integer transform followed by a caller-side assignment. The latter printed 42 after suspension and does not hold a borrow across the await.

[Rust polling and borrow control](systems-reference-index.md#rust-future-polling-and-captured-lifetime), [Swift in-out control](systems-reference-index.md#swift-async-in-out-access-and-actor-storage), [PHS async contract](../../async_await.md), [Python coroutine scheduler](https://docs.python.org/3.14/library/asyncio-task.html).

## Signed 64-bit minimum spellings

Branch-local PHS accepted a typed constant initialized with `-0x8000000000000000`. It matched the equivalent decimal arithmetic and passed an `int` call boundary. Generated C++ for the direct hexadecimal print used `INT64_MIN`. The standalone magnitude and the magnitude grouped inside parentheses before negation were rejected. A direct decimal spelling failed in a return expression but worked in a typed constant declaration and an integer-backed enum case. The signed octal minimum agreed with those declarations.

Rust 1.88.0 accepted both its signed suffixed decimal spelling and the grouped hexadecimal spelling, and rejected the unnegated decimal magnitude in an `i64` constant. On the tested 64-bit PHP runtime, `PHP_INT_MIN` and the decimal arithmetic produced integers. PHP's direct decimal hyphen form produced a float. JavaScript represented the value exactly using a BigInt literal. Its Number representation collapsed the minimum and its immediate successor to the same value.

[Rust unary overflow rule](https://doc.rust-lang.org/reference/expressions/operator-expr.html#overflow), [PHP integer overflow](https://www.php.net/manual/en/language.types.integer.php#language.types.integer.overflow), [PHS checked integer contract](../../integer_slice.md).

## Local recovery scan result

K8 models a parser scanning for a synchronization token, represented by tag 99. The [PHS probe](probes/recovery-block-result.phs), Node 22.23.1 in module mode and Rust 1.88.0 in Edition 2024 each printed `0,1,-1,` for a hit at zero, a later hit and exhaustion. The probes kept a nullable result through the search and mapped absence to −1 only at print time.

The JavaScript label exits a local statement and the Rust label exits a local expression with a value. The PHS function keeps the result typed and leaves the caller in charge of the next parser step. Its explicit inputs also expose the cost of extracting a scan from code that already has parser state in scope. This is a reduced parser operation. [JavaScript label evidence](script-reference-index.md#ecmascript-label-sets-and-named-transfers), [Rust block result](systems-reference-index.md#rust-loop-results-and-named-exits).

## Typed recovery row traversal

The [PHS wrapper probe](probes/recovery-row-wrapper.phs), the Python nested-list control and the Swift 6.2.3 nested-array control all printed `-1,42,0,`. This distinguishes an empty row from a row whose first item is zero. Python's annotations describe the row shape for static tooling. Swift and PHS enforce their accepted row shapes at compilation.

Splitting the PHS wrapper, scanner and caller across three files produced the same initial result on the project-native path. An entry edit added a second item to the 42 row and appended a new empty row. Resident and fresh generated artifacts matched, and native execution printed `-1,42,0,-1,`. The scanner needed no count parameter. The original nested-vector workflow establishes the direct traversal failure on both compiler paths. [Project-native revisions](workflows.md#editing-a-typed-recovery-batch-across-files), [Python for statement](https://docs.python.org/3.14/reference/compound_stmts.html#the-for-statement), [Swift for-in statement](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Statements.md#for-in-statement).

## Writable nested row edit

The [PHS mutation probe](probes/writable-nested-row.phs), PHP 8.5.7 and Rust 1.88.0 in Edition 2024 each printed `7:42`. The update reached the stored row while a separately held source row retained 42. The Rust probe explicitly cloned the row before insertion. The PHP probe detached the loop reference afterward.

A two-file PHS project put the typed helper in a separate unit. Replacing the helper call in the entry with direct nested assignment failed identically on resident and fresh paths and preserved the generated files. Restoring the call with an explicit zero produced `0:42` after native compilation and matched fresh artifacts. [PHS write admission](phs-reference-index.md#nested-hash-writable-traversal), [PHP reference traversal](https://www.php.net/manual/en/control-structures.foreach.php), [Rust mutable HashMap values](https://doc.rust-lang.org/std/collections/struct.HashMap.html#method.values_mut).

## Contiguous token window edit

The [PHS probe](probes/token-window-replacement.phs), the CPython control and Swift 6.2.3 in Swift 6 mode replaced positions 1 through 2 of `[0,1,2,3]` with `[8,9,10]`. Each produced `[0,8,9,10,3]`. They then inserted a value through an empty range and deleted two values with an empty replacement, ending at `[7,9,10,3]`.

The separately assigned PHS and Swift values retained 1 at index 1. Python's second binding referred to the same list and saw 8. The PHS helper rejected reversed or out-of-range bounds before writing. The comparator calls used valid bounds because each language's invalid-range policy is separate from the replacement operation scored here. [PHS vector ownership and writes](../../vector_slice.md), [Python slice assignment](https://docs.python.org/3.14/reference/simple_stmts.html#assignment-statements), [Swift range replacement](https://developer.apple.com/documentation/swift/rangereplaceablecollection/replacesubrange(_:with:)).

## Finish the original token scan after replacement

The [PHS probe](probes/stable-token-traversal.phs), PHP 8.5.7 and Swift 6.2.3 each printed `0,7,42,:8,10,` when the replacement was published on the first visit. The prefix shows the completed scan and the suffix shows the caller's final batch.

In a two-file PHS project, removing the snapshot and iterating the mutable parameter directly changed the native trace to `0,10,:8,10,`. Restoring the snapshot recovered the original trace. Changing the caller's replacement to empty still completed the original traversal. The resident and fresh project outputs matched at each revision. [PHS value iteration](../../array_semantics.md#value-iteration), [PHP traversal edits](script-reference-index.md#php-foreach-under-source-edits), [Swift Array](https://developer.apple.com/documentation/swift/array).

## Defer reinserted ordered table entries

The [PHS probe](probes/ordered-table-reinsert.phs), JavaScript on Node 22.23.1 and Rust 1.88.0 in Edition 2024 each printed `a=0,c=8,:20,9`. The current pass saw the updated value of the surviving c entry. It skipped the retired b entry and deferred both the reinserted b and the appended d. The final lookups recovered both deferred values.

The JavaScript control saved references to the original entry objects and used an identity check before every visit. Saving only the keys caused b=20 to be visited during the current pass. The Rust control kept an ordered vector of optional slots and captured its initial length before editing the slots. H2 covers the smaller append-only operation. [PHS hash traversal](../../collection_traversal.md#protocol), [JavaScript live Map evidence](script-reference-index.md#ecmascript-map-live-traversal-and-entry-identity).

## Pass a defaulted entry to a typed mutator

The [PHS probe](probes/defaulted-entry-mutator.phs), PHP 8.5.7 and Swift 6.2.3 each printed `1:F8`. The update preserved the present zero as the mutator's starting value. The missing entry invoked its fallback once, then stored the incremented result. The scored case uses a synchronous mutator with normal return. PHS stages the value and publishes it after completion, so this case does not establish write-through during the call or after a throw.

A two-file native PHS project reproduced the trace. One edit attempted indexed coalescing assignment through the hash reference parameter and failed preparation. A separate edit tried to pass the indexed slot to the mutator and failed the stable-storage check. Both failed identically on resident and fresh builds and preserved the generated files. Restoring the staged path and changing the increment to two produced `2:F9` natively, with matching fresh and resident artifacts. [Swift defaulted subscript](systems-reference-index.md#swift-dictionary-default-subscript-writeback), [Rust mutable entry comparison](systems-reference-index.md#rust-occupied-and-vacant-hash-entry-operations).

## Compound update with an intervening write

The [PHS probe](probes/indexed-old-value-writeback.phs), CPython 3.14.11 and the explicit Rust 1.88.0 sequencing control printed `42:9`. The right operand wrote 100 to the destination and 9 to another slot before returning 35. Addition used the original 7, and the independent write of 9 survived. Primitive Rust `+=` on the same slot instead printed `135:9`.

In a two-file native PHS project, moving the helper call into a statement before the compound update changed the trace to `135:9`. Restoring the original expression recovered `42:9`. Resident and fresh generated artifacts agreed at every revision. [PHS old-value contract](../../expression_evaluation.md#compound-updates--2026-10-10), [Python subscription writeback](python-reference-index.md#subscription-writeback-after-a-right-hand-side-edit), [Rust assignment order](systems-reference-index.md#rust-compound-assignment-evaluation-order).

## Register a handler during Python class creation

A CPython 3.12.3 probe used a handler class header with tag zero and a descriptor that saved its declared field name. The base's subclass hook checked the name before publishing the new handler in the registry. A second declaration with the same tag raised ValueError. Its name did not bind, and the registry still resolved zero to the first handler. This producer states its own registration policy. The class hooks supply timing and dispatch. [Python subclass hook evidence](python-reference-index.md#python-cooperative-subclass-hooks).

## Remove a required parent constructor call

The [PHS probe](probes/required-parent-constructor.phs) printed 42. A two-file project put both class declarations in one model unit and the caller in another. Removing the explicit parent call failed with an argument count mismatch in both resident and fresh builds and preserved the generated files. Restoring it recovered matching generated artifacts and native output 42.

The same edit and recovery passed with the base and child in separate units. An earlier diagnostic came from the probe splitter cutting the base declaration at an internal blank line. Splitting at the class declaration boundary corrected the input. The equivalent PHP constructor edit succeeded at object construction and raised Error when reading the uninitialized property. The Swift comparison is reference-based. [PHS inheritance](../../inheritance_v0_2.md), [Swift initializer delegation](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Initialization.md#initializer-delegation-for-class-types).

## Checked cursor construction

The [PHS factory probe](probes/nullable-cursor-factory.phs) and PHP 8.5.7 printed `C-1:0`. The construction marker ran only for the accepted index zero. The rejected negative index yielded absence before allocation. Returning null directly from a PHS constructor failed preparation with a void-return diagnostic.

The Swift comparison is reference-based. A failable initializer creates an optional initialized value. Failable delegation propagates nil to the caller. A nonfailable override can strengthen a failable initializer, while an override cannot make a nonfailable parent initializer failable. [Swift failable initializers](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/LanguageGuide/Initialization.md#failable-initializers).

## Remove a refined reader parent interface

The [PHS probe](probes/refined-reader-upcast.phs) and PHP 8.5.7 printed 42 through a function taking the parent interface. The intermediate caller already held the refined interface.

In a five-file PHS project an edit removed `extends Reader` from the refined interface and declared the same read signature directly. The implementation and caller stayed unchanged. Resident and fresh compilation both rejected the conversion at the consuming call in `api.phs`. The failed edit preserved prior artifacts. Restoring the declared ancestry recovered matching artifacts and native output 42. The edited PHP variant instead failed with TypeError when the typed consumer was called. The Rust supertrait coercion is reference-based. [PHS inheritance](../../inheritance_v0_2.md), [Rust trait upcasting](systems-reference-index.md#rust-trait-object-upcasting-and-erased-capabilities).

## Rename only an interface implementation parameter

The [PHS probe](probes/interface-label-edit.phs) kept a named call at an explicit zero and separate interface and concrete defaults. A four-file native project initially printed `0:7:42`. Renaming only the implementation parameter preserved that trace. Changing the concrete default to 99 produced `0:7:99`. Renaming the interface label rejected the unchanged caller during preparation and preserved prior artifacts. Reverting that label recovered the build. Fresh and resident outputs agreed throughout. PHP 8.5.7 admitted the implementation rename but rejected the unchanged named argument when called. The Swift argument-label comparison is reference-based. [PHP signature comparisons](script-reference-index.md#php-and-phs-interface-parameter-names-and-defaults), [Swift parameter names and labels](https://raw.githubusercontent.com/swiftlang/swift-book/main/TSPL.docc/ReferenceManual/Declarations.md#parameter-names).


A standalone follow-up added a named call on the concrete `Layout` value after the implementation parameter was renamed. The old label `slot:` still worked through the unchanged interface-typed caller, while the concrete call diagnosed `Unknown named argument: slot on Layout::read`. Changing only that concrete call to `index: 5` restored execution and printed `0:7:42:5`. The two call sites are checked against different declarations.


Changing default availability had a different result from changing the default value. Removing the default only from the implementation rejected the override even after the concrete zero-argument call was removed. Removing it only from the interface produced the same override diagnostic. Removing both defaults and making both formerly omitted arguments explicit restored `0:7:42`. The PHS contract requires matching optional parameter positions while allowing selected default values to differ. PHP 8.5.7 admitted the variant with a required interface parameter and an optional implementation parameter. Its unchanged zero-argument call through the interface returned the implementation default. [PHP signature comparison](script-reference-index.md#php-and-phs-interface-parameter-names-and-defaults). [Override contract](../../inheritance_v0_2.md#abstract-types-and-overriding).


The default-value selection was also visible through constructor effects. A `Rate` default logged `R`; the `Alternate` implementation default logged `A` after the PHS base constructor. On the same object, an interface-typed omission selected `Rate`, while a concrete-typed omission selected `Alternate`. PHP selected `Alternate` for both. Both runs skipped default construction when given an explicit object. The PHS variant spelling a constructor argument inside the default was rejected under the zero-argument default rule. [PHS object defaults](../../compiler_entry_v0_2.md), [PHP comparison](script-reference-index.md#php-and-phs-interface-parameter-names-and-defaults).


## Promise rejection tracking and Node notification

ECMA-262 invokes its rejection tracker when a promise rejects without a handler. The first reaction registered on a rejected promise that was still marked unhandled invokes the tracker with the handle operation. The host can decide how to report these transitions. In Node 22.23.1, a handler attached from a queued microtask ran without either process event. Another handler attached from `setImmediate` ran after `unhandledRejection` and before `rejectionHandled`. Both events identified the original late-handled promise. PHS S1 covers direct await and its effects. Node process notifications are host behavior outside the scored language comparison. [ECMA-262 rejection tracker](https://262.ecma-international.org/16.0/#sec-host-promise-rejection-tracker), [Node process events](https://nodejs.org/docs/latest-v22.x/api/process.html#event-unhandledrejection).

## PHP dynamic function acquisition and label binding

PHP 8.5.7 evaluated `$name(...)` to acquire a closure for a function with a parameter named `value`. Both a direct call by string name and a call through the closure accepted `value: mark($trace)` and returned 42. A call through the closure with the label `renamed` recorded the argument effect before raising an unknown named parameter error. Changing the string to a missing function name caused acquisition to raise immediately. A direct call using that missing name raised before the argument marker ran. The PHS indirect-call control documents positional binding to a typed callable and rejection of the explicit label. [PHP first-class callables](https://www.php.net/manual/en/functions.first_class_callable_syntax.php), [PHP named arguments](https://www.php.net/manual/en/functions.arguments.php#functions.named-arguments), [Indirect invocation comparison](script-reference-index.md#php-argument-unpacking-and-keyed-binding).
