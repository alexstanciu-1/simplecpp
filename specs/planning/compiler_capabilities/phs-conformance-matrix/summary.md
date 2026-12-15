# PHS matrix comparison summary

Doc Status: planning

[Package guide](README.md) · [Expected case records](cases-expected.tsv) · [Case comparison](cases-comparison.tsv) · [Provenance](evidence/provenance.md)

The [current string replay](evidence/string-replay-current.tsv) records outcomes for the 799 executable string-related cases. Its [native results](evidence/string-runtime-current.tsv) cover 20 runtime witnesses. This summary records the pinned comparison.

## Coverage

The expected matrix covers **87 rule families**, projected into **541 applicable stage/backend entries**. It contains **1,733 concrete and representative case records**. The case table includes the 864 default scalar binary candidates, 432 default scalar compound candidates, 252 conversion-context candidates, and separate unary, update, inference, and named witnesses. Rows with syntax limitations or open policy explicitly record that state.

I compared **118 focused cases in 57 rule families** against the pinned compiler. **81** produced both C++ and LLVM output, **35** were rejected at the expected stage, and **2** open-policy cases passed preparation and stopped in lowering. Where the probes record prepared numeric facts, they verify result type, execution type, selected operand conversion, and checked write-back against the independently defined expectations.

Seven grouped fixtures passed on both backends. A separate PHS-only native witness also passed on both and verified float field default conversion, the tag of an omitted boxed integer default, a private trait alias, and inline record copy independence. The trait-alias witness uses a struct consumer. The source probe for the class consumer also emitted on both backends. [Native witness](evidence/representative-native.phs) · [C++ output](evidence/representative-cpp.log) · [LLVM output](evidence/representative-llvm.log)

| Stage | Expected entries | Focused observed rows | Remaining source-traced rows |
|---|---:|---:|---:|
| [Metadata/generation](00-generation.tsv) | 66 | 3 | 63 |
| [Parse](01-parse.tsv) | 83 | 55 | 28 |
| [Symbol collection/publication](02-symbols.tsv) | 53 | 28 | 25 |
| [Preparation](03-preparation.tsv) | 87 | 56 | 31 |
| [Lowering](04-lowering.tsv) | 84 | 47 | 37 |
| [Emission](05-emission.tsv) | 168 | 94 | 74 |

A focused row has a measured witness for part of its expected behavior. Trace-only rows name compiler owners and related test source. These statuses are different from declaring all case partitions in a row verified. [Exact counts](summary-counts.json)

## Findings and design decisions

| Capability | Expected or open | Compiler comparison | Disposition |
|---|---|---|---|
| O01 / C04 · mixed integer and floating operation | Preparation settles operand conversion, execution/result type, and checked write-back. Lowering consumes those decisions. | Both operand orders and byte-to-float were measured. The focused cases settled the expected conversions and emitted on both backends. | Representative semantic checks match. Full typed expansion remains open to execution. |
| O10 · indexed floating compound and update | **Open policy.** Scalar floats and narrow indexed integer operations have written contracts. The indexed floating case needs an explicit ruling. | Both `$v[0] += 1.0` and `$v[0]++` on `vector<float>` pass preparation and fail in shared lowering. | The stage split is reproduced. The decision is whether to reject in preparation or extend the indexed floating contract and support lowering. |
| C06 · prepared boxing capability | A generated capability should supply enough information for preparation and lowering to share the selected behavior. | Generated scalar admission is consulted before lowering. `Lowered_Boxes::box_kind()` and `box_scalar()` still enumerate concrete box/source types independently. The omitted integer default executed correctly in the native witness. | Confirmed duplicated type knowledge. The witness does not show a source-language behavior failure. |
| K14 · typed JSON schema lowering | Derive the target field behavior and lower using its prepared capability. | Schema lowering calls `structural_reader()` and separately consults a handwritten storage allowlist. LLVM emission invokes the generated native bridge. | Confirmed second storage gate. Additional schema cases are needed to distinguish a necessary ABI restriction from redundant admission. |
| O10 / C02 · checked write-back | A failed byte write-back leaves destination unchanged; prior RHS effects remain. | The grouped scalar local-write fixture passed both native backends with failure observation. The direct prepared witness reports an integer calculation and a checked result conversion for byte plus int. | Representative verifier compares both strategy and failed-write behavior. |
| D05–D08 · authored trait features | Trait graph and member rules settle before emission. A consumer owns contributed members and body/source provenance remains consistent. | Diamond, missing requirement, duplicate-body conflict, and private-alias paths have focused compiler observations. The private alias has a native PHS struct witness. | Lifecycle remains trace-only in this package. The linked lifecycle fixture is a test lead, not a local pass. |

Evidence links:

- [Indexed float source replay](cases-comparison.tsv) and [previous contract ledger](/home/alexv/__AI/simple_cpp/simple_cpp_04/specs/planning/compiler_capabilities/cross_family_ledger.md#floating-point-vector-indexed-updates)
- [Handwritten shared boxing dispatch](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/boxed.php:239) and [generated admission input](/home/alexv/__AI/simple_cpp/simple_cpp_04/tools/api_generator/php/boxed_dispatch.php:162)
- [Structural decoder selection](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/lowering/record_decoder.php:94) and [LLVM decoder adapter](/home/alexv/__AI/simple_cpp/simple_cpp_04/compiler/05_backend/emit_llvm/unit.php:379)
- [Focused source probe output](evidence/focused.jsonl) · [Runtime-witness frontend observations](evidence/runtime-frontends.jsonl) · [Generation checks](evidence/generation.log)

## Verification boundary

The matrices and focused comparison are complete as artifacts. The full execution sweep is pending because the required dev002 host did not resolve. In the case ledger, **1,576 executable cases are unverified**, **38 additional emitted witnesses still need runtime observations**, **33 are contract-only**, and **6 mark grammar-limited examples**. The source-trace and fixture columns keep those boundaries explicit.

A per-endpoint/per-overload library API matrix and PHS-implemented compiler parity are separate expansions. The counts here cover the shared PHS language rules and their expected C++/LLVM stage obligations.
