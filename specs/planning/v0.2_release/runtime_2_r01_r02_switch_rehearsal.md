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

## Published candidate replay and warm rejection

The existing qualifier passed again at exact published
`b4473b5fbac4bb084420e9196832617d46b2b3c5`. It ran 56 ordinary
launcher calls, including the shared-directory control, using new private
copies. The preview kept its sealed provider
`ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127`
and selected LLVM. The Runtime 2 Wide stage selected LLVM 2 and verified
342 compiler files at digest
`01b4dc031a10f1f196d50b30c5683c9255cef987b0cc4f111b504f2db8d3b702`.
It used the Wide catalog
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`
and fundamentals receipt
`660fa0fdcaa9a63cd2cbb818ba83e27ef1672a120198103b50da87c75a659af3`.
Both SDK input trees and all three source files in each lane were
unchanged.

Both ordinary backends emitted LLVM manifests without application C++,
native/support source entries, helpers, bindings or fallback adapters.
Both Runtime 2 products linked the verified fields archive and had libc
as their only direct dynamic dependency. The unchanged program exits
180 with no arguments and 104 with one argument, with empty stdout and
stderr in both build modes. These executable SHA-256 digests also
matched after rollback and re-selection.

| Mode | Preview LLVM | Runtime 2 LLVM 2 |
| --- | --- | --- |
| Debug | `d2adf06a51e85c6eb65756b97b7998687afb96f5a941cb1c216d83ade7e418ed` | `e3617f4102697a648a192db7edd91e874253ab19bd42de1246043607ce8d592b` |
| Release | `ab711fc85890a230df6dafedcfea1eea0e61806ccbab4b5a0f7f41423f49d41b` | `fd511af5a1296e347125188d4e7b476a1b03940f0c420a482334f623949dc142` |

After both lanes were warm, an additional control withheld the Runtime 2
registry again. In Debug and Release, each `check`, `build` and `run` call
exited 1 with `Republish the standalone runtime_2 compiler catalog`.
Every rejection preserved the complete 56-entry artifact inventory across
the two lanes, including each executable, manifest, native receipt, IR
unit and object hash and mtime. Restoring the exact registry bytes recovered
the Runtime 2 lane. Preview recovered its warm products on selection and
was the final active checkpoint. The separate shared-directory control
reproduced the incoming Preview Debug executable and manifest hashes
through a rebuild with new mtimes.

[Identity receipts](/tmp/scpp-r2-exact-switch-b447.OgtrGYnd/rehearsal/identities.json) ·
[Standard launcher calls](/tmp/scpp-r2-exact-switch-b447.OgtrGYnd/rehearsal/events-standard.jsonl) ·
[Rollback artifact snapshots](/tmp/scpp-r2-exact-switch-b447.OgtrGYnd/rehearsal/preservation.json) ·
[Warm rejection control](/tmp/scpp-r2-exact-switch-b447.OgtrGYnd/rehearsal/warm-rejection.json) ·
[Shared output control](/tmp/scpp-r2-exact-switch-b447.OgtrGYnd/rehearsal/shared-output.json)

## Composed Core rehearsal after keyed expiry

At `e2c283ae704060a567af8113fa127b49881cb760`, the installed Core
SDK passed 56 ordinary launcher calls alongside the matched relocated
Preview SDK. Both build modes selected the expected targets with
their respective private checkpoints. The incomplete Runtime 2
checkpoint rejected, valid SDKs produced LLVM application inputs,
and switching back reproduced the prior Preview output. The
shared-directory control passed and the two supplied SDK inventories
stayed unchanged.
[Switch events and preservation receipts](/tmp/scpp-r2-keyed-expired-joined.fsFzbsrq/switch-rehearsal)

## Core freeze preflight at `9edc6cba0`

The existing qualifier passed all 56 ordinary launcher calls at exact
`9edc6cba0a3344271609f6875c178c06ed2e41bb`. The Core stage was built from
`6de2b4b5703d1890933b31b1d1078a191c9aaa6d`. Only the support evidence
note changed between those commits, and the qualifier attested all 342
staged compiler inputs to the requested revision. The compiler inputs
digest is `a7efaf0904848180ded8c0fe5a4a50fb2fd8fe0f1986783a1ea7cd91197d385a`.
The matched Preview installation uses the sealed `ce2bb599…` provider and
has installed tree digest
`d14b3969b86cee7f3f116eb8220b62f16cee8c4297e771107e8d4e909456fc89`.

The separate lanes selected LLVM and LLVM 2 in Debug and Release. The
private Core lane with its registry withheld rejected `check`, `build`,
and `run` before its first successful build. Restoring the registry
recovered that lane. The successful Runtime 2 builds used the installed
fields archive, had only libc as a direct dynamic dependency, and emitted
no application C++ or fallback. Both SDK input trees and all 56 recorded
warm artifact hashes and mtimes survived the subsequent switches. The
final checkpoint selected Preview. The shared-directory Debug control
reproduced the incoming Preview executable and manifest hashes with newer
mtimes after returning from Runtime 2. That lane recovered through a
rebuild. The warm-registry rejection experiment above remains a separate
check from this replay.

```bash
PREVIEW_SDK=/tmp/scpp-r2-provider-switch.CUTcQZOz/preview/sdk
RUNTIME2_SDK=/tmp/scpp-r2-frame-call-styled.m4vdbauz/core
NEW_WORK=$(mktemp -d)/rehearsal
python3 -B runtime_2/qualification/switch_rehearsal.py "$NEW_WORK" \
  --preview-sdk "$PREVIEW_SDK" \
  --preview-pin ce2bb5992f1ff75bb6a727765ec0e49c38e893575455b04cd77713894c65d127 \
  --runtime2-sdk "$RUNTIME2_SDK" \
  --runtime2-revision 9edc6cba0a3344271609f6875c178c06ed2e41bb \
  --runtime2-profile core \
  --runtime2-catalog ec778c313aff097bd1e17fead46da32deaabc28abd37a6cce45836096292f9d3 \
  --runtime2-fundamentals 9894029c2a1675e97cc40c8c9febbf43d3e31ceebbe2de9741c0729720501ccb \
  --shared-directory-control
```

For freeze, run from the exact frozen checkout with an installed stage
attested to that revision, its profile and both receipt hashes, the matched
installed Preview launcher and sealed provider, and a fresh writable work
path outside both SDKs. The qualifier's pinned launcher environment uses
`PATH=/usr/bin:/bin`. The Core witness ran with the ordinary WSL PHP and
LLVM toolchain and needed no hosted services or Wide dependency view.
Keep both private copies and allow space for their application products.
The switch affects only the disposable checkpoint link.

[SDK identities](/tmp/scpp-r2-switch-9ed.x5i4KmEj/rehearsal/identities.json) ·
[Launcher calls](/tmp/scpp-r2-switch-9ed.x5i4KmEj/rehearsal/events.jsonl) ·
[Separate-lane preservation](/tmp/scpp-r2-switch-9ed.x5i4KmEj/rehearsal/preservation.json) ·
[Same-directory control](/tmp/scpp-r2-switch-9ed.x5i4KmEj/rehearsal/shared-output.json)
