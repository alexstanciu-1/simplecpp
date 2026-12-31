# Expression evaluation — v0.2
Doc Status: normative

For PHP result operations the [active value rules](error_values_and_take.md#php-result-operations)
supersede earlier presence, truth, fallback, comparison and cast rules below.

## Current eager operand order (2026-11-08)

For eager binary operations, v0.2 leaves operand evaluation order to the native C++
implementation. Source programs cannot rely on either operand running first, on
which operand failure is observed first, or on a sibling's effects occurring
before a failure. Grouping, operand conversions, and the operation's runtime
checks still apply. Lazy operators retain their short-circuit rules.

This amendment supersedes the eager operand ordering and snapshot requirements
in the earlier decisions below and in operator-specific descriptions. A backend
may still sequence operands. Such sequencing describes that lowering only.

The [source result contract](carrier_slice.md#implicit-checked-payload-access)
requires source-order evaluation when an operation implicitly accesses a result
payload. Each reached check completes before the next operand is evaluated.

## PHP scalar field stores through selected shared owners

For `$owners[key()]->x = rhs()`, `($owners[key()])->x = rhs()` and
`factory()->x = rhs()`, select and check the shared class handle once before
evaluating the RHS. The indexed form uses ordinary checked vector or hash
lookup. Keep the selected owner alive through assignment conversion and the
store. If the RHS replaces the indexed slot, the selected object receives the
write. A lookup or empty-owner failure skips the RHS. If the RHS throws, its
earlier effects stand and the assignment performs no store. The ordinary
field visibility and readonly rules apply.

## PHP shared fields and numeric compounds through indexed owners

A checked vector or hash lookup can also select a shared owner for a direct
store to a shared class field, including a nullable field, or for an admitted
numeric compound assignment. A compound assignment snapshots the old field
value before evaluating the RHS and follows the compound update rules below.

## PHP scalar field writes through inline vector elements

A writable vector in local, parameter or instance-field storage can supply
a checked inline struct slot. Field and index projections compose while each
step provides writable storage. For example, `$tree->nodes[$id]->generation++`
updates only the selected integer even when another field owns a string.
`$tree->nodes[$id]->name = $name` replaces the selected string using ordinary
string ownership rules. Other fields and independent vector copies retain
their values.

Keep a selected shared owner alive while evaluating the index and through the
store. Evaluate each reached index once and check it before evaluating the RHS.
Apply normal visibility, private setter, readonly and borrow checks at each
storage boundary. Scalar assignment, compound assignment, increment and
decrement retain the ordinary conversion and result snapshot rules.

An inline slot borrows its containing storage. Reject a suspension or an
index or RHS that could invalidate a previously selected inline slot. In
particular, a call that replaces the element or clears its vector cannot
supply the RHS. Retaining the outer object alone does not stabilize its
vector. A failed check or conversion performs no store.

## Typed hash and boxed keyed writes (2026-11-12)

For a typed hash, `mixed`, or `dynamic` keyed write, native C++ call-argument order applies
to the validated key and the converted RHS. A successful store evaluates each once.
If either argument throws, the store does not run. Effects already performed by
an argument remain observable. Source code cannot depend on which argument runs first.

## Earlier decisions

Agreed 2026-10-10. This amendment defines eager binary operand sequencing for
Simple C++ v0.2. It supersedes the previous order-independent operand restriction
and unspecified ordering of operand failures, including integer exponentiation.
It is a stronger guarantee than the general expression-order rules of PHP or C++;
it does not promise that the legacy generator implements this amendment.

## Eager binary operations

For a supported eager binary operation:

1. Evaluate the left operand once and complete its selected operand conversion.
2. Preserve that converted value, then evaluate the right operand once and complete
   its selected operand conversion.
3. Perform the selected operation on those two values.

A failure stops subsequent evaluation, conversion and computation. Earlier effects
are not rolled back. If the operation itself fails, both operands have already
completed. A right-side write cannot retroactively change the left scalar value.
Snapshots obey ordinary type semantics, not recursive deep-copy semantics: copying
a shared container value preserves its shared identity.

The rule applies uniformly to admitted arithmetic, power, bitwise/shift, comparison,
strict identity, concatenation and eager logical xor. It does not add operand types,
numeric promotions, overloaded operators or new assignment targets. Ordinary
expression admission still applies; operands cannot introduce implicit locals.
Presence comparisons against literal null observe the other operand once without
copying or consuming its payload or ownership handle.

Grouping and associativity still determine the expression tree. For example,
`a() + b() * c()` evaluates a, b, c in that order, computes the product, then adds.
Power remains right-associative, without reversing operand evaluation order.

## Lazy expressions and other constructs

### PHP-first logical slice — 2026-11-04

In the active PHP-first v0.2 compiler, `!`, `&&` and `||` interpret each operand
independently through the existing condition-truthiness contract. Bool, int/int64,
uint8/byte, float/float64 and string may be combined freely. The result is always bool, not
one of the operand values. This supersedes narrower bool/bool or numeric/numeric
logical admission for this slice, including earlier exclusions of string operands
and bool/numeric mixing. It does not broaden eager logical xor or value conversions.

Bool uses its value; numeric zero, including signed floating zero, is false.
Strings are false only when empty or exactly `"0"`. Direct null operands remain deferred. Byte/uint8 uses integer zero/nonzero truthiness. A condition conversion is not a typed bool conversion.

Negation evaluates one operand once and inverts its truthiness. AND evaluates the
RHS only when the LHS is true; OR evaluates it only when the LHS is false. Reached
operands are evaluated once. All operands undergo static checking and dependency
registration, including an RHS that is skipped at runtime.

The three syntax flavors share precedence: prefix `!`, multiplicative, additive,
relational, equality, `&&`, then `||`, from tightest to loosest. Prefix negation
nests rightward; binary levels associate left. Parentheses override grouping.
This slice adds no keyword `and`/`or`/`not`, eager xor or other unary operators.
Short-circuit behavior remains required independently of deferred eager-order work.

### Other lazy constructs

Logical and/or evaluate the left condition first and evaluate the right only if
needed. Ternary, Elvis and coalescing retain their existing branch-selection rules.
Placing them inside an eager operand does not evaluate skipped branches. Both
operands/branches remain subject to compile-time validation even when unreachable
under a constant condition.

Assignment, calls, construction, indexing and removal retain
their separately documented receiver/argument/key/store contracts. This amendment
does not change their admission rules.

## Compound updates — 2026-10-10

For an admitted compound assignment, resolve the writable destination once and
retain any required object owners. Read and preserve its old value, including
the selected left operand conversion, before evaluating the RHS once. Compute
with those values, complete the write-back conversion/check, then store into the
original destination. The expression returns a value snapshot of the updated
destination, not a reference. A destination/null-owner failure precedes RHS effects.

For example, if `$x` is 10 and `change($x)` sets it to 100 and returns 3,
`$x += change($x)` stores 13. On RHS/computation/conversion failure, no compound
write-back occurs; earlier RHS effects remain. Numeric mixed/dynamic stored-kind
validation uses the preserved left value's kind, not a kind substituted by the
RHS. Existing kind-change errors remain; text concatenation keeps its text contract.

For a numeric or string field, including nullable storage and conditional
assignment, reached through a unique owner, preparation requires proof
that the selected allocation stays live through the RHS. A move, replacement, or
writable reference to the selected owner slot during the RHS is rejected before
lowering. A call may supply the RHS when it cannot invalidate that slot.

Ordinary admitted value expressions, including fields, calls, nested updates and
lazy expressions, may be RHS operands. They may not introduce implicit locals.
Indexed destinations follow the existing-element path contract in
[array semantics](array_semantics.md#indexed-compound-updates).
Published mutable vectors and hashes with narrow integer elements use the
scalar element's operator and write-back rules.

The AST and prepared facts retain compound-assignment intent and its selected
operator/conversions. Direct C++ `+=` is permitted only when equivalent ordering,
conversion and lifetime are established; it is not the general lowering contract.

## Postfix update of an indexed coalescing assignment

PHP permits `($table[$key] ??= $fallback)++` and the corresponding `--` on
a writable hash entry of type `int`, including a hash reached through a
writable indexed path. Evaluate reached keys once and use their saved
values for the conditional store and postfix update. An existing counter
skips the fallback. A missing counter initializes first, then the update
uses that entry. A missing intermediate entry follows the ordinary checked
lookup rule.

The fallback must preserve the selected destination through initialization.
If evaluation, conversion or insertion fails, the postfix update does not
run. The postfix result is the counter value immediately before the
increment or decrement, including the initialized value on the missing
branch.

## Lowering

The backend must enforce the source order rather than inherit native C++ operator
or function-argument ordering. Ordered converted value temporaries are sufficient.
Temporary storage and helper code may be eliminated only when observable behavior,
including conversion failures, effects and lifetime, is preserved. The requirement
does not itself mandate heap allocation or a runtime-dispatched operator path.

## Canonical numeric logical XOR — 2026-10-19

Logical `xor` admits canonical int/int, float/float, int/float and float/int.
Each operand independently converts to bool: numeric zero is false, including
both signs of floating zero; nonzero values, infinities and NaN are true. There is
no common arithmetic promotion or conversion from float to int. The result is
plain bool, true exactly when the converted truth values differ.

Evaluation is eager and ordered: evaluate and complete the left truth conversion,
save that bool value, then evaluate and complete the right truth conversion.
Either left truth value reaches the RHS; a failure stops subsequent work and
preserves earlier effects. XOR retains its lower-than-assignment precedence.

The same four payload pairings apply to admitted nullable carriers. Each
reached nullable operand must first supply its payload through checked
extraction. A result operand requires explicit extraction under the
[source result contract](carrier_slice.md#implicit-checked-payload-access).
Bool/numeric mixing, strings, fixed-width expansion, equality and writable
updates are outside this amendment.


## Canonical numeric carrier updates — 2026-10-19

Prefix/postfix `++` and `--` admit nullable carriers with canonical int or float
payloads on established writable destinations. Resolve the destination once,
require its present payload, then update that payload once using scalar numeric
mutation. The carrier remains present. An empty carrier fails before mutation.
The [source result contract](carrier_slice.md#source-result-use) requires
extracting a result payload into ordinary writable storage before updating it.

The source result is a carrier value snapshot: prefix returns the updated value;
postfix returns the old value. Neither result is addressable or aliases storage.
Later replacement of the destination cannot alter either snapshot. Earlier successful
updates remain visible if a later expression fails. Native runtime prefix may return
the original carrier by reference, but lowering must copy its result at the source
expression boundary. Native postfix returns an independent old carrier value.

For PHP locals, writable parameters, instance fields and scalar static properties, the
[scalar write contract](compiler_scalars_v0_2.md#php-carrier-operands-and-writes)
also covers published fixed-width payloads and compounds. A consumed field
step occupies the whole RHS of an existing local initialization or assignment.
A consumed field compound uses the parenthesized property expression form.
This does not extend indexed updates or nested payloads.


## Mixed canonical numeric ordering — 2026-10-19

For `<`, `<=`, `>` and `>=` between canonical int and float, in either order,
convert the int operand to canonical float and then perform floating comparison.
This rule applies to plain operands and admitted scalar carriers after checked
payload extraction. Each operand's snapshot, extraction and conversion completes
left-to-right before computation; a left extraction failure suppresses RHS evaluation.
The result is plain bool. Absent/error/sentinel carriers fail extraction, rather than
normalizing to zero or ordering their states.

Integer-to-float rounding is observable. For example,
`9007199254740993 > 9007199254740992.0` is false after rounding the integer to float;
`<=` is true for that pair. This is floating-domain ordering, not an exact
mathematical comparison of the original integer and float. Comparisons involving
NaN are false for all four operators; signed zeros compare equally, and infinities
follow floating ordering. No rounding-mode controls are introduced.

This amendment does not admit mixed equality/identity, float/mixed spaceship,
bool/numeric ordering or additional fixed-width domains. Their contracts remain
separate. It introduces no runtime implementation changes.


## Float-destination mixed compounds — 2026-10-19

For admitted `+=`, `-=`, `*=` and `/=` with a canonical float destination payload
and canonical int RHS payload, convert the extracted int RHS to canonical float
before computation. Plain and scalar-carrier operands use the same directional
rule. Compute a float, finish conversion/wrapping to the destination carrier, then
write once into the retained original destination. The expression returns an
independent destination-typed value snapshot.

The compound ordering above remains unchanged: stabilize destination and snapshot/
extract its old float value before evaluating RHS; evaluate, extract and convert
RHS before computation and write-back. RHS effects remain if a later operation
fails. Integer zero divisors throw `division_by_zero`, including NaN or infinite
left payloads. Other arithmetic follows the existing float contract.

Integer-to-float rounding is observable: a float destination initially 0.0 updated
with `+= 9007199254740993` stores 9007199254740992.0. No exact-integer arithmetic,
narrowing or new boundary-conversion rule is introduced. This does not admit
int-destination/float-RHS compounds, indexed destinations, fixed-width payloads or
non-arithmetic mixed compounds. Ordinary assignment and parameter conversions are
unchanged; operator promotion does not grant implicit conversion at those boundaries.


## Cross-family matching-payload strict identity — 2026-10-19

`===` and `!==` admit distinct nullable, result, result_or_false and result_or_bool
carriers with matching canonical int, float, bool or string payloads. The result is
plain bool. Snapshot the complete left operand, then the complete right operand,
then compare normalized source-visible values using the shared strict-identity
contract. Absent/error/sentinel states are compared without checked extraction.
An unequal or unavailable left state does not suppress RHS evaluation; a source
exception does. RHS mutation cannot change the saved left state.

Successful carriers compare by scalar identity regardless of family. Empty nullable
represents null; false/true sentinels represent their bool values; structured Result
errors retain their structured identity. Thus a false sentinel can be identical to
a successful bool false payload, but not integer zero or an empty string. Comparison
does not alter either stored state. Float signed zeros compare identically, NaN is
non-identical even to itself, and strings retain complete byte identity. `!==`
negates `===`. Ordinary cross-family equality and mixed-payload admission remain
separate; this amendment does not broaden those domains.


## Mixed canonical numeric strict identity — 2026-10-19

`===` and `!==` admit canonical int/float in both operand orders, plain or carried
by nullable, result, result_or_false and result_or_bool. Preserve each original
numeric kind: successful int and float payloads are never identical, even when
numerically equal. No integer-to-floating promotion or checked payload extraction
occurs. Ordinary mixed numeric equality is not admitted by this amendment.

Carriers still compare normalized visible states: two empty nullable values are
identical; matching bool sentinels are identical; structured Result errors compare
all their identity metadata. Null, bool sentinel, error and numeric payload kinds
remain distinct. `!==` negates `===`; both return plain bool. Full left and right
states are eagerly snapshotted in source order before comparison. A source failure
stops later evaluation, but an unequal or unavailable state does not. Runtime
comparison does not mutate either state. The source snapshot and exception rules
above apply equally to scalar prerequisites and carrier forms.

Bool/numeric, string/numeric, fixed-width extensions, nested payloads, ordinary
mixed equality and floating spaceship remain separate admission decisions.


## Bool/numeric strict identity — 2026-10-19

`===` and `!==` admit canonical bool/int and bool/float in both orders, plain or
carried by nullable, result, result_or_false and result_or_bool. Normalize each
operand independently under the shared strict-identity contract. Successful numeric
payloads never match bool payloads: false differs from integer or floating zero,
and true differs from any nonzero number, infinity or NaN. No truth conversion or
numeric promotion occurs.

A bool payload can match a numeric carrier's bool sentinel: false matches a false
sentinel, and true matches a true sentinel. This compares visible values without
changing stored state or confusing a numeric payload with a sentinel. Empty
nullable remains null; structured Result errors compare complete identity metadata.
Matching null, bool sentinel and error states follow the existing normalization
rules independently of declared payload kinds. `!==` negates `===`.

Both complete operand values are eagerly snapshotted left-to-right. Unequal or
unavailable states do not suppress RHS evaluation; source failures do. RHS effects
remain on failure, and RHS replacement cannot alter the saved left state. Ordinary
bool/numeric equality, logical mixing, strings, fixed-width/nested extensions and
updates remain separate; this amendment admits strict identity only.


## Heterogeneous string strict identity — 2026-10-20

`===` and `!==` admit canonical string/int, string/float and string/bool in both
orders, plain or carried by nullable, result, result_or_false and result_or_bool.
Each operand normalizes independently under the shared strict-identity contract.
Successful string payloads never match numeric or bool payloads, including empty
and numeric-looking strings. No string parsing, truth conversion, numeric promotion
or checked extraction occurs.

Matching null states, bool sentinels and structured Result errors can compare
identically across different declared payload kinds. A string carrier's false/true
sentinel can match a successful bool payload; its successful string payload cannot.
Stored states remain distinct and unmodified, including complete string bytes,
numeric representations and error identity metadata. `!==` negates `===`; both
return plain bool.

Complete operands are eagerly snapshotted left-to-right. An unequal or unavailable
state still evaluates RHS; a source exception stops later evaluation. RHS
replacement cannot alter the saved left state, and earlier RHS effects survive a
later failure. This amendment admits strict identity only. Ordinary heterogeneous
equality, concatenation, logical mixing, spaceship, updates, fixed-width types and
nested payloads retain their separate admission boundaries.


## Mixed numeric ordinary equality for nullable and Result — 2026-10-20

`==` and `!=` admit canonical int/float in both orders for plain scalars,
nullable/nullable, nullable/plain, plain/nullable, result/result, result/plain and
plain/result. Here result is the structured-error carrier. Both operators return
plain bool. This does not admit cross-family or bool-sentinel carrier combinations.

Compare present payloads by converting int to float and using floating numeric
equality, including its rounding at large integer magnitudes. Signed zeros compare
equal; NaN compares unequal even to itself. `!=` negates `==`. This is distinct
from strict identity, where successful int and float payloads remain different kinds.

Two empty nullable values compare equal and empty versus present/plain compares
unequal. For PHP, structured result failure throws before the next operand
or comparison, as specified by [result operations](error_values_and_take.md#php-result-operations).
For other flavors the earlier result comparison rules remain in force. Two
failures compare equal under ordinary equality and failure differs from
success. Strict result identity compares structured error contents.

Snapshot complete carrier operands eagerly from left to right, then compare their
states. Only present payload comparisons perform numeric promotion; no guarded
payload extraction or carrier-to-carrier conversion is inserted. Plain scalar
operands use the existing numeric conversion path. Unavailable or unequal states
do not skip RHS evaluation; source exceptions do. RHS replacement cannot alter the
saved left value, and earlier RHS effects survive a later source failure. Comparison
does not change stored states, numeric representations or error details.

Sentinel carriers, cross-family equality, other payload kinds, spaceship, updates
and fixed-width/nested extensions remain separate.


## Mixed numeric ordinary equality for sentinel carriers — 2026-10-20

`==` and `!=` also admit canonical int/float payload pairs in both orders for
same-family result_or_false or result_or_bool carriers, and either carrier versus
a plain numeric operand. This does not admit cross-family ordinary equality.

Present payloads compare with int-to-float numeric equality, including rounding,
signed-zero equality and NaN inequality. Matching sentinel states compare equal;
different sentinel states compare unequal. Either sentinel is unequal to every
present numeric payload or plain number, including zero and one. No bool-to-number
truth conversion or absent-payload extraction occurs. `!=` negates `==`.

Complete operands are eagerly snapshotted left-to-right before comparison.
Unavailable or unequal states do not skip RHS; source exceptions do. Preserve
saved-left snapshots across RHS replacement and retain earlier RHS effects when a
later source operation fails. Comparison preserves the stored state and payload
representation. Strict identity, bool payloads, matching-payload strings, fixed-width
and boxed behavior are unchanged. Other payload pairs, cross-family equality,
spaceship and updates remain separate.


## Cross-family matching non-bool ordinary equality — 2026-10-20

`==` and `!=` admit distinct pairs of nullable, structured Result, false-sentinel
and bool-sentinel carriers with matching canonical int, float or string payloads.
The result is plain bool. Both present payloads compare by scalar equality:
float NaN is unequal, signed zeros equal, and strings compare complete bytes.
Matching false sentinel states compare equal across the two sentinel families.
Different unavailable states (null, structured error, false, true) compare unequal,
as does any unavailable state versus a present payload, including zero or empty
string. `!=` negates `==`; no truth conversion or unavailable-payload extraction
occurs. Stored states and error metadata remain unchanged.

Evaluate and snapshot each complete operand left-to-right before comparing states.
Unavailable states do not suppress RHS evaluation. A source exception stops later
evaluation; earlier effects remain visible. RHS replacement cannot change the
saved left operand. Comparison performs no write-back.

This extension leaves matching-bool and mixed-numeric cross-family ordinary
comparisons separate. Same-family/plain contracts and strict identity are unchanged;
fixed-width, boxed, nested and other payload domains are not admitted here.


## Cross-family mixed numeric ordinary equality — 2026-10-20

`==` and `!=` also admit canonical int/float payload pairs in both orders across
distinct nullable, structured Result, false-sentinel and bool-sentinel families.
The result is plain bool. Both present payloads compare by int-to-float numeric
equality, including rounding near ±2^53 and int64 limits, signed-zero equality and
NaN inequality. No stored payload representation is converted in place.

The cross-family state rules remain unchanged: matching false sentinel states
compare equal; different unavailable states and unavailable/payload pairs compare
unequal, including sentinel versus zero or one. `!=` negates `==`. No truth
conversion or unavailable-payload extraction occurs; error metadata is preserved.

Complete operand snapshots are evaluated eagerly left-to-right. Unavailable states
do not skip the RHS. Source failures stop later evaluation, while earlier effects
remain visible. RHS replacement cannot alter the saved left operand. There is no
comparison write-back. Strict identity and existing same-family/plain equality
are unchanged. Cross-family bool, other heterogeneous payloads, fixed-width,
boxed, nested, spaceship and update domains remain separate.


## Canonical-carrier completion policies — 2026-10-20

Matching bool cross-family ordinary equality preserves storage states: two bool
payloads compare by value; matching false sentinels compare equal across sentinel
families; sentinel versus wrapped bool remains unequal. Different unavailable
states are unequal. Strict identity and carrier/plain bool rules remain unchanged.
Heterogeneous bool/numeric and string/bool/numeric ordinary equality is rejected
in preparation; explicit conversion is required. Int-destination/float-RHS numeric
compounds likewise reject implicit narrowing. No runtime coercion is inferred.

Floating and mixed canonical numeric `<=>` promote int to float and return canonical
int -1, 0 or 1. Either NaN operand throws `unordered_comparison`. Guarded extraction
and source failures preserve their existing left-to-right precedence. Signed zeros
compare equal; infinities order normally.

Numeric `**=` and `%=` use [numeric power and remainder](compiler_scalars_v0_2.md#numeric-power-and-remainder) and the existing compound
snapshot/extraction/write-back protocol. Negative exponent and overflow errors
prevent compound write-back while preserving earlier RHS effects. The returned
value is a snapshot of the updated destination.

PHP string-carrier concatenation follows the [checked extraction rules below](#bounded-scalar-and-carrier-text-contexts--2026-10-20).


## Canonical scalar float strict identity — 2026-10-20

Plain canonical float operands admit `===` and `!==`, returning bool under the
same numeric identity rule already used for successful float carrier payloads.
Equal finite values and matching infinities are identical; positive and negative
zero are identical. NaN is non-identical to every value, including itself, without
throwing. `!==` negates `===`. This is value identity, not floating bit-pattern
identity; observing identity does not change either operand's representation.

Evaluate and snapshot the complete left value, then the right value, before
comparison. A source exception stops subsequent evaluation; unequal values do not.
RHS writes cannot change the saved left operand. No numeric promotion is introduced:
int/float strict identity still preserves their distinct scalar kinds. The throwing
NaN rule for spaceship is a separate operation contract. Fixed-width, boxed and
other payload capabilities are not expanded by this amendment.

## Bounded scalar and carrier text contexts — 2026-10-20

PHP `.` and `.=` operate on strings, including present string payloads of eligible
nullable carriers under the [PHP scalar contract](compiler_scalars_v0_2.md#php-carrier-operands-and-writes).
Binary `.` and eligible eager `.=` right operands admit result strings under the
[source result contract](carrier_slice.md#implicit-checked-payload-access).
Present strings retain all bytes, including embedded NUL. An empty string counts
as present. An absent nullable, either boolean sentinel, or a structured result
failure raises `carrier_no_value` when checked access is required.

For `.=` capture the destination once and extract and snapshot its old payload
before evaluating the right operand. If that first extraction fails, skip the
right operand and the store. A later failure also skips the final store and
preserves earlier effects. A successful compound write stores the new string in
the captured destination, wrapping it in the destination's original carrier family
when applicable. For binary `.` use the [eager operand order](#current-eager-operand-order-2026-11-08).

Use `$s ??= "";` before `$s .= $suffix;` to initialize an absent nullable string
explicitly. A fallback inside the right operand leaves the destination's payload
requirement in effect.

## v0.2 shared object identity — 2026-10-23

The frontend admits the existing shared strict-identity contract
for `===` and `!==` on shared object handles, including optional class/interface
values and explicit shared struct handles. Payload types must match or have an
admitted base/derived relationship in either direction. Ancestry is checked during
preparation and observed for invalidation; the backend does not resolve relationships.
Unrelated views and shared/nonshared pairs reject with an identity-specific diagnostic.

Both operands retain their original type and absence state. Evaluation snapshots
left before right, exactly once. No checked nullable extraction, pointee copy,
structural field comparison or ownership transfer is introduced. Compatible absent
handles compare identical; a present handle differs from absence. Native identity
uses the adjusted compatible base pointer. Ordinary `==`/`!=`, weak observation and
unique-handle identity admission are not added by this slice. Explicit null comparisons
continue through the existing presence operation. Both native output modes use the
existing runtime helper; prelowering keeps templates in middleware.

## Uniform one-layer carrier arithmetic — 2026-10-27

For `+`, `-`, `*`, `/` and `%`, the payload-state carriers `nullable<T>`,
`result<T>`, `result_or_false<T>` and `result_or_bool<T>` participate uniformly:
project at most one carrier layer from each operand, then apply the ordinary
numeric operand admission, promotion and calculation rules. The other operand
may be a plain admitted numeric value or another admitted carrier. The result
is the ordinary numeric result, not a reconstructed carrier. This supersedes
older same-family-only arithmetic admission where it conflicts.

Payload types must qualify before execution; absence cannot rescue an invalid
payload combination. No implicit recursive peeling occurs for a payload such as
`nullable<int>` inside `result<nullable<int>>`. Boolean, null, string, boxed,
container and ownership payloads gain no arithmetic permission from this rule.
Existing signed/unsigned incompatibility and operation-specific restrictions
remain in force. Type formation is a separate requirement.

Evaluate the left operand once, obtain its checked owned payload, and perform
its selected numeric conversion before evaluating the right operand. Then obtain
and convert the right payload before calculating. A missing payload, structured
error or either boolean sentinel fails checked extraction; none is replaced by
zero, false or a propagated carrier. Failure preserves prior effects and prevents
later evaluation. Owned scalar extraction remains valid after carrier mutation or
cleanup. This rule does not add carrier compound/update, equality, identity,
condition, text or explicit-cast admission; those have separate state policies.

Implementation coverage is tracked in the runtime-core completion plan; this
contract does not claim that every frontend or carrier public recipe is migrated.

## State-preserving carrier comparisons — 2026-10-27

Ordinary expressions and generic requirements use the same operator rules
for the same operand types, source flavor and requested semantics. A direct
operator entry is only one possible source of a decision. Resolution also
accounts for promotion, permitted projection and whole-value observations.
An available calculation grants no write permission. A compound operation
also requires a writable destination and an admitted conversion back to it.
Preparation preserves operand order, lazy edges and checked failures.

For PHP, apply the [result operation contract](error_values_and_take.md#php-result-operations).
First admit the comparator on the successful types. A plain peer contributes
its own type. Evaluate and snapshot each reached operand once, checking a
structured result before proceeding to the next operand. Failure throws even
when comparing two errors or when the successful types are strictly distinct.

Two payloads use the selected comparator. Mixed numeric equality applies
the ordinary promotion inside the payload branch. Strict identity distinguishes
integer and floating values. Two absent nullables compare equal. Absence and
a present value differ. Active boolean sentinels compare by boolean value,
including with admitted boolean peers. A sentinel differs from any nonboolean
payload and from null. Neither a boolean peer nor a null peer tests success.
Use `is_success` to test for a payload. Negate the completed comparison for
the inverse operators. The native diagnostic identity API remains independent.

Ordering uses checked one-layer extraction instead of state sorting, followed by
the payload ordering contract. A non-value state throws. Left extraction/conversion
precedes right evaluation, as for arithmetic. `<=>` retains its separately admitted payload domain and
NaN behavior. Boolean, string and numeric payload admission stays with each ordinary
operator group; these rules do not grant arbitrary cross-domain comparison.

These contracts define the completion target. Public-path implementation and source
frontend adoption are tracked separately; in particular, strict structured-error
identity and literal-sentinel routes must not be inferred from a scalar nullable proof.
