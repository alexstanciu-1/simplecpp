# PHS expected capability inventory

Doc Status: planning

[Scope and sizing](phs_matrix_sizing.md) · [Implementation inventory](phs_implementation_inventory.md) · [Existing audit](README.md)

This is the seed inventory for PHP-flavor source conformance on v0.2. Each row has an expected rule family, owning contracts, stage participation, and a reason to split cases. Stage letters state expected audit participation. They do not assert that the compiler already implements the rule or that every example partition is admitted. Resolve exact membership in the cited contract before filling a cell. A feature boundary that the contract defers remains an expected rejection or an open decision according to that contract.

**G** metadata and generation · **P** parse · **S** symbol collection and publication · **A** semantic preparation · **L** shared lowering · **E** emission. A stage letter means the row has at least one decision or observable handoff to check there. Reuse an existing owning row when the only contribution is a reference to another group's rule. For example, numeric addition uses resolved names but publishes no symbol of its own.

**Capabilities** in this inventory describe source behavior or a required compiler handoff, even if an interface or metadata field represents only part of it. **Traits** are tested in two ways. Authored PHS traits have source-language composition and member rules under D05–D08. Compiler implementation traits are exercised by witness cases involving their provider contracts, shared behavior, and fallback boundaries. See the [declaration and hook index](phs_implementation_inventory.md).

## Types and values

[Scalar contract](../../compiler_scalars_v0_2.md) · [Numeric activation](../../numeric_module.md) · [Compact layouts and enums](../../compact_layout_types.md) · [Type modifiers](../../type_use_modifiers.md) · [Values](../../values_slice.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| T01 | Canonical builtin identity and availability | GPSALE | core versus optional, missing provider, nominal versus canonical |
| T02 | Aliases and type spelling | GPSA | canonical and alias, exact identity across alias, reserved name |
| T03 | Scalar literals and value domains | GPALE | null, boolean, decimal/prefixed integer, floating, binary string, malformed and out-of-range |
| T04 | Literal constants and named constants | GPSALE | value type, constant evaluation, imported/global read, module constant, overflow |
| T05 | Native representation and ABI | GALE | width, signedness, alignment, inline and handle transport, target qualification |
| T06 | Void and nonreturning contracts | GPSALE | no value, ordinary continuation, never, throw and unwind, cross-file signature |
| T07 | Nominal record families | GPSALE | inline struct, class owner, interface view, abstract/final, default layout |
| T08 | Backed and payload enums | GPSALE | inferred and fixed backing, aliases, string backing, payload/nullary variants, unavailable payload |
| T09 | Generic applications and constraints | GPSALE | arity, nested argument, family provider, declared constraint support, unsupported application |
| T10 | Carrier and boxed families | GPSALE | nullable, result, sentinel, mixed, dynamic, nominal or runtime payload |
| T11 | Published resource and compiler-native types | GPSALE | resource/module gate, owner/handle transport, explicit operation grants, extents |
| T12 | Type-use modifiers and reference forms | GPSALE | readonly, const, borrowed/reference modes, nullability and occurrence validity |

## Operators and conversion

[Scalar contract](../../compiler_scalars_v0_2.md) · [Expression evaluation](../../expression_evaluation.md) · [Conditions](../../conditional_statements_v0_2.md) · [Checked conversions](../../checked_conversions.md) · [Carrier uses](../../carrier_slice.md) · [Boxing](../../boxed_slice.md) · [String interpolation](../../string_interpolation.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| O01 | Binary arithmetic and promotion | GPALE | same and mixed integer, floating, float/integer each order, rejected pairs, zero divisors |
| O02 | Power and remainder | GPALE | exact power operand domain, signed/unsigned remainder, overflow and zero failure |
| O03 | Bitwise and shifts | GPALE | width/sign, promoted result or left result, invalid count and unsupported domains |
| O04 | Unary signs and complement | GPALE | preservation, declared width and signed zero, carrier/box intersection |
| O05 | Ordinary equality and ordering | GPALE | exact integral, promoted numeric, bytewise text, null and bool bounds, managed peer |
| O06 | Strict identity and three-way comparison | GPALE | canonical identity, float NaN, mixed order, null and owner identity |
| O07 | Truthiness and lazy logic | GPALE | per-family condition capability, lazy branches, eager xor, rejection |
| O08 | Coalescing, ternary and conditional writes | GPALE | absence, present false/zero, branches, missing slot, throw arm |
| O09 | Concatenation and text interpolation | GPALE | exact byte strings, formatter contexts, literal-key and chained sites, failure |
| O10 | Compound write-back and updates | GPALE | integer/floating/text/boxed groups, prefix/postfix position, checked write-back, local/member/index |
| O11 | Index, membership and cardinality | GPALE | read/replace/insert/presence distinctions, call form vs syntax, receiver role |
| C01 | Conversion intent and exact storage | GPALE | written cast, typed initializer, ordinary assignment, default, argument, return, reference and inference |
| C02 | Numeric representation conversion | GALE | widening/narrowing, signedness, bool, range, rounding, constant and runtime |
| C03 | Text conversion | GPALE | format versus parse, source context, byte exactness, nonfinite and malformed input |
| C04 | Metadata-selected operand and write-back conversion | GALE | operator-local scope, result/storage disagreement, checked write-back |
| C05 | Carrier construction, extraction and conversion | GPALE | present/absent/error/sentinel, compatible payload, wrapper or extraction context, propagation |
| C06 | Boxing, unboxing and box crossings | GPALE | destination family, scalar kind, exact/checked/unsupported, container and record projection |
| C07 | Nominal and ownership conversions | PSALE | upcast, checked cast or test, interface view, move ownership, failure and emptiness |

## Storage, ownership and access

[Scalar and assignment contract](../../compiler_scalars_v0_2.md) · [Ownership](../../ownership_slice.md) · [Native reference safety](../../native_reference_safety.md) · [Globals and namespaces](../../namespaces_v0_2.md) · [Static members](../../static_members_v0_2.md) · [Data initialization](../../data_initialization.md) · [Destructors](../../destructors_v0_2.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| S01 | Local and parameter storage | GPSALE | explicit/inferred, first write, moved/invalid state, initialized and mutable |
| S02 | Globals, constants, static storage and query operators | GPSALE | namespace/import, literal-only rules, stable identity, init/teardown, layout queries |
| S03 | Instance fields and default initialization | GPSALE | inheritance, field type and access, constructor-only writes, readonly and ordinary defaults |
| S04 | Object and record construction | PSALE | inline/managed, data constructor, explicit/named inputs, base construction, partial failure |
| S05 | Copy, move, reset and replacement | PALE | trivial/managed/shared/unique/weak values, alias conflict, moved-from state |
| S06 | Borrows, references and stable selection | PALE | read/write, receiver retention, alias/escape, across suspension, recover after mutation |
| S07 | Nullable/weak/shared owner state | GPALE | required/optional, alias/empty, upcast, weak lock/expiration, identity |
| S08 | Destruction and cleanup | PSALE | scope exits, construction failure, members/base order, custom cleanup, failed write |
| S09 | Place and publication lifetime | GPALE | local, temporary, index, static, borrow, value return and destination write |
| S10 | Composite assignment and aliasing | PSALE | chained assignment, eligible target modes, partial failure, RHS evaluated once |

## Collections, text and structured data

[Vectors](../../vector_slice.md) · [Hashes](../../hash_slice.md) · [Array semantics](../../array_semantics.md) · [Traversal](../../collection_traversal.md) · [String](../../string_slice.md) · [Boxed values](../../boxed_slice.md) · [Output](../../output_v0_2.md) · [JSON](../../json_module.md) · [Selectors](../../selector_writers.md) · [Cardinality and presence](../../count_empty_isset_contract.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| K01 | Specialization and concrete storage | GPSALE | vector/hash/fixed arrays/segments, key and element grants, publication, nested layout |
| K02 | Empty, populated and filled construction | GPALE | ordered list/keyed contributors, spreads where admitted, repeated/default value, duplicate keys |
| K03 | Indexed read and slot access | GPALE | value copy, readonly loan, mutable replacement, fixed/offset, multi-level selection |
| K04 | Key and index admission | GPALE | valid/out-of-range index, exact key domain, hashing/equality, byte/string/identity variants |
| K05 | Presence and nullable or keyed lookup | GPALE | present zero/false, absent and null, key lookup, branch-only borrow |
| K06 | Inserting versus replacement writes | GPALE | checked existing slot, create when admitted, conditional store, post-effect reselection |
| K07 | Append and growth | GPALE | indexed target, implicit integer key and exhaustion, relocation, resize/reserve/capacity |
| K08 | Removal, clear and count | GPALE | size policy, live entries, insertion order, empty and missing slot |
| K09 | Readonly/keyed/writable traversal | GPSALE | cursor and output form, by-value and reference, removal/updates, iteration bindings |
| K10 | Map/filter and result construction | GPALE | sequence/keyed/boxed route, callback ABI, preserved or transformed results, effect order |
| K11 | String and byte storage operations | GPALE | owning bytes, byte read/write, scoped bytes, split/join and null/empty distinction |
| K12 | Mixed and dynamic collection shapes | GPALE | list/keyed/tuple when admitted, tag policy, scalar vs container, copy vs identity, key normalization |
| K13 | Stringable, builders, interpolation and output | GPSALE | interface method versus generated formatter, output strategy, supported scalar kinds |
| K14 | Structural JSON and record schema | GPSALE | read/write leaf capability, nested records and arrays, defaults/errors, result ownership |
| K15 | Selectors and typed provider projections | GPSALE | catalog eligibility, writer/pull reader capability, module enablement and bound schema |
| K16 | Position index and segment roles | GPALE | source type, read/write segment, extent and lifetime, task transport |

## Calls and bindings

[Entry, signatures and calls](../../compiler_entry_v0_2.md) · [Methods](../../instance_methods_v0_2.md) · [Closures](../../language/closures.md) · [Static members](../../static_members_v0_2.md) · [Runtime API summary](../../runtime_api_summary.md) · [Native reference safety](../../native_reference_safety.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| F01 | Free and qualified calls | GPSALE | declared/imported, overload absence/ambiguity, namespace/root normalization, enum case call |
| F02 | Static and instance calls | GPSALE | receiver shape and access, static syntax, interface, virtual and explicit ancestor dispatch |
| F03 | Constructors and initializer calls | GPSALE | overload/availability, data-generated signature, concrete generic target, factory/default |
| F04 | Callback and callable signatures | GPSALE | borrowed/owned, capture or method reference, pack, exact transport, invocations and result |
| F05 | Argument application and defaults | GPSALE | positional/named where admitted, omitted default, conversion, ordering, by-reference/value/move |
| F06 | Variadics and unpacking | GPSALE | typed pack, source and target restrictions, empty/multiple operands, lifetime and materialization |
| F07 | Return and result transport | GPSALE | void/never/value/reference, snapshot/borrow, failure, declaration/call agreement |
| F08 | Native builtins and general API resolution | GPSALE | PHS vs explicit general API, module/provider, arity/defaults/signature/receiver/aliases |
| F09 | Typed native bounds and adapters | GPSALE | exact inspection, writable output slots, conversion/ABI, provider and runtime error |
| F10 | Generic builtin calls and compile-time type arguments | GPSALE | target rule, schema, where a type marker occurs, call lowering ABI |

## Control, failures and concurrency

[Conditions](../../conditional_statements_v0_2.md) · [Match](../../match_v0_2.md) · [Loop contract](../../loop_statements_v0_2.md) · [Exceptions](../../exceptions_v0_2.md) · [Generators](../../generators_v0_2.md) · [Async](../../async_await.md) · [Joined workers and entry](../../compiler_entry_v0_2.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| B01 | Conditional blocks and branch-local declarations | PSALE | truth conversion, then/else effects, scope and initialized status |
| B02 | Switch and enum match | PSALE | selection, typed labels, duplicates/exhaustiveness, payload bindings and fallthrough policy |
| B03 | Loops, transfers and header clauses | PSALE | while/do/for/foreach, break/continue levels, loop-local scope and skipped update |
| B04 | Throw, rethrow, handlers and finally | PSALE | handler type/visibility, unwinding, explicit return through cleanup, prior effects |
| B05 | Generators and suspension | GPSALE | result shape, yield value/key, by-value capture, close/failure and cleanup |
| B06 | Async functions and await | GPSALE | awaitable result, retained slots and borrows, failures, async binding and frames |
| B07 | Joined workers and segment operations | GPSALE | grants, worker ranges/joins, result or error, staged publication and source effects |
| B08 | Dedicated early exits and process entry | PSALE | return contract, explicit versus implicit entry, normal/failure paths and output |

## Declarations, traits and project behavior

[Namespaces](../../namespaces_v0_2.md) · [Inheritance and traits](../../inheritance_v0_2.md) · [Frontend contract](../../compiler_frontends.md) · [Metaprogramming](../../metaprogramming_contract.md) · [Expression providers](../../expression_providers.md) · [Runtime headers](../../runtime_public_headers.md) · [Modules](../../../compiler/docs/modules.md) · [Incremental compiler ownership](../../../compiler/docs/incremental_executable.md)

| ID | Expected capability or rule family | Stages | Case partitions to trace |
|---|---|---|---|
| D01 | Namespaces, imports and canonical lookup | PSA | qualified/rooted/same scope, aliases, duplicate and unresolved diagnostics |
| D02 | Local collection and symbol publication | PSA | duplicate chains, one declaring scope, unresolved/tombstone, cross-file source visibility |
| D03 | Declaration and member relationships | PSALE | parent/interface/trait resolution, access rules, abstract/final and override validation |
| D04 | Generic record declarations and specialization | PSALE | declaration ownership, parameters/constraints, source-owned fields, specialization invalidation |
| D05 | Trait declaration and direct or nested use | PSALE | composition, missing target, duplicates, cycles, nested identity and consuming context |
| D06 | Trait concrete members and conflict resolution | PSALE | consumer precedence, private aliases, explicit override, visibility and distinct-body conflicts |
| D07 | Trait abstract requirements | PSALE | method signature and visibility, matching concrete/inherited implementation, error location |
| D08 | Trait constructors and default destructors | PSALE | default choice, selection restrictions, consumer/base initialization and cleanup ownership |
| D09 | Extensibility through interfaces and metaprogramming | PSALE | standard capability grants, interface methods and implementation relations, selected providers |
| D10 | Project/module feature selection and foreign availability | GPSALE | selected dependency, absent metadata/module, registration and publication boundaries |
| D11 | Registered source-expression providers | GPSALE | module-selected syntax, nesting/spans, settle/bind result, statements and compiler payload |
| D12 | Incremental readiness and dependency replacement | PSALE | affecting/no-op edit, deletion/error, retry, recovery/fresh equivalence, stable symbol joins |
| D13 | Compiler publication and native binding consistency | GSALE | generated grants, malformed input, active profiles, ABI, symbol availability, cleanup |

## Coverage boundaries

- Preserve spellings and grammatical negative cases for PHS. A PHS-compatible compiler hosting other syntax flavors does not require the other flavors to participate in this matrix.
- Inventory default, available optional providers, and a missing-provider control. Treat a full runtime API endpoint/overload audit as an additive provider matrix. Start with the catalogs and their contract summaries, including each distinct passing mode, selector, failure carrier, and ABI route. Count known aliases and profile changes as syntax or availability obligations.
- Use shape and required capability to partition authored records, enums, generic nesting, trait composition, and declared signatures. Each rule needs a proof for each distinct contract branch. Concrete programs can supply unbounded names, depth, and arity; use a fixed witness basis plus a recursive rule check.
- Preserve direct, adapter-based and unsupported backend paths as distinct cases. Reuse prior grouped fixtures after checking their exact contract and applicability. An emitter limitation stays visible when its required backend lacks a path.
