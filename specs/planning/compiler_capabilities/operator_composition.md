# Composition 2.2 — Operator capabilities and generic constraints

Doc Status: planning

Audit of `889508dbe` on 2026-12-18, following [OD1–OD8](operator_discovery.md). The design below is proposed for discussion. The [generic contract](../../type_use_modifiers.md), [evaluation rules](../../expression_evaluation.md) and [transfer rules](../../metaprogramming_contract.md) remain in force.

## Current pipeline

| Stage | What exists | Boundary |
|---|---|---|
| Parsing | [PHS named functions](../../../compiler/03_parse/parser.php#L1104) and [shared where parser](../../../compiler/03_parse/structs.php#L192) use one ordered mask per binder. | One or two free function binders, one method binder on a generic data struct. All require constraints. The parser singles out the equality-only mask. |
| Binding | [Generic_Capabilities](../../../compiler/04_analyze/prepare/generics.php#L267) recognizes Copyable, Movable, DefaultConstructible and Equatable. [Free calls](../../../compiler/04_analyze/prepare/prepare.php#L4323), [records](../../../compiler/types/resolution.php#L431) and [methods](../../../compiler/types/struct.php#L845) use the same argument check. | These are compiler-recognized names in the where clause. A user type of the same name supplies no evidence. The flags are documented as uint8. |
| Symbolic preparation | [generic_parameter_type](../../../compiler/04_analyze/prepare/generics.php#L7) exposes promised lifetime facts and one binary rule. | Only strict identity between occurrences of the same binder returns bool. A generic record storing T does not acquire T's operators automatically. |
| Concrete preparation | [Shared calculation](../../../compiler/types/definition.php#L1331), [enum preparation](../../../compiler/types/enum.php#L143), [carrier comparison](../../../compiler/types/carrier.php#L357), [shared identity](../../../compiler/types/struct.php#L1140) and [promotion generation](../../../tools/api_generator/php/compiler_families.php) provide reusable evidence. | Direct results alone miss contextual checks, state observation and projection. Public operator bundles have no common declaration connecting symbolic results to these concrete checks. |
| Specialization and emission | [Generic instances](../../../compiler/04_analyze/prepare/generics.php#L105) are interned by family and canonical arguments. Symbolic callers do not demand emitted bodies. Concrete bodies are prepared with substituted types. | Still one implementation per demanded argument tuple. Operator constraints can share semantic rules without deciding a future physical ABI. [Runtime calls](../../../compiler/04_analyze/prepare/prepare.php#L4136) have separate selection including JSON decoding. |

## Focused evidence

Temporary local PHP 8.5 PHS modules, checked through Program_Frontend preparation. No native execution is claimed for this audit. Tested declarations both without calls and with concrete uses.

- Equatable alone fails parsing even for two const reference parameters. The diagnostic asks for Copyable. Movable plus Equatable and DefaultConstructible plus Equatable each succeeded with int, by value and by const reference. Copyable alone supplies no equality. A struct named Equatable failed the Equatable check.
- Under Copyable plus Equatable, `$a === $b` and `!($a === $b)` succeed. Direct `!==`, loose equality, ordering, arithmetic, shifts, concatenation, truth, coalescing, compound addition and increment fail on T. Combining two strict comparisons with logical and works because the intermediate result is bool. Ordinary copy assignment succeeds. Addable is unknown.
- Forwarding to a constrained function through explicit or inferred arguments succeeds with the required promises and fails without Equatable, even for an outer int call. A and B independently promising equality cannot compare to each other even when instantiated with two ints. This preserves declaration-local reasoning.
- Substituting ?int for T through a forwarding function works. Writing ?U in a generic parameter or result<T> in a return signature encountered unavailable runtime specialization before concrete substitution. Pair<int> with an Equatable member does not get structural equality.
- A separate 288-expression sample used two value parameters of each type, inferred expression locals and writable parameters for updates. Types were int, int8, byte, int16, uint32, float, bool, string, integer enum, ?int, ?string, struct, class, shared, unique, weak, mixed and dynamic. Operators were `=== !== == < <=> + - * / % ** & << . += ++`. Representative observations follow. A dash means rejected in this context.

| T | Strict pair | Less than | Three-way | Addition | Power | Concatenation | Add-assign |
|---|---|---|---|---|---|---|---|
| int | bool | bool | int | int | int | — | yes |
| byte, int8, int16, uint32 | bool | bool | int | T | int | — | yes |
| float | bool | bool | int | float | float | — | yes |
| bool | bool | — | — | — | — | — | — |
| string | bool | bool | int | — | — | string | — |
| Integer enum | bool | bool | int | — | — | — | — |
| ?int | bool | bool | int | int | int | — | yes |
| ?string | bool | bool | int | — | — | string | — |
| Implicit and explicit shared handles | bool | — | — | — | — | — | — |
| Plain struct, unique and weak | — | — | — | — | — | — | — |
| mixed and dynamic | — | bool | — | T | T | T | yes |

A successful operation need not be closed over T. A matching result does not guarantee a numeric domain either. Boxed addition can return the box with runtime kind checks. Nullable ordering can fail on absence while strict equality observes it. Float comparison admits unordered values. Neither a total order nor an algebraic law follows from a spelling.

## Proposed decisions

1. Allow operator constraints independently. Require evidence for each copy, move, initialization and replacement where it is used. Retain the requirement that every binder has a constraint for this pass. Keep implicit borrowing out.
2. Keep Equatable strict. Admit both strict spellings by defining inequality as the complement of the same whole-value observation with single evaluation. Verify ordinary and symbolic agreement including NaN and absent values. Loose equality remains separate.
3. Describe promises by operand roles, result role and observation. Start with same-binder inputs and results T, bool or int. Share one definition between symbolic preparation, concrete validation and forwarding. Resolve compiler operator identities through existing generated metadata. Avoid per-type lists and a second catalog of legal concrete pairs.
4. Compose named groups from those requirements. A first arithmetic pilot could use Addable for T + T returning T. A larger arithmetic group must entail Addable when forwarded. Keep power, shifts, concatenation and mutation independent. Decide whether boxed runtime dispatch can fulfill this operational promise. A numeric domain would be a separate restriction.
5. Keep ordering predicates separate from three-way comparison, strict equality and total ordering. Decide whether checked projection is an acceptable implementation of a declared operation. Preserve checked failures and short-circuiting. Whole-value equality always observes the carrier itself.
6. Do not infer cross-binder operations, destination conversions, default values, assignment or ownership from operator support. Defer associated result types, symbolic wrapper formation, imported declaration syntax, user operator definitions and physical sharing to their own reviews.
7. Keep compact interned requirements per declaration. Check the existing uint8 assumption before increasing the vocabulary. Avoid attaching tables to expressions. Preserve incremental dependencies on the declaration and on concrete operator providers. Recheck failed substitutions and recovery.

## Candidate implementation sequence

| Slice | Work after agreement |
|---|---|
| OC1 | Specify approved semantics and retain independent positive and negative probes for the current boundaries. |
| OC2 | Separate operator-only constraints from lifetime constraints and correct diagnostics. |
| OC3 | Define a shared symbolic and concrete requirement for strict equality and its complement. |
| OC4 | Prove closure with a same-type addition pilot and direct, promoted, boxed and nullable controls. |
| OC5 | Exercise group implication, forwarding, independent binders, records and methods. Validate diagnostics at declaration and substitution. |
| OC6 | Verify incremental edits and recovery, both native targets, compiler costs and dispatch counts. Review before publishing more groups. |

Do not treat OC4 as approved syntax. The immediate decision is whether a generic constraint promises an available operation with a specified result, or additionally promises a restricted domain or stronger behavioral laws.
