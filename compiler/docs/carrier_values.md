# Packed carrier conversions and payload operations

Doc Status: supporting

## Implemented boundary

Nullable and the three result families use the same packed conversions.
Nullable supports ordinary assignment and exact reference arguments.
Results support local initialization and compatible return forwarding.
[Source result use](../../specs/carrier_slice.md#source-result-use) defines
the checked operand list and excluded storage and argument contexts.

`?T` normalizes to the existing nullable<T> type-reference tree. PHP locals retain
this compiler's existing name-first grammar (`$item ?int = 12;`); parameters use
`?int $item`. The generic spelling works in every flavor.

```php
$item ?int = 12.75; // Existing checked typed-destination conversion, then wrapping.
echo $item + 5;     // Checked extraction, then ordinary int arithmetic: 17.
$absent ?int = null;
if (isset($absent)) { echo "present"; }
```

Explicit `false_sentinel` and `true_sentinel` literals select only published
alternate states. Sentinel protocols reject bool and nullable bool payloads.
Use a structured result for a successful false payload. Same-carrier
initialization preserves the complete state.

PHP publishes [`result<?int>`](../../specs/error_values_and_take.md#php-result-with-a-nullable-integer-payload)
for by-value returns, including direct async delivery, and local use. A null initializer constructs
a successful absent nullable. The outer `RESULT_SUCCESS` conversion bit retains
the inner conversion, including nullable wrapping or absence. An admitted
payload use keeps the outer storage in `checked_result` and passes the exact
nullable type to ordinary preparation. Lowering checks the outer slot once
before exposing the inner slot. `is_success`, `take`, forwarding and diagnostic
inspection continue to use the whole result. Direct echo prints the diagnostic
message on failure and delegates to ordinary nullable output on success.

Strict comparison of a nullable carrier with a null-typed operand reads the
carrier's presence in either operand order. An empty string is a present value.
Both operands are evaluated once, and a left carrier's presence is observed before
any effects from the right operand. This comparison uses the existing presence
binding without extracting or copying the payload.

In PHS, conversion of an implicitly extractable nullable scalar to
`mixed` or `dynamic` keeps absence as boxed null. A present payload uses
the destination's ordinary boxing capability, including false, zero
and empty strings. The source is evaluated once. An explicit cast
to the payload type still performs checked extraction.

PHP uses [active value semantics](../../specs/error_values_and_take.md#php-result-operations).
Use `is_success($r)` to test for a payload without extracting it. Zero, false
and empty strings succeed. Both boolean sentinels lack payloads. Ordinary
`isset` and coalescing require a payload with the corresponding capability.

Preparation selects the payload comparator from the ordinary scalar rules.
Sentinels compare by boolean value and differ from numeric and text values.
A reached structured error fails checked access before the next operand.
Conditions preserve short-circuiting. Explicit scalar casts may select the
ordinary boolean conversion for a sentinel. Arithmetic, bitwise operations
and ordering still require numeric payloads.

## Packed representation and ownership

`value_conversion` is now a constants/helper class, not a PHP enum instance. AST fields
store an integer with native uint16 intent:

| Bits | Meaning |
| --- | --- |
| 0..7 | Existing scalar operation, or explicit empty/sentinel construction operation |
| 8 (0x0100) | Checked extraction of the source carrier's payload |
| 9 (0x0200) | Wrap the converted payload in the destination carrier |

A float-to-nullable<int> conversion records floating_integer_checked/proven plus WRAP.
A nullable<int>-to-float conversion records numeric_floating plus EXTRACT. Transport
can combine both flags. Ordinary scalar conversion IDs remain unchanged. There is no
per-conversion allocation, descriptor list, second AST, or copied source/destination type.
The original expression and destination declaration already provide these identities.

`type_definition` owns shared transport entry points and delegates scalar work to the
existing generated handlers. Lowering consumes the code and original source type; it
does not repeat admission or range analysis. `ast_expression::type_def()` keeps the actual
type, while `value_type()` exposes one payload layer to operator/conversion planning.
Binary conversion facts retain extraction flags. Unary lowering uses its already-approved
operand's carrier binding. Native copying/reference rules remain explicit.

New `ast_isset_expression` owns one operand and only its normal prepared bool result.
Collection, reset and inspection traverse that operand. `carrier_sentinel_type_definition`
provides shared compiler-only literal identities; generated singleton subclasses do not
allocate per literal occurrence. Source sentinels have no standalone variable storage.

Carrier states are deliberately excluded from scalar constant propagation. A known null
scalar and an absent carrier are not interchangeable facts. Existing body watchers,
preparation queues and generation cleanup reset all affected facts, including nested
presence operands; no new retained session state or cleanup owner was added.

## Metadata and generated code

The generator defines family states and defaults. Metadata supplies extraction policy, payload access,
presence bindings and sentinel spellings/factories. Generator validation currently accepts
the reviewed ABI methods (value, has_value, is_true, from_false/from_true), rejecting unknown
bindings before output publication. The generated carrier definitions consume those bindings
and the existing provider-selected C++ names/headers. Compiler inventory version is 22.

Scalar handler algorithms, conversion permissions and operator promotion tables remain the
same. Their signatures now consume packed integers at the common boundary and plain scalar
operation codes internally. Application C++ remains template-free. Runtime storage, public
ABI and implementation algorithms are unchanged; reviewed runtime/scalar/CLI captures show
identical emitted native artifacts, with metadata plan/input digests updated.

Preparation retains one traversal, uses canonical type references and constant-time flag
operations, and does not inspect metadata or foreign bodies at source compilation time.
The scalar path has additional small shared method boundaries; native inlining can remove
them. No claim of measured native compiler performance follows from the PHP implementation.

## Deliberate departures and remaining work

Two accepted departures from the donor are explicit:

- Typed destinations authorize the existing checked payload conversions before wrapping;
  construction is not limited to an already-exact payload type.
- Null does not act as a false sentinel. Use false_sentinel explicitly.

PHP `take` extracts an exact payload and can expose the structured error from
`result<T>`. The diagnostic has type `Exception` and supports message, file and line inspection. Extract a result before member access, except for its
structured error. Nullable record access uses a checked receiver. See the
[PHP extraction contract](../../specs/carrier_slice.md#php-take-outputs).

An inline `result<Struct>` can hold a struct with direct shared fields.
Extraction copies the struct and retains its shared children. A failed
`take` preserves an existing destination and its shared children.

A PHP function returning `result<T>` can explicitly forward the diagnostic with
`return $error;`. The result constructor checks that the diagnostic is present.

Use `return new Exception("invalid port");` to create a failed result at the current source location.
Throwing the extracted exception preserves its dynamic class and object identity.
Automatic error propagation and `result<Exception>` remain deferred. PHP nullable numeric writes and string concatenation writes follow the
checked write contract. Further nested specializations remain deferred. Vector payload copies through a carrier are supported; this does not enable
arbitrary ordinary vector copying/arguments or new vector operations.

Presence/condition semantics are separate from native C++ implicit conversion behavior.
The generated source compiler explicitly lowers them; it does not depend on `if (carrier)`.
The existing evaluation-order debt remains in force; this slice uses the current emitter's
sequencing machinery and introduces no new general sequencing framework.

## Verification

`tests/carrier_values.php` checks all three flavors, packed codes, constant-fact isolation,
checked numeric conversions, explicit sentinels, nullable shorthand, both operand positions,
string byte/NUL preservation, vector payload copying, arguments/defaults/returns, reference
rejection, conditions/presence and short-circuiting. Separate native fixtures check empty/
sentinel extraction and dynamic conversion overflow.

The incremental sequence changes a used function's carrier family/payload, fails preparation,
retries without edits, recovers, deletes and re-adds it. It retains the unchanged consumer
AST and stable symbol entry, compares each successful emission with a fresh compilation,
and verifies no-op body reuse. Every successful native checkpoint is executed. Runtime
provider tests also cover extraction-policy generation and invalid binding rejection.

Final verification: 80 selected compiler CTests pass (3.70 s), style checks cover 164
compiler PHP files, and all 33 native fixtures pass. Carrier/vector/provider tests pass.
Generator captures retain 130 accepted/247 rejected runtime cases, 19/537 scalar cases
(with native scalar consumer compilation) and 17/37 CLI cases. Emitted native artifact
sets are identical to the preceding captures; only metadata plans/input digests changed.

Representative main-fixture timings, in milliseconds:

| Flavor | Native wall | Clang frontend | LLVM backend | Link command |
| --- | ---: | ---: | ---: | ---: |
| cpp | 192.98 | 40.81 | 28.62 | 69 |
| php | 153.52 | 27.93 | 21.68 | 60 |
| js | 160.89 | 26.99 | 24.84 | 64 |

O2/g0, libc++, Ninja8, mold, no PCH/LTO, prebuilt runtime and fresh instrumented application
objects. These are single verification measurements, not statistical flavor comparisons.
Frontend/LLVM trace totals and link-command work are distinct from wall time. PHP fixture
generation (including all flavor/incremental/fresh checks) took 145.08 ms; that is harness
work, not one application's compile time. Full results and generated fixtures are retained
in `/tmp/scpp-packed-carrier-native-complete/results.json` and its adjacent directories.

## Indexed collection payloads

A nullable collection with an admitted indexed payload uses the payload's
existing key, element and operation types. A keyed write or append
requires writable storage for the carrier. It resolves that storage
before evaluating the key and value, then checks presence when writing.
The native operation borrows the stored payload and updates it in place.

A compound write evaluates the key once and reads the old element before
the right-hand side. Write-back reacquires the payload in the same slot
and revalidates the element before replacing it. This keeps an instance
field attached to its original owner and prevents a payload borrow from
surviving a call that can clear the field. A conditional store uses the
payload's entry-presence operation to decide whether to evaluate the
fallback.

For a nullable collection stored as an element of a writable vector or
hash, the compiler saves the root and path keys. A write resolves that
path at the store. A compound operation resolves it for the old-value
read and again for the store. Failure to convert the new value leaves
the stored element unchanged.

## Proven scalar presence

Preparation preserves a dominating `isset` or strict null-comparison proof on a stable nullable
local, by-value parameter, or by-value foreach binding. The proof is
an occurrence fact, so the declared nullable type still governs
overload selection and boxing. A split scalar payload can be loaded
directly at an occurrence with that proof. A reassignment or access
that can write the storage through a reference invalidates the proof
for later reads. Other occurrences use the carrier's checked extraction.

Nullable strings use the same checked receiver projection for byte
reads and replacement. The string provider supplies the exact index
and byte types. A nullable index is checked as an ordinary required
operand, whether the string receiver is nullable or required.

By-value traversal of a nullable native vector or hash checks presence
when it obtains the original iteration bound. A subsequent cursor step
within that bound reacquires the live collection and copies the selected
element into the loop binding. Replacing an unvisited element remains
visible. Clearing the carrier causes the next reached selection to fail.

Authored owner collections use the checked payload borrow of their
internal optional layout. A read retains the selected owner. Replacement
and append stage the required owner before mutating the stored
collection. Clearing or replacing the collection leaves independently
retained owners alive.
