# Linux host tools trial

This private qualification builds native Ubuntu 24.04 host tools for the machine
running the producer, either x86-64 or ARM64. It does not publish binaries.
Use a fresh discardable SDK stage. The following command installs a shell
launcher at `scpp`, retains the existing PHP entry point as `scpp.php`, and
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

This trial stages text and compiler metadata. It does not include C/C++ SDK
headers from Clang, foreign sysroots, Wide development packages, optional PHP
modules or the retained service. The wrapper prepends private binaries to PATH
for the whole command, including child programs. Production integration still
needs scoped tool resolution and a review of licenses and source obligations.
