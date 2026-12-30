# Linux and POSIX platform evidence

Doc Status: planning

The [Beta decisions](../README.md#beta-platform-baselines) set the targets.
This inventory covers source `f284df1`. The [Linux probes](../../../../runtime_2/qualification/platform/linux/)
are isolated from SDK selection. They do not broaden the published Alpha support
statement. Paths below are relative to the repository root.

## MP-01 extraction order

1. **Separate compiler host, target and execution.** In
   `compiler/host/developer.php`, version output and the Runtime 2 facts path
   assume x86-64 Linux. `llvm_toolchain.php` accepts an x86-64 GNU triple and
   `llvm_qualification.php` matches the ELF x86-64 linker plan. Bind a desktop
   target to its own validated triple, LLVM layout, CPU floor, tool arguments,
   object machine, link inputs and generation identity. Refuse stale or
   cross-target cached artifacts before launch. The private embedded target
   path is a smaller proof.
2. **Remove publication assumptions together.** At the base,
   `git grep -l linux-x86_64 -- 'runtime_2/publish*.php'` lists 23 files.
   `compiler/05_backend/emit_llvm_2/target.php` checks the PHP host, hardcodes
   Linux SONAMEs in `SYSTEM_COMPANIONS`, and validates individual ABI roles.
   Move these facts to trusted target records. Keep fixed direct calls and
   verify signatures and linked artifacts against selected headers. Qualify
   the five-word mutex and six-word condition in `runtime_2/workers/pool_loop.phs`
   against `runtime_2/qualification/worker_host/probe.c` per target before
   enabling threaded workers.
3. **Start with file stamps.** The measurements below show why even two
   Linux targets cannot share the x86-64 record. The isolated `stamp.c`
   uses one following stat, captures errno before cleanup and leaves both
   outputs alone on failure. Its caller supplies validated path storage.
   Keep the public size check in `runtime_2/filesystem/stamp.phs`. For
   integration, bind a private SDK role and translate the captured code
   into the agreed status, domain and native code at the operation boundary.
   Follow with scans, physical identity, snapshots, pins and locks. Preserve
   successful false for contention and the existing output on failures.
4. **Separate OS behavior from shared algorithms.** Extract the clock,
   stream, socket, child, resource and GUI services listed below. Keep
   lifetime and ordered effects in authored code. Qualify actual runtime
   availability separately from a successful link.
5. **Relocate the host.** `runtime_2/scpp` uses env PHP and
   `runtime_2/stage.sh` uses Bash, rsync, GNU realpath and install.
   `publish_checkout_sdk.sh` switches symlink generations via GNU mv -Tf.
   Preserve atomic publication and readers of the old generation. Separate
   build tools from installed dependencies. Verify bundled PHP and LLVM,
   external libraries, notices and checksums with no checkout or system PHP.

## Wide inventory

Service candidates refer to the current implementation under `runtime_2/`
unless a compiler path is given. A POSIX API still needs target-specific
headers, constants and a verified calling convention.

| Module | Reusable behavior | Target boundary and evidence |
| --- | --- | --- |
| numeric | Checked words and binary64 arithmetic | Bind pow using the target math ABI. The compiler's numeric_power_math.json pins libm.so.6. |
| datetime | Authored date logic and POSIX time conversion | datetime/utc_abi.c fixes struct tm geometry. clock_abi.c fixes clock selectors, EINTR and clock_nanosleep. Recheck local time and math dependencies. |
| filesystem | Lexical POSIX paths, byte sorting and descriptor operations | filesystem/platform.phs returns false for Windows. snapshot_abi.c and scan_abi.c fix stat, dirent and glibc errno. pin_abi.c uses GNU strerror_r. stage_abi.c uses mkostemp. lock_abi.c uses flock. |
| io | Byte streams, CSV and AF_UNIX semantics | io/abi.c assumes LP64 positions and addressable stdio globals. io/unix_endpoint.c uses accept4, SOCK_CLOEXEC and MSG_NOSIGNAL. Qualify descriptor inheritance and signal handling per OS. |
| json | Authored reader, writer and UTF-8 validation | json/boxed_number_abi.c binds locale_t, LC_NUMERIC_MASK and strtod_l. Preserve locale-independent binary64 parsing. |
| regex | Capture, replacement and callback algorithms | regex/abi.c checks PCRE2-8 offsets, flags and little endian. publish_regex.php needs target archive bytes plus the engine_input.php receipt and notice. Check JIT availability separately. |
| process | POSIX pipes, shell, wait and socket operations | process/child.c uses pipe2 and mkostemp. compiler/metadata/process_shell.json requests glibc mode re. The LLVM 2 process_current_rss.php embeds /proc/self/statm. peak_abi.c fixes getrusage storage. Convert platform units before returning KiB. |
| curl | Authored options and response processing | curl/lifecycle.c and capture.c mediate libcurl. Test the target headers, libcurl.so.4 dependency, TLS setup and actual transfer separately. |
| mysqli | Authored typed rows, retained slots and statements | mysqli/lifecycle.c and link_probe.c require compatible Connector/C headers and library. libmariadb.so.3 resolution alone says nothing about a live server. |
| ui | Owned widget and event semantics | ui/host.c binds GTK 3, pthread ownership and gtk_init_check. Check unavailable display and real event delivery independently. |
| webview | Host readiness, attachment and event delivery | webview/host.c needs WebKitGTK, JSC, GIO and JSON-GLib. Asset traversal uses O_PATH, no-follow directory handles and /proc/self/fd. Preserve confinement and identity through renames. |
| fcgi | Request, response and cleanup policy | fcgi/host.c uses libfcgi, pthread_once, poll, Unix sockets and device/inode checks before unlink. The [current contract](../../../fastcgi_module.md) scopes this host to Linux. Review other providers explicitly. |

The verified v0.1 archive (source `afb1f684`) records Linux flock contention
in `runtime/include/modules/filesystem/file_lock.cpp` and VmRSS/VmHWM plus
a getrusage fallback in `runtime/include/scpp/detail/process_memory.hpp`.
The later `runtime/src/process/memory.inc` reads statm. These are comparison
points only. No historical implementation is imported or required by the probes.

## Measurements and replay

From the repository root, choose the actual host and architecture.
The scripts require Ubuntu 24.04, Python 3.12, PHP 8.5, Clang/LLVM 18,
LLD 18 and libc++ headers. The authored smoke also uses rsync, jq and binutils.

```bash
lane=runtime_2/qualification/platform/linux
python3 "$lane/check.py" wsl2 x86_64
python3 "$lane/check.py" linux x86_64
python3 "$lane/check.py" linux aarch64
bash "$lane/smoke.sh" "$PUBLISHER_CHECKOUT" "$FRESH_OUTPUT"
python3 -B "$lane/installed.py" wsl2 "$WIDE_TAR_GZ" 83500789614a359c7f202bff3f8c154c975a308cbeba0b9304b0785f1fe69689
```

[Native ABI run at 77ae1e2](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741480715)
passed both architectures. Clang 18.1.3 emitted LLVM IR for the C boundary.
LLVM ar archived its object and LLD linked the independent C consumer.
The libc++ check parses the version header. The executable checks exact
bytes, non-UTF-8 names with backslash, whole seconds, symlinks, no-follow
rejection, shared lock contention, descriptor aliases and pinned reads
after rename. These tests run on the runner or guest scratch filesystem.

| Ubuntu 24.04 | CPU argument | stat size | mode offset | O_NOFOLLOW | Header probes |
| --- | --- | ---: | ---: | ---: | ---: |
| Native x86-64 | -march=x86-64-v2 | 144 | 24 | 131072 | 12 |
| Native ARM64 | -march=armv8-a | 128 | 16 | 32768 | 11 |
| WSL2 x86-64 | -march=x86-64-v2 | 144 | 24 | 131072 | 12 |

The ARM64 run omits the incompatible x86-64 snapshot assertions and checks
the measured fields independently. Both native targets reported offsets
48 and 88 for size and modification seconds. ARM64 Clang reports
`aarch64-unknown-linux-gnu` and layout
`e-m:e-i8:8:32-i16:16:32-i64:64-i128:128-n32:64-S128`. The x86-64 measurements
agree with the checked-in Linux metadata. No exact-minimum CPU hardware was
required, and these compiler arguments do not certify every dependency.

WSL2 Ubuntu 24.04.3, kernel 6.6.87.2-microsoft-standard-WSL2, PHP 8.5.7,
glibc 2.39 and Clang/LLD 18.1.3 passed. The native mode rejected that guest.
At `e07f4dd`, the installed check verified the Alpha Wide archive for
`1fab511c` by SHA-256, extracted it under a path containing spaces, and
ran check and Debug build on filesystem_stamp_cast. With the SDK moved and
PATH empty, the product returned `1:1700000000:5` for both the raw name and
its symlink. This covers one installed program. Windows-host build identity,
mounted Windows filesystems, full Wide replay and clean-host packaging remain
separate. The local private x86-64 smoke also passed with only libc.so.6
listed in DT_NEEDED.

[Native archive run at e07f4dd](https://github.com/alexstanciu-1/simplecpp/actions/runs/52741998009)
used a separate read-only checkout of publisher `8813353` on Ubuntu 24.04.5
x86-64 and ARM64 with PHP 8.5.14 and Clang 18.1.3. Both jobs published
the authored archive, verified its manifest digest, linked a C17 host at
-O2 and checked the ELF machine. Each listed only libc.so.6 in DT_NEEDED.
Both executables passed invalid-input and short-buffer preservation checks,
reported the correct OS and architecture, and returned NeedsHost, Available,
NeedsHost, Unavailable and Unavailable for the injected host transitions.
Each reported successful text, vector, checked failure and retry checks with
one cleanup. These are simulated readiness observations. A real WebView,
an installed ARM64 SDK and the full Core and Wide matrix remain open.
The workflow stores the native facts, manifest, ELF inspection and reports
per architecture. For a joined replay use that checkout as the publisher
and record its revision separately from these pinned results.

## Relocated Linux packages

The [native package jobs](https://github.com/alexstanciu-1/simplecpp/actions/runs/52755873218)
use a single checkout of `59e640d`. The two Ubuntu 24.04 hosts produce
[Core and Wide packages](../../../../runtime_2/platform/linux/tools/README.md).
Each consumer mounts the relocated SDK read-only in a fresh container with
network access disabled. The incoming PATH is empty for the starter. Neither
system PHP, Clang, LLD and Ninja nor the libc, GCC and Wide development
packages are installed. The private tools include PHP CLI with ctype, Clang,
llvm-ar, LLD, Ninja, LLVM shared libraries and native startup and link inputs.

Debug and Release checks cover a starter, the frozen Core CLI case and the
Wide desktop selection. The Wide fixture requests twelve named modules and
exercises regex and a GTK/WebKit window on a virtual display. DRI3 hardware
acceleration is unavailable in this setup. Both worker wait strategies and
library publication also run. Separate checks cover absent, empty and custom
PATH values on successful and failed compiler paths. The application inherits
the caller's value. Coverage is limited to these cases.

### Package records

The native jobs verify dpkg records for each copied binary and its copyright
file and require an indexed SHA-256 for the corresponding binary package.
They record archive filenames, original and shipped file hashes, Debian
source package and version, notice package owner and hash in
`host-tools/manifest.json`. The following versions were observed on both
architectures. The workflow retains text evidence only.

| Input | Binary package version | Debian source |
| --- | --- | --- |
| PHP CLI and ctype | 8.5.13-2+ubuntu24.04.1+deb.sury.org+1 | php8.5 |
| Clang, LLD, LLVM and both shared libraries | 1:18.1.3-1ubuntu1 | llvm-toolchain-18 |
| Ninja | 1.11.1-2 | ninja-build |
| Native libc link files | 2.39-0ubuntu8.14 | glibc |
| Native GCC startup files and support library | 13.3.0-6ubuntu2~24.04.2 | gcc-13 |

PCRE2 10.42 and Unicode 14.0.0 notices accompany the published Wide regex
generation. The PCRE2 receipt identifies the producer package and original
archive hash. The cross link inputs have separate package records and notices.
The GCC copyright file contains the runtime library exception. These records
do not establish redistribution permission. Version locking, authenticated
distribution and corresponding source retention remain open.

### Dependency and notice audit

At `d4a0ff1` the [five inventory jobs](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774166206)
and [compiler smoke](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774166103)
passed. The [distribution inventory](../../../../runtime_2/platform/linux/distribution.md)
distinguishes host tools, target link files and external application
dependencies. Relocated Core and Wide on both architectures loaded the
bundled LLVM and Clang libraries. The remaining host libraries resolved
outside the package. Core also records libm for numeric power operations.
Each host test rejected a missing license text, an unclassified host
dependency and an incomplete prerequisite list.

The [ARM64 Wide service input check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774166206/job/163346286567)
verified the ten versioned link files from eight Ubuntu packages. Their
copyright files referenced nine common license texts. The previous fixed
list omitted `CC0-1.0`, `LGPL-3`, `MPL-1.1` and `MPL-2.0`. The updated
inventory follows the references and checks the contents. Removing
`LGPL-3` from the test copy failed verification. The
[detached Core check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774166206/job/163346285935)
verified independent notices for the four ARM64 cross packages.

The Wide jobs verified the exact Ubuntu `libpcre2-dev` 10.42-4ubuntu2.2
download against the APT index. They re-extracted the package and compared
the engine and notice against the installed Runtime 2 receipt. The package
SHA-256 values were as follows.

| Input | SHA-256 |
| --- | --- |
| [amd64](https://github.com/alexstanciu-1/simplecpp/actions/runs/52774166206/job/163346286763) | `572714fe3fbe1b49ffb4c5a483223c663a51948e0d8590add1620917326f3d21` |
| arm64 | `1081629151e484aa09e77fc74c2f10b86ebc476295da80278f0c78d90b83e96a` |

The audit also tracks timelib and Unicode source notices and published
copies. The checks cover explicit file references in the Ubuntu notices.
They do not resolve licensing or source delivery decisions for a release.

### Consumer boundary

The package still expects Ubuntu's loader, libc, libgcc_s, shell, core
utilities, timezone database and host libraries listed in `packages.txt`.
These include libstdc++ for the compiler tools. The starter ELF depends
only on libc.so.6. Wide adds system GTK, WebKit and JavaScriptCore, GLib,
JSON-GLib, curl, MariaDB and FastCGI runtime libraries. Native C/C++
development, the retained service, third-party SDK headers and a complete
installed regression matrix remain separate.

### Optional Android targets on Linux x86-64

At `a4c0d73`, the [API 33](https://github.com/alexstanciu-1/simplecpp/actions/runs/52771896259/job/163338514261)
and [API 35](https://github.com/alexstanciu-1/simplecpp/actions/runs/52771896259/job/163338513839)
jobs each published and installed the [private embedded targets](../../../../runtime_2/platform/linux/android.md).
The [compiler smoke](https://github.com/alexstanciu-1/simplecpp/actions/runs/52771896505)
passed at the same revision. Each offline consumer started with a packaged
x86-64 Core SDK and a separate Linux ARM64 target. It added both Android API
33 ABIs, rejected a damaged archive and a mismatched ABI, and installed an
expanded package with the API 35 emulator profile. It listed and inspected
the installed targets, exported the JNI inputs, rolled back and removed
Android while preserving both Linux products and the Linux selection.

The NDK was mounted read-only. Doctor rejected a missing NDK and the wrong
revision. External NDK 27.2.12479018 linked the exported archive and JNI
adapter for each target without a C++ runtime dependency. Both runners
reproduced the same linked library hashes.

| Target | JNI library SHA-256 |
| --- | --- |
| android-arm64-api33 | `9145cb55b6bbdcf206645ed4c3fe9b7a6e718330d6ed15c24bce2bbcc7096f77` |
| android-x86_64-api33 | `7f8e9ce9c843b3b0f2732c23a38354b49156809429c7152d9f1ab9a4b8d32539` |
| android-x86_64-api35 | `18f3a2a177f89092b7d7d4d683706b6cd66e414701b8129f8a80806a13d1c56d` |

The two x86-64 static archives shared a digest. Their different ABI records
and target triples matter for selection. Each emulator ran its exact linked
library in the Activity. Both reported `NeedsHost → Available → NeedsHost`
with text, vector, failure, retry and exactly-once cleanup checks. Two
earlier runs on a shared runner exited with status 11 in the second
emulator step. The logs did not identify a cause. Each API now runs on
its own runner. No binaries left the jobs.

ARM64 has link evidence only. Physical devices, a general embedded entry
contract, and package integration with other desktop launchers remain open.
The target set carries no host binaries or absolute installation paths.

### Optional ARM64 Core target on x86-64

The [integrated cross check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52754562016)
compares applications built on a native x86-64 runner and an emulated x86-64
host on an ARM64 runner. The ARM64 runner executed its local ELF files
natively after both digests matched. Only a digest crosses jobs.

| ELF application | SHA-256 |
| --- | --- |
| Debug | `2f9b01d6c0195f5d5f3348317f71b6b55b09669f4302eea007712d5c608bd5da` |
| Release | `170748e386459dd83e5aabb15abdd40466b4dbfe4eef601d5fbecee77765edfb` |

The [separate-package check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52755692932)
at `14066de` reproduces both hashes on native x86-64 and under x86-64
emulation on ARM64. Native ARM64 execution passed for both builds. The
[package-local helper](../../../../runtime_2/platform/linux/targets.md)
adds the ARM64 target with its own sysroot, refuses a mismatched compiler,
and leaves the active generation intact when a staged libc script fails its
checksum. The test publishes a byte-distinct receipt, rolls back, builds both
profiles, removes the target and checks that existing native products still
match their original digests. The native SDK is mounted read-only except for
its targets directory. Foreign execution through the x86-64 launcher is
refused. These are private qualification archives.

### Optional ARM64 Wide target on x86-64

The [Wide upgrade check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52758334754)
at `bd859f9` ran on a native Ubuntu 24.04 ARM64 producer. That producer
published the twelve-module target, ran native ABI probes, built reference
applications and provided the ten versioned shared libraries for cross
linking. Their ELF headers, SHA-256 digests and dpkg records were checked.
The ARM64 Core cross sysroot supplied libm. The Wide target retained the
package notices and the published PCRE2 and Unicode receipts. The curl
link input came from Ubuntu's ARM64 `libcurl4t64` version
`8.5.0-2ubuntu10.18`.

On the same ARM64 runner an **emulated x86-64** Core SDK installed the
ARM64 Core target, upgraded to Wide offline, compiled the
[service fixture](../../../../runtime_2/qualification/platform/linux/target-wide/)
and rolled back to Core. Both the native Core profile and the restored
ARM64 Core profile rejected the regex request. Existing products kept their
checksums. Each cross executable matched its native ARM64 reference byte
for byte.

| Wide ELF | SHA-256 |
| --- | --- |
| Debug | `ae99dcaf44c743ab22e160fae64f528903e8443d17c8a4c50b4100c707dd18a6` |
| Release | `0176b8da0887b44087c40ae1f2c93f2f3bb5b02340594d5d91e434ffe2c8315b` |

Both cross products ran on **native ARM64** in a read-only Ubuntu container
with networking disabled and the curl runtime installed. They exercised
two PCRE2 callback replacements, JSON mutation and curl handle aliasing,
including a failed replacement. Both printed `{"route":"c"}|closed`.
Neither executable needed a dynamic PCRE2 or C++ library.

The [catalog and receipt check](https://github.com/alexstanciu-1/simplecpp/actions/runs/52759234958)
at `90a4a46` reproduced both hashes and both native executions. It checked the
twelve-module catalog and rejected a receipt missing the curl link input
before changing the selected Core generation. The [four host package checks](https://github.com/alexstanciu-1/simplecpp/actions/runs/52759235189)
and [compiler smoke](https://github.com/alexstanciu-1/simplecpp/actions/runs/52759235008)
also passed at that revision.

### Clean native x86-64 installation of ARM64 Wide

The [native x86-64 installation](https://github.com/alexstanciu-1/simplecpp/actions/runs/52763121765/job/163308661875)
at `20c6209` used an ARM64 producer under emulation to create a prebuilt
archive on the x86-64 runner. The producer exited before a fresh x86-64
Core SDK was extracted. Its native x86-64 consumer ran offline with no
system compiler, developer packages or host cross sysroot. Only the SDK
target directory was writable in the installation. The native host verified
the archive checksum, selected Core, rejected the incomplete receipt,
installed Wide, built both applications and rolled back. The original Core
and Wide products retained their checksums after rollback. Removing the
optional target left the native application runnable.

The x86-64 products reproduced both Wide SHA-256 values above. Only the
digest of their checksum list crossed jobs. The
[native ARM64 runner](https://github.com/alexstanciu-1/simplecpp/actions/runs/52763121765/job/163322819775)
rebuilt the same applications from the same revision and checked the digest.
It also produced an independent cross build using emulated x86-64 tools.
That build matched the native ARM64 reference byte for byte. Both Debug and
Release cross products executed successfully in a native ARM64 container
with networking disabled. The [compiler smoke](https://github.com/alexstanciu-1/simplecpp/actions/runs/52763121659)
passed at the same revision. The proof covers three Wide services. Desktop
execution has separate native qualification. No SDK, application or shared
library was uploaded.

## WSL2 Core archive replay

The x86-64 producer used joined source
`6e589b97cfc3d100b423eb2a8fc610f6a13bf5f6`. Ubuntu 24.04.3 LTS on kernel
`6.6.87.2-microsoft-standard-WSL2` produced the ordinary private Core archive
with PHP 8.5.7. Its SHA-256 was
`fdf160e0d44919d23ffe458de9a06fa53d5fec15e4b4c3d7cd75c6fd60f87884`.
The manifest SHA-256 was
`7189bfa2923cb206dabe7f7861021d385776ce1d6d8e23544c556795e6bf54ff`.

The [archive replay](../../../../runtime_2/qualification/platform/linux/wsl-replay.sh)
ran as the ordinary WSL user with a fresh private home and project directory
outside the checkout. The relocated SDK path contained spaces. The launcher
received only HOME and no PATH. All archive and host file checksums passed.
Doctor found the private Clang and verified the catalog. Targets listed only
`linux-x86_64 x86_64-pc-linux-gnu`. New, build, run and test passed for the
starter in Debug and Release. A newline appended to the host manifest caused
a checksum refusal and preserved both executables. Restoring that one file
from the same archive recovered doctor and the Release build.

After moving the SDK away, standalone copies printed the expected line
with an empty environment. Each needed only `libc.so.6`.

| Product | SHA-256 |
| --- | --- |
| Debug | `f27f2276778011b1469c48345eeaafb5a9c5a56e2b6511e4d5d2573023d88120` |
| Release | `a350e3be11147b4060f5263fb22d5b8fa2c58f3fd9ec5c5d913f3ae9ff35aa2f` |

This used the producer's WSL2 guest and a separate home under the same UID.
Host development packages were present. The guest did not establish the
Windows host build. The local APT index lacked the two installed PHP package
versions. No package or executable left the guest.

## WSL2 Wide archive replay

On the same x64 WSL2 guest, `package.sh --wide` from
`138ebf66a37826fae0a71276a48322b072f21c2c` produced
`scpp-linux-x86_64-wide.tar.gz` with SHA-256
`f760d364ea65516d0e7c74c98432c6997c88f900f86e0c432e4cef39446477c4`.
The source export contained compiler, runtime, runtime_next, runtime_2 and
tools. The producer used a private development overlay, retaining the guest's
GLib runtime files at 2.80.0-6ubuntu3.9. A copy of the dpkg database in a
disposable root received the three cached WebKit, JavaScriptCore and
JSON-GLib runtime packages with `dpkg --root` and `--no-triggers --unpack`
in a mapped-root namespace. DPKG_ADMINDIR selected that database for ownership
checks. APT supplied the indexed libpcre2-dev 10.42-4ubuntu2.2 package.
Production required that download. All consumer phases ran offline.

Run the [Wide replay](../../../../runtime_2/qualification/platform/linux/wsl-wide-replay.sh)
as an ordinary WSL2 user on the base guest without WebKit. Supply a checked
package directory, a new work path and the extracted Ubuntu runtime payload
containing `usr/`. The harness uses bubblewrap, user namespaces, OverlayFS,
jq, pkg-config, readelf, Xvfb, xauth and dbus-run-session.

```bash
bash runtime_2/qualification/platform/linux/wsl-wide-replay.sh \
    "$package" "$new_work" "$runtime_payload"
```

The three namespaces had separate homes, private networks, read-only host
/usr and /etc, and no checkout. Host PHP 8.5, Ninja, LLVM 18,
GCC libraries, headers and glibc development link inputs were masked.
Bundled Clang resolved all eleven startup and link inputs within the SDK.
The launcher received only HOME. The relocated read-only SDK at
`/opt/Wide SDK` verified its catalog and listed only linux-x86_64.
Both starter executables matched the Core hashes above and required only
libc. Building the twelve-module fixture without the overlay failed with
`Missing qualified Runtime 2 Webview webkit library`.

Adding the 95-package runtime payload read-only let the same project build
in both modes. The base supplied libgtk-3-0t64 3.24.41-4ubuntu1.3. The
overlay supplied libglib2.0-0t64 2.80.0-6ubuntu3.10, libwebkit2gtk-4.1-0
and libjavascriptcoregtk-4.1-0 2.52.6-0ubuntu0.24.04.2, and
libjson-glib-1.0-0 1.8.0-2build2. GTK, WebKit, JavaScriptCore and JSON-GLib
development modules and fcgiapp.h were absent. Both Wide ELFs directly
needed libc and the seven declared GTK, WebKit, JavaScriptCore, JSON-GLib,
GIO, GObject and GLib libraries. All transitive libraries resolved. The
manifest also lists libcurl, libfcgi, libm and libmariadb for other uses.

With only the copied products and desktop runtime visible, both starters
printed the expected line and both desktop processes printed
`wide selection verified`. Xvfb reported DRI3 warnings. Hardware rendering
was untested. This establishes private tool use and standalone execution on
a provisioned desktop. The SDK still relies on the system loader, libc, the other documented
host libraries, external desktop libraries and their data files.
No host packages were changed or binaries uploaded.

| Product | SHA-256 |
| --- | --- |
| Wide Debug | `98e387bea19d34dfe9c4e279338b14e71b4d7881dccba27f8fd6eaeb62980537` |
| Wide Release | `2018c128a20335fb107a3e28cedded0e84f7c21cb880aefc58681cf2ffe1ee77` |

### Detached ARM64 Core on the Wide host

The native x64 jobs in [52784397832](https://github.com/alexstanciu-1/simplecpp/actions/runs/52784397832)
and [52785370790](https://github.com/alexstanciu-1/simplecpp/actions/runs/52785370790)
accepted both identities and then failed the first ARM64 link with
`Native executable not found: ld.lld-18`. Before `56601ee`, only Core
created the versioned alias. The ARM64 SDK descriptor names that alias.
The producer now checks that both x64 profiles resolve it to the private
linker and can invoke LLD 18 without PATH.

The same WSL2 guest reproduced the failure with the Wide archive above
and passed with a rebuilt archive at `56601ee` (SHA-256
`75396651baa91648e342ef047570acc0524971bb9308b8327cb641b12f1275de`).
The host manifests differed only by the new alias. Both offline trials
installed the very same detached ARM64 Core archive (SHA-256
`1a551d792bb1a9ee2c82740f810f9c751c804fe25249e05abca085d7dca1bba7`)
from the ordinary cross producer with cached Ubuntu cross packages.
The consumers had no host LLVM, GCC libraries, system headers or cross sysroot.

On the fixed host the ARM64 doctor passed. Both starter links emitted AArch64
ELFs with only libc in DT_NEEDED. ARM64 Core refused runtime::regex and the
native Wide service printed `{"route":"c"}|closed`. Removing the target left
the original native Release starter checksum and output intact in both trials.
This x64 check inspected the ARM64 executables without executing them.

| ARM64 product | SHA-256 |
| --- | --- |
| Debug | `2f9b01d6c0195f5d5f3348317f71b6b55b09669f4302eea007712d5c608bd5da` |
| Release | `170748e386459dd83e5aabb15abdd40466b4dbfe4eef601d5fbecee77765edfb` |
