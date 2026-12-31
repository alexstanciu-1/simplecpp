# Physical operation audit of tokenization, parsing and preparation

Doc Status: planning

## Coverage

[Phase P10](physical_operations.md#p10--removal-and-final-qualification) started from `ddd203ee8`. I read all 74 files in full, including method bodies, top-level code, declarations, traits, constants, fields, comments, closures and arrows. For each method I checked its responsibility and whether callers, prepared data, generated metadata or a provider already owned the decision. I followed candidates across compiler consumers, tests and generator templates. I used [the earlier dead-code review](compiler_capabilities/physical_descriptor_b0.md) to check prior decisions against current callers.

I counted declarations with PHP 8.5 `PhpToken::tokenize` in parse mode. Named counts include interface and abstract signatures, constructors and free functions, counting a trait once. Anonymous counts combine unnamed `function` and `fn`. No property hooks occur in these directories. The starting inventory had 1,523 named and 74 anonymous declarations. The tables count the resulting 1,518 named and 70 anonymous declarations.

S denotes syntax, C semantic capability, M metadata, I intrinsic representation, P provider and A ABI. A row lists the responsibilities retained in that file. The [frontend](../compiler_frontends.md), [evaluation](../expression_evaluation.md), [generic](../metaprogramming_contract.md) and [buffer](../buffer_storage.md) contracts govern admission and evaluation order.

## `compiler/02_tokenize`

3 files with 25 named and 0 anonymous declarations.

| File | Named | Anonymous | Class | Responsibility and finding |
| --- | ---: | ---: | --- | --- |
| `python_layout.php` | 5 | 0 | S | Python indentation, paired delimiters, line breaks and synthetic EOF boundaries. |
| `structures.php` | 5 | 0 | S, I | Lexical IDs and 24-bit source lengths. Adjacent angle tokens preserve shift and generic syntax. |
| `tokens.php` | 15 | 0 | S, P | UTF-8 byte validation, punctuation and radix recognition. Embedded providers supply ordered capture offsets. |

## `compiler/03_parse`

40 files with 865 named and 7 anonymous declarations.

| File | Named | Anonymous | Class | Responsibility and finding |
| --- | ---: | ---: | --- | --- |
| `collect/collect.php` | 14 | 0 | S, C | Local declaration order, scope ownership and first-use arrow captures. References stay on their original nodes. |
| `collect/diagnostics.php` | 8 | 1 | C | Deterministic duplicate diagnostics, including nested scopes and bodyless signatures. |
| `collect/scope.php` | 10 | 0 | C | Compare old chains before relinking. Reference indexes leave declaration-owned links untouched. |
| `collect/structures.php` | 14 | 0 | C | Stable symbol heads, tombstones and per-publication change status. |
| `constants.php` | 1 | 0 | S, M | Fixed table grammar and integer literal forms use the declared type and generated scalar registry. |
| `cursor.php` | 15 | 0 | S | Token cursor, PHP generic angle remainder and contextual name rules. |
| `enums.php` | 1 | 0 | S, M | Reserved names use registry and iterator contracts. Payload, backed and dependent cases retain distinct syntax. |
| `flavors/cpp.php` | 3 | 0 | S, M | Balanced lookahead separates C++ functions from locals. Registry aliases participate in keyword recognition. |
| `flavors/js.php` | 3 | 0 | S | JS annotations, let and existing-binding writes. |
| `flavors/php.php` | 3 | 0 | S | PHP bare-write intent, alias syntax and function declaration lookahead. |
| `flavors/python.php` | 4 | 0 | S | Python annotated initialization and comparison precedence. |
| `globals.php` | 1 | 0 | S | Flavor-specific globals and PHP absent static defaults retain written type syntax. |
| `imports.php` | 2 | 0 | S | Group separators, path normalization, import kinds and aliases. |
| `interpolation.php` | 3 | 0 | S | String insertion boundaries, original byte spans and lexical captures. |
| `namespaces.php` | 10 | 0 | S | Namespace roots, paths, name markers and adjacent generic calls distinguish source forms. |
| `parser.php` | 124 | 0 | S, M, P | Statement and operand order, cast and extent grammar, probe authorization, trait and generic reparsing under original availability. Signed minimum grouping retains literal spelling. |
| `structs.php` | 6 | 0 | S, C, M | Record headers, generic constraints, role adoption, visibility and ordered field duplicates. |
| `structures/abstract.php` | 75 | 0 | S, C, I | Lexical ownership, stable declaration links, call and borrow facts with explicit reset. Removed two unused interfaces. |
| `structures/blocks.php` | 23 | 0 | C | Switch labels, transfer destinations, writable capture provenance, protected completion and extraction slots. |
| `structures/collections.php` | 36 | 0 | C, P | Ordered literal conversions and selected probes, storage roots, checked bytes and staged mutations. Captured receivers stay attached once. |
| `structures/common.php` | 68 | 0 | C, M, I | Names track live declarations, constant availability, aliases and writeback. Clean delegates provider selection. Coalescing checks its carrier once. |
| `structures/constants.php` | 12 | 0 | C, M | Runtime module constants, checked literal payloads and dependency replacement for folded values. |
| `structures/enums.php` | 16 | 0 | C, I | Nominal backing, case links, ordered payload tags and invalidation on declaration edits. |
| `structures/expressions.php` | 56 | 0 | S, C, I | Operator precedence, checked peer states, snapshot decisions, extraction and conversion reset. Sparse probe roles define the private operand protocol. |
| `structures/functions.php` | 136 | 0 | S, C, A | Direct and indirect calls, ordered labels, source dependencies, receiver controls, borrow grants and projected signature publication. |
| `structures/globals.php` | 9 | 0 | C | Nominal enum initialization watches, normalized tags and reset of dependent globals. |
| `structures/imports.php` | 1 | 0 | S | Group import occurrences retain their names and flavor-independent target. |
| `structures/literals.php` | 6 | 0 | C | Literal declarations settle checked initialization once and clear the initializer on retry. |
| `structures/loops.php` | 17 | 0 | C, P | Loop destinations, ordinal and sparse cursors. Owned delivery uses checked assignment and borrows retain the selected position. |
| `structures/match.php` | 9 | 0 | S, C | Ordered match labels, payload binding reset and lazy selection conversions. True-subject mode depends on written syntax. |
| `structures/object_access.php` | 7 | 0 | C, I | Single-operand narrowing records a target and the required dynamic check. Reset clears guard use. |
| `structures/output.php` | 4 | 0 | C, P | Output operands keep ordered formatter and writer decisions until reset. |
| `structures/parameters.php` | 17 | 0 | S, C | Parameter ordinals and passing modes, readonly tails and default conversions including promoted fields. |
| `structures/selector.php` | 4 | 0 | S | Selector groups preserve occurrence order, wildcard spelling and lexical anchors. |
| `structures/source.php` | 37 | 4 | C, M | Revision guards, stable root and import keys, sorted implementation publication, retirement and tagged reflection values. |
| `structures/strings.php` | 16 | 0 | S, A | Counted string limits include the terminator. Token slices preserve source byte offsets and interpolation plans. |
| `structures/structs.php` | 80 | 2 | C, P, I | Field defaults, weak application indexes, sparse eligibility, exact import contracts, receiver access, move postconditions and constructor timing. |
| `structures/traits.php` | 2 | 0 | S, C | Lexical trait origins, duplicate field attachment and retention during recomposition. |
| `structures/types.php` | 11 | 0 | S, M | Written type chains, joined closers, variadic markers and registry-backed literal extents. |
| `structures/yield.php` | 1 | 0 | C | Ordered key and value syntax with separate prepared conversions at suspension. |

## `compiler/04_analyze/prepare`

31 files with 628 named and 63 anonymous declarations.

| File | Named | Anonymous | Class | Responsibility and finding |
| --- | ---: | ---: | --- | --- |
| `authored_roles.php` | 28 | 4 | M, P, A | SDK catalogs and archive profiles require export counts, module ownership, masks, canonical signatures and service revisions. Variable arities retain exact per-form checks. |
| `bound_slots.php` | 6 | 0 | C, P | Fresh retained owners, exact extractions, scope enclosure and approved bound-slot observations. Token sweep covers unindexed writes. |
| `byte_view.php` | 15 | 0 | C, P, A | Scoped byte views require stable readonly storage, exact private operands and confined synchronous uses. |
| `called_methods.php` | 12 | 0 | C | Interned called-type pairs, watch replacement and reachability-based retirement only after successful preparation. |
| `collection_io.php` | 8 | 0 | M, P, A | Exact installed signatures and arities, provider modes, output agreement, legacy alias conflict checks and callback symbols. |
| `collection_roles.php` | 13 | 4 | C, M, P | Role arguments bind to declared parameters. Standard grants, sparse construction and sparse traversal verify distinct signatures and private storage. |
| `destination.php` | 6 | 0 | C, P | Optional fresh append requires a terminal nonescaping field sequence and a matching prepared revision. |
| `element_contract.php` | 30 | 6 | C, P, A | Binder-relative demands distinguish header, key, slot, range, active write and snapshot staging. Fixed words and callbacks preserve their private calling convention. |
| `element_provider.php` | 23 | 5 | P, M, I | Distinct borrow, snapshot, projected product, compact owner and range grants. Staged reset distinguishes shared callbacks, text products, weak caches and ordinary defaults. |
| `enums.php` | 3 | 0 | S, C, M | Nominal case lookup, watched constants, literal extrema and generated compact storage. Explicit widths remain distinct from default int. |
| `functions.php` | 14 | 0 | C, P, A | Recursive reset and declaration preparation, default parameters, reference origins, boxed dispatch, segment and cooperative frame admission. |
| `generics.php` | 84 | 2 | C, M, P, A | Promise closure, exact substitution, provider lookup, demand-driven specialization, publication and retirement. Integer width and table policy use physical helpers. |
| `imports.php` | 2 | 0 | S, C, M | Recheck all import kinds, user collisions, module availability and registered aliases after publication. |
| `incremental.php` | 2 | 0 | C | Pending body and weak-provider work, dependency validation, requested implementations and dirty-source settlement. |
| `iteration_observation.php` | 9 | 0 | C, P | Sparse key and lexical value borrows require stable scalar operations. Unknown calls, aliases and escapes stop the proof. |
| `literals.php` | 11 | 0 | S, C, M | Global integer boundaries, constant-table syntax, deterministic cycles, member visibility and watched inheritance. |
| `methods.php` | 9 | 0 | C, P, A | Variance and override obligations, abstract hooks, forwarding and separate virtual-slot transport checks. Weak maps remain subject to dispatch checks. |
| `mt_provisioning.php` | 5 | 4 | C, M, P, A | Named and inline worker launches, published or caller-segment grants, explicit bounds and native borrow identity. |
| `mt_safety.php` | 11 | 0 | C, P | Worker graph isolation and UI confinement, scalar transfer, borrowed text reads and sorted diagnostics. |
| `mt_traversal.php` | 1 | 0 | S, C | Explicit executable children limit worker inspection to audited syntax. |
| `object_access.php` | 2 | 0 | C | Two watched ancestry chains, union tests, final-class exclusions and polymorphic checks. |
| `prepare.php` | 206 | 32 | S, C, M, P, A | Source-order statements, guard joins, take and move, places, calls and borrows, collection scans, suspension, encoding, decoding and SDK binding. See detailed findings below. |
| `program.php` | 9 | 3 | C, P, A | Settle layouts and signatures before bodies. Republish late-bound and shared demands, propagate receiver ownership and validate archive endpoints. |
| `readonly.php` | 9 | 0 | C | Readonly, private setters and fresh constructor states follow stored values to the first reference boundary. |
| `record_projection.php` | 37 | 1 | C, P, A | Ordered places, path and sparse projections, frame limits, provider forwarding, concrete availability and installed conventions. Initialization is a single result-owner query. |
| `reflection.php` | 7 | 0 | C, M | Registration, field order and exact literal identity. Attribute names use source grammar. |
| `selector.php` | 6 | 0 | S, C, P | Finite wildcard expansion, public field traversal in declaration order, native sequences or explicitly projected standard vectors. |
| `shared_generics.php` | 28 | 2 | C, P, A | Ordered projections and dynamic scratch, staged copies, per-use relay, recursive closure, visibility budgets and caller invalidation. |
| `strings.php` | 2 | 0 | S | Exact string bytes, escaped delimiters and syntax-specific interpolation without host interpretation. |
| `structures.php` | 22 | 0 | C, I, A | Label bytes, exit bounds, completion flags and revision-checked handles. Pending work survives failures through output publication. |
| `transfer.php` | 8 | 0 | C, P | Terminal identity transfer for private locals, by-value parameters and heap buffers requires absence of other observed uses. |

## Decisions and evidence

- The parser shares reserved-name recognition between records and enums. Generic interface syntax passes directly to role validation. Repository searches found no callers of `ast_dispatch_clause::case_labels()` or `boxed_key_site::index_operand()`. Removed both interfaces and the five unused implementations. Switch, match, computed member and index syntax still own their original children. The prior review reserved `Reflection_Preparation::require_one()` for a public API decision. It remains separate from physical preparation.
- The AST records a result observation. Its only C++ formatter now lives in `Native_Carrier_Recipes::comparison_operand()`. Collection reset selection moved to `Element_Provider::collection_reset()`. The registry template always emits the five reset switches, and the renderer supplies false for absent grants. Weak caches may expose stored handles to reset while ordinary projection still excludes them.
- Record projections use `Physical_Storage::binding_position()` and `fixed_provider()` for both directions of the correspondence. Result initialization is queried through `initializes_owner()`. Generic equality consumes the physical integer stride for a dense scalar. Layout policy supplies the table name directly. The shared convention still carries ordered projections, staging, budgets and callee demands for invalidation.
- In `prepare.php`, checked the initial body state, every statement and expression branch, control-flow joins, lazy operands, capture and alias effects, reference invalidation, callback and operator selection, SDK calls and schema walks. Indexed writes retain the original receiver and reuse prepared keys. Writable iteration still protects aliasing parameters. The integer counter path still checks storage, projection, shape and an inert fallback. Source constructors, declaration defaults and lexical captures retain separate copy and cleanup checks.
- The generated transport catalog now distinguishes source-only and installed sparse arguments, reserved nullable owners, cooperative parameters and generator read and pin permissions. These rows supplement verified origins, active layouts and operation roles. Generator primitive frame restrictions and the cooperative result grants remain independent. Worker parameter and launch checks share the segment key contract. Compact relocation, liveness and control-group probes use the common header predicate. Heap append and terminal delivery can use a wide header, so those checks exclude only inline storage.
- The installed JSON and direct callback vector checks compare canonical authored elements. Runtime archive keys, supported export counts, role-specific labels, reader schemas, worker borrow symbols, private hash methods and special callback slots remain explicit provider contracts. The common export verifier checks exact parameter order, names, result and both reference masks for each supplied arity. A temporary archive probe exercised the two date and strtotime arities, regex test and span output and 18 ordered rule exports. It rejected altered masks, labels and input types. This probe caught reversed helper arguments in the ordered rules during refactoring. The corrected probe passed.
- Focused local PHP checks passed for enums, match conditions, comparisons, carrier participation, mixed carrier equality, iterators, indexed compounds and updates, physical roles, qualification, descriptors, integers, symbolic projections and the indexed and symbolic incremental tests. The qualification test distinguishes source and installed sparse shapes, nominal lookalikes, nullable reservations, cooperative parameters and generator pins. The PHP writing check and whitespace check passed on edited files. Native suites, matched timings and final integration are tracked separately in the P10 ledger.
