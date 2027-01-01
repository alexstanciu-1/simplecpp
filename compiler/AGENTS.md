# Compiler working rules

Doc Status: supporting

These rules apply to the entire `compiler/` subtree. After the repository's
required reading, read [README.md](README.md), [code_style.md](docs/code_style.md)
the [AST ownership decisions](docs/ast_model.md), and the contract owning the change. The [frontend contract](../specs/compiler_frontends.md)
records the current language-flavor and parser boundaries.

## Daily deferred-review reminder

At the first active compiler-work interaction each day (Europe/Bucharest), check the
[last-reminded date and type-knowledge debt](../specs/planning/compiler_type_knowledge_debt.md).
Briefly remind the user once per day to revisit handwritten type knowledge versus metadata
when they are at the desk; update that date after reminding. Do not block current work or
start the deferred refactor without agreement. This is not an out-of-chat scheduled alert.

## Concrete type dependencies

Follow [the dependency policy](docs/type_dependencies.md). Check handwritten and generated consumers together. Do not expand migration debt. Verify equivalent permissions across metadata, authored and hybrid providers while keeping private operations bound to their authorized owner.
Follow the [expression dependency policy](docs/expression_dependencies.md) when changing syntax, expression preparation, lowering or emission.

## Always preserve: incremental and native multithreading

- Design new features for incremental reuse: unchanged tokens/ASTs remain shared;
  prepare affected bodies, lower/emit affected source units, rebuild affected native objects.
  Keep stable symbol entries (including tombstones) and record dependencies for cached facts.
- Preserve necessary watches and pending work through failures. Only successful stages
  acknowledge their work. Keep generation retirement in `Generation_Cleanup`, after readers
  finish; do not scatter cleanup through AST traversal or erase valid caches.
- For each language slice, test an affecting edit, deletion/error and recovery, and compare
  recovery with a fresh compilation in all supported flavors. Reuse the
  [incremental equivalence tools](docs/incremental_equivalence.md) and
  [failure cleanup contract](docs/failure_cleanup.md).
- PHP stays sequential, but preserve the native workflow: source-local frontend → join →
  symbol publication → declaration contracts → join → body preparation → join → private
  lowering → join → output publication. Relationship resolution precedes dependent contracts.
- Keep one writing job per source context; foreign reads consume settled immutable contracts,
  never foreign executable bodies. Keep potentially synchronized access behind reusable owner
  methods (symbols, watches, queues, publication). Early discoveries are pending notifications,
  not permission to consume unfinished declarations. Finish readers before incremental replacement.
- Do not add locks, schedulers or PHP worker transports speculatively. Before changing these
  boundaries, read the [native ownership plan](../specs/planning/two_traversal_preparation.md).
  Current sequential tests do not prove native thread safety; native synchronization choices
  await implementation and measurement.

## Current direction

- Work in small end-to-end slices. Agree each slice's scope and verification
  checklist with the user before implementation, then complete the agreed checks
  and review before moving to the next slice.
- Run ordinary compiler work and timings with `XDEBUG_MODE=off`; enable Xdebug
  only for an explicit debugging/profiling session. The panel enforces this for
  its PHP subprocesses without modifying system PHP configuration.
- Run the PHP compiler sequentially on 64-bit PHP 8.5+, using ordinary `php`.
  ZTS and `parallel` are not requirements. Read [execution guidance](docs/execution.md).
  PHP is the bootstrap implementation. The agreed native ownership model includes
  private lowering; concrete shared lowering needs are reviewed individually.
  Do not restore PHP worker runtimes, transport adapters,
  phase-receipt serialization or fact export/import solely for interpreter isolation.
- Author the compiler in PHP 8.5. The later Simple C++ port will be manual or
  assisted; do not impose the donor's PHP-to-PHP++ converter restrictions here.
- Simple C++ is one language with cpp/php/js/python syntax flavors. There is one PHP
  flavor. PRJ-selected composed profiles will control policy through common
  analysis; this does not claim profile loading or enforcement already exists.
- Review historical designs with the user before adopting their ownership or
  representation. Current semantic contracts govern implementation.
- Preserve unrelated work. Keep changes within the agreed ownership area;
  discuss a newly discovered cross-owner redesign rather than silently adding
  compatibility machinery. Do not create empty stages for future functionality.

- Follow the [metadata-generated native lowering direction](docs/generated_lowering.md).
  The API generator owns generated PHP backend traits as well as runtime APIs.
  Preparation owns semantic decisions; lowering consumes settled facts. Do not
  rebuild handwritten scalar matrices or restore wrappers for native int64 storage.

- Classify a proposed optimization by the cost of proving it safe. Every edit pays
  for foreground preparation, including bodies that never benefit. Reuse settled
  facts for cheap lowering choices and measure bounded foreground proofs. Design
  expensive optional analysis to run on demand first, with idle reuse as a later
  option. See the [optimization policy and rationale](docs/generated_lowering.md#placing-optimization-work).

- Apply the [evaluation contract](../specs/expression_evaluation.md) when adding or
  removing operand snapshots. Keep a temporary when it preserves a required effect,
  value, or lifetime. For instance-field compounds, emit a direct update when the type
  permits it and the RHS is a simple literal. If an RHS call can replace the receiver,
  preserve the selected allocation and original field value through write-back.
  Record unresolved cases in the [ordering debt note](../specs/planning/evaluation_order_debt.md).

For namespace syntax, declaration identity and exact lookup, read
[the first namespace slice](docs/namespaces.md). AST separators are always backslashes;
flavor syntax normalization does not add fallback lookup or namespace-wide watches.
Imports are file-local bindings to existing symbols, not namespace aliases or exports.
For explicit global storage, read [the integer-global slice](docs/globals.md).
Global reads use stable symbol entries and do not copy initializer constants into callers.
For canonical type identity, literal preparation and generated lowering, read
[the type-definition model](docs/types.md). Reuse shared definitions; keep occurrence facts on AST nodes.
Keep ordinary top-level variables local to implicit main for now; configurable
same-file visibility and shadowing are [deferred policy](../specs/planning/variable_visibility_debt.md).

For module loading, read [the operational manifest contract](docs/modules.md).
For module/incremental work, read the [common module plan](../specs/planning/common_modules_and_incremental.md).
Application and runtime modules share dependency ownership and orchestration.
Sessions own modules; modules own source units; units own AST roots. Dependency,
entry and owner-backlink fields have non-owning native intent. Dependencies are manually built.
Do not scan dependency source trees or validate runtime/module artifacts or versions.
Read [the deferred dependency work](../specs/planning/dependency_artifacts_debt.md). The project command compares
mtime and size and reuses an unchanged, intact emitted bundle. Distinguish that full-build
host path from `Incremental_Project`, which retains source-level AST/fact reuse and selective
emission. See [incremental executable orchestration](docs/incremental_executable.md).

Read [incremental frontend generations](docs/incremental_frontend.md) before changing
frontend reuse. Unchanged AST/token objects are shared between retained sessions;
only successful declaring-scope publication may relink their duplicates, after readers finish. File traversal uses its own syntax inventory, not live duplicate chains. Stable symbols are live identities keyed by canonical
strings; publication may invalidate observing body caches after successful collection.
Read [stable symbols and preparation caches](docs/stable_symbols.md) before changing
publication or preparation. Old sessions retain syntax, not historical symbol/fact snapshots.

Read [common scopes](docs/scopes.md) before changing declaration collection or
publication. Follow [singular relationships and erroneous duplicates](docs/singular_duplicates.md). Compilation, file and body scopes share `Scope_Collection`; body
statement/reference indexes do not constitute another symbol collector. Keep
lookup policy separate; no parent lookup or new grammar is implied by scope parents.

## Data and processing ownership

Keep one `ast_file_node` per frontend result. Prepared facts belong to their owning
AST node, with a nearby doc comment stating readiness and null meaning. Do not grow
a second prepared AST or restore parsed/collected file wrappers. Remaining prepared
records are migration work, not a reason to introduce more identity wrappers.

Every class, interface, trait and enum needs a role doc comment. Include a short
code example in that comment when it clarifies the represented syntax, prepared
facts or usage; keep examples within the documented support boundary. See
[coding style](docs/code_style.md#php-types-and-declarations).

For all PHP compiler work, maintain the adjacent native-intent comments specified
in [coding style](docs/code_style.md#native-size-and-collection-intent): integer
properties, parameters and returns need reviewed widths/ranges; arrays need
element/key or shape descriptions; integer enums declare backing intent once.
Annotate constants where representation matters. Keep only the type/shape inline; put explanations above the declaration or statement,
using the writing guide's method-doc/local-comment rules. These are documentation, not
converter directives or PHP storage claims. Preserve runtime checks and signed
rejection paths; do not invent widths or annotate ordinary locals mechanically.

- Keep retained data in its owning stage's structures files and processing in
  named workers. Data types own their representation: initialization, local
  invariant checks, accessors and small typed queries/updates belong there.
  Do not force data-only records or one companion worker per data type.
- Workers own scanning, parsing, collection, analysis, traversal, scheduling and
  publication decisions. Records must not retain workers or gain stage policy
  merely because they store the affected fields.
- Stage workers must not invoke later-stage processing. The coordinator sequences
  stages; shared records may carry facts without owning the producers' algorithms.
  Every compiler operation has one traversal owner.
- Flavor parsers retain syntax and intent in one common model. Common analysis
  owns name/type resolution, profile enforcement and source-language diagnostics.
  LLVM 2 consumes settled facts. Keep source-language validation in preparation.
  Follow the [supported emission target](../specs/developer_workflow.md#supported-emission-target)
  for implementation and verification. The legacy C++ emitter is unsupported.
  Use [Runtime 2](../specs/developer_workflow.md#supported-runtime) exclusively.
  Both `runtime/` and `runtime_next/` are obsolete. Do not use either as a fallback.
- Reject statically invalid combinations in shared analysis as that stage is
  implemented. Retain runtime checks for valid operations with value-dependent
  failures. Successful parsing alone is not semantic validity.
- Use specialized syntax node families with named, typed fields. Do not replace
  them with generic payload registries or child arrays for processing convenience.
  Keep semantic type identity, storage representation and operation capability
  distinct. Required fields are nonnullable and populated before use/publication;
  genuine absence is explicit. Non-owning intent alone does not imply nullability.
- Prefix all AST subclasses with `ast_`. Names and optional written type names
  live directly on their owning declarations. Resolved type definitions live in
  protected declaration fields with checked accessors. Calls retain stable symbol entries resolving to current function
  declarations; entries carry no copied signatures or bodies. Introduce a
  specialized preparation record only for additional semantic data, not a repeated
  identity/type. Declaration traits share data/local invariants, not analysis policy.
- AST nodes inherit token-based `[start, end)` positions and one syntax-parent
  link from `ast_node`. The file root owns tokens/source; recover byte positions
  from tokens for diagnostics and literal decoding. Do not reintroduce per-node
  source pointers or span/range wrappers. Semantic references are not parents.
- Preserve source bytes, spans, stable identities and syntax order. Indexes are
  lookup aids, not new semantic owners; document their maintenance when introduced.
- Token kinds have explicit integer IDs in 1..127, with zero reserved. All keywords
  share one kind; consumers read their source spelling. Do not infer a packed PHP
  representation from the eventual native layout.

The donor's incremental lifecycle, observed lookup, storage subscriptions and
backend change-consumption protocols are not implemented requirements of this
slice. Introduce such mechanisms only with their owning stage and a concrete need.

## Validation and documentation

For future work, record observable API retries and any request or unexplained
between-tool interval longer than four minutes. Separate command/test/native-build
time from model/API intervals using available timestamps. Treat network/API delay
as a hypothesis unless telemetry confirms it; a between-tool gap is not proof of
a slow API call. Do not claim retry or network timings that the logs do not expose.

Use the focused commands in [README.md](README.md) for affected behavior. PHP
checks do not prove native portability. Do not automatically run donor conversion,
native validation, legacy STAN, LLVM work or the donor's test pool. Run `python3 -B compiler/tools/check_style.py` for mechanical PHP style checks;
review ownership meaning and the remaining presentation rules directly.

Formatting-only work preserves behavior, APIs, ownership, literal contents and
statement order. Keep current guidance and unresolved debt with their owners;
do not append contradictory status sections or present historical proof counts
as current requirements. Performance claims require relevant measurements.
Implementation reports include lines added, changed and removed, separated by compiler, tests and documentation, plus short excerpts from the changed compiler source.
Use Clang as the native target for v0.2 optimization tests, benchmarks and acceptance decisions across all three source flavors. Historical GCC measurements are retained for reference.

End-to-end benchmarks must include the native Clang build and executable checks.
Report Clang frontend, LLVM optimization/code generation, and linker work, alongside
native and overall wall time. Record optimization, debug symbols, jobs, linker,
PCH/cache state and runtime-archive reuse. Distinguish nested/cumulative trace
timings from parallel wall time; frontend-only timings are partial measurements,
not complete compilation time.
