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

## Full inventory

The expanded dev002 replay used the [twelve-module publications](runtime_g4_optional_modules.md)
and the complete inventory from `fixture_emission.py --all`. This is a
specific set of standalone lowered-IR projects. Dedicated module fixtures
handled by `compatibility.py` and projects with other dependency closures
are separate. The inventory includes control programs without collections.

| Set | Projects | Evidence |
| --- | ---: | --- |
| Independent oracles | 54 | Existing collection and error drivers assert program results |
| Differential controls | 70 | Compare process status and both output streams to production C++ |
| Isolated services | 3 | Curl, FastCGI and MySQLi with real local resources |
| Blocked | 21 | Both ordinary emitters succeed, all four installed pairs reject Element during preparation |

All 127 emitted projects passed the six configurations. The emission gate
still returns a failure for the 21 blocked projects. The execution check
compares project names and SDK publication pins, checks every result, and
rejects duplicate or missing observations. Run all three drivers on the
same checkout. Matching pins alone do not prove compiler or source identity.

Use the absolute Trial directories printed by the first three commands
as `ORACLES`, `CONTROLS` and `SERVICES` respectively. The service tests
need short private socket paths and a disposable, writable `TMPDIR`.

```sh
tests=compiler/tests/compiler_capabilities/standard_collections
python3 -B "$tests/fixture_runtime.py" "$WORK" --jobs 3
python3 -B "$tests/fixture_controls.py" "$WORK" --jobs 3
python3 -B "$tests/service_clients.py" "$WORK" --jobs 1
python3 -B "$tests/fixture_emission.py" "$WORK" --all --jobs 3 \
    --execution "$ORACLES" "$CONTROLS" "$SERVICES"
python3 -B "$tests/fixture_sanitizers.py" "$ORACLES" "$CONTROLS" --jobs 4 \
    --libcxxabi-workaround
```

In the service-free sanitizer replay, 384 of 496 installed binaries passed
all invocations strictly. Across 112 binaries from 28 projects, 392
invocations reported `operator new` versus `free` in a standard exception
destructor inside dev002's `libc++abi.so.1`. The opt-in wrapper matches
that report and frame before retrying only the affected invocation with
allocator mismatch detection disabled. All 496 then matched their oracles.
This result includes ASan on LLVM definitions and ASan and UBSan on the
compiled C++ portions. It does not certify allocator pairing in the retries.
Omit the workaround for strict qualification on a corrected toolchain.

For guard and incremental coverage run `guard_modes.py` and
`nullable_places.py` with `"$WORK" --sanitize --libcxxabi-workaround`.
The guard suite passed 32 observations per configuration in six release
and four instrumented combinations. It covers prefix invalidation, absent
entries, present false and zero, record snapshots and lazy fallback.
Changing an optional record's fields, making an invalid presence test
and recovering matched clean output with each SDK pair. The separate
`provider_rotation.py` test reused one application directory per emitter
through native, C++ SDK, LLVM SDK, edited C++ SDK and native selections.
Each step matched a clean build and an unchanged rebuild skipped linking.
