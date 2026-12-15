# Strings coverage audit

Doc Status: planning

Reviewed on `codex/compiler-capabilities-performance` at `8954c574d`.
This audit covers the canonical owned byte string, the compiler's text consumers,
and the boundary contracts of published text providers. The
[owned string matrix](matrices/owned_string.md) holds the detailed compiler trace.
The [cross-family ledger](cross_family_ledger.md#owned-string-ownership-and-text-operations)
owns work that needs another type family. The [stage checklist](audit_checklist.md)
defines the evidence needed to close a row.

**Evidence terms.** Verified means a named test or retained run exercises the
stated slice. Published means metadata exposes an API under its flavor and module
rules, with wider behavior still to verify. Review means a remaining compiler
route, evidence gap, or source policy decision. A native binding can be published
while the corresponding source cast remains unavailable.

## 1. Types

| Capability | Evidence and remaining coverage |
| --- | --- |
| Canonical `string`, default-runtime availability, inferred and written type | Generated registration and literal admission. Check identical type identity across files, provider imports and supported flavors. Keep provider presence separate from a flavor's source name. [Type and literal trace](matrices/owned_string.md#compiler-stage-trace) |
| Literal syntax, escape decoding, exact bytes and constants | C++, PHP and JS literal fixtures cover empty text, high bytes, UTF-8, NUL and adjacent escapes. Track source-file encoding separately from the value's arbitrary bytes. String constants retain decoded bytes independently of the scalar constant cache. [Literal tests](../../../compiler/tests/strings.php) · [Constant tests](../../../compiler/tests/constants.php) |
| Inline and allocated representations | Native consumer and grouped compiler tests cover ownership and exact bytes. Keep layout, ABI and inline capacity with the runtime. Recheck the inline-to-allocated transition, copies, moves and destruction when changing storage. [Runtime contract](../../string_slice.md#metadata-and-generated-public-api) · [Native consumer](../../../tests/string_consumer.cpp) |
| String, byte, code point, and borrowed view | Indexed string access yields a byte. Explicit UTF-8 helpers operate on Unicode scalar values with documented malformed-input behavior. Scoped views have a separate lifetime and escape boundary. Grapheme segmentation and normalization are separate provider decisions. [Index contract](../../index_operator.md) · [UTF-8 contract](../../string_slice.md#explicit-utf-8-helpers) · [Scoped-view evidence](../../../compiler/tests/scoped_byte_view_native.py) |

## 2. Operators and text construction

| Capability | Evidence and remaining coverage |
| --- | --- |
| Equality, inequality, ordering and strict identity | Existing fixtures exercise exact-byte equality, ordering and supported strict identity. Check heterogeneous strict identity, both operand effects, and comparison against a value changed by the RHS. Keep comparison behavior distinct from case folding, collation, natural ordering and truthiness. [Scalar comparison](../../compiler_scalars_v0_2.md#string-comparison--2026-11-06) · [Comparison tests](../../../compiler/tests/string_equality.php) |
| Concatenation and compound assignment | Generated flavor spellings and admission. Grouped C++ and LLVM evidence covers aliasing, self-append, success-only write-back and throwing RHS. Audit remaining destination and source representations in field, indexed and carrier intersections. Numeric and bitwise operators use their own families. [Concatenation contract](../../compiler_scalars_v0_2.md#string-only-concatenation--2026-11-06) · [Write-back evidence](matrices/owned_string.md#compound-assignment-with-an-aliased-rhs) |
| Byte reads and replacement | Checked bounds, result width and value conversion have native evidence. Check key evaluation, write order, failure before mutation, and eligibility for field and view receivers. Keep indexed access distinct from the sentinel-returning byte helper. [Index contract](../../index_operator.md) · [Index tests](../../../compiler/tests/string_index.php) |
| Interpolation | PHP shorthand and braced insertions, JS templates and C++ f-literals have separate syntax rules and common prepared text strategies. Check snapshots, lookup failures, exact bytes, output ordering and temporary cleanup. Python f-strings remain a source decision. [Interpolation contract](../../string_interpolation.md) · [Lowering fixture](../../../compiler/tests/lowered_ir_interpolation.py) |
| Repetition, slicing and search | Audit as provider calls. Distinguish borrowed windows from owning results, negative offsets from failed bounds checks, hit at zero from a miss, and match/miss from present-null at a keyed provider boundary. [Byte helpers](../../string_slice.md#explicit-byte-helpers) · [Search and slice tests](../../../compiler/tests/php_string_search_slices.py) |

## 3. Casts, conversions and formatting

| Capability | Evidence and remaining coverage |
| --- | --- |
| Identity and written conversion contexts | Check exact string copy and destination lifetime for explicit casts, written declarations, assignment, arguments, defaults, returns, and compound write-back. Declaring a type, allowing a cast, and accepting an argument are distinct grants. [Owned string matrix](matrices/owned_string.md#family-coverage) |
| Scalar-to-text, `Stringable`, and output | Echo, casts and interpolation share preparation. Direct scalar output keeps its writer. Casts and insertions share owned-string construction. Grouped evidence covers canonical words, nonfinite floats, signed zero, boxed null and receiver-once null `to_string()`. Optional numeric widths publish formatters. C++ and JS casts and interpolation for those widths remain an admission decision. [Source contract](../../compiler_scalars_v0_2.md#canonical-scalar-text-in-v02) · [Stringable evidence](../../../compiler/tests/stringable_native.py) |
| Text-to-scalar parsing | PHP `(int)$text` and written int64 declarations use the generated `from_string` rule and the existing parser that accepts leading plus. C++ and LLVM cover literal folding, diagnostics, runtime failures, and destination preservation. Native checked bool, float and integer parsers have their own publication. Further source casts and flavor admission need a decision, including whether nonfinite output spellings should round-trip through a float parser. `uint64` remains compatibility transport. [PHP rules](../../compiler_scalars_v0_2.md#php-decimal-text-and-numeric-builtin-selectors) · [Native text rules](../../string_slice.md#explicit-text-conversions) |
| Boxed and carrier text | Track known string payloads, boxing/unboxing, explicit scalar formatting, presence, checked extraction, and failure. Boxed null and a missing keyed entry have distinct meanings. Full mixed/dynamic and carrier matrices belong to their families. [Boxed contract](../../boxed_slice.md) · [Interpolation carrier rules](../../string_interpolation.md) |

## 4. Calls

| Capability | Evidence and remaining coverage |
| --- | --- |
| Ordinary signatures and ownership | Grouped C++ and LLVM evidence covers by-value copy, exact writable references, owned returns and reference-return reads. Review readonly borrows, defaults and named arguments, overloads, and eligible local, field, global or temporary operands under the same call contract. [Grouped source](../../../compiler/tests/compiler_capabilities/owned_strings.phs) · [Call routing](../../../compiler/05_backend/lowering/calls.php) |
| Native providers and receiver methods | Metadata supplies flavor alias, arity, argument and receiver mode, return type, and provider. Trace the selected runtime binding into native includes, argument transport, exceptions and result cleanup. Count free calls, receiver methods and interface dispatch as different call paths when transport differs. [Source bindings](../../../compiler/docs/strings.md#metadata-declared-byte-functions) · [Native string calls](../../../compiler/tests/lowered_ir_string_calls.py) |
| Output | Verify raw length-aware bytes, direct scalar writes, operand order, earlier output surviving a later failure, and atomic interpolated operands. Review builder and carrier formatting against each consumer's contract. [Output contract](../../output_v0_2.md) · [Echo chain](../../../compiler/tests/echo_chain.php) |
| Callback, generic and suspended calls | Byte predicate search has snapshot and exception evidence. Generic constraints, captured text, task or generator result transport, and ownership across workers require callable or generic family review. [Text helper fixtures](../../../compiler/tests/text_helpers_native.py) · [Async contract](../../async_await.md) |

## 5. Storage, access and lifetime

| Place or lifetime | Evidence and remaining coverage |
| --- | --- |
| Locals, references and temporaries | Shared final store takes prepared copy or move intent. Check empty/default state where admitted, first write, self-assignment, reference aliases, temporaries that become live only after successful construction, and failure after partial evaluation. [Grouped source](../../../compiler/tests/compiler_capabilities/owned_strings.phs) · [Lifetime fixture](../../../compiler/tests/fixtures/lowered_ir/structured/string_lifetime.phs) |
| Namespace globals and static properties | Literal-initialized owned globals are verified on both backends. PHP, C++ and JS fixtures cover cross-file reads and the current global access rules. Static construction and shutdown reuse the same storage. Keep general expression initialization and mutable namespace slots with the storage contract. [Namespace contract](../../namespaces_v0_2.md#owned-string-globals) |
| Managed fields and records | Static strings and selected nullable field paths have evidence. Audit default and explicit initialization, replacement, receiver retention across RHS effects, by-value copies, and normal or partial-construction cleanup for records that own strings. [Field fixture](../../../compiler/tests/nullable_string_fields_native.py) · [Field lowering](../../../compiler/05_backend/lowering/owners.php) |
| Scoped byte views and native borrows | Audit owner liveness, dynamic length, invalidation by replacement or append, borrow escape, callback effects and partial failure. The scoped-view test appeared among the 26 baseline failures in the latest full run. Earlier isolated evidence is recorded in the matrix. [View preparation](../../../compiler/04_analyze/prepare/byte_view.php) · [Owned string evidence](matrices/owned_string.md#permanent-evidence) |
| Indexed slots and collection keys | Verify returned copy versus borrowed slot, exact byte equality for string keys, checked missing-key behavior, replacement/append order, and copy or destruction of nested string elements. Keep shape and traversal rules with their collection families. [Intersection ledger](cross_family_ledger.md#owned-string-ownership-and-text-operations) |

## 6. Control structures and effects

| Capability | Evidence and remaining coverage |
| --- | --- |
| Conditions, boolean short-circuiting and selection | PHP truth tests, logical short-circuiting and owned-string match results have evidence. Audit one observation per branch, false versus absent, case/arm evaluation order, string labels and selected result through return. Check flavor-specific truth admission before comparing parity. [Evaluation contract](../../expression_evaluation.md) · [String match and throw](../../../compiler/tests/fixtures/lowered_ir/string_match_throw/main.phs) |
| Loops and traversal | Audit indexed byte loops and scoped view reads against bounds and mutation rules. Text helpers that scan bytes/code points and collections that yield strings own their own traversal. Decide source-level string iteration separately if requested. [Index contract](../../index_operator.md) · [Text helper fixtures](../../../compiler/tests/text_helpers_native.py) |
| Early exits, exceptions and cleanup | Grouped evidence covers failure before write-back, normal cleanup, early return and unwind. Keep temporary scope, partial construction, return copies, and static shutdown observable in each backend's checks. [Lifetime fixture](../../../compiler/tests/fixtures/lowered_ir/structured/string_lifetime.phs) · [Global proof](matrices/owned_string.md#permanent-evidence) |
| Suspension and concurrency | Track which text owns bytes across yield, await and worker handoff, which borrows can survive, and cleanup when a suspended operation fails. Callable and runtime audits own admission and execution rules. [Async contract](../../async_await.md) |

## 7. Declarations and binding

| Capability | Evidence and remaining coverage |
| --- | --- |
| Symbols, scopes and publication | Audit constants, globals, locals, fields, type names, shadowing, visibility, duplicate and removed declarations. The grouped resident proof compares edited and recovered output with fresh C++ emission. Keep LLVM resident publication evidence distinct. [Global tests](../../../compiler/tests/globals.php) · [Resident proof](../../../compiler/tests/compiler_capabilities/owned_strings_incremental.php) |
| Modules, aliases, providers and interfaces | Verify default runtime, general_api gates, flavor-facing aliases, narrowed publication, native link dependencies, and Stringable dispatch after signature edits. No caller should need to read runtime metadata. [Publication](../../../runtime/metadata/publication.json) · [Stringable test](../../../compiler/tests/stringable_native.py) |
| Nominal, generic and runtime consumers | String-backed enums own backing bytes, duplicate values, lookup, and nominal comparison. Payload enums and records own construction and extraction. Collections, callbacks, serializers, and runtime string handles own their other capabilities. Reuse byte and ownership facts throughout. [String enum evidence](../../../compiler/tests/enum_strings.php) · [Cross-family ledger](cross_family_ledger.md#owned-string-ownership-and-text-operations) |

## Published provider inventory

The reviewed default publication selects 66 `string.functions` records. The
names below are publication keys. Their actual callable spellings, overloads,
flavor gates, argument/result modes and optional modules come from the metadata
and generated provider registry. Coverage is by behavior and signature family.
[Default publication](../../../runtime/metadata/publication.json) ·
[Runtime catalog](../../../runtime/metadata/runtime.json)

| Family | Published records |
| --- | --- |
| Length, byte conversion, slices and repetition | `strlen`, `ord`, `chr`, `string_byte_from_int`, `substr`, `substr_replace`, `substr_compare`, `strrev`, `str_repeat` |
| Tests, positions, spans and matches | `str_starts_with`, `str_ends_with`, `str_contains`, `strpos`, `strrpos`, `stripos`, `strripos`, `substr_count`, `strspn`, `strcspn`, `strstr`, `stristr`, `strrchr`, `strpbrk` |
| Provider comparison | `strcmp`, `strcasecmp`, `strncmp`, `strncasecmp`, `strnatcmp`, `strnatcasecmp` |
| Replacement and token transforms | `str_replace_first`, `str_replace`, `str_ireplace`, `strtr`, `str_increment`, `str_decrement` |
| Case and trimming | `strtolower`, `strtoupper`, `ucfirst`, `lcfirst`, `ucwords`, `trim`, `ltrim`, `rtrim`, `chop` |
| Layout and formatting | `str_pad`, `pad_start`, `pad_end`, `chunk_split`, `wordwrap`, `nl2br`, `number_format` |
| Encoding and escaping | `bin2hex`, `hex2bin`, `htmlspecialchars`, `urlencode`, `rawurlencode`, `urldecode`, `rawurldecode`, `quoted_printable_encode`, `quoted_printable_decode`, `addslashes`, `stripslashes`, `str_rot13` |
| Structured text and collection adapters | `str_getcsv`, `explode`, `implode` |

The 13 general `text_helpers` records comprise six byte helpers
(`string_byte_len`, `string_byte_at`, `string_byte_slice`,
`string_byte_slice_equals`, `string_byte_find`, `string_byte_find_if`), four UTF-8
helpers (`string_utf8_is_valid`, `string_utf8_codepoint_count`,
`string_utf8_codepoint_at`, `string_utf8_slice_codepoints`) and three digest or
hash helpers (`content_sha256`, `hash_string`, `stable_hash_string_u64`).
The [text helper fixtures](../../../compiler/tests/text_helpers_native.py) and
[stable hash fixture](../../../compiler/tests/stable_hash_native.py) cover
representative gates, offsets, malformed input, callback effects and byte results.

The two builders each publish ten operations. Audit creation, reserve, capacity,
byte length, append string/int/bool, snapshot and clear, plus count for
`string_parts_builder` and take for `text_builder`. Snapshot, take, copy and
reference mutation have native fixtures. Both builders now use the canonical
integer and boolean formatters. `append_bool` appends four bytes for `true`
and five bytes for `false`, with one part per append in the parts builder.
The [builder fixture](../../../compiler/tests/text_helpers_native.py) exercises
byte lengths, part counts, copies, snapshots and takes against the
[builder contract](../../string_slice.md#text-builders).

For every provider group, audit overload/admission, units, ownership and miss or
failure states before recording backend coverage. Key joins, regex, JSON,
diagnostics, CLI/environment, filesystem, HTTP/database and similar consumers
should prove the string boundary they use, such as byte length, encoding,
ownership transfer or retained borrow. Their grammars, IO and resource rules stay
with their respective modules. [Library name inventories](../helpers_and_libraries/README.md) ·
[JSON contract](../../json_module.md) · [Regex contract](../../regex_module.md)

## Stage checks and open work

| Compiler stage | What to verify for open rows |
| --- | --- |
| Metadata and generation | Follow the canonical string provider, literal allowlist, index capabilities, conversion contexts, output transports, transfer and lifetime recipes, and per-flavor runtime signatures. Verify publication and omission through the [generator tests](../../../tools/api_generator/tests/compiler.php). |
| Parsing | Preserve a literal's token and interpolation parts, operator intent, call/receiver syntax, and initializer boundary. Confirm shape and flavor decisions before opening any new syntax. |
| Symbols | Track stable global and constant entries, function signatures, field ownership, and formatter dependencies. Expression-only rows use their enclosing scopes. Exercise edit, deletion or bad input, and recovery. |
| Preparation | Resolve exact types, admission, conversion and result representation, plus writable place, payload, borrow or effect rules. Text selection starts in [shared preparation](../../../compiler/04_analyze/prepare/prepare.php#L3197); indexed borrows and scoped byte views use their own access facts. |
| Lowering | Trace one evaluation and correct live storage per operand. Review concrete string selection in [call transport](../../../compiler/05_backend/lowering/calls.php#L119), [field stores](../../../compiler/05_backend/lowering/owners.php#L222), and [conditions and comparison](../../../compiler/05_backend/lowering/selection.php#L160). Keep string layout and native bindings where the representation requires them. |
| Emission | Verify C++ and LLVM independently for ownership, checks and unwind behavior. Exercise exact bytes, inline and allocated values, and effectful or throwing operands. A generated declaration and a single-flavor executable each establish only their recorded coverage. |

Ordinary string call signatures now select string storage through the generated
scalar kind. Parameter and discarded-call lowering use that signature to keep
the existing copy, borrow and cleanup behavior. Continue tracking field and
collection writes with their owning places. Broader `from_string` admission
has its own source contract decision.

## Verification at this revision

The existing grouped fixture remains the main regression for owned strings.
This audit reran it with the globals, string equality, string index, interpolation,
echo chain, scalar text casts, sequence semantics and native string consumer
checks locally. The previous dev002 full run at `8954c574d` passed 933 of 959,
with the same 26 failures as its baseline. Provider and cross-family rows cite
their existing evidence and identify remaining review rather than claiming a
new full backend and flavor matrix. [Grouped fixture](../../../compiler/tests/compiler_capabilities/owned_strings.phs) ·
[Incremental fixture](../../../compiler/tests/compiler_capabilities/owned_strings_incremental.php)
