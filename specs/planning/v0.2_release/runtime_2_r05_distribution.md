# Runtime 2 R05 archive relocation

Doc Status: planning

The Wide SDK staged from `1e6095413` relocates as a local tar.gz. The
first extracted SDK failed the unchanged R05 workflow at the generic
`export data struct Values<T>` in the ordinary library fixture. The same
file failed at the same line in a private copy of the complete stage
before packaging. The parser gate introduced for nominal readonly
projections required the nominal `is_data` flag on the generic
declaration. The generic family had previously been admitted through
its distinct prepared declaration kind. Restoring that parser arm
preserves the generic library and the existing nominal projection
validation. A mutable checked projection and an exported data class
still fail.

## Payload and replay

The repository's release workflow produces an active source ZIP. The
Runtime 2 staging script produces an installed directory. This replay
packages the runtime payload of that directory with a local tar.gz
recipe. Its top-level files are `scpp`, `scpp-selector`, `compiler/`,
`runtime_2/`, and `tools/`. This keeps the installed type registry,
target and service receipts, canonical text and cooperative selections,
runtime catalog and its pinned archives, selector helper, API generator
files and the verified sparse authored source. Publisher sources,
publisher working directories and test scripts from the staging root
were excluded. Store the launcher executable bits and the SDK-relative
layout when transferring this payload.

```bash
mkdir -p "$PAYLOAD/simplecpp" "$EXTRACTED"
cp -a "$PRIVATE_SDK"/{scpp,scpp-selector,compiler,runtime_2,tools} "$PAYLOAD/simplecpp/"
tar --sort=name --format=gnu --mtime=@0 --owner=0 --group=0 --numeric-owner \
  -C "$PAYLOAD" -cf - simplecpp | gzip -n > "$ARCHIVE"
tar -xzf "$ARCHIVE" -C "$EXTRACTED"
PHP=php8.5 XDEBUG_MODE=off python3 -B compiler/tests/compiler_capabilities/release/workflow.py \
  "$NEW_WORK" --runtime2-stage "$EXTRACTED/simplecpp"
```

The two fixed tar.gz runs from the same private input produced identical
2,828,082-byte archives with SHA-256
`38a3db48661ce54348b153a8cca2f733f73ae1eb8ffd2bcf13b2272856ee4dd4`.
This establishes repeatable packaging of one staged directory. The fixed
parser matches `4e160653a`. The catalog digest is
`b7d417ee4e33add6ed4580f0040da24ac0b5c6c5f452f37c6950e8c63e86626b`.
All twenty selected ordinary package interfaces and their archive members
passed a digest readback. The sparse authored source matched its receipt
and the numeric alias points at its staged descriptor.

The extracted launcher returned `Simple C++ 0.2.0-dev`, target
`x86_64-linux`, backend `LLVM 2`. The unchanged R05 driver passed all 43
calls against a relocated copy of the extracted tree. It covered
`check`, `build`, `run` and `test`, source and archive dependency
selection, missing host tools, receipt and registry restoration, and the
Wide filesystem queue example. The installed selector qualifier passed
both build modes on the extracted SDK using ordinary `scpp.selector`
and reproduced the prior selector archive pin.

A second driver ran the unchanged R05 library and client directly from
the extracted installation with a fresh project outside the checkout
and `PATH=/usr/bin:/bin`. Public `check` published the source dependency
while leaving the application unbuilt. After ordinary library
publication and source removal the application used detached
`234d1ee749a12181cad22428933f1d9d40d18afd34c9c2296cd7cdf24f2c8220`.
Five cases rejected public `check`, `build`, and `run` in Debug and
Release: missing library manifest, missing or corrupt ordinary archive,
and missing or corrupt selected SDK fields archive. Restoring the exact
bytes recovered the previous application output. Both executable and
LLVM manifest digests and mtimes remained unchanged for every failure
and recovery. Both clients linked the verified archive inputs through
LLVM without application C++ or fallback.

```bash
python3 -B "$RECOVERY_DRIVER" "$PRIVATE_EXTRACTED_SDK" \
  "$PWD/compiler/tests/compiler_capabilities/standard_collections" "$NEW_RECOVERY_WORK"
```

The recovery driver temporarily removes and corrupts a selected SDK archive,
then restores it. Use a disposable extraction.

[Workflow log](/tmp/scpp-r2-r05-package.lRVZRhSP/workflow-fixed.log) ·
[Selector log](/tmp/scpp-r2-r05-package.lRVZRhSP/selector-fixed.log) ·
[Recovery log](/tmp/scpp-r2-r05-package.lRVZRhSP/direct-recovery.log) ·
[Recovery driver](/tmp/scpp-r2-r05-package.lRVZRhSP/relocated-recovery.py) ·
[Catalog inventory](/tmp/scpp-r2-r05-package.lRVZRhSP/catalog-inventory.tsv)

## Distribution boundaries

The replay used the existing Ubuntu 24.04 WSL x86-64 host with PHP CLI
8.5.7, Clang 18.1.3, GNU binutils 2.42 and glibc 2.39. The local archive
contains the SDK, while host executable resolution, linking, libc, and
any additional shared libraries still come from the destination system.
The fresh hosted Wide test remains governed by the separate dependency
and display setup in the
[joined review](runtime_2_alpha_joined_review.md#wide-host-dependency-preflight).
This replay ran the filesystem example and detached library and selector
clients. The hosted Wide module cases and cold deployment to a clean host
remain separate qualification.

The remaining distribution tooling work is to freeze the installed SDK
payload and identity, host prerequisites, and transfer through the
reviewed release workflow. The existing active-source release attachment
does not publish an installed Runtime 2 SDK. The tar.gz and checksum are
local evidence for this layout and host. No dev002 run was used.

## Repeatable installed archive qualification

The repository's [distribution qualifier](../../../runtime_2/qualification/distribution.py)
accepts a staged Core or Wide SDK and an independent compiler revision,
catalog pin, and generated fundamentals pin. It checks the staged compiler
and package inputs, packages the runtime payload twice with normalized
ownership and timestamps, compares the archives, and rechecks the extracted
files and package IDs. The unchanged R05 public workflow consumes a private
relocated copy through PHP 8.5 and Clang. A successful run writes the archive
SHA-256, source and extracted identities, and launcher call count to
`distribution.json`. The supplied SDK remains untouched.

```bash
XDEBUG_MODE=off python3 -B runtime_2/qualification/distribution.py \
  "$SDK" "$NEW_WORK" --revision "$REVISION" --profile "$PROFILE" \
  --catalog "$CATALOG_SHA256" --fundamentals "$FUNDAMENTALS_SHA256"
```

This command qualifies a local archive with the destination host's existing
tools. Publication through release tooling and clean-host hosted module
qualification remain open.

At `75fdd6ab6`, Core and Wide each passed all 43 public workflow calls from
their extracted payload. Both installations verified the 340 staged input
files. Separate runs rejected a wrong catalog pin and a work directory inside
the supplied SDK before creating output.

| Profile | Archive bytes | SHA-256 |
| --- | ---: | --- |
| Core | 1,614,689 | `4094fba871146d6e0a480da7b6e034f52660c04359c0d98837f3a1291a2bd44c` |
| Wide | 2,805,366 | `8d35f30aeafed41b1ce71b4614ea896b6fb9eaa08af7445fa09251d8f21fb9a8` |

[Core receipt](/tmp/scpp-r2-r05-75fdd-core.2iexlnwp/package/distribution.json) ·
[Wide receipt](/tmp/scpp-r2-r05-75fdd-wide.lccjso25/package/distribution.json)

After the compiler cleanup commits were joined, both profiles repeated the
same 43-call workflow at `765116f2a`. The archive hashes are recorded in the
new receipts alongside the exact compiler and package identities.
[Joined Core receipt](/tmp/scpp-r2-alpha-765.2j9qh5k8/package-core/distribution.json) ·
[Joined Wide receipt](/tmp/scpp-r2-alpha-765.2j9qh5k8/package-wide/distribution.json)
