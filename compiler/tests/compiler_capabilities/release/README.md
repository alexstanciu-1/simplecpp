# v0.2 composition qualification

The [scope table](../../../../specs/planning/v0.2_release/support_v02.tsv) identifies the witness for each release claim. Run on demand on dev002, from the checkout root with the indicated standard SDK built. Use a fresh absolute scratch directory outside the checkout for each run. Keep Python assertions enabled. Use the same compiler revision for both profiles.

## Core

```sh
tests=compiler/tests/compiler_capabilities
python3 -B "$tests/release/native_core.py" "$WORK/native-core"
python3 -B "$tests/release/arity.py"
python3 -B "$tests/release/physical.py" "$WORK" --sanitize
mkdir "$WORK/element"
ln -s "$PWD/build/clang/standard-sdk" "$WORK/element/llvm-release"
python3 -B "$tests/element_eligibility/run.py" "$WORK/element" --reuse --provider llvm --sanitize
```

The native core probe copies only the owner, integer failure and SDK boot units and their physical dependencies. It checks the include closure, records unresolved symbols in `imports.txt`, links without SDK archives and exercises supplied callbacks, unwinding and allocation failure. It does not qualify the rest of the runtime.

On dev002 the checked exception can hit the host libc++abi exception allocation mismatch. Only for that case, pass `--libcxxabi-workaround` to physical.py to permit the same trace-checked retry as the installed fixture suite.

## Both profiles

Run `python3 -B compiler/tests/compiler_capabilities/release/lifetime.py "$WORK/lifetime" --sanitize` with a fresh output path on dev002. The runner checks constructor rollback, final release, vector relocation, generator abandonment and worker isolation on the selected standard SDK. It checks worker output under both wait policies. Overlapping grants must leave the vector untouched. A failing worker must wait for its sibling’s write before the caller’s finalizer runs.

The sanitizer pass instruments application C++ with ASan and UBSan and application LLVM with ASan. It reuses uninstrumented SDK archives. For the known dev002 libc++abi mismatch, `--libcxxabi-workaround` permits a trace-checked retry for worker invocations and preserves the sanitizer report in the instrument directory.

For a short installed sharing check on either profile, run `python3 -B compiler/tests/compiler_capabilities/release/sharing.py "$WORK/sharing"`. Each backend executes both grouped applications and records local definitions in `symbols.json`. Compare shared and concrete symbols separately from SDK imports. Expect eleven shared definitions and zero concrete definitions per application per backend.

Run the four Element probes with a separate WORK per profile. Set WIDE to `--wide` only for the all-module checkout. This imports numeric and JSON. These are preparation and emission probes. The grouped clients above check execution and the physical budget.

```sh
for modes in "" "--access" "--composition" "--composition --access"; do
    php compiler/tests/compiler_capabilities/element_eligibility/matrix.php \
        "$PWD/build/clang/standard-sdk" "$WORK/el${modes// /_}" $modes ${WIDE:-}
done
ctest --preset default -j24
```

## All modules

```sh
tests=compiler/tests/compiler_capabilities
python3 -B "$tests/release/composition.py" "$WORK/integrated" --jobs 12
python3 -B "$tests/release/horizontal.py" "$WORK/horizontal"
python3 -B "$tests/standard_collections/r01_matrix.py" "$WORK" --independent
for backend in cpp llvm; do
    for extra in "" --methods --slots; do
        php "$tests/unified_composition/edits.php" "$WORK/edit-$backend$extra" "$backend" visible "$extra"
    done
done
```

Composition reuses the multi-file syntax fixture and verifies each generic case independently before running grouped programs. Inspect `probes/*/results.csv`, `local-routes.txt`, `physical-hooks.json` and `native/outcomes.json` separately. The installed route list must be empty. Run sharing.py for grouped definition counts, including the split-file owner fixture. Keep the deliberate oversized exchange in physical.py separate. The installed-projections.txt fingerprint checks every positive probe’s body counts, descriptor names and fallback labels. The checkout provider keeps its own native policy checks. Compare inventories before updating it. A route change does not change the source oracle. Generated programs stay in scratch storage.

## Integrated reliability check

Run each command in its corresponding configured checkout. Use an absolute path to the previous core SDK generation directory to include the alternating hash provider check. The wide run needs strace and the service test prerequisites.

```sh
runner=compiler/tests/compiler_capabilities/release/reliability.py
python3 -Bu "$runner" core "$WORK/check-core" --revision "$REV" --previous "$OLD_CORE"
python3 -Bu "$runner" wide "$WORK/check-wide" --revision "$REV" --jobs 12
```

Record the exact staged revision in REV. The runner checks the installed module set, hashes the scope table and writes report.json plus logs under the fresh work directory. Check both exit codes and both final passed fields. An interrupted report is incomplete. Use the explicit --libcxxabi-workaround option only on the affected host and review each retry. Run the cross-provider standard_collections/run.py checks separately, then run each profile's default CTest suite in isolation.

## Developer workflow

Run on dev002 in both configured checkouts with a fresh absolute output directory per profile.

```sh
python3 -Bu compiler/tests/compiler_capabilities/release/workflow.py "$WORK/public-workflow"
```

The runner relocates the compiler and selected SDK, removes the full C++ application emitter and invokes scpp from an unrelated working directory. It records individual command wall times in timings.jsonl. The default compiler_developer_cli test checks command errors, starter creation and cleanup ownership without requiring an SDK.

For Runtime 2, pass a fresh stage with the intended compiler metadata, text
provider and catalog already published. Use a separate stage and output
directory for each profile. Set `PHP=php8.5` if the host's default PHP
is older. The runner makes the selected interpreter available to the
launcher through its private PATH. It verifies that the Runtime 2 stage
excludes both application reference emitters and checks rejection and
recovery after temporarily removing canonical text from the relocated copy.

```sh
python3 -Bu compiler/tests/compiler_capabilities/release/workflow.py \
  "$WORK/public-workflow-runtime2" --runtime2-stage "$STAGE"
```
