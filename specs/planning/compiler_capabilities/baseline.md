# Simple C++ v0.2 compiler conformance baseline

Doc Status: planning

[Program progress](progress.md) · [Folder guide](README.md)

Source snapshot `v0.2/develop-php` at `3f648f945`. This is a proposed definition of conformance and an initial source inventory. The linked contracts govern existing language behavior. The [earlier metadata audit](../compiler_metadata_audit.md) and [type-knowledge debt](../compiler_type_knowledge_debt.md) supply leads for the branch audit.

## What correct means

**Metadata drives the catalog of built-in types, casts, and operators.** When a policy can be expressed using an existing strategy, the metadata change and regeneration govern it end to end. A new primitive, grammar construct, or evaluation mechanism can require handwritten implementation. A second list that independently grants the same capabilities is a deviation, including when that list lives in the generator. A generator check is justified when it states a real strategy or ABI constraint, or verifies a reference against its authoritative owner.

The [language contracts](../../spec_map.md) define source meaning. The [API generator](../../../tools/api_generator/README.md) validates and expands authored recipes against publication requests and native target facts. The compiler consumes generated definitions and dispatch. Common preparation decides each source occurrence's admission, canonical type, required conversions and result, and records the relevant facts. Lowering uses those facts to emit code and preserves single evaluation, value and receiver lifetime, short-circuiting, and required effects in order. Native helpers implement shared algorithms and value-dependent checks. Clang establishes target and generated-code behavior. [Generated lowering](../../../compiler/docs/generated_lowering.md) · [Evaluation contract](../../expression_evaluation.md)

| Requirement | Acceptance criterion |
|---|---|
| Built-in types | A canonical registration supplies source aliases, family or capabilities, module availability, representation and binding wherever applicable. Alias lookup, literal registration, declaration admission and selected generic specializations derive from the owning declarations. Application-defined records and enums obtain identity from source and symbol publication. Their storage and operation choices can consume metadata capabilities. |
| Casts and conversions | A rule supplies the permitted direction, source context, result and named strategy. Preparation distinguishes a written cast, a typed destination, assignment, inference, promotion and compound write-back where the contract distinguishes them. Literal folding, checked runtime conversion, and lowering agree on admission and results. Exact identity and declaration-dependent relationships such as upcasts may use common rules over resolved types. |
| Operators | An operator or family rule supplies the eligible operand domains, result, promotion, compound eligibility and write-back, plus the required semantic or lowering strategy and any binding. Syntax maps each spelling and fixity to a semantic operation. Common preparation applies its rule. Structural operations can select a handwritten strategy when they depend on program structure, ownership or control flow. |
| Operator grouping | Declare semantically uniform operator sets once. Split groups where the allowed operands, result, checks, evaluation behavior or write-back differ. Concrete generated handlers and per-implementation ABI bindings are expected. Audit any per-type binding list for repeated admission policy. |
| Type grouping | Derive participation from representation facts, family membership or capabilities that express the actual eligibility rule. Use explicit members or exceptions where a contract gives specific types different behavior. Resolve overlapping rules unambiguously, with precedence only where a contract requires it. |
| Flavor support | One language has C++, PHP, JS and Python syntax flavors selected per source file. Each flavor owns spelling, precedence, grammar and syntax intent. Equivalent operations converge on common semantics, including across file boundaries. A source-visible difference such as Python true division maps to its own operation. Record implemented coverage per flavor and track composed project profiles as a separate policy feature under the frontend contract. |
| Compiler multithreading | The native compiler must demonstrably overlap independent compiler jobs. One writer owns a source context in a phase, foreign readers see published declarations or settled contracts, and joins protect dependent phases and generation retirement. PHP bootstrap execution is deliberately sequential. Its audit asks whether ownership and publication boundaries support the native schedule. |

[Type contract](../../../compiler/docs/types.md) · [Scalar contract](../../compiler_scalars_v0_2.md) · [Flavor contract](../../compiler_frontends.md) · [PHP execution](../../../compiler/docs/execution.md) · [Native ownership plan](../two_traversal_preparation.md)

## Cast grouping to evaluate

The numeric path already expands directed family pairs in `compiler.conversion_families`. For integer-to-integer conversions, generation uses the full source and destination ranges to select lossless widening or a checked conversion. A cast group is a good fit when its members share direction, source-context permissions and conversion semantics, and the per-member checks can be derived from representation facts. Operator-driven promotion and compound write-back retain their own permissions.

Audit text formatters and parsers, carrier extraction and wrapping, boxed conversions, and nominal conversions separately. Check whether each can reuse a direction and context rule or a named strategy. For carriers, payload availability and error or sentinel behavior belong in the rule. For boxed values, tag checks and payload restrictions belong in the rule. Nominal conversion eligibility comes from the resolved declaration relationship. Preserve concrete exceptions where checks, failure behavior, or meaning differ. [Family conversions](../../../compiler/docs/family_conversions.md) · [Generator family expansion](../../../tools/api_generator/php/compiler_families.php) · [Conversion planning](../../../tools/api_generator/php/compiler_plans.php)

## Initial inventory on this branch

| Area | Authored input or owner | What to trace |
|---|---|---|
| Canonical built-ins, aliases and availability | `types`, `source_types`, `aliases`, `compiler.value_types`, `compiler.modules`, `scalar_providers`, `submodules` and `type_exports` in runtime metadata | Type-plan normalization, flavor lookup, registration, native aliases, module activation and disabled-provider rejection. |
| Representations and declaration capabilities | Runtime type/layout policies, native target facts, compiler declaration and literal fields, family provider contracts | Storage, copy/default reset, literal dispatch, source declaration contexts and limits. Separate target measurements from source policy. |
| Scalar operators and conversions | `compiler.integer_operators`, `mixed_numeric_operators`, `conversion_families`, `division`, `comparisons`, `strict_identity`, `three_way`, `power`, `concatenation`, runtime `operations`, `scalar_casts` and `checked_conversions` | Group expansion, exact permissions, promotion, signedness and range checks, constant/runtime agreement, compound write-back and native bindings. |
| Collections, carriers and boxed values | `vector`, `hash`, `carriers` and `boxed` recipes and the publication request | Specialization and alias families, available methods, initialization, indexing, traversal, transfer, payload operations, equality, transforms and runtime ABI. |
| Conditions, output and native bindings | `compiler.conditions`, `output`, `php_scalar_output`, `runtime_bindings`, `lowering_strategies`, `entry`, and compiler-facing built-in admission data | Conditions, predicates, built-in admission, headers and symbols, entry/exit binding, capability and operation-local safety. |
| Runtime API and source exposure | Default `publication.json` and domain catalogs under `runtime/metadata/` | Functions, aliases, overloads, parameter modes/defaults, constants, types and binding exposure across numeric, JSON, regex, filesystem, datetime, I/O, process, curl, FastCGI, mysqli, UI and Webview. Trace publication switches for structural codecs, async frames and MT runtime segments as runtime features. |
| Project-selected features | Module and source manifests, registered expression providers, and native selector catalogs | Per-file flavor, source inventory, module dependencies and optional features. Configuration selects inputs and providers. The compiler and runtime catalogs own their published capabilities. |

[Runtime metadata](../../../runtime/metadata/runtime.json) · [Default publication](../../../runtime/metadata/publication.json) · [Runtime bindings](../../../compiler/docs/runtime_bindings.md) · [Modules](../../../compiler/docs/modules.md) · [Expression providers](../../expression_providers.md) · [Native selector writers](../../selector_writers.md)

Three useful starting points follow directly from the source. Integer operations and mixed numeric operations already have grouped expansion. The integer compound policy still lists concrete types, and some bindings list each width. Check whether those lists express intentional limits, ABI details, or the same family policy again. Mixed true division has a special `int64`/`float64` pair in `compilerMixedNumericOperations()`. Trace it to the contract before classifying it. Strategies in conversion planning impose algorithm and runtime-policy constraints. A mutation probe can show where such checks express a true constraint and where a second list blocks a supported change. [Family expansion](../../../tools/api_generator/php/compiler_families.php) · [Compiler plans](../../../tools/api_generator/php/compiler_plans.php)

## Audit order and evidence

1. **Types, then casts and operators.** Trace one ordinary case and one boundary per family from the owning contract and input through generator planning, generated registration or dispatch, shared preparation, lowering and runtime. Include an absent provider, a rejected cast or operand pair, an effectful expression and a required checked conversion. Inspect handwritten PHP, generator code and templates, including fixed lists that could silently filter a metadata rule. Inspect the PHS generator projection and mirror where the shared contract applies.
2. **Test ownership by changing one input in a temporary copy.** Add or remove a supported alias, change one cast context, and remove an operator from a group. Record the generated delta and source-level effect. Test an invalid reference or incompatible strategy as well. Any accepted change should affect only the intended cases. A freshness check establishes reproducibility. A source fixture establishes which rule actually runs.
3. **Check flavors and incremental behavior.** Use equivalent cpp/php/js/python fixtures where the operation exists, a mixed-flavor call or type use, and a syntax-specific case where semantics differ by design. For each audited change, compare resident and fresh results across an affecting edit, deletion or error, and recovery. Verify stable identities, affected-body invalidation and selective output where relevant.
4. **Audit compiler phase ownership and native readiness.** Trace source-local frontend → join → symbol publication → declaration relationships and settled contracts → join → body preparation → join → private lowering → join → output publication. Record owners, mutable writes, foreign reads, readiness, error handling, and generation retirement at each boundary. For the native implementation require observed overlap among compiler jobs and equivalent diagnostics and output across serial, multiworker and perturbed execution orders, including failure/recovery and incremental replacement. Parallel Clang/Ninja builds and generated programs that launch workers exercise different systems.
5. **Record findings before corrections.** For each rule record the relevant contract, metadata owner, generator and compiler consumers, flavor scope, source or test evidence, and status. Use *conforms*, *redundant policy*, *missing or ignored metadata*, *intentional specialization*, *implementation gap*, or *unverified*. Choose correction slices after reviewing findings. Run focused checks locally and use dev002 for the full suite, large matrices and sustained measurements under the repository validation rules.

[Generator mutation tests](../../../tools/api_generator/tests/compiler.php) · [Incremental equivalence](../../../compiler/docs/incremental_equivalence.md) · [Native ownership and verification](../two_traversal_preparation.md) · [PHS mirror tracking](../../../compiler-scpp/specs/planning/upstream_sync.md)

## Worked example — mixed PHP-flavor addition

For `$a = 10; $b = 12.5; echo $a + $b;`, parsing creates a binary node with the
semantic operator `add`. Preparation resolves the operands once each. The integer
and floating group authorizes this pair for `add`, selects `float64` execution
and result, and attaches `numeric_floating` to the left operand and identity to
the right. The PHP bootstrap consumes generated handlers in this path.
[Parser](../../../compiler/03_parse/parser.php#L1595) · [Preparation](../../../compiler/04_analyze/prepare/prepare.php#L2479) · [Family expansion](../../../tools/api_generator/php/compiler_families.php#L6)

The generator currently expands the family rule into promotion rows and emits
concrete right-type tests into each participating left type's preparation method.
Lowering uses the settled operand conversions, but still recognizes the numeric
path and its private IR transport by type identity. It builds a native adapter for
the operation, with `static_cast<scpp::float64>(left) + right` inside. The emitted
C++ for this example also moves the floating value through an integer bit
representation between adapters. This exposes two separate simplification targets:
how preparation selects a rule and how lowering represents the selected operation.
[Promotion generation](../../../tools/api_generator/php/render_compiler.php#L1560) · [Numeric lowering](../../../compiler/05_backend/lowering/numeric.php#L365)

The proposed direction is a shared rule for the eager arithmetic family over
generated operand capabilities. For example, the mixed rule combines an integer
domain with a floating domain, admits the operators in the mixed arithmetic group,
and converts the integer operand using the approved rounding strategy. Preparation
should settle execution and result types, operand conversions, and a reusable
operation strategy or binding. Reuse existing AST facts. Add a shared strategy
reference only where it removes real redispatch. Lowering should use that selection
and the applicable storage or transport capability without resolving the source
operand combination again. Keep type-specific representation, runtime bindings,
and nominal identity wherever they affect semantics or ABI.

A general `supports_math` flag would be too coarse. Floating remainder is excluded
from this group, division has a checked binding, and bool's numeric conversions
do not grant arithmetic promotion. Treat arithmetic admission, available conversion
strategies, and lowering representation as distinct capabilities. The first possible
slice is eager mixed numeric arithmetic. Verify both operand orders, unsupported
pairs, integer-to-float rounding, divide-by-zero behavior, and single evaluation
in the required order. Any work on emitting a shorter expression also needs to
show that operand effects and failures remain correctly sequenced.

The exact example passed preparation, emitted C++, and printed `22.5` when
compiled with Clang `-O0` and linked against the local runtime archive. Reversing
the operands moved the conversion to the right. The preparation probes rejected
mixed floating remainder and `true + 12.5`.

## Initial local observations

The focused frontend and cast checks passed after regeneration brought local compiler artifacts up to date. The compiler-lowering generator check passed with 18 `Undefined array key "uint64"` warnings in the text-helper binding renderer. Trace the core-only fixture and its publication inputs before classifying that warning. These checks cover selected behavior on the bootstrap and generator. Native compiler concurrency and the wider conformance criteria remain unverified. [Generator fixture](../../../tools/api_generator/tests/compiler.php) · [Text-helper binding renderer](../../../tools/api_generator/php/text_helpers.php)
