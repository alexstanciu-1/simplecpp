# Integer scalar correction progress

Doc Status: planning

Last reviewed: 2026-12-14

[Program progress](progress.md) · [Audit findings and reproducers](integer_scalar_audit.md#reproducible-findings)

**Audit complete** for `v0.2/develop-php` at `3f648f945`. **Corrections proposed.**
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
| Shared eager arithmetic rule | **Proposed** | After the shared representation slice, use the existing operator groups and named strategies to settle execution, result and conversions without repeating operand-pair tests. Check same-width, mixed-width, integer/float and rejected pairs, in both operand orders where relevant. Include rounding, checked division and single evaluation. Compare generated branch count and edit/compile cost against the audit. |
| Secondary consumers and native projection | **Proposed** | Review compact enum storage candidates, boot registration and binding lists independently. Apply shared descriptors to eligible consumers and the PHS projection as its corresponding paths are ported. Record parity evidence for each migration. |
| Generator fixture warning | **Open** | Trace the 18 `uint64` text-helper lookup warnings to the generator fixture and its publication inputs. Confirm whether the fixture omits a required export or the renderer assumes an unavailable type. Verify the fixture and production generation after any correction. [Generator evidence](integer_scalar_audit.md#validation-evidence) |

## Tracking a slice

- Agree on the contract decision, scope and verification checklist before implementation.
- Move an agreed slice to **In progress** when work begins. Record the implementation
  revision or review link alongside it when available.
- Move it to **Verified** when the agreed checks pass. Record the commands, supported
  flavors and relevant backend evidence. Check an affecting edit, deletion or
  error, recovery and fresh equivalence where the change affects resident compilation.
- Run focused checks locally and use dev002 for full suites, long tests and matrices.
  Update the [program tracker](progress.md) when a slice changes audit coverage.
