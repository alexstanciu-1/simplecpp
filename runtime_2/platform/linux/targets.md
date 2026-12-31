# Optional Linux ARM64 target on x86-64

This optional extension builds on the [private host package](tools/README.md).
The native package remains usable without the additional sysroot.

A producer with Ubuntu's `gcc-aarch64-linux-gnu` and
`libc6-dev-arm64-cross` can produce a separate ARM64 Core target archive beside the native SDK.
The x86-64 host package is usable before installing this target. The Core
producer also supplies the detached target for native x86-64 Wide hosts.
To use the latter, separately run
`bash runtime_2/platform/linux/tools/package.sh --wide /tmp/linux-wide`
from the same revision. Extract that host archive into its own directory
and point its `host-tools/manage-target` at the same detached directory.

```sh
bash runtime_2/platform/linux/tools/package.sh --with-linux-arm64 /tmp/linux-dual
cd /tmp/linux-dual
sha256sum --check SHA256SUMS
tar -xzf scpp-linux-x86_64-core.tar.gz
tar -xzf scpp-linux-arm64-target-core.tar.gz
./scpp/host-tools/manage-target add ./linux-arm64
./scpp/scpp targets
./scpp/scpp doctor --target=linux-arm64
./scpp/scpp new demo
./scpp/scpp build demo
./scpp/scpp build demo --target=linux-arm64 --release
```

The helper uses the bundled PHP binary and needs write access only to
`scpp/targets/`. Supply a trusted, unpacked target directory after verifying
the archive. A checksum detects accidental changes. The test archives have
no external signature.

The helper checks the compiler and native catalog identity, stages only
listed files, and verifies their hashes before selecting the new generation.
A failed check leaves the previous selection active. `manage-target rollback`
exchanges the last two successful generations. `manage-target remove`
deselects and removes both generations, including their sysroots. Removing a
target leaves existing project products intact. Use target-specific clean
before removal to discard them. Readers share a directory lock during foreign
compilation. Updates and removal take the exclusive lock and replace the
selection file atomically.

The selector uses the native installation. Arguments after `--` belong to the application.
Native builds retain `build/debug` and `build/release`. Foreign products and
caches use `debug-linux-arm64` or `release-linux-arm64` under `build/` and
`.scpp/`. Use `scpp clean demo --target=linux-arm64` to remove only that
target's managed outputs. Foreign `run` and `test` are refused.

The private sysroot supplies the ARM64 startup objects, C runtime link inputs,
system loader and GCC support files needed for generated LLVM IR. It includes
no development headers. The produced ELF uses the target machine's loader
and libc.

The target workflow publishes no binary artifacts. A native x86-64 runner
records the original and edited Core application digests in Debug and Release.
In parallel, the native ARM64 runner rebuilds these applications with an
emulated x86-64 package host, executes the local results in an offline native
ARM64 container and rechecks their hashes. A final job compares both sets of
digests and rejects missing or different results.

## Private Wide target

Publish Wide on a native ARM64 machine with the dependencies in the
[host tools workflow](../../../.github/workflows/mp-linux-tools.yml). Use the
same source revision as the x86-64 host package and the unpacked ARM64 Core
target. On that ARM64 producer, run the following from the source checkout.

```sh
bash runtime_2/platform/linux/tools/package.sh --wide /tmp/arm-native
(cd /tmp/arm-native && sha256sum --check SHA256SUMS && tar -xzf scpp-linux-arm64-wide.tar.gz)
python3 -B runtime_2/platform/linux/tools/wide_target.py /tmp/linux-dual/linux-arm64 /tmp/arm-native/scpp /tmp/wide
```

The target combines the native ARM64 compiler catalog, runtime archives and
notices with the Core cross sysroot. Ten versioned link inputs come from
the ARM64 producer's Ubuntu libraries for curl, MariaDB, FastCGI, GTK,
WebKit, JavaScriptCore, GLib, GIO, GObject and JSON-GLib. The producer
verifies the ELF machine, observed SHA-256 and dpkg records. The Core
sysroot supplies libm. The target receipt records each package version, file
hash and copyright notice. Generated applications resolve the shared
libraries they use on the target machine. The sysroot supplies link inputs
only. Redistribution and corresponding source review remain open.

Install a trusted, unpacked Wide target with
`./scpp/host-tools/manage-target add /tmp/wide` on a Core or Wide x86-64 host.
Use `./scpp/host-tools/manage-target rollback` to reselect a previously
installed ARM64 Core generation. Native module availability stays unchanged.

The desktop receipt always identifies the producing x86-64 Core catalog.
A Wide host verifies its own native files and additionally pins the five Core
host hashes in `linux_arm64_host` inside `host-tools/manifest.json`. Its
producer recreates the Core metadata in a separate temporary stage and
checks the compiler identity. Only the WebView observation archive and
the corresponding target hash in the generated catalog may differ between
the two profiles. Desktop installation and selection compare every target
host hash against the Core pins. Earlier Wide archives without these pins
remain usable for native applications and Android. Repackage the host to add
desktop targets. The detached archives retain their original format.

The [qualification workflow](../../../.github/workflows/mp-linux-target.yml)
keeps binary payloads local to each runner. The native x86-64 runner uses a
disposable ARM64 producer under emulation to create the target archive. It
then uses a fresh **native x86-64** Core SDK to install the prebuilt target
offline, reject an incomplete library receipt, build Debug and Release
applications and roll back. A fresh Wide x86-64 package repeats these checks
using the same mounted targets, exercises the native services with the ARM64
Core target selected, and compares its ARM64 outputs to those from the Core
host. Each consumer sees no producer filesystem,
system cross toolchain or development packages.

A native ARM64 producer builds independent references and supplies native
service libraries for a second installation under x86-64 emulation. That
cross build must match both local references byte for byte before execution
on native ARM64 in an offline Ubuntu image with the curl runtime. The final
job compares the native x86-64 cross builds to the native ARM64 references.
Only digests cross jobs. The fixture exercises PCRE2 replacement, JSON and curl
handles. Desktop execution has separate native qualification.

## Offline receipt comparison

Use the extracted directories from the same qualification run. The checker
reads files locally and never fetches or executes target binaries.

```sh
python3 -B runtime_2/platform/linux/tools/source_review.py linux-arm64 > core-sources.json
python3 -B runtime_2/platform/linux/tools/source_review.py wide --core linux-arm64 > wide-sources.json
```

The check compares each extracted tree against its receipt, including the
compiler identity, source notices, package notices and private link inputs.
The Wide target retains all fifteen Core sysroot inputs and adds ten ARM64
service libraries. Core package and source versions, compiler and host pins,
and copied notices must match. Both published timelib notices and the
published Unicode notice must match the corresponding Core source notices.
The replay keeps the two reports on the runner and logs their source versions,
unindexed binary package names and receipt digests. Source archive contents
remain unchecked unless a separately verified directory is supplied through
`--sources`. A successful comparison establishes internal consistency only.

The target workflow checks both reports for unindexed binary packages. Only
the native ARM64 runner downloads source archives. It requests the Wide
union once, after the offline replay, and checks that every Core source
version, binary package and role is also present. The additional
`cross-build-source` rows map the Ubuntu cross binary versions back to GCC
and glibc revisions by removing the final `crossN` suffix. They supplement
the cross-toolchain-base and gcc-N-cross wrapper sources. This mapping
identifies candidate source revisions for inspection. It does not establish
which source trees the distribution build actually used.

To replay the offline part with the same archive directory, run

```sh
python3 -B runtime_2/platform/linux/tools/source_review.py wide \
  --core linux-arm64 --sources "$source_archives" > checked.json
jq -e '.unindexed_packages == []' checked.json
```

The check requires matching source descriptors and every listed member,
including their byte counts and SHA-256 digests. Source archives remain
on the runner. The workflow logs the digests only.
