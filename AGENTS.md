# Working in Simple C++

Read [the specification map](specs/spec_map.md), [the authoring guide](specs/authoring_guide.md), and the contract owning the change. For compiler work, follow [compiler instructions](compiler/AGENTS.md) and [compiler code style](compiler/docs/code_style.md).

The active compiler is authored in PHP 8.5. Source programs use the supported Simple C++ language and its syntax flavors. Semantic preparation owns type and admission decisions. Lowering consumes prepared facts. Generated code and test observations are evidence for the contract.

PHS means Simple C++ PHP-flavor. In the active PHP compiler, its generated implementation and the PHS compiler mirror, use private setter visibility for owner-written properties. Use `public private(set)` or `protected private(set)` according to read access; keep private storage `private`. Do not declare readonly properties or readonly classes in compiler implementation code. Establish any required one-time state transition explicitly in the owning code. Compiler handling and fixtures for the source-language `readonly` feature still apply.

Preserve single evaluation, lifetime, short-circuiting and ordered effects. Follow the [emission](specs/developer_workflow.md#supported-emission-target) and [runtime](specs/developer_workflow.md#supported-runtime) policies. Only `runtime_2/` is supported. Both `runtime/` and `runtime_next/` are obsolete. Use Runtime 2 and LLVM 2 for compiler qualification and verify generated IR. Do not require legacy C++ emission or parity checks. A toolchain observation describes the tested expression and build. Follow the [evaluation contract](specs/expression_evaluation.md) and [toolchain qualification](compiler/docs/arithmetic.md#verification).

For a slot with at most one valid element, use one nullable reference. The declaring owner maintains a typed duplicate chain for invalid extras. Secondary indexes reference it. Keep collections for legitimate multiplicity and define publication and incremental relinking before mutating shared links. See [singular relationships](compiler/docs/singular_duplicates.md).

Keep the active compiler, tooling, tests and documentation usable when the historical archive is absent. Review historical designs with the user before adopting them. For feature mining in a full checkout, follow `v0.1/README.md` to verify and extract the frozen sources into the ignored `v0.1/unpacked/` directory.

## Validation

Run focused checks locally. Run long tests, full matrices and sustained benchmarks only on dev002. Use the root CMake presets for a clean configure and build. Run the default suite on dev002 with `ctest --preset default -j24`. Rerun a test exceeding three seconds in isolation before moving its full matrix to on-demand. Retain a fast default check for the same behavior. If reasonable attempts still exceed three seconds in isolation, document what was tried and why in the test.

## Planning and integration

Put planning notes under `specs/planning/` and mark them `Doc Status: planning`. They record proposals and evidence. Use the [integration and release procedure](specs/git_workflow_release_procedure.md) for branch targets and release notes.
