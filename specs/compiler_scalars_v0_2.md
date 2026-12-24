# Default-runtime compiler scalars

Doc Status: normative
Date: 2026-11-05
Scope: the active v0.2 PHP compiler; int/int64, null, bool, byte and float/float64.

## Availability and source values

The always-available default-runtime module supplies int64, null, bool, byte and float64.
Runtime metadata owns membership, source-name registration, literal policies,
representations and the supported conversion rules. There is no independent
per-type activation option in this slice. Optional-module loading and further
scalar/container types remain separate work.

`int` and `int64` name the same signed 64-bit type. `bool` admits `true` and `false`.
`null` is its own value type, distinct from void, false and an unknown value.
`byte` and `uint8` name the same unsigned eight-bit integer in 0..255, distinct from int64. It has no dedicated literal spelling in this slice. `float` and `float64` name the
same IEEE binary64 type; source values use decimal-point/exponent notation.

The spellings `true`, `false` and `null` are common to all three source flavors.
They are case-sensitive. Null is also a valid type nominator in every flavor.

## Written destinations authorize conversion

A written destination type is an explicit conversion boundary. No separate cast
expression is required for initialization:

| C++ flavor | PHP flavor | JS flavor |
| --- | --- | --- |
| `byte value = 8;` | `$value byte = 8;` | `let value: byte = 8;` |
| `bool ready = 1;` | `$ready bool = 1;` | `let ready: bool = 1;` |
| `null empty = null;` | `$empty null = null;` | `let empty: null = null;` |

This decision applies to the implemented typed local/global declarations. It does
not introduce implicit arithmetic promotion. Condition admission is separately
defined by `conditional_statements_v0_2.md`. Typed function parameters and returns request
explicit conversion intent under the [function contract](compiler_entry_v0_2.md#typed-value-parameters-and-returns). A typed declaration is not represented as an authored cast AST.

| Source → destination | Rule |
| --- | --- |
| Same type | Identity, also allowed without an explicit destination |
| bool → int64 | false becomes 0; true becomes 1 |
| int64 → bool | zero becomes false; any nonzero value becomes true |
| int64 → byte | Checked 0..255, never truncation/wrapping |
| byte → int64 | Exact widening |
| int64 → float64 | Binary64 rounding allowed; not necessarily lossless |
| float64 → int64 | Truncate toward zero; reject nonfinite/out-of-range truncated value |
| bool → float64 | Exactly 0.0 or 1.0 |
| float64 → bool | Both signed zeros are false; nonzero, infinity and NaN are true |
| byte ↔ float64 | No direct conversion |
| bool ↔ byte | No direct conversion; an integer boundary is required |
| null ↔ another type | Not admitted in this slice |

The cross-type rules require explicit intent. A written destination type supplies
that intent. Untyped inference preserves the initializer type and does not request
cross-type conversion. Local inference uses the initializer type except null, as specified below. Existing global literal
inference recognizes integer, floating, boolean and null literals; this local slice does not change it.

Preparation rejects a known out-of-range byte conversion. Unknown integer values
retain a runtime check; failure throws `std::out_of_range` with
`integer_cast_out_of_range`, preserving an existing destination. The operand is
evaluated exactly once. Same-type copies and widening conversions need no range check.

Global initialization remains literal-only, including true, false and null and
signed decimal integer/floating literals. A written global type may convert that literal.
Local initialization admits the supported literals and local/global references;
int64 and float64 arithmetic/unary expressions are admitted as specified below. Global reads do not reuse initializer
constants: an unknown global payload must not be folded into a reader's cache.

## Boundaries unchanged

Entry exit status requires int64. PHP echo supports native scalar types as described in [the output slice](../compiler/docs/output_slice.md).
Void functions, calls, symbols, ownership and source lookup retain their existing rules.

Explicit cast expressions use the same generated explicit-intent conversion API;
the bounded syntax and value semantics are defined below.
No operators, overloads, nullable types, general string operations or container
behavior are introduced by this slice.

## Floating-literal policy

All flavors use the same generated decimal-literal policy: round to IEEE binary64
using nearest, ties to even; reject a value whose rounded result is infinite.
Underflow is accepted, including subnormals and rounding to zero. Preserve the sign
of zero, including negative underflow. Exact source spelling remains available in
the token generation. This does not promise exact decimal arithmetic.

Examples: `1e309` is an error, `5e-324` becomes the minimum positive subnormal,
`1e-400` becomes positive zero and `-1e-400` becomes negative zero. Decimal values
slightly above the maximum finite value are accepted if they round to that finite
value. `NaN` and `Infinity` source literal spellings are not introduced.

The PHP bootstrap requires a compatible IEEE binary64 host. Preparation settles
literal values and diagnoses overflow; C++ lowering must preserve those exact bits,
not round a shortened decimal rendering or delegate source validity to Clang.
No floating environment controls or fast-math semantics are introduced.

Float-to-int64 checks use the truncated value and bounds [-2^63, 2^63), never a
rounded floating representation of INT64_MAX. Known failures diagnose during
preparation. Unknown values use the existing checked runtime boundary, including
nonfinite rejection, one operand evaluation and unchanged destination on failure.
A written type supplies conversion intent; int64-to-float64 rounding may therefore
make a later float64-to-int64 conversion fail even when the original integer fit.

Echo and entry return keep their int64 requirements. A float value must pass through
an int64 destination before those integer operations; this slice adds no float echo.

## First string source slice

The default-runtime module activates source type `string`. Explicitly typed locals
may initialize from a quoted literal or another string local, with owning value-copy
semantics. The same rules apply in cpp/php/js and in entry or void-function bodies.
Strings preserve bytes, including embedded NUL; echo writes their full length.
Direct literal echo may avoid materializing owning storage.

Existing quoted escape rules and UTF-8 source validation remain unchanged. No
implicit or typed-destination text conversions are admitted in this slice. String globals follow the namespace contract.
Uninitialized locals, operators, indexing, methods and interpolation remain deferred. String value parameters and
returns follow the typed-function contract. Runtime capabilities alone do not
activate these compiler features.

## Local assignment extension

Plain `=` to an already initialized local is supported in all flavors, in entry and
void-function bodies. The RHS is evaluated before the destination changes. Its
prepared type must satisfy the destination's generated implicit conversion rules;
current metadata admits same-type identity only, including int/int64 and
float/float64 aliases. An earlier written declaration type does not authorize
explicit conversions on later writes. Thus `byte b = 8;` is valid but `b = 9;`
requires an explicit `(byte)` conversion or an already-byte source.

Strings use owning value-copy assignment and preserve embedded NUL. Self-assignment
is valid and has no observable effect for the supported built-in value types.
Reads use source-order value facts; a write does not change earlier read facts or
the declaration's initializer facts. Unknown values retain required runtime checks.

Qualified global writes follow the [namespace contract](namespaces_v0_2.md#qualified-namespace-global-mutation). Assignment expressions and member/index writes have separate rules.
The bounded compound-statement extension is defined below. PHP first-write declarations follow the local inference rules below.

### PHP, C++ and JavaScript chained assignment statements

In PHP, `$a = $b = compute();` is equivalent to `$b = compute(); $a = $b;`
when both names are existing writable locals. C++ and JavaScript spell the same statement
`a = b = compute();`. Longer chains follow the same
right-to-left order. Each write uses ordinary assignment conversion and the
next write reads the value actually stored. If the RHS throws, none of the
writes in the chain runs. A failure during a later write preserves completed
inner writes. This spelling applies to standalone statements with plain local
targets.

### Python chained assignment statements

For `a = b = compute()`, evaluate the RHS once and retain its original
value until the statement completes. Assign from that value to each existing
writable local in source order. Each target applies its ordinary assignment
conversion independently. A contextual collection literal takes its construction
type from the first target. Shared handles retain the same object identity.
If evaluating the RHS fails, no write occurs. If a target conversion fails,
earlier writes remain visible and subsequent targets keep their previous values.

### Python flat parallel assignment

For `a, b = left(), right()`, evaluate the explicit RHS expressions once each,
from left to right, before writing any target. A contextual literal uses the
corresponding target's type. Then assign the retained values to existing writable
locals in target order, applying ordinary assignment conversion at each write.
If an RHS throws, none of the target writes runs. A conversion failure preserves
completed writes. Repeated target names are permitted. The lists must have equal
length. A trailing comma is permitted, including `a, = value,`.

## Initializer-based local inference

PHP `$value = initializer;` declares a local on its first write in the current body.
Subsequent bare writes are assignments. C++ uses `auto value = initializer;` and JS
uses `let value = initializer;`; their bare writes still require an existing local.
Explicit declarations still diagnose duplicates, including after an inferred declaration.

Preparation infers the exact resolved type of the initializer once. Integer literals
infer int64, floating literals float64, boolean literals bool, and quoted literals
string. References preserve their source type, including byte. A small integer
literal does not infer byte. Later writes cannot widen or replace the local's type;
ordinary generated implicit conversion rules apply. A written type still requests
the existing explicit-intent initialization conversion.

An inferred initializer whose type is null rejects, including a null-typed reference.
An explicit `null` type remains valid. No later assignment is consulted to infer a
nullable type. Reading the local during its own initializer rejects, and ordinary
forward references to later locals remain unavailable.

PHP classification depends only on prior declarations in this body. A first bare
write introduces a local even if a same-named global exists; it does not write that
global. Its own initializer cannot use the same unqualified name as a backdoor to
the global. Before that local declaration, an ordinary read may still resolve an
available global under existing lookup rules. Function and implicit-main bodies
have independent local collections. No source profile/configuration is introduced.


## Explicit scalar cast expressions — 2026-11-05

All three active flavors admit `(Type) operand`, e.g. `echo (int) 8.75;` or
`echo (int) (byte) value;` (PHP writes `$value`). This common Simple C++ spelling
is a runtime value conversion, not a JavaScript/TypeScript type assertion.
The target is one registered default-runtime source type name: int/int64, bool,
byte, float/float64, null or string. Void casts, user-defined/qualified targets,
nullable types, templates and alternative cast spellings are outside this slice.

Casts bind at unary precedence, above all binary operators, and nest right to left.
`(int) 8.75 + 1` means `((int) 8.75) + 1`; casting a whole binary expression requires
parentheses around that expression. Grouping remains grouping when no cast operand
follows, including `(null)`. Existing signed floating literals are operands;
int64 and float64 unary signs are supported below.

A source cast requests explicit conversion intent under the conversion table above.
It introduces no new source/destination pair and does not compose conversions
implicitly. Same-type casts are permitted, including string and null identity.
String/numeric/text conversions remain deferred; explicit bool conversion does not
inherit the separate string truthiness rule.

The operand is evaluated once. Known range failures diagnose during preparation;
unknown values retain the generated checked runtime conversion. The result is a
value of the destination type; it does not provide stable mutable-reference storage,
even for an identity cast. Typed initialization, assignment, argument and return
boundaries keep their own existing checks. Casting to null does not enable null
inference. Cast expressions do not broaden the literal-only initializer contract
for globals, constants or parameter defaults.


## Int64 compound assignment statements — 2026-11-05

All three flavors admit `+=`, `-=`, `*=`, `/=` and `%=` on existing initialized
int/int64 local storage and parameters (including mutable reference parameters).
The RHS must produce the same canonical int64 type; there is no implicit numeric
promotion or narrowing. An explicit cast may supply an int64 RHS.
PHP compound writes cannot introduce a local. Constants and direct globals are not
writable destinations in this slice.

These spellings select ordinary binary operations through one compound-assignment
mechanism. The destination is resolved once, its old value is preserved before the
RHS evaluates once, and the computed int64 value is then stored once. The
[compound-update ordering contract](expression_evaluation.md#compound-updates--2026-10-10)
applies. On failure, no compound write-back occurs; earlier RHS effects remain.
In particular, starting at 10, `value += change(value)` stores 13 if `change`
sets the same storage to 100 and returns 3.

The existing int64 arithmetic contract is unchanged: native signed-overflow
limitations, truncation toward zero for division, and checked zero divisors for
division/remainder. No wrapping, saturation or checked-overflow policy is added.

This slice admits statements only, not compound expressions yielding a value.
Other compound operators/types, fields/indexes and
implicit result-to-destination conversions remain deferred. Body statements and [for header clauses](loop_statements_v0_2.md#compound-for-headers--2026-11-05)
use the ordinary shared assignment path.


## Prefix and postfix int64 assignment RHS

In C++, PHP, and JS, a prefix or postfix `++` or `--` on a bare initialized
`int64` local can be the entire RHS of an ordinary plain local assignment or local initializer.
This includes PHP's first-write inference and the canonical `int` alias.

```php
$index int64 = 10;
$escape = $index++; // escape = 10, index = 11
$escape = $index--; // escape = 11, index = 10
$index = $index++;  // index = 10
$escape = ++$index; // escape = 11, index = 11
$index = --$index;  // index = 10
```

Prefix yields the updated value and postfix yields the original value. Both apply
the update once before any assignment conversion and store. When the assignment
targets the same local, prefix stores the updated value and postfix restores the
original value. The existing signed-overflow policy applies.
This amendment is limited to ordinary local statements, with parameter, property,
and indexed operands, loop headers, compound assignments, and
update results inside larger expressions deferred.

## Discarded-value int64 updates — 2026-11-05

All flavors admit prefix/postfix `++` and `--` on existing initialized int/int64
locals and parameters, including mutable reference parameters. Supported positions
are standalone statements and both initializer/update clauses of bounded for loops:

```text
cpp: ++value; value--; for (int i = 0; i < 10; i++) {}
php: ++$value; $value--; for ($i int = 0; $i < 10; $i++) {}
js:  ++value; value--; for (let i: int = 0; i < 10; i++) {}
```

The destination is resolved once and updated once. No implicit local declaration
is allowed, including in PHP. Value parameters change only their local storage;
reference parameters change the caller's storage. Supported type/operator pairs
are explicit runtime metadata capabilities, independent of arithmetic admission.
Native signed-overflow behavior is unchanged; no checked, wrapping or saturating
policy is added. Runtime execution tests stay within representable int64 bounds.

This slice discards results. The bounded update RHS amendment above admits
value results on simple locals. The general value-snapshot contract is that prefix yields
the new value and postfix yields the old value, neither addressable. Repeated
updates such as `++x++` and non-simple targets (calls, casts, literals, fields, indexes) are rejected.
Constants, unqualified global writes, other types and parenthesized-target spelling
remain outside this slice.

For header initialization runs once; updates run after normal body completion or
continue. Break, return and false initial conditions suppress the update. Existing
scope, shadowing and loop preparation rules apply. Updating storage invalidates its
cached scalar payload; the compiler does not retain the initializer value as if
no mutation occurred or introduce arithmetic folding in this slice.

## Int64 unary signs — 2026-11-05

All three flavors admit unary `+` and `-` on int/int64 expressions, producing an
int64 value. The operand is evaluated once; the result is not writable storage or
an admissible mutable-reference argument. No implicit numeric admission is added
for bool, byte, string or null. Float64 signs have their own same-type contract below.

Signs bind above binary operators and nest right-to-left. `- -8` is nested
negation; `--8` retains its distinct update token and is not two unary signs.
Casts of signed integer expressions use grouping, e.g. `(int)(-8)`; `-(int)3.5`
is also supported. Existing cast/grouping lookahead is unchanged. The existing
signed floating-literal path, including signed zero, is unchanged.

When the operand of the minus sign is the single decimal token with magnitude
`9223372036854775808`, including leading zeros, the sign and digits form a
signed int64 literal. This admits `-9223372036854775808` in execution expressions.
Positive literals still must fit in int64. A grouped magnitude such as
`-(9223372036854775808)` requires the positive literal to fit first.
Negating an already minimum-valued integer preserves native signed-overflow
limitations; no checked, wrapping or saturating semantics are introduced.

Runtime metadata owns admission, result identity and direct C++ lowering. No new
constant folding or expression-evaluation-order policy is introduced by this slice.

## Float64 arithmetic — 2026-11-05

All three flavors admit same-type `float`/`float64` binary `+ - * /` and unary
`+ -` on general expressions. Both names identify binary64; results have that same
identity. Precedence, associativity and operand evaluation follow the existing
expression contract. Unary results are values, not reference storage.

Division by either `+0.0` or `-0.0` throws the existing `division_by_zero` domain
error, including zero, infinite and NaN numerators. Other arithmetic follows the
native binary64 contract: overflow may produce infinity; NaNs propagate; underflow
may produce subnormals or signed zero. Unary plus preserves the value and unary
minus changes its sign, including zero. No NaN payload guarantee, floating
exception/environment controls or fast-math behavior is introduced.

Literal preparation still rejects overflow and accepts underflow; arithmetic
results are not subjected to the finite-literal restriction. NaN and Infinity
literal spellings remain unavailable. Preparation does not constant-fold these
operations. Later amendments admit mixed int64/float64 arithmetic and specify
[numeric power and remainder](#numeric-power-and-remainder).
Discarded-value float updates are specified below.
Same-type compound statements are specified below. Explicit conversions may establish float64 operands.
Runtime metadata controls admission and lowering; checked division remains behind
the public runtime API. This does not expand the separately deferred execution-order work.

## Float64 compound statements — 2026-11-05

All flavors admit `+=`, `-=`, `*=`, `/=` on existing float/float64 locals and
value/mutable-reference parameters, including the supported `for` header clauses.
The RHS may have canonical float64 type or the int64 type admitted below.
Int-destination/float-RHS compounds and expression-result assignments remain deferred.
Globals, constants, fields and indexed destinations are not admitted by this slice.

The existing compound protocol applies: resolve storage once, preserve its old
value before evaluating the RHS once, compute via the approved float operation,
then store. On failure, do not perform the final store; prior RHS effects remain.
Division by either zero sign throws `division_by_zero`; other arithmetic retains
the float64 infinity/NaN/underflow/signed-zero contract. A completed compound write
invalidates the previous constant fact; its result is not folded during preparation.

## Discarded-value float64 updates — 2026-11-05

All flavors admit prefix/postfix `++` and `--` on established float/float64 locals
and value/mutable-reference parameters, as standalone statements and supported
`for` initializer/update clauses. Resolve storage once and update it once by adding
or subtracting binary64 `1.0`, using the existing native floating contract.
The four spellings do not expose expression results in this slice. Assignment from
an update, argument/return updates, globals, constants and complex targets remain
deferred or rejected by their existing boundaries.

Native rounding is observable: sufficiently large finite values may remain unchanged.
Infinities remain infinite and NaNs remain NaN; no checked-overflow, saturation,
NaN payload guarantee or floating-environment controls are introduced. Updates
invalidate prior constant knowledge even where native rounding leaves a value
unchanged. Preparation does not fold updates or synthesize a literal/RHS expression.

## Conversion contexts and mixed ordering — 2026-11-05

Conversion permission is described by a metadata context list, independently of
conversion behavior. `explicit_cast` authorizes written casts; `typed_destination`
authorizes typed initialization, value arguments, parameter defaults and returns.
`assignment` describes ordinary reassignment; `inference` preserves initializer
identity. Current cross-type conversion rows allow only the first two contexts.
Identity remains allowed in every context. Reference binding requires its existing
exact storage identity; truthiness remains a separate generated condition policy.

Explicit directional promotion rows now admit int64/float64 `< <= > >=` in both
orders, with float64 execution and bool result. These rows authorize operand
conversion only for their listed operations, reusing the defined int64-to-float64
rounding conversion. They do not grant assignment or compound conversion rights.
Missing conversion definitions or execution operations are generator errors.

The mixed-ordering contract in `expression_evaluation.md` applies: integer rounding
is observable, NaN makes all four comparisons false, and signed-zero/infinity
ordering follows binary64. The bounded compiler slice supports plain scalar values;
carriers remain deferred; mixed equality, arithmetic and float-destination
compound writes are specified below.
Each operand is prepared once. Promotion settles conversion/execution facts on the
existing binary node, without synthetic cast nodes or arithmetic constant folding.

## Mixed int64/float64 arithmetic — 2026-11-06

All three flavors admit `+ - * /` between plain canonical int64 and float64,
in either operand order. Convert the integer operand to binary64 before computation;
the execution and result type are float64. Source aliases int/float preserve these
identities. Binary64 rounding is observable: under the normal rounding environment,
`9007199254740993 - 9007199254740992.0` is 0.0, not 1.0.
No exact-integer intermediate or floating-environment controls are introduced.

Mixed division is floating division: `7 / 2.0` and `7.0 / 2` yield 3.5;
unchanged int64 division `7 / 2` yields 3. Integer zero and either floating zero
sign throw `division_by_zero`, including nonfinite numerators. Other results retain
the float64 arithmetic contract above, including overflow, NaN, underflow and signed
zero. Literal overflow rejection remains separate from arithmetic results.

Metadata authorizes these operator-local conversions; ordinary assignment,
reference binding and compound admissions are unchanged. See later amendments for remainder and byte arithmetic; mixed equality is admitted below.
Float-destination/int64-RHS compounds are admitted below.
Prepare each operand once and retain existing execution/conversion facts; no
arithmetic constant folding or expanded evaluation-order machinery is introduced.

## Float-destination/int64-RHS compounds — 2026-11-06

All flavors admit `+= -= *= /=` with an existing float64 local, value parameter
or mutable-reference parameter destination and an int64 RHS, including supported
`for` header clauses. The float-destination mixed-compound contract in
`expression_evaluation.md` applies: snapshot the old destination before evaluating
the RHS, convert int64 to float64, compute, then store once. Conversion rounding
above 2^53 is observable. Integer zero division throws `division_by_zero`, including
NaN/infinite numerators. Failure suppresses the final store but preserves earlier
RHS effects. Other results follow the existing floating arithmetic contract.

Permission is explicit in metadata and distinct from ordinary binary promotion and
boundary conversions. Int64 destinations with float64 RHS remain rejected. Globals,
indexed/field destinations, carriers and value-producing compound expressions remain
outside this compiler slice. Preparation visits the RHS once, retains its conversion
on the assignment node and invalidates old constant knowledge; no folding is added.

## Mixed int64/float64 equality — 2026-11-06

All three flavors admit plain int64/float64 `==` and `!=` in either operand order.
Convert the integer to float64 before comparison; the result is bool. The plain
scalar equality contract in `expression_evaluation.md` applies: rounding is
observable near ±2^53 and int64 limits, signed zeros compare equal, and NaN compares
unequal. `!=` negates `==`. Under the normal rounding environment,
`9007199254740993 == 9007199254740992.0` is true. Storage is never converted in place.

Metadata authorizes the existing numeric-floating conversion for equality and
selects float64 execution with bool result. Each operand is prepared once using
existing binary facts and lowering. No constant folding, new runtime helper or
expanded sequencing mechanism is introduced. Strict identity, carriers,
bool/byte mixed numeric equality remain deferred; string equality is admitted below.

## String comparison — 2026-11-06

All three flavors admit exact string/string `==`, `!=`, `<`, `<=`, `>` and `>=`, returning bool.
Ordering is lexicographic over unsigned bytes; the shorter equal prefix sorts first.
Embedded NUL and high bytes participate normally, without numeric interpretation.
Equality compares the full byte sequence and length, including embedded NUL bytes;
`!=` is its negation. Comparison is case-sensitive and independent of storage
identity. Empty strings compare equal. There is no numeric-string conversion,
Unicode normalization or locale collation: `"10" != "010"` and a composed Unicode
sequence differs from a byte-distinct decomposed sequence.

Use existing eager operand snapshots to preserve the left value before RHS effects.
No operand storage is modified by comparison. Runtime public operators own byte
comparison; compiler metadata admits and lowers these operations. Preparation visits
each operand once without constant folding. This extends the earlier bounded
string-identity discussion with ordinary equality; it does not admit strict identity,
carriers, heterogeneous comparisons, concatenation or text conversion in
this compiler slice.

## Agreed family and representation model — 2026-11-06

The scalar model has five semantic families: null, bool, integer, floating and
string. Integer representations supply width/signedness/range; floating representations
supply format/precision/range. int aliases int64 and float aliases float64.
**Byte aliases uint8 and has ordinary integer behavior**, replacing the earlier
distinct bitwise-only byte policy and its special conversion exclusions. Aliases
share canonical identity, including reference binding. Runtime metadata still owns
module activation; this decision does not activate all optional numeric names.
Char and collections remain separate decisions.

When a context permits conversion, integer-to-integer is value-preserving and
range-checked where needed; integer-to-floating allows rounding; floating-to-integer
truncates toward zero and rejects nonfinite/out-of-range results. Floating widening
is exact; narrowing rounds, allows underflow/signed zero and rejects finite overflow.
Bool converts to numeric 0/1; numeric zero converts to false and nonzero (including
NaN) to true. Same-type/null identity and string value-copy semantics remain.
Cross-family null and numeric/bool text conversions are not admitted by this agreement.

Explicit casts and typed initialization/value arguments/defaults/returns authorize
defined conversions. Ordinary assignment remains same-canonical-type-only. References
require exact canonical identity. Inferred locals retain initializer identity and
reject bare null. Operator promotion, compound write-back and truthiness keep separate
permissions. No new default-expression grammar or user-defined overload resolution
is implied.

This is the agreed replacement model, not a claim of completed migration: the canonical byte/uint8 identity is now implemented, while conversion rows and
operator coverage remain bounded pending subsequent slices.
The [implementation plan and conversion tables](planning/scalar_families_and_conversions.md)
track the migration and remaining policy decisions. Earlier implementation-slice
restrictions above describe existing coverage where migration is pending.


### Canonical uint8 identity checkpoint — 2026-11-06

Byte and uint8 are both default-runtime source names for one uint8 identity.
Alias assignment, value arguments/returns and reference binding use that identity;
ordinary assignment from a different numeric identity remains rejected. Integer
literals still have int64 identity. The current compiler retains int64↔uint8
conversion and equality coverage; the family-derived conversion/operator model
above is not yet fully implemented. The public runtime replaces class byte with
class uint8 and a byte alias, requiring regeneration and a native rebuild.

## Integer family promotion — 2026-11-06

The integer policy in [compact layout types](numeric_module.md#integer-arithmetic-and-comparison)
supersedes the older mixed-signedness rejection. Active int64 and uint8 support
`+ - * / %` and `== != < <= > >=` in both operand orders. Same-type arithmetic
preserves identity; mixed byte/int arithmetic selects int64. Comparisons are exact.
Ordinary assignment remains same-type-only. Byte/float arithmetic, new unary/update
capabilities, optional integer representations are deferred. Integer compound write-back is defined below.

## Integer compound write-back — 2026-11-06

For active int64/int and uint8/byte, `+= -= *= /= %=` use ordinary binary promotion,
then convert the calculated result back to the destination through checked integer
conversion. Same-type byte arithmetic remains uint8 arithmetic; identity write-back
does not reinterpret it as wider checked arithmetic. Mixed byte/int calculation is
int64, with range-checked uint8 write-back where required. The RHS is not narrowed
before calculation. Cross-type ordinary assignment remains prohibited.

A failed calculation or conversion prevents the final compound store; effects already
performed by RHS evaluation remain. Existing old-destination snapshot semantics and
zero-divisor errors apply. Checked write-back does not change signed-overflow behavior.
The same rule applies to supported locals/parameters and for-header compounds.
Float-to-integer compounds and additional writable locations remain deferred.

## Mixed numeric families — 2026-11-06

For active int64/int and uint8/byte paired with float64/float, `+ - * /` and
`== != < <= > >=` are admitted in either operand order. Convert the integer operand
to the floating operand's representation before execution. Arithmetic returns that
floating type; comparisons return bool. This supersedes earlier byte/float exclusions.
Existing int64 rounding above 2^53, checked zero division, floating nonfinite results,
underflow and signed zero apply unchanged; uint8 converts exactly to float64.

Floating-destination `+= -= *= /=` accepts either active integer RHS through the same
promotion, including supported locals/parameters and for-header positions. Keep the
existing destination snapshot, single RHS evaluation and failed-store rules.
Integer-destination floating compounds remain forbidden.
This does not authorize bool numeric operators, byte truthiness, new unary/update
behavior, optional representations or cross-type ordinary assignment.

## Integer-family signs, updates and truthiness — 2026-11-06

Active int64/int and uint8/byte support unary `+` and `-`, preserving the operand's
canonical identity. Unary plus preserves its value. Unsigned negation reduces modulo
2^width: `-(byte)1` is uint8 255, and `-(byte)0` is uint8 zero. Restore this representation
before an enclosing expression consumes it; `(-(byte)1) + 1` is int64 256.
Operands are evaluated once. Unary results remain non-addressable values. Existing
signed-overflow and signed-literal magnitude limitations are unchanged.

Prefix/postfix `++` and `--` are admitted at the existing discarded-value statement
and for-header positions for both active integer identities. They preserve storage
identity; unsigned updates wrap: byte 255 increments to zero and zero decrements to
255. No checked narrowing is inserted. This deliberately differs from `byte += 1`,
whose int64 RHS selects int64 calculation followed by checked byte write-back.
Locals, value parameters and mutable reference parameters retain existing write rules;
value-producing updates and additional writable locations remain deferred.

Integer truthiness is zero=false, nonzero=true, including uint8/byte. The same rule
applies to supported conditions and `!`, `&&`, `||`, preserving short-circuit behavior.
This supersedes earlier byte-condition exclusions. Null conditions remain deferred.
No new bool arithmetic, implicit assignment conversions or optional widths are added.

## Integer bitwise and shift group — 2026-11-06

Active int64/int and uint8/byte admit `& | ^ ~ << >>` and discarded-value compound
`&= |= ^= <<= >>=` at the existing local/parameter and for-header write positions.
Bool, floating, string and null operands are rejected. Bitwise binary operators use
the existing integer domain promotion: byte/byte returns byte; byte/int returns int64.
`~` preserves the operand identity, including unsigned width: `~(byte)0` is byte 255.
In contrast, `(byte)~0` complements int64 zero and fails checked narrowing of -1.

Shifts preserve the left operand's identity, independently of count identity. Either
active integer representation may supply the count. Counts must be nonnegative and
less than the declared left width (8 or 64); invalid counts fail before shifting.
Counts are never narrowed to the left representation or masked. Native public bindings
currently report `std::domain_error("shift_count_out_of_range")`; the source ValueError
contract is unchanged, and source exception syntax is not introduced by this slice.
Right shift of signed values sign-extends; unsigned right shift zero-fills. Left shift
retains the declared-width bit pattern: byte 128 shifted left by one is byte zero;
int64 one shifted left by 63 is the minimum int64. This adds no signed arithmetic
wrapping guarantee beyond shifts.

Bitwise compounds calculate in the selected integer domain, then use existing checked
write-back. Shift compounds calculate directly in the left domain and use identity
write-back. Failed checks prevent the final store; completed RHS effects remain.
No new expression-order enforcement, constant folding or writable locations are added.

Precedence from tighter to looser: unary, multiplicative, additive, shifts, ordering,
equality, bitwise &, bitwise ^, bitwise |, logical &&, logical ||. Binary levels associate
left. Unary operators associate right. Adjacent angle tokens form shifts only in
expression context; whitespace-separated `< <` and `> >` are invalid. Reference-parameter
`&` and logical operator syntax remain unchanged. All three flavors use these rules.

## String-only concatenation — 2026-11-06

PHP admits string/string `.` and `.=`; C++/JS admit string/string `+` and `+=`.
PHP `+` remains numeric. Concatenation returns string, preserving complete byte
sequences, embedded NUL and empty operands. No implicit scalar-to-text conversion
is admitted. PHP dot binds below shifts and above ordering, following the reviewed
donor precedence; C++/JS addition retains additive precedence.

Compound concatenation accepts qualified global statements and existing local/reference-parameter writable locations,
including existing local for-header positions. It snapshots the previous left string,
computes the new value, and assigns only after successful computation. Value-producing assignments, new writable locations and text conversions
remain deferred. Existing operand sequencing and string value-copy contracts apply.

## Eager logical xor — 2026-11-06

All three flavors spell eager logical exclusive-or `xor`; `^` remains integer
bitwise XOR. Each operand independently accepts the existing generated truthiness
contract: bool, int64, uint8/byte, float64 and string. Null remains rejected.
This deliberately broadens the older canonical-numeric-only admission; it does not
add text conversion, nullable types or bool/numeric arithmetic promotion.

Evaluate and convert the left operand to bool once, then the right operand once,
even when the left is false. Return bool inequality of those saved truth values.
A left failure prevents RHS evaluation; a right failure preserves earlier effects.

Xor binds below `||` and is left-associative. To preserve its lower-than-assignment
contract while assignment expressions remain deferred, an initializer or assignment
RHS containing xor at its outer precedence level must be parenthesized:
`bool value = (left xor right);`. Ungrouped `value = left xor right;` is rejected,
not reinterpreted as assigning the xor result. Conditions, returns and call arguments
admit the full expression grammar.

## Plain null equality — 2026-11-06

All three flavors admit null/null `==` and `!=`, returning true and false
respectively. Both operands are evaluated, preserving effects and failures.
Null versus any non-null scalar is rejected for ordinary equality; neither
truthiness nor a null-to-value conversion is implied. This is separate from
strict identity and does not introduce nullable types.

## Plain scalar strict identity — 2026-11-06

All active scalar types admit `===` and `!==` with each other, returning bool.
Different canonical representations are never identical: byte 1 is not identical
to int64 1 or float64 1. Aliases share canonical identity, so byte and uint8 do not
differ. No numeric promotion or text conversion participates.

For the same canonical type, identity compares values. Null is identical to null.
Strings compare complete bytes and length, including NUL. Float identity uses
ordinary IEEE equality: positive/negative zero are identical, matching infinities
are identical, and NaN is nonidentical to every value including itself.
`!==` negates this result.

Both operands are evaluated once, left then right, even when their different
canonical types determine the result. A left failure prevents RHS evaluation;
a right failure preserves earlier effects. Strict identity shares equality
precedence. This does not broaden heterogeneous ordinary `==`/`!=`.

## Scalar three-way comparison — 2026-11-06

All flavors admit `<=>` for int64/uint8 pairs, numeric pairs containing float64,
and string/string. The result is canonical int64 -1, 0 or 1. Bool, null and
heterogeneous string pairs remain rejected. Precedence is the equality level.

Integer pairs use the agreed lossless integer-domain promotion. Mixed floating
pairs convert the integer to float64 first: rounding above 2^53 remains observable.
Either floating NaN throws `unordered_comparison`; signed zeros compare equal and
infinities order normally. Strings compare complete unsigned-byte sequences with
the shorter equal prefix first, including embedded NUL, without text conversion.

Operands are evaluated once using the existing ordered snapshot path. This operator
does not authorize compound writes, nullable operands or optional numeric widths.

## Numeric power and remainder

Where the flavor admits the spelling, [integer power](integer_power.md) applies to two admitted integers.
With a floating operand, power and remainder execute in the floating domain.
Remainder uses truncation toward zero (`fmod`, dividend sign including zero).
Python uses floor remainder with the divisor sign including zero. Either
signed zero divisor raises `division_by_zero` even for a nonfinite dividend.

Floating power follows binary64 `pow` including NaN for a finite negative
base with a finite fractional exponent and signed infinity on overflow.
Either signed zero raised to a negative exponent raises `division_by_zero`.
An integer exponent stays integral, preserving parity beyond 2^53.

The compound forms use the same operation, then ordinary checked write-back.
Python retains its existing binary-only remainder syntax.
Floating results cannot implicitly write back into integer storage. Capture
the old payload before the RHS, evaluate each once and store only on success.

For the current v0.2 runtime, the user approved standard std::runtime_error
with what() equal to power_negative_exponent or power_overflow.
Structured component/operator fields and the older wrapper-based public signature
are not introduced. The named native-value binding is scpp::int64_power.
Restoring structured error fields is explicit runtime debt; it does not relax
calculation, failure order or successful-write-only guarantees.

<a id="explicit-scalar-to-string-casts-in-v02"></a>

## Canonical scalar text in v0.2

An admitted `echo` operand, an explicit string cast, interpolation and the
published runtime `scpp::to_string` overloads use the same text for a scalar.
Null produces `null`. Bool produces `true` or `false`. Integer output uses
base-ten digits with a minus sign for negative values. Finite float/float64
uses locale-independent shortest round-trip text
with the C++ floating `to_chars` contract. Negative zero produces `-0`.
NaN produces `nan`, regardless of its sign or payload. Positive and negative
infinity produce `inf` and `-inf`. A string retains its exact bytes.

All flavors accept explicit scalar-to-string casts. In PHP an explicit string
cast can also call the core Stringable method on a class or interface value
and use a published builder or integer formatter.
A checked cast from a supported carrier first requires its payload.

Mixed and dynamic dispatch on the stored scalar kind and use the same formatter.
A container cast raises `boxed_scalar_kind` at execution. This formatting rule
preserves each context's admission, carrier state handling and evaluation order.
The parsing rules for numeric text are defined separately.

## Optional integer activation — 2026-11-14

Selecting the runtime's numeric module enables int8, int16, int32, uint16 and uint32.
Core int/int64 and byte/uint8 remain available by default. Integer literal identity
and range remain int64; typed destinations use the existing checked conversion rules.
Ordinary assignment remains same-canonical-type-only.

The standard publication includes nullable forms of all five optional widths,
including `?int8` and `?int16`. The payload still requires the numeric module,
including inside a result. The ordinary [carrier write rules](#php-carrier-operands-and-writes)
apply to these widths in locals, writable parameters, instance fields, static
properties and qualified namespace globals. A checked write-back uses the
payload’s declared range. Failure preserves earlier effects and skips the store.
This publication does not activate uint64 arithmetic.

Explicitly typed namespace globals of these optional widths use the same checked
literal conversion. The [namespace globals contract](namespaces_v0_2.md#explicit-globals)
owns global initialization and lifetime.

Until uint64 is activated, operations requiring a common integer domain between
different unsigned widths are rejected: arithmetic, binary bitwise operations,
ordinary comparisons, spaceship and their compound forms. The agreed promotion table
itself is unchanged. Same-width unsigned operations and admitted signed/unsigned
pairs below 64 bits keep that table. Explicit conversions, strict canonical identity
and shifts (whose count is checked independently) retain their separate contracts.
This is a temporary bootstrap restriction, not a change to uint64's eventual semantics.

Writable scalar instance fields of active integer types, including byte and the
optional widths, accept the same arithmetic, bitwise and shift compounds as
integer locals, subject to the field's access and mutability rules. Preserve the
selected destination and its old value through RHS evaluation. Apply the
prepared write-back conversion before storing into the selected field. A failed
check leaves earlier RHS effects in place. See the [compound evaluation
contract](expression_evaluation.md#compound-updates--2026-10-10).

## PHP carrier operands and writes

Project one participating carrier layer to select the scalar operation. For a
value-only operation, extract a present payload at execution. The
[source result contract](carrier_slice.md#implicit-checked-payload-access)
allows checked access only for listed result operands. PHP `.` accepts
strings and eligible nullable or result string operands. PHP `.=` uses
ordinary strings and eligible nullable string operands. A result string can
also supply the RHS in the contexts below. An unavailable
payload fails checked access.

For PHP locals, writable parameters including references, and writable
instance fields and scalar static properties, derive eager compound permission independently for the two
operands. A published nullable scalar may be updated when it permits checked
access and replacement and its
payload admits that operation and write-back. A RHS needs only the applicable
read capability. This includes [checked result reads](carrier_slice.md#implicit-checked-payload-access).
The rule covers arithmetic, power, bitwise, shifts and text append according
to the payload's existing operator contracts. Storage publication and module
gates still apply. Indexed writes remain outside this rule.

For every published nullable integer width, prefix and postfix `++` and `--`
retain the payload width. A present byte at 255 increments to zero.
`+= 1` instead computes in int64 and fails checked byte write-back at 256,
whereas `+= (byte)1` retains byte arithmetic. In the existing PHP whole-RHS
initializer and assignment positions, an updated nullable integer local
produces the same nullable type. Parameter updates remain statement-only.
Plain narrow local value-producing updates and other flavors are unchanged.

Writable PHP numeric instance fields also allow nullable compound and step
results in the existing numeric property expression positions. Preserve the
field type, including nullability. A compound or prefix operation yields the
stored value and postfix yields the old value. Neither aliases the field.
An absent payload fails before the RHS. Conditional assignment instead tests
presence and only evaluates and stores its RHS when absent. These rules apply
to inline records and checked shared and unique receivers. Weak observers
still require explicit locking and a writable receiver.

A checked compound write evaluates its writable destination once and extracts the
old payload before running the RHS. Apply the existing scalar operation and
destination conversion, then wrap the new payload in the nullable destination.
If extraction, conversion or computation fails, skip the final store.
Effects already performed by the RHS remain observable, including changes it
made to that same slot. Numeric updates follow the scalar update domain. A consumed
update of an admitted integer carrier local produces the old carrier value for
postfix and the new carrier value for prefix. The same rule applies to an
initialized `?float` local when the update is the entire RHS of a PHP local
initializer or plain local assignment. For example, given `$value ?float = 1.5`,
`$old = $value--` yields a present carrier containing `1.5` and leaves
`$value` containing `0.5`. An absent operand reports `carrier_no_value`
before either the operand or the assignment destination is written.

## PHP explicit casts of carrier operands

An explicit cast projects one participating carrier layer and requires a present
payload. Null, either boolean sentinel and a structured failure throw
`carrier_no_value`, including when the target is bool. For a present value the
published explicit conversion of the payload to the destination determines
admission, result and conversion failures. This includes the exact payload type,
checked numeric conversions, scalar formatting, and published mixed/dynamic
boxing or unboxing. Each cast evaluates its operand once. Conditions continue
to use carrier truth. For example, a false sentinel makes a condition false and
raises on an explicit bool cast.

## PHP implicit conversions of carrier operands

The [source result contract](carrier_slice.md#implicit-checked-payload-access)
owns implicit result conversion. For nullable operands, typed initialization
and declared returns select the published typed-destination
conversion. By-value calls apply the argument rules below, then reuse the same
payload conversion. Reassignment selects the published
assignment conversion. Copying into the identical carrier type preserves its
entire state in each context, including under explicit-only extraction policy.

When a context needs the payload of a different source type, first require the
publication to admit implicit extraction and the carrier family to participate.
Extract one present payload, apply the conversion authorized for that context,
and wrap the converted value if the destination is a carrier. A missing payload
raises `carrier_no_value`. A present boxed payload uses its family's conversion
and can still fail its tag or range check. Failed reassignment leaves the final
store unexecuted. A by-value conversion creates no reference to the payload.

### Nullable required values and boxed destinations

A required operation can use one layer of a nullable value when the
published extraction policy and the payload's existing operation both
admit it. The expression retains its declared type. A stable presence
proof can satisfy the check for that occurrence. Reassignment and access
that can replace the storage through a writable reference end the proof.
Truthiness, null comparisons, presence, coalescing and nullsafe access
use their own state-aware rules.

When the destination admits the payload's scalar boxing, conversion
from a nullable to `mixed` or `dynamic` boxes an absent value as null
and boxes a present payload using the ordinary payload conversion.
This rule applies to implicit conversion and explicit boxed casts.
Present false, zero and empty text retain their kinds. Result and
sentinel carriers keep their existing extraction rules. Constructing a
different carrier with a boxed payload still extracts the source before
constructing the destination. For example, an absent `?int` fails when
supplying the required payload of `result<mixed>`.

Indexed replacement and append can project a writable nullable payload
when the provider admits the operation and the carrier has writable
storage. The operation checks and updates that storage at the write.
A compound read checks the old value, then checks the slot again before
write-back. Passing the carrier as a reference still requires the
declared storage type.

## PHP builtin argument admission

A published PHP typed input uses the same typed-destination conversion as a
by-value user parameter. `strlen` takes one typed string. `str_replace` takes
three typed strings and optionally binds its replacement count to exact writable
int64 storage. Each input is evaluated and converted once in source order where
ordering matters. A failed input conversion prevents the call and its count write.

A declared PHP value parameter uses the same argument checker for source functions,
methods and runtime bindings, including opt-in general API calls. Its declared
type supplies the conversion context for literals, boxes and carriers. Explicit
exact inspection and writable-slot metadata override the value default. Native
const-reference passing describes the C++ representation. Overload selection
preserves an exact carrier overload, such as the nullable JSON encoder.

PHP kind predicates inspect boxed tags or resolve statically for native scalar and collection types. See [kind predicates](boxed_slice.md#kind-predicates).

The compiler catalog supplies argument policies and diagnostic labels separately
from named-call availability and native parameter representation. Preparation
checks them and records the conversion. A native const-reference input can borrow
a directly supplied string or the result of an admitted conversion for the call.


## PHP by-value call arguments

For a supplied argument to a function, method or typed builtin parameter,
preparation distinguishes passing a value from constructing a declared local
or return value. An exact nullable argument preserves its entire state.
Result carriers must be handled under the
[source result contract](carrier_slice.md#source-result-use) before the call.

* A plain parameter uses the published typed conversion and nullable extraction
  policy. If a required nullable payload is absent, the check raises
  `carrier_no_value` before the callee starts.
* A `?T` parameter accepts plain values under its existing typed rules, null,
  and an existing `?T`. Zero, false and the empty string remain present values.
  Different nullable payload types do not implicitly rewrap at calls.
* A direct mixed or dynamic argument can supply `?T` only if its family
  publishes a typed-destination conversion to T. Boxed null supplies an empty
  nullable. Other kinds use that conversion and supply a present payload on
  success. A wrong kind or out-of-range value raises before the callee starts.
  The argument is evaluated once.

Exact-inspection and reference parameters continue to use their declared modes.

## PHP decimal text and numeric builtin selectors

A written int64 declaration and an explicit int64 cast accept byte strings as
signed decimal integers. The complete string must match `[+-]?[0-9]+` and fit
the signed int64 range. Preparation validates literals and statically resolved
string constants and folds successful reads. Other strings are evaluated once
and checked at runtime. Syntax and range failures precede assignment to the
destination. Ordinary reassignment, argument conversion and implicit return do
not request decimal parsing. Carrier extraction follows the policy of the
originating context.

For a PHP builtin with the published numeric selector `int64|float64`, exact
membership selects a published overload. A participating carrier projects one
payload under the implicit extraction policy. A mixed or dynamic box selects
by its actual integer or floating kind and rejects other kinds. Other static
types reject during preparation. PHP number_format uses this selector at arity
one, two and four. Its remaining parameters use typed argument admission.

PHP number_format selects the exact numeric input independently of provider.
Keep integer digits exact. Round the shortest fixed decimal half away from
zero, using the exact terminating binary64 decimal when requested precision
exceeds the shortest fractional length. Negative precision rounds to the
left of the decimal point. Suppress the sign of rounded zero. Preserve
literal separator bytes, grouping in threes, defaults of zero decimals,
point and comma, and the existing nan and inf spellings for nonfinite
inputs including negative infinity. Reject unrepresentable output sizes
before construction with the existing length_error number_format_too_large.
