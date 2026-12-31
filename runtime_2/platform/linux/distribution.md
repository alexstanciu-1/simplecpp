# Linux package inventory

These Ubuntu 24.04 archives are private qualification inputs. Review the
records for the actual producer and architecture before considering any
distribution. The inventory describes file origins and dependencies. It
does not determine redistribution rights.

## Which files travel with each package?

| Payload | Inside the archive | Supplied externally |
| --- | --- | --- |
| [Core or Wide host](tools/README.md) | PHP CLI and ctype, Clang, LLD, llvm-ar, Ninja, LLVM and Clang shared libraries, GCC and libc link inputs, installed SDK sources and providers | Ubuntu host loader, shared libraries, shell, core utilities, ldd and timezone data in `host-tools/packages.txt` |
| Core application | Generated executable and statically linked provider code | Target loader and libc. Numeric power can additionally use libm. |
| Wide application | Selected provider code, including static PCRE2 for regex and timelib for relative dates | Selected service libraries, their dependencies and desktop services where used |
| [Optional ARM64 Core](targets.md) | Cross sysroot with startup objects, link inputs and ARM64 copies of the loader, libc, libm and libgcc_s, plus the target SDK | Runtime copies of the loader and selected libraries on the ARM64 system |
| Optional ARM64 Wide | Core sysroot plus ten versioned ARM64 service libraries for linking and the ARM64 Wide providers | Runtime copies of the selected libraries on the ARM64 system |
| [Android](android.md) | Runtime 2 archives, embedded header, target receipts and JNI adapter source | NDK, Android SDK, Java, app shell and signing tools. The app supplies its own linked JNI library. |

For the desktop host, `host-tools/manifest.json` distinguishes the original
dependency paths of each tool in `links`, the packaged files in `bundled`,
and system-provided libraries in `external`. The two packaged shared
libraries are `libLLVM.so.18.1` and `libclang-cpp.so.18.1`. The compiler
tools use external libstdc++ and libgcc_s. PHP can use the system PCRE2
shared library independently of the static PCRE2 engine in Wide. The
manifest's `application_base` identifies the loader and libc. The
`application_libraries` table lists optional direct link inputs available
to applications. Inspect each executable's ELF dependencies for its actual
subset. GTK, WebKit and other desktop libraries have additional runtime
dependencies resolved by the Ubuntu package manager.

The ten Wide service libraries are curl, FastCGI, MariaDB Connector/C,
GTK 3, GLib, GObject, GIO, JSON-GLib, JavaScriptCore and WebKit. Their
native runtime packages stay external to the host SDK. When an ARM64 link
copy travels in the optional target, its package record and copyright file
travel alongside it. The Core sysroot already supplies the libm link input.

## Notice and provenance checks

- The host and the detached target each have their own `notices/` directory.
  The package records identify the source package, version, architecture,
  installed file and copyright file owner. The inventory follows explicit
  `/usr/share/common-licenses/` names from each shipped notice and includes
  those texts under their referenced names. `common_license_references`
  records the mapping and `notice_checksums` covers the directory.
- `runtime_notices` records SHA-256 for the staged timelib and Unicode
  source notices where present. Wide also records the published timelib,
  Unicode and PCRE2 notices. The source and published copies must agree.
- For Wide, the package producer verifies the downloaded PCRE2 development
  package against the APT archive index, then compares its static library
  and copyright file with the published engine receipt. The package record
  is in `regex.package`. For the other inputs, an APT entry identifies
  the indexed binary package. The installed files are checked against dpkg
  records. A matching index entry alone does not establish that the producer
  retained an archive.
- After extracting a trusted package on the producer, use
  `python3 -B runtime_2/qualification/platform/linux/tool-inventory.py "$sdk"`.
  The check runs ldd on trusted tools and checks whether their private
  dependencies resolve inside the relocated package. It also checks
  prerequisites, notice digests and deliberate omissions in a scratch copy.
  On an ARM64 Wide producer it checks the optional service inputs against
  the installed system libraries. The detached Core check accepts the
  unpacked ARM64 target directory.

The inventory does not include corresponding source archives, a public SDK
license, authenticated distribution metadata or version locks. Release
review still needs decisions on those items, the applicable notices and
terms for the exact shipped components, and any source delivery obligations.
