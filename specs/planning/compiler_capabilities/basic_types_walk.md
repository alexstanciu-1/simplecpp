# Basic Types audit walk

Doc Status: planning

[Program progress](progress.md) · [Family matrices](matrices/README.md) · [Cross-family ledger](cross_family_ledger.md)

## Family order

1. **Integer scalars.** Recheck the family boundary and map the existing evidence
   into the seven areas. Revisit open, changed, or weakly verified paths. Include
   core and module-gated widths and record the `uint64` policy as compatibility
   transport, with arithmetic, casts, literals, and constant evaluation deferred.
2. **Floating-point scalars.** Confirm the published family, audit it through the
   same seven areas, and review the integer/float interaction using both operand
   orders and both conversion directions where applicable.
3. **Boolean scalars.** Audit boolean values and stored representation, then
   review the integer and floating-point interactions. Check conversion
   permissions, source condition rules, operator admission, and short-circuiting.

Queue interactions that require strings, carriers, records, collections, or
callable families. Reuse any verified intersection, including narrow indexed
updates, within its documented coverage.

## Walk within each family

| Step | Check |
|---|---|
| 1. Types | Inventory canonical identities, aliases, literals, constants, representation traits, and module and flavor availability. |
| 2. Operators | Group operations by their admission, result, execution and evaluation rules. Trace representative accepted cases and meaningful rejected boundaries. |
| 3. Casts and conversions | Trace directions and contexts, including explicit casts, typed destinations, promotion, and compound write-back. Compare constant and runtime behavior where both apply. |
| 4. Calls | Trace by-value arguments and returns, defaults, reference binding and relevant ABI or lifetime constraints. |
| 5. Storage, access, and lifetime | Trace locals, fields, globals and temporaries. Review mutation, owner retention, and supported indexed uses. |
| 6. Control structures | Trace conditions, selection and loop use, return and failure, plus persistence across suspension or worker boundaries where applicable. |
| 7. Declarations and binding | Confirm type-use and member contracts, name and alias resolution, module visibility, and publication and recovery. |

Use the [area and compiler stage checklist](audit_checklist.md) to break
each step into capabilities. For each capability, follow the contract through
metadata and generation, parsing, symbol collection and publication, semantic
preparation, lowering, and emission. Classify handwritten branches by what they do,
including repeated source policy, genuine evaluation rules, and backend
representation or ABI selection. Record affected source flavors, backend
evidence, and incremental behavior where applicable. Separate PHP bootstrap
evidence from evidence about native compiler threading.

## Permanent regression tests

For each covered capability combination, identify a test unit that will
remain in the project. Choose representative types, operators, and casts for
each distinct rule. Add a case when operand order, conversion context, width,
signedness, evaluation order, flavor, or backend changes the behavior being
checked. For example, checked compound write-back and unsigned increment
wrapping belong to separate cases in the same fixture.

Put new audit fixtures in the [capability test folder](../../../compiler/tests/compiler_capabilities/README.md).
Group cases that can share a source file, preparation run, and native
executable. Files of 20–50 KB are acceptable when cases share the setup and
remain easy to identify. Reuse an existing fixture if it already checks the
same rule and link it from the matrix or shared ledger.

Check preparation for admission and prepared facts. Run emitted code for
observable values, failure, lifetime, or evaluation order. Cover incremental
edits, errors or deletion, and fresh equivalence where resident compilation
is affected. Register fast representative checks using the existing harness
and keep broader qualification on demand under the repository validation rules.

The pass ends with a disposition for each applicable matrix row and a named
owner for each unresolved cross-family interaction. Link permanent tests for
covered combinations and assign regression tests that depend on a correction
to that work item. Review the three matrices
across the seven areas before proposing correction slices. Use focused local
checks for evidence gaps and dev002 for full matrices under the repository
validation rules.
