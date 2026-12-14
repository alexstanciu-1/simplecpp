# Integer scalar correction progress

Doc Status: planning

Last reviewed: 2026-12-14

[Program progress](progress.md) · [Finish scope](integer_finish_scope.md) · [Audit findings and reproducers](integer_scalar_audit.md#reproducible-findings)

**Audit complete** for `v0.2/develop-php` at `3f648f945`. The table records the
implementation and verification status of the correction slices.
The audit recorded 24 passing focused CTest checks and a mixed four-flavor
execution probe. Those results are the baseline for the proposed work.
[Validation evidence](integer_scalar_audit.md#validation-evidence)

## Correction slices

| Slice | Status | Work and completion evidence |
|---|---|---|
| Literal-initialized optional integer globals | **Verified locally** | Preparation applies the integer literal requirement and checked conversion. Lowering uses the existing signed 64-bit slot and retains the declared source type. The optional-integer fixtures cover all five widths, range errors in unused declarations, module gating, and recovery after an error and removal. Clang compiled and executed the cross-file fixtures for C++, PHP and JS. [Namespace contract](../../namespaces_v0_2.md#explicit-globals) · [Global implementation guide](../../../compiler/docs/globals.md#proof) |
| Optional integer static fields | **Verified locally** | Reuses the integer literal checks and word storage from namespace globals. C++, PHP and JS fixtures exercise cross-file reads, assignments, arithmetic and bitwise compounds, prefix/postfix updates, module gating, and recovery. The focused PHP Clang regression checks that an effectful RHS runs once and failed narrowing leaves the field at its previous value. [Static member contract](../../static_members_v0_2.md#php-bootstrap-compiler-coverage) |
| Integer instance-field compounds | **Verified locally** | The generated numeric capability routes eligible fields to shared compound lowering. Native C++, PHP and JS fixtures cover arithmetic, bitwise and shift compounds on byte and all five optional widths. The PHP lifetime regression checks RHS mutation, receiver replacement, and failed narrowing. Incremental fixtures cover a rejected field type, field removal and fresh-equivalent recovery at a different width. [Scalar contract](../../compiler_scalars_v0_2.md#optional-integer-activation--2026-11-14) |
| Shared representation for locals and casts | **Verified locally** | Generated integer value bits classify signed-word and subword ranges. Local slots and scalar casts use the shared queries and preserve the unsigned transport for `uint64`. Clang checks cover byte, signed minimum, unsigned maximum, checked narrowing and reassignment of a `uint64` value above signed range. [Representation guide](../../../compiler/docs/types.md#optional-integer-widths) |
| Shared representation for value arguments and returns | **Verified locally** | Ordinary by-value arguments and results use the generated integer range query for private word transport. Cross-file Clang fixtures preserve `uint32` maximum in C++, PHP and JS, and a published `uint64` above signed range in PHP. PHP checks preserve reference identity and verify that failed narrowing stops later argument evaluation or result use. The retained projects delete and replace the callee, then compare recovered output with a fresh build. [Representation guide](../../../compiler/docs/types.md#optional-integer-widths) |
| Prepared execution for plain eager arithmetic | **Verified locally** | Preparation records the strategy generated for ordinary numeric `+`, `-`, and `*`. Shared lowering uses the selected word instruction or native adapter. C++, PHP and JS Clang checks cover same-width and mixed-width operands, float promotion in both orders, narrow unsigned multiplication and single evaluation in the backend's existing order. The incremental fixture edits and deletes a callee, rejects an invalid replacement, and compares recovery with fresh output. [Lowering guide](../../../compiler/docs/generated_lowering.md) |
| Shared promotion for ordinary `+`, `-`, and `*` | **Verified locally** | The generator replaces complete, equivalent family cells after validating the existing permissions. Partial cells retain explicit rows. In the eight generated numeric types, 50 ordered pair branches previously carried these operators, with 150 pair/operator entries. Both counts are now zero. Eight operator guards route to two shared execution outcomes. The total binary pair branch count is 152 before and after because other operators still use those branches. Compound pair branches stay at 43. The generated numeric types and registry together grew by 63 lines and shrank by 213 bytes. The handwritten lowering has one fewer dispatch method and uses the existing numeric path. |
| Remaining numeric operator dispatch | **Verified locally** | Generated binary promotion pair branches fell from 152 to 2 and compound branches from 43 to 0. Shift count and strict-identity admission use shared memberships. The PHP optional-width field update and Python optional-width chain pass native regressions. [Audit and counts](numeric_operators_audit.md#implementation-evidence) |
| Plain scalar local assignments and compounds | **Verified locally** | One local storage query covers scalar reservation and write dispatch. Plain assignment consumes the prepared conversion, and the compound path uses the settled calculation and write-back. The old three reservation guards and five destination dispatch guards become one capability guard at each entry point. The duplicate three-case integer opcode mapping is gone from local writes. Generated branch counts are unchanged. [Grouped C++ and LLVM regression](../../../compiler/tests/compiler_capabilities/scalar_local_writes.phs) |
| Compact integer enum storage | **Verified locally** | Generated signed and unsigned candidates cover the existing layout thresholds, including private storage from module-gated widths. C++, PHP and JS Clang checks cover exact layout and a cross-file enum edit that widens storage. Incremental recovery matches a fresh build. [Enum guide](../../../compiler/docs/enums.md#ownership-and-preparation) |
| PHP integer representation closeout | **Verified locally** | Selectors, published integer storage and key boundaries, and compiler registration use the generated representation or inventory. Existing uint64 transport is preserved. The closeout records the indexed-write decision and dev002 verification limit. [Closeout evidence](integer_finish_scope.md#closeout-evidence) |
| Generator fixture warning | **Resolved** | Text helper source bindings require a complete compiler signature. The core-only fixture retains its native helper publication without a uint64 compiler binding, and the production transport case still runs. [Fixture](../../../tools/api_generator/tests/compiler.php) |
| Native compiler projection | **Deferred** | Port the same generated integer descriptors as the corresponding PHS preparation and execution paths become available. |

## Tracking a slice

- Agree on the contract decision, scope and verification checklist before implementation.
- Move an agreed slice to **In progress** when work begins. Record the implementation
  revision or review link alongside it when available.
- Move it to **Verified** when the agreed checks pass. Record the commands, supported
  flavors and relevant backend evidence. Check an affecting edit, deletion or
  error, recovery and fresh equivalence where the change affects resident compilation.
- Run focused checks locally and use dev002 for full suites, long tests and matrices.
  Update the [program tracker](progress.md) when a slice changes audit coverage.
