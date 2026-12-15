# PHS capability matrix sizing

Doc Status: planning

[Expected capability inventory](phs_expected_capabilities.md) · [Implementation inventory](phs_implementation_inventory.md) · [Existing capability audit](README.md)

The first pass identifies **87 rule families** for PHP-flavor source and **457 stage entries**. Planning for both C++ and LLVM expands this to **541 stage and backend entries** before case splits. The working allowance for a shared, representative matrix is **1,169–2,338 case-stage checks**. This is feasible as an audit split into existing owner areas. Exhaustively enumerating authored programs, generic applications, or runtime provider overloads is a different scale.

The source inventory is pinned to `16f2acb55` on `v0.2/develop-php`. Expected behavior comes from the language contracts indexed in the capability inventory. Current compiler interfaces, traits, generated strategies and fixtures locate implementation evidence. An absent path can therefore become a gap independently of the source inventory.

## Scope for the count

- **One source flavor.** PHS/PHP flavor on the active PHP compiler. Keep existing C++ and LLVM output paths as the two backend coverage columns. Useful prior evidence from another source flavor or the PHS compiler mirror stays a separate observation.
- **Whole language, by rule.** Count scalar and nominal types, operators, casts, storage, calls, collection behavior, control flow, specialization, authored traits, provider contracts, and incremental publication. Include optional feature families with one activated profile and one disabled boundary where availability affects admission. Cover provider interactions separately where two-module behavior changes a rule.
- **Runtime API protocols and capability families.** Cover how PHS resolves an API target, selects a signature, stages and converts arguments, handles a result and failure, and applies availability rules. A per-endpoint and per-overload sweep is a separate provider expansion with its own inputs and count.
- **Source-defined and recursive cases.** Count representative shapes and invariant checks. For example, an arbitrary number of layers in `vector<vector<T>>` is covered by the same immediate-element rule at every layer. Use a scalar leaf, a nontrivial payload, two nested levels, and a required negative or failure case where each path exercises a distinct obligation. Do the analogous split for trait diamonds, repeated use, cycles, and lexical/member roots.
- **Build and target scope.** Use the qualified native ABI for the selected target. A target variation becomes a new case when physical layout or behavior changes. For runtime regression runs, follow the repository's focused local and dev002 matrix rules.

## Expected size by stage

The group counts are stage participation flags from the contract inventory. A zero is a meaningful entry on an individual rule, such as no published symbols for built-in arithmetic. A group can have more participation in one stage than in another.

| Capability group | Rule families | Metadata / generation | Parse | Symbols | Preparation | Lowering | Emission |
|---|---:|---:|---:|---:|---:|---:|---:|
| Types and values | 12 | 12 | 11 | 10 | 12 | 11 | 11 |
| Operators and conversion | 18 | 17 | 16 | 1 | 18 | 18 | 18 |
| Storage, ownership and access | 10 | 5 | 10 | 6 | 10 | 10 | 10 |
| Collections, text and structured data | 16 | 16 | 16 | 5 | 16 | 16 | 16 |
| Calls and bindings | 10 | 10 | 10 | 10 | 10 | 10 | 10 |
| Control, failures and concurrency | 8 | 3 | 8 | 8 | 8 | 8 | 8 |
| Declarations, traits and project behavior | 13 | 3 | 12 | 13 | 13 | 11 | 11 |
| **Total** | **87** | **66** | **83** | **53** | **87** | **84** | **84** |

The initial allowance below estimates **case-stage checks**. A fixture can provide evidence for multiple cases and stages. The multipliers are an explicit planning assumption. A group can exceed its allowance if contract review finds more distinct behavior. The full matrix should replace the estimates with counts after splitting its rows.

| Stage | Two-dimensional view | Case allowance per entry | Estimated checks |
|---|---|---:|---:|
| Metadata and generation | Capability rule × declaration or provider configuration | 2–4 | 132–264 |
| Parse | Source construct × syntax case | 2–4 | 166–332 |
| Symbols | Declaration or reference × binding, publication or edit case | 2–4 | 106–212 |
| Preparation | Operation or construct × operand capabilities, source context or relationship | 3–6 | 261–522 |
| Lowering | Prepared strategy × layout, lifetime, control flow or failure obligation | 2–4 | 168–336 |
| Emission | Lowered strategy × expected C++ or LLVM output and execution behavior | 2–4 per applicable backend | 336–672 |
| **Total** | | | **1,169–2,338** |

The small end budgets one normal case and one boundary per row, with preparation adding a distinct context or capability case. The large end budgets additional representation, failure, and ownership cases. Emission uses two backends for sizing even where the owning contract may make a particular output path inapplicable. Record that applicability explicitly during the matrix pass.

### A finite expansion to calibrate the count

The default scalar audit alone has six canonical identities and 24 binary semantic operators. Its dense preparation view has **864 candidate cells**. The seven cast and binding contexts already discussed add **252 type-pair cells** before inference. These are counts of the comparison space. A generated branch-by-family expansion can represent all of those cells without an independent handwritten test for each one. The compact audit must still retain the admissible, rejected, and undecided outcomes, plus representatives at boundaries that change semantics or transport.

For example, the mixed numeric rule needs both operand orders and a rejected bool control. The integer-to-floating strategy needs an observable rounding boundary for `int64` and an exact representative for `uint8`. Checked divide needs a zero witness because it shares admission with other floating arithmetic but has a different execution contract. This explains why one rule can contribute several preparation checks but fewer lowering strategies. [Scalar contracts](../../compiler_scalars_v0_2.md) · [Evaluation contract](../../expression_evaluation.md)

### Provider expansion

The regenerated compiler catalog has **193 distinct relevant lookup keys** in the base profile and **531** in the all-module profile, using PHS, general and bare keys. That is an observed implementation inventory. It excludes direct provider methods and does not expand overloads. A contract-first endpoint sweep would need counts of declared exposed signatures, context and mode variants, and required failure cases for each provider. Count shared aliases at the appropriate binding layer and account for each required source spelling in parse or name resolution. The generated registry cannot supply the expected endpoint list by itself. [Profile inventory and limits](phs_implementation_inventory.md#profile-sensitive-api-surface) · [Published API contracts](../../runtime_api_summary.md)

## How to make the full matrix auditable

1. Give each rule a stable ID from the expectation inventory. A stage row can refer to the ID without duplicating decisions made by another stage.
2. Record **expected**, **observed**, and **evidence** in each stage cell. Expected statuses are required, rejected, inapplicable, or undecided. Observed statuses include conforming, gap, and unverified. A missing backend witness stays visible.
3. Group by semantic capability and split when a width, signedness, ownership model, lifetime, evaluation order, diagnostic, or ABI changes the contract. Name the shared trait, generated strategy, worker, or runtime helper in the implementation column.
4. For compiler traits, exercise each applicable capability across distinct provider contracts with an admitted case, an excluded case, and an implementation boundary. For PHS authored traits, exercise direct and nested use, diamond deduplication, conflict, private alias, explicit override, abstract requirement, lifecycle defaults, and lexical provenance in consumers.
5. Turn evidence into grouped fixtures only after identifying the decisions with a unique owner. When a missing case is discovered, add its expected cell from the contract, then decide separately whether implementation or verification is missing.

## Decisions that change size

| Question | Working basis |
|---|---|
| Should every runtime overload be audited? | Cover the compiler's capability and binding protocols in the 87-family matrix. Add the separate endpoint/signature inventory if per-library conformance is in scope. |
| Is the native/PHS-implemented compiler also a required implementation target? | The active PHP compiler compiles PHS sources. Use the mirror index to track parity leads. A mirror-wide execution sweep is additive. |
| Does LLVM require full PHS parity for every language feature? | Keep C++ and LLVM columns and record required backend status under the agreed audit target. Current emitter support cannot settle expected policy. |
| Do module interactions require every profile combination? | Check base, enabled, and disabled cases and named intersections that change legality or binding. Do not multiply unrelated provider switches. |
| What if the contract leaves an operand, storage mode, or provider interaction undecided? | Mark it undecided with the owning document. Continue the rest of the matrix and ask only when the design decision affects a required result. |

**Suggested division for the full pass:** reuse the completed scalar and enum work; then walk nominal records and traits, collections and carriers, and callable/provider/control behavior using the shared ledger. Maintain one linked owner for cross-family cases. The size estimate supports starting the grouped language matrix. A per-endpoint runtime sweep should have its own budget once signature counts and required availability profiles are known.
