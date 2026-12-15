# Owned string capability matrix

Doc Status: planning

Reviewed on `v0.2/develop-php` at `f1c8da648`. The family is the canonical
owning byte string `string`, backed by `scpp::string`. The runtime uses inline
and allocated storage through one value interface. The source contracts cover
byte-exact values, operations and conditions. Flavor-specific spellings and
provider signatures are checked where published. Evidence below identifies its
flavors and backends. [Scalar contract](../../../compiler_scalars_v0_2.md#first-string-source-slice) ·
[Runtime storage and byte helpers](../../../string_slice.md) ·
[Interpolation contract](../../../string_interpolation.md)

## Family coverage

| Area | Capability or boundary | Evidence and disposition |
| --- | --- | --- |
| Types | Canonical type, literal decoding, exact bytes and value storage | Generated registration, AST-owned decoded bytes and length-aware construction. Existing C++/PHP/JS fixtures check empty, NUL and UTF-8. Grouped PHS checks an allocated value with both emitters. [Generated type](../../../../compiler/generated/types/string.php) · [Literal checks](../../../../compiler/tests/strings.php) |
| Operators | Comparison, concatenation and compound assignment | Generated handlers own admission and flavor spellings. Existing C++/PHP/JS comparison evidence covers exact bytes and strict identity. Grouped PHS covers self-append, copy independence, operand rejection, and the original value and write-back rules for an aliased or throwing RHS. [Comparison evidence](../../../../compiler/tests/string_equality.php) · [Aliased RHS regression](#compound-assignment-with-an-aliased-rhs) |
| Operators | Byte read, replacement and interpolation | Indexing has a signed integer index, checked bounds and unsigned byte result. Replacement is checked independently. Interpolation evaluates and formats pieces in order. Existing index tests cover C++/PHP/JS including mutable bytes and out-of-range behavior. The interpolation IR tests cover those flavors and PHS has native coverage for braced expressions and error paths. [Index checks](../../../../compiler/tests/string_index.php) · [Interpolation IR](../../../../compiler/tests/lowered_ir_interpolation.py) |
| Casts and conversions | Identity, explicit formatting and bounded parsing | Generated scalar-to-string conversions preserve exact bytes for identity and format null as `null`. PHP's handwritten decimal-to-int path selects separate literal and runtime flows. Its optional leading plus is part of the PHP source contract and differs from the native string conversion catalog. Typed assignment and ordinary arguments consume their own conversion contexts. [Formatting contract](../../../compiler_scalars_v0_2.md#canonical-scalar-text-in-v02) · [PHP parsing contract](../../../compiler_scalars_v0_2.md#php-decimal-text-and-numeric-builtin-selectors) · [Conversion selection](../../../../compiler/types/definition.php#L1082) · [Conversion checks](../../../../compiler/tests/family_conversions.php) |
| Calls | Value parameters, exact writable references, owned result, and generated provider calls | Grouped PHS checks an owned return and a by-value parameter on C++ and LLVM. Existing index evidence checks writable and value parameter mutation in C++/PHP/JS. The runtime catalog supplies receiver and argument contracts for byte helpers. [Provider binding](../../../../compiler/docs/strings.md#metadata-declared-byte-functions) · [Direct call checks](../../../../compiler/tests/lowered_ir_string_calls.py) |
| Storage, access and lifetime | Local initialization and replacement, call temporaries, output borrows and cleanup | Grouped PHS exercises allocated storage, independent copying and successful-write-only append. Direct literal echo needs no owning string. Output of an owned value uses its explicit length. Existing lowered lifetime evidence covers output and cleanup. The global and managed-field boundaries are tracked below. [Owned lifetime fixture](../../../../compiler/tests/fixtures/lowered_ir/structured/string_lifetime.phs) · [Global boundary](#storage-and-transport-follow-ups) |
| Control structures | Direct conditions, short-circuiting, text selection and failure cleanup | The published string condition treats empty and exactly `"0"` as false. Strict comparison with a different supported scalar identity does not use this rule. Grouped PHS verifies the skipped RHS and exception handling. Existing PHS match tests cover selection that produces an owned string and failed replacement. [Condition contract](../../../expression_evaluation.md#php-first-logical-slice--2026-11-04) · [Match and throw fixture](../../../../compiler/tests/fixtures/lowered_ir/string_match_throw/main.phs) |
| Declarations and binding | Built-in name resolution, constant publication, source and runtime lookup, and incremental recovery | C++/PHP/JS constants already cover imports, duplicates and string bytes. The grouped PHS resident test edits a binary string constant, removes its binding, checks prior output survives the failure, then restores it and compares emitted C++ with fresh output. [Constant tests](../../../../compiler/tests/constants.php) · [Resident string test](../../../../compiler/tests/compiler_capabilities/owned_strings_incremental.php) |

## Compiler stage trace

For expression-only operations, collection and publication belong to the enclosing
file/body and the declarations referenced by their operands. The built-in type and
provider catalog come from generation. These expression forms publish no source symbols.
[Parser](../../../../compiler/03_parse/parser.php#L1989) ·
[Symbol publication](../../../../compiler/compiler/symbols.php#L37) ·
[Preparation owner](../../../../compiler/04_analyze/prepare/prepare.php) ·
[Checklist](../audit_checklist.md)

| Capability | Metadata and generation | Parsing | Collection and publication | Preparation | Lowering | Emission |
| --- | --- | --- | --- | --- | --- | --- |
| Identity and literals | Runtime string row supplies canonical registration, storage and generated type operations | Literal AST retains the source token and escape flavor | Scope resolves the written type through the built-in registry | String literal decoder settles exact bytes independently of the scalar constant cache | Emits literal bytes with explicit length or uses the direct echo route | C++ constructs `scpp::string`; LLVM materializes length-tagged bytes and calls string construction where storage is needed |
| Concatenation and comparison | Generated syntax, operand eligibility, output type and compound availability | Binary and assignment forms retain the common operator and operand order | Local/reference destination and operand bindings come from the body | Settles conversion, execution/result type and compound write-back | Length-aware comparison can snapshot operands. String dispatch still selects by concrete type in expression and branch lowering. Local and field compound updates share the append and write-back path | C++ uses string operations and LLVM emits string compare/append helpers. The grouped fixture checks both on binary NUL and operand effects |
| Indexing | Generated indexing interfaces describe byte availability and replacement | Index AST retains receiver and position | Operand references use the enclosing scope and provider signatures | Checks the index and access mode, and prepares the read or replacement conversion | Checked byte operations consume the facts | C++ and LLVM emit checked byte operations |
| Text formatting | Scalar conversion rows, stdout writer transports and the core Stringable contract supply the available strategies | Echo retains ordered operands, casts retain their destination, and interpolation retains ordered parts | Operand and formatter references use the enclosing scope and provider signatures | One resolver records the selected strategy for echo, casts and interpolation under each context's admission rules | Echo consumes direct writers when available. Casts and interpolation share owned-text construction | C++ and LLVM preserve the canonical bytes and ordered effects. The grouped fixture checks all three consumers |
| Conversion and conditions | Format and truthiness are different capabilities. PHP decimal-to-int admission is authored in destination logic | Written casts retain target type. Typed destinations, logical operators and branches retain their own intent | Built-in types and formatter targets resolve independently | Records conversion codes, rejects context mismatches and selects condition facts | Formatting consumes the settled conversion. Branch lowering still chooses the string operand path with a concrete identity check | C++ string methods/runtime helpers and LLVM string ABI implement the selected routes |
| Calls and owned storage | Generated type declares inferred-local/field support, private transfer and reset; provider call signatures supply parameter/result contracts | Typed signatures, parameter modes, storage kind and initializer remain explicit | Published signatures, field scopes, and global slots use common symbol machinery | Checks exact reference admission, assignment and field conversions, and global storage support | Materializes string slots, copy/move/replace and cleanup instructions; ordinary result and assignment routing still contains concrete string selection | C++ uses owning storage and RAII. LLVM uses an explicit result location for owned returns and drops on normal and unwind paths |
| Selection and declaration dependencies | Comparison capabilities inform labels; generated type supplies string declaration and literal conversion support | Retains case/arm structure, const name/type, imports and initializer | Collection reports duplicates and publishes stable constant/function entries | Checks subject/label contracts and watches constant/signature dependencies. Changes invalidate prepared bytes and bindings | Consumes the prepared arm and declared string bytes, and chooses owned result lifetime | C++/LLVM PHS match and failure fixtures exercise the expression result; resident test compares C++ publication after recovery |

Primary trace anchors are the [metadata string family](../../../../runtime/metadata/runtime.json#L583),
[string preparation](../../../../compiler/04_analyze/prepare/strings.php),
[declaration preparation](../../../../compiler/04_analyze/prepare/literals.php#L45),
[shared string lowering](../../../../compiler/05_backend/lowering/strings.php),
[condition lowering](../../../../compiler/05_backend/lowering/selection.php#L160),
[structured C++ emission](../../../../compiler/05_backend/emit_cpp/function.php#L346)
and [LLVM emission](../../../../compiler/05_backend/emit_llvm/function.php#L337).

## Compound assignment with an aliased RHS

**Fixed in shared string assignment lowering.**
The existing contract snapshots the previous left value before computing the
RHS. The following program printed `changed!` on the original audited
lowering and now prints `old!`.

```php
function suffix(string &$slot): string {
    $slot = "changed";
    return "!";
}
$slot string = "old";
$slot .= suffix($slot);
echo $slot;
return 0;
```

Locals and reference parameters now share the field route that copies the
old value before the RHS, appends to the copy and moves the result into the
original destination after success. Simple local reads and string literals
still append directly for locals and reference parameters. The grouped PHS
fixture checks a binary string, an aliased reference parameter, self-append,
and a throwing RHS that writes to the destination before throwing.
[Compound contract](../../../compiler_scalars_v0_2.md#string-only-concatenation--2026-11-06) ·
[Local and field routes](../../../../compiler/05_backend/lowering/strings.php#L518) ·
[Grouped fixture](../../../../compiler/tests/compiler_capabilities/owned_strings.phs)

For locals and reference parameters, identity assignment selects the write
path from the destination's lowered storage. Plain assignment and compound
write-back use the same final store. It copies a borrowed source and moves
an owned temporary. The grouped fixture also covers assignment from a
reference-return call, self-assignment through aliases, and assignment from
an owned result into a reference parameter.

## Storage and transport follow-ups

- **Namespace globals.** The general contract requires a storable value and an
  initializer/lifetime valid for the slot. The generated string type currently
  rejects this declaration via `supports_global_storage()`. The scalar
  global binder produces a deferred diagnostic. Owned-string publication
  needs a decision on initialization, destruction and initially supported
  initializers. Discuss it before expanding this source surface.
  [Namespace contract](../../../namespaces_v0_2.md#explicit-globals) ·
  [Generated admission](../../../../compiler/generated/types/string.php#L65)
- **Representation selection.** Lowering checks concrete string identity for
  several assignment, condition, comparison, and by-value routes even though
  the generated type already publishes transfer and operation capabilities.
  Separate a reusable prepared recipe from the actual owned byte storage and
  backend ABI before introducing a shared trait. Retain the distinct borrowed,
  copied and owned result modes.
  [Assignment route](../../../../compiler/05_backend/lowering/owners.php#L222) ·
  [Comparison route](../../../../compiler/05_backend/lowering/expressions.php#L107) ·
  [Call routing](../../../../compiler/05_backend/lowering/calls.php#L118)
- **Owned cleanup.** The generated storage lifetime recipe now selects the
  destructor for owned string slots. Construction still registers the slot
  at the point it becomes live. Twenty-five explicit string registrations
  and two string-specific emitter cases were replaced by shared recipe
  consumers. [Native storage destruction](../../../../compiler/docs/generated_lowering.md#native-storage-destruction)
- **Adjacent families.** Track strings in managed fields and records, collections,
  carriers, callbacks, and string-backed or string-payload enums in the
  [cross-family ledger](../cross_family_ledger.md#owned-string-ownership-and-text-operations).
  Keep provider-specific helper catalog coverage with its
  [string API inventory](../../helpers_and_libraries/string_families_audit.md).
  The grouped evidence does not establish Python interpolation parity or full
  backend parity across all text-producing providers.

## Permanent evidence

`compiler_capabilities_owned_strings` runs the [grouped PHS fixture](../../../../compiler/tests/compiler_capabilities/owned_strings.phs)
on emitted C++ and direct LLVM, verifies LLVM modules, and runs its
[resident publication check](../../../../compiler/tests/compiler_capabilities/owned_strings_incremental.php).
Existing evidence is reused for exact bytes and declared C++/PHP/JS flavor
coverage. The audit adds no source-language contract changes.

The grouped fixture passed on dev002 in 1.09 seconds in isolation. Nine
focused existing checks passed locally. The dev002 default run with PHP 8.5
passed 933 of 959 tests. All 26 failures reproduced against the cutoff
snapshot with the original test registration and harness.
The existing scoped-byte lifetime proof passed in isolation (3.93 seconds)
with the system standard-library headers and section garbage collection.
The standalone proof's unmodified link includes unused mixed wrappers whose
definitions are outside that proof's link inputs.
