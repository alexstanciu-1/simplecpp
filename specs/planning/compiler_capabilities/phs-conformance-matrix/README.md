# PHS compiler conformance matrix

Doc Status: planning

The [Goal E replay](../horizontal/goal_e.md) uses the current numeric power and remainder contract for 22 rows in the expected cases. Historical comparison files below retain their original revision.

This package covers **Simple C++ v0.2 PHP-flavor source** on the active PHP compiler. It lives in the side conversation’s workspace. The source contracts, compiler, and published test fixtures are read-only inputs. The comparison snapshot is `1c5df5b6188d508f56d8810b26c5db89fdff7fb6` on `v0.2/develop-php`.

[Summary and findings](summary.md) · [Capability index](capabilities.tsv) · [Expected cases](cases-expected.tsv) · [Case comparison](cases-comparison.tsv) · [Implementation crosswalk](implementation-crosswalk.tsv)

The [current string replay](evidence/string-replay-current.tsv) covers all 799 executable string-related cases. The [runtime comparison](evidence/string-runtime-current.tsv) records exact C++ and LLVM observations for its 20 native witnesses. [String replay provenance](evidence/string-runtime-current.md)

The [owner source probes](owner-source-cases.tsv) expand the four contract-only witnesses for nominal views, named data construction, weak state and cleanup. The [dev002 observations](evidence/owner-source-current.jsonl) record exact rejection stages or successful C++ and LLVM emission. For runtime assertions, see the [grouped owner tests linked by matrix ID](../matrices/owner_handles.md#phs-case-evidence).

## The stage matrices

Open the TSV files in a spreadsheet or tabular editor. Each matrix has the rule ID, expected behavior, case partitions, and source contract. The comparison columns add the compiler route, linked fixture, measured witness IDs, and the phase outcome. Filter by capability ID to trace one rule across stages.

| Stage | Matrix axes | Expected entries |
|---|---|---:|
| [Metadata and generation](00-generation.tsv) | Capability rule × provider, profile or generation policy | 66 |
| [Parse](01-parse.tsv) | Construct × spelling, context or grammar constraint | 83 |
| [Symbol collection and publication](02-symbols.tsv) | Construct × binding, publication or dependency role | 53 |
| [Preparation](03-preparation.tsv) | Operation × operand capabilities, context or type relationship | 87 |
| [Lowering](04-lowering.tsv) | Prepared strategy × execution, storage, lifetime or failure obligation | 84 |
| [Emission](05-emission.tsv) | Capability × C++ or LLVM output obligation | 168 |
| **Total applicable** | | **541** |

Rows marked inapplicable carry no expected decision for that stage. For example, an arithmetic expression relies on lookup of its operands without declaring an arithmetic symbol. The non-emission tables each show 87 rows so this is visible. The emission table contains 168 applicable C++/LLVM rows and three inapplicable rules.

## Scope and evidence

- **Contract first.** [Contract rules](contract-rules.psv), [capability seed](capability-seed.tsv), and [named witnesses](contract-witnesses.psv) are the authored inputs. The [expected hashes](expected.sha256) protect the expected tables when building the comparison. The [first frozen hashes and revision notes](evidence/expectation-revisions.md) record the few fixture corrections and additional explicitly open cases.
- **Concrete scope.** The detailed [expected case table](cases-expected.tsv) expands the default scalar domains and adds named non-scalar, trait, ownership, collection, runtime and publication witnesses. Arbitrary names, nesting depths, signature arities, repeated use graphs and combinations of unrelated modules are covered by rule partitions and representative witnesses. Grammar-limited rows record a limitation of that example, such as a missing direct byte literal for a parameter default.
- **Profile scope.** “Base” in source probes means the PHS source declares no optional dependency. The regenerated compiler publication itself can contain optional definitions. An availability check must distinguish generated existence from source admission. [Profile matrix](profiles.tsv) records the positive and negative expectation partitions.
- **Implementation traits.** The [declaration and hook inventory](implementation-inventory.md) records where the mechanisms live. The [crosswalk](implementation-crosswalk.tsv) connects the 98 authored PHP interfaces, 80 authored PHP traits and four generated PHP traits to candidate capability groups. Its links are based on names or owner areas and serve as navigation. Test obligations come from the corresponding expected capability, including representative provider and rejection cases. Authored PHS trait composition also has standalone rules and probes under D05–D08.
- **Comparison levels.** A compiler route means the source area was identified. A linked fixture is evidence available for review. A focused observation records a measured phase. Successful emission is not native execution and a related grouped fixture checks only the cases named by its assertions. Full-run evidence is collected separately.
- **Runtime API scope.** The language-level matrix covers published APIs through lookup, availability, construction, provider grants, overload/argument policies, error carriers and lowering. A full endpoint-by-endpoint and overload-by-overload API compatibility matrix is an additive inventory. Likewise, the tracked PHS compiler mirror is a separate implementation target.

## Reproduce

From this package directory:

```sh
python3 -B build_expected.py
sha256sum -c expected.sha256
python3 -B run_probe.py /path/to/isolated/snapshot evidence/focused.jsonl --group focused
python3 -B run_probe.py /path/to/isolated/snapshot evidence/runtime-frontends.jsonl --group witness-runtime
bash run_native_smoke.sh /path/to/isolated/snapshot cpp
bash run_native_smoke.sh /path/to/isolated/snapshot llvm
python3 -B build_crosswalk.py /path/to/isolated/snapshot
python3 -B build_comparison.py
```

To reconstruct the snapshot, archive the pinned Git revision's `compiler`, `tools/api_generator`, `runtime`, `specs`, `cmake` and root `CMakeLists.txt` into a temporary directory. Copy the qualified profile, target facts and context, generated runtime headers, and matching runtime archive from a trusted build of this checkout. Regenerate the snapshot's `compiler/generated` with `emit-compiler` using those inputs. The [provenance record](evidence/provenance.md) lists the actual inputs used.

Run `--group full` only on dev002, with output named `evidence/dev002-full.jsonl`, then rerun the comparison. That run fills source-level expectations for each executable probe. Runtime witness, emitted LLVM verification, profile-activated endpoint and multi-source incremental checks still retain their own evidence. The grouped local test logs show exactly which grouped fixtures ran.

The current string runtime comparison uses independent [runtime expectations](string-runtime-expected.tsv). Run the full group on dev002 from the package directory:

```sh
python3 -B run_string_runtime.py /path/to/checkout --evidence /tmp/string-runtime-current.tsv
python3 -B run_probe.py /path/to/checkout /tmp/string-replay-current.tsv --group strings --runtime-evidence /tmp/string-runtime-current.tsv
```

CTest registers `compiler_phs_string_matrix_runtime` for the fast check and `compiler_phs_string_matrix_runtime_full` for all 20 cases when on-demand tests are enabled.

Replay the supplemental owner probes against the current checkout:

```sh
python3 -B run_probe.py /path/to/checkout /tmp/owner-source-current.jsonl --group owners
```
