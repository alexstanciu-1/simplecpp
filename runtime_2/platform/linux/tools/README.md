# Linux host tools trial

This private qualification builds native Ubuntu 24.04 host tools for the machine
running the producer, either x86-64 or ARM64. It does not publish binaries.
Use a fresh discardable SDK stage. The following command installs a shell
launcher at `scpp` and `scpp-selector`, preserves the selector PHP entry, and
creates `host-tools/` beside it.

```sh
python3 runtime_2/platform/linux/tools/bundle.py "$sdk"
(cd "$sdk/host-tools" && sha256sum --check SHA256SUMS)
env -i PATH= "$sdk/scpp" doctor
```

The producer needs Python 3.12 and the packages installed by
`.github/workflows/mp-linux-tools.yml`. It reads trusted, installed Ubuntu
packages through dpkg and ldd. PHP CLI and ctype come from the Ondřej Surý PHP
PPA. LLVM 18 and Ninja come from Ubuntu. Each build records the observed package
versions, source package names, architectures, paths, file hashes, loaded PHP
extensions, dynamic dependencies and launcher aliases in `manifest.json`.
Package copyright files and referenced common license texts live in `notices/`.
Checksums provide a local integrity check. Package versions are not locked and
the inventory does not establish redistribution permission or source availability.

## Package and relocate Core

Run `bash runtime_2/platform/linux/tools/package.sh /tmp/linux-package` with
a new output path. A second argument optionally selects a separate source
checkout. This runs the ordinary boxed SDK installer with cooperative async
and threaded workers, normalizes packaged data permissions for other users,
and emits the compressed SDK, checksums, manifest and prerequisite list.
Use the archive only on trusted local systems pending distribution review.

```sh
cd /tmp/linux-package
sha256sum --check SHA256SUMS
tar -xzf scpp-*-core.tar.gz
(cd scpp/host-tools && sha256sum --check SHA256SUMS)
env -i PATH= ./scpp/scpp doctor
```

Source packages and licenses are identified inside each bundle. Neither these
checksums nor the launcher manifest check establishes external trust. Verify
the package origin separately before use.

## Consumer requirements

Install the native Ubuntu packages listed in `host-tools/packages.txt` before
going offline. These provide the system dynamic loader, libc and development
files, GCC startup objects, host shared libraries including libstdc++, shell
and system utilities. PHP also needs the system timezone database (tzdata). External library hashes record the producer's observations.
The consumer resolves compatible libraries from its own distribution. The
private directory supplies PHP with no system ini, ctype, Clang, llvm-ar, LLD,
Ninja and the large LLVM and Clang shared libraries. Host tools use libstdc++
even when the generated application does not.

Run `bash runtime_2/qualification/platform/linux/tool-prepare.sh "$checkout" "$fresh_directory"`
on a prepared native producer with Docker. The test moves the SDK into a
read-only mount with a space in its path. A fresh Ubuntu container runs without
network access, privileges or incoming tool paths. It builds and tests Debug
and Release starters and publishes a library. Only text evidence leaves CI.

The Core test exercises the existing multi-file filesystem application and both
worker wait strategies. The launcher leaves the caller's environment intact.
Private tool lookup is scoped to compilation and SDK inspection. Tests verify
absent, empty and custom PATH values across application, test, standalone and
failed-build paths. A colon in the installation path is unsupported.

Foreign sysroots, Wide development packages, Clang C/C++ resource headers,
optional PHP modules and the retained service remain outside this package
qualification. Release work includes locking producer versions and reviewing
licenses and corresponding source obligations.
