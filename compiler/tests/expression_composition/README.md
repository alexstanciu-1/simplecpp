# Expression composition checks

`matrix.py` generates one PHS witness for each of the 22 producers and 18
consumers in the [qualification plan](../../../specs/planning/expression_composition.md#qualification-matrix).
Run a focused pair from the repository root with a published Runtime 2 SDK.

```sh
python3 -B compiler/tests/expression_composition/matrix.py --sdk "$sdk" \
    --case index.operator --case literal.mutable --out "$(mktemp -d)"
```

Omit `--sdk` for C++ only. C++ needs the Clang preset's native layout facts
and generated runtime headers. LLVM 2 needs `opt-18`. Use `--list` with
`--out` for the static inventory alone. With no case selection, the runner
uses a short sample. Use `--depth 4` to run both nesting families at one
depth, or `--eager` for the separate direct throw checks.

Use a cooperative SDK for the LLVM 2 await row. This sequence creates one
from the same checkout.

```sh
async_sdk="$(mktemp -d)/stage"
bash runtime_2/stage.sh "$async_sdk"
php8.5 "$async_sdk/compiler/metadata/publish.php" "$async_sdk/compiler/generated" --profile=cooperative-word-v1
php8.5 "$async_sdk/publish_text.php"
php8.5 "$async_sdk/publish_cooperative.php" --activate
```

Run the full matrix only on dev002. Choose a fresh results directory.

```sh
python3 -B compiler/tests/expression_composition/matrix.py --all --sdk "$sdk" \
    --async-sdk "$async_sdk" --out "$results" --jobs 12
```

## Reading results

The [evaluation](../../../specs/expression_evaluation.md) and
[reference](../../../specs/native_reference_safety.md) contracts determine
the verdict for the specific witness in each cell. For example, an indexed
write can continue through the saved key, but it cannot lend a stable
address. A negative numeric receiver says nothing about another type with
that capability. Receiver tests use a field owner, vector or callable where
the producer can deliver one. The throw row uses a terminating selection
arm paired with a typed alternative. The independent `eager` group puts a
direct throw into five eager contexts without a typed alternative.

`inventory.json` records sources, expectations and rejection reasons.
Positive runs check exit status, exact output, empty stderr and, for LLVM 2,
verification of every generated IR unit. Negative runs require a source
diagnostic matching the expected reason. A compiler limitation that hides
that reason counts as a failure. The harness keeps the command arguments,
input module, expectations, native outputs and separate process streams.
Each line of `outcomes.jsonl` identifies the result directory for one case.
`summary.json` counts passes and failures by backend and group. Any failure
makes the runner exit unsuccessfully.

Positive cases of one consumer may run together. Failed batches are split
recursively and the original reproducer is retained. A failure confined
to the batch is reported separately. Use `--batch-size 1` for standalone
programs. Managed map reset versus clear has its own check in `reset.py`.

The `async_control` group runs with the corresponding await cells. Neither
profile publishes a callable task result. An awaited integer can still
select a callable at the synchronous boundary. The cooperative key tests
also distinguish a supported compact integer hash from a vector of object
owners that has no qualified frame layout for this operation.
