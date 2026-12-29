# Runtime 2 R01 and R02 checkpoint rehearsal

Doc Status: planning

This focused WSL run starts at `c8b76ce74547231b6ab5f8162f9686779419f6c8`.
It uses the published [R01 provider selection](r01_results.md) and
[R02 backend rollback](r02_results.md) boundaries. It exercises a
disposable route between the ordinary installed preview and Runtime 2
launchers, with separate application cache and product directories.

## Exact inputs

The unchanged [records fixture](../../../compiler/tests/fixtures/lowered_ir/records)
uses `main.phs`, `model.phs` and `pricing.phs` across two namespaces.
All three files match the saved preview source and the joined source.
An identical ordinary manifest selects the three units in each lane.
There are no project dependencies or optional service requests. The
launcher selects the built-in provider closure. Both SDKs exit 180 with
no caller arguments and 104 with one caller argument. Stdout and stderr
are empty.

| Checkpoint | Ordinary backend | Compiler and provider |
| --- | --- | --- |
| Preview | LLVM | `e826418d3cca00c49e01da3d9712c06af550a586` and sealed authored provider `ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127` |
| Runtime 2 | LLVM 2 | Installed sources at `78589cceb390c5d8b2a4705330f5ab491f2bf26c`, unchanged by the docs-only starting pin, and Wide catalog `b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b` |

The exact P01 comparison record uses the above authored provider with
an explicit comparator invocation. Its saved preview checkout
`f8cc23958c74708e0ce425b97705da77aabd081a` does not match that sealed
provider for public launch. The string contract and fingerprint agree,
but the launcher additionally requires
`scpp/detail/physical_storage.hpp` and
`scpp/detail/builder_storage.hpp` in the pinned file inventory.
The rehearsal used the original matching local preview source envelope
from that provider's publication. It replaced the archived experiment's
library-publisher hook with the exact `e826418d3` file. All 2,578 tracked
files in the launcher, compiler and tools matched the release checkout.
The nested preview SDK selection points to the original archive pin,
without altering its inventory. The Runtime 2 lane is a copy of the
previously attested 340-input stage with the unchanged runtime closure.

## Switch and rollback

The driver atomically updates a private checkpoint symlink. Each
checkpoint pairs a launcher and the corresponding application tree.
Calls are sequential. It runs the ordinary `--version`, `check`,
`build`, and `run` routes with a clean environment and
`PATH=/usr/bin:/bin`.

1. Build both preview modes and record the ordinary executable, LLVM
   manifest, native link receipt, emitted IR and object files.
2. Select the Runtime 2 checkpoint with its private generated registry
   intentionally withheld. The launcher reports LLVM 2. Check, build
   and run return the republish diagnostic with status 1 and create no
   application product. Return to preview and rerun both modes. All
   recorded preview bytes and mtimes match.
3. Restore the Runtime 2 registry and select that complete checkpoint.
   Build and run both modes on the identical sources. Its LLVM manifests
   contain the selected fields archive
   `57d32da9c34c998e8abe0f63d54b8971fb81f557ad51d72c7509ee1e3d09485e`.
   They list no application C++ inputs, native sources, support sources,
   helper calls or adapters. The stage lacks the C++ application
   emitter and both Runtime 2 applications link only libc.
4. Switch back to preview, reselect Runtime 2, then return to preview.
   All four warm executable and manifest pairs, native link receipts,
   IR units and object files keep their original bytes and mtimes.
   Neither lane changes the application sources or manifest.

| Mode | Preview executable SHA-256 | Runtime 2 executable SHA-256 |
| --- | --- | --- |
| Debug | `d2adf06a51e85c6eb65756b97b7998687afb96f5a941cb1c216d83ade7e418ed` | `bf74cdafbcbd43a4a6042d4c1106703b06db2634b89a1048376aaf4a45b3266a` |
| Release | `ab711fc85890a230df6dafedcfea1eea0e61806ccbab4b5a0f7f41423f49d41b` | `77048b3c92ce199a1bf434bc2de4c4a306bb30c3ceb1feba0e5187112f68f51f` |

The 50 calls and exact artifact receipts remain with the disposable
driver. A separate one-directory Debug control used both ordinary
launchers on the same project and cache. Both launches worked. Returning
to preview re-emitted its manifest and republished its executable.
Both preview hashes matched their originals, with new mtimes. Ordinary
same-directory invocation therefore provides rebuild-based recovery.
The isolated checkpoint lanes above preserve the exact warm artifacts.

[Switch driver](/tmp/scpp-r2-provider-switch.CUTcQZOz/checkpoint-switch.py) ·
[Command log](/tmp/scpp-r2-provider-switch.CUTcQZOz/events.jsonl) ·
[Artifact receipts](/tmp/scpp-r2-provider-switch.CUTcQZOz/preservation.json) ·
[Preview attestation](/tmp/scpp-r2-provider-switch.CUTcQZOz/preview-source-attestation.log) ·
[Shared-directory control](/tmp/scpp-r2-provider-switch.CUTcQZOz/shared-output-observation.log)

## Replay from the repository

The [rehearsal qualifier](../../../runtime_2/qualification/switch_rehearsal.py)
takes two existing installed SDK roots and a fresh work directory outside
both inputs. It verifies the preview selection and provider archive, the
Runtime 2 compiler revision and installed catalog, and the exact generated
Runtime 2 fundamentals receipt. It records both complete SDK tree fingerprints
and runs the launchers from private copies. The incomplete-registry case
changes only the private candidate copy, with restoration in failure handling.
The qualifier compares the original source trees after the run. It creates
each fixture project from the frozen source files in this checkout.

```bash
python3 -B runtime_2/qualification/switch_rehearsal.py "$NEW_WORK" \
  --preview-sdk "$PREVIEW_SDK" \
  --preview-pin ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127 \
  --runtime2-sdk "$RUNTIME2_SDK" \
  --runtime2-revision c8b76ce74547231b6ab5f8162f9686779419f6c8 \
  --runtime2-profile wide \
  --runtime2-catalog b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b \
  --runtime2-fundamentals 1add21aced9d229de896ae465eb8baeb14c55f7a9a293587382c8d859224d6a2 \
  --shared-directory-control
```

The catalog digest is the SHA-256 of `runtime_2/module.json`. The
fundamentals digest is the SHA-256 of `compiler/generated/fundamentals.json`.
Both are installation-relative paths. The profile argument states Core or
Wide independently of the generated physical profile recorded in the
fundamentals receipt. The optional shared-directory control measures the
two ordinary launchers rebuilding in one disposable project. The switch
rehearsal always keeps each checkpoint's project lane separate.

Look in `identities.json` for selections and SDK fingerprints,
`events.jsonl` for the public launcher calls, and `preservation.json` and
the two artifact receipts for the executable and LLVM evidence.

The released developer command currently chooses its backend from the
selected launcher and keeps products under the ordinary project paths.
The checkpoint link and independent lanes are rehearsal orchestration.
Production deployment still needs an operator-owned checkpoint
selection that keeps the previous launcher, provider, and products
together. This run covers sequential WSL promotion and rollback for the
same unchanged cross-unit program. It does not cover live concurrent
switching, a production default change, or the full release matrix.
