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
