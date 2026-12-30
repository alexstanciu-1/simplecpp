# Physical operation audit of lowering

Doc Status: planning

## Coverage

[Phase P10](physical_operations.md#p10--removal-and-final-qualification) started from `ddd203ee8`. The review covered every file in `compiler/05_backend/lowering`, including traits, closures, property hooks, data declarations and embedded adapter bodies. For each method the review checked which decisions came from preparation, published types, generated metadata or target contracts, and followed candidate changes through callers and consumers. The [evaluation](../expression_evaluation.md), [generic](../metaprogramming_contract.md) and [buffer](../buffer_storage.md) contracts govern the retained ordering, capability and lifetime checks.

The 63 files started with 1,488 named declarations and 577 anonymous functions. The resulting 1,493 named declarations include constructors, interface methods and trait methods at their definition. The 576 anonymous functions include arrows. Counts use PHP 8.5 `PhpToken::tokenize` in parse mode. Six property getters are counted separately.

S denotes syntax, C semantic capability, M metadata, I intrinsic representation, P provider and A ABI. The classes identify the retained responsibilities in each file.

## Findings across files

- Removed the signature’s parallel descriptor string list and projected string lookup. The reference LLVM emitter consumes ordered bindings, including forwarded parameters and null slots. Tests assert ABI spellings independently of role and slot. The range provider boundary owns the remaining forward prefix decoding.
- Consolidated owner initialization on the lowered layout and shared projection. A native field and a strong owner may both require initialization, while native-only teardown still has a separate test. Reused the authored drop mask only where either a direct or nested destructor requires action.
- Reused native cleanup registration after successful construction, including vector copies. Kept distinct live flags, delayed guards and explicit rollback where partial construction or a later move changes which storage is live.
- Shared the indirect result payload table, nullable word representation, narrow integer names, nested hash mutation policy and task frame alignment. Scalar frame entry checks the index bound once before selecting a supported generator shape. Packed arguments, owner locks and collection pins retain separate constraints.
- Removed an unreachable vector check under record snapshotting and corrected the unsupported host fallback to call the lowering diagnostic. Record staging for fallible replacement still has its own rollback path.

## `compiler/05_backend/lowering`

| File | Named | Anonymous | Getters | Class | Responsibility and finding |
| --- | ---: | ---: | ---: | --- | --- |
| `boxed.php` | 65 | 45 | 0 | S C I P A | Private tables and published wrappers have separate operations. Box paths save keys before effects and reacquire a writable leaf. Scalar extraction uses the prepared conversion and width. |
| `callables.php` | 43 | 14 | 0 | C P A | Validates callback environment and input modes against each installed adapter. Owned captures use guarded storage. Canonical vector arguments select the capture-free integer mapper. |
| `calls.php` | 28 | 42 | 0 | S C P A | Evaluates arguments once before permutation. Shared delivery separates fresh storage from live destinations. Slot validation protects narrower aliases. Removed the impossible vector branch in record snapshotting. |
| `carriers.php` | 70 | 31 | 0 | C I P A | Distinguishes success, presence and sentinel truth. Access uses staged slots where available. Checked payloads, native comparison, split widths and reserved text retain their own calling conventions. |
| `cleanup.php` | 30 | 2 | 1 | S I P A | Resolves owned and descriptor cleanup. Persistent guard prefixes drive ordinary and exceptional edges. Publication disarms only transferred lifetimes, and cancellation retires all guards. |
| `collection_algorithms.php` | 12 | 7 | 0 | C P A | Membership uses prepared comparison modes. Keyed filters preserve the visited value across callback mutation, with native adapters for eligible signatures. |
| `collections.php` | 67 | 47 | 0 | C I P A | Save roots and keys once, reselect after effects, bound visits and publish owned or borrowed outputs. Reused checked buffer evidence and vector construction guards. Native adapter keys and sparse cursor rules remain distinct. |
| `control.php` | 16 | 17 | 0 | S I | Control regions preserve dominating places and ordered evaluation. Field mutation selects a receiver once and delegates width restoration before storing. |
| `control_ir.php` | 7 | 0 | 0 | I A | Lexical depths and explicit publish markers control region exit. Floating conditions use ordered predicates except unordered inequality. Return kind controls exceptional cleanup. |
| `declarations.php` | 108 | 1 | 0 | C M I P A | Publishes layouts, variant tags, member completion, dispatch and static storage. Native-only destruction remains distinct from shared-field initialization. Reserved owners and restricted unions validate the installed ABI. |
| `descriptor.php` | 7 | 0 | 0 | I A | Descriptor roles produce ABI names. The compact-owner boundary alone decodes forwarded range policy. Leaf services and composed support remain separate. |
| `dump.php` | 11 | 1 | 0 | C P A | Freezes prepared structural shapes recursively. Checks native sink storage, visits bases and keeps source lifetime scoped to traversal. |
| `effects.php` | 1 | 0 | 0 | I | The `may_throw` contract supplies cleanup edges. The resolver is loaded here for operations implemented by individual IR nodes. |
| `element_collections.php` | 25 | 1 | 0 | C I P | Resolves stride, codec and table policy independently. Bounds checks and snapshotting precede writes. Heap header queries need no element binding. |
| `elements.php` | 40 | 4 | 1 | C I P A | Binds descriptor effects, typed projections, transfer widths, comparison and forwarding. Staged scratch, read delivery and writable destinations each require separate evidence. |
| `errors.php` | 25 | 7 | 0 | C M P | Resolves expression and statement throws through the same published exception capability. Exact root, derived and legacy adapters have different field and cleanup contracts. |
| `exact_ownership.php` | 7 | 0 | 0 | C I | Certifies closed alias groups after scanning all edges. Unknown operations block the proof and completed factory slots retain separate rollback drops. |
| `expressions.php` | 10 | 11 | 0 | S C I | Place selection uses prepared writes, moves and references. Numeric and collection reads delegate to typed workers while preserving evaluation of operands and probes. |
| `field_places.php` | 15 | 5 | 0 | C I A | Binds physical projection positions and prepared field paths. Acquires all sources before commit, preserves parameter overrides and guards partial delivery. |
| `fixed_arrays.php` | 7 | 1 | 0 | C I A | Logical extent bounds the index independently of the child byte stride. A nested row is copied before the loop body. Constant readers use the published table adapter. |
| `foreach.php` | 4 | 4 | 0 | C P A | Prepared delivery, key and borrow facts drive traversal. Native cursor signatures and guard scope distinguish owned snapshots and borrowed writes. |
| `function.php` | 8 | 47 | 0 | S C I A | Binds incoming places before scalar initialization. Dispatches prepared replacements, cursor operations and guard planning. Nested hash mutation uses the table contract and four explicit outer adapters. |
| `generator_control.php` | 12 | 0 | 0 | S C I | Resume tests route owner expressions through ordinary lowering. Frame jumps compute ordered drops from the lexical parent chain. |
| `generator_records.php` | 10 | 1 | 0 | C P A | Captures use the record collection provider. Native locals and scalar cursor guards require different destructor and constructor contracts. |
| `generator_words.php` | 27 | 1 | 0 | S C A | Verifies resume call inputs, typed locals and frame captures. Simple word operations use generated integer strategy, with ordinary lowering for checked expressions. |
| `generators.php` | 132 | 7 | 0 | C P A | Cursor capture, staging, suspended state, frame qualification and guarded resume. Unified signed frame limits, finalizer checks and shared slot tests. Separate frame shapes still constrain supported provider operations. |
| `handlers.php` | 14 | 11 | 0 | C I P | Saves returns across finalizers. Guard presence tracks completed members. Catch dispatch uses provider support for authored exceptions. |
| `hashes.php` | 71 | 29 | 0 | C M I P A | Resolves nested table lifetime separately from key transport. Checked reads snapshot operands and constructors stage entries before publication. Borrowed cursors retain their positions. Optional word tables normalize at the boundary. |
| `json_record_encode.php` | 6 | 13 | 0 | P A | Calls installed leaf signatures and ordered record visitors. Tracks active owners during recursion and publishes a guarded result after all writes. |
| `json_record_steps.php` | 6 | 11 | 0 | C P A | Builds per-schema readers, stages completed children and publishes only on success. A bounded growth check protects the compact count ABI. |
| `methods.php` | 12 | 10 | 0 | S C I | Selects guarded, suspended, base or dynamic receivers before arguments. Constructor completion ranks determine rollback of otherwise private fields. |
| `native_fields.php` | 4 | 0 | 0 | M P A | Runtime property lookup checks the published result. Explicit native field families, result extraction and method getters preserve the selected receiver. |
| `native_values.php` | 33 | 5 | 0 | C M P A | Binds published handles, wrappers, optional tables and snapshots to their native signatures. Direct construction arms guards after success. Writes evaluate payloads before replacement. |
| `numeric.php` | 26 | 5 | 0 | C M I P | Binary and compound calculations share resolved integer recipes. Preserves declared shift operands, write-back checks and binary64 bit transport. |
| `object_access.php` | 9 | 0 | 0 | C P A | Uses prepared dynamic-check requirements. The allocated type closes over bases and interfaces and publishes only required identities and targets. |
| `optional_records.php` | 57 | 35 | 0 | C I P A | Separates reserved state, explicit presence and error alternatives. Stages payload construction with guarded subobjects. Flat and recursive JSON readers share leaf flags and default encoding. |
| `owners.php` | 28 | 36 | 0 | C I P | Honors before-RHS selection, retained reprojection and deferred destinations. Distinguishes empty, observe, lock, take and allocate, publishing only completed payloads. |
| `parallel.php` | 23 | 4 | 0 | C P A | Evaluates grants and worker bounds in order. Verifies live dense projections against the worker ABI. Keyed grants borrow positions only until advance. |
| `physical_binding.php` | 5 | 0 | 0 | I A | Fresh versus live storage and consumption determine the operation. Fixed integer bindings retain width and sign, while projected ones retain a descriptor. |
| `physical_resolver.php` | 13 | 0 | 0 | M I P | Resolves integer strategy, descriptor capability, guarded entries and transfer effects. Private rollback requires a qualified range. Move eligibility differs from copy. |
| `position_index.php` | 4 | 0 | 0 | C A | Build and lookup carry prepared strategy, budget and key conversion into runtime adapters. Both expose checked failures. |
| `private_readers.php` | 4 | 0 | 0 | C A | Only an exact direct call with inert arguments can borrow. The stable copy wrapper preserves the original signature when an edit invalidates the proof. |
| `projection_binding.php` | 6 | 0 | 0 | C P A | Typed projection roles select descriptors and result slots. Required handles, nullable text codecs, sparse equality and compact owners have distinct transports. |
| `publication.php` | 20 | 4 | 0 | C M P A | Publishes each generation’s contracts before bodies. Cursor signatures reflect provider frame limits. Shared provider bodies and runtime service uses follow selected units. |
| `record_decoder.php` | 12 | 0 | 0 | C P A | Checks ordered staging, owner and recursive leaf contracts, defaults and projection slots. Borrowing requires scalar readers without authored drop. |
| `record_values.php` | 37 | 9 | 0 | C I P | Resolves fresh, live and staged field transfers. Unpublished ranges use qualified rollback. Active alternatives and ordered member guards preserve lifetime boundaries. |
| `records.php` | 15 | 13 | 0 | S C I A | Constructor inputs snapshot in written order before initialization in field order. Tracks base and member completion. Fresh vector copies require a matching provider and managed result. |
| `requirements.php` | 18 | 0 | 0 | M P A | Validates ordered bindings, resolves nested capabilities and records provider needs from signatures, globals, layouts and temporaries, including unused operands. |
| `returns.php` | 3 | 0 | 0 | S C A | Return transport follows signature, last use, optional extraction and move facts. Finalizers and suspension require saved values before control leaves. |
| `runtime_calls.php` | 24 | 1 | 0 | C M P A | Binds native recipes, retained references, pack tags, callback rows and output slots. Evaluates in source order before permuting, retaining omitted versus empty controls. |
| `scalar_ir.php` | 59 | 6 | 2 | I P A | Typed bindings preserve positional nulls, forwarding and independent writable substitutions. Signature flags distinguish caller storage, task staging and references. Opcode families and dumps remain IR conventions. |
| `scalars.php` | 6 | 3 | 0 | C M A | Maps passing modes, defaults, result transport, staging and receiver control. The exported signature check enforces installed library interoperability. |
| `selection.php` | 22 | 30 | 0 | S C I P | Resolves branch predicates and snapshots compared alternatives in order. Preserves lazy tests, checked errors, match bindings and exact floating comparison semantics. |
| `selectors.php` | 4 | 0 | 0 | S C A | Validates catalog source, then freezes prepared paths through bases, result widths, nullable scalar transport and exported names. |
| `sequences.php` | 53 | 18 | 0 | C I P A | Binds extent, selected element and drop contracts. Live iteration retains initial bounds, snapshots prior to callbacks and arms destructors only after first delivery. |
| `sparse.php` | 7 | 0 | 0 | S P A | Maps prepared probes to sparse IR, preserving member zero versus whole-value mutations. Budgeted provider specialization requires matching typed projections. |
| `storage.php` | 2 | 4 | 0 | C I | Destructuring snapshots the receiver unless a borrow was proved. Reset intent distinguishes absence, release and restoration before retiring a collection. |
| `stored_value.php` | 4 | 0 | 0 | I A | Native member support requires a structure without bases and an authored outer drop. Embedded records cannot have an independent body. Wrapper sizes are native reservations. |
| `strings.php` | 54 | 30 | 0 | S C P A | Uses prepared formatters and output transports. Selects stable borrows or ordered snapshots, preserving literal bytes, interpolation and lazy carrier branches. |
| `structured.php` | 29 | 1 | 2 | S I P A | Interns typed descriptor dependencies, composes slot geometry and preserves structured branches. Append windows require a straight-line bound and alias proof. |
| `task_frame.php` | 7 | 0 | 0 | I A | Fixed scheduler header, qualified captures and projections survive suspension. The private frame accepts specific compact field lists and uses settled nullable geometry. |
| `weak_hashes.php` | 5 | 0 | 0 | P A | Cache and observer tables share weak storage. A cache locks each visited owner. Key slot and drop names select native table operations. |
| `weak_identity.php` | 4 | 2 | 0 | I P | Authored helpers use a fixed erased key, flag and owner convention. A copied key cursor and one lock per live visit preserve mutation semantics. |

## Focused evidence

- PHP lint passed for all lowering files. The compiler style check passed for the 63 files, two reference LLVM consumers and three descriptor tests. The scoped whitespace check passed.
- The physical resolver, descriptor, symbolic, integer, ABI, lifetime and optional integer PHP checks passed. Shared LLVM callback edits and shared C++ collection edits passed. The staged Runtime 2 collection probe passed updates, iteration and filters.
- Compared `compiler/tools/lowered_ir.php` output with P09 for both reference LLVM and C++. All generated files matched byte for byte for `hash_nested_fields`, `owner_ternaries`, `local_variadic_closures`, `nullable_vector`, `selector_widths`, `yield_vector` and `yield_key_vector`.
- A focused schema probe covered all eight reader kinds with both required flags and checked default encoding. The separate `json_module` comparison could not run because the local P09 catalog lacked the runtime JSON document and reader publications. The schema probe covers encoding only. Suite and installed provider qualification are tracked in the phase plan.
