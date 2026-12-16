# Owned string capability matrix

Doc Status: planning

Reviewed on `codex/compiler-capabilities-performance` through ordinary string closeout. The family is the canonical
owning byte string `string`, backed by `scpp::string`. The runtime uses inline
and allocated storage through one value interface. The source contracts cover
byte-exact values, operations and conditions. Flavor-specific spellings and
provider signatures are checked where published. Evidence below identifies its
flavors and backends. [Scalar contract](../../../compiler_scalars_v0_2.md#first-string-source-slice) ·
[Runtime storage and byte helpers](../../../string_slice.md) ·
[Interpolation contract](../../../string_interpolation.md) ·
[Full strings coverage audit](../strings_audit.md)

## Family coverage

| Area | Capability or boundary | Evidence and disposition |
| --- | --- | --- |
| Types | Canonical type, literal decoding, exact bytes and value storage | Generated registration, AST-owned decoded bytes and length-aware construction. Existing C++/PHP/JS fixtures check empty, NUL and UTF-8. Grouped PHS checks an allocated value with both emitters. [Generated type](../../../../compiler/generated/types/string.php) · [Literal checks](../../../../compiler/tests/strings.php) |
| Operators | Comparison, concatenation and compound assignment | Generated handlers own admission and flavor spellings. Preparation selects the shared byte comparator for predicates and `<=>`. Grouped PHS covers both backends, including an RHS that mutates the left operand, self-append and throwing compound RHS. Preparation selects append for binary and compound forms in the three published flavors. [Comparison evidence](../../../../compiler/tests/string_equality.php) · [Aliased RHS regression](#compound-assignment-with-an-aliased-rhs) |
| Operators | Byte read, replacement and interpolation | Indexing has a signed integer index, checked bounds and unsigned byte result. Replacement is checked independently. Interpolation evaluates and formats pieces in order. Existing index tests cover C++/PHP/JS including mutable bytes and out-of-range behavior. The interpolation IR tests cover those flavors and PHS has native coverage for braced expressions and error paths. [Index checks](../../../../compiler/tests/string_index.php) · [Interpolation IR](../../../../compiler/tests/lowered_ir_interpolation.py) |
| Casts and conversions | Identity, explicit formatting and bounded parsing | Scalar-to-string conversions preserve exact bytes for identity and format null as `null`. The generated `from_string` rule grants the checked decimal parser for PHP-flavor int64 casts and written integer declarations. Preparation checks known text with the PHP grammar, which accepts a leading plus. C++ and LLVM exercise the same parser and check that failure preserves the destination. [Formatting contract](../../../compiler_scalars_v0_2.md#canonical-scalar-text-in-v02) · [PHP parsing contract](../../../compiler_scalars_v0_2.md#php-decimal-text-and-numeric-builtin-selectors) · [Grouped tests](../../../../compiler/tests/compiler_capabilities/owned_strings.phs) |
| Calls | Value parameters, exact readonly and writable references, owned results, and generated provider calls | Grouped PHS checks owned returns, by-value defaults, readonly observation of an alias write, named argument order and failure before invocation on C++ and LLVM. Existing index evidence checks writable and value parameter mutation in C++/PHP/JS. The runtime catalog supplies receiver and argument contracts for byte helpers. [Provider binding](../../../../compiler/docs/strings.md#metadata-declared-byte-functions) · [Direct call checks](../../../../compiler/tests/lowered_ir_string_calls.py) |
| Storage, access and lifetime | Local initialization and replacement, namespace globals, call temporaries, output borrows and cleanup | Grouped PHS exercises allocated storage, independent copying and successful-write-only append. Literal-initialized globals preserve byte length and can be copied across source units. Existing lowered lifetime evidence covers output and cleanup. [Owned lifetime fixture](../../../../compiler/tests/fixtures/lowered_ir/structured/string_lifetime.phs) · [Global storage](#storage-and-transport-follow-ups) |
| Control structures | Direct conditions, short-circuiting, text selection and failure cleanup | The published string condition treats empty and exactly `"0"` as false. Strict comparison with a different supported scalar identity does not use this rule. Grouped PHS verifies the skipped RHS and exception handling. Existing PHS match tests cover selection that produces an owned string and failed replacement. [Condition contract](../../../expression_evaluation.md#php-first-logical-slice--2026-11-04) · [Match and throw fixture](../../../../compiler/tests/fixtures/lowered_ir/string_match_throw/main.phs) |
| Declarations and binding | Built-in name resolution, constant publication, source and runtime lookup, and incremental recovery | C++/PHP/JS constants already cover imports, duplicates and string bytes. The grouped PHS resident test edits, removes and restores string constants and a global binding. Formatter signature and contract failures invalidate the unchanged caller. Recovered C++ and LLVM output matches fresh output. [Constant tests](../../../../compiler/tests/constants.php) · [Resident string test](../../../../compiler/tests/compiler_capabilities/owned_strings_incremental.php) |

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
| Concatenation and comparison | Generated syntax, operand eligibility, output type, compound availability, and byte-comparison strategy | Binary and assignment forms retain the common operator and operand order | Local/reference destination and operand bindings come from the body | Settles conversions, execution/result type, compound write-back, and the byte-comparison or append operation | Predicates and `<=>` share a length-aware comparison with a left snapshot. Local and field compound updates share the append and write-back path | Both backends compare bytes once and normalize the sign for `<=>`. The grouped fixture checks embedded NUL, unsigned bytes, prefix order, and an RHS that mutates the left storage |
| Indexing | Generated indexing interfaces describe byte availability and replacement | Index AST retains receiver and position | Operand references use the enclosing scope and provider signatures | Checks the index, selects the checked byte access, and prepares the replacement conversion | Uses the prepared read or replacement. The key is saved and replacement tests the current bounds after RHS conversion | C++ and LLVM emit checked byte operations |
| Text formatting | Scalar conversion rows, stdout writer transports and the core Stringable contract supply the available strategies | Echo retains ordered operands, casts retain their destination, and interpolation retains ordered parts | Operand and formatter references use the enclosing scope and provider signatures | One resolver records the selected strategy for echo, casts and interpolation under each context's admission rules | Echo consumes direct writers when available. Casts and interpolation share owned-text construction | C++ and LLVM preserve the canonical bytes and ordered effects. The grouped fixture checks all three consumers |
| Conversion and conditions | The generated text parser rule grants specific destination, flavor and context combinations. Truthiness has its own capability | Written casts retain target type. Typed destinations, logical operators and branches retain their own intent | Built-in types and formatter targets resolve independently | Records conversion codes, folds valid decimal text and selects condition facts | Text conversion consumes the settled operation. Branches and short ternary share the prepared byte truth strategy | C++ and LLVM use the generated truth test and parser for dynamic decimal text |
| Calls and owned storage | Generated type declares inferred-local/field support, private transfer and reset; provider call signatures supply parameter/result contracts | Typed signatures, parameter modes, storage kind and initializer remain explicit | Published signatures, field scopes, and global slots use common symbol machinery | Checks exact reference admission, assignment and field conversions, and global storage support | Ordinary locals and direct call signatures query the same owned-text storage. Value arguments construct a private slot, and reference arguments use the selected place. Local and reference assignment share their final store. Field destinations and provider special cases retain their own paths | C++ uses its native return convention and RAII. LLVM move-constructs private temporary results in caller storage, copies borrowed results, and drops live slots on normal and unwind paths |
| Selection and declaration dependencies | Comparison capabilities inform labels; generated type supplies string declaration and literal conversion support | Retains case/arm structure, const name/type, imports and initializer | Collection reports duplicates and publishes stable constant/function entries | Checks subject/label contracts and watches constant/signature dependencies. Changes invalidate prepared bytes and bindings | Consumes the prepared arm and declared string bytes, and chooses owned result lifetime | C++/LLVM PHS match and failure fixtures exercise the expression result; resident C++ units and LLVM units with their adapters match fresh emission after recovery |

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

- **Namespace globals.** Metadata admits owned string storage with a string
  literal initializer. Namespace globals reuse the static string storage
  lifecycle used by record properties. Grouped C++ and LLVM evidence covers
  allocated strings with embedded NUL, cross-file reads and copying, and
  recovery after initializer edits and removal. [Qualified writes](../horizontal/qualified_globals.md)
  cover replacement, append with a reentrant RHS, nullable fallback and failure.
  Bare writes retain local semantics.
  [Namespace contract](../../../namespaces_v0_2.md#explicit-globals) ·
  [Generated admission](../../../../compiler/generated/types/string.php#L65)
- **Representation selection.** Field writes still have handwritten routing.
  Comparison, truth, append and checked byte access use prepared selections.
  Ordinary locals and direct signatures use the shared owned-text storage query. Reuse prepared transfer where
  the destination and ownership rules agree.
  [Closeout order](../strings_audit.md#stage-checks-and-closeout-order) ·
  [Assignment route](../../../../compiler/05_backend/lowering/owners.php#L222)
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
coverage. Literal-initialized owned globals are specified by the
[namespace contract](../../../namespaces_v0_2.md#owned-string-globals).

The grouped fixture passed on dev002 in 1.09 seconds in isolation. Nine
focused existing checks passed locally. The dev002 default run with PHP 8.5
passed 933 of 959 tests. All 26 failures reproduced against the cutoff
snapshot with the original test registration and harness.
The scoped-byte default check uses the configured toolchain and prebuilt runtime.
It verifies the scanner's independent byte storage, checked bounds and raw bytes.
Owner replacement and append suppress the scoped view and read the updated
string. The on-demand matrix keeps C++, PHP and JS coverage for the default and
renamed checked read. Its generated runtime build uses the configured standard
library and discards unused sections that reference other providers.
