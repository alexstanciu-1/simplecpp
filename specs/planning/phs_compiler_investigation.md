# Writing the Simple C++ compiler in PHS

Doc Status: planning

Investigation baseline `bd10cdd1b0a7a5b842fe4f496160a3aaa81907c9` on
`codex/physical-operations`. The proposed compiler is written in Simple C++
PHP-flavor (PHS) and targets Runtime 2 and LLVM 2. PHP 8.5 remains the bootstrap
and reference compiler. This investigation changes no language or release contract.

## Decision to make

Start with a small native compiler that retains a project across edits. Compare
two representations on the same inputs before committing to a storage design.

| Question | B. Preserve the PHP architecture | C. Design for native execution (baseline) |
|---|---|---|
| Syntax and identity | Translate the typed object graph and weak indexes | Keep typed nodes, group storage by source generation and use stable identities across owners |
| Retirement | Remove links and release individual objects | Retire a generation after readers finish and surviving links are reconciled |
| Parallel work | Coordinate access to mutable objects and lazy caches | Give each task private working state and publish results after joining |
| Main benefit | Direct comparison with existing methods | Explicit control over locality, lifetime and work per edit |
| Main risk | Allocation, reference counting and synchronization costs | Stale identities, extra lookups and a larger initial redesign |

The current implementation supports starting this comparison. Full self-hosting,
lower memory use and faster builds remain unproven. Preserve the grammar, source
order, diagnostics, [evaluation rules](../expression_evaluation.md) and
[physical operations](physical_operations.md) under both options. Preparation
decides legality, conversions and effects. Lowering consumes those decisions and
selects physical bindings. LLVM 2 checks the ABI and emits the chosen operations.

## Review scope

Counts cover handwritten PHP at the baseline. Named declarations include methods,
interface declarations and free functions. Anonymous functions and arrows are separate.

| Compiler area | PHP files | Named declarations |
|---|---:|---:|
| `01_prepare_inputs` | 11 | 220 |
| `02_tokenize` | 3 | 25 |
| `03_parse` | 40 | 865 |
| `04_analyze/prepare` | 31 | 628 |
| `05_backend/lowering` | 63 | 1,493 |
| `05_backend/emit_llvm_2` | 53 | 547 |
| `types` | 34 | 1,350 |
| Supporting compiler dependencies | 77 | 483 |
| Total | 312 | 5,611 |

The review also covered 799 anonymous functions and arrows, SDK roles, target
metadata and 20 generated PHP files with 761 named declarations in the staged
Runtime 2 profile. Supporting files include the session coordinator, host, native
build and publication code, and the three shared LLVM files selected by
[SDK staging](../../runtime_2/stage.sh). The review excluded unrelated legacy
emitters. Additional dependency work covered Runtime 2 collections, filesystem,
process and workers, plus 37 PHP generator files. Parts of the larger publisher
and templates were reviewed through method maps and abbreviated templates.

Of the 235 primary PHP files, 143 have matching paths in the PHS mirror. Those
contain 1,562 explicit migration markers. Unmarked placeholders also exist,
including [scanned_word::read](../../compiler-scpp/02_tokenize/tokens.phs).
None of the 53 LLVM 2 emitter paths has a corresponding mirror file. Reuse
declarations and experiments selectively. Count working behavior through tests.

## Start with incremental correctness

The [frontend](../../compiler/compiler/incremental.php) can reuse unchanged
syntax and replace a changed file. [Symbol publication](../../compiler/compiler/symbols.php)
distinguishes missing, unique and ambiguous declarations. The
[dependency graph](../../compiler/compiler/dependencies.php) tracks observed
lookups and signature changes. Preserve those distinctions, including parameter
name changes that affect named callers and changes to previously missing symbols.

The [retained project](../../compiler/compiler/incremental_project.php) can
adopt a frontend generation before preparation finishes. It advances emitted
output and comparison state only after successful publication. Keep the last
successful artifacts available during a failed edit. Preserve pending work for
retry, including dependencies on generic visibility, routes and destination plans.
A change to a visible body can affect consumers even when its ABI is unchanged.

### Observations from the investigation

The PHP compiler ran twice on the same three-source PHS recovery fixture in one
retained session with the default vector and hash sources. Native compilation
is a separate step.

| Reported work | Initial | Unchanged |
|---|---:|---:|
| Prepared entries | 45 | 0 |
| Reused entries | 0 | 45 |
| Emitted sources | 5 | 0 |
| LLVM text bytes on disk | 43,772 | 43,772 |

The manifest digests matched. The [enum recovery fixture](../../runtime_2/qualification/enum_result_recovery.php)
also compared fresh and retained results through a value edit, removal and repair.
The repaired executable printed `22`. The standalone helper needed
[Runtime_Requirements](../../compiler/05_backend/lowering/requirements.php)
preloaded in this run. These checks cover PHS in the staged profile.

Zero emitted sources still leaves work. The [bundle publisher](../../compiler/05_backend/emit_llvm/bundle.php)
hashes each artifact and [staging](../../compiler/05_backend/cpp_support/publication.php)
reads existing bytes for comparison. Input discovery, global declaration passes,
generic demand and [native toolchain qualification](../../compiler/host/llvm_qualification.php)
can add costs at different stages. Measure retained compilation, fresh CLI cache
hits and native builds separately. Preserve detection of missing or changed
artifacts and same-size edits within one timestamp interval.

### Native storage proposal

| Owner | State | Retirement |
|---|---|---|
| Target and SDK configuration | Immutable capabilities, ABI, operators, conversions and service bindings | Replace when the configuration changes |
| Session | Stable symbols, interned identities, dependency indexes and successful output | Reconcile edits and reclaim unreachable entries |
| Source generation | Source bytes, tokens, typed syntax and source-local facts | Release after publication, relinking and the last reader |
| Worker operation | Temporary resolution state, observations, lowering scratch and output buffers | Release after result transfer or cancellation |

First compare direct local references with typed local IDs. The preferred
experiment combines source-local references with checked cross-generation
identities. Keep one owner for each declaration and duplicate chain. A surviving
symbol refers to its current declaration. A stale generation must never resolve
to a different node after slot reuse. Keep diagnostic source snapshots alive
without retaining unrelated syntax. Preserve syntax parent links and token spans.

On the reviewed Linux x86-64 target, the reference-count control structure is
24 bytes, a string 24, a nullable vector 16 and a nullable hash 64. These are
individual layout sizes. Measure payloads, backing allocations, temporary copies
and retained generations separately. [Vector erase](../../runtime_2/collections/vector.phs)
moves elements and [hash deletion](../../runtime_2/collections/hash.phs) can scan
or rebuild indexes. Compare stable slots and batched reclamation with direct
deletion under repeated edits. Qualify each required record layout on LLVM 2.

## Evidence and remaining work by subsystem

| Area | Reusable evidence | First remaining check |
|---|---|---|
| Inputs and host | Filesystem snapshots, pins, staging, locks and persistent process channels | Verify ordered manifests, content digests, symlink publication, provider restart and native replacement of PHP hooks |
| Tokenization | [PHS scanner work](../../compiler/examples/translated_path/frontend.phs) and UTF-8 helpers | Compare byte spans, malformed input, interpolation and fragment reentry across flavors |
| Parsing and collection | Typed syntax, scopes, declaration chains and file publication probe | Replace a file while preserving unaffected identities, trait bindings and duplicate order |
| Types and bootstrap | [Metadata publisher](../../compiler/metadata/publish.php) and signature interning probe | Generate a complete immutable Runtime 2 catalog and verify exact numeric boundaries, overloads, capability masks and profile identity |
| Preparation | Dirty body queues, dependency watches and generic demand | Settle new demands before publication, including failed lookups, hidden receiver changes and recursive specialization |
| Lowering | Prepared physical descriptions and destination plans | Replace heterogeneous PHP records with typed data and verify single evaluation, ownership and cleanup on every exit |
| LLVM 2 | Per-source text reuse, descriptors and native object cache | Measure text allocation, deterministic naming, artifact verification and native cache invalidation |

The existing [PHS generator](../../tools/api_generator/php/render_compiler_phs.php)
covers a narrower catalog. Keep ordinal tags distinct from capability bit masks.
Generate static facts and retain source-dependent decisions in preparation.
Include generator schema, target, module exports, layouts and service signatures
in cache identity. Isolate build-time PHP generation from the deployed compiler.

Three existing PHS programs ran on the staged Runtime 2 and LLVM 2 target using
the [collection fixture definitions](../../compiler/tests/compiler_capabilities/standard_collections/implicit_collections.py).

| Probe | Observed outcome |
|---|---|
| [Closure dependencies](../../compiler/examples/closure_dependencies/graph.phs) | Expected recursive reference return diagnostic and exit 8 |
| [Signature interning](../../compiler/examples/signature_interning/verify.phs) | Lifetime checks passed, exit 0 |
| [File publication](../../compiler-scpp/specs/planning/probes/file_publication/main.phs) | Relinking and weak owner checks passed, exit 0 |

Linear scans and collection reconstruction in these examples still need
measurement on compiler-sized graphs.

## Multithreading evidence

The historical dev002 report at revision `ffbd9ced7`, path
`specs/planning/results/compiler_stage_concurrency_2026_10_25/README.md`,
measured an earlier native compiler on fixed input. It excluded the downstream
Clang build. The report remains accessible through Git history.

| Workers | Frontend s | Preparation s | Emission and publication s | Wall s | Peak RSS KiB |
|---:|---:|---:|---:|---:|---:|
| 1 | 4.94 | 8.12 | 47.68 | 61.05 | 988,496 |
| 32 | 1.02 | 5.12 | 36.77 | 43.20 | 994,136 |
| 32 repeat | 1.05 | 5.08 | 35.89 | 42.30 | 994,544 |

The first 32-worker run achieved 1.41 times the single-worker throughput on
this input. The older work exposed races in lazy iteration bookkeeping and
publication of shared identities and caches. The repaired bounded workload
passed ThreadSanitizer. Output byte identity across worker counts remained
unproven. These measurements establish no speedup for the current target.

Use the [two-traversal plan](two_traversal_preparation.md) as the starting
point. Parse changed sources privately, publish declarations in deterministic
order, then prepare dirty bodies against stable views. Workers record forward
observations and unmet demands privately. After joining, the coordinator merges
reverse subscriptions and materializes demands. Repeat until settled. Lower and
render independent units, publish artifacts, then schedule native object builds.

[Worker admission](../../compiler/04_analyze/prepare/mt_safety.php) and
[LLVM ownership](../../compiler/05_backend/emit_llvm_2/ownership.php) limit what
can safely cross workers. Thread-confined reference counts and hidden mutation
during reads need explicit treatment. First qualify bounded work over partitioned
storage. Compare with isolated process workers where useful. Keep allocation
order out of emitted names and diagnostic ordering. Review historical designs
before adopting them.

## Proposed sequence and verification

Keep a small multi-file program executable throughout the port. Extend its
language coverage as each stage becomes available. These are proposed gates.

| Phase | Deliverable | Evidence to advance |
|---|---|---|
| 1 | Storage and session prototypes for B and C | Compare allocation counts, edit cost, stale references and retirement on the same graph |
| 2 | Native builtin and ABI catalog | Regenerate deterministically and compare admission, diagnostics and literal boundaries with PHP |
| 3 | Source management and tokenizer | Match token streams, byte locations and malformed-input diagnostics |
| 4 | Parsing and source-owned syntax | Compare typed trees and unaffected source identity after edits |
| 5 | Symbols and dependencies | Exercise addition, removal, ambiguity, signature replacement and retry against fresh builds |
| 6 | Type resolution and preparation | Compare capabilities, conversions, generic demand and invalidation sets |
| 7 | Lowering | Compare ordered effects, cleanup, physical calls and destination reuse |
| 8 | LLVM 2 and publication | Compare fresh and retained artifacts, verify execution and recover from failed publication |
| 9 | Parallel execution | Run 1, 2 and 32 workers with race checks, deterministic results and failed-edit recovery |
| 10 | Self-hosting | PHP builds stage 1, stage 1 builds stage 2, stage 2 builds stage 3. Compare stages 2 and 3 and run the same corpus |

For each applicable phase exercise cold, unchanged, single-body, public-signature,
generic-provider, failed and repaired builds. Record files read, bytes hashed,
bodies prepared, units emitted, objects rebuilt, live generations and peak RSS.
Check retained memory over repeated edit cycles. Run long matrices, sanitizer
workloads and sustained benchmarks on dev002. Report full builds through Clang,
linking and executable checks separately from compiler-only timings. Record
optimization, debug symbols, jobs, cache state and runtime archive reuse.

The first open decision is the boundary between direct references and checked
identities. Use the phase 1 comparison to settle it before committing the full
syntax tree to one representation.
