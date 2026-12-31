# Native Windows feasibility and remaining Wide work

Doc Status: planning

MP-01 evidence against `f284df1fb`. The [Beta baseline](../README.md#beta-platform-baselines)
requires Windows 11 on x86-64-v2. The same provider targets Windows 10
22H2 build 19045 experimentally for v0.2. Native execution there is
optional. Earlier checkpoints below predate this decision. See the
[deployment audit](#windows-10-22h2-deployment-audit) for the limits of
the compatibility checks.

## Replay

Run [probe.ps1](../../../../runtime_2/qualification/platform/windows/probe.ps1)
from a native Windows shell that permits local scripts. Require LLVM tools in
PATH and VS C++ tools with the x64 SDK. The script uses a new directory under
TEMP and removes it on exit. Set the optional package root to include desktop
checks. Omitting it only checks the ABI and files.

```powershell
$env:SCPP_PROBE_WEBVIEW2 = Join-Path $env:USERPROFILE '.nuget\packages\microsoft.web.webview2\1.0.4022.49'
.\runtime_2\qualification\platform\windows\probe.ps1
```

This host disabled script files. We passed the same commands to native
PowerShell with the source directory supplied explicitly from WSL2. No
execution policy or installed package changed.

* Windows 11 Pro 10.0.26300, Ryzen 5 PRO 4650G. PHP 8.5.4 ZTS x64
  with ast, Ninja and LLVM installed. PHP extensions do not supply a
  qualified native SDK for applications. No standalone CMake in PATH.
* Clang and LLD 22.1.3, VS Community 2022 tools 14.44.35207, SDK
  10.0.26100.0. Default Clang could not find windows.h. Importing
  INCLUDE and LIB from VsDevCmd for the process worked. The driver
  reported `x86_64-pc-windows-msvc19.33.0` and
  `e-m:w-p270:32:32-p271:32:32-p272:64:64-i64:64-i128:128-f80:128-n8:16:32:64-S128`.
  The shorter triple in handwritten IR caused an override diagnostic.
  The probe takes the target lines from the C compilation and keeps
  warnings fatal. Production should verify these against SDK facts.
* At `-O2 -march=x86-64-v2`, a handwritten LLVM caller linked to
  an llvm-ar COFF archive and passed pointer, wide integer, binary64,
  signed i32 and stack argument checks. PE AMD64 imported KERNEL32.dll
  only for this check. LLP64, FILE_ID_INFO, FILETIME and OVERLAPPED
  assertions passed. Clang CPU attributes cannot establish the ISA floor
  of the CRT, external libraries or the whole installed toolchain.
* The isolated [path adapter](../../../../runtime_2/platform/windows/path.h)
  passed two-pass sizing and short-buffer checks. It rejected oversized input,
  embedded NUL, overlong UTF-8 and unpaired UTF-16. Round trips preserved
  decomposed Unicode, drive-relative spelling, UNC roots and explicit
  backslash namespace prefixes. These are string checks only. No network
  shares or devices were opened. Both separator
  spellings reached a non-BMP filename. Exact bytes including NUL and
  CRLF survived. Separate hard-link handles shared a volume and file ID.
  LockFileEx on a high byte beyond the data returned ERROR_LOCK_VIOLATION
  for contention and allowed ordinary reads and subsequent reacquisition.
  A pinned handle read the old bytes after rename and recreation.
  Windows byte locks are mandatory over their range. A reserved range
  needs explicit review for large files, cross-process use and aliases.
* A message-only window, STA initialization and static WebView2 loader
  from Microsoft.Web.WebView2 1.0.4022.49 reported runtime 159.0.4402.78.
  Controller creation, rendering, navigation, messaging and missing-runtime
  behavior remain untested. Runtime presence alone cannot establish readiness.

## Integration blockers

[Native ABI](../../../native_abi.md) qualification needs distinct target
facts. `compiler/05_backend/emit_llvm_2/target.php` selects Linux and
system companions by soname. `compiler/host/llvm_qualification.php`,
`llvm_toolchain.php` and `llvm_threaded.php` assume Linux jobs, ELF or
specific Clang versions. Bind COFF symbols, archive selection, compiler
and linker identity, startup, CRT ownership, allocation pairs, callbacks,
tagged exits and worker transport before admitting the Windows package.
Check Windows process quoting, paths with spaces, diagnostics, executable
suffixes and the driver cache on an installed SDK. Keep native errors
with their original domain and code before cleanup. Translate contention
to successful false. Preserve public result and sentinel channels.

The [twelve profiles](../llvm_module_profiles.md) below reference active
Runtime 2 sources. These are porting tasks. None has passed a Windows
installed application replay.

| Module | Native boundary and pending check |
| --- | --- |
| numeric | Recheck narrow signed and unsigned arguments, full-width hash output and binary64 transport through generated code. |
| datetime | Replace Linux clock selectors, clock_nanosleep and gmtime_r from clock_abi.c and utc_abi.c. Qualify monotonic time, UTC range and timelib. |
| filesystem | Replace stat, dirent, pread, flock and openat assumptions. Check reparse points, UNC and namespace paths, embedded NUL, case, scan order, FILETIME conversion, snapshot identity, stage commit and failure cleanup. |
| io | abi.c assumes LP64 ftell/fseek and stream globals. Check binary streams, 64-bit positioning and the Unix endpoint protocol separately. |
| json | boxed_number_abi.c assumes GNU locale_t and strtod_l. Verify explicit C-locale conversion, range and boxed callbacks. |
| regex | Rebuild abi.c against a pinned PCRE2-8 library. Test offset widths, named captures, callbacks and JIT availability. |
| process | Replace child.c poll, signals and waitpid. Check UTF-16 argv quoting, inherited handle allowlist, concurrent pipes, exit, shell and peak working set units. |
| curl | Replace pthread initialization and check long-valued options on LLP64. Verify binary bodies, headers, TLS backend and trust source. |
| mysqli | lifecycle.c requires 64-bit unsigned long. Check 32-bit Connector/C lengths before conversion, bind layouts, locale, retained slots and TLS. |
| ui | Replace GTK and pthread host with a UI-thread Win32 queue. Check alias close, event lifetime, polling and shutdown. |
| webview | Replace WebKitGTK, JSON-GLib and Unix descriptors. Test isolated website contexts, privileged local assets, cancellation and callback release. |
| fcgi | host.c uses libfcgi, Unix sockets, poll and pthreads. Qualify listener and request ownership, timeouts, headers and close on Windows. |

Keep external dependencies isolated until versions, redistribution permissions,
notices, checksums and CRT compatibility are verified. Test bundled PHP and
LLVM on a clean host and run applications without either tool. Record SDK
and VS prerequisites separately from runtime DLLs.

## Historical evidence

Verified the [archive](../../../../v0.1/README.md) SHA-256
`8159926c00b7cb3d372e0312284deab61d6455e080204d0ba38ddea09cdf26b1`
before extraction. Under the ignored unpacked tree, `runtime/include/modules/ui/ui.cpp`
used STA initialization and Win32 windows. The sibling Webview implementation
retained COM interfaces and registered navigation, message and title callbacks.
`tests/native/{ui,webview}_smoke_windows.cpp` and `.github/workflows/ci.yml`
show MSVC smoke builds, NuGet static or DLL loader selection, a project build
and a timed desktop run with screenshot capture. The workflow used a floating
runner and package. `install/windows.cmd` requested winget dependencies,
repo installation and a fresh PHP ast check. These are historical comparison
points only. No installer ran and no archived implementation was imported.

## Runtime 2 archive replay

Use the joined source at `9eca7d9` or later for the common desktop caller
and publisher. On WSL2 publish into a fresh output directory and export
its Windows path for the native PowerShell probe.

```bash
export SCPP_MOBILE_CLANG=clang-18
bash runtime_2/qualification/mobile/publish.sh windows-x86_64 "$work/windows"
wslpath -w "$work/windows"
```

```powershell
$env:SCPP_PROBE_ARCHIVE = 'C:\absolute\path\to\windows'
.\runtime_2\qualification\platform\windows\probe.ps1
```

The archive at `c30b598` failed native LLD linking with duplicate
`builtin.finish` definitions. COFF weak symbols appeared in all three
observation objects and text.o. After explicit COMDAT selection at
`55ec572`, the native link and run passed using
[check_host.c](../../../../runtime_2/qualification/mobile/check_host.c) from
`14dd51c` with assertions enabled. The harness compared the manifest's
target, triple, format, ABI spelling, archive name and archive SHA-256
before linking. The observed archive SHA-256 was
`c72e593276ee5afdbe4fd5a5a1cbe12acc0ccc7beb85a50ba8306acd82503c75`,
ABI `runtime_2-cc85c5aa669269ca145f709f07b9dad2d959d2a37e49141f9f7657edc30c1863`.

Null arguments, bad version and short capacity preserved the outputs.
All five Windows/X86_64 observations matched byte for byte. Status moved
through NeedsHost, Available, NeedsHost, Unavailable and Unavailable with
the callback absent on the last call. Text, vector, checked failure and
retry flags were true, cleanup count was one and OS version was null.
These were injected readiness values. The separate desktop check queries
the installed browser runtime.

## Native PHP host diagnostic

Using the Windows embedded catalog generated on WSL at `c30b598`, PHP
8.5.4 ZTS in a temporary Windows directory with spaces ran the Runtime 2
entry, created a starter and parsed its main.phs as a relative path and
an absolute drive path with both separator spellings. Version still reported
Linux and check rejected incompatible Runtime 2 target facts.
Program_Loader::inventory rejected the existing main.phs because disk_path
compared a backslash realpath with a slash-terminated root. The displacement
calculation returned a parent step and the full drive path for a direct child.
Catalog publication rejected an absolute drive path at its leading slash
guard. These observations cover host diagnostics and leave native installed
SDK qualification open.

### Host path repair

The compiler now checks the host path syntax independently of the selected
target. The [focused test](../../../../runtime_2/qualification/platform/windows/host_path.php)
runs with ordinary PHP on either OS. Supply a starter directory to exercise
disk inventory with a staged compiler. For a Windows replay, use a fresh
scratch copy containing compiler, tools/api_generator, runtime_2/platform
and the focused test from the joined branch. Run from that copy.

```powershell
php compiler/metadata/publish.php "$PWD\compiler\generated" --embedded-target=windows-x86_64
php compiler/metadata/publish.php "$PWD/compiler/generated" --embedded-target=windows-x86_64
Copy-Item runtime_2/scpp ./scpp
php scpp new "hello project"
php runtime_2/qualification/platform/windows/host_path.php "hello project"
php compiler/main.php parse php "hello project\main.phs"
```

For the recorded replay the Runtime 2 entry was copied to the scratch root
as scpp, beside compiler. PHP 8.5.4 accepted publication, republication,
parsing and the direct child inventory. Linux PHP passed with a literal
backslash in the project directory name. Relative artifact paths stayed
relative. Windows cross-drive, cross-share and cross-server displacement
were rejected. No UNC network operation ran. Device namespace output
directories remain outside the compiler publisher. The incompatible
target facts diagnostic remained at this checkpoint.

## PHP compiler child processes

Run `php -n runtime_2/qualification/platform/windows/host_process.php --clang`
from a checkout on each host. The focused run passed on Linux and on the
same Windows 11 host. Native PHP found Clang under Program Files, compiled
C input into a spaced filename in a spaced working directory and captured
an intentional compile error. The harness also checked quoted PATH entries,
PATHEXT selection of native binaries, absolute executable spellings, exact
argument boundaries and Unicode, empty and binary stdin, separate large
stdout and stderr, and exit status 37.

Windows PHP rejected nonblocking mode on anonymous pipes. The host now
uses selectable socket descriptors for the Windows provider channel. A
persistent worker echoed a 1.5 MiB payload while sending an additional
1 MiB before consuming that payload. Reuse, timeout, repeated close and
worker EOF passed. PHP's null descriptor supplied closed input even when
the parent ran from a WSL UNC directory where opening NUL failed.

These tests exercise the compiler's PHP process boundary. They do not
qualify the Runtime 2 process module, a native Ninja build graph, shell
commands or batch scripts.

## LLVM driver and binary qualification

Run `php -n runtime_2/qualification/platform/windows/host_coff.php` on
the native host. Linux Clang can replay the AMD64 COFF header subset.
Native Windows 11 PHP and Clang 22.1.3 passed both from an ordinary shell
and with process-local INCLUDE and LIB imported from VsDevCmd. The IR-only
test needed no C headers. On the ordinary shell, vswhere and the MSVC
default tools version file located the x64 CRT. Windows Kits 10 supplied
the newest complete ucrt/x64 and um/x64 pair in its default installation.
A nonstandard installation can supply the x64 LIB search path.

The [Windows qualifier](../../../../compiler/host/llvm_coff.php) supplies
`-fuse-ld=lld` and explicit library search directories. Use
`--no-default-config --target=x86_64-pc-windows-msvc19.33.0 -march=x86-64-v2`
for both compilation and linking. Native LLD reported libcmt, oldnames,
libvcruntime, libucrt, kernel32 and uuid. The qualification key includes
these six libraries, driver, linker, ABI and normalized job plan. A
different linker, v3 CPU, extra AVX2 feature or a working-directory library
shadowing an installed startup library failed qualification. Cold and warm
release runs agreed, and debug produced distinct compilation and link keys.
The fixture launched the linked PE executable. Header checks rejected
truncated files, ARM64 machine IDs, a DLL and a PE32 image.

This covers the tested static C startup and monolithic LLVM binaries.
Both tools imported only system DLLs on this installation. Other startup
models, LLVM builds relying on separately loaded compiler DLLs, large
COFF BigObj files and the installed SDK build flow require further checks.

## Windows publication without symlink privileges

Run `php -n runtime_2/qualification/platform/windows/host_publication.php`
with native LLVM tools and Ninja. The Windows 11 run used a fresh scratch
project. The private llvm-current file selects an immutable directory
under llvm-generations. The developer command copies program.exe to a
staged sibling of the public output and replaces it on success. A private
receipt records the output digest. Library copies publish the selected
interface and its hashed archives before switching module.json.

The first executable returned 17. An incomplete generation did not move
the pointer. Replacement of the public executable failed while the old
image was running, preserved status 17 and succeeded with status 29 after
the process exited. Replaying a superseded generation was rejected.
Rebuilding restored a deleted public copy. A user-modified file survived
both a refused replacement and cleanup. An unrelated library file survived
cleanup. This fixture exercises the host helpers with real compiled images.
Full developer-command integration requires the shared dispatch hooks.

Ninja with only LLVM, Ninja and System32 in PATH failed the POSIX archive
rule at CreateProcess. Direct llvm-ar invocation succeeded. Windows PHP
escapeshellarg replaced literal percent, exclamation and embedded quote
characters with spaces. Quoting arguments for the Windows C runtime and
escaping Ninja dollars preserved all fixture arguments including empty
strings, trailing backslashes and quotes. Archive callers must ensure stale
members cannot survive an input-set change.

## Standard output and diagnostics

The [native adapter](../../../../runtime_2/platform/windows/output.c) binds
the standard descriptor roles only. It borrows the current Win32 handle
on each call and returns the WriteFile count or −1. The existing byte
output loop owns continuation after short writes. Descriptor values outside
1 and 2 fail. This operation does not supply filesystem descriptor writes.
Direct console rendering and code page behavior remain unqualified.

The scalar renderer and archive dispatch use only the terminated tags
`%ld` and `%lu` with an i64 operand. Windows long has 32 bits. The two
closed tags select fixed-width UCRT conversion into 21 bytes. Bind
`scpp_windows_decimal` as `i32(i32,ptr,i64)` and the bounded formatter
`scpp_windows_format_word` as `i32(ptr,i64,ptr,i64)`. The byte service
`scpp_windows_write` is `i64(i32,ptr,i64)`. These signatures require no
variadic exposure or general-purpose native format parser.

The main Windows probe now compiles the adapter against the Windows and
UCRT headers. To check a WSL-built provider as well, run the following
command in a scratch directory with the source path adjusted, then set
`SCPP_PROBE_OUTPUT_OBJECT` to the Windows path of output.o before the probe.

```bash
clang-18 --target=x86_64-pc-windows-msvc19.33.0 -march=x86-64-v2 \
  -ffreestanding -std=c17 -Wall -Wextra -Werror -O2 \
  -c "$repo/runtime_2/platform/windows/output.c" -o output.o
```

Both objects passed on Windows 11. Redirected stdout and stderr preserved
NUL, LF, CRLF and UTF-8 bytes. Missing and read-only handles failed before
successful retry on pipes and restored standard handles. INT64_MIN and
UINT64_MAX used exactly 20 bytes and one terminator without changing the
next byte. Short capacity and an unsupported format failed.

## Staged SDK on Windows 11

The joined stage at `4a09fd0` passed the
[WSL to Windows replay](../../../../runtime_2/qualification/platform/windows/replay_sdk.sh).
From the joined checkout, use a fresh WSL directory and the native tools
listed above, including php.exe, Ninja, llvm-readobj and tar.exe.

```bash
work=$(mktemp -d)
bash runtime_2/stage.sh "$work/sdk" --target=windows-x86_64
bash runtime_2/qualification/platform/windows/replay_sdk.sh "$work/sdk"
```

The WSL stage had these SHA-256 receipts before native publication.

| File under compiler/metadata | SHA-256 |
| --- | --- |
| installed-target.json | `bc2aa5766255ff29d27de95ce41e52c8211ef3f607b1c7babf51cd8dc11f5554` |
| windows-x86_64.json | `1b7aded6a7d2d2d75f405207c982be1156635e05ce948833c8c69323e1112de7` |
| output.obj | `19e19db67262b18ae7c9b505c8afb0ec74529e6dec505a25ccc54da0f034e1de` |

The harness copied the stage into fresh native storage. PHP 8.5.4 with
`-n` published metadata, text and the optimized text archive. Targets and
doctor verified the installed target. A new spaced project passed check,
build, run and test in both profiles. Direct launches with System32 alone
in PATH preserved the expected bytes, including NUL, UTF-8, LF and a
negative integer outside 32 bits. All four PE32+ AMD64 products imported
only KERNEL32.dll. An invalid edit produced a structured diagnostic and
left the previous hash and behavior intact. Correcting it changed the
output in both profiles. Clean removed the application and test products
and private compiler directories while preserving unrelated files.

This qualifies these named operations on the tested Windows 11 machine
with external tools. A bundled distribution, Windows 10 execution,
minimum CPU validation and the rest of the module matrix remain open.

## Core service audit and file stamps

The staged Windows catalog at `4a09fd0` lists numeric as its only runtime
module. Its external slots cover strlen, memchr, getenv, byte output,
termination, decimal output, allocation, release and memcmp. The standard
output adapter does not publish an I/O module or filesystem module.

* The stream publisher validates filesystem_open, filesystem_close,
  filesystem_write and filesystem_read_error first. Preserve the authored
  StreamState owner. A Windows open adapter needs strict UTF-8 conversion
  and a binary mode even for a request without the b suffix. Qualify
  _ftelli64 and _fseeki64 for position, then verify the fixed FILE operations
  for read, write, close, clear, flush, EOF, error and getc with one CRT.
  Borrow the actual standard streams through a function on Windows. The
  current standard stream globals, LP64 probe, snprintf word format and
  mandatory Unix endpoint publication are distinct blockers.
* The filesystem publisher expects 38 exports and probes for directory
  records, stat, snapshot, pin, locks, copy, touch and staging together.
  The Windows stage lacks the Linux filesystem status, measure, read,
  write, scan, realpath, mutation, snapshot and staging services. Binding
  a single private operation leaves the full module gate in place.
  The current filesystem/platform.phs also returns a constant false.
* The first candidate is the existing authored filesystem_path_stat_words
  call behind fs_file_stamp. The [adapter](../../../../runtime_2/platform/windows/stamp.c)
  accepts a UTF-8 span and two distinct borrowed i64 output slots. Bind
  `scpp_windows_file_stamp` as `i32(ptr,i64,ptr,ptr)` with mtime first.
  Zero means success. On failure retain the original Win32 code and
  leave both outputs unchanged. The caller owns portable error mapping.
  This signature carries no file kind. The regular-file guard for fs_size
  needs its own qualification.

The primary probe builds against the native SDK. Build stamp.c with the
same WSL flags as output.c and set `SCPP_PROBE_STAMP_OBJECT` to the Windows
path of the object to repeat the checks with the freestanding ABI. Both
passed on Windows 11. One handle metadata call supplied both fields.
One tick before the Unix epoch produced −1 and 1.9999999 seconds produced
1. Hard-link aliases reported the same sparse size of 4,294,967,303 bytes.
A verbatim directory path over 260 UTF-16 units exercised temporary storage.
Missing names, malformed UTF-8, embedded NUL and metadata failure on NUL
preserved outputs and error codes. Handle counts were unchanged after 32
iterations of success, open failure and metadata failure. No symlink or
network share was needed. Final symlink traversal remains to be exercised.

## Whole-file reads and writes

The [open adapter](../../../../runtime_2/platform/windows/file.c) binds
`scpp_windows_file_open` as `ptr(ptr,ptr)`. The caller rejects interior
NUL before lending terminated UTF-8 paths and an exact `rb`, `wb` or
`ab` mode. On a null return, capture `errno` through `*_errno()` and
`_get_doserrno(&native)` immediately on the same thread, before making
other calls. Conversion and open failures preserve both across cleanup.
The native code can be zero for a CRT-only failure.

The returned FILE belongs to the caller. Bind `fread` and `fwrite` with
64-bit size_t and use `ferror` and `fclose` from the same CRT. Close once
on every path and check close before reporting write success. The
[filesystem contract](../../../filesystem_module.md) permits ordinary
concurrent access. The non-inheritable binary open uses `_SH_DENYNO`
for read and write sharing. An existing exclusive handle can block open.
This makes no guarantee about rename or delete while open.

The [probe](../../../../runtime_2/qualification/platform/windows/file_check.c)
passed on Windows 11 build 26300 with native Clang 22 and a WSL Clang 18
object. Build file.c with the stamp.c flags and set `SCPP_PROBE_FILE_OBJECT`
to its Windows object path for the second run. Exact bytes survived
truncation, append, empty output, 8192, 8193 and 16387 byte transfers.
Fixtures include NUL, CRLF, control-Z, invalid UTF-8 data and a Unicode
filename. Tests checked malformed paths, missing parents, invalid modes,
long path errors, sharing conflicts, read failure versus EOF, buffered
close failure and retry. Handle counts stayed steady over 32 iterations.
The probe covers the private adapter and CRT calls. Full module publication
and general stream modes remain separate work.

## Windows lexical paths

The [authored implementation](../../../../runtime_2/platform/windows/lexical.phs)
uses ordinary slash or backslash separators and emits forward slashes.
Drive-relative `D:leaf` has parent `D:`. A complete UNC share is a root.
Its basename is empty and its parent preserves any terminating separator
run. The parent of `//host/share/leaf` is `//host/share/`. An incomplete
`//host` also stays intact. A run of three initial slashes remains a
separator run. Explicit verbatim and device namespaces treat only backslash
as a separator and retain their original spelling.

Lexical operations have no failure channel. These checks preserve malformed
UTF-8, embedded NUL, case and decomposed Unicode as literal bytes. Physical
operations validate UTF-8 separately. The [fixture](../../../../runtime_2/qualification/platform/windows/lexical_check.phs)
covers 30 pairs and the Windows platform flag.

```bash
bash runtime_2/qualification/platform/windows/replay_sdk.sh "$windows_stage" --lexical
```

The focused replay publishes the three exports, detaches the producing
source, builds an ordinary archive consumer and runs the AMD64 PE with
only System32 on PATH. It passed on Windows 11 build 26300 with the joined
11adb93 worktree plus pending Windows archive path fixes. The earlier
4a09fd0 stage rejected a Windows archive path during LLVM input validation.
The same cases passed on Linux with the Windows sources selected explicitly.
This isolates the authored behavior from public filesystem module selection.

## Windows filesystem predicates and measurements

The [status adapter](../../../../runtime_2/platform/windows/stamp.c) exports
`scpp_windows_file_status` as `i32(ptr,i64,i32,ptr,ptr,ptr)`. Pass the
UTF-8 span, no-follow flag and three disjoint writable slots for i32 kind,
i64 whole Unix seconds and i64 byte size. Zero means success. On failure
the Win32 code survives cleanup and all three outputs remain unchanged.
The existing stamp ABI delegates to the following lookup.

Use flag zero for target predicates and measurements. A successful lookup
means the target exists. Kind 1 denotes a regular file, 2 a directory,
3 a symbolic link and 0 another kind. The caller accepts size only for
kind 1 and accepts mtime for any successful target. Use flag one for
`is_link`. Only the final component opens as a reparse point. One handle
provides both metadata fields and, for an inspected reparse point, the
tag that distinguishes symbolic links from junctions.

The [fixture](../../../../runtime_2/qualification/platform/windows/status_check.c)
runs under probe.ps1 with the same SCPP_PROBE_STAMP_OBJECT override.
Native Clang 22 and WSL Clang 18 objects passed on Windows 11 build 26300.
Both observed a hard-linked regular file, pre-epoch mtime, a directory,
and a live junction with an accessible child. After target removal the
junction retained directory kind on entry inspection and following failed
with ERROR_FILE_NOT_FOUND. Invalid paths, unsupported metadata on NUL
and invalid output slots preserved prior values. Handle counts remained
stable. CreateSymbolicLinkW reported ERROR_PRIVILEGE_NOT_HELD. File,
directory and dangling symbolic-link cases passed on the hosted runner below.

## Cooperative clock and worker host

The [Core facts](../../../../runtime_2/platform/windows/core.json) describe
the private Win64 ABI. Both clock selectors return two signed 64-bit words
aligned to 8. The [clock](../../../../runtime_2/platform/windows/clock.c)
uses precise FILETIME for UTC and the performance counter for monotonic time.
The scheduler owns day chunking and continuation state. A relative sleep
rounds up to whole milliseconds and rechecks monotonic elapsed time after
each non-alertable wait. Windows cannot produce a POSIX remainder. A native
error of 4 becomes status −1 so the caller never retries from unwritten
storage. GetLastError retains the original code. A failed clock API that
reports zero likewise returns −1.

The [thread adapter](../../../../runtime_2/platform/windows/workers.c) uses
a UCRT thread trampoline. A successful launch transfers the small callback
record to the new worker, which releases it before borrowing its stable
frame. A failed launch releases the record and leaves the thread slot
untouched. Join waits for completion and closes the handle. SRW locks and
condition variables occupy the first word of the authored 40 and 48 byte
slots respectively. The scheduler retains its command predicates, atomics,
wait policy and shutdown protocol. Processor count covers all active groups.

Build clock.c and workers.c using the WSL flags above into clock.o and
workers.o. Set SCPP_PROBE_CORE_OBJECTS to their Windows directory to run
the cross-built variants alongside native objects in probe.ps1. All 14
adapter declarations matched Clang 18 LLVM IR. On Windows 11 build 26300,
native Clang 22 and cross-built objects passed UTC conversion, monotonic
nondecrease, a short wait, invalid durations and unchanged remainder.
Three workers parked and resumed with single and broadcast wakes. A rejected
join preserved the handle for retry. Four further rounds left handle count
unchanged. Injected failures checked native code 4, UCRT memory and permission
errors and untouched output slots. These checks cover the physical bridge.
Published scheduler and pool replay require the shared SDK bindings.

## Boxed JSON numeric locale

The [Windows locale facts](../../../../runtime_2/platform/windows/json_locale.json)
bind three UCRT calls directly. Create a private locale with
`_create_locale(LC_NUMERIC, "C")` using category 4. A null result is an
allocation failure. Pass the terminated token, end-pointer slot and locale
to `_strtod_l`. Release the locale with `_free_locale` after conversion.
The authored scanner owns decimal grammar. The emitter checks the end pointer
against the full token length and rejects nonfinite values before publishing.
Underflow, including negative zero, remains valid.

The [ABI probe](../../../../runtime_2/platform/windows/boxed_number_abi.c)
checks installed headers natively and the selected Win64 declarations when
staged with `-ffreestanding`. Compile [number.ll](../../../../runtime_2/qualification/platform/windows/number.ll)
with the WSL target and CPU flags and set SCPP_PROBE_NUMBER_OBJECT to its
Windows object path to include the cross-built caller in probe.ps1.
Both callers passed on Windows 11 build 26300. A private C locale parsed
dot decimals while the calling thread retained a German comma separator.
Checks covered exact halfway rounding, the next double, signed zero,
underflow, minimum subnormal, minimum normal, maximum finite double,
signed integer overflow fallback, NaN, negative infinity with ERANGE,
partial exponents, embedded NUL and trailing bytes. The harness also
matched the three LLVM declarations against the Windows locale facts.
Full boxed codec publication remains a separate integration check.

## Private Windows tool relocation

The [scratch probe](../../../../runtime_2/platform/windows/tools/probe.ps1)
accepts a tar of the staged SDK as `-StageArchive`. It copies local tools,
records SHA-256 values and PE imports, publishes text, relocates the SDK
and runs a fresh project through [scpp.cmd](../../../../runtime_2/platform/windows/tools/scpp.cmd).
The probe removes its scratch directory on exit and produces no release
artifact. The launcher prepends its own tools for the child process.

Windows 11 build 26300 passed on the 4a09fd0 stage with PHP 8.5.4 ZTS,
Clang and LLD 22.1.3, llvm-ar and Ninja 1.13.2. The incoming PATH held
only System32 and both LIB and INCLUDE were unset. PHP ran with `-n`.
The CLI and php8ts.dll provided JSON and tokenizer without loading any
extension DLLs. The proof included app-local vcruntime140.dll from the
installed x64 VC143 redist. The selected LLVM tools and Ninja imported
only Windows system DLLs. Doctor identified the relocated Clang. A fresh
project built, ran and tested. After moving the SDK again the resulting
application ran with only System32 on PATH and imported only KERNEL32.dll.

MSVC x64 and Windows Kits remain installed prerequisites. The compiler
uses vswhere and the installed libraries libcmt, oldnames, libvcruntime,
libucrt, kernel32 and uuid. The probe copies PHP license.txt and
readme-redist-bins.txt. The installed LLVM and Ninja locations did not
supply adjacent license files in this inventory. Obtain version-matched
notices and review redistribution of all tool components, including the
VC runtime, before packaging for others. A clean host and Windows 10
remain unverified. No third-party binary is checked in.

## Windows filesystem mutations

The [adapter](../../../../runtime_2/platform/windows/mutation.c) accepts
borrowed, terminated UTF-8 paths after the caller rejects interior NUL.
The symbols `scpp_windows_mkdir`, `scpp_windows_rmdir`,
`scpp_windows_remove`, `scpp_windows_unlink` and `scpp_windows_touch`
return i32 from one pointer. The two-pointer calls `scpp_windows_copy`
and `scpp_windows_rename` take source then destination. Zero means success.
Native failures retain the Win32 code across cleanup. Directory mismatch
returns ERROR_DIRECTORY for rmdir and ERROR_ACCESS_DENIED for unlink.

Deletion inspects and marks the same handle for deletion, opening the
final reparse point itself. A symbolic-link tag distinguishes a directory
link from a directory. Touch opens or creates without truncation and sets
only last-write time. Both transfer paths convert before mutation.
CopyFileW rejects a self-copy and a hard-link alias without damaging bytes.
MoveFileExW with replacement accepts an identical pathname. On the tested
NTFS volume a rename onto a different hard-link alias removed the source
name and kept the bytes at the destination. The filesystem contract
selects host rename behavior.

The [fixture](../../../../runtime_2/qualification/platform/windows/mutation_check.c)
passed natively and with the WSL object on Windows 11 build 26300.
Set SCPP_PROBE_MUTATION_OBJECT to its Windows object path in probe.ps1.
Tests cover Unicode, malformed paths, creation, overwrite, aliases,
directory touch, unchanged access time and binary contents, actual
directories rejected by unlink, empty directory removal, nonempty
directory rejection and stable handle counts. Directory symbolic-link
mutation remains unverified under the host's current permissions.

## Directory enumeration, canonical paths and staging

The [scan cursor](../../../../runtime_2/platform/windows/scan.c) owns a
directory handle and an aligned FileFullDirectoryInfo batch. The three
symbols scpp_windows_scan_open, scpp_windows_scan_next and
scpp_windows_scan_close take one pointer each. Open and next return a
pointer. Close returns i32 status. The borrowed record lasts until the
next read or close. Its two-byte length at offset 0 includes the UTF-8
name at offset 2 and its terminator. On a null read the four-byte CRT
errno at `_errno()` distinguishes EOF (zero) from error. GetLastError
retains the native failure. The bridge owns dot filtering, copying and
discarding the partial vector. The authored scan owns byte sorting.

The [resolver](../../../../runtime_2/platform/windows/realpath.c) binds
`scpp_windows_realpath` as `ptr(ptr,ptr)`. The second argument is null.
The caller frees the result using the same CRT. It opens the target and
resolves the final path through the handle. Ordinary DOS and UNC paths
use forward slashes. Explicit namespace paths retain namespace syntax.

The [reservation](../../../../runtime_2/platform/windows/stage.c) binds
`scpp_windows_stage_reserve` as `i32(ptr,i32)` for the desktop Beta
extension. The writable template ends in `.scpp-stage-XXXXXX`. Pass 1
when the emitter inserted a slash and 0 when it was already present.
This distinguishes a bare relative drive from its absolute root. On
success remeasure the terminated path after normalization, close the
non-inheritable descriptor with `_close` and use scpp_windows_unlink for
rollback if sealing or result copying fails. A failed reservation returns
−1 and leaves the input unchanged. The existing public specification
still describes POSIX-only success.

The [directory checks](../../../../runtime_2/qualification/platform/windows/directory_check.c)
passed on Windows 11 build 26300 with native and WSL-built objects.
Set SCPP_PROBE_DIRECTORY_OBJECTS to the Windows folder containing
scan.o, stage.o, realpath.o and mutation.o for the cross run. A 122-entry
fixture crossed batches, including a 300-byte UTF-8 name, decomposed
spelling and a supplementary character. An isolated UTF-16 surrogate
after earlier entries caused an error. Cleanup and retry succeeded.
Physical resolution followed a junction. Staging covered relative
drives, trailing backslashes, explicit namespaces, failed paths, rollback
and stable handle counts. A [forced collision](../../../../runtime_2/qualification/platform/windows/stage_collision.c)
preserved existing content and reserved another name. Network UNC shares
and a clean Windows 10 host remain untested.

## Checked snapshots and read-only pins

The [shared descriptor adapter](../../../../runtime_2/platform/windows/snapshot.c)
uses the same kind and timestamp observation as the public stamp. The
40-byte record has alignment 8. Kind is i32 at 0, mtime and size are
i64 at 8 and 16, and the volume serial and file identifier occupy the
words at 24 and 32. FileIdInfo identities whose upper 64 bits are nonzero
fail with overflow. No truncated identity is published.

The snapshot calls use the prefix `scpp_windows_snapshot_`.

| Call | LLVM signature | Role |
| --- | --- | --- |
| open | i32(ptr,i32) | Read-only open with flags 128 and 2097152 combined. |
| lstat | i32(ptr,ptr) | Inspect final entry without following a symbolic link. |
| fstat | i32(i32,ptr) | Inspect the live descriptor. |
| read | i64(i32,ptr,i64) | One sequential read bounded by the caller. |

The handle permits shared read, write and delete. The final reparse point
is opened directly. A symbolic-link tag fails before descriptor transfer.
A successful transfer gives sole ownership to the caller's `_close`.
Failures preserve the Win32 code and publish CRT errno for the existing
bridge. Missing files and paths map to 2. The pin uses
`scpp_windows_pin_pread` with i64(i32,ptr,i64,i64) and an explicit
64-bit offset on every call. The native error text helper
`scpp_windows_pin_strerror` uses ptr(i32,ptr,i64). The authored owner
retains lifetime and repeated-read policy. Snapshot metadata comparisons,
growth limits and partial-result rollback stay in the shared lowering.

The [fixture](../../../../runtime_2/qualification/platform/windows/snapshot_check.c)
passed on Windows 11 build 26300 with native Clang 22 and WSL Clang 18.
Set SCPP_PROBE_SNAPSHOT_OBJECT to the Windows path of snapshot.o for
the cross run. A replacement with identical size and timestamp had a
different identity. A hard-link alias matched. The held pin observed
in-place edits, timestamp changes and growth, and remained readable
after rename and deletion. Tests checked a growth byte, pre-epoch time,
a positioned sparse read above 4 GiB, non-inheritance and stable handle
counts. The [failure fixture](../../../../runtime_2/qualification/platform/windows/snapshot_failure.c)
injected a symbolic-link tag, an unrepresentable identifier and rejected
descriptor transfer. All preserved ownership. The host denied creation
of actual symbolic links. The hosted runner below exercised live link rejection.

## Windows lock host

The [descriptor adapter](../../../../runtime_2/platform/windows/snapshot.c)
also exposes `scpp_windows_lock_open` as i32(ptr,i32,i32) and
`scpp_windows_lock_apply` as i32(i32,i32). GetCurrentProcessId supplies
i32 process identity. Open combines non-inheritance (128), no-follow
(2097152), read-write (2) and create (256) as requested by the authored
owner. The mode argument is 438 for compatibility. Windows uses the
parent directory's inherited security descriptor. Blocking shared
acquisition can create a file and still returns a read-only handle.

LockFileEx coordinates one byte at offset 0x7fffffff00000000.
Participating processes must use the same convention. Ordinary data
access remains independent of the reserved byte. Only a nonblocking
ERROR_LOCK_VIOLATION maps to errno 11. Unlock errors preserve ownership.
The authored token owns aliasing, transfer and final closure.

The [fixture](../../../../runtime_2/qualification/platform/windows/lock_check.c)
passed on Windows 11 build 26300 with native and WSL-built snapshot.o.
Two shared holders through hard-link aliases excluded a writer. Under
the exclusive lock a separate handle could still read the binary data.
A child process observed contention, blocked and acquired after release.
Repeated acquisition and release kept the handle count stable. An
[injected unlock error](../../../../runtime_2/qualification/platform/windows/lock_failure.c)
left the lock held until retry. Injected symbolic-link metadata rejected
waiting opens and allowed try-open to advance to descriptor transfer.
The hosted runner below also verified actual link behavior. Host qualification excludes the
shared authored transfer and exception paths.

## Hosted Core qualification

[Run 52754184651](https://github.com/alexstanciu-1/simplecpp/actions/runs/52754184651)
used worker c6fe354 and joined dd96efd on Windows Server 2025 Datacenter.
The runner used Clang 20.1.8, MSVC 14.52.37025 and SDK 10.0.26100.0.
The [workflow](../../../../.github/workflows/mp-windows.yml) requires
actual symbolic links. Native file, directory, dangling link, snapshot
and lock cases passed without skips. Waiting locks rejected the final
link and a nonblocking writer followed it and observed contention.

The [fixture](../../../../runtime_2/qualification/platform/windows/frozen.py)
reverses the POSIX platform assertion in a scratch copy. It reuses the
ten frozen cases and exact byte, status and filesystem checks. Debug
and Release matched all ten. Both PE32+ AMD64 executables imported
only KERNEL32.dll. The previous joined fc0a688 failed with CLI status 83.
Embedding the UTF-8 active code page fixed argv and getenv. Both builds
recorded the manifest digest and passed an additional test with accented
letters, Japanese text and a supplementary character. This runner does
not cover Windows 10 22H2 or its x86-64-v2 minimum hardware.

## Wide provider inventory and working sets

The local Windows installation has VS CMake, vcpkg with no installed
triplets in the VS directory, NuGet, WebView2 SDK 1.0.4022.49 and
EdgeWebView 159.0.4402.78. The Windows curl command uses Schannel.
Git ships MinGW libcurl and PCRE2 DLLs. The checked VS, MSYS, Git
and NuGet locations yielded no matched MSVC development packages for
PCRE2-8, libcurl, Connector/C or libfcgi. No system libraries were
changed or selected for redistribution.

The authored process peak and current functions can retain the sampled
roles from the Darwin catalog. The [Windows adapter](../../../../runtime_2/platform/windows/rss.c)
uses K32GetProcessMemoryInfo for working set bytes and GetSystemInfo
for page size. It returns peak KiB and current pages with a page size
out parameter. Failure returns zero and clears the page size. Both
native Clang 22 and WSL Clang 18 objects passed native checks of a
touched 16 MiB allocation, page size and peak retention after release.
The [catalog](../../../../runtime_2/platform/windows/wide.json) is a draft
until selected and validated by the installed SDK.

## Owned and borrowed byte streams

The [stream opener](../../../../runtime_2/platform/windows/file.c) reuses the
UTF-16 conversion and sharing policy of the whole-file opener. It maps
all fifteen admitted mode spellings to binary, non-inheritable UCRT
streams. The whole-file entry retains its three-mode restriction.
The [standard stream lookup](../../../../runtime_2/platform/windows/stdio.c)
borrows the UCRT object for descriptor index 0, 1 or 2 and sets byte
mode on attached descriptors. Closing wrappers remains authored policy.
The [draft roles](../../../../runtime_2/platform/windows/io.json) select
64-bit positioning and the existing word formatter.

[wide.ps1](../../../../runtime_2/qualification/platform/windows/wide.ps1)
runs in a VS x64 developer prompt. Set SCPP_PROBE_RSS_OBJECT and the
SCPP_PROBE_FILE_OBJECT and SCPP_PROBE_STDIO_OBJECT pair to absolute
Windows paths for the additional cross-built passes. On Windows 11
build 26300 native Clang 22 and freestanding Clang 18 objects preserved
NUL, CRLF, LF, Ctrl-Z and UTF-8 bytes through redirected stdin, stdout
and stderr. The [fixture](../../../../runtime_2/qualification/platform/windows/io_check.c)
also passed all modes, append after seek, EOF reset, failed seek, sparse
position above 4 GiB, non-inheritance and stable handle counts. The
existing whole-file checks passed with both objects.

The Unix endpoint part of publish_io.php requires separate qualification.
It currently compiles a POSIX socket implementation and binds the Unix
roles unconditionally. A Windows provider must own Winsock startup,
non-inheritable socket creation, deadline waits, timeouts, error mapping,
bound path identity, access rules and cleanup. The close lowering must
preserve a full SOCKET and use closesocket. The existing i32 descriptor
truncation and filesystem close apply to POSIX descriptors.

## Windows Unix-domain socket boundary

The [native endpoint](../../../../runtime_2/platform/windows/unix_endpoint.c)
reuses the existing eight scpp_unix entry points and adds
`scpp_unix_close` as void(i64). Use the full SOCKET value. Each live
endpoint holds one Winsock startup reference through closesocket.
The hosted IR build requires Windows SDK headers, ws2_32.lib and
advapi32.lib. Startup, bind, connect, accept and ownership failures
keep the existing -1 sentinel. Only WSAEINTR becomes the authored
retry code 4. Timeout seconds must fit a DWORD after conversion to
milliseconds. Names are UTF-8 paths up to 107 bytes excluding NUL.

Before listen the bound entry receives a protected DACL with a single
allow entry for the process user. Cleanup opens the reparse point,
checks the AF_UNIX tag, volume and file index, and marks that same
handle for deletion. This observation covers the local NTFS scratch
directory. Bind and opening the new path are separate Win32 operations.
A failure to reopen the new entry can leave a stale socket file.
Use a private parent directory for the qualification.

The [fixture](../../../../runtime_2/qualification/platform/windows/unix_check.c)
passed both direct native and emitted LLVM IR builds on Windows 11
build 26300. It checked the DACL and process SID, non-inheritance,
duplicate listen, zero and fractional waits, timeout and retry,
Unicode names, binary bytes, EOF, closing the listener before peers,
ordinary file and socket replacements, repeated handle counts and
final Winsock cleanup. The [denial fixture](../../../../runtime_2/qualification/platform/windows/unix_failure.c)
also verified rollback if DACL assignment fails. Only local AF_UNIX
sockets were created. Installed application replay and Windows 10
remain separate checks.

## Installed numeric and datetime replay

The Windows SDK staged from 1fc8e1b3 passed
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --datetime`
on Windows 11 build 26300. The replay uses a scratch copy and launches
native PHP and Python with an open, empty input file. Both profiles passed
the fifteen numeric outcomes, widths, opaque words, power success and two
rollback cases. The UTC, clock, date and strtotime publishers activated.
Fresh processes with UTC0 and EST5EDT verified local formatting and
parsing, UTC formatting at year zero, epoch minus one and the last
second of year 9999, the wall clock, microtime and a named-zone parse.

[calendar.py](../../../../runtime_2/qualification/platform/windows/calendar.py)
checks the UCRT ABI and bundled timelib directly from an x64 development
prompt. A second argument selects an additional freestanding calendar
object. Native Clang 22 and WSL Clang 18 passed 240,000 month boundaries
per timezone, including leap days and weekdays. Only UTC maps by whole
400-year Gregorian cycles. The local calendar retains UCRT's supported
range and returns failure for pre-epoch values.

## Managed children, channels and shell

[child.c](../../../../runtime_2/platform/windows/child.c) calls CreateProcessW
with the application path, an escaped UTF-16 argument vector, an explicit
three-handle inheritance list and a kill-on-close job. Captured input and
outputs use private delete-on-close temporary files. Interactive channels
use separate pipes with nonblocking writes, bounded polling and the existing
authored deadline owner. The host checks for an already completed leader
before terminating descendants. A forced exit maps to exit code -1 and
signal 9. Native process exit codes remain unsigned 32-bit values in an
integer slot. The separate shell operation uses _wpopen in binary mode
and _pclose.

The SDK based on 6ec670c2 with these changes passed
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --process`
in Debug and Release on Windows 11 build 26300. The [replay](../../../../runtime_2/qualification/platform/windows/process.py)
uses the existing authored child, channel and fragment fixtures. A private
native worker replaces /bin/sleep and the POSIX byte helpers. Observations
include literal quoted and Unicode arguments, spaced cwd, binary capture,
exit 127, timeout and stop, duplex transfers of 262146 bytes, fragment
tail diagnostics, inherited stderr and shell exit 7 retaining binary output.
The [direct check](../../../../runtime_2/qualification/platform/windows/child_check.c)
verified unrelated inheritable event exclusion, job membership, a completed
exit 259, malformed frames, failed launch, drop and steady handle count
after warming up the launch paths. The default POSIX process publisher
also activated with the factored absolute-path check. Windows 10 and
network-share launches remain unverified.

### Static PCRE2 and installed JSON clients

The [native build](../../../../runtime_2/qualification/platform/windows/pcre2.py)
takes the official PCRE2 10.50 ZIP and a new private directory from a VS
x64 prompt. It checks the upstream SHA-256 before extraction and builds
the 8-bit static JIT engine with clang-cl 22.1.3, x86-64-v2 and /MT.
Its input directory pairs the archive, generated header and original
LICENCE.md with their hashes, source identity and build options.

On Windows 11 build 26300 the SDK based on 4035e951 with this change passed
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --pcre2-input=PATH/input.json`.
The [replay](../../../../runtime_2/qualification/platform/windows/regex_json.py)
checked installed archive and license bytes and origin, rejected a modified
header without changing publication, and ran the shared callback table in
Debug and Release without a PCRE2 DLL import. The ordinary JSON document,
pull reader composition and structural coexistence clients also passed in
both profiles. The source, build products and scratch receipt stay outside
the repository. Windows 10 and a release package remain unverified.

### Static curl and Schannel

The [native build](../../../../runtime_2/qualification/platform/windows/curl_input.py)
uses the upstream curl 8.24.0 tar.xz release and checks the published
SHA-256 before extraction. It selects a static x86-64-v2 clang-cl /MT
build with Schannel and WinIDN. The private receipt includes the source
URL, build options and digests for the archive, twelve public headers and
COPYING. The publisher checks the header and library versions, Schannel
backend, malformed URL and both oversized timeout cases. The native
adapter uses InitOnceExecuteOnce and retains the first initialization
result. It rejects oversized 64-bit timeouts before conversion to native
32-bit long.

On joined ab54ba60 with this change,
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --curl-input=PATH/input.json`
passed on Windows 11 build 26300. The [local replay](../../../../runtime_2/qualification/platform/windows/curl_client.py)
checked the installed notice, archive and changed-header rollback. It
ran the shared lifecycle and binary file transfer clients in both profiles,
including a missing file, an empty file, detached response and rollback.
The test supplies drive URLs in libcurl's effective spelling `file://C:/...`.
Only these clients selected the extra archive and Windows import role.
Their PE imports were kernel32, ws2_32, normaliz, crypt32, secur32, bcrypt
and iphlpapi. The unrelated control imported only kernel32. The Linux
system-library publisher and C probe also passed. Network transfers,
certificate validation, Windows 10 and a release package remain unverified.

### Packaged MariaDB Connector/C

The [native dependency builder](../../../../runtime_2/qualification/platform/windows/service_inputs.py)
uses the SHA-256 from the MariaDB release record for Connector/C 3.4.11.
It builds the DLL and matching import library with Schannel and the static
CRT. The DLL imported only Windows libraries. The [companion input](../../../../runtime_2/platform/windows/companion_input.php)
checks every public header, import library, DLL and COPYING.LIB before
activation. The generation includes the notice and a runtime DLL receipt.
The host preserves 64-bit callback lengths and checks them before calling
Connector/C with 32-bit unsigned long. The ABI probe checked the runtime
version, initialization, close and oversized query, statement, direct
and batch inputs.

On Windows 11 build 26300 with fa9c78fe and this change,
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --mariadb-input=PATH/input.json`
passed in Debug and Release. The [offline client](../../../../runtime_2/qualification/platform/windows/mariadb_client.py)
used a unique missing local named pipe plus invalid arguments. Repeated
builds reused their products. A corrupt staged DLL prevented a new build
while the previous executable still ran. Restoring the DLL allowed retry.
Copied executable sets worked with only System32 on PATH. An unrelated
control selected no connector and clean removed both owned sets. The
curl replay also passed after factoring companion receipt handling.
No database server or live query was tested. Redistribution still needs
review of Connector/C, bundled dependencies, notices and corresponding
source. The private SDK probe does not establish release readiness.

### FastCGI over Windows Unix-domain sockets

The [native builder](../../../../runtime_2/qualification/platform/windows/service_inputs.py)
checks the FastCGI 2.4.11 release tarball SHA-256 and compiles the original
fcgiapp.c with its Win32 configuration. The archive input includes the
matching fcgiapp.h and Open Market LICENSE.md. The upstream Windows
transport ignores the supplied listener and uses process-wide state.
The [Windows hooks](../../../../runtime_2/platform/windows/fcgi_windows.h)
instead borrow the active request during each synchronous protocol call.
That request holds the full-width accepted socket. The listener shares the
Windows I/O module's private ACL and identity-checked cleanup, while the
authored session uses the staged process absolute-path predicate.

On Windows 11 build 26300 with fa9c78fe and the Windows companion changes,
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --fcgi-input=PATH/input.json`
passed in Debug and Release. The [local client](../../../../runtime_2/qualification/platform/windows/fcgi_client.py)
checked installed archive and notice digests and ran the shared responder
over a Unicode path in private storage. It checked the exact binary reply,
duplicate headers, a 16385-byte oversized request, explicit and implicit
abandonment, cleanup, relative path rejection and occupied file survival.
The direct Windows socket fixture passed including a forced ACL failure
with stable error status and output slots. A Linux stage also published
both FastCGI and mysqli and passed the shared responder with cgi-fcgi.
The Windows client allows the server 50 ms for its initial idle check
after the reparse point appears. Windows 10 and a release package remain
unverified. Preserve the Open Market notice verbatim for redistribution.

### Native UI provider

The [Win32 host](../../../../runtime_2/platform/windows/ui.c) registers its
window class on the first successful UI thread. It validates counted UTF-8
titles, creates real HWNDs, pumps one nonblocking message per poll and
records the close order at WM_NCDESTROY. The existing authored Simple C++
queue retains events, aliases and windows. The provider reuses the existing
UI service identifier. A Windows descriptor maps it to user32.lib.

On Windows 11 build 26300 with the joined import selection from f9c09886,
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --ui`
passed in Debug and Release. The [native probe](../../../../runtime_2/platform/windows/ui_probe.c)
verified second-thread denial, malformed and embedded-NUL title rejection,
Unicode round-trip, a posted WM_CLOSE, repeated close and live HWND release.
The [installed clients](../../../../runtime_2/qualification/platform/windows/ui_client.py)
verified event order and lifetime, app exit, retained window and event
release and rejection of a worker segment containing ui_event. The emitted
manifest selected only the UI import role and omitted the legacy GTK and
WebKit system markers. The executables imported only user32 and kernel32.
A deliberately wrong-thread final release and Windows 10 remain unverified.

### WebView2 provider and capability observation

Stage with
`bash runtime_2/stage.sh STAGE --target=windows-x86_64 --with-webview-provider`.
The stage records `webview_provider` as `webview2` and compiles the
optional attachment observation before SDK fingerprinting. A Windows
source stage without this option records null and reports NotInSdk.
The [input capture](../../../../runtime_2/qualification/platform/windows/webview_input.py)
checks the local Microsoft.Web.WebView2 1.0.4022.49 NuGet archive against
its SHA-512 before selecting WebView2.h, the x64 static loader, LICENSE.txt
and NOTICE.txt. No vendor binaries are stored in the repository.

The [C provider](../../../../runtime_2/platform/windows/webview.c) uses
WebView2 COM interfaces on the UI thread, pumps setup completions, and
creates a fresh InPrivate profile per page. The Runtime 2 source keeps
the reply tickets and delivered events. The app-only handler confines
requests to a synthetic HTTPS origin, checks file containment through
open handles and installs a content security policy. A website gets
neither this handler nor the command bridge. JSON conversion uses the
Windows.Data.Json C ABI. Ordinary applications require an installed
WebView2 runtime. No WebView2 loader DLL, C++ runtime DLL or VCRUNTIME
import appeared in the checked executables.

On Windows 11 build 26300 with the UI and 65254a55 header changes,
`bash runtime_2/qualification/platform/windows/replay_sdk.sh STAGE --webview2-input=PATH/input.json`
passed in Debug and Release. The [replay](../../../../runtime_2/qualification/platform/windows/webview_client.py)
verified the loader, notices and service selection, retained ready event,
HTML messaging, single-use replies, evaluation, replacement, local script,
rejection of a junction escaping the asset root, and a loopback website
observing that window.scpp was undefined. Closing a window with pending
navigation detached the view. Platform-only clients observed NeedsHost
without the browser provider linked. The shared attachment fixture observed
NeedsHost, Available, duplicate rejection and NeedsHost again. The Core
`--platform` replay reported NotInSdk in both profiles. The browser test
used a disposable profile and no external website.

Windows 10, systems lacking the WebView2 runtime, arbitrary browser crashes
and redistribution approval remain unverified. Setup waits up to fifteen
seconds per asynchronous creation step. Normal application launches use
a process-specific WebView2 data folder in temporary storage unless the
host overrides the browser data folder. Browser cache cleanup outside the
isolated replay remains a packaging consideration.

## Native Core and Wide installation

The Windows [installer](../../../../runtime_2/platform/windows/tools/install.php)
uses a fresh destination beside a private build directory. It checks the
source stage's desktop provider selection before publication. Core uses a
plain Windows stage. Wide requires a stage made with
`--with-webview-provider` and a single reviewed input manifest. The five
entries pin the raw bytes of each `input.json` using SHA-256. The installer
copies only the named files into private storage and verifies the hashes
of receipts, archives, headers, notices, attribution and Connector/C DLL
before running any publisher. Individual publishers retain their existing
validation and installed notice records. A successful directory rename
exposes the SDK with `windows-install.json` containing the target, profile,
provider, manifest digest and input pins.

Prepare a directory with `pcre2`, `curl`, `mariadb`, `webview2` and `fcgi`
subdirectories. Each contains the corresponding receipt and files produced
by the Windows qualification tools `pcre2.py`, `curl_input.py`,
`service_inputs.py` or `webview_input.py`. After reviewing the inputs, run
`python runtime_2/qualification/platform/windows/wide_input.py INPUTS`
once. Keep that manifest fixed through installation. The
[qualification pins](../../../../runtime_2/qualification/platform/windows/wide-pins.json)
record the exact five receipts used on this PC. A new build of a dependency
may produce different bytes and requires its own review. No dependency
payloads are in this change.

Prepare the source stages from WSL and use fresh destination names on
Windows. The native installer requires PHP 8.5, Clang, LLD, LLVM archive
tools, Ninja, MSVC and the Windows SDK on the build host. The Wide clients
also require WebView2 for browser execution.

```bash
bash runtime_2/stage.sh CORE --target=windows-x86_64
bash runtime_2/stage.sh WIDE --target=windows-x86_64 --with-webview-provider
```

```powershell
php -n CORE/install_windows.php "installed Core"
php -n WIDE/install_windows.php "installed Wide" --wide-input=INPUTS/wide.json
```

To qualify the same installers on native Windows from WSL, use the
[replay](../../../../runtime_2/qualification/platform/windows/replay_sdk.sh).
It copies the source stage into disposable native storage, runs the
installer, moves the installed SDK and runs doctor and the clients there.

```bash
bash runtime_2/qualification/platform/windows/replay_sdk.sh CORE --install-core
bash runtime_2/qualification/platform/windows/replay_sdk.sh WIDE --wide-input=INPUTS/wide.json
```

On Windows 11 build 26300, the 3a5fe099 source stage plus the installer
passed both replays with PHP 8.5.4 and LLVM 22.1.3. The input manifest
SHA-256 was `c810e76c6fd61db4c0c48e69c0b617b8062d580c57f5e830b1d208c784d300bd`.
Both profiles rejected an existing SDK and the opposite provider selection.
Changing the final companion receipt or its notice left no destination or
scratch directory. Core passed mixed JSON, query, binary file round-trip,
removal and WebView NotInSdk in Debug and Release. The shared twelve-module
[original and boxed clients](../../../../runtime_2/qualification/wide_selection/check.py)
matched their exact outputs in both modes. All four programs were AMD64 PE32+
and imported Windows system libraries only. Both clients selected the
Connector/C import archive and included the pinned DLL alongside the
executable. Neither client calls Connector/C, so the linker omitted its
unused import. The separate offline MariaDB replay covers actual DLL use.

This exercises installed host tools on Windows 11. Windows 10 execution,
self-contained build tools and redistribution approval remain separate.

## Private Windows host pack

The [offline packager](../../../../runtime_2/platform/windows/tools/bundle.py)
takes an installed Core or Wide SDK, a directory of reviewed notices, and
a fresh destination. It copies the compiler, published runtime, API generator,
selector and installation receipt. Publisher scratch directories and third-party
development trees stay outside the pack. It uses native Python 3.11 or newer
on the packaging machine. A normal project needs neither Python nor PHP,
Clang, LLD, llvm-ar or Ninja on the caller's PATH.

The [input record](../../../../runtime_2/platform/windows/tools/inputs.json)
pins the observed bytes of PHP 8.5.4 ZTS, LLVM 22.1.3, Ninja 1.13.2, the
app-local VC143 runtime and their notices. The four upstream notice URLs
identify the files to supply as `clang.txt`, `lld.txt`, `llvm.txt` and
`ninja.txt`. Wide also needs `sljit.txt` and `zlib.txt` from the pinned
source ZIPs. See the [package inventory](../../../../runtime_2/platform/windows/inventory.md)
for exact members and the independent archive replay. PHP's license and redist readme come from the installed PHP
directory. The VC files come from the locally installed x64 VC143 redist
and the Visual Studio 2022 notices directory. The packager makes no network
requests. The hashes identify this private trial and do not authenticate
the vendor installers or authorize distribution.

```powershell
python runtime_2/platform/windows/tools/bundle.py "installed Wide" NOTICES "private Wide"
& ".\private Wide\scpp.cmd" doctor
```

The [launcher](../../../../runtime_2/platform/windows/tools/launcher.php)
uses the bundled PHP with `-n`. It checks the package manifest and recorded
file hashes, including notices, before entering the developer command.
Only the compiler searches the bundled tool directory. Child applications
inherit the caller's PATH. The manifest records external x64 MSVC startup
libraries, Windows SDK UCRT and UM libraries, and the per-provider imports.
A configured LIB can supply those directories. In the tested default
configuration, vswhere and the installed Windows Kits locate the libraries.
WebView2 execution still needs the desktop browser runtime.

For native replay from WSL, add the host notice directory to the installer
checks. Each trial builds a new pack and removes it when verification ends.

```bash
bash runtime_2/qualification/platform/windows/replay_sdk.sh CORE --install-core --host-notices=NOTICES
bash runtime_2/qualification/platform/windows/replay_sdk.sh WIDE --wide-input=INPUTS/wide.json --host-notices=NOTICES
```

On the 4c908687 base, native Windows 11 build 26300 passed relocated
Core and Wide runs with System32 alone on PATH and no inherited LIB or
INCLUDE. Doctor selected the bundled Clang. A new project's `run` saw
exactly that caller PATH, `test` passed, and the executable ran after
retiring the SDK. Core completed its binary filesystem, JSON and query
checks. The original and boxed twelve-module clients matched in both
profiles. The replay refused a missing notice source, a removed bundled
Ninja even with another copy on PATH, and a removed LLVM license.

The developer command still uses the installed platform libraries. This
trial leaves Windows 10, a clean host, authentication of installer origins
and the redistribution review open. All trial files stayed in private
scratch storage.

## Installed selector generation

Windows stages select a [generator publication service](../../../../runtime_2/platform/windows/tools/generator_publication.php)
alongside the installed developer commands. The service runs the reserved
selector through the current PHP binary with `-n` and uses a native null
input stream. Other allowlisted executables still receive the inventory and
output arguments directly. The shared [manifest loader](../../../../compiler/01_prepare_inputs/manifest.php)
tracks the logical path separately from the physical snapshot selected by
the service. The [module documentation](../../../../compiler/docs/modules.md#pre-discovery-source-generator)
describes the Windows pointer and POSIX symlink layouts.

The [archive check](../../../../runtime_2/qualification/platform/projection_archive.py)
used Clang and llvm-ar 18 to prepare a small exported symbol for x86-64
ELF, Win64 COFF and arm64 Mach-O. It accepted each matching archive and
rejected wrong formats, wrong machine numbers and a missing export.
The target descriptor supplies the format and machine. GNU indices serve
ELF and COFF, and the BSD symbol table supplies Mach-O offsets. This
cross-check runs on Linux and does not attest execution on a Mac.

Clang's default incremental-linker compatibility wrote a wall-clock COFF
timestamp. On repeated selector publication this changed the archive hash
despite identical restored IR. The Windows target disables that option.
Clang 18 cross-compilation showed a zero timestamp with this flag, and
native LLVM 22.1.3 restored the original Windows projection archive.

The [Windows replay](../../../../runtime_2/qualification/platform/windows/selector.py)
is part of the Wide host pack check. It uses the shared Invoice fixture
and a second Simple C++ generator to check logical diagnostic paths and
recovery. The Invoice consumer reads the installed archive after a selection
edit and again after restoring the old selection. A failed selector keeps
the previous pointer and library. The test removes the model, selection
and generated snapshots from their original paths before building the
detached client.

A focused Linux Module_Loader check passed initial symlink publication,
unchanged reuse, a changed source, rollback, project capture and access
to the prior snapshot. The legacy `compiler/tests/project_generator.py`
could not start its project build in the private checkout because the
standard SDK selection was absent.

The relocated private Wide pack passed the Windows 11 check after the
archive fix at 85a3a305 and the Windows publication changes. Both Debug and
Release reused the unchanged generation, relinked an existing application
after removing CustomerName, rejected a missing field, restored the exact
interface and archive, preserved unrelated files and ran the detached
Invoice consumer. The separate failing generator reported
`report/generated/helper.phs` and recovered on the next build. All four
ordinary Wide clients still matched. The replay used LLVM 22.1.3 and
System32 alone on PATH. Windows 10 and other native Clang versions remain
unverified for this change.

## Windows consumer with explicit library inputs

The [consumer replay](../../../../runtime_2/qualification/platform/windows/clean_consumer.ps1)
runs under Windows PowerShell with a private host pack and three library
directories. No source tree, Python, PHP, Ninja or LLVM installation is
required by that script. It uses the SDK's own developer commands. The
shell copies only the selected libraries to temporary storage, verifies
and reports SHA-256 values, and sets LIB to that single directory. It
removes inherited developer settings, masks the installation lookup path
for vswhere and checks that System32 alone cannot find the external tools.
The environment changes last for this replay only.

Microsoft documents [standalone C++ Build Tools](https://learn.microsoft.com/en-us/cpp/build/building-on-the-command-line?view=msvc-170)
and the [Build Tools component catalog](https://learn.microsoft.com/en-us/visualstudio/install/workload-component-id-vs-build-tools?view=vs-2022).
For the tested toolset family, the relevant components are
`Microsoft.VisualStudio.Component.VC.Tools.x86.x64` and
`Microsoft.VisualStudio.Component.Windows11SDK.26100`. The standalone
Build Tools product can supply the libraries without the Visual Studio IDE.
The following example assumes existing Build Tools and SDK directories.
Use the actual version subdirectories on the consumer.

```powershell
$vc = "${env:ProgramFiles(x86)}\Microsoft Visual Studio\2022\BuildTools\VC\Tools\MSVC\14.44.35207\lib\x64"
$kit = "${env:ProgramFiles(x86)}\Windows Kits\10\Lib\10.0.26100.0"
.\clean_consumer.ps1 -Sdk 'C:\private Wide' -VCLib $vc -UCRTLib "$kit\ucrt\x64" -UMLib "$kit\um\x64"
```

For normal consumer builds an x64 developer prompt supplies LIB.
Alternatively, set `$env:LIB = "$vc;$kit\ucrt\x64;$kit\um\x64"` in the
current shell. Core needs `libcmt.lib`, `oldnames.lib`, `libvcruntime.lib`,
`libucrt.lib`, `kernel32.lib` and `uuid.lib`. Wide can also request the
fourteen distinct provider imports in the installed target descriptor.
The libraries remain external prerequisites. No copies enter the pack.

On Windows 11 build 26300 the Core and Wide packs based on 509bdb01
passed the PowerShell replay with x64 libraries from the existing Community
2022 installation and Windows SDK 10.0.26100.0. Fresh Debug and Release
applications saw only System32 on PATH. The Core probe returned NotInSdk
and the Wide platform-only probe returned NeedsHost. Requesting the twelve
Wide modules together failed when the private copy of `normaliz.lib` was
withheld and succeeded when it was restored. The project received its
pinned Connector/C DLL. These are isolated process checks on a developer
machine. A genuinely clean machine with only standalone Build Tools,
a host with no installed browser engine, and Windows 10 22H2 execution
remain pending. No installer ran and no binary was distributed.

## Browser readiness and private storage

The linked provider checks the runtime version through the WebView2 loader.
An attached view remains Available. A linked provider without a usable
engine reports Unavailable. The replay points the documented
[WebView2 runtime override](https://learn.microsoft.com/en-us/microsoft-edge/webview2/reference/win32/webview2-idl?view=webview2-1.0.3967.48)
at an empty directory in its process, then checks that view creation fails
without publishing an attachment. Use `-WithoutBrowser` on a host where
the engine is genuinely absent to require the same result without an
override. This switch was not used for the Windows 11 receipt.

The [profile helper](../../../../runtime_2/platform/windows/webview_profile.h)
reserves a new GUID-named folder for the process. It leaves caller-supplied
user-data folders alone. At normal exit it waits at most three seconds
for the recorded browser process, skips reparse points and only cleans
the reserved tree. Occupied, inaccessible or overlong paths, a timed-out
browser, and abnormal exits can leave files behind. The checks exercise
two separate ordinary launches, a preexisting sibling and a caller
override. The existing native WebView replay also passed ready retention,
HTML messaging and replies, evaluation, asset access, a loopback-only
website, duplicate attachment and close in Debug and Release.

## Windows 10 22H2 deployment audit

The experimental deployment target is [Windows 10 22H2, build 19045](https://learn.microsoft.com/en-us/windows/release-health/release-information)
on x86-64-v2. Microsoft documents the [shared Windows 10 system core from
2004 through 22H2](https://support.microsoft.com/en-us/servicing/os/windows-10/2022/06/kb5015684-featured-update-to-windows-10-version-22h2-by-using-an-enablement-package).
For C compilation the selected Windows descriptor requests the 19041
declarations. In the 10.0.26100.0 Kit, `shared/sdkddkver.h` defines
`NTDDI_WIN10_VB` as `0x0A000008` and otherwise defaults to `NTDDI_WIN11_GE`
for a Windows 10 target. The helper supplies [all three version macros](https://learn.microsoft.com/en-us/windows/win32/winprog/using-the-windows-headers)
to header-consuming provider builds, including builds in developer prompts.
Both WINVER and _WIN32_WINNT are 0x0A00. Earlier releases exposed
[AF_UNIX](https://devblogs.microsoft.com/commandline/af_unix-comes-to-windows/)
and the [UTF-8 manifest setting](https://learn.microsoft.com/en-us/windows/apps/design/globalizing/use-utf8-code-page).
The [WebView2 runtime](https://learn.microsoft.com/en-us/microsoft-edge/webview2/concepts/distribution)
remains a separate prerequisite for browser attachment.

For each private pack, run the following from the Windows qualification
directory. Supply a fresh work directory for the generated clients.
The first command needs the builder's C headers, Python and llvm-readobj.
The second ran in WSL using paths to the same pack and results.

```powershell
python.exe -B deployment_clients.py 'C:\private Wide' 'C:\trial\images'
```

```bash
python3 -B deployment.py llvm-readobj-18 llvm-nm-18 sdk.nupkg '/mnt/c/private Wide' /mnt/c/trial/images
```

The reference is [Microsoft.Windows.SDK.CPP.x64 10.0.19041.5](https://www.nuget.org/packages/Microsoft.Windows.SDK.CPP.x64/10.0.19041.5).
The audit checks its package SHA-256 before reading the x64 short import
objects. It compares normal and delayed PE imports by DLL and exact
symbol or ordinal against the Kit or an adjacent DLL's exports. A separate
name check covers undefined `__imp_` symbols in provider archives, including
code skipped by the application linker. This check uses the import object's
linker name even when the OS export is an ordinal.

On Windows 11 build 26300 the 20dce9a0 sources with these changes built
both packs using the 26100 Kit. Native assertions confirmed the macro
values. Both Core JSON and filesystem programs and all four original and
boxed Wide programs ran successfully. Each emitted image had the Windows
10 manifest GUID and UTF-8 setting. All examined PE images reported OS
and subsystem versions 6.0. The comparison found no unresolved imports.

| Images | Import counts per image |
| --- | --- |
| PHP, php8ts, vcruntime140 | 280, 442, 45 |
| Clang, LLD, llvm-ar, Ninja | 187, 201, 155, 136 including 6, 6, 2, 0 delayed |
| Core Debug and Release | 122, 111 |
| Wide original and boxed Debug | 176, 176 |
| Wide original and boxed Release | 162, 166 |
| Connector/C DLL beside each Wide application | 169 |

Eight Core archives exposed one distinct indirect import name. The 27
Wide archives exposed 184. All matched the older Kit. Separately, both
PowerShell consumer replays passed with only System32 on PATH, MSVC
14.44.35207 startup libraries and the older package's `c/ucrt/x64` and
`c/um/x64` inputs. Those replays covered Debug and Release, absent browser
runtime handling and profile cleanup. The scope excludes dynamic lookup
inside third-party binaries, CPU instruction coverage and actual loader
behavior on Windows 10. Execution on build 19045 remains unverified and is optional for v0.2.

## Full private rehearsal on Windows 11

The [native replay](../../../../runtime_2/platform/windows/parity.md)
completed on build 26300 at `78965bd7b03ac964113c8f7d6b243f6fd9b83e1d`.
The preceding rehearsal at b95669fd stopped before running the isolated
consumer. The driver had passed the frozen-library option to replay
instead of preparation. The corrected preparation compared the copied
libraries against the reviewed bytes before publishing each trial.

| Local evidence | SHA-256 |
| --- | --- |
| Wide producer inputs | `c810e76c6fd61db4c0c48e69c0b617b8062d580c57f5e830b1d208c784d300bd` |
| Core host manifest | `8c7833845c7a2ca9bc88433d69330303bccf3aa4be2da05032b92c1ca48b77d3` |
| Wide host manifest | `0050bd93e2bb7986947871f9f2323f377b9312d0f6a17124181a4abc8ef24709` |
| Combined local log | `89c398644786c624a656ec583590d574906f4310db6a5ce2b1ab6f45bd6b73d6` |

The audit matched 30 native files and eight notices for Core, 50 and
17 for Wide. The isolated consumers used six and twenty explicit libraries
from MSVC 14.44.35207 and Kit 10.0.26100.0. Both refused missing inputs.
Wide passed the combined original and boxed applications, selector
regeneration, rollback, recovery and detached reuse. Each mode passed
28 independent labels plus browser attachment, cURL, FastCGI and MySQLi.
After both build trees and SDKs were removed, all four application-only
trials passed with System32 on PATH. The Wide applications carried their
Connector/C DLL and used the installed WebView2 runtime.

The separate clock test on `1c4334b27c853662778105fb6cb92e5d5f89bb93`
passed clock, sleep and cooperative timer checks in both modes. Both
nested frames retired before the timer catch. The ordinary package
rehearsal predates this error-handling change. Repeat both procedures
on the eventual candidate. Neither run establishes a clean Windows
installation or redistribution permission.
