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
The inventory verifies the installed inputs against dpkg records and records
SHA-256 for input files, installed files, notices and available APT binary
archive entries. The APT index field identifies the exact .deb in the local
package index. It does not show that an archive was fetched or retained.
The review section lists missing index entries. Source names and versions
are recorded, but corresponding source archives are not included. Versions
are not locked and redistribution review remains open.

## Package and relocate Core or Wide

Run `bash runtime_2/platform/linux/tools/package.sh /tmp/linux-package` with
a new output path. Insert `--wide` before the path to include all twelve Wide
modules. A final argument optionally selects a separate source
checkout. This runs the ordinary boxed SDK installer with cooperative async
and threaded workers, normalizes packaged data permissions for other users,
and emits the compressed SDK, checksums, manifest and prerequisite list.
Use the archive only on trusted local systems pending distribution review.

```sh
cd /tmp/linux-package
sha256sum --check SHA256SUMS
tar -xzf scpp-*.tar.gz
(cd scpp/host-tools && sha256sum --check SHA256SUMS)
env -i PATH= ./scpp/scpp doctor
```

Source packages and licenses are identified inside each bundle. Neither these
checksums nor the launcher manifest check establishes external trust. Verify
the package origin separately before use.

## Consumer requirements

Install the native Ubuntu packages listed in `host-tools/packages.txt` before
going offline. These provide the system dynamic loader, libc, host shared
libraries including libstdc++, shell and system utilities. PHP also needs the
system timezone database (tzdata). External library hashes record observations
on the producer.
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

Both packages carry native Ubuntu startup objects, libgcc, libc_nonshared and
linker scripts under `host-tools/lib/gcc`. The libc script finds libc_nonshared
by filename through the linker's private search directory. The system loader
and libc remain dynamic Ubuntu dependencies. The inventory includes the
original and installed script hashes. Consumers need no GCC or libc development
packages. The files are for generated LLVM IR applications only.

Wide production additionally downloads the exact installed PCRE2 development
package to pair the static engine and notice with its header. The stage installs
PCRE2 and Unicode notices beside the regex archive. The consumer resolves
versioned system libraries for curl, MariaDB, FastCGI, GTK, WebKit and GLib
through native runtime packages. The desktop test uses a virtual display and
session bus in the isolated container. These test services do not ship.

An [optional ARM64 target](../targets.md) supplies a private link sysroot on
Linux x86-64. Its independent archive can be added, rolled back and removed
with the package-local `host-tools/manage-target` helper. Its
[Android commands](../android.md) maintain the private embedded API 33 and
35 targets independently. Android linking requires an external NDK.

Clang C/C++ resource headers,
optional PHP modules and the retained service remain outside this package
qualification. Release work includes locking producer versions and reviewing
licenses and corresponding source obligations.

## Reconcile a local source and notice inventory

Run the offline check from the source checkout against a freshly extracted
host SDK or a detached Linux ARM64 target. It reads the package without
executing its binaries or consulting the producer's APT state.

```sh
python3 -B runtime_2/platform/linux/tools/source_review.py "$sdk" > sources.json
python3 -B runtime_2/platform/linux/tools/source_review.py "$sdk" --sources "$source_dir" > checked.json
```

The first command groups the actual bundled inputs, static PCRE2 package,
copyright owners and Ubuntu common license files by source package and exact
version. It checks copied files, the native libc linker script transformation,
executable permissions, required tool symlinks, detached Wide link libraries
and notice checksums. It compares packages.txt with the declared libraries,
shell utilities and timezone data. It requires the ARM64 descriptor's linker
alias on both x64 profiles. External consumer libraries remain in the SDK
manifest. The report lists any shipped
binary packages missing from the producer's APT index. A null `source_files`
means no local source archive check was requested.

The second command requires a flat, separately verified directory containing
every listed source version's Debian `.dsc` and all files in its
`Checksums-Sha256` field. Descriptor filenames omit the epoch. The checker
matches the full version inside the descriptor and checks member sizes and
SHA-256 without extracting or running source packages. It does not verify
signatures or establish that a source builds a particular binary. Verify the
archive and descriptor origins independently. Source package verification
does not cover the project's own sources or replace review of vendored
timelib, Unicode data and other third-party inputs.
