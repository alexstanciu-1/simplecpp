# PHP compiler

Doc Status: supporting

The compiler is authored in PHP and separates parsing, preparation, lowering and native publication. It requires 64-bit PHP 8.5+; this slice
needs no PHP 8.6 features or packages. A future Simple C++ implementation will be
ported manually or with assistance, without imposing converter constraints here.

Before editing, read the local [working rules](AGENTS.md) and
[coding style](docs/code_style.md). They consolidate the applicable donor rules
with the current PHP-first decisions; donor-specific infrastructure is not inherited.

The compiler runs sequentially using ordinary `php`; NTS and ZTS builds are both
supported, and no Parallel extension is required. See [execution guidance](docs/execution.md)
for tool selection, the current flow and retained MT experiment evidence.

See [common scopes](docs/scopes.md) for declaration ownership and shared publication.
See [flat vector initialization](docs/list_initialization.md) for ordered private inputs, presizing and fixed-session bindings.
- [Typed keyed initialization](docs/keyed_initialization.md): presized duplicate-rejecting runtime factories and ordered private input.
See [application vectors](docs/application_vectors.md) for local record/class elements through the common concrete recipe.
- [Application-defined hash values and shared concrete publication](docs/application_hashes.md).
See [direct scalar lowering](docs/direct_lowering.md) for conservative wrapper removal without preparation changes.
See [int64 arithmetic](docs/arithmetic.md) for binary operations and their runtime boundary.
See [logical expressions](docs/logical.md) for generated truthiness and native short-circuit lowering.
See [loop transfers](docs/transfers.md) for nearest-loop break/continue and transient completion flags.
See [bounded for loops](docs/for.md) for header ownership, scope and update sequencing.
See [int64 unary signs](docs/unary.md) for metadata-driven prefix arithmetic and one-visit preparation.

See [discarded-value int64 updates](docs/updates.md) for shared storage ownership and generated update handlers.
See [int64 compound assignments](docs/compounds.md) for shared operator admission and ordered write-back.
See [explicit scalar casts](docs/casts.md) for generated conversion reuse and AST-owned decisions.
See [explicit ancestor calls](docs/parent_methods.md) for parent dispatch and incremental dependencies.
See [abstract classes and methods](docs/abstract_methods.md) for bodyless contracts and incremental verification.
See [PHP native-build orchestration](docs/native_build.md) for the `build` command and in-process qualification cache.
See [checked shared-class access](docs/object_access.md) for native RTTI, concrete adapters and incremental verification.
See [single-base structs](docs/inheritance.md) for base storage, inherited fields and construction.
See [typed literal constants](docs/constants.md) for publication, imports and value-sensitive invalidation.
See [scalar comparisons](docs/comparisons.md) for generated admission, sequencing and focused tests.
See [canonical type definitions](docs/types.md) for core scalar/void identity and generated preparation/conversion/lowering.
See [stable symbols and preparation caches](docs/stable_symbols.md) for the current
in-process incremental preparation API and its lowering boundary.

See the [remaining non-object feature catalog](../specs/planning/non_object_feature_catalog.md)
for current gaps and the proposed mixed/dynamic direction.

See the [compact development catalog](../specs/planning/compiler_catalog.md) for the
feature checklist mined from my-try, current bounded support and proposed next slices.

## Resident LLVM quote workload

The [Stage 1 sample](../samples/llvm-hotel-quotes-50k/README.md) includes the source inventory, edit matrix and reproduction commands. To subscribe to module changes after an editor save, run `php compiler/main.php llvm watch APP FACTS IR_DIRECTORY` with stdin open. Each output line identifies the process, observed revision, latest successful IR revision, modules and prepared bodies. Send `rescan` to confirm all selected source bytes and `stop` to exit. Use `llvm resident` with the same arguments and send `build` for explicitly requested builds. The native driver consumes the reported module map.

## LLVM scalar entry and string operations

The single-file LLVM command accepts a prepared entry returning an integer literal directly or through one int64 local initialized with that literal, on a target with 32-bit signed native int. Use the Clang target that produced the native facts. This first module leaves target selection to the native driver.

```sh
cmake --preset default
cmake --build --preset default --target scpp_compiler_publication
php compiler/main.php llvm php compiler/examples/llvm/return.phs build/clang/native-layout/facts.json build/clang/llvm-entry/return.ll
clang build/clang/llvm-entry/return.ll -o build/clang/llvm-entry/program
build/clang/llvm-entry/program
```

The example exits with status 5. The [local-read fixture](examples/llvm/price.phs) also exits with 5. Its prepared name read refers to the declaration, whose initializer supplies the i64 operand for the proven exit conversion. The focused CTest is `compiler_llvm_entry`. The [LLVM plan](../specs/planning/incremental_llvm_lowering.md) covers the resident coordinator and runtime integration.

An entry can also echo a single string literal before returning an integer literal. The [literal echo fixture](examples/llvm/echo.phs) emits the three bytes `41 00 42` and exits with status zero. Link this slice with the runtime archive and its C++ standard library:

```sh
cmake --build --preset default --target scpp_runtime
php compiler/main.php llvm php compiler/examples/llvm/echo.phs build/clang/native-layout/facts.json build/clang/llvm-entry/echo.ll
clang++ -stdlib=libc++ build/clang/llvm-entry/echo.ll build/clang/libscpp_runtime.a -o build/clang/llvm-entry/echo
build/clang/llvm-entry/echo | od -An -tx1
```

The LLVM emitter lowers string locals, copies, assignments, appends, byte indexing, comparisons, interpolation, ordered echo and published string helper calls from the prepared entry. Literal echo passes a pointer and a byte count. A runtime frame owns local values and temporaries across native calls and releases them on return or exception. The build generates the C ABI wrappers from the same resolved native signatures used by C++ emission.

Use `php compiler/main.php llvm project <app-dir> <native-facts.json> <output.ll>` for a single-source module that selects the general API or numeric helpers in its manifest. Link with the same runtime archive as the literal echo example. Cross-file calls support parameterless free functions returning an integer literal or an owning string, and free functions taking required int parameters by value and returning an int.

The [string library sample](examples/llvm/string_library.phs) covers binary data, a writable result count, collection results, indexing and interpolation. The [helper coverage sample](examples/llvm/string_helpers.phs) exercises the published library. Run `ctest --preset default -R '^compiler_llvm_(entry|string_library)$'` to compare executable behavior and check resident edit work. See the [operation inventory](../specs/planning/llvm_string_operations.md).

### Cross-file calls

The [two-source example](examples/llvm/cross_file) defines `price(): int` in `price.phs` and returns `price()` from `main.phs`. Pass an output **directory** to publish one LLVM module per source and receive the active source-to-module map in the JSON report.

```sh
php compiler/main.php llvm project compiler/examples/llvm/cross_file build/clang/native-layout/facts.json build/clang/llvm-cross
ctest --preset default -R '^compiler_llvm_cross_file$' -V
```

The caller and provider use the prepared declaration's symbol key for linkage and exchange a source int as LLVM `i64`. The process entry checks conversion to native exit status. The resident test keeps one project alive and drives Ninja after each edit. Changing the provider from 5 to 17 prepares one body, renders and compiles only the provider, and relinks once. A whitespace-only edit revisits the provider but reuses both objects and the executable.

The [int parameter example](examples/llvm/cross_file_parameter) passes `17` as LLVM `i64` to `price(int $amount): int`. The provider returns its incoming operand. Run `ctest --preset default -R '^compiler_llvm_cross_file_parameter$' -V` to see the caller-only argument edit and the provider-only body edit in one resident session.

The `compiler_llvm_cross_file_signature` test adds a required second int while the resident caller still supplies one. Preparation diagnoses the call and preserves the published modules, objects, and executable. After the call is fixed, preparation reuses the provider body, both modules are rendered and compiled for the changed signature, and Ninja links once.

The [string return example](examples/llvm/cross_file_string) echoes a heap-backed local returned by a provider. The caller passes its runtime frame. The runtime executes the provider body in a separate frame, copies the selected string into the caller frame while the local is live, and destroys the provider frame. The returned pointer stays valid through echo. Run `ctest --preset default -R '^compiler_llvm_cross_file_string$' -V` for exact output bytes and resident rebuild counts.

The [by-value string parameter example](examples/llvm/cross_file_string_parameter) calls `append_suffix($original)` and echoes the original followed by the returned string. For this single-parameter ABI, the caller lends the argument to the runtime bridge for the duration of the call. The bridge copy-constructs a mutable parameter and copies the selected result into the caller frame before destroying the parameter. The `compiler_llvm_cross_file_string_parameter` test checks the exact bytes before and after a provider-only suffix edit.

The [mutable string reference example](examples/llvm/cross_file_string_reference) passes the original string slot to `append_suffix(string &$text): void`. The callee appends in place and the caller echoes the changed bytes. The runtime keeps the slot owned by the caller and gives the callee a separate frame for temporaries. Run `ctest --preset default -R '^compiler_llvm_cross_file_string_reference$' -V` for the binary output and rebuild counts.

The `compiler_llvm_cross_file_string_mode` test changes only `string $text` to `string &$text` on a string-returning provider. Preparation revisits the unchanged caller to check that its argument can bind to a writable reference. For this local argument, both modes pass the same slot address to the same external symbol. Both units render again, but the caller IR stays byte-identical. Only the provider object recompiles before linking.

## Persistent app-local frontend

```sh
XDEBUG_MODE=off php compiler/main.php frontend samples/my-try-simple
# Edit a source, then invoke the same command again.
XDEBUG_MODE=off php compiler/main.php frontend samples/my-try-simple status
XDEBUG_MODE=off php compiler/main.php frontend samples/my-try-simple stop
```

The first request starts a detached service for this app; later CLI processes reuse
its in-memory frontend session. It stops after one idle hour. This path performs
only tokenize, parse/local collect and symbol publication. See the
[service lifecycle and checks](docs/frontend_service.md).

## Local stage inspection panel

Run `python3 tools/compiler_panel/server.py` from the repository root and open
http://localhost:8765. The loopback-only panel reports compiler stages, generated
C++, native build output and execution for single or multiple source files. See
[panel setup and limits](../tools/compiler_panel/README.md).

See [metadata-generated native lowering](docs/generated_lowering.md) for the shared
API-generator direction and native int64 slice. Build `scpp_runtime` once before
running the compiler in a fresh checkout to publish its PHP backend traits.

## Current working slice

```sh
php compiler/main.php tokens php path/to/source
php compiler/main.php tokens cpp path/to/source
php compiler/main.php tokens js path/to/source
php compiler/main.php parse php path/to/source
python3 -B compiler/tools/check_style.py
php compiler/tests/tokenizer.php
php compiler/tests/parser.php
php compiler/tests/frontend.php
php compiler/tests/functions.php
python3 -B compiler/tests/cli.py
php compiler/tests/entry.php
php compiler/tests/scalars.php
php compiler/tests/floating.php
python3 -B compiler/tests/floating_native.py
php compiler/tests/strings.php
php compiler/tests/assignments.php
python3 -B compiler/tests/assignments_native.py
python3 -B compiler/tests/strings_native.py
python3 -B compiler/tests/scalars_native.py
python3 -B compiler/tests/entry_native.py
python3 -B compiler/tests/functions_native.py
```

The CLI requires an explicit flavor and publishes inspection JSON only after the requested stage succeeds.
Token rows contain kind, byte offset, length and lossless hexadecimal spelling.
Errors go to stderr with a nonzero exit status. Input uses Simple C++ flavor syntax;
PHP opening tags, C++ preprocessing and JS template literals are not supported.

## Ownership and layout

- `boot.php`: explicit dependency loading, with no scanning or CLI side effects.
- `main.php`, `host/cli.php`: executable entry and presentation.
- `compiler/flavor.php`: per-source syntax identity and bounded keyword vocabulary.
- `compiler/frontend.php`: stage coordination, reusable across mixed-flavor sources.
- `compiler/diagnostics.php`: errors tied to the retained source and byte position.
- `01_prepare_inputs/`: file loading and immutable source snapshots, LF line indexing.
- `02_tokenize/`: scanner workers and immutable token publications. Trivia stays in
  source bytes; token spelling is sliced on demand. Adjacent angle queries preserve
  generic delimiters and recognize shifts without mutating tokens.
- `03_parse/structures/`: shared AST nodes with token positions and parent ownership.
  `abstract.php` holds AST bases, the declaration trait and syntax enums;
  `source.php` holds the file root and its token/source access;
  `common.php` holds the remaining common concrete expression/statement nodes.
- `03_parse/flavors/`: small declaration/assignment grammars for cpp/php/js.
- `03_parse/cursor.php`, `parser.php`: shared token access, values and syntax publication.
- `03_parse/collect/`: parser-invoked, source-local declaration identities and unresolved read occurrences.
- `04_analyze/prepare/`: source-order integer binding/type facts and checked entry-return decisions.
- `05_backend/cpp/`: rendering completed facts and publishing complete C++ files.
- `06_native/target.php`: explicit target integer limits from native layout facts.
- `tests/`: scanner, parser, semantic, publication, native execution and scaling proofs.

The first [end-to-end entry slice](docs/entry_slice.md) compiles explicitly typed
integer declarations and a top-level return across all three flavors. The example
`$ret int = 8; return $ret;` exits with status 8. The guide shows stage inspection,
C++ publication/build commands and the agreed verification checklist.

The [multifile slice](docs/multifile_slice.md) adds an explicit source inventory,
one selected entry and an exact native link manifest. Secondary files currently
may contain comments/whitespace and typed function definitions. Source execution is sequential; basic
incremental reuse and declaration dependency scheduling remain future work.

The [typed-function slice](docs/functions_slice.md) adds global discovery, settled
signatures, body-owned preparation and cross-file calls.

Future slices will add richer scopes, richer types/conversions/operators and other working
functionality as needed. There is no empty scaffolding for future stages.

The parser supports typed value parameters, returns and call expressions, initialized local declarations,
simple-name assignments and value/bare returns,
named type annotations, and integer/name values. `parse` outputs inspectable JSON
with normalized names, original spans, declaration annotations and assignment intent.
Integer spellings remain strings; parsing does not convert them to PHP integers.
Arithmetic, grouping, blocks, generic types and other expressions are later slices.

There is one PHP syntax flavor. Composed profiles selected in PRJ configurations
will control compiler policy; common analysis will enforce them across all flavors.
The bounded semantic/backend slice does not introduce profile loading/enforcement
or incremental reuse. Initializer-based inferred locals are supported; see [inference](docs/inference.md).
Plain existing-local writes are supported; see [assignment preparation](docs/assignments.md). Successful parsing alone is not semantic validity. See [the flavor contract](../specs/compiler_frontends.md).

## Migration boundary

The donor supplies stage ownership, source retention, trivia/span handling and
adjacent-angle queries. The retired Rust implementation supplied the bounded flavor
behavior: identifiers, keywords, comments, numbers and punctuation. The PHP code uses
ordinary arrays, readonly records and an integer-backed token-kind enum with explicit IDs and separate readable CLI labels; numeric Rust tags,
packed storage and allocation machinery are not PHP implementation requirements.
The byte source/token size bounds remain checked without claiming a packed layout.

Rust sources, tests and Cargo configuration have been removed.
The remaining parser ideas and proof cases are in
[parser migration notes](docs/parser_migration_notes.md). The donor remains unchanged.

Token kinds use explicit integer IDs in 1..127 (zero reserved). All keywords share
`token_kind::keyword`; consumers read their spelling through `token_list::text_at()`.
Recognition remains flavor-specific. CLI keyword rows use kind `keyword`, with the
exact spelling in `text_hex`. Adding a keyword does not consume another kind ID.

## PHP authoring style

The [coding style](docs/code_style.md) owns naming, explicit property declarations,
types, formatting, purpose comments and the conventions for a later handwritten
C++ port. In particular, declare properties in the class body and assign them
explicitly in constructors; do not use constructor property promotion.

Maintain the [native size and collection intent](docs/code_style.md#native-size-and-collection-intent)
comments on properties and signatures when changing their contracts. They guide
the future native port without changing PHP storage or introducing conversion tooling.

## Bounded echo output

See [output support and checks](docs/output_slice.md) and the
[echo follow-up debt](../specs/planning/echo_debt.md).

## AST ownership

`ast_file_node` is the sole frontend file result and retains the source tokens. Its keyed
`declarations` collection owns function nodes (`func:name`), with an implicit,
file-private `func:main` first when top-level statements exist. Bodies own their
statements, local collection and attached preparation. Global symbols reference
public AST nodes directly; there is no collected-function identity wrapper.
Parsing and local collection complete together; no separate file wrapper is retained.
The lasting [AST and preparation decisions](docs/ast_model.md) govern further simplification.

The parser keeps the first declaration under each key and links duplicates through
`duplicate_element()`, retaining every body. The completed root carries a simple
diagnostic list. Preparation reports all duplicates together before resolving names. `main` is reserved for the
implicit entry; explicit `main` declarations are not implemented. Constants and
class-like declarations are not introduced by this structural slice. CLI syntax
inspection keeps its existing statements/functions presentation as a derived view.

Check ownership with `php -n compiler/tests/ast_file.php`.

## AST locations

Every syntax node derives from abstract `ast_node`, with inclusive `start` and
exclusive `end` token indexes and a parent link assigned once. Only the file root
has a null parent. Expressions, statements, bodies and declarations use this model. Names and
written type names are plain fields on their owners. There is no retained span/range object or per-node source pointer.

`root()` follows syntax ownership to the file's tokens/source. `byte_start()`,
`byte_end()` and `source_text()` recover original bytes from token offsets/lengths;
interior comments and whitespace are preserved. Empty ranges anchor at the next
token or source EOF. Synthetic entry name/type fields have no authored token.
Ordinary analysis reads fields directly; workers can retain source context locally.

Function headers are discoverable before their bodies complete: their parent,
start and header-end token boundary are settled, while full `end` is initialized
once at body completion. All nodes are fully attached before parsed-file publication.
Semantic links and symbol indexes do not change syntax parents. PHP uses ordinary
object references; native parent links are intended to be non-owning. Incremental
retokenization/reuse remains deferred.

The cursor returns consumed token indexes directly; no `token_range` class is
needed. CLI inspection still reports derived byte spans for compatibility.
Run `php -n compiler/tests/ast_locations.php` for the location/ownership proof.

## Declaration facts

All AST subclasses use the `ast_` prefix. The `ast_declaration` trait shares only
name identity between function and local declarations; it owns no preparation logic.
`syntax_name` and `named_type_syntax` wrappers are gone. Existing simple grammar
positions recover precise name/type diagnostic locations without stored token fields.

- `ast_local_declaration`: optional written `$type_name`, protected resolved
  `$type_def`, checked `type_def()`, body-local ID and known initializer constant.
- `ast_function_declaration`: optional written `$return_type_name`, protected
  resolved `$return_type_def`, checked `return_type_def()` and its body.
- `ast_call_expression`: private stable `$function_symbol` and checked
  `function_def()`, following the current declaration. No prepared-call/signature
  wrapper is needed. Bodies consume settled return facts without visiting callees.

The current builtin type definitions are shared canonical objects under the common
`type_definition` contract, not per-use wrappers; see [types](docs/types.md).
`int` and `int64` resolve to the same identity.
This representation covers the existing builtin subset; user-defined types remain
future work. Omitted local types infer from the initializer, except null. Written type names
remain absent in the AST; only prepared type facts are settled.

Collection indexes and prepared local references point directly to local AST
declarations; global reads retain stable symbol entries. Specialized facts remain for results such as decoded strings,
constant values, exit conversions and completed body output. Sequential reanalysis
resets owned facts; older handles must not be treated as immutable declaration
snapshots across reset. Incremental/concurrent reader lifetimes remain deferred.

Check phase boundaries with `php -n compiler/tests/declaration_facts.php`.

## Next: modules and incremental compilation

See the [common module plan](../specs/planning/common_modules_and_incremental.md)
for the shared application/runtime model, initial full-rebuild rule and agreed
minimal records. The initial ownership/loading foundation is implemented; incremental reuse and
runtime metadata ingestion remain deferred.


## Python syntax flavor

Use py with the file CLI or .py sources in a module. Python is a typed
Simple C++ surface compiled to native C++ through the same frontend,
preparation and backend as cpp, php and js. See the
[frontend contract](../specs/compiler_frontends.md#python-syntax-flavor-in-v02)
and the [v0.2 acceptance record](../specs/planning/python_flavor.md#v02-closeout).

The [standalone example](examples/python/main.py) builds a vector and a hash,
reads through the hash keys and accumulates a result in a typed class. On Linux
with Clang, libc++, CMake and Ninja, run from the repository root:

    cmake -S . -B build/clang -G Ninja \
      -DCMAKE_BUILD_TYPE=Release -DCMAKE_CXX_COMPILER=clang++ \
      -DCMAKE_CXX_FLAGS=-stdlib=libc++
    cmake --build build/clang --target scpp_runtime

    work=$(mktemp -d)
    printf '{"cxx":"clang++","flags":["-std=c++23","-O2","-stdlib=libc++","-I","%s/runtime/generated/public"],"jobs":4}\n' "$PWD" > "$work/toolchain.json"
    XDEBUG_MODE=off php compiler/main.php build \
      compiler/examples/python build/clang/native-layout/facts.json \
      "$work/generated" "$work/native" "$work/toolchain.json"
    "$work/native/program"

The example exits with status 0 and produces no output.

## Module manifests

Use `project <module-dir|module.json> <facts.json> <output-dir>` for the common
manifest loader, discovery, runtime defaults and additive submodule activation.
See [the module format and native boundary](docs/modules.md). Dependency artifact paths are listed as `link_inputs`; dependency sources are not
loaded or scanned. Version/artifact checks and declaration import remain deferred.

The manifest command supports whole-project change detection: any changed input
rebuilds all compiler units; an unchanged invocation reuses a verified bundle.
Its JSON report includes `rebuilt`. The existing explicit-file and panel paths
remain full runs; native compilation/linking is still performed by the caller.

`Project_Compiler` is the reusable orchestration owner; CLI adapters only parse and
present. Unchanged application source inventories are not rewritten. See the module
guide for the application-only incremental boundary and manually built dependencies.

## Incremental frontend

`Project_Compiler::frontend($path, $previous)` performs tokenize/parse/collection
and symbol indexing only, reusing unchanged AST/token objects in memory. See
[incremental frontend generations](docs/incremental_frontend.md). Executable
compilation through the CLI/panel still runs full preparation/emission. The retained
in-process [executable coordinator](docs/incremental_executable.md) now reuses prepared
facts and emits only affected source units.

Dependency registration/dispatch uses the session-owned `Dependency_Watches` and
`dependency_watcher` interface. See [stable symbols and watches](docs/stable_symbols.md).
Run `php -n compiler/tests/dependency_watches.php` from the repository root
for the generic batch/retirement contract.

## Namespaces

The [first namespace slice](docs/namespaces.md) supports one optional namespace
body per file, exact qualified function calls, and file-local `use`/`use function`
imports for cpp/php/js. Symbol renaming and homogeneous groups are supported;
namespace aliases and type/constant imports are not. Run
`php -n compiler/tests/namespaces.php` and
`python3 -B compiler/tests/namespaces_native.py` from the repository root.
The native proof retains Clang frontend/LLVM/linker traces and checks output/exit status.
For imports, run `php -n compiler/tests/imports.php` and
`python3 -B compiler/tests/namespaces_native.py --imports`.

Explicit [integer globals](docs/globals.md) now support literal initialization and
namespace-qualified reads across files and functions. Ordinary top-level locals
remain private to implicit main. Writes and configurable shadowing are deferred.
Run `php -n compiler/tests/globals.php` and
`python3 -B compiler/tests/namespaces_native.py --globals` for the proof.

See [incremental preparation work](docs/preparation_work.md) for the deduplicated
body queue, changed-source attachment, retry and retirement boundaries.

Incremental symbol updates consume [changed source units](docs/incremental_publication.md) only.

The [retained executable path](docs/incremental_executable.md) connects incremental preparation
to source-unit emission and Ninja object reuse; CLI/service integration remains separate.

[Generated unit headers](docs/unit_headers.md) expose only externally watched native declarations;
local-only declarations stay in their `.cpp`, and Ninja tracks header consumers through depfiles.

The [class interface slice](docs/interfaces.md) adds shared capability views, mandatory
override checks and inherited implementation bridges with incremental verification.

Integer, enum and byte-string subjects share [constant-label dispatch](docs/match.md)
for lazy match expressions and switch statements with case-local fallthrough. Literal `match(true)` uses ordered boolean conditions
and early returns. Neither form retains a label index or branch-fact tree.
