# Expression dependencies

Doc Status: supporting

A producer interprets its own syntax. A general consumer requests semantic properties. A new producer supplying the same properties should need no edits in the consumer. Separate the ability to replace a value from the ability to lend its address. Keep optimized paths only with equivalent fallback behavior or a documented language restriction.

After publication run `php compiler/tools/check_expression_dependencies.php`. Use the same options and exact allowance format as the [type checker](type_dependencies.md). The scanners share source enumeration, token scopes, import resolution and accounting. Run both. Classify a site as grammar and ownership of syntax, producer implementation, required language contract, optional optimization or tooling. Record its reason, contract and fixture in expression_dependency_policy.json. The default CTest invokes the strict check. There is no migration ledger.

The inventory includes typed AST references and construction, static and instanceof dispatch, selected context, access and effect queries. A token match alone cannot establish that a dependency is wrong. Some parent links represent lexical ownership. Conversely, an argument ordinal, an indirect helper, a diagnostic, a native fast path or a missing visitor edge can impose a restriction without any token match. Review those separately against the [phase inventory](../../specs/planning/expression_composition.md). Verify positive and negative pairs with the same effects and storage guarantees, including both generated profiles. Use strict mode at qualification.

During staged syntax changes a temporary preparation diagnostic can protect a consumer that lacks an executable lowering path. Record its exact sites under `transition`, naming the removal step. Strict mode ignores these allowances. Remove them with the diagnostic and retain a regression for the newly admitted operation.

## Generic operations

For generic calls, preserve the original source site through deferred binding
and discard it with the caller. Test a missing child operation through a
forwarding chain, including repeated actuals and a changed recursive binder.
A record bridge adapts the selected destination without replaying selectors.


For shared bodies, an expression whose only requirements come from its
operands implements `collect_inputs()` on the existing producer. Use
`expression()` for a read and `delivery()` for an arm delivering a result.
Visit each possible edge for preparation. The lowering path keeps the
source's short-circuit order. A literal has no inputs. Returning null
leaves a separate physical obligation to be resolved, such as a presence
provider, a checked binder conversion or storage for a replacement.
A failed collection must never be treated as an empty obligation.
