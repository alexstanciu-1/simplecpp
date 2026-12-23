# LLVM application independence — L1–L4

Doc Status: planning

[Pre-change inventory and scope](llvm_application_build.md) · [Release checklist](checklist.md)

On dev002 the installed profile compiled 169 applications and one exported library without application C++ translation units or C++ frontend work. All 169 executions matched ordinary LLVM on exit status, stdout and stderr. Production defaults remain unchanged. This qualifies the measured profile only.

## Implementation and checkpoints

1. **L1** separates qualification for installed IR consumers. Set `llvm_independent` to true in the toolchain JSON and use `--ir-llvm` with a pinned SDK. Qualify actual IR and link inputs, check compiler and SDK identities and validate retained objects. The driver still compiles IR and links native code.
2. **L2** publishes fixed SDK services and passes application facts from LLVM. At checkpoint one the controls, queue and module operations were working. Enum and boxed projections and typed codecs required further integration. Publication cannot anticipate an application's record declarations.
3. **L3** emits prepared structural walks and transactional input callbacks in LLVM. The second checkpoint covered typed round trips, nested data, managed failures, stripped consumers and the original inventory. Application IR supplies record offsets, fields, factories, defaults and state transitions. Native services own the provider operations.
4. **L4** expanded the replay by 138 cases. Initially 70 lacked operations. Publishing existing checked scalar and text recipes and completing byte construction and slicing brought the extended replay to 138/138. Unsupported requests fail during emission.

The [toolchain](../../../compiler/host/llvm_toolchain.php) selects installed qualification and the [unit emitter](../../../compiler/05_backend/emit_llvm/program.php) rejects leftover bindings.

```php
array_unshift($this->flags, '--no-default-config');
```

```php
throw new \RuntimeException('Unpublished LLVM operations: ' . implode(', ', array_unique($missing)));
```

## Verification

- [Inventory replay](../../../compiler/tests/compiler_capabilities/standard_collections/independent_inventory.py) with SDK root, fresh work directory and `--extended --reference`. The original 31 applications and Integer library plus 137 corpus entries and the dump fixture used the LLVM-published SDK. Inspected process trees, artifacts and manifests. Ordinary LLVM produced 92 binding units, 308,216 bytes and 188 requests across 176 distinct keys on this expanded set. All four measures were zero on the installed independent route. The original RT-C counts in the audit cover a smaller set.
- [Installed tests](../../../compiler/tests/compiler_capabilities/standard_collections/independent.py) exercised structural encoding and decoding, cyclic and shared values, inherited and nullable fields, malformed inputs, ownership rollback, erased elements, repeated construction and authored lifetime traces. Tested both SDK publishers with address and leak checks. The dev002 libc++abi exception workaround disables allocation/deallocation mismatch checking for affected probes. C++ reference runs covered both publishers.
- [Retained client](../../../compiler/tests/retention/llvm_installed.php) checked fresh IR equivalence, edits, ordering, deletion, diagnostics, recovery and no-op reuse without the full C++ emitter or private native sources. Exercised source and packaged generic libraries including consumption after source removal and four distinct generic symbols.
- [Host controls](../../../compiler/tests/retention/llvm_independent_host.py) exercised rejected inputs, native flags, adapters, changed receipts and objects, missing archives and stale SDK identities. PHP syntax and diff checks passed. The compiler style scan reported 444 existing findings versus 445 before, with no new normalized messages. This was targeted qualification, not a full release suite.

Each publisher supplied a 325,308-byte independent archive and 562 service keys (288 core, 136 support, 58 JSON, 37 filesystem, 34 IO, nine datetime). Keys include four data entries. Numeric uses existing services. These are shared publication costs, independent of application count.

| Installed SDK | SHA-256 pin |
|---|---|
| RT-C LLVM | `c4087ee3c3f84d66e7d4a753930472f0dc472d2cfaea026c3214ecfc773b0d2d` |
| L LLVM | `85766f1102ec07196c17553a9ad07740033205f5bc881887e7c00d3b7d100407` |
| L C++ | `043cae77cf8ee6c787e3ebd5f6ad0e11b97ea4db21dbc14028a242ca4133ba25` |

## Measurements

RT-C `9e2e44135` → installed independent LLVM. Linux x86-64, Clang 18, libc++, C++23, -O1, no debug or PCH, GNU ld 2.42, one job, reused published archives and qualification cache. Alternated fresh output directories after warm-up, three measured pairs per fixture. Medians. Nine process launches per build include startup and provide only a smoke measurement.

| Fixture | Fresh ms | Peak KiB | No-op ms | Process ms | IR bytes | Executable bytes |
|---|---|---|---|---|---|---|
| Queue | 1220 → 540 | 124672 → 89088 | 159 → 296 | 1.039 → 1.137 | 49940 → 49594 | 908920 → 985728 |
| Hotel round trip | 1280 → 500 | 130736 → 85760 | 153 → 296 | 0.994 → 1.096 | 9841 → 13130 | 966648 → 983080 |
| Documents | 1000 → 630 | 113408 → 94672 | 150 → 292 | 1.123 → 1.107 | 230268 → 230268 | 850048 → 850048 |

| Fixture | Native wall ms | Qualification ms | IR objects ms | Binding/plan ms | Link/publish ms | Frontend ms | Optimizer ms | Codegen ms |
|---|---|---|---|---|---|---|---|---|
| Queue | 1054 → 385 | 581 → 232 | 89 → 89 | 320 → 3 | 60 → 60 | 286 → 0 | 13.5 → 9.4 | 27.2 → 20.5 |
| Hotel | 1113 → 362 | 579 → 229 | 65 → 67 | 413 → 4 | 63 → 61 | 370 → 0 | 18.5 → 2.5 | 11.6 → 3.8 |
| Documents | 826 → 468 | 586 → 229 | 179 → 180 | 3 → 3 | 57 → 58 | 0 → 0 | 29.2 → 24.8 | 87.6 → 87.9 |

Native wall medians came from separate traced runs. The last three columns are cumulative nested Clang trace categories from the sampled builds. Do not add them to wall time. Qualification accounts for most of the fresh improvement on Documents, which already had zero bindings. Hashing the Clang and LLVM shared libraries alone took 121 ms in isolation. Investigate retained validation without weakening invalidation. Review archive granularity for the larger queue and Hotel executables.

## Remaining boundaries

The SDK publisher still compiles C++ and packages native archives, ABI support and header identities. Consumers check package integrity without preprocessing the headers. Clang, libc++ and exception support remain required. Ordinary LLVM and the C++ reference path remain available. Some lowering still constructs C++ recipe strings for identifiers and needs PHP support from the generator. Stable operation IDs would allow removing that coupling.

Before changing defaults, qualify further module profiles, review raw native modules and model exports, and address the installed threaded executor separately. Check compact sequence decode assumptions and remaining byte-map and boolean-vector projections. Unpublished services need explicit qualification. No automatic application C++ fallback is allowed.

## Change accounting

Relative to RT-C, paired lines per zero-context diff hunk count as changed. Remaining lines count as added or removed. Excludes unrelated worktree changes.

| Area | Added | Changed | Removed |
|---|---:|---:|---:|
| Compiler | 1080 | 61 | 7 |
| Tests | 545 | 3 | 0 |
| Runtime and publisher | 767 | 0 | 0 |
| Contracts | 16 | 0 | 0 |
| Planning including this report | 147 | 14 | 6 |
