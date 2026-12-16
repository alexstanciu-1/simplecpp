# v0.2 static members
Doc Status: normative

Classes and structs share the following bounded member contract. Static is a
modifier on an ordinary property or method, not a separate declaration family.
Properties, methods and constants occupy separate name categories; the same name
may occur once in each. Omitted visibility is public. Private members are accessible
only in the declaring type's context, including its static methods and defaults.
Duplicate/conflicting modifiers and unsupported combinations reject in preparation.

## PHP bootstrap compiler coverage

Public struct constants accept an explicit type and a literal initializer under the
ordinary named-constant conversion rules. PHP and C++ read `Point::LIMIT`; JS reads
`Point.LIMIT`. JS locals and parameters take precedence as field receivers.
The declaration spellings are PHP `public const int LIMIT = 2;`, C++
`static constexpr int LIMIT = 2;` and JS `const LIMIT: int = 2;`.

Public static struct properties currently require an explicit type and scalar literal initializer.
This includes string literals, whose bytes initialize one shared storage location in the declaring unit.
PHP accepts `public static int $count = 2;`, C++ accepts `static int count = 2;`,
and JS accepts `static count: int = 2;`. Read and assign through `Point::$count`,
`Point::count` and `Point.count`, respectively. The bootstrap slice covers type-qualified
reads and plain statement writes with the existing global-storage type and assignment rules.

With the numeric module selected, an explicitly typed static property can use
`int8`, `int16`, `int32`, `uint16` or `uint32` with an integer literal
initializer. The literal is checked against the declared type. Type-qualified
reads and plain assignments preserve that identity. Compounds and updates use
the same numeric rules as local variables of the declared type.

A static property can hold a [program-lifetime nullable scalar](namespaces_v0_2.md#program-lifetime-nullable-scalars).
An omitted initializer or explicit null establishes absence. An admitted
literal establishes presence even for zero, false and empty text. PHP plain
assignment, statement `??=`, eager compounds and discarded steps use the
same payload operations and checked write-back as instance fields. Evaluate
an expression qualifier exactly once before reading the property. Static
storage belongs to the declaring type across calls and source units. This
adds no general expression initializers, reference escape or atomic updates.

A PHP static property can hold an optional class owner initialized with `null`.
For example, in class `Item`, `private static ?self $current = null;` and
`private static ?Item $current = null;` declare the same storage type. An
explicit class name follows ordinary namespace and import resolution. Assigning
an owner to the slot retains it until replacement or clearing.

Numeric static properties also accept statement `+=`, `-=`, `*=`, `/=` and `%=` wherever the ordinary
numeric compound contract admits the operands. Both explicit and declaring-type qualifiers are supported.
Integer static properties accept the same bitwise and shift compounds as integer locals, including checked shift counts and checked narrowing on write-back.
The compiler snapshots the property before evaluating the RHS and stores the
result after checked write-back. If write-back fails, the compound performs no
store. Effects from evaluating the RHS still apply.
Prefix and postfix `++` and `--` are also supported as standalone statements and in the final update clause of a braced `for` loop on
writable numeric instance and static properties, using the same type rules as
local updates. For example, a static `byte` increments from 255 to 0 and
decrements from 0 to 255. Omitted initializers remain outside this slice.

Public static struct methods accept the same parameters, defaults, writable references
and returns as ordinary struct methods. PHP and C++ call `Type::method(args)`; JS calls
`Type.method(args)`. In JS a visible local or parameter selects instance lookup first.
Where a namespace function and a static method share the same written C++ or JS path,
the existing namespace function takes precedence. An explicit type name admits named arguments
on static methods with fixed value or supported reference parameters, including inherited methods. For example,
`Child::make(count: first(), offset: second())` binds labels against the selected declaration,
evaluates and converts `first()` before `second()`, and passes the results in parameter order.
The same label rules apply to lexical static calls. Lookup starts at the declaring
type for PHP `self::`, C++ `Self::` and JS `class.`, or at its immediate base for
PHP `parent::`, C++ `Parent::` and JS `super.`. Labels bind to the selected declaration.
A call from an inherited static body forwards its current called type, including through
these labeled calls. For a late-bound call such as `static::make(count: 3)`, preparation
resolves the method for the current called type and binds labels to that declaration's
parameters. A child that inherits the method uses the inherited names. A child that
redeclares it supplies its own names and parameter positions.

A static method body has no `this` receiver.

Inside a struct method or constructor, PHP `self::`, C++ `Self::` and JS `class.`
qualify the declaring struct directly. They support static calls, constant reads
and plain static property reads and writes. PHP preserves the property sigil
(`self::$count`). These qualifiers take lexical precedence over a namespace or
local named after the struct, including in a static body. Ordinary JS names keep
their existing local-first lookup. The shorthand is scoped to member access in
bodies; it introduces no general-purpose type alias.

Static methods, properties and constants can be private. PHP and JS mark each
declaration with `private`; C++ uses a `private:` section. A body owned by the
declaring struct can use either the explicit type name or its declaring-type
qualifier. External calls, property reads and writes, and constant reads reject
during preparation, including from another struct in the same file.

## Qualification and calls

`Type::method(args)` and `self::method(args)` select static methods. `self` denotes
the declaring type and requires that context. Static methods have no `$this`.
They reuse ordinary callable arguments, defaults, conversions and return rules;
the current method slice admits the [shared method parameter contract](instance_methods_v0_2.md#shared-method-parameters--2026-10-07)
(values, fixed writable/read-only references and typed trailing packs), value/void returns
and [same-origin reference returns](instance_methods_v0_2.md#same-origin-method-reference-returns--2026-10-07).
Explicit arguments evaluate once in source order. Instance methods require `->`;
static methods require `::` in this slice.

### Expression-qualified static calls — 2026-10-07

`$object::method(args)` and `produce()::method(args)` select a fixed static method
from the qualifier's declared concrete class/struct type, not its runtime class.
A named call with fixed parameters binds each label to that selected declaration.
For example, if `produce()` returns a `Child` through its declared type `Base`,
`produce()::make(count: first(), offset: second())` uses the parameter names and
positions of the method selected through `Base`.

Supported record storage modifiers share this nominal selection, including inline,
shared, unique and weak storage. Read-only storage may qualify a static call.

Evaluate the qualifier exactly once, discard its result, then evaluate arguments
once in source order and invoke the selected static method. Evaluation failure
prevents arguments and invocation. The discarded evaluation is a complete statement:
its temporary result is released before arguments. Qualification itself introduces
no copy, ownership transfer, instance retention, dereference or weak lock. Ordinary
evaluation inside the qualifier still has its normal effects and checks.
Absent typed handles are therefore permitted; there is no instance presence check.

This deliberately replaces v0.1's unevaluated `class_t<decltype(expr)>` lowering.
Use existing callable parameter/default/variadic/reference-return and visibility
rules. No `$this` is supplied to the static method. Non-static targets, unknown
members, inaccessible methods, dynamic member names and qualifiers without a known
concrete record target reject before C++ generation. The inheritance contract now
enables inherited selection and late-static calls using that declared called type.
Interface-based static implementation selection remains deferred; a static interface
signature alone does not identify an implementation.

### Expression-qualified properties and constants — 2026-10-07

The same declared-type qualification supports `$object::$property` reads, plain writes,
compound writes and discarded prefix/postfix updates, as well as `$object::CONSTANT` reads, including expression qualifiers
such as `produce()::$property`. Reuse the normal property/constant name categories,
visibility, storage and assignment-conversion rules. Qualification does not create
per-instance static storage.

Evaluate and discard the qualifier once before reading the selected member, including
when a constant's value is substituted into generated code. For a plain write,
evaluate/discard the qualifier first, then evaluate and convert the RHS, then assign.
If either evaluation or conversion fails, that assignment does not occur; earlier
effects are not rolled back. A read-only qualifier can write a mutable static property:
it identifies the type, not the instance storage being modified. Absent typed handles
are valid as with static calls; evaluating the qualifier can still fail normally.

Expression-qualified constants are runtime expressions, not constant expressions.
Reject them in constant declarations, constant-only defaults and switch/match labels;
never discard qualifier effects during folding. Constants cannot be assigned.
Dynamic names, reference escapes and nested
value-producing property assignments are not enabled by this slice. Interface and
inherited qualification follow the inheritance contract's availability boundaries.

`Type::NAME` and `self::NAME` select member constants. Constants reuse source
constant evaluation: bool/int/float/string literals, constant references and
supported numeric signs. Cycles and invalid initializers reject even if unused.
General arithmetic folding remains outside the existing bounded evaluator.
Member constants are not published as namespace constants. Their values and
visibility participate in incremental dependency invalidation.
Bare constant names inside methods/defaults retain namespace/import lookup;
member constants require type or `self` qualification.

## Type-owned properties

`Type::$property` and `self::$property` read type-owned storage; plain statement
assignment uses the ordinary typed assignment conversion. Static fields are not
part of instance layout, instance copy capability, constructor inputs or synthesized
`data` inputs. `set:` cannot target them.

An omitted initializer is allowed only for types with an admitted static default.
Explicit initializers use the shared supported constant-expression/default
conversion path, including permitted null and enum defaults. A required static
object field needs a supported initializer that supplies a present value. Both
`public static Node $node;` and `public static Node $node = null;` are rejected.
Use `public static ?Node $node = null;` to assign a `Node` later in executable code.
Calls, object creation and data-construction literals are outside the current
static initializer rules. Initialization occurs once per type-owned storage location.

C++ lowering emits a static declaration in the type header and exactly one storage
definition in the declaring source's implementation unit. Static method definitions
are also out of line; `static` appears only on their header declarations. Constants
may be substituted from their prepared immutable values; no runtime storage is required.

## Explicit boundaries

The [concrete inheritance extension](inheritance_v0_2.md) now enables inherited
static lookup and protected access, preserving original declaring-type storage.
It also enables explicit `parent::` methods/constants/static properties, with lookup
starting at the immediate base. Compatible static-method redeclarations are enabled
under that spec's exact-signature, visibility and finality rules; they do not establish
virtual dispatch. The inheritance spec owns implemented instance overrides/interfaces
and construction boundaries, superseding the original blanket CH11 deferral.

A synchronous PHP static method may declare a trailing by-value pack. For
`Scores::sum(int $base, int ...$items)`, callers may supply individual tail
arguments or unpack a matching vector after the fixed prefix. The reference
`Scores::sum(...)` adapts to a matching typed callback or owned callable.
Redeclarations must preserve the variadic marker even when both declarations
would pass the same native vector type.

Late-bound `static::` and shared-class `new static` are enabled in concrete static
call implementations under the inheritance contract. Static signatures are checked
eagerly; bodies are checked per demanded called-type instance, not for every unused
declaration. C++ helpers retain the original declaring type's access context and have
out-of-line definitions; they do not become additional source-language members.
Native-reference escape from static properties and runtime-called-type propagation
through instance methods remain gated. These gates are not permanent prohibitions.

## Property updates — 2026-10-07

Instance and static properties of classes/structs accept the same compound
assignments and prefix/postfix increment/decrement as existing local storage,
subject to the property's type, visibility and writability. No new operators or
implicit conversions are conferred by property storage. Constants reject updates.

Resolve the target once. Expression-qualified static updates evaluate/discard the
qualifier once before accessing type-owned storage, including absent or read-only
qualifiers. Instance updates require existing stable receiver storage and respect
read-only access and explicit weak locking. Temporary receiver support is unchanged.

PHP plain static strings support statement `.=`. Evaluate any expression
qualifier once, snapshot the old string before RHS effects, then commit the
completed append to the selected type storage. PHP instance fields and
scalar static properties follow the [scalar write rules](compiler_scalars_v0_2.md#php-carrier-operands-and-writes)
and [ordered evaluation rules](expression_evaluation.md#compound-updates--2026-10-10).
Other flavors retain the current order-independent-operand restriction.
Computation and conversion precede write-back: failure does not perform the final
assignment, but earlier evaluation effects are not rolled back. Compound and prefix
updates yield the new value; postfix yields the old value. These are value results,
not escaping references. Indexed updates, static-property reference escapes and
nested plain-property assignment expressions remain outside this slice.
