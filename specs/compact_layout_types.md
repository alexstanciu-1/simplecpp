# Compact records and backed enums

Doc Status: normative

## Structs

A struct stores its fields inline. Copying a copyable struct copies each field according to its type. Copying a shared object field preserves object identity. A private field has the same storage and copy behavior as a public field. Container fields retain the element, key and ownership requirements of their declared type. A struct containing a noncopyable field cannot gain copyability through nesting or optional wrapping.

An empty record occupies one byte with alignment one. This applies to standalone
values, embedded fields and collection elements. Consecutive empty fields occupy
distinct byte offsets.

Field storage alone does not supply a readable value. Construction must initialize required fields, taking declared defaults into account. A typed record initializer resolves fields against the destination declaration. Constructor calls use the declared parameter types and defaults. Structural similarity does not convert between nominal record types. See the [required-field rules](type_use_modifiers.md#temporary-field-storage-exceptions).

## Backed enums

Each declaration introduces a nominal type. Case names and backing values must be unique. Integer literals must fit the declared backing. An omitted backing or explicit `int` exposes int64 through `enum_value`. Compact storage then covers both extreme case values. A fixed-width backing selects that exact representation. A string backing compares decoded bytes exactly, including empty strings and embedded NUL. Its compact internal tag is private.

In PHP flavor, `public`, `protected`, `private`, `move` and `empty` may name cases. A qualified reference such as `Visibility::public` selects the case, and `enum_name` preserves its spelling. `Type::class` remains a type marker.

A case is immutable. By-value arguments, returns, fields, declared case defaults, equality and selection preserve enum identity. Equality requires the same enum type. A selection returning enum values preserves that type. Nullable and result payloads retain the carrier's presence or failure state. Operators on a plain enum do not implicitly unwrap a carrier. Public instance methods receive the nominal enum value.

Integer-backed cases of the same nominal enum support `<`, `<=`, `>`, `>=`
and `<=>` wherever the source flavor provides the operator. Compare their
declared integer backing values, independently of declaration order and
compact storage. Relational operators produce `bool`. Three-way comparison
produces `int64` equal to -1, 0 or 1 for less, equal or greater, respectively.
Evaluate each operand once in source order. The comparison never subtracts
the backing values.

Ordering requires two operands of the same enum. An integer, a different
enum with matching backing values, a string-backed enum or a payload enum
cannot participate. This permission grants no arithmetic, bitwise operations,
implicit integer conversions or new carrier extraction.

`enum_name` returns the case name. `enum_value` returns its backing value. `enum_from_value` checks membership in the requested enum and throws for an unknown backing value. No implicit assignment conversion exists between an enum and its backing. See [compiler coverage and frontend spellings](../compiler/docs/enums.md).

## Enum cases with payloads

PHS admits an unbacked enum whose cases can carry positional typed values.

```php
enum State {
    case Ready;
    case Done;
    case Formula(int, string $label);
}

$state = State::Formula(42, "area");
echo match ($state) {
    State::Ready => "ready",
    State::Done => "done",
    State::Formula($value, $caption) => "{$value}: {$caption}",
};
```

Construction takes one positional argument per declared payload and evaluates
arguments in written order using ordinary checked argument conversions. A case
without payloads uses its qualified name as a value. A binding pattern takes
one distinct name per payload in declaration order. Each name denotes a fresh
local of the declared type in that arm's result expression. Default-free
matching covers every case of the nominal enum.

Each payload may be `int`, `bool`, `float`, `string`, `byte` (the `uint8` alias),
`uint16` where the numeric module is enabled, or a required application object
type such as `Address`. An optional declaration name documents its position.
The match arm chooses its own binding names. String payloads own their text
across copies and returns. A required object payload holds a strong reference
to the original object. Copying an enum retains that identity. Construction
checks that the object is present before publishing the case, and the pattern
binds the required object type.

These enums have no numeric backing values or authored methods and require
construction through a named case.

## Restricted unions

PHP flavor writes a restricted union as `union Name { public int $member; }`.
Its members share a payload region. The native layout includes the state used
to check which member is active. Payloads must support trivial lifetime management throughout their representation. Strings, object handles and containers are excluded even inside a nested struct payload. A union member cannot declare a default initializer.

No-argument construction leaves the union without an active member. Whole-member assignment evaluates and converts the replacement before installing it. A failure preserves the old payload. Copying a union copies its active value. A read, nested write or reference requires the corresponding member to be active and initialized. An inactive access fails with `inactive_union_member`. The application maintains
a tag when it needs to inspect which member it last selected.

## Layout queries

`layout_sizeof`, `layout_alignof`, `layout_offsetof` and `layout_field_sizeof` observe the target compiler's layout. Type and field arguments name declarations at compile time. Field queries require a direct public instance field. Offset queries cover public-field layouts without polymorphism or inheritance. Source functions may shadow the query names. Packing controls, user alignment, general reflection and a portable external ABI remain outside this contract.
