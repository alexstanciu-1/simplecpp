# Declaration-first compiler port

Doc Status: planning

The upstream baseline is `v0.2/develop-php@9ebfaa42c`. The handwritten snapshot includes the local PHP fixes on `dev/scpp@8490f87df4c982492c9b5d05d9998f4fcfb8a6dc`. Commit `b0106f26a` preserves the first attempt. Commit `f04ced7dd` copies 144 files with identical Git blobs and modes. Original bodies remain available in that commit. Tools, tests, examples, documentation and generated bindings are outside the copy.

See the [per-commit sync rule and upstream review ledger](upstream_sync.md) for changes after the baseline.

## File workflow

1. Keep relative paths, declaration order, names, inheritance, interfaces, traits, constants, visibility, signatures and annotations. Read the original bodies and callers before removing them. Check collection keys, order, ownership, aliases, lifetime and publication.
2. Replace executable bodies with typed empty results or empty void bodies. Throw for required objects, generators and constructors that cannot establish invariants. Keep abstract declarations bodyless. Keep the new compiler out of production while stubs remain.
3. Rename each stubbed file with git mv to .phs. This marks readiness for type translation. The intermediate file may still contain PHP syntax. Compare its declarations against the snapshot before translation.
4. Apply clear type mappings. Review ambiguous unions, sparse keys, record shapes, readonly initialization, defaults and ownership. Preserve scalar widths from annotations. Avoid mixed and dynamic in performance-sensitive paths. Track mechanical translations including promotion, override markers and reserved names.
5. Extend the existing API generator to emit PHP and Simple C++ from the same metadata. Fix generated declarations in the renderer or templates. Verify regeneration and compare declaration inventories.
6. Compile dependency groups with the PHP bootstrap and Clang. Restore bodies incrementally, verify behavior and edit/recovery against PHP on WSL, and compare CPU and peak RSS on dev002. Track upstream declaration and body edits without overwriting migrated work.

## Inline inventory

Use one searchable line per mapping, issue or stub beside the declaration. The first space separates the machine-readable key from the explanation. File path and line number come from the search. Use class and property or method, or function for free functions. Append parameter and its name or return for signature positions.

```text
###:migration_map:class:ast_file_node:property:imports:from:array:to:vector<ast_import> Owns occurrences in source order.
###:migration_issue:ownership:class:ast_file_node:property:function_imports:type:array Index must remain non-owning.
###:migration_stub:class:ast_file_node:method:complete
```

```sh
rg -n '^\s*###:migration_(map|issue|stub):' compiler-scpp -g '*.php' -g '*.phs'
```

A mapping records the intended type until the type pass applies it. A position may also have an independent issue such as a default. Replace resolved type issues with mappings. Remove stub tags after behavioral verification. At final cleanup remove only these migration prefixes. Per-declaration decisions live in the source.

## Initial array inventory

| Directly array-typed positions | Handwritten | Generated |
|---|---:|---:|
| Properties | 183 | 12 |
| Parameters | 515 | 9 |
| Returns | 140 | 95 |
| Total | 838 | 116 |

Includes nullable arrays and counts promoted properties and parameters separately. Excludes locals, constants, nested annotations and arrays within unions. Dense ordered lists suggest vector<T>. Sparse or keyed collections suggest hash<Value,Key>. Check element ownership independently. The first trial is [ast_file_node](../../03_parse/structures/source.phs).

## Fields initialized after construction

Use constructor-only `readonly` where construction supplies the final value. For later writes, use `public private(set)` on publicly readable fields and keep private fields private. The declaring class controls assignment at compile time. No runtime write-once flag or publication guard is required for this mapping.

This covers the six inventories published by `ast_file_node::complete()`, the node's parent and end, and the local declaration ID. When porting bodies, keep parent attachment and its cycle checks on `ast_node`. Route deferred end writes from derived function nodes through an `ast_node` method. Keep the parent link non-owning and preserve zero as a valid local ID.

Import indexes store vector positions. Consider detached indexes for declaration lookup when checking cross-file relinking and generation lifetime.

## First declaration parity pass

The PHP reference for this pass is the handwritten compiler at `23c8e751d` on
`codex/php-native-compatibility`. The target started at `dev/scpp@c1dbcfecf`.
This updates the comparison reference while preserving the original copy baseline.
Exclude tests, examples, tools, generated bindings and the LLVM backend.

The [file inventory](probes/declarations/parity.tsv) compares each relative file
pair. It records missing and extra declarations, changed declaration shapes and
relative order, including properties, constants, enum cases, method parameters,
defaults and return types. Imports are included. A separate column compares the
sequence of inline native-type hints. Bodies and prose documentation are outside
the comparison. A `match` is a declaration-shape result, not a native build.
Intentional native type spellings, such as a PHP array translated to a hash,
appear as differences. Regenerate with PHP 8.5 and ext-ast:

```sh
php compiler-scpp/specs/planning/probes/declarations/inventory.php /path/to/23c8e751d/compiler compiler-scpp
```

Of 148 reference files, 72 match in declaration shape (14 of these differ in
inline hints), 72 have declaration or import differences, and four record files
have no counterpart yet: project records, provider records, C++ bundle records
and host build records.

The first compiled group comprises the conversion enums and constants, C++ byte
literal helpers, regex span helper and fragment byte reader. Their complete files
compile together with a separate caller. There are no stand-ins for missing
dependencies. The caller checks the two enum values, an unchanged reference
argument and header map, and empty string and integer results. Run
`python3 -B compiler-scpp/specs/planning/probes/declarations/compile.py` after
building the default bootstrap/runtime. This is a declaration test, not a test of
the original helper algorithms.

Small bootstrap probes confirmed four recurring constraints. Promoted parameters
require explicit fields; array and fresh-object parameter defaults are rejected
as nonliteral defaults; a scalar union and an interface property hook need typed
alternatives; and a required class return rejects null. Preserve omission and
ownership when settling the remaining signatures. The earlier executable scope
publication files and their probes remain outside this compiled batch.

With typed vector and hash field literals admitted by the bootstrap, the same
144-file probe parses 85 files (previously 75). None of the 21 former collection
initializer diagnostics remains a file's first parse error. The combined build
still stops on `readonly class provider_syntax` before emitting C++. PHP
`array` declarations still require their native destination types.

With PHP-flavor readonly classes, 88 of the 144 files parse. The combined build
passes the provider declaration and stops at the manifest loader's `string|false`
field. Constructor promotion is the first parse diagnostic in 22 files.

The field-backed constructor pass translates 121 promoted parameters in 28 files
to separately declared fields and `set:$name` inputs. The typed-stub probe now
parses 101 of 144 files. The combined build first stops at
`Module_Loader::$output_directory` in `01_prepare_inputs/manifest.phs`
on its `string|false` declaration.

### False-sentinel declarations

The handwritten compiler and its native skeleton have two distinct declarations
with an explicit or documented `T|false` contract. Test doubles and inferred
locals from PHP built-ins are outside this declaration count. Search for
`migration_(map|issue):false_sentinel:` in the skeleton to find both sites.

| Declaration | Native representation | Body-port obligation |
| --- | --- | --- |
| `Module_Loader::$output_directory` | `?string`, initially null | Normalize both the configured directory and the candidate directory's failed `realpath` to absence. PHP's strict comparison also matches when both are false. |
| `Frontend_Service::connect()` | Open. The payload must own a Unix client stream. A false-result carrier fits the retry protocol if that payload is published. | On failure, return “not running” or start and retry as appropriate. On success, preserve stream ownership through the request and close. |

The nullable string field passes the bootstrap project compile; an instance
field declared `result_or_false<string>` is rejected as unsupported. After the
manifest mapping, 102 of 144 stub files parse. The combined build reaches
`01_prepare_inputs/pipe_provider.phs`.

Eleven scalar member constants now have explicit types. The three with
unsigned width hints use `uint32`. The folded `Cpp_Identifier::KEYWORDS`
is one 670-byte literal. A native probe using the 12 declarations matched the
PHP constant values byte for byte, including the leading and trailing spaces
in the keyword list. The whole-tree probe parses 105 of 144 files. Its first
combined diagnostic is at `private(set)` on `Pipe_Provider::$files`.

All 14 authored `public private(set)` fields now parse with public read and
declaring-record write access. The whole-tree probe parses 106 of 144 files
and first stops at `Tokenizer::PUNCTUATION`. The field policy above also covers the inventories published by `ast_file_node::complete()`.

The enum tables `Tokenizer::PUNCTUATION` and `dependency_use::enum_helper_uses`
now have fixed extents of 59 and 4. Native iteration matched the PHP case
names in order. With dynamic indexing, Clang emitted read-only table symbols
of 59 and 8 bytes respectively, with no startup initializer in either object.
The 144-file probe parses 107 files and reaches `03_parse/constants.phs`.

With PHP keyword-named enum cases, 111 of 144 files parse. The combined compile
now stops at the method name in `Syntax_Cursor::take` in `03_parse/cursor.phs`.

With PHP method declarations and calls admitting `take`, `03_parse/cursor.phs`
parses and the probe reaches 112 of 144. The combined compile next stops at the
three-alternative receiver parameter of `Parser::index_store`.

The five indexed-store receiver declarations now use `ast_index_store_receiver`.
The probe still parses 112 of 144 files, advancing within `03_parse/parser.phs`
to the `provider_syntax|true` parameter of `Parser::provider_expression`.

The parser-local provider probe from `055dec8df` removes the boolean sentinel.
Both the token list and parser files now parse. The probe reaches 113 of 144
files and stops at the scalar union return of `ast_local_binding::constant()`.

All 15 declarations with scalar constant unions now use the by-value
`constant_fact` in the rewrite, including conversion and inspection signatures.
The five states distinguish unknown, known null, boolean, integer and floating.
Strings stay outside this fact. Clang on WSL measured the generated record at
24 bytes, alignment 8, trivially copyable, before embedding it in the expression
and local declaration stubs. Each stores the tag once. Their complete native
node sizes await compilation of the remaining declarations. A default typed
local returns unknown by value; `new constant_fact()` produces a shared owner.
The 144-file probe parses 115 files and next stops at the nullable loop-or-switch
`break_target` field in `03_parse/structures/blocks.phs`.

The four loop-or-switch destination unions now use `ast_transfer_destination`.
Native stored back-references use weak interface handles. The accessor reads the
existing start token. In the nesting-edit regression, a switch inside a loop gains
an intervening do-loop, changing the destinations of `break 2` and `continue`.
All three revisions ran cleanup once per exit and matched fresh builds.
The 144-file probe parses 118 files and stops at the union of an intersection
and a boxed type in `settle_collection` in `03_parse/structures/collections.phs`.

Keyed literal settlement takes a canonical type and checks its keyed initializer
capability before recording it. The ordered-list setter retains its own contract.
The 144-file probe still parses 118 files, advancing within collections to the
nullable name-or-field return of `ast_index_expression::boxed_path_root`.

All 20 name-or-field declarations in each compiler now use `ast_storage_root`.
Names and fields inherit this role; an index remains a sibling under
`ast_index_store_receiver`. The identity and reset proof and the native cross-file
field edit/removal/recovery test pass. The 144-file probe parses 119 files and
next stops at the nullable binding union on `ast_name_expression` in
`03_parse/structures/common.phs`.

Prepared name reads store one native weak handle. A direct target reuses the
locked owner. A stable symbol entry resolves its current declaration, and a
narrowing guard follows its operand to the original local. The publication scope
owns the two shared source-path descriptors. The PHP preparation test and the
native publication probe cover replacement, removal, recovery and guard identity.
The native probe also checks owner expiry separately from explicit reset.

The 144-file declaration run parses 121 files individually. The combined build
next stops at the static enum method `binary_operator::compound` in
`03_parse/structures/expressions.phs`.

All six PHP static enum method declarations parse, including the private helper in
`constant_dispatch`. Its native cases have explicit integer tags 0 through 2.
The 144-file declaration check now parses 122 files and first stops at
`ast_cast_expression::$text_formatter` in `03_parse/structures/expressions.phs`.
For the later executable-body port, the original `binary_operator::compound`
match mixes enum and null arms. Current match preparation rejects that result
shape; separate case and null returns already work with its `?self` signature.

Formatter preparation and lowering, the cast/interpolation/echo facts, and both
call accessors use `callable_signature`. The core interface owns its nominal
method through the compilation scope. Generated runtime types cache their native
formatter bindings. Native occurrences can therefore use weak links, including
the sparse echo map. Concrete interpolation nodes override reset and delegate to
the trait's storage helper because a native trait cannot supply the override.
PHP and native probes cover reset, replacement and ownership. The Stringable
execution test checks interpolation order across an authored mutation.

The declaration run parses 124 of 144 files. The combined build first stops at
`ast_callable_reference::$target` in `03_parse/structures/functions.phs`, whose
alternatives are a stable symbol entry, a selected static implementation, or null.

Named callable references now resolve through `named_callable_target`. A symbol
entry resolves its current function declaration; a called-method instance resolves
the implementation for its selected called type. The native reference holds one
weak link and locks it once for lookup. The publication probe covers replacement,
removal and recovery with the old file alive, explicit reset, and expiry while
the implementation itself still has an owner. The PHP preparation test checks
that two inherited static callback references select distinct executable bodies.

The declaration run still parses 124 of 144 files. The combined build advances
within `03_parse/structures/functions.phs` to the getter-only interface field
`statement_return_target::$parameters` ("Interface fields are forbidden").

The five getter-only fields on `statement_return_target` now have method contracts
in both compilers. Named functions and lambdas expose their ordered parameter
declarations through `parameter_count()` and `parameter_at(slot)`. The native
probe checks object identity and the generated in-place vector size and indexed
read. Writable foreach preparation visits parameters and lexical captures separately.
The 144-file run parses 124 files and reaches `ast_call_expression::$function_symbol`,
whose prepared binding still declares a heterogeneous union.

Prepared calls borrow their published identity or syntax operand through
`prepared_call_target`. A separate owning field retains the selected runtime
descriptor through lowering and releases it on reset. The native publication
probe checks replacement with the old file alive and distinguishes the authored
signature from a called-type implementation. The PHP lowering test uses a fresh
typed `var_dump` descriptor and observes its lifetime through a weak reference.
The focused declaration retry reaches the getter on `ast_unpacked_call::$unpacked`.

## File-body calls and the combined declaration checkpoint

On 2026-12-08 the declaration probe parsed all 144 files. The combined build
reached trait composition. In `types/async.phs`, `nominal_async_task` imports
`concrete_async_task` and supplies its own `async_task_identity` method. The
compiler reports both methods as competing definitions. Two PHP API-generator
dependencies in the C++ backend also await native-facing adapters.

The file-call native regression exercises argument order, failed arguments,
failed bodies, retry, recursive entry, skipped arguments, and repeated entry in
one process. The incremental revisions compare diagnostics and output with fresh
builds, including changes to signatures, file membership and entry eligibility.

A dev002 fixture with 128 ordinary calls compared the candidate immediately
before B2 with the candidate including cross-module admission. Five paired
process runs each measured eleven warm iterations. Median frontend plus
preparation CPU rose from 6.732 to 6.930 ms. Emission CPU rose from 1.613 to
1.617 ms. Median process peak RSS was 57,856 KiB for both. In a separate
four-object Ninja fixture, editing a required body rebuilt one object (29 ms)
and relinked (45 ms). No-op, rejected signature edit, and exact signature
restoration rebuilt zero objects and skipped linking. These native times are
single observations.

The [libphp argument probe](probes/generator_bridge/check.py) links a native
caller to PHP 8.5 Embed and loads the two PHP generator dependencies. Its typed
adapter copies the prepared type identity, C++ spelling for the recipe namespace,
headers, known capability answers and optional key operations into a PHP object.
The probe mutates the caller's spelling buffer before invoking the generator.
On WSL, the real async task recipe still emitted the same 3,141 bytes as the
independent PHP CLI implementation. The compiler-scpp lowering bodies are stubs;
the probe exercises the external boundary directly.

The port now factors the two task traits into shared storage and separate
identity methods. PHP keeps its original trait override. The [native trait
probe](probes/declarations/async_task_traits.py) checks concrete and nominal
identity selection and recovery after editing one policy. Six library files
that execute top-level file calls now explicitly declare `include as (): void;`.
All 144 files parse, and combined preparation passes trait composition and
entry admission. Its next diagnostic is the singleton field
`type_void::$instance`. Replacing `?self` with `?type_void` in isolation
also fails. Static literal preparation resolves the type without the published
symbol scope. This needs review alongside static-property storage admission.

The final B2 parser shares a single directive lookup for statement and
expression starts. In a subsequent five-pair dev002 control, the median
frontend plus preparation CPU was 8.291 ms before B2 and 8.371 ms with B2;
emission was 2.061 and 2.069 ms. The candidate peak RSS median was 57,856 KiB
(the baseline median was also 57,856 KiB). Absolute times varied between runs.
The final required-body edit rebuilt one of four objects (34 ms) and relinked
(75 ms). No-op and signature restoration reused all four.

### Compatibility annotations reviewed at `4f416395b`

The [site ledger](probes/declarations/issue_batches.tsv) keeps one row per original
non-E4 annotation, including repeated occurrences in a file. Of 111 sites, 83
have a verified native declaration, seven accept raw values at a validation
boundary, and six have executable native regression coverage.
Declaration verification covers defaults and storage or signature shape.
Native parity for a stubbed producer, validator or consumer remains open.

Fifteen sites retain their inline issue tags. Ten describe work for the body
port, four depend on generated type descriptors or the generated literal
reader, and one needs the Unix listener binding. In-process providers now carry their typed parse facts in a syntax subclass.
The data-constructor signature now retains its name and ordered field handles;
record member-index publication remains part of the body port. The ledger records the producer, dependency or
acceptance case at each site. E4 and manifest decoder work remain separately
tracked.

### Completion of the 15-site annotation batch

All 15 sites now have native checks in the [site ledger](probes/declarations/issue_batches.tsv).
The four E4 emitter backlinks stay deferred until LLVM integration. The remaining
body stubs still require executable parity checks as they are ported.

The generator now consumes the same qualified metadata, publication and target
facts as the PHP generator. The regex signature retains its application hash
descriptor. Extents and reflection share the generated integer reader. The
identity probes exercise held destination plans and transient call-graph
endpoints. A focused WSL control ran 10,000 native validation entries per sample.
The five-run median was 0.173 microseconds per entry with no root and 0.888 with
one isolated root, including amortized process startup. This measurement covers
the validation guard and traversal rather than a whole compiler preparation.

The final mirror parsed and prepared 159 files and emitted 160 C++ translation
units. The native listener test used a real Unix socket, including timeout,
repeated accept, buffered line reads and release with a client still alive.
The PHP service regression covered start, edit, reuse, retry, restart and stale
socket handling. The PHS service loop remains a stub.
