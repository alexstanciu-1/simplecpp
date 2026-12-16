# Explicit scalar globals

Doc Status: supporting

The [namespace specification](../../specs/namespaces_v0_2.md) owns semantics.
PHP `global $value = 10;`, C++ `global auto value = 10;` and JS
`global let value = 10;` create the same namespace-qualified int64 storage.
Explicit `int`/`int64`, `bool`, `null`, `byte`, `float`/`float64`, and `string` destinations
admit scalar literal initialization. Selecting the numeric module also supports
`int8`, `int16`, `int32`, `uint16` and `uint32` destinations with integer
literal initializers. Omitted types infer the literal type. Written types
authorize metadata-driven checked conversion for supported initializers.
An ordinary string literal initializes owned `string` storage with its decoded bytes.
See [the scalar contract](../../specs/compiler_scalars_v0_2.md). Statement writes require namespace or root qualification. A global cannot supply a writable reference argument.

## Ownership and preparation

- `ast_global_declaration` owns its name/namespace, optional written type and scalar
  initializer child. The prepared type and initialization conversion are on the declaration; the checked literal
  value is on its initializer. There is no duplicate prepared-global record.
- `ast_file_declaration` supplies symbol identity and the source location of the declared name
  for functions, globals, constants and nominal types. The file's ordered `declaration_nodes`
  list retains every occurrence, including published members. Its `declarations` map references
  the first occurrence of each symbol. When present, implicit main is first in the list.
- `Symbol_Publication` consumes `published_declarations()`, which omits implicit main.
  Global keys are `var:qualified_name`; function keys remain `func:qualified_name`.
  Compilation scope owns global duplicate chains; file indexes only reference them.
- `Global_Syntax` owns the small flavor-specific declaration syntax.
  `Namespace_Syntax.variable_path()` normalizes qualified reads, including PHP's
  final `$variable` token. Qualifying a read does not create a new declaration.
- `Literal_Declaration_Preparation` validates and settles globals and typed constants before bodies. The common
  `type_int64` checks magnitude before host conversion, including int64 minimum.
- `ast_name_expression.binding` is one nullable reference: a local AST declaration
  or a stable global `symbol_entry`. `declaration()` follows the current global target;
  `local_def()` remains the checked local-only view for local consumers.

Body preparation first selects a visible local, otherwise resolves the exact global
key in its namespace. It observes globals through the existing `Dependency_Watches`.
Global reads have unknown constant value; consumers do not copy initializers or inspect
foreign bodies. Ordinary top-level variables remain implicit-main locals and are not
captured by other functions. Shadowing/visibility settings remain
[configuration debt](../../specs/planning/variable_visibility_debt.md).

## Qualified writes

The parser routes rooted and namespace-qualified destinations through the
same statement nodes as static properties. Preparation resolves the name once,
requires writable program storage and delegates assignment, compound conversion,
coalescing and update checks to the existing property path. A bare PHP first
assignment still declares a local. No global enters local write tracking.

Joined workers cannot access these slots. The worker traversal visits assignment
and compound targets, rejects unaudited updates and follows direct helpers,
including after incremental replacement. The grouped
[global writes fixture](../tests/compiler_capabilities/global_writes.phs)
exercises both emitters and the [worker test](../tests/incremental_mt_workers.py)
checks retained and fresh diagnostics.

## Incremental behavior

Publication compares global existence, ambiguity and written storage-type contracts,
alongside existing function contracts. Removal or type change invalidates readers and writers.
A reintroduced key reuses its stable entry. No global-specific dependency coordinator
or observer type is introduced.

An initializer-only edit replaces the declaration and prepares its initializer but
leaves an unchanged reader or writer body valid because it consumes only the
storage type. Its stable handle follows the replacement declaration. Future
constant propagation must revisit dependencies if it introduces new facts.
Unsupported types and literal overflow are diagnosed even for unused globals.
The existing mtime-plus-size file detection limitation remains unchanged.

## Lowering

Each file emits the storage for its own globals, including files without
functions. Integer namespace globals use the existing signed 64-bit backend
slot after preparation checks the initializer against the exact source type.
All supported integer values fit that slot, including the full unsigned 32-bit
range. Reads keep the prepared source type and load the value from storage.
Cross-file reads and writes import the same slot representation. Names use a global-specific
prefix and encode namespace-qualified names. Owned string globals share static
string storage with record properties. C++ uses ordinary static object lifetime.
LLVM registers the byte constructor and the generated native destructor for the
defining unit. Checked returns still use
the process-entry conversion when their operand is a global read.

Stage inspection includes global declarations and prepared initializer values. The
panel preserves its name-grouped publication rows, with a kind field distinguishing
globals from functions, and reports prepared globals per source file.

## Proof

`php -n compiler/tests/globals.php` checks all flavors, mixed-flavor composition,
forward and cross-file reads, local shadowing, exact namespace lookup, static storage,
int64 boundaries, diagnostics, duplicate chains, stage inspection, emission purity,
incremental AST reuse, changed initializer targets, removal/reactivation and type changes.

`php compiler/tests/optional_integers.php` covers optional integer globals in
C++, PHP and JS, including module gating, initializer checks in unused
declarations, cross-file reads and fresh-equivalent recovery.

`python3 -B compiler/tests/namespaces_native.py --globals` compiles and executes
the fixtures with separate Clang frontend/LLVM/linker traces. See
[the retained global proof](global_slice_proof.md) for measurements.


## Public static struct properties

A struct indexes its static properties separately from its instance layout. Each property uses
an `ast_global_declaration` owned by that struct, published under e.g. `var:Point::count`.
Reads and writes observe this stable entry. The declaring unit emits a single
storage definition. Numeric-module integer widths share the namespace integer
literal checks and backend word slot while retaining the declared source type.
Compound writes consume the prepared operation and checked write-back. The
backend loads the old value before evaluating the RHS and stores the result
only after the check succeeds.
