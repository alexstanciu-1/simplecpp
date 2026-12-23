# G4E application and module compatibility

Doc Status: planning

On dev002, compiler and SDK baseline `96b6b8795` with example corrections
`b3f73762f`, 17 of 21 programs agreed across both ordinary builds and
the four installed provider/consumer pairings. Each ordinary emitter ran
19/21. Each installed pairing ran 17/21. All successful executions agreed
with the ordinary C++ result and the applicable fixture expectations.
That is 106 successful build-and-run observations out of 126, including
the vector publisher replayed separately. These are functional observations
at `-O1` with Clang and libc++. No performance claim follows.

## What was measured

The runner uses complete programs and existing project files. It supplies
the published recipe and minimal manifest for the vector renderer as in
`compiler/tests/translated_vector_recipe.py`. Each SDK client builds in a
copy of the compiler without the runtime source and checks that every link
input resolves under the pinned installation. Tests use disposable file
trees, fixed subprocess inputs, and no service credentials or servers.
The workload is deliberately on demand. A full pass makes 126 native builds.

- Queue report, the Python-flavor example, and the compiler's own vector
  recipe renderer all passed. Two publishers request the same vector, then
  release their demands independently. The renderer must produce exactly
  one identical header until the last release, then return to zero.
- Six PHP walkthroughs passed on every pairing. Invoice summary, link
  report, form preview, event journal, settings patch and catalog view
  exercised original positive and negative checks, including invalid UTF-8,
  zero and false payloads, duplicate keys, lock contention and file effects.
- All three single-file pilots passed with missing and present input.
  Stock ledger, access log and route table used their checked-in output.
- The runtime, JSON, IO, process and datetime modules passed, including
  multi-source flavor integration, CLI/environment, binary file contents,
  local worker processes and stdin/stderr. Native C++ demonstration programs
  are outside this source compiler replay. Network and database walkthroughs
  are excluded.

The first replay identified obsolete result presence tests in ten examples.
The updates use `is_success` for the result itself and keep nullable tests.
Settings patch also extracts its boolean payload before writing a reference.
The runner makes no source substitutions.

## Failures at the first checkpoint

| Program | Ordinary builds | Installed builds |
| --- | --- | --- |
| delivery-replay | Both pass | `main.phs:17` cannot resolve the three-argument `preg_match` with mixed captures from runtime-regex. |
| numeric_module | Both pass | Compiles, then fails to link checked division, remainder and shift helpers for narrow integers, including `scpp::int32_divide`. |
| member-export | `member.phs:18` lacks generator parameter storage for `vector<string>`. | `member.phs:22` rejects a nullable enum local in the generator. |
| regex_module | `main.phs:28` reassigns a result local and `rewrite_rules.phs:10` requires explicit extraction. | `main.phs:322` rejects a callback signature containing `vector<string>`. |

At this checkpoint the latter two lacked a passing ordinary oracle. After
the generator, numeric publication, regex binding and fixture updates, the
same four passed along with the other 17 programs. The integrated dev002
run verified 21 programs in all six configurations, including the original
failure paths and callback checks.

## Replay

From the checkout root, build the ordinary runtime and compiler publication
with filesystem, IO, process, JSON, regex, numeric and datetime enabled.
Use a disposable absolute path for `WORK`.

```sh
for emitter in cpp llvm; do
    php runtime_next/string/package.php publish-collections "$WORK/sdk-$emitter" \
        "$emitter" runtime_next/string/src runtime_next/string/provider.json
done
python3 -B compiler/tests/compiler_capabilities/standard_collections/compatibility.py "$WORK" --jobs 3
```

Add `--only delivery-replay`, for example, to select one program, and
`--provider cpp` to narrow the SDK comparison. Both consumers and ordinary
builds still run. The runner exits nonzero on any failure.
Its trial directory retains a JSONL report, build logs,
artifacts and full per-program scratch trees for diagnosis.
