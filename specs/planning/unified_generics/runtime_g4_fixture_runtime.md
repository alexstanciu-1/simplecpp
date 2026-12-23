# G4 collection fixture execution audit

Doc Status: planning

## Replay

From the repository root, prepare the production build and WORK/sdk-cpp and
WORK/sdk-llvm collection publications as in `compatibility.py`. Include the
numeric module. Then run

```sh
python3 -B compiler/tests/compiler_capabilities/standard_collections/fixture_runtime.py WORK --jobs 4
```

Use `--only owner_hash --only hash_record_shared` to focus on duplicate keys.
The runner shares fixture staging with `fixture_emission.py`, application
builds and isolated SDK link checks with `compatibility.py`, and executable
assertions with `lowered_ir_collections.py`. The latter retains its original
code generation checks in the ordinary driver. A failed runtime assertion
stops that executable's remaining variants and fails the gate. Each trial
keeps results.jsonl, build logs and individual oracle logs under WORK.

## dev002 observations

On `dd66af996`, production C++ omitted application_hash_core.hpp from the
parallel support bundle. Both parallel projects emitted successfully but
failed to compile. After `2c075efed`, parallel_numeric (18 argument variants)
and parallel_segments (47) passed on both production emitters and on both
consumers of each installed SDK.

At that point all 150 applications built across 25 projects. 23 projects
passed the runtime checks in all six configurations. These include managed
slot cleanup, argument and callback failure, nullable keys, ordered updates,
async and generator lifetimes, reference writes and segment aliasing.
A separate replay recorded the 138 argument lists from the production LLVM
driver and compared exit status and both output streams across every binary,
including variants after a failed assertion. Of 828 observations, 12 differed
from production LLVM, all on the four installed pairings.

| Fixture | Arguments | Production | Installed |
| --- | --- | --- | --- |
| owner_hash | duplicate integer | exit 1, D3D4D2 | exit 99, D3D2D4 |
| owner_hash | duplicate string key | exit 1, D3D4D2 | exit 99, D3D2D4 |
| hash_record_shared | arg arg | exit 1, P5P4 | exit 0, `\|7falsetrue/7/8\|\|P8P7P4` |

All three production failures print `duplicate_initializer_key` to stderr.
The installed builds printed no diagnostic. The runtime gate requires the
production behavior, including the original destruction order. This sample
excludes dedicated existing SDK tests, other known duplicate and nested
field investigations, and projects blocked by Element eligibility.

## Integrated replay

The installed provider now stages all literal entries in source order before
checked insertion. Ordinary indexed replacement still uses put. Both nested
field and literal projects joined the replay. All 27 projects and 145 input
variants matched the production oracles in each of six configurations on
dev002, including duplicate diagnostics and owner destruction order.
The four sanitized SDK pairings also passed the nested-field checks.
